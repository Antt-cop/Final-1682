<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

$res = $conn->query("SELECT id, name, stock_quantity FROM products WHERE id NOT BETWEEN 1 AND 59");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}

$res = $conn->query("SELECT id, name, stock_quantity FROM products ORDER BY id DESC LIMIT 5");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}
