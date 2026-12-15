<?php
/**
 * VNPayPaymentService.php
 * Official VNPay Payment Gateway Integration (v2.1.0 / Sandbox)
 * Dong Khoi Store (B2B FMCG Hub)
 */

class VNPayPaymentService {
    private string $tmnCode;
    private string $hashSecret;
    private string $vnpUrl;
    private string $returnUrl;
    private string $apiUrl;
    private bool $simulatorMode;
    private string $dynamicAppUrl;

    public function __construct() {
        $this->tmnCode       = $_ENV['VNPAY_TMN_CODE'] ?? getenv('VNPAY_TMN_CODE') ?: '6GDEDSJU';
        $this->hashSecret    = $_ENV['VNPAY_HASH_SECRET'] ?? getenv('VNPAY_HASH_SECRET') ?: 'KVOTAGNYZOLUUHIORFYABBJTCJPCDOHX';
        $this->vnpUrl        = $_ENV['VNPAY_URL'] ?? getenv('VNPAY_URL') ?: 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html';
        $this->apiUrl        = $_ENV['VNPAY_API_URL'] ?? getenv('VNPAY_API_URL') ?: 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction';
        $this->simulatorMode = filter_var($_ENV['VNPAY_SIMULATOR_MODE'] ?? getenv('VNPAY_SIMULATOR_MODE') ?: false, FILTER_VALIDATE_BOOLEAN);

        // Current request origin (preserves localhost vs 127.0.0.1 session isolation)
        $scheme  = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $baseUrl = defined('BASE_URL') ? BASE_URL : '';
        $baseUrl = preg_replace('/^[a-zA-Z]:/', '', $baseUrl);
        $this->dynamicAppUrl = rtrim($scheme . '://' . $host . $baseUrl, '/');

        // Dynamic URL resolution for returnUrl (always matches current host: localhost or 127.0.0.1)
        if ($this->simulatorMode) {
            $this->returnUrl = $this->dynamicAppUrl . '/public/vnpay_return.php';
        } else {
            $envReturn = $_ENV['VNPAY_RETURN_URL'] ?? getenv('VNPAY_RETURN_URL') ?: '';
            $this->returnUrl = !empty($envReturn) ? $envReturn : ($this->dynamicAppUrl . '/public/vnpay_return.php');
        }
    }

    /**
     * Generate VNPAY payment redirect URL with HMAC-SHA512 checksum
     *
     * @param int|string $orderId Database order ID
     * @param float|int  $amount Total amount in VND
     * @param string     $orderInfo Description of transaction
     * @param string     $bankCode Optional bank selection (NCB, VCB, etc.)
     * @return string    Full redirect URL to VNPAY Sandbox gateway
     */
    public function createPaymentUrl($orderId, $amount, string $orderInfo = '', string $bankCode = ''): string {
        $amountInt = ((int)round($amount)) * 100; // VNPAY requires whole VND multiplied by 100
        $txnRef    = $orderId . '_' . time();  // Unique reference for each payment attempt
        $ipAddr    = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        if ($ipAddr === '::1') {
            $ipAddr = '127.0.0.1';
        }

        if (empty($orderInfo)) {
            $orderInfo = "Payment for order " . $orderId . " Dong Khoi Store";
        }
        // Strip special characters like (), # that can trigger VNPAY signature mismatch
        $orderInfo = trim(preg_replace('/[^a-zA-Z0-9\s\-]/', '', $orderInfo));

        $inputData = [
            "vnp_Version"    => "2.1.0",
            "vnp_TmnCode"    => $this->tmnCode,
            "vnp_Amount"     => $amountInt,
            "vnp_Command"    => "pay",
            "vnp_CreateDate" => date('YmdHis'),
            "vnp_CurrCode"   => "VND",
            "vnp_IpAddr"     => $ipAddr,
            "vnp_Locale"     => "en",
            "vnp_OrderInfo"  => $orderInfo,
            "vnp_OrderType"  => "billpayment",
            "vnp_ReturnUrl"  => $this->returnUrl,
            "vnp_TxnRef"     => $txnRef
        ];

        if (!empty($bankCode)) {
            $inputData['vnp_BankCode'] = strtoupper(trim($bankCode));
        }

        // Sort data by keys alphabetically (A-Z) before hashing
        ksort($inputData);
        $hashData = "";
        $query    = "";
        $i        = 0;
        foreach ($inputData as $key => $value) {
            if ($i == 1) {
                $hashData .= '&' . urlencode($key) . "=" . urlencode($value);
            } else {
                $hashData .= urlencode($key) . "=" . urlencode($value);
                $i = 1;
            }
            $query .= urlencode($key) . "=" . urlencode($value) . '&';
        }

        // Calculate HMAC-SHA512 secure signature
        $vnpSecureHash = hash_hmac('sha512', $hashData, $this->hashSecret);

        $gatewayBase = $this->simulatorMode
            ? ($this->dynamicAppUrl . '/public/vnpay_simulator.php')
            : $this->vnpUrl;

        return $gatewayBase . "?" . $query . 'vnp_SecureHash=' . $vnpSecureHash;
    }

    /**
     * Build a cryptographically signed VNPAY return URL (HMAC-SHA512) for the local sandbox simulator
     */
    public function createSignedReturnUrl(string $returnUrl, array $responseParams): string {
        ksort($responseParams);
        $hashData = "";
        $query    = "";
        $i        = 0;
        foreach ($responseParams as $key => $value) {
            if ($i == 1) {
                $hashData .= '&' . urlencode($key) . "=" . urlencode((string)$value);
            } else {
                $hashData .= urlencode($key) . "=" . urlencode((string)$value);
                $i = 1;
            }
            $query .= urlencode($key) . "=" . urlencode((string)$value) . '&';
        }
        $vnpSecureHash = hash_hmac('sha512', $hashData, $this->hashSecret);
        $sep = (strpos($returnUrl, '?') !== false) ? '&' : '?';
        return $returnUrl . $sep . $query . 'vnp_SecureHash=' . $vnpSecureHash;
    }

    /**
     * Verify callback response data from VNPAY
     *
     * @param array $params GET/POST parameters returned by VNPAY
     * @return array Verification results with status, order ID, and transaction details
     */
    public function verifyResponse(array $params): array {
        $vnpSecureHash = $params['vnp_SecureHash'] ?? '';
        $inputData = [];

        foreach ($params as $key => $value) {
            if (substr($key, 0, 4) == "vnp_" && $key != "vnp_SecureHash" && $key != "vnp_SecureHashType") {
                $inputData[$key] = $value;
            }
        }

        ksort($inputData);
        $hashData = "";
        $i = 0;
        foreach ($inputData as $key => $value) {
            if ($i == 1) {
                $hashData .= '&' . urlencode($key) . "=" . urlencode($value);
            } else {
                $hashData .= urlencode($key) . "=" . urlencode($value);
                $i = 1;
            }
        }

        $calculatedHash = hash_hmac('sha512', $hashData, $this->hashSecret);
        $isValid = hash_equals(strtolower($calculatedHash), strtolower($vnpSecureHash));

        $txnRef  = $params['vnp_TxnRef'] ?? '';
        $orderId = 0;
        $txnType = 'order';
        $refId   = 0;
        if (!empty($txnRef)) {
            $parts = explode('_', $txnRef);
            if ($parts[0] === 'SOA' && isset($parts[1])) {
                $txnType = 'soa';
                $refId   = intval($parts[1]);
            } elseif ($parts[0] === 'DEBT' && isset($parts[1])) {
                $txnType = 'debt';
                $refId   = intval($parts[1]);
            } else {
                $orderId = intval($parts[0]);
                $refId   = $orderId;
            }
        }

        $responseCode = $params['vnp_ResponseCode'] ?? '99';
        $isSuccess = ($isValid && $responseCode === '00');

        return [
            'isValid'        => $isValid,
            'isSuccess'      => $isSuccess,
            'responseCode'   => $responseCode,
            'transactionNo'  => $params['vnp_TransactionNo'] ?? '',
            'txnType'        => $txnType,
            'refId'          => $refId,
            'orderId'        => $orderId,
            'txnRef'         => $txnRef,
            'amount'         => isset($params['vnp_Amount']) ? (floatval($params['vnp_Amount']) / 100) : 0,
            'bankCode'       => $params['vnp_BankCode'] ?? '',
            'bankTranNo'     => $params['vnp_BankTranNo'] ?? '',
            'cardType'       => $params['vnp_CardType'] ?? '',
            'payDate'        => $params['vnp_PayDate'] ?? '',
            'message'        => $this->getResponseDescription($responseCode)
        ];
    }

    /**
     * Map VNPay response code to human-readable message
     */
    public function getResponseDescription(string $code): string {
        $messages = [
            '00' => 'Transaction successful.',
            '07' => 'Payment deducted successfully, but transaction is flagged for suspected irregular activity.',
            '09' => 'Card/Account has not registered for Internet Banking service at the issuing bank.',
            '10' => 'Card/Account verification failed more than 3 times.',
            '11' => 'Payment session expired. Please initiate the transaction again.',
            '12' => 'Card/Account is locked.',
            '13' => 'Incorrect transaction authentication password (OTP) entered.',
            '24' => 'Customer cancelled the transaction.',
            '51' => 'Insufficient account balance to complete the transaction.',
            '65' => 'Account has exceeded the daily transaction limit.',
            '75' => 'Issuing bank payment system is currently under maintenance.',
            '79' => 'Payment password entered incorrectly too many times.',
            '99' => 'Unknown payment gateway error.'
        ];

        return $messages[$code] ?? 'Unknown transaction error (Code: ' . $code . ')';
    }

    public function getTmnCode(): string {
        return $this->tmnCode;
    }

    public function getReturnUrl(): string {
        return $this->returnUrl;
    }
}
