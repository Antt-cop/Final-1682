<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();
$timestamp = date('Ymd_His');

echo "=========================================================\n";
echo " DONG KHOI STORE: SYSTEM CLEANUP & STOCK RESTORATION\n";
echo " Time: " . date('Y-m-d H:i:s') . "\n";
echo "=========================================================\n\n";

// --- STEP 1: COMPREHENSIVE BACKUP ---
echo "--- STEP 1: CREATING BACKUP ---\n";
$tablesToBackup = [
    'users', 'products', 'orders', 'order_items', 'order_logs', 
    'order_disputes', 'billing_statements', 'delivery_batches', 
    'standing_agreements', 'messages', 'wishlists',
    'orders_backup', 'order_items_backup', 'order_logs_backup'
];

function exportTableData($conn, $table) {
    // Check if table exists
    $chk = $conn->query("SHOW TABLES LIKE '$table'");
    if (!$chk || $chk->num_rows === 0) {
        return "";
    }
    
    $out = "-- Table: `$table`\n";
    $createRow = $conn->query("SHOW CREATE TABLE `$table`")->fetch_row();
    $out .= "DROP TABLE IF EXISTS `{$table}_pre_cleanup`;\n";
    $out .= str_replace("CREATE TABLE `{$table}`", "CREATE TABLE `{$table}_pre_cleanup`", $createRow[1]) . ";\n";
    
    $rows = $conn->query("SELECT * FROM `$table`");
    if ($rows && $rows->num_rows > 0) {
        $out .= "INSERT INTO `{$table}_pre_cleanup` VALUES\n";
        $vals = [];
        while ($r = $rows->fetch_row()) {
            $escaped = array_map(function($v) use ($conn) {
                if ($v === null) return 'NULL';
                return "'" . $conn->real_escape_string($v) . "'";
            }, $r);
            $vals[] = "(" . implode(", ", $escaped) . ")";
        }
        $out .= implode(",\n", $vals) . ";\n";
    }
    $out .= "\n";
    return $out;
}

$backupSql = "-- Pre-cleanup Backup generated on " . date('Y-m-d H:i:s') . "\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
foreach ($tablesToBackup as $t) {
    $backupSql .= exportTableData($conn, $t);
}
$backupSql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

$backupFile = __DIR__ . "/backup_before_cleanup_{$timestamp}.sql";
file_put_contents($backupFile, $backupSql);
echo "Backup successfully saved to:\n  $backupFile (" . number_format(strlen($backupSql)) . " bytes)\n\n";


// --- STEP 2: RESTORE ALL PRODUCTS STOCK TO INITIAL VALUES ---
echo "--- STEP 2: RESTORING PRODUCTS INVENTORY STOCK ---\n";

// Canonical packaging stocks for wholesale migrated products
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

// Read initial mock data stocks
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

$updatedStockCount = 0;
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
        if ($p['storage_type'] === 'storable' && $target % $conv !== 0) {
            $target = floor($target / $conv) * $conv;
        }
    } else {
        $target = $p['stock_quantity'];
    }
    
    if ($target != $p['stock_quantity']) {
        $stmt = $conn->prepare("UPDATE products SET stock_quantity = ? WHERE id = ?");
        $stmt->bind_param("ii", $target, $id);
        $stmt->execute();
        $stmt->close();
        $updatedStockCount++;
        echo sprintf(" - Restored Product #%02d '%s': %d -> %d\n", $id, $name, $p['stock_quantity'], $target);
    }
}
echo "Total products with adjusted stock restored: $updatedStockCount / " . count($allProds) . "\n\n";


// --- STEP 3: CLEAR ALL ORDERS & ORDER DEPENDENCIES ---
echo "--- STEP 3: CLEARING ALL ORDERS & DEPENDENT RECORDS ---\n";
$conn->query("SET FOREIGN_KEY_CHECKS = 0");

$conn->query("DELETE FROM order_disputes");
echo " - Cleared order_disputes\n";

$conn->query("DELETE FROM order_items");
echo " - Cleared order_items\n";

$conn->query("DELETE FROM order_logs");
echo " - Cleared order_logs\n";

$conn->query("DELETE FROM orders");
echo " - Cleared orders\n";

$conn->query("DELETE FROM billing_statements");
echo " - Cleared billing_statements\n";

// Clean old backup tables to avoid confusion
$conn->query("DROP TABLE IF EXISTS orders_backup, order_items_backup, order_logs_backup");
echo " - Removed legacy backup tables (orders_backup, order_items_backup, order_logs_backup)\n";

// Reset auto-increment
$conn->query("ALTER TABLE orders AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE order_items AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE order_logs AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE order_disputes AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE billing_statements AUTO_INCREMENT = 1");

// Reset delivery batches back to scheduled state
$conn->query("UPDATE delivery_batches SET status = 'scheduled', dispatched_at = NULL, delivered_at = NULL");
echo " - Reset delivery_batches to scheduled state\n";

$conn->query("SET FOREIGN_KEY_CHECKS = 1");
echo "Orders cleanup completed!\n\n";


// --- STEP 4: ENSURE USERS: ADMIN + DISTRIBUTOR + 1 WHOLESALE BUYER ---
echo "--- STEP 4: MANAGING USERS (KEEP ADMIN + DISTRIBUTOR + 1 WHOLESALE BUYER) ---\n";
$conn->query("SET FOREIGN_KEY_CHECKS = 0");

// Standard password hash for '123456'
$pwHash = '$2y$10$sgE39gbPJM3Ztcrpj7GCoeRp9Z1.YSHDOQ.MKbP61Cyb2Dok1V/xi';

// 1. Admin (id = 1)
$conn->query("
    UPDATE users SET 
        username = 'admin',
        email = 'admin@dkstore.com',
        role = 'admin',
        status = 'active',
        current_debt = 0.00
    WHERE id = 1
");
echo " [OK] Verified Admin user (ID 1: admin)\n";

// 2. Distributor
$distCheck = $conn->query("SELECT id FROM users WHERE role = 'distributor' LIMIT 1");
$distId = 0;
if ($distCheck && $distCheck->num_rows > 0) {
    $distId = (int)$distCheck->fetch_assoc()['id'];
    $conn->query("
        UPDATE users SET 
            username = 'distributor',
            email = 'distributor@dongkhoistore.com',
            institution_name = 'Tổng Kho Phân Phối Đồng Khởi (Dong Khoi Central Distribution Hub)',
            contact_phone = '0973025730',
            shipping_address = 'Số 1 Đồng Khởi, Phường Bến Nghé, Quận 1, TP. Hồ Chí Minh',
            status = 'active',
            current_debt = 0.00,
            credit_limit = 0.00,
            security_deposit = 0.00
        WHERE id = $distId
    ");
    echo " [OK] Updated existing Distributor user (ID $distId: distributor)\n";
} else {
    $conn->query("
        INSERT INTO users (username, password, email, role, institution_name, contact_phone, shipping_address, status, credit_limit, current_debt, security_deposit)
        VALUES (
            'distributor',
            '$pwHash',
            'distributor@dongkhoistore.com',
            'distributor',
            'Tổng Kho Phân Phối Đồng Khởi (Dong Khoi Central Distribution Hub)',
            '0973025730',
            'Số 1 Đồng Khởi, Phường Bến Nghé, Quận 1, TP. Hồ Chí Minh',
            'active',
            0.00,
            0.00,
            0.00
        )
    ");
    $distId = $conn->insert_id;
    echo " [OK] Created new Distributor user (ID $distId: distributor)\n";
}

// Assign all products' seller_id to Distributor
$conn->query("UPDATE products SET seller_id = $distId");
echo " [OK] Assigned all 61 products seller_id to Distributor (ID $distId)\n";

// 3. 1 Wholesale Buyer (tuanan - Greenwich Canteen, id = 5)
$buyerId = 5;
$conn->query("
    UPDATE users SET 
        username = 'tuanan',
        email = 'trantuananstr@gmail.com',
        role = 'buyer_canteen',
        institution_name = 'Greenwich Vietnam Canteen - District 7 Campus',
        contact_phone = '0917379031',
        shipping_address = '20 Cong Hoa Street, Ward 12, Tan Binh District, HCMC',
        status = 'active',
        credit_limit = 35000000.00,
        current_debt = 0.00,
        security_deposit = 10000000.00
    WHERE id = $buyerId
");
echo " [OK] Verified B2B Wholesale Buyer user (ID $buyerId: tuanan - Greenwich Canteen)\n";

// Update standing_agreements to ensure user_id = $buyerId
$conn->query("UPDATE standing_agreements SET user_id = $buyerId WHERE id = 1");

// 4. Delete all other users
$keepIds = [1, $distId, $buyerId];
$keepIdsList = implode(',', array_map('intval', $keepIds));

// Clean user dependent data first
$conn->query("DELETE FROM wishlists WHERE user_id NOT IN ($keepIdsList)");
$conn->query("DELETE FROM messages WHERE sender_id NOT IN ($keepIdsList) OR receiver_id NOT IN ($keepIdsList)");

$delRes = $conn->query("DELETE FROM users WHERE id NOT IN ($keepIdsList)");
$deletedCount = $conn->affected_rows;
echo " [OK] Deleted $deletedCount other users (kept IDs: $keepIdsList)\n";

$conn->query("SET FOREIGN_KEY_CHECKS = 1");
echo "User cleanup completed!\n\n";


// --- STEP 5: FINAL VERIFICATION ---
echo "--- FINAL DATABASE STATE ---\n";
echo "1. Users:\n";
$usersRes = $conn->query("SELECT id, username, email, role, status, institution_name, credit_limit, current_debt, security_deposit FROM users");
while ($u = $usersRes->fetch_assoc()) {
    echo sprintf("   ID %d: %-15s | Role: %-14s | Email: %-30s | Inst: %s\n", 
        $u['id'], $u['username'], $u['role'], $u['email'], $u['institution_name'] ?: 'None'
    );
}

echo "2. Orders count: " . $conn->query("SELECT COUNT(*) FROM orders")->fetch_row()[0] . "\n";
echo "3. Order items count: " . $conn->query("SELECT COUNT(*) FROM order_items")->fetch_row()[0] . "\n";
echo "4. Billing statements count: " . $conn->query("SELECT COUNT(*) FROM billing_statements")->fetch_row()[0] . "\n";
echo "5. Total products count: " . $conn->query("SELECT COUNT(*) FROM products")->fetch_row()[0] . "\n";
echo "6. Products with seller_id = $distId: " . $conn->query("SELECT COUNT(*) FROM products WHERE seller_id = $distId")->fetch_row()[0] . "\n";
echo "7. Storage integrity check (stock % conversion_rate != 0): " . $conn->query("SELECT COUNT(*) FROM products WHERE storage_type = 'storable' AND stock_quantity % conversion_rate != 0")->fetch_row()[0] . " dirty items\n";
echo "8. Sample products stock:\n";
$sampleP = $conn->query("SELECT id, name, stock_quantity, unit_type, box_unit, conversion_rate FROM products WHERE id IN (1, 2, 3, 47, 48, 50, 61, 62)");
while ($p = $sampleP->fetch_assoc()) {
    echo sprintf("   ID %-3d: %-42s | Stock: %-6d | %s (%s, rate=%d)\n", $p['id'], $p['name'], $p['stock_quantity'], $p['unit_type'], $p['box_unit'], $p['conversion_rate']);
}

echo "\n=========================================================\n";
echo " ALL TASKS COMPLETED SUCCESSFULLY!\n";
echo "=========================================================\n";
