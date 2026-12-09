<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('client');
$clientId = (int) $user['id'];

$selectedProjectId = isset($_REQUEST['project_id']) && ctype_digit((string) $_REQUEST['project_id']) ? (int) $_REQUEST['project_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'record_payment') {
        $assignmentId = ctype_digit((string) ($_POST['assignment_id'] ?? '')) ? (int) $_POST['assignment_id'] : 0;
        $amountRaw = trim((string) ($_POST['amount'] ?? ''));
        $referenceNumber = strtoupper(trim((string) ($_POST['reference_number'] ?? '')));
        $paymentNote = trim((string) ($_POST['payment_note'] ?? ''));
        $initialStatus = (string) ($_POST['initial_status'] ?? 'Pending');

        $errors = [];
        if ($assignmentId <= 0) {
            $errors[] = 'Invalid assignment selected.';
        }
        if (!is_numeric($amountRaw) || (float) $amountRaw <= 0) {
            $errors[] = 'Payment amount must be greater than zero.';
        }
        if ($referenceNumber === '' || !preg_match('/^[A-Za-z0-9\-_]{4,64}$/', $referenceNumber)) {
            $errors[] = 'Reference number must be 4–64 alphanumeric/hyphen/underscore characters.';
        }
        if (!in_array($initialStatus, ['Pending', 'Paid'], true)) {
            $errors[] = 'Initial payment status must be Pending or Paid.';
        }

        if (empty($errors)) {
            $amount = round((float) $amountRaw, 2);
            try {
                $pdo->beginTransaction();

                // Lock assignment row to prevent concurrent instalments exceeding agreed_amount.
                $asgStmt = $pdo->prepare(
                    'SELECT a.id, a.project_id, a.client_id, a.freelancer_id, a.agreed_amount
                     FROM assignments a
                     WHERE a.id = ? AND a.client_id = ?
                     FOR UPDATE'
                );
                $asgStmt->execute([$assignmentId, $clientId]);
                $asg = $asgStmt->fetch();

                if (!$asg) {
                    throw new RuntimeException('Assignment not found or access denied.');
                }

                $sumStmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(amount), 0.00) AS active_total
                     FROM payments
                     WHERE assignment_id = ? AND status IN ('Pending', 'Paid')
                     FOR UPDATE"
                );
                $sumStmt->execute([$assignmentId]);
                $activeTotal = (float) $sumStmt->fetchColumn();
                $agreedAmount = (float) $asg['agreed_amount'];

                if (round($activeTotal + $amount, 2) > round($agreedAmount, 2)) {
                    $remaining = max(0, $agreedAmount - $activeTotal);
                    throw new RuntimeException(
                        'Active payments (' . format_money($activeTotal + $amount) . ') cannot exceed the agreed assignment amount ('
                        . format_money($agreedAmount) . '). Remaining allocatable: ' . format_money($remaining) . '.'
                    );
                }

                $commissionRate = get_current_commission_rate($pdo);
                $commissionAmount = round($amount * ($commissionRate / 100), 2);
                $paidAt = $initialStatus === 'Paid' ? date('Y-m-d H:i:s') : null;

                $ins = $pdo->prepare(
                    'INSERT INTO payments (
                        assignment_id, client_id, freelancer_id, amount,
                        commission_rate, commission_amount, reference_number, payment_note, status, paid_at
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $assignmentId,
                    $clientId,
                    (int) $asg['freelancer_id'],
                    number_format($amount, 2, '.', ''),
                    number_format($commissionRate, 2, '.', ''),
                    number_format($commissionAmount, 2, '.', ''),
                    $referenceNumber,
                    $paymentNote !== '' ? $paymentNote : null,
                    $initialStatus,
                    $paidAt,
                ]);

                $pdo->commit();
                set_flash('success', 'Payment record ' . $referenceNumber . ' (' . $initialStatus . ') recorded.');
                redirect('/client/payments.php?project_id=' . (int) $asg['project_id']);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
            }
        } else {
            set_flash('error', implode(' ', $errors));
        }
        redirect('/client/payments.php' . ($selectedProjectId > 0 ? '?project_id=' . $selectedProjectId : ''));
    }

    if ($action === 'update_payment_status') {
        $paymentId = ctype_digit((string) ($_POST['payment_id'] ?? '')) ? (int) $_POST['payment_id'] : 0;
        $newStatus = (string) ($_POST['new_status'] ?? '');

        try {
            $pdo->beginTransaction();
            $pStmt = $pdo->prepare(
                'SELECT pay.id, pay.status, a.project_id
                 FROM payments pay
                 INNER JOIN assignments a ON a.id = pay.assignment_id
                 WHERE pay.id = ? AND pay.client_id = ?
                 FOR UPDATE'
            );
            $pStmt->execute([$paymentId, $clientId]);
            $pay = $pStmt->fetch();

            if (!$pay) {
                throw new RuntimeException('Payment record not found or access denied.');
            }
            if (!in_array($newStatus, allowed_payment_transitions($pay['status']), true)) {
                throw new RuntimeException('Invalid payment status transition.');
            }

            $paidAt = $newStatus === 'Paid' ? date('Y-m-d H:i:s') : null;
            $pdo->prepare('UPDATE payments SET status = ?, paid_at = ? WHERE id = ?')
                ->execute([$newStatus, $paidAt, $paymentId]);

            $pdo->commit();
            set_flash('success', 'Payment status updated to ' . $newStatus . '.');
            redirect('/client/payments.php?project_id=' . (int) $pay['project_id']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
            redirect('/client/payments.php');
        }
    }
}

$asgStmt = $pdo->prepare(
    'SELECT a.id AS assignment_id, a.project_id, a.agreed_amount,
            p.title AS project_title, p.status AS project_status,
            fu.full_name AS freelancer_name
     FROM assignments a
     INNER JOIN projects p ON p.id = a.project_id
     INNER JOIN users fu ON fu.id = a.freelancer_id
     WHERE a.client_id = ?
     ORDER BY a.assigned_at DESC'
);
$asgStmt->execute([$clientId]);
$assignments = $asgStmt->fetchAll();

$selectedAssignment = null;
if (!empty($assignments)) {
    foreach ($assignments as $a) {
        if ($selectedProjectId === (int) $a['project_id']) {
            $selectedAssignment = $a;
            break;
        }
    }
    if ($selectedAssignment === null) {
        $selectedAssignment = $assignments[0];
        $selectedProjectId = (int) $selectedAssignment['project_id'];
    }
}

$udfPaidTotal = 0.00;
$pendingTotal = 0.00;
$payments = [];
$commissionRate = get_current_commission_rate($pdo);

if ($selectedAssignment) {
    // Call the required MySQL UDF fn_project_paid_total(project_id)
    $fnStmt = $pdo->prepare('SELECT fn_project_paid_total(?) AS paid_total');
    $fnStmt->execute([$selectedProjectId]);
    $udfPaidTotal = (float) ($fnStmt->fetchColumn() ?? 0.00);

    $payStmt = $pdo->prepare(
        'SELECT * FROM vw_payment_report
         WHERE project_id = ? AND client_id = ?
         ORDER BY payment_created_at DESC'
    );
    $payStmt->execute([$selectedProjectId, $clientId]);
    $payments = $payStmt->fetchAll();

    foreach ($payments as $p) {
        if ($p['payment_status'] === 'Pending') {
            $pendingTotal += (float) $p['amount'];
        }
    }
}

$pageTitle = 'Project Finance & Payments';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Project Finance &amp; Payment Instalments</h1>
        <p class="page-subtitle">
            Manual/simulated coursework payment records (no card details collected).
            Paid totals are verified using MySQL UDF <code>fn_project_paid_total(project_id)</code>.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/client/dashboard.php')) ?>">Back to Dashboard</a>
</div>

<?php if (empty($assignments)): ?>
    <div class="empty-state">
        <strong>No assigned projects available for payment yet.</strong>
        Accept a proposal on an open project before recording payment instalments.
    </div>
<?php else: ?>
    <section class="card">
        <form method="get" action="<?= e(url('/client/payments.php')) ?>" class="filter-bar">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="project_id">Select Assigned Project</label>
                <select id="project_id" name="project_id">
                    <?php foreach ($assignments as $a): ?>
                        <option value="<?= (int) $a['project_id'] ?>" <?= $selectedProjectId === (int) $a['project_id'] ? 'selected' : '' ?>>
                            <?= e($a['project_title']) ?> — <?= e($a['freelancer_name']) ?> (<?= e(format_money($a['agreed_amount'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary">Load Project Finance</button>
            </div>
        </form>
    </section>

    <?php
    $agreed = (float) $selectedAssignment['agreed_amount'];
    $remaining = max(0, round($agreed - $udfPaidTotal - $pendingTotal, 2));
    ?>

    <section class="grid grid-4" style="margin-bottom: 1.25rem;">
        <div class="stat-card">
            <div class="stat-label">Agreed Assignment Amount</div>
            <div class="stat-value"><?= e(format_money($agreed)) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Paid Total (UDF)</div>
            <div class="stat-value"><?= e(format_money($udfPaidTotal)) ?></div>
            <div class="stat-note"><code>fn_project_paid_total(<?= $selectedProjectId ?>)</code></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pending Instalments</div>
            <div class="stat-value"><?= e(format_money($pendingTotal)) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Remaining Allocatable</div>
            <div class="stat-value"><?= e(format_money($remaining)) ?></div>
            <div class="stat-note">Current platform commission: <?= e(number_format($commissionRate, 2)) ?>%</div>
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <h2>Record Payment Instalment</h2>
            <?php if ($remaining <= 0): ?>
                <div class="alert alert-info">
                    The full agreed assignment amount (<?= e(format_money($agreed)) ?>) is already covered by Paid or Pending payments.
                </div>
            <?php else: ?>
                <form method="post" action="<?= e(url('/client/payments.php?project_id=' . $selectedProjectId)) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="record_payment">
                    <input type="hidden" name="assignment_id" value="<?= (int) $selectedAssignment['assignment_id'] ?>">
                    <input type="hidden" name="project_id" value="<?= $selectedProjectId ?>">

                    <div class="form-row">
                        <div class="form-group">
                            <label for="amount">Amount (<?= e(app_config()['app']['currency_code']) ?>) *</label>
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" max="<?= e(number_format($remaining, 2, '.', '')) ?>" value="<?= e(number_format($remaining, 2, '.', '')) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="initial_status">Initial Status *</label>
                            <select id="initial_status" name="initial_status">
                                <option value="Pending">Pending (Awaiting settlement)</option>
                                <option value="Paid">Paid (Settled now)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="reference_number">Payment Reference Number *</label>
                        <input id="reference_number" name="reference_number" type="text" required pattern="[A-Za-z0-9\-_]{4,64}" value="<?= e('PAY-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)))) ?>">
                    </div>

                    <div class="form-group">
                        <label for="payment_note">Payment Note</label>
                        <input id="payment_note" name="payment_note" type="text" maxlength="255" placeholder="e.g., Milestone 1 deposit or Final delivery">
                    </div>

                    <button type="submit" class="btn btn-primary">Record Payment</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Payment Records for <?= e($selectedAssignment['project_title']) ?></h2>
            <?php if (empty($payments)): ?>
                <div class="empty-state">No payment records recorded yet for this project.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Reference</th>
                            <th class="text-right">Amount</th>
                            <th class="text-right">Commission</th>
                            <th>Status</th>
                            <th>Paid At</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payments as $pay): ?>
                            <tr>
                                <td>
                                    <code><?= e($pay['reference_number']) ?></code>
                                    <?php if (!empty($pay['payment_note'])): ?>
                                        <div class="text-muted" style="font-size: 0.8rem;"><?= e($pay['payment_note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right"><strong><?= e(format_money($pay['amount'])) ?></strong></td>
                                <td class="text-right">
                                    <?= e(format_money($pay['commission_amount'])) ?>
                                    <div class="text-muted" style="font-size: 0.78rem;">(<?= e((string) $pay['commission_rate']) ?>%)</div>
                                </td>
                                <td><span class="badge <?= e(status_badge_class($pay['payment_status'])) ?>"><?= e($pay['payment_status']) ?></span></td>
                                <td><?= e(format_datetime($pay['paid_at'])) ?></td>
                                <td>
                                    <?php if ($pay['payment_status'] === 'Pending'): ?>
                                        <div class="btn-group">
                                            <form method="post" action="<?= e(url('/client/payments.php?project_id=' . $selectedProjectId)) ?>" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_payment_status">
                                                <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>">
                                                <input type="hidden" name="new_status" value="Paid">
                                                <button type="submit" class="btn btn-success btn-sm">Mark Paid</button>
                                            </form>
                                            <form method="post" action="<?= e(url('/client/payments.php?project_id=' . $selectedProjectId)) ?>" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_payment_status">
                                                <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>">
                                                <input type="hidden" name="new_status" value="Failed">
                                                <button type="submit" class="btn btn-danger btn-sm">Fail</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
