<?php
/** My research: the CRAD Research Hub. Every CRAD step on one page, from SMS 2. */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/crad/research-hub.php';
$user = portal_require_login();

$statement = portal_api('me/research/statement');

// The summary hero (progress, next step) lives on the Dashboard, so this page shows only the steps.
// Step buttons open the matching action page inside the portal (same tab, same look).
$actionHref = static fn(array $step): ?string => 'crad/step.php?do=' . rawurlencode(portal_step_for_key((string) $step['key']));

$band = null;
if (portal_new_design() && is_array($statement) && !empty($statement['steps'])) {
    require_once __DIR__ . '/../src/modules/crad/research-list.php';
    $next = portal_next_step($statement);
    $about = array_filter([
        !empty($statement['summary']['group_number']) ? 'Group ' . $statement['summary']['group_number'] : '',
        !empty($statement['summary']['adviser']) ? 'Adviser: ' . $statement['summary']['adviser'] : '',
        !empty($statement['summary']['coordinator']) ? 'Coordinator: ' . $statement['summary']['coordinator'] : '',
    ]);
    $band = '<div class="sp-band-text"><h1>Research Workspace</h1><p>'
        . e($next ? 'Now: ' . portal_step_headline($next) . '.' : 'Every CRAD step is complete.')
        . ($about ? '<br>' . e(implode('. ', $about)) . '.' : '') . '</p></div>'
        . portal_step_track($statement['steps'], $next['key'] ?? null);
}
portal_header('Research Workspace', 'crad/index.php', $user, '', $band);
?>
<link rel="stylesheet" href="assets/css/crad/research-statement.css?v=1">
<link rel="stylesheet" href="assets/css/crad/research-hub.css?v=8">
<?php if ($band !== null): ?>
    <?= portal_research_list($statement) ?>
<?php elseif (is_array($statement) && !empty($statement['steps'])): ?>
    <?= smsRenderResearchHub($statement, '', $actionHref, false) ?>
<?php else: ?>
    <?= portal_empty('Your research steps could not be loaded right now. Please refresh the page or try again later.') ?>
<?php endif; ?>
<script src="assets/js/crad/research-hub.js?v=5" defer></script>
<?php portal_footer();
