<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'TopicApproval.php';
require_once 'auth.php';

requireLogin();

// Only lecturers / supervisors / admins may review.
if (!(hasRole('lecturer') || hasRole('admin') || isLecturer() || isAdmin() || isSupervisor())) {
    die("
        <h1>Access Denied</h1>
        <p>Only lecturers, supervisors and administrators can review topic proposals.</p>
        <a href='index.php'>Go to Dashboard</a>
    ");
}

$supervisorId = $_SESSION['user_id'];
$topicObj = new TopicApproval($conn);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) throw new Exception("Invalid token");
        $topicId = (int)$_POST['topic_id'];
        $action = $_POST['action']; // 'approved', 'rejected', or 'revision_required'
        $comments = sanitizeInput($_POST['comments']);

        $topicObj->review($topicId, $supervisorId, $action, $comments);
        logAudit($conn, 'TOPIC_PROPOSAL_' . strtoupper($action), 'topic_approvals', $topicId);

        $messages = [
            'approved' => 'Topic approved. Student notified by email.',
            'rejected' => 'Topic rejected. Student notified by email.',
            'revision_required' => 'Revisions requested. Student notified by email.',
        ];
        setFlashMessage($messages[$action] ?? 'Review submitted.', 'success');
        header("Location: topic_review.php");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$topics = $topicObj->getBySupervisor($supervisorId);
$history = $topicObj->getRecentDecisionsBySupervisor($supervisorId, 5);
$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Topic Review - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">

</head>
<body class="gradient-navy-dark">
    <div class="container">
        <div class="header">
            <h1>Topic Review</h1>
            <p>Review proposed research topics from your students &nbsp;|&nbsp; <a href="index.php">&larr; Dashboard</a></p>
        </div>
        <div class="content">
            <?php if ($flash): ?><div class="alert alert-<?php echo $flash['type']; ?>"><?php echo htmlspecialchars($flash['message']); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <?php if (empty($topics)): ?>
                <div class="empty-state">
                    <h3>No Pending Topic Reviews</h3>
                    <p>You have no student topic proposals awaiting your review.</p>
                </div>
            <?php else: ?>
                <?php foreach ($topics as $t): ?>
                    <div class="topic-card">
                        <div class="card-title"><?php echo htmlspecialchars($t['proposed_title']); ?></div>
                        <div class="card-meta">
                            Student: <strong><?php echo htmlspecialchars($t['applicant_name']); ?></strong>
                            (<?php echo htmlspecialchars($t['student_id'] ?? ''); ?>)
                            | <?php echo htmlspecialchars($t['programme'] ?? ''); ?>
                            | App #: <?php echo htmlspecialchars($t['application_number']); ?>
                            | Submitted: <?php echo date('M d, Y', strtotime($t['submission_date'])); ?>
                        </div>
                        <?php if (!empty($t['research_area'])): ?>
                            <div class="summary"><strong>Area:</strong> <?php echo htmlspecialchars($t['research_area']); ?></div>
                        <?php endif; ?>
                        <div class="summary"><strong>Background:</strong><br><?php echo nl2br(htmlspecialchars($t['background'])); ?></div>
                        <?php if (!empty($t['objectives'])): ?>
                            <div class="summary"><strong>Objectives:</strong><br><?php echo nl2br(htmlspecialchars($t['objectives'])); ?></div>
                        <?php endif; ?>

                        <?php if (!empty($t['conceptual_framework'])): ?>
    <div class="summary">
        <strong>Conceptual Framework:</strong><br>
        <?php echo nl2br(htmlspecialchars($t['conceptual_framework'], ENT_QUOTES, 'UTF-8')); ?>
    </div>
<?php endif; ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <input type="hidden" name="topic_id" value="<?php echo $t['id']; ?>">
                            <label><strong>Your Comments:</strong></label>
                            <textarea name="comments" required placeholder="Provide feedback for the student..."></textarea>
                            <button type="submit" name="action" value="approved" class="btn btn-approve" onclick="return confirm('Approve this topic?')">Approve</button>
                            <button type="submit" name="action" value="revision_required" class="btn btn-revise" onclick="return confirm('Request revisions from the student?')">Request Revisions</button>
                            <button type="submit" name="action" value="rejected" class="btn btn-reject" onclick="return confirm('Reject this topic proposal?')">Reject</button>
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
                            <span class="pill pill-<?php echo $h['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $h['status'])); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
