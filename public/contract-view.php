<?php
/**
 * contract-view.php
 * Printable B2B Master Wholesale Distribution E-Contract & Digital Signature Portal
 */

if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';

$conn = getDbConnection();
$standingService = new StandingAgreementService($conn);

$userId  = (int)$_SESSION['user_id'];
$isAdmin = (($_SESSION['role'] ?? '') === 'admin');
$agrId   = intval($_GET['id'] ?? 0);

$agr = ($agrId > 0) ? $standingService->getAgreementById($agrId) : $standingService->getLatestAgreementForUser($userId);

if (!$agr || (!$isAdmin && (int)$agr['user_id'] !== $userId)) {
    $_SESSION['flash_account_error'] = "Contract document not found or access denied.";
    header('Location: ' . ($isAdmin ? BASE_URL . '/admin/standing-agreements.php' : BASE_URL . '/public/my-account.php'));
    exit;
}

$flashSuccess = $_SESSION['flash_contract_success'] ?? '';
$flashError   = $_SESSION['flash_contract_error'] ?? '';
unset($_SESSION['flash_contract_success'], $_SESSION['flash_contract_error']);

$statusBadges = [
    'pending_review'    => ['Under Administration Review', 'warning text-dark'],
    'pending_signature' => ['Awaiting Partner Digital Signature', 'info'],
    'active'            => ['Digitally Signed & Active', 'success'],
    'paused'            => ['Temporarily Paused', 'secondary'],
    'completed'         => ['Completed', 'dark'],
    'cancelled'         => ['Cancelled', 'danger'],
    'rejected'          => ['Declined', 'danger'],
];
$stMeta = $statusBadges[$agr['status']] ?? [ucfirst($agr['status']), 'secondary'];
$tplItems = $agr['decoded_template_items'] ?? [];
$approvedCredit = (float)($agr['approved_credit_limit'] ?? $agr['user_credit_limit'] ?? 20000000);
$reqDeposit     = (float)($agr['required_deposit'] ?? 0);

$page_name  = 'contract-view';
$page_title = 'Master Contract #' . $agr['agreement_code'] . ' - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

<style>
.contract-paper {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 12px;
    padding: 48px 52px;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
    color: #1e293b;
    line-height: 1.7;
}
.contract-article-title {
    font-size: 15px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #0f172a;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 6px;
    margin-top: 26px;
    margin-bottom: 12px;
}
.digital-seal {
    display: inline-block;
    border: 2px double #16a34a;
    color: #16a34a;
    padding: 8px 16px;
    border-radius: 8px;
    font-weight: 800;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    background: #f0fdf4;
}
@media (max-width: 767px) {
    .contract-paper { padding: 24px 18px; }
}
@media print {
    .main-top, .main-header, .top-search, .all-title-box, footer, .footer-copyright, #back-to-top, .no-print {
        display: none !important;
    }
    body { background: #fff !important; }
    .contract-paper { border: none !important; box-shadow: none !important; padding: 0 !important; }
}
</style>

<div class="all-title-box no-print">
    <div class="container">
        <div class="row">
            <div class="col-lg-12">
                <h2>B2B Master Distribution Agreement</h2>
                <ul class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                    <li class="breadcrumb-item"><a href="<?= $isAdmin ? BASE_URL . '/admin/standing-agreements.php' : BASE_URL . '/public/my-account.php' ?>"><?= $isAdmin ? 'Admin Contracts' : 'My Account' ?></a></li>
                    <li class="breadcrumb-item active">#<?= htmlspecialchars($agr['agreement_code']) ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<div class="container my-4">
    <!-- Action Toolbar -->
    <div class="d-flex justify-content-between align-items-center flex-wrap mb-3 no-print" style="gap: 10px;">
        <a href="<?= $isAdmin ? BASE_URL . '/admin/standing-agreements.php' : BASE_URL . '/public/my-account.php' ?>" class="btn btn-outline-secondary btn-sm font-weight-bold">
            <i class="fas fa-arrow-left mr-1"></i> Back to <?= $isAdmin ? 'Standing Contracts' : 'My Account' ?>
        </a>
        <div class="d-flex align-items-center" style="gap: 8px;">
            <span class="badge badge-<?= $stMeta[1] ?> px-3 py-2" style="font-size: 13px;">
                Status: <?= htmlspecialchars($stMeta[0]) ?>
            </span>
            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm font-weight-bold">
                <i class="fas fa-print mr-1"></i> Print / Save PDF
            </button>
        </div>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success shadow-sm no-print"><i class="fas fa-check-circle mr-1"></i> <?= htmlspecialchars($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger shadow-sm no-print"><i class="fas fa-exclamation-triangle mr-1"></i> <?= htmlspecialchars($flashError) ?></div>
    <?php endif; ?>

    <!-- Formal Master Contract Paper -->
    <div class="contract-paper">
        <div class="text-center border-bottom pb-4 mb-4">
            <div class="text-uppercase small font-weight-bold text-muted">Socialist Republic of Vietnam &bull; Independence – Freedom – Happiness</div>
            <h3 class="font-weight-bold text-dark mt-2 mb-1" style="letter-spacing: 0.5px;">MASTER WHOLESALE DISTRIBUTION &amp; STANDING SUPPLY AGREEMENT</h3>
            <div class="font-weight-bold text-primary">Contract Reference No: #<?= htmlspecialchars($agr['agreement_code']) ?></div>
            <small class="text-muted">Title: <?= htmlspecialchars($agr['title']) ?> &bull; Effective Term: <?= date('d/m/Y', strtotime($agr['start_date'])) ?> to <?= date('d/m/Y', strtotime($agr['end_date'])) ?></small>
        </div>

        <!-- Contracting Parties -->
        <div class="row mb-3">
            <div class="col-md-6 mb-3 mb-md-0">
                <div class="p-3 rounded bg-light border h-100">
                    <h6 class="font-weight-bold text-uppercase text-primary mb-2">Party A — Wholesale Supplier</h6>
                    <div><strong>DONG KHOI STORE B2B DISTRIBUTION HUB</strong></div>
                    <div class="small">Address: Dong Khoi Central Warehouse, Ninh Kieu District, Can Tho City</div>
                    <div class="small">Hotline: 09 730 25 730 &bull; Email: support@dongkhoistore.vn</div>
                    <div class="small">Represented by: <strong>Warehouse &amp; B2B Credit Administration</strong></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="p-3 rounded bg-light border h-100">
                    <h6 class="font-weight-bold text-uppercase text-primary mb-2">Party B — Wholesale Distributor Partner</h6>
                    <div><strong><?= htmlspecialchars($agr['institution_name'] ?: $agr['username']) ?></strong></div>
                    <div class="small">Account Representative: <strong><?= htmlspecialchars($agr['username']) ?></strong> (ID #<?= (int)$agr['user_id'] ?>)</div>
                    <div class="small">Phone: <?= htmlspecialchars($agr['contact_phone'] ?: 'N/A') ?> &bull; Email: <?= htmlspecialchars($agr['email']) ?></div>
                    <div class="small">Receiving Warehouse: <?= htmlspecialchars($agr['shipping_address'] ?: 'Registered Partner Facility') ?></div>
                </div>
            </div>
        </div>

        <!-- Article 1 -->
        <div class="contract-article-title">Article 1. Wholesale Case Management &amp; Volume Discount Schedule</div>
        <p class="small mb-2">
            1.1. Party B operates as an authorized <strong>Tier-1 Wholesale Distributor</strong>. All procurement under this Agreement is managed strictly in sealed master cases (<strong>Box / Sack</strong>) with a Minimum Order Quantity (<strong>MOQ</strong>) of <strong>5 cases per SKU</strong>.
        </p>
        <p class="small mb-3">
            1.2. Party A grants Party B automatic wholesale volume discounts per order line: <strong>5–19 cases: 5% off</strong> &bull; <strong>20–49 cases: 10% off</strong> &bull; <strong>50–99 cases: 15% off</strong> &bull; <strong>100+ cases: 20% off</strong>.
        </p>

        <?php if (!empty($tplItems)): ?>
        <div class="mb-3">
            <div class="small font-weight-bold text-dark mb-2"><i class="fas fa-boxes text-primary mr-1"></i> Appendix 1A — Registered Standing SKU Basket (1-Click Release Template):</div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0 small">
                    <thead class="thead-light">
                        <tr>
                            <th>SKU</th>
                            <th>Product Description</th>
                            <th class="text-center">Case Spec</th>
                            <th class="text-center">Standing Qty</th>
                            <th class="text-right">Net Case Rate</th>
                            <th class="text-right">Est. Line Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $basketSum = 0; foreach ($tplItems as $ti): $basketSum += $ti['line_total']; ?>
                        <tr>
                            <td><code><?= htmlspecialchars($ti['sku']) ?></code></td>
                            <td><strong><?= htmlspecialchars($ti['name']) ?></strong></td>
                            <td class="text-center">1 <?= htmlspecialchars($ti['box_unit']) ?> = <?= (int)$ti['conversion_rate'] ?> <?= htmlspecialchars($ti['base_unit']) ?></td>
                            <td class="text-center font-weight-bold"><?= (int)$ti['qty'] ?> <?= htmlspecialchars($ti['box_unit']) ?> (-<?= (int)$ti['discount_pct'] ?>%)</td>
                            <td class="text-right"><?= format_vnd($ti['net_unit_price']) ?></td>
                            <td class="text-right font-weight-bold"><?= format_vnd($ti['line_total']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="bg-light font-weight-bold">
                            <td colspan="5" class="text-right">Estimated Value per Scheduled Release:</td>
                            <td class="text-right text-primary"><?= format_vnd($basketSum) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Article 2 -->
        <div class="contract-article-title">Article 2. Scheduled Fleet Delivery &amp; Order Consolidation</div>
        <ul class="small mb-2 pl-4">
            <li><strong>Service Coverage:</strong> All districts within <strong>Can Tho City</strong> (dispatched directly from Dong Khoi Central Warehouse — Ambient, Chilled 0–4°C &amp; Frozen -18°C zones).</li>
            <li><strong>Release Cadence:</strong> <strong><?= ucfirst($agr['frequency']) ?></strong> fleet dispatch on fixed delivery days: <strong><?= strtoupper($agr['delivery_days']) ?></strong>.</li>
            <li><strong>Order Consolidation Cutoff:</strong> <strong>18:00 on the calendar day preceding</strong> each scheduled delivery date. All orders merged prior to cutoff qualify for <strong>0 ₫ Free Fleet Shipping</strong>.</li>
            <li><strong>Special Dock / Cold-Chain Instructions:</strong> <?= htmlspecialchars($agr['notes'] ?: 'Standard commercial dock handover during 06:00 – 18:00.') ?></li>
        </ul>

        <!-- Article 3 -->
        <div class="contract-article-title">Article 3. Trade Credit Line, Security Deposit &amp; Fixed 30-Day Settlement Cutoff</div>
        <div class="p-3 rounded border mb-2" style="background: #f8fafc;">
            <div class="row text-center small">
                <div class="col-md-4 mb-2 mb-md-0 border-right">
                    <span class="text-muted d-block text-uppercase font-weight-bold">Approved Credit Line</span>
                    <strong class="text-primary" style="font-size: 16px;"><?= format_vnd($approvedCredit) ?></strong>
                </div>
                <div class="col-md-4 mb-2 mb-md-0 border-right">
                    <span class="text-muted d-block text-uppercase font-weight-bold">Escrow Security Deposit</span>
                    <strong class="text-dark" style="font-size: 16px;"><?= $reqDeposit > 0 ? format_vnd($reqDeposit) : '0 ₫ (Waived)' ?></strong>
                </div>
                <div class="col-md-4">
                    <span class="text-muted d-block text-uppercase font-weight-bold">Mandatory SOA Settlement Cutoff</span>
                    <strong class="text-danger" style="font-size: 15px;">18:00 &bull; 5th of Every Month</strong>
                </div>
            </div>
        </div>
        <ul class="small mb-2 pl-4">
            <li><strong>Fixed 30-Day Monthly Billing Cycle:</strong> All deferred wholesale orders and split-credit balances dispatched within a calendar month (Day 01 through month-end) are consolidated into a single <strong>Statement of Account (SOA)</strong>.</li>
            <li><strong>Strict Settlement Deadline:</strong> Party B shall settle 100% of the issued monthly SOA no later than <strong>18:00 on the 5th day of the immediately following month</strong> via Corporate Bank Transfer, VNPAY, or MoMo B2B Wallet.</li>
            <li><strong>Over-Limit &amp; Late Settlement Enforcement:</strong> Orders exceeding remaining credit require a minimum <strong>30% upfront security down-payment</strong>. Any SOA remaining unsettled after <strong>18:00 on the 5th</strong> automatically places Party B's credit line on <strong>Credit Hold</strong> until reconciled.</li>
        </ul>

        <!-- Article 4 -->
        <div class="contract-article-title">Article 4. Handover Verification &amp; Claims SLA</div>
        <p class="small mb-4">
            Both parties' representatives (Fleet Driver and Receiving Warehouse Officer) shall inspect seal integrity and case counts upon unloading. Any case shortage or transit damage must be logged via the <strong>Delivery Dispute Portal</strong> within 24 hours with a photo of the co-signed delivery manifest for priority redelivery or direct SOA credit deduction.
        </p>

        <!-- Signatures Block -->
        <div class="row text-center mt-4 pt-4 border-top">
            <div class="col-md-6 mb-4 mb-md-0">
                <h6 class="font-weight-bold text-uppercase small">For Party A — Dong Khoi Store</h6>
                <?php if (in_array($agr['status'], ['pending_signature', 'active', 'paused', 'completed'], true)): ?>
                    <div class="my-3">
                        <span class="digital-seal"><i class="fas fa-check-circle mr-1"></i> Approved &amp; Issued by Administration</span>
                    </div>
                    <div class="small font-weight-bold">B2B Supply Chain &amp; Credit Control</div>
                    <div class="small text-muted">Issued: <?= date('d/m/Y H:i', strtotime($agr['updated_at'] ?? $agr['created_at'])) ?></div>
                <?php else: ?>
                    <div class="my-4 text-muted small font-italic">(Pending Administration Review &amp; Credit Approval)</div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <h6 class="font-weight-bold text-uppercase small">For Party B — <?= htmlspecialchars($agr['institution_name'] ?: $agr['username']) ?></h6>
                <?php if (!empty($agr['signed_at'])): ?>
                    <div class="my-3">
                        <span class="digital-seal" style="border-color: #0b74e5; color: #0b74e5; background: #eff6ff;">
                            <i class="fas fa-feather-alt mr-1"></i> Digitally Signed &amp; Accepted
                        </span>
                    </div>
                    <div class="small font-weight-bold"><?= htmlspecialchars($agr['signed_by_name']) ?></div>
                    <div class="small text-muted">Timestamp: <?= date('d/m/Y H:i:s', strtotime($agr['signed_at'])) ?></div>
                <?php else: ?>
                    <div class="my-4 text-muted small font-italic">(Awaiting Authorized Partner E-Signature)</div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$isAdmin && (int)$agr['user_id'] === $userId && $agr['status'] === 'pending_signature'): ?>
        <!-- Interactive Digital Signature Box for User 1 -->
        <div class="mt-4 p-4 rounded border border-primary no-print" style="background: #eff6ff;">
            <h5 class="font-weight-bold text-primary mb-2"><i class="fas fa-file-signature mr-2"></i> Partner Digital Signature &amp; Contract Activation</h5>
            <p class="small text-muted mb-3">
                Review the approved credit limit and fixed 30-day billing schedule above. Signing below immediately activates your trade credit line and generates your upcoming 4 weeks of scheduled fleet delivery batches.
            </p>
            <form action="<?= BASE_URL ?>/app/handlers/contract_actions.php" method="POST">
                <input type="hidden" name="action" value="sign_contract">
                <input type="hidden" name="agreement_id" value="<?= (int)$agr['id'] ?>">

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label class="font-weight-bold small text-dark">Authorized Signatory Full Name &amp; Title <span class="text-danger">*</span></label>
                        <input type="text" name="signer_name" class="form-control" placeholder="e.g. Nguyen Van A — Purchasing Director" value="<?= htmlspecialchars($agr['username']) ?>" required>
                    </div>
                    <?php if ($reqDeposit > 0): ?>
                    <div class="form-group col-md-6">
                        <label class="font-weight-bold small text-danger">Escrow Security Deposit Required: <?= format_vnd($reqDeposit) ?></label>
                        <div class="custom-control custom-checkbox mt-2">
                            <input type="checkbox" class="custom-control-input" id="chk_deposit" name="deposit_confirmed" value="1" required>
                            <label class="custom-control-label small font-weight-bold text-dark" for="chk_deposit">
                                Confirm Escrow Security Deposit transfer (<?= format_vnd($reqDeposit) ?>) via Corporate Wire / MoMo B2B
                            </label>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="custom-control custom-checkbox mb-3">
                    <input type="checkbox" class="custom-control-input" id="chk_terms" name="agree_terms" value="1" required>
                    <label class="custom-control-label small font-weight-bold text-dark" for="chk_terms">
                        I accept all articles of Master Contract #<?= htmlspecialchars($agr['agreement_code']) ?>, including full-case wholesale ordering (MOQ 5 cases) and the mandatory 30-day SOA settlement cutoff at <strong>18:00 on the 5th of every month</strong>.
                    </label>
                </div>

                <button type="submit" class="btn btn-primary font-weight-bold px-4">
                    <i class="fas fa-signature mr-1"></i> Digitally Sign &amp; Activate Master Contract
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include INCLUDES_PATH . '/footer.php'; ?>
