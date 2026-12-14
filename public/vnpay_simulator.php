<?php
/**
 * vnpay_simulator.php
 * VNPAY Payment Gateway Sandbox Simulator for Localhost & Offline Defense Demo
 * Safely simulates VNPAY v2.1.0 checkout with authentic HMAC-SHA512 signature (vnp_SecureHash)
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../bootstrap.php';
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once ROOT_PATH . '/app/services/VNPayPaymentService.php';

$vnpay = new VNPayPaymentService();

// Retrieve VNPAY v2.1.0 request parameters
$tmnCode   = $_REQUEST['vnp_TmnCode'] ?? $vnpay->getTmnCode();
$txnRef    = $_REQUEST['vnp_TxnRef'] ?? ('0_' . time());
$amountRaw = (int)($_REQUEST['vnp_Amount'] ?? 0);
$amountVnd = $amountRaw / 100;
$orderInfo = $_REQUEST['vnp_OrderInfo'] ?? 'Payment for order - Dong Khoi Store';
$returnUrl = $_REQUEST['vnp_ReturnUrl'] ?? $vnpay->getReturnUrl();
$bankCode  = strtoupper(trim($_REQUEST['vnp_BankCode'] ?? 'NCB'));
if ($bankCode === '') {
    $bankCode = 'NCB';
}

// Extract numeric order ID for display
$orderId = 0;
if (strpos($txnRef, '_') !== false) {
    $orderId = (int)explode('_', $txnRef)[0];
} else {
    $orderId = (int)$txnRef;
}

// Handle simulated payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'] ?? 'success';
    $selectedBank = strtoupper(trim($_POST['bank_code'] ?? $bankCode)) ?: 'NCB';
    $cardType = ($_POST['pay_tab'] ?? 'atm') === 'qr' ? 'QRCODE' : 'ATM';

    $responseCode  = ($action === 'success') ? '00' : '24';
    $tranStatus    = ($action === 'success') ? '00' : '02';
    $transactionNo = ($action === 'success') ? (string)mt_rand(14000000, 19999999) : '0';
    $bankTranNo    = ($action === 'success') ? ('VNP' . date('YmdHis')) : '';

    $responseParams = [
        'vnp_Amount'            => (string)$amountRaw,
        'vnp_BankCode'          => $selectedBank,
        'vnp_BankTranNo'        => $bankTranNo,
        'vnp_CardType'          => $cardType,
        'vnp_OrderInfo'         => $orderInfo,
        'vnp_PayDate'           => date('YmdHis'),
        'vnp_ResponseCode'      => $responseCode,
        'vnp_TmnCode'           => $tmnCode,
        'vnp_TransactionNo'     => $transactionNo,
        'vnp_TransactionStatus' => $tranStatus,
        'vnp_TxnRef'            => $txnRef,
    ];

    $signedReturnUrl = $vnpay->createSignedReturnUrl($returnUrl, $responseParams);
    header('Location: ' . $signedReturnUrl);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VNPAY Sandbox Payment Gateway - Dong Khoi Store</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/all.css">
    <style>
        :root {
            --vnpay-blue: #005baa;
            --vnpay-red: #ed1c24;
            --vnpay-bg: #f1f5f9;
        }
        body {
            background: var(--vnpay-bg);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #1e293b;
            min-height: 100vh;
        }
        .vnp-header {
            background: #ffffff;
            border-bottom: 3px solid var(--vnpay-blue);
            padding: 14px 0;
            box-shadow: 0 2px 10px rgba(0, 91, 170, 0.08);
        }
        .vnp-logo {
            font-weight: 900;
            font-size: 24px;
            letter-spacing: -0.5px;
        }
        .vnp-logo .vn { color: var(--vnpay-red); }
        .vnp-logo .pay { color: var(--vnpay-blue); }
        .vnp-logo .qr {
            font-size: 11px;
            font-weight: 800;
            vertical-align: super;
            color: var(--vnpay-red);
            margin-left: 2px;
        }
        .vnp-card {
            background: #ffffff;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
            overflow: hidden;
        }
        .vnp-summary {
            background: linear-gradient(160deg, #005baa 0%, #003e7e 100%);
            color: #ffffff;
            padding: 28px;
        }
        .vnp-amount {
            font-size: 30px;
            font-weight: 800;
            color: #ffd839;
        }
        .vnp-tab-btn {
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            padding: 10px 14px;
            font-weight: 700;
            color: #334155;
            background: #fff;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .vnp-tab-btn.active {
            border-color: var(--vnpay-blue);
            background: #eff6ff;
            color: var(--vnpay-blue);
        }
        .btn-vnp-pay {
            background: linear-gradient(135deg, #005baa 0%, #0073d6 100%);
            border: none;
            color: #fff;
            font-weight: 700;
            padding: 12px 20px;
            border-radius: 10px;
        }
        .btn-vnp-pay:hover {
            background: linear-gradient(135deg, #00498a 0%, #005baa 100%);
            color: #fff;
        }
        .qr-mock-box {
            width: 190px;
            height: 190px;
            margin: 0 auto;
            border: 3px solid var(--vnpay-blue);
            border-radius: 12px;
            background:
                repeating-linear-gradient(90deg, #0f172a 0 8px, transparent 8px 16px),
                repeating-linear-gradient(0deg, #0f172a 0 8px, #fff 8px 16px);
            background-blend-mode: multiply;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        .qr-center-badge {
            background: #fff;
            padding: 6px 10px;
            border-radius: 8px;
            font-weight: 900;
            font-size: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.18);
        }
    </style>
</head>
<body>
    <header class="vnp-header">
        <div class="container d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <div class="vnp-logo"><span class="vn">VN</span><span class="pay">PAY</span><span class="qr">QR</span></div>
                <span class="badge badge-warning text-dark ml-3 px-2 py-1 font-weight-bold">
                    <i class="fas fa-flask mr-1"></i> SANDBOX SIMULATOR (v2.1.0 • HMAC-SHA512)
                </span>
            </div>
            <div class="small text-muted font-weight-bold">
                <i class="fas fa-clock text-primary mr-1"></i> Expires in <span id="countdown" class="text-danger">14:59</span>
            </div>
        </div>
    </header>

    <main class="container my-4">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="vnp-card">
                    <div class="row no-gutters">
                        <!-- Left: Order Info -->
                        <div class="col-md-5 vnp-summary d-flex flex-column justify-content-between">
                            <div>
                                <div class="text-uppercase small font-weight-bold" style="opacity:0.8; letter-spacing:0.6px;">
                                    Payment Summary
                                </div>
                                <h4 class="font-weight-bold text-white mt-1 mb-4">Dong Khoi Store (B2B)</h4>

                                <div class="mb-3">
                                    <div class="small" style="opacity:0.8;">Amount to Pay</div>
                                    <div class="vnp-amount"><?= format_vnd($amountVnd) ?></div>
                                </div>

                                <hr style="border-color: rgba(255,255,255,0.2);">

                                <div class="small mb-2">
                                    <span style="opacity:0.75;">Order Reference:</span><br>
                                    <strong>#<?= str_pad($orderId, 5, '0', STR_PAD_LEFT) ?></strong> (<code><?= htmlspecialchars($txnRef) ?></code>)
                                </div>
                                <div class="small mb-2">
                                    <span style="opacity:0.75;">Description:</span><br>
                                    <span><?= htmlspecialchars($orderInfo) ?></span>
                                </div>
                                <div class="small mb-2">
                                    <span style="opacity:0.75;">Terminal ID (TMN):</span>
                                    <strong><?= htmlspecialchars($tmnCode) ?></strong>
                                </div>
                            </div>

                            <div class="mt-4 pt-3" style="border-top: 1px solid rgba(255,255,255,0.2); font-size: 12px; opacity: 0.9;">
                                <i class="fas fa-shield-alt mr-1 text-warning"></i>
                                Callback returns to <code>vnpay_return.php</code> with verified <strong>HMAC-SHA512</strong> checksum.
                            </div>
                        </div>

                        <!-- Right: Payment Method Form -->
                        <div class="col-md-7 p-4 p-md-5">
                            <h5 class="font-weight-bold mb-3 text-dark">
                                <i class="fas fa-credit-card text-primary mr-2"></i> Select Sandbox Payment Method
                            </h5>

                            <div class="d-flex mb-4" style="gap: 10px;">
                                <button type="button" class="vnp-tab-btn active flex-fill" id="tabAtmBtn" onclick="switchVnpTab('atm')">
                                    <i class="fas fa-university mr-1"></i> Domestic ATM (NCB Test)
                                </button>
                                <button type="button" class="vnp-tab-btn flex-fill" id="tabQrBtn" onclick="switchVnpTab('qr')">
                                    <i class="fas fa-qrcode mr-1"></i> VNPAY-QR App
                                </button>
                            </div>

                            <form method="POST" action="">
                                <input type="hidden" name="vnp_TmnCode" value="<?= htmlspecialchars($tmnCode) ?>">
                                <input type="hidden" name="vnp_TxnRef" value="<?= htmlspecialchars($txnRef) ?>">
                                <input type="hidden" name="vnp_Amount" value="<?= htmlspecialchars((string)$amountRaw) ?>">
                                <input type="hidden" name="vnp_OrderInfo" value="<?= htmlspecialchars($orderInfo) ?>">
                                <input type="hidden" name="vnp_ReturnUrl" value="<?= htmlspecialchars($returnUrl) ?>">
                                <input type="hidden" name="pay_tab" id="payTabInput" value="atm">

                                <!-- ATM Card Panel -->
                                <div id="panelAtm">
                                    <div class="alert alert-info py-2 px-3 small mb-3">
                                        <i class="fas fa-info-circle mr-1"></i> Pre-filled official VNPAY Sandbox test card (<strong>NCB Bank</strong>).
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-5">
                                            <label class="small font-weight-bold">Bank</label>
                                            <select name="bank_code" class="form-control form-control-sm">
                                                <option value="NCB" selected>NCB (Sandbox Test)</option>
                                                <option value="VCB">Vietcombank (VCB)</option>
                                                <option value="BIDV">BIDV</option>
                                                <option value="VNPAYQR">VNPAYQR</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-7">
                                            <label class="small font-weight-bold">Card Number</label>
                                            <input type="text" class="form-control form-control-sm" value="9704198526191432198" readonly>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-5">
                                            <label class="small font-weight-bold">Cardholder Name</label>
                                            <input type="text" class="form-control form-control-sm" value="NGUYEN VAN A" readonly>
                                        </div>
                                        <div class="form-group col-md-3">
                                            <label class="small font-weight-bold">Issue Date</label>
                                            <input type="text" class="form-control form-control-sm" value="07/15" readonly>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label class="small font-weight-bold">Test OTP</label>
                                            <input type="text" class="form-control form-control-sm font-weight-bold text-success" value="123456">
                                        </div>
                                    </div>
                                </div>

                                <!-- QR Code Panel -->
                                <div id="panelQr" style="display:none;" class="text-center py-2 mb-3">
                                    <div class="qr-mock-box mb-3">
                                        <div class="qr-center-badge"><span style="color:#ed1c24;">VN</span><span style="color:#005baa;">PAY</span></div>
                                    </div>
                                    <p class="small text-muted mb-0">
                                        Scan with any Vietnamese Banking App (Sandbox Simulation) then click <strong>Confirm Payment</strong> below.
                                    </p>
                                </div>

                                <div class="d-flex flex-column flex-sm-row mt-4" style="gap: 10px;">
                                    <button type="submit" name="action" value="success" class="btn btn-vnp-pay flex-fill">
                                        <i class="fas fa-check-circle mr-1"></i> Confirm &amp; Pay <?= format_vnd($amountVnd) ?> (Success 00)
                                    </button>
                                    <button type="submit" name="action" value="cancel" class="btn btn-outline-danger font-weight-bold px-4" style="border-radius: 10px;">
                                        <i class="fas fa-times mr-1"></i> Cancel (24)
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        function switchVnpTab(tab) {
            document.getElementById('payTabInput').value = tab;
            document.getElementById('panelAtm').style.display = (tab === 'atm') ? 'block' : 'none';
            document.getElementById('panelQr').style.display  = (tab === 'qr')  ? 'block' : 'none';
            document.getElementById('tabAtmBtn').classList.toggle('active', tab === 'atm');
            document.getElementById('tabQrBtn').classList.toggle('active', tab === 'qr');
        }
        var secs = 899;
        setInterval(function () {
            if (secs <= 0) return;
            secs--;
            var m = String(Math.floor(secs / 60)).padStart(2, '0');
            var s = String(secs % 60).padStart(2, '0');
            var el = document.getElementById('countdown');
            if (el) el.textContent = m + ':' + s;
        }, 1000);
    </script>
</body>
</html>
