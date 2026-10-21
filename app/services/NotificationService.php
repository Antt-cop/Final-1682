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
     * Send "Out for delivery / Xuất kho đang giao" email notification to the buyer.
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
            $address = htmlspecialchars($order['shipping_address'] ?? 'Tại cơ sở khách hàng');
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

            $mail->Subject = "🚚 Đơn hàng #$orderNum đang trên đường giao tới bạn - Dong Khoi Store";

            // Items HTML table
            $itemsHtml = "";
            foreach ($items as $it) {
                $unitName = $it['unit_name'] ?: 'sản phẩm';
                $qty = (int)$it['quantity'];
                $unitRatio = (int)($it['unit_ratio'] ?? 1);
                $subtotal = number_format((float)$it['total_price'], 0, ',', '.') . ' ₫';
                $extraUnit = ($unitRatio > 1) ? " (" . ($qty * $unitRatio) . " đơn vị cơ sở)" : "";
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
                    <h4 style='margin: 0 0 10px 0; color: #166534; font-size: 15px;'>🚛 THÔNG TIN ĐỢT GIAO PHÂN PHỐI B2B (ĐỘI XE NỘI BỘ)</h4>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Mã chuyến giao (Batch):</strong> #" . htmlspecialchars($order['batch_code'] ?? 'B2B-DISPATCH') . "</p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Phương tiện / Biển số xe:</strong> <span style='color: #0284c7; font-weight: bold;'>" . htmlspecialchars($order['batch_truck_ref'] ?: 'Xe tải phân phối Dong Khoi Logistics') . "</span></p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Ngày giao dự kiến tại Căng tin:</strong> <strong>" . ($order['scheduled_date'] ? date('d/m/Y', strtotime($order['scheduled_date'])) : 'Trong ngày làm việc') . "</strong></p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Hình thức thanh toán:</strong> Ghi nhận công nợ đối soát kỳ (Net-15 / Net-30)</p>
                </div>";
            } else {
                $trackingCode = htmlspecialchars($order['tracking_code'] ?: 'Đang cập nhật');
                $ghnUrl = !empty($order['tracking_code']) ? 'https://donhang.ghn.vn/?order_code=' . urlencode($order['tracking_code']) : $trackingUrl;
                $deliveryInfoBlock = "
                <div style='background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                    <h4 style='margin: 0 0 10px 0; color: #1e40af; font-size: 15px;'>📦 THÔNG TIN GIAO HÀNG (GHN EXPRESS)</h4>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Mã vận đơn GHN:</strong> <span style='color: #2563eb; font-weight: bold;'>{$trackingCode}</span></p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Hình thức thanh toán:</strong> {$payMethod}</p>
                    <p style='margin: 4px 0; font-size: 14px;'>• <strong>Tra cứu vận đơn:</strong> <a href='{$ghnUrl}' style='color: #2563eb; font-weight: bold;'>Bấm vào đây để theo dõi qua GHN</a></p>
                </div>";
            }

            $mail->Body = "
            <!DOCTYPE html>
            <html>
            <head><meta charset='UTF-8'></head>
            <body style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; padding: 25px 10px; margin: 0; color: #1e293b;'>
                <div style='max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.05);'>
                    <div style='background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); padding: 24px 30px; text-align: center;'>
                        <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 700; letter-spacing: 0.5px;'>DONG KHOI STORE</h2>
                        <p style='color: #94a3b8; margin: 6px 0 0 0; font-size: 13px;'>Hệ Thống Phân Phối Căng Tin & Suất Ăn Trường Học B2B</p>
                    </div>
                    <div style='padding: 30px;'>
                        <p style='font-size: 16px; margin-top: 0;'>Kính gửi <strong>" . htmlspecialchars($buyerName) . "</strong>,</p>
                        <p style='font-size: 14px; line-height: 1.6; color: #334155;'>
                            Đơn hàng <strong>#{$orderNum}</strong> của quý khách đã được đóng gói kiểm định chất lượng, chính thức xuất kho và <strong>đang trên đường vận chuyển tới địa điểm nhận</strong>.
                        </p>
                        
                        {$deliveryInfoBlock}

                        <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                            <tr>
                                <td style='padding: 6px 0; font-size: 13.5px; color: #64748b;'>Địa chỉ giao hàng:</td>
                                <td style='padding: 6px 0; font-size: 13.5px; font-weight: 600; text-align: right;'>{$address}</td>
                            </tr>
                            <tr>
                                <td style='padding: 6px 0; font-size: 13.5px; color: #64748b;'>Tổng giá trị đơn hàng:</td>
                                <td style='padding: 6px 0; font-size: 15px; font-weight: 700; color: #e11d48; text-align: right;'>{$totalFmt}</td>
                            </tr>
                        </table>

                        <h4 style='font-size: 14px; color: #0f172a; margin: 20px 0 10px 0; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;'>Danh mục kiện hàng bàn giao</h4>
                        <table style='width: 100%; border-collapse: collapse; margin-bottom: 25px;'>
                            <thead>
                                <tr style='background: #f8fafc; color: #475569;'>
                                    <th style='padding: 8px 12px; font-size: 13px; text-align: left; border-bottom: 2px solid #e2e8f0;'>Sản phẩm</th>
                                    <th style='padding: 8px 12px; font-size: 13px; text-align: center; border-bottom: 2px solid #e2e8f0;'>Số lượng</th>
                                    <th style='padding: 8px 12px; font-size: 13px; text-align: right; border-bottom: 2px solid #e2e8f0;'>Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                {$itemsHtml}
                            </tbody>
                        </table>

                        <div style='text-align: center; margin: 30px 0 20px 0;'>
                            <a href='{$trackingUrl}' style='background: #16a34a; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; padding: 12px 28px; border-radius: 8px; display: inline-block; box-shadow: 0 4px 10px rgba(22, 163, 74, 0.25);'>
                                📍 THEO DÕI HÀNH TRÌNH & BÀN GIAO ĐƠN HÀNG
                            </a>
                        </div>

                        <div style='background: #fffbeb; border: 1px dashed #fde68a; border-radius: 8px; padding: 12px 16px; margin-top: 20px;'>
                            <p style='margin: 0; font-size: 12.5px; color: #92400e; line-height: 1.5;'>
                                ℹ️ <strong>Lưu ý đồng kiểm:</strong> Quý khách vui lòng kiểm đếm số lượng thùng/kiện khi nhận bàn giao. Nếu có phát sinh thiếu món hoặc móp méo, quý khách có thể gửi biên bản phản hồi trực tiếp ngay trên trang Tracking.
                            </p>
                        </div>
                    </div>
                    <div style='background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 12px; color: #94a3b8;'>
                        Dong Khoi Store • Trung Tâm Cung Ứng B2B Toàn Diện • Hotline: 0917.379.031
                    </div>
                </div>
            </body>
            </html>";

            $mail->AltBody = "Kính gửi $buyerName, đơn hàng #$orderNum của bạn đã xuất kho và đang trên đường giao. Tổng: $totalFmt. Xem chi tiết tại: $trackingUrl";

            $mail->send();

            // 6. Update delivering_notified_at
            $updStmt = $this->conn->prepare("UPDATE orders SET delivering_notified_at = NOW() WHERE id = ?");
            $updStmt->bind_param("i", $orderId);
            $updStmt->execute();
            $updStmt->close();

            // 7. Insert audit log in order_logs
            $logNote = "[EMAIL THÔNG BÁO GIAO HÀNG]: Đã gửi email xuất kho tới " . $order['buyer_email'];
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
                'message' => "Đã gửi email thông báo xuất kho thành công tới " . $order['buyer_email']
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
}
