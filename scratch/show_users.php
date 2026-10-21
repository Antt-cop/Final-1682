<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, username, email, role, status, institution_name FROM users");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}
