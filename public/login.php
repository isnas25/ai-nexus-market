<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$existingUser = current_user();
if ($existingUser) {
    redirect(role_dashboard_path($existingUser['role']));
}

$email = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($password === '') {
        $errors[] = 'Please enter your password.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT id, email, password_hash, full_name, role, account_status
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $account = $stmt->fetch();

        if (!$account) {
            $errors[] = 'Invalid email or password.';
        } elseif ($account['password_hash'] === 'DEMO_SETUP_REQUIRED') {
            $errors[] = 'Demo account passwords have not been initialized yet. Please run `php scripts/setup_demo.php` from the project root.';
        } elseif (!password_verify($password, $account['password_hash'])) {
            $errors[] = 'Invalid email or password.';
        } elseif ($account['account_status'] !== 'Active') {
            $errors[] = 'This account is currently suspended. Please contact an administrator.';
        } else {
            login_user($account);
            set_flash('success', 'Welcome back, ' . $account['full_name'] . '.');
            redirect(role_dashboard_path($account['role']));
        }
    }
}

$pageTitle = 'Login';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="grid grid-2">
    <section class="card">
        <h1>Sign In</h1>
        <p class="page-subtitle" style="margin-bottom: 1rem;">
            Access your role-specific dashboard for projects, proposals, payments, or reporting.
        </p>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <?php foreach ($errors as $err): ?>
                    <div><?= e($err) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/login.php')) ?>">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input id="email" name="email" type="email" value="<?= e($email) ?>" required autocomplete="email">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
            </div>

            <div class="btn-group">
                <button type="submit" class="btn btn-primary">Sign In</button>
                <a class="btn btn-secondary" href="<?= e(url('/register.php')) ?>">Create Client / Freelancer Account</a>
            </div>
        </form>
    </section>

    <aside class="card">
        <h2>Coursework Demo Accounts</h2>
        <p class="text-muted">
            Admin and Manager accounts are provisioned via <code>scripts/setup_demo.php</code> rather than public registration.
            Default demo password set by the setup script: <code>DemoPass123!</code>
        </p>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Role</th>
                    <th>Email</th>
                    <th>Owner</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td><span class="badge badge-info">Admin</span></td>
                    <td><code>admin@ainexus.local</code></td>
                    <td>Claire Vance</td>
                </tr>
                <tr>
                    <td><span class="badge badge-info">Manager</span></td>
                    <td><code>manager@ainexus.local</code></td>
                    <td>Marcus Sterling</td>
                </tr>
                <tr>
                    <td><span class="badge badge-success">Client</span></td>
                    <td><code>client1@ainexus.local</code></td>
                    <td>Elena Rostova (FinSight)</td>
                </tr>
                <tr>
                    <td><span class="badge badge-success">Client</span></td>
                    <td><code>client2@ainexus.local</code></td>
                    <td>David Chen (VeloMed)</td>
                </tr>
                <tr>
                    <td><span class="badge badge-warning">Freelancer</span></td>
                    <td><code>freelancer1@ainexus.local</code></td>
                    <td>Aiden Brooks (ML/GenAI)</td>
                </tr>
                <tr>
                    <td><span class="badge badge-warning">Freelancer</span></td>
                    <td><code>freelancer2@ainexus.local</code></td>
                    <td>Priya Nair (DL/CV)</td>
                </tr>
                </tbody>
            </table>
        </div>
    </aside>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
