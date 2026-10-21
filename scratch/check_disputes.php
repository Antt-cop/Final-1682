<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$res = $conn->query("SELECT id, user_id, total_amount, status, order_type FROM orders WHERE id = 13");
print_r($res->fetch_assoc());
