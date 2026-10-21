<?php

//Book.php
// ===========================
class Book {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function submitBook($userId, $title, $description, $publicationDate) {
        if (empty($title) || empty($description) || empty($publicationDate)) {
            throw new Exception("All fields are required.");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO books (user_id, title, description, publication_date, status)
                VALUES (?, ?, ?, ?, 'published')
            ");
            return $stmt->execute([$userId, $title, $description, $publicationDate]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit book: " . $e->getMessage());
        }
    }

    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM books WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching books: " . $e->getMessage());
        }
    }

    public function getBookById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM books WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching book: " . $e->getMessage());
        }
    }

    /**
     * Update book
     *
     * @param int|null $ownerId If provided (i.e. the caller is not an admin), the
     *                          UPDATE is scoped to that user_id so a caller can never
     *                          modify another user's book.
     */
    public function updateBook($id, $title, $description, $publicationDate, $ownerId = null) {
        if (empty($title) || empty($description) || empty($publicationDate)) {
            throw new Exception("All fields are required.");
        }

        try {
            $sql = "UPDATE books SET title = ?, description = ?, publication_date = ? WHERE id = ?";
            $params = [$title, $description, $publicationDate, $id];
            if ($ownerId !== null) {
                $sql .= " AND user_id = ?";
                $params[] = $ownerId;
            }
            $stmt = $this->conn->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            throw new Exception("Failed to update book: " . $e->getMessage());
        }
    }

    public function getAllBooks() {
        try {
            // PERFORMANCE: join username here instead of admin.php running a
            // separate per-row query for it (see Conference::getAllConferences()).
            $stmt = $this->conn->prepare("SELECT b.*, u.username FROM books b LEFT JOIN users u ON b.user_id = u.id ORDER BY b.created_at DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching books: " . $e->getMessage());
        }
    }
    public function countBooks() {
    try {
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM books");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        throw new Exception("Error counting books: " . $e->getMessage());
    }
}
}
?>