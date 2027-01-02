<?php
/**
 * SMS2 Student Portal - shared bootstrap: session, helpers, database, API client.
 *
 * This app never connects to the SMS 2 / CRAD database. Every piece of
 * student data comes from the SMS 2 REST API with the student's own token.
 */
declare(strict_types=1);

// First, so a crash anywhere below shows the error page and never a file path or stack trace.
require_once __DIR__ . '/error-page.php';
portal_error_install_handlers();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/modules.php';

/** Seconds without activity before a student is signed out. */
function portal_idle_seconds(): int
{
    $minutes = (int) PORTAL_SESSION_IDLE_MINUTES;
    return max(2, min(720, $minutes > 0 ? $minutes : 30)) * 60;
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_name('PORTALSESSID');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    // PHP may clear session files after 24 minutes by default: keep them longer than the idle limit.
    ini_set('session.gc_maxlifetime', (string) (portal_idle_seconds() + 3600));
    session_start();
}

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function portal_base_url(): string
{
    if (PORTAL_PUBLIC_URL !== '') {
        return PORTAL_PUBLIC_URL;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    // Pages of a module live one folder down (e.g. crad/step.php): the portal root is its parent.
    $root = str_replace('\\', '/', (string) realpath(__DIR__ . '/../..'));
    $scriptDir = str_replace('\\', '/', (string) realpath(dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''))));
    if ($root !== '' && $scriptDir !== '' && str_starts_with($scriptDir, $root . '/')) {
        $sub = substr($scriptDir, strlen($root));
        if (str_ends_with($dir, $sub)) {
            $dir = substr($dir, 0, -strlen($sub));
        }
    }
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function portal_url(string $page = ''): string
{
    return portal_base_url() . '/' . ltrim($page, '/');
}

function portal_redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function portal_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf'];
}

function portal_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(portal_csrf_token()) . '">';
}

function portal_csrf_ok(): bool
{
    $sent = (string) ($_POST['csrf'] ?? '');
    return $sent !== '' && hash_equals(portal_csrf_token(), $sent);
}

function portal_flash(?string $message = null, string $type = 'info'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

/** The one name people read for each defense. SMS 2 saves the first one as "Pre-Oral" or "Proposal Defense". */
function portal_defense_label(string $type): string
{
    return preg_match('/pre-?oral|proposal/i', $type) ? 'Pre-Oral Defense' : (stripos($type, 'final') !== false ? 'Final Defense' : ($type !== '' ? $type : 'Defense'));
}

function portal_date(?string $iso, string $format = 'M j, Y'): string
{
    if ($iso === null || $iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts ? date($format, $ts) : '—';
}

/* ---------------------------------------------------------------- database */

function portal_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . PORTAL_DB_HOST . ';port=' . PORTAL_DB_PORT . ';charset=utf8mb4';
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    try {
        $pdo = new PDO($dsn . ';dbname=' . PORTAL_DB_NAME, PORTAL_DB_USER, PORTAL_DB_PASS, $options);
    } catch (PDOException $e) {
        // XAMPP convenience: create the portal database on first run if the user may.
        $server = new PDO($dsn, PORTAL_DB_USER, PORTAL_DB_PASS, $options);
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', PORTAL_DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = new PDO($dsn . ';dbname=' . PORTAL_DB_NAME, PORTAL_DB_USER, PORTAL_DB_PASS, $options);
    }
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../../database/portal_db.sql'));
    foreach (array_filter(array_map('trim', explode(';', (string) $sql))) as $statement) {
        if (stripos($statement, 'CREATE TABLE') !== false) {
            $pdo->exec($statement);
        }
    }
    return $pdo;
}

/* ------------------------------------------------------------- HTTP client */

/** @return array{status: int, body: array|null, error: string} */
function portal_http(string $method, string $url, array $headers = [], ?array $form = null): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($form !== null) {
        // A form holding a CURLFile is sent as multipart/form-data (file upload).
        $hasFile = (bool) array_filter($form, static fn($v) => $v instanceof CURLFile);
        $opts[CURLOPT_POSTFIELDS] = $hasFile ? $form : http_build_query($form);
        if ($hasFile) {
            $opts[CURLOPT_TIMEOUT] = 120;
        }
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = $raw === false ? curl_error($ch) : '';
    curl_close($ch);
    $body = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'body' => is_array($body) ? $body : null, 'error' => $error];
}

function portal_client_auth_header(): string
{
    return 'Authorization: Basic ' . base64_encode(rawurlencode(PORTAL_CLIENT_ID) . ':' . rawurlencode(PORTAL_CLIENT_SECRET));
}

function portal_store_tokens(array $tokens): void
{
    $_SESSION['tokens'] = [
        'access' => (string) $tokens['access_token'],
        'refresh' => (string) $tokens['refresh_token'],
        'expires_at' => time() + (int) $tokens['expires_in'],
    ];
    if (isset($tokens['user']) && is_array($tokens['user'])) {
        $_SESSION['user'] = $tokens['user'];
    }
}

/** Sign the student in after SMS 2 issued tokens (login form or SSO callback). */
function portal_complete_login(array $tokens): void
{
    session_regenerate_id(true);
    $_SESSION['last_activity'] = time();
    portal_store_tokens($tokens);
    $user = $_SESSION['user'];
    try {
        portal_db()->prepare(
            'INSERT INTO portal_users (user_id, student_id, name, email, last_login_at) VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), name = VALUES(name), email = VALUES(email), last_login_at = NOW()'
        )->execute([(int) $user['id'], $user['student_id'] ? strtoupper((string) $user['student_id']) : null, (string) $user['name'], (string) $user['email']]);
    } catch (Throwable $e) {
        error_log('Portal user upsert failed: ' . $e->getMessage());
    }
    portal_cache_purge(); // L4: old cached answers of every student
}

/**
 * The visitor's IP, sent to SMS 2 so its login throttle counts each student separately.
 * M7 (Dec 2026 audit): X-Forwarded-For is used only when the request comes from a trusted
 * proxy (PORTAL_TRUSTED_PROXIES). The entry PORTAL_PROXY_HOPS from the right is the one the
 * outermost trusted proxy added. With no trusted proxies configured the last entry is used,
 * as before, so an unconfigured server keeps working.
 */
function portal_client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $remote = filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '';
    $forwarded = array_values(array_filter(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')))));
    if ($forwarded === []) {
        return $remote;
    }
    $trusted = array_values(array_filter(array_map('trim', explode(',', (string) PORTAL_TRUSTED_PROXIES))));
    if ($trusted === []) {
        $candidate = (string) end($forwarded);
        return filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : $remote;
    }
    if ($remote === '' || !portal_ip_in_list($remote, $trusted)) {
        return $remote; // not from our proxy: the header could be forged
    }
    $hops = max(1, min(5, (int) PORTAL_PROXY_HOPS));
    $index = count($forwarded) - $hops;
    $candidate = $index >= 0 ? $forwarded[$index] : $forwarded[0];
    return filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : $remote;
}

/** True when $ip matches one of the IPs or CIDR ranges in $list (IPv4 and IPv6). */
function portal_ip_in_list(string $ip, array $list): bool
{
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return false;
    }
    foreach ($list as $entry) {
        [$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
        $netBin = @inet_pton((string) $net);
        if ($netBin === false || strlen($netBin) !== strlen($bin)) {
            continue;
        }
        $bits = $bits === null ? strlen($bin) * 8 : max(0, min(strlen($bin) * 8, (int) $bits));
        $bytes = intdiv($bits, 8);
        if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            continue;
        }
        $rest = $bits % 8;
        if ($rest === 0 || ((ord($bin[$bytes]) ^ ord($netBin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
            return true;
        }
    }
    return false;
}

/** Signed in and active within the idle limit. Every call counts as activity. */
function portal_logged_in(): bool
{
    if (empty($_SESSION['tokens']['access']) || empty($_SESSION['user']['id'])) {
        return false;
    }
    $last = (int) ($_SESSION['last_activity'] ?? time());
    if (time() - $last >= portal_idle_seconds()) {
        portal_end_idle_session(portal_current_page());
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}

function portal_require_login(): array
{
    if (!portal_logged_in()) {
        portal_to_login();
    }
    return $_SESSION['user'];
}

/**
 * True when My Research asks for a piece of a page instead of a whole one: a step for its window
 * (?view=window) or its cards (?view=cards). See assets/js/crad/research-window.js.
 */
function portal_is_fragment(): bool
{
    return in_array($_GET['view'] ?? '', ['window', 'cards'], true);
}

/** To the login page. A fragment answers 401 instead, so the login page is never drawn inside a window. */
function portal_to_login(): never
{
    if (portal_is_fragment()) {
        http_response_code(401);
        exit;
    }
    portal_redirect(portal_url('login.php'));
}

/** A portal page a student may be sent back to after signing in again, or '' when it is not one. */
function portal_safe_page(string $page): string
{
    return preg_match('~^(?:(?:dashboard|index|notifications|profile)\.php|crad/(?:index|clearance|defenses|calendar|step)\.php)(?:\?do=[a-z]{1,20})?$~', $page) ? $page : '';
}

/** The page being requested, relative to the portal root, e.g. crad/step.php?do=chapters. */
function portal_current_page(): string
{
    $root = str_replace('\\', '/', (string) realpath(__DIR__ . '/../..')) . '/';
    $file = str_replace('\\', '/', (string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
    $page = str_starts_with($file, $root) ? substr($file, strlen($root)) : '';
    $do = $_GET['do'] ?? '';
    return portal_safe_page($page . (is_string($do) && $do !== '' ? '?do=' . $do : ''));
}

/** Revoke the refresh token at SMS 2 so it cannot be used again. */
function portal_revoke_token(): void
{
    $refresh = (string) ($_SESSION['tokens']['refresh'] ?? '');
    if ($refresh !== '') {
        portal_http('POST', PORTAL_API_URL . '/auth/revoke', [portal_client_auth_header()], ['refresh_token' => $refresh]);
    }
}

/** Sign out after inactivity. The next sign-in returns to $page, where the browser restores what was typed. */
function portal_end_idle_session(string $page = ''): void
{
    portal_revoke_token();
    portal_end_session();
    session_start();
    $minutes = intdiv(portal_idle_seconds(), 60);
    portal_flash('You were signed out after ' . $minutes . ' minutes with no activity. Sign in to continue where you left off.', 'warning');
    if ($page !== '') {
        $_SESSION['after_login'] = $page;
    }
}

/** Where to go after signing in: the page open when the session timed out, otherwise the home page. */
function portal_after_login_url(): string
{
    $page = portal_safe_page((string) ($_SESSION['after_login'] ?? ''));
    unset($_SESSION['after_login']);
    return portal_url($page !== '' ? $page : 'index.php');
}

function portal_end_session(): void
{
    $uid = (int) ($_SESSION['user']['id'] ?? 0);
    if ($uid > 0) {
        portal_cache_purge($uid); // L4: nothing of this student stays after sign-out
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

/** Refresh the access token when it is about to expire. */
function portal_access_token(): ?string
{
    $tokens = $_SESSION['tokens'] ?? null;
    if (!is_array($tokens)) {
        return null;
    }
    if ((int) $tokens['expires_at'] - 30 > time()) {
        return (string) $tokens['access'];
    }
    $refreshForm = ['grant_type' => 'refresh_token', 'refresh_token' => (string) $tokens['refresh']];
    $res = portal_http('POST', PORTAL_API_URL . '/auth/token', [portal_client_auth_header()], $refreshForm);
    if ($res['status'] === 0) {
        // M6 (Dec 2026 audit): the answer may have been lost after SMS 2 rotated the token.
        // SMS 2 accepts one retry of the same token for 30 seconds, so retry once now.
        $res = portal_http('POST', PORTAL_API_URL . '/auth/token', [portal_client_auth_header()], $refreshForm);
    }
    if ($res['status'] === 0 || $res['status'] >= 500) {
        // SMS 2 is down: keep the student signed in so the last known status can still be shown.
        return (string) $tokens['access'];
    }
    if ($res['status'] !== 200 || empty($res['body']['access_token'])) {
        $GLOBALS['portal_auth_error'] = $res['body']['error'] ?? null;
        return null;
    }
    portal_store_tokens($res['body']);
    return (string) $_SESSION['tokens']['access'];
}

/** SMS 2 no longer accepts this sign-in: end the session and say why on the login page. */
function portal_sign_in_again(?array $error): never
{
    portal_end_session();
    session_start();
    if (($error['code'] ?? '') === 'account_inactive') {
        portal_flash((string) ($error['message'] ?? '') ?: 'Your account was deactivated. Please contact the school to have it turned on again.', 'danger');
    } else {
        portal_flash('Your session ended. Please sign in again.', 'warning');
    }
    portal_to_login();
}

/**
 * Call the SMS 2 API as the signed-in student.
 * On an expired or revoked sign-in the student is sent to log in again.
 *
 * @return mixed the "data" member of the response, or null when unavailable
 */
function portal_api(string $path, string $method = 'GET', ?array $form = null)
{
    $token = portal_access_token();
    if ($token === null) {
        portal_sign_in_again($GLOBALS['portal_auth_error'] ?? null);
    }
    $res = portal_http($method, PORTAL_API_URL . '/' . ltrim($path, '/'), ['Authorization: Bearer ' . $token], $form);
    if ($res['status'] === 0 || $res['status'] >= 500) {
        // SMS 2 is down or unreachable: show the last status we saw, and say how old it is.
        error_log('Portal API ' . $method . ' ' . $path . ' unreachable: HTTP ' . $res['status'] . ' ' . $res['error']);
        $GLOBALS['portal_offline'] = true;
        if ($method !== 'GET') {
            $GLOBALS['portal_api_last_error'] = 'SMS 2 cannot be reached right now, so nothing was sent. Please try again in a few minutes.';
            return null;
        }
        $cached = portal_cache_get($path);
        if ($cached !== null) {
            $GLOBALS['portal_stale_at'] = min($GLOBALS['portal_stale_at'] ?? PHP_INT_MAX, $cached['at']);
            return $cached['data'];
        }
        $GLOBALS['portal_api_errors'][] = $path;
        return null;
    }
    if ($res['status'] === 401) {
        portal_sign_in_again($res['body']['error'] ?? null);
    }
    if ($method !== 'GET' && $res['status'] >= 400 && $res['status'] < 500 && $res['status'] !== 404 && isset($res['body']['error']['message'])) {
        // A rule in SMS 2 refused the action: the message is meant for the student.
        $GLOBALS['portal_api_last_error'] = (string) $res['body']['error']['message'];
        return null;
    }
    if ($res['status'] !== 200 || !is_array($res['body']) || !array_key_exists('data', $res['body'])) {
        error_log('Portal API ' . $method . ' ' . $path . ' failed: HTTP ' . $res['status'] . ' ' . $res['error']);
        $GLOBALS['portal_api_errors'][] = $path;
        return null;
    }
    if ($method === 'GET') {
        portal_cache_put($path, $res['body']['data']);
    }
    return $res['body']['data'];
}

/**
 * Raw (non-JSON) GET from the SMS 2 API as the signed-in student, e.g. an announcement image.
 * Never redirects: returns null when signed out, SMS 2 is down, or the answer is not a 200 within $maxBytes.
 *
 * $accept is the Accept header (images by default; a document download passes its own).
 * Also returns the file name from Content-Disposition when SMS 2 sends one.
 *
 * @return array{body: string, type: string, name: string}|null
 */
function portal_api_raw(string $path, int $maxBytes, string $accept = 'image/png, image/jpeg, image/webp'): ?array
{
    $token = portal_logged_in() ? portal_access_token() : null;
    if ($token === null) {
        return null;
    }
    $name = '';
    $ch = curl_init(PORTAL_API_URL . '/' . ltrim($path, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: ' . $accept, 'Authorization: Bearer ' . $token],
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$name): int {
            if (stripos($line, 'content-disposition:') === 0 && preg_match('/filename="?([^";\r\n]+)"?/i', $line, $m) === 1) {
                $name = trim($m[1]);
            }
            return strlen($line);
        },
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => $maxBytes > 5 * 1024 * 1024 ? 90 : 20, // documents are larger than banners
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXFILESIZE => $maxBytes,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
    curl_close($ch);
    if ($status !== 200 || !is_string($raw) || $raw === '' || strlen($raw) > $maxBytes) {
        return null;
    }
    return ['body' => $raw, 'type' => $type, 'name' => $name];
}

/* -------------------------------------------------------- last known status */

/**
 * Each successful GET is kept per student in the portal database, so when SMS 2
 * is down the portal can still show the last known status (marked as old).
 */
function portal_cache_put(string $path, $data): void
{
    $uid = (int) ($_SESSION['user']['id'] ?? 0);
    if ($uid <= 0) {
        return;
    }
    try {
        portal_db()->prepare(
            'INSERT INTO portal_api_cache (user_id, path, body, fetched_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE body = VALUES(body), fetched_at = NOW()'
        )->execute([$uid, mb_substr($path, 0, 190), json_encode($data, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {
        error_log('Portal cache write failed: ' . $e->getMessage());
    }
}

/**
 * L4 (Dec 2026 audit): the cache holds personal data. Remove one student's rows (sign-out)
 * and rows older than PORTAL_CACHE_DAYS for everyone.
 */
function portal_cache_purge(?int $userId = null): void
{
    try {
        $db = portal_db();
        if ($userId !== null && $userId > 0) {
            $db->prepare('DELETE FROM portal_api_cache WHERE user_id = ?')->execute([$userId]);
        }
        $days = max(1, min(90, (int) PORTAL_CACHE_DAYS));
        $db->exec('DELETE FROM portal_api_cache WHERE fetched_at < NOW() - INTERVAL ' . $days . ' DAY');
    } catch (Throwable $e) {
        error_log('Portal cache purge failed: ' . $e->getMessage());
    }
}

/** @return array{data: mixed, at: int}|null */
function portal_cache_get(string $path): ?array
{
    $uid = (int) ($_SESSION['user']['id'] ?? 0);
    if ($uid <= 0) {
        return null;
    }
    try {
        $stmt = portal_db()->prepare('SELECT body, fetched_at FROM portal_api_cache WHERE user_id = ? AND path = ? AND fetched_at >= NOW() - INTERVAL ' . max(1, min(90, (int) PORTAL_CACHE_DAYS)) . ' DAY');
        $stmt->execute([$uid, mb_substr($path, 0, 190)]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }
    if (!$row) {
        return null;
    }
    return ['data' => json_decode((string) $row['body'], true), 'at' => (int) strtotime((string) $row['fetched_at'])];
}

/* ------------------------------------------------------------ notifications */

/** Notifications that arrived by webhook for this student. */
function portal_local_notifications(array $user, int $limit = 20): array
{
    try {
        $stmt = portal_db()->prepare(
            'SELECT id, title, body, event_type, created_at, read_at FROM portal_notifications
             WHERE user_id = :uid OR (student_id IS NOT NULL AND student_id = :sid)
             ORDER BY created_at DESC, id DESC LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute([':uid' => (int) $user['id'], ':sid' => strtoupper((string) ($user['student_id'] ?? ''))]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('Portal notifications unavailable: ' . $e->getMessage());
        return [];
    }
}

/** Unread notifications for the top bar bell (0 when the portal database is unavailable). */
function portal_unread_count(array $user): int
{
    try {
        $stmt = portal_db()->prepare(
            'SELECT COUNT(*) FROM portal_notifications WHERE read_at IS NULL AND (user_id = :uid OR (student_id IS NOT NULL AND student_id = :sid))'
        );
        $stmt->execute([':uid' => (int) $user['id'], ':sid' => strtoupper((string) ($user['student_id'] ?? ''))]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Student actions of every enabled module (src/modules/*.php), keyed by action key.
 * An action with a 'path' still opens that SMS 2 page (open.php); keys are fixed,
 * so the portal cannot be used to open arbitrary pages.
 */
function portal_sms2_actions(): array
{
    return portal_module_actions();
}

/** Map a research-statement step key to its in-portal action page (step.php?do=...). */
function portal_step_for_key(string $stepKey): string
{
    return portal_module('crad')['step_actions'][$stepKey] ?? 'chapters';
}

/** The optional uploaded file: null when none was chosen, else as portal_upload_from_request(). */
function portal_optional_upload(string $field, int $maxMb, array $allowed)
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    return portal_upload_from_request($field, $maxMb, $allowed);
}

/**
 * The uploaded file from this request, checked and ready to send to SMS 2,
 * or a message for the student. SMS 2 checks the file again on its side.
 *
 * @return CURLFile|string
 */
function portal_upload_from_request(string $field, int $maxMb, array $allowed = ['pdf', 'doc', 'docx'])
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return 'Please choose a file to upload.';
    }
    if (in_array((int) $f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $f['size'] > $maxMb * 1024 * 1024) {
        return 'That file is too big. The limit is ' . $maxMb . ' MB.';
    }
    if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        return 'The file did not upload completely. Please try again.';
    }
    $name = basename(str_replace('\\', '/', (string) $f['name']));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return 'Please upload a ' . implode(', ', array_map(static fn($x) => '.' . $x, $allowed)) . ' file.';
    }
    $mime = class_exists('finfo') ? ((new finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']) ?: 'application/octet-stream') : 'application/octet-stream';
    return new CURLFile((string) $f['tmp_name'], $mime, $name);
}

