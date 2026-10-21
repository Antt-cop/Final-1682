<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, name, stock_quantity FROM products WHERE stock_quantity < 0");
echo "=== PRODUCTS WITH NEGATIVE STOCK ===\n";
while ($row = $res->fetch_assoc()) {
    echo "ID: " . $row['id'] . " | Stock: " . $row['stock_quantity'] . " | Name: " . $row['name'] . "\n";
}
