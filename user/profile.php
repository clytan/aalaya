<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once '../includes/db.php';
$pdo = getDB();
$user_id = $_SESSION['user_id'];

// Fetch User Data, Stats & Recent Investments
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Fetch Investments
$invStmt = $pdo->prepare("SELECT * FROM investments WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$invStmt->execute([$user_id]);
$investments = $invStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch User Invoices
$invoiceStmt = $pdo->prepare("SELECT * FROM invoices WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
$invoiceStmt->execute([$user_id]);
$invoices = $invoiceStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Referral Network Count
$netStmt = $pdo->prepare("SELECT COUNT(*) FROM referral_transactions WHERE user_id = ?");
$netStmt->execute([$user_id]);
$network_count = $netStmt->fetchColumn();

// Total Investment & Points (from user table directly for speed).
// Both are lifetime cumulative totals — neither is reduced when shares are
// allocated. Shares are derived from their COMBINED total; see includes/rewards.php.
$total_investment = $user['total_investment_amount'] ?? 0;
$total_points = $user['total_points'] ?? 0;
$total_shares = $user['total_shares'] ?? 0;

// Share credit history — every allocation, separate from the invoice table.
$shareStmt = $pdo->prepare("SELECT shares_added, reason, created_at FROM share_transactions WHERE user_id = ? ORDER BY created_at DESC, id DESC");
$shareStmt->execute([$user_id]);
$share_credits = $shareStmt->fetchAll(PDO::FETCH_ASSOC);

// Progress toward the next share, from the combined total.
require_once '../includes/rewards.php';
$share_threshold = getRewardConfig($pdo, 'share_threshold', 111111);
$combined_total  = floatval($total_points) + floatval($total_investment);
$toward_next     = $share_threshold > 0 ? fmod($combined_total, $share_threshold) : 0;
$next_pct        = $share_threshold > 0 ? min(100, ($toward_next / $share_threshold) * 100) : 0;
$remaining_next  = max(0, $share_threshold - $toward_next);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Aalaya</title>
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom CSS (Reusing Landing styles for consistency) -->
    <link rel="stylesheet" href="css/landing.css?v=<?php echo @filemtime(__DIR__ . '/css/landing.css'); ?>">
    <style>
        /* Specific Profile Overrides */
        .profile-header-card {
            background: #141417;
            color: white;
            border-radius: 24px;
            padding: 40px;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.05);
            box-shadow: 0 10px 40px rgba(0,0,0,0.5);
        }
        
        .profile-avatar-large {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            border: 2px solid rgba(255,255,255,0.2);
            margin-bottom: 20px;
        }

        .stat-box {
            background: #141417;
            border-radius: 20px;
            padding: 24px;
            border: 1px solid rgba(255,255,255,0.05);
            height: 100%;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        
        .stat-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px -5px rgba(0,0,0,0.05);
        }

        .points-badge {
            background: linear-gradient(135deg, #F969AA 0%, #D94589 50%, #BD2D6B 100%);
            color: white;
            padding: 8px 20px;
            border-radius: 30px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 15px rgba(217, 69, 137, 0.4);
            border: none;
        }

        .info-label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .info-value {
            font-size: 0.95rem;
            font-weight: 600;
            color: #f8fafc;
            word-break: break-all;
        }

        .btn-brand-pink {
            background: linear-gradient(135deg, #F969AA 0%, #D94589 50%, #BD2D6B 100%);
            color: white;
            border: none;
            box-shadow: 0 4px 15px rgba(217, 69, 137, 0.4);
            transition: all 0.3s ease;
        }

        .btn-brand-pink:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255, 45, 136, 0.5);
            color: white;
            filter: brightness(1.1);
        }

        .profile-header-card .form-control::placeholder {
            color: rgba(255, 255, 255, 0.65);
            opacity: 1;
        }

        .profile-header-card .form-control::-ms-input-placeholder {
            color: rgba(255, 255, 255, 0.65);
        }

        .profile-header-card .form-control:-ms-input-placeholder {
            color: rgba(255, 255, 255, 0.65);
        }

        @media (max-width: 991px) {
            .stat-box h3 { font-size: 1rem; }
            .stat-box .points-badge { font-size: 0.8rem; padding: 6px 12px; }
            .display-6 { font-size: 1.5rem !important; }
        }
</style>
</head>
<body style="background: #0a0a0b; color: #f8fafc;">

    <!-- Reusing Premium Header -->
    <header class="landing-header">
        <div class="nav-container">
            <a href="dashboard.php" class="brand-logo">
                <img src="../assets/images/logo.png" alt="Aalaya" style="height: 80px; width: auto; object-fit: contain;">
                <!--<h1>AALAYA</h1>-->
            </a>
            <div class="user-actions">
                <a href="dashboard.php" class="btn btn-sm btn-outline-secondary rounded-pill px-4 fw-bold" style="border:1px solid rgba(255,255,255,0.1); color: #e2e8f0;">
                    <i class="bi bi-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>
    </header>

    <main class="main-gallery">
        <div class="row g-4">
            
            <!-- Left Col: Profile & Info -->
            <div class="col-lg-4">
                <div class="profile-header-card mb-4">
                    <div class="profile-avatar-large">
                        <i class="bi bi-person"></i>
                    </div>
                    <h2 class="h3 fw-bold mb-1" style="word-break: break-word;"><?php echo htmlspecialchars($user['full_name']); ?></h2>
                    <p class="opacity-75 mb-4">Verified Investor</p>
                    
                    <div class="d-flex flex-column gap-3">
                        <div style="background: rgba(255,255,255,0.03); padding: 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                            <span class="d-block text-white-50 small text-uppercase fw-bold">Email</span>
                            <div id="emailDisplay">
                                <?php if (!empty($user['email'])): ?>
                                    <span class="d-block text-white fw-medium text-break"><?php echo htmlspecialchars($user['email']); ?></span>
                                    <button class="btn btn-sm btn-outline-light mt-2 rounded-pill px-3" onclick="showEmailEdit()">
                                        <i class="bi bi-pencil me-1"></i> Edit
                                    </button>
                                <?php else: ?>
                                    <span class="d-block text-warning small fw-bold mb-2"><i class="bi bi-exclamation-triangle me-1"></i> Email Not Added</span>
                                    <button class="btn btn-sm btn-brand-pink rounded-pill px-3" onclick="showEmailEdit()">
                                        <i class="bi bi-plus-lg me-1"></i> Add Email
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div id="emailEditForm" style="display: none;">
                                <input type="email" id="newEmail" class="form-control bg-dark border-secondary text-white mb-2" value="<?php echo htmlspecialchars($user['email']); ?>">
                                <div class="d-flex gap-2">
                                    <button class="btn btn-sm btn-primary rounded-pill px-3" onclick="saveEmail()">Save</button>
                                    <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="cancelEmailEdit()">Cancel</button>
                                </div>
                            </div>
                        </div>
                        <div style="background: rgba(255,255,255,0.03); padding: 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                            <span class="d-block text-white-50 small text-uppercase fw-bold">Phone</span>
                            <span class="d-block text-white fw-medium"><?php echo htmlspecialchars($user['phone']); ?></span>
                        </div>
                        <div style="background: rgba(255,255,255,0.03); padding: 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                            <span class="d-block text-white-50 small text-uppercase fw-bold">Password</span>
                            <div id="passwordDisplay">
                                <span class="d-block text-white fw-medium">••••••••</span>
                                <button class="btn btn-sm btn-outline-light mt-2 rounded-pill px-3" onclick="showPasswordEdit()">
                                    <i class="bi bi-shield-lock me-1"></i> Change Password
                                </button>
                            </div>
                            <div id="passwordEditForm" style="display: none;">
                                <input type="password" id="currentPassword" class="form-control bg-dark border-secondary text-white mb-2" placeholder="Current Password">
                                <input type="password" id="newPassword" class="form-control bg-dark border-secondary text-white mb-2" placeholder="New Password (min 6 chars)">
                                <input type="password" id="confirmPassword" class="form-control bg-dark border-secondary text-white mb-2" placeholder="Confirm New Password">
                                <div class="d-flex gap-2">
                                    <button class="btn btn-sm btn-primary rounded-pill px-3" onclick="savePassword()">Save</button>
                                    <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="cancelPasswordEdit()">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PAN Verification Section -->
                    <div class="mt-3">
                        <div style="background: rgba(255,255,255,0.03); padding: 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                            <span class="d-block text-white-50 small text-uppercase fw-bold mb-2">PAN Verification</span>

                            <?php if (!empty($user['pan_number']) && !empty($user['pan_verified']) && $user['pan_verified'] == 1): ?>
                                <!-- State 1: PAN Verified -->
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="text-white fw-medium"><?php echo substr($user['pan_number'], 0, 5) . '****' . substr($user['pan_number'], -1); ?></span>
                                    <span class="badge rounded-pill" style="background:rgba(34,197,94,0.15); color:#22c55e; font-size:0.72rem;">
                                        <i class="bi bi-check-circle-fill me-1"></i>Verified
                                    </span>
                                </div>

                            <?php elseif (!empty($user['pan_number'])): ?>
                                <!-- State 2: PAN entered but not verified -->
                                <div id="panVerifySection">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="text-white fw-medium"><?php echo htmlspecialchars($user['pan_number']); ?></span>
                                        <span class="badge rounded-pill" style="background:rgba(234,179,8,0.15); color:#facc15; font-size:0.72rem;">
                                            <i class="bi bi-exclamation-triangle-fill me-1"></i>Unverified
                                        </span>
                                    </div>
                                    <?php if (empty($user['dob'])): ?>
                                    <input type="text" id="panDobInput" class="form-control bg-dark border-secondary text-white mb-2" placeholder="Date of Birth (DD-MM-YYYY)" style="font-size:0.85rem;">
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-brand-pink rounded-pill px-3" onclick="verifyPan('<?php echo htmlspecialchars($user['pan_number']); ?>')">
                                        <i class="bi bi-shield-check me-1"></i> Verify PAN
                                    </button>
                                </div>
                                <div id="panVerifiedResult" style="display:none;">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-white fw-medium" id="panVerifiedNumber"></span>
                                        <span class="badge rounded-pill" style="background:rgba(34,197,94,0.15); color:#22c55e; font-size:0.72rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i>Verified
                                        </span>
                                    </div>
                                </div>

                            <?php else: ?>
                                <!-- State 3: No PAN -->
                                <div id="panAddSection">
                                    <p class="text-warning small mb-2"><i class="bi bi-exclamation-triangle me-1"></i>PAN not added</p>
                                    <input type="text" id="panInput" class="form-control bg-dark border-secondary text-white mb-2"
                                           placeholder="Enter PAN (e.g. ABCDE1234F)" maxlength="10"
                                           style="text-transform:uppercase; font-size:0.85rem;">
                                    <?php if (empty($user['dob'])): ?>
                                    <input type="text" id="panDobInput" class="form-control bg-dark border-secondary text-white mb-2" placeholder="Date of Birth (DD-MM-YYYY)" style="font-size:0.85rem;">
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-brand-pink rounded-pill px-3" onclick="addAndVerifyPan()">
                                        <i class="bi bi-plus-circle me-1"></i> Add & Verify PAN
                                    </button>
                                </div>
                                <div id="panVerifiedResult" style="display:none;">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-white fw-medium" id="panVerifiedNumber"></span>
                                        <span class="badge rounded-pill" style="background:rgba(34,197,94,0.15); color:#22c55e; font-size:0.72rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i>Verified
                                        </span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mt-4 pt-4 border-top border-white border-opacity-10">
                        <a href="../api/user/logout.php" class="btn btn-brand-pink w-100 rounded-pill fw-bold py-3">
                            <i class="bi bi-box-arrow-right"></i> Sign Out
                        </a>
                    </div>
                </div>
            </div>

            <?php /* Commission stats and investment history */ ?>
            <div class="col-lg-8">
                <!-- Points & Stats Row -->
                <div class="row g-4 mb-4">
                    <div class="col-md-4 text-center">
                        <div class="stat-box">
                            <div class="d-flex align-items-center justify-content-center mb-3">
                                <span class="points-badge">
                                    <i class="bi bi-gem"></i> <?php echo number_format($total_shares); ?> Shares
                                </span>
                            </div>
                            <h3 class="fw-bold text-white h5 mb-1">Earned Shares</h3>
                            <p class="text-white-50 small mb-0">From points + investment combined.</p>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="stat-box">
                            <div class="d-flex align-items-center justify-content-center mb-3">
                                <span class="points-badge">
                                    <i class="bi bi-star-fill"></i> <?php echo number_format($total_points); ?> Points
                                </span>
                            </div>
                            <h3 class="fw-bold text-white h5 mb-1">AALAYA POINTS</h3>
                            <p class="text-white-50 small mb-0">Total earned — never deducted.</p>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="stat-box d-flex flex-column align-items-center justify-content-center">
                            <h2 class="display-6 fw-bold mb-0 lotus-gradient-text" style="font-size: 1.8rem;">₹<?php echo number_format($total_investment); ?></h2>
                            <p class="text-white opacity-50 fw-bold mt-2 mb-0 small">Total Investment Volume</p>
                        </div>
                    </div>
                </div>

                <!-- Share Credit History -->
                <div class="card mt-5 border-0 shadow-lg rounded-4 overflow-hidden" style="background: #141417;">
                    <div class="card-header p-4 border-bottom border-white border-opacity-10 d-flex justify-content-between align-items-center flex-wrap gap-2" style="background: rgba(255,255,255,0.02);">
                        <h4 class="mb-0 fw-bold text-white">Share Credit History</h4>
                        <span class="badge rounded-pill px-3 py-2" style="background: rgba(217,69,137,0.15); color: #F969AA; font-weight: 700; font-size: 0.72rem;">
                            <i class="bi bi-gem me-1"></i><?php echo number_format($total_shares); ?> total
                        </span>
                    </div>

                    <!-- Progress toward the next share -->
                    <div class="p-4 border-bottom border-white border-opacity-10">
                        <div class="d-flex justify-content-between align-items-baseline mb-2 flex-wrap gap-2">
                            <span class="text-white-50" style="font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.06em; font-weight: 700;">Progress to next share</span>
                            <span class="text-white" style="font-size: 0.82rem; font-weight: 700;">
                                <?php echo number_format($toward_next, 0); ?> / <?php echo number_format($share_threshold, 0); ?>
                            </span>
                        </div>
                        <div style="height: 8px; background: rgba(255,255,255,0.06); border-radius: 100px; overflow: hidden;">
                            <div style="height: 100%; width: <?php echo round($next_pct, 2); ?>%; border-radius: 100px; background: linear-gradient(90deg, #F969AA, #BD2D6B); transition: width .6s cubic-bezier(.16,1,.3,1);"></div>
                        </div>
                        <p class="text-white-50 mb-0 mt-2" style="font-size: 0.76rem;">
                            <?php echo number_format($remaining_next, 0); ?> more needed &mdash; Aalaya Points and Investment Value count together.
                        </p>
                    </div>

                    <div class="p-4">
                        <?php if (!empty($share_credits)): ?>
                            <div class="table-responsive">
                                <table class="table table-dark table-borderless align-middle mb-0">
                                    <thead>
                                        <tr class="text-white-50" style="font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em;">
                                            <th>Date</th>
                                            <th>Shares</th>
                                            <th>Reason</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($share_credits as $sc): ?>
                                            <tr style="border-top: 1px solid rgba(255,255,255,0.05);">
                                                <td class="text-white-50" style="white-space: nowrap;">
                                                    <?php echo date('d M Y', strtotime($sc['created_at'])); ?>
                                                </td>
                                                <td>
                                                    <span class="fw-bold" style="color: #4ade80;">
                                                        +<?php echo number_format($sc['shares_added']); ?>
                                                    </span>
                                                </td>
                                                <td class="text-white-50" style="font-size: 0.85rem;">
                                                    <?php echo htmlspecialchars($sc['reason']); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-gem d-block mb-2" style="font-size: 2rem; color: rgba(249,105,170,0.35);"></i>
                                <p class="text-white-50 mb-0" style="font-size: 0.88rem;">No shares allocated yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Payment Invoices -->
                <div class="card mt-5 border-0 shadow-lg rounded-4 overflow-hidden" style="background: #141417;">
                    <div class="card-header p-4 border-bottom border-white border-opacity-10" style="background: rgba(255,255,255,0.02);">
                        <h4 class="mb-0 fw-bold text-white">Payment Invoices</h4>
                    </div>
                    <div class="p-4">
                        <?php if (!empty($invoices)): ?>
                            <div class="table-responsive">
                                <table class="table table-dark table-borderless align-middle mb-0">
                                    <thead>
                                        <tr class="text-white-50" style="font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em;">
                                            <th>Invoice</th>
                                            <th>Type</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($invoices as $invoice): ?>
                                            <?php
                                                $status = strtolower((string)($invoice['status'] ?? 'pending'));
                                                $badgeClass = 'bg-secondary';
                                                if ($status === 'paid') {
                                                    $badgeClass = 'bg-success';
                                                } elseif ($status === 'pending') {
                                                    $badgeClass = 'bg-warning text-dark';
                                                } elseif ($status === 'pending_verification') {
                                                    $badgeClass = 'bg-info text-dark';
                                                } elseif ($status === 'cancelled') {
                                                    $badgeClass = 'bg-danger';
                                                }
                                            ?>
                                            <tr style="border-top: 1px solid rgba(255,255,255,0.06);">
                                                <td class="fw-bold text-white">#INV-<?php echo (int)$invoice['id']; ?></td>
                                                <td class="text-white-50"><?php echo htmlspecialchars($invoice['description'] ?? 'Payment'); ?></td>
                                                <td class="fw-semibold text-white">₹<?php echo number_format((float)$invoice['amount'], 2); ?></td>
                                                <td>
                                                    <span class="badge rounded-pill <?php echo $badgeClass; ?>" style="font-size: 0.75rem;">
                                                        <?php echo ucwords(str_replace('_', ' ', $status)); ?>
                                                    </span>
                                                </td>
                                                <?php $shownDate = ($status === 'paid' && !empty($invoice['paid_at'])) ? $invoice['paid_at'] : ($invoice['created_at'] ?? null); ?>
                                                <td class="text-white-50" title="<?php echo $status === 'paid' ? 'Paid on' : 'Raised on'; ?>"><?php echo !empty($shownDate) ? date('d M Y', strtotime($shownDate)) : '-'; ?></td>
                                                <td class="text-end">
                                                    <?php if ($status === 'pending' || $status === 'pending_verification'): ?>
                                                        <a href="payment.php?invoice_id=<?php echo (int)$invoice['id']; ?>" class="btn btn-sm btn-outline-light rounded-pill px-3">
                                                            <?php echo $status === 'pending_verification' ? 'View Status' : 'Pay Now'; ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-white-50 small">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="mb-0 text-white-50">No payment invoices found.</p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- <div class="mt-4 text-center">
                    <p class="text-muted small">Need help? <a href="#" class="text-primary text-decoration-none fw-bold">Contact Support</a></p>
                </div> -->
            </div>
            </div>
            <?php /* END Commission stats */ ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="../assets/css/toast.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/toast.css'); ?>">
    <script src="../assets/js/toast.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/toast.js'); ?>"></script>
    <script>
        function showEmailEdit() {
            document.getElementById('emailDisplay').style.display = 'none';
            document.getElementById('emailEditForm').style.display = 'block';
        }

        function cancelEmailEdit() {
            document.getElementById('emailDisplay').style.display = 'block';
            document.getElementById('emailEditForm').style.display = 'none';
        }

        function showPasswordEdit() {
            document.getElementById('passwordDisplay').style.display = 'none';
            document.getElementById('passwordEditForm').style.display = 'block';
        }

        function cancelPasswordEdit() {
            document.getElementById('passwordDisplay').style.display = 'block';
            document.getElementById('passwordEditForm').style.display = 'none';
            document.getElementById('currentPassword').value = '';
            document.getElementById('newPassword').value = '';
            document.getElementById('confirmPassword').value = '';
        }

        async function saveEmail() {
            const newEmail = document.getElementById('newEmail').value.trim();
            if (!newEmail) {
                showToast.error('Please enter a valid email.');
                return;
            }

            try {
                const formData = new FormData();
                formData.append('email', newEmail);
                const response = await fetch('../api/user/update_email.php', { method: 'POST', body: formData });
                const result = await response.json();

                if (result.success) {
                    showToast.success(result.message);
                    // Update display
                    document.querySelector('#emailDisplay span').textContent = newEmail;
                    cancelEmailEdit();
                } else {
                    showToast.error(result.message);
                }
            } catch (err) {
                showToast.error('Failed to update email.');
            }
        }

        async function savePassword() {
            const currentPassword = document.getElementById('currentPassword').value;
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;

            if (!currentPassword || !newPassword || !confirmPassword) {
                showToast.error('Please fill all password fields.');
                return;
            }

            if (newPassword.length < 6) {
                showToast.error('New password must be at least 6 characters.');
                return;
            }

            if (newPassword !== confirmPassword) {
                showToast.error('New password and confirm password do not match.');
                return;
            }

            try {
                const formData = new FormData();
                formData.append('current_password', currentPassword);
                formData.append('new_password', newPassword);
                formData.append('confirm_password', confirmPassword);

                const response = await fetch('../api/user/change_password.php', { method: 'POST', body: formData });
                const result = await response.json();

                if (result.success) {
                    showToast.success(result.message);
                    cancelPasswordEdit();
                } else {
                    showToast.error(result.message || 'Failed to change password.');
                }
            } catch (err) {
                showToast.error('Failed to change password.');
            }
        }

        // ---- PAN Verification ----
        async function verifyPan(pan) {
            const dob = document.getElementById('panDobInput')?.value || '';
            await doPanVerify(pan, dob);
        }

        async function addAndVerifyPan() {
            const panEl = document.getElementById('panInput');
            const pan = (panEl?.value || '').toUpperCase().trim();
            if (!pan || !/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(pan)) {
                showToast.error('Enter a valid PAN (e.g. ABCDE1234F)');
                return;
            }
            const dob = document.getElementById('panDobInput')?.value || '';
            await doPanVerify(pan, dob);
        }

        async function doPanVerify(pan, dob) {
            const btns = document.querySelectorAll('[onclick*="verifyPan"], [onclick*="addAndVerifyPan"]');
            btns.forEach(b => { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Verifying...'; });

            try {
                const fd = new FormData();
                fd.append('pan', pan);
                if (dob) fd.append('dob', dob);
                const res = await fetch('../api/user/save_pan.php', { method: 'POST', body: fd });
                const result = await res.json();

                if (result.success) {
                    showToast.success(result.message);
                    const addSec = document.getElementById('panAddSection');
                    const verifySec = document.getElementById('panVerifySection');
                    const resultSec = document.getElementById('panVerifiedResult');
                    const numEl = document.getElementById('panVerifiedNumber');
                    if (addSec) addSec.style.display = 'none';
                    if (verifySec) verifySec.style.display = 'none';
                    if (resultSec) resultSec.style.display = 'block';
                    if (numEl) numEl.textContent = pan.substring(0,5) + '****' + pan.slice(-1);
                } else {
                    showToast.error(result.message);
                    btns.forEach(b => { b.disabled = false; b.innerHTML = '<i class="bi bi-shield-check me-1"></i> Verify PAN'; });
                }
            } catch (err) {
                showToast.error('Connection error. Please try again.');
                btns.forEach(b => { b.disabled = false; b.innerHTML = '<i class="bi bi-shield-check me-1"></i> Verify PAN'; });
            }
        }

        // PAN uppercase
        const panInp = document.getElementById('panInput');
        if (panInp) panInp.addEventListener('input', function() { this.value = this.value.toUpperCase(); });
    </script>
</body>
</html>
