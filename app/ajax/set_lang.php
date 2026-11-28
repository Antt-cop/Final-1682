<?php
/**
 * app/ajax/set_lang.php
 * Persists selected UI language ('en' or 'vi') in PHP session and 30-day cookie.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$lang = strtolower(trim($_POST['lang'] ?? $_GET['lang'] ?? ''));
if (!in_array($lang, ['en', 'vi'], true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Unsupported language']);
    exit;
}

$_SESSION['dk_lang'] = $lang;
setcookie('dk_lang', $lang, time() + (86400 * 30), '/');

echo json_encode(['status' => 'success', 'lang' => $lang]);
