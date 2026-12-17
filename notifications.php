<?php
/** Notifications: live updates received by webhook (from every enabled module), plus the SMS 2 notification list. */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';
require_once __DIR__ . '/src/core/layout.php';
$user = portal_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && portal_csrf_ok()) {
    portal_db()->prepare('UPDATE portal_notifications SET read_at = NOW() WHERE read_at IS NULL AND (user_id = ? OR student_id = ?)')
        ->execute([(int) $user['id'], strtoupper((string) ($user['student_id'] ?? ''))]);
    // M8 (Dec 2026 audit): the SMS 2 messages are marked read in SMS 2 as well.
    $unreadIds = array_values(array_filter(array_map(
        static fn($n) => !empty($n['is_unread']) && (int) ($n['id'] ?? 0) > 0 ? (int) $n['id'] : 0,
        portal_api('me/notifications') ?? []
    )));
    if ($unreadIds) {
        portal_api('me/notifications/read', 'POST', ['ids' => array_slice($unreadIds, 0, 200)]);
    }
    portal_redirect(portal_url('notifications.php'));
}
$local = portal_local_notifications($user, 50);
$sms2 = portal_api('me/notifications') ?? [];
$sms2Unread = count(array_filter($sms2, static fn($n) => !empty($n['is_unread'])));
portal_header('Notifications', 'notifications', $user, 'Live updates on your records and messages from the college.');
?>
<div class="row g-3">
    <div class="col-xl-7">
        <section class="portal-card">
            <div class="sp-card-head">
                <span class="sp-ic blue"><i class="fa-solid fa-bolt"></i></span>
                <div><h2>Live updates</h2><p>Sent the moment an office updates your records</p></div>
                <?php if ($local || $sms2Unread): ?>
                    <form method="post" class="m-0"><?= portal_csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-check-double me-1"></i>Mark all read</button></form>
                <?php endif; ?>
            </div>
            <?php if ($local): ?>
                <ul class="list-unstyled mb-0 portal-feed">
                    <?php foreach ($local as $n): ?>
                        <li class="<?= $n['read_at'] ? '' : 'unread' ?>">
                            <div class="d-flex justify-content-between gap-2"><strong><?= e($n['title']) ?></strong><span class="small text-muted text-nowrap"><?= e(portal_date($n['created_at'], 'M j, g:i A')) ?></span></div>
                            <span class="small"><?= e($n['body']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= portal_empty('No updates yet. They arrive here when an office updates your records, such as your research, defense schedule or clearance.') ?>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="portal-card">
            <div class="sp-card-head">
                <span class="sp-ic slate"><i class="fa-regular fa-bell"></i></span>
                <div><h2>Messages</h2><p>Your notification list from the college</p></div>
            </div>
            <?php if ($sms2): ?>
                <ul class="list-unstyled mb-0 portal-feed">
                    <?php foreach ($sms2 as $n): ?>
                        <li class="<?= !empty($n['is_unread']) ? 'unread' : '' ?>"><div class="d-flex justify-content-between gap-2"><strong><?= e($n['title']) ?></strong><span class="small text-muted text-nowrap"><?= e($n['time']) ?></span></div><span class="small"><?= nl2br(e($n['body'])) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= portal_empty('Nothing here.') ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php portal_footer();
