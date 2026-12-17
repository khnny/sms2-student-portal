<?php
/**
 * Download a research file of the student's own group (M12, Dec 2026 audit).
 *
 * The portal fetches the file server-to-server from SMS 2 with the student's token
 * (GET me/research/files/{kind}/{id}, which only answers for the student's own group)
 * and streams it back. The browser never loads anything from SMS 2, and nothing is
 * stored on the portal's disk.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';

const PORTAL_FILE_MAX_BYTES = 20 * 1024 * 1024; // the largest upload SMS 2 accepts (final manuscript)

portal_require_login();
$kind = (string) ($_GET['kind'] ?? '');
$id = (int) ($_GET['id'] ?? 0);
if (!in_array($kind, ['chapter', 'manuscript', 'revision'], true) || $id <= 0) {
    http_response_code(404);
    exit('File not found.');
}
session_write_close(); // do not hold the session lock while the file downloads

$res = portal_api_raw('me/research/files/' . $kind . '/' . $id, PORTAL_FILE_MAX_BYTES, 'application/pdf, application/msword, application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/octet-stream');
if ($res === null) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit('This file could not be loaded. It may belong to another group, or SMS 2 may be unreachable. Please try again later.');
}

$name = preg_replace('/[^a-zA-Z0-9._ -]/', '_', $res['name']) ?: $kind . '-' . $id;
$allowed = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
header('Content-Type: ' . (in_array($res['type'], $allowed, true) ? $res['type'] : 'application/octet-stream'));
header('Content-Length: ' . (string) strlen($res['body']));
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $res['body'];
