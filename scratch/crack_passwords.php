<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$wordlist = [
    '123456', '12345678', '123456789', 'admin', 'admin123', 'admin@123', 'Admin@123',
    'password', 'password123', 'Password@123', 'Client@123', 'tuanan', 'tuanan123',
    'test', 'test1234', 'testuser', 'testuser123', 'User88', 'user88', 'user88@123',
    'dongkhoi', 'dongkhoistore', 'freshshop', 'secret', 'root', '111111', '123123',
    'qwerty', 'letmein', 'welcome', 'Admin123!', 'User123!', 'Password123!'
];

$res = $conn->query("SELECT id, username, email, password FROM users");
while ($r = $res->fetch_assoc()) {
    $found = false;
    foreach ($wordlist as $w) {
        if (password_verify($w, $r['password'])) {
            echo "MATCH: ID {$r['id']} ({$r['username']} - {$r['email']}) => Password is: '$w'\n";
            $found = true;
            break;
        }
    }
    if (!$found) {
        echo "NO MATCH: ID {$r['id']} ({$r['username']} - {$r['email']})\n";
    }
}
