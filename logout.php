<?php
/** Sign out of the portal and revoke the refresh token at SMS 2. */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) {
    portal_redirect(portal_url('index.php'));
}
if (($_POST['reason'] ?? '') === 'idle') {
    // Sent by assets/js/session.js when the countdown ends.
    portal_end_idle_session(portal_safe_page(is_string($_POST['page'] ?? null) ? $_POST['page'] : ''));
    portal_redirect(portal_url('login.php'));
}
portal_revoke_token();
portal_end_session();
session_start();
portal_flash('You are signed out of the Student Portal.', 'success');
portal_redirect(portal_url('login.php'));
