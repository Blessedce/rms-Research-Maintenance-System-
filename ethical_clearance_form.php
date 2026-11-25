<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Ethicalclearance.php';
require_once 'auth.php';
require_once 'FileUpload.php';
require_once 'email.php';
require_once 'user.php';

requireLogin();

$error = "";
$success = "";
$userType = $_SESSION['user_type'];
$userId = $_SESSION['user_id'];

// Get user info with proper SIS data handling
$userObj = new User($conn);
$user = $userObj->getUserById($userId);

// For students, ensure we have SIS data
if ($userType === 'student') {
    // If student_id not in users table, try to get from session (SIS login)
    if (empty($user['student_id']) && isset($_SESSION['sis_user_id'])) {
        $user['student_id'] = $_SESSION['sis_user_id'];
    }

    // If programme not in users table, try session or set default
    if (empty($user['programme'])) {
        $user['programme'] = $_SESSION['sis_programme'] ?? 'Not specified';
    }

    // Student email
    if (empty($user['email'])) {
        $user['email'] = $_SESSION['email'] ?? '';
    }
}

$clearanceObj = new EthicalClearance($conn);

// Get supervisors for student form (same eligibility rule the model enforces)
$supervisors = [];
if ($userType === 'student') {
    $supervisors = $clearanceObj->getEligibleSupervisors($userId);
}

// ===== REVISE & RESUBMIT =====
// Only the applicant's own application in 'revision_required' can be
// resubmitted, and only through the same (student/lecturer) form it used.
$resubmitId = (int)($_POST['resubmit_id'] ?? $_GET['resubmit'] ?? 0);
$existing = false;
if ($resubmitId > 0) {
    $existing = $clearanceObj->getResubmittable($resubmitId, $userId);
    $expectedType = ($userType === 'student') ? 'student' : 'lecturer';
    if (!$existing || $existing['user_type'] !== $expectedType) {
        setFlashMessage("That application cannot be revised. Only your own applications marked 'Needs Revision' can be resubmitted.", "error");
        header('Location: my_clearances.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception("Invalid security token");
        }

        $reviewType = $_POST['review_type'] ?? 'normal';
        if (!in_array($reviewType, EthicalClearance::REVIEW_TYPES, true)) {
            throw new Exception("Invalid review type selected.");
        }

        if ($userType === 'student'
            && !$clearanceObj->isEligibleSupervisor((int)($_POST['supervisor_id'] ?? 0), $userId)) {
            throw new Exception("Please select a valid supervisor from the list. Supervisors must be active lecturers or administrators, and you cannot select yourself.");
        }

        // Common fields - make budget fields truly optional
        $data = [
            'user_id' => $userId,
            'research_title' => sanitizeInput($_POST['research_title']),
            'research_summary' => sanitizeInput($_POST['research_summary']),
            'benefits_participants' => sanitizeInput($_POST['benefits_participants'] ?? ''),
            'risks_participants' => sanitizeInput($_POST['risks_participants'] ?? ''),
            'benefits_community' => sanitizeInput($_POST['benefits_community'] ?? ''),
            'has_financial_support' => isset($_POST['has_financial_support']) ? 1 : 0,
            'sponsor_name' => !empty($_POST['sponsor_name']) ? sanitizeInput($_POST['sponsor_name']) : null,
            'budget_amount' => !empty($_POST['budget_amount']) ? floatval($_POST['budget_amount']) : null,
            'budget_details' => !empty($_POST['budget_details']) ? sanitizeInput($_POST['budget_details']) : null,
            'review_type' => $reviewType
        ];

        // ===== FILE UPLOADS (Proof of Payment + Research Attachment) =====
        $uploadKey = 'u' . $userId . '_' . date('YmdHis');

        // When resubmitting, new files are optional: the existing ones are kept.
        $noFile = fn($f) => !isset($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE;
        $paymentUpload = ['success' => true, 'path' => null, 'filename' => null];
        $researchUpload = ['success' => true, 'path' => null, 'filename' => null];

        if (!$existing || !$noFile($_FILES['proof_of_payment'] ?? null)) {
            $paymentUpload = uploadClearanceFile($_FILES['proof_of_payment'] ?? null, 'payment', $uploadKey);
            if (!$paymentUpload['success']) {
                throw new Exception("Proof of Payment: " . $paymentUpload['error']);
            }
        }

        if (!$existing || !$noFile($_FILES['research_attachment'] ?? null)) {
            $researchUpload = uploadClearanceFile($_FILES['research_attachment'] ?? null, 'research', $uploadKey);
            if (!$researchUpload['success']) {
                deleteClearanceFile($paymentUpload['path']);
                throw new Exception("Research Attachment: " . $researchUpload['error']);
            }
        }

        $data['proof_of_payment']             = $paymentUpload['path'];
        $data['proof_of_payment_filename']    = $paymentUpload['filename'];
        $data['research_attachment']          = $researchUpload['path'];
        $data['research_attachment_filename'] = $researchUpload['filename'];

        if ($userType === 'student') {
            // Student-specific fields with SIS fallback
            $data['student_id'] = !empty($user['student_id']) ? $user['student_id'] : $_SESSION['sis_user_id'] ?? null;
            $data['programme'] = !empty($user['programme']) ? $user['programme'] : $_SESSION['sis_programme'] ?? 'Not specified';
            $data['student_email'] = $user['email'];
            $data['supervisor_id'] = (int)$_POST['supervisor_id'];

            // Get supervisor details
            $supStmt = $conn->prepare("SELECT username, email, qualifications FROM users WHERE id = ?");
            $supStmt->execute([$data['supervisor_id']]);
            $supervisor = $supStmt->fetch(PDO::FETCH_ASSOC);

            if ($supervisor) {
                $data['supervisor_name'] = $supervisor['username'];
                $data['supervisor_email'] = $supervisor['email'];
                $data['supervisor_qualifications'] = $supervisor['qualifications'];
            }

            try {
                $result = $existing
                    ? $clearanceObj->resubmitClearance($existing['id'], $data)
                    : $clearanceObj->submitStudentClearance($data);
            } catch (Exception $e) {
                deleteClearanceFile($paymentUpload['path']);
                deleteClearanceFile($researchUpload['path']);
                throw $e;
            }
        } else {
            // Lecturer-specific fields
            $data['investigator_name'] = sanitizeInput($_POST['investigator_name']);
            $data['investigator_qualifications'] = sanitizeInput($_POST['investigator_qualifications'] ?? '');
            $data['investigator_address'] = sanitizeInput($_POST['investigator_address'] ?? '');
            $data['investigator_email'] = $user['email'];
            $data['investigator_nationality'] = sanitizeInput($_POST['investigator_nationality'] ?? '');

            try {
                $result = $existing
                    ? $clearanceObj->resubmitClearance($existing['id'], $data)
                    : $clearanceObj->submitLecturerClearance($data);
            } catch (Exception $e) {
                deleteClearanceFile($paymentUpload['path']);
                deleteClearanceFile($researchUpload['path']);
                throw $e;
            }
        }

        if ($result['success']) {
            logAudit($conn, $existing ? 'CLEARANCE_RESUBMITTED' : 'CLEARANCE_SUBMITTED', 'ethical_clearances', $result['clearance_id']);

            // Replaced attachments: remove the superseded files
            if ($existing) {
                deleteClearanceFile($result['old_proof_of_payment'] ?? null);
                deleteClearanceFile($result['old_research_attachment'] ?? null);
            }

            // Send email notification
            try {
                sendClearanceSubmissionEmail($data, $result['application_number'], $userType);
            } catch (Exception $e) {
                // Log email error but don't fail the submission
                error_log("Email notification failed: " . $e->getMessage());
            }

            setFlashMessage($existing
                ? "Ethical clearance application revised and resubmitted successfully! Application #: {$result['application_number']}"
                : "Ethical clearance application submitted successfully! Application #: {$result['application_number']}", "success");
            header('Location: my_clearances.php');
            exit;
        }

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Values used to (re)fill the form: what was just POSTed, or the
// application being revised. Stored values were HTML-escaped on input, so
// decode them here (they are re-escaped on output below).
$form = $_POST;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $existing) {
    foreach ($existing as $k => $v) {
        if (is_string($v)) {
            $form[$k] = html_entity_decode($v, ENT_QUOTES, 'UTF-8');
        } elseif (is_scalar($v)) {
            $form[$k] = (string)$v;
        }
    }
    if (empty($existing['has_financial_support'])) {
        unset($form['has_financial_support']);
    }
}
$selectedSupervisorId = $form['supervisor_id'] ?? ($user['supervisor_id'] ?? null);

/**
 * Send email notification after clearance submission
 */
function sendClearanceSubmissionEmail($data, $appNumber, $userType) {
    global $conn;
    if ($userType === 'student') {
        $email = $data['student_email'] ?? ($_SESSION['email'] ?? null);
        $name  = $_SESSION['sis_full_name'] ?? $_SESSION['username'] ?? 'Student';
        if ($email) sendClearanceSubmissionConfirmation($email, $name, $appNumber, $data['research_title']);
        if (!empty($data['supervisor_email'])) {
            sendSupervisorReviewRequest($data['supervisor_email'], $data['supervisor_name'] ?? 'Supervisor', $name, $appNumber, $data['research_title']);
        }
    } else {
        $email = $data['investigator_email'] ?? null;
        $name  = $data['investigator_name'] ?? 'Colleague';
        if ($email) sendClearanceSubmissionConfirmation($email, $name, $appNumber, $data['research_title']);
        $admins = $conn->query("SELECT DISTINCT u.email FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE r.name IN ('admin', 'ethics_committee') AND u.status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($admins)) sendEthicsReviewRequest($admins, $name, $appNumber, $data['research_title'], false);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Ethical Clearance - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/ethical-clearance-form.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Ethical Clearance Application</h1>
            <div class="badge">
                <?php echo $userType === 'student' ? 'Student Application' : 'Staff/Lecturer Application'; ?>
            </div>
            <p style="margin-top: 10px; opacity: 0.9;">
                Applicant: <?php echo htmlspecialchars($user['username']); ?>
                (<?php echo htmlspecialchars($user['email']); ?>)
            </p>
        </div>

        <div class="form-container">
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <strong>⚠️</strong>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($existing): ?>
                <div class="info-box" style="margin-bottom: 20px;">
                    <strong>Revising application <?php echo htmlspecialchars($existing['application_number']); ?>.</strong>
                    Update your application to address the reviewer's comments and resubmit it.
                    Uploading new attachments is optional; your existing files are kept if you leave them empty.
                    <?php if (!empty($existing['supervisor_comments'])): ?>
                        <br><strong>Supervisor comments:</strong> <?php echo nl2br(htmlspecialchars($existing['supervisor_comments'])); ?>
                    <?php endif; ?>
                    <?php if (!empty($existing['reviewer_comments'])): ?>
                        <br><strong>Ethics Committee comments:</strong> <?php echo nl2br(htmlspecialchars($existing['reviewer_comments'])); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <?php if ($existing): ?>
                    <input type="hidden" name="resubmit_id" value="<?php echo (int)$existing['id']; ?>">
                <?php endif; ?>

                <!-- Research Details -->
                <div class="form-section">
                    <h2>1. Research Details</h2>

                    <div class="form-group">
                        <label for="research_title">Title of Study <span class="required">*</span></label>
                        <input type="text" id="research_title" name="research_title" required
                            value="<?php echo htmlspecialchars($form['research_title'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="research_summary">Research Summary <span class="required">*</span></label>
                        <textarea id="research_summary" name="research_summary" required
                            placeholder="Provide background, aims, objectives, participants, and research methods. Avoid technical jargon."><?php echo htmlspecialchars($form['research_summary'] ?? ''); ?></textarea>
                        <div class="info-box">
                            Include: Background, aims/objectives, participants, research methods. Maximum 10 pages if attaching proposal.
                        </div>
                    </div>
                </div>

                <?php if ($userType === 'student'): ?>
                <!-- Student Information -->
                <div class="form-section">
                    <h2>2. Student & Supervisor Information</h2>

                    <div class="two-col">
                        <div class="form-group">
                            <label>Student ID</label>
                            <input type="text" value="<?php echo htmlspecialchars($user['student_id'] ?? 'Not available'); ?>" readonly>
                            <?php if (empty($user['student_id'])): ?>
                                <div class="info-box" style="margin-top: 10px;">
                                    Student ID from SIS: <?php echo htmlspecialchars($_SESSION['sis_user_id'] ?? 'Not available'); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label>Programme</label>
                            <input type="text" value="<?php echo htmlspecialchars($user['programme'] ?? $_SESSION['sis_programme'] ?? 'Not specified'); ?>" readonly>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="supervisor_id">Select Supervisor <span class="required">*</span></label>
                        <select id="supervisor_id" name="supervisor_id" required>
                            <option value="">-- Select Your Supervisor --</option>
                            <?php foreach ($supervisors as $sup): ?>
                                <option value="<?php echo $sup['id']; ?>"
                                    <?php echo ($selectedSupervisorId == $sup['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sup['username']); ?>
                                    <?php if ($sup['qualifications']): ?>
                                        - <?php echo htmlspecialchars($sup['qualifications']); ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php else: ?>
                <!-- Lecturer Information -->
                <div class="form-section">
                    <h2>2. Principal Investigator Information</h2>

                    <div class="form-group">
                        <label for="investigator_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="investigator_name" name="investigator_name" required
                            value="<?php echo htmlspecialchars($form['investigator_name'] ?? $user['username']); ?>">
                    </div>

                    <div class="two-col">
                        <div class="form-group">
                            <label for="investigator_qualifications">Qualifications</label>
                            <input type="text" id="investigator_qualifications" name="investigator_qualifications"
                                value="<?php echo htmlspecialchars($form['investigator_qualifications'] ?? $user['qualifications'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="investigator_nationality">Nationality</label>
                            <input type="text" id="investigator_nationality" name="investigator_nationality"
                                value="<?php echo htmlspecialchars($form['investigator_nationality'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="investigator_address">Institutional Address</label>
                        <textarea id="investigator_address" name="investigator_address"><?php echo htmlspecialchars($form['investigator_address'] ?? ''); ?></textarea>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Benefits & Risks -->
                <div class="form-section">
                    <h2>3. Benefits & Risks</h2>

                    <div class="form-group">
                        <label for="benefits_participants">Benefits to Participants</label>
                        <textarea id="benefits_participants" name="benefits_participants"><?php echo htmlspecialchars($form['benefits_participants'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="risks_participants">Risks to Participants</label>
                        <textarea id="risks_participants" name="risks_participants"><?php echo htmlspecialchars($form['risks_participants'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="benefits_community">Benefits to Community/Society</label>
                        <textarea id="benefits_community" name="benefits_community"><?php echo htmlspecialchars($form['benefits_community'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- Budget & Funding (OPTIONAL) -->
                <div class="form-section">
                    <h2>4. Budget & Funding <span style="color: #666; font-size: 14px; font-weight: normal;">(Optional)</span></h2>

                    <div class="checkbox-group">
                        <input type="checkbox" id="has_financial_support" name="has_financial_support"
                            <?php echo isset($form['has_financial_support']) ? 'checked' : ''; ?>
                            onchange="document.getElementById('funding-details').classList.toggle('show')">
                        <label for="has_financial_support">This research has external financial support</label>
                    </div>

                    <div id="funding-details" class="conditional-fields <?php echo isset($form['has_financial_support']) ? 'show' : ''; ?>">
                        <div class="form-group">
                            <label for="sponsor_name">Sponsor/Funding Agency</label>
                            <input type="text" id="sponsor_name" name="sponsor_name"
                                value="<?php echo htmlspecialchars($form['sponsor_name'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="budget_amount">Budget Amount (ZMW)</label>
                            <input type="number" id="budget_amount" name="budget_amount" step="0.01"
                                value="<?php echo htmlspecialchars($form['budget_amount'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="budget_details">Budget Breakdown</label>
                            <textarea id="budget_details" name="budget_details"><?php echo htmlspecialchars($form['budget_details'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Review Type -->
                <div class="form-section">
                    <h2>5. Review Type</h2>

                    <div class="form-group">
                        <label for="review_type">Type of Review Requested</label>
                        <select id="review_type" name="review_type">
                            <?php $selectedReviewType = $form['review_type'] ?? 'normal'; ?>
                            <option value="normal" <?php echo $selectedReviewType === 'normal' ? 'selected' : ''; ?>>Normal Review</option>
                            <option value="expedited" <?php echo $selectedReviewType === 'expedited' ? 'selected' : ''; ?>>Expedited Review</option>
                            <option value="full_board" <?php echo $selectedReviewType === 'full_board' ? 'selected' : ''; ?>>Full Board Review</option>
                        </select>
                        <div class="info-box">
                            <strong>Normal Review:</strong> Standard review process (4-6 weeks)<br>
                            <strong>Expedited Review:</strong> For minimal risk research (2-3 weeks)<br>
                            <strong>Full Board Review:</strong> For high-risk or complex studies (6-8 weeks)
                        </div>
                    </div>
                </div>

                <!-- Required Attachments -->
                <div class="form-section">
                    <h2>6. Required Attachments</h2>

                    <div class="form-group">
                        <label for="proof_of_payment">
                            Proof of Payment <?php if (!$existing): ?><span style="color:#dc3545;">*</span><?php endif; ?>
                        </label>
                        <input type="file" id="proof_of_payment" name="proof_of_payment"
                               accept=".pdf,application/pdf" <?php echo $existing ? '' : 'required'; ?>
                               style="padding:12px;border:2px dashed #ccc;border-radius:8px;width:100%;cursor:pointer;background:#f9f9f9;">
                        <div class="info-box">
                            PDF only, maximum 5MB. Attach your payment receipt for the ethical clearance processing fee.
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="research_attachment">
                            Research Proposal / Attachment <?php if (!$existing): ?><span style="color:#dc3545;">*</span><?php endif; ?>
                        </label>
                        <input type="file" id="research_attachment" name="research_attachment"
                               accept=".pdf,.doc,.docx" <?php echo $existing ? '' : 'required'; ?>
                               style="padding:12px;border:2px dashed #ccc;border-radius:8px;width:100%;cursor:pointer;background:#f9f9f9;">
                        <div class="info-box">
                            PDF or Word document (.pdf, .doc, .docx), maximum 20MB.
                            Should include: background, aims, objectives, methodology, and participant details. Maximum 10 pages.
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-submit"><?php echo $existing ? 'Resubmit Application' : 'Submit Application'; ?></button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
