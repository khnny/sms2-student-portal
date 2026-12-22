<?php
/** Announcement Bulletin in the new design (included by index.php): the newest one large, the earlier ones as a list. */
$top = $items[0] ?? null;
$rest = array_slice($items, 1);
$img = $top ? portal_announcement_image_url($top) : null;
$when = static function (array $a): string {
    $ts = strtotime((string) $a['posted_at']);
    return $ts ? date('M j, Y, g:i A', $ts) : (string) $a['posted_at'];
};
ob_start(); ?>
<?php if (!$top): ?>
<div class="sp-band-text"><h1>Announcement Bulletin</h1><p>News and deadlines from the college.</p></div>
<?php else: ?>
<div class="sp-band-news" id="ann-<?= e((string) (int) $top['id']) ?>">
    <?php if ($img !== null): ?><img src="<?= e($img) ?>" alt="<?= e($top['title']) ?>"><?php endif; ?>
    <div class="sp-band-text">
        <h1 class="visually-hidden">Announcement Bulletin</h1>
        <p class="sp-band-hello"><?= e($top['category']) ?>, <?= e($when($top)) ?></p>
        <h2><?= e($top['title']) ?></h2>
        <?php $long = mb_strlen((string) $top['body']) > 420; ?>
        <?php if ($long): ?>
            <details class="sp-band-more"><summary><span><?= e(mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', (string) $top['body'])), 0, 260, '…')) ?></span></summary><p><?= nl2br(e($top['body'])) ?></p></details>
        <?php else: ?>
            <p><?= nl2br(e($top['body'])) ?></p>
        <?php endif; ?>
        <p class="sp-band-from">From <?= e($top['posted_by']) ?></p>
    </div>
</div>
<?php endif; ?>
<?php
portal_header('Announcement Bulletin', 'index', $user, '', (string) ob_get_clean());
if (!$items) {
    echo portal_empty('No announcements right now.');
}
$kinds = array_values(array_unique(array_map(static fn(array $a): string => (string) $a['category'], $rest)));
?>
<?php if ($rest): ?>
<section class="sp-news" aria-labelledby="newsEarlier">
    <h2 id="newsEarlier">Earlier announcements</h2>
    <?php if (count($kinds) > 1): ?>
        <div class="sp-filter" role="group" aria-label="Show" data-sp-filter hidden>
            <button type="button" aria-pressed="true" data-sp-filter-by="">All</button>
            <?php foreach ($kinds as $k): ?><button type="button" aria-pressed="false" data-sp-filter-by="<?= e($k) ?>"><?= e($k) ?></button><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($rest as $i => $a): $ts = strtotime((string) $a['posted_at']) ?: null; $img = portal_announcement_image_url($a); ?>
        <details class="sp-news-item" id="ann-<?= e((string) (int) $a['id']) ?>" data-sp-kind="<?= e((string) $a['category']) ?>"<?= $i === 0 ? ' open' : '' ?>>
            <summary>
                <span class="sp-date-tile" aria-hidden="true"><small><?= e($ts ? date('M', $ts) : '') ?></small><b><?= e($ts ? date('j', $ts) : '•') ?></b></span>
                <span class="sp-row-text"><h3><?= e($a['title']) ?></h3><small><?= e($a['category']) ?>, from <?= e($a['posted_by']) ?></small></span>
                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
            </summary>
            <div class="sp-news-body">
                <?php if ($img !== null): ?><img src="<?= e($img) ?>" alt="<?= e($a['title']) ?>" loading="lazy"><?php endif; ?>
                <p><?= nl2br(e($a['body'])) ?></p>
                <small>Posted <?= e($when($a)) ?></small>
            </div>
        </details>
    <?php endforeach; ?>
    <p class="sp-news-none" data-sp-filter-none hidden>No earlier announcements of this kind.</p>
</section>
<script src="assets/js/announcements.js?v=1" defer></script>
<?php endif; ?>
<?php portal_footer();
