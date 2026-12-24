<?php
$url = 'https://xweqtqlfvwihoesqimwu.supabase.co';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15
]);
$response = curl_exec($ch);
echo "HTTP: " . curl_getinfo($ch, CURLINFO_HTTP_CODE) . PHP_EOL;
echo "cURL error: " . (curl_error($ch) ?: 'none') . PHP_EOL;
curl_close($ch);
?>
