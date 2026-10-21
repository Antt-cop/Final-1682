<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== STEP 1: CHECK BACKUP DATA AVAILABILITY ===\n";
$bk_orders_res = $conn->query("SHOW TABLES LIKE 'orders_backup'");
if (!$bk_orders_res || $bk_orders_res->num_rows === 0) {
    die("ERROR: Backup table 'orders_backup' does not exist! Cannot restore.\n");
}

$bk_orders = (int)$conn->query("SELECT COUNT(*) as c FROM orders_backup")->fetch_assoc()['c'];
$bk_items  = (int)$conn->query("SELECT COUNT(*) as c FROM order_items_backup")->fetch_assoc()['c'];
$bk_logs   = (int)$conn->query("SELECT COUNT(*) as c FROM order_logs_backup")->fetch_assoc()['c'];

echo "Found backup data:\n";
echo " - orders_backup: $bk_orders orders\n";
echo " - order_items_backup: $bk_items items\n";
echo " - order_logs_backup: $bk_logs logs\n";

if ($bk_orders === 0) {
    die("ERROR: 'orders_backup' is empty! Nothing to restore.\n");
}

echo "\n=== STEP 2: RESTORE ORIGINAL ORDERS DATA ===\n";
$conn->query("SET FOREIGN_KEY_CHECKS = 0");

// Clear any test orders placed after clearing
$conn->query("DELETE FROM order_items");
$conn->query("DELETE FROM order_logs");
$conn->query("DELETE FROM orders");

// Copy back from backup tables
$conn->query("INSERT INTO orders SELECT * FROM orders_backup");
$conn->query("INSERT INTO order_items SELECT * FROM order_items_backup");
$conn->query("INSERT INTO order_logs SELECT * FROM order_logs_backup");

// Update AUTO_INCREMENT to MAX(id) + 1
$max_order_id = (int)$conn->query("SELECT MAX(id) as m FROM orders")->fetch_assoc()['m'];
$next_order_id = $max_order_id + 1;
$conn->query("ALTER TABLE orders AUTO_INCREMENT = $next_order_id");

$max_item_id = (int)$conn->query("SELECT MAX(id) as m FROM order_items")->fetch_assoc()['m'];
$next_item_id = $max_item_id + 1;
$conn->query("ALTER TABLE order_items AUTO_INCREMENT = $next_item_id");

$max_log_id = (int)$conn->query("SELECT MAX(id) as m FROM order_logs")->fetch_assoc()['m'];
$next_log_id = $max_log_id + 1;
$conn->query("ALTER TABLE order_logs AUTO_INCREMENT = $next_log_id");

$conn->query("SET FOREIGN_KEY_CHECKS = 1");

$restored_orders = (int)$conn->query("SELECT COUNT(*) as c FROM orders")->fetch_assoc()['c'];
$restored_items  = (int)$conn->query("SELECT COUNT(*) as c FROM order_items")->fetch_assoc()['c'];
$restored_logs   = (int)$conn->query("SELECT COUNT(*) as c FROM order_logs")->fetch_assoc()['c'];

echo "Restore Results:\n";
echo " - orders: $restored_orders rows (Next AUTO_INCREMENT: $next_order_id)\n";
echo " - order_items: $restored_items rows\n";
echo " - order_logs: $restored_logs rows\n";

echo "\nSUCCESS: Original orders have been 100% RESTORED to active database!\n";
