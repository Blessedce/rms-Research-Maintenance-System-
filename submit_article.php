<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'Article.php';

// Check if user is logged in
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
$success = "";

// Get schools for dropdown
try {
    $schools = $conn->query("SELECT id, name FROM schools ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Unable to load schools.";
    $schools = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Verify CSRF token
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        
        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        $journal = htmlspecialchars(trim($_POST['journal']), ENT_QUOTES, 'UTF-8');
        $article = htmlspecialchars(trim($_POST['article']), ENT_QUOTES, 'UTF-8');
        $publicationDate = trim($_POST['publication_date']);
        $schoolId = (int)$_POST['school_id'];
        $issnNumber = htmlspecialchars(trim($_POST['issn_number']), ENT_QUOTES, 'UTF-8');

        if (empty($journal) || empty($article) || empty($publicationDate) || empty($schoolId) || empty($issnNumber)) {
            throw new Exception("All fields are required.");
        }

        $articleObj = new Article($conn);
        $userId = $_SESSION['user_id'];
        
        if ($articleObj->submitArticle($userId, $journal, $article, $publicationDate, $schoolId, $issnNumber)) {
            $_SESSION['success'] = "✓ Article submitted successfully!";
            header('Location: index.php');
            exit;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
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
    <title>Submit Article - Research Management System</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/app-shell.css">
    <link rel="stylesheet" href="CSS/submission-forms.css">
</head>
<body>

    <!-- Top Navigation Bar -->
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
                <h1>Submit Journal Article</h1>
                <p>Add a new journal article publication to your research portfolio</p>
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
                        placeholder="e.g., Journal of Computer Science"
                        value="<?php echo htmlspecialchars($_POST['journal'] ?? ''); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="article">Article Title <span class="required">*</span></label>
                    <textarea 
                        id="article" 
                        name="article" 
                        required
                        rows="3"
                        placeholder="Enter the full title of your article"
                    ><?php echo htmlspecialchars($_POST['article'] ?? ''); ?></textarea>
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

                <div class="form-group">
                    <label for="school_id">School/Department <span class="required">*</span></label>
                    <select id="school_id" name="school_id" required>
                        <option value="">-- Select School --</option>
                        <?php foreach ($schools as $school): ?>
                            <option value="<?php echo $school['id']; ?>" 
                                <?php echo (isset($_POST['school_id']) && $_POST['school_id'] == $school['id']) ? 'selected' : ''; ?>>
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
                        placeholder="e.g., 1234-5678"
                        pattern="[0-9]{4}-[0-9]{3}[0-9X]"
                        title="Format: XXXX-XXXX (8 digits with hyphen)"
                        value="<?php echo htmlspecialchars($_POST['issn_number'] ?? ''); ?>"
                    >
                    <small style="color: var(--text-secondary); font-size: 0.875rem;">Format: XXXX-XXXX (e.g., 1234-5678)</small>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Submit Article</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Auto-format ISSN as user types
        document.getElementById('issn_number').addEventListener('input', function(e) {
            let value = e.target.value.replace(/[^0-9X]/g, '');
            if (value.length > 4) {
                value = value.slice(0, 4) + '-' + value.slice(4, 8);
            }
            e.target.value = value;
        });

        // Set max date to today
        document.getElementById('publication_date').max = new Date().toISOString().split('T')[0];
    </script>
</body>
</html>
