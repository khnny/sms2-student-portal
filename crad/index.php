<?php
/** My Research: every CRAD process as a card, with its details and forms in a window. Data from SMS 2. */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/crad/research-hub.php';
require_once __DIR__ . '/../src/modules/crad/research-cards.php';
$user = portal_require_login();

$statement = portal_api('me/research/statement');
$loaded = is_array($statement) && !empty($statement['steps']);

// The cards again with every detail, for assets/js/crad/research-window.js: after the page opens and after a form is sent.
if (portal_is_fragment()) {
    header('X-Portal-Window: 1');
    header('Cache-Control: no-store');
    if (!$loaded) {
        http_response_code(503);
        exit;
    }
    $more = portal_research_details($statement);
    echo '<div data-rw-band>' . portal_research_band($statement) . '</div><div>' . portal_research_cards($statement, $more) . '</div>';
    exit;
}

portal_header('My Research', 'crad/index.php', $user, '', $loaded && portal_new_design() ? '<div data-rw-band>' . portal_research_band($statement) . '</div>' : null);
?>
<?php if ($loaded && portal_new_design()): ?>
    <div class="rw" data-rw><div class="rw-grid" data-rw-grid><?= portal_research_cards($statement) ?></div></div>
    <script src="assets/js/crad/step-forms.js?v=1" defer></script>
    <script src="assets/js/crad/research-window.js?v=1" defer></script>
<?php elseif ($loaded): ?>
    <link rel="stylesheet" href="assets/css/crad/research-statement.css?v=1">
    <link rel="stylesheet" href="assets/css/crad/research-hub.css?v=8">
    <?= smsRenderResearchHub($statement, '', static fn(array $step): ?string => 'crad/step.php?do=' . rawurlencode(portal_step_for_key((string) $step['key'])), false) ?>
    <script src="assets/js/crad/research-hub.js?v=5" defer></script>
<?php else: ?>
    <?= portal_empty('Your research steps could not be loaded right now. Please refresh the page or try again later.') ?>
<?php endif; ?>
<?php portal_footer();
