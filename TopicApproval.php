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
     * Submit a new topic proposal.
     */
    public function submit($data) {
        $required = ['user_id', 'proposed_title', 'background', 'supervisor_id'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '$field' is required.");
            }
        }

        try {
            $this->conn->beginTransaction();

            $appNumber = $this->generateApplicationNumber();

            $stmt = $this->conn->prepare("
                INSERT INTO {$this->table} (
                    application_number, user_id, student_id, programme,
                    proposed_title, research_area, background, objectives,
                    supervisor_id, supervisor_name, supervisor_email,
                    status, submission_date
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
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

            // Email notifications (best-effort, after commit)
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

            return [
                'success' => true,
                'topic_id' => $topicId,
                'application_number' => $appNumber
            ];
        } catch (PDOException $e) {
            $this->conn->rollBack();
            throw new Exception("Failed to submit topic proposal: " . $e->getMessage());
        }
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

            $decisionDate = ($action === 'approved' || $action === 'rejected') ? date('Y-m-d H:i:s') : null;

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET status = ?,
                    supervisor_comments = ?,
                    decision_date = ?
                WHERE id = ? AND supervisor_id = ?
            ");
            $stmt->execute([$action, $comments, $decisionDate, $topicId, $supervisorId]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("Topic proposal not found or you are not the assigned supervisor.");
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

            // Email notification (best-effort, after commit)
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

            return true;
        } catch (PDOException $e) {
            $this->conn->rollBack();
            throw new Exception("Topic review failed: " . $e->getMessage());
        }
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
