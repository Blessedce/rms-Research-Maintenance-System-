<?php

// ===========================
// ResearchProject.php
// ===========================
class ResearchProject {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function submitResearchProject($userId, $title, $description, $startDate, $endDate = null, $fundingAmount = null) {
        if (empty($title) || empty($description) || empty($startDate)) {
            throw new Exception("Title, description, and start date are required.");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO research_projects (user_id, title, description, start_date, end_date, funding_amount, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'ongoing')
            ");
            return $stmt->execute([$userId, $title, $description, $startDate, $endDate, $fundingAmount]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit research project: " . $e->getMessage());
        }
    }

    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM research_projects WHERE user_id = ? ORDER BY start_date DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching research projects: " . $e->getMessage());
        }
    }

    public function getProjectById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM research_projects WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching research project: " . $e->getMessage());
        }
    }

    /**
     * Update research project
     *
     * Note: edit_researchproject.php's form field is a free-text "funding" string
     * (e.g. "K50,000"), while the schema's column is a decimal `funding_amount`.
     * This strips non-numeric characters so the value stored stays consistent with
     * what submit_research_project.php writes; consider aligning the edit form's
     * field to a plain numeric input to match submission, as a follow-up.
     *
     * @param int|null $ownerId If provided (i.e. the caller is not an admin), the
     *                          UPDATE is scoped to that user_id so a caller can never
     *                          modify another user's project.
     */
    public function updateProject($id, $title, $description, $startDate, $endDate = null, $funding = null, $ownerId = null) {
        if (empty($title) || empty($description) || empty($startDate)) {
            throw new Exception("Title, description, and start date are required.");
        }

        $fundingAmount = null;
        if (!empty($funding)) {
            $numeric = preg_replace('/[^0-9.]/', '', $funding);
            $fundingAmount = $numeric !== '' ? (float)$numeric : null;
        }

        try {
            $sql = "UPDATE research_projects SET title = ?, description = ?, start_date = ?, end_date = ?, funding_amount = ? WHERE id = ?";
            $params = [$title, $description, $startDate, $endDate, $fundingAmount, $id];
            if ($ownerId !== null) {
                $sql .= " AND user_id = ?";
                $params[] = $ownerId;
            }
            $stmt = $this->conn->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            throw new Exception("Failed to update research project: " . $e->getMessage());
        }
    }

    public function getAllProjects() {
        try {
            // PERFORMANCE: join username here instead of admin.php running a
            // separate per-row query for it (see Conference::getAllConferences()).
            $stmt = $this->conn->prepare("SELECT rp.*, u.username FROM research_projects rp LEFT JOIN users u ON rp.user_id = u.id ORDER BY rp.start_date DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching research projects: " . $e->getMessage());
        }
    }
    public function countProjects() {
    try {
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM research_projects");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        throw new Exception("Error counting projects: " . $e->getMessage());
    }
}
}
?>