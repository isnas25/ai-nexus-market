<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('freelancer');
$freelancerId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'post_progress') {
    verify_csrf();

    $assignmentId = ctype_digit((string) ($_POST['assignment_id'] ?? '')) ? (int) $_POST['assignment_id'] : 0;
    $title = trim((string) ($_POST['title'] ?? ''));
    $updateText = trim((string) ($_POST['update_text'] ?? ''));
    $percentRaw = trim((string) ($_POST['completion_percent'] ?? '0'));

    $errors = [];
    if ($assignmentId <= 0) {
        $errors[] = 'Invalid assignment.';
    }
    if ($title === '' || mb_strlen($title) < 3) {
        $errors[] = 'Update title must be at least 3 characters.';
    }
    if ($updateText === '' || mb_strlen($updateText) < 10) {
        $errors[] = 'Update details must be at least 10 characters.';
    }
    if (!ctype_digit($percentRaw) || (int) $percentRaw < 0 || (int) $percentRaw > 100) {
        $errors[] = 'Completion percentage must be between 0 and 100.';
    }

    if (empty($errors)) {
        $asgCheck = $pdo->prepare(
            "SELECT a.id, p.status AS project_status
             FROM assignments a
             INNER JOIN projects p ON p.id = a.project_id
             WHERE a.id = ? AND a.freelancer_id = ?
             LIMIT 1"
        );
        $asgCheck->execute([$assignmentId, $freelancerId]);
        $row = $asgCheck->fetch();

        if (!$row) {
            set_flash('error', 'Access denied: assignment not found for your account.');
        } elseif ($row['project_status'] !== 'In Progress') {
            set_flash('error', 'Progress updates can only be posted on In Progress assignments.');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO project_progress_updates (assignment_id, freelancer_id, title, update_text, completion_percent)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $ins->execute([$assignmentId, $freelancerId, $title, $updateText, (int) $percentRaw]);
            set_flash('success', 'Progress update posted.');
        }
    } else {
        set_flash('error', implode(' ', $errors));
    }
    redirect('/freelancer/assignments.php');
}

$stmt = $pdo->prepare(
    'SELECT a.id AS assignment_id, a.project_id, a.agreed_amount, a.assigned_at, a.completed_at,
            p.title AS project_title, p.status AS project_status, p.deadline,
            s.name AS service_name, cu.full_name AS client_name
     FROM assignments a
     INNER JOIN projects p ON p.id = a.project_id
     INNER JOIN ai_services s ON s.id = p.service_id
     INNER JOIN users cu ON cu.id = a.client_id
     WHERE a.freelancer_id = ?
     ORDER BY a.assigned_at DESC'
);
$stmt->execute([$freelancerId]);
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

$pageTitle = 'My Assignments & Progress';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Assigned Projects &amp; Progress Updates</h1>
        <p class="page-subtitle">Post milestone progress updates for active assignments.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/freelancer/payments.php')) ?>">View My Payments</a>
</div>

<?php if (empty($assignments)): ?>
    <div class="empty-state">
        <strong>No assigned projects yet.</strong>
        Once a client accepts one of your proposals, your active assignment will appear here.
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
                        Client: <?= e($asg['client_name']) ?> &middot; Service: <?= e($asg['service_name']) ?>
                        &middot; Agreed: <strong><?= e(format_money($asg['agreed_amount'])) ?></strong>
                        &middot; Deadline: <?= e(format_date($asg['deadline'])) ?>
                    </p>
                </div>
                <div class="btn-group">
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/disputes.php?project_id=' . (int) $asg['project_id'])) ?>">Disputes</a>
                    <?php if ($asg['project_status'] === 'Completed'): ?>
                        <a class="btn btn-primary btn-sm" href="<?= e(url('/reviews.php')) ?>">Review Client</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($asg['project_status'] === 'In Progress'): ?>
                <form method="post" action="<?= e(url('/freelancer/assignments.php')) ?>" class="card" style="background: var(--surface-muted);">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="post_progress">
                    <input type="hidden" name="assignment_id" value="<?= $aid ?>">

                    <h3>Post Progress Update</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="title_<?= $aid ?>">Milestone Title *</label>
                            <input id="title_<?= $aid ?>" name="title" type="text" required minlength="3" placeholder="e.g., Model validation benchmark complete">
                        </div>
                        <div class="form-group">
                            <label for="pct_<?= $aid ?>">Completion % (0–100) *</label>
                            <input id="pct_<?= $aid ?>" name="completion_percent" type="number" min="0" max="100" value="50" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="upd_<?= $aid ?>">Progress Details *</label>
                        <textarea id="upd_<?= $aid ?>" name="update_text" required minlength="10" placeholder="Summarize deliverables completed, metrics observed, and next steps..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Submit Progress Update</button>
                </form>
            <?php endif; ?>

            <h3>Update History</h3>
            <?php if (empty($updatesByAssignment[$aid])): ?>
                <p class="text-muted">No updates posted yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Milestone</th>
                            <th>Details</th>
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
