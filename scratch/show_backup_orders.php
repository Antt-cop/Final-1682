<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("
    SELECT id, user_id, order_type, batch_id, total_amount, status, payment_status, payment_method, shipping_address 
    FROM orders_backup
");

while ($r = $res->fetch_assoc()) {
    echo "ID: #" . $r['id'] . " | Type: " . $r['order_type'] . " | Batch: " . ($r['batch_id'] ?: 'None') . " | Status: " . $r['status'] . " | Total: " . $r['total_amount'] . " | User: " . $r['user_id'] . "\n";
}
