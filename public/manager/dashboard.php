<?php
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role('manager');

$startDate = trim((string) ($_GET['start_date'] ?? ''));
$endDate = trim((string) ($_GET['end_date'] ?? ''));
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id']) ? (int) $_GET['category_id'] : 0;

$filterErrors = [];
if ($startDate !== '' && !is_valid_date_ymd($startDate)) {
    $filterErrors[] = 'Start date must be a valid YYYY-MM-DD date.';
    $startDate = '';
}
if ($endDate !== '' && !is_valid_date_ymd($endDate)) {
    $filterErrors[] = 'End date must be a valid YYYY-MM-DD date.';
    $endDate = '';
}
if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $filterErrors[] = 'Start date cannot be later than End date.';
}

$categories = $pdo->query('SELECT id, name FROM service_categories ORDER BY name ASC')->fetchAll();

// Build filter clauses for project-based view and payment-based view
$projWhere = ['1=1'];
$projParams = [];
if ($startDate !== '') {
    $projWhere[] = 'project_created_at >= ?';
    $projParams[] = $startDate . ' 00:00:00';
}
if ($endDate !== '') {
    $projWhere[] = 'project_created_at <= ?';
    $projParams[] = $endDate . ' 23:59:59';
}
if ($categoryId > 0) {
    $projWhere[] = 'category_id = ?';
    $projParams[] = $categoryId;
}
$projWhereSql = implode(' AND ', $projWhere);

// Payment report filter (Paid payments use paid_at for revenue/volume date window; all payments filter by payment_created_at when listing)
$payPaidWhere = ["payment_status = 'Paid'"];
$payPaidParams = [];
if ($startDate !== '') {
    $payPaidWhere[] = 'paid_at >= ?';
    $payPaidParams[] = $startDate . ' 00:00:00';
}
if ($endDate !== '') {
    $payPaidWhere[] = 'paid_at <= ?';
    $payPaidParams[] = $endDate . ' 23:59:59';
}
if ($categoryId > 0) {
    $payPaidWhere[] = 'category_id = ?';
    $payPaidParams[] = $categoryId;
}
$payPaidWhereSql = implode(' AND ', $payPaidWhere);

$payAllWhere = ['1=1'];
$payAllParams = [];
if ($startDate !== '') {
    $payAllWhere[] = 'payment_created_at >= ?';
    $payAllParams[] = $startDate . ' 00:00:00';
}
if ($endDate !== '') {
    $payAllWhere[] = 'payment_created_at <= ?';
    $payAllParams[] = $endDate . ' 23:59:59';
}
if ($categoryId > 0) {
    $payAllWhere[] = 'category_id = ?';
    $payAllParams[] = $categoryId;
}
$payAllWhereSql = implode(' AND ', $payAllWhere);

// 1. Headline KPIs (from views + user counts)
$projKpiStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_projects,
            SUM(CASE WHEN assignment_id IS NOT NULL THEN 1 ELSE 0 END) AS total_assignments,
            SUM(CASE WHEN project_status = 'Completed' THEN 1 ELSE 0 END) AS completed_projects
     FROM vw_project_assignment_summary
     WHERE $projWhereSql"
);
$projKpiStmt->execute($projParams);
$projKpi = $projKpiStmt->fetch();

$payKpiStmt = $pdo->prepare(
    "SELECT COUNT(*) AS paid_transactions,
            COALESCE(SUM(amount), 0.00) AS payment_volume,
            COALESCE(SUM(commission_amount), 0.00) AS platform_revenue
     FROM vw_payment_report
     WHERE $payPaidWhereSql"
);
$payKpiStmt->execute($payPaidParams);
$payKpi = $payKpiStmt->fetch();

$userKpi = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users WHERE role = 'freelancer') AS total_freelancers,
        (SELECT COUNT(*) FROM users WHERE role = 'client') AS total_clients,
        (SELECT COUNT(*) FROM ai_services WHERE is_active = 1) AS active_services"
)->fetch();

$currentCommissionRate = get_current_commission_rate($pdo);

// 2. Project counts by status
$statusStmt = $pdo->prepare(
    "SELECT project_status, COUNT(*) AS project_count, COALESCE(SUM(budget), 0.00) AS total_budget
     FROM vw_project_assignment_summary
     WHERE $projWhereSql
     GROUP BY project_status
     ORDER BY FIELD(project_status, 'Open', 'In Progress', 'Completed', 'Draft', 'Cancelled')"
);
$statusStmt->execute($projParams);
$statusBreakdown = $statusStmt->fetchAll();

// 3. Monthly project postings & completed projects
$monthlyProjStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(project_created_at, '%Y-%m') AS month_key,
            COUNT(*) AS projects_posted,
            SUM(CASE WHEN project_status = 'Completed' THEN 1 ELSE 0 END) AS projects_completed,
            SUM(CASE WHEN assignment_id IS NOT NULL THEN 1 ELSE 0 END) AS projects_assigned
     FROM vw_project_assignment_summary
     WHERE $projWhereSql
     GROUP BY DATE_FORMAT(project_created_at, '%Y-%m')
     ORDER BY month_key DESC"
);
$monthlyProjStmt->execute($projParams);
$monthlyProjects = $monthlyProjStmt->fetchAll();

// 4. Monthly paid transaction totals (Payment Volume vs Platform Commission Revenue)
$monthlyPayStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS month_key,
            COUNT(*) AS paid_count,
            COALESCE(SUM(amount), 0.00) AS payment_volume,
            COALESCE(SUM(commission_amount), 0.00) AS platform_revenue
     FROM vw_payment_report
     WHERE $payPaidWhereSql
     GROUP BY DATE_FORMAT(paid_at, '%Y-%m')
     ORDER BY month_key DESC"
);
$monthlyPayStmt->execute($payPaidParams);
$monthlyPayments = $monthlyPayStmt->fetchAll();

// 5. Most requested AI services (respecting date/category filters cleanly via projects)
$svcWhere = ['1=1'];
$svcParams = [];
if ($startDate !== '') {
    $svcWhere[] = 'p.created_at >= ?';
    $svcParams[] = $startDate . ' 00:00:00';
}
if ($endDate !== '') {
    $svcWhere[] = 'p.created_at <= ?';
    $svcParams[] = $endDate . ' 23:59:59';
}
if ($categoryId > 0) {
    $svcWhere[] = 'sc.id = ?';
    $svcParams[] = $categoryId;
}
$svcWhereSql = implode(' AND ', $svcWhere);

$topServicesStmt = $pdo->prepare(
    "SELECT s.id AS service_id, s.name AS service_name, sc.name AS category_name, s.is_active,
            COUNT(p.id) AS request_count,
            SUM(CASE WHEN p.status = 'Completed' THEN 1 ELSE 0 END) AS completed_count,
            COALESCE(SUM(a.agreed_amount), 0.00) AS total_agreed_value
     FROM projects p
     INNER JOIN ai_services s ON s.id = p.service_id
     INNER JOIN service_categories sc ON sc.id = s.category_id
     LEFT JOIN assignments a ON a.project_id = p.id
     WHERE $svcWhereSql
     GROUP BY s.id, s.name, sc.name, s.is_active
     ORDER BY request_count DESC, total_agreed_value DESC"
);
$topServicesStmt->execute($svcParams);
$topServices = $topServicesStmt->fetchAll();

// 6. Freelancer ratings & review counts (from vw_freelancer_rating_summary)
$freelancerRatings = $pdo->query(
    'SELECT * FROM vw_freelancer_rating_summary
     ORDER BY (review_count > 0) DESC, average_rating DESC, review_count DESC, total_paid_volume DESC'
)->fetchAll();

// 7. Detailed Payment Ledger (filterable)
$ledgerStmt = $pdo->prepare(
    "SELECT * FROM vw_payment_report
     WHERE $payAllWhereSql
     ORDER BY payment_created_at DESC"
);
$ledgerStmt->execute($payAllParams);
$paymentLedger = $ledgerStmt->fetchAll();

$pageTitle = 'Manager Reporting Dashboard';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Manager / Decision Maker Reporting Dashboard</h1>
        <p class="page-subtitle">
            Read-only executive analytics powered by MySQL reporting views.
            Funds paid to freelancers are reported as <strong>Payment Volume</strong>; <strong>Platform Revenue</strong> reflects commission on <strong>Paid</strong> payments only.
        </p>
    </div>
    <span class="badge badge-info">Read-Only Report View</span>
</div>

<?php if (!empty($filterErrors)): ?>
    <div class="alert alert-error" role="alert">
        <?php foreach ($filterErrors as $fe): ?>
            <div><?= e($fe) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="card">
    <form method="get" action="<?= e(url('/manager/dashboard.php')) ?>" class="filter-bar">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="start_date">From Date</label>
            <input id="start_date" name="start_date" type="date" value="<?= e($startDate) ?>">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="end_date">To Date</label>
            <input id="end_date" name="end_date" type="date" value="<?= e($endDate) ?>">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="category_id">AI Service Category</label>
            <select id="category_id" name="category_id">
                <option value="0">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary">Apply Date &amp; Category Filter</button>
            <a class="btn btn-secondary" href="<?= e(url('/manager/dashboard.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<section class="grid grid-4" style="margin-bottom: 1.25rem;">
    <div class="stat-card">
        <div class="stat-label">Payment Volume (Paid)</div>
        <div class="stat-value"><?= e(format_money($payKpi['payment_volume'] ?? 0)) ?></div>
        <div class="stat-note"><?= (int) ($payKpi['paid_transactions'] ?? 0) ?> paid transaction(s)</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Platform Commission Revenue</div>
        <div class="stat-value"><?= e(format_money($payKpi['platform_revenue'] ?? 0)) ?></div>
        <div class="stat-note">Paid payments only (current default rate: <?= e(number_format($currentCommissionRate, 2)) ?>%)</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Projects &amp; Assignments</div>
        <div class="stat-value"><?= (int) ($projKpi['total_projects'] ?? 0) ?> / <?= (int) ($projKpi['total_assignments'] ?? 0) ?></div>
        <div class="stat-note"><?= (int) ($projKpi['completed_projects'] ?? 0) ?> completed project(s)</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Marketplace Participants</div>
        <div class="stat-value"><?= (int) $userKpi['total_freelancers'] ?> F / <?= (int) $userKpi['total_clients'] ?> C</div>
        <div class="stat-note"><?= (int) $userKpi['active_services'] ?> active AI services</div>
    </div>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>Project Counts by Status</h2>
        <?php if (empty($statusBreakdown)): ?>
            <div class="empty-state">
                <strong>No projects found for the selected filter window.</strong>
                Adjust the date range or category filter to view status counts.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Status</th>
                        <th class="text-right">Projects</th>
                        <th class="text-right">Total Budget</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($statusBreakdown as $row): ?>
                        <tr>
                            <td><span class="badge <?= e(status_badge_class($row['project_status'])) ?>"><?= e($row['project_status']) ?></span></td>
                            <td class="text-right"><strong><?= (int) $row['project_count'] ?></strong></td>
                            <td class="text-right"><?= e(format_money($row['total_budget'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Most Requested AI Services</h2>
        <?php if (empty($topServices)): ?>
            <div class="empty-state">
                <strong>No service requests matched this filter range.</strong>
                Try widening your dates or selecting all categories.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>AI Service</th>
                        <th>Category</th>
                        <th class="text-right">Requests</th>
                        <th class="text-right">Completed</th>
                        <th class="text-right">Agreed Value</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topServices as $svc): ?>
                        <tr>
                            <td>
                                <strong><?= e($svc['service_name']) ?></strong>
                                <?= !$svc['is_active'] ? ' <span class="badge badge-neutral">Inactive</span>' : '' ?>
                            </td>
                            <td><?= e($svc['category_name']) ?></td>
                            <td class="text-right"><strong><?= (int) $svc['request_count'] ?></strong></td>
                            <td class="text-right"><?= (int) $svc['completed_count'] ?></td>
                            <td class="text-right"><?= e(format_money($svc['total_agreed_value'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="grid grid-2">
    <section class="card">
        <h2>Monthly Project Postings &amp; Completions</h2>
        <?php if (empty($monthlyProjects)): ?>
            <div class="empty-state">
                <strong>No monthly project activity in this date range.</strong>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Month</th>
                        <th class="text-right">Posted</th>
                        <th class="text-right">Assigned</th>
                        <th class="text-right">Completed</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthlyProjects as $mp): ?>
                        <tr>
                            <td><code><?= e($mp['month_key']) ?></code></td>
                            <td class="text-right"><?= (int) $mp['projects_posted'] ?></td>
                            <td class="text-right"><?= (int) $mp['projects_assigned'] ?></td>
                            <td class="text-right"><strong><?= (int) $mp['projects_completed'] ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Monthly Paid Volume &amp; Commission Revenue</h2>
        <?php if (empty($monthlyPayments)): ?>
            <div class="empty-state">
                <strong>No paid transactions recorded in this date range.</strong>
                Pending and Failed payments are excluded from Paid Payment Volume and Platform Revenue.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Paid Month</th>
                        <th class="text-right">Paid Count</th>
                        <th class="text-right">Payment Volume</th>
                        <th class="text-right">Platform Revenue</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthlyPayments as $mpay): ?>
                        <tr>
                            <td><code><?= e($mpay['month_key']) ?></code></td>
                            <td class="text-right"><?= (int) $mpay['paid_count'] ?></td>
                            <td class="text-right"><?= e(format_money($mpay['payment_volume'])) ?></td>
                            <td class="text-right"><strong><?= e(format_money($mpay['platform_revenue'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <h2>Freelancer Ratings &amp; Review Summary <small class="text-muted">(<code>vw_freelancer_rating_summary</code>)</small></h2>
    <?php if (empty($freelancerRatings)): ?>
        <div class="empty-state">No freelancers registered yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Freelancer</th>
                    <th>Status</th>
                    <th>Experience</th>
                    <th class="text-right">Avg Rating</th>
                    <th class="text-right">Reviews</th>
                    <th class="text-right">Completed</th>
                    <th class="text-right">Paid Volume</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($freelancerRatings as $fr): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/freelancer_profile.php?id=' . (int) $fr['freelancer_id'])) ?>">
                                <strong><?= e($fr['full_name']) ?></strong>
                            </a>
                        </td>
                        <td><span class="badge <?= e(status_badge_class($fr['account_status'])) ?>"><?= e($fr['account_status']) ?></span></td>
                        <td><?= (int) $fr['years_experience'] ?> yrs</td>
                        <td class="text-right">
                            <?= (int) $fr['review_count'] > 0 ? '<span class="stars">&#9733; ' . e((string) $fr['average_rating']) . '</span>' : '—' ?>
                        </td>
                        <td class="text-right"><?= (int) $fr['review_count'] ?></td>
                        <td class="text-right"><?= (int) $fr['completed_assignments'] ?></td>
                        <td class="text-right"><?= e(format_money($fr['total_paid_volume'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Filtered Payment Ledger <small class="text-muted">(<code>vw_payment_report</code>)</small></h2>
    <?php if (empty($paymentLedger)): ?>
        <div class="empty-state">
            <strong>No payment records matched your filter range.</strong>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Reference</th>
                    <th>Project</th>
                    <th>Service</th>
                    <th>Status</th>
                    <th class="text-right">Payment Amount</th>
                    <th class="text-right">Stored Rate</th>
                    <th class="text-right">Commission</th>
                    <th>Paid At</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($paymentLedger as $pl): ?>
                    <tr>
                        <td><code><?= e($pl['reference_number']) ?></code></td>
                        <td><?= e($pl['project_title']) ?></td>
                        <td><?= e($pl['service_name']) ?></td>
                        <td><span class="badge <?= e(status_badge_class($pl['payment_status'])) ?>"><?= e($pl['payment_status']) ?></span></td>
                        <td class="text-right"><?= e(format_money($pl['amount'])) ?></td>
                        <td class="text-right"><?= e((string) $pl['commission_rate']) ?>%</td>
                        <td class="text-right">
                            <?= e(format_money($pl['commission_amount'])) ?>
                            <?= $pl['payment_status'] !== 'Paid' ? ' <small class="text-muted">(unrecognized)</small>' : '' ?>
                        </td>
                        <td><?= e(format_datetime($pl['paid_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
