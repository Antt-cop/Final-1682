<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, name, stock_quantity, conversion_rate, pack_size, min_order_unit, box_unit, pack_unit, storage_type, status, approval_status FROM products LIMIT 10");
echo "=== PRODUCTS STOCK SAMPLE ===\n";
while ($row = $res->fetch_assoc()) {
    echo sprintf("ID: %-3d | Stock: %-5d | Conv: %-3d | Pkg: %-4s/%-4s | Name: %s\n", 
        $row['id'], 
        $row['stock_quantity'], 
        $row['conversion_rate'], 
        $row['box_unit'], 
        $row['pack_unit'], 
        $row['name']
    );
}
