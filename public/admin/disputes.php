<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('admin');
$adminId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_dispute') {
    verify_csrf();
    $disputeId = ctype_digit((string) ($_POST['dispute_id'] ?? '')) ? (int) $_POST['dispute_id'] : 0;
    $status = (string) ($_POST['status'] ?? '');
    $resolutionNotes = trim((string) ($_POST['resolution_notes'] ?? ''));

    if ($disputeId <= 0 || !in_array($status, ['Open', 'Under Review', 'Resolved', 'Dismissed'], true)) {
        set_flash('error', 'Invalid dispute update.');
        redirect('/admin/disputes.php');
    }
    if (in_array($status, ['Resolved', 'Dismissed'], true) && $resolutionNotes === '') {
        set_flash('error', 'Please enter resolution notes when closing a dispute as Resolved or Dismissed.');
        redirect('/admin/disputes.php');
    }

    $resolvedAt = in_array($status, ['Resolved', 'Dismissed'], true) ? date('Y-m-d H:i:s') : null;
    $resolvedBy = in_array($status, ['Resolved', 'Dismissed'], true) ? $adminId : null;

    $stmt = $pdo->prepare(
        'UPDATE disputes
         SET status = ?, resolution_notes = ?, resolved_by_admin_id = ?, resolved_at = ?
         WHERE id = ?'
    );
    $stmt->execute([
        $status,
        $resolutionNotes !== '' ? $resolutionNotes : null,
        $resolvedBy,
        $resolvedAt,
        $disputeId,
    ]);

    set_flash('success', 'Dispute #' . $disputeId . ' updated to ' . $status . '.');
    redirect('/admin/disputes.php');
}

$statusFilter = (string) ($_GET['status'] ?? '');
$where = [];
$params = [];
if (in_array($statusFilter, ['Open', 'Under Review', 'Resolved', 'Dismissed'], true)) {
    $where[] = 'd.status = ?';
    $params[] = $statusFilter;
}

$sql = 'SELECT d.*, p.title AS project_title, ru.full_name AS raised_by_name, ru.role AS raised_by_role,
               adm.full_name AS resolved_by_name
        FROM disputes d
        INNER JOIN projects p ON p.id = d.project_id
        INNER JOIN users ru ON ru.id = d.raised_by_user_id
        LEFT JOIN users adm ON adm.id = d.resolved_by_admin_id';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY FIELD(d.status, \'Open\', \'Under Review\', \'Resolved\', \'Dismissed\'), d.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$disputes = $stmt->fetchAll();

$pageTitle = 'Dispute Resolution';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Disputes &amp; Participant Complaints</h1>
        <p class="page-subtitle">Review disputes raised by clients or freelancers, update status, and record resolutions.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/admin/dashboard.php')) ?>">Admin Home</a>
</div>

<section class="card">
    <form method="get" action="<?= e(url('/admin/disputes.php')) ?>" class="filter-bar">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="status">Filter by Dispute Status</label>
            <select id="status" name="status">
                <option value="">All Statuses</option>
                <?php foreach (['Open', 'Under Review', 'Resolved', 'Dismissed'] as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn btn-secondary" href="<?= e(url('/admin/disputes.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<?php if (empty($disputes)): ?>
    <div class="empty-state">No disputes match this filter.</div>
<?php else: ?>
    <?php foreach ($disputes as $d): ?>
        <?php $did = (int) $d['id']; ?>
        <article class="card">
            <div class="page-header" style="margin-bottom: 0.5rem;">
                <div>
                    <span class="badge <?= e(status_badge_class($d['status'])) ?>"><?= e($d['status']) ?></span>
                    <h2 style="margin: 0.35rem 0 0 0;">#<?= $did ?> — <?= e($d['subject']) ?></h2>
                    <div class="text-muted" style="font-size: 0.86rem;">
                        Project: <a href="<?= e(url('/project_detail.php?id=' . (int) $d['project_id'])) ?>"><?= e($d['project_title']) ?></a>
                        &middot; Raised by <?= e($d['raised_by_name']) ?> (<?= e($d['raised_by_role']) ?>)
                        &middot; <?= e(format_datetime($d['created_at'])) ?>
                    </div>
                </div>
            </div>

            <p style="white-space: pre-line;"><?= e($d['description']) ?></p>

            <form method="post" action="<?= e(url('/admin/disputes.php')) ?>" class="card" style="background: var(--surface-muted); margin-bottom: 0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_dispute">
                <input type="hidden" name="dispute_id" value="<?= $did ?>">

                <div class="form-row">
                    <div class="form-group" style="max-width: 240px;">
                        <label for="status_<?= $did ?>">Dispute Status</label>
                        <select id="status_<?= $did ?>" name="status">
                            <?php foreach (['Open', 'Under Review', 'Resolved', 'Dismissed'] as $st): ?>
                                <option value="<?= e($st) ?>" <?= $d['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="res_<?= $did ?>">Resolution / Administrative Notes</label>
                        <textarea id="res_<?= $did ?>" name="resolution_notes" placeholder="Record investigation notes or resolution outcome..."><?= e($d['resolution_notes'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="btn-group" style="justify-content: space-between;">
                    <small class="text-muted">
                        <?= $d['resolved_at'] ? 'Last resolved ' . e(format_datetime($d['resolved_at'])) . ' by ' . e($d['resolved_by_name'] ?? 'Admin') : 'Pending resolution' ?>
                    </small>
                    <button type="submit" class="btn btn-primary btn-sm">Update Dispute</button>
                </div>
            </form>
        </article>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
