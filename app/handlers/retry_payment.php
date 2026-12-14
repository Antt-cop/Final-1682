<?php
/**
 * retry_payment.php
 * Re-initiates VNPAY or MoMo online payment for an unpaid Pending order from tracking.php
 */
if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../../bootstrap.php';
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/public/login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

$userId  = (int)$_SESSION['user_id'];
$orderId = intval($_GET['order_id'] ?? $_POST['order_id'] ?? 0);

if ($orderId <= 0) {
    header('Location: ' . BASE_URL . '/public/tracking.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->bind_param('ii', $orderId, $userId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order || $order['status'] !== 'pending' || $order['payment_status'] === 'paid') {
    header('Location: ' . BASE_URL . '/public/tracking.php');
    exit;
}

$method = strtolower(trim($order['payment_method'] ?? ''));
$isPartialDeposit = (($order['payment_mode'] ?? '') === 'partial_deposit' && (float)($order['deposit_amount'] ?? 0) > 0);
$chargeAmount = $isPartialDeposit ? (float)$order['deposit_amount'] : (float)$order['total_amount'];
$orderInfo = ($isPartialDeposit ? "Deposit for order #" : "Payment for order #") . $orderId . " - Dong Khoi Store";

if ($method === 'vnpay') {
    require_once ROOT_PATH . '/app/services/VNPayPaymentService.php';
    $vnpayService = new VNPayPaymentService();
    $vnpayUrl = $vnpayService->createPaymentUrl($orderId, $chargeAmount, $orderInfo);
    header('Location: ' . $vnpayUrl);
    exit;
}

if ($method === 'momo') {
    require_once ROOT_PATH . '/app/services/MoMoPaymentService.php';
    $momoService = new MoMoPaymentService();
    $_SESSION['pending_momo_order_id'] = $orderId;
    $momoRes = $momoService->createPaymentRequest($orderId, $chargeAmount, $orderInfo);
    if (!empty($momoRes['payUrl'])) {
        header('Location: ' . $momoRes['payUrl']);
        exit;
    }
}

header('Location: ' . BASE_URL . '/public/tracking.php');
exit;
