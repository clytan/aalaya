<?php
class CashfreeService {
    private $verificationKeys = [];
    private $paymentKeys = [];
    private $verificationEnv;
    private $paymentEnv;
    private $verificationBaseUrl;
    private $paymentBaseUrl;

    public function __construct() {
        // Load from config file (Prioritize config.ini)
        $configPath = __DIR__ . '/../../config/config.prod.ini';
        if (file_exists(__DIR__ . '/../../config/config.ini')) {
            $configPath = __DIR__ . '/../../config/config.ini';
        }

        if (file_exists($configPath)) {
            $config = parse_ini_file($configPath, true);
            
            $this->verificationKeys = [
                'id' => $config['cashfree']['verification_client_id'] ?? '',
                'secret' => $config['cashfree']['verification_client_secret'] ?? ''
            ];
            $this->paymentKeys = [
                'id' => $config['cashfree']['payment_client_id'] ?? '',
                'secret' => $config['cashfree']['payment_client_secret'] ?? ''
            ];
            
            // Allow global mode or service-specific modes
            $globalEnv = $config['cashfree']['mode'] ?? 'TEST';
            $this->verificationEnv = $config['cashfree']['verification_mode'] ?? $globalEnv;
            $this->paymentEnv = $config['cashfree']['payment_mode'] ?? $globalEnv;
        } else {
            // Fallback
            $this->verificationEnv = 'TEST';
            $this->paymentEnv = 'TEST';
        }

        $this->verificationBaseUrl = ($this->verificationEnv === 'PROD') 
            ? 'https://api.cashfree.com' 
            : 'https://sandbox.cashfree.com';
            
        $this->paymentBaseUrl = ($this->paymentEnv === 'PROD') 
            ? 'https://api.cashfree.com' 
            : 'https://sandbox.cashfree.com';
    }

    /**
     * Create Digilocker Verification URL
     * @param string $verificationId
     * @return array
     */
    public function createDigilockerUrl($verificationId, $redirectUrl) {
        $url = $this->verificationBaseUrl . '/verification/digilocker';
        
        $data = [
            'verification_id' => $verificationId,
            'document_requested' => ['AADHAAR', 'PAN'],
            'redirect_url' => $redirectUrl,
            'user_flow' => 'signup'
        ];

        return $this->makeRequest($url, $data, 'POST', 'VERIFICATION');
    }

    /**
      * Get Document from Digilocker
     * @param string $verificationId
     * @param string $docType (AADHAAR or PAN)
     * @return array
     */
    public function getDigilockerDocument($verificationId, $docType = 'AADHAAR') {
        $url = $this->verificationBaseUrl . '/verification/digilocker/document/' . $docType . '?verification_id=' . $verificationId;
        
        return $this->makeRequest($url, null, 'GET', 'VERIFICATION');
    }

    /**
     * Create Payment Order
     * @param string $orderId
     * @param float $amount
     * @param string $customerId
     * @param string $customerPhone
     * @param string $customerEmail
     * @param string $returnUrl
     * @return array
     */
    public function createOrder($orderId, $amount, $customerId, $customerPhone, $customerEmail, $returnUrl) {
        $url = $this->paymentBaseUrl . '/pg/orders';
        
        // Build notify_url for server-to-server webhook (must be HTTPS for Cashfree)
        $notifyUrl = '';
        $configPath = __DIR__ . '/../../config/config.prod.ini';
        if (file_exists(__DIR__ . '/../../config/config.ini')) {
            $configPath = __DIR__ . '/../../config/config.ini';
        }
        if (file_exists($configPath)) {
            $config = parse_ini_file($configPath, true);
            $baseUrl = rtrim($config['paths']['base_url'] ?? '', '/');
            if ($baseUrl) {
                // Cashfree requires HTTPS for notify_url — convert http to https
                $baseUrl = str_replace('http://', 'https://', $baseUrl);
                $notifyUrl = $baseUrl . '/api/payment/cashfree_webhook.php';
            }
        }

        $data = [
            'order_id' => $orderId,
            'order_amount' => $amount,
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id' => $customerId,
                'customer_phone' => $customerPhone,
                'customer_email' => $customerEmail
            ],
            'order_meta' => [
                'return_url' => $returnUrl
            ]
        ];

        // Add webhook notify_url if configured
        if ($notifyUrl) {
            $data['order_meta']['notify_url'] = $notifyUrl;
        }

        return $this->makeRequest($url, $data, 'POST', 'PAYMENT', '2022-09-01');
    }

    /**
     * Get Order Status from Cashfree
     * @param string $orderId
     * @return array
     */
    public function getOrderStatus($orderId) {
        $url = $this->paymentBaseUrl . '/pg/orders/' . $orderId;
        return $this->makeRequest($url, null, 'GET', 'PAYMENT', '2022-09-01');
    }

    private function makeRequest($url, $data, $method = 'POST', $type = 'VERIFICATION', $apiVersion = null) {
        $keys = ($type === 'PAYMENT') ? $this->paymentKeys : $this->verificationKeys;
        
        $headers = [
            'Content-Type: application/json',
            'x-client-id: ' . $keys['id'],
            'x-client-secret: ' . $keys['secret']
        ];
        
        if ($apiVersion) {
            $headers[] = 'x-api-version: ' . $apiVersion;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        } else {
            curl_setopt($ch, CURLOPT_HTTPGET, 1);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // Give up on an unresponsive gateway instead of leaving the customer waiting.
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        
        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            return ['status' => 'ERROR', 'message' => $err];
        }

        return json_decode($response, true);
    }
}
?>
