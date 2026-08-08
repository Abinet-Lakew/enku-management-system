<?php
// test_api.php - Simple Chapa API test
$secret_key = 'CHASECK_TEST-i3AVI4Y5muwJlG3CH6RS0OMmIl411uGb';

echo "<h2>Testing Chapa API Connection</h2>";

// Test 1: Check if we can make a simple HTTP request
echo "<h3>Test 1: Basic HTTP Request</h3>";
$url = 'https://api.chapa.co/v1/transaction/initialize';
$ch = curl_init($url);

$headers = [
    'Authorization: Bearer ' . $secret_key,
    'Content-Type: application/json',
    'Accept: application/json'
];

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => $headers
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: " . $http_code . "<br>";
echo "Response: " . htmlspecialchars($response) . "<br>";
if ($error) {
    echo "cURL Error: " . $error . "<br>";
}

// Test 2: Try a minimal request
echo "<h3>Test 2: Minimal Request</h3>";
$url = 'https://api.chapa.co/v1/transaction/initialize';
$ch = curl_init($url);

$payload = json_encode([
    'amount' => '100',
    'currency' => 'ETB',
    'email' => 'test@example.com',
    'first_name' => 'Test',
    'last_name' => 'User',
    'tx_ref' => 'test-' . time(),
    'callback_url' => 'http://localhost/test_callback',
    'return_url' => 'http://localhost/test_return'
]);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => $headers
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: " . $http_code . "<br>";
echo "Response: " . htmlspecialchars($response) . "<br>";

// Decode and display nicely
$decoded = json_decode($response, true);
echo "<pre>" . print_r($decoded, true) . "</pre>";

// Test 3: Check server capabilities
echo "<h3>Test 3: Server Capabilities</h3>";
echo "PHP Version: " . phpversion() . "<br>";
echo "cURL enabled: " . (function_exists('curl_version') ? 'Yes' : 'No') . "<br>";
if (function_exists('curl_version')) {
    $curl_info = curl_version();
    echo "cURL Version: " . $curl_info['version'] . "<br>";
    echo "SSL Version: " . $curl_info['ssl_version'] . "<br>";
}
echo "allow_url_fopen: " . (ini_get('allow_url_fopen') ? 'On' : 'Off') . "<br>";
?>