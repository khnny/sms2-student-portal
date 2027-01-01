<?php
/**
 * JSON Status Proxy for live checkout polling (`GET /api/v1/me/payments/checkout/{ref}/status`).
 *
 * Releases the PHP session lock before calling PMS so other student tabs and Cancel actions
 * never queue behind a slow poll, caches Pending status briefly (3s) per student to stay well
 * below PMS gateway rate limits (300/min client, 60/min student), and reopens the session
 * strictly to clear cached QR images on terminal payment states.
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
$hasCachedQr = isset($_SESSION['pms_qr_cache'][$ref]);

// Release PHP session lock immediately before DB/HTTP work (Comment #5)
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($ref === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Reference number is required.']);
    exit;
}

$cacheKey = 'pms:status:' . $ref;
$force = !empty($_GET['force']);

// Short 3-second server-side status cache for Pending intents (Comment #7)
if (!$force && function_exists('portal_cache_get')) {
    $cached = portal_cache_get($cacheKey);
    if (is_array($cached) && is_array($cached['data'] ?? null) && (time() - (int) ($cached['at'] ?? 0)) < 3) {
        $cachedStatus = strtolower((string) ($cached['data']['payment_status'] ?? $cached['data']['status'] ?? ''));
        if ($cachedStatus === 'pending') {
            echo json_encode(['ok' => true, 'data' => $cached['data'], 'cached' => true]);
            exit;
        }
    }
}

$res = pms_api('GET', 'me/payments/checkout/' . rawurlencode($ref) . '/status', $user, null, null, $cacheKey, 10);
if (!$res['ok']) {
    $code = $res['status'] >= 400 ? $res['status'] : 503;
    http_response_code($code);
    if ($code === 429) {
        header('Retry-After: 15');
    }
    echo json_encode([
        'ok' => false,
        'status' => $code,
        'error' => $res['error'] ?? 'Unable to check status.',
    ]);
    exit;
}

$status = strtolower((string) ($res['data']['payment_status'] ?? $res['data']['status'] ?? ''));
if ($status !== '' && $status !== 'pending' && $hasCachedQr) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    unset($_SESSION['pms_qr_cache'][$ref]);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

echo json_encode(['ok' => true, 'data' => $res['data'], 'cached' => !empty($res['cached'])]);
