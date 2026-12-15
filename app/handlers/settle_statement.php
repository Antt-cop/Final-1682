<?php
/**
 * settle_statement.php
 * SCM Billing Statement & Trade Credit Settlement Handler (via VNPAY Gateway)
 * Redirects User 1 to VNPAY Sandbox; upon verified HMAC-SHA512 return (00),
 * vnpay_return.php settles the SOA / debt and restores 100% of the B2B credit limit.
 */

if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/public/login.php");
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/services/VNPayPaymentService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "/public/my-account.php");
    exit;
}

$conn   = getDbConnection();
$userId = (int)$_SESSION['user_id'];
$action = trim($_POST['action'] ?? 'settle_soa');
$vnpay  = new VNPayPaymentService();

// Mode 1: Direct "Pay Used Credit via VNPAY" from Credit Meter
if ($action === 'pay_current_debt') {
    $uStmt = $conn->prepare("SELECT current_debt FROM users WHERE id = ? LIMIT 1");
    $uStmt->bind_param("i", $userId);
    $uStmt->execute();
    $uRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    $currentDebt = (float)($uRow['current_debt'] ?? 0);
    if ($currentDebt <= 0) {
        $_SESSION['flash_account_success'] = "Your B2B trade credit balance is already 0 ₫.";
        header("Location: " . BASE_URL . "/public/my-account.php");
        exit;
    }

    // If user has a single unsettled SOA matching full debt, pay that SOA directly
    $sStmt = $conn->prepare("SELECT id, statement_code, total_amount, paid_amount FROM billing_statements WHERE user_id = ? AND status != 'settled' ORDER BY id DESC");
    $sStmt->bind_param("i", $userId);
    $sStmt->execute();
    $openSoas = $sStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $sStmt->close();

    if (count($openSoas) === 1) {
        $soa = $openSoas[0];
        $soaBalance = max(0.0, (float)$soa['total_amount'] - (float)$soa['paid_amount']);
        if ($soaBalance > 0 && abs($soaBalance - $currentDebt) < 10) {
            $orderInfo = "Settle B2B SOA " . $soa['statement_code'] . " - Dong Khoi Store";
            $payUrl = $vnpay->createPaymentUrl('SOA_' . (int)$soa['id'], $soaBalance, $orderInfo);
            header("Location: " . $payUrl);
            exit;
        }
    }

    $orderInfo = "Settle B2B Trade Credit Partner " . $userId . " Dong Khoi Store";
    $payUrl = $vnpay->createPaymentUrl('DEBT_' . $userId, $currentDebt, $orderInfo);
    header("Location: " . $payUrl);
    exit;
}

// Mode 2: Settle a specific Statement of Account (SOA) via VNPAY
$statementId = intval($_POST['statement_id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM billing_statements WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->bind_param("ii", $statementId, $userId);
$stmt->execute();
$statement = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$statement) {
    $_SESSION['flash_account_error'] = "Statement of Account not found or unauthorized.";
    header("Location: " . BASE_URL . "/public/my-account.php");
    exit;
}

$unpaidBalance = max(0.0, (float)$statement['total_amount'] - (float)$statement['paid_amount']);
if ($unpaidBalance <= 0 || $statement['status'] === 'settled') {
    $_SESSION['flash_account_success'] = "Statement " . htmlspecialchars($statement['statement_code']) . " is already fully settled.";
    header("Location: " . BASE_URL . "/public/my-account.php");
    exit;
}

$orderInfo = "Settle B2B SOA " . $statement['statement_code'] . " - Dong Khoi Store";
$payUrl = $vnpay->createPaymentUrl('SOA_' . $statementId, $unpaidBalance, $orderInfo);
header("Location: " . $payUrl);
exit;
