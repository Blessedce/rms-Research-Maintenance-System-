<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Ethicalclearance.php';
require_once 'auth.php';

requireLogin();

$userId = $_SESSION['user_id'];
$clearanceObj = new EthicalClearance($conn);
$clearances = $clearanceObj->getByUser($userId);
$flash = getFlashMessage();

// Status badge colors
function getStatusBadge($status) {
    $badges = [
        'draft' => ['Draft', '#6c757d'],
        'submitted' => ['Submitted', '#17a2b8'],
        'supervisor_review' => ['With Supervisor', '#ffc107'],
        'ethics_review' => ['Ethics Review', '#fd7e14'],
        'approved' => ['Approved', '#28a745'],
        'rejected' => ['Rejected', '#dc3545'],
        'revision_required' => ['Needs Revision', '#ff6b6b']
    ];

    $info = $badges[$status] ?? ['Unknown', '#6c757d'];
    return "<span style='background:{$info[1]};color:white;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;'>{$info[0]}</span>";
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Clearances - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">
    <link rel="stylesheet" href="CSS/my-lists.css">

</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📋 My Ethical Clearances</h1>
            <p>Track the status of your ethical clearance applications</p>
            <div class="header-actions">
                <a href="ethical_clearance_form.php" class="btn btn-primary">
                    + New Application
                </a>
                <a href="index.php" class="btn btn-secondary">
                    🏠 Back to Dashboard
                </a>
            </div>
        </div>

        <div class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?php echo htmlspecialchars($flash['type']); ?>"><?php echo htmlspecialchars($flash['message']); ?></div>
            <?php endif; ?>

            <?php if (empty($clearances)): ?>
                <div class="empty-state">
                    <h3>No Applications Yet</h3>
                    <p style="color:#666;margin-bottom:20px;">You haven't submitted any ethical clearance applications.</p>
                    <a href="ethical_clearance_form.php" class="btn btn-primary">Submit Your First Application</a>
                </div>
            <?php else: ?>
                <?php foreach ($clearances as $clearance): ?>
                    <div class="clearance-card">
                        <div class="card-header">
                            <div>
                                <div class="card-title">
                                    <?php echo htmlspecialchars($clearance['research_title']); ?>
                                </div>
                                <div class="card-meta">
                                    Application #: <strong><?php echo htmlspecialchars($clearance['application_number']); ?></strong>
                                    | Submitted: <?php echo date('M d, Y', strtotime($clearance['submission_date'] ?? $clearance['created_at'])); ?>
                                </div>
                            </div>
                            <div>
                                <?php echo getStatusBadge($clearance['status']); ?>
                            </div>
                        </div>

                        <div class="card-content">
                            <strong>Research Summary:</strong><br>
                            <?php echo nl2br(htmlspecialchars(substr($clearance['research_summary'], 0, 200))); ?>
                            <?php if (strlen($clearance['research_summary']) > 200): ?>...<?php endif; ?>
                        </div>

                        <?php if ($clearance['user_type'] === 'student'): ?>
                            <div class="card-content">
                                <strong>Supervisor:</strong> <?php echo htmlspecialchars($clearance['supervisor_name'] ?? 'Not assigned'); ?>
                                <?php if ($clearance['supervisor_approval_status'] !== 'not_required'): ?>
                                    | Status: <strong><?php echo $clearance['supervisor_approval_status'] === 'rejected' ? 'Revisions requested' : htmlspecialchars(ucfirst($clearance['supervisor_approval_status'])); ?></strong>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Timeline -->
                        <div class="timeline">
                            <div class="timeline-item">
                                📨 Application submitted - <?php echo date('M d, Y', strtotime($clearance['created_at'])); ?>
                            </div>

                            <?php if ($clearance['user_type'] === 'student'): ?>
                                <?php if ($clearance['supervisor_approval_status'] === 'approved'): ?>
                                    <div class="timeline-item">
                                        ✅ Supervisor approved - <?php echo $clearance['supervisor_approval_date'] ? date('M d, Y', strtotime($clearance['supervisor_approval_date'])) : 'Pending'; ?>
                                    </div>
                                <?php elseif ($clearance['supervisor_approval_status'] === 'rejected'): ?>
                                    <div class="timeline-item">
                                        🔄 Supervisor requested revisions
                                    </div>
                                <?php else: ?>
                                    <div class="timeline-item" style="color:#999;">
                                        ⏳ Awaiting supervisor review
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($clearance['status'] === 'ethics_review'): ?>
                                <div class="timeline-item" style="color:#999;">
                                    ⏳ Under ethics committee review
                                </div>
                            <?php endif; ?>

                            <?php if ($clearance['status'] === 'approved'): ?>
                                <div class="timeline-item">
                                    ✅ Approved by ethics committee - <?php echo date('M d, Y', strtotime($clearance['approval_date'])); ?>
                                    <?php if ($clearance['expiry_date']): ?>
                                        <br>&nbsp;&nbsp;&nbsp;Valid until: <?php echo date('M d, Y', strtotime($clearance['expiry_date'])); ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($clearance['status'] === 'revision_required'): ?>
                                <div class="timeline-item" style="color:#ff6b6b;">
                                    🔄 <?php echo ($clearance['user_type'] === 'student' && $clearance['supervisor_approval_status'] === 'rejected') ? 'Your supervisor' : 'The ethics committee'; ?>
                                    requested revisions - please revise and resubmit
                                </div>
                            <?php endif; ?>

                            <?php if ($clearance['status'] === 'rejected'): ?>
                                <div class="timeline-item" style="color:#dc3545;">
                                    ❌ Application rejected
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($clearance['reviewer_comments'] || $clearance['supervisor_comments']): ?>
                            <div class="card-content" style="background:white;padding:15px;border-radius:8px;margin-top:15px;">
                                <strong>Comments:</strong><br>
                                <?php if ($clearance['supervisor_comments']): ?>
                                    <strong>Supervisor:</strong> <?php echo nl2br(htmlspecialchars($clearance['supervisor_comments'])); ?><br>
                                <?php endif; ?>
                                <?php if ($clearance['reviewer_comments']): ?>
                                    <strong>Ethics Committee:</strong> <?php echo nl2br(htmlspecialchars($clearance['reviewer_comments'])); ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="card-footer">
                            <?php if (!empty($clearance['proof_of_payment'])): ?>
                                <a href="download_attachment.php?id=<?php echo $clearance['id']; ?>&type=payment"
                                   class="btn" style="background:#17a2b8;color:white;">
                                    🧾 Proof of Payment
                                </a>
                            <?php endif; ?>
                            <?php if (!empty($clearance['research_attachment'])): ?>
                                <a href="download_attachment.php?id=<?php echo $clearance['id']; ?>&type=research"
                                   class="btn" style="background:#6c757d;color:white;">
                                    📄 Research Attachment
                                </a>
                            <?php endif; ?>
                            <?php if ($clearance['status'] === 'approved'): ?>
                                <a href="approval_letter.php?id=<?php echo $clearance['id']; ?>" class="btn btn-primary" target="_blank">
                                    📜 View Approval Letter
                                </a>
                            <?php endif; ?>

                            <?php if ($clearance['status'] === 'revision_required'): ?>
                                <a href="ethical_clearance_form.php?resubmit=<?php echo $clearance['id']; ?>" class="btn btn-primary">
                                    🔄 Revise & Resubmit
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>