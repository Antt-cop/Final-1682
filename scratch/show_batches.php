<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT * FROM delivery_batches");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}
