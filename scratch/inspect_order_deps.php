<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

// Check tables with order_id
$res = $conn->query("
    SELECT TABLE_NAME, COLUMN_NAME 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME LIKE '%order_id%'
");
echo "=== TABLES WITH order_id ===\n";
while ($r = $res->fetch_assoc()) {
    echo "Table: " . $r['TABLE_NAME'] . " | Column: " . $r['COLUMN_NAME'] . "\n";
}

// Check Foreign Keys referencing orders
$res_fk = $conn->query("
    SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'orders'
");
echo "\n=== FOREIGN KEYS REFERENCING orders ===\n";
while ($r = $res_fk->fetch_assoc()) {
    echo "Table: " . $r['TABLE_NAME'] . " | Column: " . $r['COLUMN_NAME'] . " | FK: " . $r['CONSTRAINT_NAME'] . "\n";
}

// Check row count in orders, order_items, order_logs, etc.
echo "\n=== CURRENT ROW COUNTS ===\n";
$tables_to_check = ['orders', 'order_items', 'order_logs', 'billing_statements', 'delivery_batches'];
foreach ($tables_to_check as $tb) {
    $c = $conn->query("SHOW TABLES LIKE '$tb'")->num_rows;
    if ($c > 0) {
        $count = $conn->query("SELECT COUNT(*) as cnt FROM $tb")->fetch_assoc()['cnt'];
        echo "Table $tb: $count rows\n";
    } else {
        echo "Table $tb: Does not exist\n";
    }
}

echo "\n=== BILLING STATEMENTS SCHEMA ===\n";
$res_bs = $conn->query("DESCRIBE billing_statements");
while ($r = $res_bs->fetch_assoc()) echo $r['Field'] . " (" . $r['Type'] . ")\n";

echo "\n=== DELIVERY BATCHES SCHEMA ===\n";
$res_db = $conn->query("DESCRIBE delivery_batches");
while ($r = $res_db->fetch_assoc()) echo $r['Field'] . " (" . $r['Type'] . ")\n";

