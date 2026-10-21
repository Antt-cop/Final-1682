<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';

function test_user_login($input, $pass) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, username, password, role, status FROM users WHERE email = ? OR username = ? LIMIT 1");
    $stmt->bind_param('ss', $input, $input);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows === 1) {
        $stmt->bind_result($id, $name, $hash, $role, $status);
        $stmt->fetch();
        if (password_verify($pass, $hash)) {
            return "SUCCESS (User: $name, Role: $role)";
        } else {
            return "FAILED: Incorrect password";
        }
    } else {
        return "FAILED: User not found";
    }
}

$pass = '123456';
$tests = [
    'admin',
    'admin@dkstore.com',
    'tuanan',
    'trantuananstr@gmail.com',
    'Admin User',
    'admin@dongkhoistore.com',
    'Test User',
    'testuser@example.com',
    'User88',
    'user88@example.com',
];

foreach ($tests as $t) {
    echo "Login with [$t] / [$pass]: " . test_user_login($t, $pass) . "\n";
}
