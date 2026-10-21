<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("DESCRIBE orders");
echo "=== ORDERS COLUMNS ===\n";
while ($r = $res->fetch_assoc()) {
    echo sprintf("%-25s | %-15s | %-5s | %-10s\n", $r['Field'], $r['Type'], $r['Null'], $r['Default'] ?? 'NULL');
}
