<?php
/**
 * Student Portal - branded error pages and crash handling (same look as SMS 2: includes/error-page.php there).
 *
 * One template for every error a person can meet (400, 401, 403, 404, 405, 413, 415, 419, 429, 500, 503):
 *   - Apache errors (missing page, blocked file): .htaccess ErrorDocument -> errors/page.php
 *   - crashes: portal_error_install_handlers() (called by src/core/bootstrap.php) logs the details and shows the 500 or
 *     503 page, so visitors never see file paths or stack traces
 *   - pages that answer `http_response_code(403); exit('Forbidden');`: the output filter below swaps that
 *     plain text for the branded page, so those pages need no change
 * AJAX, JSON and file requests keep their short machine-readable answers.
 *
 * This file needs no config, session or database, because it must work when those are what failed.
 * Set PORTAL_DEBUG=1 on a developer machine to see PHP errors on the page instead.
 */
declare(strict_types=1);

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

/** @return array{title: string, text: string, action: string} action: home, retry or reopen */
function portal_error_info(int $code): array
{
    $pages = [
        400 => ['This link is not complete', 'Something in the address or the form is missing or wrong. Go back and try again.', 'home'],
        401 => ['Sign in to continue', 'You need to be signed in to open this page.', 'home'],
        403 => ['You cannot open this page', 'This part of the portal is closed to visitors.', 'home'],
        404 => ['Page not found', 'The page may have been moved or the address may have a typing mistake.', 'home'],
        405 => ['This link cannot be opened directly', 'Go back and use the button or form on the page.', 'home'],
        413 => ['That file is too big', 'Nothing was saved. Make the file smaller, then upload it again.', 'reopen'],
        415 => ['This file cannot be shown', 'The file type is not supported here.', 'home'],
        419 => ['This page was open too long', 'For your security the form expired and nothing was saved. Open the page again and resend it.', 'reopen'],
        429 => ['Too many tries', 'Wait a few minutes, then try again.', 'retry'],
        500 => ['Something went wrong on our side', 'The problem was recorded. Try again, and if it keeps happening, tell the CRAD Office.', 'retry'],
        503 => ['The system is not available right now', 'This is usually short. Try again in a few minutes.', 'retry'],
    ];
    [$title, $text, $action] = $pages[$code] ?? $pages[$code >= 500 ? 500 : 400];
    return ['title' => $title, 'text' => $text, 'action' => $action];
}

/** True when a person is looking at the answer in a browser (not a script, image or download request). */
function portal_error_wants_html(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html')
        && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest';
}

/** The portal's root path ('' at the web root, '/sms2-student-portal-v2' in a XAMPP folder). */
function portal_error_base_url(): string
{
    $root = str_replace('\\', '/', (string) realpath(__DIR__ . '/../..')) . '/';
    $file = str_replace('\\', '/', (string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
    $script = preg_replace('~/{2,}~', '/', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $page = str_starts_with($file, $root) ? '/' . substr($file, strlen($root)) : '';
    return $page !== '' && str_ends_with($script, $page) ? substr($script, 0, -strlen($page)) : '';
}

/** A path on this site from a URL or path, or '' (never another site). */
function portal_error_local_path(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return '';
    }
    if (isset($parts['host'])) {
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (strcasecmp($host, (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
            return '';
        }
    }
    $path = (string) ($parts['path'] ?? '');
    if (preg_match('~^/(?![/\\\\])~', $path) !== 1) {
        return '';
    }
    return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

/** The whole page as a string (it is also used inside an output callback, where ob_start() is not allowed). */
function portal_error_html(int $code, string $detail = '', string $reference = '', ?string $base = null, string $title = ''): string
{
    $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $info = portal_error_info($code);
    $base = $h($base ?? portal_error_base_url());
    $home = $base . '/index.php'; // the Announcement Bulletin, or the sign-in page when signed out
    $isGet = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
    $here = $isGet ? portal_error_local_path((string) ($_SERVER['REQUEST_URI'] ?? '')) : '';
    $previous = portal_error_local_path((string) ($_SERVER['HTTP_REFERER'] ?? ''));

    $buttons = '';
    if ($info['action'] === 'retry' && ($here !== '' || $previous !== '')) {
        $buttons = '<a class="bcp-btn bcp-btn--primary" href="' . $h($here !== '' ? $here : $previous) . '">Try again</a>'
            . '<a class="bcp-btn bcp-btn--secondary" href="' . $home . '">Go to home page</a>';
    } elseif ($info['action'] === 'reopen' && $previous !== '') {
        $buttons = '<a class="bcp-btn bcp-btn--primary" href="' . $h($previous) . '">Open the page again</a>'
            . '<a class="bcp-btn bcp-btn--secondary" href="' . $home . '">Go to home page</a>';
    } else {
        $buttons = '<a class="bcp-btn bcp-btn--primary" href="' . $home . '">Go to home page</a>'
            . ($previous !== '' && $previous !== $here ? '<a class="bcp-btn bcp-btn--secondary" href="' . $h($previous) . '">Go back</a>' : '');
    }

    $title = $h($title !== '' ? $title : $info['title']);
    $text = $h($detail !== '' ? $detail : $info['text']);
    $ref = $reference !== '' ? '<p class="bcp-auth__hint">Reference <b>' . $h($reference) . '</b></p>' : '';
    $year = date('Y');
    $status = match (true) { $code === 419 => 'expired', $code === 401, $code === 403 => 'locked', $code >= 500, $code === 429 => 'warning', default => 'danger' };

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$title} | Student Portal</title>
<link rel="icon" href="{$base}/assets/img/bcp-crest.png" type="image/png">
<link rel="stylesheet" href="{$base}/assets/vendor/fonts/inter.css">
<link rel="stylesheet" href="{$base}/assets/css/bcp-auth.css?v=1">
</head>
<body class="bcp-auth-page">
<main class="bcp-auth">
<div class="bcp-auth__card">
<section class="bcp-auth__panel">
<div class="bcp-auth__body">
<div class="bcp-auth__school"><img src="{$base}/assets/img/bcp-crest.png" alt="" width="52" height="61"><span>Bestlink College of the Philippines</span></div>
<div class="bcp-status is-{$status}"><div class="bcp-status__icon" aria-hidden="true"></div></div>
<h1>{$title}</h1>
<p class="bcp-auth__lead">{$text}</p>
<div class="bcp-auth__content">{$buttons}{$ref}</div>
</div>
</section>
<aside class="bcp-auth__brand" aria-label="About this system">
<img class="bcp-auth__photo" src="{$base}/assets/img/bcp-campus.jpg" alt="">
<p class="bcp-auth__number" aria-hidden="true">{$code}</p>
<p class="bcp-auth__module"><strong>Student Portal</strong> For Bestlink students</p>
</aside>
</div>
<footer class="bcp-auth__footer">&copy; {$year} Bestlink College of the Philippines. All rights reserved.</footer>
</main>
</body>
</html>
HTML;
}

/** Send the error in the form the caller expects (page, JSON or short text) and stop. */
function portal_error_respond(int $code, string $detail = '', string $reference = '', ?string $base = null): never
{
    if (headers_sent()) {
        // Part of the page is already on screen: close it with a visible note.
        echo '<div role="alert" style="margin:1rem;padding:1rem;border:1px solid #dc2626;border-radius:8px;background:#fff;color:#0f172a">'
            . 'This page stopped loading because of a problem on our side. Reload it to try again.'
            . ($reference !== '' ? ' Reference ' . htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') . '.' : '') . '</div>';
        exit;
    }
    while (ob_get_level() > 0 && @ob_end_clean()) {
        // drop the half-built page
    }
    foreach (['Content-Disposition', 'Content-Length', 'Content-Encoding', 'ETag', 'Last-Modified'] as $name) {
        header_remove($name);
    }
    http_response_code($code);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if ($code === 503) {
        header('Retry-After: 120');
    }
    $info = portal_error_info($code);
    if (portal_error_wants_html()) {
        header('Content-Type: text/html; charset=UTF-8');
        echo portal_error_html($code, $detail, $reference, $base);
        exit;
    }
    $message = $detail !== '' ? $detail : $info['title'] . '. ' . $info['text'];
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $error = match (true) {
        $code === 503 => 'service_unavailable',
        $code >= 500 => 'server_error',
        $code === 404 => 'not_found',
        default => 'request_refused',
    };
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || in_array(basename($script), ['webhook.php', 'session.php'], true)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $error, 'message' => $message, 'reference' => $reference]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

/** Log a crash with a short reference the person can report, then show the 500 or 503 page. */
function portal_error_crash(string $logMessage, int $code = 500): never
{
    $reference = strtoupper(bin2hex(random_bytes(3)));
    error_log('Portal error ' . $reference . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['SCRIPT_NAME'] ?? '') . ': ' . $logMessage);
    portal_error_respond($code, '', $reference);
}

/**
 * Output filter: a short plain-text error answer becomes the branded page.
 * Only whole answers are looked at. Anything longer than the 8 KB chunk size is passed straight through,
 * so file downloads and long pages are not held in memory.
 */
function portal_error_filter_output(string $buffer, int $phase): string
{
    $whole = ($phase & PHP_OUTPUT_HANDLER_START) && ($phase & PHP_OUTPUT_HANDLER_FINAL);
    $code = (int) http_response_code();
    if (!$whole || $code < 400 || !portal_error_wants_html()) {
        return $buffer;
    }
    $text = trim($buffer);
    if ($text !== '' && (strlen($text) > 300 || str_contains($text, '<') || $text[0] === '{' || $text[0] === '[')) {
        return $buffer;
    }
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'text/html') === false) {
            return $buffer;
        }
    }
    // Keep a message that tells the person something; one or two words like "Forbidden" are replaced.
    $detail = str_word_count($text) >= 5 ? $text : '';
    if ($code === 404 && preg_match('/^(this )?(file|document|proposal|evidence|milestone|supporting file)\b/i', $text) === 1) {
        return portal_error_html(404, $detail ?: 'It may have been removed or replaced by a newer version, or the link is incomplete.', '', null, 'File not found');
    }
    return portal_error_html($code, $detail);
}

/** Called once per web request by src/core/bootstrap.php. */
function portal_error_install_handlers(): void
{
    static $installed = false;
    if ($installed || in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
        return;
    }
    $installed = true;
    if (in_array((string) getenv('PORTAL_DEBUG'), ['1', 'true', 'on'], true)) {
        ini_set('display_errors', '1');
        return;
    }
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('zend.exception_ignore_args', '1'); // no passwords or personal data from arguments in the log
    set_exception_handler(static function (Throwable $e): void {
        portal_error_crash((string) $e, $e instanceof PDOException && in_array((int) $e->getCode(), [1040, 1044, 1045, 1049, 2002, 2003, 2006], true) ? 503 : 500);
    });
    register_shutdown_function(static function (): void {
        $last = error_get_last();
        if ($last !== null && ($last['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
            portal_error_crash($last['message'] . ' in ' . $last['file'] . ':' . $last['line']);
        }
    });
    ob_start('portal_error_filter_output', 8192);
}
