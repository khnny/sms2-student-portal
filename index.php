<?php
/** Announcement Bulletin: the portal home page, and the first page students see after sign-in. */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';
require_once __DIR__ . '/src/core/layout.php';
require_once __DIR__ . '/src/core/home-summary.php';
$user = portal_require_login();
$items = portal_api('announcements') ?? [];
if (portal_new_design()) {
    require __DIR__ . '/src/core/views/announcements.php';
    exit;
}
portal_header('Announcement Bulletin', 'index', $user, 'News and deadlines from the college.');
?>
<?php if (!$items): ?><section class="portal-card"><?= portal_empty('No announcements right now.') ?></section><?php endif; ?>
<div class="sp-bulletin">
<?php foreach ($items as $a): $ts = strtotime((string) $a['posted_at']) ?: null; $img = portal_announcement_image_url($a); ?>
    <article class="portal-card" id="ann-<?= e((string) (int) $a['id']) ?>">
        <?php if ($img !== null): ?><img class="sp-bulletin-banner" src="<?= e($img) ?>" alt="<?= e($a['title']) ?>" loading="lazy"><?php endif; ?>
        <div class="sp-ann p-0 border-0">
            <div class="sp-ann-date" aria-hidden="true"><b><?= e($ts ? date('j', $ts) : '•') ?></b><small><?= e($ts ? date('M', $ts) : '') ?></small></div>
            <div class="min-w-0 flex-grow-1">
                <h3><?= e($a['title']) ?></h3>
                <div class="sp-ann-meta"><span class="sp-chip"><?= e($a['category']) ?></span> · <?= e($a['posted_by']) ?> · <?= e($a['posted_at']) ?></div>
            </div>
        </div>
        <div class="sp-ann-body"><?= nl2br(e($a['body'])) ?></div>
    </article>
<?php endforeach; ?>
</div>
<?php portal_footer();
