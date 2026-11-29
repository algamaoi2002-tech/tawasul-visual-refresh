<?php
declare(strict_types=1);
require_once __DIR__ . '/paymob-config.php';

function reply(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

header('Cache-Control: no-store');
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') {
    $config = paymobConfig();
    $ready = function_exists('curl_init') && !empty($config['secret_key']) &&
        !empty($config['public_key']) && !empty($config['hmac_secret']);
    foreach (['card_integration_id', 'silver_plan_id', 'gold_plan_id', 'diamond_plan_id'] as $key) {
        $ready = $ready && filter_var($config[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }
    reply(200, ['available' => $ready]);
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    reply(405, ['error' => 'Method not allowed']);
}

$plans = [
    'silver' => ['الباقة الفضية', 199900, 'silver_plan_id'],
    'gold' => ['الباقة الذهبية', 279900, 'gold_plan_id'],
    'diamond' => ['الباقة الماسية', 359900, 'diamond_plan_id'],
];
$raw = file_get_contents('php://input', false, null, 0, 8193);
if ($raw === false || strlen($raw) > 8192) {
    reply(413, ['error' => 'بيانات الطلب أكبر من الحد المسموح.']);
}
$body = json_decode($raw, true);
$plan = $body['plan'] ?? null;
if (!is_string($plan) || !isset($plans[$plan]) || ($body['consent'] ?? null) !== true) {
    reply(400, ['error' => 'اختر الباقة ووافق على التجديد التلقائي.']);
}

$billing = [];
foreach (['first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'email', 'phone_number' => 'phone'] as $field => $input) {
    $value = $body[$input] ?? '';
    $billing[$field] = is_string($value) ? trim($value) : '';
}
$billing['phone_number'] = str_replace([' ', '(', ')', '-'], '', $billing['phone_number']);
$billing['country'] = 'SA';
if ($billing['first_name'] === '' || $billing['last_name'] === '' ||
    strlen($billing['first_name']) > 320 || strlen($billing['last_name']) > 320 ||
    strlen($billing['email']) > 254 || !filter_var($billing['email'], FILTER_VALIDATE_EMAIL) ||
    !preg_match('/^\+[1-9][0-9]{7,14}$/D', $billing['phone_number'])) {
    reply(400, ['error' => 'تحقق من الاسم والبريد والجوال مع رمز الدولة.']);
}

[$name, $amount, $planKey] = $plans[$plan];
$config = paymobConfig();
$planId = filter_var($config[$planKey] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$integration = filter_var($config['card_integration_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$secret = $config['secret_key'] ?? '';
$public = $config['public_key'] ?? '';
if (!$planId || !$integration || !$secret || !$public || empty($config['hmac_secret']) || !function_exists('curl_init')) {
    reply(503, ['error' => 'الدفع الإلكتروني غير متاح حالياً.']);
}

$paymentMethods = [$integration];
$applePayIntegration = filter_var($config['apple_pay_integration_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($applePayIntegration && $applePayIntegration !== $integration) {
    $paymentMethods[] = $applePayIntegration;
}

$origin = $config['site_origin'] ?? 'https://tawasul-digital.com';
$callback = rtrim($origin, '/') . '/api/paymob-callback.php';
$reference = 'tawasul-' . $plan . '-' . bin2hex(random_bytes(16));
$request = [
    'amount' => $amount,
    'currency' => 'SAR',
    'payment_methods' => $paymentMethods,
    'subscription_plan_id' => $planId,
    'items' => [['name' => $name, 'amount' => $amount, 'quantity' => 1, 'description' => 'اشتراك كل 30 يوماً']],
    'billing_data' => $billing,
    'special_reference' => $reference,
    'expiration' => 900,
    'notification_url' => $callback,
    'redirection_url' => $callback,
];
$gateway = 'https://ksa.paymob.com';
$curl = curl_init($gateway . '/v1/intention/');
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Authorization: Token ' . $secret, 'Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($request, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 12,
]);
$result = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
$transportError = curl_errno($curl);
$checkout = is_string($result) ? json_decode($result, true) : null;
$token = $checkout['client_secret'] ?? '';
if ($status < 200 || $status >= 300 || !is_string($token) || $token === '') {
    error_log("Paymob intention failed: reference=$reference status=$status transport=$transportError");
    reply(502, ['error' => 'تعذر فتح صفحة الدفع. حاول مجدداً لاحقاً.']);
}

reply(200, ['checkoutUrl' => $gateway . '/unifiedcheckout/?' . http_build_query([
    'publicKey' => $public, 'clientSecret' => $token,
], '', '&', PHP_QUERY_RFC3986)]);