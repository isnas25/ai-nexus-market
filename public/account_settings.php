<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_login();

$clientProfile = null;
if ($user['role'] === 'client') {
    $cpStmt = $pdo->prepare('SELECT * FROM client_profiles WHERE user_id = ?');
    $cpStmt->execute([(int) $user['id']]);
    $clientProfile = $cpStmt->fetch() ?: [
        'client_type'       => 'Individual',
        'organization_name' => '',
        'industry'          => '',
        'website_url'       => '',
        'bio'               => '',
        'location'          => '',
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_account') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        if ($fullName === '' || mb_strlen($fullName) < 2) {
            set_flash('error', 'Full name must be at least 2 characters.');
            redirect('/account_settings.php');
        }

        try {
            $pdo->beginTransaction();
            $uStmt = $pdo->prepare('UPDATE users SET full_name = ? WHERE id = ?');
            $uStmt->execute([$fullName, (int) $user['id']]);

            if ($user['role'] === 'client') {
                $clientType = (string) ($_POST['client_type'] ?? 'Individual');
                $orgName = trim((string) ($_POST['organization_name'] ?? ''));
                $industry = trim((string) ($_POST['industry'] ?? ''));
                $websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
                $bio = trim((string) ($_POST['bio'] ?? ''));
                $location = trim((string) ($_POST['location'] ?? ''));

                if (!in_array($clientType, ['Individual', 'Organization'], true)) {
                    throw new InvalidArgumentException('Invalid client type.');
                }
                if ($clientType === 'Organization' && $orgName === '') {
                    throw new InvalidArgumentException('Organization name is required for Organization profiles.');
                }
                if (!is_valid_http_url($websiteUrl)) {
                    throw new InvalidArgumentException('Website URL must be a valid http:// or https:// URL.');
                }

                $cStmt = $pdo->prepare(
                    'UPDATE client_profiles
                     SET client_type = ?, organization_name = ?, industry = ?, website_url = ?, bio = ?, location = ?
                     WHERE user_id = ?'
                );
                $cStmt->execute([
                    $clientType,
                    $clientType === 'Organization' ? $orgName : ($orgName !== '' ? $orgName : null),
                    $industry !== '' ? $industry : null,
                    $websiteUrl !== '' ? $websiteUrl : null,
                    $bio !== '' ? $bio : null,
                    $location !== '' ? $location : null,
                    (int) $user['id'],
                ]);
            }

            $pdo->commit();
            set_flash('success', 'Account profile updated.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = $e instanceof PDOException
                ? friendly_pdo_error($e, 'Could not update account settings.')
                : $e->getMessage();
            set_flash('error', $msg);
        }
        redirect('/account_settings.php');
    }

    if ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $pwStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $pwStmt->execute([(int) $user['id']]);
        $row = $pwStmt->fetch();

        if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPassword) < 8) {
            set_flash('error', 'New password must be at least 8 characters.');
        } elseif ($newPassword !== $confirmPassword) {
            set_flash('error', 'New password confirmation does not match.');
        } else {
            $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $user['id']]);
            set_flash('success', 'Password updated successfully.');
        }
        redirect('/account_settings.php');
    }
}

$pageTitle = 'Account Settings';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Account Settings</h1>
        <p class="page-subtitle">Manage your account details, password, and role profile.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url(role_dashboard_path($user['role']))) ?>">Back to Dashboard</a>
</div>

<div class="grid grid-2">
    <section class="card">
        <h2>Profile Information</h2>
        <form method="post" action="<?= e(url('/account_settings.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_account">

            <div class="form-group">
                <label>Email Address</label>
                <input type="email" value="<?= e($user['email']) ?>" disabled>
            </div>

            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input id="full_name" name="full_name" type="text" value="<?= e($user['full_name']) ?>" required>
            </div>

            <?php if ($user['role'] === 'client' && $clientProfile): ?>
                <div class="form-row">
                    <div class="form-group">
                        <label for="client_type">Client Type *</label>
                        <select id="client_type" name="client_type">
                            <option value="Individual" <?= $clientProfile['client_type'] === 'Individual' ? 'selected' : '' ?>>Individual</option>
                            <option value="Organization" <?= $clientProfile['client_type'] === 'Organization' ? 'selected' : '' ?>>Organization</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="organization_name">Organization Name</label>
                        <input id="organization_name" name="organization_name" type="text" value="<?= e($clientProfile['organization_name'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="industry">Industry</label>
                        <input id="industry" name="industry" type="text" value="<?= e($clientProfile['industry'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="location">Location</label>
                        <input id="location" name="location" type="text" value="<?= e($clientProfile['location'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="website_url">Website URL</label>
                    <input id="website_url" name="website_url" type="url" value="<?= e($clientProfile['website_url'] ?? '') ?>" placeholder="https://...">
                </div>

                <div class="form-group">
                    <label for="bio">Organization / Client Bio</label>
                    <textarea id="bio" name="bio"><?= e($clientProfile['bio'] ?? '') ?></textarea>
                </div>
            <?php elseif ($user['role'] === 'freelancer'): ?>
                <p class="help-text">
                    To edit your AI bio, portfolio, skills, and offered services, use
                    <a href="<?= e(url('/freelancer/profile.php')) ?>">Freelancer Profile &amp; Skills</a>.
                </p>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary">Save Changes</button>
        </form>
    </section>

    <section class="card">
        <h2>Change Password</h2>
        <form method="post" action="<?= e(url('/account_settings.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label for="current_password">Current Password *</label>
                <input id="current_password" name="current_password" type="password" required>
            </div>
            <div class="form-group">
                <label for="new_password">New Password (min 8 chars) *</label>
                <input id="new_password" name="new_password" type="password" minlength="8" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm New Password *</label>
                <input id="confirm_password" name="confirm_password" type="password" minlength="8" required>
            </div>

            <button type="submit" class="btn btn-primary">Update Password</button>
        </form>
    </section>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
