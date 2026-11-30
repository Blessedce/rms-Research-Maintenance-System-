<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'TopicApproval.php';
require_once 'auth.php';
require_once 'user.php';

requireLogin();
requireStudent();

$userId = $_SESSION['user_id'];
$error = '';

$userObj = new User($conn);
$user = $userObj->getUserById($userId);

if (empty($user['student_id']) && isset($_SESSION['sis_user_id'])) {
    $user['student_id'] = $_SESSION['sis_user_id'];
}
if (empty($user['programme'])) {
    $user['programme'] = $_SESSION['sis_programme'] ?? 'Not specified';
}

$topicObj = new TopicApproval($conn);
// Same eligibility rule the model enforces on submit (active lecturer/admin, not yourself)
$supervisors = $topicObj->getEligibleSupervisors($userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception("Invalid security token");
        }

        $data = [
            'user_id' => $userId,
            'student_id' => !empty($user['student_id']) ? $user['student_id'] : ($_SESSION['sis_user_id'] ?? null),
            'programme' => !empty($user['programme']) ? $user['programme'] : ($_SESSION['sis_programme'] ?? 'Not specified'),
            'proposed_title' => sanitizeInput($_POST['proposed_title']),
            'research_area' => sanitizeInput($_POST['research_area'] ?? ''),
            'background' => sanitizeInput($_POST['background']),
            'objectives' => sanitizeInput($_POST['objectives'] ?? ''),
            'conceptual_framework' => trim($_POST['conceptual_framework'] ?? ''),
            'supervisor_id' => (int)($_POST['supervisor_id'] ?? 0),
        ];

        if (!$topicObj->isEligibleSupervisor($data['supervisor_id'], $userId)) {
            throw new Exception("Please select a valid supervisor from the list. Supervisors must be active lecturers or administrators, and you cannot select yourself.");
        }

        $supStmt = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
        $supStmt->execute([$data['supervisor_id']]);
        $supervisor = $supStmt->fetch(PDO::FETCH_ASSOC);
        if ($supervisor) {
            $data['supervisor_name'] = $supervisor['username'];
            $data['supervisor_email'] = $supervisor['email'];
        }

        $result = $topicObj->submit($data);

        if ($result['success']) {
            logAudit($conn, 'TOPIC_PROPOSAL_SUBMITTED', 'topic_approvals', $result['topic_id']);
            setFlashMessage("Topic proposal submitted successfully! Application #: {$result['application_number']}", "success");
            header('Location: my_topics.php');
            exit;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Propose Research Topic - RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/review-cards.css">

</head>
<body>
    <div class="container container-xs">
        <div class="header">
            <h1>Propose a Research Topic</h1>
            <a href="index.php">&larr; Back to Dashboard</a>
        </div>
        <div class="content">
            <?php if ($error): ?><div class="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">

                <div class="form-group">
                    <label for="proposed_title">Proposed Research Title <span class="required">*</span></label>
                    <input type="text" id="proposed_title" name="proposed_title" required maxlength="500" placeholder="e.g. The Impact of Mobile Money on Small Business Growth in Lusaka">
                </div>

                <div class="form-group">
                    <label for="research_area">Research Area / Field</label>
                    <input type="text" id="research_area" name="research_area" maxlength="255" placeholder="e.g. Finance, Public Health, Information Technology">
                </div>

                <div class="form-group">
                    <label for="background">Background &amp; Rationale <span class="required">*</span></label>
                    <textarea id="background" name="background" required placeholder="Briefly explain the problem, why it matters, and what gap this topic addresses."></textarea>
                </div>

                <div class="form-group">
                    <label for="objectives">Objectives</label>
                    <textarea id="objectives" name="objectives" placeholder="What do you aim to achieve with this research?"></textarea>
                </div>

                <div class="form-group">
    <label for="conceptual_framework">Conceptual Framework</label>
    <textarea
        name="conceptual_framework"
        id="conceptual_framework"
        rows="6"
        placeholder="Describe your conceptual framework, including the key concepts and how they relate to one another."
    ></textarea>
    <small>
        Explain the main concepts, variables and relationships that guide your research.
    </small>
</div>

                <div class="form-group">
                    <label for="supervisor_id">Select Supervisor <span class="required">*</span></label>
                    <select id="supervisor_id" name="supervisor_id" required>
                        <option value="">-- Select a Supervisor --</option>
                        <?php foreach ($supervisors as $sup): ?>
                            <option value="<?php echo $sup['id']; ?>"><?php echo htmlspecialchars($sup['username']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">Your supervisor will review this topic and either approve it, reject it, or ask for revisions.</div>
                </div>

                <button type="submit" class="btn">Submit Proposal</button>
            </form>
        </div>
    </div>
</body>
</html>
