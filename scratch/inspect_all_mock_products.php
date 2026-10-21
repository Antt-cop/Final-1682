<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

$lines = file(ROOT_PATH . '/mock_data.sql');
$mockProducts = [];
foreach ($lines as $line) {
    if (strpos($line, 'INSERT INTO products') !== false) {
        if (preg_match("/VALUES \(\s*(\d+),\s*'([^']+)',\s*'([^']*)',\s*'([^']*)',\s*([\d.]+),\s*(\d+),/s", $line, $m)) {
            $catId = intval($m[1]);
            $name = $m[2];
            $price = floatval($m[5]);
            $stock = intval($m[6]);
            $mockProducts[] = [
                'catId' => $catId,
                'name' => $name,
                'price' => $price,
                'stock' => $stock
            ];
        }
    }
}

echo "Total mock products parsed: " . count($mockProducts) . "\n";
$dbCount = $conn->query("SELECT COUNT(*) FROM products")->fetch_row()[0];
echo "Total DB products: " . $dbCount . "\n";

foreach ($mockProducts as $idx => $mp) {
    echo sprintf("[%d] %s -> Stock: %d\n", $idx + 1, $mp['name'], $mp['stock']);
}
