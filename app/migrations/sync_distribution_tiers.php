<?php
/**
 * sync_distribution_tiers.php
 * Idempotent migration to align:
 *  1) `users.credit_limit` default to 0.00 for new Retail accounts
 *  2) Two-way B2B contract lifecycle, E-signature, and template SKU columns in `standing_agreements`
 *  3) Fixed 30-day cycle `due_at` (18:00 on the 5th of every month) column in `billing_statements`
 */
require_once __DIR__ . '/../../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/services/StandingAgreementService.php';

$conn = getDbConnection();

// 1. Trigger contract & SOA schema migration
$standingSvc = new StandingAgreementService($conn);
$standingSvc->ensureContractSchema();
echo "[OK] Synced standing_agreements & billing_statements schema (30-day cycle / 5th 18:00 cutoff)\n";

// 2. Standardize all existing contracts to fixed 30-day monthly cycle
$conn->query("UPDATE standing_agreements SET billing_cycle = 'net_30'");
echo "[OK] Standardized standing_agreements.billing_cycle to 'net_30'\n";

// 3. Set column default of credit_limit to 0.00 so self-registered retail buyers start with 0 credit
if ($conn->query("ALTER TABLE users MODIFY COLUMN credit_limit DECIMAL(12,2) NOT NULL DEFAULT 0.00")) {
    echo "[OK] Altered users.credit_limit DEFAULT to 0.00\n";
}

// 4. Ensure active Distributors have at least 20,000,000 VND credit line if 0
if ($conn->query("UPDATE users SET credit_limit = 20000000.00 WHERE role = 'distributor' AND status IN ('active', 'approved') AND credit_limit <= 0")) {
    echo "[OK] Synced active Distributor credit lines (Affected: {$conn->affected_rows})\n";
}

// 5. Reset accidental 20M default credit on pure Retail accounts that have NO standing agreements and NO unsettled debt
$sqlRetail = "
    UPDATE users u
    LEFT JOIN standing_agreements sa ON sa.user_id = u.id AND sa.status IN ('active', 'pending_signature', 'pending_review')
    SET u.credit_limit = 0.00
    WHERE u.role = 'buyer_canteen'
      AND u.current_debt <= 0
      AND sa.id IS NULL
";
if ($conn->query($sqlRetail)) {
    echo "[OK] Cleaned retail buyer credit_limit defaults (Affected: {$conn->affected_rows})\n";
}

echo "=== B2B DISTRIBUTION & 30-DAY CONTRACT SCHEMA SYNC COMPLETE ===\n";
