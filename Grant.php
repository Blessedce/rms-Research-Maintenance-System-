<?php
// ===========================
// Grant.php
// ===========================
class Grant {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function submitGrant($userId, $title, $description, $grantDate, $amount, $fundingAgency) {
        if (empty($title) || empty($description) || empty($grantDate) || empty($amount) || empty($fundingAgency)) {
            throw new Exception("All fields are required");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO grants (user_id, title, description, grant_date, amount, funding_agency, status)
                VALUES (?, ?, ?, ?, ?, ?, 'awarded')
            ");
            return $stmt->execute([$userId, $title, $description, $grantDate, $amount, $fundingAgency]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit grant: " . $e->getMessage());
        }
    }

    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM grants WHERE user_id = ? ORDER BY grant_date DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching grants: " . $e->getMessage());
        }
    }

    public function getGrantById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM grants WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching grant: " . $e->getMessage());
        }
    }

    /**
     * Update grant
     *
     * @param int|null $ownerId If provided (i.e. the caller is not an admin), the
     *                          UPDATE is scoped to that user_id so a caller can never
     *                          modify another user's grant.
     */
    public function updateGrant($id, $title, $description, $grantDate, $amount, $fundingAgency, $ownerId = null) {
        if (empty($title) || empty($description) || empty($grantDate) || empty($amount) || empty($fundingAgency)) {
            throw new Exception("All fields are required");
        }

        try {
            $sql = "UPDATE grants SET title = ?, description = ?, grant_date = ?, amount = ?, funding_agency = ? WHERE id = ?";
            $params = [$title, $description, $grantDate, $amount, $fundingAgency, $id];
            if ($ownerId !== null) {
                $sql .= " AND user_id = ?";
                $params[] = $ownerId;
            }
            $stmt = $this->conn->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            throw new Exception("Failed to update grant: " . $e->getMessage());
        }
    }

    public function getAllGrants() {
        try {
            // PERFORMANCE: join username here instead of admin.php running a
            // separate per-row query for it (see Conference::getAllConferences()).
            $stmt = $this->conn->prepare("SELECT g.*, u.username FROM grants g LEFT JOIN users u ON g.user_id = u.id ORDER BY g.grant_date DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching grants: " . $e->getMessage());
        }
    }
    public function countGrants() {
    try {
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM grants");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        throw new Exception("Error counting grants: " . $e->getMessage());
    }
}
}
?>