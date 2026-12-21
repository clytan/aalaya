<?php
/**
 * Invite-Based Registration API
 * Aadhaar comes from $_SESSION['digi_verified'] (set by digilocker_invite_callback.php).
 * Name, DOB, Gender, Address are prefilled from DigiLocker but user can edit.
 * PAN is optional at registration (can be verified later in profile).
 *
 * POST fields:
 *   invite_token      - encrypted invite token
 *   full_name         - user-typed or DigiLocker-prefilled
 *   phone             - 10-digit mobile (Aadhaar-linked)
 *   email             - email address
 *   password          - min 6 chars
 *   confirm_password
 *   pan_number        - optional
 *   dob               - optional
 *   gender            - optional
 *   address           - optional
 */
header('Content-Type: application/json');
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../../includes/invite_helper.php';
require_once '../../includes/signup.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$pdo = getDB();

try {
    // --- DigiLocker verified Aadhaar ---
    // Session first, then this browser's own saved copy (see includes/signup.php).
    $digi = loadVerifiedIdentity($pdo);
    if (!$digi) {
        echo json_encode([
            'success'       => false,
            'verify_again'  => true,
            'message'       => 'Your Aadhaar verification has expired. Please verify with DigiLocker again.',
        ]);
        exit;
    }

    $aadhaar = $digi['aadhar_no'];
    $photo   = $digi['photo'] ?? '';

    // --- POST inputs (user-typed, with DigiLocker prefill fallback) ---
    $invite_token     = trim($_POST['invite_token']     ?? '');
    $full_name        = trim($_POST['full_name']        ?? '') ?: trim($digi['name'] ?? '');
    $pan_number       = strtoupper(trim($_POST['pan_number'] ?? ''));
    $dob              = trim($_POST['dob']              ?? '') ?: trim($digi['dob'] ?? '');
    $gender           = trim($_POST['gender']           ?? '') ?: trim($digi['gender'] ?? '');
    $address          = trim($_POST['address']          ?? '') ?: trim($digi['address'] ?? '');
    $phone            = normalizeIndianPhone($_POST['phone'] ?? '');
    $email            = trim($_POST['email']            ?? '');
    $password         = $_POST['password']              ?? '';
    $confirm_password = $_POST['confirm_password']      ?? '';

    // --- Validation ---
    if (!$invite_token || !$phone || !$email || !$password) {
        throw new Exception('All fields are required.');
    }

    if (empty($full_name)) {
        throw new Exception('Full name is required.');
    }

    // Names are shown across the admin panel: letters, marks, spaces, . ' - only.
    if (!preg_match("/^[\p{L}\p{M} .'\-]{2,100}$/u", $full_name)) {
        throw new Exception('Please enter your name using letters only, as on your Aadhaar.');
    }

    if ($password !== $confirm_password) {
        throw new Exception('Passwords do not match.');
    }

    if (strlen($password) < 6) {
        throw new Exception('Password must be at least 6 characters.');
    }

    if (!preg_match('/^[0-9]{10}$/', $phone)) {
        throw new Exception('Phone number must be 10 digits.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid email address.');
    }

    // --- Invite token → referrer ---
    $referrer = findInviteReferrer($pdo, $invite_token);
    if (!$referrer) {
        throw new Exception('Invalid or expired invitation link.');
    }
    $referrer_id = $referrer['id'];

    // --- PAN format validation (if provided) ---
    if ($pan_number && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan_number)) {
        throw new Exception('Invalid PAN format. Expected format: ABCDE1234F');
    }

    // --- Duplicate check ---
    $clash = findSignupClash($pdo, $phone, $email, $pan_number, $digi);
    if ($clash) {
        $labels = ['phone' => 'phone number', 'email' => 'email address', 'pan' => 'PAN', 'aadhaar' => 'Aadhaar'];
        throw new Exception('An account with this ' . $labels[$clash] . ' already exists. If it is yours, please sign in to continue.');
    }

    // --- Create account ---
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $new_ref_code  = strtoupper(substr(md5(uniqid($full_name . $phone, true)), 0, 8));

    // Account and fee invoice together: an account without its invoice would
    // skip the payment step altogether.
    $pdo->beginTransaction();

    $sql = "INSERT INTO users
                (full_name, email, phone, password, pan_number, aadhaar_number,
                 dob, gender, address, photo_link,
                 referral_code, referred_by, total_points,
                 digilocker_verified, pan_verified, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, 1, 0, NOW())";

    $pdo->prepare($sql)->execute([
        $full_name, $email, $phone, $password_hash,
        $pan_number ?: null, $aadhaar,
        $dob, $gender, $address, $photo,
        $new_ref_code, $referrer_id,
    ]);

    $user_id = $pdo->lastInsertId();

    // --- Registration fee invoice ---
    $feeStmt = $pdo->query("SELECT config_value FROM system_config WHERE config_key = 'registration_fee'");
    $reg_fee = $feeStmt->fetchColumn();
    $reg_fee = ($reg_fee === false || floatval($reg_fee) <= 0) ? 1111.00 : floatval($reg_fee);

    $pdo->prepare(
        "INSERT INTO invoices (user_id, amount, description, status, payment_method, created_at, updated_at)
         VALUES (?, ?, 'Registration Fee', 'pending', 'cashfree', NOW(), NOW())"
    )->execute([$user_id, $reg_fee]);

    $invoice_id = $pdo->lastInsertId();

    $pdo->commit();

    logSignupEvent($pdo, 'account_created', '', [
        'referrer_id' => $referrer_id, 'user_id' => $user_id,
        'full_name' => $full_name, 'phone' => $phone,
    ]);

    // --- Clear DigiLocker data and the pending record ---
    clearVerifiedIdentity($pdo);
    unset($_SESSION['digi_invite_ref']);
    signupSetCookie(INVITE_COOKIE, '', time() - 3600);

    // --- Set login session ---
    $_SESSION['user_id']          = $user_id;
    $_SESSION['user_name']        = $full_name;
    $_SESSION['is_logged_in']     = true;
    $_SESSION['user_payment_tag'] = 'Gateway User';
    $_SESSION['hide_network_tab'] = true;

    echo json_encode([
        'success'      => true,
        'message'      => 'Account created successfully. Redirecting to payment…',
        'invoice_id'   => intval($invoice_id),
        'redirect_url' => 'payment.php?invoice_id=' . intval($invoice_id),
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $message = $e->getMessage();
    if ($e instanceof PDOException || !($e instanceof Exception)) {
        error_log('invite_register_submit: ' . $message);
        // 23000 = unique key, i.e. the same person submitted twice at once.
        $message = $e->getCode() === '23000'
            ? 'This account already exists. Please sign in to continue.'
            : 'Something went wrong while creating your account. Please try again.';
    }
    logSignupEvent($pdo, 'registration_error', $message, [
        'referrer_id' => $referrer_id ?? null,
        'full_name'   => $full_name ?? null,
        'phone'       => $phone ?? null,
    ]);
    echo json_encode(['success' => false, 'message' => $message]);
}
