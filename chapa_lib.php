<?php
header("ngrok-skip-browser-warning: true");
class Chapa {
    private $secretKey;
    private $baseUrl = 'https://api.chapa.co/v1';
    
    public function __construct($secretKey) {
        $this->secretKey = $secretKey;
    }
    
    /**
     * Initialize payment with detailed error handling
     */
    public function initialize($data) {
        $url = $this->baseUrl . '/transaction/initialize';
        
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ];
        
        // Prepare payload
        $payload = [
            'amount' => strval($data['amount']), // Ensure it's string
            'currency' => 'ETB',
            'email' => $data['email'],
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'tx_ref' => $data['tx_ref'],
            'callback_url' => $data['callback_url'],
            'return_url' => $data['return_url'],
            'customization' => [
                'title' => $data['customization']['title'],
                'description' => $data['customization']['description']
            ]
        ];
        
        // Add meta data if exists
        if (isset($data['meta'])) {
            $payload['meta'] = $data['meta'];
        }
        
        // For debugging
        error_log("Chapa Request URL: " . $url);
        error_log("Chapa Request Payload: " . json_encode($payload));
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ]);
        
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        curl_close($ch);
        
        // Log the response for debugging
        error_log("Chapa Response HTTP Code: " . $httpCode);
        error_log("Chapa Raw Response: " . $response);
        error_log("CURL Error: " . $curlError);
        
        if ($curlError) {
            return [
                'status' => 'error',
                'message' => 'Connection error: ' . $curlError,
                'http_code' => $httpCode
            ];
        }
        
        if (!$response) {
            return [
                'status' => 'error',
                'message' => 'Empty response from payment gateway',
                'http_code' => $httpCode
            ];
        }
        
        $result = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'status' => 'error',
                'message' => 'Invalid JSON response from payment gateway',
                'http_code' => $httpCode,
                'raw_response' => $response
            ];
        }
        
        // Log the decoded response
        error_log("Chapa Decoded Response: " . print_r($result, true));
        
        if ($httpCode === 200 || $httpCode === 201) {
            if (isset($result['status']) && $result['status'] === 'success') {
                return [
                    'status' => 'success',
                    'message' => 'Payment initialized successfully',
                    'data' => $result['data'] ?? []
                ];
            } elseif (isset($result['status']) && $result['status'] === 'pending') {
                // Sometimes Chapa returns 'pending' status with checkout URL
                if (isset($result['data']['checkout_url'])) {
                    return [
                        'status' => 'success',
                        'message' => 'Payment initialized successfully',
                        'data' => $result['data']
                    ];
                }
            }
        }
        
        // Handle error response
        $errorMsg = 'Payment initialization failed. ';
        if (isset($result['message'])) {
            if (is_array($result['message'])) {
                $errorMsg .= implode(', ', $result['message']);
            } else {
                $errorMsg .= $result['message'];
            }
        } elseif (isset($result['errors']) && is_array($result['errors'])) {
            $errorMsg .= 'Errors: ' . json_encode($result['errors']);
        } elseif (isset($result['data']['message'])) {
            $errorMsg .= $result['data']['message'];
        } else {
            $errorMsg .= 'HTTP Code: ' . $httpCode;
        }
        
        return [
            'status' => 'error',
            'message' => $errorMsg,
            'response' => $result,
            'http_code' => $httpCode
        ];
    }
    
    /**
     * Verify payment
     */
    public function verify($transactionRef) {
        $url = $this->baseUrl . '/transaction/verify/' . urlencode($transactionRef);
        
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Accept: application/json'
        ];
        
        error_log("Chapa Verify URL: " . $url);
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        curl_close($ch);
        
        error_log("Chapa Verify Response HTTP Code: " . $httpCode);
        error_log("Chapa Verify Response: " . $response);
        
        if ($error) {
            return [
                'status' => 'error',
                'message' => 'CURL Error: ' . $error
            ];
        }
        
        $result = json_decode($response, true);
        
        if ($httpCode === 200 && isset($result['status']) && $result['status'] === 'success') {
            return [
                'status' => 'success',
                'message' => 'Payment verified successfully',
                'data' => $result['data']
            ];
        } else {
            $errorMsg = 'Failed to verify payment. ';
            if (isset($result['message'])) {
                if (is_array($result['message'])) {
                    $errorMsg .= implode(', ', $result['message']);
                } else {
                    $errorMsg .= $result['message'];
                }
            } else {
                $errorMsg .= 'HTTP Code: ' . $httpCode;
            }
            
            return [
                'status' => 'error',
                'message' => $errorMsg,
                'data' => $result
            ];
        }
    }
    
    /**
     * Simple test to check if API is accessible
     */
    public function testConnection() {
        $url = $this->baseUrl . '/transaction/verify/test';
        
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Accept: application/json'
        ];
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return $httpCode === 200;
    }
}
?>