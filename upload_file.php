<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'FileUpload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$submissionType = $_GET['type'] ?? '';
$submissionId = (int)($_GET['id'] ?? 0);

// SECURITY: $submissionType used to be concatenated straight into "$submissionType.'s'"
// and dropped into raw SQL as a table name below — since it came directly from
// $_GET['type'] with no validation, any logged-in user (including students) could
// inject arbitrary SQL via the type parameter (e.g. a UNION SELECT against the users
// table). Table names can't be bound as PDO parameters, so the fix is a strict
// whitelist, mirroring the one already used safely in delete.php.
$tableMap = [
    'article'    => 'articles',
    'conference' => 'conferences',
    'book'       => 'books',
    'chapter'    => 'book_chapters',
    'project'    => 'research_projects',
    'grant'      => 'grants',
    'patent'     => 'patents',
];

if (empty($submissionType) || $submissionId <= 0 || !isset($tableMap[$submissionType])) {
    $_SESSION['error'] = "Invalid submission.";
    header('Location: index.php');
    exit;
}

$tableName = $tableMap[$submissionType];

$fileUpload = new FileUpload($conn);
$userId = $_SESSION['user_id'];

// Verify ownership (user can only upload to their own submissions unless admin)
$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);
if (!$isAdmin) {
    $stmt = $conn->prepare("SELECT user_id FROM $tableName WHERE id = ?");
    $stmt->execute([$submissionId]);
    $owner = $stmt->fetchColumn();

    if ($owner != $userId) {
        $_SESSION['error'] = "Access denied.";
        header('Location: index.php');
        exit;
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
        $_SESSION['error'] = "Invalid security token. Please refresh and try again.";
    } else {
        try {
            $fileUpload->uploadFile($userId, $submissionType, $submissionId, $_FILES['file']);
            $_SESSION['success'] = "File uploaded successfully!";
        } catch (Exception $e) {
            $_SESSION['error'] = $e->getMessage();
        }
    }
    header("Location: upload_file.php?type=$submissionType&id=$submissionId");
    exit;
}

// Handle file deletion
// SECURITY: this used to be a plain GET link (?...&delete=<id>), which is
// forgeable by any third-party page that gets a logged-in user's browser to
// load that URL. Now requires POST with a valid CSRF token, same pattern
// used for deletion everywhere else in the app (see delete.php).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
        $_SESSION['error'] = "Invalid security token. Please refresh and try again.";
    } else {
        try {
            $fileUpload->deleteFile($_POST['delete'], $userId, $isAdmin);
            $_SESSION['success'] = "File deleted successfully!";
        } catch (Exception $e) {
            $_SESSION['error'] = $e->getMessage();
        }
    }
    header("Location: upload_file.php?type=$submissionType&id=$submissionId");
    exit;
}

// Get existing files
$files = $fileUpload->getFiles($submissionType, $submissionId);

// Get submission title (reuses the whitelisted $tableName resolved above)
$stmt = $conn->prepare("SELECT * FROM $tableName WHERE id = ?");
$stmt->execute([$submissionId]);
$submission = $stmt->fetch(PDO::FETCH_ASSOC);

$submissionTitle = '';
if ($submission) {
    $titleFields = [
        'article' => 'article',
        'conference' => 'title',
        'book' => 'title',
        'chapter' => 'chapter_title',
        'project' => 'title',
        'grant' => 'title',
        'patent' => 'title'
    ];
    $submissionTitle = $submission[$titleFields[$submissionType]] ?? 'Unknown';
}

$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Files - Research Portal</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/app-shell.css">
    <link rel="stylesheet" href="CSS/admin-stats.css">
    <link rel="stylesheet" href="CSS/upload-file.css">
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
        <?php if ($success): ?>
            <div class="alert alert-success">
                <strong>✓</strong> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error">
                <strong>✗</strong> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="page-header">
            <h1>📎 Manage Files</h1>
            <p>Upload documents and supporting files for your submission</p>
        </div>

        <div class="submission-info">
            <h3>For: <?php echo htmlspecialchars($submissionTitle); ?></h3>
            <p><strong>Type:</strong> <?php echo ucfirst($submissionType); ?> • <strong>Files:</strong> <?php echo count($files); ?></p>
        </div>

        <!-- Upload Form -->
        <form method="POST" enctype="multipart/form-data" id="uploadForm">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <div class="upload-zone" id="uploadZone" onclick="document.getElementById('fileInput').click()">
                <div class="upload-icon">📄</div>
                <h3>Drop files here or click to upload</h3>
                <p style="color: var(--text-secondary); margin: 1rem 0;">
                    Supported: PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX (Max 10MB)
                </p>
                <input type="file" name="file" id="fileInput" style="display: none;" required 
                       accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                <button type="button" class="btn-primary" onclick="event.stopPropagation(); document.getElementById('fileInput').click()">
                    Choose File
                </button>
            </div>
            <div id="selectedFile" style="display: none; text-align: center; margin: 1rem 0; background: white; padding: 1rem; border-radius: 8px;">
                Selected: <strong id="fileName"></strong>
                <button type="submit" class="btn-primary" style="margin-left: 1rem;">Upload File</button>
                <button type="button" class="btn-cancel" style="margin-left: 0.5rem;" onclick="clearSelection()">Cancel</button>
            </div>
        </form>

        <!-- Existing Files -->
        <?php if (!empty($files)): ?>
            <div class="file-list">
                <h3 style="margin: 0 0 1.5rem 0;">Uploaded Files (<?php echo count($files); ?>)</h3>
                <?php foreach ($files as $file): ?>
                    <div class="file-item">
                        <div class="file-icon">
                            <?php echo strtoupper(pathinfo($file['file_name'], PATHINFO_EXTENSION)); ?>
                        </div>
                        <div class="file-info">
                            <div class="file-name"><?php echo htmlspecialchars($file['file_original_name']); ?></div>
                            <div class="file-meta">
                                <?php echo FileUpload::formatFileSize($file['file_size']); ?> • 
                                Uploaded <?php echo date('M d, Y', strtotime($file['uploaded_at'])); ?>
                            </div>
                        </div>
                        <div class="file-actions">
                            <a href="download.php?file=<?php echo $file['id']; ?>" class="btn-small btn-edit">
                                Download
                            </a>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this file?')">
                                <input type="hidden" name="delete" value="<?php echo $file['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon">📂</div>
                <h3>No Files Uploaded</h3>
                <p>Upload supporting documents for this submission</p>
            </div>
        <?php endif; ?>

        <div style="margin-top: 2rem; text-align: center;">
            <a href="index.php" class="btn-cancel">Back to Dashboard</a>
        </div>
    </div>

    <script>
        const fileInput = document.getElementById('fileInput');
        const selectedFile = document.getElementById('selectedFile');
        const fileName = document.getElementById('fileName');
        const uploadZone = document.getElementById('uploadZone');

        fileInput.addEventListener('change', function() {
            if (this.files.length > 0) {
                fileName.textContent = this.files[0].name;
                selectedFile.style.display = 'block';
            }
        });

        function clearSelection() {
            fileInput.value = '';
            selectedFile.style.display = 'none';
        }

        // Drag and drop
        uploadZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.stopPropagation();
            uploadZone.classList.add('dragover');
        });

        uploadZone.addEventListener('dragleave', (e) => {
            e.preventDefault();
            e.stopPropagation();
            uploadZone.classList.remove('dragover');
        });

        uploadZone.addEventListener('drop', (e) => {
            e.preventDefault();
            e.stopPropagation();
            uploadZone.classList.remove('dragover');
            
            if (e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                fileName.textContent = e.dataTransfer.files[0].name;
                selectedFile.style.display = 'block';
            }
        });
    </script>
</body>
</html>