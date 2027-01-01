<?php
// Copy to config/local.php (not committed) and fill in.

// XAMPP example
define('PORTAL_SMS2_URL', 'http://localhost/sms2-capstone-v3');
define('PORTAL_PUBLIC_URL', 'http://localhost/sms2-student-portal');
define('PORTAL_CLIENT_ID', 'student-portal');
define('PORTAL_CLIENT_SECRET', 'paste CLIENT SECRET from register-api-client.php');
define('PORTAL_WEBHOOK_SECRET', 'paste WEBHOOK SECRET from register-api-client.php');

// Payment Management System (PMS) API v1 (optional until Payments is connected)
// define('PORTAL_PMS_API_URL', 'https://payment.bestlinksms2portal.com/api/v1');
// define('PORTAL_PMS_CLIENT_ID', 'student-portal-2026a');
// define('PORTAL_PMS_CLIENT_SECRET', 'paste PMS client secret');
// define('PORTAL_PMS_WEBHOOK_SECRET', 'paste PMS webhook secret');

define('PORTAL_DB_HOST', 'localhost');
define('PORTAL_DB_NAME', 'sms2_portal');
define('PORTAL_DB_USER', 'root');
define('PORTAL_DB_PASS', '');

// Minutes with no activity before a student is signed out (default 30)
// define('PORTAL_SESSION_IDLE_MINUTES', '30');

// Proxy allowed to set X-Forwarded-For (IPs or CIDR, comma-separated); empty = old behaviour
// define('PORTAL_TRUSTED_PROXIES', '10.0.0.0/8');
// Days a cached SMS 2 answer is kept (default 14)
// define('PORTAL_CACHE_DAYS', '14');
// Bring back the look the portal had before the redesign (default 1 = new design)
// define('PORTAL_NEW_DESIGN', '0');

// HostForge example
// define('PORTAL_SMS2_URL', 'https://sms2.your-domain.com');
// define('PORTAL_PUBLIC_URL', 'https://portal.your-domain.com');
