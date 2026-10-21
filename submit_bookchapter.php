<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'BookChapter.php';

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

        $chapterTitle = htmlspecialchars(trim($_POST['chapter_title']), ENT_QUOTES, 'UTF-8');
        $chapterNumber = (int)$_POST['chapter_number'];
        $description = htmlspecialchars(trim($_POST['description']), ENT_QUOTES, 'UTF-8');
        $publicationDate = trim($_POST['publication_date']);

        if (empty($chapterTitle) || empty($chapterNumber) || empty($publicationDate)) {
            throw new Exception("Chapter title, number, and publication date are required.");
        }

        $bookChapterObj = new BookChapter($conn);
        if ($bookChapterObj->submitBookChapter($_SESSION['user_id'], $chapterTitle, $chapterNumber, $description, $publicationDate)) {
            $_SESSION['success'] = "✓ Book chapter submitted successfully!";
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
    <title>Submit Book Chapter - Research Management System</title>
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
                <h1>Submit Book Chapter</h1>
                <p>Record book chapters you've authored or co-authored</p>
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
                    <label for="chapter_title">Chapter Title <span class="required">*</span></label>
                    <input 
                        type="text" 
                        id="chapter_title" 
                        name="chapter_title" 
                        required
                        placeholder="Enter the title of your chapter"
                        value="<?php echo htmlspecialchars($_POST['chapter_title'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="chapter_number">Chapter Number <span class="required">*</span></label>
                    <input 
                        type="number" 
                        id="chapter_number" 
                        name="chapter_number" 
                        required
                        min="1"
                        placeholder="e.g., 3"
                        value="<?php echo htmlspecialchars($_POST['chapter_number'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description/Summary</label>
                    <textarea 
                        id="description" 
                        name="description" 
                        rows="5"
                        placeholder="Provide a brief description or summary of the chapter (optional)"
                    ><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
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
                    <button type="submit" class="btn-primary">Submit Chapter</button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
