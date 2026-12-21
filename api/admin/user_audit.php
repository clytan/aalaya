<?php
header('Content-Type: application/json');
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../../includes/user_lifecycle.php';
require_once '../../includes/user_serials.php';

if (empty($_SESSION['admin_id'])) { // admin only: members also carry is_logged_in
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        // Get all users with their registration invoice status
        $sql = "SELECT 
                    u.id,
                    sn.serial_no,
                    u.full_name,
                    u.email,
                    u.phone,
                    u.referral_code,
                    u.referred_by,
                    u.total_points,
                    u.total_shares,
                    u.total_investment_amount,
                    u.is_banned,
                    u.is_deleted,
                    u.created_at,
                    (SELECT ref.full_name FROM users ref WHERE ref.id = u.referred_by) as referred_by_name,
                    i.id as invoice_id,
                    i.amount as invoice_amount,
                    i.status as payment_status,
                    i.payment_method,
                    i.payment_id,
                    i.manual_utr_id,
                    i.created_at as invoice_date,
                    i.updated_at as payment_date
                FROM users u" . userSerialJoin() . "
                LEFT JOIN invoices i ON i.id = (
                    SELECT id FROM invoices 
                    WHERE user_id = u.id 
                    AND description IN ('Registration Fee', 'Subscription Fee')
                    ORDER BY id DESC LIMIT 1
                )
                WHERE u.is_deleted = 0
                ORDER BY u.created_at DESC";

        $stmt = $pdo->query($sql);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Summarize counts
        $stats = [
            'total' => count($users),
            'paid' => 0,
            'pending' => 0,
            'pending_verification' => 0,
            'no_invoice' => 0,
            'banned' => 0
        ];

        foreach ($users as $u) {
            if ($u['is_banned']) $stats['banned']++;
            if ($u['payment_status'] === 'paid') $stats['paid']++;
            elseif ($u['payment_status'] === 'pending_verification') $stats['pending_verification']++;
            elseif ($u['payment_status'] === 'pending') $stats['pending']++;
            else $stats['no_invoice']++;
        }

        echo json_encode(['success' => true, 'data' => $users, 'stats' => $stats]);

    } elseif ($method === 'DELETE') {
        // Hard delete a user and all related data
        $id = intval($_GET['id'] ?? 0);
        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'User ID is required.']);
            exit;
        }

        // Safety: Don't delete users who have paid
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*) FROM invoices 
            WHERE user_id = ? AND status = 'paid' 
            AND description IN ('Registration Fee', 'Subscription Fee')
        ");
        $checkStmt->execute([$id]);
        $hasPaid = $checkStmt->fetchColumn();

        if ($hasPaid > 0) {
            echo json_encode(['success' => false, 'message' => 'Cannot delete a user who has paid. Use soft-delete (ban) instead.']);
            exit;
        }

        $pdo->beginTransaction();

        // SOFT DELETE ONLY.
        //
        // This previously hard-deleted the user AND wiped every related row —
        // referral_transactions, share_transactions, investments, invoices,
        // bids, enquiries — then nulled referred_by on their entire downline,
        // detaching those users from the referral tree.
        //
        // Financial history must survive a deletion, so nothing is removed.
        // The helper also frees the user's email / digilocker_id so they can
        // register again from scratch.
        $result = softDeleteUser($pdo, $id);

        if (!$result['deleted']) {
            throw new Exception("User #$id not found.");
        }

        $pdo->commit();

        echo json_encode([
            'success' => true,
            'message' => "User #$id deleted. All transaction history preserved; they may register again."
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
