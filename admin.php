<?php
require_once 'session_init.php';
require_once 'db.php';
require_once __DIR__ . '/auth.php';
require_once 'Article.php';
require_once 'Conference.php';
require_once 'Book.php';
require_once 'BookChapter.php';
require_once 'ResearchProject.php';
require_once 'Grant.php';
require_once 'Patent.php';

// BUG FIX: every title cell below used to do
// htmlspecialchars(substr($x, 0, 50)) . '...' — appending "..." even when the
// title was shorter than 50 characters (making short titles look cut off
// when they weren't), and using byte-based substr() instead of mb_substr(),
// which can slice a multi-byte character in half and produce mojibake (the
// same class of bug fixed earlier across several files in this app). This
// helper truncates correctly and only adds the ellipsis when truncation
// actually happened.
function truncateText($text, $length = 50) {
    $text = $text ?? '';
    if (mb_strlen($text) <= $length) {
        return htmlspecialchars($text);
    }
    return htmlspecialchars(mb_substr($text, 0, $length)) . '...';
}

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Check if user has admin role
$isAdmin = isAdmin();
if (!$isAdmin) {
    $_SESSION['error'] = "Access denied. Admin privileges required.";
    header('Location: index.php');
    exit;
}

// Initialize class objects
$articleObj = new Article($conn);
$conferenceObj = new Conference($conn);
$bookObj = new Book($conn);
$chapterObj = new BookChapter($conn);
$projectObj = new ResearchProject($conn);
$grantObj = new Grant($conn);
$patentObj = new Patent($conn);

// Get statistics
try {
    $totalArticles = $articleObj->countArticles();
    $totalConferences = $conferenceObj->countConferences();
    $totalBooks = $bookObj->countBooks();
    $totalChapters = $chapterObj->countChapters();
    $totalProjects = $projectObj->countProjects();
    $totalGrants = $grantObj->countGrants();
    $totalPatents = $patentObj->countPatents();

    $totalSubmissions = $totalArticles + $totalConferences + $totalBooks +
                       $totalChapters + $totalProjects + $totalGrants + $totalPatents;

    // Get total users
    $stmt = $conn->query("SELECT COUNT(*) as count FROM users");
    $totalUsers = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Get total schools
    $stmt = $conn->query("SELECT COUNT(*) as count FROM schools");
    $totalSchools = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Active Today — this used to be a hardcoded "--" placeholder that was
    // never wired up to real data. Counts distinct users who've logged in
    // since midnight today.
    $stmt = $conn->query("SELECT COUNT(*) as count FROM users WHERE last_login >= CURDATE()");
    $activeToday = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Get all submissions (optional - for viewing)
    $viewType = $_GET['view'] ?? 'overview';

    $allArticles = [];
    $allConferences = [];
    $allBooks = [];
    $allChapters = [];
    $allProjects = [];
    $allGrants = [];
    $allPatents = [];

    if ($viewType !== 'overview') {
        switch ($viewType) {
            case 'articles':
                $allArticles = $articleObj->getAllArticles();
                break;
            case 'conferences':
                $allConferences = $conferenceObj->getAllConferences();
                break;
            case 'books':
                $allBooks = $bookObj->getAllBooks();
                break;
            case 'chapters':
                $allChapters = $chapterObj->getAllChapters();
                break;
            case 'projects':
                $allProjects = $projectObj->getAllProjects();
                break;
            case 'grants':
                $allGrants = $grantObj->getAllGrants();
                break;
            case 'patents':
                $allPatents = $patentObj->getAllPatents();
                break;
        }
    }

} catch (Exception $e) {
    $error = "Error loading data: " . $e->getMessage();
}

// Handle success/error messages
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

// CSRF token for the delete forms rendered below. Deletion used to be a plain
// GET link, which is forgeable by any page that gets an admin to load a URL
// (e.g. an <img src="delete.php?type=article&id=5">) — the browser sends the
// admin's session cookie automatically. Requiring a POST with this token
// means a forged cross-site request can't include a value it never saw.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Research Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
   <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="CSS/admin.css">
</head>
<body class="dashboard-admin">

  
<nav class="top-navbar">
    <div class="navbar-container">

        <!-- University branding -->
        <div class="navbar-logo">
            <img src="assets/zcasu.png" alt="ZCAS University">
            <h2>ZCAS University</h2>
        </div>

        <!-- Mobile hamburger button -->
        <button
            class="menu-toggle"
            id="menuToggle"
            type="button"
            aria-label="Open navigation menu"
            aria-expanded="false"
            aria-controls="adminNavigation"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

        <!-- Navigation links -->
        <ul class="navbar-menu" id="adminNavigation">
                 <li><a href="index.php">My Dashboard</a></li>
                <li><a href="admin.php" class="active">Admin</a></li>
                <li><a href="search.php">Search</a></li>
                <li><a href="users.php">Manage Users</a></li>
                <li><a href="ethics_review.php">Ethics Review</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="letter_signatories.php">Letter Signatories</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>

        </ul>

    </div>
</nav>


    <div class="page-container">

        <?php if ($success): ?>
            <div class="alert alert-success">
                <strong>✓</strong> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <strong>✗</strong> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="page-header">
           
            <div class="page-header-text">
                <span class="user-badge-header"> Administrator Portal</span>
                <h1>Admin Dashboard</h1>
                <p>Manage and monitor all research submissions across the system</p>
            </div>
        </div>

        <!-- Statistics Overview -->
        <div class="stats-grid">
            <div class="stat-card blue">
                <div class="stat-label">Total Submissions</div>
                <div class="stat-number"><?php echo $totalSubmissions; ?></div>
            </div>
            <div class="stat-card maroon">
                <div class="stat-label">Total Users</div>
                <div class="stat-number"><?php echo $totalUsers; ?></div>
            </div>
            <div class="stat-card gold">
                <div class="stat-label">Schools</div>
                <div class="stat-number"><?php echo $totalSchools; ?></div>
            </div>
            <div class="stat-card green">
                <div class="stat-label">Active Today</div>
                <div class="stat-number"><?php echo $activeToday; ?></div>
            </div>
        </div>

        <!-- Detailed Statistics -->
        <div class="stats-grid">
            <div class="stat-card blue">
                <div class="stat-label">Articles</div>
                <div class="stat-number"><?php echo $totalArticles; ?></div>
            </div>
            <div class="stat-card maroon">
                <div class="stat-label">Conferences</div>
                <div class="stat-number"><?php echo $totalConferences; ?></div>
            </div>
            <div class="stat-card gold">
                <div class="stat-label">Books</div>
                <div class="stat-number"><?php echo $totalBooks; ?></div>
            </div>
            <div class="stat-card blue">
                <div class="stat-label">Chapters</div>
                <div class="stat-number"><?php echo $totalChapters; ?></div>
            </div>
            <div class="stat-card maroon">
                <div class="stat-label">Projects</div>
                <div class="stat-number"><?php echo $totalProjects; ?></div>
            </div>
            <div class="stat-card gold">
                <div class="stat-label">Grants</div>
                <div class="stat-number"><?php echo $totalGrants; ?></div>
            </div>
            <div class="stat-card green">
                <div class="stat-label">Patents</div>
                <div class="stat-number"><?php echo $totalPatents; ?></div>
            </div>
        </div>

        <!-- View Tabs -->
        <div class="view-tabs">
            <a href="admin.php?view=overview" class="view-tab <?php echo $viewType === 'overview' ? 'active' : ''; ?>">Overview</a>
            <a href="admin.php?view=articles" class="view-tab <?php echo $viewType === 'articles' ? 'active' : ''; ?>">Articles (<?php echo $totalArticles; ?>)</a>
            <a href="admin.php?view=conferences" class="view-tab <?php echo $viewType === 'conferences' ? 'active' : ''; ?>">Conferences (<?php echo $totalConferences; ?>)</a>
            <a href="admin.php?view=books" class="view-tab <?php echo $viewType === 'books' ? 'active' : ''; ?>">Books (<?php echo $totalBooks; ?>)</a>
            <a href="admin.php?view=chapters" class="view-tab <?php echo $viewType === 'chapters' ? 'active' : ''; ?>">Chapters (<?php echo $totalChapters; ?>)</a>
            <a href="admin.php?view=projects" class="view-tab <?php echo $viewType === 'projects' ? 'active' : ''; ?>">Projects (<?php echo $totalProjects; ?>)</a>
            <a href="admin.php?view=grants" class="view-tab <?php echo $viewType === 'grants' ? 'active' : ''; ?>">Grants (<?php echo $totalGrants; ?>)</a>
            <a href="admin.php?view=patents" class="view-tab <?php echo $viewType === 'patents' ? 'active' : ''; ?>">Patents (<?php echo $totalPatents; ?>)</a>
        </div>

        <!-- Data Tables -->
        <?php if ($viewType === 'overview'): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>System Overview</h2>
                </div>
                <div style="padding: 2rem; text-align: center;">
                    <p style="font-size: 1.1rem; color: var(--text-secondary); margin-bottom: 1rem;">
                        Select a category from the tabs above to view detailed submissions.
                    </p>
                    <p style="color: var(--text-secondary);">
                        You can view, edit, and manage all research submissions from this dashboard.
                    </p>
                </div>
            </div>

        <?php elseif ($viewType === 'articles' && !empty($allArticles)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Journal Articles</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Journal</th>
                            <th>Author</th>
                            <th>School</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allArticles as $article): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($article['id']); ?></td>
                                <td><?php echo truncateText($article['article']); ?></td>
                                <td><?php echo htmlspecialchars($article['journal']); ?></td>
                                <td><?php echo htmlspecialchars($article['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo htmlspecialchars($article['school_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($article['publication_date'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_article.php?id=<?php echo $article['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this article?')">
                                            <input type="hidden" name="type" value="article">
                                            <input type="hidden" name="id" value="<?php echo $article['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($viewType === 'conferences' && !empty($allConferences)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Conferences</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Location</th>
                            <th>Author</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allConferences as $conf): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($conf['id']); ?></td>
                                <td><?php echo truncateText($conf['title']); ?></td>
                                <td><?php echo htmlspecialchars($conf['location']); ?></td>
                                <td><?php echo htmlspecialchars($conf['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($conf['date'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_conference.php?id=<?php echo $conf['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure?')">
                                            <input type="hidden" name="type" value="conference">
                                            <input type="hidden" name="id" value="<?php echo $conf['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($viewType === 'books' && !empty($allBooks)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Books</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Publication Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allBooks as $book): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($book['id']); ?></td>
                                <td><?php echo truncateText($book['title']); ?></td>
                                <td><?php echo htmlspecialchars($book['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($book['publication_date'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_book.php?id=<?php echo $book['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure?')">
                                            <input type="hidden" name="type" value="book">
                                            <input type="hidden" name="id" value="<?php echo $book['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($viewType === 'chapters' && !empty($allChapters)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Book Chapters</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Chapter Title</th>
                            <th>Chapter #</th>
                            <th>Author</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allChapters as $chapter): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($chapter['id']); ?></td>
                                <td><?php echo truncateText($chapter['chapter_title']); ?></td>
                                <td><?php echo htmlspecialchars($chapter['chapter_number']); ?></td>
                                <td><?php echo htmlspecialchars($chapter['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($chapter['publication_date'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_book_chapter.php?id=<?php echo $chapter['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure?')">
                                            <input type="hidden" name="type" value="chapter">
                                            <input type="hidden" name="id" value="<?php echo $chapter['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($viewType === 'projects' && !empty($allProjects)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Research Projects</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Start Date</th>
                            <th>Funding</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allProjects as $project): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($project['id']); ?></td>
                                <td><?php echo truncateText($project['title']); ?></td>
                                <td><?php echo htmlspecialchars($project['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($project['start_date'])); ?></td>
                                <td><?php echo htmlspecialchars($project['funding'] ?? 'N/A'); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_research_project.php?id=<?php echo $project['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure?')">
                                            <input type="hidden" name="type" value="project">
                                            <input type="hidden" name="id" value="<?php echo $project['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($viewType === 'grants' && !empty($allGrants)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Grants</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Amount</th>
                            <th>Agency</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allGrants as $grant): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($grant['id']); ?></td>
                                <td><?php echo truncateText($grant['title']); ?></td>
                                <td><?php echo htmlspecialchars($grant['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo htmlspecialchars($grant['amount']); ?></td>
                                <td><?php echo htmlspecialchars($grant['funding_agency']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($grant['grant_date'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_grant.php?id=<?php echo $grant['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure?')">
                                            <input type="hidden" name="type" value="grant">
                                            <input type="hidden" name="id" value="<?php echo $grant['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($viewType === 'patents' && !empty($allPatents)): ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>All Patents</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Application #</th>
                            <th>Filing Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allPatents as $patent): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($patent['id']); ?></td>
                                <td><?php echo truncateText($patent['title']); ?></td>
                                <td><?php echo htmlspecialchars($patent['username'] ?? 'Unknown'); ?></td>
                                <td><?php echo htmlspecialchars($patent['application_number']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($patent['filing_date'])); ?></td>
                                <td><?php echo $patent['grant_date'] ? 'Granted' : 'Pending'; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_patent.php?id=<?php echo $patent['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" action="delete.php" style="display:inline;" onsubmit="return confirm('Are you sure?')">
                                            <input type="hidden" name="type" value="patent">
                                            <input type="hidden" name="id" value="<?php echo $patent['id']; ?>">
                                            <input type="hidden" name="from" value="admin">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn-small btn-delete" style="border:none;cursor:pointer;font:inherit;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>
            <div class="data-table">
                <div class="table-header">
                    <h2>No Data</h2>
                </div>
                <div class="empty-state">
                    <div class="empty-state-icon">📭</div>
                    <h3>No submissions yet</h3>
                    <p>There are no submissions in this category.</p>
                </div>
            </div>
        <?php endif; ?>

    </div>

    
<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const adminNavigation = document.getElementById('adminNavigation');

    if (menuToggle && adminNavigation) {

        menuToggle.addEventListener('click', function () {

            const isOpen = adminNavigation.classList.toggle('show');

            menuToggle.classList.toggle('active', isOpen);

            menuToggle.setAttribute('aria-expanded', isOpen);

            menuToggle.setAttribute(
                'aria-label',
                isOpen ? 'Close navigation menu' : 'Open navigation menu'
            );
        });

        // Close menu after selecting a link
        adminNavigation.querySelectorAll('a').forEach(function (link) {

            link.addEventListener('click', function () {

                adminNavigation.classList.remove('show');
                menuToggle.classList.remove('active');

                menuToggle.setAttribute('aria-expanded', 'false');
                menuToggle.setAttribute('aria-label', 'Open navigation menu');

            });

        });
    }

});
</script>


</body>
</html>

