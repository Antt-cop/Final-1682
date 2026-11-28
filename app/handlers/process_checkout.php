<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once ROOT_PATH . '/app/config/db_connect.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = 'Please log in to checkout.';
    header("Location: " . BASE_URL . "/public/login.php");
    exit;
}

$conn = getDbConnection();

// Validate request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "/public/checkout.php");
    exit;
}

// Get cart items and calculate total
if (empty($_SESSION['cart'])) {
    $_SESSION['error'] = 'Your cart is empty.';
    header("Location: " . BASE_URL . "/public/cart.php");
    exit;
}

// Get cart items and calculate total using packaging helper
$resolved_cart = resolve_cart_items($_SESSION['cart'], $conn);

// Guard: Disallow checkout if any item in cart exceeds warehouse stock or is invalid
if (!empty($resolved_cart['has_stock_error'])) {
    $err_details = !empty($resolved_cart['stock_error_messages']) 
        ? implode(' ', $resolved_cart['stock_error_messages']) 
        : 'One or more items in your cart exceed available warehouse stock.';
    $_SESSION['error'] = 'Cannot proceed to checkout: ' . $err_details . ' Please adjust your cart quantities.';
    header("Location: " . BASE_URL . "/public/cart.php");
    exit;
}

$cart_items    = $resolved_cart['items'];
$sub_total     = $resolved_cart['sub_total'];
$bulk_discount = $resolved_cart['bulk_discount'];
$grand_total   = $resolved_cart['grand_total'];


require_once ROOT_PATH . '/app/services/CreditManagementService.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';

// Get form data
$address = trim($_POST['address'] ?? '');
$province_name = trim($_POST['province_name'] ?? '');
$district_name = trim($_POST['district_name'] ?? '');
$ward_name = trim($_POST['ward_name'] ?? '');
$to_district_id = intval($_POST['to_district_id'] ?? 0);
$to_ward_code = trim($_POST['to_ward_code'] ?? '');
$shipping_fee = floatval($_POST['shipping_fee'] ?? 0);
$raw_payment_method = $_POST['paymentMethod'] ?? 'cod';
$fulfillment_mode = $_POST['fulfillment_mode'] ?? 'standard';
$posted_batch_id = !empty($_POST['batch_id']) ? intval($_POST['batch_id']) : null;
$user_id = (int)$_SESSION['user_id'];

// Strict validation of address and recipient fields
if (empty($address) || empty($province_name) || empty($district_name) || empty($ward_name)) {
    $_SESSION['error'] = 'Please provide complete delivery address details.';
    header("Location: " . BASE_URL . "/public/checkout.php");
    exit;
}

// B2B Fulfillment Mode routing & strict server-side batch verification
$order_type = 'standard';
$is_urgent = 0;
$payment_mode = 'immediate';
$deposit_amount = 0.00;
$order_status = 'pending';
$batch_id = null; // Default NULL unless batch_consolidation is explicitly selected and valid

$creditService = new CreditManagementService($conn);
$standingService = new StandingAgreementService($conn);

if ($fulfillment_mode === 'batch_consolidation') {
    $validBatch = $standingService->getNextConsolidationBatch($user_id);
    if (!$validBatch || ($posted_batch_id && (int)$validBatch['id'] !== $posted_batch_id)) {
        $_SESSION['error'] = 'The selected consolidation batch has passed its cut-off deadline or is no longer available. Please choose another delivery option.';
        header("Location: " . BASE_URL . "/public/checkout.php");
        exit;
    }
    $batch_id = (int)$validBatch['id'];
    $order_type = 'standing_release';
    $shipping_fee = 0.00; // Free delivery for scheduled fleet releases
} elseif ($fulfillment_mode === 'urgent_ad_hoc') {
    $order_type = 'urgent_ad_hoc';
    $is_urgent = 1;
}

// Add shipping fee to grand total
$grand_total += $shipping_fee;

// Map split-credit deposit payment options
$is_split_deposit_request = false;
if ($raw_payment_method === 'b2b_deposit_momo') {
    $payment_method = 'momo';
    $is_split_deposit_request = true;
} elseif ($raw_payment_method === 'b2b_deposit_vnpay') {
    $payment_method = 'vnpay';
    $is_split_deposit_request = true;
} else {
    $payment_method = $raw_payment_method;
}

// Handle Trade Credit Evaluation
if ($payment_method === 'b2b_credit') {
    $creditEval = $creditService->evaluateOrderCredit($user_id, $grand_total);
    if ($creditEval['status'] === 'APPROVED_ON_CREDIT') {
        $payment_mode = 'deferred_to_cycle';
        $order_status = 'processing'; // Direct to warehouse fulfillment
    } else {
        $_SESSION['error'] = $creditEval['message'] . ' Please select the B2B Split Credit + Security Deposit option (MoMo or VNPAY).';
        header("Location: " . BASE_URL . "/public/checkout.php");
        exit;
    }
} elseif (($is_split_deposit_request || $is_urgent) && in_array($payment_method, ['momo', 'vnpay'], true)) {
    $creditEval = $creditService->evaluateOrderCredit($user_id, $grand_total);
    if ($creditEval['status'] === 'DEPOSIT_REQUIRED' && ($is_split_deposit_request || $creditEval['available_credit'] > 0)) {
        $payment_mode = 'partial_deposit';
        $deposit_amount = $creditEval['required_deposit'];
    }
}

// Validate COD Limit
$max_cod_value = 5000000;
if ($payment_method === 'cod' && $grand_total > $max_cod_value) {
    $_SESSION['error'] = 'Order exceeds the COD payment limit (max ' . format_vnd($max_cod_value) . '). Please choose another payment method.';
    header("Location: " . BASE_URL . "/public/checkout.php");
    exit;
}

// Prepare shipping address
$full_shipping_address = $address . ', ' . $ward_name . ', ' . $district_name . ', ' . $province_name;

$conn->begin_transaction();
try {
    // 0. ATOMIC STOCK PRE-CHECK UNDER ROW LOCK: Guarantee sufficient inventory right now
    $prod_needed_base = [];
    foreach ($cart_items as $item) {
        $p_id = intval($item['id']);
        $qty = intval($item['cart_qty']);
        $unit_ratio = max(1, intval($item['unit_ratio'] ?? 1));
        $prod_needed_base[$p_id] = ($prod_needed_base[$p_id] ?? 0) + ($qty * $unit_ratio);
    }

    foreach ($prod_needed_base as $p_id => $total_base_needed) {
        $stmt_lock = $conn->prepare("SELECT id, name, stock_quantity, storage_type, status, approval_status, unit_type FROM products WHERE id = ? FOR UPDATE");
        $stmt_lock->bind_param("i", $p_id);
        $stmt_lock->execute();
        $res_lock = $stmt_lock->get_result();
        $db_prod = $res_lock->fetch_assoc();
        $stmt_lock->close();

        if (!$db_prod) {
            throw new Exception("Product ID #$p_id does not exist in the system.");
        }
        if ($db_prod['status'] !== 'active' || $db_prod['approval_status'] !== 'approved') {
            throw new Exception("Product '{$db_prod['name']}' is currently discontinued or unavailable.");
        }
        if (!isset($db_prod['storage_type']) || $db_prod['storage_type'] !== 'non_storable') {
            $cur_stock = max(0, intval($db_prod['stock_quantity']));
            if ($cur_stock < $total_base_needed) {
                $u_name = $db_prod['unit_type'] ?? 'units';
                throw new Exception("Insufficient stock for '{$db_prod['name']}' (Requested {$total_base_needed} {$u_name}, only {$cur_stock} {$u_name} remaining in warehouse).");
            }
        }
    }

    // 1. Insert into orders with B2B fulfillment and credit columns
    $stmt = $conn->prepare("INSERT INTO orders 
        (user_id, total_amount, status, order_type, payment_method, payment_status, payment_mode, deposit_amount, batch_id, is_urgent, shipping_address, to_district_id, to_ward_code, created_at) 
        VALUES (?, ?, ?, ?, ?, 'unpaid', ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("idssssdiisis", 
        $user_id, 
        $grand_total, 
        $order_status, 
        $order_type, 
        $payment_method, 
        $payment_mode, 
        $deposit_amount, 
        $batch_id, 
        $is_urgent, 
        $full_shipping_address, 
        $to_district_id, 
        $to_ward_code
    );
    $stmt->execute();
    $order_id = $stmt->insert_id;

    // 2. Insert into order_items & deduct stock in base units with atomic check
    $stmt_item = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, unit_name, unit_ratio, price_per_unit, total_price) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt_stock = $conn->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND (stock_quantity >= ? OR storage_type = 'non_storable')");

    foreach ($cart_items as $item) {
        $p_id = $item['id'];
        $qty = $item['cart_qty'];
        $unit_name = $item['unit_label'] ?? $item['unit_name'];
        $unit_ratio = intval($item['unit_ratio'] ?? 1);
        $price = $item['unit_price'];
        $total_price = $item['final_total'];
        $stock_deduct = $qty * $unit_ratio; // Always deduct exact base units (can/bottle/pack/cup)

        $stmt_item->bind_param("iiisidd", $order_id, $p_id, $qty, $unit_name, $unit_ratio, $price, $total_price);
        $stmt_item->execute();

        $stmt_stock->bind_param("iii", $stock_deduct, $p_id, $stock_deduct);
        $stmt_stock->execute();

        if ($stmt_stock->affected_rows <= 0 && (!isset($item['storage_type']) || $item['storage_type'] !== 'non_storable')) {
            throw new Exception("Could not deduct warehouse stock for '{$item['name']}'. Please try again.");
        }
    }


    // 3. Handle Payment Method Branch
    if ($payment_method === 'b2b_credit') {
        // Record unsettled debt on the buyer's credit profile
        $creditService->recordDebt($user_id, $grand_total);

        // Record audit log
        $logNote = "Order placed via B2B Institutional Trade Credit. Amount of " . format_vnd($grand_total) . " deferred to Statement of Account.";
        $stmt_log = $conn->prepare("INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at) VALUES (?, ?, 'pending', 'processing', 'unpaid', 'unpaid', ?, NOW())");
        if ($stmt_log) {
            $stmt_log->bind_param("iis", $order_id, $user_id, $logNote);
            $stmt_log->execute();
        }

        $conn->commit();
        unset($_SESSION['cart']);

        $_SESSION['success'] = "B2B Order #$order_id placed successfully! Dispatched immediately on institutional trade credit. Amount will be billed on your next Statement of Account.";
        header("Location: " . BASE_URL . "/public/checkout.php");
        exit;
    }

    $onlineChargeAmount = ($payment_mode === 'partial_deposit' && $deposit_amount > 0) ? $deposit_amount : $grand_total;

    if ($payment_method === 'vnpay') {
        require_once ROOT_PATH . '/app/services/VNPayPaymentService.php';
        $vnpayService = new VNPayPaymentService();

        $orderInfo = "Payment for order #" . $order_id . " - Dong Khoi Store";
        $vnpayUrl = $vnpayService->createPaymentUrl($order_id, $onlineChargeAmount, $orderInfo);

        if (!empty($vnpayUrl)) {
            // Log creation
            $stmt_log = $conn->prepare("INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at) VALUES (?, ?, 'pending', 'pending', 'unpaid', 'unpaid', 'Created VNPAY Payment Request', NOW())");
            if ($stmt_log) {
                $stmt_log->bind_param("ii", $order_id, $user_id);
                $stmt_log->execute();
            }

            $conn->commit();

            // Redirect user to VNPAY Sandbox gateway
            header("Location: " . $vnpayUrl);
            exit;
        } else {
            $conn->rollback();
            $_SESSION['error'] = 'Could not generate VNPAY payment URL. Please try again.';
            header("Location: " . BASE_URL . "/public/checkout.php");
            exit;
        }
    }

    if ($payment_method === 'momo') {
        require_once ROOT_PATH . '/app/services/MoMoPaymentService.php';
        $momoService = new MoMoPaymentService();

        $orderInfo = "Payment for order #" . $order_id . " - Dong Khoi Store";
        $momoRes = $momoService->createPaymentRequest($order_id, $onlineChargeAmount, $orderInfo);

        if ($momoRes['success'] && !empty($momoRes['payUrl'])) {
            // Log creation
            $stmt_log = $conn->prepare("INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at) VALUES (?, ?, 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', NOW())");
            if ($stmt_log) {
                $stmt_log->bind_param("ii", $order_id, $user_id);
                $stmt_log->execute();
            }

            $conn->commit();

            // Store pending order in session for verification
            $_SESSION['pending_momo_order_id'] = $order_id;

            // Redirect user to MoMo payment gateway
            header("Location: " . $momoRes['payUrl']);
            exit;
        } else {
            $conn->rollback();
            $_SESSION['error'] = 'MoMo payment initialization error: ' . ($momoRes['message'] ?? 'Could not retrieve payment URL from MoMo.');
            header("Location: " . BASE_URL . "/public/checkout.php");
            exit;
        }
    }

    // Default: COD flow
    // Log creation
    $stmt_log = $conn->prepare("INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at) VALUES (?, ?, 'pending', 'pending', 'unpaid', 'unpaid', 'Order created via COD', NOW())");
    if ($stmt_log) {
        $stmt_log->bind_param("ii", $order_id, $user_id);
        $stmt_log->execute();
    }

    $conn->commit();

    // Clear cart for COD
    unset($_SESSION['cart']);

    // Redirect to success
    $_SESSION['success'] = 'Order placed successfully! Your order is being processed.';
    header("Location: " . BASE_URL . "/public/checkout.php");
    exit;
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['error'] = 'An error occurred while creating the order: ' . $e->getMessage();
    header("Location: " . BASE_URL . "/public/checkout.php");
    exit;
}
?>
