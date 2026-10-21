<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SHOW TABLES");
echo "=== ALL TABLES ===\n";
while ($r = $res->fetch_row()) {
    echo $r[0] . "\n";
}
