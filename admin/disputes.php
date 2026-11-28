<?php
$page_name  = 'disputes';
$page_title = 'Delivery Disputes & Tickets - Admin Panel';
require_once __DIR__ . '/header.php';

// Status & Search Filter
$filter_status = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');
$where = "WHERE 1=1";
if ($filter_status && in_array($filter_status, ['pending', 'investigating', 'resolved_redeliver', 'resolved_credit', 'rejected'])) {
    $safe_status = $conn->real_escape_string($filter_status);
    $where .= " AND d.status = '$safe_status'";
}
if ($search !== '') {
    $safe_search = $conn->real_escape_string($search);
    $clean_num = ltrim($search, '#0');
    $num_clause = $clean_num !== '' ? "OR d.order_id = '$clean_num' OR d.id = '$clean_num'" : "";
    $where .= " AND (d.order_id LIKE '%$safe_search%' OR d.id LIKE '%$safe_search%' OR u.username LIKE '%$safe_search%' OR u.institution_name LIKE '%$safe_search%' $num_clause)";
}

// Fetch disputes
$query = "
    SELECT d.*, 
           o.total_amount, o.status as order_status, o.payment_method, o.order_type,
           u.username as customer_username, u.email as customer_email, u.institution_name, u.contact_phone
    FROM order_disputes d
    JOIN orders o ON o.id = d.order_id
    JOIN users u ON u.id = d.user_id
    $where
    ORDER BY d.created_at DESC
";
$res = $conn->query($query);
$disputes = [];
if ($res) {
    while ($r = $res->fetch_assoc()) $disputes[] = $r;
}

// Summary counts
$cnt_pending  = (int)($conn->query("SELECT COUNT(*) as c FROM order_disputes WHERE status = 'pending'")->fetch_assoc()['c'] ?? 0);
$cnt_redeliv  = (int)($conn->query("SELECT COUNT(*) as c FROM order_disputes WHERE status = 'resolved_redeliver'")->fetch_assoc()['c'] ?? 0);
$cnt_credit   = (int)($conn->query("SELECT COUNT(*) as c FROM order_disputes WHERE status = 'resolved_credit'")->fetch_assoc()['c'] ?? 0);
$cnt_rejected = (int)($conn->query("SELECT COUNT(*) as c FROM order_disputes WHERE status = 'rejected'")->fetch_assoc()['c'] ?? 0);

$issue_labels = [
    'missing_items' => 'Missing Items / Case Shortage',
    'damaged_goods' => 'Damaged or Dented Goods',
    'wrong_items'   => 'Wrong Items / Packaging Spec',
    'other'         => 'Other Delivery Issue'
];
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap" style="gap: 10px;">
    <div>
        <h2 class="m-0"><i class="fas fa-exclamation-triangle text-warning mr-2"></i> Delivery Disputes &amp; Claims Management</h2>
        <p class="text-muted small m-0">Review shortage/damage reports, inspect co-signed delivery manifests, and approve redelivery or credit deductions.</p>
    </div>
    <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
        <a href="?status=pending" class="btn btn-sm btn-outline-warning text-dark <?= $filter_status === 'pending' ? 'active font-weight-bold' : '' ?>">
            <i class="fas fa-clock mr-1"></i> Pending (<?= $cnt_pending ?>)
        </a>
        <a href="?status=resolved_redeliver" class="btn btn-sm btn-outline-info <?= $filter_status === 'resolved_redeliver' ? 'active font-weight-bold' : '' ?>">
            <i class="fas fa-truck mr-1"></i> Redelivered (<?= $cnt_redeliv ?>)
        </a>
        <a href="?status=resolved_credit" class="btn btn-sm btn-outline-success <?= $filter_status === 'resolved_credit' ? 'active font-weight-bold' : '' ?>">
            <i class="fas fa-coins mr-1"></i> Credit Deducted (<?= $cnt_credit ?>)
        </a>
        <a href="disputes.php" class="btn btn-sm btn-light border">
            <i class="fas fa-list mr-1"></i> All
        </a>

        <form class="form-inline ml-2" method="GET" action="">
            <?php if($filter_status): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($filter_status) ?>">
            <?php endif; ?>
            <div class="input-group">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search Order ID / Customer..." value="<?= htmlspecialchars($search) ?>" style="min-width: 200px;">
                <div class="input-group-append">
                    <button class="btn btn-sm btn-secondary" type="submit"><i class="fas fa-search"></i></button>
                    <?php if($search || $filter_status): ?>
                        <a href="disputes.php" class="btn btn-sm btn-light border"><i class="fas fa-times"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h5 class="m-0 font-weight-bold text-dark">
            <i class="fas fa-clipboard-list mr-2 text-primary"></i> Dispute Tickets (<?= count($disputes) ?>)
        </h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="bg-light">
                    <tr>
                        <th style="width: 110px;">Ticket ID</th>
                        <th style="width: 100px;">Order</th>
                        <th>Customer / Canteen</th>
                        <th>Issue Type</th>
                        <th style="width: 120px;" class="text-center">Evidence</th>
                        <th style="width: 150px;">Status</th>
                        <th>Submitted</th>
                        <th style="width: 140px;" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($disputes)): ?>
                        <tr><td colspan="8" class="text-center py-5 text-muted"><i class="fas fa-check-circle text-success fa-2x mb-2 d-block"></i> No dispute tickets require attention at this time.</td></tr>
                    <?php else: foreach ($disputes as $d): ?>
                        <?php 
                            $c_name = $d['institution_name'] ?: $d['customer_username'];
                            $badge_class = 'secondary';
                            $status_title = 'Pending';
                            if ($d['status'] === 'pending') { $badge_class = 'warning text-dark'; $status_title = 'Pending Review'; }
                            elseif ($d['status'] === 'resolved_redeliver') { $badge_class = 'info'; $status_title = 'Redelivery Approved'; }
                            elseif ($d['status'] === 'resolved_credit') { $badge_class = 'success'; $status_title = 'Credit Deducted'; }
                            elseif ($d['status'] === 'rejected') { $badge_class = 'danger'; $status_title = 'Rejected'; }
                        ?>
                        <tr>
                            <td>
                                <strong>#DISP-<?= str_pad($d['id'], 4, '0', STR_PAD_LEFT) ?></strong>
                            </td>
                            <td>
                                <a href="orders.php?search=<?= $d['order_id'] ?>" target="_blank" class="font-weight-bold text-primary">
                                    #<?= str_pad($d['order_id'], 5, '0', STR_PAD_LEFT) ?> <i class="fas fa-external-link-alt small"></i>
                                </a>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($c_name) ?></strong><br>
                                <small class="text-muted"><i class="fas fa-phone mr-1"></i><?= htmlspecialchars($d['contact_phone'] ?: 'N/A') ?></small>
                            </td>
                            <td>
                                <span class="badge badge-light border text-dark font-weight-bold">
                                    <?= htmlspecialchars($issue_labels[$d['issue_type']] ?? $d['issue_type']) ?>
                                </span>
                                <div class="small text-muted text-truncate mt-1" style="max-width: 250px;" title="<?= htmlspecialchars($d['details']) ?>">
                                    <?= htmlspecialchars(mb_strimwidth($d['details'], 0, 50, '...')) ?>
                                </div>
                            </td>
                            <td class="text-center">
                                <?php if (!empty($d['evidence_image'])): ?>
                                    <a href="<?= BASE_URL ?>/<?= htmlspecialchars($d['evidence_image']) ?>" target="_blank" title="Click to inspect delivery slip / photo evidence">
                                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($d['evidence_image']) ?>" 
                                             class="rounded border shadow-sm" 
                                             style="width: 50px; height: 50px; object-fit: cover;" 
                                             alt="Evidence">
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small">No photo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-<?= $badge_class ?> px-2 py-1">
                                    <?= $status_title ?>
                                </span>
                                <?php if ($d['status'] === 'resolved_credit' && $d['deduction_amount'] > 0): ?>
                                    <small class="d-block text-success font-weight-bold mt-1">-<?= format_vnd($d['deduction_amount']) ?></small>
                                <?php elseif ($d['status'] === 'resolved_redeliver' && $d['redelivery_date']): ?>
                                    <small class="d-block text-info font-weight-bold mt-1">Dispatch: <?= date('d/m/Y', strtotime($d['redelivery_date'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <small class="text-muted"><?= date('d/m/Y H:i', strtotime($d['created_at'])) ?></small>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-admin font-weight-bold" onclick="openDisputeModal(<?= $d['id'] ?>)">
                                    <i class="fas fa-gavel mr-1"></i> <?= $d['status'] === 'pending' ? 'Resolve' : 'Review' ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Resolve Ticket Modal -->
<div class="modal fade" id="resolveDisputeModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title font-weight-bold">
                    <i class="fas fa-balance-scale mr-2 text-warning"></i> Assess &amp; Resolve Dispute Ticket <span id="disp-code"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="disputeModalLoading" style="display:none;">
                <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-3x text-muted"></i></div>
            </div>
            <form id="resolveDisputeForm">
                <input type="hidden" name="action" value="resolve_dispute">
                <input type="hidden" name="dispute_id" id="form_dispute_id">
                
                <div class="modal-body" id="disputeModalContent">
                    <!-- Loaded dynamically via AJAX -->
                </div>
                <div class="modal-footer bg-light" id="disputeModalFooter">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success font-weight-bold" id="btn-submit-resolution">
                        <i class="fas fa-check-circle mr-1"></i> Confirm Resolution
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openDisputeModal(id) {
    $('#form_dispute_id').val(id);
    $('#disp-code').text('#DISP-' + String(id).padStart(4, '0'));
    $('#disputeModalLoading').show();
    $('#disputeModalContent').hide();
    $('#disputeModalFooter').hide();
    $('#resolveDisputeModal').modal('show');

    $.get('../app/handlers/admin_disputes.php', { action: 'get_dispute', id: id }, function(res) {
        $('#disputeModalLoading').hide();
        try {
            var data = (typeof res === 'object') ? res : JSON.parse(res);
            if (data.status === 'success') {
                renderDisputeDetail(data.data);
                $('#disputeModalContent').show();
                if (data.data.status === 'pending') {
                    $('#disputeModalFooter').show();
                } else {
                    $('#disputeModalFooter').hide();
                }
            } else {
                $('#disputeModalContent').html('<div class="alert alert-danger">' + data.message + '</div>').show();
            }
        } catch(e) {
            $('#disputeModalContent').html('<div class="alert alert-danger">Invalid server response.</div>').show();
        }
    });
}

function renderDisputeDetail(d) {
    var isPending = (d.status === 'pending');
    var html = '';

    // Customer & Order Header Card
    html += '<div class="row mb-3">';
    html += '<div class="col-md-6">';
    html += '<div class="p-3 rounded bg-light border h-100">';
    html += '<h6 class="font-weight-bold text-dark mb-2"><i class="fas fa-user-circle mr-1 text-primary"></i> Customer</h6>';
    html += '<div><strong>' + (d.institution_name ? (d.institution_name + ' (' + d.customer_username + ')') : d.customer_username) + '</strong></div>';
    html += '<div class="small text-muted">Email: ' + (d.customer_email || 'N/A') + ' | Phone: ' + (d.contact_phone || 'N/A') + '</div>';
    html += '<div class="small text-danger font-weight-bold mt-1">Current Trade Debt: ' + parseFloat(d.current_debt || 0).toLocaleString('vi-VN') + ' ₫</div>';
    html += '</div></div>';

    html += '<div class="col-md-6">';
    html += '<div class="p-3 rounded bg-light border h-100">';
    html += '<h6 class="font-weight-bold text-dark mb-2"><i class="fas fa-shopping-bag mr-1 text-info"></i> Order Summary</h6>';
    html += '<div>Order ID: <strong>#' + String(d.order_id).padStart(5, '0') + '</strong> | Total: <strong class="text-danger">' + parseFloat(d.total_amount).toLocaleString('vi-VN') + ' ₫</strong></div>';
    html += '<div class="small text-muted">Ship to: ' + (d.shipping_address || 'Canteen Premises') + '</div>';
    html += '<div class="small text-muted mt-1">Fulfillment: ' + (d.batch_id ? '<span class="badge badge-info">B2B Fleet Batch</span>' : '<span class="badge badge-secondary">Standard / GHN</span>') + '</div>';
    html += '</div></div></div>';

    // Issue Description & Evidence Image
    html += '<div class="card border-warning mb-3">';
    html += '<div class="card-header bg-warning text-dark font-weight-bold py-2">';
    html += '<i class="fas fa-exclamation-triangle mr-1"></i> Customer Claim Details (Submitted ' + new Date(d.created_at).toLocaleString('en-GB') + ')';
    html += '</div>';
    html += '<div class="card-body">';
    html += '<p class="mb-2"><strong>Issue Category:</strong> <span class="badge badge-dark">' + d.issue_type + '</span></p>';
    html += '<div class="p-3 rounded bg-light border mb-3 font-italic" style="white-space: pre-line;">' + d.details + '</div>';
    
    if (d.evidence_image) {
        html += '<div>';
        html += '<label class="font-weight-bold d-block"><i class="fas fa-camera mr-1 text-primary"></i> Photo Evidence / Co-signed Delivery Slip:</label>';
        html += '<a href="<?= BASE_URL ?>/' + d.evidence_image + '" target="_blank">';
        html += '<img src="<?= BASE_URL ?>/' + d.evidence_image + '" class="img-thumbnail" style="max-height: 180px; cursor: zoom-in;" title="Click to open full size">';
        html += '</a>';
        html += '<small class="text-muted d-block mt-1">Click image to enlarge and inspect driver signature / seal condition.</small>';
        html += '</div>';
    } else {
        html += '<div class="text-muted small"><i class="fas fa-info-circle mr-1"></i> Customer did not attach photo evidence.</div>';
    }
    html += '</div></div>';

    // Resolution section
    if (isPending) {
        html += '<div class="border rounded p-3 bg-white">';
        html += '<h6 class="font-weight-bold text-success mb-3"><i class="fas fa-gavel mr-1"></i> Select Resolution Action</h6>';
        
        html += '<div class="form-group">';
        html += '<div class="custom-control custom-radio mb-2">';
        html += '<input type="radio" id="act_redeliver" name="action_type" value="redeliver" class="custom-control-input" checked onchange="toggleActionFields(this.value)">';
        html += '<label class="custom-control-label font-weight-bold text-info" for="act_redeliver">Option 1: Approve REDELIVERY on Next Fleet Dispatch</label>';
        html += '<div class="text-muted small ml-4">Warehouse dispatch will load the missing/replacement cases onto the next scheduled delivery run.</div>';
        html += '</div>';

        html += '<div class="custom-control custom-radio mb-2">';
        html += '<input type="radio" id="act_credit" name="action_type" value="credit_deduction" class="custom-control-input" onchange="toggleActionFields(this.value)">';
        html += '<label class="custom-control-label font-weight-bold text-success" for="act_credit">Option 2: Approve DIRECT CREDIT DEDUCTION (Credit Note)</label>';
        html += '<div class="text-muted small ml-4">Automatically deduct the value of missing/damaged goods from the customer\'s 30-Day Monthly trade debt balance (Cutoff: 18:00 on the 5th).</div>';
        html += '</div>';

        html += '<div class="custom-control custom-radio mb-2">';
        html += '<input type="radio" id="act_reject" name="action_type" value="rejected" class="custom-control-input" onchange="toggleActionFields(this.value)">';
        html += '<label class="custom-control-label font-weight-bold text-danger" for="act_reject">Option 3: REJECT CLAIM</label>';
        html += '<div class="text-muted small ml-4">Full shipment verified via warehouse packing CCTV and signed delivery manifest.</div>';
        html += '</div>';
        html += '</div>';

        // Redelivery date input
        html += '<div id="wrap_redeliver" class="form-group">';
        html += '<label class="font-weight-bold small">Scheduled Redelivery Date <span class="text-danger">*</span></label>';
        var tomorrow = new Date(); tomorrow.setDate(tomorrow.getDate() + 1);
        var tomorrowStr = tomorrow.toISOString().split('T')[0];
        html += '<input type="date" name="redelivery_date" class="form-control form-control-sm" value="' + tomorrowStr + '">';
        html += '</div>';

        // Credit deduction input
        html += '<div id="wrap_credit" class="form-group" style="display:none;">';
        html += '<label class="font-weight-bold small text-success">Credit Deduction Amount (VND) <span class="text-danger">*</span></label>';
        html += '<input type="number" name="deduction_amount" class="form-control form-control-sm" placeholder="e.g. 225000" min="1000">';
        html += '<small class="text-muted">This amount will be deducted directly from the customer\'s current trade debt.</small>';
        html += '</div>';

        // Note
        html += '<div class="form-group mb-0">';
        html += '<label class="font-weight-bold small">Resolution Note to Customer</label>';
        html += '<textarea name="resolution_note" class="form-control form-control-sm" rows="2" placeholder="Enter confirmation note or explanation for the buyer..."></textarea>';
        html += '</div>';
        html += '</div>';
    } else {
        // Already resolved
        html += '<div class="alert alert-secondary p-3 mb-0">';
        html += '<h6 class="font-weight-bold text-dark"><i class="fas fa-check-circle text-success mr-1"></i> Ticket Resolved</h6>';
        html += '<p class="mb-1"><strong>Action Taken:</strong> ' + d.resolution_action + '</p>';
        if (d.deduction_amount > 0) {
            html += '<p class="mb-1"><strong>Deducted Amount:</strong> <span class="text-success font-weight-bold">' + parseFloat(d.deduction_amount).toLocaleString('vi-VN') + ' ₫</span></p>';
        }
        if (d.redelivery_date) {
            html += '<p class="mb-1"><strong>Redelivery Date:</strong> ' + d.redelivery_date + '</p>';
        }
        html += '<p class="mb-0"><strong>Resolution Note:</strong> ' + (d.resolution_note || 'None') + '</p>';
        html += '<small class="text-muted d-block mt-2">Resolved at: ' + (d.resolved_at ? new Date(d.resolved_at).toLocaleString('en-GB') : 'N/A') + '</small>';
        html += '</div>';
    }

    $('#disputeModalContent').html(html);
}

function toggleActionFields(val) {
    if (val === 'redeliver') {
        $('#wrap_redeliver').show();
        $('#wrap_credit').hide();
    } else if (val === 'credit_deduction') {
        $('#wrap_redeliver').hide();
        $('#wrap_credit').show();
    } else {
        $('#wrap_redeliver').hide();
        $('#wrap_credit').hide();
    }
}

$('#resolveDisputeForm').on('submit', function(e) {
    e.preventDefault();
    var $btn = $('#btn-submit-resolution');
    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Processing...');

    $.post('../app/handlers/admin_disputes.php', $(this).serialize(), function(res) {
        try {
            var data = (typeof res === 'object') ? res : JSON.parse(res);
            if (data.status === 'success') {
                $('#disputeModalContent').prepend('<div class="alert alert-success font-weight-bold"><i class="fas fa-check-circle mr-1"></i> ' + data.message + '</div>');
                setTimeout(function() {
                    $('#resolveDisputeModal').modal('hide');
                    location.reload();
                }, 700);
            } else {
                alert('Error: ' + data.message);
                $btn.prop('disabled', false).html('<i class="fas fa-check-circle mr-1"></i> Confirm Resolution');
            }
        } catch(e) {
            alert('System response error.');
            $btn.prop('disabled', false).html('<i class="fas fa-check-circle mr-1"></i> Confirm Resolution');
        }
    });
});

$(document).ready(function() {
    var urlParams = new URLSearchParams(window.location.search);
    var targetId = urlParams.get('id');
    <?php if (count($disputes) === 1 && $search !== '' && $disputes[0]['status'] === 'pending'): ?>
        if (!targetId) targetId = <?= (int)$disputes[0]['id'] ?>;
    <?php endif; ?>
    if (targetId) {
        openDisputeModal(targetId);
    }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
