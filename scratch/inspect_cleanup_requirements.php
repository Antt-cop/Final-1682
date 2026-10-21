<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== CHECKING CURRENT STATE ===\n";

// 1. Check orders and order items
$orders = $conn->query("SELECT id, user_id, status, total_amount FROM orders")->fetch_all(MYSQLI_ASSOC);
echo "Total orders: " . count($orders) . "\n";

$items = $conn->query("
    SELECT oi.id, oi.order_id, oi.product_id, oi.quantity, oi.unit_name, oi.unit_ratio, p.name, p.stock_quantity, p.conversion_rate, p.storage_type
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
")->fetch_all(MYSQLI_ASSOC);

echo "Total order items: " . count($items) . "\n";

// Calculate total deducted base units per product from orders
$orderDeductions = [];
foreach ($items as $it) {
    $pid = $it['product_id'];
    $units = intval($it['quantity']) * intval($it['unit_ratio'] ?: 1);
    $orderDeductions[$pid] = ($orderDeductions[$pid] ?? 0) + $units;
}

echo "Order deductions per product:\n";
foreach ($orderDeductions as $pid => $deducted) {
    $p = $conn->query("SELECT name, stock_quantity, conversion_rate FROM products WHERE id = $pid")->fetch_assoc();
    echo " - Product #$pid ({$p['name']}): Ordered units = $deducted, Current Stock = {$p['stock_quantity']}\n";
}

// 2. Check users
$users = $conn->query("SELECT id, username, email, role, status, institution_name, current_debt, credit_limit FROM users")->fetch_all(MYSQLI_ASSOC);
echo "\nTotal users: " . count($users) . "\n";
foreach ($users as $u) {
    echo " - User #{$u['id']}: {$u['username']} ({$u['role']}) | Debt: {$u['current_debt']} | {$u['institution_name']}\n";
}

// 3. Check billing statements
$stmts = $conn->query("SELECT id, user_id, statement_code, total_amount, status FROM billing_statements")->fetch_all(MYSQLI_ASSOC);
echo "\nTotal billing statements: " . count($stmts) . "\n";
foreach ($stmts as $s) {
    echo " - Stmt #{$s['id']}: {$s['statement_code']} | User: {$s['user_id']} | Total: {$s['total_amount']} | Status: {$s['status']}\n";
}

// 4. Check delivery batches
$batches = $conn->query("SELECT id, batch_code, status FROM delivery_batches")->fetch_all(MYSQLI_ASSOC);
echo "\nTotal delivery batches: " . count($batches) . "\n";
foreach ($batches as $b) {
    echo " - Batch #{$b['id']}: {$b['batch_code']} | Status: {$b['status']}\n";
}

// 5. Check order details
echo "\nDetailed Orders:\n";
foreach ($orders as $o) {
    echo " - Order #{$o['id']} | User: {$o['user_id']} | Total: {$o['total_amount']} | Status: {$o['status']}\n";
}

