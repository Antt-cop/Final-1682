<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

// Date range filter
$preset = $_GET['preset'] ?? 'all';
$start_date = trim($_GET['start_date'] ?? '');
$end_date   = trim($_GET['end_date'] ?? '');

if ($preset === '7d') {
    $start_date = date('Y-m-d', strtotime('-6 days'));
    $end_date   = date('Y-m-d');
} elseif ($preset === '30d') {
    $start_date = date('Y-m-d', strtotime('-29 days'));
    $end_date   = date('Y-m-d');
} elseif ($preset === 'month') {
    $start_date = date('Y-m-01');
    $end_date   = date('Y-m-d');
} elseif ($preset === 'custom' && ($start_date !== '' || $end_date !== '')) {
    // Keep custom dates
} else {
    $preset = 'all';
    $start_date = '';
    $end_date   = '';
}

$date_where_orders = "1=1";
if ($start_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
    $safe_start = $conn->real_escape_string($start_date);
    $date_where_orders .= " AND DATE(o.created_at) >= '$safe_start'";
}
if ($end_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    $safe_end = $conn->real_escape_string($end_date);
    $date_where_orders .= " AND DATE(o.created_at) <= '$safe_end'";
}

// Optional CSV Export of Orders in Selected Period
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dongkhoi_orders_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order ID', 'Created At', 'Customer', 'Institution', 'Order Type', 'Payment Method', 'Payment Status', 'Order Status', 'Total Amount (VND)']);

    $csv_sql = "
        SELECT o.id, o.created_at, u.username, u.institution_name, o.order_type, o.payment_method, o.payment_status, o.status, o.total_amount
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        WHERE $date_where_orders
        ORDER BY o.created_at DESC
    ";
    $csv_res = $conn->query($csv_sql);
    if ($csv_res) {
        while ($r = $csv_res->fetch_assoc()) {
            fputcsv($out, [
                '#' . str_pad($r['id'], 5, '0', STR_PAD_LEFT),
                $r['created_at'],
                $r['username'] ?? 'Guest',
                $r['institution_name'] ?? '',
                $r['order_type'] ?? 'standard',
                strtoupper($r['payment_method'] ?? 'cod'),
                ucfirst($r['payment_status'] ?? 'unpaid'),
                ucfirst($r['status'] ?? 'pending'),
                (float)$r['total_amount']
            ]);
        }
    }
    fclose($out);
    exit;
}

$page_name = 'reports';
$page_title = 'Business & Supply Chain Reports - Admin Panel';
include __DIR__ . '/header.php';

// 1. Executive KPIs
$kpi_sql = "
    SELECT 
        COUNT(*) AS total_orders,
        SUM(CASE WHEN o.status != 'cancelled' THEN 1 ELSE 0 END) AS valid_orders,
        SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_orders,
        COALESCE(SUM(CASE WHEN o.status != 'cancelled' THEN o.total_amount ELSE 0 END), 0) AS gmv,
        COALESCE(SUM(CASE WHEN o.payment_status = 'paid' AND o.status != 'cancelled' THEN o.total_amount ELSE 0 END), 0) AS collected_revenue
    FROM orders o
    WHERE $date_where_orders
";
$kpi = $conn->query($kpi_sql)->fetch_assoc();
$valid_orders      = (int)($kpi['valid_orders'] ?? 0);
$cancelled_orders  = (int)($kpi['cancelled_orders'] ?? 0);
$gmv               = (float)($kpi['gmv'] ?? 0);
$collected_revenue = (float)($kpi['collected_revenue'] ?? 0);
$aov               = $valid_orders > 0 ? ($gmv / $valid_orders) : 0;

$credit_res = $conn->query("SELECT COALESCE(SUM(current_debt), 0) AS debt, COALESCE(SUM(credit_limit), 0) AS lim FROM users WHERE role != 'admin'");
$credit_row = $credit_res ? $credit_res->fetch_assoc() : ['debt' => 0, 'lim' => 0];
$total_receivables = (float)($credit_row['debt'] ?? 0);
$total_credit_line = (float)($credit_row['lim'] ?? 0);

// 2. Breakdown by Payment Method
$pay_breakdown = [];
$pay_res = $conn->query("
    SELECT o.payment_method, COUNT(*) AS cnt, COALESCE(SUM(o.total_amount), 0) AS amt
    FROM orders o
    WHERE o.status != 'cancelled' AND $date_where_orders
    GROUP BY o.payment_method
    ORDER BY amt DESC
");
if ($pay_res) {
    while ($r = $pay_res->fetch_assoc()) $pay_breakdown[] = $r;
}

// 3. Breakdown by B2B Fulfillment Channel
$type_breakdown = [];
$type_res = $conn->query("
    SELECT COALESCE(o.order_type, 'standard') AS order_type, COUNT(*) AS cnt, COALESCE(SUM(o.total_amount), 0) AS amt
    FROM orders o
    WHERE o.status != 'cancelled' AND $date_where_orders
    GROUP BY COALESCE(o.order_type, 'standard')
    ORDER BY amt DESC
");
if ($type_res) {
    while ($r = $type_res->fetch_assoc()) $type_breakdown[] = $r;
}

// 4. Top 10 Best-Selling Products
$top_products = [];
$tp_res = $conn->query("
    SELECT p.id, p.sku, p.name, p.stock_quantity, p.unit_type, c.name AS category_name,
           SUM(oi.quantity * COALESCE(oi.unit_ratio, 1)) AS base_units_sold,
           COUNT(DISTINCT o.id) AS order_count,
           SUM(oi.total_price) AS revenue
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    JOIN products p ON p.id = oi.product_id
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE o.status != 'cancelled' AND $date_where_orders
    GROUP BY p.id
    ORDER BY revenue DESC
    LIMIT 10
");
if ($tp_res) {
    while ($r = $tp_res->fetch_assoc()) $top_products[] = $r;
}

// 5. Top Institutional & Wholesale Buyers
$top_buyers = [];
$tb_res = $conn->query("
    SELECT u.id, u.username, u.institution_name, u.role, u.credit_limit, u.current_debt,
           COUNT(o.id) AS order_count,
           COALESCE(SUM(o.total_amount), 0) AS total_spent
    FROM users u
    JOIN orders o ON o.user_id = u.id
    WHERE u.role != 'admin' AND o.status != 'cancelled' AND $date_where_orders
    GROUP BY u.id
    ORDER BY total_spent DESC
    LIMIT 8
");
if ($tb_res) {
    while ($r = $tb_res->fetch_assoc()) $top_buyers[] = $r;
}

$pay_labels = [
    'b2b_credit'    => ['B2B Trade Credit (Deferred SOA)', 'primary'],
    'momo'          => ['MoMo E-Wallet', 'danger'],
    'vnpay'         => ['VNPAY QR / Banking', 'info'],
    'cod'           => ['Cash on Delivery (COD)', 'success'],
    'bank_transfer' => ['Corporate Bank Transfer', 'secondary'],
];
$type_labels = [
    'standard'         => ['Standard Wholesale (GHN)', 'secondary'],
    'standing_release' => ['Standing Contract Release (Fleet Batch)', 'info'],
    'urgent_ad_hoc'    => ['Urgent Ad-hoc Restock', 'warning'],
];
?>

<style>
@media print {
    #sidebar, .admin-navbar, .no-print { display: none !important; }
    #content { width: 100% !important; margin: 0 !important; padding: 0 !important; }
}
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap mb-4" style="gap: 12px;">
    <div>
        <h2 class="mb-1 font-weight-bold text-dark"><i class="fas fa-chart-line text-primary mr-2"></i> Business &amp; Supply Chain Analytics</h2>
        <p class="text-muted small mb-0">Wholesale GMV, trade credit exposure, fulfillment channel distribution, and top-performing SKUs.</p>
    </div>
    <div class="no-print d-flex align-items-center flex-wrap" style="gap: 8px;">
        <a href="reports.php?export=csv&amp;preset=<?= urlencode($preset) ?>&amp;start_date=<?= urlencode($start_date) ?>&amp;end_date=<?= urlencode($end_date) ?>" class="btn btn-sm btn-outline-success font-weight-bold">
            <i class="fas fa-file-csv mr-1"></i> Export CSV
        </a>
        <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-dark font-weight-bold">
            <i class="fas fa-print mr-1"></i> Print Report
        </button>
    </div>
</div>

<!-- Filter Bar -->
<div class="card border-0 shadow-sm mb-4 no-print" style="border-radius: 12px;">
    <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px;">
        <div class="btn-group btn-group-sm" role="group">
            <a href="reports.php?preset=all" class="btn <?= $preset === 'all' ? 'btn-primary font-weight-bold' : 'btn-outline-secondary' ?>">All Time</a>
            <a href="reports.php?preset=7d" class="btn <?= $preset === '7d' ? 'btn-primary font-weight-bold' : 'btn-outline-secondary' ?>">Last 7 Days</a>
            <a href="reports.php?preset=30d" class="btn <?= $preset === '30d' ? 'btn-primary font-weight-bold' : 'btn-outline-secondary' ?>">Last 30 Days</a>
            <a href="reports.php?preset=month" class="btn <?= $preset === 'month' ? 'btn-primary font-weight-bold' : 'btn-outline-secondary' ?>">This Month</a>
        </div>

        <form method="GET" action="reports.php" class="form-inline" style="gap: 8px;">
            <input type="hidden" name="preset" value="custom">
            <label class="small font-weight-bold text-muted mr-1">From:</label>
            <input type="date" name="start_date" class="form-control form-control-sm" value="<?= htmlspecialchars($start_date) ?>">
            <label class="small font-weight-bold text-muted mx-1">To:</label>
            <input type="date" name="end_date" class="form-control form-control-sm" value="<?= htmlspecialchars($end_date) ?>">
            <button type="submit" class="btn btn-sm btn-admin ml-1"><i class="fas fa-filter mr-1"></i> Apply</button>
        </form>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-0 shadow-sm h-100 p-3" style="border-radius: 12px; border-left: 4px solid #0b74e5 !important;">
            <small class="text-muted font-weight-bold text-uppercase">Gross Merchandise Value (GMV)</small>
            <h3 class="font-weight-bold text-primary mt-2 mb-1"><?= format_vnd($gmv) ?></h3>
            <small class="text-muted"><?= number_format($valid_orders) ?> active/completed orders (<?= $cancelled_orders ?> cancelled)</small>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-0 shadow-sm h-100 p-3" style="border-radius: 12px; border-left: 4px solid #10b981 !important;">
            <small class="text-muted font-weight-bold text-uppercase">Collected Cash Revenue</small>
            <h3 class="font-weight-bold text-success mt-2 mb-1"><?= format_vnd($collected_revenue) ?></h3>
            <small class="text-muted">Settled orders &amp; reconciled SOA invoices</small>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-0 shadow-sm h-100 p-3" style="border-radius: 12px; border-left: 4px solid #ef4444 !important;">
            <small class="text-muted font-weight-bold text-uppercase">B2B Trade Receivables</small>
            <h3 class="font-weight-bold text-danger mt-2 mb-1"><?= format_vnd($total_receivables) ?></h3>
            <small class="text-muted">Total credit line: <?= format_vnd($total_credit_line) ?></small>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-0 shadow-sm h-100 p-3" style="border-radius: 12px; border-left: 4px solid #f59e0b !important;">
            <small class="text-muted font-weight-bold text-uppercase">Average Order Value (AOV)</small>
            <h3 class="font-weight-bold text-dark mt-2 mb-1"><?= format_vnd($aov) ?></h3>
            <small class="text-muted">Per wholesale procurement order</small>
        </div>
    </div>
</div>

<!-- Channel & Payment Breakdown -->
<div class="row mb-4">
    <div class="col-lg-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-shipping-fast text-primary mr-2"></i> Revenue by B2B Fulfillment Mode</h5>
            </div>
            <div class="card-body">
                <?php if (empty($type_breakdown)): ?>
                    <p class="text-muted text-center my-4">No order data available for this period.</p>
                <?php else: foreach ($type_breakdown as $tb): 
                    $pct = $gmv > 0 ? round(($tb['amt'] / $gmv) * 100, 1) : 0;
                    $meta = $type_labels[$tb['order_type']] ?? [ucfirst($tb['order_type']), 'primary'];
                ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small font-weight-bold mb-1">
                            <span><?= htmlspecialchars($meta[0]) ?> (<?= (int)$tb['cnt'] ?> orders)</span>
                            <span><?= format_vnd($tb['amt']) ?> (<?= $pct ?>%)</span>
                        </div>
                        <div class="progress" style="height: 10px; border-radius: 6px;">
                            <div class="progress-bar bg-<?= $meta[1] ?>" role="progressbar" style="width: <?= $pct ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-credit-card text-success mr-2"></i> Revenue by Payment Method</h5>
            </div>
            <div class="card-body">
                <?php if (empty($pay_breakdown)): ?>
                    <p class="text-muted text-center my-4">No payment data available for this period.</p>
                <?php else: foreach ($pay_breakdown as $pb): 
                    $pct = $gmv > 0 ? round(($pb['amt'] / $gmv) * 100, 1) : 0;
                    $meta = $pay_labels[$pb['payment_method']] ?? [strtoupper($pb['payment_method'] ?: 'Other'), 'dark'];
                ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small font-weight-bold mb-1">
                            <span><?= htmlspecialchars($meta[0]) ?> (<?= (int)$pb['cnt'] ?> orders)</span>
                            <span><?= format_vnd($pb['amt']) ?> (<?= $pct ?>%)</span>
                        </div>
                        <div class="progress" style="height: 10px; border-radius: 6px;">
                            <div class="progress-bar bg-<?= $meta[1] ?>" role="progressbar" style="width: <?= $pct ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Top Products & Top Buyers -->
<div class="row">
    <div class="col-lg-7 mb-4">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; overflow: hidden;">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-trophy text-warning mr-2"></i> Top 10 Best-Selling Wholesale SKUs</h5>
                <a href="inventory.php" class="btn btn-sm btn-outline-primary no-print">Inventory</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="thead-light small text-uppercase">
                            <tr>
                                <th>SKU / Product</th>
                                <th>Category</th>
                                <th class="text-center">Base Units Sold</th>
                                <th class="text-right">Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($top_products)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">No product sales recorded in this period.</td></tr>
                            <?php else: foreach ($top_products as $tp): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($tp['name']) ?></strong>
                                        <small class="text-muted d-block">SKU: <?= htmlspecialchars($tp['sku'] ?: 'N/A') ?> | Stock: <?= number_format($tp['stock_quantity']) ?> <?= htmlspecialchars($tp['unit_type'] ?? '') ?></small>
                                    </td>
                                    <td><span class="badge badge-light border"><?= htmlspecialchars($tp['category_name'] ?? 'Uncategorized') ?></span></td>
                                    <td class="text-center font-weight-bold"><?= number_format($tp['base_units_sold']) ?> <?= htmlspecialchars($tp['unit_type'] ?? '') ?></td>
                                    <td class="text-right font-weight-bold text-primary"><?= format_vnd($tp['revenue']) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5 mb-4">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; overflow: hidden;">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-building text-info mr-2"></i> Top Partner Accounts</h5>
                <a href="customers.php" class="btn btn-sm btn-outline-info no-print">Customers</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="thead-light small text-uppercase">
                            <tr>
                                <th>Institution / Buyer</th>
                                <th class="text-center">Orders</th>
                                <th class="text-right">Total Spend</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($top_buyers)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-muted">No customer orders recorded in this period.</td></tr>
                            <?php else: foreach ($top_buyers as $buyer): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($buyer['institution_name'] ?: $buyer['username']) ?></strong>
                                        <small class="text-muted d-block">
                                            <?= $buyer['role'] === 'distributor' ? 'Distributor' : 'B2B Canteen' ?>
                                            <?php if ($buyer['current_debt'] > 0): ?>
                                                &bull; <span class="text-danger">Debt: <?= format_vnd($buyer['current_debt']) ?></span>
                                            <?php endif; ?>
                                        </small>
                                    </td>
                                    <td class="text-center"><span class="badge badge-pill badge-secondary"><?= (int)$buyer['order_count'] ?></span></td>
                                    <td class="text-right font-weight-bold text-success"><?= format_vnd($buyer['total_spent']) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
