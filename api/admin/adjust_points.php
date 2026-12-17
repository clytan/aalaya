<?php
header('Content-Type: application/json');
session_start();

require_once '../../includes/db.php';
require_once '../../includes/rewards.php';

// Authentication Check
if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    $user_id = $_POST['user_id'] ?? 0;
    $amount = floatval($_POST['amount'] ?? 0);
    $type = $_POST['type'] ?? 'credit'; // 'credit' or 'debit'
    $reason = $_POST['reason'] ?? 'Admin adjustment';

    if (!$user_id || $amount <= 0) {
        throw new Exception("Invalid User ID or Amount.");
    }

    if ($type === 'debit') {
        $amount = -$amount;
    }

    $pdo->beginTransaction();

    // 1. Update User Points. A debit (withdrawal) may never take the balance
    // below zero: the guard matches no row if the user has too few points.
    if ($amount < 0) {
        $stmt = $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ? AND total_points >= ?");
        $stmt->execute([$amount, $user_id, -$amount]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?");
        $stmt->execute([$amount, $user_id]);
    }
    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        $bal = $pdo->prepare("SELECT total_points FROM users WHERE id = ?");
        $bal->execute([$user_id]);
        $balance = $bal->fetchColumn();
        throw new Exception($balance === false
            ? 'User not found.'
            : 'Insufficient points. User has ' . number_format((float) $balance, 2) . ', cannot debit ' . number_format(-$amount, 2) . '.');
    }

    // 2. Log Transaction
    $stmtLog = $pdo->prepare("INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type) VALUES (?, ?, 0, ?, 100, ?)");
    $stmtLog->execute([$user_id, $user_id, $amount, "manual_$type"]);

    // Points changed — re-derive shares from the combined total.
    // Shares ratchet up only, so a debit never revokes an allocated share.
    recalcShares($pdo, $user_id, "Manual points $type");

    $pdo->commit();

    echo json_encode(['success' => true, 'message' => "Successfully " . ($type === 'credit' ? 'credited' : 'debited') . " " . abs($amount) . " points."]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
