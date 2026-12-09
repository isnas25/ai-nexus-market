<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('client');
$clientId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'complete_project') {
    verify_csrf();
    $projectId = ctype_digit((string) ($_POST['project_id'] ?? '')) ? (int) $_POST['project_id'] : 0;

    try {
        $pdo->beginTransaction();

        $chk = $pdo->prepare(
            "SELECT p.id, p.status, a.id AS assignment_id
             FROM projects p
             INNER JOIN assignments a ON a.project_id = p.id
             WHERE p.id = ? AND p.client_id = ?
             FOR UPDATE"
        );
        $chk->execute([$projectId, $clientId]);
        $row = $chk->fetch();

        if (!$row) {
            throw new RuntimeException('Assignment not found or access denied.');
        }
        if ($row['status'] !== 'In Progress') {
            throw new RuntimeException('Only an In Progress project can be marked Completed.');
        }

        // Fires trg_projects_status_update
        $pdo->prepare("UPDATE projects SET status = 'Completed' WHERE id = ?")
            ->execute([$projectId]);
        $pdo->prepare('UPDATE assignments SET completed_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([(int) $row['assignment_id']]);

        $pdo->commit();
        set_flash('success', 'Project marked as Completed! You and the freelancer can now exchange reviews.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
    }
    redirect('/client/assignments.php');
}

$stmt = $pdo->prepare(
    'SELECT a.id AS assignment_id, a.project_id, a.freelancer_id, a.agreed_amount, a.assigned_at, a.completed_at,
            p.title AS project_title, p.status AS project_status, p.deadline,
            s.name AS service_name, fu.full_name AS freelancer_name,
            fn_project_paid_total(p.id) AS paid_total
     FROM assignments a
     INNER JOIN projects p ON p.id = a.project_id
     INNER JOIN ai_services s ON s.id = p.service_id
     INNER JOIN users fu ON fu.id = a.freelancer_id
     WHERE a.client_id = ?
     ORDER BY a.assigned_at DESC'
);
$stmt->execute([$clientId]);
$assignments = $stmt->fetchAll();

$assignmentIds = array_column($assignments, 'assignment_id');
$updatesByAssignment = [];
if (!empty($assignmentIds)) {
    $placeholders = implode(',', array_fill(0, count($assignmentIds), '?'));
    $uStmt = $pdo->prepare(
        "SELECT * FROM project_progress_updates
         WHERE assignment_id IN ($placeholders)
         ORDER BY created_at DESC"
    );
    $uStmt->execute($assignmentIds);
    foreach ($uStmt->fetchAll() as $upd) {
        $updatesByAssignment[(int) $upd['assignment_id']][] = $upd;
    }
}

$pageTitle = 'Client Assignments & Progress';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Assigned Projects &amp; Progress Tracking</h1>
        <p class="page-subtitle">Monitor freelancer milestone updates and mark finished projects as Completed.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/client/payments.php')) ?>">Manage Payments</a>
</div>

<?php if (empty($assignments)): ?>
    <div class="empty-state">
        <strong>No active or completed assignments yet.</strong>
        Accept a freelancer proposal to begin an assignment.
    </div>
<?php else: ?>
    <?php foreach ($assignments as $asg): ?>
        <?php $aid = (int) $asg['assignment_id']; ?>
        <section class="card">
            <div class="page-header" style="margin-bottom: 0.75rem;">
                <div>
                    <span class="badge <?= e(status_badge_class($asg['project_status'])) ?>"><?= e($asg['project_status']) ?></span>
                    <h2 style="margin: 0.35rem 0 0 0;">
                        <a href="<?= e(url('/project_detail.php?id=' . (int) $asg['project_id'])) ?>">
                            <?= e($asg['project_title']) ?>
                        </a>
                    </h2>
                    <p class="page-subtitle">
                        Freelancer:
                        <a href="<?= e(url('/freelancer_profile.php?id=' . (int) $asg['freelancer_id'])) ?>">
                            <?= e($asg['freelancer_name']) ?>
                        </a>
                        &middot; Agreed: <strong><?= e(format_money($asg['agreed_amount'])) ?></strong>
                        &middot; Paid: <strong><?= e(format_money($asg['paid_total'])) ?></strong>
                    </p>
                </div>
                <div class="btn-group">
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/client/payments.php?project_id=' . (int) $asg['project_id'])) ?>">Payments</a>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/disputes.php?project_id=' . (int) $asg['project_id'])) ?>">Disputes</a>
                    <?php if ($asg['project_status'] === 'In Progress'): ?>
                        <form method="post" action="<?= e(url('/client/assignments.php')) ?>" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="complete_project">
                            <input type="hidden" name="project_id" value="<?= (int) $asg['project_id'] ?>">
                            <button type="submit" class="btn btn-success btn-sm">Mark Completed</button>
                        </form>
                    <?php elseif ($asg['project_status'] === 'Completed'): ?>
                        <a class="btn btn-primary btn-sm" href="<?= e(url('/reviews.php')) ?>">Rate Freelancer</a>
                    <?php endif; ?>
                </div>
            </div>

            <h3>Freelancer Progress Updates</h3>
            <?php if (empty($updatesByAssignment[$aid])): ?>
                <p class="text-muted">No progress updates posted by the freelancer yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Milestone</th>
                            <th>Update</th>
                            <th>Completion</th>
                            <th>Posted</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($updatesByAssignment[$aid] as $upd): ?>
                            <tr>
                                <td><strong><?= e($upd['title']) ?></strong></td>
                                <td style="white-space: pre-line;"><?= e($upd['update_text']) ?></td>
                                <td><span class="badge badge-info"><?= (int) $upd['completion_percent'] ?>%</span></td>
                                <td><?= e(format_datetime($upd['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
