<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();
$r = $conn->query("SELECT id, username, email, password FROM users WHERE id = 5")->fetch_assoc();
echo "Current hash for ID 5: " . $r['password'] . "\n";
echo "Verify 'Client@123': " . (password_verify('Client@123', $r['password']) ? 'YES' : 'NO') . "\n";
echo "Verify '123456': " . (password_verify('123456', $r['password']) ? 'YES' : 'NO') . "\n";
echo "Verify 'password': " . (password_verify('password', $r['password']) ? 'YES' : 'NO') . "\n";
echo "Verify 'tuanan': " . (password_verify('tuanan', $r['password']) ? 'YES' : 'NO') . "\n";
