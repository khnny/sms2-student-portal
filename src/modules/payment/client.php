<?php
/**
 * HMAC-SHA256 API client for the Payment Management System (`/api/v1/me/payments/*`).
 *
 * Implements the exact 7-line `PMS-HMAC-v1` signing contract:
 *   PMS-HMAC-v1\nMETHOD\nPATH_WITH_QUERY\nTIMESTAMP\nSHA256(RAW_BODY)\nIDEMPOTENCY_KEY\nSTUDENT_REF
 *
 * Security invariants:
 * - Student identity (`X-Student-Ref`) is ALWAYS read from the authenticated PHP session
 *   (`$user['student_id']`) and normalized via `strtoupper(trim(...))` — never from URL/POST.
 * - If `student_id` is empty, PMS is NEVER called (`no_student_number` error).
 * - Only read-only GET requests may fall back to `portal_api_cache` (`pms:*` keys).
 * - POST writes, checkout sessions, and QR codes are never cached.
 */
declare(strict_types=1);

function pms_is_configured(): bool
{
    return defined('PORTAL_PMS_API_URL')
        && PORTAL_PMS_API_URL !== ''
        && defined('PORTAL_PMS_CLIENT_ID')
        && PORTAL_PMS_CLIENT_ID !== ''
        && defined('PORTAL_PMS_CLIENT_SECRET')
        && PORTAL_PMS_CLIENT_SECRET !== '';
}

/**
 * Returns the canonical uppercase student_number from the authenticated session user,
 * or null when the student account has no student number on file.
 */
function pms_student_ref(array $user): ?string
{
    $ref = strtoupper(trim((string) ($user['student_id'] ?? '')));
    return $ref !== '' ? $ref : null;
}

function pms_uuid_v4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * Builds the signed HTTP headers for a PMS API v1 request.
 *
 * @return list<string>
 */
function pms_build_signed_headers(
    string $method,
    string $pathWithQuery,
    string $rawBody,
    string $studentRef,
    string $idempotencyKey = '',
    ?int $timestamp = null,
    ?string $correlationId = null,
    ?string $clientId = null,
    ?string $clientSecret = null
): array {
    $ts = (string) ($timestamp ?? time());
    $corr = $correlationId ?? pms_uuid_v4();
    $cid = $clientId ?? (defined('PORTAL_PMS_CLIENT_ID') ? PORTAL_PMS_CLIENT_ID : '');
    $secret = $clientSecret ?? (defined('PORTAL_PMS_CLIENT_SECRET') ? PORTAL_PMS_CLIENT_SECRET : '');
    $cleanMethod = strtoupper($method);
    $cleanStudent = strtoupper(trim($studentRef));

    $canonical = implode("\n", [
        'PMS-HMAC-v1',
        $cleanMethod,
        $pathWithQuery,
        $ts,
        hash('sha256', $rawBody),
        $idempotencyKey,
        $cleanStudent,
    ]);
    $signature = 'v1=' . hash_hmac('sha256', $canonical, $secret);

    $headers = [
        'Accept: application/json',
        'X-Client-Id: ' . $cid,
        'X-Timestamp: ' . $ts,
        'X-Correlation-Id: ' . $corr,
        'X-Student-Ref: ' . $cleanStudent,
        'X-Signature: ' . $signature,
    ];
    if ($rawBody !== '') {
        $headers[] = 'Content-Type: application/json; charset=utf-8';
    }
    if ($idempotencyKey !== '') {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }

    return $headers;
}

/**
 * Resolves the canonical URL path + query string signed by PMS ServiceRequestVerifier.
 * Supports base URLs such as `https://payment.bestlinksms2portal.com/api/v1`
 * or `http://localhost/SMS2_system/api/v1`.
 *
 * @return array{url: string, signed_path: string}
 */
function pms_resolve_endpoint(string $subPath, ?string $baseUrl = null): array
{
    $base = rtrim($baseUrl ?? (defined('PORTAL_PMS_API_URL') ? PORTAL_PMS_API_URL : ''), '/');
    $cleanSub = ltrim($subPath, '/');
    $fullUrl = $base . '/' . $cleanSub;

    $parsedPath = (string) (parse_url($fullUrl, PHP_URL_PATH) ?: '');
    $parsedQuery = (string) (parse_url($fullUrl, PHP_URL_QUERY) ?: '');
    $apiPos = strpos($parsedPath, '/api/v1/');
    $signedPath = $apiPos !== false ? substr($parsedPath, $apiPos) : $parsedPath;
    if ($parsedQuery !== '') {
        $signedPath .= '?' . $parsedQuery;
    }

    return ['url' => $fullUrl, 'signed_path' => $signedPath];
}

/**
 * Executes a signed request to the Payment Management System API v1.
 *
 * @param array<string, mixed>|null $body
 * @return array{ok:bool,status:int,data:?array,error:?string,code:?string,cached:bool,cached_at:?int}
 */
function pms_api(
    string $method,
    string $subPath,
    array $user,
    ?array $body = null,
    ?string $idempotencyKey = null,
    ?string $cacheKey = null,
    int $timeoutSeconds = 15
): array {
    $cleanMethod = strtoupper($method);
    $studentRef = pms_student_ref($user);

    if ($studentRef === null) {
        return [
            'ok' => false,
            'status' => 422,
            'data' => null,
            'error' => 'No student number on file.',
            'code' => 'NO_STUDENT_NUMBER',
            'cached' => false,
            'cached_at' => null,
        ];
    }

    if (!pms_is_configured()) {
        return [
            'ok' => false,
            'status' => 503,
            'data' => null,
            'error' => 'Payments service is not configured yet.',
            'code' => 'PMS_NOT_CONFIGURED',
            'cached' => false,
            'cached_at' => null,
        ];
    }

    $rawBody = '';
    if ($body !== null) {
        try {
            $rawBody = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [
                'ok' => false,
                'status' => 400,
                'data' => null,
                'error' => 'Unable to encode request payload.',
                'code' => 'INVALID_JSON',
                'cached' => false,
                'cached_at' => null,
            ];
        }
    }

    $idem = $idempotencyKey ?? ($cleanMethod === 'POST' ? pms_uuid_v4() : '');
    $ep = pms_resolve_endpoint($subPath);
    $headers = pms_build_signed_headers($cleanMethod, $ep['signed_path'], $rawBody, $studentRef, $idem);

    $ch = curl_init($ep['url']);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => min(3, max(1, $timeoutSeconds)),
        CURLOPT_TIMEOUT => max(2, $timeoutSeconds),
        CURLOPT_CUSTOMREQUEST => $cleanMethod,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($rawBody !== '') {
        $opts[CURLOPT_POSTFIELDS] = $rawBody;
    }
    curl_setopt_array($ch, $opts);
    $responseRaw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $decoded = is_string($responseRaw) ? json_decode($responseRaw, true) : null;
    $isSuccess = ($status >= 200 && $status < 300) && is_array($decoded) && !empty($decoded['ok']);

    if ($isSuccess) {
        $payloadData = isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : $decoded;
        if ($cleanMethod === 'GET' && $cacheKey !== null && $cacheKey !== '' && function_exists('portal_cache_put')) {
            portal_cache_put($cacheKey, $payloadData);
        }
        return [
            'ok' => true,
            'status' => $status,
            'data' => $payloadData,
            'error' => null,
            'code' => null,
            'cached' => false,
            'cached_at' => null,
        ];
    }

    // Offline/5xx fallback ONLY for GET requests with an explicit cache key
    if ($cleanMethod === 'GET' && $cacheKey !== null && $cacheKey !== '' && ($status === 0 || $status >= 500) && function_exists('portal_cache_get')) {
        $cached = portal_cache_get($cacheKey);
        if (is_array($cached) && is_array($cached['data'] ?? null)) {
            return [
                'ok' => true,
                'status' => 200,
                'data' => $cached['data'],
                'error' => null,
                'code' => null,
                'cached' => true,
                'cached_at' => (int) ($cached['at'] ?? time()),
            ];
        }
    }

    if ($status === 0) {
        error_log('PMS API connection failed (' . $cleanMethod . ' ' . $subPath . '): ' . $curlErr);
    }

    $errCode = is_array($decoded) && isset($decoded['error']) ? (string) $decoded['error'] : ($status === 0 ? 'PMS_UNREACHABLE' : 'PMS_ERROR');
    $errMsg = is_array($decoded) && isset($decoded['message'])
        ? (string) $decoded['message']
        : ($status === 0 ? 'The Payments service is temporarily unreachable. Please try again shortly.' : 'Unable to complete the request right now.');

    return [
        'ok' => false,
        'status' => $status,
        'data' => is_array($decoded) && isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : null,
        'error' => $errMsg,
        'code' => $errCode,
        'cached' => false,
        'cached_at' => null,
    ];
}

/**
 * Fetches lightweight dashboard balance summary using a 3-second timeout and `pms:balance` cache key.
 * Returns null if PMS is not configured or the student has no student number on file.
 *
 * @return array{balance:string,has_due:bool,cached:bool,cached_at:?int,available:bool}|null
 */
function pms_dashboard_balance_summary(array $user): ?array
{
    if (!pms_is_configured()) {
        return null;
    }
    if (pms_student_ref($user) === null) {
        return null;
    }

    $res = pms_api('GET', 'me/payments/summary', $user, null, null, 'pms:balance', 3);
    if (!$res['ok'] || !is_array($res['data'])) {
        return [
            'balance' => '—',
            'has_due' => false,
            'cached' => false,
            'cached_at' => null,
            'available' => false,
        ];
    }

    $data = $res['data'];
    $rawBal = (string) ($data['consolidated_outstanding'] ?? $data['account']['consolidated_outstanding'] ?? '0.00');
    $balCentavos = pms_decimal_to_centavos($rawBal);

    return [
        'balance' => pms_peso($rawBal),
        'has_due' => $balCentavos > 0,
        'cached' => (bool) $res['cached'],
        'cached_at' => $res['cached_at'],
        'available' => true,
    ];
}
