<?php
/**
 * Ethical Approval Letter — ZCAS University
 * Renders the official approval letter (print to PDF via browser)
 * Access: applicant, their supervisor/co-supervisors, or admin
 */
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';

requireLogin();

$clearanceId = (int)($_GET['id'] ?? 0);
if (!$clearanceId) die('Invalid request');

$stmt = $conn->prepare("
    SELECT ec.*, COALESCE(u.full_name, u.username) AS applicant_name, u.email AS applicant_email
    FROM ethical_clearances ec
    JOIN users u ON ec.user_id = u.id
    WHERE ec.id = ?
");
$stmt->execute([$clearanceId]);
$cl = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cl) die('Clearance not found');
if ($cl['status'] !== 'approved') die('Letter is only available for approved applications.');

// Authorization
$userId = $_SESSION['user_id'];
$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);
$isOwner = (int)$cl['user_id'] === (int)$userId;
$supervisorIds = array_filter([
    $cl['supervisor_id'] ?? null,
    $cl['co_supervisor1_id'] ?? null,
    $cl['co_supervisor2_id'] ?? null,
]);
$isSupervisor = in_array((int)$userId, array_map('intval', $supervisorIds), true);
if (!$isAdmin && !$isOwner && !$isSupervisor) die('Access denied');

// Serial number: YEAR/MONTH/paddedID (e.g. 2026/6/058)
$approvalTs = strtotime($cl['approval_date'] ?? 'now');
$serial = date('Y/n/', $approvalTs) . str_pad($cl['id'], 3, '0', STR_PAD_LEFT);

// Validity period
$approvalDateStr = date('jS F Y', $approvalTs);
$expiryTs = !empty($cl['expiry_date']) ? strtotime($cl['expiry_date']) : strtotime('+1 year', $approvalTs);
$years = max(1, round(($expiryTs - $approvalTs) / (365 * 86400)));
$periodLabel = $years == 1 ? 'One Year' : $years . ' Years';

// Applicant ID: student_id or user id
$applicantId = $cl['student_id'] ?: ('U' . $cl['user_id']);
$applicantName = $cl['user_type'] === 'lecturer'
    ? ($cl['investigator_name'] ?? $cl['applicant_name'])
    : $cl['applicant_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Ethical Approval — <?php echo htmlspecialchars($serial); ?></title>
<link rel="stylesheet" href="CSS/approval-letter.css">
</head>
<body>
    <div class="toolbar">
        <a href="javascript:history.back()" class="btn btn-back">← Back</a>
        <button class="btn btn-print" onclick="window.print()">🖨️ Print / Save as PDF</button>
    </div>

    <div class="letter">
        <div class="letterhead">
            <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCAS University" onerror="this.style.display='none'">
            <h1>ZCAS UNIVERSITY</h1>
            <p>Directorate of Research and Innovation — Ethics Review Committee</p>
        </div>

        <div class="serial">Serial no: <strong><?php echo htmlspecialchars($serial); ?></strong></div>

        <div class="doc-title">ETHICAL APPROVAL</div>

        <div class="meta">
            <div><strong>Researcher's name:</strong> <?php echo htmlspecialchars($applicantName); ?>
                 &nbsp;&nbsp;&nbsp;<strong style="min-width:auto;">ID:</strong> <?php echo htmlspecialchars($applicantId); ?></div>
            <div><strong>Title of research:</strong> <?php echo htmlspecialchars($cl['research_title']); ?></div>
        </div>

        <p class="body-text">Dear Sir/Madam,</p>

        <p class="body-text">
            Thank you for applying for research ethics clearance by ZCAS University Ethics Review
            Committee for the above-mentioned research title.
        </p>

        <p class="body-text">
            Your application has been approved. You should ensure that the research project adheres
            to the ZCAS University Ethics Policy and applicable national legislation (NHRA), the
            professional code of conduct relevant to your specific field of study and adhere to the
            professional ethics of the institution. Uphold ethics in data collection, processing and
            ensure that the participants are protected.
        </p>

        <p class="body-text">
            This ethics approval is granted for the period of <strong><?php echo $periodLabel; ?></strong>
            from <strong><?php echo $approvalDateStr; ?></strong> and on condition that the researcher
            will conduct the study according to the methods and procedures set out in the approved
            proposal. No field work activities may continue after the expiry date
            (<strong><?php echo date('jS F Y', $expiryTs); ?></strong>), unless this approval is renewed.
        </p>

        <div class="signature">
            <p>Regards,</p>
            <div class="sig-line"></div>
            <div class="name">Prof. Dewin Sikalumbi</div>
            <div>Director – Research and Innovation</div>
        </div>

        <div class="stamp-area">OFFICIAL<br>STAMP</div>
    </div>
</body>
</html>
