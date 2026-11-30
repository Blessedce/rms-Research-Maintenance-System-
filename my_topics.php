<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'TopicApproval.php';
require_once 'auth.php';

requireLogin();
requireStudent();

$userId = $_SESSION['user_id'];
$topicObj = new TopicApproval($conn);
$topics = $topicObj->getByUser($userId);

function getTopicStatusBadge($status) {
    $badges = [
        'submitted' => ['With Supervisor', '#17a2b8'],
        'approved' => ['Approved', '#28a745'],
        'rejected' => ['Rejected', '#dc3545'],
        'revision_required' => ['Needs Revision', '#ff6b6b'],
    ];
    $info = $badges[$status] ?? ['Unknown', '#6c757d'];
    return "<span style='background:{$info[1]};color:white;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;'>{$info[0]}</span>";
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Topic Proposals - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">
    <link rel="stylesheet" href="CSS/my-lists.css">

</head>
<body>
    <div class="container container-sm">
        <div class="header">
            <h1>My Topic Proposals</h1>
            <p>Track the status of your proposed research topics</p>
            <div class="header-actions">
                <a href="topic_approval_form.php" class="btn btn-primary">+ Propose New Topic</a>
                <a href="index.php" class="btn btn-secondary">&larr; Back to Dashboard</a>
            </div>
        </div>
        <div class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?php echo $flash['type']; ?>"><?php echo htmlspecialchars($flash['message']); ?></div>
            <?php endif; ?>

            <?php if (empty($topics)): ?>
                <div class="empty-state">
                    <h3>No Topic Proposals Yet</h3>
                    <p style="margin:15px 0;">You haven't proposed a research topic yet.</p>
                    <a href="topic_approval_form.php" class="btn btn-primary" style="background:var(--zcas-navy);color:white;">Propose Your First Topic</a>
                </div>
            <?php else: ?>
                <?php foreach ($topics as $topic): ?>
                    <div class="topic-card">
                        <div class="card-header">
                            <div class="card-title"><?php echo htmlspecialchars($topic['proposed_title']); ?></div>
                            <div><?php echo getTopicStatusBadge($topic['status']); ?></div>
                        </div>
                        <div class="card-meta">
                            Application #: <strong><?php echo htmlspecialchars($topic['application_number']); ?></strong>
                            | Supervisor: <?php echo htmlspecialchars($topic['supervisor_username'] ?? 'Not assigned'); ?>
                            | Submitted: <?php echo date('M d, Y', strtotime($topic['created_at'])); ?>
                        </div>
                        <?php if (!empty($topic['research_area'])): ?>
                            <div class="card-content"><strong>Area:</strong> <?php echo htmlspecialchars($topic['research_area']); ?></div>
                        <?php endif; ?>
                        <div class="card-content"><strong>Background:</strong><br><?php echo nl2br(htmlspecialchars(substr($topic['background'], 0, 300))); ?><?php echo strlen($topic['background']) > 300 ? '...' : ''; ?></div>
                        <?php if (!empty($topic['conceptual_framework'])): ?>
    <div class="card-content">
        <strong>Conceptual Framework:</strong><br>
        <?php echo nl2br(htmlspecialchars($topic['conceptual_framework'], ENT_QUOTES, 'UTF-8')); ?>
    </div>
<?php endif; ?>

                        <?php if ($topic['supervisor_comments']): ?>
                            <div class="card-footer">
                                <strong>Supervisor Comments:</strong><br>
                                <?php echo nl2br(htmlspecialchars($topic['supervisor_comments'])); ?>
                            </div>
                        <?php endif; ?>

                        <?php if (in_array($topic['status'], ['revision_required', 'rejected'])): ?>
                            <div class="card-footer">
                                <a href="topic_approval_form.php" class="btn" style="background:var(--zcas-gold);color:var(--zcas-navy);">Propose a Revised Topic</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
