<?php
/**
 * Payments Tracker API (admin only).
 *
 *   GET ?action=list                 every payment with its age and maturity
 *   GET ?action=user&user_id=ID      one user: profile, payments, history, ledger
 *   GET ?action=csv                  the list as a CSV download
 *
 * Registration / subscription fees mature after `maturity_months` (100) and
 * are then credited again as Aalaya Points (see includes/payments.php).
 * Investments are listed for their age only; they never mature.
 */
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../../includes/payments.php';
require_once '../../includes/user_serials.php';

$action = $_GET['action'] ?? 'list';

if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = getDB();

if (!paymentTrackingReady($pdo)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Payment tracking is not set up yet. Run migrate_payment_tracking.php?run=1 once.']);
    exit;
}

// Credit anything that has matured since the last visit before reporting.
try {
    creditMaturedPayments($pdo);
} catch (Throwable $e) {
    error_log('Maturity run failed: ' . $e->getMessage());
}

$months = getMaturityMonths($pdo);
$fees = AALAYA_FEE_DESCRIPTIONS;
$feeIn = implode(',', array_fill(0, count($fees), '?'));

/** Every payment as one row. Fees first, then investments. */
function fetchPayments($pdo, $months, $fees, $feeIn, $userId = null)
{
    $userFilterFee = $userId ? ' AND i.user_id = ?' : '';
    $userFilterInv = $userId ? ' AND v.user_id = ?' : '';

    $sql = "
        SELECT 'fee' AS kind, i.id AS ref_id, i.user_id, sn.serial_no, u.full_name, u.phone, u.referral_code,
               i.description AS type, i.amount, i.payment_method AS method,
               COALESCE(NULLIF(i.manual_utr_id, ''), i.payment_id) AS reference,
               u.created_at AS signed_up_at, i.created_at AS raised_at, i.paid_at,
               TIMESTAMPDIFF(MONTH, i.paid_at, NOW()) AS months_old,
               DATE_ADD(i.paid_at, INTERVAL $months MONTH) AS matures_on,
               i.maturity_credited_at, i.maturity_bonus_points,
               (SELECT a.admin_user FROM invoice_audit_log a
                 WHERE a.invoice_id = i.id AND a.new_status = 'paid'
                 ORDER BY a.id DESC LIMIT 1) AS approved_by,
               (SELECT COUNT(*) FROM invoice_audit_log a
                 WHERE a.invoice_id = i.id AND a.action = 'rejected') AS rejections,
               u.is_deleted
          FROM invoices i
          JOIN users u ON u.id = i.user_id " . userSerialJoin() . "
         WHERE i.status = 'paid' AND i.paid_at IS NOT NULL
           AND i.description IN ($feeIn) $userFilterFee
        UNION ALL
        SELECT 'investment', v.id, v.user_id, sn.serial_no, u.full_name, u.phone, u.referral_code,
               'Investment', v.amount, 'admin', NULL,
               u.created_at, v.created_at, v.created_at,
               TIMESTAMPDIFF(MONTH, v.created_at, NOW()), NULL,
               NULL, NULL,
               (SELECT full_name FROM admin_users WHERE id = v.admin_id),
               0, u.is_deleted
          FROM investments v
          JOIN users u ON u.id = v.user_id " . userSerialJoin() . "
         WHERE v.amount > 0
           AND NOT EXISTS (SELECT 1 FROM investments rv
                            WHERE rv.user_id = v.user_id AND rv.amount < 0 AND rv.points_earned = -v.id)
           $userFilterInv
         ORDER BY paid_at DESC";

    $params = $fees;
    if ($userId) {
        $params[] = $userId;
        $params[] = $userId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['amount'] = (float) $r['amount'];
        $r['months_old'] = max(0, (int) $r['months_old']);
        $r['rejections'] = (int) $r['rejections'];
        if ($r['kind'] === 'fee') {
            $r['months_left'] = max(0, $months - $r['months_old']);
            $r['progress'] = round(min(1, $r['months_old'] / $months) * 100, 1);
            if (!empty($r['maturity_credited_at'])) {
                $r['maturity_status'] = 'Credited';
            } elseif ($r['months_old'] >= $months) {
                $r['maturity_status'] = 'Matured';
            } else {
                $r['maturity_status'] = 'Running';
            }
            $r['value_at_maturity'] = $r['amount'] * 2;
        } else {
            $r['months_left'] = null;
            $r['progress'] = null;
            $r['maturity_status'] = 'Not applicable';
            $r['value_at_maturity'] = null;
        }
    }
    return $rows;
}

function summarise($rows, $months)
{
    $s = [
        'payments' => count($rows), 'total_amount' => 0, 'fees' => 0, 'fee_amount' => 0,
        'investments' => 0, 'investment_amount' => 0, 'running' => 0, 'matured' => 0,
        'credited' => 0, 'bonus_credited_points' => 0, 'maturing_12m' => 0, 'maturity_months' => $months,
    ];
    foreach ($rows as $r) {
        $s['total_amount'] += $r['amount'];
        if ($r['kind'] === 'fee') {
            $s['fees']++;
            $s['fee_amount'] += $r['amount'];
            if ($r['maturity_status'] === 'Running') $s['running']++;
            if ($r['maturity_status'] === 'Matured') $s['matured']++;
            if ($r['maturity_status'] === 'Credited') {
                $s['credited']++;
                $s['bonus_credited_points'] += (float) $r['maturity_bonus_points'];
            }
            if ($r['maturity_status'] === 'Running' && $r['months_left'] <= 12) $s['maturing_12m']++;
        } else {
            $s['investments']++;
            $s['investment_amount'] += $r['amount'];
        }
    }
    return $s;
}

try {
    if ($action === 'list') {
        $rows = fetchPayments($pdo, $months, $fees, $feeIn);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'data' => $rows, 'summary' => summarise($rows, $months)]);

    } elseif ($action === 'csv') {
        $rows = fetchPayments($pdo, $months, $fees, $feeIn);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="aalaya-payments-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 names correctly
        fputcsv($out, ['User No.', 'User ID', 'Name', 'Phone', 'Referral code', 'Type', 'Amount', 'Method', 'Reference',
            'Signed up', 'Paid (join date)', 'Months old', 'Months left', 'Matures on', 'Status',
            'Value at maturity', 'Bonus credited on', 'Approved by', 'Rejections']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['serial_no'], $r['user_id'], $r['full_name'], $r['phone'], $r['referral_code'], $r['type'],
                $r['amount'], $r['method'], $r['reference'], $r['signed_up_at'], $r['paid_at'],
                $r['months_old'], $r['months_left'], $r['matures_on'], $r['maturity_status'],
                $r['value_at_maturity'], $r['maturity_credited_at'], $r['approved_by'], $r['rejections']]);
        }
        fclose($out);

    } elseif ($action === 'user') {
        $userId = (int) ($_GET['user_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT u.id, sn.serial_no, u.full_name, u.phone, u.email, u.referral_code, u.created_at AS signed_up_at,
                    u.total_points, u.total_shares, u.total_investment_amount, u.is_banned, u.is_deleted,
                    r.full_name AS referred_by_name, r.referral_code AS referred_by_code,
                    (SELECT MIN(i.paid_at) FROM invoices i
                      WHERE i.user_id = u.id AND i.status = 'paid' AND i.description IN ($feeIn)) AS joined_at
               FROM users u LEFT JOIN users r ON r.id = u.referred_by " . userSerialJoin() . "
              WHERE u.id = ?"
        );
        $stmt->execute(array_merge($fees, [$userId]));
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit;
        }

        $payments = fetchPayments($pdo, $months, $fees, $feeIn, $userId);

        // Every invoice the user ever had, including unpaid / rejected ones.
        $inv = $pdo->prepare(
            "SELECT id, description, amount, status, payment_method, payment_id, manual_utr_id,
                    admin_comment, created_at, paid_at
               FROM invoices WHERE user_id = ? ORDER BY id DESC"
        );
        $inv->execute([$userId]);

        $hist = $pdo->prepare(
            "SELECT invoice_id, admin_user, action, old_status, new_status, reason, payment_method,
                    manual_utr_id, amount, created_at
               FROM invoice_audit_log WHERE user_id = ? ORDER BY created_at DESC, id DESC"
        );
        $hist->execute([$userId]);

        $ledger = $pdo->prepare(
            "SELECT r.transaction_type, r.level, r.points_earned, r.created_at, f.full_name AS from_user
               FROM referral_transactions r LEFT JOIN users f ON f.id = r.referred_user_id
              WHERE r.user_id = ? ORDER BY r.created_at DESC, r.id DESC"
        );
        $ledger->execute([$userId]);
        $ledgerRows = $ledger->fetchAll(PDO::FETCH_ASSOC);
        $ledgerSum = 0;
        foreach ($ledgerRows as $l) $ledgerSum += (float) $l['points_earned'];

        header('Content-Type: application/json');
        echo json_encode([
            'success'  => true,
            'user'     => $user,
            'payments' => $payments,
            'summary'  => summarise($payments, $months),
            'invoices' => $inv->fetchAll(PDO::FETCH_ASSOC),
            'history'  => $hist->fetchAll(PDO::FETCH_ASSOC),
            'ledger'   => $ledgerRows,
            'ledger_total'   => round($ledgerSum, 2),
            'ledger_matches' => abs($ledgerSum - (float) $user['total_points']) < 0.01,
        ]);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
    }
} catch (Throwable $e) {
    error_log('payment_tracker: ' . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Could not load payments.']);
}
