<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$existingUser = current_user();
if ($existingUser) {
    redirect(role_dashboard_path($existingUser['role']));
}

$form = [
    'full_name'         => '',
    'email'             => '',
    'role'              => 'client',
    'client_type'       => 'Individual',
    'organization_name' => '',
    'headline'          => '',
    'years_experience'  => '0',
    'portfolio_url'     => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $form['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['role'] = (string) ($_POST['role'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $form['client_type'] = (string) ($_POST['client_type'] ?? 'Individual');
    $form['organization_name'] = trim((string) ($_POST['organization_name'] ?? ''));
    $form['headline'] = trim((string) ($_POST['headline'] ?? ''));
    $form['years_experience'] = (string) ($_POST['years_experience'] ?? '0');
    $form['portfolio_url'] = trim((string) ($_POST['portfolio_url'] ?? ''));

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
        $errors[] = 'Full name must be at least 2 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    // Enforce that public registration only creates client or freelancer accounts.
    if (!in_array($form['role'], ['client', 'freelancer'], true)) {
        $errors[] = 'Public registration is only available for Client or Freelancer accounts.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if ($form['role'] === 'client') {
        if (!in_array($form['client_type'], ['Individual', 'Organization'], true)) {
            $errors[] = 'Invalid client type selected.';
        }
        if ($form['client_type'] === 'Organization' && $form['organization_name'] === '') {
            $errors[] = 'Organization name is required when registering as an Organization.';
        }
    }

    if ($form['role'] === 'freelancer') {
        if (!ctype_digit($form['years_experience']) || (int) $form['years_experience'] > 60) {
            $errors[] = 'Years of experience must be a whole number between 0 and 60.';
        }
        if (!is_valid_http_url($form['portfolio_url'])) {
            $errors[] = 'Portfolio URL must be a valid http:// or https:// URL.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "INSERT INTO users (email, password_hash, full_name, role, account_status)
                 VALUES (?, ?, ?, ?, 'Active')"
            );
            $stmt->execute([$form['email'], $hash, $form['full_name'], $form['role']]);
            $newUserId = (int) $pdo->lastInsertId();

            if ($form['role'] === 'client') {
                $orgName = $form['client_type'] === 'Organization' ? $form['organization_name'] : null;
                $cStmt = $pdo->prepare(
                    'INSERT INTO client_profiles (user_id, client_type, organization_name)
                     VALUES (?, ?, ?)'
                );
                $cStmt->execute([$newUserId, $form['client_type'], $orgName]);
            } else {
                $fStmt = $pdo->prepare(
                    'INSERT INTO freelancer_profiles (user_id, headline, years_experience, portfolio_url)
                     VALUES (?, ?, ?, ?)'
                );
                $fStmt->execute([
                    $newUserId,
                    $form['headline'] !== '' ? $form['headline'] : null,
                    (int) $form['years_experience'],
                    $form['portfolio_url'] !== '' ? $form['portfolio_url'] : null,
                ]);
            }

            $pdo->commit();

            login_user([
                'id'   => $newUserId,
                'role' => $form['role'],
            ]);
            set_flash('success', 'Account created successfully! Welcome to ' . get_platform_name($pdo) . '.');
            redirect(role_dashboard_path($form['role']));
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = friendly_pdo_error($e, 'Could not complete registration.');
        }
    }
}

$pageTitle = 'Register';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="card" style="max-width: 780px; margin: 0 auto;">
    <h1>Create an Account</h1>
    <p class="page-subtitle" style="margin-bottom: 1.25rem;">
        Register as a Client / Organization to post AI projects, or as a Freelancer to offer AI services.
        Administrator and Manager accounts are provisioned via demo setup only.
    </p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/register.php')) ?>">
        <?= csrf_field() ?>

        <div class="form-row">
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input id="full_name" name="full_name" type="text" value="<?= e($form['full_name']) ?>" required>
            </div>
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input id="email" name="email" type="email" value="<?= e($form['email']) ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="role">Account Role *</label>
                <select id="role" name="role" required>
                    <option value="client" <?= $form['role'] === 'client' ? 'selected' : '' ?>>Client / Organization</option>
                    <option value="freelancer" <?= $form['role'] === 'freelancer' ? 'selected' : '' ?>>Freelancer (AI Specialist)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="password">Password (min 8 chars) *</label>
                <input id="password" name="password" type="password" minlength="8" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password *</label>
                <input id="confirm_password" name="confirm_password" type="password" minlength="8" required>
            </div>
        </div>

        <div class="grid grid-2" style="margin-top: 0.5rem;">
            <div class="card" style="background: var(--surface-muted); margin-bottom: 0;">
                <h3>Client / Organization Details</h3>
                <p class="help-text">Fill these fields if registering as a Client / Organization.</p>
                <div class="form-group">
                    <label for="client_type">Client Type</label>
                    <select id="client_type" name="client_type">
                        <option value="Individual" <?= $form['client_type'] === 'Individual' ? 'selected' : '' ?>>Individual</option>
                        <option value="Organization" <?= $form['client_type'] === 'Organization' ? 'selected' : '' ?>>Organization</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="organization_name">Organization Name (if Organization)</label>
                    <input id="organization_name" name="organization_name" type="text" value="<?= e($form['organization_name']) ?>">
                </div>
            </div>

            <div class="card" style="background: var(--surface-muted); margin-bottom: 0;">
                <h3>Freelancer Starter Details</h3>
                <p class="help-text">Fill these fields if registering as a Freelancer (you can add skills &amp; services after signup).</p>
                <div class="form-group">
                    <label for="headline">Professional Headline</label>
                    <input id="headline" name="headline" type="text" value="<?= e($form['headline']) ?>" placeholder="e.g., NLP &amp; Machine Learning Engineer">
                </div>
                <div class="form-row">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="years_experience">Years Experience</label>
                        <input id="years_experience" name="years_experience" type="number" min="0" max="60" value="<?= e($form['years_experience']) ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="portfolio_url">Portfolio URL</label>
                        <input id="portfolio_url" name="portfolio_url" type="url" value="<?= e($form['portfolio_url']) ?>" placeholder="https://...">
                    </div>
                </div>
            </div>
        </div>

        <div class="btn-group" style="margin-top: 1.25rem;">
            <button type="submit" class="btn btn-primary">Create Account</button>
            <a class="btn btn-secondary" href="<?= e(url('/login.php')) ?>">Already have an account? Sign In</a>
        </div>
    </form>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
