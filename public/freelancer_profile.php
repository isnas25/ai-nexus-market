<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$freelancerId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

if ($freelancerId <= 0) {
    set_flash('error', 'Freelancer not found.');
    redirect('/services.php');
}

$stmt = $pdo->prepare(
    'SELECT v.*, fp.bio, fp.portfolio_url
     FROM vw_freelancer_rating_summary v
     INNER JOIN freelancer_profiles fp ON fp.user_id = v.freelancer_id
     WHERE v.freelancer_id = ?
     LIMIT 1'
);
$stmt->execute([$freelancerId]);
$profile = $stmt->fetch();

if (!$profile) {
    http_response_code(404);
    set_flash('error', 'Freelancer profile not found.');
    redirect('/services.php');
}

$skillsStmt = $pdo->prepare(
    'SELECT sk.name, fs.proficiency_level
     FROM freelancer_skills fs
     INNER JOIN ai_skills sk ON sk.id = fs.skill_id
     WHERE fs.freelancer_id = ?
     ORDER BY sk.name ASC'
);
$skillsStmt->execute([$freelancerId]);
$skills = $skillsStmt->fetchAll();

$servicesStmt = $pdo->prepare(
    'SELECT s.name, sc.name AS category_name, fs.custom_rate, fs.notes
     FROM freelancer_services fs
     INNER JOIN ai_services s ON s.id = fs.service_id
     INNER JOIN service_categories sc ON sc.id = s.category_id
     WHERE fs.freelancer_id = ?
     ORDER BY sc.name ASC, s.name ASC'
);
$servicesStmt->execute([$freelancerId]);
$services = $servicesStmt->fetchAll();

$reviewsStmt = $pdo->prepare(
    'SELECT r.rating, r.comment, r.created_at, u.full_name AS reviewer_name, p.title AS project_title
     FROM reviews r
     INNER JOIN users u ON u.id = r.reviewer_id
     INNER JOIN assignments a ON a.id = r.assignment_id
     INNER JOIN projects p ON p.id = a.project_id
     WHERE r.reviewee_id = ?
     ORDER BY r.created_at DESC'
);
$reviewsStmt->execute([$freelancerId]);
$reviews = $reviewsStmt->fetchAll();

$pageTitle = $profile['full_name'] . ' — Freelancer Profile';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <div class="btn-group" style="margin-bottom: 0.4rem;">
            <span class="badge <?= e(status_badge_class($profile['availability_status'])) ?>"><?= e($profile['availability_status']) ?></span>
            <span class="badge <?= e(status_badge_class($profile['account_status'])) ?>"><?= e($profile['account_status']) ?></span>
        </div>
        <h1><?= e($profile['full_name']) ?></h1>
        <p class="page-subtitle"><?= e($profile['headline'] ?: 'AI Specialist') ?></p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/services.php')) ?>">Back to Services</a>
</div>

<div class="grid grid-4" style="margin-bottom: 1.25rem;">
    <div class="stat-card">
        <div class="stat-label">Experience</div>
        <div class="stat-value"><?= (int) $profile['years_experience'] ?> yrs</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Hourly Rate</div>
        <div class="stat-value"><?= $profile['hourly_rate'] !== null ? e(format_money($profile['hourly_rate'])) : 'N/A' ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Average Rating</div>
        <div class="stat-value">
            <?= (int) $profile['review_count'] > 0 ? e((string) $profile['average_rating']) . ' / 5' : 'No ratings' ?>
        </div>
        <div class="stat-note"><?= (int) $profile['review_count'] ?> review(s)</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Completed Assignments</div>
        <div class="stat-value"><?= (int) $profile['completed_assignments'] ?></div>
    </div>
</div>

<div class="grid grid-2">
    <section class="card">
        <h2>About &amp; Skills</h2>
        <p style="white-space: pre-line;"><?= e($profile['bio'] ?: 'No bio provided yet.') ?></p>

        <?php if (!empty($profile['portfolio_url'])): ?>
            <p>
                <strong>Portfolio:</strong>
                <a href="<?= e($profile['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer">
                    <?= e($profile['portfolio_url']) ?>
                </a>
            </p>
        <?php endif; ?>

        <h3>AI Skills</h3>
        <?php if (empty($skills)): ?>
            <p class="text-muted">No skills listed yet.</p>
        <?php else: ?>
            <div class="tag-list">
                <?php foreach ($skills as $sk): ?>
                    <span class="tag"><?= e($sk['name']) ?> (<?= e($sk['proficiency_level']) ?>)</span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Offered AI Services</h2>
        <?php if (empty($services)): ?>
            <div class="empty-state">No services attached to this profile yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Service</th>
                        <th>Category</th>
                        <th class="text-right">Custom Rate</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($services as $svc): ?>
                        <tr>
                            <td>
                                <strong><?= e($svc['name']) ?></strong>
                                <?php if (!empty($svc['notes'])): ?>
                                    <div class="text-muted" style="font-size: 0.84rem;"><?= e($svc['notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($svc['category_name']) ?></td>
                            <td class="text-right"><?= $svc['custom_rate'] !== null ? e(format_money($svc['custom_rate'])) : 'Quote' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <h2>Client Reviews</h2>
    <?php if (empty($reviews)): ?>
        <div class="empty-state">No reviews yet.</div>
    <?php else: ?>
        <?php foreach ($reviews as $rev): ?>
            <div class="card" style="background: var(--surface-muted); margin-bottom: 0.75rem;">
                <div class="btn-group" style="justify-content: space-between;">
                    <strong><?= e($rev['project_title']) ?></strong>
                    <span class="stars"><?= str_repeat('&#9733;', (int) $rev['rating']) ?> (<?= (int) $rev['rating'] ?>/5)</span>
                </div>
                <p style="margin: 0.45rem 0;"><?= e($rev['comment']) ?></p>
                <small class="text-muted">Reviewed by <?= e($rev['reviewer_name']) ?> on <?= e(format_datetime($rev['created_at'])) ?></small>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
