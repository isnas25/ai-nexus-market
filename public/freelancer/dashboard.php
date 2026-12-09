<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('freelancer');
$freelancerId = (int) $user['id'];

$summaryStmt = $pdo->prepare(
    'SELECT * FROM vw_freelancer_rating_summary WHERE freelancer_id = ? LIMIT 1'
);
$summaryStmt->execute([$freelancerId]);
$summary = $summaryStmt->fetch() ?: [
    'review_count' => 0,
    'average_rating' => null,
    'total_assignments' => 0,
    'completed_assignments' => 0,
    'total_paid_volume' => 0.00,
];

$propCountStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM proposals WHERE freelancer_id = ? AND status = 'Pending'"
);
$propCountStmt->execute([$freelancerId]);
$pendingProposalsCount = (int) $propCountStmt->fetchColumn();

$asgStmt = $pdo->prepare(
    'SELECT * FROM vw_project_assignment_summary
     WHERE freelancer_id = ?
     ORDER BY assigned_at DESC'
);
$asgStmt->execute([$freelancerId]);
$assignments = $asgStmt->fetchAll();

$propStmt = $pdo->prepare(
    'SELECT pr.*, p.title AS project_title, p.status AS project_status
     FROM proposals pr
     INNER JOIN projects p ON p.id = pr.project_id
     WHERE pr.freelancer_id = ?
     ORDER BY pr.submitted_at DESC
     LIMIT 6'
);
$propStmt->execute([$freelancerId]);
$recentProposals = $propStmt->fetchAll();

$pageTitle = 'Freelancer Dashboard';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Freelancer Dashboard</h1>
        <p class="page-subtitle">Welcome, <?= e($user['full_name']) ?>. Track your proposals, AI assignments, and earnings.</p>
    </div>
    <div class="btn-group">
        <a class="btn btn-primary" href="<?= e(url('/projects.php')) ?>">Browse Open Projects</a>
        <a class="btn btn-secondary" href="<?= e(url('/freelancer/profile.php')) ?>">Edit Profile &amp; Skills</a>
    </div>
</div>

<section class="grid grid-4" style="margin-bottom: 1.25rem;">
    <div class="stat-card">
        <div class="stat-label">Pending Proposals</div>
        <div class="stat-value"><?= $pendingProposalsCount ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Assignments</div>
        <div class="stat-value"><?= (int) $summary['total_assignments'] ?></div>
        <div class="stat-note"><?= (int) $summary['completed_assignments'] ?> completed</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Paid Volume</div>
        <div class="stat-value"><?= e(format_money($summary['total_paid_volume'])) ?></div>
        <div class="stat-note">Gross paid payments</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Client Rating</div>
        <div class="stat-value">
            <?= (int) $summary['review_count'] > 0 ? e((string) $summary['average_rating']) . ' / 5' : '—' ?>
        </div>
        <div class="stat-note"><?= (int) $summary['review_count'] ?> review(s)</div>
    </div>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="page-header" style="margin-bottom: 0.75rem;">
            <h2>My Assignments</h2>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/freelancer/assignments.php')) ?>">Post Progress Update</a>
        </div>
        <?php if (empty($assignments)): ?>
            <div class="empty-state">
                <strong>No assignments yet.</strong>
                Submit proposals on open projects to win work.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Project</th>
                        <th>Status</th>
                        <th class="text-right">Agreed</th>
                        <th class="text-right">Paid</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($assignments as $asg): ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('/project_detail.php?id=' . (int) $asg['project_id'])) ?>">
                                    <strong><?= e($asg['project_title']) ?></strong>
                                </a>
                                <div class="text-muted" style="font-size: 0.82rem;">Client: <?= e($asg['client_name']) ?></div>
                            </td>
                            <td><span class="badge <?= e(status_badge_class($asg['project_status'])) ?>"><?= e($asg['project_status']) ?></span></td>
                            <td class="text-right"><?= e(format_money($asg['agreed_amount'])) ?></td>
                            <td class="text-right"><?= e(format_money($asg['paid_total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="page-header" style="margin-bottom: 0.75rem;">
            <h2>Recent Proposals</h2>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/freelancer/proposals.php')) ?>">View All</a>
        </div>
        <?php if (empty($recentProposals)): ?>
            <div class="empty-state">
                <strong>No proposals submitted yet.</strong>
                Browse open projects to submit your first proposal.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Project</th>
                        <th class="text-right">Quote</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentProposals as $prop): ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('/project_detail.php?id=' . (int) $prop['project_id'])) ?>">
                                    <?= e($prop['project_title']) ?>
                                </a>
                            </td>
                            <td class="text-right"><?= e(format_money($prop['quoted_amount'])) ?></td>
                            <td><span class="badge <?= e(status_badge_class($prop['status'])) ?>"><?= e($prop['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
