<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

echo "=== MESSAGES FOR USER 5 ===\n";
$res = $conn->query("SELECT id, sender_id, receiver_id, subject, body, created_at FROM messages WHERE receiver_id = 5 ORDER BY id DESC LIMIT 3");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}

echo "=== ORDER LOGS FOR ORDER 13 ===\n";
$logs = $conn->query("SELECT * FROM order_logs WHERE order_id = 13 ORDER BY id DESC LIMIT 3");
while ($l = $logs->fetch_assoc()) {
    print_r($l);
}
