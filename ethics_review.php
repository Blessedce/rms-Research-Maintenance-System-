<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Ethicalclearance.php';
require_once 'auth.php';

requireLogin();
requireEthicsReviewer();

$clearanceObj = new EthicalClearance($conn);

// Handle review
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) throw new Exception("Invalid token");

        $clearanceId = (int)$_POST['clearance_id'];
        $action = $_POST['action'];
        $comments = sanitizeInput($_POST['comments']);
        $expiryYears = (int)($_POST['expiry_years'] ?? 3);
        if (!in_array($expiryYears, EthicalClearance::EXPIRY_YEARS, true)) {
            throw new Exception("Invalid approval period. Choose 1, 2, 3 or 5 years.");
        }

        $result = $clearanceObj->ethicsCommitteeReview($clearanceId, $_SESSION['user_id'], $action, $comments, $expiryYears);
        $outcomeLabels = ['approved' => 'APPROVED', 'revision_required' => 'SENT BACK FOR REVISIONS', 'rejected' => 'REJECTED'];
        if ($result['decided']) {
            setFlashMessage("Your vote completed the committee decision: the application is " . $outcomeLabels[$result['outcome']] . ". The applicant has been notified.", "success");
        } else {
            $t = $result['tally'];
            setFlashMessage(
                "Your vote was recorded. Votes so far: {$t['approved']} approve, {$t['revision_required']} revisions, {$t['rejected']} reject "
                . "({$result['required']} of one kind needed for a decision). You can change your vote until then.",
                "success"
            );
        }
        header("Location: ethics_review.php");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Reviewers never see (or review) their own applications
$clearances = $clearanceObj->getAllForReview($_SESSION['user_id']);
$votesByClearance = $clearanceObj->getVotes(array_column($clearances, 'id'));
$stats = $clearanceObj->getStatistics();
// "Pending" = what this reviewer can act on (their own applications are hidden)
$stats['pending'] = count($clearances);
$currentUserId = (int)$_SESSION['user_id'];
$decisionLabels = ['approved' => '✅ Approve', 'revision_required' => '🔄 Revisions', 'rejected' => '❌ Reject'];
$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ethics Committee Review - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">
    <link rel="stylesheet" href="CSS/admin-stats.css">
    <link rel="stylesheet" href="CSS/ethics-review.css">
    <!-- layout.css last: gives this page the same gradient hero navbar +
         role-themed page-header as admin.php/users.php. Before this, the
         page had NO navbar at all — an admin landing here had no way back
         to the rest of the app except the browser's back button. It also
         used to render its "Pending/Approved/Total" stats inside the old
         dark-gradient .header box with a translucent stat-card style; that
         only worked visually against that dark background, so the header
         has been split into the shared .page-header (icon + title) with the
         stats moved into their own light .stats-grid below it, matching how
         admin.php/users.php present their stat cards. -->
    <link rel="stylesheet" href="CSS/layout.css">
    <style>
        /* Cancel review-cards.css's page-wide gradient background + 40px
           box padding for this page only — it was designed for the older
           "single white card floating on a gradient" layout this page used
           to use, which clashes with the flat dashboard shell adopted here. */
        body { background: var(--zcas-white); padding: 0; }
        /* .page-container already provides the outer gutter; review-cards.css's
           40px .content padding on top of that was doubling up the whitespace. */
        .content { padding: 0; }
    </style>
</head>
<body class="dashboard-admin">
    <nav class="top-navbar">
        <div class="navbar-container">
            <div class="navbar-logo">
                <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCASU">
                <h2>Research Portal</h2>
            </div>
            <ul class="navbar-menu">
                <li><a href="index.php">My Dashboard</a></li>
                <?php if (isAdmin()): ?>
                <li><a href="admin.php">Admin</a></li>
                <li><a href="users.php">Manage Users</a></li>
                <?php endif; ?>
                <li><a href="ethics_review.php" class="active">Ethics Review</a></li>
                <?php if (isAdmin() || isLecturer()): ?>
                <li><a href="analytics.php">Analytics</a></li>
                <?php endif; ?>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <div class="page-header">
            <div class="page-header-icon">⚖️</div>
            <div class="page-header-text">
                <span class="user-badge-header"><?php echo isAdmin() ? '🛡️ Administrator Portal' : '⚖️ Ethics Committee'; ?></span>
                <h1>Ethics Committee Review</h1>
                <p>Each member votes; an application is decided when enough members agree
                   (Expedited: 1 · Normal: 2 · Full board: 3 votes)</p>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card orange">
                <div class="stat-label">⏳ Pending Review</div>
                <div class="stat-number"><?php echo $stats['pending']; ?></div>
            </div>
            <div class="stat-card green">
                <div class="stat-label">✅ Approved</div>
                <div class="stat-number"><?php echo $stats['approved']; ?></div>
            </div>
            <div class="stat-card blue">
                <div class="stat-label">📋 Total Applications</div>
                <div class="stat-number"><?php echo $stats['total']; ?></div>
            </div>
        </div>

        <div class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?php echo $flash['type']; ?>">
                    <?php echo htmlspecialchars($flash['message']); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert" style="background:#f8d7da;color:#721c24;border-left:4px solid #dc3545;">
                    <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if (empty($clearances)): ?>
                <div class="empty-state">
                    <h3>No Pending Reviews</h3>
                    <p>All applications have been reviewed.</p>
                </div>
            <?php else: ?>
                <?php foreach ($clearances as $cl): ?>
                    <div class="clearance-card" id="clearance-<?php echo (int)$cl['id']; ?>">
                        <div class="card-title">
                            <?php echo htmlspecialchars(html_entity_decode($cl['research_title'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')); ?>
                            <span class="badge badge-<?php echo $cl['user_type']; ?>">
                                <?php echo ucfirst($cl['user_type']); ?>
                            </span>
                        </div>
                        <div class="card-meta">
                            Applicant: <strong><?php echo htmlspecialchars($cl['applicant_name']); ?></strong>
                            (<?php echo htmlspecialchars($cl['applicant_email']); ?>)
                            | Application #: <?php echo $cl['application_number']; ?>
                            | Submitted: <?php echo date('M d, Y', strtotime($cl['submission_date'])); ?>
                        </div>
                        <?php
                        $required = EthicalClearance::requiredVotes($cl['review_type'] ?? 'normal');
                        $votes = $votesByClearance[(int)$cl['id']] ?? [];
                        $tally = ['approved' => 0, 'revision_required' => 0, 'rejected' => 0];
                        $myVote = null;
                        foreach ($votes as $v) {
                            $tally[$v['decision']]++;
                            if ((int)$v['reviewer_id'] === $currentUserId) { $myVote = $v; }
                        }
                        $eligible = $clearanceObj->countEligibleReviewers($cl['user_id']);
                        ?>

                        <?php
                        // BUG FIX: this used to hard-append "..." unconditionally,
                        // even when the summary was shorter than the 300-char
                        // preview — making short summaries look truncated when
                        // they weren't. Also switched substr()/strlen() to their
                        // mb_ equivalents so a multi-byte character (e.g. an
                        // emoji or accented letter) straddling the 300-byte cut
                        // point doesn't get sliced in half into mojibake.
                        // Stored HTML-encoded by sanitizeInput(): decode once so it isn't escaped twice below.
                        $summaryText = html_entity_decode($cl['research_summary'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $summaryTruncated = mb_strlen($summaryText) > 300;
                        $summaryPreview = $summaryTruncated ? mb_substr($summaryText, 0, 300) : $summaryText;
                        ?>
                        <div style="color:#555;line-height:1.6;margin:15px 0;">
                            <strong>Research Summary:</strong><br>
                            <?php echo nl2br(htmlspecialchars($summaryPreview)); ?><?php echo $summaryTruncated ? '...' : ''; ?>
                            <?php if ($summaryTruncated): ?>
                                <a href="view_clearance.php?id=<?php echo (int)$cl['id']; ?>">Read the full summary</a>
                            <?php endif; ?>
                        </div>
                        <div style="margin:-5px 0 12px;">
                            <a href="view_clearance.php?id=<?php echo (int)$cl['id']; ?>"
                               style="display:inline-block;padding:8px 16px;background:var(--zcas-navy, #1b2a4a);color:#fff;border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;">
                                📄 View full application
                            </a>
                        </div>

                        <!-- Attachments for review -->
                        <?php if (!empty($cl['proof_of_payment']) || !empty($cl['research_attachment'])): ?>
                            <div style="background:white;padding:15px;border-radius:8px;margin:10px 0;">
                                <strong>📎 Attachments:</strong><br>
                                <div style="display:flex;gap:10px;margin-top:10px;flex-wrap:wrap;">
                                    <?php if (!empty($cl['proof_of_payment'])): ?>
                                        <a href="download_attachment.php?id=<?php echo $cl['id']; ?>&type=payment"
                                           style="padding:8px 16px;background:#17a2b8;color:white;border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;">
                                            🧾 Proof of Payment<?php echo !empty($cl['proof_of_payment_filename']) ? ' (' . htmlspecialchars($cl['proof_of_payment_filename']) . ')' : ''; ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($cl['research_attachment'])): ?>
                                        <a href="download_attachment.php?id=<?php echo $cl['id']; ?>&type=research"
                                           style="padding:8px 16px;background:#6c757d;color:white;border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;">
                                            📄 Research Document<?php echo !empty($cl['research_attachment_filename']) ? ' (' . htmlspecialchars($cl['research_attachment_filename']) . ')' : ''; ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($cl['user_type'] === 'student' && $cl['supervisor_comments']): ?>
                            <div style="background:white;padding:15px;border-radius:8px;margin:10px 0;">
                                <strong>Supervisor Comments:</strong><br>
                                <?php echo nl2br(htmlspecialchars(html_entity_decode($cl['supervisor_comments'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'))); ?>
                            </div>
                        <?php endif; ?>

                        <div style="background:#f8f9fb;border:1px solid #e3e6ee;padding:15px;border-radius:8px;margin:10px 0;">
                            <strong>🗳️ Committee votes</strong>
                            — <?php echo htmlspecialchars(EthicalClearance::reviewTypeLabel($cl['review_type'] ?? 'normal')); ?> review:
                            <strong><?php echo $required; ?></strong> matching vote<?php echo $required > 1 ? 's' : ''; ?> needed for a decision
                            <div style="margin:8px 0;font-size:14px;">
                                ✅ Approve <strong><?php echo $tally['approved']; ?>/<?php echo $required; ?></strong>
                                &nbsp;·&nbsp; 🔄 Revisions <strong><?php echo $tally['revision_required']; ?>/<?php echo $required; ?></strong>
                                &nbsp;·&nbsp; ❌ Reject <strong><?php echo $tally['rejected']; ?>/<?php echo $required; ?></strong>
                            </div>
                            <?php if (empty($votes)): ?>
                                <div style="color:#777;font-size:14px;">No votes yet.</div>
                            <?php else: ?>
                                <?php foreach ($votes as $v): ?>
                                    <div style="border-top:1px solid #e3e6ee;padding:8px 0;font-size:14px;<?php echo (int)$v['reviewer_id'] === $currentUserId ? 'background:#fffbe6;' : ''; ?>">
                                        <strong><?php echo htmlspecialchars($v['reviewer_name']); ?></strong><?php echo (int)$v['reviewer_id'] === $currentUserId ? ' (you)' : ''; ?>
                                        — <?php echo $decisionLabels[$v['decision']]; ?>
                                        <?php if ($v['decision'] === 'approved' && $v['expiry_years']): ?>
                                            (<?php echo (int)$v['expiry_years']; ?> yr<?php echo (int)$v['expiry_years'] > 1 ? 's' : ''; ?>)
                                        <?php endif; ?>
                                        <span style="color:#888;"> · <?php echo date('M d, Y H:i', strtotime($v['updated_at'])); ?></span>
                                        <div style="color:#444;margin-top:4px;"><?php echo nl2br(htmlspecialchars(html_entity_decode($v['comments'] ?? '', ENT_QUOTES, 'UTF-8'))); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if ($eligible < $required): ?>
                                <div style="margin-top:8px;padding:8px;background:#fdecea;color:#8a1c1c;border-radius:6px;font-size:14px;">
                                    ⚠️ Only <?php echo $eligible; ?> committee member<?php echo $eligible === 1 ? '' : 's'; ?> can vote on this application,
                                    but it needs <?php echo $required; ?>. An administrator can add members under Users → Edit Roles → Ethics Committee.
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="review-form">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                <input type="hidden" name="clearance_id" value="<?php echo $cl['id']; ?>">

                                <?php if ($myVote): ?>
                                    <div style="margin-bottom:8px;font-size:14px;color:#555;">
                                        You voted <strong><?php echo $decisionLabels[$myVote['decision']]; ?></strong>.
                                        You can change your vote until the committee reaches a decision.
                                    </div>
                                <?php endif; ?>
                                <label><strong>Your comments (shown to the other members, and to the applicant once decided):</strong></label>
                                <textarea name="comments" required placeholder="Provide review comments..."><?php echo $myVote ? htmlspecialchars(html_entity_decode($myVote['comments'] ?? '', ENT_QUOTES, 'UTF-8')) : ''; ?></textarea>

                                <label><strong>Approval period if you approve (the shortest one voted is used):</strong></label>
                                <?php $selYears = ($myVote && $myVote['expiry_years']) ? (int)$myVote['expiry_years'] : 3; ?>
                                <select name="expiry_years">
                                    <?php foreach (EthicalClearance::EXPIRY_YEARS as $y): ?>
                                        <option value="<?php echo $y; ?>" <?php echo $y === $selYears ? 'selected' : ''; ?>><?php echo $y; ?> Year<?php echo $y > 1 ? 's' : ''; ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <div style="margin-top: 15px;">
                                    <button type="submit" name="action" value="approved" class="btn btn-approve"
                                        onclick="return confirm('Vote to approve this application?')">
                                        ✅ Vote: Approve
                                    </button>
                                    <button type="submit" name="action" value="revision_required" class="btn btn-revise"
                                        onclick="return confirm('Vote to request revisions?')">
                                        🔄 Vote: Revisions
                                    </button>
                                    <button type="submit" name="action" value="rejected" class="btn btn-reject"
                                        onclick="return confirm('Vote to reject this application?')">
                                        ❌ Vote: Reject
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>