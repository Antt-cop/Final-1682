<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$res = $conn->query("SELECT id, user_id, total_amount, status, order_type FROM orders ORDER BY id DESC LIMIT 5");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}
