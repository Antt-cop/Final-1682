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
        echo json_encode(['status' => 'error', 'message' => 'Dữ liệu hành động không hợp lệ.']);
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
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy phiếu khiếu nại.']);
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

            $log_action_text = "Đã duyệt phương án GIAO BÙ HÀNG vào ngày " . date('d/m/Y', strtotime($r_date)) . ". Ghi chú: " . $resolution_note;

            // Send notification message to customer
            $msg_subj = "✅ [Giải quyết khiếu nại #DISP-$dispute_id] Đơn #$order_id: Duyệt giao bù hàng";
            $msg_body = "Kính gửi quý khách,\n\nKhiếu nại của quý khách về việc giao thiếu/hỏng hàng cho Đơn #$order_id đã được Quản trị viên duyệt phương án GIAO BÙ:\n\n"
                      . "- Ngày giao bù dự kiến: " . date('d/m/Y', strtotime($r_date)) . "\n"
                      . "- Lời nhắn từ quản lý kho: " . ($resolution_note ?: 'Kho đã lập phiếu xuất xe giao bù cho quý khách.') . "\n\n"
                      . "Quý khách có thể kiểm tra tình trạng đơn tại trang Theo dõi đơn hàng.";
            $m_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, ?, ?, ?, NOW())");
            $m_stmt->bind_param("iiss", $admin_id, $cust_id, $msg_subj, $msg_body);
            $m_stmt->execute();
            $m_stmt->close();

        } elseif ($action_type === 'credit_deduction') {
            $new_status = 'resolved_credit';
            if ($deduction_amt <= 0) {
                throw new Exception("Vui lòng nhập số tiền khấu trừ hợp lệ (lớn hơn 0).");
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

            $log_action_text = "Đã duyệt KHẤU TRỪ CÔNG NỢ " . number_format($deduction_amt, 0, ',', '.') . " ₫ cho khách hàng. Ghi chú: " . $resolution_note;

            // Send notification message to customer
            $fmt_money = number_format($deduction_amt, 0, ',', '.') . ' ₫';
            $msg_subj = "✅ [Giải quyết khiếu nại #DISP-$dispute_id] Đơn #$order_id: Duyệt giảm trừ công nợ";
            $msg_body = "Kính gửi quý khách,\n\nKhiếu nại cho Đơn #$order_id đã được duyệt phương án KHẤU TRỪ TRỰC TIẾP VÀO CÔNG NỢ:\n\n"
                      . "- Số tiền được giảm trừ: " . $fmt_money . "\n"
                      . "- Kỳ áp dụng: Bảng kê đối soát công nợ hiện hành\n"
                      . "- Ghi chú từ kế toán kho: " . ($resolution_note ?: 'Đã hoàn tất giảm trừ nợ cho căng tin.') . "\n\n"
                      . "Số dư nợ tín dụng của quý khách đã được cập nhật tương ứng.";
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

            $log_action_text = "Đã TỪ CHỐI khiếu nại. Lý do: " . $resolution_note;

            // Send notification message to customer
            $msg_subj = "ℹ️ [Kết quả khiếu nại #DISP-$dispute_id] Đơn #$order_id: Không đủ điều kiện phê duyệt";
            $msg_body = "Kính gửi quý khách,\n\nSau khi đối soát camera kho và biên bản giao hàng, khiếu nại của quý khách cho Đơn #$order_id không được phê duyệt:\n\n"
                      . "- Lý do từ chối: " . ($resolution_note ?: 'Hàng hóa đã bàn giao đầy đủ theo camera đối soát tại kho.') . "\n\n"
                      . "Nếu cần hỗ trợ thêm, quý khách vui lòng phản hồi trực tiếp qua tin nhắn này.";
            $m_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, ?, ?, ?, NOW())");
            $m_stmt->bind_param("iiss", $admin_id, $cust_id, $msg_subj, $msg_body);
            $m_stmt->execute();
            $m_stmt->close();
        }

        // Log into order_logs
        $audit_note = "[XỬ LÝ KHIẾU NẠI #DISP-$dispute_id]: " . $log_action_text;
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
            'message' => 'Khiếu nại #DISP-' . str_pad($dispute_id, 4, '0', STR_PAD_LEFT) . ' đã được giải quyết thành công!'
        ]);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Lỗi xử lý: ' . $e->getMessage()]);
        exit;
    }
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
