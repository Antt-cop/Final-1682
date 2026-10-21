<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

// Fix users table defaults
$conn->query("ALTER TABLE users MODIFY COLUMN credit_limit DECIMAL(12,2) NOT NULL DEFAULT 0.00");
$conn->query("ALTER TABLE users MODIFY COLUMN current_debt DECIMAL(12,2) NOT NULL DEFAULT 0.00");
$conn->query("ALTER TABLE users MODIFY COLUMN security_deposit DECIMAL(12,2) NOT NULL DEFAULT 0.00");

// Clear credit fields for admin and distributor
$conn->query("UPDATE users SET credit_limit = 0.00, current_debt = 0.00, security_deposit = 0.00 WHERE role IN ('admin', 'distributor')");

echo "Database users credit fields updated successfully!\n";

$res = $conn->query("SELECT id, username, role, credit_limit, current_debt, security_deposit FROM users");
while ($r = $res->fetch_assoc()) {
    echo sprintf("ID: %d | User: %-15s | Role: %-15s | Credit Limit: %s | Debt: %s | Deposit: %s\n",
        $r['id'], $r['username'], $r['role'], $r['credit_limit'], $r['current_debt'], $r['security_deposit']
    );
}
