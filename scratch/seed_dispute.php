<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

// Check if any dispute exists
$chk = $conn->query("SELECT id FROM order_disputes WHERE order_id = 13");
if ($chk && $chk->num_rows > 0) {
    echo "Dispute for Order 13 already exists with ID: " . $chk->fetch_assoc()['id'] . "\n";
} else {
    $stmt = $conn->prepare("
        INSERT INTO order_disputes (order_id, user_id, issue_type, details, evidence_image, status, created_at)
        VALUES (?, ?, ?, ?, ?, 'pending', NOW())
    ");
    $order_id = 13;
    $user_id = 5; // tuanan
    $issue_type = 'missing_items';
    $details = "Đợt giao xe tải sáng nay kiểm tra thiếu 02 thùng Nước Ép Trái Cây Đóng Hộp so với phiếu xuất kho. Tài xế Nguyễn Văn Long đã đối chiếu và ký nhận xác nhận vào biên bản bàn giao kèm theo.";
    $evidence = "assets/uploads/disputes/bien_ban_giao_nhan_don13.jpg";
    $stmt->bind_param("iisss", $order_id, $user_id, $issue_type, $details, $evidence);
    $stmt->execute();
    $new_id = $conn->insert_id;
    echo "Successfully created test dispute #DISP-" . str_pad($new_id, 4, '0', STR_PAD_LEFT) . " for Order #13!\n";
}
