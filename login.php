<?php
/**
 * Student Portal login page.
 *
 * The student types their SMS 2 email or student number and password here.
 * The portal never stores passwords: it sends them server-to-server to the
 * SMS 2 API (grant_type=password, with the client secret), and SMS 2 checks
 * them with its own lockout rules, then emails a 6-digit code that the student
 * enters here. The Authenticator app is offered only when SMS 2 lists it.
 */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';

if (portal_logged_in()) {
    portal_redirect(portal_url('index.php'));
}

const PORTAL_MFA_TTL = 600;
const PORTAL_LOGIN_CODE_TTL = 300; // used when SMS 2 does not say how long the code works

/** @return array{token: string, at: int, username: string, method: string, methods?: list<string>, sent_to?: string}|null */
function portal_login_mfa(): ?array
{
    $mfa = $_SESSION['login_mfa'] ?? null;
    if (!is_array($mfa) || empty($mfa['token']) || (time() - (int) ($mfa['at'] ?? 0)) > PORTAL_MFA_TTL) {
        unset($_SESSION['login_mfa']);
        return null;
    }
    return $mfa;
}

function portal_login_back(): never
{
    portal_redirect(portal_url('login.php'));
}

/** Read an SMS 2 API error message, or a safe default. */
function portal_login_error(array $res, string $fallback): string
{
    if ($res['status'] === 0) {
        return 'Sign-in is unavailable right now. Please try again in a few minutes.';
    }
    $message = (string) ($res['body']['error']['message'] ?? '');
    return $message !== '' ? $message : $fallback;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!portal_csrf_ok()) {
        portal_flash('Your session expired. Please try again.', 'warning');
        portal_login_back();
    }
    $action = (string) ($_POST['action'] ?? 'password');

    if ($action === 'cancel') {
        unset($_SESSION['login_mfa']);
        portal_login_back();
    }

    if ($action === 'password') {
        unset($_SESSION['login_mfa']);
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $_SESSION['login_username'] = substr($username, 0, 190);
        if ($username === '' || $password === '') {
            portal_flash('Please enter your email or student number and your password.', 'warning');
            portal_login_back();
        }
        $res = portal_http('POST', PORTAL_API_URL . '/auth/token', [portal_client_auth_header()], [
            'grant_type' => 'password',
            'username' => $username,
            'password' => $password,
            'client_ip' => portal_client_ip(),
        ]);
        if ($res['status'] === 200 && !empty($res['body']['mfa_required']) && !empty($res['body']['mfa_token'])) {
            // The code must be checked with the method SMS 2 used: when email is the only one, the code is already sent.
            $methods = array_values(array_intersect(['authenticator', 'email'], (array) ($res['body']['methods'] ?? []))) ?: ['authenticator', 'email'];
            $_SESSION['login_mfa'] = [
                'token' => (string) $res['body']['mfa_token'], 'at' => time(), 'username' => $username,
                'method' => $methods[0], 'methods' => $methods, 'sent_to' => (string) ($res['body']['sent_to'] ?? ''),
                'code_ttl' => (int) ($res['body']['code_expires_in'] ?? PORTAL_LOGIN_CODE_TTL),
                'code_until' => !empty($res['body']['email_sent']) ? time() + (int) ($res['body']['code_expires_in'] ?? PORTAL_LOGIN_CODE_TTL) : 0,
            ];
            if ($methods[0] === 'email' && empty($res['body']['email_sent'])) {
                portal_flash((string) ($res['body']['email_message'] ?? '') ?: 'We could not email a code right now. Use "Send a new code" to try again.', 'warning');
            }
            portal_login_back();
        }
        if ($res['status'] === 200 && !empty($res['body']['access_token'])) {
            unset($_SESSION['login_username']);
            portal_complete_login($res['body']);
            portal_redirect(portal_after_login_url());
        }
        if ($res['status'] !== 400 && $res['status'] !== 423) {
            error_log('Portal password sign-in failed: HTTP ' . $res['status'] . ' ' . $res['error'] . ' ' . (string) ($res['body']['error']['code'] ?? ''));
        }
        $code = (string) ($res['body']['error']['code'] ?? '');
        portal_flash(portal_login_error($res, 'Sign-in could not be completed. Please try again.'), in_array($code, ['locked', 'password_change_required', 'maintenance'], true) ? 'warning' : 'danger');
        if ($code === 'password_change_required') {
            $_SESSION['login_change_password'] = 1;
        }
        portal_login_back();
    }

    $mfa = portal_login_mfa();
    if ($mfa === null) {
        portal_flash('Your sign-in expired. Please enter your password again.', 'warning');
        portal_login_back();
    }

    if ($action === 'email') {
        $res = portal_http('POST', PORTAL_API_URL . '/auth/mfa/email', [portal_client_auth_header()], [
            'mfa_token' => $mfa['token'],
            'client_ip' => portal_client_ip(),
        ]);
        if ($res['status'] === 200 && isset($res['body']['data'])) {
            $_SESSION['login_mfa']['method'] = 'email';
            $_SESSION['login_mfa']['sent_to'] = (string) ($res['body']['data']['sent_to'] ?? '');
            $_SESSION['login_mfa']['code_ttl'] = (int) ($res['body']['data']['code_expires_in'] ?? PORTAL_LOGIN_CODE_TTL);
            $_SESSION['login_mfa']['code_until'] = time() + $_SESSION['login_mfa']['code_ttl'];
            portal_flash('We emailed a 6-digit code to ' . ($_SESSION['login_mfa']['sent_to'] ?: 'your email') . '.', 'info');
        } else {
            if ($res['status'] === 429) {
                // Still cooling down: the code emailed earlier is valid, so let the student enter it.
                $_SESSION['login_mfa']['method'] = 'email';
            }
            portal_flash(portal_login_error($res, 'We could not email a code right now.'), 'warning');
        }
        portal_login_back();
    }

    if ($action === 'use_authenticator') {
        if (in_array('authenticator', $mfa['methods'] ?? ['authenticator'], true)) {
            $_SESSION['login_mfa']['method'] = 'authenticator';
        }
        portal_login_back();
    }

    if ($action === 'code') {
        $res = portal_http('POST', PORTAL_API_URL . '/auth/token', [portal_client_auth_header()], [
            'grant_type' => 'mfa_code',
            'mfa_token' => $mfa['token'],
            'method' => $mfa['method'] === 'email' ? 'email' : 'authenticator',
            'code' => preg_replace('/\s+/', '', (string) ($_POST['code'] ?? '')),
            'client_ip' => portal_client_ip(),
        ]);
        if ($res['status'] === 200 && !empty($res['body']['access_token'])) {
            unset($_SESSION['login_mfa'], $_SESSION['login_username']);
            portal_complete_login($res['body']);
            portal_redirect(portal_after_login_url());
        }
        $code = (string) ($res['body']['error']['code'] ?? '');
        if ($code !== 'invalid_code') {
            unset($_SESSION['login_mfa']);
        }
        if ($code === 'password_change_required') {
            $_SESSION['login_change_password'] = 1;
        }
        portal_flash(portal_login_error($res, 'Sign-in could not be completed. Please try again.'), $code === 'invalid_code' ? 'danger' : 'warning');
        portal_login_back();
    }

    portal_login_back();
}

$mfa = portal_login_mfa();
$flash = portal_flash();
$lastUsername = (string) ($_SESSION['login_username'] ?? '');
$showChangePassword = !empty($_SESSION['login_change_password']);
unset($_SESSION['login_change_password']);
$forgotUrl = PORTAL_SMS2_URL . '/login/forgot-password.php';
// How long the emailed code still works, in words.
$codeMinutes = max(1, intdiv((int) ($mfa['code_ttl'] ?? PORTAL_LOGIN_CODE_TTL), 60));
$codeUntil = (int) ($mfa['code_until'] ?? 0);
$codeExpired = $codeUntil > 0 && time() >= $codeUntil;
$codeNote = match (true) {
    $codeExpired => 'That code no longer works. Press "Send a new code" to get another one.',
    $codeUntil > 0 => 'Use the code within ' . $codeMinutes . ' minutes, until ' . date('g:i A', $codeUntil) . '.',
    default => 'A code works for ' . $codeMinutes . ' minutes only.',
};
$byEmail = $mfa !== null && $mfa['method'] === 'email';

/** One message (look: assets/css/bcp-auth.css). The title and icon say what happened, so colour is never the only sign. */
function portal_login_notice(string $type, string $title, string $text): string
{
    $role = in_array($type, ['note', 'pending', 'success'], true) ? 'status' : 'alert';
    return '<div class="bcp-notice is-' . e($type) . '" role="' . $role . '"><div><strong class="bcp-notice__title">' . e($title) . '</strong>' . e($text) . '</div></div>';
}

/** @return array{0: string, 1: string} how a flash message is shown: [state, title] */
function portal_login_flash_look(array $flash, bool $onCode): array
{
    $text = (string) $flash['message'];
    return match (true) {
        $flash['type'] === 'success' => ['success', 'Signed out'],
        $flash['type'] === 'info' => ['pending', 'Check your email'],
        (bool) preg_match('/\b(lock|locked)\b/i', $text) => ['locked', 'Sign-in locked'],
        (bool) preg_match('/expired|session ended|no activity/i', $text) && !$onCode => ['expired', 'Please sign in again'],
        $flash['type'] === 'danger' => ['danger', $onCode ? 'Code not accepted' : 'Sign-in failed'],
        default => ['warning', $onCode ? 'Please wait' : 'Please check this'],
    };
}
$pageTitle = $mfa ? 'Verify sign-in' : 'Sign in';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e(PORTAL_APP_NAME) ?></title>
    <link rel="icon" href="assets/img/bcp-crest.png" type="image/png">
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/vendor/fonts/inter.css">
    <link rel="stylesheet" href="assets/css/bcp-auth.css?v=1">
</head>
<body class="bcp-auth-page">
<main class="bcp-auth">
<div class="bcp-auth__card">
<section class="bcp-auth__panel" aria-labelledby="authHeading">
<div class="bcp-auth__body">
    <div class="bcp-auth__school">
        <img src="assets/img/bcp-crest.png" alt="" width="52" height="61">
        <span>Bestlink College of the Philippines</span>
    </div>
    <h1 id="authHeading"><?= $mfa ? 'Verify it’s you' : 'Sign in' ?></h1>
    <p class="bcp-auth__lead">
        <?php if (!$mfa): ?>
            Use your BCP student account.
        <?php elseif ($byEmail): ?>
            Enter the 6-digit code we emailed<?= !empty($mfa['sent_to']) ? ' to <strong>' . e($mfa['sent_to']) . '</strong>' : '' ?>. It works once.
        <?php else: ?>
            Enter the 6-digit code from your <strong>Authenticator</strong> app.
        <?php endif; ?>
    </p>
    <div class="bcp-auth__content">

    <?php if ($flash): ?>
        <?= portal_login_notice(...[...portal_login_flash_look($flash, $mfa !== null), (string) $flash['message']]) ?>
    <?php endif; ?>
    <?php if ($byEmail && $codeExpired): ?>
        <?= portal_login_notice('expired', 'Code expired', $codeNote) ?>
    <?php elseif ($byEmail && !$flash): ?>
        <?= portal_login_notice('pending', 'Check your email', $codeNote) ?>
    <?php endif; ?>
    <?php if ($showChangePassword): ?>
        <div class="bcp-auth__field"><a class="bcp-btn bcp-btn--secondary" href="<?= e(PORTAL_SMS2_URL . '/login/login.php') ?>">Set a new password</a></div>
    <?php endif; ?>

    <?php if ($mfa): ?>
        <form method="POST" novalidate>
            <?= portal_csrf_field() ?>
            <input type="hidden" name="action" value="code">
            <div class="bcp-auth__field">
                <label class="form-label" for="code"><?= $byEmail ? 'Email code' : 'Authenticator code' ?></label>
                <input class="form-control bcp-otp-single" id="code" name="code" type="text" inputmode="numeric" data-otp-boxes
                       autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" placeholder="123456" required autofocus>
                <?php if ($byEmail && $flash && !$codeExpired): ?><p class="bcp-auth__hint"><?= e($codeNote) ?></p><?php endif; ?>
            </div>
            <button class="bcp-btn bcp-btn--primary" type="submit" data-loading="Checking code...">Verify and sign in</button>
        </form>
        <form method="POST">
            <?= portal_csrf_field() ?>
            <?php if ($byEmail && !in_array('authenticator', $mfa['methods'] ?? ['authenticator'], true)): ?>
                <input type="hidden" name="action" value="email">
                <button class="bcp-btn bcp-btn--secondary" type="submit" data-loading="Sending code...">Send a new code</button>
            <?php elseif ($byEmail): ?>
                <input type="hidden" name="action" value="use_authenticator">
                <button class="bcp-btn bcp-btn--secondary" type="submit">Use Authenticator app</button>
            <?php else: ?>
                <input type="hidden" name="action" value="email">
                <button class="bcp-btn bcp-btn--secondary" type="submit" data-loading="Sending code...">Email me a code instead</button>
            <?php endif; ?>
        </form>
        <div class="bcp-auth__links">
            <form method="POST">
                <?= portal_csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <button class="bcp-link" type="submit">Back to sign in</button>
            </form>
        </div>
    <?php else: ?>
        <form method="POST" novalidate>
            <?= portal_csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="bcp-auth__field">
                <label class="form-label" for="username">Email or student number <span class="bcp-auth__req">*</span></label>
                <input class="form-control" id="username" name="username" type="text" autocomplete="username"
                       value="<?= e($lastUsername) ?>" placeholder="Email or student number" required <?= $lastUsername === '' ? 'autofocus' : '' ?>>
            </div>
            <div class="bcp-auth__field">
                <label class="form-label" for="password">Password <span class="bcp-auth__req">*</span></label>
                <div class="password-group">
                    <input class="form-control" id="password" name="password" type="password" autocomplete="current-password"
                           placeholder="Enter your password" required <?= $lastUsername !== '' ? 'autofocus' : '' ?>>
                    <button class="password-toggle" type="button" id="togglePassword" aria-label="Show password">
                        <i class="fa-regular fa-eye"></i>
                    </button>
                </div>
            </div>
            <button class="bcp-btn bcp-btn--primary" type="submit" data-loading="Signing in...">Sign In</button>
        </form>
        <div class="bcp-auth__links">
            <a class="bcp-link" href="<?= e($forgotUrl) ?>">Forgot password?</a>
        </div>
    <?php endif; ?>
    </div>
</div>
</section>
<aside class="bcp-auth__brand" aria-label="About this system">
    <img class="bcp-auth__photo" src="assets/img/bcp-campus.jpg" alt="">
    <p class="bcp-auth__system">Student Management System</p>
    <p class="bcp-auth__module"><strong>Student Portal</strong> For Bestlink students</p>
</aside>
</div>
<footer class="bcp-auth__footer">&copy; <?= e(date('Y')) ?> Bestlink College of the Philippines. All rights reserved.</footer>
</main>
<script src="assets/js/bcp-auth.js?v=1"></script>
<script>
(function () {
    var btn = document.getElementById('togglePassword');
    var input = document.getElementById('password');
    if (!btn || !input) { return; }
    btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.firstElementChild.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
    });
})();
</script>
</body>
</html>
