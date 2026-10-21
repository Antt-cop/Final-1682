<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../app/config/db_connect.php';
$conn = getDbConnection();

$conn->query("
    UPDATE order_disputes 
    SET status = 'pending', 
        resolution_action = 'none', 
        deduction_amount = 0, 
        redelivery_date = NULL, 
        resolution_note = NULL, 
        resolved_by = NULL, 
        resolved_at = NULL 
    WHERE id = 1
");

echo "Dispute #1 has been reset to pending state for user testing!\n";
