<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$admin_pass = 'Admin@123';
$hash = password_hash($admin_pass, PASSWORD_DEFAULT);
$token = 'admin_quick_login_token_123';
$conn->query("UPDATE users SET password = '$hash', login_token = '$token' WHERE role = 'admin' LIMIT 1");

$cust_pass = 'Client@123';
$c_hash = password_hash($cust_pass, PASSWORD_DEFAULT);
$c_token = 'client_quick_login_token_123';
$conn->query("UPDATE users SET password = '$c_hash', login_token = '$c_token' WHERE id = 5");

echo "Admin updated: email admin@dkstore.com, password Admin@123, token: $token\n";
echo "Customer tuanan updated: password Client@123, token: $c_token\n";
