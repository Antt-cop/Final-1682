<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$res = $conn->query("SELECT id, username, email, role FROM users WHERE role = 'admin' LIMIT 3");
while($r = $res->fetch_assoc()) {
    print_r($r);
}
