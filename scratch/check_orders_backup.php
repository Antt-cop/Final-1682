<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== ORDERS IN ORDERS_BACKUP ===\n";
$res = $conn->query("SELECT id, user_id, total_amount, status FROM orders_backup");
while ($r = $res->fetch_assoc()) {
    echo "Order #{$r['id']} (User: {$r['user_id']}, Total: {$r['total_amount']}, Status: {$r['status']})\n";
}

echo "\n=== ORDER ITEMS IN ORDER_ITEMS_BACKUP ===\n";
$res = $conn->query("SELECT id, order_id, product_id, quantity, unit_name, unit_ratio FROM order_items_backup");
while ($r = $res->fetch_assoc()) {
    echo "Item #{$r['id']} for Order #{$r['order_id']}: Product {$r['product_id']} x {$r['quantity']} ({$r['unit_name']}, ratio {$r['unit_ratio']})\n";
}
