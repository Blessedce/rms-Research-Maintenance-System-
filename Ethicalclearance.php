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
            $this->logReviewAction($clearanceId, $data['user_id'], 'submitted', 'Application submitted');

            $this->conn->commit();

            return [
                'success' => true,
                'clearance_id' => $clearanceId,
                'application_number' => $appNumber
            ];

        } catch (PDOException $e) {
            $this->conn->rollBack();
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
            $this->logReviewAction($clearanceId, $data['user_id'], 'submitted', 'Application submitted');

            $this->conn->commit();

            return [
                'success' => true,
                'clearance_id' => $clearanceId,
                'application_number' => $appNumber
            ];

        } catch (PDOException $e) {
            $this->conn->rollBack();
            throw new Exception("Failed to submit clearance: " . $e->getMessage());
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

            $newStatus = ($action === 'approved') ? 'ethics_review' : 'submitted';

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET supervisor_approval_status = ?,
                    supervisor_approval_date = NOW(),
                    supervisor_comments = ?,
                    status = ?
                WHERE id = ? AND supervisor_id = ?
            ");

            $stmt->execute([
                $action,
                $comments,
                $newStatus,
                $clearanceId,
                $supervisorId
            ]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("Clearance not found or you are not the assigned supervisor.");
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
                $comments
            );

            $this->conn->commit();

            // ===== EMAIL NOTIFICATIONS (after commit) =====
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
                $admins = $this->conn->query("SELECT u.email FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE r.name = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($admins)) {
                    sendEthicsReviewRequest($admins, $studentName, $appNum, $title, true);
                }
            }

            return true;

        } catch (PDOException $e) {
            $this->conn->rollBack();
            throw new Exception("Supervisor review failed: " . $e->getMessage());
        }
    }

    /**
     * Ethics committee approval/rejection
     */
    public function ethicsCommitteeReview($clearanceId, $reviewerId, $action, $comments = '', $expiryYears = 3) {
        if (!in_array($action, ['approved', 'rejected', 'revision_required'])) {
            throw new Exception("Invalid action.");
        }

        try {
            $this->conn->beginTransaction();

            $approvalDate = ($action === 'approved') ? date('Y-m-d H:i:s') : null;
            $expiryDate = ($action === 'approved') ? date('Y-m-d', strtotime("+{$expiryYears} years")) : null;

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET status = ?,
                    reviewer_id = ?,
                    reviewer_comments = ?,
                    ethics_review_date = NOW(),
                    approval_date = ?,
                    expiry_date = ?,
                    rejection_reason = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $action,
                $reviewerId,
                $comments,
                $approvalDate,
                $expiryDate,
                ($action === 'rejected' ? $comments : null),
                $clearanceId
            ]);

            // Get clearance details
            $clearance = $this->getClearanceById($clearanceId);

            // Notify applicant
            $messages = [
                'approved' => 'Congratulations! Your ethical clearance has been approved.',
                'rejected' => 'Your ethical clearance application has been rejected.',
                'revision_required' => 'Your ethical clearance requires revisions before approval.'
            ];

            $this->createNotification(
                $clearanceId,
                $clearance['user_id'],
                $action,
                $messages[$action]
            );

            // Log action
            $this->logReviewAction(
                $clearanceId,
                $reviewerId,
                'ethics_' . $action,
                $comments
            );

            $this->conn->commit();

            // ===== EMAIL NOTIFICATIONS (after commit) =====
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
                if ($action === 'approved') {
                    sendClearanceApprovalNotification($applicantEmail, $applicantName, $appNum, $title, $expiryDate);
                } elseif ($action === 'revision_required') {
                    sendClearanceRevisionRequest($applicantEmail, $applicantName, $appNum, $title, $comments);
                } else {
                    sendClearanceRejectionNotification($applicantEmail, $applicantName, $appNum, $title, $comments);
                }
            }

            return true;

        } catch (PDOException $e) {
            $this->conn->rollBack();
            throw new Exception("Ethics review failed: " . $e->getMessage());
        }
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
    public function getAllForReview() {
        try {
            $stmt = $this->conn->prepare("
                SELECT ec.*,
                    u.username as applicant_name,
                    u.email as applicant_email,
                    s.username as supervisor_name
                FROM {$this->table} ec
                LEFT JOIN users u ON ec.user_id = u.id
                LEFT JOIN users s ON ec.supervisor_id = s.id
                WHERE ec.status IN ('ethics_review', 'revision_required')
                ORDER BY ec.submission_date ASC
            ");
            $stmt->execute();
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
     * Notify ethics committee (all admins)
     */
    private function notifyEthicsCommittee($clearanceId, $message) {
        try {
            $stmt = $this->conn->prepare("
                SELECT u.id
                FROM users u
                JOIN user_roles ur ON u.id = ur.user_id
                JOIN roles r ON ur.role_id = r.id
                WHERE r.name = 'admin'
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
    private function logReviewAction($clearanceId, $reviewerId, $action, $comments) {
        try {
            $clearance = $this->getClearanceById($clearanceId);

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
                $clearance['status'] ?? null,
                $action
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
            // pulls status IN ('ethics_review', 'revision_required'). So the
            // "Pending Review" number never matched the count of cards
            // actually shown on the page. Aligned the two.
            $stmt = $this->conn->prepare("
                SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN status IN ('ethics_review', 'revision_required') THEN 1 ELSE 0 END) as pending,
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