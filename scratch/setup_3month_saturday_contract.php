<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

echo "=== SETTING UP 3-MONTH CONTRACT (DELIVERY EVERY SATURDAY) ===\n";

$startDate = '2026-10-18';
$endDate   = '2027-01-18';

// 1. Contract for Distributor (ID 11)
$distCheck = $conn->query("SELECT id FROM standing_agreements WHERE agreement_code = 'AGR-2026-DIST01'");
if ($distCheck && $distCheck->num_rows > 0) {
    $conn->query("
        UPDATE standing_agreements SET
            user_id = 11,
            title = 'Hợp Đồng Cung Ứng & Phân Phối Định Kỳ Tổng Kho Đồng Khởi (Dong Khoi Distribution Hub Quarterly Supply Agreement)',
            frequency = 'weekly',
            delivery_days = 'sat',
            billing_cycle = 'net_30',
            start_date = '$startDate',
            end_date = '$endDate',
            recurring_budget = 50000000.00,
            notes = 'Điều phối xe tải trung chuyển giao hàng định kỳ vào sáng Thứ 7 hàng tuần trước 08:00 AM.',
            status = 'active'
        WHERE agreement_code = 'AGR-2026-DIST01'
    ");
    $distAgrId = (int)$distCheck->fetch_assoc()['id'];
    echo " [OK] Updated existing agreement AGR-2026-DIST01 (ID: $distAgrId)\n";
} else {
    $conn->query("
        INSERT INTO standing_agreements (
            agreement_code, user_id, title, frequency, delivery_days, 
            billing_cycle, start_date, end_date, recurring_budget, notes, status
        ) VALUES (
            'AGR-2026-DIST01', 11,
            'Hợp Đồng Cung Ứng & Phân Phối Định Kỳ Tổng Kho Đồng Khởi (Dong Khoi Distribution Hub Quarterly Supply Agreement)',
            'weekly', 'sat', 'net_30',
            '$startDate', '$endDate', 50000000.00,
            'Điều phối xe tải trung chuyển giao hàng định kỳ vào sáng Thứ 7 hàng tuần trước 08:00 AM.',
            'active'
        )
    ");
    $distAgrId = $conn->insert_id;
    echo " [OK] Created agreement AGR-2026-DIST01 for Distributor ID 11 (ID: $distAgrId)\n";
}

// 2. Also update Agreement for Canteen Buyer tuanan (ID 5) to align with Saturday delivery for 3 months
$conn->query("
    UPDATE standing_agreements SET
        frequency = 'weekly',
        delivery_days = 'sat',
        start_date = '$startDate',
        end_date = '$endDate',
        notes = 'Giao hàng định kỳ vào sáng Thứ 7 hàng tuần trước 07:30 AM tại Căn tin Greenwich Quận 7.',
        status = 'active'
    WHERE id = 1
");
echo " [OK] Aligned Agreement #1 (tuanan - Greenwich Canteen) to 3 months & Saturday delivery\n";

// 3. Generate Saturday Delivery Release Batches for the 3 months (13 weeks)
// Clear old unscheduled / stale batches from week 41-42
$conn->query("DELETE FROM delivery_batches WHERE status = 'scheduled' AND scheduled_date < '$startDate'");

$agreements = [
    ['id' => $distAgrId, 'code' => 'AGR-2026-DIST01', 'prefix' => 'REL-DIST'],
    ['id' => 1, 'code' => 'AGR-2026-GW01', 'prefix' => 'REL-GW']
];

foreach ($agreements as $agr) {
    $aId = $agr['id'];
    $prefix = $agr['prefix'];
    $cur = new DateTime($startDate);
    $end = new DateTime($endDate);
    
    // Find next Saturday
    if ((int)$cur->format('N') !== 6) {
        $cur->modify('next saturday');
    }
    
    $batchCount = 0;
    while ($cur <= $end) {
        $dateStr = $cur->format('Y-m-d');
        $weekNum = $cur->format('W');
        $year    = $cur->format('Y');
        $batchCode = sprintf("%s-%s-W%s-SAT", $prefix, $year, $weekNum);
        
        // Cut-off time: 18:00 of Friday preceding Saturday
        $cutOff = (clone $cur)->modify('-1 day')->setTime(18, 0, 0);
        $cutOffStr = $cutOff->format('Y-m-d H:i:s');
        
        $chk = $conn->query("SELECT id FROM delivery_batches WHERE agreement_id = $aId AND scheduled_date = '$dateStr'");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query("
                INSERT INTO delivery_batches (
                    batch_code, agreement_id, scheduled_date, cut_off_time, status, tracking_ref, notes
                ) VALUES (
                    '$batchCode', $aId, '$dateStr', '$cutOffStr', 'scheduled', 'TRUCK-VN-51A-9821',
                    'Đợt giao hàng định kỳ Thứ 7 tuần $weekNum ($dateStr)'
                )
            ");
            $batchCount++;
        }
        
        $cur->modify('+7 days');
    }
    echo " [OK] Generated $batchCount Saturday delivery batches for Agreement #$aId ({$agr['code']})\n";
}

echo "\n=== VERIFICATION: ACTIVE AGREEMENTS & BATCHES ===\n";
$agrs = $conn->query("
    SELECT a.id, a.agreement_code, a.user_id, u.username, u.role, a.delivery_days, a.start_date, a.end_date,
           COUNT(b.id) as batch_count
    FROM standing_agreements a
    JOIN users u ON a.user_id = u.id
    LEFT JOIN delivery_batches b ON b.agreement_id = a.id
    GROUP BY a.id
")->fetch_all(MYSQLI_ASSOC);

foreach ($agrs as $a) {
    echo sprintf("Agreement #%d: %s | User: %s (%s) | Days: %s | %s -> %s | Batches: %d\n",
        $a['id'], $a['agreement_code'], $a['username'], $a['role'], $a['delivery_days'], $a['start_date'], $a['end_date'], $a['batch_count']
    );
}

echo "\nNext 3 upcoming Saturday releases:\n";
$nextB = $conn->query("
    SELECT b.id, b.batch_code, b.scheduled_date, b.cut_off_time, b.status, a.agreement_code, u.username
    FROM delivery_batches b
    JOIN standing_agreements a ON b.agreement_id = a.id
    JOIN users u ON a.user_id = u.id
    WHERE b.scheduled_date >= '$startDate'
    ORDER BY b.scheduled_date ASC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

foreach ($nextB as $nb) {
    echo sprintf(" - Batch #%d: %-20s | Date: %s (Cut-off: %s) | Agr: %s (%s)\n",
        $nb['id'], $nb['batch_code'], $nb['scheduled_date'], $nb['cut_off_time'], $nb['agreement_code'], $nb['username']
    );
}
