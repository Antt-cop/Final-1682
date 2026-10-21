<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== STANDING AGREEMENTS ===\n";
$res = $conn->query("SELECT * FROM standing_agreements");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}

echo "\n=== DELIVERY BATCHES ===\n";
$bres = $conn->query("SELECT * FROM delivery_batches");
while ($b = $bres->fetch_assoc()) {
    print_r($b);
}
