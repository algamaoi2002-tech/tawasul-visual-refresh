<?php
declare(strict_types=1);
require_once __DIR__ . '/paymob-config.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') {
    header('Location: /?checkout=returned#pricing', true, 303);
    exit;
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$secret = paymobConfig()['hmac_secret'] ?? '';
if ($secret === '') {
    http_response_code(503);
    exit;
}

$signature = $_GET['hmac'] ?? '';
$raw = file_get_contents('php://input', false, null, 0, 262145);
$body = is_string($raw) && strlen($raw) <= 262144 ? json_decode($raw, true) : null;
$transaction = $body['obj'] ?? null;
if (($body['type'] ?? null) !== 'TRANSACTION' || !is_array($transaction) ||
    !is_string($signature) || !preg_match('/^[a-f0-9]{128}$/iD', $signature)) {
    http_response_code(400);
    exit;
}

$paths = [
    'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
    'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
    'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
    'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
];
$data = '';
foreach ($paths as $path) {
    $value = $transaction;
    foreach (explode('.', $path) as $key) {
        $value = is_array($value) ? ($value[$key] ?? null) : null;
    }
    if (is_bool($value)) {
        $data .= $value ? 'true' : 'false';
    } elseif (is_scalar($value)) {
        $data .= (string) $value;
    }
}

if (!hash_equals(hash_hmac('sha512', $data, $secret), strtolower($signature))) {
    http_response_code(401);
    exit;
}

error_log('Paymob verified transaction ' . json_encode([
    'transactionId' => $transaction['id'] ?? null,
    'orderId' => $transaction['order']['id'] ?? null,
    'currency' => $transaction['currency'] ?? null,
    'amount' => $transaction['amount_cents'] ?? null,
    'success' => $transaction['success'] ?? null,
    'pending' => $transaction['pending'] ?? null,
    'refunded' => $transaction['is_refunded'] ?? null,
    'voided' => $transaction['is_voided'] ?? null,
]));
http_response_code(204);