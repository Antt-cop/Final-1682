<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Strict authentication: never mock sessions or leak other users' orders
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/public/login.php?redirect=' . urlencode(BASE_URL . '/public/tracking.php'));
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

$orders = [];
$current_uid = intval($_SESSION['user_id']);
$is_admin_viewer = (($_SESSION['role'] ?? '') === 'admin');
$filter_sql = $is_admin_viewer ? "WHERE 1=1" : "WHERE o.user_id = ?";

$stmt = $conn->prepare("
    SELECT o.id, o.user_id, o.status, o.total_amount, o.payment_status, o.payment_method, o.payment_mode,
           o.deposit_amount, o.shipping_address, o.tracking_code, o.created_at,
           o.ghn_fee, o.ghn_warehouse, o.ghn_reason, o.ghn_cod_amount, o.ghn_is_partial_return,
           o.order_type, o.batch_id,
           b.batch_code, b.scheduled_date, b.status AS batch_status, b.tracking_ref AS batch_truck_ref,
           d.id AS dispute_id, d.status AS dispute_status, d.issue_type AS dispute_issue_type,
           d.deduction_amount AS dispute_deduction_amount, d.redelivery_date AS dispute_redelivery_date,
           d.resolution_note AS dispute_resolution_note, d.evidence_image AS dispute_evidence_image
    FROM orders o
    LEFT JOIN delivery_batches b ON o.batch_id = b.id
    LEFT JOIN (
        SELECT d1.* FROM order_disputes d1
        JOIN (SELECT order_id, MAX(id) as max_id FROM order_disputes GROUP BY order_id) d2 
        ON d1.id = d2.max_id
    ) d ON d.order_id = o.id
    $filter_sql
    ORDER BY o.created_at DESC
    LIMIT 50
");
if ($stmt) {
    if (!$is_admin_viewer) {
        $stmt->bind_param("i", $current_uid);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $orders[] = $row;
    }
    $stmt->close();
}

// Pre-fetch all order items for these orders in 1 query (so buyers can inspect items right on Tracking)
$order_items_map = [];
if (!empty($orders)) {
    $oid_list = implode(',', array_map(fn($o) => intval($o['id']), $orders));
    $it_res = $conn->query("
        SELECT oi.order_id, oi.quantity, oi.price_per_unit, oi.total_price, oi.unit_name, oi.unit_ratio,
               p.name AS product_name
        FROM order_items oi
        LEFT JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id IN ($oid_list)
        ORDER BY oi.id ASC
    ");
    if ($it_res) {
        while ($it = $it_res->fetch_assoc()) {
            $order_items_map[(int)$it['order_id']][] = $it;
        }
    }
}

// ── Helper: resolve GHN token from ghn_shops ──────────────────────────────
function get_ghn_token($conn) {
    // Try system default first (for buyer-facing page, we use the system/default shop token)
    $res = $conn->query("SELECT shop_id, token FROM ghn_shops WHERE is_default = 1 LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        return $row;
    }
    // Fallback: any shop
    $res = $conn->query("SELECT shop_id, token FROM ghn_shops LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        return $row;
    }
    return null;
}

// ── Helper: call GHN /shipping-order/detail ───────────────────────────────
function fetch_ghn_detail($tracking_code, $conn) {
    $shop = get_ghn_token($conn);
    if (!$shop || empty($shop['token'])) return null;

    $api_base = getenv('GHN_API_URL') ?: 'https://dev-online-gateway.ghn.vn/shiip/public-api/v2';
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $api_base . '/shipping-order/detail',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => json_encode(['order_code' => $tracking_code]),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Token: ' . $shop['token'],
            'ShopId: ' . $shop['shop_id'],
        ],
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    if (!$response) return null;
    $json = json_decode($response, true);
    if (isset($json['code']) && $json['code'] == 200 && !empty($json['data'])) {
        return $json['data'];
    }
    return null;
}

// ── GHN status → Bootstrap badge colour ──────────────────────────────────
function ghn_badge_class($status) {
    $map = [
        'ready_to_pick'            => 'secondary',
        'picking'                  => 'warning',
        'cancel'                   => 'danger',
        'money_collect_picking'    => 'warning',
        'picked'                   => 'info',
        'storing'                  => 'info',
        'transporting'             => 'primary',
        'sorting'                  => 'primary',
        'delivering'               => 'primary',
        'money_collect_delivering' => 'warning',
        'delivered'                => 'success',
        'delivery_fail'            => 'danger',
        'waiting_to_return'        => 'danger',
        'return'                   => 'danger',
        'return_transporting'      => 'danger',
        'return_sorting'           => 'danger',
        'returning'                => 'danger',
        'return_fail'              => 'danger',
        'returned'                 => 'secondary',
        'exception'                => 'dark',
        'damage'                   => 'dark',
        'lost'                     => 'dark',
    ];
    return $map[strtolower($status)] ?? 'secondary';
}

// Pre-fetch GHN details ONLY for genuine GHN tracking codes (skip internal FLEET-/TRUCK- codes)
// and auto-sync GHN live delivery status back into orders.status
$ghn_details = [];
foreach ($orders as &$orderRef) {
    $tc = trim($orderRef['tracking_code'] ?? '');
    $is_internal_truck = ($tc !== '' && preg_match('/^(TRUCK|FLEET|DKF)-/i', $tc));
    if ($tc !== '' && !$is_internal_truck && empty($orderRef['batch_id'])) {
        $gdLive = fetch_ghn_detail($tc, $conn);
        $ghn_details[$orderRef['id']] = $gdLive;

        if ($gdLive && !empty($gdLive['status'])) {
            $ghnSt = strtolower($gdLive['status']);
            $oid = (int)$orderRef['id'];
            if (in_array($ghnSt, ['picked', 'storing', 'transporting', 'sorting', 'delivering', 'money_collect_delivering'], true) && $orderRef['status'] === 'processing') {
                $conn->query("UPDATE orders SET status = 'shipped' WHERE id = $oid");
                $orderRef['status'] = 'shipped';
            } elseif ($ghnSt === 'delivered' && !in_array($orderRef['status'], ['delivered', 'cancelled'], true)) {
                $payUpdate = ($orderRef['payment_method'] === 'cod') ? ", payment_status = 'paid'" : "";
                $conn->query("UPDATE orders SET status = 'delivered' $payUpdate WHERE id = $oid");
                $orderRef['status'] = 'delivered';
                if ($orderRef['payment_method'] === 'cod') {
                    $orderRef['payment_status'] = 'paid';
                }
            }
        }
    }
}
unset($orderRef);

$page_name = 'tracking';
$page_title = 'Delivery Tracking - CanteenB2B';
include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>Delivery Tracking Dashboard</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/public/my-account.php">My Account</a></li>
                        <li class="breadcrumb-item active">Tracking</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start Tracking -->
    <div class="cart-box-main">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap" style="gap: 10px;">
                        <h3 class="m-0 font-weight-bold">Wholesale Orders &amp; Delivery Releases</h3>
                        <a href="messages.php?tab=tickets" class="btn btn-sm btn-outline-warning text-dark font-weight-bold shadow-sm">
                            <i class="fas fa-ticket-alt mr-1 text-warning"></i> Delivery Dispute Tickets
                        </a>
                    </div>
                    
                    <?php if(empty($orders)): ?>
                        <div class="alert alert-info">You have no active orders to track. <a href="<?= BASE_URL ?>/index.php">Browse our bulk catalog</a> to place an order.</div>
                    <?php else: ?>
                        <?php foreach($orders as $order): ?>
                            <?php
                                // Map status to progress
                                $progress = 0;
                                $status_text = ucfirst($order['status']);
                                switch($order['status']) {
                                    case 'pending': $progress = 25; break;
                                    case 'processing': $progress = 50; break;
                                    case 'shipped': $progress = 75; break;
                                    case 'delivered': $progress = 100; break;
                                    case 'cancelled': $progress = 0; $status_text = 'Cancelled'; break;
                                }
                                $gd = $ghn_details[$order['id']] ?? null; // GHN live data (may be null)

                                // Determine if buyer can cancel this order
                                $cancellable_internal = ['pending', 'processing'];
                                $ghn_blocked_statuses = ['picked','storing','transporting','sorting','delivering','money_collect_delivering','delivered'];
                                $ghn_status_now = strtolower($gd['status'] ?? '');
                                $can_cancel = in_array($order['status'], $cancellable_internal)
                                          && !in_array($ghn_status_now, $ghn_blocked_statuses);
                            ?>
                            <div class="card mb-4 shadow-sm">
                                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
                                    <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                                        <h5 class="m-0 text-white font-weight-bold">Order #<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?></h5>
                                        <?php if (!empty($order['batch_id'])): ?>
                                            <span class="badge badge-info"><i class="fas fa-boxes mr-1"></i> Fleet Batch #<?= htmlspecialchars($order['batch_code']) ?></span>
                                        <?php elseif (($order['order_type'] ?? '') === 'urgent_ad_hoc'): ?>
                                            <span class="badge badge-warning text-dark"><i class="fas fa-bolt mr-1"></i> Urgent Restock</span>
                                        <?php endif; ?>
                                    </div>
                                    <span>Date: <?= date('M d, Y', strtotime($order['created_at'])) ?></span>
                                </div>
                                <div class="card-body">
                                    <div class="row mb-3">
                                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                                            <small class="text-muted d-block">Total Amount</small>
                                            <strong class="text-primary"><?= format_vnd($order['total_amount']) ?></strong>
                                        </div>
                                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                                            <small class="text-muted d-block">Payment</small>
                                            <span class="badge badge-<?= $order['payment_status'] == 'paid' ? 'success' : 'warning text-dark' ?>"><?= ucfirst($order['payment_status']) ?></span>
                                            <small class="text-muted ml-1"><?= strtoupper(str_replace('_', ' ', $order['payment_method'] ?? 'cod')) ?></small>
                                        </div>
                                        <div class="col-md-3 col-6">
                                            <small class="text-muted d-block">Delivery Channel</small>
                                            <?php
                                                $tcVal = trim($order['tracking_code'] ?? '');
                                                $isInternalTruck = ($tcVal !== '' && preg_match('/^(TRUCK|FLEET|DKF)-/i', $tcVal));
                                            ?>
                                            <?php if (!empty($order['batch_id'])): ?>
                                                <span class="badge badge-info"><i class="fas fa-truck-loading mr-1"></i> Scheduled Fleet Batch</span>
                                            <?php elseif ($isInternalTruck): ?>
                                                <span class="badge badge-primary"><i class="fas fa-truck mr-1"></i> Dong Khoi Own Fleet</span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary"><i class="fas fa-shipping-fast mr-1"></i> GHN Express</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-3 col-6">
                                            <small class="text-muted d-block">Current Status</small>
                                            <span class="badge badge-<?= $order['status'] == 'delivered' ? 'success' : ($order['status'] == 'cancelled' ? 'danger' : 'info') ?>">
                                                <?= $status_text ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php if (!empty($order['shipping_address'])): ?>
                                        <div class="small text-muted mb-3">
                                            <i class="fas fa-map-marker-alt text-danger mr-1"></i> <strong>Delivery Address:</strong> <?= htmlspecialchars($order['shipping_address']) ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Progress Bar -->
                                    <?php if($order['status'] != 'cancelled'): ?>
                                    <div class="progress" style="height: 25px;">
                                        <div class="progress-bar progress-bar-striped progress-bar-animated <?= $progress == 100 ? 'bg-success' : 'bg-info' ?>" 
                                             role="progressbar" 
                                             style="width: <?= $progress ?>%;" 
                                             aria-valuenow="<?= $progress ?>" 
                                             aria-valuemin="0" aria-valuemax="100">
                                            <?= $status_text ?>
                                        </div>
                                    </div>
                                    <div class="d-flex justify-content-between mt-2 text-muted small">
                                        <span>Order Placed</span>
                                        <span>Processing</span>
                                        <span>Shipped</span>
                                        <span>Delivered</span>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Order Items Check Panel -->
                                    <?php $oItems = $order_items_map[(int)$order['id']] ?? []; ?>
                                    <?php if (!empty($oItems)): ?>
                                        <div class="mt-3 pt-2 border-top">
                                            <a class="small font-weight-bold text-dark d-inline-flex align-items-center" data-toggle="collapse" href="#orderItems<?= $order['id'] ?>" role="button" aria-expanded="false" style="text-decoration:none;">
                                                <i class="fas fa-list-ul text-primary mr-1"></i> Check Order Items (<?= count($oItems) ?>) <i class="fas fa-chevron-down ml-1 small text-muted"></i>
                                            </a>
                                            <div class="collapse mt-2" id="orderItems<?= $order['id'] ?>">
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-bordered mb-0 bg-white small">
                                                        <thead class="thead-light">
                                                            <tr>
                                                                <th>Product</th>
                                                                <th class="text-center">Quantity</th>
                                                                <th class="text-right">Unit Price</th>
                                                                <th class="text-right">Subtotal</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($oItems as $it): ?>
                                                                <tr>
                                                                    <td class="font-weight-bold"><?= htmlspecialchars($it['product_name'] ?: 'Product') ?></td>
                                                                    <td class="text-center">
                                                                        <?= (int)$it['quantity'] ?> <?= htmlspecialchars($it['unit_name'] ?: 'Unit') ?>
                                                                        <?php if ((int)($it['unit_ratio'] ?? 1) > 1): ?>
                                                                            <span class="text-muted">(<?= (int)$it['quantity'] * (int)$it['unit_ratio'] ?> base)</span>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                    <td class="text-right"><?= format_vnd($it['price_per_unit']) ?></td>
                                                                    <td class="text-right font-weight-bold"><?= format_vnd($it['total_price']) ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($order['dispute_id'])): ?>
                                        <div class="mt-3 p-3 rounded border shadow-sm" style="background: <?= $order['dispute_status'] === 'pending' ? '#fffbeb' : ($order['dispute_status'] === 'resolved_credit' ? '#f0fdf4' : ($order['dispute_status'] === 'resolved_redeliver' ? '#f0f9ff' : '#f8f9fa')) ?>;">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
                                                <div class="font-weight-bold">
                                                    <i class="fas fa-ticket-alt mr-1 text-primary"></i> 
                                                    Dispute Ticket #DISP-<?= str_pad($order['dispute_id'], 4, '0', STR_PAD_LEFT) ?>:
                                                    <?php if ($order['dispute_status'] === 'pending'): ?>
                                                        <span class="badge badge-warning text-dark ml-1"><i class="fas fa-clock mr-1"></i> Under Warehouse Review</span>
                                                    <?php elseif ($order['dispute_status'] === 'resolved_redeliver'): ?>
                                                        <span class="badge badge-info ml-1"><i class="fas fa-truck mr-1"></i> Redelivery Approved</span>
                                                    <?php elseif ($order['dispute_status'] === 'resolved_credit'): ?>
                                                        <span class="badge badge-success ml-1"><i class="fas fa-check-circle mr-1"></i> Credit Deducted</span>
                                                    <?php elseif ($order['dispute_status'] === 'rejected'): ?>
                                                        <span class="badge badge-secondary ml-1"><i class="fas fa-times mr-1"></i> Closed / Rejected</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="d-flex align-items-center" style="gap: 8px;">
                                                    <?php if (!empty($order['dispute_evidence_image'])): ?>
                                                        <a href="<?= BASE_URL ?>/<?= htmlspecialchars($order['dispute_evidence_image']) ?>" target="_blank" class="small text-primary font-weight-bold mr-2">
                                                            <i class="fas fa-image mr-1"></i> View Evidence
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="messages.php?tab=tickets" class="btn btn-xs btn-outline-primary font-weight-bold">
                                                        <i class="fas fa-ticket-alt mr-1"></i> Ticket Details
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="small mt-2" style="color: #334155; line-height: 1.5;">
                                                <?php if ($order['dispute_status'] === 'pending'): ?>
                                                    <i class="fas fa-spinner fa-spin mr-1 text-warning"></i> Dong Khoi Store Warehouse Operations is verifying the delivery manifest and dispatch CCTV. Redelivery or credit deduction will be processed shortly.
                                                <?php elseif ($order['dispute_status'] === 'resolved_redeliver'): ?>
                                                    <span class="text-info font-weight-bold"><i class="fas fa-truck mr-1"></i> Replacement fleet delivery scheduled for <?= date('d/m/Y', strtotime($order['dispute_redelivery_date'])) ?>.</span> <?= htmlspecialchars($order['dispute_resolution_note']) ?>
                                                <?php elseif ($order['dispute_status'] === 'resolved_credit'): ?>
                                                    <span class="text-success font-weight-bold"><i class="fas fa-check-circle mr-1"></i> Deducted <?= format_vnd($order['dispute_deduction_amount']) ?> directly from your current Statement of Account.</span> <?= htmlspecialchars($order['dispute_resolution_note']) ?>
                                                <?php elseif ($order['dispute_status'] === 'rejected'): ?>
                                                    <span class="text-danger font-weight-bold"><i class="fas fa-times-circle mr-1"></i> Not Approved:</span> <?= htmlspecialchars($order['dispute_resolution_note'] ?: 'All items verified per warehouse dispatch records.') ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                </div>
                                <div class="card-footer bg-light d-flex align-items-center justify-content-between flex-wrap" style="gap: 8px;">
                                    <!-- LEFT: GHN Shipping Info -->
                                    <div class="d-flex align-items-center flex-wrap" style="gap: 10px;">
                                        <?php
                                            $effective_ghn_status = ($gd && !empty($gd['status'])) ? $gd['status'] : '';
                                            if (!empty($order['ghn_warehouse'])) {
                                                if ($order['status'] === 'delivered') {
                                                    $effective_ghn_status = 'delivered';
                                                } elseif ($order['status'] === 'shipped' && in_array(strtolower($effective_ghn_status), ['', 'ready_to_pick', 'picking'], true)) {
                                                    $effective_ghn_status = 'delivering';
                                                } elseif ($order['status'] === 'returned') {
                                                    $effective_ghn_status = 'returned';
                                                } elseif ($order['status'] === 'cancelled') {
                                                    $effective_ghn_status = 'cancel';
                                                }
                                            }
                                        ?>
                                        <?php if ($effective_ghn_status !== ''): ?>
                                            <span class="badge badge-<?= ghn_badge_class($effective_ghn_status) ?>" style="font-size:0.82rem; padding:4px 10px; letter-spacing:0.4px;">
                                                <?= strtoupper(str_replace('_', ' ', $effective_ghn_status)) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($order['ghn_warehouse'])): ?>
                                            <span class="text-muted small">
                                                <i class="fas fa-warehouse mr-1"></i><?= htmlspecialchars($order['ghn_warehouse']) ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($order['ghn_cod_amount']) && $order['payment_method'] === 'cod'): ?>
                                            <span class="small">
                                                <i class="fas fa-money-bill-wave text-secondary mr-1"></i>COD: <strong><?= format_vnd($order['ghn_cod_amount']) ?></strong>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($order['ghn_reason'])): ?>
                                            <span class="small text-danger">
                                                <i class="fas fa-exclamation-circle mr-1"></i><?= htmlspecialchars($order['ghn_reason']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <!-- RIGHT: Action Buttons -->
                                    <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">

                                        <?php if (!empty($order['batch_id'])): ?>
                                            <div class="p-2 px-3 rounded bg-white border border-info d-flex align-items-center shadow-sm">
                                                <i class="fas fa-truck-moving text-info mr-2"></i>
                                                <div>
                                                    <div class="small font-weight-bold text-dark">
                                                        Fleet Release: <strong>#<?= htmlspecialchars($order['batch_code']) ?></strong>
                                                    </div>
                                                    <div class="text-muted small">
                                                        Date: <strong><?= date('D, M d', strtotime($order['scheduled_date'])) ?></strong>
                                                        <?php if (!empty($order['batch_truck_ref'])): ?>
                                                            | Truck: <strong class="text-primary"><?= htmlspecialchars($order['batch_truck_ref']) ?></strong>
                                                        <?php endif; ?>
                                                        | Status: <span class="badge badge-<?= $order['batch_status'] === 'delivered' ? 'success' : ($order['batch_status'] === 'dispatched' ? 'info' : 'warning') ?>"><?= ucfirst($order['batch_status'] ?? 'Scheduled') ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php elseif (!empty($order['tracking_code']) && preg_match('/^(TRUCK|FLEET|DKF)-/i', trim($order['tracking_code']))): ?>
                                            <div class="p-2 px-3 rounded bg-white border border-primary d-flex align-items-center shadow-sm">
                                                <i class="fas fa-truck text-primary mr-2"></i>
                                                <div class="small">
                                                    <strong class="text-dark">Dong Khoi Own Fleet:</strong>
                                                    <span class="text-primary font-weight-bold ml-1"><?= htmlspecialchars($order['tracking_code']) ?></span>
                                                </div>
                                            </div>
                                        <?php elseif (!empty($order['tracking_code'])): ?>
                                            <a href="https://donhang.ghn.vn/?order_code=<?= htmlspecialchars($order['tracking_code']) ?>"
                                               target="_blank"
                                               class="btn btn-sm btn-primary">
                                                <i class="fas fa-truck mr-1"></i> Tracking Order
                                            </a>
                                            <span class="text-muted small ml-1">
                                                Code: <strong><?= htmlspecialchars($order['tracking_code']) ?></strong>
                                            </span>
                                        <?php elseif ($order['status'] == 'shipped'): ?>
                                            <span class="badge badge-warning text-dark">
                                                <i class="fas fa-clock mr-1"></i> Waiting for dispatch ref
                                            </span>
                                        <?php endif; ?>

                                        <?php
                                        // Only allow Confirm Receipt once the order is actually dispatched/shipped or GHN is delivering
                                        $is_b2b_release    = !empty($order['batch_id']);
                                        $show_received_btn = ($order['status'] !== 'delivered' && $order['status'] !== 'cancelled')
                                                          && ($order['status'] === 'shipped' || ($order['batch_status'] ?? '') === 'dispatched' || $ghn_status_now === 'delivering');
                                        
                                        // Allow reporting discrepancy for any in-transit or delivered order
                                        $can_report_issue  = in_array($order['status'], ['shipped', 'delivered']);
                                        ?>

                                        <?php if ($order['status'] === 'delivered'): ?>
                                            <span class="badge badge-success px-3 py-2 font-weight-bold shadow-sm">
                                                <i class="fas fa-check-circle mr-1"></i> Delivery Completed
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($show_received_btn): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-success btn-mark-received shadow-sm font-weight-bold"
                                                    data-order-id="<?= $order['id'] ?>"
                                                    data-order-num="<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?>">
                                                <i class="fas fa-check-circle mr-1"></i> <?= $is_b2b_release ? "Confirm Full Receipt (Manifest)" : "I've Received My Order" ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if (!empty($order['dispute_id'])): ?>
                                            <a href="messages.php?tab=tickets"
                                               class="btn btn-sm btn-outline-warning text-dark shadow-sm font-weight-bold"
                                               title="View ticket resolution progress">
                                                <i class="fas fa-ticket-alt text-warning mr-1"></i> Ticket Progress #DISP-<?= str_pad($order['dispute_id'], 4, '0', STR_PAD_LEFT) ?>
                                            </a>
                                        <?php elseif ($can_report_issue): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-warning text-dark btn-report-issue shadow-sm font-weight-bold"
                                                    data-order-id="<?= $order['id'] ?>"
                                                    data-order-num="<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?>"
                                                    title="Report missing items, shortage, or damaged goods">
                                                <i class="fas fa-exclamation-triangle text-warning mr-1"></i> Report Shortage / Issue
                                            </button>
                                        <?php endif; ?>

                                        <?php
                                        $pmLower = strtolower(trim($order['payment_method'] ?? ''));
                                        $can_retry_pay = ($order['status'] === 'pending' && $order['payment_status'] !== 'paid' && in_array($pmLower, ['vnpay', 'momo'], true));
                                        ?>
                                        <?php if ($can_retry_pay): ?>
                                            <a href="<?= BASE_URL ?>/app/handlers/retry_payment.php?order_id=<?= (int)$order['id'] ?>"
                                               class="btn btn-sm btn-primary font-weight-bold shadow-sm">
                                                <i class="fas fa-credit-card mr-1"></i> Pay Now (<?= strtoupper($pmLower) ?>)
                                            </a>
                                        <?php endif; ?>

                                        <?php if ($can_cancel): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger btn-cancel-order"
                                                    data-order-id="<?= $order['id'] ?>"
                                                    data-order-num="<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?>">
                                                <i class="fas fa-times-circle mr-1"></i> Cancel Order
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <!-- End Tracking -->

<!-- ===== Received Order Modal ===== -->
<div class="modal fade" id="receivedOrderModal" tabindex="-1" role="dialog" aria-labelledby="receivedOrderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header" style="background:#28a745; color:#fff; border:none;">
                <h5 class="modal-title" id="receivedOrderModalLabel">
                    <i class="fas fa-check-circle mr-2"></i>
                    Confirm Receipt — Order <span id="received-order-num"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Please confirm that you have <strong>physically received</strong> this order in good condition.</p>
                <ul class="text-muted small">
                    <li>This action cannot be undone.</li>
                    <li>COD orders will be marked as <strong>Paid</strong> upon confirmation.</li>
                </ul>
                <div id="received-error" class="alert alert-danger mt-3" style="display:none;"></div>
            </div>
            <div class="modal-footer" style="border:none; background:#f8f9fa;">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirm-received-btn">
                    <span id="received-btn-text"><i class="fas fa-check-circle mr-1"></i> Yes, I've Received It</span>
                    <span id="received-btn-loading" style="display:none;">
                        <span class="spinner-border spinner-border-sm mr-1"></span> Processing...
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ===== Cancel Order Modal ===== -->
<div class="modal fade" id="cancelOrderModal" tabindex="-1" role="dialog" aria-labelledby="cancelOrderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header" style="background:#dc3545; color:#fff; border:none;">
                <h5 class="modal-title" id="cancelOrderModalLabel">
                    <i class="fas fa-times-circle mr-2"></i>
                    Cancel Order <span id="cancel-order-num"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3">Please select a reason for cancellation:</p>
                <div class="cancel-reason-list">
                    <label class="cancel-reason-option">
                        <input type="radio" name="cancel_reason" value="no_need">
                        <span>I no longer need this order</span>
                    </label>
                    <label class="cancel-reason-option">
                        <input type="radio" name="cancel_reason" value="change_product">
                        <span>I want to change products or quantity</span>
                    </label>
                    <label class="cancel-reason-option">
                        <input type="radio" name="cancel_reason" value="other">
                        <span>Other</span>
                    </label>
                </div>
                <div id="cancel-note-wrap" style="display:none; margin-top:10px;">
                    <textarea id="cancel-note" class="form-control" rows="2"
                              placeholder="Please describe your reason..."
                              maxlength="255" style="resize:none;"></textarea>
                </div>
                <div id="cancel-error" class="alert alert-danger mt-3" style="display:none;"></div>
            </div>
            <div class="modal-footer" style="border:none; background:#f8f9fa;">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Keep Order</button>
                <button type="button" class="btn btn-danger" id="confirm-cancel-btn" disabled>
                    <span id="cancel-btn-text"><i class="fas fa-times-circle mr-1"></i> Confirm Cancellation</span>
                    <span id="cancel-btn-loading" style="display:none;">
                        <span class="spinner-border spinner-border-sm mr-1"></span> Processing...
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>

<style>
.cancel-reason-option {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 10px 14px;
    border: 1.5px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 8px;
    cursor: pointer;
    transition: border-color .15s, background .15s;
    font-weight: 500;
    color: #333;
    width: 100%;
}
.cancel-reason-option:hover {
    border-color: #dc3545;
    background: #fff5f5;
}
.cancel-reason-option input[type="radio"] {
    margin-top: 2px;
    accent-color: #dc3545;
    flex-shrink: 0;
}
.cancel-reason-option.selected {
    border-color: #dc3545;
    background: #fff0f0;
}
</style>

<script>
(function () {
    var currentOrderId = null;

    // Open modal
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-cancel-order');
        if (!btn) return;
        currentOrderId = btn.getAttribute('data-order-id');
        var orderNum   = btn.getAttribute('data-order-num');

        // Reset modal state
        document.getElementById('cancel-order-num').textContent = '#' + orderNum;
        document.querySelectorAll('input[name="cancel_reason"]').forEach(function(r) { r.checked = false; });
        document.querySelectorAll('.cancel-reason-option').forEach(function(l) { l.classList.remove('selected'); });
        document.getElementById('cancel-note-wrap').style.display = 'none';
        document.getElementById('cancel-note').value = '';
        document.getElementById('cancel-error').style.display = 'none';
        document.getElementById('confirm-cancel-btn').disabled = true;
        $('#cancelOrderModal').modal('show');
    });

    // Radio change
    document.querySelectorAll('input[name="cancel_reason"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.cancel-reason-option').forEach(function(l) { l.classList.remove('selected'); });
            this.closest('.cancel-reason-option').classList.add('selected');

            var noteWrap = document.getElementById('cancel-note-wrap');
            noteWrap.style.display = (this.value === 'other') ? 'block' : 'none';
            if (this.value !== 'other') document.getElementById('cancel-note').value = '';

            document.getElementById('confirm-cancel-btn').disabled = false;
        });
    });

    // Confirm cancellation
    document.getElementById('confirm-cancel-btn').addEventListener('click', function () {
        var reason = document.querySelector('input[name="cancel_reason"]:checked');
        if (!reason) return;

        var note = document.getElementById('cancel-note').value.trim();
        if (reason.value === 'other' && !note) {
            var err = document.getElementById('cancel-error');
            err.textContent = 'Please describe your reason.';
            err.style.display = 'block';
            return;
        }

        // Show loading
        document.getElementById('cancel-btn-text').style.display    = 'none';
        document.getElementById('cancel-btn-loading').style.display = 'inline';
        document.getElementById('confirm-cancel-btn').disabled = true;
        document.getElementById('cancel-error').style.display = 'none';

        var fd = new FormData();
        fd.append('order_id',      currentOrderId);
        fd.append('cancel_reason', reason.value);
        fd.append('cancel_note',   note);

        fetch('<?= BASE_URL ?>/app/ajax/cancel_order.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            if (json.status === 'success') {
                $('#cancelOrderModal').modal('hide');
                location.reload();
            } else {
                var err = document.getElementById('cancel-error');
                err.textContent = json.message || 'An error occurred. Please try again.';
                err.style.display = 'block';
                document.getElementById('cancel-btn-text').style.display    = 'inline';
                document.getElementById('cancel-btn-loading').style.display = 'none';
                document.getElementById('confirm-cancel-btn').disabled = false;
            }
        })
        .catch(function (e) {
            var err = document.getElementById('cancel-error');
            err.textContent = 'Network error: ' + e.message;
            err.style.display = 'block';
            document.getElementById('cancel-btn-text').style.display    = 'inline';
            document.getElementById('cancel-btn-loading').style.display = 'none';
            document.getElementById('confirm-cancel-btn').disabled = false;
        });
    });
})();

// ── "I've Received My Order" handler ─────────────────────────────────────────
(function () {
    var receivedOrderId = null;

    // Open modal when button clicked
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-mark-received');
        if (!btn) return;
        receivedOrderId = btn.getAttribute('data-order-id');
        var orderNum    = btn.getAttribute('data-order-num');

        document.getElementById('received-order-num').textContent = '#' + orderNum;
        document.getElementById('received-error').style.display = 'none';
        document.getElementById('received-btn-text').style.display    = 'inline';
        document.getElementById('received-btn-loading').style.display = 'none';
        document.getElementById('confirm-received-btn').disabled = false;
        $('#receivedOrderModal').modal('show');
    });

    // Confirm button
    document.getElementById('confirm-received-btn').addEventListener('click', function () {
        document.getElementById('received-btn-text').style.display    = 'none';
        document.getElementById('received-btn-loading').style.display = 'inline';
        document.getElementById('confirm-received-btn').disabled = true;
        document.getElementById('received-error').style.display = 'none';

        var fd = new FormData();
        fd.append('order_id', receivedOrderId);

        fetch('<?= BASE_URL ?>/app/ajax/mark_received.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            if (json.status === 'success') {
                $('#receivedOrderModal').modal('hide');
                location.reload();
            } else {
                var err = document.getElementById('received-error');
                err.textContent = json.message || 'An error occurred. Please try again.';
                err.style.display = 'block';
                document.getElementById('received-btn-text').style.display    = 'inline';
                document.getElementById('received-btn-loading').style.display = 'none';
                document.getElementById('confirm-received-btn').disabled = false;
            }
        })
        .catch(function (e) {
            var err = document.getElementById('received-error');
            err.textContent = 'Network error: ' + e.message;
            err.style.display = 'block';
            document.getElementById('received-btn-text').style.display    = 'inline';
            document.getElementById('received-btn-loading').style.display = 'none';
            document.getElementById('confirm-received-btn').disabled = false;
        });
    });
})();
</script>

<!-- ===== Report Delivery Issue / Missing Items Modal ===== -->
<div class="modal fade" id="reportIssueModal" tabindex="-1" role="dialog" aria-labelledby="reportIssueModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header bg-warning text-dark" style="border:none;">
                <h5 class="modal-title font-weight-bold" id="reportIssueModalLabel">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    Report Delivery Issue — Order <span id="report-order-num"></span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">
                    If your shipment has discrepancies compared to the dispatch manifest or arrived with missing/damaged goods, submit a report below for immediate warehouse verification, redelivery, or credit adjustment.
                </p>
                <div class="form-group">
                    <label class="font-weight-bold small text-dark">Issue Category <span class="text-danger">*</span></label>
                    <select id="report-issue-type" class="form-control">
                        <option value="missing_items">Missing Items / Case Shortage</option>
                        <option value="damaged_goods">Damaged or Dented Packaging in Transit</option>
                        <option value="wrong_items">Wrong Items / Incorrect Packaging Spec</option>
                        <option value="other">Other Delivery Issue</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="font-weight-bold small text-dark">Detailed Description of Missing/Damaged Items <span class="text-danger">*</span></label>
                    <textarea id="report-details" class="form-control" rows="3" 
                              placeholder="Example: Ordered 5 boxes of Hao Hao Hot & Sour Shrimp Noodles, received only 4 boxes upon truck handover (1 box missing)..." required></textarea>
                </div>
                <div class="form-group">
                    <label class="font-weight-bold small text-dark"><i class="fas fa-camera mr-1 text-primary"></i> Attach Signed Delivery Slip or Damage Photo</label>
                    <input type="file" id="report-evidence-file" class="form-control-file" accept="image/png, image/jpeg, image/webp" onchange="previewDisputeImage(this)">
                    <small class="text-muted d-block mt-1">Uploading the delivery manifest co-signed by the driver speeds up warehouse verification.</small>
                    <div id="report-img-preview-wrap" class="mt-2" style="display:none;">
                        <img id="report-img-preview" src="" class="img-thumbnail" style="max-height: 110px;">
                    </div>
                </div>
                <div id="report-error" class="alert alert-danger mt-2" style="display:none;"></div>
                <div id="report-success" class="alert alert-success mt-2" style="display:none;"></div>
            </div>
            <div class="modal-footer" style="border:none; background:#f8f9fa;">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning font-weight-bold text-dark" id="confirm-report-btn">
                    <span id="report-btn-text"><i class="fas fa-paper-plane mr-1"></i> Submit Dispute Claim</span>
                    <span id="report-btn-loading" style="display:none;">
                        <span class="spinner-border spinner-border-sm mr-1"></span> Submitting...
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function previewDisputeImage(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            $('#report-img-preview').attr('src', e.target.result);
            $('#report-img-preview-wrap').show();
        };
        reader.readAsDataURL(input.files[0]);
    } else {
        $('#report-img-preview-wrap').hide();
    }
}

// ── "Report Issue / Missing Items" handler ───────────────────────────────────
(function () {
    var reportOrderId = null;

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-report-issue');
        if (!btn) return;
        reportOrderId = btn.getAttribute('data-order-id');
        var orderNum  = btn.getAttribute('data-order-num');

        document.getElementById('report-order-num').textContent = '#' + orderNum;
        document.getElementById('report-error').style.display   = 'none';
        document.getElementById('report-success').style.display = 'none';
        document.getElementById('report-details').value         = '';
        var f = document.getElementById('report-evidence-file');
        if (f) f.value = '';
        $('#report-img-preview-wrap').hide();
        document.getElementById('report-btn-text').style.display    = 'inline';
        document.getElementById('report-btn-loading').style.display = 'none';
        document.getElementById('confirm-report-btn').disabled      = false;
        $('#reportIssueModal').modal('show');
    });

    document.getElementById('confirm-report-btn').addEventListener('click', function () {
        var details   = document.getElementById('report-details').value.trim();
        var issueType = document.getElementById('report-issue-type').value;

        if (!details) {
            var err = document.getElementById('report-error');
            err.textContent = 'Please describe the missing items or delivery issue in detail.';
            err.style.display = 'block';
            return;
        }

        document.getElementById('report-btn-text').style.display    = 'none';
        document.getElementById('report-btn-loading').style.display = 'inline';
        document.getElementById('confirm-report-btn').disabled      = true;
        document.getElementById('report-error').style.display       = 'none';

        var fd = new FormData();
        fd.append('order_id', reportOrderId);
        fd.append('issue_type', issueType);
        fd.append('details', details);

        var fileInput = document.getElementById('report-evidence-file');
        if (fileInput && fileInput.files && fileInput.files[0]) {
            fd.append('evidence_image', fileInput.files[0]);
        }

        fetch('<?= BASE_URL ?>/app/ajax/report_delivery_issue.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            if (json.status === 'success') {
                var succ = document.getElementById('report-success');
                succ.textContent = json.message || 'Dispute ticket submitted successfully.';
                succ.style.display = 'block';
                setTimeout(function () {
                    $('#reportIssueModal').modal('hide');
                    location.reload();
                }, 1800);
            } else {
                var err = document.getElementById('report-error');
                err.textContent = json.message || 'An error occurred. Please try again.';
                err.style.display = 'block';
                document.getElementById('report-btn-text').style.display    = 'inline';
                document.getElementById('report-btn-loading').style.display = 'none';
                document.getElementById('confirm-report-btn').disabled      = false;
            }
        })
        .catch(function (e) {
            var err = document.getElementById('report-error');
            err.textContent = 'Network connection error: ' + e.message;
            err.style.display = 'block';
            document.getElementById('report-btn-text').style.display    = 'inline';
            document.getElementById('report-btn-loading').style.display = 'none';
            document.getElementById('confirm-report-btn').disabled      = false;
        });
    });
})();
</script>

<?php
include INCLUDES_PATH . '/footer.php';
?>
