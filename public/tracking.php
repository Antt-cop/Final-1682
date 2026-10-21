<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
session_start();
// Mock user session if not set, for demonstration purposes
if (!isset($_SESSION['user_id'])) {
    // Ideally redirect to login, but we'll mock an institutional buyer
    $_SESSION['user_id'] = 1; 
    $_SESSION['role'] = 'buyer_canteen';
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

// Fetch orders for this user
$orders = [];
$current_uid = intval($_SESSION['user_id'] ?? 5);

// If current session user has orders, show them; otherwise show all active orders so admin/testing can preview tracking
$has_orders_check = (int)$conn->query("SELECT COUNT(*) as c FROM orders WHERE user_id = $current_uid")->fetch_assoc()['c'];
$filter_sql = ($has_orders_check > 0) ? "WHERE o.user_id = ?" : "WHERE 1=1";

$stmt = $conn->prepare("
    SELECT o.id, o.status, o.total_amount, o.payment_status, o.payment_method, o.tracking_code, o.created_at,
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
");
if ($stmt) {
    if ($has_orders_check > 0) {
        $stmt->bind_param("i", $current_uid);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) {
        $orders[] = $row;
    }
    $stmt->close();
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

// Pre-fetch GHN details for all orders that have a tracking code
$ghn_details = [];
foreach ($orders as $order) {
    if (!empty($order['tracking_code'])) {
        $ghn_details[$order['id']] = fetch_ghn_detail($order['tracking_code'], $conn);
    }
}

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
                        <h3 class="m-0 font-weight-bold">Theo Dõi Đơn Hàng &amp; Đợt Giao Wholesale</h3>
                        <a href="messages.php?tab=tickets" class="btn btn-sm btn-outline-warning text-dark font-weight-bold shadow-sm">
                            <i class="fas fa-ticket-alt mr-1 text-warning"></i> Phiếu Khiếu Nại &amp; Báo Thiếu Hàng (Tickets)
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
                                        <div class="col-md-4">
                                            <strong>Total Amount:</strong> <?= format_vnd($order['total_amount']) ?>
                                        </div>
                                        <div class="col-md-4">
                                            <strong>Payment Status:</strong> <span class="badge badge-<?= $order['payment_status'] == 'paid' ? 'success' : 'warning' ?>"><?= ucfirst($order['payment_status']) ?></span>
                                        </div>
                                        <div class="col-md-4">
                                            <strong>Current Status:</strong> 
                                            <span class="badge badge-<?= $order['status'] == 'delivered' ? 'success' : ($order['status'] == 'cancelled' ? 'danger' : 'info') ?>">
                                                <?= $status_text ?>
                                            </span>
                                        </div>
                                    </div>
                                    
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

                                    <?php if (!empty($order['dispute_id'])): ?>
                                        <div class="mt-3 p-3 rounded border shadow-sm" style="background: <?= $order['dispute_status'] === 'pending' ? '#fffbeb' : ($order['dispute_status'] === 'resolved_credit' ? '#f0fdf4' : ($order['dispute_status'] === 'resolved_redeliver' ? '#f0f9ff' : '#f8f9fa')) ?>;">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
                                                <div class="font-weight-bold">
                                                    <i class="fas fa-ticket-alt mr-1 text-primary"></i> 
                                                    Phiếu khiếu nại #DISP-<?= str_pad($order['dispute_id'], 4, '0', STR_PAD_LEFT) ?>:
                                                    <?php if ($order['dispute_status'] === 'pending'): ?>
                                                        <span class="badge badge-warning text-dark ml-1"><i class="fas fa-clock mr-1"></i> Đang chờ kho xử lý</span>
                                                    <?php elseif ($order['dispute_status'] === 'resolved_redeliver'): ?>
                                                        <span class="badge badge-info ml-1"><i class="fas fa-truck mr-1"></i> Đã duyệt giao bù</span>
                                                    <?php elseif ($order['dispute_status'] === 'resolved_credit'): ?>
                                                        <span class="badge badge-success ml-1"><i class="fas fa-check-circle mr-1"></i> Đã khấu trừ công nợ</span>
                                                    <?php elseif ($order['dispute_status'] === 'rejected'): ?>
                                                        <span class="badge badge-secondary ml-1"><i class="fas fa-times mr-1"></i> Đã đóng / Từ chối</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="d-flex align-items-center" style="gap: 8px;">
                                                    <?php if (!empty($order['dispute_evidence_image'])): ?>
                                                        <a href="<?= BASE_URL ?>/<?= htmlspecialchars($order['dispute_evidence_image']) ?>" target="_blank" class="small text-primary font-weight-bold mr-2">
                                                            <i class="fas fa-image mr-1"></i> Xem ảnh chứng từ
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="messages.php?tab=tickets" class="btn btn-xs btn-outline-primary font-weight-bold">
                                                        <i class="fas fa-ticket-alt mr-1"></i> Chi Tiết Ticket
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="small mt-2" style="color: #334155; line-height: 1.5;">
                                                <?php if ($order['dispute_status'] === 'pending'): ?>
                                                    <i class="fas fa-spinner fa-spin mr-1 text-warning"></i> Quản lý kho Dong Khoi Store đang tiếp nhận kiểm tra đối soát biên bản xe tải và camera xuất kho. Chúng tôi sẽ xử lý giao bù hoặc trừ công nợ trong thời gian sớm nhất.
                                                <?php elseif ($order['dispute_status'] === 'resolved_redeliver'): ?>
                                                    <span class="text-info font-weight-bold"><i class="fas fa-truck mr-1"></i> Đã xếp lịch xe tải giao bù vào ngày <?= date('d/m/Y', strtotime($order['dispute_redelivery_date'])) ?>.</span> <?= htmlspecialchars($order['dispute_resolution_note']) ?>
                                                <?php elseif ($order['dispute_status'] === 'resolved_credit'): ?>
                                                    <span class="text-success font-weight-bold"><i class="fas fa-check-circle mr-1"></i> Đã giảm trừ <?= format_vnd($order['dispute_deduction_amount']) ?> trực tiếp vào Bảng kê công nợ kỳ này.</span> <?= htmlspecialchars($order['dispute_resolution_note']) ?>
                                                <?php elseif ($order['dispute_status'] === 'rejected'): ?>
                                                    <span class="text-danger font-weight-bold"><i class="fas fa-times-circle mr-1"></i> Không được duyệt:</span> <?= htmlspecialchars($order['dispute_resolution_note'] ?: 'Hàng hóa đã bàn giao đủ theo camera kho.') ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                </div>
                                <div class="card-footer bg-light d-flex align-items-center justify-content-between flex-wrap" style="gap: 8px;">
                                    <!-- LEFT: GHN Shipping Info -->
                                    <div class="d-flex align-items-center flex-wrap" style="gap: 10px;">
                                        <?php if ($gd && !empty($gd['status'])): ?>
                                            <span class="badge badge-<?= ghn_badge_class($gd['status']) ?>" style="font-size:0.82rem; padding:4px 10px; letter-spacing:0.4px;">
                                                <?= strtoupper(str_replace('_', ' ', $gd['status'])) ?>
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
                                                <i class="fas fa-clock mr-1"></i> Waiting for tracking code
                                            </span>
                                        <?php endif; ?>

                                        <?php
                                        // Show "I've Received" button when GHN is delivering OR when B2B batch/order is shipped
                                        $is_b2b_release    = !empty($order['batch_id']);
                                        $show_received_btn = ($order['status'] !== 'delivered' && $order['status'] !== 'cancelled')
                                                          && ($ghn_status_now === 'delivering' || !empty($order['batch_id']) || $order['status'] === 'shipped');
                                        
                                        // Allow reporting discrepancy for any in-transit or delivered order
                                        $can_report_issue  = in_array($order['status'], ['shipped', 'delivered']);
                                        ?>

                                        <?php if ($order['status'] === 'delivered'): ?>
                                            <span class="badge badge-success px-3 py-2 font-weight-bold shadow-sm">
                                                <i class="fas fa-check-circle mr-1"></i> Đã hoàn tất giao nhận
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($show_received_btn): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-success btn-mark-received shadow-sm font-weight-bold"
                                                    data-order-id="<?= $order['id'] ?>"
                                                    data-order-num="<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?>">
                                                <i class="fas fa-check-circle mr-1"></i> <?= $is_b2b_release ? "Đã nhận đủ hàng (Biên bản)" : "I've Received My Order" ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if (!empty($order['dispute_id'])): ?>
                                            <a href="messages.php?tab=tickets"
                                               class="btn btn-sm btn-outline-warning text-dark shadow-sm font-weight-bold"
                                               title="Xem tiến độ giải quyết ticket của kho">
                                                <i class="fas fa-ticket-alt text-warning mr-1"></i> Xem Tiến Độ Ticket #DISP-<?= str_pad($order['dispute_id'], 4, '0', STR_PAD_LEFT) ?>
                                            </a>
                                        <?php elseif ($can_report_issue): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-warning text-dark btn-report-issue shadow-sm font-weight-bold"
                                                    data-order-id="<?= $order['id'] ?>"
                                                    data-order-num="<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?>"
                                                    title="Báo cáo thiếu món, thiếu số lượng hoặc hàng hư hỏng">
                                                <i class="fas fa-exclamation-triangle text-warning mr-1"></i> Báo thiếu hàng / Khiếu nại
                                            </button>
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
                    Báo thiếu món / Khiếu nại đợt giao — Đơn <span id="report-order-num"></span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">
                    Nếu đợt giao nhận có sai lệch so với phiếu xuất kho hoặc có sản phẩm bị thiếu/hư hại, vui lòng gửi phản hồi để quản lý kho hỗ trợ đối soát hoặc giao bù ngay.
                </p>
                <div class="form-group">
                    <label class="font-weight-bold small text-dark">Loại sự cố phát sinh <span class="text-danger">*</span></label>
                    <select id="report-issue-type" class="form-control">
                        <option value="missing_items">Thiếu sản phẩm / Thiếu số lượng thùng/kiện</option>
                        <option value="damaged_goods">Hàng hóa bị móp méo / Hư hỏng trong vận chuyển</option>
                        <option value="wrong_items">Giao sai mặt hàng / Sai quy cách so với đơn</option>
                        <option value="other">Vấn đề khác</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="font-weight-bold small text-dark">Mô tả chi tiết sản phẩm & số lượng bị thiếu <span class="text-danger">*</span></label>
                    <textarea id="report-details" class="form-control" rows="3" 
                              placeholder="Ví dụ: Đơn đặt 5 thùng mì Hảo Hảo tôm chua cay, nhưng khi mở kiện xe tải kiểm tra chỉ có 4 thùng, thiếu 1 thùng..." required></textarea>
                </div>
                <div class="form-group">
                    <label class="font-weight-bold small text-dark"><i class="fas fa-camera mr-1 text-primary"></i> Đính kèm ảnh chụp biên bản bàn giao hoặc hàng lỗi</label>
                    <input type="file" id="report-evidence-file" class="form-control-file" accept="image/png, image/jpeg, image/webp" onchange="previewDisputeImage(this)">
                    <small class="text-muted d-block mt-1">Khuyến khích chụp Phiếu xuất kho có chữ ký xác nhận của tài xế xe tải để kho đối soát ngay.</small>
                    <div id="report-img-preview-wrap" class="mt-2" style="display:none;">
                        <img id="report-img-preview" src="" class="img-thumbnail" style="max-height: 110px;">
                    </div>
                </div>
                <div id="report-error" class="alert alert-danger mt-2" style="display:none;"></div>
                <div id="report-success" class="alert alert-success mt-2" style="display:none;"></div>
            </div>
            <div class="modal-footer" style="border:none; background:#f8f9fa;">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                <button type="button" class="btn btn-warning font-weight-bold text-dark" id="confirm-report-btn">
                    <span id="report-btn-text"><i class="fas fa-paper-plane mr-1"></i> Gửi biên bản phản hồi</span>
                    <span id="report-btn-loading" style="display:none;">
                        <span class="spinner-border spinner-border-sm mr-1"></span> Đang gửi...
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
            err.textContent = 'Vui lòng nhập mô tả chi tiết sản phẩm thiếu hoặc sự cố.';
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
                succ.textContent = json.message || 'Phản hồi đã được gửi thành công.';
                succ.style.display = 'block';
                setTimeout(function () {
                    $('#reportIssueModal').modal('hide');
                    location.reload();
                }, 1800);
            } else {
                var err = document.getElementById('report-error');
                err.textContent = json.message || 'Có lỗi xảy ra, vui lòng thử lại.';
                err.style.display = 'block';
                document.getElementById('report-btn-text').style.display    = 'inline';
                document.getElementById('report-btn-loading').style.display = 'none';
                document.getElementById('confirm-report-btn').disabled      = false;
            }
        })
        .catch(function (e) {
            var err = document.getElementById('report-error');
            err.textContent = 'Lỗi kết nối mạng: ' + e.message;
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
