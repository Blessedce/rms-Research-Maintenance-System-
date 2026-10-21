<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Article.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$articleObj = new Article($conn);
$error = "";
$success = "";

// Get article ID from URL
if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$articleId = (int)$_GET['id'];
$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);

// Fetch article data and enforce ownership BEFORE displaying or updating anything.
// SECURITY: this used to be missing entirely — any logged-in user could view and
// overwrite any other user's article just by changing ?id=. Only the owner or an
// admin may proceed past this point.
try {
    $article = $articleObj->getArticleById($articleId);
    if (!$article) {
        $_SESSION['error'] = "Article not found.";
        header('Location: index.php');
        exit;
    }
    if (!$isAdmin && (int)$article['user_id'] !== (int)$_SESSION['user_id']) {
        $_SESSION['error'] = "You don't have permission to edit this article.";
        header('Location: index.php');
        exit;
    }
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading article.";
    header('Location: index.php');
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        $journal = htmlspecialchars(trim($_POST['journal']), ENT_QUOTES, 'UTF-8');
        $articleTitle = htmlspecialchars(trim($_POST['article']), ENT_QUOTES, 'UTF-8');
        $publicationDate = trim($_POST['publication_date']);
        $schoolId = (int)$_POST['school_id'];
        $issnNumber = htmlspecialchars(trim($_POST['issn_number']), ENT_QUOTES, 'UTF-8');

        if (empty($journal) || empty($articleTitle) || empty($publicationDate) || empty($schoolId) || empty($issnNumber)) {
            throw new Exception("All fields are required.");
        }

        // Defense in depth: scope the UPDATE itself to the owner unless admin, so a
        // future refactor that drops the ownership check above can't silently reopen
        // the IDOR.
        $ownerScope = $isAdmin ? null : (int)$_SESSION['user_id'];
        if ($articleObj->updateArticle($articleId, $journal, $articleTitle, $publicationDate, $schoolId, $issnNumber, $ownerScope)) {
            $_SESSION['success'] = "✓ Article updated successfully!";
            header('Location: index.php');
            exit;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get schools for dropdown
try {
    $schools = $conn->query("SELECT id, name FROM schools ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Unable to load schools.";
    $schools = [];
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
    <title>Edit Article - Research Management System</title>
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
                <h1>Edit Journal Article</h1>
                <p>Update your journal article information</p>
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
                    <label for="journal">Journal Name <span class="required">*</span></label>
                    <input
                        type="text"
                        id="journal"
                        name="journal"
                        required
                        value="<?php echo htmlspecialchars($article['journal']); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="article">Article Title <span class="required">*</span></label>
                    <textarea
                        id="article"
                        name="article"
                        required
                        rows="3"
                    ><?php echo htmlspecialchars($article['article']); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="publication_date">Publication Date <span class="required">*</span></label>
                    <input
                        type="date"
                        id="publication_date"
                        name="publication_date"
                        required
                        max="<?php echo date('Y-m-d'); ?>"
                        value="<?php echo htmlspecialchars($article['publication_date']); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="school_id">School/Department <span class="required">*</span></label>
                    <select id="school_id" name="school_id" required>
                        <option value="">-- Select School --</option>
                        <?php foreach ($schools as $school): ?>
                            <option value="<?php echo $school['id']; ?>"
                                <?php echo ($article['school_id'] == $school['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($school['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="issn_number">ISSN Number <span class="required">*</span></label>
                    <input
                        type="text"
                        id="issn_number"
                        name="issn_number"
                        required
                        pattern="[0-9]{4}-[0-9]{3}[0-9X]"
                        value="<?php echo htmlspecialchars($article['ISSN_number'] ?? ''); ?>"
                    >
                    <small style="color: var(--text-secondary); font-size: 0.875rem;">Format: XXXX-XXXX</small>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Update Article</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Auto-format ISSN
        document.getElementById('issn_number').addEventListener('input', function(e) {
            let value = e.target.value.replace(/[^0-9X]/g, '');
            if (value.length > 4) {
                value = value.slice(0, 4) + '-' + value.slice(4, 8);
            }
            e.target.value = value;
        });
    </script>

</body>
</html>
