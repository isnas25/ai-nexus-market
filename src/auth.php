<?php
/**
 * Authentication, Session Refresh, and Server-Side Authorization Guards
 */

function current_user(): ?array
{
    start_secure_session();
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        return null;
    }

    static $cachedUserId = null;
    static $cachedUser = null;

    if ($cachedUserId === (int) $userId && $cachedUser !== null) {
        return $cachedUser;
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare(
        'SELECT id, email, full_name, role, account_status, created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $userId]);
    $user = $stmt->fetch();

    if (!$user) {
        logout_user();
        return null;
    }

    // Account suspension must immediately block protected actions, even for existing sessions.
    if ($user['account_status'] !== 'Active') {
        logout_user();
        set_flash('error', 'Your account has been suspended. Protected actions are blocked.');
        return null;
    }

    $cachedUserId = (int) $user['id'];
    $cachedUser = $user;
    return $user;
}

function login_user(array $user): void
{
    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_role'] = $user['role'];
    // Rotate CSRF token on authentication boundary.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function logout_user(): void
{
    start_secure_session();
    unset($_SESSION['user_id'], $_SESSION['user_role']);
    session_regenerate_id(true);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $existingFlashes = $_SESSION['flashes'] ?? [];
        if (empty($existingFlashes)) {
            set_flash('error', 'Please sign in to access that page.');
        }
        redirect('/login.php');
    }
    return $user;
}

/**
 * Enforce role-based access control on the server.
 *
 * @param string|array $allowedRoles
 */
function require_role(string|array $allowedRoles): array
{
    $user = require_login();
    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        set_flash('error', 'Access denied: your account role cannot perform this action.');
        redirect(role_dashboard_path($user['role']));
    }

    return $user;
}
