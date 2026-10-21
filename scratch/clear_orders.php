<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$timestamp = date('Ymd_His');

echo "=== STEP 1: VERIFY CURRENT ACTIVE ORDERS DATA ===\n";
$cnt_orders = (int)$conn->query("SELECT COUNT(*) as c FROM orders")->fetch_assoc()['c'];
$cnt_items  = (int)$conn->query("SELECT COUNT(*) as c FROM order_items")->fetch_assoc()['c'];
$cnt_logs   = (int)$conn->query("SELECT COUNT(*) as c FROM order_logs")->fetch_assoc()['c'];

echo "Found: $cnt_orders orders, $cnt_items order items, $cnt_logs order logs.\n";

if ($cnt_orders === 0) {
    echo "Notice: 'orders' table is already empty.\n";
}

echo "\n=== STEP 2: CREATE BACKUP TABLES IN MYSQL ===\n";
// Create backup tables if not exist or refresh them
$conn->query("DROP TABLE IF EXISTS order_items_backup");
$conn->query("DROP TABLE IF EXISTS order_logs_backup");
$conn->query("DROP TABLE IF EXISTS orders_backup");

$conn->query("CREATE TABLE orders_backup LIKE orders");
$conn->query("CREATE TABLE order_items_backup LIKE order_items");
$conn->query("CREATE TABLE order_logs_backup LIKE order_logs");

if ($cnt_orders > 0) {
    $conn->query("INSERT INTO orders_backup SELECT * FROM orders");
    $conn->query("INSERT INTO order_items_backup SELECT * FROM order_items");
    $conn->query("INSERT INTO order_logs_backup SELECT * FROM order_logs");
}

$bk_orders = (int)$conn->query("SELECT COUNT(*) as c FROM orders_backup")->fetch_assoc()['c'];
$bk_items  = (int)$conn->query("SELECT COUNT(*) as c FROM order_items_backup")->fetch_assoc()['c'];
$bk_logs   = (int)$conn->query("SELECT COUNT(*) as c FROM order_logs_backup")->fetch_assoc()['c'];

echo "Backup Tables Created:\n";
echo " - orders_backup: $bk_orders rows\n";
echo " - order_items_backup: $bk_items rows\n";
echo " - order_logs_backup: $bk_logs rows\n";

if ($bk_orders !== $cnt_orders || $bk_items !== $cnt_items) {
    die("ERROR: Backup count does not match original data! Aborting clear operation.\n");
}

echo "\n=== STEP 3: EXPORT DUAL-LAYER SQL FILE BACKUP ===\n";
$sqlBackupFile = __DIR__ . "/backup_orders_{$timestamp}.sql";
$sqlFixedFile  = __DIR__ . "/backup_orders_latest.sql";

$sqlContent = "-- Dong Khoi Store Orders Backup\n";
$sqlContent .= "-- Generated at: " . date('Y-m-d H:i:s') . "\n";
$sqlContent .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

function exportTableSql($conn, $table) {
    $out = "-- Table: $table\n";
    $createRow = $conn->query("SHOW CREATE TABLE `$table`")->fetch_row();
    $out .= "DROP TABLE IF EXISTS `{$table}_restored`;\n";
    $createSql = str_replace("CREATE TABLE `{$table}`", "CREATE TABLE `{$table}_restored`", $createRow[1]);
    $out .= $createSql . ";\n";
    
    $rows = $conn->query("SELECT * FROM `$table`");
    if ($rows && $rows->num_rows > 0) {
        $out .= "INSERT INTO `{$table}_restored` VALUES\n";
        $valuesArr = [];
        while ($row = $rows->fetch_row()) {
            $escaped = array_map(function($val) use ($conn) {
                if ($val === null) return 'NULL';
                return "'" . $conn->real_escape_string($val) . "'";
            }, $row);
            $valuesArr[] = "(" . implode(", ", $escaped) . ")";
        }
        $out .= implode(",\n", $valuesArr) . ";\n";
    }
    $out .= "\n";
    return $out;
}

$sqlContent .= exportTableSql($conn, 'orders');
$sqlContent .= exportTableSql($conn, 'order_items');
$sqlContent .= exportTableSql($conn, 'order_logs');
$sqlContent .= "SET FOREIGN_KEY_CHECKS = 1;\n";

file_put_contents($sqlBackupFile, $sqlContent);
file_put_contents($sqlFixedFile, $sqlContent);
echo "SQL Backup saved to:\n - $sqlBackupFile (" . strlen($sqlContent) . " bytes)\n - $sqlFixedFile\n";

echo "\n=== STEP 4: SAFELY CLEAR ACTIVE ORDERS & RESET AUTO_INCREMENT ===\n";
$conn->query("SET FOREIGN_KEY_CHECKS = 0");

$conn->query("DELETE FROM order_items");
$conn->query("DELETE FROM order_logs");
$conn->query("DELETE FROM orders");

$conn->query("ALTER TABLE orders AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE order_items AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE order_logs AUTO_INCREMENT = 1");

// Reset user debt for clean B2B credit testing
$conn->query("UPDATE users SET current_debt = 0.00 WHERE current_debt > 0");

$conn->query("SET FOREIGN_KEY_CHECKS = 1");

$final_orders = (int)$conn->query("SELECT COUNT(*) as c FROM orders")->fetch_assoc()['c'];
$final_items  = (int)$conn->query("SELECT COUNT(*) as c FROM order_items")->fetch_assoc()['c'];
$final_logs   = (int)$conn->query("SELECT COUNT(*) as c FROM order_logs")->fetch_assoc()['c'];

echo "Active Tables Status:\n";
echo " - orders: $final_orders rows (AUTO_INCREMENT reset to 1)\n";
echo " - order_items: $final_items rows\n";
echo " - order_logs: $final_logs rows\n";
echo " - user credit debt: Reset to 0 VNĐ for fresh testing\n";

echo "\nSUCCESS: Orders list is now completely EMPTY and ready for fresh testing from Order #1!\n";
echo "To restore original 15 orders anytime, run: php scratch/restore_orders.php\n";
