<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Patent.php';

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
        $applicationNumber = htmlspecialchars(trim($_POST['application_number']), ENT_QUOTES, 'UTF-8');
        $filingDate = trim($_POST['filing_date']);
        $grantDate = !empty($_POST['grant_date']) ? trim($_POST['grant_date']) : null;

        if (empty($title) || empty($description) || empty($applicationNumber) || empty($filingDate)) {
            throw new Exception("Title, description, application number, and filing date are required.");
        }

        $patentObj = new Patent($conn);
        if ($patentObj->submitPatent($_SESSION['user_id'], $title, $description, $applicationNumber, $filingDate, $grantDate)) {
            $_SESSION['success'] = "✓ Patent submitted successfully!";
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
    <title>Submit Patent - Research Management System</title>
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
                <h1>Submit Patent Application</h1>
                <p>Record your patent applications and granted patents</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <strong>✗</strong>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <div class="required-note">
                <strong>Note:</strong> Fields marked with <span class="required">*</span> are required. Grant date is optional.
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <div class="form-group">
                    <label for="title">Patent Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        placeholder="Enter the invention/patent title"
                        value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Patent Description <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="6"
                        placeholder="Describe the invention, its purpose, and key innovations"
                    ><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="application_number">Patent Application Number <span class="required">*</span></label>
                    <input
                        type="text"
                        id="application_number"
                        name="application_number"
                        required
                        placeholder="e.g., ZM/P/2024/001234"
                        value="<?php echo htmlspecialchars($_POST['application_number'] ?? ''); ?>"
                    >
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="filing_date">Filing Date <span class="required">*</span></label>
                        <input
                            type="date"
                            id="filing_date"
                            name="filing_date"
                            required
                            max="<?php echo date('Y-m-d'); ?>"
                            value="<?php echo htmlspecialchars($_POST['filing_date'] ?? ''); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="grant_date">Grant Date (Optional)</label>
                        <input
                            type="date"
                            id="grant_date"
                            name="grant_date"
                            max="<?php echo date('Y-m-d'); ?>"
                            value="<?php echo htmlspecialchars($_POST['grant_date'] ?? ''); ?>"
                        >
                        <small style="color: var(--text-secondary); font-size: 0.875rem;">Leave blank if not yet granted</small>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Submit Patent</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Prevent grant date from being before filing date
        document.getElementById('filing_date').addEventListener('change', function() {
            document.getElementById('grant_date').min = this.value;
        });
    </script>

</body>
</html>
