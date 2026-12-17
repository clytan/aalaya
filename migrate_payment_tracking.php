<?php
/**
 * One-time migration: payment dates, payment age tracking, maturity bonus.
 *
 *   Preview (changes nothing):  /migrate_payment_tracking.php
 *   Apply:                      /migrate_payment_tracking.php?run=1
 *   CLI:                        php migrate_payment_tracking.php [--run]
 *
 * Admin login is required from the browser. Every step is idempotent, so
 * running it twice is harmless.
 *
 *  1. invoices.paid_at, maturity_credited_at, maturity_bonus_points (+ index).
 *  2. Backfill paid_at for paid invoices: the latest audit-log move to 'paid',
 *     else the user's registration-points credit, else updated_at.
 *  3. investments.created_at DATETIME -> TIMESTAMP. The old values were written
 *     in the server's MST clock, so they are converted from -07:00 to absolute
 *     instants; they then display correctly in IST.
 *  4. system_config.maturity_months = 100.
 */

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    require_once __DIR__ . '/includes/session.php';
    if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
        http_response_code(403);
        exit('Admin login required.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
require_once __DIR__ . '/includes/db.php';

$apply = $isCli ? in_array('--run', $argv ?? [], true) : (($_GET['run'] ?? '') === '1');
$pdo = getDB();

function out($line = '') { echo $line . "\n"; }
function columnExists($pdo, $table, $column) {
    $s = $pdo->prepare("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $s->execute([$table, $column]);
    return $s->fetchColumn();
}

out($apply ? '=== APPLYING MIGRATION ===' : '=== PREVIEW ONLY (add ?run=1 to apply) ===');
out('Database time (IST): ' . $pdo->query("SELECT NOW()")->fetchColumn());
out();

// ---------------------------------------------------------------- 1. columns
$hasPaidAt = columnExists($pdo, 'invoices', 'paid_at');
out('1. invoices.paid_at / maturity columns: ' . ($hasPaidAt ? 'already present' : 'will be added'));
if ($apply) {
    $pdo->exec("ALTER TABLE invoices
        ADD COLUMN IF NOT EXISTS paid_at TIMESTAMP NULL DEFAULT NULL AFTER status,
        ADD COLUMN IF NOT EXISTS maturity_credited_at TIMESTAMP NULL DEFAULT NULL AFTER paid_at,
        ADD COLUMN IF NOT EXISTS maturity_bonus_points DECIMAL(10,2) NULL DEFAULT NULL AFTER maturity_credited_at,
        ADD INDEX IF NOT EXISTS idx_invoices_paid_at (status, paid_at)");
    $hasPaidAt = true;
}

// ---------------------------------------------------------------- 2. backfill
// Source of truth, in order of preference.
$backfillExpr = "COALESCE(
    (SELECT MAX(a.created_at) FROM invoice_audit_log a WHERE a.invoice_id = i.id AND a.new_status = 'paid'),
    (SELECT MAX(r.created_at) FROM referral_transactions r WHERE r.user_id = i.user_id AND r.transaction_type = 'subscription_reward'),
    i.updated_at)";
$sourceExpr = "CASE
    WHEN EXISTS (SELECT 1 FROM invoice_audit_log a WHERE a.invoice_id = i.id AND a.new_status = 'paid') THEN 'audit log'
    WHEN EXISTS (SELECT 1 FROM referral_transactions r WHERE r.user_id = i.user_id AND r.transaction_type = 'subscription_reward') THEN 'points credit'
    ELSE 'updated_at' END";

$where = $hasPaidAt ? "i.status = 'paid' AND i.paid_at IS NULL" : "i.status = 'paid'";
$rows = $pdo->query("
    SELECT i.id, i.user_id, u.full_name, i.description, i.amount, i.created_at AS signed_up,
           $backfillExpr AS paid_at, $sourceExpr AS source
      FROM invoices i JOIN users u ON u.id = i.user_id
     WHERE $where
     ORDER BY i.id")->fetchAll();

out();
out('2. Paid dates to fill in: ' . count($rows));
$bySource = [];
foreach ($rows as $r) {
    $bySource[$r['source']] = ($bySource[$r['source']] ?? 0) + 1;
    out(sprintf('   #%-4d %-28s %-16s signed up %s  paid %s  (%s)',
        $r['id'], mb_substr($r['full_name'] ?? '', 0, 28), $r['description'], $r['signed_up'], $r['paid_at'], $r['source']));
}
foreach ($bySource as $src => $n) out("   from $src: $n");

if ($apply && $rows) {
    $pdo->exec("UPDATE invoices i SET i.paid_at = $backfillExpr, i.updated_at = i.updated_at
                 WHERE i.status = 'paid' AND i.paid_at IS NULL");
    out('   -> filled.');
}

// ------------------------------------------------------------ 3. investments
$invType = columnExists($pdo, 'investments', 'created_at');
out();
out("3. investments.created_at is " . strtoupper((string) $invType));
if (strtolower((string) $invType) === 'datetime') {
    $prev = $pdo->query("SELECT id, created_at AS stored_mst,
            CONVERT_TZ(created_at, '-07:00', '+05:30') AS ist FROM investments ORDER BY id")->fetchAll();
    foreach ($prev as $p) out("   #{$p['id']}  stored {$p['stored_mst']} (MST)  ->  {$p['ist']} IST");
    if ($apply) {
        // Interpret the stored wall-clock values as MST while converting.
        $pdo->exec("SET time_zone = '-07:00'");
        $pdo->exec("ALTER TABLE investments MODIFY created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
        $pdo->exec("SET time_zone = '+05:30'");
        out('   -> converted to TIMESTAMP.');
    }
} else {
    out('   already converted.');
}

// ---------------------------------------------------------------- 4. config
$has = $pdo->query("SELECT config_value FROM system_config WHERE config_key = 'maturity_months'")->fetchColumn();
out();
out('4. maturity_months: ' . ($has !== false ? "already set ($has)" : 'will be set to 100'));
if ($apply && $has === false) {
    $pdo->prepare("INSERT INTO system_config (config_key, config_value, description) VALUES ('maturity_months', '100', 'Months after payment when the registration/subscription fee is credited again as Aalaya Points')")->execute();
}

out();
out($apply ? 'Done.' : 'Preview finished. Nothing was changed.');
