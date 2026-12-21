<?php
/**
 * DigiLocker Invite Registration - Callback
 * DigiLocker redirects here after the user finishes (or abandons) verification.
 * Retrieves the Aadhaar data from Meon, stores it, then returns to
 * invite_register.php, which shows Step 2 once an identity is available.
 */
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/invite_helper.php';
require_once __DIR__ . '/../includes/signup.php';

$pdo          = getDB();
$client_token = $_SESSION['digi_client_token'] ?? '';
$state        = $_SESSION['digi_state']        ?? '';
$invite_ref   = $_SESSION['digi_invite_ref']   ?? ($_COOKIE[INVITE_COOKIE] ?? '');
$referrer     = findInviteReferrer($pdo, (string) $invite_ref);
$who          = ['referrer_id' => $referrer['id'] ?? null];

function backToSignup(string $invite_ref, array $params): void
{
    header('Location: invite_register.php?' . http_build_query(array_merge(['ref' => $invite_ref], $params)));
    exit;
}

if (!$client_token || !$state) {
    // Page refreshed after success, or the session was lost on the way back.
    if (loadVerifiedIdentity($pdo)) {
        backToSignup($invite_ref, ['digi' => 'done']);
    }
    logSignupEvent($pdo, 'returned_without_session', '', $who);
    backToSignup($invite_ref, ['digi_error' => 'session']);
}

$config = parse_ini_file(CONFIG_FILE, true);
$base   = rtrim($config['digilocker_meon']['base_url'] ?? 'https://digilocker.meon.co.in', '/');

// ---- Retrieve data from Meon ----
// The document can arrive a moment after the redirect, so ask up to 3 times.
$resp = null;
$aadhaar = '';
for ($try = 0; $try < 3; $try++) {
    if ($try > 0) {
        sleep(2);
    }
    $resp = meonPost("$base/v2/send_entire_data", [
        'client_token' => $client_token,
        'state'        => $state,
        'status'       => true,
    ]);
    $aadhaar = trim((string) ($resp['data']['aadhar_no'] ?? ''));
    if (($resp['code'] ?? 0) == 200 && !empty($resp['success']) && $aadhaar !== '') {
        break;
    }
    $aadhaar = '';
}

if ($aadhaar === '') {
    // Cancelled, OTP never entered, or Aadhaar not shared.
    logSignupEvent($pdo, 'verification_incomplete', (string) ($resp['msg'] ?? 'No Aadhaar returned'), $who);
    backToSignup($invite_ref, ['digi_error' => $resp === null ? 'unavailable' : 'incomplete']);
}

$d = $resp['data'];
$verified = [
    'name'       => trim((string) ($d['name']           ?? '')),
    'pan_number' => strtoupper(trim((string) ($d['pan_number'] ?? ''))),
    'aadhar_no'  => $aadhaar,
    'dob'        => trim((string) ($d['dob']            ?? '')),
    'gender'     => trim((string) ($d['gender']         ?? '')),
    'address'    => trim((string) ($d['aadhar_address'] ?? '')),
    'photo'      => trim((string) ($d['adharimg']       ?? '')),
    'fathername' => trim((string) ($d['fathername']     ?? '')),
];

saveVerifiedIdentity($pdo, $verified);
logSignupEvent($pdo, 'aadhaar_verified', '', $who + ['full_name' => $verified['name']]);

// Clean up DigiLocker session keys (no longer needed)
unset($_SESSION['digi_client_token'], $_SESSION['digi_state']);

backToSignup($invite_ref, ['digi' => 'done']);
