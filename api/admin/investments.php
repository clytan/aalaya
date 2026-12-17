<?php
// Prevent spurious output
ob_start();

// Catch Fatal Errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE)) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Fatal Error: ' . $error['message']]);
        exit;
    }
});

ini_set('display_errors', 0);
header('Content-Type: application/json');
session_start();

require_once '../../includes/db.php';
require_once '../../includes/rewards.php';

// Authentication Check
if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// Helper: Get system config value
function getConfig($pdo, $key, $default = 0) {
    $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = ?");
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return $val !== false ? floatval($val) : $default;
}

// Helper: Credit Aalaya Points, then re-derive shares from the combined total.
// Points are cumulative and are NEVER deducted when shares are allocated.
function processRewardsForUser($pdo, $userId, $points, $shareThreshold, $reason = 'reward') {
    $stmt = $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?");
    $stmt->execute([$points, $userId]);

    return recalcShares($pdo, $userId, "Points credited ($reason)");
}

try {
    if ($method === 'GET') {
        // List Investments
        $sql = "SELECT i.*, u.full_name, u.phone, 
                (SELECT full_name FROM admin_users WHERE id = i.admin_id) as admin_name
                FROM investments i 
                JOIN users u ON i.user_id = u.id 
                ORDER BY i.created_at DESC";
        $stmt = $pdo->query($sql);
        $investments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        ob_clean();
        echo json_encode(['success' => true, 'data' => $investments]);

    } elseif ($method === 'POST' && ($_POST['action'] ?? '') !== 'reverse') {
        // Add Investment
        if (empty($_POST['user_id']) || empty($_POST['amount'])) {
            throw new Exception('User and Amount are required.');
        }

        $user_id = $_POST['user_id'];
        $amount = floatval($_POST['amount']);
        $admin_id = $_SESSION['admin_id'] ?? 1;

        // Fetch Config Values
        $level1CommissionFlat = getConfig($pdo, 'referral_level1_commission_flat', 2000); // Flat points for L1 on share earned
        $level2CommissionFlat = getConfig($pdo, 'referral_level2_commission_flat', 1000); // Flat points for L2 on share earned
        $shareThreshold = getConfig($pdo, 'share_threshold', 200000);

        $pdo->beginTransaction();

        // 1. Insert Investment Record
        $stmt = $pdo->prepare("INSERT INTO investments (user_id, amount, points_earned, admin_id) VALUES (?, ?, 0, ?)");
        $stmt->execute([$user_id, $amount, $admin_id]);
        $investment_id = $pdo->lastInsertId();

        // 2. Add to the cumulative investment total, then re-derive shares from
        //    the COMBINED total (points + investment). The investment amount is
        //    never deducted when shares are allocated.
        $pdo->prepare("UPDATE users SET total_investment_amount = total_investment_amount + ? WHERE id = ?")
            ->execute([$amount, $user_id]);

        $sharesEarnedByInvestor = recalcShares(
            $pdo,
            $user_id,
            'Investment of ₹' . number_format($amount, 2)
        );

        // 3. If investor earned investment shares, distribute flat point commissions to referrers
        if ($sharesEarnedByInvestor > 0) {
            $rewards = [];
            
            // Get Level 1 Referrer (direct referrer of investor)
            $stmtL1 = $pdo->prepare("SELECT referred_by FROM users WHERE id = ?");
            $stmtL1->execute([$user_id]);
            $level1_id = $stmtL1->fetchColumn();
            
            if ($level1_id) {
                // Award Level 1 flat points for EACH share earned
                $points1 = $sharesEarnedByInvestor * $level1CommissionFlat;
                
                if ($points1 > 0) {
                    $sharesEarned = processRewardsForUser($pdo, $level1_id, $points1, $shareThreshold, 'share_commission_l1');
                    
                    // Log transaction
                    $stmtLog = $pdo->prepare("INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type) VALUES (?, ?, 1, ?, ?, 'share_commission')");
                    $stmtLog->execute([$level1_id, $user_id, $points1, $level1CommissionFlat]); // percentage field stores the flat amount here
                    
                    $rewards['level1'] = ['user_id' => $level1_id, 'points' => $points1, 'shares_earned' => $sharesEarned];
                }
                
                // Get Level 2 Referrer (referrer of the referrer)
                $stmtL2 = $pdo->prepare("SELECT referred_by FROM users WHERE id = ?");
                $stmtL2->execute([$level1_id]);
                $level2_id = $stmtL2->fetchColumn();
                
                if ($level2_id) {
                    // Award Level 2 flat points for EACH share earned
                    $points2 = $sharesEarnedByInvestor * $level2CommissionFlat;
                    
                    if ($points2 > 0) {
                        $sharesEarned2 = processRewardsForUser($pdo, $level2_id, $points2, $shareThreshold, 'share_commission_l2');
                        
                        // Log transaction
                        $stmtLog2 = $pdo->prepare("INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type) VALUES (?, ?, 2, ?, ?, 'share_commission')");
                        $stmtLog2->execute([$level2_id, $user_id, $points2, $level2CommissionFlat]); // percentage field stores the flat amount here
                        
                        $rewards['level2'] = ['user_id' => $level2_id, 'points' => $points2, 'shares_earned' => $sharesEarned2];
                    }
                }
            }
        } else {
            $rewards = [];
        }

        $pdo->commit();

        ob_clean();
        echo json_encode([
            'success' => true, 
            'message' => 'Investment added. Points converted to shares if threshold reached.',
            'investor_shares' => $sharesEarnedByInvestor,
            'rewards' => $rewards
        ]);
    } elseif ($method === 'DELETE' || ($method === 'POST' && ($_POST['action'] ?? '') === 'reverse')) {
        // ---- Reverse an investment entered in error ----------------------
        // Recorded as a NEGATIVE investments row rather than deleting the
        // original, so both the mistake and its correction keep their dates.
        parse_str(file_get_contents('php://input'), $del);
        $investment_id = intval($_POST['investment_id'] ?? $del['investment_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? $del['reason'] ?? '');

        if (!$investment_id) {
            throw new Exception('Investment ID is required.');
        }
        if ($reason === '') {
            throw new Exception('A reason is required to reverse an investment.');
        }

        $level1CommissionFlat = getConfig($pdo, 'referral_level1_commission_flat', 2000);
        $level2CommissionFlat = getConfig($pdo, 'referral_level2_commission_flat', 1000);

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM investments WHERE id = ?");
        $stmt->execute([$investment_id]);
        $orig = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$orig) {
            throw new Exception("Investment #$investment_id not found.");
        }
        if (floatval($orig['amount']) <= 0) {
            throw new Exception("Investment #$investment_id is already a reversal entry.");
        }

        // Guard against reversing the same entry twice.
        $already = $pdo->prepare("SELECT COUNT(*) FROM investments WHERE user_id = ? AND amount = ? AND points_earned = ?");
        $already->execute([$orig['user_id'], -floatval($orig['amount']), -$investment_id]);
        if ($already->fetchColumn() > 0) {
            throw new Exception("Investment #$investment_id has already been reversed.");
        }

        $user_id = $orig['user_id'];
        $amount  = floatval($orig['amount']);
        $admin_id = $_SESSION['admin_id'] ?? 1;

        // 1. Reversing entry. points_earned holds -original_id as the back-link.
        $pdo->prepare("INSERT INTO investments (user_id, amount, points_earned, admin_id) VALUES (?, ?, ?, ?)")
            ->execute([$user_id, -$amount, -$investment_id, $admin_id]);

        // 2. Roll the cumulative total back.
        $pdo->prepare("UPDATE users SET total_investment_amount = GREATEST(total_investment_amount - ?, 0) WHERE id = ?")
            ->execute([$amount, $user_id]);

        // 3. Correction-mode recalc — these shares were never legitimately
        //    earned, so this may reduce the holding.
        $investorShareDelta = recalcSharesExact(
            $pdo,
            $user_id,
            'Reversal of investment #' . $investment_id . ' (' . $reason . ')'
        );

        // 4. Claw back the referral commissions paid on the removed shares.
        //    Commissions were granted as sharesEarned x flat rate, so reversing
        //    the same number of shares reverses the same number of payments.
        $reversedRewards = [];
        $sharesRemoved = $investorShareDelta < 0 ? abs($investorShareDelta) : 0;

        if ($sharesRemoved > 0) {
            $stmtL1 = $pdo->prepare("SELECT referred_by FROM users WHERE id = ?");
            $stmtL1->execute([$user_id]);
            $level1_id = $stmtL1->fetchColumn();

            if ($level1_id) {
                $points1 = $sharesRemoved * $level1CommissionFlat;
                if ($points1 > 0) {
                    $pdo->prepare("UPDATE users SET total_points = GREATEST(total_points - ?, 0) WHERE id = ?")
                        ->execute([$points1, $level1_id]);
                    $pdo->prepare("INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type) VALUES (?, ?, 1, ?, ?, 'share_commission_reversal')")
                        ->execute([$level1_id, $user_id, -$points1, $level1CommissionFlat]);
                    $d1 = recalcSharesExact($pdo, $level1_id, 'L1 commission reversed (investment #' . $investment_id . ')');
                    $reversedRewards['level1'] = ['user_id' => $level1_id, 'points' => -$points1, 'share_delta' => $d1];
                }

                $stmtL2 = $pdo->prepare("SELECT referred_by FROM users WHERE id = ?");
                $stmtL2->execute([$level1_id]);
                $level2_id = $stmtL2->fetchColumn();

                if ($level2_id) {
                    $points2 = $sharesRemoved * $level2CommissionFlat;
                    if ($points2 > 0) {
                        $pdo->prepare("UPDATE users SET total_points = GREATEST(total_points - ?, 0) WHERE id = ?")
                            ->execute([$points2, $level2_id]);
                        $pdo->prepare("INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type) VALUES (?, ?, 2, ?, ?, 'share_commission_reversal')")
                            ->execute([$level2_id, $user_id, -$points2, $level2CommissionFlat]);
                        $d2 = recalcSharesExact($pdo, $level2_id, 'L2 commission reversed (investment #' . $investment_id . ')');
                        $reversedRewards['level2'] = ['user_id' => $level2_id, 'points' => -$points2, 'share_delta' => $d2];
                    }
                }
            }
        }

        $pdo->commit();

        ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Investment #' . $investment_id . ' reversed (₹' . number_format($amount, 2) . ').',
            'investor_share_delta' => $investorShareDelta,
            'reversed_rewards' => $reversedRewards
        ]);
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    ob_clean();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
