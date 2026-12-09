<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = current_user();
$projectId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

if ($projectId <= 0) {
    set_flash('error', 'Invalid project identifier.');
    redirect('/projects.php');
}

$project = get_project_full_detail($pdo, $projectId);
if (!$project) {
    http_response_code(404);
    set_flash('error', 'Project not found.');
    redirect('/projects.php');
}

$isOwnerClient = $user && $user['role'] === 'client' && (int) $user['id'] === (int) $project['client_id'];
$isAssignedFreelancer = $user && $user['role'] === 'freelancer'
    && $project['assignment'] && (int) $user['id'] === (int) $project['assignment']['freelancer_id'];
$isStaff = $user && in_array($user['role'], ['admin', 'manager'], true);

// Draft projects are private to the owning client and staff.
if ($project['status'] === 'Draft' && !$isOwnerClient && !$isStaff) {
    http_response_code(403);
    set_flash('error', 'This project is currently a private draft.');
    redirect('/projects.php');
}

// Handle Freelancer Proposal Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_proposal') {
    verify_csrf();
    $freelancer = require_role('freelancer');

    $coverLetter = trim((string) ($_POST['cover_letter'] ?? ''));
    $quotedAmountRaw = trim((string) ($_POST['quoted_amount'] ?? ''));
    $deliveryDaysRaw = trim((string) ($_POST['delivery_days'] ?? ''));

    $errors = [];
    if ($project['status'] !== 'Open') {
        $errors[] = 'Proposals can only be submitted to Open projects.';
    }
    if ($coverLetter === '' || mb_strlen($coverLetter) < 20) {
        $errors[] = 'Cover letter must be at least 20 characters.';
    }
    if (!is_numeric($quotedAmountRaw) || (float) $quotedAmountRaw <= 0) {
        $errors[] = 'Quoted amount must be a positive number.';
    }
    if (!ctype_digit($deliveryDaysRaw) || (int) $deliveryDaysRaw < 1 || (int) $deliveryDaysRaw > 3650) {
        $errors[] = 'Delivery estimate must be a whole number of days (at least 1).';
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO proposals (project_id, freelancer_id, cover_letter, quoted_amount, delivery_days, status)
                 VALUES (?, ?, ?, ?, ?, 'Pending')"
            );
            $stmt->execute([
                $projectId,
                (int) $freelancer['id'],
                $coverLetter,
                number_format((float) $quotedAmountRaw, 2, '.', ''),
                (int) $deliveryDaysRaw,
            ]);
            set_flash('success', 'Your proposal has been submitted.');
            redirect('/project_detail.php?id=' . $projectId);
        } catch (PDOException $e) {
            set_flash('error', friendly_pdo_error($e, 'Unable to submit proposal.'));
            redirect('/project_detail.php?id=' . $projectId);
        }
    } else {
        set_flash('error', implode(' ', $errors));
        redirect('/project_detail.php?id=' . $projectId);
    }
}

// Check if current freelancer already submitted a proposal
$myProposal = null;
if ($user && $user['role'] === 'freelancer') {
    $mpStmt = $pdo->prepare('SELECT * FROM proposals WHERE project_id = ? AND freelancer_id = ? LIMIT 1');
    $mpStmt->execute([$projectId, (int) $user['id']]);
    $myProposal = $mpStmt->fetch() ?: null;
}

// Progress updates & finance summary visible to participants and staff
$progressUpdates = [];
$paidTotal = 0.00;
if ($project['assignment'] && ($isOwnerClient || $isAssignedFreelancer || $isStaff)) {
    $puStmt = $pdo->prepare(
        'SELECT pu.*, u.full_name AS freelancer_name
         FROM project_progress_updates pu
         INNER JOIN users u ON u.id = pu.freelancer_id
         WHERE pu.assignment_id = ?
         ORDER BY pu.created_at DESC'
    );
    $puStmt->execute([(int) $project['assignment']['id']]);
    $progressUpdates = $puStmt->fetchAll();

    $fnStmt = $pdo->prepare('SELECT fn_project_paid_total(?) AS paid_total');
    $fnStmt->execute([$projectId]);
    $paidTotal = (float) ($fnStmt->fetchColumn() ?? 0.00);
}

$pageTitle = $project['title'];
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <div class="btn-group" style="margin-bottom: 0.4rem;">
            <span class="badge badge-neutral"><?= e($project['listing_type']) ?></span>
            <span class="badge <?= e(status_badge_class($project['status'])) ?>"><?= e($project['status']) ?></span>
            <span class="badge badge-info"><?= e($project['category_name']) ?></span>
        </div>
        <h1><?= e($project['title']) ?></h1>
        <p class="page-subtitle">
            Service: <?= e($project['service_name']) ?>
            &middot; Posted by <?= e($project['organization_name'] ?: $project['client_name']) ?>
            (<?= e($project['client_type']) ?>)
        </p>
    </div>

    <div class="btn-group">
        <?php if ($isOwnerClient): ?>
            <?php if (in_array($project['status'], ['Draft', 'Open'], true)): ?>
                <a class="btn btn-secondary" href="<?= e(url('/client/project_form.php?id=' . $projectId)) ?>">Edit Project</a>
            <?php endif; ?>
            <a class="btn btn-primary" href="<?= e(url('/client/proposals.php?project_id=' . $projectId)) ?>">Manage Proposals</a>
            <?php if ($project['assignment']): ?>
                <a class="btn btn-success" href="<?= e(url('/client/payments.php?project_id=' . $projectId)) ?>">Project Finance</a>
            <?php endif; ?>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?= e(url('/projects.php')) ?>">Back to Projects</a>
    </div>
</div>

<div class="grid grid-2">
    <section class="card">
        <h2>Project Scope &amp; Metadata</h2>
        <dl class="meta-list" style="margin-bottom: 1rem;">
            <div>
                <dt>Target Budget</dt>
                <dd><?= e(format_money($project['budget'])) ?></dd>
            </div>
            <div>
                <dt>Deadline</dt>
                <dd><?= e(format_date($project['deadline'])) ?></dd>
            </div>
            <div>
                <dt>Created</dt>
                <dd><?= e(format_datetime($project['created_at'])) ?></dd>
            </div>
            <div>
                <dt>Client Location</dt>
                <dd><?= e($project['client_location'] ?: 'Not specified') ?></dd>
            </div>
        </dl>

        <h3>Description</h3>
        <p style="white-space: pre-line;"><?= e($project['description']) ?></p>

        <h3>Required AI Skills</h3>
        <?php if (empty($project['skills'])): ?>
            <p class="text-muted">No specific skills listed.</p>
        <?php else: ?>
            <div class="tag-list">
                <?php foreach ($project['skills'] as $sk): ?>
                    <span class="tag"><?= e($sk['name']) ?><?= !$sk['is_active'] ? ' (Archived)' : '' ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Written Requirements</h2>
        <?php if (empty($project['requirements'])): ?>
            <div class="empty-state">No written requirements attached.</div>
        <?php else: ?>
            <ol style="padding-left: 1.25rem; margin: 0;">
                <?php foreach ($project['requirements'] as $req): ?>
                    <li style="margin-bottom: 0.65rem;">
                        <span class="badge badge-neutral"><?= e($req['priority']) ?></span>
                        <span><?= e($req['requirement_text']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>

<!-- Project Status History populated by MySQL Triggers -->
<section class="card">
    <h2>Project Status History <small class="text-muted">(Trigger Audit Trail)</small></h2>
    <?php if (empty($project['status_history'])): ?>
        <div class="empty-state">No status history entries recorded yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Previous Status</th>
                    <th>New Status</th>
                    <th>Changed At</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($project['status_history'] as $hist): ?>
                    <tr>
                        <td>
                            <?php if ($hist['old_status'] === null): ?>
                                <span class="text-muted">Initial Creation</span>
                            <?php else: ?>
                                <span class="badge <?= e(status_badge_class($hist['old_status'])) ?>"><?= e($hist['old_status']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= e(status_badge_class($hist['new_status'])) ?>"><?= e($hist['new_status']) ?></span></td>
                        <td><?= e(format_datetime($hist['changed_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($project['assignment'] && ($isOwnerClient || $isAssignedFreelancer || $isStaff)): ?>
    <section class="card">
        <h2>Assignment &amp; Progress</h2>
        <dl class="meta-list" style="margin-bottom: 1rem;">
            <div>
                <dt>Assigned Freelancer</dt>
                <dd>
                    <a href="<?= e(url('/freelancer_profile.php?id=' . (int) $project['assignment']['freelancer_id'])) ?>">
                        <?= e($project['assignment']['freelancer_name']) ?>
                    </a>
                </dd>
            </div>
            <div>
                <dt>Agreed Amount</dt>
                <dd><?= e(format_money($project['assignment']['agreed_amount'])) ?></dd>
            </div>
            <div>
                <dt>Paid Total (UDF)</dt>
                <dd><?= e(format_money($paidTotal)) ?></dd>
            </div>
            <div>
                <dt>Assigned At</dt>
                <dd><?= e(format_datetime($project['assignment']['assigned_at'])) ?></dd>
            </div>
        </dl>

        <h3>Progress Updates</h3>
        <?php if (empty($progressUpdates)): ?>
            <div class="empty-state">No progress updates have been posted yet.</div>
        <?php else: ?>
            <?php foreach ($progressUpdates as $upd): ?>
                <div class="card" style="background: var(--surface-muted); margin-bottom: 0.75rem;">
                    <div class="btn-group" style="justify-content: space-between;">
                        <strong><?= e($upd['title']) ?></strong>
                        <span class="badge badge-info"><?= (int) $upd['completion_percent'] ?>% complete</span>
                    </div>
                    <p style="margin: 0.45rem 0; white-space: pre-line;"><?= e($upd['update_text']) ?></p>
                    <small class="text-muted">Posted by <?= e($upd['freelancer_name']) ?> on <?= e(format_datetime($upd['created_at'])) ?></small>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="btn-group" style="margin-top: 1rem;">
            <?php if ($isAssignedFreelancer && $project['status'] === 'In Progress'): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('/freelancer/assignments.php')) ?>">Post Progress Update</a>
            <?php endif; ?>
            <?php if ($isOwnerClient && $project['status'] === 'In Progress'): ?>
                <a class="btn btn-success btn-sm" href="<?= e(url('/client/assignments.php')) ?>">Manage / Complete Project</a>
            <?php endif; ?>
            <?php if ($project['status'] === 'Completed' && ($isOwnerClient || $isAssignedFreelancer)): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('/reviews.php')) ?>">Leave / View Review</a>
            <?php endif; ?>
            <?php if ($isOwnerClient || $isAssignedFreelancer): ?>
                <a class="btn btn-secondary btn-sm" href="<?= e(url('/disputes.php?project_id=' . $projectId)) ?>">Submit / View Dispute</a>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($user && $user['role'] === 'freelancer'): ?>
    <section class="card">
        <h2>Your Proposal</h2>
        <?php if ($myProposal): ?>
            <p>
                Status: <span class="badge <?= e(status_badge_class($myProposal['status'])) ?>"><?= e($myProposal['status']) ?></span>
                &middot; Quoted: <strong><?= e(format_money($myProposal['quoted_amount'])) ?></strong>
                &middot; Delivery: <strong><?= (int) $myProposal['delivery_days'] ?> days</strong>
            </p>
            <p style="white-space: pre-line;"><?= e($myProposal['cover_letter']) ?></p>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/freelancer/proposals.php')) ?>">Manage My Proposals</a>
        <?php elseif ($project['status'] === 'Open'): ?>
            <form method="post" action="<?= e(url('/project_detail.php?id=' . $projectId)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_proposal">

                <div class="form-row">
                    <div class="form-group">
                        <label for="quoted_amount">Quoted Amount (<?= e(app_config()['app']['currency_code']) ?>) *</label>
                        <input id="quoted_amount" name="quoted_amount" type="number" step="0.01" min="1" value="<?= e((string) $project['budget']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="delivery_days">Delivery Estimate (Days) *</label>
                        <input id="delivery_days" name="delivery_days" type="number" min="1" max="3650" value="14" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="cover_letter">Cover Letter / Technical Approach *</label>
                    <textarea id="cover_letter" name="cover_letter" minlength="20" required placeholder="Describe your relevant AI experience, architecture plan, and deliverables..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Submit Proposal</button>
            </form>
        <?php else: ?>
            <div class="empty-state">This project is no longer open for new proposals.</div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
