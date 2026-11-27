<?php
/**
 * Signatories of the Ethical Approval letter (the Director of Research and
 * Innovation), each effective from a date. See migration 20261127_001.
 */
require_once __DIR__ . '/paths.php';

class LetterSignatory {
    public const UPLOAD_SUBDIR = 'letter_signatures';
    public const MAX_SIGNATURE_BYTES = 2 * 1024 * 1024;
    public const ALLOWED_IMAGE_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'];

    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    /** Signatory in office on $date (Y-m-d); the earliest one if $date is before all of them. */
    public function forDate($date) {
        $stmt = $this->conn->prepare("
            SELECT * FROM letter_signatories
            WHERE effective_from <= ?
            ORDER BY effective_from DESC, id DESC
            LIMIT 1
        ");
        $stmt->execute([date('Y-m-d', strtotime($date ?: 'now'))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $row = $this->conn->query("SELECT * FROM letter_signatories ORDER BY effective_from ASC, id ASC LIMIT 1")
                              ->fetch(PDO::FETCH_ASSOC);
        }
        return $row ?: null;
    }

    public function find($id) {
        $stmt = $this->conn->prepare("SELECT * FROM letter_signatories WHERE id = ?");
        $stmt->execute([(int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * All signatories, newest first, with how many approved letters fall in
     * each one's period (letters_issued) and whether it is the current one.
     */
    public function all() {
        $rows = $this->conn->query("
            SELECT s.*, COALESCE(NULLIF(u.full_name, ''), u.username) AS created_by_name
            FROM letter_signatories s
            LEFT JOIN users u ON u.id = s.created_by
            ORDER BY s.effective_from DESC, s.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $current = $this->forDate(date('Y-m-d'));
        $nextStart = null; // the following signatory's start date (rows are newest first)
        foreach ($rows as &$row) {
            $sql = "SELECT COUNT(*) FROM ethical_clearances
                    WHERE status = 'approved' AND DATE(approval_date) >= ?" . ($nextStart ? " AND DATE(approval_date) < ?" : "");
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($nextStart ? [$row['effective_from'], $nextStart] : [$row['effective_from']]);
            $row['letters_issued'] = (int)$stmt->fetchColumn();
            $row['is_current'] = $current && (int)$current['id'] === (int)$row['id'];
            $row['is_future'] = $row['effective_from'] > date('Y-m-d');
            $nextStart = $row['effective_from'];
        }
        unset($row);
        return $rows;
    }

    /** URL the letter uses to show the signature image. */
    public static function signatureUrl($row) {
        if (empty($row['signature_path'])) {
            return null;
        }
        if (strpos($row['signature_path'], 'uploads/') === 0) {
            return 'signature_image.php?id=' . (int)$row['id'];
        }
        return $row['signature_path']; // bundled with the code, e.g. assets/letter/...
    }

    /**
     * Add a signatory. $file is the $_FILES entry for the signature image.
     * Returns the new id.
     */
    public function add($name, $title, $closing, $effectiveFrom, $file, $createdBy) {
        $name = trim((string)$name);
        $title = trim((string)$title);
        $closing = trim((string)$closing);
        if ($name === '' || $title === '' || $closing === '') {
            throw new Exception('Name, title and closing line are all required.');
        }
        if (mb_strlen($name) > 150 || mb_strlen($title) > 150 || mb_strlen($closing) > 60) {
            throw new Exception('Name or title is too long.');
        }
        $d = DateTime::createFromFormat('Y-m-d', (string)$effectiveFrom);
        if (!$d || $d->format('Y-m-d') !== $effectiveFrom) {
            throw new Exception('Please choose a valid start date.');
        }
        // Never re-sign letters that were already issued: the start date can't
        // be on or before the date of an existing approval.
        $issued = $this->conn->prepare("
            SELECT COUNT(*) AS n, MAX(DATE(approval_date)) AS latest
            FROM ethical_clearances
            WHERE status = 'approved' AND DATE(approval_date) >= ?
        ");
        $issued->execute([$effectiveFrom]);
        $hit = $issued->fetch(PDO::FETCH_ASSOC);
        if ((int)$hit['n'] > 0) {
            $after = date('j F Y', strtotime($hit['latest'] . ' +1 day'));
            throw new Exception("{$hit['n']} approval letter(s) have already been issued on or after that date, and they would change signatory. Choose {$after} or later.");
        }
        $dup = $this->conn->prepare("SELECT 1 FROM letter_signatories WHERE effective_from = ?");
        $dup->execute([$effectiveFrom]);
        if ($dup->fetchColumn()) {
            throw new Exception('Another signatory already starts on that date. Remove it first or pick another date.');
        }

        $storedRelative = $this->storeSignature($file);
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO letter_signatories (name, title, closing, signature_path, effective_from, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$name, $title, $closing, $storedRelative, $effectiveFrom, (int)$createdBy]);
            return (int)$this->conn->lastInsertId();
        } catch (Throwable $e) {
            @unlink(rms_data_path($storedRelative));
            throw $e;
        }
    }

    /**
     * Remove a signatory - only if no approved letter falls in their period
     * and at least one other signatory remains.
     */
    public function delete($id) {
        foreach ($this->all() as $row) {
            if ((int)$row['id'] !== (int)$id) continue;
            if ($row['letters_issued'] > 0) {
                throw new Exception("This signatory is on {$row['letters_issued']} issued approval letter(s) and can't be removed.");
            }
            $total = (int)$this->conn->query("SELECT COUNT(*) FROM letter_signatories")->fetchColumn();
            if ($total <= 1) {
                throw new Exception('At least one signatory must remain.');
            }
            $this->conn->prepare("DELETE FROM letter_signatories WHERE id = ?")->execute([(int)$id]);
            if (!empty($row['signature_path']) && strpos($row['signature_path'], 'uploads/') === 0) {
                $path = rms_data_path($row['signature_path']);
                if (rms_path_within($path, RMS_DATA_DIR . '/uploads')) {
                    @unlink($path);
                }
            }
            return true;
        }
        throw new Exception('Signatory not found.');
    }

    /** Validate and store an uploaded signature image; returns its 'uploads/...' path. */
    private function storeSignature($file) {
        if (empty($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new Exception('Please upload the signature image (PNG or JPEG).');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('The signature upload failed. Please try again.');
        }
        if ($file['size'] > self::MAX_SIGNATURE_BYTES) {
            throw new Exception('The signature image must be 2 MB or smaller.');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !isset(self::ALLOWED_IMAGE_TYPES[$info[2]])) {
            throw new Exception('The signature must be a PNG or JPEG image.');
        }
        if ($info[0] < 50 || $info[1] < 15 || $info[0] > 5000 || $info[1] > 5000) {
            throw new Exception('The signature image size looks wrong (use roughly 300-1500 pixels wide).');
        }
        $ext = self::ALLOWED_IMAGE_TYPES[$info[2]];

        $root = RMS_DATA_DIR . '/uploads';
        $dir = $root . '/' . self::UPLOAD_SUBDIR;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new Exception('Could not create the signature folder.');
        }
        if (!file_exists($root . '/.htaccess')) {
            file_put_contents($root . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n");
        }
        $name = 'signature_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new Exception('Could not save the signature image.');
        }
        return 'uploads/' . self::UPLOAD_SUBDIR . '/' . $name;
    }
}
