<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = current_user();
$platformName = get_platform_name($pdo);
$pageTitle = 'Home';

$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM projects WHERE status = 'Open') AS open_projects,
        (SELECT COUNT(*) FROM projects WHERE status = 'Completed') AS completed_projects,
        (SELECT COUNT(*) FROM ai_services WHERE is_active = 1) AS active_services,
        (SELECT COUNT(*) FROM users WHERE role = 'freelancer' AND account_status = 'Active') AS active_freelancers"
)->fetch();

$categories = $pdo->query(
    'SELECT sc.id, sc.name, sc.description,
            COUNT(DISTINCT CASE WHEN s.is_active = 1 THEN s.id END) AS service_count
     FROM service_categories sc
     LEFT JOIN ai_services s ON s.category_id = sc.id
     WHERE sc.is_active = 1
     GROUP BY sc.id, sc.name, sc.description
     ORDER BY sc.name ASC'
)->fetchAll();

$recentProjects = $pdo->query(
    "SELECT p.id, p.title, p.listing_type, p.budget, p.deadline, p.created_at,
            s.name AS service_name, sc.name AS category_name,
            u.full_name AS client_name, cp.organization_name
     FROM projects p
     INNER JOIN ai_services s ON s.id = p.service_id
     INNER JOIN service_categories sc ON sc.id = s.category_id
     INNER JOIN users u ON u.id = p.client_id
     INNER JOIN client_profiles cp ON cp.user_id = p.client_id
     WHERE p.status = 'Open'
     ORDER BY p.created_at DESC
     LIMIT 6"
)->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="hero">
    <h1>Connect AI Talent with Real-World Projects &amp; Services</h1>
    <p>
        <?= e($platformName) ?> brings together organizations, individual clients, and specialized AI engineers across
        Machine Learning, Deep Learning, NLP, Computer Vision, Generative AI, and Data Analytics.
    </p>
    <div class="hero-actions">
        <a class="btn btn-primary" href="<?= e(url('/projects.php')) ?>">Browse Open Projects</a>
        <a class="btn btn-secondary" href="<?= e(url('/services.php')) ?>">Explore AI Service Catalogue</a>
        <?php if ($user): ?>
            <a class="btn btn-success" href="<?= e(url(role_dashboard_path($user['role']))) ?>">Go to My Dashboard</a>
        <?php else: ?>
            <a class="btn btn-success" href="<?= e(url('/register.php')) ?>">Create Account</a>
            <a class="btn btn-secondary" href="<?= e(url('/login.php')) ?>">Sign In</a>
        <?php endif; ?>
    </div>
</section>

<section class="grid grid-4" aria-label="Platform overview metrics">
    <div class="stat-card">
        <div class="stat-label">Open Listings</div>
        <div class="stat-value"><?= (int) ($stats['open_projects'] ?? 0) ?></div>
        <div class="stat-note">AI Projects &amp; Service Requests</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active AI Services</div>
        <div class="stat-value"><?= (int) ($stats['active_services'] ?? 0) ?></div>
        <div class="stat-note">Across 6 AI Domains</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Verified Freelancers</div>
        <div class="stat-value"><?= (int) ($stats['active_freelancers'] ?? 0) ?></div>
        <div class="stat-note">Active specialist profiles</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Completed Projects</div>
        <div class="stat-value"><?= (int) ($stats['completed_projects'] ?? 0) ?></div>
        <div class="stat-note">Delivered &amp; reviewed</div>
    </div>
</section>

<section class="card" style="margin-top: 1.5rem;">
    <div class="page-header" style="margin-bottom: 1rem;">
        <div>
            <h2>AI Service Domains</h2>
            <p class="page-subtitle">Browse active AI capabilities available on the platform.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/services.php')) ?>">View Full Catalogue</a>
    </div>

    <div class="grid grid-3">
        <?php foreach ($categories as $cat): ?>
            <div class="card" style="margin-bottom: 0; background: var(--surface-muted);">
                <h3><?= e($cat['name']) ?></h3>
                <p class="text-muted" style="font-size: 0.9rem;"><?= e($cat['description']) ?></p>
                <div class="btn-group">
                    <span class="badge badge-info"><?= (int) $cat['service_count'] ?> active services</span>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/services.php?category_id=' . (int) $cat['id'])) ?>">Browse</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="card">
    <div class="page-header" style="margin-bottom: 1rem;">
        <div>
            <h2>Latest Open Projects &amp; Service Requests</h2>
            <p class="page-subtitle">Clients can post full AI projects or targeted service requests.</p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= e(url('/projects.php')) ?>">See All Open Listings</a>
    </div>

    <?php if (empty($recentProjects)): ?>
        <div class="empty-state">
            <strong>No open projects available right now.</strong>
            Check back soon or register as a client to post a new AI project.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Domain / Service</th>
                    <th>Client</th>
                    <th class="text-right">Budget</th>
                    <th>Deadline</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentProjects as $proj): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/project_detail.php?id=' . (int) $proj['id'])) ?>">
                                <strong><?= e($proj['title']) ?></strong>
                            </a>
                        </td>
                        <td><span class="badge badge-neutral"><?= e($proj['listing_type']) ?></span></td>
                        <td>
                            <div><?= e($proj['service_name']) ?></div>
                            <small class="text-muted"><?= e($proj['category_name']) ?></small>
                        </td>
                        <td><?= e($proj['organization_name'] ?: $proj['client_name']) ?></td>
                        <td class="text-right"><strong><?= e(format_money($proj['budget'])) ?></strong></td>
                        <td><?= e(format_date($proj['deadline'])) ?></td>
                        <td>
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('/project_detail.php?id=' . (int) $proj['id'])) ?>">Details</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
