<?php

class BookChapter {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function submitBookChapter($userId, $chapterTitle, $chapterNumber, $description, $publicationDate) {
        if (empty($chapterTitle) || empty($chapterNumber) || empty($publicationDate)) {
            throw new Exception("Chapter title, number, and publication date are required.");
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO book_chapters (user_id, chapter_title, chapter_number, description, publication_date)
                VALUES (?, ?, ?, ?, ?)
            ");
            return $stmt->execute([$userId, $chapterTitle, $chapterNumber, $description, $publicationDate]);
        } catch (PDOException $e) {
            throw new Exception("Failed to submit book chapter: " . $e->getMessage());
        }
    }

    public function getByUser($userId) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM book_chapters WHERE user_id = ? ORDER BY publication_date DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching chapters: " . $e->getMessage());
        }
    }

    public function getChapterById($id) {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM book_chapters WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching book chapter: " . $e->getMessage());
        }
    }

    /**
     * Update book chapter
     *
     * @param int|null $ownerId If provided (i.e. the caller is not an admin), the
     *                          UPDATE is scoped to that user_id so a caller can never
     *                          modify another user's chapter.
     */
    public function updateChapter($id, $chapterTitle, $chapterNumber, $description, $publicationDate, $ownerId = null) {
        if (empty($chapterTitle) || empty($chapterNumber) || empty($publicationDate)) {
            throw new Exception("Chapter title, number, and publication date are required.");
        }

        try {
            $sql = "UPDATE book_chapters SET chapter_title = ?, chapter_number = ?, description = ?, publication_date = ? WHERE id = ?";
            $params = [$chapterTitle, $chapterNumber, $description, $publicationDate, $id];
            if ($ownerId !== null) {
                $sql .= " AND user_id = ?";
                $params[] = $ownerId;
            }
            $stmt = $this->conn->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            throw new Exception("Failed to update book chapter: " . $e->getMessage());
        }
    }

    public function getAllChapters() {
        try {
            // PERFORMANCE: join username here instead of admin.php running a
            // separate per-row query for it (see Conference::getAllConferences()).
            $stmt = $this->conn->prepare("SELECT bc.*, u.username FROM book_chapters bc LEFT JOIN users u ON bc.user_id = u.id ORDER BY bc.publication_date DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching book chapters: " . $e->getMessage());
        }
    }
    public function countChapters() {
    try {
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM book_chapters");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        throw new Exception("Error counting chapters: " . $e->getMessage());
    }
}
}
?>