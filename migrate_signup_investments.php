<?php
/**
 * One-time migration: investment editing + sign-up tracking.
 *
 *   php migrate_signup_investments.php          preview
 *   php migrate_signup_investments.php --run    apply
 *
 * Command line only (.htaccess blocks it on the web). Additive and idempotent:
 * new nullable columns and two new tables; no existing value is touched.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}
require_once __DIR__ . '/includes/db.php';

$steps = [
    "ALTER TABLE investments
        ADD COLUMN IF NOT EXISTS payment_mode VARCHAR(30) CHARACTER SET utf8mb4 NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS reference_no VARCHAR(100) CHARACTER SET utf8mb4 NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS note VARCHAR(255) CHARACTER SET utf8mb4 NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL",
    "CREATE TABLE IF NOT EXISTS investment_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        investment_id INT NOT NULL,
        user_id INT NOT NULL,
        action VARCHAR(20) NOT NULL,
        old_amount DECIMAL(15,2) NULL,
        new_amount DECIMAL(15,2) NULL,
        share_change INT NOT NULL DEFAULT 0,
        changes TEXT NULL,
        reason VARCHAR(255) NULL,
        admin_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_investment (investment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS signup_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        attempt VARCHAR(16) NOT NULL DEFAULT '',
        step VARCHAR(40) NOT NULL,
        detail VARCHAR(255) NULL,
        full_name VARCHAR(100) NULL,
        phone VARCHAR(20) NULL,
        referrer_id INT NULL,
        user_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_created (created_at),
        KEY idx_attempt (attempt)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

$apply = in_array('--run', $argv ?? [], true);
foreach ($steps as $sql) {
    echo $sql, "\n";
    if ($apply) {
        getDB()->exec($sql);
        echo "-> done\n";
    }
    echo "\n";
}
echo $apply ? "Migration complete.\n" : "Preview only. Add --run to apply.\n";
