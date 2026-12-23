<?php
/** Official group number and registry (read-only; included by crad/step.php). Uses $step from GET me/research/statement. */
$number = (string) ($step['rows']['Official group no.'] ?? '');
?>
<section class="portal-card">
    <?= portal_step_head('fa-hashtag', 'Official group number', $tone, $step, 'Registry') ?>
    <?php if (!$step): ?>
        <?= portal_empty('Your group number could not be loaded right now. Please refresh the page.') ?>
    <?php elseif ($state === 'locked'): ?>
        <?= portal_note((string) $step['summary'], 'fa-lock') ?>
    <?php else: ?>
        <dl class="sp-facts">
            <?php foreach (array_filter($step['rows'], static fn($v): bool => trim((string) $v) !== '') as $label => $value): ?>
                <div><dt><?= e((string) $label) ?></dt><dd><?= e((string) $value) ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <?= $number !== ''
            ? portal_note((string) $step['summary'], 'fa-circle-check')
            : portal_note('Your title is approved. CRAD is registering your group and will give it an official number. You get a notification when it is ready.', 'fa-hourglass-half') ?>
    <?php endif; ?>
</section>
