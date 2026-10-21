<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== USERS SCHEMA ===\n";
$res = $conn->query("DESCRIBE users");
while ($r = $res->fetch_assoc()) {
    echo $r['Field'] . ": " . $r['Type'] . "\n";
}

echo "\n=== ALL USERS DETAILS ===\n";
$res = $conn->query("SELECT * FROM users");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}
