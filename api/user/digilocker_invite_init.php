<?php
/**
 * DigiLocker Invite Registration - Initialization
 * Uses Meon DigiLocker API (not Cashfree).
 *
 * POST: invite_ref (encrypted invite token, saved to session for callback)
 * Returns JSON: { success, url }
 */
header('Content-Type: application/json');
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../../includes/invite_helper.php';
require_once '../../includes/signup.php';

function initFail(string $message): void
{
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    initFail('Method not allowed.');
}

$pdo        = getDB();
$invite_ref = trim($_POST['invite_ref'] ?? '');
$referrer   = findInviteReferrer($pdo, $invite_ref);
if (!$referrer) {
    initFail('This invitation link is not valid. Please ask your referrer for a new one.');
}

$config    = parse_ini_file(CONFIG_FILE, true);
$company   = $config['digilocker_meon']['company_name'] ?? '';
$secret    = $config['digilocker_meon']['secret_token']  ?? '';
$base      = rtrim($config['digilocker_meon']['base_url'] ?? 'https://digilocker.meon.co.in', '/');
$site_base = rtrim($config['paths']['base_url'] ?? '', '/');

// Preserve the invite across the DigiLocker redirect (cookie = session backup).
signupAttempt(true);
$_SESSION['digi_invite_ref'] = $invite_ref;
signupSetCookie(INVITE_COOKIE, $invite_ref, time() + SIGNUP_HOURS * 3600);
$who = ['referrer_id' => $referrer['id']];

// ---- Step 1: Get Meon access token (one retry: a blip should not end a sign-up) ----
$tokenResp = null;
for ($try = 0; $try < 2 && empty($tokenResp['status']); $try++) {
    $tokenResp = meonPost("$base/get_access_token", [
        'company_name' => $company,
        'secret_token' => $secret,
    ]);
}

if (empty($tokenResp['status']) || empty($tokenResp['client_token']) || empty($tokenResp['state'])) {
    logSignupEvent($pdo, 'digilocker_unavailable', 'Token: ' . ($tokenResp['msg'] ?? 'no reply'), $who);
    initFail('The DigiLocker service is not responding right now. Please try again in a few minutes.');
}

// ---- Step 2: Get DigiLocker URL ----
$digiResp = meonPost("$base/digi_url", [
    'client_token' => $tokenResp['client_token'],
    'redirect_url' => $site_base . '/user/digilocker_invite_callback.php',
    'company_name' => $company,
    'documents'    => 'aadhaar',
]);

if (($digiResp['code'] ?? 0) != 200 || empty($digiResp['success']) || empty($digiResp['url'])) {
    logSignupEvent($pdo, 'digilocker_unavailable', 'Link: ' . ($digiResp['msg'] ?? 'no reply'), $who);
    initFail('Could not open DigiLocker right now. Please try again in a few minutes.');
}

// Store in session — callback will use these to fetch data
$_SESSION['digi_client_token'] = $tokenResp['client_token'];
$_SESSION['digi_state']        = $tokenResp['state'];
unset($_SESSION['digi_verified']); // clear stale data

logSignupEvent($pdo, 'sent_to_digilocker', '', $who);

echo json_encode(['success' => true, 'url' => $digiResp['url']]);
