<?php
namespace App\Services;

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../../bootstrap.php';
}
require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/PHPMailer/Exception.php';
require_once ROOT_PATH . '/app/PHPMailer/PHPMailer.php';
require_once ROOT_PATH . '/app/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

class NotificationService {
    private $conn;

    public function __construct($conn = null) {
        $this->conn = $conn ?: getDbConnection();
    }

    /**
     * Send "Out for Delivery" email notification to the buyer.
     *
     * @param int $orderId
     * @param bool $forceResend If false, will skip if delivering_notified_at is already set
     * @return array ['status' => 'success'|'skipped'|'error', 'message' => string]
     */
    public function sendOrderDeliveringEmail(int $orderId, bool $forceResend = false): array {
        try {
            // 1. Fetch order & customer info
            $stmt = $this->conn->prepare("
                SELECT o.*, 
                       u.username AS buyer_name, 
                       u.email AS buyer_email, 
                       u.institution_name, 
                       u.contact_phone AS buyer_phone,
                       b.batch_code, 
                       b.scheduled_date, 
                       b.tracking_ref AS batch_truck_ref, 
                       b.notes AS batch_notes
                FROM orders o
                JOIN users u ON u.id = o.user_id
                LEFT JOIN delivery_batches b ON o.batch_id = b.id
                WHERE o.id = ?
                LIMIT 1
            ");
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                return ['status' => 'error', 'message' => "Order #$orderId not found"];
            }

            if (empty($order['buyer_email'])) {
                return ['status' => 'error', 'message' => "Order #$orderId has no recipient email address"];
            }

            // 2. Check if already notified
            if (!$forceResend && !empty($order['delivering_notified_at'])) {
                return [
                    'status' => 'skipped', 
                    'message' => "Delivery notification already sent at " . $order['delivering_notified_at']
                ];
            }

            // 3. Fetch SMTP settings
            $smtpRes = $this->conn->query("SELECT * FROM smtp_settings WHERE id = 1 LIMIT 1");
            $smtp = $smtpRes ? $smtpRes->fetch_assoc() : null;
            if (!$smtp || empty($smtp['smtp_server'])) {
                return ['status' => 'error', 'message' => "SMTP settings not configured in admin panel"];
            }

            // 4. Fetch Order items
            $itemsStmt = $this->conn->prepare("
                SELECT oi.*, p.name AS product_name 
                FROM order_items oi
                JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = ?
            ");
            $itemsStmt->bind_param("i", $orderId);
            $itemsStmt->execute();
            $itemsRes = $itemsStmt->get_result();
            $items = [];
            while ($row = $itemsRes->fetch_assoc()) {
                $items[] = $row;
            }
            $itemsStmt->close();

            // 5. Construct Email
            $isB2B = (!empty($order['batch_id']) || $order['order_type'] === 'standing_release');
            $orderNum = str_pad($orderId, 5, '0', STR_PAD_LEFT);
            $buyerName = $order['institution_name'] ? ($order['institution_name'] . ' (' . $order['buyer_name'] . ')') : $order['buyer_name'];
            $totalFmt = number_format((float)$order['total_amount'], 0, ',', '.') . ' ₫';
            $address = htmlspecialchars($order['shipping_address'] ?? 'Customer Premises');
            $payMethod = strtoupper(str_replace('_', ' ', $order['payment_method']));
            $trackingUrl = (defined('BASE_URL') ? BASE_URL : 'http://localhost/dongkhoistore') . '/public/tracking.php';

            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $smtp['smtp_server'];
            $mail->SMTPAuth = true;
            $mail->Username = $smtp['smtp_username'];
            $mail->Password = $smtp['smtp_password'];

            if (strtoupper($smtp['smtp_protocol'] ?? '') === 'TLS') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif (strtoupper($smtp['smtp_protocol'] ?? '') === 'SSL') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }

            $mail->Port = intval($smtp['smtp_port'] ?: 587);
            $mail->setFrom($smtp['smtp_from_address'], $smtp['smtp_from_name'] ?: 'Dong Khoi Store');
            $mail->addAddress($order['buyer_email'], $order['buyer_name']);
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';

            $mail->Subject = "Order #$orderNum is Out for Delivery - Dong Khoi Store";

            // Items HTML table
            $itemsHtml = "";
            foreach ($items as $it) {
                $unitName = $it['unit_name'] ?: 'Units';
                $qty = (int)$it['quantity'];
                $unitRatio = (int)($it['unit_ratio'] ?? 1);
                $subtotal = number_format((float)$it['total_price'], 0, ',', '.') . ' ₫';
                $extraUnit = ($unitRatio > 1) ? " (" . ($qty * $unitRatio) . " base units)" : "";
                $itemsHtml .= "<tr>
                    <td style='padding: 8px 12px; border-bottom: 1px solid #e2e8f0; font-size: 14px;'><strong>" . htmlspecialchars($it['product_name']) . "</strong></td>
                    <td style='padding: 8px 12px; border-bottom: 1px solid #e2e8f0; font-size: 14px; text-align: center;'>{$qty} {$unitName}{$extraUnit}</td>
                    <td style='padding: 8px 12px; border-bottom: 1px solid #e2e8f0; font-size: 14px; text-align: right;'>{$subtotal}</td>
                </tr>";
            }

            // B2B Fleet specific block vs GHN block
            if ($isB2B) {
                $deliveryInfoBlock = "
                <div style='background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                    <h4 style='margin: 0 0 10px 0; color: #166534; font-size: 15px;'>B2B SCHEDULED FLEET DISPATCH DETAILS</h4>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Release Batch Code:</strong> #" . htmlspecialchars($order['batch_code'] ?? 'B2B-DISPATCH') . "</p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Assigned Fleet / Vehicle:</strong> <span style='color: #0284c7; font-weight: bold;'>" . htmlspecialchars($order['batch_truck_ref'] ?: 'Dong Khoi Wholesale Logistics Fleet') . "</span></p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Estimated Canteen Arrival:</strong> <strong>" . ($order['scheduled_date'] ? date('d/m/Y', strtotime($order['scheduled_date'])) : 'Same Business Day') . "</strong></p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Billing Terms:</strong> 30-Day Monthly Statement of Account (Settlement Cutoff: 18:00 on the 5th)</p>
                </div>";
            } else {
                $trackingCode = htmlspecialchars($order['tracking_code'] ?: 'Pending Update');
                $ghnUrl = !empty($order['tracking_code']) ? 'https://donhang.ghn.vn/?order_code=' . urlencode($order['tracking_code']) : $trackingUrl;
                $deliveryInfoBlock = "
                <div style='background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                    <h4 style='margin: 0 0 10px 0; color: #1e40af; font-size: 15px;'>GHN EXPRESS SHIPPING INFORMATION</h4>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>GHN Tracking Code:</strong> <span style='color: #2563eb; font-weight: bold;'>{$trackingCode}</span></p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Payment Method:</strong> {$payMethod}</p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Live Tracking:</strong> <a href='{$ghnUrl}' style='color: #2563eb; font-weight: bold;'>Click here to track via GHN Express</a></p>
                </div>";
            }

            $mail->Body = "
            <!DOCTYPE html>
            <html>
            <head><meta charset='UTF-8'></head>
            <body style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; padding: 25px 10px; margin: 0; color: #1e293b;'>
                <div style='max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.05);'>
                    <div style='background: linear-gradient(135deg, #0b74e5 0%, #004ea8 100%); padding: 24px 30px; text-align: center;'>
                        <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 700; letter-spacing: 0.5px;'>DONG KHOI STORE</h2>
                        <p style='color: #dbeafe; margin: 6px 0 0 0; font-size: 13px;'>B2B Wholesale & Institutional Canteen Distribution Platform</p>
                    </div>
                    <div style='padding: 30px;'>
                        <p style='font-size: 16px; margin-top: 0;'>Dear <strong>" . htmlspecialchars($buyerName) . "</strong>,</p>
                        <p style='font-size: 14px; line-height: 1.6; color: #334155;'>
                            Your order <strong>#{$orderNum}</strong> has passed warehouse quality inspection, been dispatched, and is currently <strong>out for delivery to your location</strong>.
                        </p>
                        
                        {$deliveryInfoBlock}

                        <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                            <tr>
                                <td style='padding: 6px 0; font-size: 13.5px; color: #64748b;'>Delivery Address:</td>
                                <td style='padding: 6px 0; font-size: 13.5px; font-weight: 600; text-align: right;'>{$address}</td>
                            </tr>
                            <tr>
                                <td style='padding: 6px 0; font-size: 13.5px; color: #64748b;'>Order Total:</td>
                                <td style='padding: 6px 0; font-size: 15px; font-weight: 700; color: #e11d48; text-align: right;'>{$totalFmt}</td>
                            </tr>
                        </table>

                        <h4 style='font-size: 14px; color: #0f172a; margin: 20px 0 10px 0; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;'>Dispatched Items Summary</h4>
                        <table style='width: 100%; border-collapse: collapse; margin-bottom: 25px;'>
                            <thead>
                                <tr style='background: #f8fafc; color: #475569;'>
                                    <th style='padding: 8px 12px; font-size: 13px; text-align: left; border-bottom: 2px solid #e2e8f0;'>Product</th>
                                    <th style='padding: 8px 12px; font-size: 13px; text-align: center; border-bottom: 2px solid #e2e8f0;'>Quantity</th>
                                    <th style='padding: 8px 12px; font-size: 13px; text-align: right; border-bottom: 2px solid #e2e8f0;'>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                {$itemsHtml}
                            </tbody>
                        </table>

                        <div style='text-align: center; margin: 30px 0 20px 0;'>
                            <a href='{$trackingUrl}' style='background: #0b74e5; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; padding: 12px 28px; border-radius: 8px; display: inline-block; box-shadow: 0 4px 10px rgba(11, 116, 229, 0.25);'>
                                TRACK SHIPMENT & CONFIRM RECEIPT
                            </a>
                        </div>

                        <div style='background: #fffbeb; border: 1px dashed #fde68a; border-radius: 8px; padding: 12px 16px; margin-top: 20px;'>
                            <p style='margin: 0; font-size: 12.5px; color: #92400e; line-height: 1.5;'>
                                <strong>Inspection Notice:</strong> Please verify carton/case quantities upon handover. If any shortage or packaging damage occurs, you can submit a Delivery Dispute Ticket directly on the Order Tracking page.
                            </p>
                        </div>
                    </div>
                    <div style='background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 12px; color: #94a3b8;'>
                        Dong Khoi Store • B2B Wholesale & Canteen Hub • Hotline: 09 730 25 730
                    </div>
                </div>
            </body>
            </html>";

            $mail->AltBody = "Dear $buyerName, your order #$orderNum has been dispatched and is out for delivery. Total: $totalFmt. Track details at: $trackingUrl";

            $mail->send();

            // 6. Update delivering_notified_at
            $updStmt = $this->conn->prepare("UPDATE orders SET delivering_notified_at = NOW() WHERE id = ?");
            $updStmt->bind_param("i", $orderId);
            $updStmt->execute();
            $updStmt->close();

            // 7. Insert audit log in order_logs
            $logNote = "[DISPATCH EMAIL SENT]: Out-for-delivery notification sent to " . $order['buyer_email'];
            $logStmt = $this->conn->prepare("
                INSERT INTO order_logs (order_id, user_id, old_status, new_status, old_payment_status, new_payment_status, note, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $uId = intval($order['user_id']);
            $st = $order['status'];
            $pay = $order['payment_status'];
            $logStmt->bind_param("iisssss", $orderId, $uId, $st, $st, $pay, $pay, $logNote);
            $logStmt->execute();
            $logStmt->close();

            // 8. Log to file
            @file_put_contents(
                ROOT_PATH . '/ghn_webhook.log', 
                date('Y-m-d H:i:s') . " - Notification email sent to {$order['buyer_email']} for Order #{$orderId}\n", 
                FILE_APPEND
            );

            return [
                'status' => 'success',
                'message' => "Dispatch notification email successfully sent to " . $order['buyer_email']
            ];

        } catch (MailException $me) {
            $err = "PHPMailer error: " . $me->getMessage();
            @file_put_contents(ROOT_PATH . '/ghn_webhook.log', date('Y-m-d H:i:s') . " - Mail error for order #{$orderId}: $err\n", FILE_APPEND);
            return ['status' => 'error', 'message' => $err];
        } catch (\Exception $e) {
            $err = "System error: " . $e->getMessage();
            @file_put_contents(ROOT_PATH . '/ghn_webhook.log', date('Y-m-d H:i:s') . " - General error for order #{$orderId}: $err\n", FILE_APPEND);
            return ['status' => 'error', 'message' => $err];
        }
    }

    /**
     * Send delivery emails for all orders linked to a B2B delivery batch
     */
    public function sendBatchDeliveringEmails(int $batchId, bool $forceResend = false): array {
        $stmt = $this->conn->prepare("SELECT id FROM orders WHERE batch_id = ?");
        $stmt->bind_param("i", $batchId);
        $stmt->execute();
        $res = $stmt->get_result();
        $results = [];
        while ($row = $res->fetch_assoc()) {
            $oid = intval($row['id']);
            $results[$oid] = $this->sendOrderDeliveringEmail($oid, $forceResend);
        }
        $stmt->close();
        return $results;
    }

    /**
     * Resolve full absolute base URL for clickable CTA buttons in emails
     */
    private function getAbsoluteBaseUrl(): string {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = defined('BASE_URL') ? BASE_URL : '/dongkhoistore';
        return rtrim($scheme . '://' . $host . $base, '/');
    }

    /**
     * Resolve primary Admin notification email (from users table or smtp_from_address)
     */
    private function getAdminEmail(?array $smtp = null): ?string {
        $res = $this->conn->query("SELECT email FROM users WHERE role = 'admin' AND email IS NOT NULL AND email != '' ORDER BY id ASC LIMIT 1");
        if ($res && $row = $res->fetch_assoc()) {
            return trim($row['email']);
        }
        return !empty($smtp['smtp_from_address']) ? trim($smtp['smtp_from_address']) : null;
    }

    /**
     * Reusable branded HTML email sender powered by Admin SMTP Settings (PHPMailer).
     * Fault-tolerant: logs errors and never throws uncaught exceptions into user/admin workflows.
     */
    private function sendBrandedEmail(
        string $toEmail,
        string $toName,
        string $subject,
        string $innerHtml,
        string $altBody,
        ?string $ctaUrl = null,
        ?string $ctaLabel = null,
        string $logTag = 'EMAIL'
    ): array {
        $toEmail = trim($toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'skipped', 'message' => 'Invalid or empty recipient email'];
        }

        try {
            $smtpRes = $this->conn->query("SELECT * FROM smtp_settings WHERE id = 1 LIMIT 1");
            $smtp = $smtpRes ? $smtpRes->fetch_assoc() : null;
            if (!$smtp || empty($smtp['smtp_server'])) {
                return ['status' => 'skipped', 'message' => 'SMTP settings not configured'];
            }

            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host     = $smtp['smtp_server'];
            $mail->SMTPAuth = true;
            $mail->Username = $smtp['smtp_username'];
            $mail->Password = $smtp['smtp_password'];
            $mail->Timeout  = 10;

            $proto = strtoupper($smtp['smtp_protocol'] ?? '');
            if ($proto === 'TLS') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($proto === 'SSL') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure  = '';
                $mail->SMTPAutoTLS = false;
            }

            $mail->Port = intval($smtp['smtp_port'] ?: 587);
            $mail->setFrom($smtp['smtp_from_address'], $smtp['smtp_from_name'] ?: 'Dong Khoi Store');
            $mail->addAddress($toEmail, $toName ?: $toEmail);
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = $subject;

            $ctaBlock = '';
            if ($ctaUrl && $ctaLabel) {
                $safeUrl   = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
                $safeLabel = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');
                $ctaBlock = "
                <div style='text-align: center; margin: 28px 0 16px 0;'>
                    <a href='{$safeUrl}' style='background: #0b74e5; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; padding: 12px 28px; border-radius: 8px; display: inline-block; box-shadow: 0 4px 10px rgba(11, 116, 229, 0.25);'>
                        {$safeLabel}
                    </a>
                </div>";
            }

            $mail->Body = "
            <!DOCTYPE html>
            <html>
            <head><meta charset='UTF-8'></head>
            <body style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; padding: 24px 10px; margin: 0; color: #1e293b;'>
                <div style='max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.05);'>
                    <div style='background: linear-gradient(135deg, #0b74e5 0%, #004ea8 100%); padding: 22px 30px; text-align: center;'>
                        <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 700; letter-spacing: 0.5px;'>DONG KHOI STORE</h2>
                        <p style='color: #dbeafe; margin: 6px 0 0 0; font-size: 13px;'>B2B Wholesale &amp; Institutional Canteen Distribution Platform</p>
                    </div>
                    <div style='padding: 28px 30px; font-size: 14px; line-height: 1.65; color: #334155;'>
                        {$innerHtml}
                        {$ctaBlock}
                    </div>
                    <div style='background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 12px; color: #94a3b8;'>
                        Dong Khoi Store &bull; B2B Wholesale &amp; Canteen Hub &bull; Hotline: 09 730 25 730
                    </div>
                </div>
            </body>
            </html>";

            $mail->AltBody = $altBody;
            $mail->send();

            @file_put_contents(
                ROOT_PATH . '/mail_notifications.log',
                date('Y-m-d H:i:s') . " [{$logTag}] SENT to {$toEmail} | Subject: {$subject}\n",
                FILE_APPEND
            );

            return ['status' => 'success', 'message' => "Email sent to {$toEmail}"];
        } catch (MailException $me) {
            $err = "PHPMailer error: " . $me->getMessage();
            @file_put_contents(ROOT_PATH . '/mail_notifications.log', date('Y-m-d H:i:s') . " [{$logTag}] ERROR to {$toEmail}: {$err}\n", FILE_APPEND);
            return ['status' => 'error', 'message' => $err];
        } catch (\Throwable $e) {
            $err = "System error: " . $e->getMessage();
            @file_put_contents(ROOT_PATH . '/mail_notifications.log', date('Y-m-d H:i:s') . " [{$logTag}] ERROR to {$toEmail}: {$err}\n", FILE_APPEND);
            return ['status' => 'error', 'message' => $err];
        }
    }

    /**
     * Send B2B Master Contract lifecycle emails (proposal_submitted, offer_issued, contract_activated,
     * contract_paused, contract_resumed, contract_rejected, contract_cancelled).
     */
    public function sendContractLifecycleEmail(int $agreementId, string $event): array {
        $stmt = $this->conn->prepare("
            SELECT a.*, u.username, u.email AS partner_email, u.institution_name
            FROM standing_agreements a
            JOIN users u ON u.id = a.user_id
            WHERE a.id = ?
            LIMIT 1
        ");
        $stmt->bind_param("i", $agreementId);
        $stmt->execute();
        $agr = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$agr) {
            return ['status' => 'error', 'message' => "Agreement #$agreementId not found"];
        }

        $baseUrl      = $this->getAbsoluteBaseUrl();
        $contractUrl  = $baseUrl . '/public/contract-view.php?id=' . $agreementId;
        $accountUrl   = $baseUrl . '/public/my-account.php';
        $adminUrl     = $baseUrl . '/admin/standing-agreements.php';
        $code         = htmlspecialchars($agr['agreement_code']);
        $partnerName  = htmlspecialchars($agr['institution_name'] ?: $agr['username']);
        $creditFmt    = number_format((float)($agr['approved_credit_limit'] ?? 0), 0, ',', '.') . ' ₫';
        $depositVal   = (float)($agr['required_deposit'] ?? 0);
        $depositFmt   = $depositVal > 0 ? (number_format($depositVal, 0, ',', '.') . ' ₫') : 'Waived (0 ₫)';
        $freqLabel    = ucfirst($agr['frequency'] ?? 'weekly') . ' (' . strtoupper($agr['delivery_days'] ?? 'MON,THU') . ')';
        $termPeriod   = date('M d, Y', strtotime($agr['start_date'])) . ' → ' . date('M d, Y', strtotime($agr['end_date']));
        $notesHtml    = !empty($agr['notes']) ? "<p style='margin:6px 0;'>• <strong>Notes:</strong> " . htmlspecialchars($agr['notes']) . "</p>" : "";

        $summaryBox = "
        <div style='background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 15px; margin: 18px 0;'>
            <p style='margin: 4px 0;'>• <strong>Contract Code:</strong> #{$code}</p>
            <p style='margin: 4px 0;'>• <strong>Partner:</strong> {$partnerName}</p>
            <p style='margin: 4px 0;'>• <strong>Delivery Schedule:</strong> {$freqLabel}</p>
            <p style='margin: 4px 0;'>• <strong>Term Period:</strong> {$termPeriod}</p>
            <p style='margin: 4px 0;'>• <strong>Approved Credit Line:</strong> <span style='color:#0b74e5; font-weight:700;'>{$creditFmt}</span></p>
            <p style='margin: 4px 0;'>• <strong>Escrow Deposit:</strong> {$depositFmt}</p>
            <p style='margin: 4px 0;'>• <strong>Billing Policy:</strong> Fixed 30-Day Monthly SOA (Settlement Cutoff: <strong>18:00 on the 5th</strong>)</p>
            {$notesHtml}
        </div>";

        $results = [];

        if ($event === 'proposal_submitted') {
            // 1. Confirmation to Partner
            $subjP = "[Contract Proposal #{$agr['agreement_code']}] Received & Under Review - Dong Khoi Store";
            $htmlP = "<p>Dear <strong>{$partnerName}</strong>,</p>
                      <p>We have received your B2B Master Wholesale Distribution Contract proposal <strong>#{$code}</strong>. Our Administration team will review your requested schedule and credit line shortly.</p>
                      {$summaryBox}";
            $results['partner'] = $this->sendBrandedEmail(
                $agr['partner_email'] ?? '',
                $agr['username'] ?? '',
                $subjP,
                $htmlP,
                "Your contract proposal #{$agr['agreement_code']} has been received and is under admin review.",
                $contractUrl,
                'VIEW DRAFT CONTRACT',
                'CONTRACT_PROPOSAL_PARTNER'
            );

            // 2. Alert to Admin
            $adminEmail = $this->getAdminEmail();
            if ($adminEmail) {
                $subjA = "[Action Required] New B2B Contract Proposal #{$agr['agreement_code']} from {$agr['username']}";
                $htmlA = "<p>Hello <strong>Administrator</strong>,</p>
                          <p>Wholesale Partner <strong>{$partnerName}</strong> has submitted a new Standing Supply Contract proposal <strong>#{$code}</strong> awaiting your review and credit line approval.</p>
                          {$summaryBox}";
                $results['admin'] = $this->sendBrandedEmail(
                    $adminEmail,
                    'Dong Khoi Admin',
                    $subjA,
                    $htmlA,
                    "New B2B contract proposal #{$agr['agreement_code']} from {$agr['username']} awaits review.",
                    $adminUrl,
                    'REVIEW & ISSUE OFFER',
                    'CONTRACT_PROPOSAL_ADMIN'
                );
            }
            return $results;
        }

        if ($event === 'offer_issued') {
            $subj = "[Action Required] Master Contract Offer #{$agr['agreement_code']} Ready for E-Signature";
            $html = "<p>Dear <strong>{$partnerName}</strong>,</p>
                     <p>Good news! Dong Khoi Store Administration has reviewed and approved your B2B Master Distribution Agreement <strong>#{$code}</strong>. Please review the official terms below and complete your digital signature to activate your credit line and scheduled fleet deliveries.</p>
                     {$summaryBox}";
            return $this->sendBrandedEmail(
                $agr['partner_email'] ?? '',
                $agr['username'] ?? '',
                $subj,
                $html,
                "Your Master Contract Offer #{$agr['agreement_code']} is ready for digital signature at {$contractUrl}",
                $contractUrl,
                'REVIEW & SIGN E-CONTRACT',
                'CONTRACT_OFFER'
            );
        }

        if ($event === 'contract_signed') {
            $signedBy = !empty($agr['signed_by_name']) ? htmlspecialchars($agr['signed_by_name']) : 'Authorized Representative';
            $subj = "[Signature Received] Thank You for Signing Contract #{$agr['agreement_code']}";
            $html = "<p>Dear <strong>{$partnerName}</strong>,</p>
                     <p>Thank you for digitally signing B2B Master Wholesale Distribution Agreement <strong>#{$code}</strong> (Signatory: <strong>{$signedBy}</strong>)!</p>
                     <p>Our Administration team is now performing final verification of your signed agreement. Please allow <strong>at least 12 hours</strong> for Admin confirmation and official activation of your trade credit line (<strong>{$creditFmt}</strong>) and scheduled fleet deliveries.</p>
                     {$summaryBox}";
            $results['partner'] = $this->sendBrandedEmail(
                $agr['partner_email'] ?? '',
                $agr['username'] ?? '',
                $subj,
                $html,
                "Thank you for signing Master Contract #{$agr['agreement_code']}! Please wait for Administration verification and activation within 12 hours.",
                $contractUrl,
                'VIEW SIGNED E-CONTRACT',
                'CONTRACT_SIGNED_PARTNER'
            );

            $adminEmail = $this->getAdminEmail();
            if ($adminEmail) {
                $subjA = "[Action Required] Partner Signed Contract #{$agr['agreement_code']} — Ready to Activate";
                $htmlA = "<p>Hello <strong>Administrator</strong>,</p>
                          <p>Partner <strong>{$partnerName}</strong> has digitally signed Master Contract <strong>#{$code}</strong> (Signatory: <strong>{$signedBy}</strong>).</p>
                          <p>Please inspect the signed contract and change its status to <strong>Active (Signed &amp; Scheduling Releases)</strong> in the Admin Panel to unlock their credit line and generate 4 weeks of fleet batches.</p>
                          {$summaryBox}";
                $results['admin'] = $this->sendBrandedEmail(
                    $adminEmail,
                    'Dong Khoi Admin',
                    $subjA,
                    $htmlA,
                    "Partner {$partnerName} has signed Contract #{$agr['agreement_code']}. Please review and set status to Active.",
                    $adminUrl,
                    'REVIEW & ACTIVATE CONTRACT',
                    'CONTRACT_SIGNED_ADMIN'
                );
            }
            return $results;
        }

        if ($event === 'contract_activated') {
            $signedBy = !empty($agr['signed_by_name']) ? htmlspecialchars($agr['signed_by_name']) : 'Authorized Representative';
            $subj = "[Activated] B2B Master Contract #{$agr['agreement_code']} is Now Active!";
            $html = "<p>Dear <strong>{$partnerName}</strong>,</p>
                     <p>Your B2B Master Wholesale Distribution Agreement <strong>#{$code}</strong> (Signed by: <strong>{$signedBy}</strong>) is now <strong>ACTIVE</strong>.</p>
                     <p>Your institutional trade credit line (<strong>{$creditFmt}</strong>) is now live, and your next 4 weeks of scheduled fleet delivery batches have been generated. You can now use <strong>1-Click Contract Basket</strong> directly from My Account.</p>
                     {$summaryBox}";
            $results['partner'] = $this->sendBrandedEmail(
                $agr['partner_email'] ?? '',
                $agr['username'] ?? '',
                $subj,
                $html,
                "Master Contract #{$agr['agreement_code']} is now active! Credit limit: {$creditFmt}.",
                $accountUrl,
                'OPEN MY ACCOUNT & 1-CLICK BASKET',
                'CONTRACT_ACTIVE_PARTNER'
            );

            // Also notify Admin when partner digitally signs
            $adminEmail = $this->getAdminEmail();
            if ($adminEmail && !empty($agr['signed_by_name'])) {
                $subjA = "[Contract Signed] #{$agr['agreement_code']} Activated by {$agr['signed_by_name']}";
                $htmlA = "<p>Hello <strong>Administrator</strong>,</p>
                          <p>Partner <strong>{$partnerName}</strong> has digitally signed and activated Master Contract <strong>#{$code}</strong> (Signatory: <strong>{$signedBy}</strong>). 4 weeks of fleet batches have been automatically scheduled.</p>
                          {$summaryBox}";
                $results['admin'] = $this->sendBrandedEmail(
                    $adminEmail,
                    'Dong Khoi Admin',
                    $subjA,
                    $htmlA,
                    "Contract #{$agr['agreement_code']} was digitally signed by {$agr['signed_by_name']}.",
                    $adminUrl,
                    'VIEW SCHEDULED FLEET BATCHES',
                    'CONTRACT_ACTIVE_ADMIN'
                );
            }
            return $results;
        }

        // Paused / Resumed / Rejected / Cancelled
        $eventLabels = [
            'contract_paused'    => ['Paused', 'Your scheduled fleet deliveries under Master Contract #' . $code . ' have been temporarily paused.'],
            'contract_resumed'   => ['Resumed', 'Your Master Contract #' . $code . ' has been resumed and scheduled fleet deliveries are active again.'],
            'contract_rejected'  => ['Declined', 'Your contract proposal #' . $code . ' could not be approved at this time. Please check the notes below or contact our B2B Hotline.'],
            'contract_cancelled' => ['Cancelled', 'Master Contract #' . $code . ' has been cancelled.']
        ];
        $meta = $eventLabels[$event] ?? ['Updated', 'Your Master Contract #' . $code . ' status has been updated.'];
        $subj = "[Contract {$meta[0]}] Master Agreement #{$agr['agreement_code']} - Dong Khoi Store";
        $html = "<p>Dear <strong>{$partnerName}</strong>,</p><p>{$meta[1]}</p>{$summaryBox}";

        return $this->sendBrandedEmail(
            $agr['partner_email'] ?? '',
            $agr['username'] ?? '',
            $subj,
            $html,
            strip_tags($meta[1]),
            $contractUrl,
            'VIEW CONTRACT DETAILS',
            'CONTRACT_' . strtoupper($event)
        );
    }

    /**
     * Send 30-Day Monthly Statement of Account (SOA) emails ('issued', 'settled', 'overdue').
     */
    public function sendBillingStatementEmail(int $statementId, string $event = 'issued'): array {
        $stmt = $this->conn->prepare("
            SELECT s.*, u.username, u.email AS partner_email, u.institution_name, u.credit_limit, u.current_debt
            FROM billing_statements s
            JOIN users u ON u.id = s.user_id
            WHERE s.id = ?
            LIMIT 1
        ");
        $stmt->bind_param("i", $statementId);
        $stmt->execute();
        $soa = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$soa) {
            return ['status' => 'error', 'message' => "Statement #$statementId not found"];
        }

        $baseUrl     = $this->getAbsoluteBaseUrl();
        $accountUrl  = $baseUrl . '/public/my-account.php';
        $code        = htmlspecialchars($soa['statement_code'] ?: ('SOA-' . $statementId));
        $partnerName = htmlspecialchars($soa['institution_name'] ?: $soa['username']);
        $totalFmt    = number_format((float)$soa['total_amount'], 0, ',', '.') . ' ₫';
        $paidFmt     = number_format((float)$soa['paid_amount'], 0, ',', '.') . ' ₫';
        $remainAmt   = max(0, (float)$soa['total_amount'] - (float)$soa['paid_amount']);
        $remainFmt   = number_format($remainAmt, 0, ',', '.') . ' ₫';
        $dueAtRaw    = !empty($soa['due_at']) ? $soa['due_at'] : ($soa['due_date'] . ' 18:00:00');
        $dueDisplay  = date('H:i • d/m/Y', strtotime($dueAtRaw));
        $cycleRange  = date('d/m/Y', strtotime($soa['cycle_start'])) . ' → ' . date('d/m/Y', strtotime($soa['cycle_end']));

        $box = "
        <div style='background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 15px; margin: 18px 0;'>
            <p style='margin: 4px 0;'>• <strong>Statement Code:</strong> #{$code}</p>
            <p style='margin: 4px 0;'>• <strong>Billing Period:</strong> {$cycleRange}</p>
            <p style='margin: 4px 0;'>• <strong>Total Statement Amount:</strong> <strong>{$totalFmt}</strong></p>
            <p style='margin: 4px 0;'>• <strong>Paid Amount:</strong> <span style='color:#16a34a; font-weight:700;'>{$paidFmt}</span></p>
            <p style='margin: 4px 0;'>• <strong>Remaining Balance Due:</strong> <span style='color:#dc2626; font-weight:700;'>{$remainFmt}</span></p>
            <p style='margin: 4px 0;'>• <strong>Mandatory Settlement Cutoff:</strong> <strong style='color:#b45309;'>{$dueDisplay}</strong></p>
        </div>";

        if ($event === 'settled') {
            $statusWord = ($remainAmt <= 0) ? 'Fully Paid' : 'Partial Payment Recorded';
            $subj = "[Payment Confirmed] Statement #{$code} ({$statusWord}) - Dong Khoi Store";
            $html = "<p>Dear <strong>{$partnerName}</strong>,</p>
                     <p>We have recorded your payment for Monthly Statement of Account <strong>#{$code}</strong>. Your institutional trade credit balance has been updated accordingly.</p>
                     {$box}";
            $cta = 'VIEW CREDIT & STATEMENTS';
        } elseif ($event === 'overdue') {
            $subj = "[URGENT — Trade Credit Hold] Overdue Statement #{$code} Past 18:00 Cutoff";
            $html = "<p>Dear <strong>{$partnerName}</strong>,</p>
                     <p style='color:#dc2626; font-weight:600;'>Your Monthly Statement of Account <strong>#{$code}</strong> has passed the mandatory settlement cutoff (<strong>{$dueDisplay}</strong>).</p>
                     <p>Your Trade Credit facility is temporarily placed on <strong>Credit Hold</strong> until the remaining balance of <strong>{$remainFmt}</strong> is settled.</p>
                     {$box}";
            $cta = 'SETTLE STATEMENT NOW';
        } else {
            $subj = "[Monthly SOA Issued] Statement #{$code} — Due {$dueDisplay}";
            $html = "<p>Dear <strong>{$partnerName}</strong>,</p>
                     <p>Your 30-Day Monthly Statement of Account <strong>#{$code}</strong> has been generated. Please complete settlement before <strong>{$dueDisplay}</strong> to keep your B2B Trade Credit line active without interruption.</p>
                     {$box}";
            $cta = 'VIEW STATEMENT OF ACCOUNT';
        }

        return $this->sendBrandedEmail(
            $soa['partner_email'] ?? '',
            $soa['username'] ?? '',
            $subj,
            $html,
            "Statement #{$code}: Total {$totalFmt}, Remaining {$remainFmt}, Due {$dueDisplay}.",
            $accountUrl,
            $cta,
            'SOA_' . strtoupper($event)
        );
    }

    /**
     * Send Wholesale Distributor / Customer account approval or status change email.
     */
    public function sendAccountStatusEmail(int $userId, string $newStatus): array {
        $stmt = $this->conn->prepare("SELECT id, username, email, role, institution_name, credit_limit FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$u || empty($u['email'])) {
            return ['status' => 'skipped', 'message' => 'User email unavailable'];
        }

        $baseUrl  = $this->getAbsoluteBaseUrl();
        $loginUrl = $baseUrl . '/public/login.php';
        $name     = htmlspecialchars($u['institution_name'] ?: $u['username']);
        $isDist   = ($u['role'] === 'distributor');
        $creditFmt = number_format((float)$u['credit_limit'], 0, ',', '.') . ' ₫';

        if (in_array($newStatus, ['active', 'approved'], true)) {
            $subj = "[Account Approved] Welcome to Dong Khoi Store B2B Hub!";
            $extra = $isDist
                ? "<div style='background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px; margin:16px 0;'>
                       <p style='margin:4px 0;'>• <strong>Account Tier:</strong> Tier 1 — Wholesale Distributor (Full-Case Pricing &amp; Volume Discounts)</p>
                       <p style='margin:4px 0;'>• <strong>Initial Trade Credit Line:</strong> <strong style='color:#16a34a;'>{$creditFmt}</strong></p>
                       <p style='margin:4px 0;'>• <strong>Next Step:</strong> Log in to <strong>My Account</strong> to propose your B2B Master Standing Contract &amp; recurring delivery schedule.</p>
                   </div>"
                : "<p>Your account is now active and ready for immediate ordering.</p>";
            $html = "<p>Dear <strong>{$name}</strong>,</p>
                     <p>Congratulations! Your Dong Khoi Store account has been <strong>approved and activated</strong> by Administration.</p>
                     {$extra}";
            return $this->sendBrandedEmail(
                $u['email'],
                $u['username'],
                $subj,
                $html,
                "Your Dong Khoi Store account has been approved! Log in at {$loginUrl}",
                $loginUrl,
                'LOG IN TO DONG KHOI STORE',
                'ACCOUNT_APPROVED'
            );
        }

        if (in_array($newStatus, ['rejected', 'banned', 'inactive'], true)) {
            $subj = "[Account Notice] Dong Khoi Store Account Status Update";
            $html = "<p>Dear <strong>{$name}</strong>,</p>
                     <p>Your Dong Khoi Store account status has been updated to <strong>" . strtoupper(htmlspecialchars($newStatus)) . "</strong>.</p>
                     <p>If you believe this was in error or require clarification, please contact our B2B Support Hotline at <strong>09 730 25 730</strong>.</p>";
            return $this->sendBrandedEmail(
                $u['email'],
                $u['username'],
                $subj,
                $html,
                "Your Dong Khoi Store account status has been updated to {$newStatus}.",
                null,
                null,
                'ACCOUNT_STATUS_' . strtoupper($newStatus)
            );
        }

        return ['status' => 'skipped', 'message' => 'No email needed for status ' . $newStatus];
    }

    /**
     * Send "Order Delivered / Completed" confirmation email to the buyer.
     */
    public function sendOrderDeliveredEmail(int $orderId): array {
        $stmt = $this->conn->prepare("
            SELECT o.*, u.username AS buyer_name, u.email AS buyer_email, u.institution_name
            FROM orders o
            JOIN users u ON u.id = o.user_id
            WHERE o.id = ? LIMIT 1
        ");
        $stmt->bind_param("i", $orderId);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order || empty($order['buyer_email'])) {
            return ['status' => 'skipped', 'message' => 'Order or buyer email unavailable'];
        }

        $orderNum    = str_pad($orderId, 5, '0', STR_PAD_LEFT);
        $buyerName   = htmlspecialchars($order['institution_name'] ?: $order['buyer_name']);
        $totalFmt    = number_format((float)$order['total_amount'], 0, ',', '.') . ' ₫';
        $payStatus   = strtoupper($order['payment_status'] ?? 'paid');
        $payMethod   = strtoupper(str_replace('_', ' ', $order['payment_method'] ?? 'cod'));
        $trackCode   = htmlspecialchars($order['tracking_code'] ?: ('#' . $orderNum));
        $hub         = htmlspecialchars($order['ghn_warehouse'] ?: 'Dong Khoi Can Tho Logistics');
        $trackingUrl = $this->getAbsoluteBaseUrl() . '/public/tracking.php';

        $subj = "[Order Completed] Your Order #{$orderNum} Has Been Delivered!";
        $html = "<p>Dear <strong>{$buyerName}</strong>,</p>
                 <p>Your order <strong>#{$orderNum}</strong> from <strong>Dong Khoi Store</strong> has been <strong>successfully delivered and completed</strong>!</p>
                 <div style='background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px; margin:16px 0;'>
                     <p style='margin:4px 0;'>• <strong>Order Number:</strong> #{$orderNum}</p>
                     <p style='margin:4px 0;'>• <strong>Tracking Code:</strong> {$trackCode}</p>
                     <p style='margin:4px 0;'>• <strong>Delivery Hub:</strong> {$hub}</p>
                     <p style='margin:4px 0;'>• <strong>Total Amount:</strong> <strong style='color:#16a34a;'>{$totalFmt}</strong> ({$payMethod} — {$payStatus})</p>
                 </div>
                 <p style='font-size:13px; color:#475569;'>Thank you for choosing Dong Khoi Store! If you notice any shortage or damaged packaging, please submit a ticket via the <strong>Delivery Dispute Portal</strong> within 24 hours.</p>";

        $res = $this->sendBrandedEmail(
            $order['buyer_email'],
            $order['buyer_name'],
            $subj,
            $html,
            "Your Dong Khoi Store Order #{$orderNum} ({$totalFmt}) has been delivered and completed.",
            $trackingUrl,
            'VIEW COMPLETED ORDER',
            'ORDER_DELIVERED_' . $orderId
        );

        if (($res['status'] ?? '') === 'success') {
            @file_put_contents(ROOT_PATH . '/ghn_webhook.log', date('Y-m-d H:i:s') . " - Delivery completion email sent to {$order['buyer_email']} for Order #{$orderId}" . PHP_EOL, FILE_APPEND);
        }

        return $res;
    }
}
