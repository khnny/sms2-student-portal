<?php
/** "Stay signed in" and typing on a page: keeps the session alive. Called by assets/js/session.js, answers JSON. */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('{"ok":false}');
}
// Checked before the idle limit, so another site cannot keep a student signed in.
if (!portal_csrf_ok() || !portal_logged_in()) {
    http_response_code(401);
    exit('{"ok":false}');
}
echo json_encode(['ok' => true, 'idle' => portal_idle_seconds()]);
