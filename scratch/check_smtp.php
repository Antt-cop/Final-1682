<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, smtp_server, smtp_port, smtp_username, smtp_protocol, smtp_from_address, smtp_from_name FROM smtp_settings");
while ($r = $res->fetch_assoc()) {
    print_r($r);
}
