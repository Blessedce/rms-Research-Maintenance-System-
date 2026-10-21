<?php
class Patent {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function submitPatent($userId, $title, $description, $applicationNumber, $filingDate, $grantDate = null) {
        if (empty($title) || empty($description) || empty($applicationNumber) || empty($filingDate)) {
            throw new Exception("All fields are required");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO patents (user_id, title, description, application_number, filing_date, grant_date, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'filed')
            ");
            return $stmt->execute([$userId, $title, $description, $applicationNumber, $filingDate, $grantDate]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit patent: " . $e->getMessage());
        }
    }

    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM patents WHERE user_id = ? ORDER BY filing_date DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching patents: " . $e->getMessage());
        }
    }

    public function getPatentById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM patents WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching patent: " . $e->getMessage());
        }
    }

    /**
     * Update patent
     *
     * @param int|null $ownerId If provided (i.e. the caller is not an admin), the
     *                          UPDATE is scoped to that user_id so a caller can never
     *                          modify another user's patent.
     */
    public function updatePatent($id, $title, $description, $applicationNumber, $filingDate, $grantDate = null, $ownerId = null) {
        if (empty($title) || empty($description) || empty($applicationNumber) || empty($filingDate)) {
            throw new Exception("All fields are required");
        }

        try {
            $sql = "UPDATE patents SET title = ?, description = ?, application_number = ?, filing_date = ?, grant_date = ? WHERE id = ?";
            $params = [$title, $description, $applicationNumber, $filingDate, $grantDate, $id];
            if ($ownerId !== null) {
                $sql .= " AND user_id = ?";
                $params[] = $ownerId;
            }
            $stmt = $this->conn->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            throw new Exception("Failed to update patent: " . $e->getMessage());
        }
    }

    public function getAllPatents() {
        try {
            // PERFORMANCE: join username here instead of admin.php running a
            // separate per-row query for it (see Conference::getAllConferences()).
            $stmt = $this->conn->prepare("SELECT p.*, u.username FROM patents p LEFT JOIN users u ON p.user_id = u.id ORDER BY p.filing_date DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching patents: " . $e->getMessage());
        }
    }
    public function countPatents() {
    try {
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM patents");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        throw new Exception("Error counting patents: " . $e->getMessage());
    }
}
}
?>