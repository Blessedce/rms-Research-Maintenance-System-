<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';

requireLogin();

// Analytics is for staff only (admins and lecturers).
if (!isAdmin() && !isLecturer()) {
    http_response_code(403);
    die("<h1>Access Denied</h1><p>Analytics is available to administrators and lecturers only.</p><a href='index.php'>Go to Dashboard</a>");
}

$isAdmin = isAdmin();
$userId = $_SESSION['user_id'];

// SCOPE: Analytics used to run every query institution-wide and show it to
// anyone logged in — a lecturer could see every school's article counts,
// a cross-school leaderboard, and the total user count for the whole
// university. That's admin-level information; a lecturer should only see
// activity within their own school. Only 'articles' has its own school_id
// column, so every other table is scoped via a subquery on the submitting
// user's school_id instead.
$schoolId = (int)($_SESSION['school_id'] ?? 0);
$schoolName = null;
if (!$isAdmin && $schoolId) {
    $schoolStmt = $conn->prepare("SELECT name FROM schools WHERE id = ?");
    $schoolStmt->execute([$schoolId]);
    $schoolName = $schoolStmt->fetchColumn() ?: null;
}

$submissionTables = [
    'Articles'    => 'articles',
    'Conferences' => 'conferences',
    'Books'       => 'books',
    'Chapters'    => 'book_chapters',
    'Projects'    => 'research_projects',
    'Grants'      => 'grants',
    'Patents'     => 'patents',
];
$tablesWithOwnSchoolId = ['articles'];

/**
 * Count rows in a submission table, optionally scoped to a single school
 * (for non-admins) and/or a single 'Y-m' month.
 */
function scopedSubmissionCount($conn, $table, $hasOwnSchoolId, $isAdmin, $schoolId, $month = null) {
    $where = [];
    $params = [];

    if ($month !== null) {
        $where[] = "DATE_FORMAT(created_at, '%Y-%m') = :month";
        $params[':month'] = $month;
    }

    if (!$isAdmin) {
        if ($hasOwnSchoolId) {
            $where[] = 'school_id = :schoolId';
        } else {
            $where[] = 'user_id IN (SELECT id FROM users WHERE school_id = :schoolId)';
        }
        $params[':schoolId'] = $schoolId;
    }

    $sql = "SELECT COUNT(*) FROM {$table}" . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

// Get analytics data
try {
    // A lecturer with no school assigned has nothing meaningful to scope
    // to — rather than silently showing empty (or worse, leaking
    // everything), flag it so the page can explain instead.
    $noSchoolAssigned = (!$isAdmin && !$schoolId);

    // Submissions by type — scoped to the user's school unless admin.
    $submissionTypes = [];
    foreach ($submissionTables as $label => $table) {
        $submissionTypes[$label] = $noSchoolAssigned ? 0 : scopedSubmissionCount(
            $conn, $table, in_array($table, $tablesWithOwnSchoolId, true), $isAdmin, $schoolId
        );
    }

    // Submissions by school (cross-school comparison) — admin only. This
    // is inherently an institution-wide view, so it no longer renders at
    // all for lecturers instead of just comparing schools they don't
    // belong to.
    $submissionsBySchool = [];
    if ($isAdmin) {
        $sql = "SELECT s.name,
                (SELECT COUNT(*) FROM articles WHERE school_id = s.id) as count
                FROM schools s
                HAVING count > 0
                ORDER BY count DESC
                LIMIT 10";
        $submissionsBySchool = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Submissions over time (last 12 months), scoped the same way.
    $monthlyData = [];
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $count = 0;
        if (!$noSchoolAssigned) {
            foreach ($submissionTables as $table) {
                $count += scopedSubmissionCount(
                    $conn, $table, in_array($table, $tablesWithOwnSchoolId, true), $isAdmin, $schoolId, $month
                );
            }
        }
        $monthlyData[date('M Y', strtotime("-$i months"))] = $count;
    }

    // Top contributors — admin only, unchanged (already gated before this
    // fix; a lecturer was never shown named leaderboards of other users).
    $topContributors = [];
    if ($isAdmin) {
        $topContributors = $conn->query("
            SELECT u.username, u.email,
            (SELECT COUNT(*) FROM articles WHERE user_id = u.id) +
            (SELECT COUNT(*) FROM conferences WHERE user_id = u.id) +
            (SELECT COUNT(*) FROM books WHERE user_id = u.id) +
            (SELECT COUNT(*) FROM book_chapters WHERE user_id = u.id) +
            (SELECT COUNT(*) FROM research_projects WHERE user_id = u.id) +
            (SELECT COUNT(*) FROM grants WHERE user_id = u.id) +
            (SELECT COUNT(*) FROM patents WHERE user_id = u.id) as total
            FROM users u
            HAVING total > 0
            ORDER BY total DESC
            LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Current month stats, scoped the same way.
    $currentMonth = date('Y-m');
    $thisMonthTotal = 0;
    if (!$noSchoolAssigned) {
        foreach ($submissionTables as $table) {
            $thisMonthTotal += scopedSubmissionCount(
                $conn, $table, in_array($table, $tablesWithOwnSchoolId, true), $isAdmin, $schoolId, $currentMonth
            );
        }
    }

    // Total submissions
    $totalSubmissions = array_sum($submissionTypes);

    // Total users — admin only (institution headcount isn't a lecturer's
    // business); the query itself is now skipped for non-admins too,
    // not just hidden in the markup.
    $totalUsers = 0;
    if ($isAdmin) {
        $totalUsers = $conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
    }

} catch (Exception $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Research Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="CSS/analytics.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body>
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
                <li><a href="admin.php">Admin</a></li>
                <li><a href="search.php">Search</a></li>
                <li><a href="users.php">Manage Users</a></li>
                <li><a href="ethics_review.php">Ethics Review</a></li>
                <li><a href="analytics.php" class="active">Analytics</a></li>
                <li><a href="letter_signatories.php">Letter Signatories</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>

        </ul>

    </div>
</nav>

    <div class="page-container">
        <div class="page-header">
            <?php if ($isAdmin): ?>
                <h1>📊 Institution Analytics</h1>
                <p>Visual insights into research submissions and trends across every school</p>
            <?php else: ?>
                <h1>📊 <?php echo htmlspecialchars($schoolName ?? 'My School'); ?> Analytics</h1>
                <p>Research submission insights for your school — not the wider institution</p>
            <?php endif; ?>
        </div>

        <?php if ($noSchoolAssigned): ?>
            <div class="alert alert-info">
                <strong>No school on file yet.</strong> Your account isn't linked to a school, so there's nothing to
                show here — ask an administrator to assign one to your profile.
            </div>
        <?php endif; ?>

        <!-- Quick Stats -->
        <div class="stats-grid">
            <div class="stat-card blue">
                <div class="stat-label"><?php echo $isAdmin ? 'Total Submissions' : 'Your School\'s Submissions'; ?></div>
                <div class="stat-number"><?php echo $totalSubmissions; ?></div>
            </div>
            <div class="stat-card maroon">
                <div class="stat-label">This Month</div>
                <div class="stat-number"><?php echo $thisMonthTotal; ?></div>
            </div>
            <?php if ($isAdmin): ?>
            <div class="stat-card gold">
                <div class="stat-label">Total Users</div>
                <div class="stat-number"><?php echo $totalUsers; ?></div>
            </div>
            <div class="stat-card green">
                <div class="stat-label">Active Contributors</div>
                <div class="stat-number"><?php echo count($topContributors); ?></div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <!-- Submissions by Type -->
            <div class="chart-container">
                <div class="chart-title"><?php echo $isAdmin ? 'Submissions by Type' : 'Your School\'s Submissions by Type'; ?></div>
                <canvas id="typeChart" style="max-height: 300px;"></canvas>
            </div>

            <!-- Submissions by School — cross-school comparison, admin only -->
            <?php if ($isAdmin && !empty($submissionsBySchool)): ?>
            <div class="chart-container">
                <div class="chart-title">Articles by School (Top 10)</div>
                <canvas id="schoolChart" style="max-height: 300px;"></canvas>
            </div>
            <?php endif; ?>
        </div>

        <!-- Monthly Trend -->
        <div class="chart-container">
            <div class="chart-title"><?php echo $isAdmin ? 'Submission Trends (Last 12 Months)' : 'Your School\'s Submission Trends (Last 12 Months)'; ?></div>
            <canvas id="trendChart" style="max-height: 400px;"></canvas>
        </div>

        <?php if ($isAdmin && !empty($topContributors)): ?>
        <!-- Top Contributors -->
        <div class="chart-container">
            <div class="chart-title">Top Contributors</div>
            <canvas id="contributorsChart" style="max-height: 400px;"></canvas>
        </div>
        <?php endif; ?>
    </div>

    <script>
        // Chart text + grid styling to match the page design
        Chart.defaults.font.family =  "'Poppins', sans-serif";
        Chart.defaults.color = '#6b5a85';
        Chart.defaults.borderColor = '#ece6f6';

        // Colour scheme — brand purple and gold first, then tints that
        // stay distinct enough to tell apart in a legend.
        const colors = {
            primary: '#2e164e',   // purple
            secondary: '#e4a024', // gold
            accent: '#4a2a7a',    // soft purple
            blue: '#9a7bc9',      // lilac
            green: '#2f7a4d',
            orange: '#b87d0c',    // deep gold
            purple: '#c9b6e4'     // light lilac
        };

        // Submissions by Type - Doughnut Chart
        new Chart(document.getElementById('typeChart'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_keys($submissionTypes)); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_values($submissionTypes)); ?>,
                    backgroundColor: [
                        colors.primary,
                        colors.secondary,
                        colors.accent,
                        colors.blue,
                        colors.green,
                        colors.orange,
                        colors.purple
                    ],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            padding: 15,
                            font: { size: 12 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                let value = context.parsed || 0;
                                let total = context.dataset.data.reduce((a, b) => a + b, 0);
                                let percentage = ((value / total) * 100).toFixed(1);
                                return label + ': ' + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });

        <?php if (!empty($submissionsBySchool)): ?>
        // Submissions by School - Bar Chart
        new Chart(document.getElementById('schoolChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($submissionsBySchool, 'name')); ?>,
                datasets: [{
                    label: 'Articles',
                    data: <?php echo json_encode(array_column($submissionsBySchool, 'count')); ?>,
                    backgroundColor: colors.primary,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // Monthly Trend - Line Chart
        new Chart(document.getElementById('trendChart'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_keys($monthlyData)); ?>,
                datasets: [{
                    label: 'Total Submissions',
                    data: <?php echo json_encode(array_values($monthlyData)); ?>,
                    borderColor: colors.primary,
                    backgroundColor: 'rgba(228, 160, 36, 0.15)',
                    tension: 0.4,
                    fill: true,
                    borderWidth: 3,
                    pointRadius: 5,
                    pointBackgroundColor: colors.secondary,
                    pointBorderColor: colors.primary,
                    pointBorderWidth: 2,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { display: true }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        <?php if ($isAdmin && !empty($topContributors)): ?>
        // Top Contributors - Horizontal Bar Chart
        new Chart(document.getElementById('contributorsChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($topContributors, 'username')); ?>,
                datasets: [{
                    label: 'Submissions',
                    data: <?php echo json_encode(array_column($topContributors, 'total')); ?>,
                    backgroundColor: [
                        colors.primary,
                        colors.secondary,
                        colors.accent,
                        colors.blue,
                        colors.green,
                        colors.orange,
                        colors.purple,
                        colors.primary,
                        colors.secondary,
                        colors.accent
                    ],
                    borderRadius: 8
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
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