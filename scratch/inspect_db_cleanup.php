<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== FOREIGN KEYS IN DONGKHOISTORE ===\n";
$fks = $conn->query("
    SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = 'dongkhoistore' AND REFERENCED_TABLE_NAME IS NOT NULL
");
while ($fk = $fks->fetch_assoc()) {
    echo sprintf("%s.%s -> %s.%s (%s)\n", 
        $fk['TABLE_NAME'], $fk['COLUMN_NAME'], $fk['REFERENCED_TABLE_NAME'], $fk['REFERENCED_COLUMN_NAME'], $fk['CONSTRAINT_NAME']
    );
}

echo "\n=== COUNTS OF TABLES ===\n";
$tables = ['orders', 'order_items', 'order_logs', 'order_disputes', 'billing_statements', 'standing_agreements', 'delivery_batches', 'messages', 'wishlists', 'users', 'products'];
foreach ($tables as $t) {
    $c = $conn->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];
    echo "$t: $c rows\n";
}
