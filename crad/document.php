<?php
/** Printable minutes or approval sheet of the student's own defense: ?id=<defense>&type=minutes|approval (GET me/defenses/{id}/documents/{type}). */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
$user = portal_require_login();
$id = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$type = ($_GET['type'] ?? '') === 'approval' ? 'approval' : 'minutes';
$doc = $id > 0 ? portal_api('me/defenses/' . $id . '/documents/' . $type) : null;
$title = (string) ($doc['title'] ?? ($type === 'approval' ? 'Approval sheet' : 'Defense minutes'));
portal_header($title, 'crad/defenses.php', $user, 'Print it, have it signed, and keep a copy. The QR code shows that it came from CRAD.');
?>
<section class="portal-card">
    <?php if (!is_array($doc)): ?>
        <?= portal_empty('This document is not ready yet, or it could not be loaded right now.') ?>
        <a class="btn btn-soft btn-sm mt-3" href="crad/defenses.php">Back to the defense schedule</a>
    <?php else: ?>
        <div class="d-flex justify-content-between gap-2 mb-3">
            <a class="btn btn-soft" href="crad/defenses.php">Back</a>
            <button type="button" class="btn btn-primary" data-doc-print><i class="fa-solid fa-print me-1"></i>Print or save as PDF</button>
        </div>
        <!-- CRAD writes the page; it runs with no scripts in its own frame. This page adds the crest and draws the QR code. -->
        <iframe class="w-100 border rounded" style="height:75vh;min-height:520px;background:#fff" title="<?= e($title) ?>" sandbox="allow-same-origin allow-modals" data-doc-frame
                srcdoc="<?= e('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($title . ' ' . ($doc['group_number'] ?? '')) . '</title></head><body style="margin:0">' . $doc['html'] . '</body></html>') ?>"></iframe>
        <script src="assets/js/crad/qrcode.min.js"></script>
        <script>
        (function () {
            var frame = document.querySelector('[data-doc-frame]');
            var done = false;
            function draw() {
                var page = frame.contentDocument;
                var qr = page && page.querySelector('img[data-qr]');
                if (done || !qr) { return; }
                done = true;
                page.querySelector('img').src = <?= json_encode(portal_base_url() . '/assets/img/bcp-crest.png', JSON_HEX_TAG) ?>;
                QRCode.toDataURL(qr.getAttribute('data-qr'), { width: 384, margin: 1 }, function (err, url) { if (!err) { qr.src = url; } });
            }
            frame.addEventListener('load', draw);
            draw();
            document.querySelector('[data-doc-print]').addEventListener('click', function () { frame.contentWindow.focus(); frame.contentWindow.print(); });
        })();
        </script>
    <?php endif; ?>
</section>
<?php portal_footer();
