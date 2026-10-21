<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, status, delivering_notified_at FROM orders WHERE id=13");
$r = $res->fetch_assoc();
echo "Order #13: status=" . $r['status'] . ", delivering_notified_at=" . $r['delivering_notified_at'] . "\n";

$logs = $conn->query("SELECT * FROM order_logs WHERE order_id=13 ORDER BY id DESC LIMIT 2");
while ($l = $logs->fetch_assoc()) {
    echo "Log: " . $l['note'] . " (" . $l['created_at'] . ")\n";
}
