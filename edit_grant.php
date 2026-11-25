<?php
// Start session at the very top (hardened cookie flags — see session_init.php)
require_once 'session_init.php';

require_once 'db.php';
require_once __DIR__ . '/auth.php';
require_once 'Grant.php';

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$grantObj = new Grant($conn);
$error = "";
$isAdmin = isAdmin();

// Resolve the target id from POST (form resubmission) or GET (initial load).
$id = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
if (!$id) {
    header("Location: index.php");
    exit;
}

// Fetch the grant and enforce ownership BEFORE displaying or updating anything.
// SECURITY: this used to be missing entirely — any logged-in user could view and
// overwrite any other user's grant just by changing ?id=. Only the owner or an
// admin may proceed past this point.
try {
    $grant = $grantObj->getGrantById($id);
    if (!$grant) {
        $_SESSION['error'] = "Grant not found.";
        header("Location: index.php");
        exit;
    }
    if (!$isAdmin && (int)$grant['user_id'] !== (int)$_SESSION['user_id']) {
        $_SESSION['error'] = "You don't have permission to edit this grant.";
        header("Location: index.php");
        exit;
    }
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading grant.";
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
        $grantDate = trim($_POST['grant_date']);
        $amountRaw = str_replace(',', '', trim((string)($_POST['amount'] ?? '')));
        $amount = is_numeric($amountRaw) ? (float)$amountRaw : 0.0;
        $fundingAgency = trim($_POST['funding_agency']);

        if (empty($title) || empty($description) || empty($grantDate) || $amountRaw === '' || empty($fundingAgency)) {
            $error = "All fields are required.";
        } elseif (!is_numeric($amountRaw) || !is_finite($amount) || $amount <= 0 || $amount >= 1e13) {
            $error = "Please enter a valid amount greater than zero.";
        } else {
            try {
                // Defense in depth: scope the UPDATE itself to the owner unless admin, so a
                // future refactor that drops the ownership check above can't silently reopen
                // the IDOR.
                $ownerScope = $isAdmin ? null : (int)$_SESSION['user_id'];
                $grantObj->updateGrant($id, $title, $description, $grantDate, $amount, $fundingAgency, $ownerScope);
                $_SESSION['success'] = "✅ Grant updated successfully!";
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
    <title>Edit Grant - Research Management System</title>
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
                <h1>Edit Grant</h1>
                <p>Update your grant information</p>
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
                    <label for="title">Grant Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        value="<?php echo htmlspecialchars($grant['title']); ?>"
                        placeholder="e.g., Research Excellence Grant"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="5"
                        placeholder="Provide details about the grant"
                    ><?php echo htmlspecialchars($grant['description']); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="grant_date">Grant Date <span class="required">*</span></label>
                    <input
                        type="date"
                        id="grant_date"
                        name="grant_date"
                        required
                        value="<?php echo htmlspecialchars($grant['grant_date']); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="amount">Grant Amount <span class="required">*</span></label>
                    <input
                        type="text"
                        id="amount"
                        name="amount"
                        required
                        value="<?php echo htmlspecialchars($grant['amount']); ?>"
                        placeholder="e.g., 50000.00"
                    >
                    <small style="color: var(--text-secondary); font-size: 0.875rem;">Enter numeric value only (e.g., 50000.00)</small>
                </div>

                <div class="form-group">
                    <label for="funding_agency">Funding Agency <span class="required">*</span></label>
                    <input
                        type="text"
                        id="funding_agency"
                        name="funding_agency"
                        required
                        value="<?php echo htmlspecialchars($grant['funding_agency']); ?>"
                        placeholder="e.g., National Research Council"
                    >
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Update Grant</button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
