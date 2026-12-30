<?php
/**
 * A step without the page around it (crad/step.php?do=<key>&view=window), for its window in My Research.
 * assets/js/crad/research-window.js reads the data-* attributes for the header of the window.
 */
declare(strict_types=1);
require_once __DIR__ . '/research-cards.php';

/**
 * @param array|null $step   the step from GET me/research/statement (college payment has none)
 * @param array      $status [state, text], the same as on its card
 */
function portal_window_open(string $do, string $label, ?array $step, int $total, array $status): void
{
    [$state, $text] = $status;
    header('X-Portal-Window: 1'); // so the script never puts another page (a proxy error, a login page) in the window
    header('Cache-Control: no-store');
    echo '<div class="rw-part" data-do="' . e($do) . '" data-title="' . e(portal_card_list()[$do][2] ?? $label) . '" data-state="' . e($state) . '" data-status="' . e($text) . '" data-sub="'
        . e($step ? 'Step ' . $step['no'] . ' of ' . $total : ($do === 'consultations' ? 'You and your adviser' : 'Part of the payment and clearance steps')) . '">' . portal_alerts(portal_flash());
}

function portal_window_close(): void
{
    echo portal_missing_alert() . '</div>';
}

/** "What has to happen first" for a locked step, with the steps it waits for. */
function portal_step_before(string $do, array $steps): string
{
    $needs = [
        'assignment' => ['group'], 'proposal' => ['assignment'], 'registry' => ['title'], 'chapters' => ['registry'], 'progress' => ['registry'], 'consultations' => ['registry'],
        'panel' => ['chapters', 'clearance_r1'], 'payment' => ['chapters'], 'manuscript' => ['Your group passes the Final Defense', 'Your revisions after the Final Defense, if any, are approved'],
        'clearance' => ['chapters'], 'revisions' => ['Your defense is finished'], 'repository' => ['clearance'],
    ][$do] ?? [];
    $labels = [
        'group' => 'Research group approved', 'assignment' => 'Adviser and coordinator accepted', 'title' => 'Title approved by your adviser, the coordinator and CRAD',
        'registry' => 'Official group number given by CRAD', 'chapters' => 'Chapters 1 to 3 accepted', 'clearance_r1' => 'Research 1 payment and clearance approved', 'clearance' => 'Research 2 clearance approved',
    ];
    $byKey = portal_steps_by_key($steps);
    $html = '';
    foreach ($needs as $need) {
        $done = ($byKey[$need]['state'] ?? '') === 'done';
        $html .= '<li class="is-' . ($done ? 'done' : 'todo') . '"><span class="sp-req-dot" aria-hidden="true">' . ($done ? '<i class="fa-solid fa-check"></i>' : '') . '</span><span class="sp-req-text"><b>' . e($labels[$need] ?? $need) . '</b><span class="visually-hidden">: ' . ($done ? 'Done' : 'Not yet') . '</span>'
            . (isset($labels[$need]) && !$done && isset($byKey[$need]) ? '<small>' . e(portal_step_status($byKey[$need])) . '</small>' : '') . '</span>'
            . (isset($labels[$need]) ? '<a class="btn btn-sm btn-soft" href="crad/step.php?do=' . e(portal_step_for_key($need)) . '">View</a>' : '') . '</li>';
    }
    return $html === '' ? '' : '<section class="portal-card mt-3"><div class="sp-section-h"><h2>What has to happen first</h2></div><div class="sp-reqs"><ul>' . $html . '</ul></div></section>';
}
