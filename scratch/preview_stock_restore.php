<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

// Baseline clean stocks from packaging migration
$migratedStocks = [
    1 => 1080,
    2 => 3600,
    3 => 600,
    4 => 528,
    5 => 4800,
    16 => 2160,
    17 => 4272,
    18 => 4656,
    19 => 3432,
    20 => 1584,
    31 => 1700,
    32 => 3280,
    33 => 1060,
    34 => 3520,
    35 => 4700,
    46 => 2490,
    47 => 3420,
    48 => 19375,
    49 => 4530,
    50 => 1050
];

// Mock data stocks
$lines = file(ROOT_PATH . '/mock_data.sql');
$mockStockByName = [];
foreach ($lines as $line) {
    if (strpos($line, 'INSERT INTO products') !== false) {
        if (preg_match("/VALUES \(\s*(\d+),\s*'([^']+)',\s*'([^']*)',\s*'([^']*)',\s*([\d.]+),\s*(\d+),/s", $line, $m)) {
            $mockStockByName[$m[2]] = intval($m[6]);
        }
    }
}

$allProds = $conn->query("SELECT id, name, sku, stock_quantity, conversion_rate, storage_type FROM products ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);

echo "Total products in DB: " . count($allProds) . "\n";
$targetStocks = [];

foreach ($allProds as $p) {
    $id = intval($p['id']);
    $name = $p['name'];
    $conv = max(1, intval($p['conversion_rate']));
    
    if (isset($migratedStocks[$id])) {
        $target = $migratedStocks[$id];
    } elseif ($p['sku'] === 'NOO-CUP-001') {
        $target = 1200;
    } elseif (isset($mockStockByName[$name])) {
        $target = $mockStockByName[$name];
        // Ensure clean cases for storable
        if ($p['storage_type'] === 'storable' && $target % $conv !== 0) {
            $target = floor($target / $conv) * $conv;
        }
    } else {
        $target = $p['stock_quantity'];
    }
    
    $targetStocks[$id] = [
        'name' => $name,
        'current' => $p['stock_quantity'],
        'target' => $target,
        'diff' => $target - $p['stock_quantity'],
        'clean_cases' => ($p['storage_type'] === 'storable') ? ($target % $conv === 0 ? 'YES' : 'NO') : 'N/A'
    ];
}

$changed = 0;
foreach ($targetStocks as $id => $info) {
    if ($info['diff'] != 0) {
        $changed++;
        echo sprintf("Product #%02d: %-45s | Current: %6d -> Target: %6d (Diff: %+6d) | Clean: %s\n",
            $id, $info['name'], $info['current'], $info['target'], $info['diff'], $info['clean_cases']
        );
    }
}
echo "Total products that will have stock updated: $changed\n";
