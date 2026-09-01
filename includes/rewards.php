<?php
/**
 * Rewards — the single source of truth for share allocation.
 *
 * MODEL
 *   shares = floor( (total_points + total_investment_amount) / share_threshold )
 *
 *   - Aalaya Points and Total Investment Value are BOTH lifetime cumulative
 *     counters. Neither is ever reduced when shares are allocated.
 *   - Shares are derived from the COMBINED total of the two, not from separate
 *     per-track thresholds.
 *   - `users.total_shares` holds the whole entitlement. The legacy
 *     `users.investment_shares` column is retired (kept at 0, no longer read).
 *
 * Call recalcShares() after ANY change to total_points or
 * total_investment_amount, from every code path that touches either.
 */

if (!function_exists('getRewardConfig')) {
    /** Reads a numeric value from system_config, with a fallback. */
    function getRewardConfig($pdo, $key, $default = 0)
    {
        $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? floatval($val) : $default;
    }
}

if (!function_exists('recalcShares')) {
    /**
     * Recomputes a user's share entitlement from their combined lifetime
     * totals and grants any newly earned shares.
     *
     * Shares only ratchet UP: if a correction lowers the combined total, the
     * already-granted shares are left alone rather than revoked.
     *
     * Safe to call inside an open transaction — it opens none of its own.
     *
     * @return int Number of shares newly granted (0 if none).
     */
    function recalcShares($pdo, $userId, $reason = 'Threshold reached')
    {
        $threshold = getRewardConfig($pdo, 'share_threshold', 111111);
        if ($threshold <= 0) {
            return 0;
        }

        $stmt = $pdo->prepare(
            "SELECT total_points, total_investment_amount, total_shares
             FROM users WHERE id = ?"
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return 0;
        }

        $points   = floatval($user['total_points']);
        $invested = floatval($user['total_investment_amount']);
        $held     = (int) $user['total_shares'];

        $combined = $points + $invested;
        $entitled = (int) floor($combined / $threshold);
        $delta    = $entitled - $held;

        if ($delta <= 0) {
            return 0; // ratchet up only — never revoke
        }

        $pdo->prepare("UPDATE users SET total_shares = ? WHERE id = ?")
            ->execute([$entitled, $userId]);

        $note = sprintf(
            '%s — combined %s (points %s + investment %s)',
            $reason,
            number_format($combined, 2),
            number_format($points, 2),
            number_format($invested, 2)
        );

        $pdo->prepare(
            "INSERT INTO share_transactions (user_id, shares_added, reason)
             VALUES (?, ?, ?)"
        )->execute([$userId, $delta, $note]);

        return $delta;
    }
}

if (!function_exists('recalcSharesExact')) {
    /**
     * Correction-mode recalc: forces total_shares to the exact entitlement,
     * INCLUDING downward.
     *
     * recalcShares() deliberately ratchets up only, so a normal debit can never
     * strip a share someone legitimately earned. That guarantee must not apply
     * when an admin reverses an erroneous entry — those shares were never
     * earned in the first place. Use this ONLY from an explicit admin reversal.
     *
     * @return int Signed change in shares (negative when shares are removed).
     */
    function recalcSharesExact($pdo, $userId, $reason = 'Admin correction')
    {
        $threshold = getRewardConfig($pdo, 'share_threshold', 111111);
        if ($threshold <= 0) {
            return 0;
        }

        $stmt = $pdo->prepare(
            "SELECT total_points, total_investment_amount, total_shares
             FROM users WHERE id = ?"
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return 0;
        }

        $points   = floatval($user['total_points']);
        $invested = floatval($user['total_investment_amount']);
        $held     = (int) $user['total_shares'];

        $combined = $points + $invested;
        $entitled = (int) floor($combined / $threshold);
        $delta    = $entitled - $held;

        if ($delta === 0) {
            return 0;
        }

        $pdo->prepare("UPDATE users SET total_shares = ? WHERE id = ?")
            ->execute([$entitled, $userId]);

        $note = sprintf(
            '%s — combined %s (points %s + investment %s)',
            $reason,
            number_format($combined, 2),
            number_format($points, 2),
            number_format($invested, 2)
        );

        // Negative shares_added records a removal, keeping the dated audit trail
        // complete in both directions.
        $pdo->prepare(
            "INSERT INTO share_transactions (user_id, shares_added, reason)
             VALUES (?, ?, ?)"
        )->execute([$userId, $delta, $note]);

        return $delta;
    }
}
