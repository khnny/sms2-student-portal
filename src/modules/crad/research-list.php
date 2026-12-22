<?php
/**
 * Research Workspace in the new design: the CRAD steps as a list. What is open now comes first,
 * then what opens later, then what is done. The numbered order is in the band above the list.
 *
 * Same data, buttons and "Details" pop-up as smsRenderResearchHub(); assets/js/crad/research-hub.js
 * needs #researchHub, the rh-step-<key> ids, template.rh-details-tpl and the data-rh-* attributes.
 */
declare(strict_types=1);
require_once __DIR__ . '/research-hub.php';
require_once __DIR__ . '/step-track.php';

function portal_research_list(array $statement): string
{
    $summary = $statement['summary'];
    $groups = ['Open now' => [], 'Opens later' => [], 'Done' => []];
    foreach ($statement['steps'] as $step) {
        $groups[match ($step['state']) { 'done' => 'Done', 'locked' => 'Opens later', default => 'Open now' }][] = $step;
    }
    ob_start(); ?>
<div class="rh rh-list" id="researchHub">
    <?php foreach (array_filter($groups) as $name => $steps): ?>
    <section aria-label="<?= e($name) ?>">
        <h2><?= e($name) ?></h2>
        <?php foreach ($steps as $step):
            $hs = smsHubState((string) $step['state']);
            $button = portal_step_button($step);
            $text = $step['key'] === 'title' && ($summary['research_title'] ?? '') !== '' && $hs === 'done' ? (string) $summary['research_title'] : (string) $step['summary'];
            $open = !in_array($hs, ['done', 'locked'], true);
            $facts = $open ? smsHubFacts($step, 4) : [];
            $remark = $open ? ($step['remarks'][0] ?? null) : null;
            $number = $step['key'] === 'registry' ? (string) ($step['rows']['Official group no.'] ?? '') : '';
            ?>
        <article class="rh-card rh-row rh-<?= e($hs) ?>" id="rh-step-<?= e($step['key']) ?>">
            <span class="rh-row-no" aria-hidden="true"><?php if ($hs === 'done'): ?><i class="fa-solid fa-check"></i><?php elseif ($hs === 'locked'): ?><i class="fa-solid fa-lock"></i><?php else: ?><?= (int) $step['no'] ?><?php endif; ?></span>
            <div class="rh-row-main">
                <h3><?= e(smsHubTitle($step)) ?></h3>
                <p class="rh-row-status"><span class="visually-hidden">Step <?= (int) $step['no'] ?>. </span><?= e(smsHubWords((string) $step['status'])) ?><?= $number !== '' ? ', ' . e($number) : '' ?></p>
                <?php if ($text !== ''): ?><p class="rh-row-text"><?= e($text) ?></p><?php endif; ?>
                <?php if ($open && $step['key'] === 'chapters'): ?><?= smsHubHighlight($step) ?><?php endif; ?>
                <?php if ($facts): ?>
                    <dl class="rh-facts"><?php foreach ($facts as [$label, $value]): ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div><?php endforeach; ?></dl>
                <?php endif; ?>
                <?php if ($remark): ?><p class="rh-remark"><b><?= e($remark['from']) ?>:</b> <?= e(mb_strimwidth((string) $remark['text'], 0, 420, '…')) ?></p><?php endif; ?>
            </div>
            <div class="rh-row-side">
                <button type="button" class="rh-link" data-rh-open="details" data-rh-step="<?= e($step['key']) ?>">Details<span class="visually-hidden"> of <?= e(smsHubTitle($step)) ?></span></button>
                <?php if ($button): ?><a class="rh-btn<?= $open ? ' rh-btn--solid' : '' ?>" href="<?= e($button['href']) ?>" data-rh-href="<?= e($button['href']) ?>"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><?= e($button['label']) ?></a><?php endif; ?>
            </div>
            <template class="rh-details-tpl"><?= smsRenderResearchStatementSteps([$step], '') ?></template>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endforeach; ?>
    <?= smsHubModal() ?>
</div>
    <?php
    return (string) ob_get_clean();
}
