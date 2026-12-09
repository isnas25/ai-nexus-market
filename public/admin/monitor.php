<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_payment_status') {
    verify_csrf();
    $paymentId = ctype_digit((string) ($_POST['payment_id'] ?? '')) ? (int) $_POST['payment_id'] : 0;
    $newStatus = (string) ($_POST['new_status'] ?? '');

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id, status FROM payments WHERE id = ? FOR UPDATE');
        $stmt->execute([$paymentId]);
        $pay = $stmt->fetch();

        if (!$pay) {
            throw new RuntimeException('Payment not found.');
        }
        if (!in_array($newStatus, allowed_payment_transitions($pay['status']), true)) {
            throw new RuntimeException('Invalid payment status transition from ' . $pay['status'] . ' to ' . $newStatus . '.');
        }

        $paidAt = $newStatus === 'Paid' ? date('Y-m-d H:i:s') : null;
        $pdo->prepare('UPDATE payments SET status = ?, paid_at = ? WHERE id = ?')
            ->execute([$newStatus, $paidAt, $paymentId]);
        $pdo->commit();
        set_flash('success', 'Payment #' . $paymentId . ' updated to ' . $newStatus . '.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
    }
    redirect('/admin/monitor.php');
}

$projects = $pdo->query(
    'SELECT * FROM vw_project_assignment_summary ORDER BY project_created_at DESC'
)->fetchAll();

$proposals = $pdo->query(
    'SELECT pr.*, p.title AS project_title, fu.full_name AS freelancer_name
     FROM proposals pr
     INNER JOIN projects p ON p.id = pr.project_id
     INNER JOIN users fu ON fu.id = pr.freelancer_id
     ORDER BY pr.submitted_at DESC'
)->fetchAll();

$payments = $pdo->query(
    'SELECT * FROM vw_payment_report ORDER BY payment_created_at DESC'
)->fetchAll();

$pageTitle = 'Platform Monitor & Payment Oversight';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Monitor Projects, Proposals, Assignments &amp; Payments</h1>
        <p class="page-subtitle">Platform-wide operational oversight and payment status management.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url('/admin/dashboard.php')) ?>">Admin Home</a>
</div>

<section class="card">
    <h2>Payments Oversight</h2>
    <?php if (empty($payments)): ?>
        <div class="empty-state">No payment records recorded yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Reference</th>
                    <th>Project</th>
                    <th>Client &rarr; Freelancer</th>
                    <th class="text-right">Amount</th>
                    <th class="text-right">Commission</th>
                    <th>Status</th>
                    <th>Paid At</th>
                    <th>Admin Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td><code><?= e($pay['reference_number']) ?></code></td>
                        <td><a href="<?= e(url('/project_detail.php?id=' . (int) $pay['project_id'])) ?>"><?= e($pay['project_title']) ?></a></td>
                        <td><?= e($pay['client_name']) ?> &rarr; <?= e($pay['freelancer_name']) ?></td>
                        <td class="text-right"><strong><?= e(format_money($pay['amount'])) ?></strong></td>
                        <td class="text-right"><?= e(format_money($pay['commission_amount'])) ?> (<?= e((string) $pay['commission_rate']) ?>%)</td>
                        <td><span class="badge <?= e(status_badge_class($pay['payment_status'])) ?>"><?= e($pay['payment_status']) ?></span></td>
                        <td><?= e(format_datetime($pay['paid_at'])) ?></td>
                        <td>
                            <?php if ($pay['payment_status'] === 'Pending'): ?>
                                <div class="btn-group">
                                    <form method="post" action="<?= e(url('/admin/monitor.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="admin_payment_status">
                                        <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>">
                                        <input type="hidden" name="new_status" value="Paid">
                                        <button type="submit" class="btn btn-success btn-sm">Mark Paid</button>
                                    </form>
                                    <form method="post" action="<?= e(url('/admin/monitor.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="admin_payment_status">
                                        <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>">
                                        <input type="hidden" name="new_status" value="Failed">
                                        <button type="submit" class="btn btn-danger btn-sm">Mark Failed</button>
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

<section class="card">
    <h2>Projects &amp; Assignments</h2>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Project</th>
                <th>Type</th>
                <th>Client</th>
                <th>Assigned Freelancer</th>
                <th>Status</th>
                <th class="text-right">Agreed</th>
                <th class="text-right">Paid</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($projects as $p): ?>
                <tr>
                    <td><a href="<?= e(url('/project_detail.php?id=' . (int) $p['project_id'])) ?>"><strong><?= e($p['project_title']) ?></strong></a></td>
                    <td><?= e($p['listing_type']) ?></td>
                    <td><?= e($p['client_name']) ?></td>
                    <td><?= e($p['freelancer_name'] ?? '—') ?></td>
                    <td><span class="badge <?= e(status_badge_class($p['project_status'])) ?>"><?= e($p['project_status']) ?></span></td>
                    <td class="text-right"><?= $p['agreed_amount'] !== null ? e(format_money($p['agreed_amount'])) : '—' ?></td>
                    <td class="text-right"><?= e(format_money($p['paid_total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Recent Proposals</h2>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Project</th>
                <th>Freelancer</th>
                <th class="text-right">Quote</th>
                <th>Delivery</th>
                <th>Status</th>
                <th>Submitted</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($proposals as $pr): ?>
                <tr>
                    <td><a href="<?= e(url('/project_detail.php?id=' . (int) $pr['project_id'])) ?>"><?= e($pr['project_title']) ?></a></td>
                    <td><?= e($pr['freelancer_name']) ?></td>
                    <td class="text-right"><?= e(format_money($pr['quoted_amount'])) ?></td>
                    <td><?= (int) $pr['delivery_days'] ?> days</td>
                    <td><span class="badge <?= e(status_badge_class($pr['status'])) ?>"><?= e($pr['status']) ?></span></td>
                    <td><?= e(format_datetime($pr['submitted_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
