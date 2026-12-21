<?php
require_once '../includes/user_auth.php';
$pdo = getDB();

$invoice_id = $_GET['invoice_id'] ?? 0;
// Fetch Invoice - Allow both pending and pending_verification
$stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ? AND user_id = ? AND status IN ('pending', 'pending_verification')");
$stmt->execute([$invoice_id, $_SESSION['user_id']]);
$invoice = $stmt->fetch();

if (!$invoice) {
    header("Location: dashboard.php");
    exit;
}

$is_gateway_registration_flow = true;
$show_gateway_payment = true;
$show_manual_payment = true;

// Load Cashfree Mode
$config = parse_ini_file('../config/config.ini', true);
$cashfree_mode = strtolower($config['cashfree']['payment_mode'] ?? ($config['cashfree']['mode'] ?? 'test'));
// Cashfree SDK expects 'sandbox' or 'production'
$sdk_mode = ($cashfree_mode === 'prod' || $cashfree_mode === 'production') ? 'production' : 'sandbox';
?>
<?php require_once __DIR__ . '/../includes/business.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Payment | Aalaya</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Favicon -->
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/icons/favicon-32x32.png">
    <link rel="apple-touch-icon" href="../assets/icons/apple-touch-icon.png">
    <style>
        .payment-card {
            max-width: 390px;
            width: 100%;
            border-radius: 12px;
        }

        @media (max-width: 576px) {
            .payment-card {
                max-width: 360px;
                padding: 14px !important;
            }

            .payment-card h3 {
                font-size: 1.55rem;
                margin-bottom: 0.25rem;
            }

            .payment-card .fs-4 {
                font-size: 1.8rem !important;
            }

            .payment-card .form-control-lg,
            .payment-card .form-control,
            .payment-card .btn {
                padding-top: 0.6rem !important;
                padding-bottom: 0.6rem !important;
                font-size: 1rem !important;
            }

            .payment-card .mb-4 {
                margin-bottom: 0.9rem !important;
            }

            .payment-card .mb-3 {
                margin-bottom: 0.7rem !important;
            }

            .payment-card .p-3 {
                padding: 0.8rem !important;
            }
        }
    </style>
</head>
<body class="bg-light d-flex align-items-start justify-content-center" style="min-height: 100dvh; height: auto; overflow-x: hidden; overflow-y: auto; padding: 14px 0;">

    <div class="card shadow-lg p-4 payment-card">
        <div class="text-center mb-4">
            <h3 class="text-primary fw-bold">Registration Fee</h3>
            <p class="text-muted">Complete your payment to activate your account.</p>
        </div>

        <div class="mb-4 p-3 bg-white border rounded">
            <div class="d-flex justify-content-between align-items-center">
                <span class="text-dark fw-bold">Total Payable</span>
                <span class="fs-4 fw-bold text-primary">₹<?php echo number_format($invoice['amount'], 2); ?></span>
            </div>
        </div>

        <div id="paymentArea" <?php echo $invoice['status'] === 'pending_verification' ? 'style="display:none;"' : ''; ?>>
            <?php if (!empty($invoice['admin_comment']) && $invoice['status'] === 'pending'): ?>
                <div class="alert alert-danger mb-4" role="alert">
                    <h6 class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Payment Rejected</h6>
                    <p class="mb-0 small"><?php echo htmlspecialchars($invoice['admin_comment']); ?></p>
                </div>
            <?php endif; ?>
            <div id="gatewayNotice" class="alert alert-warning mb-3" role="alert" style="display:none;"></div>
            <?php if ($show_manual_payment): ?>
                <div class="p-3 border rounded bg-white mb-3">
                    <div class="text-center mb-3">
                        <div class="fw-bold mb-1">Pay via UPI (Manual)</div>
                        <div class="text-muted small">Scan the QR and transfer the exact amount.</div>
                        <img src="../assets/images/qr_payment.png" alt="UPI QR" class="img-fluid border rounded mt-2" style="max-width: 220px;">
                    </div>
                    <form id="manualPaymentForm" enctype="multipart/form-data">
                        <input type="hidden" name="invoice_id" value="<?php echo (int)$invoice_id; ?>">
                        <div class="mb-3">
                            <label class="form-label fw-bold">UTR / Reference ID <span class="text-danger">*</span></label>
                            <input type="text" name="utr_id" class="form-control" required maxlength="100" placeholder="Enter UTR or reference number">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Payment Screenshot (optional)</label>
                            <input type="file" name="payment_screenshot" id="screenshotInput" class="form-control" accept="image/png, image/jpeg">
                            <small class="text-muted">JPG or PNG. Max 5 MB recommended.</small>
                        </div>
                        <div id="previewContainer" class="mb-3" style="display:none;">
                            <img id="screenshotPreview" class="img-fluid rounded border" style="max-height: 220px; object-fit: contain;" alt="Payment screenshot preview">
                        </div>
                        <button type="submit" id="submitBtn" class="btn btn-primary w-100 fw-bold">Submit for Verification</button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($show_gateway_payment): ?>
                <?php if ($show_manual_payment): ?>
                    <div id="gatewayDivider" class="text-center text-muted small mb-3">or</div>
                <?php endif; ?>
                <div class="mb-2" id="gatewaySection">
                    <button type="button" id="payGatewayBtn" class="btn btn-success w-100 py-3 fw-bold fs-6 shadow-sm">
                        <i class="bi bi-credit-card-2-front me-2"></i> Pay Online (UPI / Card / Net Banking)
                    </button>
                    <div class="text-center text-muted small mt-2">Secure payment by Cashfree. Your account is activated automatically.</div>
                </div>
            <?php endif; ?>
        </div>
        
        <div id="statusArea" <?php echo $invoice['status'] === 'pending_verification' ? '' : 'style="display:none;"'; ?> class="text-center py-4">
            <div class="mb-3">
                <i class="bi bi-clock-history text-warning" style="font-size: 3rem;"></i>
            </div>
            <h4 class="fw-bold">Verification Pending</h4>
            <p class="text-muted">Your payment details have been submitted. Admin will verify your transaction shortly (usually within 2-4 hours).</p>
            <a href="dashboard.php" class="btn btn-outline-primary mt-3">Back to Dashboard</a>
        </div>

        <div id="errorMsg" class="text-danger mt-3 text-center" style="display:none;"></div>
        <div class="text-center text-muted small mt-3"><?php echo businessLegalLine(); ?></div>
    </div>

    <!-- async: a slow or blocked Cashfree script must never hold up the manual form -->
    <script async src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
    <script>
        const errorMsg = document.getElementById('errorMsg');

        // Safety: if cached/duplicated DOM appears, keep only first payment card
        const directCards = document.querySelectorAll('body > .card');
        if (directCards.length > 1) {
            directCards.forEach((card, index) => {
                if (index > 0) card.remove();
            });
        }

        // Image Preview Logic
        const screenshotInput = document.getElementById('screenshotInput');
        if (screenshotInput) {
            screenshotInput.addEventListener('change', function(e) {
                const preview = document.getElementById('screenshotPreview');
                const container = document.getElementById('previewContainer');
                const file = e.target.files[0];
                
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(event) {
                        preview.src = event.target.result;
                        container.style.display = 'block';
                    }
                    reader.readAsDataURL(file);
                } else {
                    container.style.display = 'none';
                }
            });
        }

        const manualPaymentForm = document.getElementById('manualPaymentForm');
        if (manualPaymentForm) {
            manualPaymentForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const btn = document.getElementById('submitBtn');
                
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Submitting...';
                errorMsg.style.display = 'none';

                try {
                    const formData = new FormData(this);
                    const response = await fetch('../api/payment/submit_manual_payment.php', {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();

                    if (result.success) {
                        document.getElementById('paymentArea').style.display = 'none';
                        document.getElementById('statusArea').style.display = 'block';
                    } else {
                        errorMsg.innerText = result.message || 'Submission failed.';
                        errorMsg.style.display = 'block';
                        btn.disabled = false;
                        btn.innerHTML = 'Submit for Verification';
                    }
                } catch (error) {
                    console.error(error);
                    errorMsg.innerText = 'Connection Error.';
                    errorMsg.style.display = 'block';
                    btn.disabled = false;
                    btn.innerHTML = 'Submit for Verification';
                }
            });
        }

        // Online payment is not working: hide it and take the user to the manual form.
        // Reloading the page offers online payment again.
        function useManualPayment() {
            if (!manualPaymentForm) {
                errorMsg.innerText = 'Online payment is not available right now. Please try again later.';
                errorMsg.style.display = 'block';
                return;
            }
            ['gatewaySection', 'gatewayDivider'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) el.style.display = 'none';
            });
            const notice = document.getElementById('gatewayNotice');
            notice.innerText = 'Online payment is not available right now. Please pay using the QR code below, then enter your UTR / Reference ID. If money was already taken from your account, do not pay again. Contact us on 9902766999.';
            notice.style.display = 'block';
            notice.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        const payGatewayBtn = document.getElementById('payGatewayBtn');
        if (payGatewayBtn) {
            payGatewayBtn.addEventListener('click', async function () {
            const btn = this;
            const originalHtml = btn.innerHTML;
            errorMsg.style.display = 'none';
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Connecting...';

            try {
                const formData = new FormData();
                formData.append('invoice_id', '<?php echo (int)$invoice_id; ?>');

                const response = await fetch('../api/payment/init_payment.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();

                if (result.success && result.payment_link) {
                    window.location.href = result.payment_link;
                    return;
                }

                if (result.success && result.payment_session_id) {
                    if (!window.Cashfree) {
                        useManualPayment();
                        return;
                    }
                    const cashfree = window.Cashfree({ mode: "<?php echo $sdk_mode; ?>" });

                    const checkoutOptions = {
                        paymentSessionId: result.payment_session_id,
                        redirectTarget: '_self'
                    };

                    const checkoutResult = await cashfree.checkout(checkoutOptions);
                    if (checkoutResult && checkoutResult.error) {
                        useManualPayment();
                    }
                } else if (result.use_manual) {
                    useManualPayment();
                } else {
                    errorMsg.innerText = result.message || 'Unable to initiate gateway payment.';
                    errorMsg.style.display = 'block';
                }
            } catch (error) {
                useManualPayment();
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
            });
        }
    </script>
</body>
</html>
