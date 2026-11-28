<?php
/**
 * contract_actions.php
 * Handles Two-Way B2B Master Contract actions for Wholesale Distributors:
 *  - propose_contract: Submit standing contract proposal + recurring SKU basket
 *  - sign_contract: Digitally sign & activate pending_signature contract
 *  - load_contract_basket: 1-Click load standing SKU template into wholesale cart
 *  - toggle_pause: Temporarily pause or resume scheduled fleet releases
 */

if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/public/login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/public/my-account.php');
    exit;
}

$conn = getDbConnection();
$standingService = new StandingAgreementService($conn);
$userId = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'propose_contract') {
    $daysArr = $_POST['delivery_days_arr'] ?? ['mon', 'thu'];
    $daysStr = (is_array($daysArr) && !empty($daysArr)) ? implode(',', $daysArr) : 'mon,thu';

    // Parse optional Standing SKU Template rows
    $templateItems = [];
    $pids = $_POST['sku_pid'] ?? [];
    $qtys = $_POST['sku_qty'] ?? [];
    if (is_array($pids) && is_array($qtys)) {
        $merged = [];
        foreach ($pids as $idx => $rawPid) {
            $pid = intval($rawPid);
            $qty = max(5, intval($qtys[$idx] ?? 5)); // Distributor MOQ = 5 cases
            if ($pid > 0) {
                $merged[$pid] = ($merged[$pid] ?? 0) + $qty;
            }
        }
        foreach ($merged as $pid => $qty) {
            $templateItems[] = ['product_id' => $pid, 'qty' => $qty];
        }
    }

    $newId = $standingService->submitDistributorProposal($userId, [
        'title'                => trim($_POST['title'] ?? 'B2B Master Wholesale Distribution Agreement'),
        'frequency'            => $_POST['frequency'] ?? 'weekly',
        'delivery_days'        => $daysStr,
        'duration_months'      => intval($_POST['duration_months'] ?? 6),
        'recurring_budget'     => floatval($_POST['recurring_budget'] ?? 30000000),
        'desired_credit_limit' => floatval($_POST['desired_credit_limit'] ?? 30000000),
        'notes'                => trim($_POST['notes'] ?? ''),
        'template_items'       => $templateItems
    ]);

    if ($newId) {
        $_SESSION['flash_account_success'] = "Your B2B Standing Supply Contract proposal has been submitted! Administration will review your credit limit and issue the E-Contract for digital signature.";
    } else {
        $_SESSION['flash_account_error'] = "Unable to submit contract proposal. Please verify your inputs and try again.";
    }
    header('Location: ' . BASE_URL . '/public/my-account.php');
    exit;
}

if ($action === 'sign_contract') {
    $agreementId = intval($_POST['agreement_id'] ?? 0);
    $signerName  = trim($_POST['signer_name'] ?? '');
    $agreeTerms  = !empty($_POST['agree_terms']);
    $depositConf = !empty($_POST['deposit_confirmed']);

    if (!$agreeTerms) {
        $_SESSION['flash_contract_error'] = "You must agree to the Master Supply Terms and the fixed 30-day billing policy (18:00 on the 5th monthly cutoff) before signing.";
        header('Location: ' . BASE_URL . '/public/contract-view.php?id=' . $agreementId);
        exit;
    }

    $res = $standingService->signAndActivateContract($agreementId, $userId, $signerName, $depositConf);
    if ($res['success']) {
        $_SESSION['flash_contract_success'] = $res['message'];
    } else {
        $_SESSION['flash_contract_error'] = $res['message'];
    }
    header('Location: ' . BASE_URL . '/public/contract-view.php?id=' . $agreementId);
    exit;
}

if ($action === 'load_contract_basket') {
    $agreementId = intval($_POST['agreement_id'] ?? 0);
    $agr = $agreementId > 0
        ? $standingService->getAgreementById($agreementId)
        : $standingService->getLatestAgreementForUser($userId);

    if (!$agr || (int)$agr['user_id'] !== $userId) {
        $_SESSION['flash_account_error'] = "Standing contract not found.";
        header('Location: ' . BASE_URL . '/public/my-account.php');
        exit;
    }

    $tplItems = $agr['decoded_template_items'] ?? [];
    if (empty($tplItems)) {
        $_SESSION['flash_account_error'] = "This contract does not have a Standing SKU Basket configured yet.";
        header('Location: ' . BASE_URL . '/public/my-account.php');
        exit;
    }

    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    $loadedCount = 0;
    foreach ($tplItems as $ti) {
        $pid = (int)$ti['product_id'];
        $qty = max(5, (int)$ti['qty']);
        $pRes = $conn->query("SELECT stock_quantity, conversion_rate, storage_type, status, approval_status FROM products WHERE id = $pid LIMIT 1");
        if ($pRes && $pRow = $pRes->fetch_assoc()) {
            if ($pRow['status'] !== 'active' || $pRow['approval_status'] !== 'approved') {
                continue;
            }
            $isStorable = (!isset($pRow['storage_type']) || $pRow['storage_type'] !== 'non_storable');
            $conv = max(1, (int)($pRow['conversion_rate'] ?? 1));
            $maxCases = $isStorable ? (int)floor(max(0, (int)$pRow['stock_quantity']) / $conv) : 9999;
            if ($maxCases <= 0) {
                continue;
            }
            $finalCases = min($qty, $maxCases);
            $cartKey = build_cart_key($pid, 'box');
            $_SESSION['cart'][$cartKey] = $finalCases;
            $loadedCount++;
        }
    }

    if ($loadedCount > 0) {
        header('Location: ' . BASE_URL . '/public/cart.php');
        exit;
    } else {
        $_SESSION['flash_account_error'] = "None of the template SKUs currently have available full-case stock in warehouse.";
        header('Location: ' . BASE_URL . '/public/my-account.php');
        exit;
    }
}

if ($action === 'toggle_pause') {
    $agreementId = intval($_POST['agreement_id'] ?? 0);
    $res = $standingService->toggleBuyerContractPause($agreementId, $userId);
    if ($res['success']) {
        $_SESSION['flash_account_success'] = $res['message'];
    } else {
        $_SESSION['flash_account_error'] = $res['message'];
    }
    header('Location: ' . BASE_URL . '/public/my-account.php');
    exit;
}

header('Location: ' . BASE_URL . '/public/my-account.php');
exit;
