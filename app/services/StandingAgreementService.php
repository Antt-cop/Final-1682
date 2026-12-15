<?php
/**
 * StandingAgreementService.php
 * Two-Way B2B Master Distribution Contracts, Digital Signatures, Standing SKU Templates & Fleet Releases.
 * Standardized Billing Policy: Fixed 30-Day Monthly Cycle (Settlement Cutoff: 18:00 on the 5th of every month).
 */

require_once __DIR__ . '/../../bootstrap.php';

class StandingAgreementService {
    private $conn;
    private static bool $schemaEnsured = false;

    public function __construct($conn = null) {
        $this->conn = $conn ?: getDbConnection();
        $this->ensureContractSchema();
    }

    /**
     * Idempotently ensure contract lifecycle, E-signature, SKU template, and SOA due_at columns exist
     */
    public function ensureContractSchema(): void {
        if (self::$schemaEnsured) {
            return;
        }
        self::$schemaEnsured = true;

        try {
            $chkTable = $this->conn->query("SHOW TABLES LIKE 'standing_agreements'");
            if (!$chkTable || $chkTable->num_rows === 0) {
                return;
            }

            $cols = [];
            $res = $this->conn->query("SHOW COLUMNS FROM standing_agreements");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $cols[$r['Field']] = $r;
                }
            }

            // Expand status ENUM to include pending_review, pending_signature, rejected
            if (isset($cols['status']) && strpos($cols['status']['Type'], 'pending_review') === false) {
                @$this->conn->query("ALTER TABLE standing_agreements MODIFY COLUMN status ENUM('pending_review','pending_signature','active','paused','completed','cancelled','rejected') NOT NULL DEFAULT 'pending_review'");
            }

            // Standardize billing_cycle default to net_30
            if (isset($cols['billing_cycle'])) {
                @$this->conn->query("ALTER TABLE standing_agreements MODIFY COLUMN billing_cycle ENUM('net_15','net_30') NOT NULL DEFAULT 'net_30'");
            }

            if (!isset($cols['approved_credit_limit'])) {
                @$this->conn->query("ALTER TABLE standing_agreements ADD COLUMN approved_credit_limit DECIMAL(12,2) NOT NULL DEFAULT 20000000.00 AFTER recurring_budget");
            }
            if (!isset($cols['required_deposit'])) {
                @$this->conn->query("ALTER TABLE standing_agreements ADD COLUMN required_deposit DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER approved_credit_limit");
            }
            if (!isset($cols['template_items'])) {
                @$this->conn->query("ALTER TABLE standing_agreements ADD COLUMN template_items TEXT NULL AFTER notes");
            }
            if (!isset($cols['signed_by_name'])) {
                @$this->conn->query("ALTER TABLE standing_agreements ADD COLUMN signed_by_name VARCHAR(150) NULL AFTER status");
            }
            if (!isset($cols['signed_at'])) {
                @$this->conn->query("ALTER TABLE standing_agreements ADD COLUMN signed_at DATETIME NULL AFTER signed_by_name");
            }

            // Ensure billing_statements.due_at exists for exact 18:00 on 5th cutoff tracking
            $chkSoa = $this->conn->query("SHOW COLUMNS FROM billing_statements LIKE 'due_at'");
            if ($chkSoa && $chkSoa->num_rows === 0) {
                @$this->conn->query("ALTER TABLE billing_statements ADD COLUMN due_at DATETIME NULL AFTER due_date");
                @$this->conn->query("UPDATE billing_statements SET due_at = CONCAT(due_date, ' 18:00:00') WHERE due_at IS NULL");
            }
        } catch (\Throwable $e) {
            // Fail silently if DB read-only
        }
    }

    /**
     * Get the active standing agreement for a given user
     */
    public function getActiveAgreement(int $userId): ?array {
        $stmt = $this->conn->prepare("
            SELECT * FROM standing_agreements 
            WHERE user_id = ? AND status = 'active' 
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        return $res->fetch_assoc() ?: null;
    }

    /**
     * Get the most relevant / latest contract for a user across all statuses
     * Prioritizes: active -> pending_signature -> pending_review -> paused -> others
     */
    public function getLatestAgreementForUser(int $userId): ?array {
        $stmt = $this->conn->prepare("
            SELECT * FROM standing_agreements
            WHERE user_id = ?
            ORDER BY FIELD(status, 'active', 'pending_signature', 'pending_review', 'paused', 'completed', 'rejected', 'cancelled'), id DESC
            LIMIT 1
        ");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $agr = $res ? $res->fetch_assoc() : null;
        if ($agr) {
            $agr['decoded_template_items'] = $this->resolveTemplateItems($agr['template_items'] ?? '');
        }
        return $agr ?: null;
    }

    /**
     * Fetch full contract details by ID (with user & resolved template SKU items)
     */
    public function getAgreementById(int $agreementId): ?array {
        $stmt = $this->conn->prepare("
            SELECT a.*, u.username, u.email, u.role, u.institution_name, u.contact_phone, u.shipping_address,
                   u.credit_limit AS user_credit_limit, u.current_debt AS user_current_debt, u.security_deposit AS user_security_deposit
            FROM standing_agreements a
            JOIN users u ON u.id = a.user_id
            WHERE a.id = ?
            LIMIT 1
        ");
        $stmt->bind_param("i", $agreementId);
        $stmt->execute();
        $res = $stmt->get_result();
        $agr = $res ? $res->fetch_assoc() : null;
        if (!$agr) {
            return null;
        }
        $agr['decoded_template_items'] = $this->resolveTemplateItems($agr['template_items'] ?? '');
        return $agr;
    }

    /**
     * Resolve JSON template_items into rich product details
     */
    public function resolveTemplateItems(?string $json): array {
        if (empty($json)) return [];
        $raw = json_decode($json, true);
        if (!is_array($raw) || empty($raw)) return [];

        $qtyByPid = [];
        foreach ($raw as $entry) {
            $pid = intval($entry['product_id'] ?? 0);
            $qty = intval($entry['qty'] ?? 0);
            if ($pid > 0 && $qty > 0) {
                $qtyByPid[$pid] = $qty;
            }
        }
        if (empty($qtyByPid)) return [];

        $idList = implode(',', array_keys($qtyByPid));
        $res = $this->conn->query("SELECT id, sku, name, box_unit, unit_type, conversion_rate, price_box, base_price, pack_size, price_pack, stock_quantity, storage_type FROM products WHERE id IN ($idList)");
        $items = [];
        if ($res) {
            while ($p = $res->fetch_assoc()) {
                $pid = (int)$p['id'];
                $qty = $qtyByPid[$pid] ?? 5;
                $units = get_product_sale_units($p, 'distributor');
                $boxInfo = $units['box'] ?? reset($units);
                $discPct = calculate_tier_discount_percent($qty, 'distributor');
                $unitPrice = (float)($boxInfo['price'] ?? $p['base_price']);
                $netUnitPrice = $unitPrice * (1 - $discPct / 100);

                $items[] = [
                    'product_id'      => $pid,
                    'sku'             => $p['sku'] ?: ('SKU-' . $pid),
                    'name'            => $p['name'],
                    'box_unit'        => $boxInfo['name'] ?? ($p['box_unit'] ?: 'Box'),
                    'conversion_rate' => max(1, (int)($p['conversion_rate'] ?? 1)),
                    'base_unit'       => $p['unit_type'] ?: 'Unit',
                    'qty'             => $qty,
                    'list_price'      => $unitPrice,
                    'discount_pct'    => $discPct,
                    'net_unit_price'  => $netUnitPrice,
                    'line_total'      => $netUnitPrice * $qty
                ];
            }
        }
        return $items;
    }

    /**
     * Step 1 (Buyer): Distributor submits a Standing Supply Contract Proposal
     */
    public function submitDistributorProposal(int $userId, array $data): ?int {
        if ($userId <= 0) return null;

        $code = sprintf("AGR-%s-%s", date('Y'), strtoupper(substr(uniqid(), -4)));
        $title = trim($data['title'] ?? '');
        if ($title === '') {
            $title = 'B2B Master Wholesale Distribution Agreement';
        }

        $frequency     = in_array($data['frequency'] ?? '', ['weekly', 'biweekly', 'monthly'], true) ? $data['frequency'] : 'weekly';
        $deliveryDays  = strtolower(trim($data['delivery_days'] ?? 'mon,thu')) ?: 'mon,thu';
        $billingCycle  = 'net_30'; // Fixed 30-day cycle (Cutoff 18:00 on 5th monthly)
        $startDate     = !empty($data['start_date']) ? $data['start_date'] : date('Y-m-d');
        $months        = max(1, min(24, intval($data['duration_months'] ?? 6)));
        $endDate       = !empty($data['end_date']) ? $data['end_date'] : date('Y-m-d', strtotime("+$months months", strtotime($startDate)));
        $budget        = max(0.0, floatval($data['recurring_budget'] ?? 30000000));
        $desiredCredit = max(20000000.0, floatval($data['desired_credit_limit'] ?? $budget));
        $notes         = trim($data['notes'] ?? '');
        $templateJson  = !empty($data['template_items']) && is_array($data['template_items'])
                         ? json_encode(array_values($data['template_items']), JSON_UNESCAPED_UNICODE)
                         : null;

        $stmt = $this->conn->prepare("
            INSERT INTO standing_agreements
            (agreement_code, user_id, title, frequency, delivery_days, billing_cycle, start_date, end_date, recurring_budget, approved_credit_limit, required_deposit, notes, template_items, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, ?, 'pending_review')
        ");
        $stmt->bind_param("sissssssddss", $code, $userId, $title, $frequency, $deliveryDays, $billingCycle, $startDate, $endDate, $budget, $desiredCredit, $notes, $templateJson);
        if (!$stmt->execute()) {
            return null;
        }

        $newId = (int)$this->conn->insert_id;

        // Notify Admin in messages
        $chkMsg = $this->conn->query("SHOW TABLES LIKE 'messages'");
        if ($chkMsg && $chkMsg->num_rows > 0) {
            $subj = "[Contract Proposal #$code] New B2B Standing Supply Request";
            $body = "A Wholesale Distributor submitted Standing Contract Proposal #$code:\n"
                  . "- Title: $title\n"
                  . "- Requested Schedule: " . ucfirst($frequency) . " (" . strtoupper($deliveryDays) . ")\n"
                  . "- Billing Policy: Fixed 30-Day Monthly (Settlement Cutoff: 18:00 on the 5th of every month)\n"
                  . "- Estimated Monthly Volume: " . format_vnd($budget) . "\n"
                  . "- Requested Credit Line: " . format_vnd($desiredCredit) . "\n\n"
                  . "Please review and issue the official contract offer in Admin -> Standing Contracts.";
            $mStmt = $this->conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, 1, ?, ?, NOW())");
            if ($mStmt) {
                $mStmt->bind_param("iss", $userId, $subj, $body);
                $mStmt->execute();
                $mStmt->close();
            }
        }

        $this->dispatchContractEmail($newId, 'proposal_submitted');
        return $newId;
    }

    /**
     * Admin creates a Standing Supply Agreement directly (either 'pending_signature' offer or immediately 'active')
     */
    public function createAgreement(array $data, int $initialWeeks = 4): ?int {
        $userId = intval($data['user_id'] ?? 0);
        $title  = trim($data['title'] ?? '');
        if ($userId <= 0 || $title === '') {
            return null;
        }

        $code = !empty($data['agreement_code'])
            ? strtoupper(trim($data['agreement_code']))
            : sprintf("AGR-%s-%s", date('Y'), strtoupper(substr(uniqid(), -4)));

        $frequency    = in_array($data['frequency'] ?? '', ['weekly', 'biweekly', 'monthly'], true) ? $data['frequency'] : 'weekly';
        $deliveryDays = strtolower(trim($data['delivery_days'] ?? 'mon,thu')) ?: 'mon,thu';
        $billingCycle = 'net_30'; // Fixed 30-day cycle (5th 18:00 monthly cutoff)
        $startDate    = !empty($data['start_date']) ? $data['start_date'] : date('Y-m-d');
        $endDate      = !empty($data['end_date']) ? $data['end_date'] : date('Y-m-d', strtotime('+6 months'));
        $budget       = max(0.0, floatval($data['recurring_budget'] ?? 0));
        $creditLimit  = max(0.0, floatval($data['approved_credit_limit'] ?? 30000000));
        $reqDeposit   = max(0.0, floatval($data['required_deposit'] ?? 0));
        $notes        = trim($data['notes'] ?? '');
        $status       = in_array($data['status'] ?? '', ['pending_signature', 'active', 'paused'], true) ? $data['status'] : 'pending_signature';

        $stmt = $this->conn->prepare("
            INSERT INTO standing_agreements
            (agreement_code, user_id, title, frequency, delivery_days, billing_cycle, start_date, end_date, recurring_budget, approved_credit_limit, required_deposit, notes, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("sissssssdddss", $code, $userId, $title, $frequency, $deliveryDays, $billingCycle, $startDate, $endDate, $budget, $creditLimit, $reqDeposit, $notes, $status);
        if (!$stmt->execute()) {
            return null;
        }

        $newId = (int)$this->conn->insert_id;

        if ($status === 'active') {
            if ($creditLimit > 0) {
                $this->conn->query("UPDATE users SET credit_limit = GREATEST(credit_limit, $creditLimit) WHERE id = $userId");
            }
            if ($initialWeeks > 0) {
                $this->generateScheduleBatches($newId, $initialWeeks);
            }
            $this->dispatchContractEmail($newId, 'contract_activated');
        } elseif ($status === 'pending_signature') {
            $this->notifyPartnerContractOffer($userId, $code, $creditLimit, $reqDeposit);
            $this->dispatchContractEmail($newId, 'offer_issued');
        }

        return $newId;
    }

    /**
     * Step 2 (Admin): Update / Approve / Issue Offer for an existing Standing Agreement
     */
    public function updateAgreement(int $agreementId, array $data): bool {
        if ($agreementId <= 0) return false;

        $existing = $this->getAgreementById($agreementId);
        if (!$existing) return false;

        $title        = trim($data['title'] ?? $existing['title']);
        $frequency    = in_array($data['frequency'] ?? '', ['weekly', 'biweekly', 'monthly'], true) ? $data['frequency'] : $existing['frequency'];
        $deliveryDays = strtolower(trim($data['delivery_days'] ?? $existing['delivery_days'])) ?: 'mon,thu';
        $billingCycle = 'net_30'; // Fixed 30-day cycle
        $startDate    = !empty($data['start_date']) ? $data['start_date'] : $existing['start_date'];
        $endDate      = !empty($data['end_date']) ? $data['end_date'] : $existing['end_date'];
        $budget       = max(0.0, floatval($data['recurring_budget'] ?? $existing['recurring_budget']));
        $creditLimit  = isset($data['approved_credit_limit']) ? max(0.0, floatval($data['approved_credit_limit'])) : (float)($existing['approved_credit_limit'] ?? 20000000);
        $reqDeposit   = isset($data['required_deposit']) ? max(0.0, floatval($data['required_deposit'])) : (float)($existing['required_deposit'] ?? 0);
        $notes        = trim($data['notes'] ?? ($existing['notes'] ?? ''));
        $allowedSt    = ['pending_review', 'pending_signature', 'active', 'paused', 'completed', 'cancelled', 'rejected'];
        $status       = in_array($data['status'] ?? '', $allowedSt, true) ? $data['status'] : $existing['status'];

        $stmt = $this->conn->prepare("
            UPDATE standing_agreements
            SET title = ?, frequency = ?, delivery_days = ?, billing_cycle = ?, start_date = ?, end_date = ?,
                recurring_budget = ?, approved_credit_limit = ?, required_deposit = ?, notes = ?, status = ?
            WHERE id = ?
        ");
        $stmt->bind_param("ssssssdddssi", $title, $frequency, $deliveryDays, $billingCycle, $startDate, $endDate, $budget, $creditLimit, $reqDeposit, $notes, $status, $agreementId);
        $ok = $stmt->execute();

        if ($ok) {
            $userId = (int)$existing['user_id'];
            if ($status === 'pending_signature' && $existing['status'] !== 'pending_signature') {
                $this->notifyPartnerContractOffer($userId, $existing['agreement_code'], $creditLimit, $reqDeposit);
                $this->dispatchContractEmail($agreementId, 'offer_issued');
            } elseif ($status === 'active' && $existing['status'] !== 'active') {
                if ($creditLimit > 0) {
                    $this->conn->query("UPDATE users SET credit_limit = GREATEST(credit_limit, $creditLimit) WHERE id = $userId");
                }
                $this->generateScheduleBatches($agreementId, 4);
                $this->dispatchContractEmail($agreementId, 'contract_activated');
            } elseif ($status !== $existing['status'] && in_array($status, ['paused', 'rejected', 'cancelled'], true)) {
                $this->dispatchContractEmail($agreementId, 'contract_' . $status);
            }
        }

        return $ok;
    }

    private function dispatchContractEmail(int $agreementId, string $event): void {
        try {
            require_once __DIR__ . '/NotificationService.php';
            $notif = new \App\Services\NotificationService($this->conn);
            $notif->sendContractLifecycleEmail($agreementId, $event);
        } catch (\Throwable $e) {
            // Never interrupt contract state transition if SMTP is unavailable
        }
    }

    private function notifyPartnerContractOffer(int $userId, string $code, float $creditLimit, float $reqDeposit): void {
        $chkMsg = $this->conn->query("SHOW TABLES LIKE 'messages'");
        if ($chkMsg && $chkMsg->num_rows > 0) {
            $subj = "[Action Required] B2B Master Contract Offer #$code Ready for Digital Signature";
            $body = "Dear Wholesale Partner,\n\n"
                  . "Dong Khoi Store Administration has approved and issued your B2B Master Supply Agreement (#$code):\n"
                  . "- Approved Institutional Credit Line: " . format_vnd($creditLimit) . "\n"
                  . "- Escrow Security Deposit Required: " . ($reqDeposit > 0 ? format_vnd($reqDeposit) : 'Waived (0 ₫)') . "\n"
                  . "- Billing Cycle: Fixed 30-Day Monthly (SOA settlement strictly due by 18:00 on the 5th of every month)\n\n"
                  . "Please visit My Account -> Review & Sign Master Contract to digitally sign and activate your scheduled fleet deliveries.";
            $mStmt = $this->conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (1, ?, ?, ?, NOW())");
            if ($mStmt) {
                $mStmt->bind_param("iss", $userId, $subj, $body);
                $mStmt->execute();
                $mStmt->close();
            }
        }
    }

    /**
     * Step 3 (Buyer): Digitally Sign & Activate a 'pending_signature' Master Contract
     */
    public function signAndActivateContract(int $agreementId, int $userId, string $signerName, bool $depositConfirmed = false): array {
        $agr = $this->getAgreementById($agreementId);
        if (!$agr || (int)$agr['user_id'] !== $userId) {
            return ['success' => false, 'message' => 'Contract not found or unauthorized.'];
        }
        if ($agr['status'] !== 'pending_signature') {
            return ['success' => false, 'message' => 'This contract is not awaiting signature (Current status: ' . $agr['status'] . ').'];
        }
        if (!empty($agr['signed_at'])) {
            return ['success' => false, 'message' => 'You have already signed this contract. Please wait for Administration to complete final activation (within 12 hours).'];
        }

        $signerName = trim($signerName);
        if ($signerName === '') {
            return ['success' => false, 'message' => 'Please enter the authorized signatory full name & title.'];
        }

        $reqDeposit = (float)($agr['required_deposit'] ?? 0);
        if ($reqDeposit > 0 && !$depositConfirmed && (float)($agr['user_security_deposit'] ?? 0) < $reqDeposit) {
            return ['success' => false, 'message' => 'Please confirm the Escrow Security Deposit payment (' . format_vnd($reqDeposit) . ') to submit your signature.'];
        }

        // Record Partner's digital signature while keeping status = 'pending_signature' until Admin reviews & activates!
        $now = date('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("
            UPDATE standing_agreements
            SET signed_by_name = ?, signed_at = ?
            WHERE id = ? AND user_id = ?
        ");
        $stmt->bind_param("ssii", $signerName, $now, $agreementId, $userId);
        if (!$stmt->execute()) {
            return ['success' => false, 'message' => 'Database error while recording digital signature.'];
        }

        if ($reqDeposit > 0 && $depositConfirmed) {
            $this->conn->query("UPDATE users SET security_deposit = GREATEST(security_deposit, $reqDeposit) WHERE id = $userId");
        }

        // Notify Admin internally to review & activate
        $chkMsg = $this->conn->query("SHOW TABLES LIKE 'messages'");
        if ($chkMsg && $chkMsg->num_rows > 0) {
            $code = $agr['agreement_code'];
            $creditLim = (float)($agr['approved_credit_limit'] ?? 20000000);
            $subj = "[Partner Signed #$code] Ready for Admin Final Activation";
            $body = "Partner \"" . ($agr['institution_name'] ?: $agr['username']) . "\" has digitally signed Contract #$code.\n"
                  . "- Signatory: $signerName\n"
                  . "- Signed At: $now\n"
                  . "- Approved Credit Line: " . format_vnd($creditLim) . "\n"
                  . "Please review the signed E-Contract and set Lifecycle Status to ACTIVE in Admin -> Standing Contracts.";
            $mStmt = $this->conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, 1, ?, ?, NOW())");
            if ($mStmt) {
                $mStmt->bind_param("iss", $userId, $subj, $body);
                $mStmt->execute();
                $mStmt->close();
            }
        }

        // Send thank-you + 12h review email to Partner & action-required alert to Admin
        $this->dispatchContractEmail($agreementId, 'contract_signed');

        return [
            'success' => true,
            'batches_created' => 0,
            'message' => "Thank you for signing Master Contract #{$agr['agreement_code']}! Please wait up to 12 hours for Dong Khoi Store Administration to verify and officially activate your contract & credit limit."
        ];
    }

    /**
     * Buyer pauses or resumes an active contract (e.g. holiday closure / warehouse audit)
     */
    public function toggleBuyerContractPause(int $agreementId, int $userId): array {
        $agr = $this->getAgreementById($agreementId);
        if (!$agr || (int)$agr['user_id'] !== $userId) {
            return ['success' => false, 'message' => 'Contract not found.'];
        }
        if (!in_array($agr['status'], ['active', 'paused'], true)) {
            return ['success' => false, 'message' => 'Only active or paused contracts can be toggled.'];
        }

        $nextStatus = ($agr['status'] === 'active') ? 'paused' : 'active';
        $stmt = $this->conn->prepare("UPDATE standing_agreements SET status = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("sii", $nextStatus, $agreementId, $userId);
        if (!$stmt->execute()) {
            return ['success' => false, 'message' => 'Could not update contract status.'];
        }

        if ($nextStatus === 'active') {
            $this->generateScheduleBatches($agreementId, 4);
            $this->dispatchContractEmail($agreementId, 'contract_resumed');
            return ['success' => true, 'message' => "Contract #{$agr['agreement_code']} resumed! Upcoming fleet delivery releases are active."];
        }
        $this->dispatchContractEmail($agreementId, 'contract_paused');
        return ['success' => true, 'message' => "Contract #{$agr['agreement_code']} paused temporarily. No new fleet batches will be scheduled until resumed."];
    }

    /**
     * Safely delete a Standing Agreement if it has NO linked orders or billing statements.
     * Cleans up any empty delivery_batches attached to the contract.
     */
    public function deleteAgreement(int $agreementId): array {
        if ($agreementId <= 0) {
            return ['success' => false, 'message' => 'Invalid agreement ID.'];
        }

        $agr = $this->getAgreementById($agreementId);
        if (!$agr) {
            return ['success' => false, 'message' => "Agreement #$agreementId not found."];
        }

        $code = $agr['agreement_code'];

        // 1. Check linked orders via delivery_batches
        $ordCnt = (int)($this->conn->query("
            SELECT COUNT(o.id) AS c
            FROM orders o
            JOIN delivery_batches b ON o.batch_id = b.id
            WHERE b.agreement_id = $agreementId
        ")->fetch_assoc()['c'] ?? 0);

        // 2. Check linked billing statements (SOA)
        $soaCnt = (int)($this->conn->query("
            SELECT COUNT(id) AS c
            FROM billing_statements
            WHERE agreement_id = $agreementId
        ")->fetch_assoc()['c'] ?? 0);

        if ($ordCnt > 0 || $soaCnt > 0) {
            $reasons = [];
            if ($ordCnt > 0) $reasons[] = "$ordCnt linked order(s)";
            if ($soaCnt > 0) $reasons[] = "$soaCnt billing statement(s)";
            return [
                'success' => false,
                'message' => "Cannot permanently delete Contract #$code because it has " . implode(' and ', $reasons) . ". Please set its status to Cancelled or Completed instead to preserve accounting records."
            ];
        }

        $this->conn->begin_transaction();
        try {
            $this->conn->query("DELETE FROM delivery_batches WHERE agreement_id = $agreementId");
            $del = $this->conn->prepare("DELETE FROM standing_agreements WHERE id = ?");
            $del->bind_param("i", $agreementId);
            $del->execute();
            $del->close();
            $this->conn->commit();
            return ['success' => true, 'message' => "Standing Contract #$code and its empty scheduled batches have been permanently deleted."];
        } catch (\Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => "Error deleting contract #$code: " . $e->getMessage()];
        }
    }

    /**
     * Get upcoming scheduled batches for an agreement
     */
    public function getUpcomingBatches(int $agreementId, int $limit = 6): array {
        $stmt = $this->conn->prepare("
            SELECT b.*, 
                   COUNT(CASE WHEN o.status NOT IN ('cancelled','returned') THEN o.id END) AS consolidated_order_count,
                   COALESCE(SUM(CASE WHEN o.status NOT IN ('cancelled','returned') THEN o.total_amount ELSE 0 END), 0.00) AS total_batch_value
            FROM delivery_batches b
            LEFT JOIN orders o ON o.batch_id = b.id
            WHERE b.agreement_id = ? AND b.status IN ('scheduled', 'packing', 'dispatched')
            GROUP BY b.id
            ORDER BY FIELD(b.status, 'dispatched', 'packing', 'scheduled'), b.scheduled_date ASC
            LIMIT ?
        ");
        $stmt->bind_param("ii", $agreementId, $limit);
        $stmt->execute();
        $res = $stmt->get_result();
        $batches = [];
        while ($row = $res->fetch_assoc()) {
            $batches[] = $row;
        }
        return $batches;
    }

    /**
     * Find next candidate batch for ad-hoc order consolidation
     * Must be in status 'scheduled' and before cut_off_time
     */
    public function getNextConsolidationBatch(int $userId): ?array {
        $agreement = $this->getActiveAgreement($userId);
        if (!$agreement) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("
            SELECT b.*,
                   TIMESTAMPDIFF(MINUTE, ?, b.cut_off_time) AS minutes_to_cutoff,
                   TIMESTAMPDIFF(HOUR, ?, b.cut_off_time) AS hours_to_cutoff
            FROM delivery_batches b
            WHERE b.agreement_id = ? 
              AND b.status = 'scheduled'
              AND b.cut_off_time > ?
            ORDER BY b.scheduled_date ASC
            LIMIT 1
        ");
        $stmt->bind_param("ssis", $now, $now, $agreement['id'], $now);
        $stmt->execute();
        $res = $stmt->get_result();
        $batch = $res->fetch_assoc();

        if ($batch) {
            $batch['agreement_title'] = $agreement['title'];
            $batch['agreement_code']  = $agreement['agreement_code'];
        }

        return $batch ?: null;
    }

    /**
     * Get detailed batch info including consolidated orders, items, and aggregated WMS zone picking list
     */
    public function getBatchDetails(int $batchId): ?array {
        $stmt = $this->conn->prepare("
            SELECT b.*, a.title AS agreement_title, a.agreement_code, a.user_id, a.billing_cycle,
                   u.username, u.institution_name, u.contact_phone, u.shipping_address
            FROM delivery_batches b
            JOIN standing_agreements a ON b.agreement_id = a.id
            JOIN users u ON a.user_id = u.id
            WHERE b.id = ?
        ");
        $stmt->bind_param("i", $batchId);
        $stmt->execute();
        $res = $stmt->get_result();
        $batch = $res->fetch_assoc();
        if (!$batch) return null;

        $orderStmt = $this->conn->prepare("
            SELECT id, total_amount, status, order_type, payment_mode, deposit_amount, shipping_address, created_at, is_urgent
            FROM orders
            WHERE batch_id = ? AND status NOT IN ('cancelled', 'returned')
            ORDER BY id ASC
        ");
        $orderStmt->bind_param("i", $batchId);
        $orderStmt->execute();
        $orderRes = $orderStmt->get_result();
        $orders = [];
        $totalItems = 0;
        $totalValue = 0.0;
        $zoneManifest = [];

        while ($o = $orderRes->fetch_assoc()) {
            $itemStmt = $this->conn->prepare("
                SELECT oi.*, p.name AS product_name, p.sku, p.unit_type, p.box_unit, p.conversion_rate, p.storage_zone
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
                $qty = (int)$item['quantity'];
                $totalItems += $qty;

                $zone = !empty($item['storage_zone']) ? $item['storage_zone'] : 'KHO_THUONG';
                $mKey = $item['product_id'] . ':' . ($item['unit_name'] ?? 'Box');
                if (!isset($zoneManifest[$zone][$mKey])) {
                    $zoneManifest[$zone][$mKey] = [
                        'product_id' => (int)$item['product_id'],
                        'sku'        => $item['sku'] ?: ('SKU-' . $item['product_id']),
                        'name'       => $item['product_name'],
                        'unit_name'  => $item['unit_name'] ?: ($item['box_unit'] ?: 'Box'),
                        'unit_ratio' => max(1, (int)($item['unit_ratio'] ?? 1)),
                        'base_unit'  => $item['unit_type'] ?: 'Unit',
                        'total_qty'  => 0,
                        'total_base' => 0
                    ];
                }
                $zoneManifest[$zone][$mKey]['total_qty']  += $qty;
                $zoneManifest[$zone][$mKey]['total_base'] += ($qty * max(1, (int)($item['unit_ratio'] ?? 1)));
            }
            $o['items'] = $items;
            $orders[] = $o;
            $totalValue += (float)$o['total_amount'];
        }

        $batch['orders']        = $orders;
        $batch['total_items']   = $totalItems;
        $batch['total_value']   = $totalValue;
        $batch['zone_manifest'] = $zoneManifest;

        return $batch;
    }

    /**
     * Generate future delivery releases (batches) respecting frequency (weekly / biweekly / monthly)
     */
    public function generateScheduleBatches(int $agreementId, int $weeksAhead = 4): int {
        $stmt = $this->conn->prepare("SELECT * FROM standing_agreements WHERE id = ?");
        $stmt->bind_param("i", $agreementId);
        $stmt->execute();
        $agr = $stmt->get_result()->fetch_assoc();
        if (!$agr || $agr['status'] !== 'active') return 0;

        $deliveryDays = array_map('strtolower', array_map('trim', explode(',', $agr['delivery_days'])));
        $dayMap = [
            'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7
        ];

        $targetDayNums = [];
        foreach ($deliveryDays as $d) {
            if (isset($dayMap[$d])) {
                $targetDayNums[] = $dayMap[$d];
            }
        }
        if (empty($targetDayNums)) {
            $targetDayNums = [1, 4]; // Default Mon, Thu
        }

        $createdCount = 0;
        $today = new DateTime('today');
        $agrStart = new DateTime($agr['start_date']);
        $startDate = ($agrStart > $today) ? clone $agrStart : clone $today;
        $endDate = (clone $startDate)->modify("+$weeksAhead weeks");
        $contractEnd = new DateTime($agr['end_date']);
        if ($endDate > $contractEnd) {
            $endDate = $contractEnd;
        }

        $anchorMonday = (clone $agrStart)->modify('monday this week');
        $seenMonthDay = [];

        $current = clone $startDate;
        while ($current <= $endDate) {
            $dayOfWeek = (int)$current->format('N');
            if (in_array($dayOfWeek, $targetDayNums, true)) {
                $shouldSchedule = true;
                if ($agr['frequency'] === 'biweekly') {
                    $curMonday = (clone $current)->modify('monday this week');
                    $weeksDiff = (int)floor($anchorMonday->diff($curMonday)->days / 7);
                    $shouldSchedule = ($weeksDiff % 2 === 0);
                } elseif ($agr['frequency'] === 'monthly') {
                    $ymKey = $current->format('Y-m') . '-' . $dayOfWeek;
                    if (isset($seenMonthDay[$ymKey])) {
                        $shouldSchedule = false;
                    } else {
                        $seenMonthDay[$ymKey] = true;
                    }
                }

                if ($shouldSchedule) {
                    $dateStr = $current->format('Y-m-d');

                    $checkStmt = $this->conn->prepare("SELECT id FROM delivery_batches WHERE agreement_id = ? AND scheduled_date = ?");
                    $checkStmt->bind_param("is", $agreementId, $dateStr);
                    $checkStmt->execute();
                    if ($checkStmt->get_result()->num_rows === 0) {
                        $weekNum = $current->format('W');
                        $dayCode = strtoupper(substr($current->format('D'), 0, 2));
                        $batchCode = sprintf("REL-%s-W%s-%s-A%d", $current->format('Y'), $weekNum, $dayCode, $agreementId);

                        $cutOff = (clone $current)->modify("-1 day")->setTime(18, 0, 0);
                        $cutOffStr = $cutOff->format('Y-m-d H:i:s');

                        $insertStmt = $this->conn->prepare("
                            INSERT INTO delivery_batches 
                            (batch_code, agreement_id, scheduled_date, cut_off_time, status, tracking_ref)
                            VALUES (?, ?, ?, ?, 'scheduled', 'PENDING-DISPATCH')
                        ");
                        $insertStmt->bind_param("siss", $batchCode, $agreementId, $dateStr, $cutOffStr);
                        if ($insertStmt->execute()) {
                            $createdCount++;
                        }
                    }
                }
            }
            $current->modify('+1 day');
        }

        return $createdCount;
    }

    /**
     * Update delivery batch status and synchronize consolidated orders
     */
    public function updateBatchStatus(int $batchId, string $status, ?string $trackingRef = null): bool {
        $now = date('Y-m-d H:i:s');
        if ($status === 'dispatched') {
            $stmt = $this->conn->prepare("UPDATE delivery_batches SET status = ?, tracking_ref = COALESCE(?, tracking_ref), dispatched_at = ? WHERE id = ?");
            $stmt->bind_param("sssi", $status, $trackingRef, $now, $batchId);
        } elseif ($status === 'delivered') {
            $stmt = $this->conn->prepare("UPDATE delivery_batches SET status = ?, delivered_at = ? WHERE id = ?");
            $stmt->bind_param("ssi", $status, $now, $batchId);
        } else {
            $stmt = $this->conn->prepare("UPDATE delivery_batches SET status = ?, tracking_ref = COALESCE(?, tracking_ref) WHERE id = ?");
            $stmt->bind_param("ssi", $status, $trackingRef, $batchId);
        }
        $ok = $stmt->execute();
        if ($ok && $status === 'dispatched') {
            $this->conn->query("UPDATE orders SET status = 'shipped' WHERE batch_id = $batchId AND status IN ('pending', 'processing')");

            require_once __DIR__ . '/NotificationService.php';
            $notif = new \App\Services\NotificationService($this->conn);
            $notif->sendBatchDeliveringEmails($batchId);
        } elseif ($ok && $status === 'delivered') {
            $this->conn->query("UPDATE orders SET status = 'delivered', payment_status = IF(payment_method = 'cod', 'paid', payment_status) WHERE batch_id = $batchId AND status IN ('pending', 'processing', 'shipped')");
        }
        return $ok;
    }
}
