<?php
require_once __DIR__ . '/config.php';

header('Content-Type: text/plain');

$url = rtrim(SUPABASE_URL, '/') . '/auth/v1/settings';

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'apikey: ' . SUPABASE_PUBLISHABLE_KEY,
        'Accept: application/json'
    ]
]);

$response = curl_exec($ch);

echo "HTTP: " . curl_getinfo($ch, CURLINFO_HTTP_CODE) . PHP_EOL;
echo "Connection error: " . (curl_error($ch) ?: 'NONE') . PHP_EOL;

if ($response !== false) {
    $data = json_decode($response, true);

    if (is_array($data)) {
        echo "Signup disabled: " . ($data['disable_signup'] ?? 'unknown') . PHP_EOL;
        echo "Email confirmation: " . ($data['mailer_autoconfirm'] ?? 'unknown') . PHP_EOL;
    } else {
        echo "Response: " . $response . PHP_EOL;
    }
}

curl_close($ch);
?>