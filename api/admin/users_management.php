<?php
/**
 * Unified User Management API
 * Combines user list, audit stats, points adjustment, ban/unban, and hard delete
 */
header('Content-Type: application/json');
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../../includes/rewards.php';
require_once '../../includes/user_lifecycle.php';
require_once '../../includes/payments.php';
require_once '../../includes/user_serials.php';

if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getDB();

try {
    switch ($method) {
        case 'GET':
            handleGet($pdo);
            break;
        case 'POST':
            handlePost($pdo);
            break;
        case 'PUT':
            handlePut($pdo);
            break;
        case 'DELETE':
            handleDelete($pdo);
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
} catch (Exception $e) {
    // Never leave a half-applied write (e.g. an invoice reset without the
    // matching points reversal) behind after a mid-transaction failure.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function handleGet($pdo) {
    $filter = $_GET['filter'] ?? 'all';

    // Join date = when the registration/subscription fee was paid.
    $joinedSql = paymentTrackingReady($pdo)
        ? "(SELECT MIN(p.paid_at) FROM invoices p WHERE p.user_id = u.id AND p.status = 'paid' AND p.description IN ('Registration Fee', 'Subscription Fee'))"
        : "NULL";

    // Base query with referrer info
    $sql = "SELECT 
                u.id,
                sn.serial_no,
                u.full_name,
                u.email,
                u.phone,
                u.aadhaar_number,
                u.pan_number,
                u.referral_code,
                u.referred_by,
                u.total_points,
                u.total_shares,
                u.is_banned,
                u.created_at,
                $joinedSql AS joined_at,
                ref.full_name as referred_by_name,
                i.status as payment_status,
                i.payment_method,
                i.admin_comment as payment_comment
            FROM users u
            LEFT JOIN users ref ON u.referred_by = ref.id
            " . userSerialJoin() . "
            LEFT JOIN (
                SELECT user_id, status, payment_method, admin_comment
                FROM invoices 
                WHERE description IN ('Registration Fee', 'Subscription Fee')
                ORDER BY id DESC
            ) i ON u.id = i.user_id
            WHERE u.is_deleted = 0";

    $params = [];

    // Apply filter
    switch ($filter) {
        case 'active':
            $sql .= " AND i.status = 'paid'";
            break;
        case 'pending_verification':
            $sql .= " AND i.status = 'pending_verification'";
            break;
        case 'pending':
            $sql .= " AND i.status = 'pending'";
            break;
        case 'no_invoice':
            $sql .= " AND i.status IS NULL";
            break;
        case 'banned':
            $sql .= " AND u.is_banned = 1";
            break;
    }

    $sql .= " ORDER BY u.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    // Get stats
    $statsSql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN i.status = 'paid' THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN i.status = 'pending_verification' THEN 1 ELSE 0 END) as pending_verification,
                    SUM(CASE WHEN i.status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN i.status IS NULL THEN 1 ELSE 0 END) as no_invoice,
                    SUM(CASE WHEN u.is_banned = 1 THEN 1 ELSE 0 END) as banned
                FROM users u
                LEFT JOIN (
                    SELECT user_id, status 
                    FROM invoices 
                    WHERE description IN ('Registration Fee', 'Subscription Fee')
                    ORDER BY id DESC
                ) i ON u.id = i.user_id
                WHERE u.is_deleted = 0";
    
    $statsStmt = $pdo->query($statsSql);
    $stats = $statsStmt->fetch();

    echo json_encode([
        'success' => true,
        'data' => $data,
        'stats' => [
            'total' => intval($stats['total'] ?? 0),
            'active' => intval($stats['active'] ?? 0),
            'pending_verification' => intval($stats['pending_verification'] ?? 0),
            'pending' => intval($stats['pending'] ?? 0),
            'no_invoice' => intval($stats['no_invoice'] ?? 0),
            'banned' => intval($stats['banned'] ?? 0)
        ]
    ]);
}

function handlePost($pdo) {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';

    if ($action === 'adjust_points') {
        $user_id = intval($input['user_id'] ?? 0);
        $type = $input['type'] ?? '';
        $amount = intval($input['amount'] ?? 0);
        $reason = trim($input['reason'] ?? '');

        if (!in_array($type, ['credit', 'debit']) || !$amount || !$reason || !$user_id) {
            echo json_encode(['success' => false, 'message' => 'Invalid input']);
            exit;
        }

        $pdo->beginTransaction();

        // Update user points
        if ($type === 'credit') {
            $stmt = $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?");
            $stmt->execute([$amount, $user_id]);
            $transaction_type = 'manual_credit';
        } else {
            $stmt = $pdo->prepare("UPDATE users SET total_points = total_points - ? WHERE id = ? AND total_points >= ?");
            $stmt->execute([$amount, $user_id, $amount]);
            $transaction_type = 'manual_debit';

            // The guard above matches 0 rows when the balance is too low. Without
            // this check the ledger row below would record a debit that never
            // happened, breaking reconciliation against users.total_points.
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                $current = $pdo->prepare("SELECT total_points FROM users WHERE id = ?");
                $current->execute([$user_id]);
                $balance = $current->fetchColumn();
                echo json_encode([
                    'success' => false,
                    'message' => $balance === false
                        ? 'User not found.'
                        : "Insufficient points. User has " . number_format((float)$balance, 2) . ", cannot debit " . number_format($amount, 2) . "."
                ]);
                exit;
            }
        }

        // Log transaction
        $stmt = $pdo->prepare("
            INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type)
            VALUES (?, ?, -1, ?, 100, ?)
        ");
        // Ledger is signed: a debit is stored negative so that
        // SUM(points_earned) always equals users.total_points.
        $stmt->execute([$user_id, $user_id, $type === 'debit' ? -$amount : $amount, $transaction_type]);

        // Points changed — re-derive shares from the combined total.
        // Shares ratchet up only, so a debit never revokes an allocated share.
        recalcShares($pdo, $user_id, "Manual points $transaction_type");

        $pdo->commit();

        echo json_encode(['success' => true, 'message' => "Points {$type}ed successfully"]);
    } elseif ($action === 'send_to_payment') {
        $user_id = intval($input['user_id'] ?? 0);
        if (!$user_id) {
            echo json_encode(['success' => false, 'message' => 'User ID required']);
            exit;
        }

        // Check user exists
        $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit;
        }

        // Get registration fee from system_config
        $feeStmt = $pdo->query("SELECT config_value FROM system_config WHERE config_key = 'registration_fee'");
        $reg_fee = $feeStmt->fetchColumn();
        $reg_fee = ($reg_fee === false || floatval($reg_fee) <= 0) ? 1111.00 : floatval($reg_fee);

        $was_paid = false;

        // Check if user has ANY existing registration invoice (including paid)
        $adminName = $_SESSION['admin_full_name'] ?? $_SESSION['admin_username'] ?? 'admin';
        $tracking = paymentTrackingReady($pdo);

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM invoices WHERE user_id = ? AND description IN ('Registration Fee', 'Subscription Fee') ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$user_id]);
        $existingInvoice = $stmt->fetch();

        if ($existingInvoice) {
            $was_paid = ($existingInvoice['status'] === 'paid');

            // Reset existing invoice to pending — clear old payment data.
            // Column names must match the schema: manual_utr_id /
            // manual_payment_screenshot (NOT utr_number / screenshot_path).
            // Back to unpaid: the paid date and any maturity credit go too.
            $stmt = $pdo->prepare("UPDATE invoices SET status = 'pending', payment_id = NULL, payment_method = 'cashfree', admin_comment = NULL, manual_payment_screenshot = NULL, manual_utr_id = NULL, amount = ?, updated_at = NOW()"
                . ($tracking ? ", paid_at = NULL, maturity_credited_at = NULL, maturity_bonus_points = NULL" : "")
                . " WHERE id = ?");
            $stmt->execute([$reg_fee, $existingInvoice['id']]);
            $invoice_id = $existingInvoice['id'];

            // Preserve the evidence being cleared above, so a revoked payment
            // stays traceable after payment_id / UTR / screenshot are wiped.
            $pdo->prepare("
                INSERT INTO invoice_audit_log
                (invoice_id, user_id, admin_user, action, old_status, new_status, reason, payment_id, payment_method, manual_utr_id, amount, extra_data)
                VALUES (?, ?, ?, 'rejected', ?, 'pending', ?, ?, ?, ?, ?, ?)
            ")->execute([
                $invoice_id,
                $user_id,
                $adminName,
                $existingInvoice['status'],
                $was_paid
                    ? 'Paid status revoked by admin — user sent back to payment gateway'
                    : 'Invoice reset by admin — user sent to payment gateway',
                $existingInvoice['payment_id'],
                $existingInvoice['payment_method'],
                $existingInvoice['manual_utr_id'],
                $existingInvoice['amount'],
                json_encode([
                    'original_screenshot' => $existingInvoice['manual_payment_screenshot'],
                    'revoked_at'          => date('Y-m-d H:i:s'),
                    'paid_at'             => $existingInvoice['paid_at'] ?? null,
                    'maturity_bonus'      => $existingInvoice['maturity_bonus_points'] ?? null,
                ])
            ]);

            // If it was previously paid, reverse the registration points that
            // were credited on approval. Logged to referral_transactions so
            // users.total_points stays reconcilable against the ledger.
            // Reverse what was ACTUALLY credited (the original fee, not today's
            // fee), never below zero, and log exactly what was taken back.
            if ($was_paid) {
                deductPoints($pdo, $user_id, $existingInvoice['amount'], 'subscription_reversal');
                if (!empty($existingInvoice['maturity_credited_at'])) {
                    deductPoints($pdo, $user_id, $existingInvoice['maturity_bonus_points'], 'maturity_bonus_reversal');
                }
            }
        } else {
            // Create new pending invoice
            $stmt = $pdo->prepare("INSERT INTO invoices (user_id, amount, description, status, payment_method, created_at, updated_at) VALUES (?, ?, 'Registration Fee', 'pending', 'cashfree', NOW(), NOW())");
            $stmt->execute([$user_id, $reg_fee]);
            $invoice_id = $pdo->lastInsertId();
        }

        $pdo->commit();

        $extra = $was_paid ? ' (Previous manual approval has been revoked.)' : '';

        echo json_encode([
            'success' => true,
            'message' => "User '{$user['full_name']}' has been sent to payment stage (Invoice #{$invoice_id}, ₹" . number_format($reg_fee, 2) . ").{$extra} They will see the payment gateway on next login."
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

function handlePut($pdo) {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';
    $user_id = intval($input['user_id'] ?? 0);

    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'User ID required']);
        exit;
    }

    if ($action === 'toggle_ban') {
        $stmt = $pdo->prepare("UPDATE users SET is_banned = 1 - is_banned WHERE id = ?");
        $stmt->execute([$user_id]);

        $stmt = $pdo->prepare("SELECT is_banned FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $isBanned = $stmt->fetch()['is_banned'];

        echo json_encode([
            'success' => true,
            'message' => $isBanned ? 'User banned successfully' : 'User unbanned successfully'
        ]);
    } elseif ($action === 'change_password') {
        $new_password = $input['new_password'] ?? '';
        if (strlen($new_password) < 6) {
            echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters.']);
            exit;
        }
        $hash = password_hash($new_password, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Password updated successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

function handleDelete($pdo) {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = intval($input['user_id'] ?? 0);

    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'User ID required']);
        exit;
    }

    // Soft delete — preserve all data, just mark user as deleted and ban to prevent login
    // Soft delete: preserves all financial history and frees the user's
    // email / digilocker_id so they can register again.
    softDeleteUser($pdo, $user_id);

    echo json_encode(['success' => true, 'message' => 'User deleted. All data has been preserved.']);
}
?>
