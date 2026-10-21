<?php
require_once 'session_init.php';
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);
$userId = $_SESSION['user_id'];

// Get search parameters
$searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$searchType = is_string($_GET['type'] ?? null) ? $_GET['type'] : 'all';
$searchSchool = (is_string($_GET['school'] ?? null) && ctype_digit($_GET['school'])) ? $_GET['school'] : '';
$dateFrom = is_string($_GET['date_from'] ?? null) ? $_GET['date_from'] : '';
$dateTo = is_string($_GET['date_to'] ?? null) ? $_GET['date_to'] : '';

// Only accept real Y-m-d dates; anything else is ignored
$isValidDate = function ($d) {
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
};
if ($dateFrom !== '' && !$isValidDate($dateFrom)) $dateFrom = '';
if ($dateTo !== '' && !$isValidDate($dateTo)) $dateTo = '';

// The school filter only exists on articles, so with "All Types" restrict to articles
$effectiveType = ($searchSchool !== '' && $searchType === 'all') ? 'articles' : $searchType;

$results = [];
$totalResults = 0;
$error = '';

// Escape LIKE wildcards in user input; MySQL's default LIKE escape character is backslash
$likeValue = '%' . addcslashes($searchQuery, '\\%_') . '%';

// Builds " AND (col1 LIKE :q1 OR col2 LIKE :q2 ...)" - native prepares need distinct placeholders
function buildLikeClause(array $columns) {
    $parts = [];
    foreach ($columns as $i => $col) {
        $parts[] = "$col LIKE :q" . ($i + 1);
    }
    return " AND (" . implode(" OR ", $parts) . ")";
}

function bindLikeValues($stmt, $count, $value) {
    for ($i = 1; $i <= $count; $i++) {
        $stmt->bindValue(":q$i", $value, PDO::PARAM_STR);
    }
}

// Map result types to their edit pages
$editPages = [
    'article'    => 'edit_article.php',
    'conference' => 'edit_conference.php',
    'book'       => 'edit_book.php',
    'chapter'    => 'edit_bookchapter.php',
    'project'    => 'edit_researchproject.php',
    'grant'      => 'edit_grant.php',
    'patent'     => 'edit_patent.php',
];

if (!empty($searchQuery) || !empty($searchSchool) || !empty($dateFrom) || !empty($dateTo)) {
    try {
        // Build WHERE clause based on permissions
        $userFilter = $isAdmin ? "" : "AND user_id = :user_id";

        // Search Articles
        if ($effectiveType === 'all' || $effectiveType === 'articles') {
            $likeCols = ['article', 'journal', 'ISSN_number'];
            $sql = "SELECT 'article' as type, id, article as title, journal as subtitle, 
                    publication_date as date, user_id, school_id, created_at
                    FROM articles 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($searchSchool)) {
                $sql .= " AND school_id = :school_id";
            }
            if (!empty($dateFrom)) {
                $sql .= " AND publication_date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND publication_date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($searchSchool)) $stmt->bindValue(':school_id', $searchSchool, PDO::PARAM_INT);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Search Conferences
        if ($effectiveType === 'all' || $effectiveType === 'conferences') {
            $likeCols = ['title', 'description', 'location'];
            $sql = "SELECT 'conference' as type, id, title, location as subtitle, 
                    date, user_id, NULL as school_id, created_at
                    FROM conferences 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($dateFrom)) {
                $sql .= " AND date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Search Books
        if ($effectiveType === 'all' || $effectiveType === 'books') {
            $likeCols = ['title', 'description'];
            $sql = "SELECT 'book' as type, id, title, description as subtitle, 
                    publication_date as date, user_id, NULL as school_id, created_at
                    FROM books 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($dateFrom)) {
                $sql .= " AND publication_date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND publication_date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Search Book Chapters
        if ($effectiveType === 'all' || $effectiveType === 'chapters') {
            $likeCols = ['chapter_title', 'description', 'CAST(chapter_number AS CHAR)'];
            $sql = "SELECT 'chapter' as type, id, chapter_title as title, chapter_number as subtitle, 
                    publication_date as date, user_id, NULL as school_id, created_at
                    FROM book_chapters 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($dateFrom)) {
                $sql .= " AND publication_date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND publication_date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Search Research Projects
        if ($effectiveType === 'all' || $effectiveType === 'projects') {
            $likeCols = ['title', 'description', 'CAST(funding_amount AS CHAR)'];
            $sql = "SELECT 'project' as type, id, title, funding_amount as subtitle, 
                    start_date as date, user_id, NULL as school_id, created_at
                    FROM research_projects 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($dateFrom)) {
                $sql .= " AND start_date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND start_date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Search Grants
        if ($effectiveType === 'all' || $effectiveType === 'grants') {
            $likeCols = ['title', 'description', 'funding_agency', 'CAST(amount AS CHAR)'];
            $sql = "SELECT 'grant' as type, id, title, funding_agency as subtitle, 
                    grant_date as date, user_id, NULL as school_id, created_at
                    FROM grants 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($dateFrom)) {
                $sql .= " AND grant_date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND grant_date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Search Patents
        if ($effectiveType === 'all' || $effectiveType === 'patents') {
            $likeCols = ['title', 'description', 'application_number'];
            $sql = "SELECT 'patent' as type, id, title, application_number as subtitle, 
                    filing_date as date, user_id, NULL as school_id, created_at
                    FROM patents 
                    WHERE 1=1 $userFilter";
            
            if (!empty($searchQuery)) {
                $sql .= buildLikeClause($likeCols);
            }
            if (!empty($dateFrom)) {
                $sql .= " AND filing_date >= :date_from";
            }
            if (!empty($dateTo)) {
                $sql .= " AND filing_date <= :date_to";
            }
            
            $stmt = $conn->prepare($sql);
            if (!empty($searchQuery)) bindLikeValues($stmt, count($likeCols), $likeValue);
            if (!empty($dateFrom)) $stmt->bindValue(':date_from', $dateFrom, PDO::PARAM_STR);
            if (!empty($dateTo)) $stmt->bindValue(':date_to', $dateTo, PDO::PARAM_STR);
            if (!$isAdmin) $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            
            $stmt->execute();
            $results = array_merge($results, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        
        // Sort results by date (newest first)
        usort($results, function($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });
        
        $totalResults = count($results);
        
    } catch (Exception $e) {
        error_log("search.php: " . $e->getMessage());
        $error = "Search failed, please try again.";
        $results = [];
        $totalResults = 0;
    }
}

// Get schools for filter
$schools = $conn->query("SELECT * FROM schools ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search - Research Management System</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/app-shell.css">
    <link rel="stylesheet" href="CSS/search.css">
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
                <?php if ($isAdmin): ?>
                    <li><a href="admin.php">Admin</a></li>
                <?php endif; ?>
                <li><a href="search.php" class="active">Search</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <div class="search-header">
            <h1>Search Research Submissions</h1>
            <p>Find articles, conferences, books, and more across the system</p>
        </div>

        <!-- Search Form -->
        <div class="search-box">
            <form method="GET" class="search-form">
                <div class="search-row">
                    <div class="form-group">
                        <input 
                            type="text" 
                            name="q" 
                            placeholder="Search by title, author, keywords..." 
                            value="<?php echo htmlspecialchars($searchQuery); ?>"
                            style="font-size: 1.1rem;"
                        >
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn-primary" style="width: 100%; padding: 0.9rem;">
                            🔍 Search
                        </button>
                    </div>
                </div>

                <div class="filter-row">
                    <div class="form-group">
                        <label>Submission Type</label>
                        <select name="type">
                            <option value="all" <?php echo $searchType === 'all' ? 'selected' : ''; ?>>All Types</option>
                            <option value="articles" <?php echo $searchType === 'articles' ? 'selected' : ''; ?>>Articles</option>
                            <option value="conferences" <?php echo $searchType === 'conferences' ? 'selected' : ''; ?>>Conferences</option>
                            <option value="books" <?php echo $searchType === 'books' ? 'selected' : ''; ?>>Books</option>
                            <option value="chapters" <?php echo $searchType === 'chapters' ? 'selected' : ''; ?>>Book Chapters</option>
                            <option value="projects" <?php echo $searchType === 'projects' ? 'selected' : ''; ?>>Research Projects</option>
                            <option value="grants" <?php echo $searchType === 'grants' ? 'selected' : ''; ?>>Grants</option>
                            <option value="patents" <?php echo $searchType === 'patents' ? 'selected' : ''; ?>>Patents</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>School (Articles Only)</label>
                        <select name="school">
                            <option value="">All Schools</option>
                            <?php foreach ($schools as $school): ?>
                                <option value="<?php echo $school['id']; ?>" <?php echo $searchSchool == $school['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($school['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>From Date</label>
                        <input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>">
                    </div>

                    <div class="form-group">
                        <label>To Date</label>
                        <input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>">
                    </div>
                </div>

                <?php if (!empty($searchQuery) || !empty($searchSchool) || !empty($dateFrom) || !empty($dateTo)): ?>
                    <div style="text-align: center; margin-top: 1rem;">
                        <a href="search.php" class="btn-cancel">Clear Filters</a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Results -->
        <?php if (!empty($searchQuery) || !empty($searchSchool) || !empty($dateFrom) || !empty($dateTo)): ?>
            <?php if ($totalResults > 0): ?>
                <div class="results-header">
                    <div class="results-count">
                        Found <?php echo $totalResults; ?> result<?php echo $totalResults !== 1 ? 's' : ''; ?>
                    </div>
                </div>

                <?php foreach ($results as $result): 
                    // Get author name
                    $stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
                    $stmt->execute([$result['user_id']]);
                    $authorName = $stmt->fetchColumn();
                    
                    // Get school name if applicable
                    $schoolName = '';
                    if ($result['school_id']) {
                        $stmt = $conn->prepare("SELECT name FROM schools WHERE id = ?");
                        $stmt->execute([$result['school_id']]);
                        $schoolName = $stmt->fetchColumn();
                    }
                    
                    // Determine edit link
                    $editLink = ($editPages[$result['type']] ?? 'index.php') . '?id=' . urlencode($result['id']);
                ?>
                    <div class="result-card <?php echo $result['type']; ?>">
                        <span class="result-type <?php echo $result['type']; ?>">
                            <?php echo ucfirst($result['type']); ?>
                        </span>
                        <h3 class="result-title"><?php echo htmlspecialchars($result['title']); ?></h3>
                        <?php if ($result['subtitle']): ?>
                            <p class="result-subtitle"><?php echo htmlspecialchars($result['subtitle']); ?></p>
                        <?php endif; ?>
                        <div class="result-meta">
                            <span><strong>Author:</strong> <?php echo htmlspecialchars($authorName); ?></span>
                            <?php if ($schoolName): ?>
                                <span><strong>School:</strong> <?php echo htmlspecialchars($schoolName); ?></span>
                            <?php endif; ?>
                            <span><strong>Date:</strong> <?php echo date('M d, Y', strtotime($result['date'])); ?></span>
                        </div>
                        <div class="result-actions">
                            <a href="<?php echo htmlspecialchars($editLink); ?>" class="btn-small btn-edit">View/Edit</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-search">
                    <div class="empty-search-icon">🔍</div>
                    <h3>No Results Found</h3>
                    <p>Try adjusting your search criteria or filters</p>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-search">
                <div class="empty-search-icon">🔎</div>
                <h3>Start Your Search</h3>
                <p>Enter keywords, select filters, or choose a date range to find research submissions</p>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>