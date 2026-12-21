<?php
$page_title = 'Signup Activity';
$header_title = 'Signup Activity';
require_once 'includes/header.php';
require_once __DIR__ . '/../includes/db.php';

// Where each sign-up attempt got to. Written by logSignupEvent().
$steps = [
    'sent_to_digilocker'       => ['Opened DigiLocker, not back yet', 'status-pending', 'OTP not received or not entered, or the page was closed.'],
    'digilocker_unavailable'   => ['DigiLocker service down', 'status-danger', 'The service did not reply. Ask them to try again later.'],
    'verification_incomplete'  => ['Aadhaar not completed', 'status-danger', 'Came back without finishing: cancelled, or no valid OTP.'],
    'returned_without_session' => ['Session lost', 'status-danger', 'Finished in a different browser, or waited too long.'],
    'aadhaar_verified'         => ['Aadhaar verified, no account yet', 'status-info', 'Verified, but did not submit the registration form.'],
    'registration_error'       => ['Error on registration form', 'status-danger', ''],
    'account_created'          => ['Account created', 'status-resolved', ''],
];

$rows = [];
$error = '';
try {
    // Latest event of each attempt, with the best name / phone seen in it.
    $rows = getDB()->query(
        "SELECT e.step, e.detail, e.created_at, g.tries, g.full_name, g.phone, r.full_name AS referrer
           FROM (SELECT MAX(id) AS last_id, SUM(step = 'sent_to_digilocker') AS tries,
                        MAX(full_name) AS full_name, MAX(phone) AS phone, MAX(referrer_id) AS referrer_id
                   FROM signup_events
                  WHERE created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
                  GROUP BY IF(attempt = '', CONCAT('#', id), attempt)) g
           JOIN signup_events e ON e.id = g.last_id
      LEFT JOIN users r ON r.id = g.referrer_id
          ORDER BY e.id DESC LIMIT 500"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('signup_activity: ' . $e->getMessage());
    $error = 'Signup tracking is not set up yet. Run migrate_signup_investments.php once.';
}
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>

<div class="data-card">
    <div class="card-header">
        <h2>Last 60 days</h2>
        <a href="register_user.php" class="btn-primary" style="text-decoration:none;"><i class="bi bi-person-plus me-1"></i> Register a user manually</a>
    </div>
    <p class="small text-muted" style="padding: 0 20px;">
        One line per sign-up attempt, showing the last step reached. The Aadhaar OTP is sent by DigiLocker / UIDAI to the
        mobile number linked with the person's Aadhaar. If someone cannot get it, register them manually.
    </p>
    <?php if ($error): ?><p class="text-danger" style="padding: 0 20px;"><?php echo $h($error); ?></p><?php endif; ?>
    <div class="table-responsive">
        <table id="signupTable" class="table table-hover align-middle" style="width:100%;">
            <thead>
                <tr><th>Last activity</th><th>Person</th><th>Invited by</th><th>Reached</th><th>Details</th><th>DigiLocker tries</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): [$label, $cls, $hint] = $steps[$r['step']] ?? [$r['step'], 'status-muted', '']; ?>
                <tr>
                    <td data-order="<?php echo $h($r['created_at']); ?>"><?php echo date('d M Y, H:i', strtotime($r['created_at'])); ?></td>
                    <td><div class="fw-bold"><?php echo $h($r['full_name'] ?: 'Not known yet'); ?></div><div class="small text-muted"><?php echo $h($r['phone']); ?></div></td>
                    <td><?php echo $h($r['referrer'] ?: '–'); ?></td>
                    <td><span class="status-badge <?php echo $cls; ?>"><?php echo $h($label); ?></span></td>
                    <td class="small text-muted"><?php echo $h($r['detail'] ?: $hint); ?></td>
                    <td><?php echo (int) $r['tries']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    $('#signupTable').DataTable({order: [[0, 'desc']], pageLength: 25, responsive: true, language: {emptyTable: 'No sign-up activity yet.'}});
});
</script>
<?php require_once 'includes/footer.php'; ?>
