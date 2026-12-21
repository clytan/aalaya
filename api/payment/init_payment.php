<?php
header('Content-Type: application/json');
require_once '../../includes/session.php';
require_once '../../includes/db.php';
require_once '../services/CashfreeService.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = getDB();
$invoice_id = (int) ($_POST['invoice_id'] ?? 0);
$user_id = $_SESSION['user_id'];

// Validate Invoice
$stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ? AND user_id = ? AND status='pending'");
$stmt->execute([$invoice_id, $user_id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    echo json_encode(['success' => false, 'message' => 'Invalid or already paid invoice.']);
    exit;
}

// Get User (Phone check)
$stmt = $pdo->prepare("SELECT phone, full_name, email FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$phone = !empty($user['phone']) ? $user['phone'] : '9999999999'; // Fallback if missing

// Generate Order
$orderId = 'ORD_' . $invoice_id . '_' . time();
$amount = floatval($invoice['amount']);

// Use PROTOCOL detection or hardcode for dev
$baseUrl = rtrim((isset($_SERVER['HTTPS']) ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . dirname(dirname(dirname($_SERVER['PHP_SELF']))), '/');
$returnUrl = $baseUrl . '/user/payment_callback.php?order_id={order_id}&invoice_id=' . $invoice_id;

$email = !empty($user['email']) ? $user['email'] : 'support@aalaya.info'; // Fallback if missing

$service = new CashfreeService();

// If an earlier attempt was in fact paid (the browser closed before returning
// here), confirm that order instead of charging the user a second time.
$previousOrder = (string) ($invoice['payment_id'] ?? '');
if (strpos($previousOrder, 'ORD_' . $invoice_id . '_') === 0) {
    $previous = $service->getOrderStatus($previousOrder);
    if (strtoupper($previous['order_status'] ?? '') === 'PAID') {
        echo json_encode([
            'success'      => true,
            'payment_link' => $baseUrl . '/user/payment_callback.php?order_id=' . urlencode($previousOrder) . '&invoice_id=' . $invoice_id,
        ]);
        exit;
    }
}

$result = $service->createOrder($orderId, $amount, 'CUST_' . $user_id, $phone, $email, $returnUrl);

if (isset($result['payment_session_id'])) {
    // Save the order ID immediately so we can reconcile later even if callback never fires
    $updateStmt = $pdo->prepare("UPDATE invoices SET payment_id = ?, payment_method = 'cashfree', updated_at = NOW() WHERE id = ? AND status = 'pending'");
    $updateStmt->execute([$orderId, $invoice_id]);

    echo json_encode(['success' => true, 'payment_session_id' => $result['payment_session_id']]);
} elseif (isset($result['payment_link'])) {
    // Fallback if older API used
    echo json_encode(['success' => true, 'payment_link' => $result['payment_link']]);
} else {
    // The gateway's own reason goes to the server log, not to the customer.
    error_log("Cashfree order $orderId failed: " . json_encode($result));
    // use_manual tells the payment page to move the customer to the manual form.
    echo json_encode(['success' => false, 'use_manual' => true, 'message' => 'Online payment is not available right now. Please pay by UPI using the QR code above.']);
}
?>
