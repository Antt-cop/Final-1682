<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once ROOT_PATH . '/app/config/db_connect.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = 'Please login to checkout.';
    header("Location: " . BASE_URL . "/public/login.php");
    exit;
}

$conn = getDbConnection();

require_once ROOT_PATH . '/app/services/CreditManagementService.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';

// Fetch Cart Products for Summary using packaging helper
$resolved_cart = resolve_cart_items($_SESSION['cart'] ?? [], $conn);

// Guard: Disallow checkout if any item exceeds warehouse stock or is invalid
if (!empty($resolved_cart['has_stock_error'])) {
    $err_str = !empty($resolved_cart['stock_error_messages']) 
        ? implode(' ', $resolved_cart['stock_error_messages']) 
        : 'One or more items in your cart exceed available warehouse stock.';
    $_SESSION['error'] = 'Cannot proceed to checkout: ' . $err_str . ' Please adjust your cart quantities.';
    header("Location: " . BASE_URL . "/public/cart.php");
    exit;
}

$cart_items    = $resolved_cart['items'];
$sub_total     = $resolved_cart['sub_total'];
$bulk_discount = $resolved_cart['bulk_discount'];
$grand_total   = $resolved_cart['grand_total'];
$max_cod_value = 5000000;
$is_cod_allowed = ($grand_total <= $max_cod_value);

// B2B Institutional Supply & Credit Evaluation
$creditService = new CreditManagementService($conn);
$standingService = new StandingAgreementService($conn);
$userId = (int)$_SESSION['user_id'];
$creditProfile = $creditService->getCreditProfile($userId);
$candidateBatch = $standingService->getNextConsolidationBatch($userId);
$creditEval = $creditService->evaluateOrderCredit($userId, $grand_total);
$hasB2BCredit = ($creditProfile && ($creditProfile['credit_limit'] > 0 || $candidateBatch !== null));

$page_name = 'checkout';
$page_title = 'Checkout - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>Checkout</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Store</a></li>
                        <li class="breadcrumb-item active">Checkout</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start Cart  -->
    <div class="cart-box-main">
        <div class="container">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                </div>
                <div class="text-center my-5">
                    <a href="<?= BASE_URL ?>/index.php" class="btn hvr-hover text-white">Continue Shopping</a>
                </div>
            <?php elseif (empty($cart_items)): ?>
                <div class="alert alert-warning">
                    Your cart is empty.
                </div>
                <div class="text-center my-5">
                    <a href="<?= BASE_URL ?>/index.php" class="btn hvr-hover text-white">Back to Store</a>
                </div>
            <?php else: ?>
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger">
                        <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <form action="<?= BASE_URL ?>/app/handlers/process_checkout.php" method="POST">
                    <div class="row">
                        <div class="col-sm-6 col-lg-6 mb-3">
                            <div class="checkout-address">
                                <div class="title-left">
                                    <h3>Delivery Address</h3>
                                </div>
                                <div class="mb-3">
                                    <label for="address">Street Address (House number, Street) *</label>
                                    <input type="text" class="form-control" id="address" name="address" placeholder="Enter delivery address" required>
                                    <div class="invalid-feedback"> Please enter your delivery address. </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label for="province">Province / City *</label>
                                        <select class="wide w-100" id="province" name="province" required>
                                            <option value="" data-display="Select">Loading...</option>
                                        </select>
                                        <div class="invalid-feedback"> Please select a Province/City. </div>
                                    </div>
                                    <div class="col-md-12 mb-3">
                                        <label for="district">District *</label>
                                        <select class="wide w-100" id="district" name="district" required disabled>
                                            <option value="" data-display="Select">Select District...</option>
                                        </select>
                                        <div class="invalid-feedback"> Please select a District. </div>
                                    </div>
                                    <div class="col-md-12 mb-3">
                                        <label for="ward">Ward / Commune *</label>
                                        <select class="wide w-100" id="ward" name="ward" required disabled>
                                            <option value="" data-display="Select">Select Ward...</option>
                                        </select>
                                        <div class="invalid-feedback"> Please select a Ward. </div>
                                    </div>
                                </div>

                                <?php if ($hasB2BCredit): ?>
                                <hr class="mb-4">
                                <div class="card mb-4 border-0 shadow-sm" style="border-radius: 12px; background: #f8fafc; border: 1px solid #cbd5e1 !important;">
                                    <div class="card-header bg-white d-flex align-items-center justify-content-between py-3" style="border-bottom: 1px solid #e2e8f0; border-radius: 12px 12px 0 0;">
                                        <div>
                                            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-boxes text-primary mr-2"></i> B2B Institutional Fulfillment Mode</h5>
                                            <small class="text-muted"><?= htmlspecialchars($creditProfile['institution_name']) ?></small>
                                        </div>
                                        <span class="badge badge-primary px-2 py-1"><i class="fas fa-certificate mr-1"></i> Standing Partner</span>
                                    </div>
                                    <div class="card-body p-3">
                                        <!-- Mode 1: Standard Wholesale -->
                                        <div class="custom-control custom-radio mb-3 p-3 rounded bg-white border">
                                            <input id="fulfillment_standard" name="fulfillment_mode" value="standard" type="radio" class="custom-control-input fulfillment-radio" <?= !$candidateBatch ? 'checked' : '' ?>>
                                            <label class="custom-control-label font-weight-bold d-flex align-items-center" for="fulfillment_standard">
                                                <i class="fas fa-truck text-secondary mr-2"></i> Standard Wholesale Delivery
                                            </label>
                                            <small class="text-muted d-block ml-4 mt-1">Independent courier dispatch via GHN Logistics with standard shipping fee.</small>
                                        </div>

                                        <!-- Mode 2: Consolidate with Next Batch (If available) -->
                                        <?php if ($candidateBatch): ?>
                                        <div class="custom-control custom-radio mb-3 p-3 rounded bg-white border border-success" style="border-left-width: 4px !important;">
                                            <input id="fulfillment_batch" name="fulfillment_mode" value="batch_consolidation" type="radio" class="custom-control-input fulfillment-radio" data-batch-id="<?= $candidateBatch['id'] ?>" checked>
                                            <label class="custom-control-label font-weight-bold d-flex align-items-center text-success" for="fulfillment_batch">
                                                <i class="fas fa-calendar-check mr-2"></i> Consolidate with Upcoming Batch #<?= htmlspecialchars($candidateBatch['batch_code']) ?>
                                                <span class="badge badge-success ml-2">FREE Delivery</span>
                                            </label>
                                            <small class="text-muted d-block ml-4 mt-1">
                                                Merge this order into your scheduled delivery release on <strong><?= date('l, M d, Y', strtotime($candidateBatch['scheduled_date'])) ?></strong>.
                                                <span class="text-danger font-weight-bold ml-1">(Cut-off: <?= date('M d, H:i', strtotime($candidateBatch['cut_off_time'])) ?>)</span>
                                            </small>
                                            <input type="hidden" name="batch_id" value="<?= $candidateBatch['id'] ?>">
                                        </div>
                                        <?php endif; ?>

                                        <!-- Mode 3: Urgent Ad-hoc Restock (Deferred Settlement) -->
                                        <div class="custom-control custom-radio p-3 rounded bg-white border border-warning" style="border-left-width: 4px !important;">
                                            <input id="fulfillment_urgent" name="fulfillment_mode" value="urgent_ad_hoc" type="radio" class="custom-control-input fulfillment-radio">
                                            <label class="custom-control-label font-weight-bold d-flex align-items-center text-dark" for="fulfillment_urgent">
                                                <i class="fas fa-bolt text-warning mr-2"></i> Urgent B2B Restock (Priority Dispatch & Trade Credit)
                                                <span class="badge badge-warning text-dark ml-2">Deferred Payment</span>
                                            </label>
                                            <small class="text-muted d-block ml-4 mt-1">
                                                Immediate priority warehouse picking and dispatch. Charge unsettled balance to your monthly <strong>Statement of Account (Due 18:00 on the 5th of every month)</strong>.
                                            </small>
                                            <div class="alert alert-info py-2 px-3 mt-2 mb-0 small ml-4">
                                                <i class="fas fa-info-circle mr-1"></i> Available Credit: <strong><?= format_vnd($creditProfile['available_credit']) ?></strong> / Credit Line: <?= format_vnd($creditProfile['credit_limit']) ?>
                                                <?php if ($creditEval['status'] === 'CREDIT_HOLD_OVERDUE'): ?>
                                                    <div class="text-danger mt-1"><i class="fas fa-ban mr-1"></i> <strong>Credit Hold:</strong> Overdue monthly SOA (past 18:00 on the 5th). Settle in My Account to unlock deferred credit.</div>
                                                <?php elseif ($creditEval['status'] === 'APPROVED_ON_CREDIT'): ?>
                                                    <div class="text-success mt-1"><i class="fas fa-check-circle mr-1"></i> <strong>100% Approved on 30-Day Credit:</strong> Payable by 18:00 on the 5th of next month.</div>
                                                <?php else: ?>
                                                    <div class="text-warning mt-1"><i class="fas fa-exclamation-circle mr-1"></i> <strong>Over-limit Notice:</strong> Security down-payment (<?= format_vnd($creditEval['required_deposit']) ?>) required upfront; remainder billed on the 5th at 18:00.</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <hr class="mb-4">
                                <div class="title"> <span>Payment Method</span> </div>
                                <div class="d-block my-3">
                                    <?php if ($hasB2BCredit && $creditProfile['credit_limit'] > 0): ?>
                                    <?php if ($creditEval['status'] === 'CREDIT_HOLD_OVERDUE'): ?>
                                    <div class="alert alert-danger mb-3 p-3 rounded border-danger">
                                        <h6 class="font-weight-bold mb-1"><i class="fas fa-lock mr-1"></i> B2B Trade Credit Temporarily on Hold</h6>
                                        <small class="d-block"><?= htmlspecialchars($creditEval['message']) ?> <a href="<?= BASE_URL ?>/public/my-account.php" class="font-weight-bold text-danger"><u>Go to My Account SOA</u></a></small>
                                    </div>
                                    <?php elseif ($creditEval['status'] === 'APPROVED_ON_CREDIT'): ?>
                                    <div id="b2b-credit-option" class="custom-control custom-radio mb-3 p-3 rounded border" style="background: #eff6ff; border-color: #93c5fd !important;">
                                        <input id="b2b_credit" name="paymentMethod" value="b2b_credit" type="radio" class="custom-control-input">
                                        <label class="custom-control-label font-weight-bold d-flex align-items-center" for="b2b_credit">
                                            <i class="fas fa-file-invoice-dollar text-primary mr-2 fa-lg"></i>
                                            <span style="color: #1d4ed8;">Institutional Trade Credit (30-Day Cycle &bull; Due 18:00 on the 5th)</span>
                                            <span class="badge badge-primary ml-2" style="font-size: 10px;">Net-30 Fixed</span>
                                        </label>
                                        <small class="text-muted d-block ml-4 mt-1">
                                            Zero upfront payment today. Consolidated into your monthly Statement of Account, payable by <strong>18:00 on the 5th of next month</strong> (Available: <strong><?= format_vnd($creditProfile['available_credit']) ?></strong>).
                                        </small>
                                    </div>
                                    <?php else: ?>
                                    <div id="b2b-deposit-momo-option" class="custom-control custom-radio mb-3 p-3 rounded border" style="background: #fffbeb; border-color: #fcd34d !important;">
                                        <input id="b2b_deposit_momo" name="paymentMethod" value="b2b_deposit_momo" type="radio" class="custom-control-input">
                                        <label class="custom-control-label font-weight-bold d-flex align-items-center" for="b2b_deposit_momo">
                                            <i class="fas fa-shield-alt text-warning mr-2 fa-lg"></i>
                                            <span style="color: #92400e;">B2B Credit + Security Deposit via MoMo (Pay <?= format_vnd($creditEval['required_deposit']) ?> now)</span>
                                            <span class="badge badge-warning text-dark ml-2" style="font-size: 10px;">Split Credit</span>
                                        </label>
                                        <small class="text-muted d-block ml-4 mt-1">
                                            Order exceeds available credit (<?= format_vnd($creditProfile['available_credit']) ?>). Pay <strong><?= format_vnd($creditEval['required_deposit']) ?></strong> upfront via MoMo and defer the remaining <strong><?= format_vnd($creditEval['deferred_amount']) ?></strong> to your next SOA.
                                        </small>
                                    </div>
                                    <div id="b2b-deposit-vnpay-option" class="custom-control custom-radio mb-3 p-3 rounded border" style="background: #fffbeb; border-color: #fcd34d !important;">
                                        <input id="b2b_deposit_vnpay" name="paymentMethod" value="b2b_deposit_vnpay" type="radio" class="custom-control-input">
                                        <label class="custom-control-label font-weight-bold d-flex align-items-center" for="b2b_deposit_vnpay">
                                            <i class="fas fa-university text-primary mr-2 fa-lg"></i>
                                            <span style="color: #1e40af;">B2B Credit + Security Deposit via VNPAY (Pay <?= format_vnd($creditEval['required_deposit']) ?> now)</span>
                                            <span class="badge badge-primary ml-2" style="font-size: 10px;">Split Credit</span>
                                        </label>
                                        <small class="text-muted d-block ml-4 mt-1">
                                            Pay <strong><?= format_vnd($creditEval['required_deposit']) ?></strong> security down-payment via VNPAY and defer <strong><?= format_vnd($creditEval['deferred_amount']) ?></strong> to your next SOA.
                                        </small>
                                    </div>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                    <div class="custom-control custom-radio mb-3 p-3 rounded border" style="background: <?= $is_cod_allowed ? '#fafbfc' : '#f8f9fa' ?>; border-color: #e2e8f0 !important;">
                                        <input id="cod" name="paymentMethod" value="cod" type="radio" class="custom-control-input" <?= $is_cod_allowed ? 'checked' : 'disabled' ?> required>
                                        <label class="custom-control-label font-weight-bold d-flex align-items-center" for="cod">
                                            <i class="fas fa-money-bill-wave text-success mr-2 fa-lg"></i>
                                            <span>Cash on Delivery (COD)</span>
                                            <span class="badge badge-secondary ml-2" style="font-size:11px;">Max 5,000,000 VND</span>
                                        </label>
                                        <small class="text-muted d-block ml-4 mt-1">Pay with cash upon receiving goods at your canteen or facility.</small>
                                        <div id="cod-limit-alert" class="alert alert-warning py-1 px-2 mt-2 mb-0 small ml-4 <?= $is_cod_allowed ? 'd-none' : '' ?>">
                                            <i class="fas fa-exclamation-triangle mr-1"></i> <strong>Wholesale COD Policy:</strong> Orders exceeding 5,000,000 VND do not qualify for COD. Please select MoMo or contact hotline for bank wire transfer.
                                        </div>
                                    </div>

                                    <div class="custom-control custom-radio mb-3 p-3 rounded border" style="background: #f0f7ff; border-color: #bae0ff !important;">
                                        <input id="vnpay" name="paymentMethod" value="vnpay" type="radio" class="custom-control-input" required>
                                        <label class="custom-control-label font-weight-bold d-flex align-items-center" for="vnpay">
                                            <span style="display:inline-flex; width:26px; height:26px; border-radius:6px; background:#005baa; color:#fff; align-items:center; justify-content:center; font-weight:900; font-size:9px; margin-right:8px; box-shadow: 0 2px 4px rgba(0,91,170,0.3);">VNPAY</span>
                                            <span style="color: #005baa;">VNPAY Payment Gateway (ATM Napas / VNPAY-QR / Visa)</span>
                                            <span class="badge badge-primary ml-2" style="font-size: 10px; background:#005baa;"><i class="fas fa-shield-alt"></i> Official Sandbox</span>
                                        </label>
                                        <small class="text-muted d-block ml-4 mt-1">Pay via VNPAY Sandbox with 40+ domestic ATM cards (NCB test card) or scan VNPAY-QR.</small>
                                    </div>

                                    <div class="custom-control custom-radio p-3 rounded border" style="background: #fdf2f8; border-color: #fbcfe8 !important;">
                                        <input id="momo" name="paymentMethod" value="momo" type="radio" class="custom-control-input" <?= !$is_cod_allowed ? 'checked' : '' ?> required>
                                        <label class="custom-control-label font-weight-bold d-flex align-items-center" for="momo">
                                            <span style="display:inline-flex; width:26px; height:26px; border-radius:6px; background:#a50064; color:#fff; align-items:center; justify-content:center; font-weight:900; font-size:11px; margin-right:8px; box-shadow: 0 2px 4px rgba(165,0,100,0.3);">MoMo</span>
                                            <span style="color: #a50064;">MoMo E-Wallet (QR Code / ATM Napas / Visa)</span>
                                            <span class="badge badge-warning text-dark ml-2" style="font-size: 10px;"><i class="fas fa-bolt"></i> Sandbox Instant Pay</span>
                                        </label>
                                        <small class="text-muted d-block ml-4 mt-1">Instant QR Code payment via MoMo E-Wallet or simulated ATM / Visa test cards.</small>
                                    </div>
                                </div>
                                <hr class="mb-1">
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-6 mb-3">
                            <div class="row">
                                <div class="col-md-12 col-lg-12">
                                    <div class="odr-box">
                                        <div class="title-left">
                                            <h3>Your Cart</h3>
                                        </div>
                                        <div class="rounded p-2 bg-light">
                                            <?php foreach ($cart_items as $item): ?>
                                                <div class="media mb-2 border-bottom">
                                                    <div class="media-body"> 
                                                        <a href="<?= BASE_URL ?>/public/shop-detail.php?id=<?= $item['id'] ?>" class="font-weight-bold"> <?= htmlspecialchars($item['name']) ?></a>
                                                        <span class="badge badge-info ml-1"><?= htmlspecialchars($item['unit_label']) ?></span>
                                                        <div class="small text-muted mt-1">Unit Price: <?= format_vnd($item['unit_price']) ?> <span class="mx-2">|</span> Qty: <?= $item['cart_qty'] ?> <?= htmlspecialchars($item['unit_name']) ?> <span class="mx-2">|</span> Total: <?= format_vnd($item['final_total']) ?></div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-12 col-lg-12">
                                    <div class="order-box">
                                        <div class="title-left">
                                            <h3>Order Summary</h3>
                                        </div>
                                        <div class="d-flex">
                                            <h4>Sub Total</h4>
                                            <div class="ml-auto font-weight-bold"><?= format_vnd($sub_total) ?></div>
                                        </div>
                                        <div class="d-flex text-success">
                                            <h4>Bulk Discount</h4>
                                            <div class="ml-auto font-weight-bold">-<?= format_vnd($bulk_discount) ?></div>
                                        </div>
                                        <div class="d-flex text-info">
                                            <h4>Shipping Fee (GHN)</h4>
                                            <div class="ml-auto font-weight-bold" id="shipping-fee">Calculating...</div>
                                        </div>
                                        <hr>
                                        <div class="d-flex gr-total">
                                            <h5>Grand Total</h5>
                                            <div class="ml-auto h5" id="grand-total" data-subtotal="<?= $grand_total ?>"><?= format_vnd($grand_total) ?></div>
                                        </div>
                                        <hr>
                                    </div>
                                </div>
                                <div class="col-12 d-flex shopping-box">
                                    <input type="hidden" name="province_name" id="province_name">
                                    <input type="hidden" name="district_name" id="district_name">
                                    <input type="hidden" name="ward_name" id="ward_name">
                                    <input type="hidden" name="to_district_id" id="to_district_id">
                                    <input type="hidden" name="to_ward_code" id="to_ward_code">
                                    <input type="hidden" name="shipping_fee" id="shipping_fee_input" value="0">
                                    <button type="submit" class="ml-auto btn hvr-hover text-white">Confirm Order</button> 
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <!-- End Cart -->

<?php
include INCLUDES_PATH . '/footer.php';
?>
<script>
$(document).ready(function() {
    const formatCurrency = (amount) => {
        return amount.toLocaleString('vi-VN', {style : 'currency', currency : 'VND'});
    };

    // Scope locked to Can Tho City (Single Central Warehouse — GHN ProvinceID 220)
    const CAN_THO_PROVINCE_ID = 220;
    $.get('<?= BASE_URL ?>/app/ajax/get_ghn_address.php?action=province', function(response) {
        let select = $('#province');
        select.empty();
        let canThoItem = null;
        if (response.code === 200 && response.data) {
            canThoItem = response.data.find(function(item) {
                return parseInt(item.ProvinceID, 10) === CAN_THO_PROVINCE_ID || /cần thơ|can tho/i.test(item.ProvinceName || '');
            });
        }
        let pid = canThoItem ? canThoItem.ProvinceID : CAN_THO_PROVINCE_ID;
        let pname = canThoItem ? canThoItem.ProvinceName : 'Cần Thơ';
        select.append('<option value="' + pid + '" selected>' + pname + ' (Service Area)</option>');
        $('#province_name').val(pname);
        if ($.fn.niceSelect) select.niceSelect('update');
        // Auto-load Can Tho districts immediately
        select.trigger('change');
    }, 'json').fail(function() {
        let select = $('#province');
        select.empty().append('<option value="' + CAN_THO_PROVINCE_ID + '" selected>Cần Thơ (Service Area)</option>');
        $('#province_name').val('Cần Thơ');
        if ($.fn.niceSelect) select.niceSelect('update');
        select.trigger('change');
    });

    // On Province Change
    $('#province').on('change', function() {
        let province_id = $(this).val();
        let distSelect = $('#district');
        let wardSelect = $('#ward');
        
        distSelect.empty().append('<option value="">Select District...</option>').prop('disabled', true);
        wardSelect.empty().append('<option value="">Select Ward...</option>').prop('disabled', true);
        $('#shipping-fee').text('Calculating...');
        updateTotal(0);

        if (province_id) {
            $('#province_name').val($(this).find('option:selected').text());
            $.get('<?= BASE_URL ?>/app/ajax/get_ghn_address.php?action=district&province_id=' + province_id, function(response) {
                if (response.code === 200 && response.data) {
                    response.data.forEach(function(item) {
                        distSelect.append('<option value="'+item.DistrictID+'">'+item.DistrictName+'</option>');
                    });
                    distSelect.prop('disabled', false);
                }
                if ($.fn.niceSelect) {
                    distSelect.niceSelect('update');
                    wardSelect.niceSelect('update');
                }
            }, 'json');
        } else {
            if ($.fn.niceSelect) {
                distSelect.niceSelect('update');
                wardSelect.niceSelect('update');
            }
        }
    });

    // On District Change
    $('#district').on('change', function() {
        let district_id = $(this).val();
        let wardSelect = $('#ward');
        
        wardSelect.empty().append('<option value="">Select Ward...</option>').prop('disabled', true);
        $('#shipping-fee').text('Calculating...');
        updateTotal(0);

        if (district_id) {
            $('#district_name').val($(this).find('option:selected').text());
            $('#to_district_id').val(district_id);
            $.get('<?= BASE_URL ?>/app/ajax/get_ghn_address.php?action=ward&district_id=' + district_id, function(response) {
                if (response.code === 200 && response.data) {
                    response.data.forEach(function(item) {
                        wardSelect.append('<option value="'+item.WardCode+'">'+item.WardName+'</option>');
                    });
                    wardSelect.prop('disabled', false);
                }
                if ($.fn.niceSelect) {
                    wardSelect.niceSelect('update');
                }
            }, 'json');
        } else {
            if ($.fn.niceSelect) wardSelect.niceSelect('update');
        }
    });

    let lastCalculatedFee = 0;

    // Fulfillment mode switching
    $('.fulfillment-radio').on('change', function() {
        let mode = $(this).val();
        if (mode === 'batch_consolidation') {
            if ($('#b2b_credit').length) {
                $('#b2b_credit').prop('checked', true);
            }
            $('#shipping-fee').html('<span class="badge badge-success px-2 py-1"><i class="fas fa-check mr-1"></i> FREE (Batch Delivery)</span>');
            $('#shipping_fee_input').val(0);
            updateTotal(0);
        } else if (mode === 'urgent_ad_hoc') {
            if ($('#b2b_credit').length) {
                $('#b2b_credit').prop('checked', true);
            } else if ($('#b2b_deposit_momo').length) {
                $('#b2b_deposit_momo').prop('checked', true);
            }
            if (lastCalculatedFee > 0) {
                $('#shipping-fee').text(formatCurrency(lastCalculatedFee));
                $('#shipping_fee_input').val(lastCalculatedFee);
            }
            updateTotal(lastCalculatedFee);
        } else {
            if (lastCalculatedFee > 0) {
                $('#shipping-fee').text(formatCurrency(lastCalculatedFee));
                $('#shipping_fee_input').val(lastCalculatedFee);
            }
            updateTotal(lastCalculatedFee);
        }
    });
    // Sync initial shipping fee & payment method for default checked mode (e.g. Standing Batch)
    $('.fulfillment-radio:checked').trigger('change');

    // On Ward Change -> Calculate Fee
    $('#ward').on('change', function() {
        let to_district_id = $('#district').val();
        let to_ward_code = $(this).val();

        if (to_district_id && to_ward_code) {
            $('#ward_name').val($(this).find('option:selected').text());
            $('#to_ward_code').val(to_ward_code);
            $('#shipping-fee').text('Loading...');
            $.post('<?= BASE_URL ?>/app/ajax/calculate_ghn_fee.php', {
                to_district_id: to_district_id,
                to_ward_code: to_ward_code
            }, function(response) {
                if (response.code === 200 && response.data) {
                    let fee = response.data.total;
                    lastCalculatedFee = fee;
                    if ($('#fulfillment_batch').is(':checked')) {
                        $('#shipping-fee').html('<span class="badge badge-success px-2 py-1"><i class="fas fa-check mr-1"></i> FREE (Batch Delivery)</span>');
                        $('#shipping_fee_input').val(0);
                        updateTotal(0);
                    } else {
                        $('#shipping-fee').text(formatCurrency(fee));
                        $('#shipping_fee_input').val(fee);
                        updateTotal(fee);
                    }
                } else {
                    // Graceful flat local Can Tho rate fallback if GHN sandbox is unavailable
                    let fallbackFee = 25000;
                    lastCalculatedFee = fallbackFee;
                    if ($('#fulfillment_batch').is(':checked')) {
                        $('#shipping-fee').html('<span class="badge badge-success px-2 py-1"><i class="fas fa-check mr-1"></i> FREE (Batch Delivery)</span>');
                        $('#shipping_fee_input').val(0);
                        updateTotal(0);
                    } else {
                        $('#shipping-fee').text(formatCurrency(fallbackFee));
                        $('#shipping_fee_input').val(fallbackFee);
                        updateTotal(fallbackFee);
                    }
                }
            }, 'json').fail(function() {
                let fallbackFee = 25000;
                lastCalculatedFee = fallbackFee;
                if ($('#fulfillment_batch').is(':checked')) {
                    $('#shipping-fee').html('<span class="badge badge-success px-2 py-1"><i class="fas fa-check mr-1"></i> FREE (Batch Delivery)</span>');
                    $('#shipping_fee_input').val(0);
                    updateTotal(0);
                } else {
                    $('#shipping-fee').text(formatCurrency(fallbackFee));
                    $('#shipping_fee_input').val(fallbackFee);
                    updateTotal(fallbackFee);
                }
            });
        }
    });

    function updateTotal(fee_vnd) {
        let subtotal_vnd = parseInt($('#grand-total').data('subtotal'));
        let final_total_vnd = subtotal_vnd + fee_vnd;
        $('#grand-total').text(formatCurrency(final_total_vnd));

        // Enforce 5,000,000 VND limit for COD dynamically
        if (final_total_vnd > 5000000) {
            $('#cod').prop('disabled', true).prop('checked', false);
            if (!$('#b2b_credit').is(':checked')) {
                $('#momo').prop('checked', true);
            }
            $('#cod-limit-alert').removeClass('d-none');
        } else {
            $('#cod').prop('disabled', false);
            $('#cod-limit-alert').addClass('d-none');
        }
    }
});
</script>
