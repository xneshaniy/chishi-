<?php
/** Authentication + RBAC */
final class Auth {
    private static array $permCache = [];

    /* ============ Three login roles only: Owner/Admin, Manager, Accountant ============ */

    /** Role codes allowed to sign in to this ERP. Everyone else (employees, labour, salesmen, storekeepers) manages records only and cannot authenticate. */
    public static function eligibleLoginRoles(): array { return ['owner', 'admin', 'manager', 'accountant']; }

    /** Does the CURRENT session belong to an eligible role? */
    public static function loginEligible(): bool {
        return (bool)array_intersect(self::eligibleLoginRoles(), self::roleCodes());
    }

    public static function attempt(string $username, string $password): array {
        self::ensureLoginAttemptsTable();
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $maxAttempts = max(1, (int)cfg('security.login_max_attempts', 5));
        $lockMinutes = max(1, (int)cfg('security.login_lockout_minutes', 15));
        $since = date('Y-m-d H:i:s', time() - ($lockMinutes * 60));

        // Brute-force lockout: cap failures per account and a wider cap per IP (shared office/NAT).
        try {
            $userFails = (int)db_val(
                'SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND username = ? AND attempted_at >= ?',
                [$username, $since]
            );
            $ipFails = (int)db_val(
                'SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND ip = ? AND attempted_at >= ?',
                [$ip, $since]
            );
            if ($userFails >= $maxAttempts || $ipFails >= ($maxAttempts * 4)) {
                self::history(null, $username, 'locked');
                return [false, 'Too many failed login attempts. Please try again after ' . $lockMinutes . ' minutes.'];
            }
        } catch (Throwable $e) {
            error_log('login lockout check: ' . $e->getMessage());
        }

        $user = db_one('SELECT u.* FROM users u WHERE u.username = ? LIMIT 1', [$username]);
        $ok = $user && $user['is_active'] && password_verify($password, $user['password_hash']);
        // Three-role policy: even a valid password is not enough — the account must hold an authorized role.
        $eligible = false;
        if ($ok) {
            $userRoles = array_values(array_unique(array_column(
                db_all('SELECT r.code FROM roles r JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ?', [$user['id']]),
                'code'
            )));
            $eligible = (bool)array_intersect(self::eligibleLoginRoles(), $userRoles);
        }
        try {
            db_exec('INSERT INTO login_attempts (ip, username, success, attempted_at) VALUES (?,?,?,?)',
                [$ip, $username, ($ok && $eligible) ? 1 : 0, now_local()]);
        } catch (Throwable $e) { error_log('login_attempts: ' . $e->getMessage()); }
        if (!$ok) {
            self::history($user['id'] ?? null, $username, 'failed');
            return [false, 'Invalid username or password.'];
        }
        if (!$eligible) {
            self::history((int)$user['id'], $username, 'blocked_role');
            audit('login_blocked', 'users', $user['id'], 'Login rejected — role not authorized (only Owner/Admin, Manager and Accountant may sign in)');
            return [false, 'This account is not allowed to sign in. This ERP is for the Owner/Admin, Manager and Accountant only.'];
        }

        // Successful login resets the failed-attempt window. Also purge legacy plaintext passwords.
        try {
            db_exec('DELETE FROM login_attempts WHERE success = 0 AND (username = ? OR ip = ?)', [$username, $ip]);
            db_exec('UPDATE users SET temp_password = NULL WHERE temp_password IS NOT NULL');
        } catch (Throwable $e) {
            error_log('login cleanup: ' . $e->getMessage());
        }

        // Never let the installer default password stay in use on a live system.
        try {
            if (password_verify('naveed@1234', $user['password_hash'])) {
                db_exec('UPDATE users SET force_password_change = 1 WHERE id = ?', [(int)$user['id']]);
            }
        } catch (Throwable $e) {
            error_log('default password check: ' . $e->getMessage());
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $pref = db_val('SELECT preferred_language FROM users WHERE id = ?', [(int)$user['id']]) ?: 'en';
        $_SESSION['lang'] = in_array($pref, ['en', 'ur', 'roman'], true) ? $pref : 'en';
        $_SESSION['role_ids'] = array_map('intval', array_column(db_all('SELECT role_id FROM user_roles WHERE user_id = ?', [$user['id']]), 'role_id'));
        db_exec('UPDATE users SET last_login = ? WHERE id = ?', [now_local(), $user['id']]);
        self::history((int)$user['id'], $username, 'success');
        audit('login', 'users', $user['id'], 'Successful login');
        return [true, null];
    }

    /** Older installations may not have the lockout table — create it on demand. */
    private static function ensureLoginAttemptsTable(): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            db_val('SELECT COUNT(*) FROM login_attempts');
            return;
        } catch (Throwable $e) {
            // Table missing — create it below.
        }
        try {
            if (Database::driver() === 'sqlite') {
                db_exec('CREATE TABLE IF NOT EXISTS login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, ip VARCHAR(45) NOT NULL, username VARCHAR(60) NOT NULL, success INTEGER NOT NULL DEFAULT 0, attempted_at DATETIME NOT NULL)');
                db_exec('CREATE INDEX IF NOT EXISTS idx_login_attempts_idx_la ON login_attempts (ip, username, attempted_at)');
            } else {
                db_exec('CREATE TABLE IF NOT EXISTS login_attempts (id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, username VARCHAR(60) NOT NULL, success TINYINT(1) NOT NULL DEFAULT 0, attempted_at DATETIME NOT NULL, INDEX idx_la (ip, username, attempted_at)) ENGINE=InnoDB');
            }
        } catch (Throwable $e) {
            error_log('login_attempts table: ' . $e->getMessage());
        }
    }

    private static function history(?int $userId, string $username, string $status): void {
        try {
            db_exec('INSERT INTO login_history (user_id, username, ip, user_agent, status, created_at) VALUES (?,?,?,?,?,?)',
                [$userId, $username, $_SERVER['REMOTE_ADDR'] ?? null, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255), $status, now_local()]);
        } catch (Throwable $e) { error_log('login_history: ' . $e->getMessage()); }
    }

    public static function check(): bool { return !empty($_SESSION['user_id']); }

    public static function user(): ?array {
        if (!self::check()) return null;
        return db_one('SELECT id, username, full_name, email, phone FROM users WHERE id = ?', [$_SESSION['user_id']]);
    }

    public static function logout(): void {
        audit('logout', 'users', $_SESSION['user_id'] ?? null, 'Logout');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
    }

    /* ============ Separate login areas ============ */

    /** Role codes for the current user, cached per USER (never shared across users in a persistent process). */
    public static function roleCodes(): array {
        static $codes = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if (!$uid) return [];
        if (isset($codes[$uid])) return $codes[$uid];
        return $codes[$uid] = array_values(array_unique(array_column(
            db_all('SELECT r.code FROM roles r JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ?', [$uid]),
            'code'
        )));
    }

    /** Is this user allowed to enter the given area? (owner/admin → admin; owner/admin/manager/accountant → management) */
    public static function areaAllowed(string $area): bool {
        if (!self::check()) return false;
        $roles = self::roleCodes();
        if ($area === 'admin')      return in_array('owner', $roles, true) || in_array('admin', $roles, true);
        if ($area === 'management') return (bool)array_intersect(['owner', 'admin', 'manager', 'accountant'], $roles);
        return true;
    }

    /** Gate for the /admin and /management areas. Unauthenticated or wrong-role users see the area login with an error. */
    public static function requireArea(string $area, string $errorRoute): void {
        if (self::areaAllowed($area)) return;
        $_SESSION['flash'][] = ['type' => 'error', 'msg' => $area === 'admin' ? 'Only the Owner and Admin can sign in to the Admin area.' : 'Only Managers, Accountants and Admin can sign in to the Management area.'];
        header('Location: ' . url($errorRoute));
        exit;
    }

    public static function clearPermCache(): void { self::$permCache = []; }

    public static function permission_codes(): array {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid && isset(self::$permCache[$uid])) return self::$permCache[$uid];

        // Check if user has specific custom permissions assigned in user_permissions
        if (user_has_custom_permissions($uid)) {
            $codes = user_custom_permission_codes($uid);
        } else {
            $rows = db_all('SELECT DISTINCT p.code FROM permissions p
                JOIN role_permissions rp ON rp.permission_id = p.id
                JOIN user_roles ur ON ur.role_id = rp.role_id
                WHERE ur.user_id = ?', [$uid]);
            $codes = array_column($rows, 'code');
        }
        return self::$permCache[$uid] = $codes;
    }

    public static function can(string $perm): bool {
        // Owner role (code owner) has all permissions
        $isOwner = db_val('SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.code = ?',
            [$_SESSION['user_id'] ?? 0, 'owner']) > 0;
        return $isOwner || in_array($perm, self::permission_codes(), true);
    }

    public static function require_login(): void {
        if (!self::check()) redirect('auth/login');
        // Three-role policy: any live session of a now-ineligible account is terminated immediately.
        if (!self::loginEligible()) {
            self::logout();
            redirect('auth/login', ['blocked' => 1]);
        }
        // Deactivated accounts must never hold a live session — terminate immediately.
        $live = db_val('SELECT is_active FROM users WHERE id = ?', [(int)$_SESSION['user_id']]);
        if ($live === null || (int)$live !== 1) {
            self::logout();
            redirect('auth/login', ['blocked' => 1]);
        }
        // Session inactivity timeout
        $life = (int)cfg('session.lifetime', 120) * 60;
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $life) {
            self::logout();
            redirect('auth/login', ['timeout' => 1]);
        }
        $_SESSION['last_activity'] = time();

        // Force a password change when flagged (installer default, admin reset, new account).
        try {
            $mustChange = (int)db_val('SELECT force_password_change FROM users WHERE id = ?', [(int)$_SESSION['user_id']]);
        } catch (Throwable $e) {
            $mustChange = 0;
        }
        if ($mustChange) {
            $currentRoute = (string)($_GET['r'] ?? '');
            if (!in_array($currentRoute, ['settings/password', 'auth/logout'], true)) {
                if (($_SERVER['HTTP_X_OFFLINE_SYNC'] ?? '') === '1' || str_starts_with($currentRoute, 'api/')) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['status' => 'password_change_required', 'error' => 'Please change your password before syncing.']);
                    exit;
                }
                redirect('settings/password');
            }
        }
    }

    public static function require_perm(string $perm): void {
        self::require_login();
        if (!self::can($perm)) {
            http_response_code(403);
            view('error/403', ['perm' => $perm]);
            exit;
        }
    }

    public static function require_any_perm(array $perms): void {
        self::require_login();
        foreach ($perms as $p) { if (self::can($p)) return; }
        http_response_code(403);
        view('error/403', ['perm' => implode('|', $perms)]);
        exit;
    }
}
