<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

$res = $conn->query("
    SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME
    FROM information_schema.KEY_COLUMN_USAGE 
    WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'users'
");
echo "=== FOREIGN KEYS REFERENCING users ===\n";
while ($r = $res->fetch_assoc()) {
    echo "Table: " . $r['TABLE_NAME'] . " | Column: " . $r['COLUMN_NAME'] . " | FK: " . $r['CONSTRAINT_NAME'] . "\n";
}

$res_col = $conn->query("
    SELECT TABLE_NAME, COLUMN_NAME 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND (COLUMN_NAME = 'user_id' OR COLUMN_NAME = 'customer_id')
");
echo "\n=== TABLES WITH user_id or customer_id ===\n";
while ($r = $res_col->fetch_assoc()) {
    echo "Table: " . $r['TABLE_NAME'] . " | Column: " . $r['COLUMN_NAME'] . "\n";
}
