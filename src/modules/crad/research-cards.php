<?php
/**
 * My Research: every research process as one card, on a grid with a place for each (daan.css, section 11).
 * Opening a card shows its step in a window (assets/js/crad/research-window.js); without JavaScript the
 * card is a normal link to the step page.
 *
 * What a card says comes from GET me/research/statement. $more adds what the statement does not have, from
 * the same endpoints the steps use: chapters, panel, payment, clearance (clearance-form), manuscript and consultations.
 * Nothing here decides a status: SMS 2 does.
 */
declare(strict_types=1);
require_once __DIR__ . '/step-track.php';
require_once __DIR__ . '/clearance-checklist.php';
require_once __DIR__ . '/quick-actions.php'; // portal_lucide()

/** The cards in reading order: [icon, accent colour, title, what it is for]. The key is the one of crad/step.php?do=. */
function portal_card_list(): array
{
    return [
        'proposal' => ['book-open', 'blue', 'Research title', 'Title submission and approval, CRAD Form S2.'],
        'group' => ['users', 'teal', 'Research group', 'Members and Department Head approval.'],
        'assignment' => ['user-check', 'teal', 'Adviser assignment', 'Your adviser and research coordinator.'],
        'registry' => ['hash', 'blue', 'Official group number', 'Given by CRAD once your title is approved.'],
        'chapters' => ['file-up', 'indigo', 'Chapters 1 to 3', 'Upload each chapter and read the feedback.'],
        'progress' => ['trending-up', 'blue', 'Research progress', 'Milestones, updates and adviser comments.'],
        'consultations' => ['messages-square', 'teal', 'Consultation log', 'Each meeting with your adviser.'],
        'panel' => ['calendar-check', 'violet', 'Defense and schedule', 'Application, requirements, schedule and panel.'],
        'manuscript' => ['file-text', 'indigo', 'Final manuscript', 'Chapters 1 to 5 in one file.'],
        'payment' => ['receipt', 'amber', 'College payment', 'One receipt for each clearance.'],
        'clearance' => ['clipboard-check', 'emerald', 'Research clearance', 'Two clearances, each with its own checklist.'],
        'revisions' => ['file-pen-line', 'violet', 'Revisions after defense', 'Panel remarks and your revised file.'],
        'repository' => ['archive', 'emerald', 'Research repository', 'The published record of your work.'],
    ];
}

/** Statement steps by their key. */
function portal_steps_by_key(array $steps): array
{
    return array_column($steps, null, 'key');
}

/**
 * The step a card or a step page stands for. The two clearances share one: the first that is not done yet.
 * College payment and the consultation log have no step in SMS 2 (null).
 */
function portal_step_of(string $do, array $steps): ?array
{
    $found = null;
    foreach ($steps as $s) {
        if (portal_step_for_key((string) $s['key']) === $do
            && ($found === null || (($found['state'] ?? '') === 'done' && ($s['state'] ?? '') !== 'locked'))) {
            $found = $s;
        }
    }
    return $found;
}

/**
 * College payment as one status: what needs the student first, then what waits, then what is done.
 *
 * @param array|null $payment GET me/research/payment
 * @return array{0: string, 1: string, 2: array} state, text, and the same pair for each stage
 */
function portal_payment_status(?array $payment, array $steps): array
{
    $byKey = portal_steps_by_key($steps);
    $stages = [];
    foreach (['research_1' => 'clearance_r1', 'research_2' => 'clearance'] as $stage => $stepKey) {
        $p = array_values(array_filter($payment['stages'] ?? [], static fn(array $x): bool => $x['stage'] === $stage))[0] ?? null;
        $status = (string) ($p['status'] ?? '');
        $stages[] = match (true) {
            $status === 'approved' => ['done', 'Approved'],
            ($byKey[$stepKey]['state'] ?? '') === 'done' => ['done', 'Cleared'],
            $status === 'rejected' => ['attention', 'Returned'],
            $status === 'draft' && $p['locked_reason'] === '' => ['attention', 'Not sent yet'],
            $status === 'pending' => ['waiting', 'Waiting for Admin'],
            $p !== null && $p['locked_reason'] === '' => ($payment['source'] ?? '') === 'pms' ? ['waiting', (string) $p['status_label']] : ['current', 'No receipt yet'],
            ($byKey[$stepKey]['state'] ?? 'locked') === 'locked' || $p !== null => ['locked', 'Locked'],
            default => ['current', 'Open'],
        };
    }
    foreach (['attention', 'current', 'waiting'] as $state) {
        foreach ($stages as $s) {
            if ($s[0] === $state) {
                return [$s[0], $s[1], $stages];
            }
        }
    }
    return $stages[1][0] === 'done' ? ['done', 'Both paid', $stages] : ($stages[0][0] === 'done' ? ['done', 'Research 1 paid', $stages] : ['locked', 'Locked', $stages]);
}

/** The consultation log, by its newest entry. It opens with the official group number, like the chapters. */
function portal_consultation_status(?array $log, array $steps): array
{
    if ($log === null ? (portal_steps_by_key($steps)['registry']['state'] ?? '') !== 'done' : empty($log['available'])) {
        return ['locked', 'Locked'];
    }
    $entries = $log['entries'] ?? [];
    $waiting = count(array_filter($entries, static fn(array $c): bool => $c['status'] === 'Waiting'));
    return match (true) {
        $log === null => ['current', 'Open'],
        !$entries => ['current', 'No entry yet'],
        $entries[0]['status'] === 'Not correct' => ['attention', 'Not correct'],
        $waiting > 0 => ['waiting', $waiting . ' to confirm'],
        default => ['done', 'Confirmed'],
    };
}

/** Status of a card: [state, text]. States: done, waiting, attention, current, locked. */
function portal_card_status(string $do, array $steps, array $more): array
{
    if ($do === 'payment') {
        return array_slice(portal_payment_status($more['payment'] ?? null, $steps), 0, 2);
    }
    if ($do === 'consultations') {
        return portal_consultation_status($more['consultations'] ?? null, $steps);
    }
    $step = portal_step_of($do, $steps);
    $state = (string) ($step['state'] ?? 'locked');
    if ($do === 'panel' && $state === 'waiting' && empty($step['list']['rows']) && ($more['panel']['application']['status'] ?? '') === 'Draft') {
        return ['current', 'Draft, not sent yet']; // SMS 2 counts a saved draft as an application
    }
    if (($step['key'] ?? '') === 'clearance_r1' && $state === 'done') {
        return ['done', 'Research 1 cleared']; // Research 2 is not open yet
    }
    return [$state, $step ? portal_step_status($step) : 'Locked'];
}

/** The step a card waits for, in a few words. */
function portal_card_after(string $do): string
{
    return [
        'assignment' => 'Opens after your group is approved',
        'proposal' => 'Opens after your adviser and coordinator accept',
        'registry' => 'Opens after your title is approved',
        'chapters' => 'Opens after your official group number',
        'progress' => 'Opens after your official group number',
        'consultations' => 'Opens after your official group number',
        'panel' => 'Opens after Chapters 1 to 3',
        'manuscript' => 'Opens when your adviser recommends you for Final Defense',
        'payment' => 'Opens after Chapters 1 to 3',
        'clearance' => 'Opens after Chapters 1 to 3',
        'revisions' => 'Opens after the defense',
        'repository' => 'Opens after the Research 2 clearance',
    ][$do] ?? 'Opens later';
}

function portal_state_icon(string $state): string
{
    return portal_lucide(['done' => 'circle-check', 'waiting' => 'clock', 'attention' => 'circle-alert', 'locked' => 'lock'][$state] ?? 'circle-dot');
}

function portal_state_text(string $state, string $text): string
{
    return '<span class="rw-st is-' . e($state) . '">' . portal_state_icon($state) . '<span>' . e($text) . '</span></span>';
}

/** Rows of a statement list as arrays keyed by column name. */
function portal_list_rows(?array $step): array
{
    $columns = $step['list']['columns'] ?? [];
    return array_map(static fn(array $r): array => array_combine($columns, array_pad(array_slice($r, 0, count($columns)), count($columns), '')), $step['list']['rows'] ?? []);
}

/** The next defense, or the latest one when none is coming. */
function portal_card_defense(?array $step): ?array
{
    $rows = array_filter(portal_list_rows($step), static fn(array $r): bool => strtotime((string) ($r['Date and time'] ?? '')) !== false);
    usort($rows, static fn(array $a, array $b): int => strtotime($a['Date and time']) <=> strtotime($b['Date and time']));
    foreach ($rows as $r) {
        if (strtotime($r['Date and time']) >= strtotime('today')) {
            return $r;
        }
    }
    return $rows ? end($rows) : null;
}

/** The middle of a card: what this process holds right now. */
function portal_card_body(string $do, array $steps, array $more): string
{
    $step = portal_step_of($do, $steps);
    $state = portal_card_status($do, $steps, $more)[0];
    switch ($do) {
        case 'proposal':
            $rows = $step['rows'] ?? [];
            $html = '<p class="rw-big">' . e($rows ? (string) $step['summary'] : ($state === 'locked' ? 'Your research title starts here once your adviser and coordinator accept.' : 'No title sent yet. Your adviser and coordinator are ready to review one.')) . '</p>';
            $about = array_filter([(string) ($rows['Department'] ?? ''), (string) ($rows['Primary SDG'] ?? '')]);
            $html .= $about ? '<p class="rw-de">' . e(implode('. ', $about)) . '</p>' : '';
            $html .= '<ul class="rw-chain">';
            foreach (['Adviser' => 'Research Adviser', 'Coordinator' => 'Research Coordinator', 'CRAD' => 'CRAD'] as $who => $row) {
                // "Dr. Name: Approved · Sep 8, 2026 3:00 PM"
                $value = explode(' · ', (string) ($rows[$row] ?? 'Not yet'))[0];
                $value = trim(substr($value, (int) (strrpos($value, ': ') === false ? 0 : strrpos($value, ': ') + 2)));
                $tone = preg_match('/approved/i', $value) ? 'done' : (preg_match('/return|reject/i', $value) ? 'attention' : (preg_match('/not yet|^$/i', $value) ? 'locked' : 'waiting'));
                $html .= '<li><b>' . $who . '</b>' . ($tone === 'locked' ? '<span class="rw-st is-locked">' . portal_lucide('circle-dot') . '<span>Not yet</span></span>' : portal_state_text($tone, $value)) . '</li>';
            }
            return $html . '</ul>';

        case 'group':
            $names = array_column(portal_list_rows($step), 'Name');
            $html = '';
            foreach (array_slice($names, 0, 6) as $n) {
                $html .= '<span class="sp-avatar">' . e(portal_initials((string) $n)) . '</span>';
            }
            return $html !== '' ? '<div class="rw-faces" aria-hidden="true">' . $html . '</div>' : '';

        case 'assignment':
            $html = '';
            foreach (['Research adviser' => ['Adviser', 'Adviser response'], 'Research coordinator' => ['Coordinator', 'Coordinator response']] as $row => [$role, $answer]) {
                $name = (string) ($step['rows'][$row] ?? '');
                $html .= $name === '' ? '' : '<li><b>' . e($name) . '</b><small>' . e($role . (str_starts_with((string) ($step['rows'][$answer] ?? ''), 'Accepted') ? '' : ', ' . lcfirst((string) ($step['rows'][$answer] ?? 'waiting')))) . '</small></li>';
            }
            return $html !== '' ? '<ul class="rw-people">' . $html . '</ul>' : '';

        case 'chapters':
            $sent = array_column(portal_list_rows($step), null, 'Chapter');
            $byNumber = array_column($more['chapters']['chapters'] ?? [], null, 'number');
            $html = '';
            foreach ([1 => 'Introduction and background', 2 => 'Review of related literature', 3 => 'Methodology'] as $n => $topic) {
                $c = $byNumber[$n] ?? null;
                $status = strtolower((string) ($c['latest']['status'] ?? $sent['Chapter ' . $n]['Status'] ?? ''));
                $version = $c['latest']['version'] ?? ltrim((string) ($sent['Chapter ' . $n]['Version'] ?? ''), 'v');
                [$tone, $text, $note] = match (true) {
                    $status === 'accepted' => ['done', 'Accepted', 'Version ' . $version],
                    $status === 'needs revision' => ['attention', 'For revision', !empty($c['can_submit']) ? 'Send version ' . $c['next_version'] : 'Version ' . $version],
                    $status !== '' => ['waiting', 'Under review', 'Version ' . $version],
                    !empty($c['can_submit']) => ['current', 'Ready to send', $topic],
                    $c !== null && strcasecmp((string) $c['reason'], 'Adviser Approval Required') === 0 => ['locked', 'Locked', 'Needs its progress update first'],
                    default => $state === 'locked' || $c !== null ? ['locked', 'Locked', $topic] : ['locked', 'Not sent', $topic],
                };
                $html .= '<li><span><b>Chapter ' . $n . '</b><small>' . e($note) . '</small></span>' . portal_state_text($tone, $text) . '</li>';
            }
            $remark = $step['remarks'][0] ?? null;
            return '<ul class="rw-rows">' . $html . '</ul>'
                . ($remark ? '<p class="rw-quote"><b>' . e((string) $remark['from']) . '</b>' . e(mb_strimwidth((string) $remark['text'], 0, 160, '…')) . '</p>' : '');

        case 'progress':
            $rows = portal_list_rows($step);
            if (!$rows) { // the plan does not exist yet: the milestones every group gets
                $rows = array_map(static fn(string $m): array => ['Milestone' => $m, 'Progress' => '0%'], ['Chapter 1', 'Chapter 2', 'Chapter 3', 'Chapter 4', 'Chapter 5', 'System Development', 'Testing', 'Documentation']);
            }
            $html = '';
            foreach (array_slice($rows, 0, 8) as $r) {
                $pct = max(0, min(100, (int) $r['Progress']));
                $short = str_replace(['Chapter ', 'System Development', 'Documentation'], ['Ch ', 'System', 'Docs'], (string) $r['Milestone']);
                $html .= '<li><i><u style="height:' . $pct . '%"></u></i><span aria-hidden="true">' . e($short) . '</span><span class="visually-hidden">' . e((string) $r['Milestone']) . ', ' . $pct . '%</span></li>';
            }
            return '<ul class="rw-bars">' . $html . '</ul>';

        case 'consultations':
            $last = $more['consultations']['entries'][0] ?? null;
            if ($last === null) {
                return $state === 'current' ? '<p class="rw-de">Write down what you discussed and what comes next. Your adviser confirms it.</p>' : '';
            }
            return '<p class="rw-quote"><b>' . e(portal_date($last['date']) . ', ' . lcfirst((string) $last['mode'])) . '</b>' . e(mb_strimwidth((string) $last['topics'], 0, 110, '…')) . '</p>';

        case 'panel':
            $html = '';
            if ($d = portal_card_defense($step)) {
                $at = strtotime($d['Date and time']);
                $html .= '<div class="rw-when"><span class="rw-date" aria-hidden="true"><span>' . date('M', $at) . '</span><b>' . date('j', $at) . '</b></span><div><b>' . e($d['Defense'] === 'Pre-Oral' ? 'Proposal Defense' : (string) $d['Defense']) . '</b><span>' . e(date('l, M j, Y, g:i A', $at)) . '</span><span>' . e((string) ($d['Venue'] ?: 'Venue to be announced')) . '</span></div></div>';
            }
            $app = $more['panel']['application'] ?? null;
            // A schedule says enough, unless a new application was started (it has a reference then).
            if (is_array($app) && !empty($app['editable']) && ($html === '' || $app['ref'] !== '') && !in_array($state, ['done', 'locked'], true)) {
                $missing = array_values(array_filter($app['documents'], static fn(array $x): bool => empty($x['uploaded'])));
                $total = max(1, count($app['documents']));
                $have = $total - count($missing);
                $label = (string) (array_column($more['panel']['defense_types'] ?? [], 'label', 'value')[$app['defense_type']] ?? $app['defense_type']);
                $html .= '<div class="rw-two">' . ($html === '' ? '<div class="rw-box"><b>' . e($label !== '' ? $label : 'Defense application') . '</b><small>' . e(!empty($app['eligible']) ? 'Your group can apply now' : ((string) $app['eligibility_message'] ?: 'Not ready yet')) . '</small></div>' : '')
                    . '<div class="rw-box"><b>' . $have . ' of ' . $total . ' documents</b><div class="rw-meter"><i style="width:' . (int) round($have / $total * 100) . '%"></i></div><small' . ($missing ? ' class="rw-need"' : '') . '>' . e($missing ? 'Missing: ' . preg_replace('/ \(.*\)$/', '', (string) $missing[0]['label']) : 'Both uploaded') . '</small></div></div>';
            } elseif ($html === '') {
                $html = '<div class="rw-two"><div class="rw-box"><b>Proposal Defense</b><small>After Chapters 1 to 3 are accepted</small></div><div class="rw-box"><b>Final Defense</b><small>After your adviser recommends your group</small></div></div>';
            }
            return $html;

        case 'payment':
            $html = '';
            foreach (portal_payment_status($more['payment'] ?? null, $steps)[2] as $i => [$tone, $text]) {
                $html .= '<li><b>Research ' . ($i + 1) . '</b>' . portal_state_text($tone, $text) . '</li>';
            }
            return '<ul class="rw-rows is-stacked">' . $html . '</ul>';

        case 'clearance':
            $html = '';
            foreach (portal_card_clearances($steps, $more) as $i => $items) {
                $done = count(array_filter($items, static fn(array $x): bool => $x['state'] === 'done'));
                $html .= '<div class="rw-box"><b>Research ' . ($i + 1) . '</b><div class="rw-meter"><i style="width:' . (int) round($done / count($items) * 100) . '%"></i></div><ul class="rw-ticks">';
                foreach ($items as $x) {
                    $html .= '<li class="is-' . e($x['state']) . '">' . portal_lucide(['done' => 'check', 'wait' => 'clock', 'fix' => 'circle-alert'][$x['state']] ?? 'circle-dot') . '<span>' . e($x['label'])
                        . '<span class="visually-hidden">, ' . e(['done' => 'done', 'wait' => 'waiting', 'fix' => 'needs your action', 'todo' => 'to do'][$x['state']] ?? 'not yet') . '</span></span></li>';
                }
                $html .= '</ul></div>';
            }
            return '<div class="rw-two">' . $html . '</div>';
    }
    return '';
}

/** Checklist items of the two clearances. Without the details from SMS 2 only a finished clearance is ticked. */
function portal_card_clearances(array $steps, array $more): array
{
    $byKey = portal_steps_by_key($steps);
    $lists = [];
    foreach (['research_1' => ['clearance_r1', ['Chapters 1 to 3 accepted']], 'research_2' => ['clearance', ['Research 1 clearance done', 'Final manuscript approved']]] as $stage => [$stepKey, $first]) {
        $s = array_values(array_filter($more['clearance']['stages'] ?? [], static fn(array $x): bool => $x['stage'] === $stage))[0] ?? null;
        if ($s !== null && !empty($more['clearance']['available'])) {
            $lists[] = portal_clearance_items($s, $more['payment'] ?? null, $more['chapters'] ?? null, $more['manuscript'] ?? null, $more['clearance']['stages']);
            continue;
        }
        $state = ($byKey[$stepKey]['state'] ?? '') === 'done' ? 'done' : 'locked';
        $lists[] = array_map(static fn(string $label): array => ['state' => $state, 'label' => $label, 'detail' => ''], [...$first, 'College payment approved', 'Signed form uploaded', 'Approved by CRAD']);
    }
    return $lists;
}

/** Bottom line of a card: a deadline, what is still needed, or who checks it. Escaped HTML. */
function portal_card_foot(string $do, array $steps, array $more): string
{
    $step = portal_step_of($do, $steps);
    $state = portal_card_status($do, $steps, $more)[0];
    if ($state === 'locked') {
        return portal_state_text('locked', portal_card_after($do));
    }
    $need = static fn(string $text): string => '<span class="rw-need">' . e($text) . '</span>';
    $remark = $step['remarks'][0] ?? null;
    $targets = array_column(portal_list_rows(portal_steps_by_key($steps)['progress'] ?? null), null, 'Milestone');
    switch ($do) {
        case 'proposal':
            return match ($state) {
                'current' => $need('Fill in CRAD Form S2'),
                'attention' => $need('Read the remarks, then send it again'),
                'waiting' => 'You get a notification at each review',
                default => 'Group title on record',
            };
        case 'group':
            $n = count($step['list']['rows'] ?? []);
            return $state === 'attention' ? $need('Fix it and send it again') : ($n ? $n . ' member' . ($n === 1 ? '' : 's') : $need('Add your members'));
        case 'assignment':
            return e(['done' => 'Both accepted', 'attention' => 'The Department Head will assign again'][$state] ?? 'Waiting for the Department Head');
        case 'chapters':
            foreach ($more['chapters']['chapters'] ?? [] as $c) {
                if (!empty($c['can_submit'])) {
                    $target = (string) ($targets['Chapter ' . $c['number']]['Target'] ?? '');
                    return $need('Send Chapter ' . $c['number'] . ($target !== '' ? ', target ' . $target : ''));
                }
            }
            return 'Checked by the Grammarian';
        case 'progress':
            foreach ($targets as $name => $r) {
                if ((int) $r['Progress'] < 100 && $r['Target'] !== '') {
                    return e('Next target: ' . $name . ', ' . $r['Target']);
                }
            }
            return $state === 'done' ? 'Every milestone is finished' : 'Reviewed by your adviser';
        case 'consultations':
            $n = count($more['consultations']['entries'] ?? []);
            return $state === 'attention' ? $need('Read the remark and log it again') : ($n ? $n . ($n === 1 ? ' entry' : ' entries') : 'Log your next meeting');
        case 'panel':
            $app = $more['panel']['application'] ?? null;
            $d = portal_card_defense($step);
            $panel = $d ? count(array_filter(array_map('trim', explode(',', (string) ($d['Panel'] ?? ''))))) : 0;
            return match (true) {
                $state === 'attention' => $need('Read the remarks and apply again'),
                $panel > 0 => $panel . ' panel member' . ($panel === 1 ? '' : 's'),
                $d !== null => 'Panel to be announced',
                $state === 'current' && !empty($app['eligible']) => $need('Save the details, upload both files, then submit'),
                default => 'The schedule and panel appear here once set',
            };
        case 'payment':
            return match ($state) {
                'current' => $need('Upload your receipt'),
                'attention' => $need(in_array('draft', array_column($more['payment']['stages'] ?? [], 'status'), true) ? 'Check the O.R. numbers, then send it' : 'Upload the receipt again'),
                default => ($more['payment']['source'] ?? '') === 'pms' ? 'Paid through PMS' : 'Checked by Admin',
            };
        case 'clearance':
            foreach (portal_card_clearances($steps, $more) as $i => $items) {
                foreach ($items as $x) {
                    if (in_array($x['state'], ['todo', 'fix'], true)) {
                        return $need('Research ' . ($i + 1) . ': ' . lcfirst($x['detail'] !== '' ? $x['detail'] : $x['label']));
                    }
                }
            }
            return 'Approved by the CRAD Officer';
    }
    return e($remark && $state === 'attention' ? 'Read the remarks' : '');
}

/** One card. $isNext is the step SMS 2 says comes next: it gets the solid blue. */
function portal_research_card(string $do, array $steps, array $more, bool $isNext): string
{
    [$icon, $accent, $title, $text] = portal_card_list()[$do];
    [$state, $status] = portal_card_status($do, $steps, $more);
    $isSmall = in_array($do, ['manuscript', 'revisions', 'repository'], true);
    $open = !$isNext && in_array($state, ['current', 'attention'], true);
    $badge = '<span class="rw-badge is-' . e($state) . '">' . portal_state_icon($state) . '<span><span class="visually-hidden">Status: </span>' . e($status) . '</span></span>';
    $go = '<span class="rw-go">' . portal_lucide('arrow-up-right') . '</span>';
    $ic = '<span class="rw-ic">' . portal_lucide($icon) . '</span>';
    $head = '<h2><a href="crad/step.php?do=' . e($do) . '">' . e($title) . '</a></h2><p class="rw-de">' . e($do === 'registry' && $state === 'locked' ? portal_card_after($do) : $text) . '</p>';
    $class = 'rw-card sp-qa-' . $accent . ' rw-' . $do . ' is-' . $state . ($isNext ? ' is-next' : '') . ($open ? ' is-open' : '') . ($isSmall ? ' is-small' : '');
    $attrs = ' class="' . e($class) . '" data-rw-card="' . e($do) . '" data-state="' . e($state) . '" data-status="' . e($status) . '"';

    if ($do === 'registry') { // one line: the number is the content
        $number = (string) (portal_step_of($do, $steps)['rows']['Official group no.'] ?? '');
        return '<article' . $attrs . '>' . $ic . '<div class="rw-tx">' . $head . '</div>' . ($number !== '' && $state === 'done' ? '<b class="rw-number">' . e($number) . '</b>' : $badge) . $go . '</article>';
    }
    $body = portal_card_body($do, $steps, $more);
    $foot = $isSmall && $state !== 'locked' ? $badge : portal_card_foot($do, $steps, $more);
    return '<article' . $attrs . '><div class="rw-hd">' . $ic . ($isSmall ? '<div class="rw-tx">' . $head . '</div>' : ($state === 'locked' ? '' : $badge)) . '</div>'
        . ($isSmall ? '' : '<div class="rw-tx">' . $head . '</div>')
        . ($body !== '' ? '<div class="rw-ex">' . $body . '</div>' : '')
        . '<div class="rw-ft"><span>' . $foot . '</span>' . $go . '</div></article>';
}

/**
 * @param array $statement GET me/research/statement
 * @param array $more      details by name (see the top of this file); [] before they are loaded
 */
function portal_research_cards(array $statement, array $more = []): string
{
    $next = $statement['summary']['next_step'] ?? null;
    $nextDo = $next !== null ? portal_step_for_key((string) $next) : '';
    $html = '';
    foreach (array_keys(portal_card_list()) as $do) {
        $html .= portal_research_card($do, $statement['steps'], $more, $do === $nextDo);
    }
    return $html;
}

/** The blue band of My Research: next step, and one bar per step. */
function portal_research_band(array $statement): string
{
    $steps = $statement['steps'];
    $next = portal_next_step($statement);
    $done = count(array_filter($steps, static fn(array $s): bool => $s['state'] === 'done'));
    $later = count(array_filter($steps, static fn(array $s): bool => $s['state'] === 'locked'));
    $words = ['done' => 'done', 'waiting' => 'in review', 'attention' => 'needs action', 'current' => 'open now', 'locked' => 'opens later'];
    $bars = '';
    foreach ($steps as $s) {
        $bars .= '<li class="is-' . e($s['state']) . '" title="' . e(portal_step_short($s)) . '"><span class="visually-hidden">' . e(portal_step_short($s) . ', ' . ($words[$s['state']] ?? $s['state'])) . '</span></li>';
    }
    return '<div class="rw-band-top"><div><h1>My Research</h1><p>Everything you need for your research journey, all in one place.</p></div>'
        . '<div class="rw-band-next">' . ($next
            ? '<span>Next: ' . e(portal_step_headline($next)) . '</span><a class="btn btn-primary" href="crad/step.php?do=' . e(portal_step_for_key((string) $next['key'])) . '">Open<span class="visually-hidden"> ' . e(portal_step_short($next)) . '</span></a>'
            : '<span>Every step is complete.</span>') . '</div></div>'
        . '<p class="rw-count"><span>' . $done . ' of ' . count($steps) . ' steps done</span><span>' . (count($steps) - $done - $later) . ' open, ' . $later . ' later</span></p>'
        . '<ol class="rw-seg" style="--n:' . count($steps) . '">' . $bars . '</ol>';
}

/** Details the statement does not have. Only asked for once chapters are open: before that every card below is locked. */
function portal_research_details(array $statement): array
{
    if ((portal_steps_by_key($statement['steps'])['chapters']['state'] ?? 'locked') === 'locked') {
        return [];
    }
    return array_filter([
        'chapters' => portal_api('me/research/chapters'),
        'panel' => portal_api('me/research/panel'),
        'payment' => portal_api('me/research/payment'),
        'clearance' => portal_api('me/research/clearance-form'),
        'manuscript' => portal_api('me/research/manuscript'),
        'consultations' => portal_api('me/research/consultations'),
    ], 'is_array');
}
