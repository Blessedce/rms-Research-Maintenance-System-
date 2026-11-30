<?php
require_once __DIR__ . '/email.php';

/**
 * Topic Approval Management Class
 *
 * Single-stage workflow: a student proposes a research topic, and their
 * assigned supervisor approves it, rejects it, or asks for revisions.
 * Unlike Ethical Clearance (which also goes to an Ethics Committee after
 * the supervisor), a topic only needs supervisor sign-off.
 */
class TopicApproval {
    private $conn;
    private $table = 'topic_approvals';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Generate unique application number.
     * Format: TA/YYYY/NNNN (e.g., TA/2026/0001)
     */
    private function generateApplicationNumber() {
        $year = date('Y');

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO topic_approval_counter (year, counter)
                VALUES (?, 1)
                ON DUPLICATE KEY UPDATE counter = counter + 1
            ");
            $stmt->execute([$year]);

            $stmt = $this->conn->prepare("
                SELECT counter FROM topic_approval_counter WHERE year = ?
            ");
            $stmt->execute([$year]);
            $counter = $stmt->fetchColumn();

            return sprintf("TA/%s/%04d", $year, $counter);
        } catch (PDOException $e) {
            throw new Exception("Failed to generate application number: " . $e->getMessage());
        }
    }

    /**
     * SQL condition (alias `u`) for a user who may act as a supervisor:
     * an ACTIVE account that is a lecturer/admin by user_type or by role.
     */
    private const ELIGIBLE_SUPERVISOR_SQL = "
        u.status = 'active'
        AND (
            u.user_type IN ('lecturer', 'admin')
            OR EXISTS (
                SELECT 1 FROM user_roles ur
                JOIN roles r ON ur.role_id = r.id
                WHERE ur.user_id = u.id AND r.name IN ('lecturer', 'admin')
            )
        )
    ";

    /**
     * True if $userId may supervise $applicantId: an active lecturer/admin
     * who is not the applicant themself.
     */
    public function isEligibleSupervisor($userId, $applicantId) {
        $userId = (int)$userId;
        if ($userId <= 0 || $userId === (int)$applicantId) {
            return false;
        }
        $stmt = $this->conn->prepare("
            SELECT 1 FROM users u
            WHERE u.id = ? AND " . self::ELIGIBLE_SUPERVISOR_SQL . "
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Supervisors an applicant may choose from (same rule as isEligibleSupervisor).
     */
    public function getEligibleSupervisors($applicantId) {
        $stmt = $this->conn->prepare("
            SELECT u.id, u.username, u.email, u.qualifications
            FROM users u
            WHERE u.id <> ? AND " . self::ELIGIBLE_SUPERVISOR_SQL . "
            ORDER BY u.username
        ");
        $stmt->execute([(int)$applicantId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Submit a new topic proposal.
     */
    public function submit($data) {
        $required = ['user_id', 'proposed_title', 'background', 'supervisor_id'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '$field' is required.");
            }
        }

        if (!$this->isEligibleSupervisor($data['supervisor_id'], $data['user_id'])) {
            throw new Exception("Please select a valid supervisor. Supervisors must be active lecturers or administrators, and you cannot supervise your own proposal.");
        }

        try {
            $this->conn->beginTransaction();

            $appNumber = $this->generateApplicationNumber();

                        $stmt = $this->conn->prepare("
                INSERT INTO {$this->table} (
                    application_number, user_id, student_id, programme,
                    proposed_title, research_area, background, objectives,
                    conceptual_framework,
                    supervisor_id, supervisor_name, supervisor_email,
                    status, submission_date
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?,
                    ?, ?, ?,
                    'submitted', NOW()
                )
            ");

            $stmt->execute([
                $appNumber,
                $data['user_id'],
                $data['student_id'] ?? null,
                $data['programme'] ?? null,
                $data['proposed_title'],
                $data['research_area'] ?? null,
                $data['background'],
                $data['objectives'] ?? null,
                $data['conceptual_framework'] ?? null,
                $data['supervisor_id'],
                $data['supervisor_name'] ?? null,
                $data['supervisor_email'] ?? null,
            ]);

            $topicId = $this->conn->lastInsertId();

            $this->notify(
                $data['supervisor_id'],
                'New Topic Proposal',
                "A new research topic proposal ({$appNumber}) has been submitted for your review.",
                'info',
                $topicId
            );

            $this->conn->commit();
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw new Exception("Failed to submit topic proposal: " . $e->getMessage());
        }

        // Email notifications (best-effort, after commit; never fails the submission)
        try {
            if (!empty($data['supervisor_email'])) {
                sendEmail(
                    $data['supervisor_email'],
                    "New Topic Proposal for Review - {$appNumber}",
                    "Dear " . ($data['supervisor_name'] ?? 'Supervisor') . ",\n\n" .
                    "A student has submitted a research topic proposal for your review.\n\n" .
                    "Application: {$appNumber}\n" .
                    "Proposed Title: {$data['proposed_title']}\n\n" .
                    "Please log in to the Research Portal to review it.\n\n" .
                    "Best regards,\nZCAS University Research Office"
                );
            }
        } catch (Throwable $e) {
            error_log("Topic submission email failed: " . $e->getMessage());
        }

        return [
            'success' => true,
            'topic_id' => $topicId,
            'application_number' => $appNumber
        ];
    }

    /**
     * Supervisor decision on a topic proposal.
     */
    public function review($topicId, $supervisorId, $action, $comments = '') {
        if (!in_array($action, ['approved', 'rejected', 'revision_required'])) {
            throw new Exception("Invalid action.");
        }

        try {
            $this->conn->beginTransaction();

            $lock = $this->conn->prepare("SELECT user_id, supervisor_id, status FROM {$this->table} WHERE id = ? FOR UPDATE");
            $lock->execute([$topicId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new Exception("Topic proposal not found.");
            }
            if ((int)$current['user_id'] === (int)$supervisorId) {
                throw new Exception("You cannot review your own topic proposal.");
            }

            $decisionDate = ($action === 'approved' || $action === 'rejected') ? date('Y-m-d H:i:s') : null;

            // Revisions are handled by proposing a new topic (no in-place
            // resubmission), so only 'submitted' proposals are reviewable.
            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET status = ?,
                    supervisor_comments = ?,
                    decision_date = ?
                WHERE id = ? AND supervisor_id = ? AND user_id <> ? AND status = 'submitted'
            ");
            $stmt->execute([$action, $comments, $decisionDate, $topicId, $supervisorId, $supervisorId]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("This topic is no longer awaiting your review.");
            }

            $topic = $this->getTopicById($topicId);

            $messages = [
                'approved' => 'Congratulations! Your proposed research topic has been approved.',
                'rejected' => 'Your proposed research topic has been rejected.',
                'revision_required' => 'Your supervisor has requested revisions to your proposed research topic.'
            ];

            $this->notify(
                $topic['user_id'],
                'Topic Proposal ' . ucfirst(str_replace('_', ' ', $action)),
                $messages[$action],
                $action === 'approved' ? 'success' : ($action === 'rejected' ? 'error' : 'warning'),
                $topicId
            );

            $this->conn->commit();
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e instanceof PDOException) {
                throw new Exception("Topic review failed: " . $e->getMessage());
            }
            throw $e;
        }

        // Email notification (best-effort, after commit; never fails the review)
        try {
            $studentEmail = $topic['applicant_email'] ?? null;
            $studentName  = $topic['applicant_name'] ?? 'Student';
            if ($studentEmail) {
                sendEmail(
                    $studentEmail,
                    "Topic Proposal Update - {$topic['application_number']}",
                    "Dear {$studentName},\n\n{$messages[$action]}\n\n" .
                    "Application: {$topic['application_number']}\n" .
                    "Proposed Title: {$topic['proposed_title']}\n\n" .
                    ($comments ? "Supervisor comments: {$comments}\n\n" : "") .
                    "Best regards,\nZCAS University Research Office"
                );
            }
        } catch (Throwable $e) {
            error_log("Topic review email failed: " . $e->getMessage());
        }

        return true;
    }

    /**
     * Topic proposals submitted by a given student.
     */
    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT ta.*,
                    u.username AS applicant_name,
                    s.username AS supervisor_username
                FROM {$this->table} ta
                LEFT JOIN users u ON ta.user_id = u.id
                LEFT JOIN users s ON ta.supervisor_id = s.id
                WHERE ta.user_id = ?
                ORDER BY ta.created_at DESC
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching topic proposals: " . $e->getMessage());
        }
    }

    /**
     * Topic proposals awaiting a given supervisor's decision.
     */
    public function getBySupervisor($supervisorId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT ta.*,
                    u.username AS applicant_name,
                    u.email AS applicant_email
                FROM {$this->table} ta
                JOIN users u ON ta.user_id = u.id
                WHERE ta.supervisor_id = ? AND ta.status = 'submitted'
                ORDER BY ta.submission_date ASC
            ");
            $stmt->execute([$supervisorId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching topic proposals: " . $e->getMessage());
        }
    }

    /**
     * Recent decisions made by a given supervisor (for a "history" panel).
     */
    public function getRecentDecisionsBySupervisor($supervisorId, $limit = 5) {
        try {
            $limit = (int)$limit;
            $stmt = $this->conn->prepare("
                SELECT ta.application_number, ta.proposed_title, ta.status, ta.decision_date,
                    u.username AS applicant_name
                FROM {$this->table} ta
                JOIN users u ON ta.user_id = u.id
                WHERE ta.supervisor_id = ? AND ta.status != 'submitted'
                ORDER BY ta.decision_date DESC
                LIMIT {$limit}
            ");
            $stmt->execute([$supervisorId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching topic decisions: " . $e->getMessage());
        }
    }

    public function getTopicById($id) {
        try {
            $stmt = $this->conn->prepare("
                SELECT ta.*,
                    u.username AS applicant_name,
                    u.email AS applicant_email
                FROM {$this->table} ta
                LEFT JOIN users u ON ta.user_id = u.id
                WHERE ta.id = ?
            ");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching topic proposal: " . $e->getMessage());
        }
    }

    /**
     * Quick counts for dashboard module cards.
     */
    public function getStatisticsForUser($userId) {
        $topics = $this->getByUser($userId);
        return [
            'total' => count($topics),
            'pending' => count(array_filter($topics, fn($t) => $t['status'] === 'submitted')),
            'approved' => count(array_filter($topics, fn($t) => $t['status'] === 'approved')),
        ];
    }

    /**
     * Create an in-app notification (uses the generic `notifications` table).
     */
    private function notify($userId, $title, $message, $type, $relatedId) {
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO notifications (user_id, title, message, type, related_entity_type, related_entity_id)
                VALUES (?, ?, ?, ?, 'topic_approval', ?)
            ");
            $stmt->execute([$userId, $title, $message, $type, $relatedId]);
        } catch (PDOException $e) {
            error_log("Failed to create topic approval notification: " . $e->getMessage());
        }
    }
}
