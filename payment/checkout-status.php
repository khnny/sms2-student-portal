<?php
/**
 * JSON Status Proxy for live checkout polling (`GET /api/v1/me/payments/checkout/{ref}/status`).
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/modules/payment/client.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!portal_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session expired.']);
    exit;
}

$user = $_SESSION['user'] ?? [];
$ref = trim((string) ($_GET['ref'] ?? ''));
if ($ref === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Reference number is required.']);
    exit;
}

$res = pms_api('GET', 'me/payments/checkout/' . rawurlencode($ref) . '/status', $user, null, null, null, 10);
if (!$res['ok']) {
    http_response_code($res['status'] >= 400 ? $res['status'] : 503);
    echo json_encode(['ok' => false, 'error' => $res['error'] ?? 'Unable to check status.']);
    exit;
}

$status = strtolower((string) ($res['data']['payment_status'] ?? $res['data']['status'] ?? ''));
if ($status !== '' && $status !== 'pending') {
    unset($_SESSION['pms_qr_cache'][$ref]);
}

echo json_encode(['ok' => true, 'data' => $res['data']]);
