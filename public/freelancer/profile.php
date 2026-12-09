<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('freelancer');
$freelancerId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $headline = trim((string) ($_POST['headline'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $yearsExpRaw = trim((string) ($_POST['years_experience'] ?? '0'));
        $portfolioUrl = trim((string) ($_POST['portfolio_url'] ?? ''));
        $hourlyRateRaw = trim((string) ($_POST['hourly_rate'] ?? ''));
        $availability = (string) ($_POST['availability_status'] ?? 'Available');

        $errors = [];
        if ($fullName === '' || mb_strlen($fullName) < 2) {
            $errors[] = 'Name must be at least 2 characters.';
        }
        if (!ctype_digit($yearsExpRaw) || (int) $yearsExpRaw > 60) {
            $errors[] = 'Years of experience must be between 0 and 60.';
        }
        if (!is_valid_http_url($portfolioUrl)) {
            $errors[] = 'Portfolio URL must be a valid http:// or https:// URL.';
        }
        if ($hourlyRateRaw !== '' && (!is_numeric($hourlyRateRaw) || (float) $hourlyRateRaw <= 0)) {
            $errors[] = 'Hourly rate must be a positive amount or left blank.';
        }
        if (!in_array($availability, ['Available', 'Busy', 'Unavailable'], true)) {
            $errors[] = 'Invalid availability status.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET full_name = ? WHERE id = ?')
                    ->execute([$fullName, $freelancerId]);

                $pdo->prepare(
                    'UPDATE freelancer_profiles
                     SET headline = ?, bio = ?, years_experience = ?, portfolio_url = ?, hourly_rate = ?, availability_status = ?
                     WHERE user_id = ?'
                )->execute([
                    $headline !== '' ? $headline : null,
                    $bio !== '' ? $bio : null,
                    (int) $yearsExpRaw,
                    $portfolioUrl !== '' ? $portfolioUrl : null,
                    $hourlyRateRaw !== '' ? number_format((float) $hourlyRateRaw, 2, '.', '') : null,
                    $availability,
                    $freelancerId,
                ]);
                $pdo->commit();
                set_flash('success', 'Freelancer profile updated.');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', friendly_pdo_error($e, 'Could not update profile.'));
            }
        } else {
            set_flash('error', implode(' ', $errors));
        }
        redirect('/freelancer/profile.php');
    }

    if ($action === 'add_skill') {
        $skillId = ctype_digit((string) ($_POST['skill_id'] ?? '')) ? (int) $_POST['skill_id'] : 0;
        $proficiency = (string) ($_POST['proficiency_level'] ?? 'Intermediate');

        if ($skillId <= 0 || !in_array($proficiency, ['Beginner', 'Intermediate', 'Advanced', 'Expert'], true)) {
            set_flash('error', 'Please select a valid active AI skill and proficiency level.');
            redirect('/freelancer/profile.php');
        }

        $chk = $pdo->prepare('SELECT id FROM ai_skills WHERE id = ? AND is_active = 1');
        $chk->execute([$skillId]);
        if (!$chk->fetch()) {
            set_flash('error', 'Selected AI skill is inactive or does not exist.');
            redirect('/freelancer/profile.php');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO freelancer_skills (freelancer_id, skill_id, proficiency_level)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE proficiency_level = VALUES(proficiency_level)'
        );
        $stmt->execute([$freelancerId, $skillId, $proficiency]);
        set_flash('success', 'AI skill saved to your profile.');
        redirect('/freelancer/profile.php');
    }

    if ($action === 'remove_skill') {
        $skillId = ctype_digit((string) ($_POST['skill_id'] ?? '')) ? (int) $_POST['skill_id'] : 0;
        $pdo->prepare('DELETE FROM freelancer_skills WHERE freelancer_id = ? AND skill_id = ?')
            ->execute([$freelancerId, $skillId]);
        set_flash('success', 'Skill removed from your profile.');
        redirect('/freelancer/profile.php');
    }

    if ($action === 'add_service') {
        $serviceId = ctype_digit((string) ($_POST['service_id'] ?? '')) ? (int) $_POST['service_id'] : 0;
        $customRateRaw = trim((string) ($_POST['custom_rate'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($serviceId <= 0) {
            set_flash('error', 'Please select a valid AI service.');
            redirect('/freelancer/profile.php');
        }
        if ($customRateRaw !== '' && (!is_numeric($customRateRaw) || (float) $customRateRaw <= 0)) {
            set_flash('error', 'Custom rate must be a positive number or left blank.');
            redirect('/freelancer/profile.php');
        }

        $chk = $pdo->prepare(
            'SELECT s.id
             FROM ai_services s
             INNER JOIN service_categories sc ON sc.id = s.category_id
             WHERE s.id = ? AND s.is_active = 1 AND sc.is_active = 1'
        );
        $chk->execute([$serviceId]);
        if (!$chk->fetch()) {
            set_flash('error', 'Selected AI service is inactive or does not exist.');
            redirect('/freelancer/profile.php');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO freelancer_services (freelancer_id, service_id, custom_rate, notes)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE custom_rate = VALUES(custom_rate), notes = VALUES(notes)'
        );
        $stmt->execute([
            $freelancerId,
            $serviceId,
            $customRateRaw !== '' ? number_format((float) $customRateRaw, 2, '.', '') : null,
            $notes !== '' ? $notes : null,
        ]);
        set_flash('success', 'AI service saved to your profile.');
        redirect('/freelancer/profile.php');
    }

    if ($action === 'remove_service') {
        $serviceId = ctype_digit((string) ($_POST['service_id'] ?? '')) ? (int) $_POST['service_id'] : 0;
        $pdo->prepare('DELETE FROM freelancer_services WHERE freelancer_id = ? AND service_id = ?')
            ->execute([$freelancerId, $serviceId]);
        set_flash('success', 'Service removed from your profile.');
        redirect('/freelancer/profile.php');
    }
}

$profStmt = $pdo->prepare('SELECT * FROM freelancer_profiles WHERE user_id = ? LIMIT 1');
$profStmt->execute([$freelancerId]);
$profile = $profStmt->fetch() ?: [
    'headline'            => '',
    'bio'                 => '',
    'years_experience'    => 0,
    'portfolio_url'       => '',
    'hourly_rate'         => '',
    'availability_status' => 'Available',
];

$mySkillsStmt = $pdo->prepare(
    'SELECT fs.skill_id, fs.proficiency_level, sk.name, sk.is_active
     FROM freelancer_skills fs
     INNER JOIN ai_skills sk ON sk.id = fs.skill_id
     WHERE fs.freelancer_id = ?
     ORDER BY sk.name ASC'
);
$mySkillsStmt->execute([$freelancerId]);
$mySkills = $mySkillsStmt->fetchAll();

$myServicesStmt = $pdo->prepare(
    'SELECT fs.service_id, fs.custom_rate, fs.notes, s.name, s.is_active, sc.name AS category_name
     FROM freelancer_services fs
     INNER JOIN ai_services s ON s.id = fs.service_id
     INNER JOIN service_categories sc ON sc.id = s.category_id
     WHERE fs.freelancer_id = ?
     ORDER BY sc.name ASC, s.name ASC'
);
$myServicesStmt->execute([$freelancerId]);
$myServices = $myServicesStmt->fetchAll();

$activeSkills = get_active_skills($pdo);
$activeServices = get_active_services_grouped($pdo);

$pageTitle = 'Freelancer Profile & Skills';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Freelancer Profile, AI Skills &amp; Services</h1>
        <p class="page-subtitle">Keep your portfolio, multiple AI skills, and offered AI services up to date.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/freelancer_profile.php?id=' . $freelancerId)) ?>">View Public Profile</a>
</div>

<section class="card">
    <h2>Profile Details</h2>
    <form method="post" action="<?= e(url('/freelancer/profile.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_profile">

        <div class="form-row">
            <div class="form-group">
                <label for="full_name">Display Name *</label>
                <input id="full_name" name="full_name" type="text" value="<?= e($user['full_name']) ?>" required>
            </div>
            <div class="form-group">
                <label for="headline">Professional Headline</label>
                <input id="headline" name="headline" type="text" value="<?= e($profile['headline'] ?? '') ?>" placeholder="e.g., Senior Computer Vision &amp; PyTorch Engineer">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="years_experience">Years of Experience *</label>
                <input id="years_experience" name="years_experience" type="number" min="0" max="60" value="<?= (int) $profile['years_experience'] ?>" required>
            </div>
            <div class="form-group">
                <label for="hourly_rate">Hourly Rate (<?= e(app_config()['app']['currency_code']) ?>)</label>
                <input id="hourly_rate" name="hourly_rate" type="number" step="0.01" min="1" value="<?= e((string) ($profile['hourly_rate'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label for="availability_status">Availability *</label>
                <select id="availability_status" name="availability_status">
                    <?php foreach (['Available', 'Busy', 'Unavailable'] as $avail): ?>
                        <option value="<?= e($avail) ?>" <?= ($profile['availability_status'] ?? '') === $avail ? 'selected' : '' ?>><?= e($avail) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="portfolio_url">Portfolio URL</label>
            <input id="portfolio_url" name="portfolio_url" type="url" value="<?= e($profile['portfolio_url'] ?? '') ?>" placeholder="https://github.com/your-handle">
        </div>

        <div class="form-group">
            <label for="bio">Bio &amp; AI Experience Summary</label>
            <textarea id="bio" name="bio"><?= e($profile['bio'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="btn btn-primary">Save Profile</button>
    </form>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>My AI Skills</h2>
        <form method="post" action="<?= e(url('/freelancer/profile.php')) ?>" style="margin-bottom: 1rem;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_skill">

            <div class="form-row">
                <div class="form-group">
                    <label for="skill_id">AI Skill</label>
                    <select id="skill_id" name="skill_id" required>
                        <option value="">-- Select Skill --</option>
                        <?php foreach ($activeSkills as $sk): ?>
                            <option value="<?= (int) $sk['id'] ?>"><?= e($sk['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="proficiency_level">Proficiency</label>
                    <select id="proficiency_level" name="proficiency_level">
                        <?php foreach (['Beginner', 'Intermediate', 'Advanced', 'Expert'] as $lvl): ?>
                            <option value="<?= e($lvl) ?>" <?= $lvl === 'Advanced' ? 'selected' : '' ?>><?= e($lvl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Add / Update Skill</button>
        </form>

        <?php if (empty($mySkills)): ?>
            <div class="empty-state">No skills added yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Skill</th>
                        <th>Level</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($mySkills as $ms): ?>
                        <tr>
                            <td><?= e($ms['name']) ?><?= !$ms['is_active'] ? ' <span class="badge badge-neutral">Inactive</span>' : '' ?></td>
                            <td><span class="badge badge-info"><?= e($ms['proficiency_level']) ?></span></td>
                            <td>
                                <form method="post" action="<?= e(url('/freelancer/profile.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_skill">
                                    <input type="hidden" name="skill_id" value="<?= (int) $ms['skill_id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>My Offered AI Services</h2>
        <form method="post" action="<?= e(url('/freelancer/profile.php')) ?>" style="margin-bottom: 1rem;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_service">

            <div class="form-group">
                <label for="service_id">AI Service</label>
                <select id="service_id" name="service_id" required>
                    <option value="">-- Select Service --</option>
                    <?php foreach ($activeServices as $svc): ?>
                        <option value="<?= (int) $svc['id'] ?>"><?= e($svc['category_name'] . ' — ' . $svc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="custom_rate">Custom Package Rate (Optional)</label>
                    <input id="custom_rate" name="custom_rate" type="number" step="0.01" min="1">
                </div>
                <div class="form-group">
                    <label for="notes">Service Notes (Optional)</label>
                    <input id="notes" name="notes" type="text" maxlength="255" placeholder="Deliverables or SLA notes">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Add / Update Service</button>
        </form>

        <?php if (empty($myServices)): ?>
            <div class="empty-state">No services added yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Service</th>
                        <th class="text-right">Rate</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($myServices as $msvc): ?>
                        <tr>
                            <td>
                                <strong><?= e($msvc['name']) ?></strong>
                                <?= !$msvc['is_active'] ? '<span class="badge badge-neutral">Inactive</span>' : '' ?>
                                <div class="text-muted" style="font-size: 0.82rem;"><?= e($msvc['category_name']) ?></div>
                            </td>
                            <td class="text-right"><?= $msvc['custom_rate'] !== null ? e(format_money($msvc['custom_rate'])) : 'Quote' ?></td>
                            <td>
                                <form method="post" action="<?= e(url('/freelancer/profile.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_service">
                                    <input type="hidden" name="service_id" value="<?= (int) $msvc['service_id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
