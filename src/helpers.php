<?php
/**
 * Shared Presentation, URL, Validation, and Flash Helpers
 */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $configured = app_config()['app']['base_url'] ?? '';
    if ($configured !== '') {
        $base = rtrim($configured, '/');
        return $base;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $pos = strpos($scriptName, '/public/');
    if ($pos !== false) {
        $base = substr($scriptName, 0, $pos + 7);
    } elseif (substr($scriptName, -7) === '/public') {
        $base = $scriptName;
    } else {
        $base = '';
    }

    return $base;
}

function url(string $path = '/'): string
{
    $normalized = '/' . ltrim($path, '/');
    return base_url() . $normalized;
}

function redirect(string $path): void
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
        exit;
    }

    $base = base_url();
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . url($path));
    }
    exit;
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flashes(): array
{
    start_secure_session();
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

function format_money(float|int|string|null $amount): string
{
    if ($amount === null || $amount === '') {
        $amount = 0.0;
    }
    $cfg = app_config()['app'];
    $symbol = $cfg['currency_symbol'] ?? 'Rs. ';
    $code = $cfg['currency_code'] ?? 'LKR';
    return $symbol . number_format((float) $amount, 2) . ' ' . $code;
}

function format_date(?string $dateStr): string
{
    if (!$dateStr) {
        return '—';
    }
    $ts = strtotime($dateStr);
    return $ts ? date('Y-m-d', $ts) : e($dateStr);
}

function format_datetime(?string $dtStr): string
{
    if (!$dtStr) {
        return '—';
    }
    $ts = strtotime($dtStr);
    return $ts ? date('Y-m-d H:i', $ts) : e($dtStr);
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Active', 'Open', 'Available', 'Paid', 'Accepted', 'Resolved' => 'badge-success',
        'In Progress', 'Under Review', 'Pending', 'Busy' => 'badge-warning',
        'Completed' => 'badge-info',
        'Draft', 'Withdrawn', 'Unavailable', 'Dismissed' => 'badge-neutral',
        'Suspended', 'Cancelled', 'Rejected', 'Failed' => 'badge-danger',
        default => 'badge-neutral',
    };
}

function role_label(string $role): string
{
    return match ($role) {
        'freelancer' => 'Freelancer',
        'client'     => 'Client / Organization',
        'admin'      => 'Administrator',
        'manager'    => 'Manager / Decision Maker',
        default      => ucfirst($role),
    };
}

function role_dashboard_path(string $role): string
{
    return match ($role) {
        'freelancer' => '/freelancer/dashboard.php',
        'client'     => '/client/dashboard.php',
        'admin'      => '/admin/dashboard.php',
        'manager'    => '/manager/dashboard.php',
        default      => '/index.php',
    };
}

function is_valid_http_url(?string $url): bool
{
    if ($url === null || trim($url) === '') {
        return true;
    }
    $validated = filter_var($url, FILTER_VALIDATE_URL);
    if ($validated === false) {
        return false;
    }
    $scheme = strtolower((string) parse_url($validated, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

function is_valid_date_ymd(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/**
 * Extract safe business error messages from SQLSTATE '45000' SIGNAL errors
 * while hiding internal database details.
 */
function friendly_pdo_error(PDOException $e, string $fallback = 'The database rejected this operation.'): string
{
    error_log('PDOException [' . $e->getCode() . ']: ' . $e->getMessage());
    $sqlState = $e->errorInfo[0] ?? $e->getCode();
    $driverMessage = $e->errorInfo[2] ?? '';

    if ($sqlState === '45000' && $driverMessage !== '') {
        return $driverMessage;
    }

    if ($sqlState === '23000') {
        if (stripos($driverMessage, 'uq_proposals_project_freelancer') !== false) {
            return 'You have already submitted a proposal for this project.';
        }
        if (stripos($driverMessage, 'uq_reviews_assignment_reviewer') !== false) {
            return 'You have already submitted a review for this assignment.';
        }
        if (stripos($driverMessage, 'uq_payments_reference') !== false) {
            return 'A payment with this reference number already exists.';
        }
        if (stripos($driverMessage, 'uq_users_email') !== false) {
            return 'An account with this email address already exists.';
        }
        return 'This record conflicts with an existing unique entry or historical reference.';
    }

    return $fallback;
}
