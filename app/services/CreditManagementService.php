<?php
/**
 * CreditManagementService.php
 * Enterprise B2B Trade Credit & Risk Management Service
 * Standardized Policy: Fixed 30-Day Monthly Cycle — Settlement Cutoff 18:00 on the 5th of every month.
 * Accounts with unpaid Statements of Account past 18:00 on the 5th are automatically placed on Credit Hold.
 */

require_once __DIR__ . '/../../bootstrap.php';

class CreditManagementService {
    private $conn;

    public function __construct($conn = null) {
        $this->conn = $conn ?: getDbConnection();
    }

    /**
     * Check if buyer has any overdue Statement of Account (unsettled past 18:00 on the 5th)
     */
    public function getOverdueStatement(int $userId): ?array {
        $chk = $this->conn->query("SHOW TABLES LIKE 'billing_statements'");
        if (!$chk || $chk->num_rows === 0) {
            return null;
        }

        // Refresh overdue flags past 18:00 cutoff
        $chkDueAt = $this->conn->query("SHOW COLUMNS FROM billing_statements LIKE 'due_at'");
        if ($chkDueAt && $chkDueAt->num_rows > 0) {
            @$this->conn->query("UPDATE billing_statements SET status = 'overdue' WHERE user_id = $userId AND status IN ('issued', 'partially_paid') AND NOW() > COALESCE(due_at, CONCAT(due_date, ' 18:00:00'))");
        } else {
            @$this->conn->query("UPDATE billing_statements SET status = 'overdue' WHERE user_id = $userId AND status IN ('issued', 'partially_paid') AND NOW() > CONCAT(due_date, ' 18:00:00')");
        }

        $stmt = $this->conn->prepare("SELECT * FROM billing_statements WHERE user_id = ? AND status = 'overdue' ORDER BY due_date ASC LIMIT 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        return ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
    }

    /**
     * Retrieve complete B2B credit profile for a user
     */
    public function getCreditProfile(int $userId): ?array {
        $stmt = $this->conn->prepare("SELECT id, username, email, role, institution_name, credit_limit, current_debt, security_deposit FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res->fetch_assoc();

        if (!$user) {
            return null;
        }

        $creditLimit = (float)($user['credit_limit'] ?? 0);
        $currentDebt = (float)($user['current_debt'] ?? 0);
        $deposit     = (float)($user['security_deposit'] ?? 0);
        $available   = max(0.0, $creditLimit - $currentDebt);
        $utilization = $creditLimit > 0 ? round(($currentDebt / $creditLimit) * 100, 1) : 0.0;
        $overdueSoa  = $this->getOverdueStatement($userId);

        // Compute next 5th-of-month 18:00 settlement cutoff for UI display
        $nowTs = time();
        $thisMonth5th = strtotime(date('Y-m-05 18:00:00'));
        $nextCutoffTs = ($nowTs <= $thisMonth5th)
            ? $thisMonth5th
            : strtotime(date('Y-m-05 18:00:00', strtotime('first day of next month')));

        return [
            'user_id'             => (int)$user['id'],
            'username'            => $user['username'],
            'role'                => $user['role'],
            'institution_name'    => $user['institution_name'] ?: 'B2B Partner',
            'credit_limit'        => $creditLimit,
            'current_debt'        => $currentDebt,
            'security_deposit'    => $deposit,
            'available_credit'    => $overdueSoa ? 0.0 : $available,
            'utilization_percent' => $utilization,
            'is_healthy'          => ($utilization < 90.0 && !$overdueSoa),
            'has_overdue_soa'     => ($overdueSoa !== null),
            'overdue_statement'   => $overdueSoa,
            'next_cutoff_display' => date('H:i, M d, Y', $nextCutoffTs)
        ];
    }

    /**
     * Evaluate credit approval for an ad-hoc or scheduled wholesale order
     */
    public function evaluateOrderCredit(int $userId, float $orderTotal): array {
        $profile = $this->getCreditProfile($userId);
        if (!$profile) {
            return [
                'status'           => 'REJECTED',
                'reason'           => 'User credit profile not found.',
                'message'          => 'User credit profile not found.',
                'approved'         => false,
                'required_deposit' => $orderTotal,
                'deferred_amount'  => 0.0
            ];
        }

        // Enforce strict Credit Hold if partner missed the 18:00 5th-of-month SOA settlement deadline
        if (!empty($profile['has_overdue_soa']) && !empty($profile['overdue_statement'])) {
            $soaCode = $profile['overdue_statement']['statement_code'] ?? 'SOA';
            return [
                'status'           => 'CREDIT_HOLD_OVERDUE',
                'approved'         => false,
                'required_deposit' => $orderTotal,
                'deferred_amount'  => 0.0,
                'available_credit' => 0.0,
                'remaining_credit' => 0.0,
                'message'          => "Trade Credit Hold: Statement #{$soaCode} passed the monthly settlement cutoff (18:00 on the 5th). Please settle your overdue SOA in My Account or pay 100% upfront."
            ];
        }

        $available = $profile['available_credit'];

        if ($orderTotal <= $available && $profile['credit_limit'] > 0) {
            return [
                'status'           => 'APPROVED_ON_CREDIT',
                'approved'         => true,
                'required_deposit' => 0.0,
                'deferred_amount'  => $orderTotal,
                'available_credit' => $available,
                'remaining_credit' => $available - $orderTotal,
                'message'          => 'Order approved under 30-day trade credit line. Payable by 18:00 on the 5th of next month.'
            ];
        } else {
            $excessAmount = $orderTotal - $available;
            $percentageDeposit = round($orderTotal * 0.30, 2);
            $requiredDeposit = max($excessAmount, $percentageDeposit);
            $requiredDeposit = min($orderTotal, $requiredDeposit);
            $deferredAmount = $orderTotal - $requiredDeposit;

            return [
                'status'           => 'DEPOSIT_REQUIRED',
                'approved'         => false,
                'required_deposit' => $requiredDeposit,
                'deferred_amount'  => $deferredAmount,
                'available_credit' => $available,
                'remaining_credit' => 0.0,
                'message'          => sprintf(
                    'Order exceeds available credit limit (%s). A security down-payment of %s is required. Remaining %s will be billed on your monthly SOA (due 18:00 on the 5th).',
                    format_vnd($available),
                    format_vnd($requiredDeposit),
                    format_vnd($deferredAmount)
                )
            ];
        }
    }

    /**
     * Record unsettled trade debt upon order confirmation/dispatch
     */
    public function recordDebt(int $userId, float $amount): bool {
        if ($amount <= 0) return true;
        $stmt = $this->conn->prepare("UPDATE users SET current_debt = current_debt + ? WHERE id = ?");
        $stmt->bind_param("di", $amount, $userId);
        return $stmt->execute();
    }

    /**
     * Release unsettled debt upon statement reconciliation/payment or order cancellation
     */
    public function releaseDebt(int $userId, float $amount): bool {
        if ($amount <= 0) return true;
        $stmt = $this->conn->prepare("UPDATE users SET current_debt = GREATEST(0.00, current_debt - ?) WHERE id = ?");
        $stmt->bind_param("di", $amount, $userId);
        return $stmt->execute();
    }

    /**
     * Update institutional credit limit (Admin action)
     */
    public function updateCreditLimit(int $userId, float $newLimit): bool {
        $stmt = $this->conn->prepare("UPDATE users SET credit_limit = ? WHERE id = ?");
        $stmt->bind_param("di", $newLimit, $userId);
        return $stmt->execute();
    }

    /**
     * Adjust escrow security deposit
     */
    public function updateSecurityDeposit(int $userId, float $amount): bool {
        $stmt = $this->conn->prepare("UPDATE users SET security_deposit = ? WHERE id = ?");
        $stmt->bind_param("di", $amount, $userId);
        return $stmt->execute();
    }
}
