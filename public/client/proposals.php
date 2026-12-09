<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('client');
$clientId = (int) $user['id'];

$filterProjectId = isset($_GET['project_id']) && ctype_digit((string) $_GET['project_id']) ? (int) $_GET['project_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'accept_proposal') {
    verify_csrf();
    $proposalId = ctype_digit((string) ($_POST['proposal_id'] ?? '')) ? (int) $_POST['proposal_id'] : 0;
    $returnProjectId = ctype_digit((string) ($_POST['return_project_id'] ?? '')) ? (int) $_POST['return_project_id'] : 0;

    if ($proposalId <= 0) {
        set_flash('error', 'Invalid proposal identifier.');
        redirect('/client/proposals.php');
    }

    try {
        // Call the required stored procedure sp_accept_proposal(client_id, proposal_id)
        $stmt = $pdo->prepare('CALL sp_accept_proposal(?, ?)');
        $stmt->execute([$clientId, $proposalId]);
        $result = $stmt->fetch();
        $stmt->closeCursor();

        $assignedProjectId = (int) ($result['project_id'] ?? $returnProjectId);
        set_flash(
            'success',
            'Proposal accepted! Assignment #' . (int) ($result['assignment_id'] ?? 0) . ' created, competing pending proposals rejected, and project moved to In Progress.'
        );
        redirect('/project_detail.php?id=' . $assignedProjectId);
    } catch (PDOException $e) {
        set_flash('error', friendly_pdo_error($e, 'Could not accept proposal.'));
        redirect('/client/proposals.php' . ($returnProjectId > 0 ? '?project_id=' . $returnProjectId : ''));
    }
}

$myProjectsStmt = $pdo->prepare(
    'SELECT id, title, status FROM projects WHERE client_id = ? ORDER BY created_at DESC'
);
$myProjectsStmt->execute([$clientId]);
$myProjects = $myProjectsStmt->fetchAll();

$where = ['p.client_id = ?'];
$params = [$clientId];
if ($filterProjectId > 0) {
    $where[] = 'p.id = ?';
    $params[] = $filterProjectId;
}

$propStmt = $pdo->prepare(
    'SELECT pr.*, p.title AS project_title, p.status AS project_status, p.budget AS project_budget,
            v.full_name AS freelancer_name, v.headline AS freelancer_headline,
            v.average_rating, v.review_count, v.years_experience
     FROM proposals pr
     INNER JOIN projects p ON p.id = pr.project_id
     INNER JOIN vw_freelancer_rating_summary v ON v.freelancer_id = pr.freelancer_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY FIELD(pr.status, \'Pending\', \'Accepted\', \'Rejected\', \'Withdrawn\'), pr.submitted_at DESC'
);
$propStmt->execute($params);
$proposals = $propStmt->fetchAll();

$pageTitle = 'Proposals Received';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Proposals Received</h1>
        <p class="page-subtitle">Review bids on your projects. Accepting one proposal atomically assigns the freelancer via <code>sp_accept_proposal</code>.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/client/dashboard.php')) ?>">Back to Dashboard</a>
</div>

<section class="card">
    <form method="get" action="<?= e(url('/client/proposals.php')) ?>" class="filter-bar">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="project_id">Filter by Project</label>
            <select id="project_id" name="project_id">
                <option value="0">All My Projects</option>
                <?php foreach ($myProjects as $mp): ?>
                    <option value="<?= (int) $mp['id'] ?>" <?= $filterProjectId === (int) $mp['id'] ? 'selected' : '' ?>>
                        <?= e($mp['title']) ?> (<?= e($mp['status']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn btn-secondary" href="<?= e(url('/client/proposals.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<?php if (empty($proposals)): ?>
    <div class="empty-state">
        <strong>No proposals received yet for this selection.</strong>
        Once freelancers submit bids on your Open projects, you can compare and accept one here.
    </div>
<?php else: ?>
    <?php foreach ($proposals as $pr): ?>
        <article class="card">
            <div class="page-header" style="margin-bottom: 0.65rem;">
                <div>
                    <div class="btn-group" style="margin-bottom: 0.35rem;">
                        <span class="badge <?= e(status_badge_class($pr['status'])) ?>">Proposal: <?= e($pr['status']) ?></span>
                        <span class="badge <?= e(status_badge_class($pr['project_status'])) ?>">Project: <?= e($pr['project_status']) ?></span>
                    </div>
                    <h2 style="margin: 0;">
                        <a href="<?= e(url('/freelancer_profile.php?id=' . (int) $pr['freelancer_id'])) ?>">
                            <?= e($pr['freelancer_name']) ?>
                        </a>
                        <small class="text-muted" style="font-size: 0.9rem; font-weight: 500;">
                            for <a href="<?= e(url('/project_detail.php?id=' . (int) $pr['project_id'])) ?>"><?= e($pr['project_title']) ?></a>
                        </small>
                    </h2>
                    <div class="text-muted" style="font-size: 0.88rem;">
                        <?= e($pr['freelancer_headline'] ?: 'AI Specialist') ?>
                        &middot; <?= (int) $pr['years_experience'] ?> yrs experience
                        <?php if ((int) $pr['review_count'] > 0): ?>
                            &middot; <span class="stars">&#9733; <?= e((string) $pr['average_rating']) ?></span> (<?= (int) $pr['review_count'] ?> reviews)
                        <?php endif; ?>
                    </div>
                </div>

                <div style="text-align: right;">
                    <div style="font-size: 1.25rem; font-weight: 700;"><?= e(format_money($pr['quoted_amount'])) ?></div>
                    <div class="text-muted" style="font-size: 0.85rem;">Delivery in <?= (int) $pr['delivery_days'] ?> days</div>
                </div>
            </div>

            <p style="white-space: pre-line;"><?= e($pr['cover_letter']) ?></p>

            <div class="btn-group" style="justify-content: space-between;">
                <small class="text-muted">Submitted <?= e(format_datetime($pr['submitted_at'])) ?></small>
                <?php if ($pr['status'] === 'Pending' && $pr['project_status'] === 'Open'): ?>
                    <form method="post" action="<?= e(url('/client/proposals.php')) ?>" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="accept_proposal">
                        <input type="hidden" name="proposal_id" value="<?= (int) $pr['id'] ?>">
                        <input type="hidden" name="return_project_id" value="<?= $filterProjectId ?>">
                        <button type="submit" class="btn btn-success">Accept Proposal &amp; Assign Freelancer</button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
