<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();
$user_id = intval($_SESSION['user_id']);

// Handle quick address update from modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'quick_update_address') {
    $new_phone = trim($_POST['contact_phone'] ?? '');
    $new_address = trim($_POST['shipping_address'] ?? '');
    if (!empty($new_phone) && !empty($new_address)) {
        $up_stmt = $conn->prepare("UPDATE users SET contact_phone = ?, shipping_address = ? WHERE id = ?");
        $up_stmt->bind_param("ssi", $new_phone, $new_address, $user_id);
        if ($up_stmt->execute()) {
            $_SESSION['flash_account_success'] = "Delivery address updated successfully!";
        } else {
            $_SESSION['flash_account_error'] = "Failed to update address: " . $conn->error;
        }
        $up_stmt->close();
        header("Location: my-account.php");
        exit;
    } else {
        $_SESSION['flash_account_error'] = "Please provide both contact phone number and delivery address.";
        header("Location: my-account.php");
        exit;
    }
}

// 1. Fetch user profile
$stmt = $conn->prepare('SELECT username, email, contact_phone, shipping_address, role FROM users WHERE id = ?');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stmt->bind_result($user_name, $user_email, $user_phone, $user_address, $user_role);
$stmt->fetch();
$stmt->close();

require_once ROOT_PATH . '/app/services/CreditManagementService.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';
require_once ROOT_PATH . '/app/services/BillingStatementService.php';

$creditService = new CreditManagementService($conn);
$standingService = new StandingAgreementService($conn);
$billingService = new BillingStatementService($conn);

$creditProfile = $creditService->getCreditProfile($user_id);
$activeAgreement = $standingService->getActiveAgreement($user_id);
$latestAgreement = $standingService->getLatestAgreementForUser($user_id);
$upcomingBatches = $activeAgreement ? $standingService->getUpcomingBatches((int)$activeAgreement['id'], 6) : [];
$billingStatements = $billingService->getStatementsByUser($user_id);
$candidateBatch = $standingService->getNextConsolidationBatch($user_id);
$hasB2BCredit = ($creditProfile && ($creditProfile['credit_limit'] > 0 || $user_role === 'distributor' || $latestAgreement !== null));

$catalogSkus = [];
if ($hasB2BCredit) {
    $skuRes = $conn->query("SELECT id, sku, name, box_unit, conversion_rate, unit_type, COALESCE(price_box, base_price) AS box_price FROM products WHERE status = 'active' AND approval_status = 'approved' ORDER BY name ASC");
    if ($skuRes) {
        while ($sr = $skuRes->fetch_assoc()) {
            $catalogSkus[] = $sr;
        }
    }
}

// 2. Orders count
$order_count = 0;
$o_res = $conn->query("SELECT COUNT(*) as cnt FROM orders WHERE user_id = $user_id");
if ($o_res && $or = $o_res->fetch_assoc()) {
    $order_count = intval($or['cnt']);
}

// 3. Wishlist count
$wishlist_count = 0;
$w_check = $conn->query("SHOW TABLES LIKE 'wishlists'");
if ($w_check && $w_check->num_rows > 0) {
    $w_res = $conn->query("SELECT COUNT(*) as cnt FROM wishlists WHERE user_id = $user_id");
    if ($w_res && $wr = $w_res->fetch_assoc()) {
        $wishlist_count = intval($wr['cnt']);
    }
}

// 4. Notifications / Messages unread count
$unread_count = 0;
$m_check = $conn->query("SHOW TABLES LIKE 'messages'");
if ($m_check && $m_check->num_rows > 0) {
    $m_res = $conn->query("SELECT COUNT(*) as cnt FROM messages WHERE receiver_id = $user_id AND is_read = 0");
    if ($m_res && $mr = $m_res->fetch_assoc()) {
        $unread_count = intval($mr['cnt']);
    }
}

// 5. Disputes / Tickets count
$my_dispute_count = 0;
$m_disp_chk = $conn->query("SHOW TABLES LIKE 'order_disputes'");
if ($m_disp_chk && $m_disp_chk->num_rows > 0) {
    $m_disp_res = $conn->query("SELECT COUNT(*) as cnt FROM order_disputes WHERE user_id = $user_id");
    if ($m_disp_res && $mdr = $m_disp_res->fetch_assoc()) {
        $my_dispute_count = intval($mdr['cnt']);
    }
}

$flash_success = $_SESSION['flash_account_success'] ?? '';
$flash_error = $_SESSION['flash_account_error'] ?? '';
unset($_SESSION['flash_account_success'], $_SESSION['flash_account_error']);

$page_name = 'my-account';
$page_title = 'My Account - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

<style>
/* Modern Luxury Styling for Dong Khoi Store Account Dashboard */
.my-account-box-main {
    background: #f8fafc;
    padding: 25px 0 60px;
}
.my-account-box-main .account-box {
    border: 1px solid #e2e8f0 !important;
    background: #ffffff !important;
    border-radius: 16px !important;
    padding: 30px 24px 26px !important;
    box-shadow: 0 4px 18px rgba(0, 0, 0, 0.04) !important;
    transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1) !important;
    position: relative;
    overflow: hidden;
    cursor: pointer;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    min-height: 255px;
    margin-top: 0 !important;
}
.stretched-link::after {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 10;
    pointer-events: auto;
    content: "";
    background-color: rgba(0, 0, 0, 0);
    cursor: pointer;
}
.my-account-box-main .account-box::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: transparent;
    transition: background 0.3s ease;
}
.my-account-box-main .account-box:hover {
    transform: translateY(-6px) !important;
    box-shadow: 0 16px 36px rgba(11, 116, 229, 0.12) !important;
    border-color: #0b74e5 !important;
}
.my-account-box-main .account-box.card-orders:hover::before { background: #0b74e5; }
.my-account-box-main .account-box.card-security:hover::before { background: #10b981; }
.my-account-box-main .account-box.card-addresses:hover::before { background: #f59e0b; }
.my-account-box-main .account-box.card-payment:hover::before { background: #8b5cf6; }
.my-account-box-main .account-box.card-wishlist:hover::before { background: #ec4899; }
.my-account-box-main .account-box.card-notifications:hover::before { background: #06b6d4; }

/* Service Icon Vibrant Gradient Circles */
.my-account-box-main .service-box {
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.my-account-box-main .service-icon {
    margin-bottom: 18px;
    display: flex;
    justify-content: center;
}
.my-account-box-main .service-icon .icon-bubble {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    color: #ffffff !important;
    transition: transform 0.35s ease, box-shadow 0.35s ease;
}
.my-account-box-main .account-box:hover .service-icon .icon-bubble {
    transform: scale(1.1) rotate(4deg);
}

.icon-bubble.gradient-blue {
    background: linear-gradient(135deg, #0b74e5 0%, #0052cc 100%) !important;
    box-shadow: 0 10px 20px rgba(11, 116, 229, 0.28) !important;
}
.icon-bubble.gradient-green {
    background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important;
    box-shadow: 0 10px 20px rgba(16, 185, 129, 0.28) !important;
}
.icon-bubble.gradient-amber {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
    box-shadow: 0 10px 20px rgba(245, 158, 11, 0.28) !important;
}
.icon-bubble.gradient-purple {
    background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%) !important;
    box-shadow: 0 10px 20px rgba(139, 92, 246, 0.28) !important;
}
.icon-bubble.gradient-rose {
    background: linear-gradient(135deg, #ec4899 0%, #be185d 100%) !important;
    box-shadow: 0 10px 20px rgba(236, 72, 153, 0.28) !important;
}
.icon-bubble.gradient-cyan {
    background: linear-gradient(135deg, #06b6d4 0%, #0e7490 100%) !important;
    box-shadow: 0 10px 20px rgba(6, 182, 212, 0.28) !important;
}

/* Service Desc */
.my-account-box-main .service-desc {
    width: 100%;
}
.my-account-box-main .service-desc h4 {
    font-size: 19px !important;
    font-weight: 700 !important;
    color: #1e293b !important;
    margin-bottom: 8px !important;
    text-decoration: none !important;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: none !important;
}
.my-account-box-main .service-desc p {
    font-size: 13.5px !important;
    color: #64748b !important;
    line-height: 1.55 !important;
    margin-bottom: 15px !important;
}

/* Action Link CTA */
.my-account-box-main .card-footer-cta {
    width: 100%;
    margin-top: auto;
    padding-top: 10px;
    border-top: 1px dashed #f1f5f9;
}
.my-account-box-main .card-footer-cta .cta-link {
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: gap 0.2s ease;
}
.my-account-box-main .account-box:hover .card-footer-cta .cta-link {
    gap: 9px;
}

/* Soft Badges */
.badge-pill-soft {
    font-size: 11px;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    vertical-align: middle;
}
.badge-pill-soft.badge-blue { background: #e0f2fe; color: #0284c7; }
.badge-pill-soft.badge-green { background: #dcfce7; color: #16a34a; }
.badge-pill-soft.badge-amber { background: #fef3c7; color: #d97706; }
.badge-pill-soft.badge-purple { background: #f3e8ff; color: #9333ea; }
.badge-pill-soft.badge-rose { background: #ffe4e6; color: #e11d48; }
.badge-pill-soft.badge-cyan { background: #ccfbf1; color: #0d9488; }

/* Custom Modal & Backdrop Display */
.modal-backdrop.show {
    opacity: 0.65 !important;
    backdrop-filter: blur(4px);
    background-color: #0f172a !important;
}
.modal-dialog {
    margin-top: 8vh !important;
}
</style>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>My Account</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                        <li class="breadcrumb-item active">Account</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start Account Welcome -->
    <div class="cart-box-main" style="padding: 35px 0 15px;">
        <div class="container">
            <?php if (!empty($flash_success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fa fa-check-circle mr-2"></i> <?= htmlspecialchars($flash_success) ?>
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
            <?php endif; ?>
            <?php if (!empty($flash_error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fa fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($flash_error) ?>
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
            <?php endif; ?>

            <div class="row justify-content-center mb-4">
                <div class="col-lg-12">
                    <div class="account-welcome-card" style="border-radius: 12px; box-shadow: 0 4px 18px rgba(0,0,0,0.06);">
                        <div class="account-avatar">
                            <i class="fa fa-user-circle"></i>
                        </div>
                        <div class="account-welcome-info">
                            <h3 class="d-flex align-items-center flex-wrap" style="gap: 10px;">
                                <span>Welcome, <?= htmlspecialchars($user_name) ?>!</span>
                                <?php if ($user_role === 'distributor'): ?>
                                    <span class="badge badge-primary px-3 py-1" style="font-size: 12px; border-radius: 20px;"><i class="fas fa-truck-loading mr-1"></i> Wholesale Distributor (Full-Case B2B)</span>
                                <?php elseif ($user_role === 'admin'): ?>
                                    <span class="badge badge-dark px-3 py-1" style="font-size: 12px; border-radius: 20px;"><i class="fas fa-user-shield mr-1"></i> Administrator</span>
                                <?php else: ?>
                                    <span class="badge badge-success px-3 py-1" style="font-size: 12px; border-radius: 20px;"><i class="fas fa-shopping-basket mr-1"></i> Retail / Small Canteen Buyer</span>
                                <?php endif; ?>
                            </h3>
                            <p><i class="fa fa-envelope"></i> <?= htmlspecialchars($user_email) ?></p>
                            <?php if (!empty($user_phone)): ?>
                                <p><i class="fa fa-phone"></i> <?= htmlspecialchars($user_phone) ?></p>
                            <?php endif; ?>
                            <?php if (!empty($user_address)): ?>
                                <p><i class="fa fa-map-marker-alt"></i> <?= htmlspecialchars($user_address) ?></p>
                            <?php endif; ?>
                        </div>
                        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                            <a href="my-account-edit.php" class="btn btn-outline-light btn-sm" style="border-color: #0b74e5; color: #0b74e5; border-radius: 6px; font-weight: 600;">
                                <i class="fa fa-user-edit mr-1"></i> Edit Profile
                            </a>
                            <a href="<?= BASE_URL ?>/app/handlers/logout.php" class="btn btn-outline-danger btn-sm" style="border-radius: 6px; font-weight: 600;">
                                <i class="fa fa-sign-out-alt mr-1"></i> Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Account Welcome -->

    <?php if ($hasB2BCredit): ?>
    <!-- Start Two-Way B2B Master Supply & Trade Credit Management Card -->
    <div class="container mb-4">
        <div class="card border-0 shadow-sm" style="border-radius: 16px; overflow: hidden; background: #ffffff; border: 1px solid #e2e8f0 !important;">
            <div class="card-header bg-white py-3 px-4 d-flex align-items-center justify-content-between flex-wrap" style="border-bottom: 1px solid #edf2f7;">
                <div class="d-flex align-items-center">
                    <div style="width: 44px; height: 44px; border-radius: 10px; background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 14px;">
                        <i class="fas fa-handshake"></i>
                    </div>
                    <div>
                        <h4 class="mb-0 font-weight-bold text-dark">B2B Master Distribution Contract &amp; 30-Day Trade Credit</h4>
                        <span class="text-muted small"><?= htmlspecialchars($creditProfile['institution_name']) ?> &bull; Fixed SOA Settlement Cutoff: <strong>18:00 on the 5th of Every Month</strong></span>
                    </div>
                </div>
                <div class="mt-2 mt-md-0">
                    <?php if ($latestAgreement && $latestAgreement['status'] === 'active'): ?>
                        <span class="badge badge-success px-3 py-2" style="font-size: 12px; border-radius: 20px;">
                            <i class="fas fa-check-circle mr-1"></i> Digitally Signed &amp; Active
                        </span>
                    <?php elseif ($latestAgreement && $latestAgreement['status'] === 'pending_signature'): ?>
                        <span class="badge badge-warning text-dark px-3 py-2 font-weight-bold" style="font-size: 12px; border-radius: 20px;">
                            <i class="fas fa-pen-nib mr-1"></i> Offer Ready — Signature Required
                        </span>
                    <?php elseif ($latestAgreement && $latestAgreement['status'] === 'pending_review'): ?>
                        <span class="badge badge-info px-3 py-2" style="font-size: 12px; border-radius: 20px;">
                            <i class="fas fa-hourglass-half mr-1"></i> Proposal Under Admin Review
                        </span>
                    <?php elseif ($latestAgreement && $latestAgreement['status'] === 'paused'): ?>
                        <span class="badge badge-secondary px-3 py-2" style="font-size: 12px; border-radius: 20px;">
                            <i class="fas fa-pause-circle mr-1"></i> Contract Releases Paused
                        </span>
                    <?php else: ?>
                        <button type="button" class="btn btn-sm btn-primary font-weight-bold px-3 py-2 shadow-sm" style="border-radius: 20px;" data-toggle="modal" data-target="#proposeContractModal">
                            <i class="fas fa-file-signature mr-1"></i> Propose Master Supply Contract
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-4">
                <div class="row">
                    <!-- Left: Two-Way Contract Lifecycle -->
                    <div class="col-lg-6 mb-3 mb-lg-0 border-right">
                        <?php if (!$latestAgreement || in_array($latestAgreement['status'], ['cancelled', 'rejected', 'completed'], true)): ?>
                            <div class="p-3 rounded border bg-light">
                                <h6 class="font-weight-bold text-dark mb-1"><i class="fas fa-file-contract text-primary mr-1"></i> No Active Standing Supply Agreement</h6>
                                <p class="small text-muted mb-3">
                                    Submit a Master Distribution Contract proposal to lock in fixed weekly/bi-weekly fleet deliveries (<strong>0 ₫ Free Shipping</strong>), register your recurring SKU basket for 1-click restocking, and activate your 30-day monthly SOA billing line.
                                </p>
                                <button type="button" class="btn btn-primary btn-sm font-weight-bold" data-toggle="modal" data-target="#proposeContractModal">
                                    <i class="fas fa-plus-circle mr-1"></i> Request B2B Standing Contract
                                </button>
                            </div>
                        <?php elseif ($latestAgreement['status'] === 'pending_signature' && !empty($latestAgreement['signed_at'])): ?>
                            <div class="p-3 rounded border border-info bg-light">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="text-info small font-weight-bold"><i class="fas fa-hourglass-half mr-1"></i> SIGNED &mdash; AWAITING ADMIN ACTIVATION (WITHIN 12H)</span>
                                    <span class="badge badge-info">#<?= htmlspecialchars($latestAgreement['agreement_code']) ?></span>
                                </div>
                                <h5 class="font-weight-bold text-dark mb-1"><?= htmlspecialchars($latestAgreement['title']) ?></h5>
                                <div class="small text-muted mb-2">
                                    Signed by <strong><?= htmlspecialchars($latestAgreement['signed_by_name']) ?></strong> &bull;
                                    Approved Credit Line: <strong class="text-primary"><?= format_vnd($latestAgreement['approved_credit_limit'] ?? 20000000) ?></strong>
                                </div>
                                <a href="<?= BASE_URL ?>/public/contract-view.php?id=<?= (int)$latestAgreement['id'] ?>" class="btn btn-sm btn-outline-info font-weight-bold">
                                    <i class="fas fa-file-contract mr-1"></i> View Signed E-Contract
                                </a>
                            </div>
                        <?php elseif ($latestAgreement['status'] === 'pending_signature'): ?>
                            <div class="p-3 rounded border border-warning" style="background: #fffbeb;">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="text-dark small font-weight-bold"><i class="fas fa-bell text-warning mr-1"></i> CONTRACT OFFER ISSUED</span>
                                    <span class="badge badge-primary">#<?= htmlspecialchars($latestAgreement['agreement_code']) ?></span>
                                </div>
                                <h5 class="font-weight-bold text-dark mb-1"><?= htmlspecialchars($latestAgreement['title']) ?></h5>
                                <p class="small text-muted mb-2">
                                    Approved Credit Line: <strong class="text-primary"><?= format_vnd($latestAgreement['approved_credit_limit'] ?? 20000000) ?></strong>
                                    &bull; Security Deposit: <strong><?= format_vnd($latestAgreement['required_deposit'] ?? 0) ?></strong>
                                </p>
                                <a href="<?= BASE_URL ?>/public/contract-view.php?id=<?= (int)$latestAgreement['id'] ?>" class="btn btn-primary btn-sm font-weight-bold shadow-sm">
                                    <i class="fas fa-signature mr-1"></i> Review &amp; Digitally Sign E-Contract
                                </a>
                            </div>
                        <?php elseif ($latestAgreement['status'] === 'pending_review'): ?>
                            <div class="p-3 rounded border bg-light">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="text-muted small font-weight-bold">PROPOSAL REFERENCE</span>
                                    <span class="badge badge-info">#<?= htmlspecialchars($latestAgreement['agreement_code']) ?></span>
                                </div>
                                <h5 class="font-weight-bold text-dark mb-1"><?= htmlspecialchars($latestAgreement['title']) ?></h5>
                                <p class="small text-muted mb-2">
                                    Requested Schedule: <strong><?= ucfirst($latestAgreement['frequency']) ?> (<?= strtoupper($latestAgreement['delivery_days']) ?>)</strong> &bull; Under Administration credit evaluation.
                                </p>
                                <a href="<?= BASE_URL ?>/public/contract-view.php?id=<?= (int)$latestAgreement['id'] ?>" class="btn btn-outline-primary btn-sm font-weight-bold">
                                    <i class="fas fa-eye mr-1"></i> Preview Submitted Proposal
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small font-weight-bold">MASTER CONTRACT NO.</span>
                                <span class="badge badge-primary">#<?= htmlspecialchars($latestAgreement['agreement_code']) ?></span>
                            </div>
                            <h5 class="font-weight-bold text-dark mb-2"><?= htmlspecialchars($latestAgreement['title']) ?></h5>
                            <div class="small text-muted mb-2">
                                <i class="fas fa-calendar-alt text-primary mr-1"></i> Cadence: <strong><?= ucfirst($latestAgreement['frequency']) ?></strong> (<?= strtoupper($latestAgreement['delivery_days']) ?>)
                                <span class="mx-2">&bull;</span>
                                <i class="fas fa-file-invoice text-info mr-1"></i> Billing: <strong>30-Day Monthly (Due 18:00, 5th)</strong>
                            </div>
                            <?php if ($candidateBatch): ?>
                            <div class="p-2 rounded bg-light border border-success mt-2 small">
                                <i class="fas fa-clock text-success mr-1"></i> <strong>Next Fleet Batch:</strong> #<?= htmlspecialchars($candidateBatch['batch_code']) ?> on <?= date('D, M d, Y', strtotime($candidateBatch['scheduled_date'])) ?>
                                <div class="text-muted ml-3">Order Consolidation Cutoff: <?= date('M d, H:i', strtotime($candidateBatch['cut_off_time'])) ?> (Free Fleet Delivery)</div>
                            </div>
                            <?php endif; ?>

                            <div class="mt-3 d-flex flex-wrap" style="gap: 8px;">
                                <?php if (!empty($latestAgreement['decoded_template_items']) && $latestAgreement['status'] === 'active'): ?>
                                <form action="<?= BASE_URL ?>/app/handlers/contract_actions.php" method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="load_contract_basket">
                                    <input type="hidden" name="agreement_id" value="<?= (int)$latestAgreement['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-success font-weight-bold shadow-sm" title="Load registered recurring SKUs directly into Wholesale Cart">
                                        <i class="fas fa-cart-arrow-down mr-1"></i> 1-Click Contract Basket (<?= count($latestAgreement['decoded_template_items']) ?> SKUs)
                                    </button>
                                </form>
                                <?php endif; ?>

                                <a href="<?= BASE_URL ?>/public/contract-view.php?id=<?= (int)$latestAgreement['id'] ?>" class="btn btn-sm btn-outline-primary font-weight-bold">
                                    <i class="fas fa-file-pdf mr-1"></i> E-Contract
                                </a>

                                <button class="btn btn-sm btn-outline-info font-weight-bold" data-toggle="modal" data-target="#batchesModal">
                                    <i class="fas fa-truck-loading mr-1"></i> Releases (<?= count($upcomingBatches) ?>)
                                </button>

                                <button class="btn btn-sm btn-outline-dark font-weight-bold" data-toggle="modal" data-target="#statementsModal">
                                    <i class="fas fa-file-invoice-dollar mr-1"></i> SOA (<?= count($billingStatements) ?>)
                                </button>

                                <form action="<?= BASE_URL ?>/app/handlers/contract_actions.php" method="POST" class="d-inline" onsubmit="return confirm('<?= $latestAgreement['status'] === 'active' ? 'Temporarily pause future scheduled fleet batches?' : 'Resume scheduled fleet deliveries?' ?>');">
                                    <input type="hidden" name="action" value="toggle_pause">
                                    <input type="hidden" name="agreement_id" value="<?= (int)$latestAgreement['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary font-weight-bold">
                                        <i class="fas fa-<?= $latestAgreement['status'] === 'active' ? 'pause' : 'play' ?> mr-1"></i> <?= $latestAgreement['status'] === 'active' ? 'Pause' : 'Resume' ?>
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Right: Credit Gauge & 5th-of-Month Cutoff -->
                    <div class="col-lg-6 pl-lg-4">
                        <?php if (!empty($creditProfile['has_overdue_soa'])): ?>
                        <div class="alert alert-danger py-2 px-3 mb-3 small">
                            <i class="fas fa-exclamation-triangle mr-1"></i> <strong>Credit Hold Active:</strong> Statement <strong>#<?= htmlspecialchars($creditProfile['overdue_statement']['statement_code'] ?? '') ?></strong> passed the <strong>18:00, 5th-of-month</strong> deadline.
                            <a href="#statementsModal" data-toggle="modal" class="font-weight-bold text-danger ml-1"><u>Settle Now</u></a>
                        </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted small font-weight-bold">30-DAY TRADE CREDIT LINE &amp; EXPOSURE</span>
                            <span class="small font-weight-bold <?= $creditProfile['is_healthy'] ? 'text-success' : 'text-danger' ?>">
                                <?= $creditProfile['utilization_percent'] ?>% Utilized
                            </span>
                        </div>
                        <div class="progress mb-3" style="height: 10px; border-radius: 5px; background: #e2e8f0;">
                            <div class="progress-bar <?= $creditProfile['is_healthy'] ? 'bg-success' : 'bg-danger' ?>" role="progressbar" style="width: <?= min(100, $creditProfile['utilization_percent']) ?>%;"></div>
                        </div>
                        <div class="row text-center">
                            <div class="col-4">
                                <small class="text-muted d-block">Credit Line</small>
                                <strong class="text-dark"><?= format_vnd($creditProfile['credit_limit']) ?></strong>
                            </div>
                            <div class="col-4 border-left border-right">
                                <small class="text-muted d-block">Unsettled Debt</small>
                                <strong class="text-danger"><?= format_vnd($creditProfile['current_debt']) ?></strong>
                            </div>
                            <div class="col-4">
                                <small class="text-muted d-block">Available Credit</small>
                                <strong class="text-success"><?= format_vnd($creditProfile['available_credit']) ?></strong>
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between flex-wrap p-2 mt-3 rounded" style="background: #f1f5f9; gap: 6px;">
                            <small class="text-muted">
                                <i class="fas fa-shield-alt text-primary mr-1"></i> Security Deposit: <strong><?= format_vnd($creditProfile['security_deposit']) ?></strong>
                            </small>
                            <small class="text-dark font-weight-bold">
                                <i class="fas fa-calendar-check text-danger mr-1"></i> Next SOA Cutoff: <?= htmlspecialchars($creditProfile['next_cutoff_display']) ?>
                            </small>
                        </div>
                        <?php if ((float)$creditProfile['current_debt'] > 0): ?>
                        <div class="mt-3 d-flex align-items-center justify-content-between flex-wrap" style="gap: 8px;">
                            <form action="<?= BASE_URL ?>/app/handlers/settle_statement.php" method="POST" class="d-inline">
                                <input type="hidden" name="action" value="pay_current_debt">
                                <button type="submit" class="btn btn-sm btn-primary font-weight-bold shadow-sm px-3" style="background:#005baa; border-color:#005baa;">
                                    <i class="fas fa-credit-card mr-1"></i> Pay Debt via VNPAY (<?= format_vnd($creditProfile['current_debt']) ?>)
                                </button>
                            </form>
                            <button type="button" class="btn btn-xs btn-link text-dark font-weight-bold p-0" data-toggle="modal" data-target="#statementsModal">
                                <i class="fas fa-file-invoice-dollar mr-1"></i> View Statements of Account (<?= count($billingStatements) ?>)
                            </button>
                        </div>
                        <?php elseif (!$latestAgreement || !in_array($latestAgreement['status'], ['active', 'paused'], true)): ?>
                        <div class="mt-2 text-right">
                            <button class="btn btn-xs btn-link text-dark font-weight-bold p-0" data-toggle="modal" data-target="#statementsModal">
                                <i class="fas fa-file-invoice-dollar mr-1"></i> View Statements of Account (<?= count($billingStatements) ?>)
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Two-Way B2B Master Supply & Trade Credit Management Card -->
    <?php endif; ?>

    <script>
    function openAddressModal() {
        if (window.jQuery) { jQuery('#addressModal').modal('show'); }
    }
    function closeAddressModal() {
        if (window.jQuery) { jQuery('#addressModal').modal('hide'); }
    }
    function openPaymentModal() {
        if (window.jQuery) { jQuery('#paymentModal').modal('show'); }
    }
    function closePaymentModal() {
        if (window.jQuery) { jQuery('#paymentModal').modal('hide'); }
    }
    </script>

    <!-- Start My Account 6 Service Cards -->
    <div class="my-account-box-main">
        <div class="container">
            <div class="my-account-page">
                <div class="row">
                    <!-- 1. Orders -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-orders">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble gradient-blue">
                                        <i class="fa fa-gift"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Orders <?php if ($order_count > 0): ?><span class="badge-pill-soft badge-blue"><?= $order_count ?> <?= $order_count === 1 ? 'order' : 'orders' ?></span><?php endif; ?></h4>
                                    <p>Track, return, or buy things again</p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link text-primary font-weight-bold">Track Orders <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="tracking.php" class="stretched-link" aria-label="Orders"></a>
                        </div>
                    </div>

                    <!-- 2. Security -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-security">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble gradient-green">
                                        <i class="fa fa-lock"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Security <span class="badge-pill-soft badge-green"><i class="fa fa-shield-alt"></i> Protected</span></h4>
                                    <p>Edit login, name, and mobile number</p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link text-success font-weight-bold">Security Settings <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="my-account-edit.php" class="stretched-link" aria-label="Security"></a>
                        </div>
                    </div>

                    <!-- 3. Addresses -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-addresses">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble gradient-amber">
                                        <i class="fa fa-location-arrow"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Addresses <span class="badge-pill-soft badge-amber"><i class="fa fa-map-pin"></i> GHN Shipping</span></h4>
                                    <p><?= !empty($user_address) ? htmlspecialchars(mb_strimwidth($user_address, 0, 36, '...')) : 'Edit addresses for orders and gifts' ?></p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link text-warning font-weight-bold">Address Book <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="#addressModal" data-toggle="modal" data-target="#addressModal" class="stretched-link trigger-address-modal" aria-label="Addresses"></a>
                        </div>
                    </div>

                    <!-- 4. Payment Options -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-payment">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble gradient-purple">
                                        <i class="fa fa-credit-card"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Payment Options <span class="badge-pill-soft badge-purple"><i class="fa fa-wallet"></i> VNPAY, MoMo & COD</span></h4>
                                    <p>Manage payment methods</p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link font-weight-bold" style="color: #8b5cf6;">Payment Methods <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="#paymentModal" data-toggle="modal" data-target="#paymentModal" class="stretched-link trigger-payment-modal" aria-label="Payment Options"></a>
                        </div>
                    </div>

                    <!-- 5. Wishlist -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-wishlist">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble gradient-rose">
                                        <i class="fa fa-heart"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Wishlist <?php if ($wishlist_count > 0): ?><span class="badge-pill-soft badge-rose"><?= $wishlist_count ?> <?= $wishlist_count === 1 ? 'item' : 'items' ?></span><?php endif; ?></h4>
                                    <p>View your favorite products</p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link text-danger font-weight-bold">View Wishlist <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/public/wishlist.php" class="stretched-link" aria-label="Wishlist"></a>
                        </div>
                    </div>

                    <!-- 6. Notifications -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-notifications">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble gradient-cyan">
                                        <i class="fa fa-bell"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Notifications <?php if ($unread_count > 0): ?><span class="badge-pill-soft badge-cyan"><?= $unread_count ?> new</span><?php endif; ?></h4>
                                    <p>Manage notifications and offers</p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link text-info font-weight-bold">Inbox &amp; Alerts <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/public/messages.php" class="stretched-link" aria-label="Notifications"></a>
                        </div>
                    </div>

                    <!-- 7. B2B Delivery Disputes & Tickets -->
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="account-box h-100 position-relative card-tickets" style="border-top: 4px solid #f59e0b !important;">
                            <div class="service-box">
                                <div class="service-icon">
                                    <span class="icon-bubble" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #fff;">
                                        <i class="fas fa-ticket-alt"></i>
                                    </span>
                                </div>
                                <div class="service-desc">
                                    <h4>Disputes &amp; Tickets <?php if ($my_dispute_count > 0): ?><span class="badge-pill-soft" style="background: #fef3c7; color: #b45309;"><?= $my_dispute_count ?> tickets</span><?php endif; ?></h4>
                                    <p>Track delivery inspection claims, redelivery schedules, or credit deductions</p>
                                </div>
                                <div class="card-footer-cta">
                                    <span class="cta-link text-warning font-weight-bold">Manage Tickets <i class="fa fa-arrow-right ml-1"></i></span>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/public/messages.php?tab=tickets" class="stretched-link" aria-label="Tickets"></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End My Account -->

    <!-- Modal: Manage Address -->
    <div class="modal fade" id="addressModal" tabindex="-1" role="dialog" aria-labelledby="addressModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.25);">
                <div class="modal-header" style="background: linear-gradient(135deg, #0b74e5 0%, #0052cc 100%); color: #fff; border-radius: 12px 12px 0 0; padding: 18px 24px;">
                    <h5 class="modal-title font-weight-bold text-white mb-0" id="addressModalLabel"><i class="fa fa-map-marker-alt mr-2 text-warning"></i> Delivery Address Book (GHN)</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="opacity: 0.9;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="my-account.php" method="POST">
                    <input type="hidden" name="action" value="quick_update_address">
                    <div class="modal-body p-4">
                        <div class="form-group mb-3">
                            <label class="font-weight-bold text-dark"><i class="fa fa-phone mr-1 text-primary"></i> Contact Phone Number:</label>
                            <input type="text" class="form-control" name="contact_phone" value="<?= htmlspecialchars($user_phone ?? '') ?>" placeholder="e.g. 0901234567" required style="border-radius: 8px;">
                        </div>
                        <div class="form-group mb-3">
                            <label class="font-weight-bold text-dark"><i class="fa fa-home mr-1 text-primary"></i> Shipping Address Details:</label>
                            <textarea class="form-control" name="shipping_address" rows="3" placeholder="House number, street name, ward, district, province/city" required style="border-radius: 8px;"><?= htmlspecialchars($user_address ?? '') ?></textarea>
                            <small class="text-muted mt-2 d-block"><i class="fa fa-info-circle text-info mr-1"></i> This address will be used as the default shipping address for GHN orders.</small>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px; padding: 14px 24px;">
                        <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" style="border-radius: 6px;">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm font-weight-bold" style="border-radius: 6px; background: #0b74e5; border-color: #0b74e5;"><i class="fa fa-save mr-1"></i> Save Address</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Payment Options -->
    <div class="modal fade" id="paymentModal" tabindex="-1" role="dialog" aria-labelledby="paymentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.25);">
                <div class="modal-header" style="background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); color: #fff; border-radius: 12px 12px 0 0; padding: 18px 24px;">
                    <h5 class="modal-title font-weight-bold text-white mb-0" id="paymentModalLabel"><i class="fa fa-credit-card mr-2 text-warning"></i> Payment Options</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="opacity: 0.9;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <!-- VNPAY -->
                    <div class="p-3 mb-3 border rounded d-flex align-items-center" style="background: #f0f7ff; border-color: #bae0ff !important; border-radius: 10px;">
                        <div class="mr-3 text-center" style="width: 48px;">
                            <span style="display:inline-flex; width:40px; height:40px; border-radius:8px; background:#005baa; color:#fff; align-items:center; justify-content:center; font-weight:900; font-size:12px;">VNPAY</span>
                        </div>
                        <div>
                            <h6 class="font-weight-bold mb-1" style="color: #005baa;">VNPAY Gateway (Official Sandbox)</h6>
                            <p class="text-muted small mb-0">ATM Napas (NCB test card), VNPAY-QR, Visa/Mastercard.</p>
                        </div>
                        <span class="badge badge-success ml-auto" style="border-radius: 999px; padding: 5px 10px;">Available</span>
                    </div>

                    <!-- MoMo -->
                    <div class="p-3 mb-3 border rounded d-flex align-items-center" style="background: #fdf2f7; border-color: #f8bbd0 !important; border-radius: 10px;">
                        <div class="mr-3 text-center" style="width: 48px;">
                            <i class="fas fa-wallet fa-2x" style="color: #a50064;"></i>
                        </div>
                        <div>
                            <h6 class="font-weight-bold mb-1" style="color: #a50064;">MoMo E-Wallet (Sandbox QR / ATM)</h6>
                            <p class="text-muted small mb-0">Instant cashless payment, supports QR scan or domestic ATM cards.</p>
                        </div>
                        <span class="badge badge-success ml-auto" style="border-radius: 999px; padding: 5px 10px;">Available</span>
                    </div>

                    <!-- COD -->
                    <div class="p-3 mb-3 border rounded d-flex align-items-center" style="background: #f0fdf4; border-color: #bbf7d0 !important; border-radius: 10px;">
                        <div class="mr-3 text-center" style="width: 48px;">
                            <i class="fas fa-money-bill-wave fa-2x text-success"></i>
                        </div>
                        <div>
                            <h6 class="font-weight-bold text-dark mb-1">Cash on Delivery (COD)</h6>
                            <p class="text-muted small mb-0">Pay directly in cash to GHN Express courier upon parcel arrival.</p>
                        </div>
                        <span class="badge badge-success ml-auto" style="border-radius: 999px; padding: 5px 10px;">Available</span>
                    </div>

                    <!-- Bank Transfer -->
                    <div class="p-3 border rounded d-flex align-items-center" style="background: #eff6ff; border-color: #bfdbfe !important; border-radius: 10px;">
                        <div class="mr-3 text-center" style="width: 48px;">
                            <i class="fas fa-university fa-2x text-primary"></i>
                        </div>
                        <div>
                            <h6 class="font-weight-bold text-dark mb-1">Direct Bank Transfer (VietQR B2B)</h6>
                            <p class="text-muted small mb-0">Supports B2B wholesale contract settlements and official VAT tax invoicing.</p>
                        </div>
                        <span class="badge badge-primary ml-auto" style="border-radius: 999px; padding: 5px 10px;">B2B Hub</span>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px; padding: 14px 24px;">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" style="border-radius: 6px;">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Propose B2B Master Supply Contract (User 1) -->
    <?php if ($hasB2BCredit): ?>
    <div class="modal fade" id="proposeContractModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.25);">
                <div class="modal-header" style="background: linear-gradient(135deg, #0b74e5 0%, #1e3a8a 100%); color: #fff; border-radius: 12px 12px 0 0; padding: 18px 24px;">
                    <h5 class="modal-title font-weight-bold text-white mb-0">
                        <i class="fas fa-file-signature mr-2 text-warning"></i> Propose B2B Standing Supply Contract
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <form action="<?= BASE_URL ?>/app/handlers/contract_actions.php" method="POST">
                    <input type="hidden" name="action" value="propose_contract">
                    <div class="modal-body p-4">
                        <div class="alert alert-info py-2 px-3 small mb-3">
                            <i class="fas fa-calendar-check mr-1"></i> <strong>Standardized Credit Policy:</strong> All B2B contracts operate on a <strong>Fixed 30-Day Monthly Billing Cycle</strong>. Monthly Statements of Account (SOA) must be settled by <strong>18:00 on the 5th of every month</strong>.
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-7">
                                <label class="font-weight-bold small">Contract Title <span class="text-danger">*</span></label>
                                <input type="text" name="title" class="form-control" value="Wholesale Beverage &amp; Pantry Standing Supply" required>
                            </div>
                            <div class="form-group col-md-5">
                                <label class="font-weight-bold small">Contract Term Duration</label>
                                <select name="duration_months" class="form-control">
                                    <option value="3">3 Months</option>
                                    <option value="6" selected>6 Months (Recommended)</option>
                                    <option value="12">12 Months (Annual Partner)</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label class="font-weight-bold small">Delivery Frequency</label>
                                <select name="frequency" class="form-control">
                                    <option value="weekly">Weekly</option>
                                    <option value="biweekly">Bi-weekly (Every 2 Weeks)</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                <label class="font-weight-bold small">Est. Monthly Purchase (VND)</label>
                                <input type="number" step="1000000" min="5000000" name="recurring_budget" class="form-control" value="30000000" required>
                            </div>
                            <div class="form-group col-md-4">
                                <label class="font-weight-bold small text-primary">Requested Credit Line (VND)</label>
                                <input type="number" step="1000000" min="20000000" name="desired_credit_limit" class="form-control" value="30000000" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold small d-block">Preferred Fixed Fleet Delivery Days <span class="text-danger">*</span></label>
                            <?php foreach (['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday'] as $dk => $dl): ?>
                            <div class="custom-control custom-checkbox custom-control-inline">
                                <input type="checkbox" class="custom-control-input" id="prop_day_<?= $dk ?>" name="delivery_days_arr[]" value="<?= $dk ?>" <?= in_array($dk, ['mon', 'thu']) ? 'checked' : '' ?>>
                                <label class="custom-control-label small" for="prop_day_<?= $dk ?>"><?= $dl ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Optional Standing SKU Basket -->
                        <div class="p-3 rounded bg-light border mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="font-weight-bold small text-dark mb-0"><i class="fas fa-boxes text-primary mr-1"></i> Standing Recurring SKU Basket (Optional — Enables 1-Click Reorder)</label>
                                <button type="button" class="btn btn-xs btn-outline-primary font-weight-bold" onclick="addContractSkuRow()">+ Add SKU Line</button>
                            </div>
                            <div id="contract-sku-rows">
                                <div class="form-row mb-2 sku-template-row">
                                    <div class="col-8">
                                        <select name="sku_pid[]" class="form-control form-control-sm">
                                            <option value="0">-- Select Wholesale Product (Optional) --</option>
                                            <?php foreach ($catalogSkus as $cs): ?>
                                                <option value="<?= (int)$cs['id'] ?>"><?= htmlspecialchars($cs['name']) ?> (<?= htmlspecialchars($cs['box_unit'] ?: 'Box') ?> — <?= format_vnd($cs['box_price']) ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <input type="number" name="sku_qty[]" class="form-control form-control-sm" min="5" value="10" placeholder="Cases (Min 5)">
                                    </div>
                                </div>
                            </div>
                            <small class="text-muted">Minimum 5 full cases (Box/Sack) per SKU. Volume discounts (5%–20%) apply automatically.</small>
                        </div>

                        <div class="form-group mb-0">
                            <label class="font-weight-bold small">Warehouse Unloading / Cold-Chain Instructions</label>
                            <textarea name="notes" class="form-control" rows="2" placeholder="e.g. Unloading gate B, Forklift available 07:00 - 11:30..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px; padding: 14px 24px;">
                        <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm font-weight-bold px-3"><i class="fas fa-paper-plane mr-1"></i> Submit Contract Proposal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
    function addContractSkuRow() {
        var container = document.getElementById('contract-sku-rows');
        if (!container) return;
        var rows = container.querySelectorAll('.sku-template-row');
        if (rows.length >= 8) return;
        var clone = rows[0].cloneNode(true);
        clone.querySelector('select').selectedIndex = 0;
        clone.querySelector('input').value = 10;
        container.appendChild(clone);
    }
    </script>
    <?php endif; ?>

    <!-- Modal: Delivery Releases Schedule -->
    <div class="modal fade" id="batchesModal" tabindex="-1" role="dialog" aria-labelledby="batchesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.25);">
                <div class="modal-header" style="background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%); color: #fff; border-radius: 12px 12px 0 0; padding: 18px 24px;">
                    <h5 class="modal-title font-weight-bold text-white mb-0" id="batchesModalLabel">
                        <i class="fas fa-truck-loading mr-2 text-warning"></i> Scheduled Delivery Releases (Batches)
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="opacity: 0.9;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        <i class="fas fa-info-circle text-primary mr-1"></i> Deliveries are decomposed from your active standing agreement into scheduled batches. Ad-hoc orders placed prior to the consolidation cut-off merge directly into these releases at zero logistics cost.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered align-middle">
                            <thead class="thead-light small text-uppercase font-weight-bold">
                                <tr>
                                    <th>Release Code</th>
                                    <th>Scheduled Date</th>
                                    <th>Cut-off Deadline</th>
                                    <th>Orders Merged</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($upcomingBatches)): ?>
                                    <?php foreach ($upcomingBatches as $batch): ?>
                                    <tr>
                                        <td class="font-weight-bold text-primary">#<?= htmlspecialchars($batch['batch_code']) ?></td>
                                        <td><strong><?= date('D, M d, Y', strtotime($batch['scheduled_date'])) ?></strong></td>
                                        <td>
                                            <span class="small text-muted"><?= date('M d, H:i', strtotime($batch['cut_off_time'])) ?></span>
                                            <?php $isBatchOpen = ($batch['status'] === 'scheduled' && strtotime($batch['cut_off_time']) > time()); ?>
                                            <?php if ($isBatchOpen): ?>
                                                <span class="badge badge-success ml-1">Open</span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary ml-1">Locked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= (int)$batch['consolidated_order_count'] ?> order(s)</td>
                                        <td>
                                            <?php if ($batch['status'] === 'delivered'): ?>
                                                <span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i> Delivered</span>
                                            <?php elseif ($batch['status'] === 'dispatched'): ?>
                                                <span class="badge badge-info"><i class="fas fa-truck mr-1"></i> In Transit</span>
                                            <?php elseif ($batch['status'] === 'packing'): ?>
                                                <span class="badge badge-warning text-dark"><i class="fas fa-box-open mr-1"></i> Packing</span>
                                            <?php elseif ($batch['status'] === 'scheduled' && strtotime($batch['cut_off_time']) <= time() && (int)$batch['consolidated_order_count'] === 0): ?>
                                                <span class="badge badge-secondary"><i class="fas fa-ban mr-1"></i> Closed (No Orders)</span>
                                            <?php else: ?>
                                                <span class="badge badge-light border text-primary"><i class="fas fa-calendar mr-1"></i> Scheduled</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">No scheduled batches found for this agreement.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px; padding: 14px 24px;">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" style="border-radius: 6px;">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Statements of Account (SOA) -->
    <div class="modal fade" id="statementsModal" tabindex="-1" role="dialog" aria-labelledby="statementsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document" style="max-width: 920px;">
            <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.25);">
                <div class="modal-header" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #fff; border-radius: 12px 12px 0 0; padding: 18px 24px;">
                    <h5 class="modal-title font-weight-bold text-white mb-0" id="statementsModalLabel">
                        <i class="fas fa-file-invoice-dollar mr-2 text-warning"></i> Consolidated Statements of Account (SOA)
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="opacity: 0.9;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        <i class="fas fa-info-circle text-primary mr-1"></i> All deferred wholesale releases within each 30-day calendar month cycle are consolidated into your monthly Statement of Account. Full settlement is strictly due by <strong>18:00 on the 5th of the following month</strong>.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered align-middle mb-0" style="font-size: 13px;">
                            <thead class="thead-light small text-uppercase font-weight-bold">
                                <tr>
                                    <th>Statement Code</th>
                                    <th>30-Day Cycle</th>
                                    <th>Balance Due</th>
                                    <th>Settlement Cutoff (5th 18:00)</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($billingStatements)): ?>
                                    <?php foreach ($billingStatements as $stmt): 
                                        $unpaidAmt = max(0, (float)$stmt['total_amount'] - (float)$stmt['paid_amount']);
                                        $isSettledSoa = ($stmt['status'] === 'settled' || $unpaidAmt <= 0);
                                        $cutoffStr = !empty($stmt['cutoff_datetime']) ? $stmt['cutoff_datetime'] : ($stmt['due_date'] . ' 18:00:00');
                                    ?>
                                    <tr>
                                        <td class="font-weight-bold text-dark text-nowrap"><?= htmlspecialchars($stmt['statement_code']) ?></td>
                                        <td class="small text-nowrap">
                                            <?= date('M d', strtotime($stmt['cycle_start'])) ?> &ndash; <?= date('M d, Y', strtotime($stmt['cycle_end'])) ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <?php if ($isSettledSoa): ?>
                                                <span class="font-weight-bold text-success">0 ₫</span>
                                                <div class="text-muted" style="font-size: 11px;">Paid: <?= format_vnd($stmt['total_amount']) ?></div>
                                            <?php else: ?>
                                                <span class="font-weight-bold text-danger"><?= format_vnd($unpaidAmt) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="small font-weight-bold <?= $stmt['status'] === 'overdue' ? 'text-danger' : 'text-dark' ?>">
                                                18:00 &bull; <?= date('M d, Y', strtotime($cutoffStr)) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($stmt['status'] === 'settled'): ?>
                                                <span class="badge badge-success"><i class="fas fa-check mr-1"></i> Settled</span>
                                            <?php elseif ($stmt['status'] === 'overdue'): ?>
                                                <span class="badge badge-danger"><i class="fas fa-exclamation-circle mr-1"></i> Overdue (Credit Hold)</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning text-dark"><i class="fas fa-clock mr-1"></i> Due 5th 18:00</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($stmt['status'] !== 'settled'): ?>
                                                <form action="<?= BASE_URL ?>/app/handlers/settle_statement.php" method="POST" class="d-inline">
                                                    <input type="hidden" name="action" value="settle_soa">
                                                    <input type="hidden" name="statement_id" value="<?= $stmt['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-primary py-1 px-2 font-weight-bold" style="background:#005baa; border-color:#005baa;">
                                                        <i class="fas fa-credit-card mr-1"></i> Pay VNPAY
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-success small font-weight-bold"><i class="fas fa-check-circle"></i> Reconciled</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">No billing statements generated yet. Statements are issued automatically at the end of each billing cycle.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px; padding: 14px 24px;">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" style="border-radius: 6px;">Close</button>
                </div>
            </div>
        </div>
    </div>

<?php include INCLUDES_PATH . '/footer.php'; ?>


