<?php

set_time_limit(60);
$DATA = __DIR__ . '/data';
@mkdir($DATA, 0775, true);
$jread = fn (string $f): array => is_file($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];

const RELAY = 'https://y9yrsygcg6.execute-api.us-east-1.amazonaws.com/s/s';
const UA = 'WhatsApp/999999999999999999999999999999999.999999999999999999999999999999999.999999999999999999999999999999999.999999999999999999999999999999999 Android/13 Device/Google-Pixel_5';

header('Content-Type: application/json; charset=utf-8');
$enc = $_GET['enc'] ?? ($_GET['ENC'] ?? null);
if (!$enc) { echo json_encode(['error' => 'no_enc_param']); exit; }

$url = RELAY . '?_=' . rawurlencode('/v2/exist') . '&ENC=' . rawurlencode($enc);
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_USERAGENT      => UA,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_HTTPHEADER     => [
        'X-Forwarded-Host: v.whatsapp.net',
        'WaMsysRequest: 1',
        'request_token: capp-' . bin2hex(random_bytes(6)),
    ],
]);
$body = curl_exec($ch);
$err  = curl_error($ch);
curl_close($ch);
if ($body === false) { echo json_encode(['error'=>'curl','detail'=>$err]); exit; }
$j = json_decode($body, true);
if (!is_array($j)) { echo json_encode(['error'=>'non_json','raw'=>trim($body)]); exit; }
echo json_encode(['http'=>200,'data'=>$j], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
