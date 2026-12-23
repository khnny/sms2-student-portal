<?php
/** Research coordinator and adviser (read-only; included by crad/step.php). Uses $step from GET me/research/statement. */
$rows = $step['rows'] ?? [];
$people = [
    'Research adviser' => [(string) ($rows['Research adviser'] ?? ''), (string) ($rows['Adviser response'] ?? '')],
    'Research coordinator' => [(string) ($rows['Research coordinator'] ?? ''), (string) ($rows['Coordinator response'] ?? '')],
];
?>
<section class="portal-card">
    <?= portal_step_head('fa-user-check', 'Adviser and coordinator', $tone, $step, 'Adviser') ?>
    <?php if (!$step): ?>
        <?= portal_empty('Your adviser and coordinator could not be loaded right now. Please refresh the page.') ?>
    <?php else: ?>
        <ul class="sp-rows mb-3">
            <?php foreach ($people as $role => [$name, $answer]): ?>
                <li class="sp-person"><span class="sp-avatar" aria-hidden="true"><?= e(portal_initials($name)) ?></span>
                    <span class="sp-row-text"><b><?= e($name !== '' ? $name : 'Not assigned yet') ?></b><small><?= e($role) ?></small></span>
                    <?php if ($answer !== ''): ?><span class="sp-row-side"><?= e($answer) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
        <?php if (!empty($rows['Assigned on'])): ?><p class="small text-muted">Assigned on <?= e((string) $rows['Assigned on']) ?></p><?php endif; ?>
        <?= portal_note('The Department Head assigns them and both must accept. There is nothing for you to send here. If one declines, the Department Head assigns someone new and you get a notification.') ?>
    <?php endif; ?>
</section>
