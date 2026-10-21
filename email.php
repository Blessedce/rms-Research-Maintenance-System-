<?php
/**
 * Email Helper - ZCAS University RMS
 * Configured for Office365 SMTP
 *
 * SMTP Settings:
 * - Server: smtp.office365.com
 * - Port: 587
 * - Security: TLS
 * - From: info.support@zcasu.edu.zm
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/env.php';

/**
 * Base URL used for links in outgoing emails. Taken from configuration
 * (APP_URL) instead of the request's Host header, which is attacker
 * controlled and would let a forged Host poison links in emails.
 */
function appBaseUrl() {
    return rtrim((string)env('APP_URL', 'https://rms.zcasu.edu.zm'), '/');
}

/**
 * Send email via Office365 SMTP
 *
 * @param string $to Recipient email address
 * @param string $subject Email subject
 * @param string $message Email body (plain text or HTML)
 * @param string $fromName Sender name (default: ZCAS University RMS)
 * @param bool $isHtml Whether message is HTML (default: false)
 * @return bool True on success, false on failure
 */
function sendEmail($to, $subject, $message, $fromName = 'ZCAS University RMS', $isHtml = false) {
    require_once __DIR__ . '/vendor/autoload.php';
    require_once __DIR__ . '/env.php';

    $mail = new PHPMailer(true);

    try {
        // Server settings
        // SECURITY: the SMTP account and its password used to be hardcoded
        // literals here (a real mailbox password, committed to source).
        // They now come from environment variables — see env.php and
        // .env.example.
        $smtpUsername = env('SMTP_USERNAME');
        $mail->isSMTP();
        $mail->Host = env('SMTP_HOST', 'smtp.office365.com');
        $mail->SMTPAuth = true;
        $mail->AuthType = 'LOGIN';
        $mail->Username = $smtpUsername;
        $mail->Password = env('SMTP_PASSWORD');
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int)env('SMTP_PORT', '587');

        // Sender
        $mail->setFrom($smtpUsername, $fromName);
        $mail->addReplyTo($smtpUsername, $fromName);

        // Recipient
        $mail->addAddress($to);

        // Content
        $mail->isHTML($isHtml);
        $mail->Subject = $subject;
        $mail->Body = $message;

        // If HTML, also set plain text version
        if ($isHtml) {
            $mail->AltBody = strip_tags($message);
        }

        $mail->send();

        // Log success
        error_log("Email sent successfully to: $to - Subject: $subject");

        return true;

    } catch (Exception $e) {
        // Log error
        error_log("Email sending failed to $to: {$mail->ErrorInfo}");
        return false;
    }
}

/**
 * Send email to multiple recipients
 *
 * @param array $recipients Array of email addresses
 * @param string $subject Email subject
 * @param string $message Email body
 * @param string $fromName Sender name
 * @param bool $isHtml Whether message is HTML
 * @return array Array with 'success' count and 'failed' array
 */
function sendBulkEmail($recipients, $subject, $message, $fromName = 'ZCAS University RMS', $isHtml = false) {
    $results = [
        'success' => 0,
        'failed' => []
    ];

    foreach ($recipients as $email) {
        if (sendEmail($email, $subject, $message, $fromName, $isHtml)) {
            $results['success']++;
        } else {
            $results['failed'][] = $email;
        }
    }

    return $results;
}

/**
 * Send account creation notification
 */
function sendAccountCreationEmail($userEmail, $userName, $userType) {
    $subject = "Account Created - ZCAS University RMS";

    $message = "
Dear $userName,

Welcome to ZCAS University Research Management System!

Your account has been successfully created and is now pending approval by our administrators.

Account Details:
- Email: $userEmail
- Account Type: " . ucfirst($userType) . "

You will receive an email notification once your account has been approved. This typically takes 1-2 business days.

If you have any questions, please contact the Research Office at info.support@zcasu.edu.zm

Best regards,
ZCAS University Research Office
";

    return sendEmail($userEmail, $subject, $message);
}

/**
 * Send account approval notification
 */
function sendAccountApprovalEmail($userEmail, $userName, $username) {
    $subject = "Account Approved - ZCAS University RMS";

    $message = "
Dear $userName,

Great news! Your ZCAS University RMS account has been approved.

You can now login at: " . appBaseUrl() . "/login.php

Login Details:
- Username: $username
- Email: $userEmail

Welcome to the Research Management System!

If you have any questions, please contact us at info.support@zcasu.edu.zm

Best regards,
ZCAS University Research Office
";

    return sendEmail($userEmail, $subject, $message);
}

/**
 * Send admin approval request
 */
function sendAdminApprovalRequest($adminEmails, $userName, $userEmail, $userType, $studentId = null, $programme = null) {
    $subject = "New Account Pending Approval - $userName";

    $message = "
Dear Administrator,

A new user has registered and requires approval.

User Details:
- Name: $userName
- Email: $userEmail
- Account Type: " . ucfirst($userType);

    if ($studentId) {
        $message .= "
- Student ID: $studentId";
    }

    if ($programme) {
        $message .= "
- Programme: $programme";
    }

    $message .= "

Please review and approve this account in the admin panel:
" . appBaseUrl() . "/users.php?filter=pending

Best regards,
ZCAS RMS System
";

    return sendBulkEmail($adminEmails, $subject, $message);
}

/**
 * Send supervisor notification for new student
 */
function sendSupervisorNotification($supervisorEmail, $supervisorName, $studentName, $studentId, $programme, $studentEmail) {
    $subject = "New External Student Assigned - $studentName";

    $message = "
Dear $supervisorName,

A new external student has registered and selected you as their supervisor.

Student Details:
- Name: $studentName
- Student ID: $studentId
- Programme: $programme
- Email: $studentEmail

The account is currently pending admin approval. You will be able to supervise their research once the account is approved.

If you have any questions, please contact the Research Office at info.support@zcasu.edu.zm

Best regards,
ZCAS University Research Office
";

    return sendEmail($supervisorEmail, $subject, $message);
}

/**
 * Send clearance submission notification to student
 */
function sendClearanceSubmissionConfirmation($studentEmail, $studentName, $applicationNumber, $researchTitle) {
    $subject = "Ethical Clearance Submitted - $applicationNumber";

    $message = "
Dear $studentName,

Your ethical clearance application has been successfully submitted.

Application Details:
- Application Number: $applicationNumber
- Research Title: $researchTitle
- Status: Pending Supervisor Review

Your supervisor has been notified to review your application. You will receive updates as your application progresses through the review process.

You can track your application status at:
" . appBaseUrl() . "/my_clearances.php

Best regards,
ZCAS University Research Office
";

    return sendEmail($studentEmail, $subject, $message);
}

/**
 * Send clearance review request to supervisor
 */
function sendSupervisorReviewRequest($supervisorEmail, $supervisorName, $studentName, $applicationNumber, $researchTitle) {
    $subject = "Clearance Review Required - $applicationNumber";

    $message = "
Dear $supervisorName,

A new ethical clearance application has been submitted for your review.

Application Details:
- Application Number: $applicationNumber
- Student: $studentName
- Research Title: $researchTitle

Please review the application at:
" . appBaseUrl() . "/supervisor_review.php

Best regards,
ZCAS University Research Office
";

    return sendEmail($supervisorEmail, $subject, $message);
}

/**
 * Send clearance review request to ethics committee
 */
function sendEthicsReviewRequest($adminEmails, $applicantName, $applicationNumber, $researchTitle, $isStudent) {
    $subject = "Ethical Clearance for Review - $applicationNumber";

    $applicantType = $isStudent ? "Student" : "Lecturer/Staff";

    $message = "
Dear Ethics Committee Member,

A new ethical clearance application has been submitted for committee review.

Application Details:
- Application Number: $applicationNumber
- Applicant: $applicantName ($applicantType)
- Research Title: $researchTitle

Please review the application at:
" . appBaseUrl() . "/ethics_review.php

Best regards,
ZCAS University Research Office
";

    return sendBulkEmail($adminEmails, $subject, $message);
}

/**
 * Send clearance approval notification
 */
function sendClearanceApprovalNotification($applicantEmail, $applicantName, $applicationNumber, $researchTitle, $expiryDate) {
    $subject = "Ethical Clearance Approved - $applicationNumber";

    $message = "
Dear $applicantName,

Congratulations! Your ethical clearance application has been approved.

Application Details:
- Application Number: $applicationNumber
- Research Title: $researchTitle
- Approval Date: " . date('Y-m-d') . "
- Expiry Date: $expiryDate

You can download your approval certificate at:
" . appBaseUrl() . "/my_clearances.php

Please ensure you conduct your research in accordance with the approved protocol.

Best regards,
ZCAS University Research Office
";

    return sendEmail($applicantEmail, $subject, $message);
}

/**
 * Send clearance revision request notification
 */
function sendClearanceRevisionRequest($applicantEmail, $applicantName, $applicationNumber, $researchTitle, $comments) {
    $subject = "Clearance Revision Required - $applicationNumber";

    $message = "
Dear $applicantName,

Your ethical clearance application requires revision.

Application Details:
- Application Number: $applicationNumber
- Research Title: $researchTitle
- Status: Needs Revision

Review Comments:
$comments

Please revise your application and resubmit at:
" . appBaseUrl() . "/my_clearances.php

Best regards,
ZCAS University Research Office
";

    return sendEmail($applicantEmail, $subject, $message);
}

/**
 * Send clearance rejection notification
 */
function sendClearanceRejectionNotification($applicantEmail, $applicantName, $applicationNumber, $researchTitle, $reason) {
    $subject = "Ethical Clearance Not Approved - $applicationNumber";

    $message = "
Dear $applicantName,

We regret to inform you that your ethical clearance application has not been approved.

Application Details:
- Application Number: $applicationNumber
- Research Title: $researchTitle
- Status: Rejected

Reason:
$reason

If you have any questions or would like to discuss this decision, please contact the Research Office at info.support@zcasu.edu.zm

Best regards,
ZCAS University Research Office
";

    return sendEmail($applicantEmail, $subject, $message);
}

/**
 * Test email configuration
 */
function testEmailConfiguration($testRecipient) {
    $subject = "ZCAS RMS Email System Test";
    $message = "
This is a test email from ZCAS University Research Management System.

If you receive this email, your email configuration is working correctly!

SMTP Configuration:
- Server: smtp.office365.com
- Port: 587
- Security: TLS
- From: info.support@zcasu.edu.zm

Test Time: " . date('Y-m-d H:i:s') . "

Best regards,
ZCAS RMS System
";

    return sendEmail($testRecipient, $subject, $message);
}
?>