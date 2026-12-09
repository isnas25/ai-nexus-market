<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('freelancer');
$freelancerId = (int) $user['id'];

$stmt = $pdo->prepare(
    'SELECT * FROM vw_payment_report
     WHERE freelancer_id = ?
     ORDER BY payment_created_at DESC'
);
$stmt->execute([$freelancerId]);
$payments = $stmt->fetchAll();

$totals = ['paid' => 0.00, 'pending' => 0.00];
foreach ($payments as $p) {
    if ($p['payment_status'] === 'Paid') {
        $totals['paid'] += (float) $p['amount'];
    } elseif ($p['payment_status'] === 'Pending') {
        $totals['pending'] += (float) $p['amount'];
    }
}

$pageTitle = 'My Payments';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>My Payment Records</h1>
        <p class="page-subtitle">Coursework payment records for your assigned AI projects.</p>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom: 1.25rem;">
    <div class="stat-card">
        <div class="stat-label">Total Paid Volume</div>
        <div class="stat-value"><?= e(format_money($totals['paid'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Pending Instalments</div>
        <div class="stat-value"><?= e(format_money($totals['pending'])) ?></div>
    </div>
</div>

<section class="card">
    <?php if (empty($payments)): ?>
        <div class="empty-state">
            <strong>No payment records found.</strong>
            Payment instalments recorded by clients for your assignments will appear here.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Reference</th>
                    <th>Project</th>
                    <th>Client</th>
                    <th class="text-right">Agreed</th>
                    <th class="text-right">Amount</th>
                    <th>Status</th>
                    <th>Paid At</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td><code><?= e($pay['reference_number']) ?></code></td>
                        <td>
                            <a href="<?= e(url('/project_detail.php?id=' . (int) $pay['project_id'])) ?>">
                                <?= e($pay['project_title']) ?>
                            </a>
                            <?php if (!empty($pay['payment_note'])): ?>
                                <div class="text-muted" style="font-size: 0.82rem;"><?= e($pay['payment_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($pay['client_name']) ?></td>
                        <td class="text-right"><?= e(format_money($pay['agreed_amount'])) ?></td>
                        <td class="text-right"><strong><?= e(format_money($pay['amount'])) ?></strong></td>
                        <td><span class="badge <?= e(status_badge_class($pay['payment_status'])) ?>"><?= e($pay['payment_status']) ?></span></td>
                        <td><?= e(format_datetime($pay['paid_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
