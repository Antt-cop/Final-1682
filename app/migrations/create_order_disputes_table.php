<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once ROOT_PATH . '/app/config/db_connect.php';

$conn = getDbConnection();

$sql = "
CREATE TABLE IF NOT EXISTS `order_disputes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `issue_type` ENUM('missing_items', 'damaged_goods', 'wrong_items', 'other') NOT NULL DEFAULT 'missing_items',
    `details` TEXT NOT NULL,
    `evidence_image` VARCHAR(255) DEFAULT NULL COMMENT 'Path to photo evidence or signed delivery slip',
    `status` ENUM('pending', 'investigating', 'resolved_redeliver', 'resolved_credit', 'rejected') NOT NULL DEFAULT 'pending',
    `resolution_action` ENUM('none', 'redeliver', 'credit_deduction', 'rejected') NOT NULL DEFAULT 'none',
    `deduction_amount` DECIMAL(12,2) DEFAULT 0.00 COMMENT 'Credit deduction amount if approved',
    `redelivery_date` DATE DEFAULT NULL COMMENT 'Scheduled redelivery date if approved',
    `resolution_note` TEXT DEFAULT NULL COMMENT 'Admin resolution explanation to customer',
    `resolved_by` INT DEFAULT NULL COMMENT 'Admin user ID who resolved',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` DATETIME DEFAULT NULL,
    INDEX `idx_order` (`order_id`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_status` (`status`),
    CONSTRAINT `fk_dispute_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

if ($conn->query($sql)) {
    echo "SUCCESS: Table `order_disputes` created or already exists.\n";
} else {
    echo "ERROR: " . $conn->error . "\n";
}
