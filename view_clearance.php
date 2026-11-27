<?php
/**
 * View full application — read-only page for Ethics Committee members and
 * administrators: every field the applicant submitted, documents, supervisor
 * decision, committee votes (all rounds) and the review history.
 *
 * Access: admins see any application. Ethics Committee members see an
 * application once it has passed the supervisor stage (same rule as the
 * document downloads). Reviewers never see their own applications here
 * (they use My Clearances like any applicant).
 */
require_once 'session_init.php';
require_once 'db.php';
require_once 'Ethicalclearance.php';
require_once 'auth.php';

requireLogin();
requireEthicsReviewer();

$clearanceObj = new EthicalClearance($conn);
$id = (int)($_GET['id'] ?? 0);
$cl = $id > 0 ? $clearanceObj->getFullDetails($id) : null;

if (!$cl) {
    http_response_code(404);
    die("<h1>Application not found</h1><p><a href='ethics_review.php'>Back to Ethics Review</a></p>");
}

$currentUserId = (int)$_SESSION['user_id'];
$pastSupervisor = in_array($cl['supervisor_approval_status'] ?? '', ['approved', 'not_required'], true);
if ((int)$cl['user_id'] === $currentUserId) {
    denyAccess('This is your own application. You can follow it under My Clearances.');
}
if (!isAdmin() && !$pastSupervisor) {
    denyAccess('This application is still with the supervisor. The Ethics Committee can view it once the supervisor has approved it.');
}

$history = $clearanceObj->getHistory($id);
$votesByRound = $clearanceObj->getAllRoundsVotes($id);
$currentRound = (int)($cl['committee_round'] ?? 1);
$required = EthicalClearance::requiredVotes($cl['review_type'] ?? 'normal');

/**
 * Text is stored HTML-encoded by sanitizeInput(); decode once, then escape,
 * so apostrophes and ampersands display normally (and safely).
 */
function v($value) {
    if ($value === null || $value === '') {
        return '<span class="muted">—</span>';
    }
    return nl2br(htmlspecialchars(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8'));
}
function yesno($value) {
    return ((int)$value === 1) ? 'Yes' : 'No';
}
function fdate($value, $withTime = false) {
    if (empty($value)) return '<span class="muted">—</span>';
    return htmlspecialchars(date($withTime ? 'M d, Y H:i' : 'M d, Y', strtotime($value)));
}
/** Render label/value rows, skipping the rows whose value is empty when $skipEmpty. */
function rows(array $pairs, $skipEmpty = false) {
    $out = '';
    foreach ($pairs as $label => $value) {
        if ($skipEmpty && ($value === null || $value === '')) continue;
        $out .= '<tr><th>' . htmlspecialchars($label) . '</th><td>' . v($value) . '</td></tr>';
    }
    return $out;
}

$statusLabels = [
    'submitted'         => ['With supervisor', '#6c757d'],
    'ethics_review'     => ['Under committee review', '#e09b1a'],
    'approved'          => ['Approved', '#1e8e3e'],
    'rejected'          => ['Rejected', '#c5221f'],
    'revision_required' => ['Revisions requested', '#1967d2'],
];
[$statusText, $statusColour] = $statusLabels[$cl['status']] ?? [ucfirst((string)$cl['status']), '#6c757d'];
$supervisorLabels = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Revisions requested', 'not_required' => 'Not required (lecturer application)'];
$decisionLabels = ['approved' => '✅ Approve', 'revision_required' => '🔄 Revisions', 'rejected' => '❌ Reject'];
$historyLabels = [
    'submitted' => 'Submitted', 'resubmitted' => 'Resubmitted after revisions',
    'supervisor_approved' => 'Supervisor approved', 'supervisor_rejected' => 'Supervisor requested revisions',
    'ethics_approved' => 'Committee approved', 'ethics_rejected' => 'Committee rejected',
    'revision_requested' => 'Revisions requested', 'withdrawn' => 'Withdrawn',
];
$isStudent = ($cl['user_type'] ?? '') === 'student';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($cl['application_number'] ?? 'Application'); ?> - Ethics Review - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">
    <link rel="stylesheet" href="CSS/ethics-review.css">
    <link rel="stylesheet" href="CSS/layout.css">
    <style>
        body { background: var(--zcas-white); padding: 0; }
        .content { padding: 0; }
        .section { background: #fff; border: 1px solid #e3e6ee; border-radius: 10px; padding: 18px 20px; margin: 16px 0; }
        .section h2 { font-size: 17px; margin: 0 0 12px; color: var(--zcas-navy); }
        .details { width: 100%; border-collapse: collapse; font-size: 14px; }
        .details th { text-align: left; vertical-align: top; width: 260px; padding: 8px 12px 8px 0; color: #555; font-weight: 600; }
        .details td { padding: 8px 0; color: #222; line-height: 1.55; }
        .details tr + tr th, .details tr + tr td { border-top: 1px solid #f0f1f5; }
        .longtext { line-height: 1.65; color: #222; font-size: 14.5px; }
        .muted { color: #999; }
        .status-pill { display: inline-block; padding: 4px 12px; border-radius: 999px; color: #fff; font-size: 13px; font-weight: 600; }
        .doc-link { display: inline-block; padding: 8px 16px; border-radius: 6px; color: #fff; text-decoration: none; font-size: 13px; font-weight: 600; margin: 4px 8px 4px 0; }
        .vote { border-top: 1px solid #eef0f4; padding: 10px 0; font-size: 14px; }
        .timeline-item { padding: 10px 0 10px 14px; border-left: 3px solid #e3e6ee; margin-left: 4px; font-size: 14px; }
        .back-link { display: inline-block; margin: 6px 0 4px; text-decoration: none; font-weight: 600; }
        @media (max-width: 700px) { .details th { width: auto; display: block; padding-bottom: 0; } .details td { display: block; } }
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
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <a class="back-link" href="ethics_review.php">← Back to Ethics Review</a>

        <div class="page-header">
            <div class="page-header-icon">📄</div>
            <div class="page-header-text">
                <span class="user-badge-header"><?php echo htmlspecialchars($cl['application_number'] ?? ''); ?> · <?php echo $isStudent ? 'Student' : 'Lecturer'; ?> application</span>
                <h1><?php echo v($cl['research_title']); ?></h1>
                <p>
                    <span class="status-pill" style="background:<?php echo $statusColour; ?>"><?php echo htmlspecialchars($statusText); ?></span>
                    &nbsp; <?php echo htmlspecialchars(EthicalClearance::reviewTypeLabel($cl['review_type'] ?? 'normal')); ?> review
                    (<?php echo $required; ?> matching vote<?php echo $required > 1 ? 's' : ''; ?> needed)
                    &nbsp;·&nbsp; Submitted <?php echo fdate($cl['submission_date']); ?>
                </p>
            </div>
        </div>

        <div class="content">

            <!-- Applicant -->
            <div class="section">
                <h2>👤 Applicant</h2>
                <table class="details">
                    <?php echo rows([
                        'Name'      => $cl['applicant_display_name'],
                        'Email'     => $cl['student_email'] ?: ($cl['investigator_email'] ?: $cl['applicant_account_email']),
                        'Phone'     => $cl['student_phone'] ?: $cl['investigator_phone'],
                    ]); ?>
                    <?php if ($isStudent): ?>
                        <?php echo rows([
                            'Student ID' => $cl['student_id'],
                            'Programme'  => $cl['programme'],
                        ]); ?>
                    <?php else: ?>
                        <?php echo rows([
                            'Qualifications' => $cl['investigator_qualifications'],
                            'Address'        => $cl['investigator_address'],
                            'Nationality'    => $cl['investigator_nationality'],
                        ]); ?>
                    <?php endif; ?>
                </table>
            </div>

            <!-- Research -->
            <div class="section">
                <h2>🔬 Proposed research</h2>
                <div class="longtext"><strong>Research summary</strong><br><?php echo v($cl['research_summary']); ?></div>
            </div>

            <div class="section">
                <h2>⚖️ Benefits and risks</h2>
                <table class="details">
                    <?php echo rows([
                        'Possible benefits to participants' => $cl['benefits_participants'],
                        'Possible risks to participants'    => $cl['risks_participants'],
                        'Possible benefits to the community'=> $cl['benefits_community'],
                    ]); ?>
                </table>
            </div>

            <div class="section">
                <h2>💰 Funding and costs</h2>
                <table class="details">
                    <tr><th>Financial support</th><td><?php echo yesno($cl['has_financial_support']); ?></td></tr>
                    <?php echo rows(['Sponsor' => $cl['sponsor_name']], true); ?>
                    <tr><th>Costs to other institutions</th><td><?php echo yesno($cl['other_institution_costs']); ?></td></tr>
                    <tr><th>Costs to participants</th><td><?php echo yesno($cl['participant_costs']); ?></td></tr>
                    <?php if ($cl['budget_amount'] !== null && $cl['budget_amount'] !== ''): ?>
                        <tr><th>Budget amount</th><td>K <?php echo htmlspecialchars(number_format((float)$cl['budget_amount'], 2)); ?></td></tr>
                    <?php endif; ?>
                    <?php echo rows(['Budget details' => $cl['budget_details']], true); ?>
                </table>
            </div>

            <?php
            // Other investigators (mostly lecturer applications); only shown when filled in.
            $investigators = [
                'Principal investigator'    => 'principal_investigator',
                'Co-principal investigator' => 'co_principal_investigator',
                'Other investigator'        => 'other_investigator',
            ];
            $anyInvestigator = false;
            foreach ($investigators as $prefix) {
                if (!empty($cl[$prefix . '_name'])) { $anyInvestigator = true; }
            }
            ?>
            <?php if ($anyInvestigator): ?>
            <div class="section">
                <h2>👥 Investigators</h2>
                <?php foreach ($investigators as $title => $prefix): if (empty($cl[$prefix . '_name'])) continue; ?>
                    <table class="details" style="margin-bottom:10px;">
                        <tr><th colspan="2" style="color:var(--zcas-navy);"><?php echo htmlspecialchars($title); ?></th></tr>
                        <?php echo rows([
                            'Name'           => $cl[$prefix . '_name'],
                            'Qualifications' => $cl[$prefix . '_qualifications'] ?? null,
                            'Address'        => $cl[$prefix . '_address'] ?? null,
                            'Email'          => $cl[$prefix . '_email'] ?? null,
                            'Phone'          => $cl[$prefix . '_phone'] ?? null,
                        ], true); ?>
                    </table>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Documents -->
            <div class="section">
                <h2>📎 Documents</h2>
                <?php if (empty($cl['proof_of_payment']) && empty($cl['research_attachment'])): ?>
                    <span class="muted">No documents were attached.</span>
                <?php endif; ?>
                <?php if (!empty($cl['proof_of_payment'])): ?>
                    <a class="doc-link" style="background:#17a2b8" href="download_attachment.php?id=<?php echo (int)$cl['id']; ?>&type=payment">
                        🧾 Proof of payment<?php echo !empty($cl['proof_of_payment_filename']) ? ' (' . htmlspecialchars($cl['proof_of_payment_filename']) . ')' : ''; ?>
                    </a>
                <?php endif; ?>
                <?php if (!empty($cl['research_attachment'])): ?>
                    <a class="doc-link" style="background:#6c757d" href="download_attachment.php?id=<?php echo (int)$cl['id']; ?>&type=research">
                        📄 Research document<?php echo !empty($cl['research_attachment_filename']) ? ' (' . htmlspecialchars($cl['research_attachment_filename']) . ')' : ''; ?>
                    </a>
                <?php endif; ?>
                <?php if ($cl['status'] === 'approved'): ?>
                    <a class="doc-link" style="background:#1e8e3e" href="approval_letter.php?id=<?php echo (int)$cl['id']; ?>" target="_blank">📜 Approval letter</a>
                <?php endif; ?>
            </div>

            <!-- Supervision -->
            <?php if ($isStudent): ?>
            <div class="section">
                <h2>🎓 Supervision</h2>
                <table class="details">
                    <?php echo rows([
                        'Supervisor'        => $cl['supervisor_display_name'] ?: $cl['supervisor_name'],
                        'Supervisor email'  => $cl['supervisor_email'] ?: $cl['supervisor_account_email'],
                    ]); ?>
                    <?php echo rows([
                        'Co-supervisor 1' => $cl['co_supervisor1_display_name'] ?: $cl['co_supervisor1_name'],
                        'Co-supervisor 2' => $cl['co_supervisor2_display_name'] ?: $cl['co_supervisor2_name'],
                    ], true); ?>
                    <tr><th>Supervisor decision</th><td><?php echo htmlspecialchars($supervisorLabels[$cl['supervisor_approval_status']] ?? (string)$cl['supervisor_approval_status']); ?>
                        <?php if (!empty($cl['supervisor_approval_date'])): ?> · <?php echo fdate($cl['supervisor_approval_date'], true); ?><?php endif; ?></td></tr>
                    <?php echo rows(['Supervisor comments' => $cl['supervisor_comments']]); ?>
                </table>
            </div>
            <?php endif; ?>

            <!-- Committee -->
            <div class="section">
                <h2>🗳️ Ethics Committee</h2>
                <?php if (in_array($cl['status'], ['approved', 'rejected'], true) || !empty($cl['reviewer_comments'])): ?>
                    <table class="details" style="margin-bottom:10px;">
                        <tr><th>Decision</th><td><span class="status-pill" style="background:<?php echo $statusColour; ?>"><?php echo htmlspecialchars($statusText); ?></span>
                            <?php if (!empty($cl['ethics_review_date'])): ?> · <?php echo fdate($cl['ethics_review_date'], true); ?><?php endif; ?></td></tr>
                        <?php if ($cl['status'] === 'approved'): ?>
                            <tr><th>Approved on</th><td><?php echo fdate($cl['approval_date']); ?></td></tr>
                            <tr><th>Valid until</th><td><?php echo fdate($cl['expiry_date']); ?></td></tr>
                        <?php endif; ?>
                        <?php echo rows(['Committee comments sent to the applicant' => $cl['reviewer_comments']]); ?>
                    </table>
                <?php endif; ?>

                <?php if (empty($votesByRound)): ?>
                    <span class="muted">No committee votes yet.</span>
                <?php endif; ?>
                <?php foreach ($votesByRound as $round => $votes): ?>
                    <div style="margin-top:8px;">
                        <strong>Round <?php echo (int)$round; ?></strong>
                        <?php echo $round === $currentRound ? '(current)' : '(before the applicant resubmitted)'; ?>
                        <?php foreach ($votes as $vote): ?>
                            <div class="vote">
                                <strong><?php echo htmlspecialchars($vote['reviewer_name']); ?></strong><?php echo (int)$vote['reviewer_id'] === $currentUserId ? ' (you)' : ''; ?>
                                — <?php echo $decisionLabels[$vote['decision']] ?? htmlspecialchars($vote['decision']); ?>
                                <?php if ($vote['decision'] === 'approved' && $vote['expiry_years']): ?>(<?php echo (int)$vote['expiry_years']; ?> yr<?php echo (int)$vote['expiry_years'] > 1 ? 's' : ''; ?>)<?php endif; ?>
                                <span class="muted"> · <?php echo fdate($vote['updated_at'], true); ?></span>
                                <div style="margin-top:4px;color:#444;"><?php echo v($vote['comments']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

                <?php if ($cl['status'] === 'ethics_review'): ?>
                    <p style="margin-top:12px;"><a href="ethics_review.php#clearance-<?php echo (int)$cl['id']; ?>">➜ Vote on this application in Ethics Review</a></p>
                <?php endif; ?>
            </div>

            <!-- History -->
            <div class="section">
                <h2>🕓 History</h2>
                <?php if (empty($history)): ?>
                    <span class="muted">No history recorded.</span>
                <?php endif; ?>
                <?php foreach ($history as $h): ?>
                    <div class="timeline-item">
                        <strong><?php echo htmlspecialchars($historyLabels[$h['action']] ?? ucfirst(str_replace('_', ' ', (string)$h['action']))); ?></strong>
                        <?php if (!empty($h['actor_name'])): ?> by <?php echo htmlspecialchars($h['actor_name']); ?><?php endif; ?>
                        <span class="muted"> · <?php echo fdate($h['action_date'], true); ?></span>
                        <?php if (!empty($h['comments']) && $h['comments'] !== 'Application submitted'): ?>
                            <div style="margin-top:4px;color:#444;"><?php echo v($h['comments']); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>
</body>
</html>
