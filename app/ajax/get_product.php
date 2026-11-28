<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/helpers/packaging_helper.php';
$conn = getDbConnection();

header('Content-Type: application/json; charset=utf-8');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id > 0) {
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $product = $res->fetch_assoc();
            $buyer_tier = get_current_buyer_tier();
            $sale_units = get_product_sale_units($product, $buyer_tier);
            $default_key = isset($sale_units['pack']) && !empty($sale_units['pack']['is_default']) ? 'pack' : 'box';
            $default_unit = $sale_units[$default_key] ?? reset($sale_units);
            $unit_ratio = intval($default_unit['ratio'] ?? 1);
            $min_unit_qty = max(1, intval($default_unit['min_qty'] ?? 1));
            $stock_qty = max(0, intval($product['stock_quantity'] ?? 0));
            $is_storable = (!isset($product['storage_type']) || $product['storage_type'] !== 'non_storable');
            $max_unit_qty = $is_storable ? (int)floor($stock_qty / $unit_ratio) : 9999;

            $product['buyer_tier'] = $buyer_tier;
            $product['default_unit_key'] = $default_key;
            $product['default_unit_name'] = $default_unit['name'];
            $product['default_unit_price'] = $default_unit['price'];
            $product['default_unit_price_formatted'] = format_vnd($default_unit['price']);
            $product['min_order_unit_qty'] = $min_unit_qty;
            $product['max_available_unit_qty'] = $max_unit_qty;
            $product['packaging_spec'] = get_product_packaging_spec($product);

            echo json_encode(['status' => 'success', 'data' => $product]);
            exit;
        }
    }
}

echo json_encode(['status' => 'error', 'message' => 'Product not found']);
exit;
