<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('admin');
$adminId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_settings') {
    verify_csrf();
    $platformName = trim((string) ($_POST['platform_name'] ?? ''));
    $commissionRaw = trim((string) ($_POST['commission_rate_percent'] ?? ''));

    $errors = [];
    if ($platformName === '' || mb_strlen($platformName) < 3) {
        $errors[] = 'Platform name must be at least 3 characters.';
    }
    if (!is_numeric($commissionRaw) || (float) $commissionRaw < 0 || (float) $commissionRaw > 100) {
        $errors[] = 'Commission rate must be between 0.00 and 100.00.';
    }

    if (empty($errors)) {
        $rateStr = number_format((float) $commissionRaw, 2, '.', '');
        $stmt = $pdo->prepare(
            'INSERT INTO platform_settings (setting_key, setting_value, updated_by_admin_id)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by_admin_id = VALUES(updated_by_admin_id)'
        );
        $stmt->execute(['platform_name', $platformName, $adminId]);
        $stmt->execute(['commission_rate_percent', $rateStr, $adminId]);
        set_flash('success', 'Platform settings updated. Historical payment commission rates remain preserved.');
    } else {
        set_flash('error', implode(' ', $errors));
    }
    redirect('/admin/dashboard.php');
}

$settings = get_platform_settings($pdo);
$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users WHERE role IN ('client', 'freelancer')) AS marketplace_users,
        (SELECT COUNT(*) FROM users WHERE role IN ('client', 'freelancer') AND account_status = 'Suspended') AS suspended_users,
        (SELECT COUNT(*) FROM projects) AS total_projects,
        (SELECT COUNT(*) FROM payments WHERE status = 'Pending') AS pending_payments,
        (SELECT COUNT(*) FROM disputes WHERE status IN ('Open', 'Under Review')) AS active_disputes"
)->fetch();

$dbCheck = verify_mysql_environment($pdo);

$pageTitle = 'Admin Dashboard';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Administration Dashboard</h1>
        <p class="page-subtitle">Manage user accounts, AI taxonomy, payment oversight, disputes, and platform settings.</p>
    </div>
    <div class="btn-group">
        <a class="btn btn-primary" href="<?= e(url('/admin/users.php')) ?>">Manage Users</a>
        <a class="btn btn-secondary" href="<?= e(url('/admin/catalog.php')) ?>">AI Catalog</a>
        <a class="btn btn-secondary" href="<?= e(url('/admin/disputes.php')) ?>">Disputes</a>
    </div>
</div>

<section class="grid grid-4" style="margin-bottom: 1.25rem;">
    <div class="stat-card">
        <div class="stat-label">Clients &amp; Freelancers</div>
        <div class="stat-value"><?= (int) $stats['marketplace_users'] ?></div>
        <div class="stat-note"><?= (int) $stats['suspended_users'] ?> suspended</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Projects</div>
        <div class="stat-value"><?= (int) $stats['total_projects'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Pending Payments</div>
        <div class="stat-value"><?= (int) $stats['pending_payments'] ?></div>
        <div class="stat-note"><a href="<?= e(url('/admin/monitor.php')) ?>">Review payments</a></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active Disputes</div>
        <div class="stat-value"><?= (int) $stats['active_disputes'] ?></div>
        <div class="stat-note"><a href="<?= e(url('/admin/disputes.php')) ?>">Resolve disputes</a></div>
    </div>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>Platform Settings</h2>
        <form method="post" action="<?= e(url('/admin/dashboard.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_settings">

            <div class="form-group">
                <label for="platform_name">Platform Name *</label>
                <input id="platform_name" name="platform_name" type="text" value="<?= e($settings['platform_name'] ?? 'AI Nexus Market') ?>" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="commission_rate_percent">Platform Commission Rate (%) *</label>
                    <input id="commission_rate_percent" name="commission_rate_percent" type="number" step="0.01" min="0" max="100" value="<?= e($settings['commission_rate_percent'] ?? '10.00') ?>" required>
                    <div class="help-text">Applied to newly created payments; existing payment records keep their stored rate.</div>
                </div>
                <div class="form-group">
                    <label>Documented Currency</label>
                    <input type="text" value="<?= e($settings['currency_code'] ?? 'LKR') ?>" disabled>
                    <div class="help-text">Single currency enforced across all DECIMAL columns.</div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Save Settings</button>
        </form>
    </section>

    <section class="card">
        <h2>Database Environment Check</h2>
        <dl class="meta-list">
            <div>
                <dt>Server Version</dt>
                <dd><?= e($dbCheck['version']) ?></dd>
            </div>
            <div>
                <dt>Distribution</dt>
                <dd><?= e($dbCheck['comment']) ?></dd>
            </div>
            <div>
                <dt>MySQL 8.0.16+ Check</dt>
                <dd>
                    <?php if ($dbCheck['meets_mysql_8016']): ?>
                        <span class="badge badge-success">Verified MySQL 8.0.16+</span>
                    <?php elseif ($dbCheck['is_mariadb']): ?>
                        <span class="badge badge-danger">MariaDB Detected (MySQL 8.0.16+ required)</span>
                    <?php else: ?>
                        <span class="badge badge-warning">Older MySQL Version</span>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>

        <h3 style="margin-top: 1.25rem;">Quick Admin Links</h3>
        <div class="btn-group">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/users.php')) ?>">Activate / Suspend Accounts</a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php')) ?>">Skills, Services &amp; Categories</a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/monitor.php')) ?>">Monitor Projects &amp; Payments</a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/disputes.php')) ?>">Handle Disputes</a>
        </div>
    </section>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
