<?php
/**
 * AJAX: Buyer confirms they have received their order.
 *
 * POST params:
 *   order_id (int) - internal order ID
 *
 * Returns: JSON { status: 'success' } or { status: 'error', message: '...' }
 */
require_once __DIR__ . '/../../bootstrap.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Auth check
if (empty($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

$order_id = intval($_POST['order_id'] ?? 0);
$user_id  = intval($_SESSION['user_id']);

if (!$order_id) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid order ID']);
    exit;
}

// ── Fetch order (ownership + status check) ─────────────────────────
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
if ($is_admin) {
    $stmt = $conn->prepare(
        "SELECT id, user_id, status, payment_method, payment_status, tracking_code, batch_id, ghn_warehouse, delivered_at, buyer_confirmed_at
         FROM orders WHERE id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $order_id);
} else {
    $stmt = $conn->prepare(
        "SELECT id, user_id, status, payment_method, payment_status, tracking_code, batch_id, ghn_warehouse, delivered_at, buyer_confirmed_at
         FROM orders WHERE id = ? AND user_id = ? LIMIT 1"
    );
    $stmt->bind_param("ii", $order_id, $user_id);
}
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    echo json_encode(['status' => 'error', 'message' => 'Order not found']);
    exit;
}

// Already confirmed & completed by buyer
if ($order['status'] === 'delivered' && !empty($order['buyer_confirmed_at'])) {
    echo json_encode(['status' => 'error', 'message' => 'Order has already been confirmed as received and completed.']);
    exit;
}

// Check channel: GHN Express requires shipper 'delivered' first; internal B2B fleet allows once 'shipped'
$tc = trim($order['tracking_code'] ?? '');
$is_internal_fleet = !empty($order['batch_id']) || ($tc !== '' && preg_match('/^(TRUCK|FLEET|DKF)-/i', $tc));

if ($is_internal_fleet) {
    if (!in_array($order['status'], ['shipped', 'delivered'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'This fleet order has not been dispatched yet.']);
        exit;
    }
} else {
    // GHN Express: buyer can ONLY confirm after shipper has marked Delivered!
    if ($order['status'] !== 'delivered') {
        echo json_encode(['status' => 'error', 'message' => 'Cannot confirm receipt yet — please wait until the GHN shipper delivers your parcel.']);
        exit;
    }
}

// ── Update DB ────────────────────────────────────────────────────────
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn->begin_transaction();

    $old_status     = $order['status'];
    $old_pay_status = $order['payment_status'];
    $new_pay_status = $old_pay_status;

    // Mark as delivered + buyer_confirmed_at = NOW() (Completed)
    if ($order['payment_method'] === 'cod') {
        $new_pay_status = 'paid';
        $upd = $conn->prepare("UPDATE orders SET status = 'delivered', payment_status = 'paid', delivered_at = COALESCE(delivered_at, NOW()), buyer_confirmed_at = NOW() WHERE id = ?");
        $upd->bind_param("i", $order_id);
        $upd->execute();
        $upd->close();
    } else {
        $upd = $conn->prepare("UPDATE orders SET status = 'delivered', delivered_at = COALESCE(delivered_at, NOW()), buyer_confirmed_at = NOW() WHERE id = ?");
        $upd->bind_param("i", $order_id);
        $upd->execute();
        $upd->close();
    }

    // If attached to a B2B delivery batch, update batch status if all orders are delivered
    if (!empty($order['batch_id'])) {
        $b_id = intval($order['batch_id']);
        $rem_res = $conn->query("SELECT COUNT(*) as cnt FROM orders WHERE batch_id = $b_id AND status != 'delivered' AND id != $order_id");
        $rem_cnt = $rem_res ? (int)$rem_res->fetch_assoc()['cnt'] : 0;
        if ($rem_cnt === 0) {
            $conn->query("UPDATE delivery_batches SET status = 'delivered', delivered_at = NOW() WHERE id = $b_id");
        }
    }

    // Log
    $note    = 'Buyer confirmed receipt of order via tracking page.';
    $log     = $conn->prepare(
        "INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note)
         VALUES (?, ?, ?, 'delivered', ?, ?, ?)"
    );
    $log->bind_param("iissss", $order_id, $user_id, $old_status, $old_pay_status, $new_pay_status, $note);
    $log->execute();
    $log->close();

    $conn->commit();

    // Send Order Completed confirmation email when buyer confirms receipt
    require_once ROOT_PATH . '/app/services/NotificationService.php';
    $notif = new \App\Services\NotificationService($conn);
    $notif->sendOrderDeliveredEmail($order_id);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    exit;
}

echo json_encode(['status' => 'success', 'message' => 'Order marked as delivered. Thank you!']);
