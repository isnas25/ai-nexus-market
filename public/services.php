<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id']) ? (int) $_GET['category_id'] : 0;

$categories = get_active_categories($pdo);

$sql = "SELECT s.id, s.name, s.description, s.base_price,
               sc.id AS category_id, sc.name AS category_name,
               COUNT(DISTINCT CASE WHEN p.status = 'Open' THEN p.id END) AS open_projects_count,
               COUNT(DISTINCT CASE WHEN u.account_status = 'Active' THEN fs.freelancer_id END) AS freelancer_count
        FROM ai_services s
        INNER JOIN service_categories sc ON sc.id = s.category_id
        LEFT JOIN projects p ON p.service_id = s.id
        LEFT JOIN freelancer_services fs ON fs.service_id = s.id
        LEFT JOIN users u ON u.id = fs.freelancer_id
        WHERE s.is_active = 1 AND sc.is_active = 1";
$params = [];
if ($categoryId > 0) {
    $sql .= ' AND sc.id = ?';
    $params[] = $categoryId;
}
$sql .= ' GROUP BY s.id, s.name, s.description, s.base_price, sc.id, sc.name
          ORDER BY sc.name ASC, s.name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$services = $stmt->fetchAll();

// Fetch freelancers offering listed services so users can inspect specialists.
$serviceIds = array_column($services, 'id');
$freelancersByService = [];
if (!empty($serviceIds)) {
    $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
    $fStmt = $pdo->prepare(
        "SELECT fs.service_id, fs.custom_rate, fs.notes,
                v.freelancer_id, v.full_name, v.headline, v.average_rating, v.review_count
         FROM freelancer_services fs
         INNER JOIN vw_freelancer_rating_summary v ON v.freelancer_id = fs.freelancer_id
         WHERE fs.service_id IN ($placeholders)
           AND v.account_status = 'Active'
         ORDER BY v.average_rating DESC, v.review_count DESC, v.full_name ASC"
    );
    $fStmt->execute($serviceIds);
    foreach ($fStmt->fetchAll() as $row) {
        $freelancersByService[(int) $row['service_id']][] = $row;
    }
}

$pageTitle = 'AI Service Catalogue';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>AI Service Catalogue</h1>
        <p class="page-subtitle">Explore specialized AI services across categories and see verified freelancers offering each capability.</p>
    </div>
</div>

<section class="card">
    <form method="get" action="<?= e(url('/services.php')) ?>" class="filter-bar">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="category_id">Filter by Service Category</label>
            <select id="category_id" name="category_id">
                <option value="0">All Active Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn btn-secondary" href="<?= e(url('/services.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<?php if (empty($services)): ?>
    <div class="empty-state">
        <strong>No active AI services match this category.</strong>
        Try resetting the category filter.
    </div>
<?php else: ?>
    <div class="grid grid-2">
        <?php foreach ($services as $svc): ?>
            <?php $sid = (int) $svc['id']; ?>
            <article class="card" style="margin-bottom: 0;">
                <div class="page-header" style="margin-bottom: 0.5rem;">
                    <div>
                        <span class="badge badge-info"><?= e($svc['category_name']) ?></span>
                        <h2 style="margin: 0.35rem 0 0 0; font-size: 1.2rem;"><?= e($svc['name']) ?></h2>
                    </div>
                    <?php if ($svc['base_price'] !== null): ?>
                        <strong>From <?= e(format_money($svc['base_price'])) ?></strong>
                    <?php endif; ?>
                </div>
                <p class="text-muted"><?= e($svc['description']) ?></p>

                <div class="btn-group" style="margin-bottom: 0.75rem;">
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/projects.php?service_id=' . $sid)) ?>">
                        Open Projects (<?= (int) $svc['open_projects_count'] ?>)
                    </a>
                </div>

                <?php if (!empty($freelancersByService[$sid])): ?>
                    <div style="border-top: 1px solid var(--border); padding-top: 0.75rem;">
                        <strong style="font-size: 0.85rem; color: var(--text-muted);">FREELANCERS OFFERING THIS SERVICE</strong>
                        <ul style="margin: 0.45rem 0 0 0; padding-left: 1.1rem;">
                            <?php foreach ($freelancersByService[$sid] as $fl): ?>
                                <li style="margin-bottom: 0.3rem;">
                                    <a href="<?= e(url('/freelancer_profile.php?id=' . (int) $fl['freelancer_id'])) ?>">
                                        <strong><?= e($fl['full_name']) ?></strong>
                                    </a>
                                    <?php if ($fl['custom_rate'] !== null): ?>
                                        &middot; <?= e(format_money($fl['custom_rate'])) ?>
                                    <?php endif; ?>
                                    <?php if ((int) $fl['review_count'] > 0): ?>
                                        &middot; <span class="stars">&#9733; <?= e((string) $fl['average_rating']) ?></span> (<?= (int) $fl['review_count'] ?>)
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <p class="text-muted" style="font-size: 0.86rem; margin-bottom: 0;">No active freelancers currently listed for this service.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
