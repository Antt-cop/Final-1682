<?php
/**
 * AJAX: Buyer reports delivery issue or missing items for an order.
 *
 * Supports multipart/form-data with optional/mandatory photo evidence.
 */
require_once __DIR__ . '/../../bootstrap.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (empty($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

$order_id   = intval($_POST['order_id'] ?? 0);
$issue_type = trim($_POST['issue_type'] ?? 'missing_items');
$details    = trim($_POST['details'] ?? '');
$user_id    = intval($_SESSION['user_id']);

if (!$order_id || empty($details)) {
    echo json_encode(['status' => 'error', 'message' => 'Please provide the order ID and detailed description of the missing items or delivery issue.']);
    exit;
}

// Check order
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
if ($is_admin) {
    $stmt = $conn->prepare("SELECT id, user_id, status, batch_id FROM orders WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $order_id);
} else {
    $stmt = $conn->prepare("SELECT id, user_id, status, batch_id FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->bind_param("ii", $order_id, $user_id);
}
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    echo json_encode(['status' => 'error', 'message' => 'Order not found.']);
    exit;
}

// 1. Handle Evidence Image Upload if present
$evidence_path = null;
if (isset($_FILES['evidence_image']) && $_FILES['evidence_image']['error'] === UPLOAD_ERR_OK) {
    $fileTmp  = $_FILES['evidence_image']['tmp_name'];
    $fileName = $_FILES['evidence_image']['name'];
    $fileSize = $_FILES['evidence_image']['size'];

    // Check size <= 8MB
    if ($fileSize > 8 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'message' => 'Evidence photo must not exceed 8MB.']);
        exit;
    }

    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExts)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid image format. Please upload JPG, PNG, or WEBP.']);
        exit;
    }

    $uploadDir = ROOT_PATH . '/assets/uploads/disputes';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $newFileName = 'dispute_ord_' . $order_id . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $dest = $uploadDir . '/' . $newFileName;

    if (move_uploaded_file($fileTmp, $dest)) {
        $evidence_path = 'assets/uploads/disputes/' . $newFileName;
    }
}

// Photo evidence required if damaged goods
if ($issue_type === 'damaged_goods' && empty($evidence_path)) {
    echo json_encode([
        'status' => 'error', 
        'message' => 'For damaged or dented goods, attaching a photo of the condition is required for warehouse verification.'
    ]);
    exit;
}

$type_labels = [
    'missing_items' => 'Missing items / Case shortage',
    'damaged_goods' => 'Damaged or dented packaging',
    'wrong_items'   => 'Wrong items / Packaging specification',
    'other'         => 'Other delivery issue'
];
$issue_label = $type_labels[$issue_type] ?? 'Delivery handover issue';

// 2. Insert record into `order_disputes`
$order_user_id = intval($order['user_id']);
$dispStmt = $conn->prepare("
    INSERT INTO order_disputes (order_id, user_id, issue_type, details, evidence_image, status, created_at)
    VALUES (?, ?, ?, ?, ?, 'pending', NOW())
");
$dispStmt->bind_param("iisss", $order_id, $order_user_id, $issue_type, $details, $evidence_path);
$dispStmt->execute();
$dispute_id = $dispStmt->insert_id;
$dispStmt->close();

// 3. Insert notification message to Admin (receiver_id = 1)
$conn->query("CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    subject VARCHAR(255) DEFAULT NULL,
    body TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sender (sender_id),
    INDEX idx_receiver (receiver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$subject = "[Dispute Ticket #DISP-" . str_pad($dispute_id, 4, '0', STR_PAD_LEFT) . "] Order #" . str_pad($order_id, 5, '0', STR_PAD_LEFT) . " - " . $issue_label;
$message_body = "Customer submitted a delivery dispute ticket:\n\n"
              . "- Ticket ID: #DISP-" . str_pad($dispute_id, 4, '0', STR_PAD_LEFT) . "\n"
              . "- Order ID: #" . $order_id . "\n"
              . "- Issue Type: " . $issue_label . "\n"
              . "- Reported At: " . date('Y-m-d H:i:s') . "\n"
              . "- Photo Evidence: " . ($evidence_path ? "ATTACHED (Review in Delivery Disputes)" : "None") . "\n"
              . "- Details:\n" . $details . "\n\n"
              . "Please navigate to Admin -> Delivery Disputes to review the delivery slip photo and resolve (Redelivery or Credit Deduction).";

$msg_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, 1, ?, ?, NOW())");
$msg_stmt->bind_param("iss", $user_id, $subject, $message_body);
$msg_stmt->execute();
$msg_stmt->close();

// 4. Insert into order_logs
$log_note = "[DELIVERY DISPUTE #DISP-$dispute_id]: $issue_label | " . mb_substr($details, 0, 120);
if ($evidence_path) {
    $log_note .= " | [Evidence Attached]";
}
$log_stmt = $conn->prepare(
    "INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at)
     VALUES (?, ?, ?, ?, 'paid', 'paid', ?, NOW())"
);
$curr_status = $order['status'];
$log_stmt->bind_param("iisss", $order_id, $user_id, $curr_status, $curr_status, $log_note);
$log_stmt->execute();
$log_stmt->close();

echo json_encode([
    'status' => 'success',
    'dispute_id' => $dispute_id,
    'has_evidence' => !empty($evidence_path),
    'message' => 'Dispute Ticket #DISP-' . str_pad($dispute_id, 4, '0', STR_PAD_LEFT) . ' has been submitted! Dong Khoi Store Warehouse Operations will review and resolve it (redelivery or credit deduction) shortly.'
]);
