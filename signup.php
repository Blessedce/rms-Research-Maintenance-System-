<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'user.php';
require_once 'auth.php';
require_once 'email.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = "";
$success = "";

// Get list of schools
$schools = $conn->query("SELECT id, name FROM schools ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Get list of supervisors
// Only active lecturers/admins; select only what the public form displays
// (no emails). Admin accounts expose nothing beyond their name.
$supervisors = $conn->query("
    SELECT id, user_type, COALESCE(NULLIF(full_name, ''), username) AS display_name, qualifications
    FROM users
    WHERE user_type IN ('lecturer', 'admin')
    AND status = 'active'
    ORDER BY display_name
")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception("Invalid security token");
        }

        $userType = sanitizeInput($_POST['user_type']);
        $username = sanitizeInput($_POST['username']);
        $email = sanitizeInput($_POST['email']);
        $password = $_POST['password'];
        $confirmPassword = $_POST['confirm_password'];
        $fullName = sanitizeInput($_POST['full_name']);
        $phone = sanitizeInput($_POST['phone'] ?? '');
        $schoolId = (int)$_POST['school_id'];

        // Validation
        if (empty($username) || empty($email) || empty($password) || empty($fullName)) {
            throw new Exception("All required fields must be filled");
        }

        if ($password !== $confirmPassword) {
            throw new Exception("Passwords do not match");
        }

        // Ensure username is unique (auto-append number if duplicate)
        $baseUsername = $username;
        $suffix = 1;
        while (true) {
            $checkStmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $checkStmt->execute([$username]);
            if ($checkStmt->fetchColumn() == 0) {
                break; // Username is unique
            }
            $suffix++;
            $username = $baseUsername . $suffix;
            if ($suffix > 999) {
                throw new Exception("Could not generate unique username");
            }
        }

        $userObj = new User($conn);

        // Prepare additional data based on user type
        $additionalData = [
            'full_name' => $fullName,
            'phone' => $phone,
            'auth_source' => 'local'  // Mark as local account
        ];

        if ($userType === 'student') {
            $studentId = sanitizeInput($_POST['student_id']);
            $programme = sanitizeInput($_POST['programme']);
            $supervisorId = (int)$_POST['supervisor_id'];
            $nationality = sanitizeInput($_POST['nationality'] ?? '');

            if (empty($studentId) || empty($programme) || empty($supervisorId)) {
                throw new Exception("Student ID, Programme, and Supervisor are required");
            }

            $additionalData['student_id'] = $studentId;
            $additionalData['programme'] = $programme;
            $additionalData['supervisor_id'] = $supervisorId;
            $additionalData['nationality'] = $nationality;
        } else {
            $qualifications = sanitizeInput($_POST['qualifications'] ?? '');
            $additionalData['qualifications'] = $qualifications;
        }

        // Create account with pending status
        $result = $userObj->signup($username, $email, $password, $schoolId, $userType, $additionalData);

        if ($result['success']) {
            // Send notification emails
            sendSignupNotificationEmails($conn, $result['user_id'], $userType, [
                'username' => $username,
                'email' => $email,
                'full_name' => $fullName,
                'user_type' => $userType,
                'student_id' => $additionalData['student_id'] ?? null,
                'programme' => $additionalData['programme'] ?? null,
                'supervisor_id' => $additionalData['supervisor_id'] ?? null
            ]);

            logAudit($conn, 'ACCOUNT_CREATED', 'users', $result['user_id']);

            header('Location: login.php?registered=1');
            exit;
        } else {
            $error = $result['message'];
        }

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

/**
 * Send email notifications for new account signup
 * Uses Office365 SMTP via email_helper.php
 */
function sendSignupNotificationEmails($conn, $userId, $userType, $userData) {
    $results = [
        'user_email' => false,
        'admin_emails' => false,
        'supervisor_email' => false
    ];

    // 1. Send confirmation email to new user
    $results['user_email'] = sendAccountCreationEmail(
        $userData['email'],
        $userData['full_name'],
        $userType
    );

    // 2. Send approval request to all active admins
    $admins = $conn->query("
        SELECT DISTINCT u.email
        FROM users u
        JOIN user_roles ur ON u.id = ur.user_id
        JOIN roles r ON ur.role_id = r.id
        WHERE r.name = 'admin' AND u.status = 'active'
    ")->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($admins)) {
        $adminResult = sendAdminApprovalRequest(
            $admins,
            $userData['full_name'],
            $userData['email'],
            $userType,
            $userData['student_id'] ?? null,
            $userData['programme'] ?? null
        );
        $results['admin_emails'] = $adminResult['success'] > 0;
    }

    // 3. If student, notify supervisor
    if ($userType === 'student' && !empty($userData['supervisor_id'])) {
        $supStmt = $conn->prepare("SELECT email, username, full_name FROM users WHERE id = ?");
        $supStmt->execute([$userData['supervisor_id']]);
        $supervisor = $supStmt->fetch(PDO::FETCH_ASSOC);

        if ($supervisor) {
            $supervisorName = $supervisor['full_name'] ?? $supervisor['username'];
            $results['supervisor_email'] = sendSupervisorNotification(
                $supervisor['email'],
                $supervisorName,
                $userData['full_name'],
                $userData['student_id'] ?? 'N/A',
                $userData['programme'] ?? 'N/A',
                $userData['email']
            );
        }
    }

    // Log results for debugging
    error_log("Signup emails sent for {$userData['email']}: " . json_encode($results));

    return $results;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - ZCAS University RMS</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/signup.css">
</head>
<body>
    <div class="signup-container">
        <div class="signup-header">
            <h1>Create Your Account</h1>
            <p>External Students &amp; Staff Registration</p>
        </div>

        <div class="signup-body">
            <div class="info-box">
                <p><strong>Note:</strong> This signup is for <strong>external students</strong> and <strong>staff</strong> who don't have ZCASU SIS accounts.
                ZCASU students should login directly with their SIS credentials.</p>
                <p><strong>Approval process:</strong> Your account will be reviewed by administrators. You'll receive an email once approved (typically 1-2 business days).</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <strong>⚠️</strong> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="signupForm">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="user_type" id="userTypeInput" value="">

                <!-- User Type Selection -->
                <h3 class="section-title">I am registering as</h3>
                <div class="user-type-selector">
                    <div class="user-type-card" data-type="student">
                        <input type="radio" name="user_type_radio" id="type_student" value="student">
                        <label for="type_student">Student</label>
                        <p>External/visiting students</p>
                    </div>
                    <div class="user-type-card" data-type="lecturer">
                        <input type="radio" name="user_type_radio" id="type_lecturer" value="lecturer">
                        <label for="type_lecturer">Staff/Lecturer</label>
                        <p>Faculty and research staff</p>
                    </div>
                </div>

                <!-- Common Fields -->
                <h3 class="section-title">Personal details</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="full_name" name="full_name" required>
                    </div>
                    <div class="form-group">
                        <label for="username">Username <span class="required">*</span></label>
                        <input type="text" id="username" name="username" required readonly
                               placeholder="Auto-generated">
                        <small id="usernameHint" class="field-hint">
                            Auto-generated based on your account type
                        </small>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email <span class="required">*</span></label>
                        <input type="email" id="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone">
                    </div>
                </div>

                <div class="form-group">
                    <label for="school_id">School/Faculty <span class="required">*</span></label>
                    <select id="school_id" name="school_id" required>
                        <option value="">-- Select School --</option>
                        <?php foreach ($schools as $school): ?>
                            <option value="<?php echo $school['id']; ?>">
                                <?php echo htmlspecialchars($school['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Student-Specific Fields -->
                <div class="student-fields">
                    <h3 class="section-title">Student details</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="student_id">Student ID <span class="required">*</span></label>
                            <input type="text" id="student_id" name="student_id">
                        </div>
                        <div class="form-group">
                            <label for="nationality">Nationality</label>
                            <input type="text" id="nationality" name="nationality">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="programme">Programme <span class="required">*</span></label>
                        <input type="text" id="programme" name="programme"
                            placeholder="e.g., MSc Computer Science">
                    </div>

                    <div class="form-group">
                        <label for="supervisor_id">Supervisor <span class="required">*</span></label>
                        <select id="supervisor_id" name="supervisor_id">
                            <option value="">-- Select Supervisor --</option>
                            <?php foreach ($supervisors as $sup): ?>
                                <option value="<?php echo $sup['id']; ?>">
                                    <?php echo htmlspecialchars($sup['display_name']); ?>
                                    <?php if ($sup['user_type'] !== 'admin' && !empty($sup['qualifications'])): ?>
                                        - <?php echo htmlspecialchars($sup['qualifications']); ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Lecturer-Specific Fields -->
                <div class="lecturer-fields">
                    <h3 class="section-title">Staff details</h3>
                    <div class="form-group">
                        <label for="qualifications">Qualifications</label>
                        <input type="text" id="qualifications" name="qualifications"
                            placeholder="e.g., PhD Computer Science">
                    </div>
                </div>

                <!-- Password Fields -->
                <h3 class="section-title">Security</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password <span class="required">*</span></label>
                        <input type="password" id="password" name="password" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" required>
                    </div>
                </div>

                <button type="submit" class="btn-signup">Create Account</button>
            </form>

            <div class="links">
                <a href="login.php">Already have an account? Login</a>
            </div>
        </div>
    </div>

    <script>
        const userTypeCards = document.querySelectorAll('.user-type-card');
        const userTypeInput = document.getElementById('userTypeInput');
        const studentFields = document.querySelector('.student-fields');
        const lecturerFields = document.querySelector('.lecturer-fields');

        userTypeCards.forEach(card => {
            card.addEventListener('click', function() {
                const type = this.dataset.type;

                // Update active state
                userTypeCards.forEach(c => c.classList.remove('active'));
                this.classList.add('active');

                // Update radio and hidden input
                document.getElementById(`type_${type}`).checked = true;
                userTypeInput.value = type;

                // Show/hide fields
                if (type === 'student') {
                    studentFields.style.display = 'block';
                    lecturerFields.style.display = 'none';
                    document.getElementById('student_id').required = true;
                    document.getElementById('programme').required = true;
                    document.getElementById('supervisor_id').required = true;
                } else {
                    studentFields.style.display = 'none';
                    lecturerFields.style.display = 'block';
                    document.getElementById('student_id').required = false;
                    document.getElementById('programme').required = false;
                    document.getElementById('supervisor_id').required = false;
                }

                // Update username based on new user type
                updateUsername();
            });
        });

        // ============================================
        // AUTO-GENERATE USERNAME (Hybrid Strategy)
        // ============================================
        const fullNameInput = document.getElementById('full_name');
        const studentIdInput = document.getElementById('student_id');
        const usernameInput = document.getElementById('username');
        const usernameHint = document.getElementById('usernameHint');

        /**
         * Generate username from full name
         * Examples:
         *   "John Doe" -> "john.doe"
         *   "Mary Jane Smith" -> "mary.smith" (first + last)
         *   "Anna" -> "anna"
         */
        function generateUsernameFromName(fullName) {
            if (!fullName || fullName.trim() === '') return '';

            // Clean and split name
            const parts = fullName.trim()
                .toLowerCase()
                .replace(/[^a-z\s]/g, '') // Remove special chars
                .split(/\s+/)
                .filter(p => p.length > 0);

            if (parts.length === 0) return '';
            if (parts.length === 1) return parts[0];

            // Use first name + last name
            return parts[0] + '.' + parts[parts.length - 1];
        }

        /**
         * Update username based on current user type
         */
        function updateUsername() {
            const userType = userTypeInput.value;

            if (userType === 'student') {
                // For students: use student number
                const studentId = studentIdInput ? studentIdInput.value.trim() : '';
                if (studentId) {
                    usernameInput.value = studentId;
                    usernameHint.textContent = 'Username is your Student ID';
                    usernameHint.style.color = '#28a745';
                } else {
                    usernameInput.value = '';
                    usernameHint.textContent = 'Enter your Student ID below to generate username';
                    usernameHint.style.color = '#856404';
                }
            } else if (userType === 'lecturer') {
                // For lecturers: generate from full name
                const fullName = fullNameInput.value.trim();
                if (fullName) {
                    const generated = generateUsernameFromName(fullName);
                    usernameInput.value = generated;
                    usernameHint.textContent = 'Username generated from your full name';
                    usernameHint.style.color = '#28a745';
                } else {
                    usernameInput.value = '';
                    usernameHint.textContent = 'Enter your full name above to generate username';
                    usernameHint.style.color = '#856404';
                }
            } else {
                usernameInput.value = '';
                usernameHint.textContent = 'Select an account type first';
                usernameHint.style.color = '#666';
            }
        }

        // Listen for changes
        fullNameInput.addEventListener('input', updateUsername);
        if (studentIdInput) {
            studentIdInput.addEventListener('input', updateUsername);
        }

        // Initialize hint on page load
        updateUsername();
    </script>
</body>
</html>