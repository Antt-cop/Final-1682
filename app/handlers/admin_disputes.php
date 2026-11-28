<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../../bootstrap.php'; }
require_once ROOT_PATH . '/app/config/db_connect.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'shipper'])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$conn = getDbConnection();
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$admin_id = intval($_SESSION['user_id']);

if ($action === 'get_dispute') {
    $id = intval($_GET['id'] ?? 0);
    $stmt = $conn->prepare("
        SELECT d.*, 
               o.total_amount, o.status as order_status, o.payment_method, o.batch_id, o.shipping_address,
               u.username as customer_username, u.email as customer_email, u.institution_name, u.contact_phone,
               u.current_debt, u.credit_limit
        FROM order_disputes d
        JOIN orders o ON o.id = d.order_id
        JOIN users u ON u.id = d.user_id
        WHERE d.id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $dispute = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$dispute) {
        echo json_encode(['status' => 'error', 'message' => 'Dispute not found']);
        exit;
    }

    // Get order items
    $order_id = intval($dispute['order_id']);
    $items = [];
    $it_res = $conn->query("
        SELECT oi.*, p.name as product_name 
        FROM order_items oi
        JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = $order_id
    ");
    while ($row = $it_res->fetch_assoc()) {
        $items[] = $row;
    }
    $dispute['order_items'] = $items;

    echo json_encode(['status' => 'success', 'data' => $dispute]);
    exit;
}

if ($action === 'resolve_dispute') {
    $dispute_id      = intval($_REQUEST['dispute_id'] ?? 0);
    $action_type     = trim($_REQUEST['action_type'] ?? '');
    $resolution_note = trim($_REQUEST['resolution_note'] ?? '');
    $deduction_amt   = floatval($_REQUEST['deduction_amount'] ?? 0);
    $redeliver_date  = trim($_REQUEST['redelivery_date'] ?? '');

    if ($dispute_id <= 0 || !in_array($action_type, ['redeliver', 'credit_deduction', 'rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid resolution action parameters.']);
        exit;
    }

    // Fetch dispute & order & customer
    $stmt = $conn->prepare("
        SELECT d.*, o.id as ord_id, o.user_id as cust_id, u.username as cust_name, u.current_debt
        FROM order_disputes d
        JOIN orders o ON o.id = d.order_id
        JOIN users u ON u.id = d.user_id
        WHERE d.id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $dispute_id);
    $stmt->execute();
    $disp = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$disp) {
        echo json_encode(['status' => 'error', 'message' => 'Dispute ticket not found.']);
        exit;
    }

    $order_id = intval($disp['ord_id']);
    $cust_id  = intval($disp['cust_id']);
    $new_status = 'pending';
    $log_action_text = '';

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn->begin_transaction();

        if ($action_type === 'redeliver') {
            $new_status = 'resolved_redeliver';
            $r_date = !empty($redeliver_date) ? $redeliver_date : date('Y-m-d', strtotime('+1 day'));
            $upd = $conn->prepare("
                UPDATE order_disputes 
                SET status = 'resolved_redeliver', resolution_action = 'redeliver', 
                    redelivery_date = ?, resolution_note = ?, resolved_by = ?, resolved_at = NOW()
                WHERE id = ?
            ");
            $upd->bind_param("ssii", $r_date, $resolution_note, $admin_id, $dispute_id);
            $upd->execute();
            $upd->close();

            $log_action_text = "Approved REDELIVERY scheduled for " . date('d/m/Y', strtotime($r_date)) . ". Note: " . $resolution_note;

            // Send notification message to customer
            $msg_subj = "[Dispute Resolved #DISP-$dispute_id] Order #$order_id: Redelivery Approved";
            $msg_body = "Dear Valued Partner,\n\nYour delivery dispute regarding missing/damaged items for Order #$order_id has been approved for REDELIVERY:\n\n"
                      . "- Scheduled Redelivery Date: " . date('d/m/Y', strtotime($r_date)) . "\n"
                      . "- Warehouse Manager Note: " . ($resolution_note ?: 'Our warehouse has scheduled a replacement dispatch for your institution.') . "\n\n"
                      . "You can check your order status anytime on the Order Tracking page.";
            $m_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, ?, ?, ?, NOW())");
            $m_stmt->bind_param("iiss", $admin_id, $cust_id, $msg_subj, $msg_body);
            $m_stmt->execute();
            $m_stmt->close();

        } elseif ($action_type === 'credit_deduction') {
            $new_status = 'resolved_credit';
            if ($deduction_amt <= 0) {
                throw new Exception("Please enter a valid deduction amount greater than 0.");
            }

            // Deduct debt on users
            $conn->query("UPDATE users SET current_debt = GREATEST(0, current_debt - $deduction_amt) WHERE id = $cust_id");

            $upd = $conn->prepare("
                UPDATE order_disputes 
                SET status = 'resolved_credit', resolution_action = 'credit_deduction', 
                    deduction_amount = ?, resolution_note = ?, resolved_by = ?, resolved_at = NOW()
                WHERE id = ?
            ");
            $upd->bind_param("dsii", $deduction_amt, $resolution_note, $admin_id, $dispute_id);
            $upd->execute();
            $upd->close();

            $fmt_money = format_vnd($deduction_amt);
            $log_action_text = "Approved CREDIT DEDUCTION of " . $fmt_money . " for customer. Note: " . $resolution_note;

            // Send notification message to customer
            $msg_subj = "[Dispute Resolved #DISP-$dispute_id] Order #$order_id: Credit Deduction Approved";
            $msg_body = "Dear Valued Partner,\n\nYour dispute for Order #$order_id has been resolved via DIRECT TRADE CREDIT DEDUCTION:\n\n"
                      . "- Deducted Amount: " . $fmt_money . "\n"
                      . "- Applied Cycle: Current Statement of Account (SOA)\n"
                      . "- Accounting Note: " . ($resolution_note ?: 'Trade debt balance has been adjusted accordingly.') . "\n\n"
                      . "Your institutional credit balance has been updated.";
            $m_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, ?, ?, ?, NOW())");
            $m_stmt->bind_param("iiss", $admin_id, $cust_id, $msg_subj, $msg_body);
            $m_stmt->execute();
            $m_stmt->close();

        } elseif ($action_type === 'rejected') {
            $new_status = 'rejected';
            $upd = $conn->prepare("
                UPDATE order_disputes 
                SET status = 'rejected', resolution_action = 'rejected', 
                    resolution_note = ?, resolved_by = ?, resolved_at = NOW()
                WHERE id = ?
            ");
            $upd->bind_param("sii", $resolution_note, $admin_id, $dispute_id);
            $upd->execute();
            $upd->close();

            $log_action_text = "REJECTED dispute ticket. Reason: " . $resolution_note;

            // Send notification message to customer
            $msg_subj = "[Dispute Update #DISP-$dispute_id] Order #$order_id: Claim Not Approved";
            $msg_body = "Dear Valued Partner,\n\nAfter reviewing warehouse CCTV footage and the signed delivery receipt, your dispute claim for Order #$order_id could not be approved:\n\n"
                      . "- Reason: " . ($resolution_note ?: 'All items were verified and handed over in full per warehouse dispatch records.') . "\n\n"
                      . "If you need further assistance, please reply directly to this message.";
            $m_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, ?, ?, ?, NOW())");
            $m_stmt->bind_param("iiss", $admin_id, $cust_id, $msg_subj, $msg_body);
            $m_stmt->execute();
            $m_stmt->close();
        }

        // Log into order_logs
        $audit_note = "[DISPUTE RESOLUTION #DISP-$dispute_id]: " . $log_action_text;
        $l_stmt = $conn->prepare("
            INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at)
            VALUES (?, ?, 'delivered', 'delivered', 'paid', 'paid', ?, NOW())
        ");
        $l_stmt->bind_param("iis", $order_id, $admin_id, $audit_note);
        $l_stmt->execute();
        $l_stmt->close();

        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => 'Dispute ticket #DISP-' . str_pad($dispute_id, 4, '0', STR_PAD_LEFT) . ' has been resolved successfully!'
        ]);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Processing error: ' . $e->getMessage()]);
        exit;
    }
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
