<?php
/** Defense schedule with venue and panel. */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
$user = portal_require_login();
$defenses = portal_api('me/defenses') ?? [];
portal_header('Defense schedule', 'crad/defenses.php', $user, 'Your defense dates, venue and panel, from CRAD.');
?>
<?php if (!$defenses): ?>
    <section class="portal-card"><?= portal_empty('No defense has been scheduled for your group yet.') ?>
        <a class="btn btn-sm btn-primary mt-3" href="crad/step.php?do=panel">Apply for your defense</a></section>
<?php endif; ?>
<?php foreach ($defenses as $d): ?>
    <section class="portal-card mb-3">
        <div class="sp-card-head">
            <span class="sp-ic violet"><i class="fa-solid fa-person-chalkboard"></i></span>
            <div><h2><?= e($d['type'] === 'Pre-Oral' ? 'Proposal Defense' : $d['type']) ?></h2><p><?= e($d['research_title']) ?></p></div>
            <?= portal_status_badge($d['status']) ?>
        </div>
        <div class="sp-meta mb-3">
            <span><i class="fa-regular fa-calendar"></i><?= e(portal_date($d['starts_at'], 'D, M j, Y')) ?></span>
            <span><i class="fa-regular fa-clock"></i><?= e(portal_date($d['starts_at'], 'g:i A')) ?> – <?= e(portal_date($d['ends_at'], 'g:i A')) ?></span>
            <span><i class="fa-solid fa-location-dot"></i><?= e($d['venue'] ?: 'To be announced') ?></span>
        </div>
        <div class="small text-muted fw-semibold text-uppercase mb-2" style="letter-spacing:.06em">Panel</div>
        <?php if ($d['panel']): ?>
            <ul class="sp-people">
                <?php foreach ($d['panel'] as $p):
                    $ini = '';
                    foreach (array_slice(array_values(array_filter(preg_split('/\s+/', preg_replace('/^(Dr|Engr|Mr|Ms|Mrs|Prof)\.?\s+/i', '', (string) $p['name'])) ?: [])), 0, 2) as $part) { $ini .= strtoupper(substr($part, 0, 1)); } ?>
                    <li><span class="sp-avatar"><?= e($ini ?: '?') ?></span><?= e($p['name']) ?><?= $p['name'] === $d['panel_chair'] ? ' <span class="badge text-bg-primary">Chair</span>' : '' ?></li>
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
<?php portal_footer();
