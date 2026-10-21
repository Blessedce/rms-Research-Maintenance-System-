<?php
/**
 * Article Management Class
 */
class Article {
    private $conn;
    private $table = 'articles';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Submit new article
     */
    public function submitArticle($userId, $journal, $article, $publicationDate, $schoolId, $ISSNNumber) {
        if (empty($journal) || empty($article) || empty($publicationDate) || empty($schoolId) || empty($ISSNNumber)) {
            throw new Exception("All fields are required.");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO articles
                (user_id, journal, article, publication_date, school_id, ISSN_number, status)
                VALUES (?, ?, ?, ?, ?, ?, 'published')
            ");

            return $stmt->execute([
                $userId,
                $journal,
                $article,
                $publicationDate,
                $schoolId,
                $ISSNNumber
            ]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit article: " . $e->getMessage());
        }
    }

    /**
     * Get articles by user
     */
    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT a.*, s.name as school_name
                FROM articles a
                LEFT JOIN schools s ON a.school_id = s.id
                WHERE a.user_id = ?
                ORDER BY a.created_at DESC
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching articles: " . $e->getMessage());
        }
    }

    /**
     * Get all articles (admin)
     */
    public function getAllArticles() {
        try {
            // PERFORMANCE: also joins username here — admin.php used to run a
            // separate "SELECT username FROM users WHERE id = ?" per row on top
            // of this (and, worse, a separate schools lookup too even though
            // school_name was already sitting right here unused).
            $stmt = $this->conn->prepare("
                SELECT a.*, s.name as school_name, u.username
                FROM articles a
                LEFT JOIN schools s ON a.school_id = s.id
                LEFT JOIN users u ON a.user_id = u.id
                ORDER BY a.created_at DESC
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching articles: " . $e->getMessage());
        }
    }

    /**
     * Get article by ID
     */
    public function getArticleById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM articles WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching article: " . $e->getMessage());
        }
    }

    /**
     * Update article
     *
     * @param int|null $ownerId If provided (i.e. the caller is not an admin), the
     *                          UPDATE is scoped to that user_id so a caller can never
     *                          modify another user's article even if the controller's
     *                          own ownership check were ever removed or bypassed.
     */
    public function updateArticle($id, $journal, $article, $publicationDate, $schoolId, $ISSN, $ownerId = null) {
        try {
            $sql = "
                UPDATE articles
                SET journal = ?, article = ?, publication_date = ?, school_id = ?, ISSN_number = ?
                WHERE id = ?
            ";
            if ($ownerId !== null) {
                $sql .= " AND user_id = ?";
            }
            $stmt = $this->conn->prepare($sql);
            $params = [
                $journal,
                $article,
                $publicationDate,
                $schoolId,
                $ISSN,
                $id
            ];
            if ($ownerId !== null) {
                $params[] = $ownerId;
            }
            return $stmt->execute($params);
        } catch (PDOException $e) {
            throw new Exception("Error updating article: " . $e->getMessage());
        }
    }

    /**
     * Delete article
     */
    public function deleteArticle($id) {
        try {
            $stmt = $this->conn->prepare("DELETE FROM articles WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            throw new Exception("Error deleting article: " . $e->getMessage());
        }
    }

    /**
     * Count articles
     */
    public function countArticles() {
        try {
            $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM articles");
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        } catch (PDOException $e) {
            throw new Exception("Error counting articles: " . $e->getMessage());
        }
    }
}
?>
