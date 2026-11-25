<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';
require_once 'user.php';
require_once 'Ethicalclearance.php';
require_once 'TopicApproval.php';

requireLogin();

$userId = $_SESSION['user_id'];
$username = $_SESSION['username'];
$userType = $_SESSION['user_type'] ?? 'lecturer';

// Get user details including school
$userObj = new User($conn);
$userDetails = $userObj->getUserById($userId);

// Get ethical clearance stats
$clearanceObj = new EthicalClearance($conn);
$myClearances = $clearanceObj->getByUser($userId);
$pendingCount = count(array_filter($myClearances, fn($c) => in_array($c['status'], ['submitted', 'supervisor_review', 'ethics_review'])));
$approvedCount = count(array_filter($myClearances, fn($c) => $c['status'] === 'approved'));

// Get topic approval stats
$topicObj = new TopicApproval($conn);
$myTopics = $topicObj->getByUser($userId);
$topicPendingCount = count(array_filter($myTopics, fn($t) => $t['status'] === 'submitted'));
$topicApprovedCount = count(array_filter($myTopics, fn($t) => $t['status'] === 'approved'));

// For lecturers/supervisors - get pending reviews (both ethical clearance
// and topic approval students awaiting a decision from this supervisor)
$pendingReviews = 0;
$pendingTopicReviews = 0;
if ($userType === 'lecturer' || hasRole('admin')) {
    $pendingReviews = count($clearanceObj->getBySupervisor($userId));
    $pendingTopicReviews = count($topicObj->getBySupervisor($userId));
}

// Module visibility — Ethical Clearance is open to students AND lecturers
// (lecturers submit as independent investigators/staff — see
// EthicalClearance::submitLecturerClearance(), which routes their
// application straight to the ethics committee, skipping the
// supervisor-approval step that only applies to students). Topic Approval
// stays student-only (a student proposes a topic to their supervisor, so
// it doesn't apply to lecturers). Admins see everything.
$showEthicalClearanceModule = ($userType === 'student' || $userType === 'lecturer' || hasRole('admin'));
$showTopicModule = ($userType === 'student' || hasRole('admin'));

// Students should NOT see research repository
$showRepository = ($userType !== 'student');

// Initialize research objects only for non-students
$articles = $conferences = $books = $bookChapters = [];
$researchProjects = $grants = $patents = [];

if ($showRepository) {
    require_once 'Article.php';
    require_once 'Conference.php';
    require_once 'Book.php';
    require_once 'BookChapter.php';
    require_once 'ResearchProject.php';
    require_once 'Grant.php';
    require_once 'Patent.php';

    $articleObj = new Article($conn);
    $conferenceObj = new Conference($conn);
    $bookObj = new Book($conn);
    $bookChapterObj = new BookChapter($conn);
    $researchProjectObj = new ResearchProject($conn);
    $grantObj = new Grant($conn);
    $patentObj = new Patent($conn);

    try {
        $articles = $articleObj->getByUser($userId);
        $conferences = $conferenceObj->getByUser($userId);
        $books = $bookObj->getByUser($userId);
        $bookChapters = $bookChapterObj->getByUser($userId);
        $researchProjects = $researchProjectObj->getByUser($userId);
        $grants = $grantObj->getByUser($userId);
        $patents = $patentObj->getByUser($userId);
    } catch (Exception $e) {
        $error = "Error loading data: " . $e->getMessage();
    }
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - ZCAS University RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/layout.css">
</head>
<body class="dashboard-<?php echo htmlspecialchars($userType); ?>">
    <nav class="top-navbar">
        <div class="navbar-container">
            <div class="navbar-logo">
                <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCASU">
                <h2>Research Portal</h2>
            </div>

            <ul class="navbar-menu">
                <li><a href="index.php" class="active">Home</a></li>

                <?php if ($showRepository): ?>
                    <li><a href="analytics.php">Analytics</a></li>
                <?php endif; ?>

                <?php if ($showEthicalClearanceModule): ?>
                    <li>
                        <a href="my_clearances.php">
                            My Clearances
                            <?php if ($pendingCount > 0): ?>
                                <span class="badge"><?php echo $pendingCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($showTopicModule): ?>
                    <li>
                        <a href="my_topics.php">
                            My Topics
                            <?php if ($topicPendingCount > 0): ?>
                                <span class="badge"><?php echo $topicPendingCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($pendingReviews > 0): ?>
                    <li>
                        <a href="supervisor_review.php">
                            Clearance Review
                            <span class="badge"><?php echo $pendingReviews; ?></span>
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($pendingTopicReviews > 0): ?>
                    <li>
                        <a href="topic_review.php">
                            Topic Review
                            <span class="badge"><?php echo $pendingTopicReviews; ?></span>
                        </a>
                    </li>
                <?php endif; ?>

                <?php if (isEthicsReviewer()): ?>
                    <li><a href="ethics_review.php">Ethics Review</a></li>
                <?php endif; ?>
                <?php if (isAdmin()): ?>
                    <li><a href="admin.php">Admin</a></li>
                <?php endif; ?>

                <li><a href="search.php">Search</a></li>
            </ul>

            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($username, 0, 1)); ?></div>
                <span class="user-name"><?php echo htmlspecialchars($username); ?></span>
            </div>

            <a href="logout.php" style="color: white; padding: 0.5rem 1rem;">Logout</a>
        </div>
    </nav>

    <div class="page-container">
        <?php if ($flash): ?>
            <div class="alert alert-<?php echo htmlspecialchars($flash['type']); ?>">
                <strong><?php echo $flash['type'] === 'success' ? 'Success' : 'Info'; ?>:</strong>
                <span><?php echo htmlspecialchars($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <div class="page-header">
            <div class="page-header-icon">
                <?php
                if ($userType === 'student') {
                    echo '🎓';
                } elseif ($userType === 'admin') {
                    echo '🛡️';
                } else {
                    echo '🧑‍🏫';
                }
                ?>
            </div>
            <div class="page-header-text">
                <span class="user-badge-header">
                    <?php
                    if ($userType === 'student') {
                        echo '🎓 Student Portal';
                    } elseif ($userType === 'admin') {
                        echo '🛡️ Administrator Portal';
                    } else {
                        echo '🧑‍🏫 Lecturer Portal';
                    }
                    ?>
                </span>
                <h1>Welcome back, <?php echo htmlspecialchars($username); ?>!</h1>
                <p>
                    <?php if ($userType === 'student'): ?>
                        Track your ethical clearance and topic approval journey
                        <?php if ($userDetails['programme']): ?>
                            | <?php echo htmlspecialchars($userDetails['programme']); ?>
                        <?php endif; ?>
                        <?php if ($userDetails['school_name']): ?>
                            | <?php echo htmlspecialchars($userDetails['school_name']); ?>
                        <?php endif; ?>
                    <?php elseif ($userType === 'lecturer'): ?>
                        Manage your research portfolio and review your students' submissions
                        <?php if ($userDetails['qualifications']): ?>
                            | <?php echo htmlspecialchars($userDetails['qualifications']); ?>
                        <?php endif; ?>
                        <?php if ($userDetails['school_name']): ?>
                            | <?php echo htmlspecialchars($userDetails['school_name']); ?>
                        <?php endif; ?>
                    <?php else: ?>
                        Research Management System
                        <?php if ($userDetails['school_name']): ?>
                            | <?php echo htmlspecialchars($userDetails['school_name']); ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <?php if ($pendingReviews > 0 || $pendingTopicReviews > 0): ?>
            <div class="alert" style="background: var(--zcas-gold-tint-10); border-left: 4px solid var(--zcas-gold); display:flex; align-items:center; justify-content:space-between; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <strong>Needs Your Attention:</strong>
                    <?php
                        $attn = [];
                        if ($pendingReviews > 0) $attn[] = "{$pendingReviews} ethical clearance application" . ($pendingReviews > 1 ? 's' : '');
                        if ($pendingTopicReviews > 0) $attn[] = "{$pendingTopicReviews} topic proposal" . ($pendingTopicReviews > 1 ? 's' : '');
                        echo implode(' and ', $attn);
                    ?> awaiting your review.
                </div>
                <div style="display:flex; gap:0.75rem;">
                    <?php if ($pendingReviews > 0): ?>
                        <a href="supervisor_review.php" class="btn-primary" style="padding: 0.5rem 1rem;">Review Clearances</a>
                    <?php endif; ?>
                    <?php if ($pendingTopicReviews > 0): ?>
                        <a href="topic_review.php" class="btn-primary" style="padding: 0.5rem 1rem;">Review Topics</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <h2 style="margin-top: 1rem; margin-bottom: 0.25rem;">Your Modules</h2>
        <p style="color:#666; margin-bottom: 0.5rem;">Everything is organized into the areas below — jump into whichever one you need.</p>

        <div class="modules-grid">
            <?php if ($showEthicalClearanceModule): ?>
                <div class="module-card module-ethical">
                    <div class="module-card-header">
                        <div class="module-card-icon">EC</div>
                        <div>
                            <h3>Ethical Clearance</h3>
                            <p>Apply for and track ethical clearance</p>
                        </div>
                        <?php if ($pendingCount > 0): ?><span class="module-card-badge"><?php echo $pendingCount; ?> pending</span><?php endif; ?>
                    </div>
                    <div class="module-card-stats">
                        <div><strong><?php echo count($myClearances); ?></strong><span>Total</span></div>
                        <div><strong><?php echo $pendingCount; ?></strong><span>In Review</span></div>
                        <div><strong><?php echo $approvedCount; ?></strong><span>Approved</span></div>
                    </div>
                    <div class="module-card-actions">
                        <a href="ethical_clearance_form.php" class="primary">New Application</a>
                        <a href="my_clearances.php" class="secondary">View My Clearances</a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($showTopicModule): ?>
                <div class="module-card module-topic">
                    <div class="module-card-header">
                        <div class="module-card-icon">TA</div>
                        <div>
                            <h3>Topic Approval</h3>
                            <p>Propose a research topic to your supervisor</p>
                        </div>
                        <?php if ($topicPendingCount > 0): ?><span class="module-card-badge"><?php echo $topicPendingCount; ?> pending</span><?php endif; ?>
                    </div>
                    <div class="module-card-stats">
                        <div><strong><?php echo count($myTopics); ?></strong><span>Total</span></div>
                        <div><strong><?php echo $topicPendingCount; ?></strong><span>In Review</span></div>
                        <div><strong><?php echo $topicApprovedCount; ?></strong><span>Approved</span></div>
                    </div>
                    <div class="module-card-actions">
                        <a href="topic_approval_form.php" class="primary">Propose Topic</a>
                        <a href="my_topics.php" class="secondary">View My Topics</a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($showRepository): ?>
                <div class="module-card module-research">
                    <div class="module-card-header">
                        <div class="module-card-icon">RM</div>
                        <div>
                            <h3>Research Management</h3>
                            <p>Log publications, projects, grants &amp; patents</p>
                        </div>
                        <?php if ($pendingReviews > 0 || $pendingTopicReviews > 0): ?>
                            <span class="module-card-badge"><?php echo $pendingReviews + $pendingTopicReviews; ?> to review</span>
                        <?php endif; ?>
                    </div>
                    <div class="module-card-stats">
                        <div><strong><?php echo count($articles) + count($conferences) + count($books) + count($bookChapters); ?></strong><span>Publications</span></div>
                        <div><strong><?php echo count($researchProjects) + count($grants) + count($patents); ?></strong><span>Projects/Grants</span></div>
                        <div><strong><?php echo $pendingReviews + $pendingTopicReviews; ?></strong><span>To Review</span></div>
                    </div>
                    <div class="module-card-actions">
                        <a href="submit_article.php" class="primary">Submit Article</a>
                        <a href="analytics.php" class="secondary">View Analytics</a>
                        <?php if ($pendingReviews > 0): ?><a href="supervisor_review.php" class="secondary">Review Clearances (<?php echo $pendingReviews; ?>)</a><?php endif; ?>
                        <?php if ($pendingTopicReviews > 0): ?><a href="topic_review.php" class="secondary">Review Topics (<?php echo $pendingTopicReviews; ?>)</a><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($showRepository): ?>
            <div class="quick-actions" style="margin-top: 0.5rem;">
                <a href="submit_conference.php" class="action-card">
                    <div class="css-icon">C</div>
                    <span class="label">Submit Conference</span>
                    <span class="sublabel">PRESENT WORK</span>
                </a>

                <a href="submit_book.php" class="action-card">
                    <div class="css-icon">B</div>
                    <span class="label">Submit Book</span>
                    <span class="sublabel">AUTHOR PUBLICATION</span>
                </a>

                <a href="submit_bookchapter.php" class="action-card">
                    <div class="css-icon">BC</div>
                    <span class="label">Submit Book Chapter</span>
                    <span class="sublabel">CONTRIBUTE CHAPTER</span>
                </a>

                <a href="submit_research_project.php" class="action-card">
                    <div class="css-icon">RP</div>
                    <span class="label">Research Project</span>
                    <span class="sublabel">LOG PROJECT</span>
                </a>

                <a href="submit_grant.php" class="action-card">
                    <div class="css-icon">G</div>
                    <span class="label">Submit Grant</span>
                    <span class="sublabel">FUNDING RECEIVED</span>
                </a>

                <a href="submit_patent.php" class="action-card">
                    <div class="css-icon">P</div>
                    <span class="label">Submit Patent</span>
                    <span class="sublabel">INNOVATION FILING</span>
                </a>
            </div>
        <?php endif; ?>

        <?php if (!empty($myClearances) || !empty($myTopics) || ($showRepository && (!empty($articles) || !empty($books)))): ?>
        <div class="recent-activity">
            <h2>Recent Activity</h2>

            <?php if ($showEthicalClearanceModule): ?>
                <?php foreach (array_slice($myClearances, 0, 5) as $clearance): ?>
                    <div class="activity-item">
                        <div class="css-icon-small" style="background: linear-gradient(135deg, var(--zcas-blue) 0%, var(--zcas-gold) 100%); color: white;">EC</div>
                        <div class="activity-content">
                            <div class="activity-type">Clearance Application</div>
                            <div class="activity-title"><?php echo htmlspecialchars($clearance['research_title']); ?></div>
                            <div class="activity-date">
                                Status: <?php echo ucfirst(str_replace('_', ' ', $clearance['status'])); ?> &middot;
                                <?php echo date('M d, Y', strtotime($clearance['created_at'])); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($showTopicModule): ?>
                <?php foreach (array_slice($myTopics, 0, 5) as $topic): ?>
                    <div class="activity-item">
                        <div class="css-icon-small" style="background: linear-gradient(135deg, var(--zcas-navy-dark) 0%, var(--zcas-navy) 100%); color: white;">TA</div>
                        <div class="activity-content">
                            <div class="activity-type">Topic Proposal</div>
                            <div class="activity-title"><?php echo htmlspecialchars($topic['proposed_title']); ?></div>
                            <div class="activity-date">
                                Status: <?php echo ucfirst(str_replace('_', ' ', $topic['status'])); ?> &middot;
                                <?php echo date('M d, Y', strtotime($topic['created_at'])); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($showRepository): ?>
                <?php foreach (array_slice($articles, 0, 3) as $article): ?>
                    <div class="activity-item">
                        <div class="css-icon-small" style="background: linear-gradient(135deg, var(--zcas-blue) 0%, var(--zcas-gold) 100%); color: white;">A</div>
                        <div class="activity-content">
                            <div class="activity-type">Article</div>
                            <div class="activity-title"><?php echo htmlspecialchars($article['article']); ?></div>
                            <div class="activity-date">
                                <?php echo htmlspecialchars($article['journal']); ?> &middot;
                                <?php echo date('M d, Y', strtotime($article['created_at'])); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php else: ?>
            <div class="empty-state">
                <p>No recent activity yet. Get started with one of your modules above!</p>
            </div>
        <?php endif; ?>

        <?php if ($showRepository): ?>
            <h2 style="margin-top: 3rem;">My Research Submissions</h2>

            <button class="collapsible">Articles (<?php echo count($articles); ?>)</button>
            <div class="content">
                <?php if (!empty($articles)): ?>
                    <?php foreach ($articles as $article): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($article['journal']); ?></h4>
                            <p><strong>Title:</strong> <?php echo htmlspecialchars($article['article']); ?></p>
                            <p><strong>Publication Date:</strong> <?php echo date('M d, Y', strtotime($article['publication_date'])); ?></p>
                            <a href="edit_article.php?id=<?php echo $article['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No articles submitted yet.</p>
                <?php endif; ?>
            </div>

            <button class="collapsible">Conferences (<?php echo count($conferences); ?>)</button>
            <div class="content">
                <?php if (!empty($conferences)): ?>
                    <?php foreach ($conferences as $conference): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($conference['title']); ?></h4>
                            <p><?php echo htmlspecialchars($conference['description']); ?></p>
                            <p><strong>Date:</strong> <?php echo date('M d, Y', strtotime($conference['date'])); ?></p>
                            <p><strong>Location:</strong> <?php echo htmlspecialchars($conference['location']); ?></p>
                            <a href="edit_conference.php?id=<?php echo $conference['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No conferences submitted yet.</p>
                <?php endif; ?>
            </div>

            <button class="collapsible">Books (<?php echo count($books); ?>)</button>
            <div class="content">
                <?php if (!empty($books)): ?>
                    <?php foreach ($books as $book): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($book['title']); ?></h4>
                            <p><?php echo htmlspecialchars($book['description']); ?></p>
                            <p><strong>Publication Date:</strong> <?php echo date('M d, Y', strtotime($book['publication_date'])); ?></p>
                            <a href="edit_book.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No books submitted yet.</p>
                <?php endif; ?>
            </div>

            <button class="collapsible">Book Chapters (<?php echo count($bookChapters); ?>)</button>
            <div class="content">
                <?php if (!empty($bookChapters)): ?>
                    <?php foreach ($bookChapters as $chapter): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($chapter['chapter_title']); ?></h4>
                            <p><strong>Chapter Number:</strong> <?php echo htmlspecialchars((string)$chapter['chapter_number']); ?></p>
                            <p><?php echo htmlspecialchars($chapter['description']); ?></p>
                            <p><strong>Publication Date:</strong> <?php echo date('M d, Y', strtotime($chapter['publication_date'])); ?></p>
                            <a href="edit_book_chapter.php?id=<?php echo $chapter['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No book chapters submitted yet.</p>
                <?php endif; ?>
            </div>

            <button class="collapsible">Research Projects (<?php echo count($researchProjects); ?>)</button>
            <div class="content">
                <?php if (!empty($researchProjects)): ?>
                    <?php foreach ($researchProjects as $project): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($project['title']); ?></h4>
                            <p><?php echo htmlspecialchars($project['description']); ?></p>
                            <p><strong>Duration:</strong> <?php echo date('M d, Y', strtotime($project['start_date'])); ?> -
                                <?php echo $project['end_date'] ? date('M d, Y', strtotime($project['end_date'])) : 'Ongoing'; ?></p>
                            <?php if ($project['funding_amount']): ?>
                                <p><strong>Funding:</strong> K <?php echo number_format($project['funding_amount'], 2); ?></p>
                            <?php endif; ?>
                            <a href="edit_research_project.php?id=<?php echo $project['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No research projects submitted yet.</p>
                <?php endif; ?>
            </div>

            <button class="collapsible">Grants (<?php echo count($grants); ?>)</button>
            <div class="content">
                <?php if (!empty($grants)): ?>
                    <?php foreach ($grants as $grant): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($grant['title']); ?></h4>
                            <p><?php echo htmlspecialchars($grant['description']); ?></p>
                            <p><strong>Amount:</strong> K <?php echo number_format($grant['amount'], 2); ?></p>
                            <p><strong>Funding Agency:</strong> <?php echo htmlspecialchars($grant['funding_agency']); ?></p>
                            <p><strong>Grant Date:</strong> <?php echo date('M d, Y', strtotime($grant['grant_date'])); ?></p>
                            <a href="edit_grant.php?id=<?php echo $grant['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No grants submitted yet.</p>
                <?php endif; ?>
            </div>

            <button class="collapsible">Patents (<?php echo count($patents); ?>)</button>
            <div class="content">
                <?php if (!empty($patents)): ?>
                    <?php foreach ($patents as $patent): ?>
                        <div class="entry">
                            <h4><?php echo htmlspecialchars($patent['title']); ?></h4>
                            <p><?php echo htmlspecialchars($patent['description']); ?></p>
                            <p><strong>Application Number:</strong> <?php echo htmlspecialchars($patent['application_number']); ?></p>
                            <p><strong>Filing Date:</strong> <?php echo date('M d, Y', strtotime($patent['filing_date'])); ?></p>
                            <?php if ($patent['grant_date']): ?>
                                <p><strong>Grant Date:</strong> <?php echo date('M d, Y', strtotime($patent['grant_date'])); ?></p>
                            <?php endif; ?>
                            <a href="edit_patent.php?id=<?php echo $patent['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="padding: 1rem; text-align: center; color: #666;">No patents submitted yet.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        const collapsibles = document.querySelectorAll('.collapsible');
        collapsibles.forEach(collapsible => {
            collapsible.addEventListener('click', function () {
                this.classList.toggle('active');
                const content = this.nextElementSibling;
                if (content.style.maxHeight) {
                    content.style.maxHeight = null;
                } else {
                    content.style.maxHeight = content.scrollHeight + "px";
                }
            });
        });

        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert-success');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>