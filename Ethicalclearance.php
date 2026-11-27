<?php
require_once __DIR__ . '/email.php';
/**
 * Ethical Clearance Management Class
 * Handles both Student and Lecturer ethical clearance applications
 */

class EthicalClearance {
    private $conn;
    private $table = 'ethical_clearances';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Generate unique application number
     * Format: EC/YYYY/NNNN (e.g., EC/2025/0001)
     */
    private function generateApplicationNumber() {
        $year = date('Y');

        try {
            // Get and increment counter for current year
            $stmt = $this->conn->prepare("
                INSERT INTO clearance_application_counter (year, counter)
                VALUES (?, 1)
                ON DUPLICATE KEY UPDATE counter = counter + 1
            ");
            $stmt->execute([$year]);

            // Get the counter
            $stmt = $this->conn->prepare("
                SELECT counter FROM clearance_application_counter WHERE year = ?
            ");
            $stmt->execute([$year]);
            $counter = $stmt->fetchColumn();

            return sprintf("EC/%s/%04d", $year, $counter);

        } catch (PDOException $e) {
            throw new Exception("Failed to generate application number: " . $e->getMessage());
        }
    }

    /** Allowed values for review_type. */
    public const REVIEW_TYPES = ['normal', 'expedited', 'full_board'];

    /** Allowed approval periods (years) for an ethics approval. */
    public const EXPIRY_YEARS = [1, 2, 3, 5];

    /**
     * Committee votes needed for a decision, by the review type the applicant
     * chose. The same number is needed to approve, to send back for
     * revisions, or to reject; the first outcome to reach it wins.
     */
    public const REQUIRED_VOTES = ['expedited' => 1, 'normal' => 2, 'full_board' => 3];

    public const REVIEW_TYPE_LABELS = ['expedited' => 'Expedited', 'normal' => 'Normal', 'full_board' => 'Full board'];

    public static function requiredVotes($reviewType) {
        return self::REQUIRED_VOTES[$reviewType] ?? self::REQUIRED_VOTES['normal'];
    }

    public static function reviewTypeLabel($reviewType) {
        return self::REVIEW_TYPE_LABELS[$reviewType] ?? self::REVIEW_TYPE_LABELS['normal'];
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
     * Throws a user-facing exception unless the supervisor (and any
     * co-supervisors) in $data are eligible for the applicant.
     */
    private function assertEligibleSupervisors($data) {
        if (!$this->isEligibleSupervisor($data['supervisor_id'] ?? 0, $data['user_id'])) {
            throw new Exception("Please select a valid supervisor. Supervisors must be active lecturers or administrators, and you cannot supervise your own application.");
        }
        foreach (['co_supervisor1_id', 'co_supervisor2_id'] as $field) {
            if (!empty($data[$field]) && !$this->isEligibleSupervisor($data[$field], $data['user_id'])) {
                throw new Exception("Please select a valid co-supervisor. Co-supervisors must be active lecturers or administrators, and you cannot select yourself.");
            }
        }
    }

    /**
     * Submit student ethical clearance application
     */
    public function submitStudentClearance($data) {
        // Validate required fields
        $required = ['user_id', 'research_title', 'research_summary', 'supervisor_id'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '$field' is required.");
            }
        }

        $this->assertEligibleSupervisors($data);
        if (!in_array($data['review_type'] ?? 'normal', self::REVIEW_TYPES, true)) {
            throw new Exception("Invalid review type.");
        }

        try {
            $this->conn->beginTransaction();

            // Generate application number
            $appNumber = $this->generateApplicationNumber();

            $stmt = $this->conn->prepare("
                INSERT INTO {$this->table} (
                    application_number, user_id, user_type, research_title, research_summary,
                    benefits_participants, risks_participants, benefits_community,
                    has_financial_support, sponsor_name, budget_amount, budget_details,
                    student_id, programme, student_phone, student_email,
                    supervisor_id, supervisor_name, supervisor_qualifications,
                    supervisor_phone, supervisor_email,
                    co_supervisor1_id, co_supervisor1_name, co_supervisor1_qualifications,
                    co_supervisor1_phone, co_supervisor1_email,
                    co_supervisor2_id, co_supervisor2_name, co_supervisor2_qualifications,
                    co_supervisor2_phone, co_supervisor2_email,
                    research_proposal_path, consent_form_path, questionnaire_path,
                    proof_of_payment, proof_of_payment_filename, proof_of_payment_uploaded_at,
                    research_attachment, research_attachment_filename, research_attachment_uploaded_at,
                    review_type, status, supervisor_approval_status,
                    submission_date
                ) VALUES (
                    ?, ?, 'student', ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, NOW(),
                    ?, ?, NOW(),
                    ?, 'submitted', 'pending',
                    NOW()
                )
            ");

            $stmt->execute([
                $appNumber,
                $data['user_id'],
                $data['research_title'],
                $data['research_summary'],
                $data['benefits_participants'] ?? null,
                $data['risks_participants'] ?? null,
                $data['benefits_community'] ?? null,
                (int)($data['has_financial_support'] ?? 0),
                $data['sponsor_name'] ?? null,
                $data['budget_amount'] ?? null,
                $data['budget_details'] ?? null,
                $data['student_id'] ?? null,
                $data['programme'] ?? null,
                $data['student_phone'] ?? null,
                $data['student_email'] ?? null,
                $data['supervisor_id'],
                $data['supervisor_name'] ?? null,
                $data['supervisor_qualifications'] ?? null,
                $data['supervisor_phone'] ?? null,
                $data['supervisor_email'] ?? null,
                $data['co_supervisor1_id'] ?? null,
                $data['co_supervisor1_name'] ?? null,
                $data['co_supervisor1_qualifications'] ?? null,
                $data['co_supervisor1_phone'] ?? null,
                $data['co_supervisor1_email'] ?? null,
                $data['co_supervisor2_id'] ?? null,
                $data['co_supervisor2_name'] ?? null,
                $data['co_supervisor2_qualifications'] ?? null,
                $data['co_supervisor2_phone'] ?? null,
                $data['co_supervisor2_email'] ?? null,
                $data['research_proposal_path'] ?? null,
                $data['consent_form_path'] ?? null,
                $data['questionnaire_path'] ?? null,
                $data['proof_of_payment'] ?? null,
                $data['proof_of_payment_filename'] ?? null,
                $data['research_attachment'] ?? null,
                $data['research_attachment_filename'] ?? null,
                $data['review_type'] ?? 'normal'
            ]);

            $clearanceId = $this->conn->lastInsertId();

            // Create notification for supervisor
            $this->createNotification(
                $clearanceId,
                $data['supervisor_id'],
                'supervisor_review_requested',
                'New ethical clearance application submitted for your review.'
            );

            // Log review history
            $this->logReviewAction($clearanceId, $data['user_id'], 'submitted', 'Application submitted', null, 'submitted');

            $this->conn->commit();

            return [
                'success' => true,
                'clearance_id' => $clearanceId,
                'application_number' => $appNumber
            ];

        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw new Exception("Failed to submit clearance: " . $e->getMessage());
        }
    }

    /**
     * Submit lecturer ethical clearance application
     */
    public function submitLecturerClearance($data) {
        $required = ['user_id', 'research_title', 'research_summary'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '$field' is required.");
            }
        }
        if (!in_array($data['review_type'] ?? 'normal', self::REVIEW_TYPES, true)) {
            throw new Exception("Invalid review type.");
        }

        try {
            $this->conn->beginTransaction();

            $appNumber = $this->generateApplicationNumber();

            $stmt = $this->conn->prepare("
                INSERT INTO {$this->table} (
                    application_number, user_id, user_type, research_title, research_summary,
                    benefits_participants, risks_participants, benefits_community,
                    has_financial_support, sponsor_name, budget_amount, budget_details,
                    investigator_name, investigator_qualifications, investigator_address,
                    investigator_email, investigator_phone, investigator_nationality,
                    other_investigator_name, other_investigator_qualifications,
                    other_investigator_address, other_investigator_email, other_investigator_phone,
                    principal_investigator_name, principal_investigator_qualifications,
                    principal_investigator_address, principal_investigator_email, principal_investigator_phone,
                    co_principal_investigator_name, co_principal_investigator_qualifications,
                    co_principal_investigator_address, co_principal_investigator_email, co_principal_investigator_phone,
                    research_proposal_path, consent_form_path, questionnaire_path,
                    proof_of_payment, proof_of_payment_filename, proof_of_payment_uploaded_at,
                    research_attachment, research_attachment_filename, research_attachment_uploaded_at,
                    review_type, status, supervisor_approval_status,
                    submission_date
                ) VALUES (
                    ?, ?, 'lecturer', ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, NOW(),
                    ?, ?, NOW(),
                    ?, 'ethics_review', 'not_required',
                    NOW()
                )
            ");

            $stmt->execute([
                $appNumber,
                $data['user_id'],
                $data['research_title'],
                $data['research_summary'],
                $data['benefits_participants'] ?? null,
                $data['risks_participants'] ?? null,
                $data['benefits_community'] ?? null,
                (int)($data['has_financial_support'] ?? 0),
                $data['sponsor_name'] ?? null,
                $data['budget_amount'] ?? null,
                $data['budget_details'] ?? null,
                $data['investigator_name'] ?? null,
                $data['investigator_qualifications'] ?? null,
                $data['investigator_address'] ?? null,
                $data['investigator_email'] ?? null,
                $data['investigator_phone'] ?? null,
                $data['investigator_nationality'] ?? null,
                $data['other_investigator_name'] ?? null,
                $data['other_investigator_qualifications'] ?? null,
                $data['other_investigator_address'] ?? null,
                $data['other_investigator_email'] ?? null,
                $data['other_investigator_phone'] ?? null,
                $data['principal_investigator_name'] ?? null,
                $data['principal_investigator_qualifications'] ?? null,
                $data['principal_investigator_address'] ?? null,
                $data['principal_investigator_email'] ?? null,
                $data['principal_investigator_phone'] ?? null,
                $data['co_principal_investigator_name'] ?? null,
                $data['co_principal_investigator_qualifications'] ?? null,
                $data['co_principal_investigator_address'] ?? null,
                $data['co_principal_investigator_email'] ?? null,
                $data['co_principal_investigator_phone'] ?? null,
                $data['research_proposal_path'] ?? null,
                $data['consent_form_path'] ?? null,
                $data['questionnaire_path'] ?? null,
                $data['proof_of_payment'] ?? null,
                $data['proof_of_payment_filename'] ?? null,
                $data['research_attachment'] ?? null,
                $data['research_attachment_filename'] ?? null,
                $data['review_type'] ?? 'normal'
            ]);

            $clearanceId = $this->conn->lastInsertId();

            // Notify ethics committee (admins)
            $this->notifyEthicsCommittee($clearanceId, 'New ethical clearance application from lecturer.');

            // Log review history
            $this->logReviewAction($clearanceId, $data['user_id'], 'submitted', 'Application submitted', null, 'ethics_review');

            $this->conn->commit();

            return [
                'success' => true,
                'clearance_id' => $clearanceId,
                'application_number' => $appNumber
            ];

        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw new Exception("Failed to submit clearance: " . $e->getMessage());
        }
    }

    /**
     * Load an application the given user may revise and resubmit
     * (their own, currently in 'revision_required'). Returns false otherwise.
     */
    public function getResubmittable($clearanceId, $userId) {
        $stmt = $this->conn->prepare("
            SELECT * FROM {$this->table}
            WHERE id = ? AND user_id = ? AND status = 'revision_required'
        ");
        $stmt->execute([(int)$clearanceId, (int)$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Revise and resubmit an application in place. Students go back to
     * their supervisor (status 'submitted', supervisor approval 'pending');
     * lecturers go straight back to the ethics committee.
     *
     * $data uses the same keys as the submit methods; file columns are only
     * updated when present in $data.
     */
    public function resubmitClearance($clearanceId, $data) {
        $clearanceId = (int)$clearanceId;
        $userId = (int)($data['user_id'] ?? 0);
        foreach (['user_id', 'research_title', 'research_summary'] as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '$field' is required.");
            }
        }
        if (!in_array($data['review_type'] ?? 'normal', self::REVIEW_TYPES, true)) {
            throw new Exception("Invalid review type.");
        }

        try {
            $this->conn->beginTransaction();

            $lock = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id = ? AND user_id = ? FOR UPDATE");
            $lock->execute([$clearanceId, $userId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current || $current['status'] !== 'revision_required') {
                throw new Exception("This application cannot be resubmitted. Only your own applications that need revision can be resubmitted.");
            }

            $isStudent = ($current['user_type'] === 'student');

            $columns = [
                'research_title', 'research_summary', 'benefits_participants', 'risks_participants',
                'benefits_community', 'has_financial_support', 'sponsor_name', 'budget_amount',
                'budget_details', 'review_type',
            ];
            if ($isStudent) {
                if (empty($data['supervisor_id'])) {
                    throw new Exception("Field 'supervisor_id' is required.");
                }
                $this->assertEligibleSupervisors($data);
                $columns = array_merge($columns, [
                    'student_id', 'programme', 'student_email',
                    'supervisor_id', 'supervisor_name', 'supervisor_qualifications', 'supervisor_email',
                ]);
                $newStatus = 'submitted';
                $newSupervisorStatus = 'pending';
            } else {
                $columns = array_merge($columns, [
                    'investigator_name', 'investigator_qualifications', 'investigator_address',
                    'investigator_email', 'investigator_nationality',
                ]);
                $newStatus = 'ethics_review';
                $newSupervisorStatus = 'not_required';
            }

            $set = [];
            $params = [];
            foreach ($columns as $col) {
                $set[] = "{$col} = ?";
                $params[] = ($col === 'has_financial_support')
                    ? (int)($data[$col] ?? 0)
                    : ($col === 'review_type' ? ($data[$col] ?? 'normal') : ($data[$col] ?? null));
            }
            if (!empty($data['proof_of_payment'])) {
                $set[] = "proof_of_payment = ?";
                $set[] = "proof_of_payment_filename = ?";
                $set[] = "proof_of_payment_uploaded_at = NOW()";
                $params[] = $data['proof_of_payment'];
                $params[] = $data['proof_of_payment_filename'] ?? null;
            }
            if (!empty($data['research_attachment'])) {
                $set[] = "research_attachment = ?";
                $set[] = "research_attachment_filename = ?";
                $set[] = "research_attachment_uploaded_at = NOW()";
                $params[] = $data['research_attachment'];
                $params[] = $data['research_attachment_filename'] ?? null;
            }
            $set[] = "status = ?";
            $set[] = "supervisor_approval_status = ?";
            $set[] = "supervisor_approval_date = NULL";
            $set[] = "submission_date = NOW()";
            // Fresh round of committee votes; earlier votes are kept for the
            // record but no longer count towards a decision.
            $set[] = "committee_round = committee_round + 1";
            $params[] = $newStatus;
            $params[] = $newSupervisorStatus;
            $params[] = $clearanceId;
            $params[] = $userId;

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET " . implode(', ', $set) . "
                WHERE id = ? AND user_id = ? AND status = 'revision_required'
            ");
            $stmt->execute($params);
            if ($stmt->rowCount() === 0) {
                throw new Exception("This application cannot be resubmitted. Only your own applications that need revision can be resubmitted.");
            }

            if ($isStudent) {
                $this->createNotification(
                    $clearanceId,
                    $data['supervisor_id'],
                    'supervisor_review_requested',
                    'A revised ethical clearance application has been resubmitted for your review.'
                );
            } else {
                $this->notifyEthicsCommittee($clearanceId, 'Revised ethical clearance application resubmitted by lecturer.');
            }

            $this->logReviewAction($clearanceId, $userId, 'resubmitted', 'Application revised and resubmitted', $current['status'], $newStatus);

            $this->conn->commit();

            return [
                'success' => true,
                'clearance_id' => $clearanceId,
                'application_number' => $current['application_number'],
                'old_proof_of_payment' => !empty($data['proof_of_payment']) ? $current['proof_of_payment'] : null,
                'old_research_attachment' => !empty($data['research_attachment']) ? $current['research_attachment'] : null,
            ];

        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e instanceof PDOException) {
                throw new Exception("Failed to resubmit clearance: " . $e->getMessage());
            }
            throw $e;
        }
    }

    /**
     * Supervisor review action
     */
    public function supervisorReview($clearanceId, $supervisorId, $action, $comments = '') {
        if (!in_array($action, ['approved', 'rejected'])) {
            throw new Exception("Invalid action. Must be 'approved' or 'rejected'.");
        }

        try {
            $this->conn->beginTransaction();

            $lock = $this->conn->prepare("SELECT user_id, status FROM {$this->table} WHERE id = ? FOR UPDATE");
            $lock->execute([$clearanceId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new Exception("Clearance application not found.");
            }
            if ((int)$current['user_id'] === (int)$supervisorId) {
                throw new Exception("You cannot review your own application.");
            }
            $previousStatus = $current['status'];

            // Supervisor "rejection" means "revise and resubmit": move the
            // application to revision_required so the student can act on it.
            $newStatus = ($action === 'approved') ? 'ethics_review' : 'revision_required';

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET supervisor_approval_status = ?,
                    supervisor_approval_date = NOW(),
                    supervisor_comments = ?,
                    status = ?
                WHERE id = ? AND supervisor_id = ? AND user_id <> ?
                  AND supervisor_approval_status = 'pending' AND status = 'submitted'
            ");

            $stmt->execute([
                $action,
                $comments,
                $newStatus,
                $clearanceId,
                $supervisorId,
                $supervisorId
            ]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("This application is no longer awaiting your review.");
            }

            // Get clearance details
            $clearance = $this->getClearanceById($clearanceId);

            // Notify student
            $message = ($action === 'approved')
                ? "Your supervisor has approved your ethical clearance application. It's now under ethics committee review."
                : "Your supervisor has requested revisions to your ethical clearance application.";

            $this->createNotification(
                $clearanceId,
                $clearance['user_id'],
                'supervisor_' . $action,
                $message
            );

            // If approved, notify ethics committee
            if ($action === 'approved') {
                $this->notifyEthicsCommittee($clearanceId, 'Student clearance approved by supervisor, ready for ethics review.');
            }

            // Log action
            $this->logReviewAction(
                $clearanceId,
                $supervisorId,
                'supervisor_' . $action,
                $comments,
                $previousStatus,
                $newStatus
            );

            $this->conn->commit();
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e instanceof PDOException) {
                throw new Exception("Supervisor review failed: " . $e->getMessage());
            }
            throw $e;
        }

        // ===== EMAIL NOTIFICATIONS (after commit; never fail the review) =====
        try {
            $studentEmail = $clearance['student_email'] ?? null;
            $studentName  = $clearance['applicant_name'] ?? 'Student';
            if (empty($studentEmail)) {
                $u = $this->conn->prepare("SELECT email, COALESCE(full_name, username) AS name FROM users WHERE id = ?");
                $u->execute([$clearance['user_id']]);
                if ($row = $u->fetch(PDO::FETCH_ASSOC)) { $studentEmail = $row['email']; $studentName = $row['name']; }
            }
            $appNum = $clearance['application_number'] ?? '';
            $title  = $clearance['research_title'] ?? '';

            if ($studentEmail) {
                if ($action === 'approved') {
                    sendEmail($studentEmail, "Supervisor Approved - {$appNum}",
                        "Dear {$studentName},\n\nYour supervisor has approved your ethical clearance application.\n\nApplication: {$appNum}\nTitle: {$title}\n\nIt is now under Ethics Committee review. You will be notified of the outcome.\n\nBest regards,\nZCAS University Research Office");
                } else {
                    sendClearanceRevisionRequest($studentEmail, $studentName, $appNum, $title, $comments);
                }
            }
            if ($action === 'approved') {
                $admins = $this->conn->query("SELECT DISTINCT u.email FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE r.name IN ('admin', 'ethics_committee') AND u.status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($admins)) {
                    sendEthicsReviewRequest($admins, $studentName, $appNum, $title, true);
                }
            }
        } catch (Throwable $e) {
            error_log("Supervisor review email failed: " . $e->getMessage());
        }

        return true;
    }

    /**
     * Ethics committee approval/rejection
     */
    public function ethicsCommitteeReview($clearanceId, $reviewerId, $action, $comments = '', $expiryYears = 3) {
        if (!in_array($action, ['approved', 'rejected', 'revision_required'], true)) {
            throw new Exception("Invalid action.");
        }
        $expiryYears = (int)$expiryYears;
        if ($action === 'approved' && !in_array($expiryYears, self::EXPIRY_YEARS, true)) {
            throw new Exception("Invalid approval period.");
        }
        $comments = trim((string)$comments);
        if ($comments === '') {
            throw new Exception("Please add a comment with your vote.");
        }

        $outcome = null;
        $expiryDate = null;
        $combinedComments = '';
        $tally = ['approved' => 0, 'revision_required' => 0, 'rejected' => 0];

        try {
            $this->conn->beginTransaction();

            // Lock the application so two members voting at once can't both
            // "complete" the decision.
            $lock = $this->conn->prepare("
                SELECT user_id, status, supervisor_approval_status, review_type, committee_round
                FROM {$this->table} WHERE id = ? FOR UPDATE
            ");
            $lock->execute([$clearanceId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new Exception("Clearance application not found.");
            }
            if ((int)$current['user_id'] === (int)$reviewerId) {
                throw new Exception("You cannot review your own application.");
            }
            // Only active admins / Ethics Committee members may vote (checked
            // here too, not only on the page).
            $roleCheck = $this->conn->prepare("
                SELECT 1 FROM users u
                JOIN user_roles ur ON ur.user_id = u.id
                JOIN roles r ON r.id = ur.role_id
                WHERE u.id = ? AND u.status = 'active' AND r.name IN ('admin', 'ethics_committee')
                LIMIT 1
            ");
            $roleCheck->execute([$reviewerId]);
            if (!$roleCheck->fetchColumn()) {
                throw new Exception("Only Ethics Committee members and administrators can vote.");
            }
            if ($current['status'] !== 'ethics_review'
                || !in_array($current['supervisor_approval_status'], ['approved', 'not_required'], true)) {
                throw new Exception("This application is no longer awaiting ethics committee review.");
            }

            $round = (int)$current['committee_round'];
            $required = self::requiredVotes($current['review_type']);
            $previousStatus = $current['status'];

            // Record (or change) this member's vote for the current round.
            $existing = $this->conn->prepare("
                SELECT id FROM clearance_committee_votes
                WHERE clearance_id = ? AND reviewer_id = ? AND round = ?
            ");
            $existing->execute([$clearanceId, $reviewerId, $round]);
            $voteId = $existing->fetchColumn();
            $voteExpiry = ($action === 'approved') ? $expiryYears : null;
            if ($voteId) {
                $this->conn->prepare("
                    UPDATE clearance_committee_votes
                    SET decision = ?, comments = ?, expiry_years = ?, updated_at = NOW()
                    WHERE id = ?
                ")->execute([$action, $comments, $voteExpiry, $voteId]);
            } else {
                $this->conn->prepare("
                    INSERT INTO clearance_committee_votes
                        (clearance_id, reviewer_id, round, decision, comments, expiry_years)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([$clearanceId, $reviewerId, $round, $action, $comments, $voteExpiry]);
            }

            // Count this round's votes.
            $votes = $this->getVotes([$clearanceId])[$clearanceId] ?? [];
            $shortestApproval = null;
            foreach ($votes as $v) {
                if (isset($tally[$v['decision']])) {
                    $tally[$v['decision']]++;
                }
                if ($v['decision'] === 'approved' && $v['expiry_years'] !== null) {
                    $shortestApproval = $shortestApproval === null
                        ? (int)$v['expiry_years']
                        : min($shortestApproval, (int)$v['expiry_years']);
                }
            }

            if ($tally['approved'] >= $required) {
                $outcome = 'approved';
            } elseif ($tally['revision_required'] >= $required) {
                $outcome = 'revision_required';
            } elseif ($tally['rejected'] >= $required) {
                $outcome = 'rejected';
            }

            if ($outcome !== null) {
                // The applicant sees every member's comments from this round.
                $labels = ['approved' => 'Approve', 'revision_required' => 'Revisions', 'rejected' => 'Reject'];
                $parts = [];
                foreach ($votes as $v) {
                    $parts[] = $v['reviewer_name'] . ' (' . $labels[$v['decision']] . '): ' . $v['comments'];
                }
                $combinedComments = implode("\n\n", $parts);

                $years = $shortestApproval ?? 1;
                $approvalDate = ($outcome === 'approved') ? date('Y-m-d H:i:s') : null;
                $expiryDate = ($outcome === 'approved') ? date('Y-m-d', strtotime("+{$years} years")) : null;

                $stmt = $this->conn->prepare("
                    UPDATE {$this->table}
                    SET status = ?,
                        reviewer_id = ?,
                        reviewer_comments = ?,
                        ethics_review_date = NOW(),
                        approval_date = ?,
                        expiry_date = ?,
                        rejection_reason = ?
                    WHERE id = ? AND status = 'ethics_review'
                ");
                $stmt->execute([
                    $outcome,
                    $reviewerId,
                    $combinedComments,
                    $approvalDate,
                    $expiryDate,
                    ($outcome === 'rejected' ? $combinedComments : null),
                    $clearanceId,
                ]);
                if ($stmt->rowCount() === 0) {
                    throw new Exception("This application is no longer awaiting ethics committee review.");
                }

                $clearance = $this->getClearanceById($clearanceId);

                $messages = [
                    'approved' => 'Congratulations! Your ethical clearance has been approved.',
                    'rejected' => 'Your ethical clearance application has been rejected.',
                    'revision_required' => 'Your ethical clearance requires revisions before approval.'
                ];
                $this->createNotification($clearanceId, $clearance['user_id'], $outcome, $messages[$outcome]);

                $this->logReviewAction(
                    $clearanceId,
                    $reviewerId,
                    $outcome === 'revision_required' ? 'revision_requested' : 'ethics_' . $outcome,
                    $combinedComments,
                    $previousStatus,
                    $outcome
                );
            }

            $this->conn->commit();
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e instanceof PDOException) {
                throw new Exception("Ethics review failed: " . $e->getMessage());
            }
            throw $e;
        }

        // ===== EMAIL NOTIFICATIONS (only when a decision is reached; never fail the vote) =====
        if ($outcome !== null) {
            try {
                $applicantEmail = $clearance['student_email'] ?? $clearance['investigator_email'] ?? null;
                $applicantName  = $clearance['applicant_name'] ?? $clearance['investigator_name'] ?? 'Applicant';
                if (empty($applicantEmail)) {
                    $u = $this->conn->prepare("SELECT email, COALESCE(full_name, username) AS name FROM users WHERE id = ?");
                    $u->execute([$clearance['user_id']]);
                    if ($row = $u->fetch(PDO::FETCH_ASSOC)) { $applicantEmail = $row['email']; $applicantName = $row['name']; }
                }
                $appNum = $clearance['application_number'] ?? '';
                $title  = $clearance['research_title'] ?? '';

                if ($applicantEmail) {
                    if ($outcome === 'approved') {
                        sendClearanceApprovalNotification($applicantEmail, $applicantName, $appNum, $title, $expiryDate);
                    } elseif ($outcome === 'revision_required') {
                        sendClearanceRevisionRequest($applicantEmail, $applicantName, $appNum, $title, $combinedComments);
                    } else {
                        sendClearanceRejectionNotification($applicantEmail, $applicantName, $appNum, $title, $combinedComments);
                    }
                }
            } catch (Throwable $e) {
                error_log("Ethics review email failed: " . $e->getMessage());
            }
        }

        return [
            'decided'  => $outcome !== null,
            'outcome'  => $outcome,
            'tally'    => $tally,
            'required' => $required,
        ];
    }

    /**
     * Committee votes for the CURRENT round of each application, keyed by
     * clearance id: [id => [ [reviewer_id, reviewer_name, decision, comments,
     * expiry_years, updated_at], ... ], ...]
     */
    public function getVotes(array $clearanceIds) {
        $clearanceIds = array_values(array_unique(array_map('intval', $clearanceIds)));
        if (empty($clearanceIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($clearanceIds), '?'));
        $stmt = $this->conn->prepare("
            SELECT v.clearance_id, v.reviewer_id, v.decision, v.comments, v.expiry_years, v.updated_at,
                   COALESCE(NULLIF(u.full_name, ''), u.username, 'Former member') AS reviewer_name
            FROM clearance_committee_votes v
            JOIN {$this->table} ec ON ec.id = v.clearance_id AND v.round = ec.committee_round
            LEFT JOIN users u ON u.id = v.reviewer_id
            WHERE v.clearance_id IN ({$placeholders})
            ORDER BY v.updated_at ASC
        ");
        $stmt->execute($clearanceIds);
        $byClearance = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byClearance[(int)$row['clearance_id']][] = $row;
        }
        return $byClearance;
    }

    /**
     * How many active people can vote on applications: admins and Ethics
     * Committee members, not counting $excludeUserId (the applicant).
     */
    public function countEligibleReviewers($excludeUserId = 0) {
        $stmt = $this->conn->prepare("
            SELECT COUNT(DISTINCT u.id)
            FROM users u
            JOIN user_roles ur ON ur.user_id = u.id
            JOIN roles r ON r.id = ur.role_id
            WHERE r.name IN ('admin', 'ethics_committee')
              AND u.status = 'active'
              AND u.id <> ?
        ");
        $stmt->execute([(int)$excludeUserId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get clearances by user
     */
    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT ec.*,
                    u.username as applicant_name,
                    s.username as supervisor_name
                FROM {$this->table} ec
                LEFT JOIN users u ON ec.user_id = u.id
                LEFT JOIN users s ON ec.supervisor_id = s.id
                WHERE ec.user_id = ?
                ORDER BY ec.created_at DESC
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching clearances: " . $e->getMessage());
        }
    }

    /**
     * Get clearances for supervisor review
     */
    public function getBySupervisor($supervisorId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT ec.*,
                    u.username as student_name,
                    u.email as student_email
                FROM {$this->table} ec
                JOIN users u ON ec.user_id = u.id
                WHERE ec.supervisor_id = ?
                AND ec.supervisor_approval_status = 'pending'
                AND ec.status = 'submitted'
                ORDER BY ec.submission_date DESC
            ");
            $stmt->execute([$supervisorId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching clearances: " . $e->getMessage());
        }
    }

    /**
     * Get all clearances for ethics committee
     */
    public function getAllForReview($excludeUserId = null) {
        try {
            // revision_required items are with the applicant, not the committee.
            // $excludeUserId hides the reviewer's own applications.
            $stmt = $this->conn->prepare("
                SELECT ec.*,
                    u.username as applicant_name,
                    u.email as applicant_email,
                    s.username as supervisor_name
                FROM {$this->table} ec
                LEFT JOIN users u ON ec.user_id = u.id
                LEFT JOIN users s ON ec.supervisor_id = s.id
                WHERE ec.status = 'ethics_review'
                  AND ec.supervisor_approval_status IN ('approved', 'not_required')
                  AND ec.user_id <> ?
                ORDER BY ec.submission_date ASC
            ");
            $stmt->execute([(int)($excludeUserId ?? 0)]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching clearances: " . $e->getMessage());
        }
    }

    /**
     * Get clearance by ID
     */
    public function getClearanceById($id) {
        try {
            $stmt = $this->conn->prepare("
                SELECT ec.*,
                    u.username as applicant_name,
                    u.email as applicant_email,
                    s.username as supervisor_username
                FROM {$this->table} ec
                LEFT JOIN users u ON ec.user_id = u.id
                LEFT JOIN users s ON ec.supervisor_id = s.id
                WHERE ec.id = ?
            ");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching clearance: " . $e->getMessage());
        }
    }

    /**
     * Everything about one application for the "View full application" page,
     * with readable names for the applicant, supervisor and co-supervisors.
     */
    public function getFullDetails($id) {
        $stmt = $this->conn->prepare("
            SELECT ec.*,
                COALESCE(NULLIF(u.full_name, ''), u.username) AS applicant_display_name,
                u.email AS applicant_account_email,
                COALESCE(NULLIF(s.full_name, ''), s.username)   AS supervisor_display_name,
                s.email AS supervisor_account_email,
                COALESCE(NULLIF(c1.full_name, ''), c1.username) AS co_supervisor1_display_name,
                COALESCE(NULLIF(c2.full_name, ''), c2.username) AS co_supervisor2_display_name,
                COALESCE(NULLIF(r.full_name, ''), r.username)   AS reviewer_display_name
            FROM {$this->table} ec
            LEFT JOIN users u  ON ec.user_id = u.id
            LEFT JOIN users s  ON ec.supervisor_id = s.id
            LEFT JOIN users c1 ON ec.co_supervisor1_id = c1.id
            LEFT JOIN users c2 ON ec.co_supervisor2_id = c2.id
            LEFT JOIN users r  ON ec.reviewer_id = r.id
            WHERE ec.id = ?
        ");
        $stmt->execute([(int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Review history (oldest first) with the name of whoever acted. */
    public function getHistory($id) {
        $stmt = $this->conn->prepare("
            SELECT h.action, h.comments, h.previous_status, h.new_status, h.action_date,
                   COALESCE(NULLIF(u.full_name, ''), u.username) AS actor_name
            FROM clearance_review_history h
            LEFT JOIN users u ON u.id = h.reviewer_id
            WHERE h.clearance_id = ?
            ORDER BY h.action_date ASC, h.id ASC
        ");
        $stmt->execute([(int)$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Committee votes from EVERY round, newest round first. */
    public function getAllRoundsVotes($id) {
        $stmt = $this->conn->prepare("
            SELECT v.round, v.reviewer_id, v.decision, v.comments, v.expiry_years, v.updated_at,
                   COALESCE(NULLIF(u.full_name, ''), u.username, 'Former member') AS reviewer_name
            FROM clearance_committee_votes v
            LEFT JOIN users u ON u.id = v.reviewer_id
            WHERE v.clearance_id = ?
            ORDER BY v.round DESC, v.updated_at ASC
        ");
        $stmt->execute([(int)$id]);
        $byRound = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byRound[(int)$row['round']][] = $row;
        }
        return $byRound;
    }

    /**
     * Create notification
     */
    private function createNotification($clearanceId, $recipientId, $type, $message) {
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO clearance_notifications
                (clearance_id, recipient_id, notification_type, message)
                VALUES (?, ?, ?, ?)
            ");
            return $stmt->execute([$clearanceId, $recipientId, $type, $message]);
        } catch (PDOException $e) {
            error_log("Failed to create notification: " . $e->getMessage());
        }
    }

    /**
     * Notify the ethics committee (admins + Ethics Committee members)
     */
    private function notifyEthicsCommittee($clearanceId, $message) {
        try {
            $stmt = $this->conn->prepare("
                SELECT DISTINCT u.id
                FROM users u
                JOIN user_roles ur ON u.id = ur.user_id
                JOIN roles r ON ur.role_id = r.id
                WHERE r.name IN ('admin', 'ethics_committee') AND u.status = 'active'
            ");
            $stmt->execute();
            $admins = $stmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($admins as $adminId) {
                $this->createNotification($clearanceId, $adminId, 'ethics_review_started', $message);
            }
        } catch (PDOException $e) {
            error_log("Failed to notify ethics committee: " . $e->getMessage());
        }
    }

    /**
     * Log review action
     */
    private function logReviewAction($clearanceId, $reviewerId, $action, $comments, $previousStatus, $newStatus) {
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO clearance_review_history
                (clearance_id, reviewer_id, action, comments, previous_status, new_status)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            return $stmt->execute([
                $clearanceId,
                $reviewerId,
                $action,
                $comments,
                $previousStatus,
                $newStatus
            ]);
        } catch (PDOException $e) {
            error_log("Failed to log review action: " . $e->getMessage());
        }
    }

    /**
     * Get clearance statistics
     */
    public function getStatistics() {
        try {
            // BUG FIX: "pending" used to count status = 'submitted', but that
            // status means "awaiting the supervisor" (see supervisorReview()
            // above, which only promotes an application to 'ethics_review'
            // once the supervisor signs off). getAllForReview() — the actual
            // queue rendered on ethics_review.php right below this stat card —
            // pulls status = 'ethics_review' ('revision_required' items are
            // back with the applicant, not pending the committee). So the
            // "Pending Review" number must match the count of cards
            // actually shown on the page. Aligned the two.
            $stmt = $this->conn->prepare("
                SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'ethics_review' AND supervisor_approval_status IN ('approved', 'not_required') THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                    SUM(CASE WHEN user_type = 'student' THEN 1 ELSE 0 END) as student_apps,
                    SUM(CASE WHEN user_type = 'lecturer' THEN 1 ELSE 0 END) as lecturer_apps
                FROM {$this->table}
            ");
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching statistics: " . $e->getMessage());
        }
    }
}
?>