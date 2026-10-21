<?php
// Simulate HTTP requests to cart.php
function post_to_cart($params) {
    $ch = curl_init('http://localhost/dongkhoistore/public/cart.php');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-Requested-With: XMLHttpRequest'
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode($resp, true) ?: $resp];
}

echo "=== TEST API CART ===\n";

// Test 1: Invalid ID
$res1 = post_to_cart(['action' => 'add', 'id' => -99, 'qty' => 1]);
echo "Test 1 (ID = -99): " . json_encode($res1['body'], JSON_UNESCAPED_UNICODE) . "\n";

// Test 2: Invalid Qty
$res2 = post_to_cart(['action' => 'add', 'id' => 1, 'qty' => -5]);
echo "Test 2 (Qty = -5): " . json_encode($res2['body'], JSON_UNESCAPED_UNICODE) . "\n";

// Test 3: Exceeding Stock
$res3 = post_to_cart(['action' => 'add', 'id' => 1, 'qty' => 999999, 'unit' => 'box']);
echo "Test 3 (Qty = 999999): " . json_encode($res3['body'], JSON_UNESCAPED_UNICODE) . "\n";

// Test 4: Valid Stock
$res4 = post_to_cart(['action' => 'add', 'id' => 1, 'qty' => 2, 'unit' => 'box']);
echo "Test 4 (Qty = 2): status = " . ($res4['body']['status'] ?? 'unknown') . "\n";
