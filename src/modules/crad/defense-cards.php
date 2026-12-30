<?php
/** Defense date, venue and panel, one card per defense. Used by the Defense schedule page and the defense step. */
declare(strict_types=1);

/** @param array $defenses GET me/defenses */
function portal_defense_cards(array $defenses): string
{
    ob_start(); ?>
<?php foreach ($defenses as $d): ?>
    <section class="portal-card mb-3">
        <div class="sp-card-head">
            <span class="sp-ic violet"><i class="fa-solid fa-person-chalkboard"></i></span>
            <div><h2><?= e(portal_defense_label((string) $d['type'])) ?></h2><p><?= e($d['research_title']) ?></p></div>
            <?= portal_status_badge(($d['result'] ?? null) !== null ? 'Completed' : $d['status']) ?>
        </div>
        <div class="sp-meta mb-3">
            <span><i class="fa-regular fa-calendar"></i><?= e(portal_date($d['starts_at'], 'D, M j, Y')) ?></span>
            <span><i class="fa-regular fa-clock"></i><?= e(portal_date($d['starts_at'], 'g:i A')) ?> – <?= e(portal_date($d['ends_at'], 'g:i A')) ?></span>
            <span><i class="fa-solid fa-location-dot"></i><?= e($d['venue'] ?: 'To be announced') ?></span>
        </div>
        <div class="small text-muted fw-semibold text-uppercase mb-2" style="letter-spacing:.06em">Panel</div>
        <?php if ($d['panel']): ?>
            <ul class="sp-people">
                <?php foreach ($d['panel'] as $p): ?>
                    <li><span class="sp-avatar"><?= e(portal_initials((string) $p['name'])) ?></span><?= e($p['name']) ?><?= $p['name'] === $d['panel_chair'] ? ' <span class="badge text-bg-primary">Chair</span>' : '' ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <?= portal_empty('Panel not yet assigned.') ?>
        <?php endif; ?>
        <?php if (!empty($d['documents'])): ?>
            <div class="border-top mt-3 pt-3 d-flex flex-wrap align-items-center gap-2" data-defense-documents="<?= e((string) $d['id']) ?>">
                <?php foreach ($d['documents'] as $doc): ?>
                    <?php if (!empty($doc['available'])): ?>
                        <a class="btn btn-soft btn-sm" href="crad/document.php?id=<?= e((string) (int) $d['id']) ?>&amp;type=<?= e(rawurlencode((string) $doc['type'])) ?>"><i class="fa-solid fa-file-lines me-1"></i><?= e((string) $doc['label']) ?></a>
                    <?php else: ?>
                        <span class="small text-muted"><?= e($doc['label'] . ': ' . lcfirst((string) $doc['message'])) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?php
    return (string) ob_get_clean();
}
