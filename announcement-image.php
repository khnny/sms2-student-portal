<?php
/**
 * Announcement banner image, served by the portal itself.
 *
 * The portal gets the image from the SMS 2 API server-to-server with the student's
 * token (GET announcements/{id}/image, which only answers for announcements the
 * student may see), keeps a copy in storage/cache/announcements/{id}-{v}.<ext>, and
 * serves that copy. The browser never loads anything from SMS 2. "v" is the
 * announcement's image_version, so a changed image gets a new file and URL.
 * Every portal user is a student, so a cached copy is only ever shown to the same audience.
 */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';

const PORTAL_ANN_IMAGE_MAX_BYTES = 5 * 1024 * 1024;

function portal_ann_image_fail(int $status): never
{
    http_response_code($status);
    header('Cache-Control: no-store');
    exit;
}

if (!portal_logged_in()) {
    portal_ann_image_fail(401);
}
$id = (int) ($_GET['id'] ?? 0);
$v = (string) ($_GET['v'] ?? '');
if ($id <= 0 || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $v)) {
    portal_ann_image_fail(404);
}
session_write_close(); // do not hold the session lock while the image downloads

$types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
$dir = __DIR__ . '/storage/cache/announcements';
$file = null;
foreach ($types as $ext => $mime) {
    if (is_file($dir . '/' . $id . '-' . $v . '.' . $ext)) {
        $file = [$dir . '/' . $id . '-' . $v . '.' . $ext, $mime];
        break;
    }
}

if ($file === null) {
    $res = portal_api_raw('announcements/' . $id . '/image', PORTAL_ANN_IMAGE_MAX_BYTES);
    if ($res === null) {
        portal_ann_image_fail(404);
    }
    // Trust the bytes, not the header: only PNG, JPEG and WebP are kept and served.
    $magic = substr($res['body'], 0, 12);
    $ext = str_starts_with($magic, "\x89PNG\r\n\x1a\n") ? 'png'
        : (str_starts_with($magic, "\xFF\xD8\xFF") ? 'jpg'
        : (str_starts_with($magic, 'RIFF') && substr($magic, 8, 4) === 'WEBP' ? 'webp' : null));
    if ($ext === null) {
        portal_ann_image_fail(404);
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $path = $dir . '/' . $id . '-' . $v . '.' . $ext;
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $res['body']) !== false && @rename($tmp, $path)) {
        $file = [$path, $types[$ext]];
    } else {
        @unlink($tmp);
        // Cache not writable: still answer, just without keeping a copy.
        header('Content-Type: ' . $types[$ext]);
        header('Cache-Control: private, max-age=3600');
        echo $res['body'];
        exit;
    }
}

header('Content-Type: ' . $file[1]);
header('Content-Length: ' . (string) filesize($file[0]));
// The URL changes with the image version, so the browser may keep it for a year.
header('Cache-Control: private, max-age=31536000, immutable');
readfile($file[0]);
