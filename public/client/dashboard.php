<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('client');
$clientId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_status') {
    verify_csrf();
    $projectId = ctype_digit((string) ($_POST['project_id'] ?? '')) ? (int) $_POST['project_id'] : 0;
    $newStatus = (string) ($_POST['new_status'] ?? '');

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT p.id, p.status,
                    (SELECT COUNT(*) FROM assignments a WHERE a.project_id = p.id) AS has_assignment
             FROM projects p
             WHERE p.id = ? AND p.client_id = ?
             FOR UPDATE'
        );
        $stmt->execute([$projectId, $clientId]);
        $proj = $stmt->fetch();

        if (!$proj) {
            throw new RuntimeException('Project not found or access denied.');
        }

        $allowed = allowed_client_project_transitions($proj['status'], (int) $proj['has_assignment'] > 0);
        if (!in_array($newStatus, $allowed, true)) {
            throw new RuntimeException('Invalid status transition from ' . $proj['status'] . ' to ' . $newStatus . '.');
        }

        $upd = $pdo->prepare('UPDATE projects SET status = ? WHERE id = ?');
        $upd->execute([$newStatus, $projectId]);

        if ($newStatus === 'Completed') {
            $pdo->prepare('UPDATE assignments SET completed_at = COALESCE(completed_at, CURRENT_TIMESTAMP) WHERE project_id = ?')
                ->execute([$projectId]);
        }

        $pdo->commit();
        set_flash('success', 'Project status updated to ' . $newStatus . '.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
    }
    redirect('/client/dashboard.php');
}

$stmt = $pdo->prepare(
    'SELECT * FROM vw_project_assignment_summary
     WHERE client_id = ?
     ORDER BY project_created_at DESC'
);
$stmt->execute([$clientId]);
$projects = $stmt->fetchAll();

$counts = ['total' => count($projects), 'open' => 0, 'in_progress' => 0, 'completed' => 0, 'paid_total' => 0.00];
foreach ($projects as $p) {
    if ($p['project_status'] === 'Open') $counts['open']++;
    if ($p['project_status'] === 'In Progress') $counts['in_progress']++;
    if ($p['project_status'] === 'Completed') $counts['completed']++;
    $counts['paid_total'] += (float) $p['paid_total'];
}

$pageTitle = 'Client Dashboard';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Client / Organization Dashboard</h1>
        <p class="page-subtitle">Manage your AI projects, service requests, proposals, and payments.</p>
    </div>
    <div class="btn-group">
        <a class="btn btn-primary" href="<?= e(url('/client/project_form.php')) ?>">+ Post AI Project / Service Request</a>
        <a class="btn btn-secondary" href="<?= e(url('/client/proposals.php')) ?>">Review Proposals</a>
    </div>
</div>

<section class="grid grid-4" style="margin-bottom: 1.25rem;">
    <div class="stat-card">
        <div class="stat-label">Total Listings</div>
        <div class="stat-value"><?= $counts['total'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Open for Proposals</div>
        <div class="stat-value"><?= $counts['open'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">In Progress / Completed</div>
        <div class="stat-value"><?= $counts['in_progress'] ?> / <?= $counts['completed'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Paid Volume</div>
        <div class="stat-value"><?= e(format_money($counts['paid_total'])) ?></div>
    </div>
</section>

<section class="card">
    <h2>My Projects &amp; Service Requests</h2>
    <?php if (empty($projects)): ?>
        <div class="empty-state">
            <strong>You have not posted any projects yet.</strong>
            Use the button above to post your first AI project or service request.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Title &amp; Service</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th class="text-right">Budget</th>
                    <th>Proposals</th>
                    <th>Assigned Freelancer</th>
                    <th class="text-right">Paid</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($projects as $proj): ?>
                    <?php
                    $pid = (int) $proj['project_id'];
                    $hasAssignment = !empty($proj['assignment_id']);
                    $transitions = allowed_client_project_transitions($proj['project_status'], $hasAssignment);
                    ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/project_detail.php?id=' . $pid)) ?>">
                                <strong><?= e($proj['project_title']) ?></strong>
                            </a>
                            <div class="text-muted" style="font-size: 0.82rem;">
                                <?= e($proj['category_name']) ?> &rarr; <?= e($proj['service_name']) ?>
                            </div>
                        </td>
                        <td><span class="badge badge-neutral"><?= e($proj['listing_type']) ?></span></td>
                        <td><span class="badge <?= e(status_badge_class($proj['project_status'])) ?>"><?= e($proj['project_status']) ?></span></td>
                        <td class="text-right"><?= e(format_money($proj['budget'])) ?></td>
                        <td>
                            <a href="<?= e(url('/client/proposals.php?project_id=' . $pid)) ?>">
                                <?= (int) $proj['total_proposals'] ?> total (<?= (int) $proj['pending_proposals'] ?> pending)
                            </a>
                        </td>
                        <td>
                            <?php if ($hasAssignment): ?>
                                <a href="<?= e(url('/freelancer_profile.php?id=' . (int) $proj['freelancer_id'])) ?>">
                                    <?= e($proj['freelancer_name']) ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted">Unassigned</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right"><?= e(format_money($proj['paid_total'])) ?></td>
                        <td>
                            <div class="btn-group">
                                <?php if (in_array($proj['project_status'], ['Draft', 'Open'], true)): ?>
                                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/client/project_form.php?id=' . $pid)) ?>">Edit</a>
                                <?php endif; ?>
                                <?php if ($hasAssignment): ?>
                                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/client/payments.php?project_id=' . $pid)) ?>">Finance</a>
                                <?php endif; ?>
                                <?php foreach ($transitions as $nextStatus): ?>
                                    <form method="post" action="<?= e(url('/client/dashboard.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="change_status">
                                        <input type="hidden" name="project_id" value="<?= $pid ?>">
                                        <input type="hidden" name="new_status" value="<?= e($nextStatus) ?>">
                                        <button type="submit" class="btn <?= $nextStatus === 'Cancelled' ? 'btn-danger' : 'btn-success' ?> btn-sm">
                                            <?= e($nextStatus === 'Open' ? 'Publish' : ($nextStatus === 'Completed' ? 'Complete' : $nextStatus)) ?>
                                        </button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
