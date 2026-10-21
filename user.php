<?php
/**
 * User Management Class
 * Updated for Student Integration - Phase 2A
 * Supports: Admin, Lecturer, Student user types
 */

class User {
    private $conn;
    private $table = 'users';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * User signup - Enhanced for student support
     */
    public function signup($username, $email, $password, $schoolId, $userType = 'lecturer', $additionalData = []) {
        // Validate inputs
        if (empty($username) || empty($email) || empty($password) || empty($schoolId)) {
            return [
                'success' => false,
                'message' => 'All required fields must be filled'
            ];
        }

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Invalid email format'
            ];
        }

        // Validate user type
        // SECURITY: 'admin' is deliberately excluded here. This method is used by the
        // public self-service signup form (signup.php); admin accounts must only be
        // created by an existing admin (e.g. via users.php role management) or synced
        // from SIS with an explicit 'administrator' role mapping (see syncSisUser()).
        // Previously 'admin' was accepted here, which let anyone POST user_type=admin
        // directly to signup.php and receive a working admin account.
        if (!in_array($userType, ['lecturer', 'student'])) {
            return [
                'success' => false,
                'message' => 'Invalid user type'
            ];
        }

        // Validate password strength
        $passwordValidation = $this->validatePassword($password);
        if ($passwordValidation !== true) {
            return [
                'success' => false,
                'message' => $passwordValidation
            ];
        }

        // Check if username exists
        if ($this->usernameExists($username)) {
            return [
                'success' => false,
                'message' => 'Username already exists'
            ];
        }

        // Check if email exists
        if ($this->emailExists($email)) {
            return [
                'success' => false,
                'message' => 'Email already exists'
            ];
        }

        // For students, validate additional fields
        if ($userType === 'student') {
            if (empty($additionalData['student_id'])) {
                return [
                    'success' => false,
                    'message' => 'Student ID is required for student accounts'
                ];
            }
            if (empty($additionalData['programme'])) {
                return [
                    'success' => false,
                    'message' => 'Programme is required for student accounts'
                ];
            }
            if (empty($additionalData['supervisor_id'])) {
                return [
                    'success' => false,
                    'message' => 'Supervisor is required for student accounts'
                ];
            }

            // Verify supervisor exists and is a lecturer
            if (!$this->isValidSupervisor($additionalData['supervisor_id'])) {
                return [
                    'success' => false,
                    'message' => 'Invalid supervisor selected'
                ];
            }

            // Check if student ID already exists
            if ($this->studentIdExists($additionalData['student_id'])) {
                return [
                    'success' => false,
                    'message' => 'Student ID already exists'
                ];
            }
        }

        try {
            $this->conn->beginTransaction();

            // Hash password
            $hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

            // Insert user
            // SECURITY: status is set explicitly to 'pending' here. It used to be
            // omitted, which meant every self-registered account silently inherited
            // the column's DEFAULT of 'active' and could log in immediately with no
            // admin approval, even though the UI and users.php both assume new
            // signups start out pending. This requires the users.status enum to
            // include 'pending' (and 'rejected', used by users.php) — see the
            // migration in database/migration_add_pending_status.sql.
            $stmt = $this->conn->prepare("
                INSERT INTO {$this->table}
                (username, email, password, school_id, user_type, student_id, programme, qualifications, supervisor_id, full_name, phone, auth_source, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'local', 'pending', NOW())
            ");

            $stmt->execute([
                $username,
                $email,
                $hashedPassword,
                $schoolId,
                $userType,
                $additionalData['student_id'] ?? null,
                $additionalData['programme'] ?? null,
                $additionalData['qualifications'] ?? null,
                $additionalData['supervisor_id'] ?? null,
                $additionalData['full_name'] ?? null,
                ($additionalData['phone'] ?? '') !== '' ? $additionalData['phone'] : null
            ]);

            $userId = $this->conn->lastInsertId();

            // Assign default role based on user type
            $this->assignDefaultRole($userId, $userType);

            $this->conn->commit();

            return [
                'success' => true,
                'message' => 'Account created successfully',
                'user_id' => $userId
            ];

        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Signup error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Registration failed. Please try again.'
            ];
        }
    }

    /**
     * User login - Enhanced with user_type
     */
    public function login($usernameOrEmail, $password) {
        if (empty($usernameOrEmail) || empty($password)) {
            return [
                'success' => false,
                'message' => 'Username/email and password are required'
            ];
        }

        try {
            // Find user by username or email
            $stmt = $this->conn->prepare("
                SELECT u.*, s.name as school_name
                FROM {$this->table} u
                LEFT JOIN schools s ON u.school_id = s.id
                WHERE u.username = ? OR u.email = ?
                LIMIT 1
            ");
            $stmt->execute([$usernameOrEmail, $usernameOrEmail]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                return [
                    'success' => false,
                    'message' => 'Invalid username/email or password'
                ];
            }

            // Verify password
            if (!password_verify($password, $user['password'])) {
                return [
                    'success' => false,
                    'message' => 'Invalid username/email or password'
                ];
            }

            // Get user roles
            $roles = $this->getUserRoles($user['id']);

            // Update last login
            $this->updateLastLogin($user['id']);

            return [
                'success' => true,
                'user' => $user,
                'roles' => $roles
            ];

        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Login failed. Please try again.'
            ];
        }
    }

    /**
     * Create or update a local shadow user from SIS identity data.
     */
    public function syncSisUser(array $sisUser) {
        $externalUserId = $this->normalizeExternalId($sisUser['id'] ?? null);
        $username = $this->normalizeNullableString($sisUser['username'] ?? null);
        $email = $this->normalizeNullableString($sisUser['email'] ?? null);

        if (empty($externalUserId) || empty($username) || empty($email)) {
            return [
                'success' => false,
                'message' => 'SIS did not return enough user information to create an RMS account.'
            ];
        }

        $roleMapping = $this->resolveSisRoleMapping($sisUser);
        if (!$roleMapping['success']) {
            return $roleMapping;
        }

        $externalStatus = $this->normalizeNullableString($sisUser['status'] ?? null);
        if (empty($externalStatus)) {
            return [
                'success' => false,
                'message' => 'Your SIS account status could not be verified.'
            ];
        }

        $fullName = $this->normalizeNullableString($sisUser['full_name'] ?? null);
        $phone = $this->normalizeNullableString($sisUser['phone'] ?? null);
        $externalRoleId = $this->normalizeExternalId($sisUser['role_id'] ?? null);
        $externalRoleName = $this->normalizeNullableString($sisUser['role_name'] ?? null);
        $externalSchoolId = $this->normalizeExternalId($sisUser['school_id'] ?? null);
        $localSchoolId = $this->resolveLocalSchoolId($sisUser['school_name'] ?? null);
        $localStatus = $this->mapSisStatusToLocalStatus($externalStatus);
        $isStatusAllowed = $this->isSisStatusAllowed($externalStatus);
        $studentId = $roleMapping['user_type'] === 'student' ? $externalUserId : null;

        try {
            $this->conn->beginTransaction();

            // Only an existing external_user_id can link an SIS identity to a prior RMS user.
            $match = $this->findUserForSisIdentity($externalUserId, $username, $email);
            if (!$match['success']) {
                $this->conn->rollBack();
                return $match;
            }

            // SIS users keep a random unusable local hash so the delegated password is never stored here.
            $shadowPasswordHash = $this->generateUnusablePasswordHash();
            $matchedUser = $match['user'];

            // A local admin decision (suspension/rejection) must not be undone by
            // a successful SIS login: keep the local status and refuse sign-in.
            if ($matchedUser && in_array($matchedUser['status'] ?? null, ['suspended', 'rejected'], true)) {
                $this->conn->rollBack();
                return [
                    'success' => false,
                    'message' => ($matchedUser['status'] === 'suspended')
                        ? 'Your account has been suspended. Please contact the administrator.'
                        : 'Your account application was not approved. Please contact the administrator.'
                ];
            }

            if ($matchedUser) {
                $stmt = $this->conn->prepare("
                    UPDATE {$this->table}
                    SET username = ?,
                        email = ?,
                        password = ?,
                        school_id = ?,
                        status = ?,
                        email_verified = 1,
                        user_type = ?,
                        student_id = ?,
                        full_name = ?,
                        phone = ?,
                        auth_source = ?,
                        external_user_id = ?,
                        external_role_id = ?,
                        external_role_name = ?,
                        external_status = ?,
                        external_school_id = ?,
                        last_identity_sync_at = NOW(),
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmt->execute([
                    $username,
                    $email,
                    $shadowPasswordHash,
                    $localSchoolId,
                    $localStatus,
                    $roleMapping['user_type'],
                    $studentId,
                    $fullName,
                    $phone,
                    'sis',
                    $externalUserId,
                    $externalRoleId,
                    $externalRoleName,
                    $externalStatus,
                    $externalSchoolId,
                    $matchedUser['id']
                ]);

                $userId = (int)$matchedUser['id'];
            } else {
                $stmt = $this->conn->prepare("
                    INSERT INTO {$this->table}
                    (
                        username,
                        email,
                        password,
                        school_id,
                        status,
                        email_verified,
                        user_type,
                        student_id,
                        full_name,
                        phone,
                        auth_source,
                        external_user_id,
                        external_role_id,
                        external_role_name,
                        external_status,
                        external_school_id,
                        last_identity_sync_at,
                        created_at,
                        updated_at
                    )
                    VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())
                ");

                $stmt->execute([
                    $username,
                    $email,
                    $shadowPasswordHash,
                    $localSchoolId,
                    $localStatus,
                    $roleMapping['user_type'],
                    $studentId,
                    $fullName,
                    $phone,
                    'sis',
                    $externalUserId,
                    $externalRoleId,
                    $externalRoleName,
                    $externalStatus,
                    $externalSchoolId
                ]);

                $userId = (int)$this->conn->lastInsertId();
            }

            // Keep the existing session contract stable by syncing the mapped local RMS roles.
            $roleSync = $this->syncUserRoles($userId, $roleMapping['roles']);
            if (!$roleSync['success']) {
                $this->conn->rollBack();
                return $roleSync;
            }

            if ($isStatusAllowed) {
                $this->updateLastLogin($userId);
            }

            $user = $this->getUserById($userId);
            $roles = $this->getUserRoles($userId);

            $this->conn->commit();

            if (!$isStatusAllowed) {
                return [
                    'success' => false,
                    'message' => $this->buildSisStatusDeniedMessage($externalStatus)
                ];
            }

            return [
                'success' => true,
                'user' => $user,
                'roles' => $roles
            ];
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            error_log("SIS shadow user sync failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Unable to synchronize your RMS account. Please try again later.'
            ];
        }
    }

    /**
     * Get user by ID
     */
    public function getUserById($userId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT u.*, s.name as school_name,
                    sup.username as supervisor_name,
                    sup.email as supervisor_email
                FROM {$this->table} u
                LEFT JOIN schools s ON u.school_id = s.id
                LEFT JOIN users sup ON u.supervisor_id = sup.id
                WHERE u.id = ?
            ");
            $stmt->execute([$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching user: " . $e->getMessage());
        }
    }

    /**
     * Get all lecturers (for supervisor selection)
     */
    public function getAllLecturers() {
        try {
            $stmt = $this->conn->prepare("
                SELECT u.id, u.username, u.email, u.qualifications, s.name as school_name
                FROM {$this->table} u
                LEFT JOIN schools s ON u.school_id = s.id
                WHERE u.user_type IN ('lecturer', 'admin')
                ORDER BY u.username ASC
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching lecturers: " . $e->getMessage());
        }
    }

    /**
     * Get students supervised by a lecturer
     */
    public function getStudentsBySupervisor($supervisorId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT u.id, u.username, u.email, u.student_id, u.programme,
                    s.name as school_name, u.created_at
                FROM {$this->table} u
                LEFT JOIN schools s ON u.school_id = s.id
                WHERE u.supervisor_id = ? AND u.user_type = 'student'
                ORDER BY u.username ASC
            ");
            $stmt->execute([$supervisorId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching students: " . $e->getMessage());
        }
    }

    /**
     * Get all students (admin view)
     */
    public function getAllStudents() {
        try {
            $stmt = $this->conn->prepare("
                SELECT u.id, u.username, u.email, u.student_id, u.programme,
                    s.name as school_name,
                    sup.username as supervisor_name,
                    u.created_at
                FROM {$this->table} u
                LEFT JOIN schools s ON u.school_id = s.id
                LEFT JOIN users sup ON u.supervisor_id = sup.id
                WHERE u.user_type = 'student'
                ORDER BY u.created_at DESC
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching students: " . $e->getMessage());
        }
    }

    /**
     * Get all users with their types
     */
    public function getAllUsers() {
        try {
            $stmt = $this->conn->prepare("
                SELECT u.id, u.username, u.email, u.user_type, u.student_id,
                    s.name as school_name,
                    sup.username as supervisor_name,
                    u.created_at
                FROM {$this->table} u
                LEFT JOIN schools s ON u.school_id = s.id
                LEFT JOIN users sup ON u.supervisor_id = sup.id
                ORDER BY u.user_type, u.username ASC
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching users: " . $e->getMessage());
        }
    }

    /**
     * Update user profile
     */
    public function updateProfile($userId, $data) {
        try {
            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET email = ?,
                    qualifications = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");

            return $stmt->execute([
                $data['email'],
                $data['qualifications'] ?? null,
                $userId
            ]);
        } catch (PDOException $e) {
            throw new Exception("Error updating profile: " . $e->getMessage());
        }
    }

    /**
     * Update student supervisor
     */
    public function updateSupervisor($studentId, $supervisorId) {
        try {
            // Verify supervisor is valid
            if (!$this->isValidSupervisor($supervisorId)) {
                throw new Exception("Invalid supervisor selected");
            }

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET supervisor_id = ?,
                    updated_at = NOW()
                WHERE id = ? AND user_type = 'student'
            ");

            return $stmt->execute([$supervisorId, $studentId]);
        } catch (PDOException $e) {
            throw new Exception("Error updating supervisor: " . $e->getMessage());
        }
    }

    /**
     * Change password
     */
    public function changePassword($userId, $oldPassword, $newPassword) {
        // Get current user
        $user = $this->getUserById($userId);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'User not found'
            ];
        }

        // Verify old password
        if (!password_verify($oldPassword, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Current password is incorrect'
            ];
        }

        // Validate new password
        $validation = $this->validatePassword($newPassword);
        if ($validation !== true) {
            return [
                'success' => false,
                'message' => $validation
            ];
        }

        try {
            $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET password = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");

            $stmt->execute([$hashedPassword, $userId]);

            return [
                'success' => true,
                'message' => 'Password changed successfully'
            ];
        } catch (PDOException $e) {
            return [
                'success' => false,
                'message' => 'Failed to change password'
            ];
        }
    }

    /**
     * Get user statistics
     */
    public function getUserStatistics() {
        try {
            $stmt = $this->conn->prepare("
                SELECT
                    COUNT(*) as total_users,
                    SUM(CASE WHEN user_type = 'admin' THEN 1 ELSE 0 END) as admins,
                    SUM(CASE WHEN user_type = 'lecturer' THEN 1 ELSE 0 END) as lecturers,
                    SUM(CASE WHEN user_type = 'student' THEN 1 ELSE 0 END) as students,
                    SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as new_today,
                    SUM(CASE WHEN DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_this_week
                FROM {$this->table}
            ");
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new Exception("Error fetching statistics: " . $e->getMessage());
        }
    }

    // ============ PRIVATE HELPER METHODS ============

    /**
     * Check if username exists
     */
    private function usernameExists($username) {
        $stmt = $this->conn->prepare("SELECT id FROM {$this->table} WHERE username = ?");
        $stmt->execute([$username]);
        return $stmt->fetch() !== false;
    }

    /**
     * Check if email exists
     */
    private function emailExists($email) {
        $stmt = $this->conn->prepare("SELECT id FROM {$this->table} WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch() !== false;
    }

    /**
     * Check if student ID exists
     */
    private function studentIdExists($studentId) {
        $stmt = $this->conn->prepare("SELECT id FROM {$this->table} WHERE student_id = ?");
        $stmt->execute([$studentId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Validate if user can be a supervisor
     */
    private function isValidSupervisor($userId) {
        $stmt = $this->conn->prepare("
            SELECT id FROM {$this->table}
            WHERE id = ? AND user_type IN ('lecturer', 'admin') AND status = 'active'
        ");
        $stmt->execute([$userId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Validate password strength
     */
    private function validatePassword($password) {
        if (strlen($password) < 8) {
            return "Password must be at least 8 characters long";
        }
        if (!preg_match('/[A-Z]/', $password)) {
            return "Password must contain at least one uppercase letter";
        }
        if (!preg_match('/[a-z]/', $password)) {
            return "Password must contain at least one lowercase letter";
        }
        if (!preg_match('/[0-9]/', $password)) {
            return "Password must contain at least one number";
        }
        return true;
    }

    /**
     * Link SIS identities only by external_user_id and treat username/email collisions as conflicts.
     */
    private function findUserForSisIdentity($externalUserId, $username, $email) {
        // Never auto-link by username or email; only a prior external_user_id match is trusted.
        $linkedUser = !empty($externalUserId) ? $this->findUserByField('external_user_id', $externalUserId) : null;
        $linkedUserId = $linkedUser['id'] ?? null;

        // Username/email matches on a different account are treated as conflicts, not merge candidates.
        foreach ([
            'username' => $username,
            'email' => $email
        ] as $field => $value) {
            if (empty($value)) {
                continue;
            }

            $conflictingUser = $this->findUserByField($field, $value);
            if ($conflictingUser && (int)$conflictingUser['id'] !== (int)$linkedUserId) {
                return [
                    'success' => false,
                    'message' => $this->buildSisIdentityConflictMessage($field)
                ];
            }
        }

        return [
            'success' => true,
            'user' => $linkedUser
        ];
    }

    /**
     * Find a user by a whitelisted field.
     */
    private function findUserByField($field, $value) {
        $allowedFields = ['external_user_id', 'username', 'email'];
        if (!in_array($field, $allowedFields, true)) {
            throw new InvalidArgumentException("Unsupported lookup field: {$field}");
        }

        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE {$field} = ? LIMIT 1");
        $stmt->execute([$value]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Return a clean, user-facing conflict message for local account collisions.
     */
    private function buildSisIdentityConflictMessage($field) {
        $fieldLabel = $field === 'email' ? 'email address' : 'username';

        return "Your SIS account conflicts with an existing RMS account using the same {$fieldLabel}. Please contact the administrator to resolve the account conflict.";
    }

    /**
     * Map SIS account classifications to safe local RMS roles.
     */
    private function resolveSisRoleMapping(array $sisUser) {
        $externalRoleName = strtolower(trim((string)($sisUser['role_name'] ?? '')));
        $normalizedRole = preg_replace('/[^a-z0-9]+/', ' ', $externalRoleName);
        $normalizedRole = trim(preg_replace('/\s+/', ' ', $normalizedRole));

        $accountType = strtolower(trim((string)($sisUser['account_type'] ?? '')));

        // Administrators must always follow the local RMS administrator path.
        if ($normalizedRole === 'administrator') {
            return [
                'success' => true,
                'user_type' => 'admin',
                'roles' => ['admin']
            ];
        }

        // Authoritative classification supplied by SIS.
        if ($accountType === 'staff') {
            return [
                'success' => true,
                'user_type' => 'lecturer',
                'roles' => ['lecturer']
            ];
        }

        if ($accountType === 'student') {
            return [
                'success' => true,
                'user_type' => 'student',
                'roles' => ['student']
            ];
        }

        /*
        * Compatibility fallback while older SIS responses without account_type
        * may still be received. Remove this block after the new SIS response has
        * been verified in production.
        */
        if (in_array($normalizedRole, [
            'academic staff',
            'department head',
            'dean of school'
        ], true)) {
            return [
                'success' => true,
                'user_type' => 'lecturer',
                'roles' => ['lecturer']
            ];
        }

        if (in_array($normalizedRole, [
            'student',
            'basic student'
        ], true)) {
            return [
                'success' => true,
                'user_type' => 'student',
                'roles' => ['student']
            ];
        }

        return [
            'success' => false,
            'message' => 'Your SIS account is not currently allowed to sign in to RMS.'
        ];
    }

    /**
     * Keep local school_id mapped to local school records only.
     */
    private function resolveLocalSchoolId($externalSchoolName) {
        $schoolName = $this->normalizeNullableString($externalSchoolName);
        if (empty($schoolName)) {
            return null;
        }

        foreach ([
            "SELECT id FROM schools WHERE UPPER(code) = UPPER(?)",
            "SELECT id FROM schools WHERE LOWER(name) = LOWER(?)"
        ] as $sql) {
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([$schoolName]);
            $matches = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (count($matches) === 1) {
                return (int)$matches[0];
            }
        }

        return null;
    }

    /**
     * Replace local passwords for SIS users with an unusable random hash.
     */
    private function generateUnusablePasswordHash() {
        return password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Convert SIS status into the closest local RMS status.
     */
    private function mapSisStatusToLocalStatus($status) {
        $normalized = strtolower(trim((string)$status));

        if ($normalized === '' || str_contains($normalized, 'inactive')) {
            return 'inactive';
        }

        if (
            str_contains($normalized, 'suspend') ||
            str_contains($normalized, 'block') ||
            str_contains($normalized, 'disable') ||
            str_contains($normalized, 'lock')
        ) {
            return 'suspended';
        }

        return 'active';
    }

    /**
     * Determine whether the SIS user status is allowed to sign in.
     */
    private function isSisStatusAllowed($status) {
        return $this->mapSisStatusToLocalStatus($status) === 'active';
    }

    /**
     * Build a user-facing denial message for blocked SIS statuses.
     */
    private function buildSisStatusDeniedMessage($status) {
        $statusLabel = trim((string)$status);

        if ($statusLabel === '') {
            return 'Your SIS account is not currently allowed to sign in to RMS.';
        }

        return "Your SIS account status ({$statusLabel}) is not allowed to sign in to RMS.";
    }

    /**
     * Sync the mapped local roles for an SIS-authenticated user.
     */
    private function syncUserRoles($userId, array $roleNames) {
        $roleNames = array_values(array_unique(array_filter(array_map('trim', $roleNames))));

        if (empty($roleNames)) {
            return [
                'success' => false,
                'message' => 'No local RMS role mapping is available for this SIS account.'
            ];
        }

        $placeholders = implode(',', array_fill(0, count($roleNames), '?'));
        $stmt = $this->conn->prepare("
            SELECT id, name
            FROM roles
            WHERE name IN ({$placeholders})
        ");
        $stmt->execute($roleNames);
        $roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $roleIdsByName = [];
        foreach ($roles as $role) {
            $roleIdsByName[$role['name']] = (int)$role['id'];
        }

        foreach ($roleNames as $roleName) {
            if (!isset($roleIdsByName[$roleName])) {
                return [
                    'success' => false,
                    'message' => "The required local RMS role ({$roleName}) does not exist."
                ];
            }
        }

        // Only the SIS-managed roles are reconciled here. Roles granted locally by an
        // admin (admin, author, reviewer, editor, ...) are never removed by a sync.
        $sisManagedRoles = ['student', 'lecturer'];
        $staleRoles = array_values(array_diff($sisManagedRoles, $roleNames));

        if (!empty($staleRoles)) {
            $stalePlaceholders = implode(',', array_fill(0, count($staleRoles), '?'));
            $deleteStmt = $this->conn->prepare("
                DELETE ur FROM user_roles ur
                JOIN roles r ON r.id = ur.role_id
                WHERE ur.user_id = ? AND r.name IN ({$stalePlaceholders})
            ");
            $deleteStmt->execute(array_merge([$userId], $staleRoles));
        }

        $currentRoles = $this->getUserRoles($userId);

        $insertStmt = $this->conn->prepare("
            INSERT INTO user_roles (user_id, role_id)
            VALUES (?, ?)
        ");

        foreach ($roleNames as $roleName) {
            if (!in_array($roleName, $currentRoles, true)) {
                $insertStmt->execute([$userId, $roleIdsByName[$roleName]]);
            }
        }

        return ['success' => true];
    }

    /**
     * Normalize optional string fields from SIS.
     */
    private function normalizeNullableString($value) {
        if ($value === null) {
            return null;
        }

        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }

    /**
     * Normalize optional external IDs without forcing them into local FK columns.
     */
    private function normalizeExternalId($value) {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return null;
        }

        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }

    /**
     * Get user roles
     */
    private function getUserRoles($userId) {
        try {
            $stmt = $this->conn->prepare("
                SELECT r.name
                FROM user_roles ur
                JOIN roles r ON ur.role_id = r.id
                WHERE ur.user_id = ?
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Assign default role based on user type
     */
    private function assignDefaultRole($userId, $userType) {
        try {
            // Map user type to role
            $roleMap = [
                'admin' => 'admin',
                'lecturer' => 'lecturer',
                'student' => 'student'
            ];

            $roleName = $roleMap[$userType] ?? 'lecturer';

            // Get role ID
            $stmt = $this->conn->prepare("SELECT id FROM roles WHERE name = ?");
            $stmt->execute([$roleName]);
            $role = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($role) {
                $stmt = $this->conn->prepare("
                    INSERT INTO user_roles (user_id, role_id)
                    VALUES (?, ?)
                ");
                $stmt->execute([$userId, $role['id']]);
            }
        } catch (PDOException $e) {
            error_log("Failed to assign default role: " . $e->getMessage());
        }
    }

    /**
     * Update last login timestamp
     */
    private function updateLastLogin($userId) {
        try {
            $stmt = $this->conn->prepare("
                UPDATE {$this->table}
                SET last_login = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$userId]);
        } catch (PDOException $e) {
            error_log("Failed to update last login: " . $e->getMessage());
        }
    }
}
?>
