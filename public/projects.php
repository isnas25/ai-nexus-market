<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$serviceId = isset($_GET['service_id']) && ctype_digit((string) $_GET['service_id']) ? (int) $_GET['service_id'] : 0;
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id']) ? (int) $_GET['category_id'] : 0;
$skillId = isset($_GET['skill_id']) && ctype_digit((string) $_GET['skill_id']) ? (int) $_GET['skill_id'] : 0;
$listingType = trim((string) ($_GET['listing_type'] ?? ''));
$search = trim((string) ($_GET['q'] ?? ''));

$categories = get_active_categories($pdo);
$services = get_active_services_grouped($pdo);
$skills = get_active_skills($pdo);

$where = ["p.status = 'Open'"];
$params = [];

if ($serviceId > 0) {
    $where[] = 'p.service_id = ?';
    $params[] = $serviceId;
}
if ($categoryId > 0) {
    $where[] = 's.category_id = ?';
    $params[] = $categoryId;
}
if ($skillId > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM project_skills ps WHERE ps.project_id = p.id AND ps.skill_id = ?)';
    $params[] = $skillId;
}
if (in_array($listingType, ['AI Project', 'Service Request'], true)) {
    $where[] = 'p.listing_type = ?';
    $params[] = $listingType;
}
if ($search !== '') {
    $where[] = '(p.title LIKE ? OR p.description LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql = 'SELECT p.id, p.listing_type, p.title, p.description, p.budget, p.deadline, p.status, p.created_at,
               s.name AS service_name, sc.name AS category_name,
               cu.full_name AS client_name, cp.client_type, cp.organization_name,
               (SELECT COUNT(*) FROM proposals pr WHERE pr.project_id = p.id AND pr.status = \'Pending\') AS pending_proposal_count
        FROM projects p
        INNER JOIN ai_services s ON s.id = p.service_id
        INNER JOIN service_categories sc ON sc.id = s.category_id
        INNER JOIN users cu ON cu.id = p.client_id
        INNER JOIN client_profiles cp ON cp.user_id = p.client_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY p.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$projects = $stmt->fetchAll();

// Preload required skills for displayed projects without N+1 queries.
$projectIds = array_column($projects, 'id');
$skillsByProject = [];
if (!empty($projectIds)) {
    $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
    $skStmt = $pdo->prepare(
        "SELECT ps.project_id, sk.name
         FROM project_skills ps
         INNER JOIN ai_skills sk ON sk.id = ps.skill_id
         WHERE ps.project_id IN ($placeholders)
         ORDER BY sk.name ASC"
    );
    $skStmt->execute($projectIds);
    foreach ($skStmt->fetchAll() as $row) {
        $skillsByProject[(int) $row['project_id']][] = $row['name'];
    }
}

$pageTitle = 'Browse Open Projects';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Open AI Projects &amp; Service Requests</h1>
        <p class="page-subtitle">Filter open listings by category, AI service, required skill, or listing type.</p>
    </div>
    <?php if ($user && $user['role'] === 'client'): ?>
        <a class="btn btn-primary" href="<?= e(url('/client/project_form.php')) ?>">+ Post AI Project / Service Request</a>
    <?php endif; ?>
</div>

<section class="card">
    <form method="get" action="<?= e(url('/projects.php')) ?>" class="filter-bar">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="q">Keyword</label>
            <input id="q" name="q" type="text" value="<?= e($search) ?>" placeholder="Search title or summary...">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="0">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="service_id">AI Service</label>
            <select id="service_id" name="service_id">
                <option value="0">All Services</option>
                <?php foreach ($services as $svc): ?>
                    <option value="<?= (int) $svc['id'] ?>" <?= $serviceId === (int) $svc['id'] ? 'selected' : '' ?>>
                        <?= e($svc['category_name'] . ' — ' . $svc['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="skill_id">Required Skill</label>
            <select id="skill_id" name="skill_id">
                <option value="0">Any Skill</option>
                <?php foreach ($skills as $sk): ?>
                    <option value="<?= (int) $sk['id'] ?>" <?= $skillId === (int) $sk['id'] ? 'selected' : '' ?>>
                        <?= e($sk['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="listing_type">Listing Type</label>
            <select id="listing_type" name="listing_type">
                <option value="">All Types</option>
                <option value="AI Project" <?= $listingType === 'AI Project' ? 'selected' : '' ?>>AI Project</option>
                <option value="Service Request" <?= $listingType === 'Service Request' ? 'selected' : '' ?>>Service Request</option>
            </select>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary">Apply Filters</button>
            <a class="btn btn-secondary" href="<?= e(url('/projects.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<?php if (empty($projects)): ?>
    <div class="empty-state">
        <strong>No open projects matched your filters.</strong>
        Try broadening your service, skill, or keyword selection.
    </div>
<?php else: ?>
    <div class="grid grid-2">
        <?php foreach ($projects as $proj): ?>
            <?php $pid = (int) $proj['id']; ?>
            <article class="card" style="margin-bottom: 0;">
                <div class="page-header" style="margin-bottom: 0.5rem;">
                    <div>
                        <span class="badge badge-neutral"><?= e($proj['listing_type']) ?></span>
                        <span class="badge badge-success"><?= e($proj['status']) ?></span>
                    </div>
                    <strong><?= e(format_money($proj['budget'])) ?></strong>
                </div>

                <h2 style="margin: 0.3rem 0; font-size: 1.2rem;">
                    <a href="<?= e(url('/project_detail.php?id=' . $pid)) ?>"><?= e($proj['title']) ?></a>
                </h2>

                <div class="text-muted" style="font-size: 0.88rem; margin-bottom: 0.55rem;">
                    <?= e($proj['category_name']) ?> &rarr; <?= e($proj['service_name']) ?>
                    &middot; Client: <?= e($proj['organization_name'] ?: $proj['client_name']) ?>
                    &middot; Deadline: <?= e(format_date($proj['deadline'])) ?>
                </div>

                <p style="margin: 0.4rem 0 0.7rem 0;">
                    <?= e(mb_strimwidth($proj['description'], 0, 180, '...')) ?>
                </p>

                <?php if (!empty($skillsByProject[$pid])): ?>
                    <div class="tag-list">
                        <?php foreach ($skillsByProject[$pid] as $skName): ?>
                            <span class="tag"><?= e($skName) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="btn-group" style="margin-top: 0.85rem; justify-content: space-between;">
                    <span class="text-muted" style="font-size: 0.85rem;">
                        <?= (int) $proj['pending_proposal_count'] ?> pending proposal(s)
                    </span>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('/project_detail.php?id=' . $pid)) ?>">
                        View Details<?= ($user && $user['role'] === 'freelancer') ? ' &amp; Propose' : '' ?>
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
