<?php
/**
 * File Upload Handler for Ethical Clearance
 * Handles secure file uploads for:
 *   - Proof of Payment (PDF only)
 *   - Research Attachment (PDF or Word)
 */

require_once __DIR__ . '/paths.php';

/**
 * Upload directory configuration
 * Files stored under RMS_DATA_DIR (outside the deployed code, see paths.php),
 * served via download scripts. DB keeps the relative 'uploads/...' path.
 */
define('UPLOAD_ROOT_DIR', RMS_DATA_DIR . '/uploads');
define('UPLOAD_BASE_DIR', UPLOAD_ROOT_DIR . '/ethical_clearance');

/**
 * .htaccess dropped into the uploads root (see uploads.htaccess.example).
 */
define('UPLOADS_HTACCESS', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
    . "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n");

/**
 * Ensure the uploads root exists and carries a deny-all .htaccess.
 */
function ensureUploadsRootProtected() {
    if (!is_dir(UPLOAD_ROOT_DIR) && !mkdir(UPLOAD_ROOT_DIR, 0750, true) && !is_dir(UPLOAD_ROOT_DIR)) {
        throw new Exception("Could not create upload directory");
    }
    $htaccess = UPLOAD_ROOT_DIR . '/.htaccess';
    if (!file_exists($htaccess) || strpos((string)file_get_contents($htaccess), 'Require all denied') === false) {
        file_put_contents($htaccess, UPLOADS_HTACCESS);
    }
}

/**
 * Generate a stored filename that never contains user input:
 * '<prefix>_<timestamp>_<random hex>.<ext>'.
 */
function generateStoredFilename($prefix, $extension) {
    $prefix = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$prefix);
    $extension = preg_replace('/[^a-z0-9]/', '', strtolower((string)$extension));
    return $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
}

/**
 * Whether the detected MIME type is acceptable for $extension. Office formats
 * are reported inconsistently by libmagic, so legacy OLE formats also accept
 * the generic OLE types, and OOXML (zip-based) formats also accept
 * application/zip / application/octet-stream when the file starts with the
 * ZIP signature.
 */
function isAllowedMimeForExtension($extension, $mimeType, $tmpPath, array $allowedMap) {
    $allowed = $allowedMap[$extension] ?? [];
    if (in_array($mimeType, $allowed, true)) {
        return true;
    }
    if (in_array($extension, ['doc', 'xls', 'ppt'], true)) {
        return in_array($mimeType, ['application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'], true);
    }
    if (in_array($extension, ['docx', 'xlsx', 'pptx'], true)
        && in_array($mimeType, ['application/zip', 'application/octet-stream'], true)) {
        $fh = @fopen($tmpPath, 'rb');
        if (!$fh) {
            return false;
        }
        $magic = fread($fh, 4);
        fclose($fh);
        return $magic === "PK\x03\x04";
    }
    return false;
}

/**
 * Allowed file types per upload type
 */
define('ALLOWED_PAYMENT_TYPES', ['pdf']);
define('ALLOWED_RESEARCH_TYPES', ['pdf', 'doc', 'docx']);

/**
 * Max file sizes (in bytes)
 */
define('MAX_PAYMENT_SIZE', 5 * 1024 * 1024);   // 5 MB
define('MAX_RESEARCH_SIZE', 20 * 1024 * 1024); // 20 MB

/**
 * MIME types whitelist (defense in depth)
 */
define('ALLOWED_MIME_TYPES', [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
]);

/**
 * Ensure upload directory exists with secure permissions
 */
function ensureUploadDir($subdir = '') {
    $dir = UPLOAD_BASE_DIR . ($subdir ? "/{$subdir}" : '');

    // Deny-all .htaccess in the uploads root covers every subfolder.
    ensureUploadsRootProtected();

    if (!is_dir($dir)) {
        if (!mkdir($dir, 0750, true)) {
            throw new Exception("Could not create upload directory");
        }

        // Create index.php to prevent directory listing
        $index = $dir . '/index.php';
        if (!file_exists($index)) {
            file_put_contents($index, "<?php // Silence is golden\n");
        }
    }

    return $dir;
}

/**
 * Validate and upload a file
 *
 * @param array $file        $_FILES['fieldname'] array
 * @param string $type       'payment' or 'research'
 * @param string $appNumber  Application number for organizing files
 * @return array ['success' => bool, 'path' => string, 'filename' => string, 'error' => string]
 */
function uploadClearanceFile($file, $type, $appNumber) {
    // Check if file was uploaded
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'No file uploaded'];
    }

    // Check upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds PHP upload limit',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form limit',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION  => 'Upload stopped by extension',
        ];
        return ['success' => false, 'error' => $errors[$file['error']] ?? 'Unknown upload error'];
    }

    // Configure based on type
    if ($type === 'payment') {
        $allowedExts = ALLOWED_PAYMENT_TYPES;
        $maxSize = MAX_PAYMENT_SIZE;
        $typeLabel = 'Proof of Payment';
    } elseif ($type === 'research') {
        $allowedExts = ALLOWED_RESEARCH_TYPES;
        $maxSize = MAX_RESEARCH_SIZE;
        $typeLabel = 'Research Attachment';
    } else {
        return ['success' => false, 'error' => 'Invalid file type configuration'];
    }

    // Check size
    if ($file['size'] > $maxSize) {
        $maxMB = $maxSize / (1024 * 1024);
        return ['success' => false, 'error' => "{$typeLabel} exceeds {$maxMB}MB limit"];
    }

    if ($file['size'] === 0) {
        return ['success' => false, 'error' => "{$typeLabel} file is empty"];
    }

    // Get and validate extension
    $originalName = $file['name'];
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!in_array($extension, $allowedExts)) {
        $allowed = strtoupper(implode(', ', $allowedExts));
        return ['success' => false, 'error' => "{$typeLabel} must be: {$allowed}"];
    }

    // Validate MIME type (defense in depth)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isAllowedMimeForExtension($extension, $mimeType, $file['tmp_name'], ALLOWED_MIME_TYPES)) {
        return ['success' => false, 'error' => "{$typeLabel} file content doesn't match extension"];
    }

    // Ensure target directory exists
    try {
        $subdir = preg_replace('/[^a-zA-Z0-9_-]/', '_', $appNumber);
        $targetDir = ensureUploadDir($subdir);
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }

    // Generate secure filename (no user-supplied text; the original name is
    // returned as 'filename' and stored in the *_filename DB column).
    $newFilename = generateStoredFilename($type, $extension);
    $targetPath = $targetDir . '/' . $newFilename;

    // Move file
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => false, 'error' => "Failed to save {$typeLabel}"];
    }

    // Set restrictive permissions
    chmod($targetPath, 0640);

    // Return relative path for database storage
    $relativePath = "uploads/ethical_clearance/{$subdir}/{$newFilename}";

    return [
        'success'  => true,
        'path'     => $relativePath,
        'filename' => $originalName,
        'size'     => $file['size'],
        'type'     => $extension,
    ];
}

/**
 * Delete uploaded file (when removing/replacing)
 */
function deleteClearanceFile($relativePath) {
    if (empty($relativePath)) return true;

    $fullPath = rms_data_path($relativePath);

    // Security: ensure path is within upload directory
    if (!rms_path_within($fullPath, UPLOAD_BASE_DIR)) {
        return false; // Missing file or path traversal attempt
    }

    $realFile = realpath($fullPath);
    if ($realFile !== false && is_file($realFile)) {
        return unlink($realFile);
    }

    return true;
}

/**
 * Format file size for display
 */
function formatFileSize($bytes) {
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1024 * 1024) return round($bytes / 1024, 1) . ' KB';
    return round($bytes / (1024 * 1024), 2) . ' MB';
}

// ===========================
// FileUpload (class)
// ===========================
//
// upload_file.php and download.php were written against a `FileUpload`
// *class* (getFileById/uploadFile/deleteFile/getFiles + a static
// formatFileSize) that never actually existed anywhere in the codebase —
// only the standalone ethical-clearance functions above did. Every request
// to those two pages would have fatally errored on `new FileUpload($conn)`.
//
// This class is a separate, general-purpose "attach files to any research
// submission" feature (article/conference/book/chapter/project/grant/
// patent), backed by the `submission_files` table that already exists in
// the schema with exactly the columns those two pages expect
// (file_name, file_original_name, file_path, file_type, file_size,
// uploaded_at). It intentionally does not touch uploadClearanceFile() etc.
// above, which remain the ethical-clearance workflow's own upload path.
class FileUpload {
    private $conn;

    /** Whitelist of submission types -> table names. Never build a table
     *  name from user input — mirrors the same whitelist already used in
     *  upload_file.php and delete.php. */
    private static $tableMap = [
        'article'    => 'articles',
        'conference' => 'conferences',
        'book'       => 'books',
        'chapter'    => 'book_chapters',
        'project'    => 'research_projects',
        'grant'      => 'grants',
        'patent'     => 'patents',
    ];

    private static $allowedMimeTypes = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls'  => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ppt'  => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    ];

    const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10MB — matches the limit already advertised in upload_file.php's UI

    public function __construct($db) {
        $this->conn = $db;
    }

    private function uploadBaseDir() {
        return UPLOAD_ROOT_DIR . '/submissions';
    }

    /**
     * Ensure the upload directory (and its lockdown files) exist, mirroring
     * ensureUploadDir() above for the ethical-clearance uploads.
     */
    private function ensureDir($subdir) {
        $base = $this->uploadBaseDir();
        $dir = $base . '/' . $subdir;

        ensureUploadsRootProtected();
        if (!is_dir($base)) {
            mkdir($base, 0750, true);
        }

        if (!is_dir($dir)) {
            if (!mkdir($dir, 0750, true)) {
                throw new Exception("Could not create upload directory");
            }
            file_put_contents($dir . '/index.php', "<?php // Silence is golden\n");
        }

        return $dir;
    }

    /**
     * Fetch a single file's metadata by id. Returns the raw DB row (with
     * file_path resolved to an absolute filesystem path) or null.
     *
     * NOTE: this does not itself enforce access control — callers (e.g.
     * download.php) must call canAccessFile() with the current user before
     * serving the file. Keeping the check separate lets admin tooling fetch
     * any file's metadata without silently also granting file bytes.
     */
    public function getFileById($fileId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM submission_files WHERE id = ?");
            $stmt->execute([(int)$fileId]);
            $file = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($file) {
                $file['file_path'] = rms_data_path($file['file_path']);
            }
            return $file ?: null;
        } catch (PDOException $e) {
            throw new Exception("Error fetching file: " . $e->getMessage());
        }
    }

    /**
     * Whether $userId may access this file: an admin, the person who
     * uploaded it, or the owner of the submission it's attached to.
     *
     * SECURITY: download.php used to serve any file to any logged-in user
     * who guessed/incremented ?file=<id> — no ownership check at all. This
     * is the check that closes that IDOR.
     */
    public function canAccessFile($file, $userId, $isAdmin = false) {
        if ($isAdmin) {
            return true;
        }
        if (!empty($file['user_id']) && (int)$file['user_id'] === (int)$userId) {
            return true;
        }

        $type = $file['submission_type'] ?? null;
        if (!isset(self::$tableMap[$type])) {
            return false;
        }

        try {
            $table = self::$tableMap[$type];
            $stmt = $this->conn->prepare("SELECT user_id FROM $table WHERE id = ?");
            $stmt->execute([(int)$file['submission_id']]);
            $ownerId = $stmt->fetchColumn();
            return $ownerId !== false && (int)$ownerId === (int)$userId;
        } catch (PDOException $e) {
            error_log("canAccessFile ownership check failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Validate and store an uploaded file against a research submission.
     *
     * @param int $userId
     * @param string $submissionType One of the whitelisted keys above
     * @param int $submissionId
     * @param array $fileArray A single $_FILES[...] entry
     * @return int The new submission_files.id
     */
    public function uploadFile($userId, $submissionType, $submissionId, $fileArray) {
        if (!isset(self::$tableMap[$submissionType])) {
            throw new Exception("Invalid submission type.");
        }

        if (!isset($fileArray) || $fileArray['error'] === UPLOAD_ERR_NO_FILE) {
            throw new Exception("No file was uploaded.");
        }

        if ($fileArray['error'] !== UPLOAD_ERR_OK) {
            $errors = [
                UPLOAD_ERR_INI_SIZE   => 'File exceeds the server upload limit',
                UPLOAD_ERR_FORM_SIZE  => 'File exceeds the form upload limit',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                UPLOAD_ERR_EXTENSION  => 'Upload stopped by a server extension',
            ];
            throw new Exception($errors[$fileArray['error']] ?? 'Unknown upload error');
        }

        if ($fileArray['size'] <= 0) {
            throw new Exception("Uploaded file is empty.");
        }

        if ($fileArray['size'] > self::MAX_FILE_SIZE) {
            $maxMB = self::MAX_FILE_SIZE / (1024 * 1024);
            throw new Exception("File exceeds the {$maxMB}MB limit.");
        }

        $originalName = $fileArray['name'];
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!isset(self::$allowedMimeTypes[$extension])) {
            $allowed = strtoupper(implode(', ', array_keys(self::$allowedMimeTypes)));
            throw new Exception("Unsupported file type. Allowed: {$allowed}");
        }

        // Defense in depth: verify the actual file content, not just the
        // extension the browser reported.
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $fileArray['tmp_name']);
        finfo_close($finfo);

        if (!isAllowedMimeForExtension($extension, $mimeType, $fileArray['tmp_name'], self::$allowedMimeTypes)) {
            throw new Exception("File content doesn't match its extension.");
        }

        $subdir = $submissionType . '_' . (int)$submissionId;
        $targetDir = $this->ensureDir($subdir);

        // Stored name never contains user input; the original name is kept
        // only in submission_files.file_original_name.
        $newFilename = generateStoredFilename($submissionType, $extension);
        $targetPath = $targetDir . '/' . $newFilename;

        if (!move_uploaded_file($fileArray['tmp_name'], $targetPath)) {
            throw new Exception("Failed to save the uploaded file.");
        }
        chmod($targetPath, 0640);

        $relativePath = "uploads/submissions/{$subdir}/{$newFilename}";

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO submission_files
                    (user_id, submission_type, submission_id, file_name, file_original_name, file_path, file_type, file_size)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId,
                $submissionType,
                (int)$submissionId,
                $newFilename,
                $originalName,
                $relativePath,
                $extension,
                $fileArray['size'],
            ]);
            return (int)$this->conn->lastInsertId();
        } catch (PDOException $e) {
            // Don't leave an orphaned file on disk if the DB insert failed.
            @unlink($targetPath);
            error_log("FileUpload insert failed: " . $e->getMessage());
            throw new Exception("Failed to record uploaded file.");
        }
    }

    /**
     * Delete a file the caller is entitled to delete (uploader, submission
     * owner, or admin).
     */
    public function deleteFile($fileId, $userId, $isAdmin = false) {
        $file = $this->getFileById($fileId);
        if (!$file) {
            throw new Exception("File not found.");
        }
        if (!$this->canAccessFile($file, $userId, $isAdmin)) {
            throw new Exception("You don't have permission to delete this file.");
        }

        // Security: ensure the resolved path is actually within the upload
        // directory before unlinking, same guard as deleteClearanceFile().
        if (rms_path_within($file['file_path'], $this->uploadBaseDir())) {
            @unlink(realpath($file['file_path']));
        }

        try {
            $stmt = $this->conn->prepare("DELETE FROM submission_files WHERE id = ?");
            return $stmt->execute([(int)$fileId]);
        } catch (PDOException $e) {
            throw new Exception("Failed to delete file record: " . $e->getMessage());
        }
    }

    /**
     * List all files attached to a given submission.
     */
    public function getFiles($submissionType, $submissionId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT * FROM submission_files
                WHERE submission_type = ? AND submission_id = ?
                ORDER BY uploaded_at DESC
            ");
            $stmt->execute([$submissionType, (int)$submissionId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching files: " . $e->getMessage());
        }
    }

    /**
     * Static formatter used directly as FileUpload::formatFileSize(...) by
     * upload_file.php's template.
     */
    public static function formatFileSize($bytes) {
        return formatFileSize($bytes);
    }
}
