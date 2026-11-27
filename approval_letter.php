<?php
/**
 * Ethical Approval Letter — ZCAS University
 * Renders the official approval letter (print to PDF via browser)
 * Access: applicant, their supervisor/co-supervisors, ethics reviewers, or admin.
 * Signed by whoever was Director on the approval date (letter_signatories).
 * Admins can preview a sample letter for any signatory: ?preview_signatory=ID
 */
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';
require_once 'LetterSignatory.php';

requireLogin();

$signatories = new LetterSignatory($conn);
$previewId = (int)($_GET['preview_signatory'] ?? 0);

if ($previewId) {
    // ---- Admin preview with sample data (no real application) ----
    requireAdmin();
    $signatory = $signatories->find($previewId);
    if (!$signatory) die('Signatory not found');
    $sampleDate = max(date('Y-m-d'), $signatory['effective_from']);
    $cl = [
        'id' => 0, 'user_id' => 0, 'user_type' => 'student', 'student_id' => '202400000',
        'applicant_name' => 'Sample Researcher', 'investigator_name' => null,
        'research_title' => 'Sample research title (preview only)',
        'approval_date' => $sampleDate . ' 09:00:00',
        'expiry_date' => date('Y-m-d', strtotime($sampleDate . ' +1 year')),
    ];
    $isPreview = true;
} else {
    $isPreview = false;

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
$isAdmin = isAdmin();
$isOwner = (int)$cl['user_id'] === (int)$userId;
$supervisorIds = array_filter([
    $cl['supervisor_id'] ?? null,
    $cl['co_supervisor1_id'] ?? null,
    $cl['co_supervisor2_id'] ?? null,
]);
$isSupervisor = in_array((int)$userId, array_map('intval', $supervisorIds), true);
if (!$isAdmin && !$isOwner && !$isSupervisor && !isEthicsReviewer()) die('Access denied');

    // Whoever was Director on the approval date signs the letter.
    $signatory = $signatories->forDate($cl['approval_date'] ?? date('Y-m-d'));
}

// Serial number: YEAR/MONTH/paddedID (e.g. 2026/6/058)
$approvalTs = strtotime($cl['approval_date'] ?? 'now');
$serial = $isPreview ? 'PREVIEW' : date('Y/n/', $approvalTs) . str_pad($cl['id'], 3, '0', STR_PAD_LEFT);

// Validity period, in words as on the official template ("One Year")
$expiryTs = !empty($cl['expiry_date']) ? strtotime($cl['expiry_date']) : strtotime('+1 year', $approvalTs);
$years = (int)max(1, round(($expiryTs - $approvalTs) / (365.25 * 86400)));
$yearWords = [1 => 'One Year', 2 => 'Two Years', 3 => 'Three Years', 4 => 'Four Years', 5 => 'Five Years'];
$periodLabel = $yearWords[$years] ?? ($years . ' Years');
// "2nd June 2026" with the ordinal as superscript
$approvalDateHtml = date('j', $approvalTs) . '<sup>' . date('S', $approvalTs) . '</sup> ' . date('F Y', $approvalTs);

// Applicant ID: student_id or user id
$applicantId = $cl['student_id'] ?: ('U' . $cl['user_id']);
$applicantName = $cl['user_type'] === 'lecturer'
    ? ($cl['investigator_name'] ?: $cl['applicant_name'])
    : $cl['applicant_name'];

// Signatory (managed by admins under Admin -> Letter signatories)
$signatoryName    = $signatory['name']    ?? 'Director';
$signatoryTitle   = $signatory['title']   ?? 'Director - Research and Innovation';
$signatoryClosing = $signatory['closing'] ?? 'Regards,';
$signatureImage   = $signatory ? LetterSignatory::signatureUrl($signatory) : null;

/** Text is stored HTML-encoded by sanitizeInput(); decode once, then escape. */
function lt($value) {
    return htmlspecialchars(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
}
$logo = 'img/zcasu-logo__1_-removebg-preview.png';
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
    <?php if ($isPreview): ?>
        <div class="preview-banner">PREVIEW with sample data. Signed by <?php echo htmlspecialchars($signatoryName); ?>,
            effective from <?php echo htmlspecialchars(date('j F Y', strtotime($signatory['effective_from']))); ?>.</div>
    <?php endif; ?>

    <div class="letter">
        <img class="watermark" src="<?php echo $logo; ?>" alt="" aria-hidden="true" onerror="this.style.display='none'">

        <header class="letterhead">
            <img class="crest" src="<?php echo $logo; ?>" alt="ZCAS University crest" onerror="this.style.visibility='hidden'">
            <div class="university">ZCAS University</div>
            <address class="contact">
                Office of the Director<br>
                Research and Innovation<br>
                P.O Box 35243, Lusaka.<br>
                Email: ethics@zcasu.edu.zm<br>
                Website: www.zcasu.edu.zm<br>
                Phone: +260 979 024363
            </address>
        </header>
        <div class="letterhead-rule"></div>

        <main class="letter-body">
            <div class="serial">Serial no: <?php echo htmlspecialchars($serial); ?></div>

            <div class="doc-title">ETHICAL APPROVAL</div>

            <div class="meta">
                <div class="meta-line">
                    <span><strong>Researcher’s name:</strong> <strong><?php echo lt($applicantName); ?></strong></span>
                    <span><strong>ID:</strong> <strong><?php echo lt($applicantId); ?></strong></span>
                </div>
                <div><strong>Title of research: <?php echo lt($cl['research_title']); ?></strong></div>
            </div>

            <p>Dear Sir/Madam,</p>

            <p>Thank you for applying for research ethics clearance by ZCAS University Ethics Review
               Committee for the above-mentioned research title.</p>

            <p>Your application has been approved. You should ensure that the research project adheres
               to the ZCAS University Ethics Policy and applicable national legislation (NHRA), the
               professional code of conduct relevant to your specific field of study and adhere to the
               professional ethics of the institution. Uphold ethics in data collection, processing and
               ensure that the participants are protected.</p>

            <p>This ethics approval is granted for the period of <strong><?php echo $periodLabel; ?></strong>
               from <?php echo $approvalDateHtml; ?> and on condition that the researcher will conduct the
               study according to the methods and procedures set out in the approved proposal. No field
               work activities may continue after the expiry date, unless this approval is renewed.</p>

            <div class="signature">
                <p class="regards"><?php echo htmlspecialchars($signatoryClosing); ?></p>
                <?php if ($signatureImage): ?>
                    <img class="sig-image" src="<?php echo htmlspecialchars($signatureImage); ?>" alt="Signature" onerror="this.replaceWith(Object.assign(document.createElement('div'),{className:'sig-line'}))">
                <?php else: ?>
                    <div class="sig-line"></div>
                <?php endif; ?>
                <div class="signatory"><?php echo htmlspecialchars($signatoryName); ?></div>
                <div class="signatory"><?php echo htmlspecialchars($signatoryTitle); ?></div>
            </div>
        </main>

        <footer class="letter-footer">
            <div class="footer-rule"></div>
            <div class="footer-band">Producing Future Fit Leaders</div>
        </footer>
    </div>
</body>
</html>
