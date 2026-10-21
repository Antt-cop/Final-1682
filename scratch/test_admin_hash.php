<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();
$r = $conn->query("SELECT id, username, email, password FROM users WHERE id = 1")->fetch_assoc();
echo "Current hash for ID 1: " . $r['password'] . "\n";
echo "Verify 'password': " . (password_verify('password', $r['password']) ? 'YES' : 'NO') . "\n";
echo "Verify 'Admin@123': " . (password_verify('Admin@123', $r['password']) ? 'YES' : 'NO') . "\n";
echo "Verify 'admin': " . (password_verify('admin', $r['password']) ? 'YES' : 'NO') . "\n";
echo "Verify '123456': " . (password_verify('123456', $r['password']) ? 'YES' : 'NO') . "\n";
