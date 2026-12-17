<?php
/**
 * Payments — paid dates, payment age, and the 100-month maturity bonus.
 *
 * DATES
 *   invoices.created_at  when the invoice was raised (= the user's sign-up).
 *   invoices.paid_at     when the payment was confirmed (gateway success or
 *                        admin approval). A user's JOIN DATE is the paid_at of
 *                        their registration / subscription fee.
 *
 * MATURITY
 *   A paid registration / subscription fee matures `maturity_months` (100)
 *   after its paid_at. On maturity the fee amount is credited AGAIN as Aalaya
 *   Points (so a ₹1111 fee is worth 2222 points in total), logged in
 *   referral_transactions as 'maturity_bonus', and shares are re-derived.
 *   Investments are tracked for age only and never doubled.
 *
 *   invoices.maturity_credited_at / maturity_bonus_points record the credit.
 *   The invoice row is claimed BEFORE points move, so a bonus can never be
 *   credited twice, even if two requests race.
 *
 * LEDGER SIGN CONVENTION
 *   referral_transactions.points_earned is SIGNED: credits positive, debits
 *   and reversals negative. SUM(points_earned) per user == users.total_points.
 */

require_once __DIR__ . '/rewards.php';

if (!defined('AALAYA_FEE_DESCRIPTIONS')) {
    define('AALAYA_FEE_DESCRIPTIONS', ['Registration Fee', 'Subscription Fee']);
}

if (!function_exists('getMaturityMonths')) {
    function getMaturityMonths($pdo)
    {
        $months = (int) getRewardConfig($pdo, 'maturity_months', 100);
        return $months > 0 ? $months : 100;
    }
}

if (!function_exists('paymentTrackingReady')) {
    /** True once migrate_payment_tracking.php has added the new columns. */
    function paymentTrackingReady($pdo)
    {
        static $ready = null;
        if ($ready === null) {
            $stmt = $pdo->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices'
                    AND COLUMN_NAME IN ('paid_at', 'maturity_credited_at', 'maturity_bonus_points')"
            );
            $ready = ((int) $stmt->fetchColumn()) === 3;
        }
        return $ready;
    }
}

if (!function_exists('paidAtSql')) {
    /**
     * SQL fragment that stamps the paid date when an invoice is marked paid.
     * Empty until the migration has added the column, so code deployed ahead
     * of the migration keeps working.
     */
    function paidAtSql($pdo)
    {
        return paymentTrackingReady($pdo) ? ', paid_at = NOW()' : '';
    }
}

if (!function_exists('deductPoints')) {
    /**
     * Deducts up to $amount points from a user, never below zero, and logs the
     * amount ACTUALLY deducted as a negative ledger row.
     *
     * Must be called inside an open transaction.
     *
     * @return float Points actually deducted (0 if the balance was already 0).
     */
    function deductPoints($pdo, $userId, $amount, $transactionType, $referredUserId = null, $level = 0)
    {
        $amount = round((float) $amount, 2);
        if ($amount <= 0) {
            return 0.0;
        }

        $stmt = $pdo->prepare("SELECT total_points FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $balance = $stmt->fetchColumn();
        if ($balance === false) {
            return 0.0;
        }

        $take = round(min((float) $balance, $amount), 2);
        if ($take <= 0) {
            return 0.0;
        }

        $pdo->prepare("UPDATE users SET total_points = total_points - ? WHERE id = ?")
            ->execute([$take, $userId]);

        $pdo->prepare(
            "INSERT INTO referral_transactions
                (user_id, referred_user_id, level, points_earned, percentage, transaction_type)
             VALUES (?, ?, ?, ?, 100, ?)"
        )->execute([$userId, $referredUserId ?? $userId, $level, -$take, $transactionType]);

        return $take;
    }
}

if (!function_exists('creditMaturedPayments')) {
    /**
     * Credits the maturity bonus for every fee that has reached maturity and
     * has not been credited yet. Pass $userId to limit it to one user.
     *
     * Opens its own transaction per invoice, so it must NOT be called while a
     * transaction is already open (it returns 0 in that case).
     *
     * @return int Number of bonuses credited.
     */
    function creditMaturedPayments($pdo, $userId = null)
    {
        if ($pdo->inTransaction() || !paymentTrackingReady($pdo)) {
            return 0;
        }

        $months = getMaturityMonths($pdo);
        $placeholders = implode(',', array_fill(0, count(AALAYA_FEE_DESCRIPTIONS), '?'));

        $sql = "SELECT id FROM invoices
                 WHERE status = 'paid'
                   AND paid_at IS NOT NULL
                   AND maturity_credited_at IS NULL
                   AND description IN ($placeholders)
                   AND paid_at <= DATE_SUB(NOW(), INTERVAL $months MONTH)";
        $params = AALAYA_FEE_DESCRIPTIONS;
        if ($userId !== null) {
            $sql .= " AND user_id = ?";
            $params[] = (int) $userId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $credited = 0;
        foreach ($ids as $invoiceId) {
            try {
                $pdo->beginTransaction();

                $inv = $pdo->prepare(
                    "SELECT id, user_id, amount FROM invoices
                      WHERE id = ? AND status = 'paid' AND maturity_credited_at IS NULL
                      FOR UPDATE"
                );
                $inv->execute([$invoiceId]);
                $invoice = $inv->fetch(PDO::FETCH_ASSOC);
                if (!$invoice) {
                    $pdo->rollBack();
                    continue;
                }

                $bonus = round((float) $invoice['amount'], 2);

                // Claim the invoice first; the guard makes a second claim a no-op.
                $claim = $pdo->prepare(
                    "UPDATE invoices
                        SET maturity_credited_at = NOW(), maturity_bonus_points = ?
                      WHERE id = ? AND maturity_credited_at IS NULL"
                );
                $claim->execute([$bonus, $invoiceId]);
                if ($claim->rowCount() !== 1) {
                    $pdo->rollBack();
                    continue;
                }

                $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?")
                    ->execute([$bonus, $invoice['user_id']]);

                $pdo->prepare(
                    "INSERT INTO referral_transactions
                        (user_id, referred_user_id, level, points_earned, percentage, transaction_type)
                     VALUES (?, ?, 0, ?, 100, 'maturity_bonus')"
                )->execute([$invoice['user_id'], $invoice['user_id'], $bonus]);

                recalcShares($pdo, $invoice['user_id'], "Maturity bonus ({$months} months) for invoice #{$invoiceId}");

                $pdo->commit();
                $credited++;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Maturity bonus failed for invoice #$invoiceId: " . $e->getMessage());
            }
        }

        return $credited;
    }
}
