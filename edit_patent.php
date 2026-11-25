<?php
// Start session at the very top (hardened cookie flags — see session_init.php)
require_once 'session_init.php';

require_once 'db.php';
require_once __DIR__ . '/auth.php';
require_once 'Patent.php';

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$patentObj = new Patent($conn);
$error = "";
$isAdmin = isAdmin();

// Resolve the target id from POST (form resubmission) or GET (initial load).
$id = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
if (!$id) {
    header("Location: index.php");
    exit;
}

// Fetch the patent and enforce ownership BEFORE displaying or updating anything.
// SECURITY: this used to be missing entirely — any logged-in user could view and
// overwrite any other user's patent just by changing ?id=. Only the owner or an
// admin may proceed past this point.
try {
    $patent = $patentObj->getPatentById($id);
    if (!$patent) {
        $_SESSION['error'] = "Patent not found.";
        header("Location: index.php");
        exit;
    }
    if (!$isAdmin && (int)$patent['user_id'] !== (int)$_SESSION['user_id']) {
        $_SESSION['error'] = "You don't have permission to edit this patent.";
        header("Location: index.php");
        exit;
    }
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading patent.";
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
        $applicationNumber = trim($_POST['application_number']);
        $filingDate = trim($_POST['filing_date']);
        $grantDate = !empty($_POST['grant_date']) ? trim($_POST['grant_date']) : null;

        if (empty($title) || empty($description) || empty($applicationNumber) || empty($filingDate)) {
            $error = "All required fields must be filled.";
        } elseif ($grantDate && strtotime($grantDate) < strtotime($filingDate)) {
            $error = "Grant date cannot be before filing date.";
        } else {
            try {
                // Defense in depth: scope the UPDATE itself to the owner unless admin, so a
                // future refactor that drops the ownership check above can't silently reopen
                // the IDOR.
                $ownerScope = $isAdmin ? null : (int)$_SESSION['user_id'];
                $patentObj->updatePatent($id, $title, $description, $applicationNumber, $filingDate, $grantDate, $ownerScope);
                $_SESSION['success'] = "✅ Patent updated successfully!";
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
    <title>Edit Patent - Research Management System</title>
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
                <h1>Edit Patent</h1>
                <p>Update your patent information</p>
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
                    <label for="title">Patent Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        value="<?php echo htmlspecialchars($patent['title']); ?>"
                        placeholder="e.g., Method for Data Encryption"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="5"
                        placeholder="Provide a detailed description of the patent"
                    ><?php echo htmlspecialchars($patent['description']); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="application_number">Application Number <span class="required">*</span></label>
                    <input
                        type="text"
                        id="application_number"
                        name="application_number"
                        required
                        value="<?php echo htmlspecialchars($patent['application_number']); ?>"
                        placeholder="e.g., ZM/P/2024/001"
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
                            value="<?php echo htmlspecialchars($patent['filing_date']); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="grant_date">Grant Date</label>
                        <input
                            type="date"
                            id="grant_date"
                            name="grant_date"
                            value="<?php echo htmlspecialchars($patent['grant_date'] ?? ''); ?>"
                        >
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Update Patent</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    // Validate that grant date is after filing date
    document.getElementById('grant_date').addEventListener('change', function() {
        const filingDate = document.getElementById('filing_date').value;
        const grantDate = this.value;

        if (grantDate && filingDate && new Date(grantDate) < new Date(filingDate)) {
            alert('Grant date cannot be before filing date.');
            this.value = '';
        }
    });
    </script>

</body>
</html>
