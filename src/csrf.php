<?php
/**
 * CSRF Protection Helpers
 */

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submitted) || !is_string($expected) || $expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(403);
        set_flash('error', 'Security token validation failed. Please refresh the form and try again.');
        $referer = $_SERVER['HTTP_REFERER'] ?? url('/index.php');
        header('Location: ' . $referer);
        exit;
    }
}
