<?php
/** Defense schedule with venue and panel. */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/crad/defense-cards.php';
$user = portal_require_login();
$defenses = portal_api('me/defenses') ?? [];
portal_header('Defense schedule', 'crad/defenses.php', $user, 'Your defense dates, venue and panel, from CRAD.');
?>
<?php if (!$defenses): ?>
    <section class="portal-card"><?= portal_empty('No defense has been scheduled for your group yet.') ?>
        <a class="btn btn-sm btn-primary mt-3" href="crad/step.php?do=panel">Apply for your defense</a></section>
<?php endif; ?>
<?= portal_defense_cards($defenses) ?>
<?php portal_footer();
