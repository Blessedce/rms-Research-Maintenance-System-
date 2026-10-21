<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Book.php';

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
        $publicationDate = trim($_POST['publication_date']);

        if (empty($title) || empty($description) || empty($publicationDate)) {
            throw new Exception("All fields are required.");
        }

        $bookObj = new Book($conn);
        if ($bookObj->submitBook($_SESSION['user_id'], $title, $description, $publicationDate)) {
            $_SESSION['success'] = "✓ Book submitted successfully!";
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
    <title>Submit Book - Research Management System</title>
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
                <h1>Submit Book Publication</h1>
                <p>Add authored or co-authored books to your research portfolio</p>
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
                    <label for="title">Book Title <span class="required">*</span></label>
                    <input 
                        type="text" 
                        id="title" 
                        name="title" 
                        required
                        placeholder="Enter the full title of the book"
                        value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description/Summary <span class="required">*</span></label>
                    <textarea 
                        id="description" 
                        name="description" 
                        required
                        rows="6"
                        placeholder="Provide a brief summary or description of the book"
                    >
                        <?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="publication_date">Publication Date <span class="required">*</span></label>
                    <input 
                        type="date" 
                        id="publication_date" 
                        name="publication_date" 
                        required
                        max="<?php echo date('Y-m-d'); ?>"
                        value="<?php echo htmlspecialchars($_POST['publication_date'] ?? ''); ?>"
                    >
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Submit Book</button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
