<?php
/**
 * Invite sign-up helpers.
 *
 * WHO SENDS THE AADHAAR OTP
 *   DigiLocker / UIDAI do, on their own page, to the mobile number linked with
 *   the person's Aadhaar. Aalaya only creates the link (through Meon) and reads
 *   the result afterwards, so a missing OTP can never be re-sent from here.
 *
 * VERIFIED IDENTITY
 *   Kept in the session, with a database copy for when the session is lost.
 *   The copy is keyed by a random per-browser attempt token (cookie), NEVER by
 *   the invite link: one invite link is shared with many people, and keying by
 *   it handed one person's Aadhaar to the next person using the same link.
 */

const SIGNUP_COOKIE  = 'aalaya_signup';
const INVITE_COOKIE  = 'aalaya_invite';
const SIGNUP_HOURS   = 24;

function signupSetCookie(string $name, string $value, int $expires): void
{
    setcookie($name, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if ($expires > time()) {
        $_COOKIE[$name] = $value;
    } else {
        unset($_COOKIE[$name]);
    }
}

/** This browser's attempt token, or '' when none exists and $create is false. */
function signupAttempt(bool $create = false): string
{
    $token = $_COOKIE[SIGNUP_COOKIE] ?? '';
    if (is_string($token) && preg_match('/^[a-f0-9]{48}$/', $token)) {
        return $token;
    }
    if (!$create) {
        return '';
    }
    $token = bin2hex(random_bytes(24));
    signupSetCookie(SIGNUP_COOKIE, $token, time() + SIGNUP_HOURS * 3600);
    return $token;
}

/** Records one sign-up step. Never allowed to break the sign-up itself. */
function logSignupEvent($pdo, string $step, string $detail = '', array $extra = []): void
{
    try {
        $pdo->prepare(
            "INSERT INTO signup_events (attempt, step, detail, full_name, phone, referrer_id, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            substr(signupAttempt(), 0, 16),
            $step,
            mb_substr($detail, 0, 255),
            isset($extra['full_name']) ? mb_substr($extra['full_name'], 0, 100) : null,
            isset($extra['phone']) ? substr($extra['phone'], 0, 20) : null,
            $extra['referrer_id'] ?? null,
            $extra['user_id'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log("signup_events ($step): " . $e->getMessage());
    }
}

/** Resolves an invite token to the referring member, or null. */
function findInviteReferrer($pdo, string $token): ?array
{
    $code = $token !== '' ? decodeInviteToken($token) : false;
    if (!$code) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE referral_code = ?");
    $stmt->execute([$code]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function saveVerifiedIdentity($pdo, array $identity): void
{
    $_SESSION['digi_verified'] = $identity;
    $attempt = signupAttempt(true);
    try {
        $pdo->prepare("DELETE FROM digi_pending_registrations WHERE invite_ref = ?")->execute([$attempt]);
        $pdo->prepare(
            "INSERT INTO digi_pending_registrations
                (invite_ref, name, pan_number, aadhar_no, dob, gender, address, photo, fathername, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL " . SIGNUP_HOURS . " HOUR))"
        )->execute([
            $attempt, $identity['name'], $identity['pan_number'], $identity['aadhar_no'],
            $identity['dob'], $identity['gender'], $identity['address'],
            $identity['photo'], $identity['fathername'],
        ]);
    } catch (Throwable $e) {
        error_log('digi_pending_registrations: ' . $e->getMessage()); // session copy still works
    }
}

/** The Aadhaar details this browser has already verified, or null. */
function loadVerifiedIdentity($pdo): ?array
{
    $identity = $_SESSION['digi_verified'] ?? null;
    if (is_array($identity) && !empty($identity['aadhar_no'])) {
        return $identity;
    }
    $attempt = signupAttempt();
    if ($attempt === '') {
        return null;
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT name, pan_number, aadhar_no, dob, gender, address, photo, fathername
               FROM digi_pending_registrations
              WHERE invite_ref = ? AND expires_at > NOW()
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$attempt]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('digi_pending_registrations: ' . $e->getMessage());
        return null;
    }
    if (!$row || empty($row['aadhar_no'])) {
        return null;
    }
    return $_SESSION['digi_verified'] = $row;
}

/** Forgets this browser's verified identity ("not you?" and after sign-up). */
function clearVerifiedIdentity($pdo): void
{
    unset($_SESSION['digi_verified'], $_SESSION['digi_client_token'], $_SESSION['digi_state']);
    $attempt = signupAttempt();
    if ($attempt !== '') {
        try {
            $pdo->prepare("DELETE FROM digi_pending_registrations WHERE invite_ref = ?")->execute([$attempt]);
        } catch (Throwable $e) {
            error_log('digi_pending_registrations: ' . $e->getMessage());
        }
    }
    signupSetCookie(SIGNUP_COOKIE, '', time() - 3600);
}

/** POSTs JSON to Meon. Returns the decoded reply, or null if unreachable. */
function meonPost(string $url, array $data): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($data),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = $raw ? json_decode($raw, true) : null;
    if (!is_array($json)) {
        error_log('Meon ' . parse_url($url, PHP_URL_PATH) . " failed: HTTP $http $err");
        return null;
    }
    return $json;
}

/** "+91 98765 43210", "098765 43210" -> "9876543210". */
function normalizeIndianPhone(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone);
    if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
        return substr($digits, 2);
    }
    if (strlen($digits) === 11 && $digits[0] === '0') {
        return substr($digits, 1);
    }
    return $digits;
}

/**
 * Finds an active account that clashes with a new sign-up.
 *
 * DigiLocker returns a masked Aadhaar (xxxxxxxx1234). Four digits alone are
 * shared by unrelated people, so a masked number only counts as the same
 * person when the date of birth (or, for older accounts with none, the name)
 * matches as well.
 *
 * @return string|null 'phone', 'email', 'pan' or 'aadhaar'
 */
function findSignupClash($pdo, string $phone, string $email, string $pan, array $identity): ?string
{
    $checks = ['phone' => $phone, 'email' => $email, 'pan_number' => $pan];
    foreach ($checks as $column => $value) {
        if ($value === '') {
            continue;
        }
        $stmt = $pdo->prepare("SELECT id FROM users WHERE is_deleted = 0 AND $column = ? LIMIT 1");
        $stmt->execute([$value]);
        if ($stmt->fetch()) {
            return $column === 'pan_number' ? 'pan' : $column;
        }
    }

    $aadhaar = preg_replace('/\s/', '', $identity['aadhar_no']);
    if (preg_match('/^\d{12}$/', $aadhaar)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE is_deleted = 0 AND REPLACE(aadhaar_number, ' ', '') = ? LIMIT 1");
        $stmt->execute([$aadhaar]);
        if ($stmt->fetch()) {
            return 'aadhaar';
        }
    }

    $stmt = $pdo->prepare(
        "SELECT id FROM users
          WHERE is_deleted = 0
            AND RIGHT(REPLACE(aadhaar_number, ' ', ''), 4) = ?
            AND ((dob IS NOT NULL AND dob <> '' AND dob = ?)
              OR ((dob IS NULL OR dob = '') AND LOWER(TRIM(full_name)) = LOWER(?)))
          LIMIT 1"
    );
    $stmt->execute([substr($aadhaar, -4), $identity['dob'] ?? '', trim($identity['name'] ?? '')]);
    return $stmt->fetch() ? 'aadhaar' : null;
}
