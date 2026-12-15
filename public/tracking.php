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
           o.order_type, o.batch_id, o.delivered_at, o.buyer_confirmed_at,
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
                                            // Check latest synced webhook status from ghn_webhook.log for exact step display (picking/picked/delivering/delivered)
                                            $tcCodeForLog = trim($order['tracking_code'] ?? '');
                                            if ($tcCodeForLog !== '' && file_exists(ROOT_PATH . '/ghn_webhook.log')) {
                                                static $webhookLastStatusMap = null;
                                                if ($webhookLastStatusMap === null) {
                                                    $webhookLastStatusMap = [];
                                                    $wLines = @file(ROOT_PATH . '/ghn_webhook.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                                                    foreach ($wLines as $wl) {
                                                        $jPos = strpos($wl, '{"OrderCode"');
                                                        if ($jPos !== false) {
                                                            $wp = json_decode(substr($wl, $jPos), true);
                                                            if (is_array($wp) && !empty($wp['OrderCode']) && !empty($wp['Status'])) {
                                                                $webhookLastStatusMap[$wp['OrderCode']] = strtolower((string)$wp['Status']);
                                                            }
                                                        }
                                                    }
                                                }
                                                if (!empty($webhookLastStatusMap[$tcCodeForLog])) {
                                                    $effective_ghn_status = $webhookLastStatusMap[$tcCodeForLog];
                                                }
                                            }
                                            if (!empty($order['ghn_warehouse']) && $effective_ghn_status === '') {
                                                if ($order['status'] === 'delivered') {
                                                    $effective_ghn_status = 'delivered';
                                                } elseif ($order['status'] === 'shipped') {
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
                                            <button type="button"
                                                    class="btn btn-sm btn-primary btn-ghn-tracking font-weight-bold shadow-sm"
                                                    data-order-id="<?= (int)$order['id'] ?>"
                                                    data-order-num="<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?>"
                                                    data-tracking-code="<?= htmlspecialchars($order['tracking_code']) ?>"
                                                    data-local-status="<?= htmlspecialchars($order['status']) ?>"
                                                    data-effective-ghn="<?= htmlspecialchars($effective_ghn_status ?: $order['status']) ?>"
                                                    data-ghn-warehouse="<?= htmlspecialchars($order['ghn_warehouse'] ?? '') ?>"
                                                    data-payment-method="<?= htmlspecialchars($order['payment_method'] ?? '') ?>"
                                                    data-payment-status="<?= htmlspecialchars($order['payment_status'] ?? '') ?>"
                                                    data-total-amount="<?= (int)$order['total_amount'] ?>"
                                                    data-shipping-address="<?= htmlspecialchars($order['shipping_address'] ?? '') ?>">
                                                <i class="fas fa-truck mr-1"></i> Tracking Order
                                            </button>
                                            <span class="text-muted small ml-1">
                                                Code: <strong><?= htmlspecialchars($order['tracking_code']) ?></strong>
                                            </span>
                                        <?php elseif ($order['status'] == 'shipped'): ?>
                                            <span class="badge badge-warning text-dark">
                                                <i class="fas fa-clock mr-1"></i> Waiting for dispatch ref
                                            </span>
                                        <?php endif; ?>

                                        <?php
                                        // Auto-complete any delivered order after 24 hours if buyer forgot to confirm
                                        $is_b2b_release = !empty($order['batch_id']);
                                        $is_buyer_confirmed = !empty($order['buyer_confirmed_at']);
                                        $hours_since_delivered = 0;
                                        if ($order['status'] === 'delivered' && !$is_buyer_confirmed && !empty($order['delivered_at'])) {
                                            $hours_since_delivered = (time() - strtotime($order['delivered_at'])) / 3600;
                                            if ($hours_since_delivered >= 24) {
                                                $oidAuto = (int)$order['id'];
                                                $conn->query("UPDATE orders SET buyer_confirmed_at = NOW() WHERE id = $oidAuto AND buyer_confirmed_at IS NULL");
                                                $is_buyer_confirmed = true;
                                            }
                                        }

                                        if ($is_b2b_release || $isInternalTruck) {
                                            // Internal fleet: buyer confirms receipt once truck is dispatched/delivered
                                            $show_received_btn = !$is_buyer_confirmed
                                                              && in_array($order['status'], ['shipped', 'delivered'], true);
                                        } else {
                                            // GHN Express: buyer ONLY confirms AFTER shipper has delivered (NOT while shipping/delivering!)
                                            $show_received_btn = ($order['status'] === 'delivered' && !$is_buyer_confirmed);
                                        }
                                        $show_completed_badge = ($order['status'] === 'delivered' && $is_buyer_confirmed);

                                        // Allow reporting discrepancy once delivered (or in-transit for B2B fleet)
                                        $can_report_issue  = ($order['status'] === 'delivered') || (($is_b2b_release || $isInternalTruck) && $order['status'] === 'shipped');
                                        ?>

                                        <?php if ($show_completed_badge): ?>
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

<!-- ===== Live GHN Express Tracking Modal ===== -->
<div class="modal fade" id="ghnTrackingModal" tabindex="-1" role="dialog" aria-labelledby="ghnTrackingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content" style="border-radius:14px; overflow:hidden; border:none;">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #f26522 0%, #d94e0f 100%); border:none;">
                <div>
                    <h5 class="modal-title font-weight-bold mb-0" id="ghnTrackingModalLabel">
                        <i class="fas fa-shipping-fast mr-2"></i> GHN Express Live Tracking — <span id="ghn-modal-code"></span>
                    </h5>
                    <small style="opacity:0.9;">Order <span id="ghn-modal-order-num"></span> &bull; Live GHN Staging API &amp; Webhook Sync</small>
                </div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4" id="ghn-modal-body" style="background:#f8fafc;">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Fetching live parcel details from GHN API...</div>
                </div>
            </div>
            <div class="modal-footer bg-white border-top">
                <span class="small text-muted mr-auto"><i class="fas fa-server mr-1"></i> Source: <code>dev-online-gateway.ghn.vn</code></span>
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// ── Live GHN Express Tracking Modal Handler ─────────────────────────────────
(function () {
    function escHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }
    function fmtVnd(n) {
        return Number(n || 0).toLocaleString('vi-VN') + ' ₫';
    }
    function statusBadgeClass(st) {
        st = String(st || '').toLowerCase();
        if (st === 'delivered') return 'badge-success';
        if (st === 'delivering' || st === 'shipped' || st === 'transporting' || st === 'picked') return 'badge-info';
        if (st === 'cancel' || st === 'cancelled' || st === 'returned') return 'badge-danger';
        return 'badge-warning text-dark';
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-ghn-tracking');
        if (!btn) return;

        var orderId      = btn.getAttribute('data-order-id');
        var orderNum     = btn.getAttribute('data-order-num');
        var code         = btn.getAttribute('data-tracking-code');
        var effectiveGhn = btn.getAttribute('data-effective-ghn') || '';
        var wh           = btn.getAttribute('data-ghn-warehouse') || '';
        var payMethod    = (btn.getAttribute('data-payment-method') || '').toUpperCase();
        var payStatus    = (btn.getAttribute('data-payment-status') || '').toUpperCase();
        var totalAmt     = btn.getAttribute('data-total-amount') || 0;
        var fallbackAddr = btn.getAttribute('data-shipping-address') || '';

        document.getElementById('ghn-modal-code').textContent = code;
        document.getElementById('ghn-modal-order-num').textContent = '#' + orderNum;
        var body = document.getElementById('ghn-modal-body');
        body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary mb-2" role="status"></div><div class="small text-muted">Fetching live parcel details from GHN API...</div></div>';
        $('#ghnTrackingModal').modal('show');

        var fd = new FormData();
        fd.append('order_id', orderId);

        fetch('<?= BASE_URL ?>/app/ajax/ghn_order_detail.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            var d = (json && json.code === 200 && json.data) ? json.data : null;
            var whList = (json && Array.isArray(json.webhook_timeline)) ? json.webhook_timeline : [];
            var latestWhStatus = (whList.length > 0 && whList[0].status) ? String(whList[0].status).toLowerCase() : '';
            var rawSt = String(latestWhStatus || effectiveGhn || (d && d.status) || 'ready_to_pick').toLowerCase();
            var statusLabel = rawSt.replace(/_/g, ' ').toUpperCase();
            var toName  = (d && d.to_name) ? d.to_name : 'Customer';
            var toPhone = (d && d.to_phone) ? d.to_phone : '—';
            var toAddr  = (d && d.to_address) ? d.to_address : fallbackAddr;
            var weight  = (d && d.weight) ? (d.weight + ' g') : '—';
            var codAmt  = (d && typeof d.cod_amount !== 'undefined') ? d.cod_amount : (payMethod === 'COD' ? totalAmt : 0);
            var hubName = (whList.length > 0 && whList[0].warehouse) ? whList[0].warehouse : (wh || (d && d.current_warehouse_name) || 'GHN Can Tho Hub - Ninh Kieu');
            var leadtimeIso = (d && d.leadtime) ? String(d.leadtime).substring(0, 10) : '';

            // 1. Human-readable ETA banner ("how long until delivery?")
            var etaText = 'Estimated delivery in 1–2 business days (Can Tho Inner City)';
            var etaBg   = '#eff6ff', etaBorder = '#bfdbfe', etaColor = '#1e40af';
            if (rawSt === 'delivered') {
                etaText = 'Parcel Delivered Successfully — Handed over to recipient.';
                etaBg = '#f0fdf4'; etaBorder = '#bbf7d0'; etaColor = '#166534';
            } else if (rawSt === 'cancel' || rawSt === 'cancelled' || rawSt === 'returned' || rawSt === 'delivery_fail') {
                etaText = 'Shipment Cancelled / Delivery Failed — Returning or awaiting redelivery.';
                etaBg = '#fef2f2'; etaBorder = '#fecaca'; etaColor = '#991b1b';
            } else if (leadtimeIso) {
                var parts = leadtimeIso.split('-');
                var etaDate = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                var now = new Date();
                var today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                var diffDays = Math.round((etaDate - today) / 86400000);
                var fmtDate = parts[2] + '/' + parts[1] + '/' + parts[0];
                if (diffDays <= 0) {
                    etaText = 'Expected Delivery: Today (' + fmtDate + ') — Out for local Can Tho delivery';
                } else if (diffDays === 1) {
                    etaText = 'Expected Delivery: Tomorrow (' + fmtDate + ') — Approx. 1 day remaining';
                } else {
                    etaText = 'Expected Delivery: ' + fmtDate + ' — Approx. ' + diffDays + ' days remaining';
                }
            }

            // 2. Visual 5-step GHN location stepper ("where is the parcel right now?")
            var stepRankMap = {
                'ready_to_pick': 1, 'picking': 1, 'money_collect_picking': 1,
                'picked': 2,
                'storing': 3, 'transporting': 3, 'sorting': 3,
                'delivering': 4, 'money_collect_delivering': 4, 'shipped': 4,
                'delivered': 5
            };
            var curRank = stepRankMap[rawSt] || 1;
            var stepsDef = [
                { r: 1, icon: 'fa-box-open',      title: 'Order Created',    sub: 'Central Warehouse' },
                { r: 2, icon: 'fa-people-carry',  title: 'Picked Up',        sub: 'GHN Driver' },
                { r: 3, icon: 'fa-warehouse',     title: 'Sorting Hub',      sub: 'Can Tho Hub' },
                { r: 4, icon: 'fa-motorcycle',    title: 'Out for Delivery', sub: 'On the way' },
                { r: 5, icon: 'fa-check-circle',  title: 'Delivered',        sub: 'Completed' }
            ];
            var stepperHtml = '<div class="d-flex justify-content-between text-center mb-3 px-1" style="gap:6px;">';
            stepsDef.forEach(function (st) {
                var done = (curRank >= st.r);
                var active = (curRank === st.r);
                var circleBg = done ? (rawSt === 'delivered' ? '#16a34a' : '#f26522') : '#e2e8f0';
                var circleFg = done ? '#ffffff' : '#94a3b8';
                var ring = active ? 'box-shadow:0 0 0 4px rgba(242,101,34,0.22);' : '';
                stepperHtml += '<div style="flex:1; min-width:0;">'
                    + '<div style="width:36px;height:36px;border-radius:50%;margin:0 auto 6px;display:flex;align-items:center;justify-content:center;background:' + circleBg + ';color:' + circleFg + ';' + ring + '">'
                    + '  <i class="fas ' + st.icon + '"></i>'
                    + '</div>'
                    + '<div class="font-weight-bold" style="font-size:11px;color:' + (done ? '#0f172a' : '#94a3b8') + ';">' + st.title + '</div>'
                    + '<div style="font-size:10px;color:#64748b;">' + st.sub + '</div>'
                    + '</div>';
            });
            stepperHtml += '</div>';

            // 3. Full timestamped timeline (Webhook events + GHN API log + Waybill Created)
            var statusDesc = {
                'ready_to_pick': 'Parcel registered at Dong Khoi Store Warehouse, awaiting GHN pickup.',
                'picking':       'GHN pickup driver is arriving at Dong Khoi Central Warehouse.',
                'picked':        'GHN driver has collected the parcel and is heading to sorting hub.',
                'storing':       'Parcel arrived and stored at GHN Can Tho sorting hub.',
                'transporting':  'Parcel is in transit between GHN Can Tho logistics hubs.',
                'sorting':       'Parcel is being sorted for destination district delivery.',
                'delivering':    'GHN shipper is out for delivery to recipient address.',
                'delivered':     'Parcel successfully delivered and signed by recipient.',
                'delivery_fail': 'Delivery attempt unsuccessful — awaiting redelivery.',
                'returned':      'Delivery unsuccessful — parcel returning to sender.',
                'cancel':        'GHN waybill cancelled.'
            };

            var logsHtml = '';
            whList.forEach(function (ev) {
                var evSt = String(ev.status || '').toLowerCase();
                var evLabel = evSt.replace(/_/g, ' ').toUpperCase();
                var desc = statusDesc[evSt] || ('Status updated to ' + evLabel);
                var loc = ev.warehouse || hubName;
                logsHtml += '<li class="list-group-item py-2 px-3">'
                    + '<div class="d-flex justify-content-between align-items-center">'
                    + '  <span><span class="badge ' + statusBadgeClass(evSt) + ' mr-2">' + escHtml(evLabel) + '</span><strong>' + escHtml(loc) + '</strong></span>'
                    + '  <small class="text-muted"><i class="far fa-clock mr-1"></i>' + escHtml(ev.time) + '</small>'
                    + '</div>'
                    + '<div class="small text-muted mt-1">' + escHtml(desc) + (ev.reason ? ' — ' + escHtml(ev.reason) : '') + '</div>'
                    + '</li>';
            });

            if (d && Array.isArray(d.log) && d.log.length > 0) {
                d.log.slice().reverse().forEach(function (item) {
                    var st = String(item.status || '').toLowerCase();
                    var dt = item.updated_date ? String(item.updated_date).replace('T', ' ').substring(0, 19) : '';
                    logsHtml += '<li class="list-group-item py-2 px-3 bg-light">'
                        + '<div class="d-flex justify-content-between align-items-center">'
                        + '  <span><span class="badge ' + statusBadgeClass(st) + ' mr-2">' + escHtml(st.replace(/_/g, ' ').toUpperCase()) + '</span>GHN Staging API</span>'
                        + '  <small class="text-muted"><i class="far fa-clock mr-1"></i>' + escHtml(dt) + '</small>'
                        + '</div>'
                        + '<div class="small text-muted mt-1">' + escHtml(statusDesc[st] || 'GHN parcel event recorded.') + '</div>'
                        + '</li>';
                });
            }

            if (d && d.created_date) {
                var cdt = String(d.created_date).replace('T', ' ').substring(0, 19);
                logsHtml += '<li class="list-group-item py-2 px-3">'
                    + '<div class="d-flex justify-content-between align-items-center">'
                    + '  <span><span class="badge badge-secondary mr-2">WAYBILL CREATED</span>Dong Khoi Central Warehouse (Ninh Kieu)</span>'
                    + '  <small class="text-muted"><i class="far fa-clock mr-1"></i>' + escHtml(cdt) + '</small>'
                    + '</div>'
                    + '<div class="small text-muted mt-1">Waybill <strong>' + escHtml(code) + '</strong> registered on GHN Staging Gateway.</div>'
                    + '</li>';
            }

            if (!logsHtml) {
                logsHtml = '<li class="list-group-item py-2 px-3 text-muted small">Parcel registered with GHN Staging (<code>' + escHtml(code) + '</code>). Current status: <strong>' + escHtml(statusLabel) + '</strong>.</li>';
            }

            body.innerHTML = ''
                + '<div class="p-3 rounded mb-3 d-flex align-items-center justify-content-between flex-wrap" style="background:' + etaBg + ';border:1px solid ' + etaBorder + ';color:' + etaColor + ';gap:8px;">'
                + '  <div class="font-weight-bold small"><i class="fas fa-clock mr-2"></i>' + escHtml(etaText) + '</div>'
                + '  <span class="badge ' + statusBadgeClass(rawSt) + ' px-3 py-1">' + escHtml(statusLabel) + '</span>'
                + '</div>'
                + '<div class="card border-0 shadow-sm mb-3">'
                + '  <div class="card-body pb-2">'
                +      stepperHtml
                + '    <hr class="my-2">'
                + '    <div class="row small pt-1">'
                + '      <div class="col-md-6 mb-2"><i class="fas fa-user text-secondary mr-1"></i> <strong>Recipient:</strong> ' + escHtml(toName) + ' (' + escHtml(toPhone) + ')</div>'
                + '      <div class="col-md-6 mb-2"><i class="fas fa-warehouse text-secondary mr-1"></i> <strong>Current Location:</strong> ' + escHtml(hubName) + '</div>'
                + '      <div class="col-md-12 mb-2"><i class="fas fa-map-marker-alt text-danger mr-1"></i> <strong>Destination:</strong> ' + escHtml(toAddr) + '</div>'
                + '      <div class="col-md-4 mb-1"><i class="fas fa-weight-hanging text-secondary mr-1"></i> <strong>Weight:</strong> ' + escHtml(weight) + '</div>'
                + '      <div class="col-md-4 mb-1"><i class="fas fa-money-bill-wave text-success mr-1"></i> <strong>COD:</strong> ' + fmtVnd(codAmt) + ' <span class="badge badge-light border ml-1">' + escHtml(payStatus) + '</span></div>'
                + '      <div class="col-md-4 mb-1"><i class="fas fa-calendar-check text-info mr-1"></i> <strong>Est. Date:</strong> ' + escHtml(leadtimeIso || '—') + '</div>'
                + '    </div>'
                + '  </div>'
                + '</div>'
                + '<h6 class="font-weight-bold text-dark mb-2"><i class="fas fa-route text-primary mr-1"></i> Detailed Shipment Timeline</h6>'
                + '<ul class="list-group list-group-flush shadow-sm rounded">' + logsHtml + '</ul>';
        })
        .catch(function (err) {
            body.innerHTML = '<div class="alert alert-warning mb-0"><i class="fas fa-exclamation-triangle mr-1"></i> Could not reach GHN Staging API (' + escHtml(err.message) + ').<br>Local synced status: <strong>' + escHtml(effectiveGhn.toUpperCase()) + '</strong> &bull; Hub: <strong>' + escHtml(wh || 'GHN Can Tho Hub') + '</strong></div>';
        });
    });
})();
</script>

<?php
include INCLUDES_PATH . '/footer.php';
?>
