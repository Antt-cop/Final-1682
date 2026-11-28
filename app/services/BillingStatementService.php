<?php
/**
 * BillingStatementService.php
 * SCM Consolidated Billing & Statement of Account (SOA) Service
 * Standardized Policy: Fixed 30-Day Monthly Cycle — Settlement Cutoff strictly at 18:00 on the 5th of the following month.
 */

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/CreditManagementService.php';
require_once __DIR__ . '/StandingAgreementService.php';

class BillingStatementService {
    private $conn;
    private $creditService;

    public function __construct($conn = null) {
        $this->conn = $conn ?: getDbConnection();
        $this->creditService = new CreditManagementService($this->conn);
        // Ensure due_at column exists via StandingAgreementService schema check
        new StandingAgreementService($this->conn);
        $this->refreshAllOverdueStatements();
    }

    /**
     * Compute the exact 5th-of-following-month 18:00 settlement cutoff for a given cycle_end date
     */
    public static function calculateMonthlyCutoff(string $cycleEnd): array {
        $endTs = strtotime($cycleEnd) ?: time();
        $nextMonthFirst = strtotime('first day of next month', strtotime(date('Y-m-01', $endTs)));
        $dueDate = date('Y-m-05', $nextMonthFirst);
        $dueAt   = $dueDate . ' 18:00:00';
        return [
            'due_date' => $dueDate,
            'due_at'   => $dueAt
        ];
    }

    /**
     * Automatically mark statements past 18:00 on the 5th as 'overdue'
     */
    public function refreshAllOverdueStatements(): void {
        try {
            $chk = $this->conn->query("SHOW COLUMNS FROM billing_statements LIKE 'due_at'");
            if ($chk && $chk->num_rows > 0) {
                @$this->conn->query("UPDATE billing_statements SET status = 'overdue' WHERE status IN ('issued', 'partially_paid') AND NOW() > COALESCE(due_at, CONCAT(due_date, ' 18:00:00'))");
            } else {
                @$this->conn->query("UPDATE billing_statements SET status = 'overdue' WHERE status IN ('issued', 'partially_paid') AND NOW() > CONCAT(due_date, ' 18:00:00')");
            }
        } catch (\Throwable $e) {
            // Ignore if table not yet migrated
        }
    }

    /**
     * Get all billing statements for a specific buyer
     */
    public function getStatementsByUser(int $userId): array {
        $stmt = $this->conn->prepare("
            SELECT s.*, 
                   COUNT(o.id) AS total_orders_count,
                   COALESCE(s.due_at, CONCAT(s.due_date, ' 18:00:00')) AS cutoff_datetime,
                   TIMESTAMPDIFF(HOUR, NOW(), COALESCE(s.due_at, CONCAT(s.due_date, ' 18:00:00'))) AS hours_until_due
            FROM billing_statements s
            LEFT JOIN orders o ON o.statement_id = s.id
            WHERE s.user_id = ?
            GROUP BY s.id
            ORDER BY s.id DESC
        ");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $statements = [];
        while ($row = $res->fetch_assoc()) {
            $statements[] = $row;
        }
        return $statements;
    }

    /**
     * Get detailed Statement of Account with attached orders and customer profile
     */
    public function getStatementDetails(int $statementId): ?array {
        $stmt = $this->conn->prepare("
            SELECT s.*, 
                   COALESCE(s.due_at, CONCAT(s.due_date, ' 18:00:00')) AS cutoff_datetime,
                   u.username, u.email, u.institution_name, u.contact_phone, u.shipping_address,
                   a.agreement_code, a.title AS agreement_title
            FROM billing_statements s
            JOIN users u ON s.user_id = u.id
            LEFT JOIN standing_agreements a ON s.agreement_id = a.id
            WHERE s.id = ?
        ");
        $stmt->bind_param("i", $statementId);
        $stmt->execute();
        $res = $stmt->get_result();
        $statement = $res->fetch_assoc();
        if (!$statement) return null;

        $orderStmt = $this->conn->prepare("
            SELECT o.*, b.batch_code, b.scheduled_date AS batch_delivery_date
            FROM orders o
            LEFT JOIN delivery_batches b ON o.batch_id = b.id
            WHERE o.statement_id = ?
            ORDER BY o.created_at ASC
        ");
        $orderStmt->bind_param("i", $statementId);
        $orderStmt->execute();
        $orderRes = $orderStmt->get_result();
        $orders = [];

        while ($o = $orderRes->fetch_assoc()) {
            $itemStmt = $this->conn->prepare("
                SELECT oi.*, p.name AS product_name, p.sku, p.unit_type, p.box_unit
                FROM order_items oi
                JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = ?
            ");
            $itemStmt->bind_param("i", $o['id']);
            $itemStmt->execute();
            $itemRes = $itemStmt->get_result();
            $items = [];
            while ($item = $itemRes->fetch_assoc()) {
                $items[] = $item;
            }
            $o['items'] = $items;
            $orders[] = $o;
        }

        $statement['orders'] = $orders;
        return $statement;
    }

    /**
     * Generate a 30-day cycle Statement of Account with fixed cutoff at 18:00 on the 5th of the following month
     */
    public function generateCycleStatement(int $userId, string $cycleStart, string $cycleEnd, ?int $agreementId = null): ?int {
        if ($agreementId === null) {
            $agrRes = $this->conn->query("SELECT id FROM standing_agreements WHERE user_id = $userId ORDER BY FIELD(status, 'active', 'paused'), id DESC LIMIT 1");
            if ($agrRes && $ar = $agrRes->fetch_assoc()) {
                $agreementId = (int)$ar['id'];
            }
        }

        // Query unbilled deferred orders (exclude cancelled/returned or unpaid-deposit pending orders)
        $stmt = $this->conn->prepare("
            SELECT id, total_amount, deposit_amount
            FROM orders
            WHERE user_id = ?
              AND payment_mode IN ('deferred_to_cycle', 'partial_deposit')
              AND payment_status = 'unpaid'
              AND status NOT IN ('cancelled', 'returned')
              AND NOT (payment_mode = 'partial_deposit' AND status = 'pending')
              AND statement_id IS NULL
              AND DATE(created_at) BETWEEN ? AND ?
        ");
        $stmt->bind_param("iss", $userId, $cycleStart, $cycleEnd);
        $stmt->execute();
        $res = $stmt->get_result();
        $orders = [];
        $totalDeferred = 0.0;

        while ($row = $res->fetch_assoc()) {
            $orders[] = $row;
            $unsettled = (float)$row['total_amount'] - (float)$row['deposit_amount'];
            $totalDeferred += max(0.0, $unsettled);
        }

        if (empty($orders)) {
            return null;
        }

        $cycleMonthTag = date('Ym', strtotime($cycleEnd) ?: time());
        $code = sprintf("SOA-%s-%s", $cycleMonthTag, strtoupper(substr(uniqid(), -4)));
        $cutoff = self::calculateMonthlyCutoff($cycleEnd);
        $dueDate = $cutoff['due_date'];
        $dueAt   = $cutoff['due_at'];
        $initStatus = (strtotime($dueAt) < time()) ? 'overdue' : 'issued';
        $notes = "30-day monthly consolidated SOA. Settlement strictly due by 18:00 on " . date('d/m/Y', strtotime($dueDate)) . ".";

        $chkDueAt = $this->conn->query("SHOW COLUMNS FROM billing_statements LIKE 'due_at'");
        if ($chkDueAt && $chkDueAt->num_rows > 0) {
            $insertStmt = $this->conn->prepare("
                INSERT INTO billing_statements 
                (statement_code, user_id, agreement_id, cycle_start, cycle_end, total_amount, paid_amount, due_date, due_at, status, notes)
                VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, ?, ?, ?)
            ");
            $insertStmt->bind_param("siissdssss", $code, $userId, $agreementId, $cycleStart, $cycleEnd, $totalDeferred, $dueDate, $dueAt, $initStatus, $notes);
        } else {
            $insertStmt = $this->conn->prepare("
                INSERT INTO billing_statements 
                (statement_code, user_id, agreement_id, cycle_start, cycle_end, total_amount, paid_amount, due_date, status, notes)
                VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, ?, ?)
            ");
            $insertStmt->bind_param("siissdsss", $code, $userId, $agreementId, $cycleStart, $cycleEnd, $totalDeferred, $dueDate, $initStatus, $notes);
        }

        if (!$insertStmt->execute()) {
            return null;
        }

        $statementId = (int)$this->conn->insert_id;

        $orderIds = array_column($orders, 'id');
        $inClause = implode(',', array_map('intval', $orderIds));
        $this->conn->query("UPDATE orders SET statement_id = $statementId WHERE id IN ($inClause)");

        return $statementId;
    }

    /**
     * Settle Statement of Account (Paid via MoMo, VNPAY, or Corporate Bank Wire)
     */
    public function settleStatement(int $statementId, string $paymentMethod, float $amount): bool {
        $stmt = $this->conn->prepare("SELECT * FROM billing_statements WHERE id = ?");
        $stmt->bind_param("i", $statementId);
        $stmt->execute();
        $statement = $stmt->get_result()->fetch_assoc();
        if (!$statement) return false;

        $newPaid = (float)$statement['paid_amount'] + $amount;
        $total = (float)$statement['total_amount'];
        $status = ($newPaid >= $total) ? 'settled' : 'partially_paid';
        $now = date('Y-m-d H:i:s');

        $updateStmt = $this->conn->prepare("
            UPDATE billing_statements 
            SET paid_amount = ?, status = ?, payment_method = ?, settled_at = ? 
            WHERE id = ?
        ");
        $updateStmt->bind_param("dsssi", $newPaid, $status, $paymentMethod, $now, $statementId);
        if ($updateStmt->execute()) {
            $this->creditService->releaseDebt((int)$statement['user_id'], $amount);

            if ($status === 'settled') {
                $this->conn->query("UPDATE orders SET payment_status = 'paid' WHERE statement_id = $statementId");
            }
            return true;
        }

        return false;
    }
}
