<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$conn->query("DELETE FROM delivery_batches WHERE id IN (2, 3)");
echo "Cleaned old batches #2 and #3. Total batches now: " . $conn->query("SELECT COUNT(*) FROM delivery_batches")->fetch_row()[0] . "\n";
