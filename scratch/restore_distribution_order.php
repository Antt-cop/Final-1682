<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== RESTORING 1 B2B DISTRIBUTION ORDER (ORDER #13) ===\n";

$conn->query("SET FOREIGN_KEY_CHECKS = 0");

// 1. Remove existing Order #13 if present
$conn->query("DELETE FROM order_items WHERE order_id = 13");
$conn->query("DELETE FROM order_logs WHERE order_id = 13");
$conn->query("DELETE FROM orders WHERE id = 13");

// 2. Insert Order #13 as Standing Release attached to Batch #2
$conn->query("
    INSERT INTO orders 
    (id, user_id, total_amount, status, order_type, payment_method, payment_status, payment_mode, deposit_amount, batch_id, is_urgent, shipping_address, to_district_id, to_ward_code, tracking_code, created_at)
    VALUES 
    (13, 5, 1125000.00, 'shipped', 'standing_release', 'b2b_credit', 'paid', 'deferred_to_cycle', 0.00, 2, 0, 'Greenwich Campus Loading Bay, Phu Thanh Ward, Tan Phu District, Ho Chi Minh City', 1456, '21503', NULL, NOW())
");

// 3. Insert items for Order #13
$conn->query("
    INSERT INTO order_items (id, order_id, product_id, quantity, unit_name, unit_ratio, price_per_unit, total_price)
    VALUES (13, 13, 3, 5, 'box', 30, 225000.00, 1125000.00)
");

// 4. Insert log for Order #13
$conn->query("
    INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at)
    VALUES (13, 5, 'processing', 'shipped', 'paid', 'paid', 'Order consolidated into Fleet Batch #REL-2026-W42-M. Dispatched via Truck TRUCK-VN-51A-9821.', NOW())
");

// 5. Update Batch #2 in delivery_batches to 'dispatched' with truck ref
$conn->query("
    UPDATE delivery_batches 
    SET status = 'dispatched', 
        tracking_ref = 'TRUCK-VN-51A-9821', 
        scheduled_date = '2026-10-19',
        dispatched_at = NOW(),
        notes = 'Fleet Truck 51A-9821 dispatched for Greenwich Campus delivery release.'
    WHERE id = 2
");

$conn->query("SET FOREIGN_KEY_CHECKS = 1");

echo "Order #13 has been restored successfully!\n";
echo " - Order Type: standing_release (B2B Fleet Batch)\n";
echo " - Batch Code: REL-2026-W42-M (Truck: TRUCK-VN-51A-9821)\n";
echo " - Scheduled Date: 2026-10-19\n";
echo " - Customer: tuanan (Greenwich Vietnam Canteen)\n";
echo " - Status: shipped (In Transit)\n";
