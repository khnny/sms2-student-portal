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
        $buttons = '<a class="primary" href="' . $h($here !== '' ? $here : $previous) . '">Try again</a>'
            . '<a class="secondary" href="' . $home . '">Go to home page</a>';
    } elseif ($info['action'] === 'reopen' && $previous !== '') {
        $buttons = '<a class="primary" href="' . $h($previous) . '">Open the page again</a>'
            . '<a class="secondary" href="' . $home . '">Go to home page</a>';
    } else {
        $buttons = '<a class="primary" href="' . $home . '">Go to home page</a>'
            . ($previous !== '' && $previous !== $here ? '<a class="secondary" href="' . $h($previous) . '">Go back</a>' : '');
    }

    $title = $h($title !== '' ? $title : $info['title']);
    $text = $h($detail !== '' ? $detail : $info['text']);
    $ref = $reference !== '' ? '<p class="ref">Reference <b>' . $h($reference) . '</b></p>' : '';
    $year = date('Y');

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
<style>
*{box-sizing:border-box}
html{color-scheme:light}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1.5rem;padding:1.5rem 1.25rem;font-family:Inter,"Segoe UI",Tahoma,sans-serif;color:#0f172a;
background:#0b2a6b linear-gradient(90deg,rgba(5,22,55,.88),rgba(8,42,97,.8) 46%,rgba(15,80,153,.72)) center/cover no-repeat;
background-image:linear-gradient(90deg,rgba(5,22,55,.88),rgba(8,42,97,.8) 46%,rgba(15,80,153,.72)),url("{$base}/assets/img/bcp-campus.jpg")}
main{width:min(760px,100%);min-height:380px;display:grid;grid-template-columns:1.15fr .85fr;border:1px solid rgba(255,255,255,.32);border-radius:18px;overflow:hidden;box-shadow:0 18px 40px rgba(2,10,30,.34)}
.say{background:#f4f7fb;padding:2rem 1.9rem;display:flex;flex-direction:column;justify-content:center}
.say img{width:62px;height:auto;margin-bottom:1.1rem}
h1{margin:0 0 .6rem;font-size:1.6rem;line-height:1.2;letter-spacing:-.02em;font-weight:800;text-wrap:balance}
p{margin:0;font-size:1rem;line-height:1.55;color:#475569}
.go{display:flex;flex-wrap:wrap;gap:.65rem;margin-top:1.5rem}
.go a{display:inline-flex;align-items:center;min-height:44px;padding:0 1.15rem;border-radius:10px;font-weight:700;font-size:.95rem;text-decoration:none}
.primary{background:#17477f;color:#fff}
.primary:hover{background:#123660}
.secondary{background:#fff;color:#17477f;border:1px solid #b9c7d8}
.secondary:hover{border-color:#17477f}
.go a:focus-visible{outline:3px solid #5595cf;outline-offset:2px}
.ref{margin-top:1.2rem;font-size:.85rem;color:#5b6879}
.ref b{color:#0f172a;letter-spacing:.04em}
.code{display:flex;align-items:center;justify-content:center;color:#fff;font-size:clamp(5rem,13vw,8.25rem);font-weight:800;letter-spacing:-.06em;line-height:1;background:linear-gradient(160deg,rgba(12,40,110,.58),rgba(8,28,72,.44));text-shadow:0 4px 18px rgba(2,8,24,.35)}
footer{color:#e2e8f0;font-size:.85rem;text-align:center}
@media (max-width:640px){main{grid-template-columns:1fr;min-height:0}.code{order:-1;padding:1.4rem 0;font-size:5rem}.say{padding:1.5rem 1.35rem 1.7rem}.go a{flex:1 1 auto;justify-content:center}}
</style>
</head>
<body>
<main>
<div class="say">
<img src="{$base}/assets/img/bcp-crest.png" alt="Bestlink College of the Philippines">
<h1>{$title}</h1>
<p>{$text}</p>
<div class="go">{$buttons}</div>
{$ref}
</div>
<div class="code" aria-hidden="true">{$code}</div>
</main>
<footer>&copy; {$year} Bestlink College of the Philippines. All rights reserved.</footer>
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
