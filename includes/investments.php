<?php
/**
 * Investment changes: one path for adding, editing and reversing, so the
 * member's total, their shares and the referral commissions always move
 * together. Call everything here inside an open transaction.
 */
require_once __DIR__ . '/rewards.php';
require_once __DIR__ . '/payments.php';

/**
 * Takes back the shares a drop in the combined total no longer supports.
 * Only the shares this drop accounts for are removed; shares a member kept
 * through an earlier point withdrawal are left alone.
 *
 * @return int Shares removed (>= 0).
 */
function releaseShares($pdo, $userId, float $combinedBefore, float $combinedAfter, string $reason): int
{
    $threshold = getRewardConfig($pdo, 'share_threshold', 111111);
    if ($threshold <= 0) {
        return 0;
    }
    $stmt = $pdo->prepare("SELECT total_shares FROM users WHERE id = ? FOR UPDATE");
    $stmt->execute([$userId]);
    $held = (int) $stmt->fetchColumn();

    $drop = (int) floor(round($combinedBefore, 2) / $threshold) - (int) floor(round($combinedAfter, 2) / $threshold);
    $remove = max(0, min($held, $drop));
    if ($remove === 0) {
        return 0;
    }

    $pdo->prepare("UPDATE users SET total_shares = total_shares - ? WHERE id = ?")->execute([$remove, $userId]);
    $pdo->prepare("INSERT INTO share_transactions (user_id, shares_added, reason) VALUES (?, ?, ?)")
        ->execute([$userId, -$remove, mb_substr($reason, 0, 255)]);
    return $remove;
}

/** Pays the flat commissions for newly earned shares to levels 1 and 2. */
function payShareCommissions($pdo, $investorId, int $shares, string $label): void
{
    $childId = $investorId;
    foreach ([1 => ['referral_level1_commission_flat', 2000], 2 => ['referral_level2_commission_flat', 1000]] as $level => [$key, $default]) {
        $stmt = $pdo->prepare("SELECT referred_by FROM users WHERE id = ?");
        $stmt->execute([$childId]);
        $referrerId = $stmt->fetchColumn();
        if (!$referrerId) {
            return;
        }
        $rate = getRewardConfig($pdo, $key, $default);
        $points = $shares * $rate;
        if ($points > 0) {
            $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?")->execute([$points, $referrerId]);
            // percentage is DECIMAL(5,2) and cannot hold the flat rate; 999.99 is what it has always stored.
            $pdo->prepare(
                "INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type)
                 VALUES (?, ?, ?, ?, ?, 'share_commission')"
            )->execute([$referrerId, $investorId, $level, $points, min($rate, 999.99)]);
            recalcShares($pdo, $referrerId, "Points credited (share_commission_l$level, $label)");
        }
        $childId = $referrerId;
    }
}

/**
 * Takes back commissions for removed shares, from whoever actually received
 * them (the referrer may have been changed since), and never more than they
 * still hold from this investor.
 */
function reverseShareCommissions($pdo, $investorId, int $shares, string $label): void
{
    foreach ([1 => ['referral_level1_commission_flat', 2000], 2 => ['referral_level2_commission_flat', 1000]] as $level => [$key, $default]) {
        $remaining = $shares * getRewardConfig($pdo, $key, $default);
        $stmt = $pdo->prepare(
            "SELECT user_id, SUM(points_earned) AS net
               FROM referral_transactions
              WHERE referred_user_id = ? AND level = ?
                AND transaction_type IN ('share_commission', 'share_commission_reversal')
              GROUP BY user_id HAVING net > 0 ORDER BY MAX(id) DESC"
        );
        $stmt->execute([$investorId, $level]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($remaining <= 0) {
                break;
            }
            $before = userCombinedTotal($pdo, $row['user_id']);
            $taken = deductPoints($pdo, $row['user_id'], min($remaining, (float) $row['net']), 'share_commission_reversal', $investorId, $level);
            $remaining -= $taken;
            releaseShares($pdo, $row['user_id'], $before, $before - $taken, "L$level commission reversed ($label)");
        }
    }
}

function userCombinedTotal($pdo, $userId): float
{
    $stmt = $pdo->prepare("SELECT total_points + total_investment_amount FROM users WHERE id = ? FOR UPDATE");
    $stmt->execute([$userId]);
    return (float) $stmt->fetchColumn();
}

/**
 * Moves a member's invested total by $delta (negative to reduce) and settles
 * shares and referral commissions.
 *
 * @return int Signed change in the member's shares.
 */
function applyInvestmentDelta($pdo, $userId, float $delta, string $label): int
{
    $delta = round($delta, 2);
    if ($delta == 0.0) {
        return 0;
    }
    $before = userCombinedTotal($pdo, $userId); // also locks the member's row

    $stmt = $pdo->prepare(
        "UPDATE users SET total_investment_amount = total_investment_amount + ?
          WHERE id = ? AND total_investment_amount + ? >= 0"
    );
    $stmt->execute([$delta, $userId, $delta]);
    if ($stmt->rowCount() !== 1) {
        throw new Exception("This would make the member's invested total negative. Nothing was changed.");
    }

    if ($delta > 0) {
        $gained = recalcShares($pdo, $userId, $label);
        if ($gained > 0) {
            payShareCommissions($pdo, $userId, $gained, $label);
        }
        return $gained;
    }

    $lost = releaseShares($pdo, $userId, $before, $before + $delta, $label);
    if ($lost > 0) {
        reverseShareCommissions($pdo, $userId, $lost, $label);
    }
    return -$lost;
}

function logInvestmentChange($pdo, $investmentId, $userId, string $action, $oldAmount, $newAmount, int $shareChange, string $changes, string $reason, $adminId): void
{
    $pdo->prepare(
        "INSERT INTO investment_history
            (investment_id, user_id, action, old_amount, new_amount, share_change, changes, reason, admin_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    )->execute([$investmentId, $userId, $action, $oldAmount, $newAmount, $shareChange, $changes, mb_substr($reason, 0, 255), $adminId]);
}
