<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, status, payment_status, order_type, batch_id FROM orders WHERE id=13");
$r = $res->fetch_assoc();
echo "Order #13: status=" . $r['status'] . ", payment=" . $r['payment_status'] . "\n";
