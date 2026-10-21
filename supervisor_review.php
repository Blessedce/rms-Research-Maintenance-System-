<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Ethicalclearance.php';
require_once 'auth.php';

requireLogin();

// Only lecturers / supervisors / admins may review.
if (!(hasRole('lecturer') || hasRole('admin') || isLecturer() || isAdmin() || isSupervisor())) {
    die("
        <h1>Access Denied</h1>
        <p>Only lecturers, supervisors and administrators can review ethical clearance applications.</p>
        <a href='index.php'>Go to Dashboard</a>
    ");
}

$supervisorId = $_SESSION['user_id'];
$clearanceObj = new EthicalClearance($conn);
$error = '';

// Handle review action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) throw new Exception("Invalid token");
        $clearanceId = (int)$_POST['clearance_id'];
        $action = $_POST['action']; // 'approved' or 'rejected'
        $comments = sanitizeInput($_POST['comments']);

        $clearanceObj->supervisorReview($clearanceId, $supervisorId, $action, $comments);
        setFlashMessage($action === 'approved' ? "Application approved and forwarded to Ethics Committee. Student notified by email." : "Revisions requested. Student notified by email.", "success");
        header("Location: supervisor_review.php");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Fetch clearances assigned to this supervisor awaiting review
$stmt = $conn->prepare("
    SELECT ec.*, COALESCE(u.full_name, u.username) AS applicant_name, u.email AS applicant_email
    FROM ethical_clearances ec
    JOIN users u ON ec.user_id = u.id
    WHERE ec.supervisor_id = ? AND ec.user_id <> ? AND ec.supervisor_approval_status = 'pending'
      AND ec.status = 'submitted'
    ORDER BY ec.submission_date ASC
");
$stmt->execute([$supervisorId, $supervisorId]);
$clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent decisions by this supervisor
$histStmt = $conn->prepare("
    SELECT ec.application_number, ec.research_title, ec.supervisor_approval_status, ec.supervisor_approval_date,
           COALESCE(u.full_name, u.username) AS applicant_name
    FROM ethical_clearances ec JOIN users u ON ec.user_id = u.id
    WHERE ec.supervisor_id = ? AND ec.supervisor_approval_status != 'pending'
    ORDER BY ec.supervisor_approval_date DESC LIMIT 5
");
$histStmt->execute([$supervisorId]);
$history = $histStmt->fetchAll(PDO::FETCH_ASSOC);

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Supervisor Review - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">

</head>
<body class="gradient-navy-dark">
    <div class="container">
        <div class="header">
            <h1>Supervisor Review</h1>
            <p>Review ethical clearance applications from your students &nbsp;|&nbsp; <a href="index.php">🏠 Dashboard</a></p>
        </div>
        <div class="content">
            <?php if ($flash): ?><div class="alert alert-<?php echo $flash['type']; ?>"><?php echo htmlspecialchars($flash['message']); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <?php if (empty($clearances)): ?>
                <div class="empty-state">
                    <h3>No Pending Reviews</h3>
                    <p>You have no student applications awaiting your review.</p>
                </div>
            <?php else: ?>
                <?php foreach ($clearances as $cl): ?>
                    <div class="clearance-card">
                        <div class="card-title"><?php echo htmlspecialchars($cl['research_title']); ?></div>
                        <div class="card-meta">
                            Student: <strong><?php echo htmlspecialchars($cl['applicant_name']); ?></strong>
                            (<?php echo htmlspecialchars($cl['student_id'] ?? ''); ?>)
                            | <?php echo htmlspecialchars($cl['programme'] ?? ''); ?>
                            | App #: <?php echo htmlspecialchars($cl['application_number']); ?>
                            | Submitted: <?php echo date('M d, Y', strtotime($cl['submission_date'])); ?>
                        </div>
                        <div class="summary"><strong>Summary:</strong><br><?php echo nl2br(htmlspecialchars(substr($cl['research_summary'], 0, 400))); ?><?php echo strlen($cl['research_summary']) > 400 ? '...' : ''; ?></div>

                        <?php if (!empty($cl['proof_of_payment']) || !empty($cl['research_attachment'])): ?>
                            <div class="attachments"><strong>📎 Attachments:</strong><br><br>
                                <?php if (!empty($cl['proof_of_payment'])): ?>
                                    <a class="att-pay" href="download_attachment.php?id=<?php echo $cl['id']; ?>&type=payment">🧾 Proof of Payment</a>
                                <?php endif; ?>
                                <?php if (!empty($cl['research_attachment'])): ?>
                                    <a class="att-res" href="download_attachment.php?id=<?php echo $cl['id']; ?>&type=research">📄 Research Document</a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <input type="hidden" name="clearance_id" value="<?php echo $cl['id']; ?>">
                            <label><strong>Your Comments:</strong></label>
                            <textarea name="comments" required placeholder="Provide feedback for the student..."></textarea>
                            <button type="submit" name="action" value="approved" class="btn btn-approve" onclick="return confirm('Approve and forward to Ethics Committee?')">✅ Approve & Forward</button>
                            <button type="submit" name="action" value="rejected" class="btn btn-revise" onclick="return confirm('Request revisions from the student?')">🔄 Request Revisions</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($history)): ?>
                <div class="history">
                    <h3>Recent Decisions</h3>
                    <?php foreach ($history as $h): ?>
                        <div class="history-item">
                            <span><?php echo htmlspecialchars($h['application_number']); ?> &mdash; <?php echo htmlspecialchars($h['applicant_name']); ?></span>
                            <span class="pill pill-<?php echo $h['supervisor_approval_status']; ?>"><?php echo ucfirst($h['supervisor_approval_status']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
