<?php
declare(strict_types=1);

/**
 * Authentication + role-based authorization.
 * Roles: admin (everything), manager (inventory + master data + reports), staff (stock operations).
 */
final class Auth
{
    private const PERMISSIONS = [
        'admin'   => ['*'],
        'manager' => ['products.manage', 'master.manage', 'stock.operate', 'reports.view', 'ai.use'],
        'staff'   => ['stock.operate', 'ai.use'],
    ];

    private static ?array $user = null;

    public static function attempt(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $window = (int) config('security.login_window_minutes', 15);
        $max = (int) config('security.login_max_attempts', 5);

        $recent = (int) Database::value(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip_address = ? AND attempted_at > (NOW() - INTERVAL ? MINUTE)',
            [$email, $ip, $window]
        );
        if ($recent >= $max) {
            return ['ok' => false, 'error' => "Too many failed attempts. Please wait {$window} minutes and try again."];
        }

        $user = Database::one('SELECT * FROM users WHERE email = ?', [$email]);
        // password_verify runs even for unknown emails to keep timing similar
        $hash = $user['password_hash'] ?? '$2y$12$AStiEj7IVK70anmRqSnEc.yZb4ccABDMx1qWaX9iHV11I73oOd1yy';
        $valid = password_verify($password, $hash);

        if (!$user || !$valid) {
            Database::run('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)', [$email, $ip]);
            return ['ok' => false, 'error' => 'Invalid email or password.'];
        }
        if (!(int) $user['is_active']) {
            return ['ok' => false, 'error' => 'This account is disabled. Contact an administrator.'];
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        Database::run('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?', [$email, $ip]);
        Database::run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);

        Session::regenerate();               // session fixation protection
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['_ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        unset($_SESSION['_csrf']);
        return ['ok' => true];
    }

    public static function logout(): void
    {
        Session::destroy();
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        if (($_SESSION['_ua'] ?? '') !== hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')) {
            return null; // session hijacking safeguard
        }
        $u = Database::one('SELECT id, full_name, email, role, phone, job_title, theme, is_active, last_login_at, created_at FROM users WHERE id = ?', [$id]);
        if (!$u || !(int) $u['is_active']) {
            unset($_SESSION['user_id']);
            return null;
        }
        return self::$user = $u;
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    public static function refresh(): void
    {
        self::$user = null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function can(string $permission, ?array $user = null): bool
    {
        $user ??= self::user();
        if (!$user) {
            return false;
        }
        $perms = self::PERMISSIONS[$user['role']] ?? [];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public static function requireLogin(): array
    {
        $u = self::user();
        if (!$u) {
            if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
                json_response(['ok' => false, 'error' => 'Your session has expired. Please sign in again.'], 401);
            }
            $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? null;
            redirect('login.php');
        }
        return $u;
    }

    /** Require a permission; renders 403 when missing. */
    public static function authorize(string $permission): array
    {
        $u = self::requireLogin();
        if (!self::can($permission, $u)) {
            if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
                json_response(['ok' => false, 'error' => 'You do not have permission for this action.'], 403);
            }
            http_response_code(403);
            $pageTitle = 'Access denied';
            require APP_ROOT . '/app/views/layout/header.php';
            echo '<div class="empty-state card"><div class="empty-icon">' . icon('shield', 36) . '</div><h2>You don\'t have permission for this page</h2>'
                . '<p>Your role (<strong>' . e(ucfirst($u['role'])) . '</strong>) does not allow this action.</p>'
                . '<a class="btn btn-primary" href="' . e(url('dashboard.php')) . '">Back to dashboard</a></div>';
            require APP_ROOT . '/app/views/layout/footer.php';
            exit;
        }
        return $u;
    }

    public static function roleLabel(string $role): string
    {
        return ['admin' => 'Administrator', 'manager' => 'Inventory Manager', 'staff' => 'Warehouse Staff'][$role] ?? ucfirst($role);
    }
}
