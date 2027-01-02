<?php
/**
 * SMS2 Student Portal - configuration.
 *
 * Copy config/local.example.php to config/local.php and fill it in, or set
 * the same names as environment variables (HostForge > Environment Variables).
 * Never commit config/local.php: it holds the client and webhook secrets.
 */
declare(strict_types=1);

$portalLocal = __DIR__ . '/local.php';
if (is_readable($portalLocal)) {
    require_once $portalLocal;
}

function portal_env(string $key, string $default = ''): string
{
    if (defined($key)) {
        return (string) constant($key);
    }
    foreach ([getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null] as $value) {
        if (is_string($value) && $value !== '') {
            return $value;
        }
    }
    return $default;
}

// Where SMS 2 (CRAD) runs, e.g. http://localhost/sms2-capstone-v3 or https://sms2.example.com
defined('PORTAL_SMS2_URL') || define('PORTAL_SMS2_URL', rtrim(portal_env('PORTAL_SMS2_URL', 'http://localhost/sms2-capstone-v3'), '/'));
// API base. index.php form works with or without mod_rewrite.
defined('PORTAL_API_URL') || define('PORTAL_API_URL', rtrim(portal_env('PORTAL_API_URL', PORTAL_SMS2_URL . '/api/v1/index.php'), '/'));
// Values from: php tools/register-api-client.php student-portal ... (run in the SMS 2 folder)
defined('PORTAL_CLIENT_ID') || define('PORTAL_CLIENT_ID', portal_env('PORTAL_CLIENT_ID', 'student-portal'));
defined('PORTAL_CLIENT_SECRET') || define('PORTAL_CLIENT_SECRET', portal_env('PORTAL_CLIENT_SECRET'));
defined('PORTAL_WEBHOOK_SECRET') || define('PORTAL_WEBHOOK_SECRET', portal_env('PORTAL_WEBHOOK_SECRET'));
// Payment Management System (PMS) API v1 (HMAC-SHA256 student:self) and payment.* webhook secret.
defined('PORTAL_PMS_API_URL') || define('PORTAL_PMS_API_URL', rtrim(portal_env('PORTAL_PMS_API_URL', ''), '/'));
defined('PORTAL_PMS_CLIENT_ID') || define('PORTAL_PMS_CLIENT_ID', portal_env('PORTAL_PMS_CLIENT_ID', ''));
defined('PORTAL_PMS_CLIENT_SECRET') || define('PORTAL_PMS_CLIENT_SECRET', portal_env('PORTAL_PMS_CLIENT_SECRET', ''));
defined('PORTAL_PMS_WEBHOOK_SECRET') || define('PORTAL_PMS_WEBHOOK_SECRET', portal_env('PORTAL_PMS_WEBHOOK_SECRET', ''));
// Public URL of this portal, e.g. http://localhost/sms2-student-portal (auto-detected when empty)
defined('PORTAL_PUBLIC_URL') || define('PORTAL_PUBLIC_URL', rtrim(portal_env('PORTAL_PUBLIC_URL'), '/'));

// Portal's own small database (sessions stay in PHP; this stores webhook events and notifications).
// PORTAL_DB_* wins; otherwise the DB_* variables HostForge injects for the app's database are used.
function portal_env_first(array $keys, string $default = ''): string
{
    foreach ($keys as $key) {
        $value = portal_env($key);
        if ($value !== '') {
            return $value;
        }
    }
    return $default;
}
defined('PORTAL_DB_HOST') || define('PORTAL_DB_HOST', portal_env_first(['PORTAL_DB_HOST', 'DB_HOST'], 'localhost'));
defined('PORTAL_DB_PORT') || define('PORTAL_DB_PORT', portal_env_first(['PORTAL_DB_PORT', 'DB_PORT'], '3306'));
defined('PORTAL_DB_NAME') || define('PORTAL_DB_NAME', portal_env_first(['PORTAL_DB_NAME', 'DB_DATABASE', 'DB_NAME'], 'sms2_portal'));
defined('PORTAL_DB_USER') || define('PORTAL_DB_USER', portal_env_first(['PORTAL_DB_USER', 'DB_USERNAME', 'DB_USER'], 'root'));
defined('PORTAL_DB_PASS') || define('PORTAL_DB_PASS', portal_env_first(['PORTAL_DB_PASS', 'DB_PASSWORD', 'DB_PASS'], ''));

// Sign a student out after this many minutes with no activity (2 to 720).
defined('PORTAL_SESSION_IDLE_MINUTES') || define('PORTAL_SESSION_IDLE_MINUTES', portal_env('PORTAL_SESSION_IDLE_MINUTES', '30'));

// M7 (Dec 2026 audit): which proxy may set X-Forwarded-For. Comma-separated IPs or CIDR
// ranges of the hosting proxy (e.g. 10.0.0.0/8). Empty keeps the earlier behaviour (trust the
// last entry), so set it on HostForge once the proxy range is confirmed. PORTAL_PROXY_HOPS is
// the number of trusted proxies in front of the portal (default 1).
defined('PORTAL_TRUSTED_PROXIES') || define('PORTAL_TRUSTED_PROXIES', portal_env('PORTAL_TRUSTED_PROXIES', ''));
defined('PORTAL_PROXY_HOPS') || define('PORTAL_PROXY_HOPS', portal_env('PORTAL_PROXY_HOPS', '1'));
// L4: days a cached SMS 2 answer (personal data) is kept in portal_api_cache (1 to 90).
defined('PORTAL_CACHE_DAYS') || define('PORTAL_CACHE_DAYS', portal_env('PORTAL_CACHE_DAYS', '14'));

// The new look of the signed-in pages (assets/css/daan.css). Set to 0 to bring back the earlier look.
defined('PORTAL_NEW_DESIGN') || define('PORTAL_NEW_DESIGN', portal_env('PORTAL_NEW_DESIGN', '1'));
defined('PORTAL_APP_NAME') || define('PORTAL_APP_NAME', 'BCP Student Portal');
date_default_timezone_set(portal_env('PORTAL_TIMEZONE', 'Asia/Manila'));
