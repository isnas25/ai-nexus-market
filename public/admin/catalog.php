<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_category') {
            $id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '') {
                throw new InvalidArgumentException('Category name is required.');
            }
            if ($id > 0) {
                $pdo->prepare('UPDATE service_categories SET name = ?, description = ?, is_active = ? WHERE id = ?')
                    ->execute([$name, $description !== '' ? $description : null, $isActive, $id]);
                set_flash('success', 'Service category updated.');
            } else {
                $pdo->prepare('INSERT INTO service_categories (name, description, is_active) VALUES (?, ?, ?)')
                    ->execute([$name, $description !== '' ? $description : null, $isActive]);
                set_flash('success', 'Service category added.');
            }
        } elseif ($action === 'toggle_category') {
            $id = (int) ($_POST['id'] ?? 0);
            $newState = ((int) ($_POST['new_state'] ?? 0)) === 1 ? 1 : 0;
            $pdo->prepare('UPDATE service_categories SET is_active = ? WHERE id = ?')->execute([$newState, $id]);
            set_flash('success', 'Service category status updated (historical references preserved).');
        } elseif ($action === 'save_service') {
            $id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
            $categoryId = ctype_digit((string) ($_POST['category_id'] ?? '')) ? (int) $_POST['category_id'] : 0;
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $basePriceRaw = trim((string) ($_POST['base_price'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($categoryId <= 0 || $name === '') {
                throw new InvalidArgumentException('Service category and name are required.');
            }
            if ($basePriceRaw !== '' && (!is_numeric($basePriceRaw) || (float) $basePriceRaw <= 0)) {
                throw new InvalidArgumentException('Base price must be positive or blank.');
            }
            $basePrice = $basePriceRaw !== '' ? number_format((float) $basePriceRaw, 2, '.', '') : null;

            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE ai_services SET category_id = ?, name = ?, description = ?, base_price = ?, is_active = ? WHERE id = ?'
                )->execute([$categoryId, $name, $description !== '' ? $description : null, $basePrice, $isActive, $id]);
                set_flash('success', 'AI service updated.');
            } else {
                $pdo->prepare(
                    'INSERT INTO ai_services (category_id, name, description, base_price, is_active) VALUES (?, ?, ?, ?, ?)'
                )->execute([$categoryId, $name, $description !== '' ? $description : null, $basePrice, $isActive]);
                set_flash('success', 'AI service added.');
            }
        } elseif ($action === 'toggle_service') {
            $id = (int) ($_POST['id'] ?? 0);
            $newState = ((int) ($_POST['new_state'] ?? 0)) === 1 ? 1 : 0;
            $pdo->prepare('UPDATE ai_services SET is_active = ? WHERE id = ?')->execute([$newState, $id]);
            set_flash('success', 'AI service status updated (historical references preserved).');
        } elseif ($action === 'save_skill') {
            $id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '') {
                throw new InvalidArgumentException('Skill name is required.');
            }
            if ($id > 0) {
                $pdo->prepare('UPDATE ai_skills SET name = ?, description = ?, is_active = ? WHERE id = ?')
                    ->execute([$name, $description !== '' ? $description : null, $isActive, $id]);
                set_flash('success', 'AI skill updated.');
            } else {
                $pdo->prepare('INSERT INTO ai_skills (name, description, is_active) VALUES (?, ?, ?)')
                    ->execute([$name, $description !== '' ? $description : null, $isActive]);
                set_flash('success', 'AI skill added.');
            }
        } elseif ($action === 'toggle_skill') {
            $id = (int) ($_POST['id'] ?? 0);
            $newState = ((int) ($_POST['new_state'] ?? 0)) === 1 ? 1 : 0;
            $pdo->prepare('UPDATE ai_skills SET is_active = ? WHERE id = ?')->execute([$newState, $id]);
            set_flash('success', 'AI skill status updated (historical references preserved).');
        }
    } catch (Throwable $e) {
        set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
    }
    redirect('/admin/catalog.php');
}

$categories = $pdo->query('SELECT * FROM service_categories ORDER BY name ASC')->fetchAll();
$services = $pdo->query(
    'SELECT s.*, sc.name AS category_name
     FROM ai_services s
     INNER JOIN service_categories sc ON sc.id = s.category_id
     ORDER BY sc.name ASC, s.name ASC'
)->fetchAll();
$skills = $pdo->query('SELECT * FROM ai_skills ORDER BY name ASC')->fetchAll();

// Optional edit prefill via GET
$editCat = null;
if (isset($_GET['edit_cat']) && ctype_digit((string) $_GET['edit_cat'])) {
    foreach ($categories as $c) {
        if ((int) $c['id'] === (int) $_GET['edit_cat']) $editCat = $c;
    }
}
$editSvc = null;
if (isset($_GET['edit_svc']) && ctype_digit((string) $_GET['edit_svc'])) {
    foreach ($services as $s) {
        if ((int) $s['id'] === (int) $_GET['edit_svc']) $editSvc = $s;
    }
}
$editSkill = null;
if (isset($_GET['edit_skill']) && ctype_digit((string) $_GET['edit_skill'])) {
    foreach ($skills as $sk) {
        if ((int) $sk['id'] === (int) $_GET['edit_skill']) $editSkill = $sk;
    }
}

$pageTitle = 'AI Catalog Management';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>AI Categories, Services &amp; Skills Catalog</h1>
        <p class="page-subtitle">Add, edit, or deactivate catalog entries. Records are deactivated (never hard-deleted) to preserve project &amp; freelancer history.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/admin/dashboard.php')) ?>">Admin Home</a>
</div>

<div class="grid grid-3">
    <!-- Service Categories -->
    <section class="card">
        <h2><?= $editCat ? 'Edit Category' : 'Add Service Category' ?></h2>
        <form method="post" action="<?= e(url('/admin/catalog.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_category">
            <input type="hidden" name="id" value="<?= (int) ($editCat['id'] ?? 0) ?>">

            <div class="form-group">
                <label for="cat_name">Category Name *</label>
                <input id="cat_name" name="name" type="text" value="<?= e($editCat['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="cat_desc">Description</label>
                <textarea id="cat_desc" name="description"><?= e($editCat['description'] ?? '') ?></textarea>
            </div>
            <label class="checkbox-item" style="margin-bottom: 1rem;">
                <input type="checkbox" name="is_active" value="1" <?= (!$editCat || (int) $editCat['is_active'] === 1) ? 'checked' : '' ?>>
                <span>Active</span>
            </label>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary btn-sm"><?= $editCat ? 'Update' : 'Add' ?> Category</button>
                <?php if ($editCat): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php')) ?>">Cancel</a><?php endif; ?>
            </div>
        </form>
    </section>

    <!-- AI Services -->
    <section class="card">
        <h2><?= $editSvc ? 'Edit AI Service' : 'Add AI Service' ?></h2>
        <form method="post" action="<?= e(url('/admin/catalog.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_service">
            <input type="hidden" name="id" value="<?= (int) ($editSvc['id'] ?? 0) ?>">

            <div class="form-group">
                <label for="svc_cat">Category *</label>
                <select id="svc_cat" name="category_id" required>
                    <option value="">-- Select Category --</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) ($editSvc['category_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="svc_name">Service Name *</label>
                <input id="svc_name" name="name" type="text" value="<?= e($editSvc['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="svc_price">Base Price (Optional)</label>
                <input id="svc_price" name="base_price" type="number" step="0.01" min="1" value="<?= e((string) ($editSvc['base_price'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label for="svc_desc">Description</label>
                <textarea id="svc_desc" name="description"><?= e($editSvc['description'] ?? '') ?></textarea>
            </div>
            <label class="checkbox-item" style="margin-bottom: 1rem;">
                <input type="checkbox" name="is_active" value="1" <?= (!$editSvc || (int) $editSvc['is_active'] === 1) ? 'checked' : '' ?>>
                <span>Active</span>
            </label>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary btn-sm"><?= $editSvc ? 'Update' : 'Add' ?> Service</button>
                <?php if ($editSvc): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php')) ?>">Cancel</a><?php endif; ?>
            </div>
        </form>
    </section>

    <!-- AI Skills -->
    <section class="card">
        <h2><?= $editSkill ? 'Edit AI Skill' : 'Add AI Skill' ?></h2>
        <form method="post" action="<?= e(url('/admin/catalog.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_skill">
            <input type="hidden" name="id" value="<?= (int) ($editSkill['id'] ?? 0) ?>">

            <div class="form-group">
                <label for="sk_name">Skill Name *</label>
                <input id="sk_name" name="name" type="text" value="<?= e($editSkill['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="sk_desc">Description</label>
                <input id="sk_desc" name="description" type="text" value="<?= e($editSkill['description'] ?? '') ?>">
            </div>
            <label class="checkbox-item" style="margin-bottom: 1rem;">
                <input type="checkbox" name="is_active" value="1" <?= (!$editSkill || (int) $editSkill['is_active'] === 1) ? 'checked' : '' ?>>
                <span>Active</span>
            </label>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary btn-sm"><?= $editSkill ? 'Update' : 'Add' ?> Skill</button>
                <?php if ($editSkill): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php')) ?>">Cancel</a><?php endif; ?>
            </div>
        </form>
    </section>
</div>

<section class="card">
    <h2>Service Categories</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Description</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr>
                    <td><strong><?= e($c['name']) ?></strong></td>
                    <td><?= e($c['description']) ?></td>
                    <td><span class="badge <?= (int) $c['is_active'] === 1 ? 'badge-success' : 'badge-neutral' ?>"><?= (int) $c['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                    <td>
                        <div class="btn-group">
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php?edit_cat=' . (int) $c['id'])) ?>">Edit</a>
                            <form method="post" action="<?= e(url('/admin/catalog.php')) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_category">
                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <input type="hidden" name="new_state" value="<?= (int) $c['is_active'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-sm <?= (int) $c['is_active'] === 1 ? 'btn-danger' : 'btn-success' ?>">
                                    <?= (int) $c['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>AI Services</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Service</th><th>Category</th><th class="text-right">Base Price</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($services as $s): ?>
                <tr>
                    <td><strong><?= e($s['name']) ?></strong></td>
                    <td><?= e($s['category_name']) ?></td>
                    <td class="text-right"><?= $s['base_price'] !== null ? e(format_money($s['base_price'])) : '—' ?></td>
                    <td><span class="badge <?= (int) $s['is_active'] === 1 ? 'badge-success' : 'badge-neutral' ?>"><?= (int) $s['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                    <td>
                        <div class="btn-group">
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php?edit_svc=' . (int) $s['id'])) ?>">Edit</a>
                            <form method="post" action="<?= e(url('/admin/catalog.php')) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_service">
                                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                <input type="hidden" name="new_state" value="<?= (int) $s['is_active'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-sm <?= (int) $s['is_active'] === 1 ? 'btn-danger' : 'btn-success' ?>">
                                    <?= (int) $s['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>AI Skills</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Skill</th><th>Description</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($skills as $sk): ?>
                <tr>
                    <td><strong><?= e($sk['name']) ?></strong></td>
                    <td><?= e($sk['description']) ?></td>
                    <td><span class="badge <?= (int) $sk['is_active'] === 1 ? 'badge-success' : 'badge-neutral' ?>"><?= (int) $sk['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                    <td>
                        <div class="btn-group">
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/catalog.php?edit_skill=' . (int) $sk['id'])) ?>">Edit</a>
                            <form method="post" action="<?= e(url('/admin/catalog.php')) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_skill">
                                <input type="hidden" name="id" value="<?= (int) $sk['id'] ?>">
                                <input type="hidden" name="new_state" value="<?= (int) $sk['is_active'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-sm <?= (int) $sk['is_active'] === 1 ? 'btn-danger' : 'btn-success' ?>">
                                    <?= (int) $sk['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
