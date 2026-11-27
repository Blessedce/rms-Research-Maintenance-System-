<?php
/**
 * Admin -> Letter signatories: who signs the Ethical Approval letter.
 * Adding a new Director (name, title, closing line, signature image, start
 * date) needs no code change or deploy. Each letter uses whoever was in office
 * on its approval date, so old approvals keep the previous Director.
 */
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';
require_once 'LetterSignatory.php';

requireAdmin();

$model = new LetterSignatory($conn);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('Your session expired. Please reload the page and try again.');
        }
        if (($_POST['do'] ?? '') === 'add') {
            $newId = $model->add(
                $_POST['name'] ?? '',
                $_POST['title'] ?? '',
                $_POST['closing'] ?? '',
                $_POST['effective_from'] ?? '',
                $_FILES['signature'] ?? null,
                getCurrentUserId()
            );
            logAudit($conn, 'LETTER_SIGNATORY_ADDED', 'letter_signatories', $newId);
            setFlashMessage('Signatory added. Use "Preview letter" below to check how the letter looks.', 'success');
        } elseif (($_POST['do'] ?? '') === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $model->delete($id);
            logAudit($conn, 'LETTER_SIGNATORY_REMOVED', 'letter_signatories', $id);
            setFlashMessage('Signatory removed.', 'success');
        }
        header('Location: letter_signatories.php');
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$rows = $model->all();
$flash = getFlashMessage();
$csrf = generateCSRFToken();
function fd($date) { return htmlspecialchars(date('j F Y', strtotime($date))); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Letter Signatories - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/layout.css">
    <style>
        body { background: var(--zcas-white); padding: 0; }
        .panel { background: #fff; border: 1px solid #e3e6ee; border-radius: 10px; padding: 20px 22px; margin: 18px 0; }
        .panel h2 { font-size: 18px; margin: 0 0 6px; color: var(--zcas-navy); }
        .help { color: #555; font-size: 14px; line-height: 1.6; margin-bottom: 12px; }
        table.sig { width: 100%; border-collapse: collapse; font-size: 14px; }
        table.sig th, table.sig td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #eef0f4; vertical-align: middle; }
        table.sig th { color: #555; font-weight: 600; background: #f8f9fb; }
        .pill { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; color: #fff; }
        .pill.current { background: #1e8e3e; } .pill.future { background: #1967d2; } .pill.past { background: #8a8f98; }
        .sig-thumb { max-width: 160px; max-height: 44px; background: #fff; }
        .btn-small { display: inline-block; padding: 6px 12px; border-radius: 6px; font-size: 13px; font-weight: 600;
                     text-decoration: none; border: none; cursor: pointer; }
        .btn-preview { background: var(--zcas-navy, #1b2a4a); color: #fff; }
        .btn-remove { background: #fdecea; color: #a50e0e; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 18px; }
        .form-grid label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 5px; }
        .form-grid input[type=text], .form-grid input[type=date] { width: 100%; padding: 9px 10px; border: 1px solid #cfd4dc; border-radius: 6px; font-size: 14px; }
        .form-grid .hint { color: #777; font-size: 12.5px; margin-top: 4px; }
        .btn-add { margin-top: 16px; padding: 10px 20px; background: var(--zcas-gold, #E4A024); color: #1b1b1b; border: none;
                   border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 14px; }
        .alert-box { padding: 12px 14px; border-radius: 8px; margin: 12px 0; font-size: 14px; }
        .alert-box.ok { background: #e6f4ea; color: #1e5631; } .alert-box.err { background: #fdecea; color: #8a1c1c; }
        @media (max-width: 760px) { .form-grid { grid-template-columns: 1fr; } table.sig { font-size: 13px; } }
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
                <li><a href="admin.php">Admin</a></li>
                <li><a href="users.php">Manage Users</a></li>
                <li><a href="ethics_review.php">Ethics Review</a></li>
                <li><a href="letter_signatories.php" class="active">Letter Signatories</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <div class="page-header">
            <div class="page-header-icon">✍️</div>
            <div class="page-header-text">
                <span class="user-badge-header">🛡️ Administrator Portal</span>
                <h1>Letter Signatories</h1>
                <p>Who signs the Ethical Approval letter. Each letter is signed by whoever was Director on its approval date.</p>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert-box <?php echo $flash['type'] === 'success' ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($flash['message']); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-box err"><strong>Not saved:</strong> <?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="panel">
            <h2>Signatories</h2>
            <p class="help">Old approvals keep the Director who was in office when they were approved, even if reprinted later.
                A signatory can only be removed if no approval letter has been issued in their period.</p>
            <table class="sig">
                <tr><th>Signatory</th><th>Closing line</th><th>Signature</th><th>Effective from</th><th>Letters</th><th></th></tr>
                <?php foreach ($rows as $r): $url = LetterSignatory::signatureUrl($r); ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($r['name']); ?></strong><br>
                            <span style="color:#666;"><?php echo htmlspecialchars($r['title']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($r['closing']); ?></td>
                        <td><?php if ($url): ?><img class="sig-thumb" src="<?php echo htmlspecialchars($url); ?>" alt="Signature"><?php else: ?><span style="color:#999;">none</span><?php endif; ?></td>
                        <td>
                            <?php echo $r['effective_from'] <= '2000-01-01' ? 'From the start' : fd($r['effective_from']); ?><br>
                            <?php if ($r['is_current']): ?><span class="pill current">Current</span>
                            <?php elseif ($r['is_future']): ?><span class="pill future">Starts later</span>
                            <?php else: ?><span class="pill past">Previous</span><?php endif; ?>
                        </td>
                        <td><?php echo (int)$r['letters_issued']; ?></td>
                        <td style="white-space:nowrap;">
                            <a class="btn-small btn-preview" href="approval_letter.php?preview_signatory=<?php echo (int)$r['id']; ?>" target="_blank">Preview letter</a>
                            <?php if ((int)$r['letters_issued'] === 0 && count($rows) > 1): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Remove <?php echo htmlspecialchars(addslashes($r['name']), ENT_QUOTES); ?> as a signatory?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                                    <input type="hidden" name="do" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                    <button type="submit" class="btn-small btn-remove">Remove</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="panel">
            <h2>Add a new Director</h2>
            <p class="help">Enter the new Director's details and the date they take office. Approvals from that date onwards are signed by them;
                earlier approvals keep the previous Director. You can set a future date in advance. The date can't be earlier
                than the latest approval already issued, so letters students already hold never change.</p>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                <input type="hidden" name="do" value="add">
                <div class="form-grid">
                    <div>
                        <label for="name">Name as it should appear</label>
                        <input type="text" id="name" name="name" maxlength="150" required placeholder="e.g. Dr. Kiru Sichoongwe"
                               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
                    </div>
                    <div>
                        <label for="title">Title</label>
                        <input type="text" id="title" name="title" maxlength="150" required
                               value="<?php echo htmlspecialchars($_POST['title'] ?? 'Director - Research and Innovation'); ?>">
                    </div>
                    <div>
                        <label for="closing">Closing line</label>
                        <input type="text" id="closing" name="closing" maxlength="60" required
                               value="<?php echo htmlspecialchars($_POST['closing'] ?? 'Kind regards,'); ?>">
                        <div class="hint">Shown above the signature, e.g. "Regards," or "Kind regards,".</div>
                    </div>
                    <div>
                        <label for="effective_from">Signs letters approved from</label>
                        <input type="date" id="effective_from" name="effective_from" required
                               value="<?php echo htmlspecialchars($_POST['effective_from'] ?? date('Y-m-d')); ?>">
                    </div>
                    <div style="grid-column: 1 / -1;">
                        <label for="signature">Signature image</label>
                        <input type="file" id="signature" name="signature" accept="image/png,image/jpeg" required>
                        <div class="hint">PNG or JPEG, up to 2 MB, ideally on a white or transparent background, cropped close to the signature.</div>
                    </div>
                </div>
                <button type="submit" class="btn-add">➕ Add signatory</button>
            </form>
        </div>
    </div>
</body>
</html>
