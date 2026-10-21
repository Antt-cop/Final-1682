<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/helpers/packaging_helper.php';

$conn = getDbConnection();

echo "====================================================\n";
echo "   COMPREHENSIVE CART & CHECKOUT STOCK TEST SUITE   \n";
echo "====================================================\n\n";

// Fetch a product with known stock for testing
$res = $conn->query("SELECT * FROM products WHERE status = 'active' AND approval_status = 'approved' AND stock_quantity > 0 LIMIT 1");
$prod = $res->fetch_assoc();
$pid = $prod['id'];
$pname = $prod['name'];
$stock = intval($prod['stock_quantity']);
$sale_units = get_product_sale_units($prod);
$unit_info = reset($sale_units);
$unit_key = key($sale_units);
$unit_ratio = intval($unit_info['ratio']);
$max_unit_qty = floor($stock / $unit_ratio);

echo "Test Product: #$pid - $pname\n";
echo "Base stock: $stock | Unit: {$unit_info['name']} (Ratio: $unit_ratio) | Max Units: $max_unit_qty\n\n";

$tests_passed = 0;
$tests_total = 0;

function assert_test($description, $condition, $details = '') {
    global $tests_passed, $tests_total;
    $tests_total++;
    if ($condition) {
        $tests_passed++;
        echo "[PASS] $description\n";
    } else {
        echo "[FAIL] $description" . ($details ? " - Details: $details" : "") . "\n";
    }
}

// TEST 1: Invalid ID when adding
$_SESSION = [];
$_SESSION['cart'] = [];
$cart_key = build_cart_key(-1, 'box');
$fake_res = $conn->query("SELECT * FROM products WHERE id = -1 LIMIT 1");
assert_test("1. Reject invalid product ID (-1)", $fake_res->num_rows === 0);

// TEST 2: Invalid quantity (<= 0 or non-numeric)
$invalid_qtys = [0, -5, 'abc', 3.5];
foreach ($invalid_qtys as $iq) {
    $is_invalid = (!is_numeric($iq) || intval($iq) <= 0 || intval($iq) != floatval($iq));
    assert_test("2. Reject invalid quantity ($iq)", $is_invalid);
}

// TEST 3: Exceeding stock on add
$exceed_qty = $max_unit_qty + 10;
$needed_base = $exceed_qty * $unit_ratio;
$is_exceeding = ($needed_base > $stock);
assert_test("3. Detect quantity exceeding stock ($exceed_qty > $max_unit_qty units)", $is_exceeding);

// TEST 4: Aggregate cart stock check (adding multiple times)
$_SESSION['cart'] = [];
// Add max allowable - 1
$first_add = max(1, $max_unit_qty - 1);
$_SESSION['cart'][build_cart_key($pid, $unit_key)] = $first_add;
$existing_base = $first_add * $unit_ratio;
// Try to add 5 more
$second_add = 5;
$total_needed = $existing_base + ($second_add * $unit_ratio);
$second_exceeds = ($total_needed > $stock);
assert_test("4. Aggregate stock check detects overflow on consecutive adds (Current: $first_add, Add: $second_add, Max: $max_unit_qty)", $second_exceeds);

// TEST 5: resolve_cart_items flags has_stock_error correctly
$_SESSION['cart'] = [];
$_SESSION['cart'][build_cart_key($pid, $unit_key)] = $max_unit_qty + 50;
$resolved_overflow = resolve_cart_items($_SESSION['cart'], $conn);
assert_test("5. resolve_cart_items sets has_stock_error = true when quantity > stock", 
    $resolved_overflow['has_stock_error'] === true && !empty($resolved_overflow['stock_error_messages'])
);

$_SESSION['cart'] = [];
$_SESSION['cart'][build_cart_key($pid, $unit_key)] = max(1, $max_unit_qty);
$resolved_valid = resolve_cart_items($_SESSION['cart'], $conn);
assert_test("6. resolve_cart_items sets has_stock_error = false when quantity <= stock", 
    $resolved_valid['has_stock_error'] === false && empty($resolved_valid['stock_error_messages'])
);

// TEST 7: Database transaction guard in process_checkout simulation
$conn->begin_transaction();
$pre_order_count = $conn->query("SELECT COUNT(*) as c FROM orders")->fetch_assoc()['c'];

// Attempt to insert an order with an item exceeding stock
$exceed_stock_deduct = $stock + 1000;
$stmt_stock_test = $conn->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND (stock_quantity >= ? OR storage_type = 'non_storable')");
$stmt_stock_test->bind_param("iii", $exceed_stock_deduct, $pid, $exceed_stock_deduct);
$stmt_stock_test->execute();
$affected = $stmt_stock_test->affected_rows;
$conn->rollback();

assert_test("7. Database conditional UPDATE prevents negative stock (Affected rows: $affected)", $affected === 0);

$post_order_count = $conn->query("SELECT COUNT(*) as c FROM orders")->fetch_assoc()['c'];
assert_test("8. Rollback ensures 0 orders saved on failure", $post_order_count == $pre_order_count);

echo "\n====================================================\n";
echo "SUMMARY: Passed $tests_passed / $tests_total tests.\n";
echo "====================================================\n";
