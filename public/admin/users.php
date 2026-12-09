<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    verify_csrf();
    $targetUserId = ctype_digit((string) ($_POST['user_id'] ?? '')) ? (int) $_POST['user_id'] : 0;
    $newStatus = (string) ($_POST['new_status'] ?? '');

    if ($targetUserId <= 0 || !in_array($newStatus, ['Active', 'Suspended'], true)) {
        set_flash('error', 'Invalid account status request.');
        redirect('/admin/users.php');
    }

    // Only manage client and freelancer accounts from this workflow.
    $stmt = $pdo->prepare(
        "UPDATE users
         SET account_status = ?
         WHERE id = ? AND role IN ('client', 'freelancer')"
    );
    $stmt->execute([$newStatus, $targetUserId]);

    if ($stmt->rowCount() === 1) {
        set_flash('success', 'User #' . $targetUserId . ' status changed to ' . $newStatus . '.');
    } else {
        set_flash('error', 'Target client/freelancer account not found or already in that status.');
    }
    redirect('/admin/users.php');
}

$roleFilter = (string) ($_GET['role'] ?? '');
$statusFilter = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['q'] ?? ''));

$where = ["u.role IN ('client', 'freelancer')"];
$params = [];

if (in_array($roleFilter, ['client', 'freelancer'], true)) {
    $where[] = 'u.role = ?';
    $params[] = $roleFilter;
}
if (in_array($statusFilter, ['Active', 'Suspended'], true)) {
    $where[] = 'u.account_status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$stmt = $pdo->prepare(
    'SELECT u.id, u.email, u.full_name, u.role, u.account_status, u.created_at,
            cp.client_type, cp.organization_name,
            fp.headline, fp.years_experience
     FROM users u
     LEFT JOIN client_profiles cp ON cp.user_id = u.id
     LEFT JOIN freelancer_profiles fp ON fp.user_id = u.id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY u.created_at DESC'
);
$stmt->execute($params);
$accounts = $stmt->fetchAll();

$pageTitle = 'Manage User Accounts';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>User Account Management</h1>
        <p class="page-subtitle">Activate or suspend Client and Freelancer accounts. Suspended accounts are blocked immediately even on active sessions.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/admin/dashboard.php')) ?>">Admin Home</a>
</div>

<section class="card">
    <form method="get" action="<?= e(url('/admin/users.php')) ?>" class="filter-bar">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="q">Search Name / Email</label>
            <input id="q" name="q" type="text" value="<?= e($search) ?>" placeholder="Search user...">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="role">Role</label>
            <select id="role" name="role">
                <option value="">Clients &amp; Freelancers</option>
                <option value="client" <?= $roleFilter === 'client' ? 'selected' : '' ?>>Clients</option>
                <option value="freelancer" <?= $roleFilter === 'freelancer' ? 'selected' : '' ?>>Freelancers</option>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All Statuses</option>
                <option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Suspended" <?= $statusFilter === 'Suspended' ? 'selected' : '' ?>>Suspended</option>
            </select>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn btn-secondary" href="<?= e(url('/admin/users.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<section class="card">
    <?php if (empty($accounts)): ?>
        <div class="empty-state">No client or freelancer accounts matched your filter.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Name &amp; Email</th>
                    <th>Role</th>
                    <th>Profile Summary</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($accounts as $acc): ?>
                    <tr>
                        <td>#<?= (int) $acc['id'] ?></td>
                        <td>
                            <strong><?= e($acc['full_name']) ?></strong>
                            <div class="text-muted" style="font-size: 0.84rem;"><?= e($acc['email']) ?></div>
                        </td>
                        <td><span class="badge badge-info"><?= e(role_label($acc['role'])) ?></span></td>
                        <td>
                            <?php if ($acc['role'] === 'client'): ?>
                                <?= e($acc['client_type'] ?? 'Individual') ?>
                                <?= !empty($acc['organization_name']) ? ' — ' . e($acc['organization_name']) : '' ?>
                            <?php else: ?>
                                <?= e($acc['headline'] ?: 'AI Specialist') ?>
                                (<?= (int) ($acc['years_experience'] ?? 0) ?> yrs)
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= e(status_badge_class($acc['account_status'])) ?>"><?= e($acc['account_status']) ?></span></td>
                        <td><?= e(format_date($acc['created_at'])) ?></td>
                        <td>
                            <form method="post" action="<?= e(url('/admin/users.php')) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="user_id" value="<?= (int) $acc['id'] ?>">
                                <?php if ($acc['account_status'] === 'Active'): ?>
                                    <input type="hidden" name="new_status" value="Suspended">
                                    <button type="submit" class="btn btn-danger btn-sm">Suspend</button>
                                <?php else: ?>
                                    <input type="hidden" name="new_status" value="Active">
                                    <button type="submit" class="btn btn-success btn-sm">Activate</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
