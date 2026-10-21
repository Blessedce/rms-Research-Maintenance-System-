<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Conference.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conferenceObj = new Conference($conn);
$error = "";

if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$conferenceId = (int)$_GET['id'];
$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);

// Fetch conference data and enforce ownership BEFORE displaying or updating anything.
// SECURITY: this used to be missing entirely — any logged-in user could view and
// overwrite any other user's conference just by changing ?id=. Only the owner or an
// admin may proceed past this point.
try {
    $conference = $conferenceObj->getConferenceById($conferenceId);
    if (!$conference) {
        $_SESSION['error'] = "Conference not found.";
        header('Location: index.php');
        exit;
    }
    if (!$isAdmin && (int)$conference['user_id'] !== (int)$_SESSION['user_id']) {
        $_SESSION['error'] = "You don't have permission to edit this conference.";
        header('Location: index.php');
        exit;
    }
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading conference.";
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        $title = htmlspecialchars(trim($_POST['title']), ENT_QUOTES, 'UTF-8');
        $description = htmlspecialchars(trim($_POST['description']), ENT_QUOTES, 'UTF-8');
        $date = trim($_POST['date']);
        $location = htmlspecialchars(trim($_POST['location']), ENT_QUOTES, 'UTF-8');

        if (empty($title) || empty($description) || empty($date) || empty($location)) {
            throw new Exception("All fields are required.");
        }

        // Defense in depth: scope the UPDATE itself to the owner unless admin, so a
        // future refactor that drops the check above can't silently reopen the IDOR.
        if ($isAdmin) {
            $stmt = $conn->prepare("UPDATE conferences SET title = ?, description = ?, date = ?, location = ? WHERE id = ?");
            $params = [$title, $description, $date, $location, $conferenceId];
        } else {
            $stmt = $conn->prepare("UPDATE conferences SET title = ?, description = ?, date = ?, location = ? WHERE id = ? AND user_id = ?");
            $params = [$title, $description, $date, $location, $conferenceId, $_SESSION['user_id']];
        }
        if ($stmt->execute($params)) {
            $_SESSION['success'] = "✓ Conference updated successfully!";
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
    <title>Edit Conference - Research Management System</title>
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
                <h1>Edit Conference</h1>
                <p>Update your conference presentation information</p>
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
                    <label for="title">Conference/Presentation Title <span class="required">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        required
                        value="<?php echo htmlspecialchars($conference['title']); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description/Abstract <span class="required">*</span></label>
                    <textarea
                        id="description"
                        name="description"
                        required
                        rows="5"
                    ><?php echo htmlspecialchars($conference['description']); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="date">Conference Date <span class="required">*</span></label>
                    <input
                        type="date"
                        id="date"
                        name="date"
                        required
                        value="<?php echo htmlspecialchars($conference['date']); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="location">Location/Venue <span class="required">*</span></label>
                    <input
                        type="text"
                        id="location"
                        name="location"
                        required
                        value="<?php echo htmlspecialchars($conference['location']); ?>"
                    >
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Update Conference</button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>