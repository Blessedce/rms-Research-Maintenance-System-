<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Grant.php';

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
        $grantDate = trim($_POST['grant_date']);
        $amount = floatval($_POST['amount']);
        $fundingAgency = htmlspecialchars(trim($_POST['funding_agency']), ENT_QUOTES, 'UTF-8');

        if (empty($title) || empty($description) || empty($grantDate) || empty($amount) || empty($fundingAgency)) {
            throw new Exception("All fields are required.");
        }

        if ($amount <= 0) {
            throw new Exception("Grant amount must be greater than zero.");
        }

        $grantObj = new Grant($conn);
        if ($grantObj->submitGrant($_SESSION['user_id'], $title, $description, $grantDate, $amount, $fundingAgency)) {
            $_SESSION['success'] = "✓ Grant submitted successfully!";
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
    <title>Submit Grant - Research Management System</title>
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
                <h1>Submit Research Grant</h1>
                <p>Record grants and funding received for your research activities</p>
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

                <div class="form-group">
                    <label for="title">Grant Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        placeholder="Enter the grant or project title"
                        value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Grant Description <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="5"
                        placeholder="Describe the purpose and scope of the grant"
                    ><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="funding_agency">Funding Agency/Organization <span class="required">*</span></label>
                    <input
                        type="text"
                        id="funding_agency"
                        name="funding_agency"
                        required
                        placeholder="e.g., National Research Foundation"
                        value="<?php echo htmlspecialchars($_POST['funding_agency'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="amount">Grant Amount (K) <span class="required">*</span></label>
                    <input
                        type="number"
                        id="amount"
                        name="amount"
                        required
                        step="0.01"
                        min="0.01"
                        placeholder="0.00"
                        value="<?php echo htmlspecialchars($_POST['amount'] ?? ''); ?>"
                    >
                    <small style="color: var(--text-secondary); font-size: 0.875rem;">Amount in Zambian Kwacha</small>
                </div>

                <div class="form-group">
                    <label for="grant_date">Grant Award Date <span class="required">*</span></label>
                    <input
                        type="date"
                        id="grant_date"
                        name="grant_date"
                        required
                        max="<?php echo date('Y-m-d'); ?>"
                        value="<?php echo htmlspecialchars($_POST['grant_date'] ?? ''); ?>"
                    >
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Submit Grant</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Format amount with commas as user types
        document.getElementById('amount').addEventListener('blur', function(e) {
            if (this.value) {
                const formatted = parseFloat(this.value).toFixed(2);
                this.value = formatted;
            }
        });
    </script>

</body>
</html>
