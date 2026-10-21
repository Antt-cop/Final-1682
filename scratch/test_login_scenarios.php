<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';

function simulate_login($input, $pass) {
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

$tests = [
    ['admin', 'password'],
    ['admin@dkstore.com', 'password'],
    ['tuanan', 'Client@123'],
    ['trantuananstr@gmail.com', 'Client@123'],
    ['Admin User', '123456'],
    ['admin@dongkhoistore.com', '123456'],
    ['Test User', 'password123'],
    ['testuser@example.com', 'password123'],
    ['User88', 'password123'],
    ['user88@example.com', 'password123'],
];

foreach ($tests as $t) {
    echo "Testing [{$t[0]}] with [{$t[1]}]: " . simulate_login($t[0], $t[1]) . "\n";
}
