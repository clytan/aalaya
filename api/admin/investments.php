<?php
/**
 * Investments API (admin only).
 *
 *   GET                          list + stats
 *   GET  ?action=history&id=ID   every change made to one investment
 *   GET  ?action=csv             the list as a CSV download
 *   POST action=add              user_id, amount, invested_on, payment_mode, reference_no, note
 *   POST action=edit             investment_id, amount, invested_on, payment_mode, reference_no, note, reason
 *   POST action=reverse          investment_id, reason
 *
 * A reversal is a second, NEGATIVE row whose points_earned holds
 * -(original id); nothing is ever deleted.
 */
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../../includes/investments.php';
require_once '../../includes/user_serials.php';

header('Content-Type: application/json');

if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

const PAYMENT_MODES = ['Cash', 'Bank Transfer', 'UPI', 'Cheque', 'Other'];

$pdo = getDB();
$adminId = $_SESSION['admin_id'];
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? 'add') : ($_GET['action'] ?? 'list');

function fetchInvestments($pdo): array
{
    return $pdo->query(
        "SELECT i.*, u.full_name, u.phone, u.total_shares, u.is_deleted, sn.serial_no AS user_serial,
                (SELECT full_name FROM admin_users WHERE id = i.admin_id) AS admin_name,
                (SELECT rv.id FROM investments rv
                  WHERE rv.user_id = i.user_id AND rv.amount < 0 AND rv.points_earned = -i.id LIMIT 1) AS reversed_by
           FROM investments i
           JOIN users u ON i.user_id = u.id" . userSerialJoin('u.id') . "
          ORDER BY i.created_at DESC, i.id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

function investmentStatus(array $row): string
{
    if ((float) $row['amount'] < 0) return 'Reversal';
    return $row['reversed_by'] ? 'Reversed' : 'Active';
}

/** Amount, date and details shared by add and edit. */
function readInvestmentInput(): array
{
    $amount = $_POST['amount'] ?? '';
    if (!is_numeric($amount) || round((float) $amount, 2) <= 0) {
        throw new Exception('Enter an amount greater than zero.');
    }
    if ((float) $amount > 9999999999) {
        throw new Exception('That amount is too large.');
    }

    $day = trim($_POST['invested_on'] ?? '') ?: date('Y-m-d');
    $parsed = DateTime::createFromFormat('!Y-m-d', $day);
    if (!$parsed || $parsed->format('Y-m-d') !== $day || $day < '2000-01-01') {
        throw new Exception('Enter a valid investment date.');
    }
    if ($day > date('Y-m-d')) {
        throw new Exception('The investment date cannot be in the future.');
    }

    $mode = trim($_POST['payment_mode'] ?? '');
    if ($mode !== '' && !in_array($mode, PAYMENT_MODES, true)) {
        throw new Exception('Unknown payment mode.');
    }

    return [
        'amount'       => round((float) $amount, 2),
        'day'          => $day,
        'payment_mode' => $mode !== '' ? $mode : null,
        'reference_no' => mb_substr(trim($_POST['reference_no'] ?? ''), 0, 100) ?: null,
        'note'         => mb_substr(trim($_POST['note'] ?? ''), 0, 255) ?: null,
    ];
}

/** Locks an investment that may still be changed. */
function lockOpenInvestment($pdo, int $id): array
{
    $stmt = $pdo->prepare("SELECT * FROM investments WHERE id = ? FOR UPDATE");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new Exception("Investment #$id not found.");
    }
    if ((float) $row['amount'] <= 0) {
        throw new Exception("Investment #$id is a reversal entry and cannot be changed.");
    }
    $done = $pdo->prepare("SELECT id FROM investments WHERE user_id = ? AND amount < 0 AND points_earned = ? LIMIT 1");
    $done->execute([$row['user_id'], -$id]);
    if ($done->fetch()) {
        throw new Exception("Investment #$id has already been reversed.");
    }
    return $row;
}

function describeShares(int $change): string
{
    if ($change === 0) return 'Shares unchanged.';
    return ($change > 0 ? "$change share(s) added." : abs($change) . ' share(s) removed.');
}

try {
    if ($action === 'list') {
        $rows = fetchInvestments($pdo);
        $total = 0; $count = 0; $month = 0; $investors = [];
        foreach ($rows as &$r) {
            $r['status'] = investmentStatus($r);
            $total += (float) $r['amount'];
            if ($r['status'] === 'Active') {
                $count++;
                $investors[$r['user_id']] = true;
                if (substr($r['created_at'], 0, 7) === date('Y-m')) $month += (float) $r['amount'];
            }
        }
        unset($r);
        echo json_encode([
            'success' => true,
            'data'    => $rows,
            'stats'   => [
                'total_amount'        => $total,
                'total_count'         => $count,
                'month_amount'        => $month,
                'total_investors'     => count($investors),
                'total_points_earned' => 0,
            ],
            'share_threshold' => getRewardConfig($pdo, 'share_threshold', 111111),
        ]);

    } elseif ($action === 'history') {
        $stmt = $pdo->prepare(
            "SELECT h.*, (SELECT full_name FROM admin_users WHERE id = h.admin_id) AS admin_name
               FROM investment_history h WHERE h.investment_id = ? ORDER BY h.id DESC"
        );
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

    } elseif ($action === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="aalaya-investments-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 names correctly
        fputcsv($out, ['Investment ID', 'User No.', 'User ID', 'Name', 'Phone', 'Amount', 'Date', 'Payment mode', 'Reference', 'Note', 'Status', 'Added by']);
        foreach (fetchInvestments($pdo) as $r) {
            $cells = [$r['id'], $r['user_serial'], $r['user_id'], $r['full_name'], $r['phone'], $r['amount'], $r['created_at'],
                $r['payment_mode'] ?? '', $r['reference_no'] ?? '', $r['note'] ?? '', investmentStatus($r), $r['admin_name']];
            // Text starting with = + - @ would run as a formula in Excel.
            fputcsv($out, array_map(fn($c) => is_string($c) && !is_numeric($c) && preg_match('/^[=+\-@]/', $c) ? "'" . $c : $c, $cells));
        }
        fclose($out);

    } elseif ($action === 'add') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $in = readInvestmentInput();

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND is_deleted = 0 FOR UPDATE");
        $stmt->execute([$userId]);
        if (!$stmt->fetch()) {
            throw new Exception('Please select a user.');
        }

        $when = $in['day'] === date('Y-m-d') ? date('Y-m-d H:i:s') : $in['day'] . ' 12:00:00';
        $pdo->prepare(
            "INSERT INTO investments (user_id, amount, points_earned, admin_id, created_at, payment_mode, reference_no, note)
             VALUES (?, ?, 0, ?, ?, ?, ?, ?)"
        )->execute([$userId, $in['amount'], $adminId, $when, $in['payment_mode'], $in['reference_no'], $in['note']]);
        $id = (int) $pdo->lastInsertId();

        $shares = applyInvestmentDelta($pdo, $userId, $in['amount'], "Investment #$id of Rs " . number_format($in['amount'], 2));
        logInvestmentChange($pdo, $id, $userId, 'added', null, $in['amount'], $shares, '', '', $adminId);
        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Investment added. ' . describeShares($shares), 'share_change' => $shares]);

    } elseif ($action === 'edit') {
        $id = (int) ($_POST['investment_id'] ?? 0);
        $in = readInvestmentInput();
        $reason = trim($_POST['reason'] ?? '');

        $pdo->beginTransaction();
        $old = lockOpenInvestment($pdo, $id);
        $oldAmount = (float) $old['amount'];
        $oldDay = substr($old['created_at'], 0, 10);

        $changes = [];
        if (abs($oldAmount - $in['amount']) >= 0.005) {
            $changes[] = 'Amount: ₹' . number_format($oldAmount, 2) . ' → ₹' . number_format($in['amount'], 2);
        }
        if ($oldDay !== $in['day']) {
            $changes[] = "Date: $oldDay → {$in['day']}";
        }
        if ($changes && $reason === '') {
            throw new Exception('Please give a reason for changing the amount or date.');
        }
        foreach (['payment_mode' => 'Payment mode', 'reference_no' => 'Reference', 'note' => 'Note'] as $field => $label) {
            if ((string) $old[$field] !== (string) $in[$field]) {
                $changes[] = "$label: " . ($old[$field] ?: '(empty)') . ' → ' . ($in[$field] ?: '(empty)');
            }
        }
        if (!$changes) {
            throw new Exception('Nothing was changed.');
        }

        $when = $oldDay === $in['day'] ? $old['created_at'] : $in['day'] . substr($old['created_at'], 10);
        $pdo->prepare(
            "UPDATE investments
                SET amount = ?, created_at = ?, payment_mode = ?, reference_no = ?, note = ?, updated_at = NOW()
              WHERE id = ?"
        )->execute([$in['amount'], $when, $in['payment_mode'], $in['reference_no'], $in['note'], $id]);

        $shares = applyInvestmentDelta($pdo, $old['user_id'], $in['amount'] - $oldAmount, "Investment #$id edited");
        logInvestmentChange($pdo, $id, $old['user_id'], 'edited', $oldAmount, $in['amount'], $shares, implode("\n", $changes), $reason, $adminId);
        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Investment updated. ' . describeShares($shares), 'share_change' => $shares]);

    } elseif ($action === 'reverse') {
        $id = (int) ($_POST['investment_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') {
            throw new Exception('A reason is required to reverse an investment.');
        }

        $pdo->beginTransaction();
        $old = lockOpenInvestment($pdo, $id);
        $amount = (float) $old['amount'];

        // points_earned holds -original_id as the back-link.
        $pdo->prepare("INSERT INTO investments (user_id, amount, points_earned, admin_id, note) VALUES (?, ?, ?, ?, ?)")
            ->execute([$old['user_id'], -$amount, -$id, $adminId, mb_substr("Reversal of #$id: $reason", 0, 255)]);

        $shares = applyInvestmentDelta($pdo, $old['user_id'], -$amount, "Reversal of investment #$id");
        logInvestmentChange($pdo, $id, $old['user_id'], 'reversed', $amount, 0, $shares, '', $reason, $adminId);
        $pdo->commit();

        echo json_encode(['success' => true, 'message' => "Investment #$id reversed. " . describeShares($shares), 'share_change' => $shares]);

    } else {
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $message = $e->getMessage();
    if ($e instanceof PDOException || !($e instanceof Exception)) {
        error_log('investments: ' . $message);
        $message = 'Database error. Nothing was changed. If this keeps happening, check that migrate_signup_investments.php has been run.';
    }
    echo json_encode(['success' => false, 'message' => $message]);
}
