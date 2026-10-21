<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$res = $conn->query("SELECT id, username, email, role, status, password, login_token FROM users");
echo "Total users: " . ($res ? $res->num_rows : 0) . "\n\n";

$users = [];
while ($row = $res->fetch_assoc()) {
    $pass = $row['password'];
    $is_bcrypt = (strpos($pass, '$2y$') === 0 || strpos($pass, '$2a$') === 0 || strpos($pass, '$2b$') === 0);
    $is_md5 = (strlen($pass) === 32 && ctype_xdigit($pass));
    
    // Test common passwords against hash
    $common_passwords = ['123456', '12345678', 'admin', 'admin123', 'Admin@123', 'Client@123', 'password', 'dongkhoi', 'dongkhoi123', $row['username']];
    $matched_pass = 'UNKNOWN';
    if ($is_bcrypt) {
        foreach ($common_passwords as $p) {
            if (password_verify($p, $pass)) {
                $matched_pass = $p;
                break;
            }
        }
    } elseif ($is_md5) {
        foreach ($common_passwords as $p) {
            if (md5($p) === $pass) {
                $matched_pass = $p . ' (MD5)';
                break;
            }
        }
    } else {
        $matched_pass = $pass . ' (PLAINTEXT)';
    }

    echo "ID: {$row['id']} | Username: {$row['username']} | Email: {$row['email']} | Role: {$row['role']} | Status: {$row['status']}\n";
    echo "  Password Type: " . ($is_bcrypt ? "Bcrypt" : ($is_md5 ? "MD5" : "Plaintext/Other")) . "\n";
    echo "  Matched Password: $matched_pass\n";
    echo "  Hash: " . substr($pass, 0, 25) . "...\n";
    echo "  Token: {$row['login_token']}\n\n";
}
