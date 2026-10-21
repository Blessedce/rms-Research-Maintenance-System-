<?php
// ===========================
// Conference.php
// ===========================
class Conference {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function submitConference($userId, $title, $description, $date, $location) {
        if (empty($title) || empty($description) || empty($date) || empty($location)) {
            throw new Exception("All fields are required.");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO conferences (user_id, title, description, date, location)
                VALUES (?, ?, ?, ?, ?)
            ");
            return $stmt->execute([$userId, $title, $description, $date, $location]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit conference: " . $e->getMessage());
        }
    }

    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM conferences WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching conferences: " . $e->getMessage());
        }
    }

    public function getConferenceById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM conferences WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching conference: " . $e->getMessage());
        }
    }

    public function getAllConferences() {
        try {
            // PERFORMANCE: joins the submitter's username here instead of admin.php
            // running one extra "SELECT username FROM users WHERE id = ?" query per
            // row afterward — that N+1 pattern meant an admin viewing 500 conferences
            // triggered 500 extra queries just to show who submitted each one.
            $stmt = $this->conn->prepare("SELECT c.*, u.username FROM conferences c LEFT JOIN users u ON c.user_id = u.id ORDER BY c.created_at DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching conferences: " . $e->getMessage());
        }
    }
    public function countConferences() {
    try {
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM conferences");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        throw new Exception("Error counting conferences: " . $e->getMessage());
    }
}
}
?>