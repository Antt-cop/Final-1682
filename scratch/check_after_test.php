<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

echo "=== DISPUTES ===\n";
$res = $conn->query("SELECT * FROM order_disputes");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}

echo "=== USER 5 DEBT ===\n";
$u = $conn->query("SELECT id, username, current_debt, credit_limit FROM users WHERE id = 5")->fetch_assoc();
print_r($u);
