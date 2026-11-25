<?php
// Start session at the very top (hardened cookie flags — see session_init.php)
require_once 'session_init.php';

require_once 'db.php';
require_once __DIR__ . '/auth.php';
require_once 'ResearchProject.php';

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$projectObj = new ResearchProject($conn);
$error = "";
$isAdmin = isAdmin();

// Resolve the target id from POST (form resubmission) or GET (initial load).
$id = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
if (!$id) {
    header("Location: index.php");
    exit;
}

// Fetch the project and enforce ownership BEFORE displaying or updating anything.
// SECURITY: this used to be missing entirely — any logged-in user could view and
// overwrite any other user's research project just by changing ?id=. Only the
// owner or an admin may proceed past this point.
try {
    $project = $projectObj->getProjectById($id);
    if (!$project) {
        $_SESSION['error'] = "Research project not found.";
        header("Location: index.php");
        exit;
    }
    if (!$isAdmin && (int)$project['user_id'] !== (int)$_SESSION['user_id']) {
        $_SESSION['error'] = "You don't have permission to edit this research project.";
        header("Location: index.php");
        exit;
    }
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading research project.";
    header("Location: index.php");
    exit;
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
        $error = "Invalid security token. Please refresh and try again.";
    } else {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $startDate = trim($_POST['start_date']);
        $endDate = !empty($_POST['end_date']) ? trim($_POST['end_date']) : null;
        $funding = !empty($_POST['funding']) ? trim($_POST['funding']) : null;

        if (empty($title) || empty($description) || empty($startDate)) {
            $error = "Title, description, and start date are required.";
        } else {
            try {
                // Defense in depth: scope the UPDATE itself to the owner unless admin, so a
                // future refactor that drops the ownership check above can't silently reopen
                // the IDOR.
                $ownerScope = $isAdmin ? null : (int)$_SESSION['user_id'];
                $projectObj->updateProject($id, $title, $description, $startDate, $endDate, $funding, $ownerScope);
                $_SESSION['success'] = "✅ Research project updated successfully!";
                header("Location: index.php");
                exit;
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Research Project - Research Management System</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/app-shell.css">
    <link rel="stylesheet" href="CSS/submission-forms.css">
</head>
<body>

    <nav class="top-navbar">
        <div class="navbar-container">
            <div class="navbar-logo">
                <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCASU">
                <h2>Research Portal</h2>
            </div>
            <ul class="navbar-menu">
                <li><a href="index.php">Home</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <div class="form-container">
            <div class="form-header">
                <h1>Edit Research Project</h1>
                <p>Update your research project information</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <strong>✗</strong>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <div class="required-note">
                <strong>Note:</strong> All fields marked with <span class="required">*</span> are required.
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="id" value="<?php echo (int)$id; ?>">

                <div class="form-group">
                    <label for="title">Project Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        value="<?php echo htmlspecialchars($project['title']); ?>"
                        placeholder="e.g., Climate Change Impact Study"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="5"
                        placeholder="Provide detailed information about the research project"
                    ><?php echo htmlspecialchars($project['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="start_date">Start Date <span class="required">*</span></label>
                        <input
                            type="date"
                            id="start_date"
                            name="start_date"
                            required
                            value="<?php echo htmlspecialchars($project['start_date']); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="end_date">End Date</label>
                        <input
                            type="date"
                            id="end_date"
                            name="end_date"
                            value="<?php echo htmlspecialchars($project['end_date'] ?? ''); ?>"
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="funding">Funding Amount</label>
                    <input
                        type="text"
                        id="funding"
                        name="funding"
                        value="<?php echo htmlspecialchars($project['funding_amount'] ?? ''); ?>"
                        placeholder="e.g., K50,000 or $10,000"
                    >
                    <small style="color: var(--text-secondary); font-size: 0.875rem;">Enter the funding amount with currency symbol</small>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Update Project</button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
