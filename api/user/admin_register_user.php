<?php
header('Content-Type: application/json');
session_start();

require_once '../../includes/db.php';
require_once '../../includes/rewards.php';

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please login first.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$pdo = getDB();
$admin_id = $_SESSION['admin_id'] ?? 1; // Default to 1 if missing for some reason
if ($admin_id == 0 && isset($_SESSION['user_id'])) $admin_id = $_SESSION['user_id']; // Backward compat if needed? No, admins have admin_id.


try {
    $full_name = !empty($_POST['full_name']) ? $_POST['full_name'] : null;
    $phone = $_POST['phone'] ?? '';
    $email = !empty($_POST['email']) ? $_POST['email'] : null;
    $aadhaar_number = $_POST['aadhaar_number'] ?? null;
    $pan_number = $_POST['pan_number'] ?? null;

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (!$phone || !$aadhaar_number || !$password) {
        throw new Exception("Mandatory fields missing: Phone, Password, and Aadhaar are required.");
    }

    if ($password !== $confirm_password) {
        throw new Exception("Passwords do not match.");
    }

    if (strlen($password) < 6) {
        throw new Exception("Password must be at least 6 characters long.");
    }

    // Check duplicates
    // is_deleted = 0 so a previously deleted account never blocks a re-signup.
    $sql = "SELECT id FROM users WHERE is_deleted = 0 AND (phone = ?";
    $params = [$phone];

    if ($email) {
        $sql .= " OR email = ?";
        $params[] = $email;
    }
    if (!empty($aadhaar_number)) { 
        $sql .= " OR aadhaar_number = ?";
        $params[] = $aadhaar_number;
    }
    if (!empty($pan_number)) {
        $sql .= " OR pan_number = ?";
        $params[] = $pan_number;
    }

    $sql .= ")";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if ($stmt->fetch()) {
        throw new Exception("A user with this Phone, Email, Aadhaar, or PAN already exists.");
    }

    // Hash Password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Generate Unique Referral Code
    $new_ref_code = strtoupper(substr(md5(uniqid(($full_name ?? 'User') . $phone, true)), 0, 8));
    
    // Resolve Referrer
    $referrer_id = null; // Default to NULL (Direct Join)
    $referrer_code = $_POST['referrer_code'] ?? '';
    
    if (!empty($referrer_code)) {
        $refStmt = $pdo->prepare("SELECT id FROM users WHERE referral_code = ?");
        $refStmt->execute([$referrer_code]);
        $refUser = $refStmt->fetch();
        if ($refUser) {
            $referrer_id = $refUser['id'];
        }
    }

    // Insert new user with password and auto-verified flag
    $sql = "INSERT INTO users (full_name, email, phone, password, aadhaar_number, pan_number, referral_code, referred_by, total_points, digilocker_verified, pan_verified, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, 1, 0, NOW())";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$full_name, $email, $phone, $password_hash, $aadhaar_number, $pan_number ?: null, $new_ref_code, $referrer_id]);
    
    $user_id = $pdo->lastInsertId();

    // DEFAULT STATUS: PENDING (Set account to 'hold' until payment is verified)
    // Read registration fee from system_config
    $feeStmt = $pdo->query("SELECT config_value FROM system_config WHERE config_key = 'registration_fee'");
    $reg_fee = $feeStmt->fetchColumn();
    $reg_fee = ($reg_fee === false || floatval($reg_fee) <= 0) ? 1111.00 : floatval($reg_fee);

    $invSql = "INSERT INTO invoices (user_id, amount, description, status, payment_id, payment_method, created_at, updated_at) 
               VALUES (?, ?, 'Registration Fee', 'pending', NULL, 'cashfree', NOW(), NOW())";
    $pdo->prepare($invSql)->execute([$user_id, $reg_fee]);

    /* REMOVED AUTO-ACTIVATION logic - Admin must verify payment now
    // Update User Points
    $pdo->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?")->execute([$reg_fee, $user_id]);
    // Points changed — re-derive shares from the combined total.
    recalcShares($pdo, $user_id, 'Registration points credited');

    // Log the transaction
    $logSql = "INSERT INTO referral_transactions (user_id, referred_user_id, level, points_earned, percentage, transaction_type) 
               VALUES (?, ?, 0, ?, 100, 'subscription_reward')";
    $pdo->prepare($logSql)->execute([$user_id, $user_id, $reg_fee]);
    */

    echo json_encode(['success' => true, 'message' => 'User registered successfully! They can now login with their phone and password.']);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
