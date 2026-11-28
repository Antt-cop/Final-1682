<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../../bootstrap.php'; }
// Legacy endpoint: redirect all registration requests to unified public/register.php
header('Location: ' . BASE_URL . '/public/register.php');
exit;
