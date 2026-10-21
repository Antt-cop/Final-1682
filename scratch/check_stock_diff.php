<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

$lines = file(ROOT_PATH . '/mock_data.sql');
$mockStock = [];
foreach ($lines as $line) {
    if (strpos($line, 'INSERT INTO products') !== false) {
        // match name and stock_quantity
        if (preg_match("/VALUES \(\d+,\s*'([^']+)',\s*'[^']*',\s*'[^']*',\s*[\d.]+,\s*(\d+),/s", $line, $m)) {
            $mockStock[$m[1]] = intval($m[2]);
        }
    }
}

echo "Parsed " . count($mockStock) . " products from mock_data.sql\n";

$res = $conn->query("SELECT id, name, stock_quantity FROM products");
$diffs = [];
while ($p = $res->fetch_assoc()) {
    $n = $p['name'];
    if (isset($mockStock[$n])) {
        if ($mockStock[$n] != $p['stock_quantity']) {
            $diffs[] = [
                'id' => $p['id'],
                'name' => $n,
                'db_stock' => $p['stock_quantity'],
                'mock_stock' => $mockStock[$n],
                'diff' => $p['stock_quantity'] - $mockStock[$n]
            ];
        }
    }
}
print_r($diffs);
