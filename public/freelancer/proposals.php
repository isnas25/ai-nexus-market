<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('freelancer');
$freelancerId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'withdraw_proposal') {
    verify_csrf();
    $proposalId = ctype_digit((string) ($_POST['proposal_id'] ?? '')) ? (int) $_POST['proposal_id'] : 0;

    $stmt = $pdo->prepare(
        "UPDATE proposals
         SET status = 'Withdrawn'
         WHERE id = ? AND freelancer_id = ? AND status = 'Pending'"
    );
    $stmt->execute([$proposalId, $freelancerId]);

    if ($stmt->rowCount() === 1) {
        set_flash('success', 'Pending proposal withdrawn.');
    } else {
        set_flash('error', 'Only your own Pending proposals can be withdrawn.');
    }
    redirect('/freelancer/proposals.php');
}

$stmt = $pdo->prepare(
    'SELECT pr.*, p.title AS project_title, p.status AS project_status, p.budget AS project_budget,
            s.name AS service_name, cu.full_name AS client_name
     FROM proposals pr
     INNER JOIN projects p ON p.id = pr.project_id
     INNER JOIN ai_services s ON s.id = p.service_id
     INNER JOIN users cu ON cu.id = p.client_id
     WHERE pr.freelancer_id = ?
     ORDER BY pr.submitted_at DESC'
);
$stmt->execute([$freelancerId]);
$proposals = $stmt->fetchAll();

$pageTitle = 'My Proposals';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>My Proposals</h1>
        <p class="page-subtitle">Track proposal outcomes and withdraw pending bids before acceptance.</p>
    </div>
    <a class="btn btn-primary" href="<?= e(url('/projects.php')) ?>">Find More Projects</a>
</div>

<section class="card">
    <?php if (empty($proposals)): ?>
        <div class="empty-state">
            <strong>You have not submitted any proposals yet.</strong>
            Browse open projects to submit a quote and delivery estimate.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Project</th>
                    <th>Client</th>
                    <th class="text-right">Quoted</th>
                    <th>Delivery</th>
                    <th>Proposal Status</th>
                    <th>Project Status</th>
                    <th>Submitted</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($proposals as $pr): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/project_detail.php?id=' . (int) $pr['project_id'])) ?>">
                                <strong><?= e($pr['project_title']) ?></strong>
                            </a>
                            <div class="text-muted" style="font-size: 0.82rem;"><?= e($pr['service_name']) ?></div>
                        </td>
                        <td><?= e($pr['client_name']) ?></td>
                        <td class="text-right"><strong><?= e(format_money($pr['quoted_amount'])) ?></strong></td>
                        <td><?= (int) $pr['delivery_days'] ?> days</td>
                        <td><span class="badge <?= e(status_badge_class($pr['status'])) ?>"><?= e($pr['status']) ?></span></td>
                        <td><span class="badge <?= e(status_badge_class($pr['project_status'])) ?>"><?= e($pr['project_status']) ?></span></td>
                        <td><?= e(format_datetime($pr['submitted_at'])) ?></td>
                        <td>
                            <?php if ($pr['status'] === 'Pending'): ?>
                                <form method="post" action="<?= e(url('/freelancer/proposals.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="withdraw_proposal">
                                    <input type="hidden" name="proposal_id" value="<?= (int) $pr['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Withdraw</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
