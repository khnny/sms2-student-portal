<?php
/**
 * The CRAD steps as one line of circles (done, now, later), and a plain sentence for the step the
 * student is on. Used in the blue band of the Dashboard and every step page.
 *
 * Data: GET me/research/statement. The number and order of the steps come from SMS 2, so a step
 * added there shows up here by itself.
 */
declare(strict_types=1);

/** Short name of a step, to fit under its circle. */
function portal_step_short(array $step): string
{
    return [
        'group' => 'Group', 'assignment' => 'Adviser', 'title' => 'Title', 'registry' => 'Registry',
        'chapters' => 'Chapters', 'progress' => 'Progress', 'clearance_r1' => 'Clearance 1', 'defense' => 'Defense',
        'revisions' => 'Revisions', 'manuscript' => 'Manuscript', 'clearance' => 'Clearance 2', 'repository' => 'Repository',
    ][$step['key'] ?? ''] ?? (string) ($step['title'] ?? 'Step');
}

/** The step SMS 2 says comes next, or null when every step is done (or the steps could not be loaded). */
function portal_next_step(?array $statement): ?array
{
    foreach (($statement['steps'] ?? []) as $step) {
        if ($step['key'] === ($statement['summary']['next_step'] ?? null)) {
            return $step;
        }
    }
    return null;
}

/** What the student should do (or wait for) on this step, in a few words. */
function portal_step_headline(array $step): string
{
    [$do, $wait, $fix] = [
        'group' => ['Make your research group', 'The Department Head is checking your group', 'Fix your research group and send it again'],
        'assignment' => ['Wait for your coordinator and adviser', 'Wait for your coordinator and adviser', 'The Department Head will assign someone new'],
        'title' => ['Send your title for approval', 'Your title is being checked', 'Fix your title and send it again'],
        'registry' => ['CRAD is registering your group', 'CRAD is registering your group', 'CRAD is registering your group'],
        'chapters' => ['Send your chapters', 'Your chapters are being checked', 'Fix your chapter and send it again'],
        'progress' => ['Send a progress update', 'Your adviser is checking your progress', 'Fix your progress update'],
        'clearance_r1' => ['Finish your Research 1 payment and clearance', 'Your Research 1 clearance is in progress', 'Check your Research 1 payment and clearance'],
        'defense' => ['Apply for your defense', 'Your defense is being arranged', 'Check your defense application'],
        'revisions' => ['Send your revised manuscript', 'Your revisions are being checked', 'Revise your manuscript and send it again'],
        'manuscript' => ['Send your final manuscript', 'Your final manuscript is being checked', 'Fix your manuscript and send it again'],
        'clearance' => ['Finish your Research 2 payment and clearance', 'Your Research 2 clearance is in progress', 'Check your Research 2 payment and clearance'],
        'repository' => ['CRAD is recording your research', 'CRAD is recording your research', 'CRAD is recording your research'],
    ][$step['key'] ?? ''] ?? array_fill(0, 3, (string) ($step['title'] ?? 'Your next step'));
    if (($step['key'] ?? '') === 'defense' && stripos((string) ($step['status'] ?? ''), 'scheduled') !== false) {
        return 'Your defense is scheduled';
    }
    if (($step['key'] ?? '') === 'defense' && ($step['state'] ?? '') === 'current' && stripos((string) ($step['status'] ?? ''), 'final defense') !== false) {
        return 'Apply for your Final Defense';
    }
    if (($step['key'] ?? '') === 'manuscript' && stripos((string) ($step['status'] ?? ''), 'recommends') !== false) {
        return 'Work on Chapters 4 and 5';
    }
    return match ($step['state'] ?? '') {
        'waiting' => $wait,
        'attention' => $fix,
        default => $do,
    };
}

/** Status of a step from SMS 2, without repeats: it sometimes joins two statuses, such as "Submitted · Submitted". */
function portal_step_status(array $step): string
{
    return ucfirst(implode(', ', array_unique(array_filter(array_map('trim', explode('·', (string) ($step['status'] ?? '')))))));
}

/** One or two lines under the headline: status from SMS 2, and what to do or the latest remark. */
function portal_step_text(array $step): string
{
    $status = portal_step_status($step);
    $status = $status !== '' ? rtrim($status, '.') . '.' : '';
    $state = (string) ($step['state'] ?? '');
    $summary = trim((string) ($step['summary'] ?? ''));
    $summary = $summary === '' || in_array($step['key'] ?? '', ['title', 'group'], true) ? '' : rtrim($summary, '.') . '.';
    if ($state === 'waiting') {
        return trim($status . ' You will get a notification when this changes.');
    }
    $remark = $step['remarks'][0] ?? null;
    if ($state === 'attention' && !empty($remark['text'])) {
        return trim($status . ' ' . $remark['from'] . ': ' . mb_strimwidth(trim((string) $remark['text']), 0, 260, '…'));
    }
    return trim($summary . ($status !== '' ? ' Status: ' . $status : ''));
}

/** The button of a step: ['label' => ..., 'href' => ...], or null when there is nothing for the student to do. */
function portal_step_button(array $step): ?array
{
    $key = (string) ($step['key'] ?? '');
    $state = (string) ($step['state'] ?? '');
    if ($state === 'locked') {
        return null;
    }
    $label = (string) ($step['action']['label'] ?? '');
    // SMS 2 has no page of its own for revisions, so it sends no action; the portal does have one.
    if ($label === '' && $key === 'revisions' && in_array($state, ['current', 'attention'], true)) {
        $label = 'Open revisions';
    }
    return $label !== '' ? ['label' => $label, 'href' => 'crad/step.php?do=' . portal_step_for_key($key)] : null;
}

/**
 * @param array       $steps   steps from GET me/research/statement
 * @param string|null $nextKey the step the student is on
 * @param array       $viewing keys of the steps shown on the open page, when it is not the student's own step
 */
function portal_step_track(array $steps, ?string $nextKey, array $viewing = []): string
{
    if (!$steps) {
        return '';
    }
    $labels = ['done' => 'done', 'waiting' => 'in review', 'attention' => 'needs action', 'current' => 'open now', 'locked' => 'opens later'];
    $caption = '';
    $html = '<ol class="sp-track" style="--n:' . count($steps) . '">';
    foreach ($steps as $step) {
        $key = (string) $step['key'];
        $state = (string) $step['state'];
        $isNext = $key === $nextKey;
        $class = 'is-' . $state . ($isNext ? ' is-next' : '') . (in_array($key, $viewing, true) ? ' is-viewing' : '');
        $dot = $state === 'done' ? '<i class="fa-solid fa-check"></i>' : e((string) (int) $step['no']);
        $inner = '<span class="sp-track-dot" aria-hidden="true">' . $dot . '</span><span class="sp-track-name">' . e(portal_step_short($step)) . '</span>'
            . '<span class="visually-hidden">, step ' . e((string) (int) $step['no']) . ', ' . e($labels[$state] ?? $state) . '</span>';
        $html .= '<li class="' . e($class) . '"' . ($isNext ? ' aria-current="step"' : '') . '>'
            . ($state === 'locked' ? '<span>' . $inner . '</span>' : '<a href="crad/step.php?do=' . e(portal_step_for_key($key)) . '">' . $inner . '</a>')
            . '</li>';
        if ($isNext && !$viewing) { // a step page says its own step number
            $caption = 'Step ' . (int) $step['no'] . ' of ' . count($steps) . ', ' . portal_step_short($step);
        }
    }
    return $html . '</ol>' . ($caption !== '' ? '<p class="sp-track-now">' . e($caption) . '</p>' : '');
}
