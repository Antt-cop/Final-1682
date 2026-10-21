<?php
require_once __DIR__ . '/../bootstrap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$retained_user_id = $_SESSION['user_id'] ?? null;
$retained_user_name = $_SESSION['user_name'] ?? null;
$retained_user_role = $_SESSION['user_role'] ?? null;
$retained_role = $_SESSION['role'] ?? null;

// keep_login=1 by default (clears cart, flash errors, old validation states, but keeps logged in user)
// keep_login=0 destroys entire session including login
$keep_login = isset($_GET['keep_login']) ? (int)$_GET['keep_login'] : 1;

$_SESSION = [];

if ($keep_login && $retained_user_id) {
    $_SESSION['user_id'] = $retained_user_id;
    $_SESSION['user_name'] = $retained_user_name;
    $_SESSION['user_role'] = $retained_user_role;
    $_SESSION['role'] = $retained_role;
    $_SESSION['flash_success'] = "Session website (giỏ hàng, dữ liệu tạm) đã được làm mới thành công! Lịch sử tin nhắn/chat trong hệ thống vẫn được giữ nguyên vẹn.";
} else {
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    session_start();
    $_SESSION['flash_success'] = "Session website đã được làm mới hoàn toàn! Lịch sử tin nhắn/chat trong cơ sở dữ liệu vẫn được bảo lưu 100%.";
}

$redirect = !empty($_GET['redirect']) ? $_GET['redirect'] : (BASE_URL . '/index.php');
header("Location: " . $redirect);
exit;
