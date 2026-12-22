<?php
/**
 * Student Portal - page shown for errors Apache answers itself (missing page, blocked file or folder).
 * The root .htaccess points ErrorDocument here. It loads no config and no database on purpose.
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/error-page.php';

ini_set('display_errors', '0');
$code = (int) ($_SERVER['REDIRECT_STATUS'] ?? 0);
if ($code < 400 || $code > 599) {
    $code = 404; // opened directly
}
portal_error_respond($code);
