<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

$tables = $conn->query("SHOW TABLES")->fetch_all();
echo "Tables in database:\n";
foreach ($tables as $t) {
    $tbl = $t[0];
    $count = $conn->query("SELECT COUNT(*) FROM `$tbl`")->fetch_row()[0];
    echo sprintf(" - %-30s: %d rows\n", $tbl, $count);
}
