<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('client');
$clientId = (int) $user['id'];

$projectId = isset($_REQUEST['id']) && ctype_digit((string) $_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
$editing = $projectId > 0;
$existingProject = null;

if ($editing) {
    $existingProject = get_project_full_detail($pdo, $projectId);
    if (!$existingProject || (int) $existingProject['client_id'] !== $clientId) {
        http_response_code(403);
        set_flash('error', 'Project not found or access denied.');
        redirect('/client/dashboard.php');
    }
    if (!in_array($existingProject['status'], ['Draft', 'Open'], true)) {
        set_flash('error', 'Only Draft or Open projects can be edited.');
        redirect('/project_detail.php?id=' . $projectId);
    }
}

$form = [
    'listing_type' => $existingProject['listing_type'] ?? 'AI Project',
    'title'        => $existingProject['title'] ?? '',
    'description'  => $existingProject['description'] ?? '',
    'service_id'   => (int) ($existingProject['service_id'] ?? 0),
    'budget'       => $existingProject['budget'] ?? '',
    'deadline'     => $existingProject['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
    'status'       => $existingProject['status'] ?? 'Open',
    'skill_ids'    => $existingProject ? array_map(static fn($s) => (int) $s['id'], $existingProject['skills']) : [],
    'requirements' => $existingProject && !empty($existingProject['requirements'])
        ? array_map(static fn($r) => ['text' => $r['requirement_text'], 'priority' => $r['priority']], $existingProject['requirements'])
        : [['text' => '', 'priority' => 'Must Have'], ['text' => '', 'priority' => 'Should Have']],
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['listing_type'] = (string) ($_POST['listing_type'] ?? 'AI Project');
    $form['title'] = trim((string) ($_POST['title'] ?? ''));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));
    $form['service_id'] = ctype_digit((string) ($_POST['service_id'] ?? '')) ? (int) $_POST['service_id'] : 0;
    $form['budget'] = trim((string) ($_POST['budget'] ?? ''));
    $form['deadline'] = trim((string) ($_POST['deadline'] ?? ''));
    $form['status'] = (string) ($_POST['status'] ?? 'Open');
    $form['skill_ids'] = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['skill_ids'] ?? [])))));

    $reqTexts = (array) ($_POST['req_text'] ?? []);
    $reqPriorities = (array) ($_POST['req_priority'] ?? []);
    $rebuiltReqs = [];
    foreach ($reqTexts as $idx => $txt) {
        $prio = (string) ($reqPriorities[$idx] ?? 'Must Have');
        if (!in_array($prio, ['Must Have', 'Should Have', 'Nice to Have'], true)) {
            $prio = 'Must Have';
        }
        $rebuiltReqs[] = [
            'text'     => trim((string) $txt),
            'priority' => $prio,
        ];
    }
    if (empty($rebuiltReqs)) {
        $rebuiltReqs[] = ['text' => '', 'priority' => 'Must Have'];
    }

    // Pure-PHP row addition without JS
    if (isset($_POST['add_requirement_row'])) {
        $rebuiltReqs[] = ['text' => '', 'priority' => 'Must Have'];
        $form['requirements'] = $rebuiltReqs;
    } else {
        $form['requirements'] = $rebuiltReqs;
        $nonEmptyReqs = array_values(array_filter($rebuiltReqs, static fn($r) => $r['text'] !== ''));

        if (!in_array($form['listing_type'], ['AI Project', 'Service Request'], true)) {
            $errors[] = 'Please choose either AI Project or Service Request.';
        }
        if ($form['title'] === '' || mb_strlen($form['title']) < 5) {
            $errors[] = 'Title must be at least 5 characters.';
        }
        if ($form['description'] === '' || mb_strlen($form['description']) < 20) {
            $errors[] = 'Description must be at least 20 characters.';
        }
        if ($form['service_id'] <= 0) {
            $errors[] = 'Please select an AI service category and service.';
        }
        if (!is_numeric($form['budget']) || (float) $form['budget'] <= 0) {
            $errors[] = 'Budget must be a positive monetary amount.';
        }
        if (!is_valid_date_ymd($form['deadline'])) {
            $errors[] = 'Deadline must be a valid YYYY-MM-DD date.';
        }
        if (!in_array($form['status'], ['Draft', 'Open'], true)) {
            $errors[] = 'Initial/editable status must be Draft or Open.';
        }
        if (empty($form['skill_ids'])) {
            $errors[] = 'Please select at least one required AI skill.';
        }
        if (empty($nonEmptyReqs)) {
            $errors[] = 'Please enter at least one written requirement.';
        }

        if (empty($errors)) {
            // Verify selected service is active (or was already attached to this project)
            $svcStmt = $pdo->prepare(
                'SELECT s.id
                 FROM ai_services s
                 INNER JOIN service_categories sc ON sc.id = s.category_id
                 WHERE s.id = ? AND ((s.is_active = 1 AND sc.is_active = 1) OR s.id = ?)'
            );
            $svcStmt->execute([$form['service_id'], $existingProject['service_id'] ?? 0]);
            if (!$svcStmt->fetch()) {
                $errors[] = 'Selected AI service is not active or does not exist.';
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $budgetFormatted = number_format((float) $form['budget'], 2, '.', '');
                if ($editing) {
                    $upd = $pdo->prepare(
                        'UPDATE projects
                         SET service_id = ?, listing_type = ?, title = ?, description = ?, budget = ?, deadline = ?, status = ?
                         WHERE id = ? AND client_id = ?'
                    );
                    $upd->execute([
                        $form['service_id'],
                        $form['listing_type'],
                        $form['title'],
                        $form['description'],
                        $budgetFormatted,
                        $form['deadline'],
                        $form['status'],
                        $projectId,
                        $clientId,
                    ]);
                    $targetProjectId = $projectId;

                    $pdo->prepare('DELETE FROM project_requirements WHERE project_id = ?')->execute([$targetProjectId]);
                    $pdo->prepare('DELETE FROM project_skills WHERE project_id = ?')->execute([$targetProjectId]);
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO projects (client_id, service_id, listing_type, title, description, budget, deadline, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $clientId,
                        $form['service_id'],
                        $form['listing_type'],
                        $form['title'],
                        $form['description'],
                        $budgetFormatted,
                        $form['deadline'],
                        $form['status'],
                    ]);
                    $targetProjectId = (int) $pdo->lastInsertId();
                }

                $reqIns = $pdo->prepare(
                    'INSERT INTO project_requirements (project_id, requirement_order, requirement_text, priority)
                     VALUES (?, ?, ?, ?)'
                );
                foreach ($nonEmptyReqs as $idx => $req) {
                    $reqIns->execute([$targetProjectId, $idx + 1, $req['text'], $req['priority']]);
                }

                $skillIns = $pdo->prepare(
                    'INSERT INTO project_skills (project_id, skill_id) VALUES (?, ?)'
                );
                foreach ($form['skill_ids'] as $sid) {
                    $skillIns->execute([$targetProjectId, $sid]);
                }

                $pdo->commit();
                set_flash('success', $editing ? 'Project updated.' : 'Listing created successfully.');
                redirect('/project_detail.php?id=' . $targetProjectId);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = friendly_pdo_error($e, 'Could not save project.');
            }
        }
    }
}

$services = get_active_services_grouped($pdo, $existingProject ? (int) $existingProject['service_id'] : null);
$groupedServices = [];
foreach ($services as $svc) {
    $groupedServices[$svc['category_name']][] = $svc;
}
$skills = get_active_skills($pdo, $form['skill_ids']);

$pageTitle = $editing ? 'Edit Project / Request' : 'Post AI Project or Service Request';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><?= $editing ? 'Edit Listing' : 'Post an AI Project or Service Request' ?></h1>
        <p class="page-subtitle">Define the listing type, AI service category, budget, required skills, and written requirements.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/client/dashboard.php')) ?>">Back to Dashboard</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <?php foreach ($errors as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="card">
    <form method="post" action="<?= e(url('/client/project_form.php' . ($editing ? '?id=' . $projectId : ''))) ?>">
        <?= csrf_field() ?>

        <div class="form-row">
            <div class="form-group">
                <label for="listing_type">Listing Type *</label>
                <select id="listing_type" name="listing_type" required>
                    <option value="AI Project" <?= $form['listing_type'] === 'AI Project' ? 'selected' : '' ?>>AI Project (Custom Build)</option>
                    <option value="Service Request" <?= $form['listing_type'] === 'Service Request' ? 'selected' : '' ?>>Service Request (Targeted AI Service)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="service_id">AI Service Category &amp; Service *</label>
                <select id="service_id" name="service_id" required>
                    <option value="">-- Choose AI Service --</option>
                    <?php foreach ($groupedServices as $catName => $svcList): ?>
                        <optgroup label="<?= e($catName) ?>">
                            <?php foreach ($svcList as $svc): ?>
                                <option value="<?= (int) $svc['id'] ?>" <?= (int) $form['service_id'] === (int) $svc['id'] ? 'selected' : '' ?>>
                                    <?= e($svc['name']) ?><?= !$svc['is_active'] ? ' (Inactive)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="status">Listing Status *</label>
                <select id="status" name="status">
                    <option value="Open" <?= $form['status'] === 'Open' ? 'selected' : '' ?>>Open (Publish immediately)</option>
                    <option value="Draft" <?= $form['status'] === 'Draft' ? 'selected' : '' ?>>Draft (Save privately)</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="title">Project / Service Request Title *</label>
            <input id="title" name="title" type="text" maxlength="180" value="<?= e($form['title']) ?>" required placeholder="e.g., Customer Churn XGBoost Pipeline or RAG Document Assistant">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="budget">Budget (<?= e(app_config()['app']['currency_code']) ?>) *</label>
                <input id="budget" name="budget" type="number" step="0.01" min="1" value="<?= e((string) $form['budget']) ?>" required>
            </div>
            <div class="form-group">
                <label for="deadline">Target Deadline *</label>
                <input id="deadline" name="deadline" type="date" value="<?= e($form['deadline']) ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label for="description">Scope &amp; Description *</label>
            <textarea id="description" name="description" required minlength="20" placeholder="Describe your dataset, business problem, expected deliverables, and evaluation criteria..."><?= e($form['description']) ?></textarea>
        </div>

        <div class="form-group">
            <label>Required AI Skills * (Select all that apply)</label>
            <div class="checkbox-grid">
                <?php foreach ($skills as $sk): ?>
                    <label class="checkbox-item">
                        <input type="checkbox" name="skill_ids[]" value="<?= (int) $sk['id'] ?>" <?= in_array((int) $sk['id'], $form['skill_ids'], true) ? 'checked' : '' ?>>
                        <span><?= e($sk['name']) ?><?= !$sk['is_active'] ? ' (Inactive)' : '' ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label>Written Requirements * (At least one required)</label>
            <?php foreach ($form['requirements'] as $idx => $req): ?>
                <div class="form-row" style="margin-bottom: 0.65rem;">
                    <div>
                        <input type="text" name="req_text[]" value="<?= e($req['text']) ?>" placeholder="Requirement #<?= $idx + 1 ?> (e.g., F1-score >= 0.88 on held-out test split)">
                    </div>
                    <div style="max-width: 220px;">
                        <select name="req_priority[]" aria-label="Priority for requirement <?= $idx + 1 ?>">
                            <?php foreach (['Must Have', 'Should Have', 'Nice to Have'] as $prio): ?>
                                <option value="<?= e($prio) ?>" <?= $req['priority'] === $prio ? 'selected' : '' ?>><?= e($prio) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            <?php endforeach; ?>
            <button type="submit" name="add_requirement_row" value="1" class="btn btn-secondary btn-sm" formnovalidate>
                + Add Another Requirement Row
            </button>
        </div>

        <div class="btn-group" style="margin-top: 1.25rem;">
            <button type="submit" class="btn btn-primary"><?= $editing ? 'Save Changes' : 'Submit Listing' ?></button>
            <a class="btn btn-secondary" href="<?= e(url('/client/dashboard.php')) ?>">Cancel</a>
        </div>
    </form>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
