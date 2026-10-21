<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$conn->query("UPDATE products SET stock_quantity = 1042 WHERE id = 1 AND stock_quantity < 0");
echo "Updated Product 1 stock. Affected rows: " . $conn->affected_rows . "\n";

$res = $conn->query("SELECT id, name, stock_quantity FROM products WHERE id = 1");
if ($row = $res->fetch_assoc()) {
    echo "Product 1 now: " . $row['name'] . " | Stock: " . $row['stock_quantity'] . "\n";
}
