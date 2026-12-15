<?php
$page_name  = 'standing_agreements';
$page_title = 'Standing Agreements & Delivery Releases - Admin Panel';
require_once __DIR__ . '/header.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';

$standingService = new StandingAgreementService($conn);

// Handle Actions
$action = $_POST['action'] ?? ($_GET['action'] ?? '');
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'create_agreement') {
        $daysArr = $_POST['delivery_days_arr'] ?? ['mon', 'thu'];
        $daysStr = is_array($daysArr) && !empty($daysArr) ? implode(',', $daysArr) : 'mon,thu';
        $initStatus = in_array($_POST['status'] ?? '', ['pending_signature', 'active'], true) ? $_POST['status'] : 'pending_signature';
        $newId = $standingService->createAgreement([
            'user_id'               => intval($_POST['user_id'] ?? 0),
            'title'                 => trim($_POST['title'] ?? ''),
            'frequency'             => $_POST['frequency'] ?? 'weekly',
            'delivery_days'         => $daysStr,
            'billing_cycle'         => 'net_30',
            'start_date'            => $_POST['start_date'] ?? date('Y-m-d'),
            'end_date'              => $_POST['end_date'] ?? date('Y-m-d', strtotime('+6 months')),
            'recurring_budget'      => floatval($_POST['recurring_budget'] ?? 0),
            'approved_credit_limit' => floatval($_POST['approved_credit_limit'] ?? 30000000),
            'required_deposit'      => floatval($_POST['required_deposit'] ?? 0),
            'notes'                 => trim($_POST['notes'] ?? ''),
            'status'                => $initStatus
        ], 4);
        if ($newId) {
            $message = ($initStatus === 'pending_signature')
                ? "Master Contract Offer #$newId issued and sent to Partner for digital signature!"
                : "Standing Supply Agreement #$newId created and initial 4 weeks of delivery releases scheduled!";
        } else {
            $message = "Failed to create agreement. Please verify partner and contract details.";
            $messageType = 'danger';
        }
    } elseif ($action === 'update_agreement') {
        $agrId = intval($_POST['agreement_id'] ?? 0);
        $daysStr = trim($_POST['delivery_days'] ?? 'mon,thu');
        $ok = $standingService->updateAgreement($agrId, [
            'title'                 => trim($_POST['title'] ?? ''),
            'frequency'             => $_POST['frequency'] ?? 'weekly',
            'delivery_days'         => $daysStr,
            'billing_cycle'         => 'net_30',
            'start_date'            => $_POST['start_date'] ?? date('Y-m-d'),
            'end_date'              => $_POST['end_date'] ?? date('Y-m-d', strtotime('+6 months')),
            'recurring_budget'      => floatval($_POST['recurring_budget'] ?? 0),
            'approved_credit_limit' => floatval($_POST['approved_credit_limit'] ?? 30000000),
            'required_deposit'      => floatval($_POST['required_deposit'] ?? 0),
            'notes'                 => trim($_POST['notes'] ?? ''),
            'status'                => $_POST['status'] ?? 'active'
        ]);
        if ($ok) {
            $message = "Standing Agreement #$agrId updated successfully.";
        } else {
            $message = "Failed to update agreement #$agrId.";
            $messageType = 'danger';
        }
    } elseif ($action === 'update_batch_status') {
        $batchId = intval($_POST['batch_id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? '');
        $trackingRef = trim($_POST['tracking_ref'] ?? '');
        if ($standingService->updateBatchStatus($batchId, $newStatus, $trackingRef ?: null)) {
            $message = "Delivery batch #$batchId updated to " . strtoupper($newStatus) . " successfully.";
        } else {
            $message = "Failed to update batch status.";
            $messageType = 'danger';
        }
    } elseif ($action === 'generate_releases') {
        $agreementId = intval($_POST['agreement_id'] ?? 0);
        $weeks = intval($_POST['weeks'] ?? 4);
        $generated = $standingService->generateScheduleBatches($agreementId, $weeks);
        $message = "Successfully generated $generated future delivery release(s) for Agreement #$agreementId.";
    } elseif ($action === 'delete_agreement') {
        $agreementId = intval($_POST['agreement_id'] ?? 0);
        $delRes = $standingService->deleteAgreement($agreementId);
        $message = $delRes['message'];
        $messageType = $delRes['success'] ? 'success' : 'danger';
    }
}

// Optional: View Warehouse Picking Manifest for a specific batch
$manifestBatchId = isset($_GET['manifest']) ? intval($_GET['manifest']) : 0;
$manifestData = ($manifestBatchId > 0) ? $standingService->getBatchDetails($manifestBatchId) : null;

// Fetch all agreements (Pending proposals first!)
$agreementsRes = $conn->query("
    SELECT a.*, u.username, u.role, u.institution_name, u.contact_phone,
           COUNT(b.id) AS total_batches_count,
           SUM(CASE WHEN b.status = 'scheduled' THEN 1 ELSE 0 END) AS pending_batches_count
    FROM standing_agreements a
    JOIN users u ON a.user_id = u.id
    LEFT JOIN delivery_batches b ON b.agreement_id = a.id
    GROUP BY a.id
    ORDER BY FIELD(a.status, 'pending_review', 'pending_signature', 'active', 'paused', 'completed', 'rejected', 'cancelled'), a.id DESC
");

// Fetch active delivery batches
$batchesRes = $conn->query("
    SELECT b.*, a.agreement_code, a.title AS agreement_title, u.institution_name, u.username,
           COUNT(CASE WHEN o.status NOT IN ('cancelled','returned') THEN o.id END) AS consolidated_order_count,
           COALESCE(SUM(CASE WHEN o.status NOT IN ('cancelled','returned') THEN o.total_amount ELSE 0 END), 0.00) AS total_batch_amount
    FROM delivery_batches b
    JOIN standing_agreements a ON b.agreement_id = a.id
    JOIN users u ON a.user_id = u.id
    LEFT JOIN orders o ON o.batch_id = b.id
    GROUP BY b.id
    ORDER BY (COUNT(CASE WHEN o.status NOT IN ('cancelled','returned') THEN o.id END) > 0) DESC, b.scheduled_date ASC
    LIMIT 30
");

// Fetch eligible Distributors & B2B accounts for new contract creation
$partnersList = [];
$pRes = $conn->query("SELECT id, username, role, institution_name, credit_limit FROM users WHERE role IN ('distributor', 'buyer_canteen') AND status IN ('active', 'approved') ORDER BY FIELD(role, 'distributor', 'buyer_canteen'), id ASC");
if ($pRes) {
    while ($pr = $pRes->fetch_assoc()) $partnersList[] = $pr;
}

$zoneLabels = [
    'KHO_THUONG' => ['Zone A — Ambient / Dry Warehouse', 'secondary'],
    'KHO_MAT'    => ['Zone B — Chilled Cold Room (0°C – 4°C)', 'info'],
    'KHO_DONG'   => ['Zone C — Deep Freeze Chamber (-18°C)', 'primary'],
];
?>

<style>
@media print {
    #sidebar, .admin-navbar, .no-print { display: none !important; }
    #content { width: 100% !important; margin: 0 !important; padding: 0 !important; }
}
</style>

<div class="container-fluid">
    <?php if ($manifestData): ?>
    <!-- PRINTABLE WAREHOUSE BATCH PICKING MANIFEST -->
    <div class="card border-primary shadow mb-4" style="border-radius: 12px; border-width: 2px;">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3">
            <div>
                <h4 class="mb-0 font-weight-bold text-white"><i class="fas fa-clipboard-check text-warning mr-2"></i> WMS Fleet Picking &amp; Handover Manifest — #<?= htmlspecialchars($manifestData['batch_code']) ?></h4>
                <small class="text-light">Contract #<?= htmlspecialchars($manifestData['agreement_code']) ?> &bull; <?= htmlspecialchars($manifestData['agreement_title']) ?></small>
            </div>
            <div class="no-print">
                <button type="button" onclick="window.print()" class="btn btn-sm btn-warning text-dark font-weight-bold mr-2">
                    <i class="fas fa-print mr-1"></i> Print Picking Slip
                </button>
                <a href="standing-agreements.php" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-times mr-1"></i> Close Manifest
                </a>
            </div>
        </div>
        <div class="card-body p-4">
            <div class="row mb-4">
                <div class="col-md-6">
                    <h6 class="text-uppercase text-muted font-weight-bold small">Receiving Partner / Destination</h6>
                    <p class="mb-1 font-weight-bold text-dark" style="font-size: 16px;"><?= htmlspecialchars($manifestData['institution_name'] ?: $manifestData['username']) ?></p>
                    <p class="mb-1 small"><strong>Phone:</strong> <?= htmlspecialchars($manifestData['contact_phone'] ?: 'N/A') ?></p>
                    <p class="mb-0 small"><strong>Warehouse / Delivery Address:</strong> <?= htmlspecialchars($manifestData['shipping_address'] ?: 'Partner Facility') ?></p>
                </div>
                <div class="col-md-6 text-md-right mt-3 mt-md-0">
                    <h6 class="text-uppercase text-muted font-weight-bold small">Dispatch Schedule &amp; Fleet</h6>
                    <p class="mb-1 small"><strong>Scheduled Delivery Date:</strong> <?= date('l, d/m/Y', strtotime($manifestData['scheduled_date'])) ?></p>
                    <p class="mb-1 small"><strong>Assigned Vehicle / Ref:</strong> <span class="badge badge-info px-2 py-1"><?= htmlspecialchars($manifestData['tracking_ref'] ?: 'PENDING-DISPATCH') ?></span></p>
                    <p class="mb-0 small"><strong>Consolidated Orders:</strong> <?= count($manifestData['orders']) ?> order(s) &bull; <strong>Total Value:</strong> <span class="text-danger font-weight-bold"><?= format_vnd($manifestData['total_value']) ?></span></p>
                </div>
            </div>

            <?php if (empty($manifestData['zone_manifest'])): ?>
                <div class="alert alert-light border text-center py-4 text-muted mb-0">
                    <i class="fas fa-box-open fa-2x mb-2 d-block"></i>
                    No consolidated orders have been merged into this release batch yet.
                </div>
            <?php else: ?>
                <h6 class="font-weight-bold text-uppercase text-primary mb-3"><i class="fas fa-warehouse mr-1"></i> Aggregated Picking List by Warehouse Zone</h6>
                <?php foreach ($manifestData['zone_manifest'] as $zCode => $zItems): 
                    $zMeta = $zoneLabels[$zCode] ?? [$zCode, 'dark'];
                ?>
                <div class="mb-3 border rounded overflow-hidden">
                    <div class="bg-light px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <strong class="text-dark"><span class="badge badge-<?= $zMeta[1] ?> mr-2"><?= htmlspecialchars($zCode) ?></span> <?= htmlspecialchars($zMeta[0]) ?></strong>
                        <span class="small text-muted"><?= count($zItems) ?> SKU line(s)</span>
                    </div>
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="thead-light small">
                            <tr>
                                <th style="width: 140px;">SKU</th>
                                <th>Product Name</th>
                                <th class="text-center" style="width: 160px;">Pick Quantity (Cases)</th>
                                <th class="text-center" style="width: 160px;">Total Base Units</th>
                                <th class="text-center" style="width: 100px;">Checked</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($zItems as $mItem): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($mItem['sku']) ?></code></td>
                                <td><strong><?= htmlspecialchars($mItem['name']) ?></strong></td>
                                <td class="text-center font-weight-bold text-primary" style="font-size: 15px;"><?= number_format($mItem['total_qty']) ?> <?= htmlspecialchars($mItem['unit_name']) ?></td>
                                <td class="text-center text-muted small"><?= number_format($mItem['total_base']) ?> <?= htmlspecialchars($mItem['base_unit']) ?></td>
                                <td class="text-center">&#9744;</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>

                <div class="row text-center mt-5 pt-3 border-top small">
                    <div class="col-4">
                        <strong>Warehouse Keeper</strong>
                        <div class="text-muted mt-5">(Signature &amp; Seal)</div>
                    </div>
                    <div class="col-4">
                        <strong>Fleet Driver</strong>
                        <div class="text-muted mt-5">(Signature &amp; Plate No.)</div>
                    </div>
                    <div class="col-4">
                        <strong>Receiving Distributor / Canteen</strong>
                        <div class="text-muted mt-5">(Co-sign Case Count Verification)</div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap mb-4 no-print" style="gap: 10px;">
        <div>
            <h2 class="font-weight-bold text-dark mb-1"><i class="fas fa-handshake text-primary mr-2"></i> Standing Supply Agreements &amp; Delivery Releases</h2>
            <p class="text-muted mb-0 small">Long-term distributor &amp; canteen master contracts, periodic fleet scheduling, and WMS zone picking manifests.</p>
        </div>
        <button type="button" class="btn btn-primary font-weight-bold shadow-sm" data-toggle="modal" data-target="#createAgreementModal">
            <i class="fas fa-plus mr-1"></i> New Standing Contract
        </button>
    </div>

    <?php if (!empty($message)):
        $alertIcon = ($messageType === 'danger') ? 'fa-times-circle' : (($messageType === 'warning') ? 'fa-exclamation-triangle' : 'fa-check-circle');
    ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show no-print" role="alert">
            <i class="fas <?= $alertIcon ?> mr-1"></i> <?= htmlspecialchars($message) ?>
            <button type="button" class="close" data-dismiss="alert">&times;</button>
        </div>
    <?php endif; ?>

    <!-- 1. Standing Contracts Overview -->
    <div class="card border-0 shadow-sm mb-4 no-print" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-file-contract text-primary mr-2"></i> Institutional &amp; Distributor Master Contracts</h5>
            <span class="badge badge-light border">Standing Supply</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="thead-light small text-uppercase font-weight-bold">
                        <tr>
                            <th>Code</th>
                            <th>Distributor / Partner</th>
                            <th>Frequency &amp; Days</th>
                            <th>Credit Line &amp; Billing</th>
                            <th>Term Period</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($agreementsRes && $agreementsRes->num_rows > 0): ?>
                            <?php while ($agr = $agreementsRes->fetch_assoc()): ?>
                            <tr style="<?= $agr['status'] === 'pending_review' ? 'background: #fffbeb;' : '' ?>">
                                <td class="font-weight-bold text-primary">#<?= htmlspecialchars($agr['agreement_code']) ?></td>
                                <td>
                                    <strong class="text-dark"><?= htmlspecialchars($agr['institution_name'] ?: $agr['username']) ?></strong>
                                    <?php if (($agr['role'] ?? '') === 'distributor'): ?>
                                        <span class="badge badge-primary ml-1" style="font-size:10px;">Distributor</span>
                                    <?php endif; ?>
                                    <div class="small text-muted"><?= htmlspecialchars($agr['title']) ?></div>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?= ucfirst($agr['frequency']) ?></span>
                                    <span class="small font-weight-bold text-muted ml-1"><?= strtoupper($agr['delivery_days']) ?></span>
                                </td>
                                <td class="small">
                                    <div class="font-weight-bold text-primary"><?= format_vnd($agr['approved_credit_limit'] ?? 20000000) ?></div>
                                    <span class="text-muted">30-Day &bull; 5th 18:00</span>
                                </td>
                                <td class="small">
                                    <?= date('M d, Y', strtotime($agr['start_date'])) ?> &rarr; <?= date('M d, Y', strtotime($agr['end_date'])) ?>
                                </td>
                                <td>
                                    <?php if ($agr['status'] === 'active'): ?>
                                        <span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i> Signed &amp; Active</span>
                                    <?php elseif ($agr['status'] === 'pending_review'): ?>
                                        <span class="badge badge-warning text-dark font-weight-bold"><i class="fas fa-bell mr-1"></i> Proposal Review</span>
                                    <?php elseif ($agr['status'] === 'pending_signature' && !empty($agr['signed_at'])): ?>
                                        <span class="badge badge-primary"><i class="fas fa-check-double mr-1"></i> Partner Signed &mdash; Ready to Activate</span>
                                    <?php elseif ($agr['status'] === 'pending_signature'): ?>
                                        <span class="badge badge-info"><i class="fas fa-pen-nib mr-1"></i> Awaiting E-Sign</span>
                                    <?php elseif ($agr['status'] === 'paused'): ?>
                                        <span class="badge badge-secondary"><i class="fas fa-pause mr-1"></i> Paused</span>
                                    <?php else: ?>
                                        <span class="badge badge-light border"><?= ucfirst($agr['status']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= BASE_URL ?>/public/contract-view.php?id=<?= $agr['id'] ?>&amp;ctx=admin" target="_blank" class="btn btn-sm btn-outline-dark mr-1" title="View / Print Full E-Contract">
                                        <i class="fas fa-file-contract"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm <?= $agr['status'] === 'pending_review' ? 'btn-warning text-dark font-weight-bold' : 'btn-outline-secondary' ?> mr-1" title="Review / Issue Offer / Edit"
                                            onclick='openEditAgreementModal(<?= htmlspecialchars(json_encode($agr), ENT_QUOTES, "UTF-8") ?>)'>
                                        <i class="fas fa-<?= $agr['status'] === 'pending_review' ? 'gavel' : 'edit' ?>"></i> <?= $agr['status'] === 'pending_review' ? 'Review & Offer' : '' ?>
                                    </button>
                                    <?php if ($agr['status'] === 'active'): ?>
                                    <form action="standing-agreements.php" method="POST" class="d-inline" onsubmit="return confirm('Generate next 4 weeks of scheduled releases for this agreement?');">
                                        <input type="hidden" name="action" value="generate_releases">
                                        <input type="hidden" name="agreement_id" value="<?= $agr['id'] ?>">
                                        <input type="hidden" name="weeks" value="4">
                                        <button type="submit" class="btn btn-sm btn-outline-primary mr-1" title="Generate Future Releases">
                                            <i class="fas fa-calendar-plus mr-1"></i> +4 Weeks
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <form action="standing-agreements.php" method="POST" class="d-inline" onsubmit="return confirm('Permanently delete contract #<?= htmlspecialchars($agr['agreement_code'], ENT_QUOTES) ?>? (Allowed only if no orders or SOA statements are linked)');">
                                        <input type="hidden" name="action" value="delete_agreement">
                                        <input type="hidden" name="agreement_id" value="<?= $agr['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Contract">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No standing contracts created yet. Click "New Standing Contract" to onboard a distributor.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 2. Delivery Releases (Batches) Timeline & WMS Dispatch -->
    <div class="card border-0 shadow-sm no-print" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-truck-loading text-success mr-2"></i> Scheduled Delivery Releases (Fleet Batches)</h5>
            <span class="badge badge-success">Consolidation Engine Active</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="thead-light small text-uppercase font-weight-bold">
                        <tr>
                            <th>Release Code</th>
                            <th>Agreement / Partner</th>
                            <th>Scheduled Date</th>
                            <th>Consolidation Cut-off</th>
                            <th>Merged Orders</th>
                            <th>Batch Value</th>
                            <th>Status</th>
                            <th>WMS Manifest &amp; Dispatch</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($batchesRes && $batchesRes->num_rows > 0): ?>
                            <?php while ($b = $batchesRes->fetch_assoc()): ?>
                            <tr>
                                <td class="font-weight-bold text-dark">
                                    <i class="fas fa-box text-secondary mr-1"></i> #<?= htmlspecialchars($b['batch_code']) ?>
                                </td>
                                <td>
                                    <span class="badge badge-light border">#<?= htmlspecialchars($b['agreement_code']) ?></span>
                                    <small class="d-block text-muted"><?= htmlspecialchars($b['institution_name'] ?: $b['username']) ?></small>
                                </td>
                                <td>
                                    <strong><?= date('D, M d, Y', strtotime($b['scheduled_date'])) ?></strong>
                                </td>
                                <td class="small">
                                    <?= date('M d, H:i', strtotime($b['cut_off_time'])) ?>
                                    <?php if (strtotime($b['cut_off_time']) > time() && $b['status'] === 'scheduled'): ?>
                                        <span class="badge badge-success ml-1">Open</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary ml-1">Locked</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-pill badge-primary"><?= (int)$b['consolidated_order_count'] ?> orders</span>
                                </td>
                                <td class="font-weight-bold text-dark">
                                    <?= format_vnd($b['total_batch_amount']) ?>
                                </td>
                                <td>
                                    <?php if ($b['status'] === 'delivered'): ?>
                                        <span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i> Delivered</span>
                                    <?php elseif ($b['status'] === 'dispatched'): ?>
                                        <span class="badge badge-info"><i class="fas fa-truck mr-1"></i> Dispatched</span>
                                    <?php elseif ($b['status'] === 'packing'): ?>
                                        <span class="badge badge-warning text-dark"><i class="fas fa-box-open mr-1"></i> Packing</span>
                                    <?php else: ?>
                                        <span class="badge badge-light border text-primary"><i class="fas fa-clock mr-1"></i> Scheduled</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="standing-agreements.php?manifest=<?= $b['id'] ?>" class="btn btn-sm btn-outline-dark mr-1" title="Open Warehouse Zone Picking Slip">
                                        <i class="fas fa-clipboard-list mr-1"></i> Picking Slip
                                    </a>
                                    <button class="btn btn-sm btn-outline-info" data-toggle="modal" data-target="#batchModal<?= $b['id'] ?>" title="Update Dispatch Status">
                                        <i class="fas fa-cog"></i> Dispatch
                                    </button>
                                </td>
                            </tr>

                            <!-- Modal Manage Batch -->
                            <div class="modal fade" id="batchModal<?= $b['id'] ?>" tabindex="-1" role="dialog" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered" role="document">
                                    <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.25);">
                                        <div class="modal-header bg-primary text-white" style="border-radius: 12px 12px 0 0;">
                                            <h5 class="modal-title font-weight-bold text-white mb-0">Dispatch Release #<?= htmlspecialchars($b['batch_code']) ?></h5>
                                            <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                                        </div>
                                        <form action="standing-agreements.php" method="POST">
                                            <input type="hidden" name="action" value="update_batch_status">
                                            <input type="hidden" name="batch_id" value="<?= $b['id'] ?>">
                                            <div class="modal-body p-4">
                                                <div class="form-group mb-3">
                                                    <label class="font-weight-bold">Batch Status:</label>
                                                    <select name="status" class="form-control">
                                                        <option value="scheduled" <?= $b['status'] === 'scheduled' ? 'selected' : '' ?>>Scheduled (Pending Preparation)</option>
                                                        <option value="packing" <?= $b['status'] === 'packing' ? 'selected' : '' ?>>Packing (Warehouse Picking in Progress)</option>
                                                        <option value="dispatched" <?= $b['status'] === 'dispatched' ? 'selected' : '' ?>>Dispatched (Fleet Out for Delivery &amp; Notify Buyer)</option>
                                                        <option value="delivered" <?= $b['status'] === 'delivered' ? 'selected' : '' ?>>Delivered (Sync All Merged Orders to Delivered)</option>
                                                    </select>
                                                </div>
                                                <div class="form-group mb-3">
                                                    <label class="font-weight-bold">Fleet Truck Plate / Tracking Ref:</label>
                                                    <input type="text" name="tracking_ref" class="form-control" value="<?= htmlspecialchars($b['tracking_ref'] ?? '') ?>" placeholder="e.g. TRUCK-65C-889.20">
                                                </div>
                                                <div class="p-3 rounded bg-light border small">
                                                    <div class="d-flex justify-content-between mb-1">
                                                        <span>Scheduled Date:</span>
                                                        <strong><?= $b['scheduled_date'] ?></strong>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-1">
                                                        <span>Cut-off Deadline:</span>
                                                        <strong><?= $b['cut_off_time'] ?></strong>
                                                    </div>
                                                    <div class="d-flex justify-content-between">
                                                        <span>Consolidated Orders:</span>
                                                        <strong><?= (int)$b['consolidated_order_count'] ?> (<?= format_vnd($b['total_batch_amount']) ?>)</strong>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px;">
                                                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-primary btn-sm font-weight-bold"><i class="fas fa-save mr-1"></i> Save Dispatch Status</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">No scheduled delivery releases yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Create Standing Agreement Modal -->
<div class="modal fade" id="createAgreementModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius: 12px;">
            <div class="modal-header bg-primary text-white" style="border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-white mb-0"><i class="fas fa-file-signature mr-2"></i> New B2B Standing Supply Agreement</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <form action="standing-agreements.php" method="POST">
                <input type="hidden" name="action" value="create_agreement">
                <div class="modal-body p-4">
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Select Distributor / Partner <span class="text-danger">*</span></label>
                            <select name="user_id" class="form-control" required>
                                <?php foreach ($partnersList as $pl): ?>
                                    <option value="<?= $pl['id'] ?>">
                                        <?= $pl['role'] === 'distributor' ? '[Distributor]' : '[Canteen]' ?> <?= htmlspecialchars($pl['institution_name'] ?: $pl['username']) ?> (#<?= $pl['id'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Contract Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" placeholder="e.g. Q4 Wholesale Beverage & Pantry Supply" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Release Frequency</label>
                            <select name="frequency" class="form-control">
                                <option value="weekly">Weekly</option>
                                <option value="biweekly">Bi-weekly (Every 2 Weeks)</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold text-primary">Approved Credit Line (VND)</label>
                            <input type="number" step="1000000" min="0" name="approved_credit_limit" class="form-control" value="30000000" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Escrow Security Deposit (VND)</label>
                            <input type="number" step="500000" min="0" name="required_deposit" class="form-control" value="0">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Fixed Billing Policy</label>
                            <input type="text" class="form-control bg-light" value="Fixed 30-Day Monthly (Cutoff: 18:00 on the 5th)" readonly>
                        </div>
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Activation Mode</label>
                            <select name="status" class="form-control">
                                <option value="pending_signature">Send E-Contract Offer for Partner Signature (Recommended)</option>
                                <option value="active">Activate Immediately &amp; Schedule 4 Weeks</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold d-block">Fixed Fleet Delivery Days <span class="text-danger">*</span></label>
                        <?php foreach (['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat'] as $dKey => $dLabel): ?>
                        <div class="custom-control custom-checkbox custom-control-inline">
                            <input type="checkbox" class="custom-control-input" id="day_<?= $dKey ?>" name="delivery_days_arr[]" value="<?= $dKey ?>" <?= in_array($dKey, ['mon', 'thu']) ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="day_<?= $dKey ?>"><?= $dLabel ?></label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Contract Start Date</label>
                            <input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Contract End Date</label>
                            <input type="date" name="end_date" class="form-control" value="<?= date('Y-m-d', strtotime('+6 months')) ?>" required>
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label class="font-weight-bold">Logistics / Dock Notes</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Unloading dock hours, cold-chain pallet instructions..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px;">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary font-weight-bold"><i class="fas fa-check mr-1"></i> Create &amp; Generate 4-Week Schedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Standing Agreement Modal -->
<div class="modal fade" id="editAgreementModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius: 12px;">
            <div class="modal-header bg-dark text-white" style="border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-white mb-0"><i class="fas fa-edit mr-2 text-warning"></i> Edit Standing Contract <span id="edit_agr_code"></span></h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <form action="standing-agreements.php" method="POST">
                <input type="hidden" name="action" value="update_agreement">
                <input type="hidden" name="agreement_id" id="edit_agr_id">
                <div class="modal-body p-4">
                    <div class="form-row">
                        <div class="form-group col-md-7">
                            <label class="font-weight-bold">Contract Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="edit_agr_title" class="form-control" required>
                        </div>
                        <div class="form-group col-md-5">
                            <label class="font-weight-bold">Lifecycle Status</label>
                            <select name="status" id="edit_agr_status" class="form-control font-weight-bold">
                                <option value="pending_review">Pending Admin Review</option>
                                <option value="pending_signature">Issue Offer — Awaiting Partner E-Signature</option>
                                <option value="active">Active (Signed &amp; Scheduling Releases)</option>
                                <option value="paused">Paused</option>
                                <option value="completed">Completed</option>
                                <option value="rejected">Rejected / Declined</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold text-primary">Approved Credit Line (VND)</label>
                            <input type="number" step="1000000" min="0" name="approved_credit_limit" id="edit_agr_credit" class="form-control" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Escrow Deposit Required (VND)</label>
                            <input type="number" step="500000" min="0" name="required_deposit" id="edit_agr_deposit" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Billing Policy</label>
                            <input type="text" class="form-control bg-light" value="30-Day (5th 18:00 Cutoff)" readonly>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Frequency</label>
                            <select name="frequency" id="edit_agr_freq" class="form-control">
                                <option value="weekly">Weekly</option>
                                <option value="biweekly">Bi-weekly</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Delivery Days (CSV)</label>
                            <input type="text" name="delivery_days" id="edit_agr_days" class="form-control" placeholder="mon,thu">
                        </div>
                        <div class="form-group col-md-4">
                            <label class="font-weight-bold">Est. Monthly Volume (VND)</label>
                            <input type="number" step="500000" min="0" name="recurring_budget" id="edit_agr_budget" class="form-control">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">Start Date</label>
                            <input type="date" name="start_date" id="edit_agr_start" class="form-control" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label class="font-weight-bold">End Date</label>
                            <input type="date" name="end_date" id="edit_agr_end" class="form-control" required>
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label class="font-weight-bold">Notes</label>
                        <textarea name="notes" id="edit_agr_notes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px;">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary font-weight-bold"><i class="fas fa-save mr-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditAgreementModal(agr) {
    document.getElementById('edit_agr_id').value = agr.id;
    document.getElementById('edit_agr_code').textContent = '#' + agr.agreement_code;
    document.getElementById('edit_agr_title').value = agr.title || '';
    // Default pending_review to pending_signature when Admin opens modal to issue offer quickly
    document.getElementById('edit_agr_status').value = (agr.status === 'pending_review') ? 'pending_signature' : (agr.status || 'active');
    document.getElementById('edit_agr_credit').value = parseFloat(agr.approved_credit_limit || 30000000);
    document.getElementById('edit_agr_deposit').value = parseFloat(agr.required_deposit || 0);
    document.getElementById('edit_agr_freq').value = agr.frequency || 'weekly';
    document.getElementById('edit_agr_days').value = agr.delivery_days || 'mon,thu';
    document.getElementById('edit_agr_start').value = agr.start_date || '';
    document.getElementById('edit_agr_end').value = agr.end_date || '';
    document.getElementById('edit_agr_budget').value = parseFloat(agr.recurring_budget || 0);
    document.getElementById('edit_agr_notes').value = agr.notes || '';
    $('#editAgreementModal').modal('show');
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
