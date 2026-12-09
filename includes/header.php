<?php
$pdo = get_pdo();
$user = current_user();
$platformName = get_platform_name($pdo);
$flashes = get_flashes();
$pageTitle = $pageTitle ?? $platformName;
$currentPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

$isActive = static function (string $needle) use ($currentPath): string {
    return str_ends_with($currentPath, $needle) ? 'active' : '';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($platformName) ?></title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>

<header class="site-header">
    <div class="container header-inner">
        <div class="brand-wrap">
            <a class="brand" href="<?= e(url('/index.php')) ?>">
                <span class="brand-mark" aria-hidden="true">AI</span>
                <span><?= e($platformName) ?></span>
            </a>
            <?php if ($user): ?>
                <span class="role-pill"><?= e(role_label($user['role'])) ?></span>
            <?php endif; ?>
        </div>

        <nav class="main-nav" aria-label="Primary navigation">
            <a class="<?= $isActive('/projects.php') ?>" href="<?= e(url('/projects.php')) ?>">Browse Projects</a>
            <a class="<?= $isActive('/services.php') ?>" href="<?= e(url('/services.php')) ?>">AI Services</a>

            <?php if (!$user): ?>
                <a class="<?= $isActive('/login.php') ?>" href="<?= e(url('/login.php')) ?>">Login</a>
                <a class="nav-cta <?= $isActive('/register.php') ?>" href="<?= e(url('/register.php')) ?>">Register</a>
            <?php elseif ($user['role'] === 'freelancer'): ?>
                <a class="<?= $isActive('/freelancer/dashboard.php') ?>" href="<?= e(url('/freelancer/dashboard.php')) ?>">Dashboard</a>
                <a class="<?= $isActive('/freelancer/profile.php') ?>" href="<?= e(url('/freelancer/profile.php')) ?>">Profile &amp; Skills</a>
                <a class="<?= $isActive('/freelancer/proposals.php') ?>" href="<?= e(url('/freelancer/proposals.php')) ?>">Proposals</a>
                <a class="<?= $isActive('/freelancer/assignments.php') ?>" href="<?= e(url('/freelancer/assignments.php')) ?>">Assignments</a>
                <a class="<?= $isActive('/freelancer/payments.php') ?>" href="<?= e(url('/freelancer/payments.php')) ?>">Payments</a>
                <a class="<?= $isActive('/reviews.php') ?>" href="<?= e(url('/reviews.php')) ?>">Reviews</a>
                <a class="<?= $isActive('/disputes.php') ?>" href="<?= e(url('/disputes.php')) ?>">Disputes</a>
            <?php elseif ($user['role'] === 'client'): ?>
                <a class="<?= $isActive('/client/dashboard.php') ?>" href="<?= e(url('/client/dashboard.php')) ?>">Dashboard</a>
                <a class="<?= $isActive('/client/project_form.php') ?>" href="<?= e(url('/client/project_form.php')) ?>">Post Project</a>
                <a class="<?= $isActive('/client/proposals.php') ?>" href="<?= e(url('/client/proposals.php')) ?>">Proposals</a>
                <a class="<?= $isActive('/client/assignments.php') ?>" href="<?= e(url('/client/assignments.php')) ?>">Assignments</a>
                <a class="<?= $isActive('/client/payments.php') ?>" href="<?= e(url('/client/payments.php')) ?>">Payments</a>
                <a class="<?= $isActive('/reviews.php') ?>" href="<?= e(url('/reviews.php')) ?>">Reviews</a>
                <a class="<?= $isActive('/disputes.php') ?>" href="<?= e(url('/disputes.php')) ?>">Disputes</a>
            <?php elseif ($user['role'] === 'admin'): ?>
                <a class="<?= $isActive('/admin/dashboard.php') ?>" href="<?= e(url('/admin/dashboard.php')) ?>">Admin Home</a>
                <a class="<?= $isActive('/admin/users.php') ?>" href="<?= e(url('/admin/users.php')) ?>">Users</a>
                <a class="<?= $isActive('/admin/catalog.php') ?>" href="<?= e(url('/admin/catalog.php')) ?>">AI Catalog</a>
                <a class="<?= $isActive('/admin/monitor.php') ?>" href="<?= e(url('/admin/monitor.php')) ?>">Monitor &amp; Payments</a>
                <a class="<?= $isActive('/admin/disputes.php') ?>" href="<?= e(url('/admin/disputes.php')) ?>">Disputes</a>
            <?php elseif ($user['role'] === 'manager'): ?>
                <a class="<?= $isActive('/manager/dashboard.php') ?>" href="<?= e(url('/manager/dashboard.php')) ?>">Reports Dashboard</a>
            <?php endif; ?>

            <?php if ($user): ?>
                <a class="<?= $isActive('/account_settings.php') ?>" href="<?= e(url('/account_settings.php')) ?>">Account</a>
                <form class="inline-form" method="post" action="<?= e(url('/logout.php')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-link-logout">Logout (<?= e($user['full_name']) ?>)</button>
                </form>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main id="main-content" class="container page-content">
    <?php foreach ($flashes as $flash): ?>
        <?php
        $type = $flash['type'] ?? 'info';
        $alertClass = match ($type) {
            'success' => 'alert-success',
            'error'   => 'alert-error',
            'warning' => 'alert-warning',
            default   => 'alert-info',
        };
        ?>
        <div class="alert <?= e($alertClass) ?>" role="alert">
            <?= e($flash['message'] ?? '') ?>
        </div>
    <?php endforeach; ?>
