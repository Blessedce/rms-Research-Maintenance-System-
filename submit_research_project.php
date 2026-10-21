<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'ResearchProject.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'auth.php';
if (!canSubmitResearch()) {
    http_response_code(403);
    die('Access denied. Only lecturers, supervisors and administrators can submit research outputs.');
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        $title = htmlspecialchars(trim($_POST['title']), ENT_QUOTES, 'UTF-8');
        $description = htmlspecialchars(trim($_POST['description']), ENT_QUOTES, 'UTF-8');
        $startDate = trim($_POST['start_date']);
        $endDate = !empty($_POST['end_date']) ? trim($_POST['end_date']) : null;
        $fundingAmount = !empty($_POST['funding_amount']) ? floatval($_POST['funding_amount']) : null;

        if (empty($title) || empty($description) || empty($startDate)) {
            throw new Exception("Title, description, and start date are required.");
        }

        $projectObj = new ResearchProject($conn);
        if ($projectObj->submitResearchProject($_SESSION['user_id'], $title, $description, $startDate, $endDate, $fundingAmount)) {
            $_SESSION['success'] = "✓ Research project submitted successfully!";
            header('Location: index.php');
            exit;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Research Project - Research Management System</title>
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
                <h1>Submit Research Project</h1>
                <p>Track your ongoing and completed research projects</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <strong>✗</strong>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <div class="required-note">
                <strong>Note:</strong> Fields marked with <span class="required">*</span> are required. End date and funding amount are optional.
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <div class="form-group">
                    <label for="title">Project Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        placeholder="Enter the title of your research project"
                        value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Project Description <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="6"
                        placeholder="Describe the objectives, methodology, and expected outcomes of your research project"
                    ><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="start_date">Start Date <span class="required">*</span></label>
                        <input
                            type="date"
                            id="start_date"
                            name="start_date"
                            required
                            value="<?php echo htmlspecialchars($_POST['start_date'] ?? ''); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="end_date">End Date (Optional)</label>
                        <input
                            type="date"
                            id="end_date"
                            name="end_date"
                            value="<?php echo htmlspecialchars($_POST['end_date'] ?? ''); ?>"
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="funding_amount">Funding Amount in Kwacha (Optional)</label>
                    <input
                        type="number"
                        id="funding_amount"
                        name="funding_amount"
                        step="0.01"
                        min="0"
                        placeholder="0.00"
                        value="<?php echo htmlspecialchars($_POST['funding_amount'] ?? ''); ?>"
                    >
                    <small style="color: var(--text-secondary); font-size: 0.875rem;">Leave blank if not applicable</small>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Submit Project</button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
