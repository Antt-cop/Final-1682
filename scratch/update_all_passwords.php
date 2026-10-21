<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';

$conn = getDbConnection();
$new_password = '123456';
$new_hash = password_hash($new_password, PASSWORD_DEFAULT);

$stmt = $conn->prepare("UPDATE users SET password = ?");
$stmt->bind_param("s", $new_hash);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

echo "Updated $affected user records to password '$new_password'.\n\n";

// Verify all users
$res = $conn->query("SELECT id, username, email, role, password FROM users");
while ($r = $res->fetch_assoc()) {
    $ok = password_verify($new_password, $r['password']) ? 'SUCCESS' : 'FAILED';
    echo "ID: {$r['id']} | Username: {$r['username']} | Email: {$r['email']} | Role: {$r['role']} => Verify: $ok\n";
}
