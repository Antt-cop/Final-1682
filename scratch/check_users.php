<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$res = $conn->query("SELECT id, username, email, role, status FROM users");
while ($r = $res->fetch_assoc()) {
    $uid = $r['id'];
    $orders_cnt = $conn->query("SELECT COUNT(*) as c FROM orders WHERE user_id=$uid")->fetch_assoc()['c'];
    $agr_cnt = $conn->query("SELECT COUNT(*) as c FROM standing_agreements WHERE user_id=$uid")->fetch_assoc()['c'];
    $stmt_cnt = $conn->query("SELECT COUNT(*) as c FROM billing_statements WHERE user_id=$uid")->fetch_assoc()['c'];
    $wish_cnt = $conn->query("SELECT COUNT(*) as c FROM wishlists WHERE user_id=$uid")->fetch_assoc()['c'];
    echo sprintf("ID: %d | User: %-15s | Role: %-15s | Status: %-8s | Orders: %d | Agreem: %d | Stmts: %d | Wish: %d\n",
        $r['id'], $r['username'], $r['role'], $r['status'], $orders_cnt, $agr_cnt, $stmt_cnt, $wish_cnt
    );
}
