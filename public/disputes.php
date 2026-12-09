<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role(['client', 'freelancer']);
$userId = (int) $user['id'];
$preselectedProjectId = isset($_GET['project_id']) && ctype_digit((string) $_GET['project_id']) ? (int) $_GET['project_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_dispute') {
    verify_csrf();
    $projectId = ctype_digit((string) ($_POST['project_id'] ?? '')) ? (int) $_POST['project_id'] : 0;
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));

    $errors = [];
    if ($projectId <= 0) {
        $errors[] = 'Please select a project.';
    }
    if ($subject === '' || mb_strlen($subject) < 5) {
        $errors[] = 'Dispute subject must be at least 5 characters.';
    }
    if ($description === '' || mb_strlen($description) < 15) {
        $errors[] = 'Please provide at least 15 characters describing the issue.';
    }

    if (empty($errors)) {
        // Verify current user is a participant (owning client or assigned freelancer)
        $partStmt = $pdo->prepare(
            'SELECT p.id AS project_id, a.id AS assignment_id
             FROM projects p
             LEFT JOIN assignments a ON a.project_id = p.id
             WHERE p.id = ? AND (p.client_id = ? OR a.freelancer_id = ?)
             LIMIT 1'
        );
        $partStmt->execute([$projectId, $userId, $userId]);
        $row = $partStmt->fetch();

        if (!$row) {
            set_flash('error', 'Access denied: you may only file disputes on projects where you are the client or assigned freelancer.');
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO disputes (project_id, assignment_id, raised_by_user_id, subject, description, status)
                 VALUES (?, ?, ?, ?, ?, 'Open')"
            );
            $ins->execute([
                $projectId,
                $row['assignment_id'] !== null ? (int) $row['assignment_id'] : null,
                $userId,
                $subject,
                $description,
            ]);
            set_flash('success', 'Dispute submitted for administrative review.');
        }
    } else {
        set_flash('error', implode(' ', $errors));
    }
    redirect('/disputes.php');
}

// Projects where user is participant
$projStmt = $pdo->prepare(
    'SELECT p.id, p.title, p.status
     FROM projects p
     LEFT JOIN assignments a ON a.project_id = p.id
     WHERE p.client_id = ? OR a.freelancer_id = ?
     ORDER BY p.created_at DESC'
);
$projStmt->execute([$userId, $userId]);
$myProjects = $projStmt->fetchAll();

// Disputes on user's projects or raised by user
$dispStmt = $pdo->prepare(
    'SELECT d.*, p.title AS project_title, ru.full_name AS raised_by_name, adm.full_name AS resolved_by_name
     FROM disputes d
     INNER JOIN projects p ON p.id = d.project_id
     LEFT JOIN assignments a ON a.id = d.assignment_id
     INNER JOIN users ru ON ru.id = d.raised_by_user_id
     LEFT JOIN users adm ON adm.id = d.resolved_by_admin_id
     WHERE d.raised_by_user_id = ? OR p.client_id = ? OR a.freelancer_id = ?
     ORDER BY d.created_at DESC'
);
$dispStmt->execute([$userId, $userId, $userId]);
$disputes = $dispStmt->fetchAll();

$pageTitle = 'Disputes & Complaints';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Project Disputes &amp; Complaints</h1>
        <p class="page-subtitle">Submit a complaint or track administrative resolution on your projects.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url(role_dashboard_path($user['role']))) ?>">Back to Dashboard</a>
</div>

<div class="grid grid-2">
    <section class="card">
        <h2>Submit New Dispute</h2>
        <?php if (empty($myProjects)): ?>
            <div class="empty-state">You have no projects or assignments available for dispute submission.</div>
        <?php else: ?>
            <form method="post" action="<?= e(url('/disputes.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_dispute">

                <div class="form-group">
                    <label for="project_id">Project *</label>
                    <select id="project_id" name="project_id" required>
                        <option value="">-- Select Project --</option>
                        <?php foreach ($myProjects as $mp): ?>
                            <option value="<?= (int) $mp['id'] ?>" <?= $preselectedProjectId === (int) $mp['id'] ? 'selected' : '' ?>>
                                <?= e($mp['title']) ?> (<?= e($mp['status']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="subject">Subject *</label>
                    <input id="subject" name="subject" type="text" maxlength="180" required minlength="5" placeholder="Brief summary of the complaint or scope dispute">
                </div>

                <div class="form-group">
                    <label for="description">Detailed Description *</label>
                    <textarea id="description" name="description" required minlength="15" placeholder="Provide factual timeline, deliverables affected, and requested outcome..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Submit Dispute</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>My Project Disputes</h2>
        <?php if (empty($disputes)): ?>
            <div class="empty-state">No disputes recorded on your projects.</div>
        <?php else: ?>
            <?php foreach ($disputes as $d): ?>
                <article class="card" style="background: var(--surface-muted); margin-bottom: 0.75rem;">
                    <div class="btn-group" style="justify-content: space-between; margin-bottom: 0.35rem;">
                        <strong><?= e($d['subject']) ?></strong>
                        <span class="badge <?= e(status_badge_class($d['status'])) ?>"><?= e($d['status']) ?></span>
                    </div>
                    <div class="text-muted" style="font-size: 0.84rem; margin-bottom: 0.4rem;">
                        Project: <?= e($d['project_title']) ?> &middot; Raised by <?= e($d['raised_by_name']) ?>
                        &middot; <?= e(format_datetime($d['created_at'])) ?>
                    </div>
                    <p style="margin: 0.35rem 0;"><?= e($d['description']) ?></p>
                    <?php if (!empty($d['resolution_notes'])): ?>
                        <div class="alert alert-info" style="margin: 0.5rem 0 0 0; padding: 0.6rem 0.8rem;">
                            <strong>Admin Resolution<?= $d['resolved_by_name'] ? ' (' . e($d['resolved_by_name']) . ')' : '' ?>:</strong>
                            <?= e($d['resolution_notes']) ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
