<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$conn->query("UPDATE orders SET status = 'shipped' WHERE id = 13");
$conn->query("UPDATE delivery_batches SET status = 'dispatched', tracking_ref = 'TRUCK-VN-51A-9821' WHERE id = 2");
echo "Order #13 is set to 'shipped' (dispatched on TRUCK-VN-51A-9821).\n";
