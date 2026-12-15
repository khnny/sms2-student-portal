<?php
/**
 * Every research date of a student in one list: defense schedules, milestone target dates and the target
 * completion date. Used by the calendar page and the "Upcoming deadlines" card on the Dashboard.
 *
 * Milestone and completion dates are set by the adviser in SMS 2 (Research Progress Monitoring).
 */
declare(strict_types=1);

const PORTAL_DATE_SOON_DAYS = 7;

/**
 * @param array $defenses GET me/defenses
 * @param array $timeline GET me/research/timeline
 * @param array $research GET me/research
 * @return list<array{date: string, time: string, title: string, detail: string, kind: string, state: string, days: int, href: string}>
 *         sorted by date. kind: defense, milestone or plan. state: overdue, soon, later, review (with the adviser) or done
 */
function portal_research_dates(array $defenses, array $timeline, array $research, ?string $today = null): array
{
    $today = $today ?? date('Y-m-d');
    $base = new DateTimeImmutable($today);
    $out = [];
    $add = static function (?string $when, string $kind, string $title, string $detail, string $href, string $state = '') use (&$out, $base): void {
        $ts = $when !== null && $when !== '' ? strtotime($when) : false;
        if ($ts === false) {
            return;
        }
        $date = date('Y-m-d', $ts);
        $days = (int) $base->diff(new DateTimeImmutable($date))->format('%r%a');
        if ($state === '') {
            $state = $days < 0 ? 'overdue' : ($days <= PORTAL_DATE_SOON_DAYS ? 'soon' : 'later');
        }
        $out[] = ['date' => $date, 'time' => $kind === 'defense' ? date('g:i A', $ts) : '', 'title' => $title, 'detail' => $detail, 'kind' => $kind, 'state' => $state, 'days' => $days, 'href' => $href];
    };

    foreach ($defenses as $d) {
        $status = strtolower((string) ($d['status'] ?? ''));
        if (str_contains($status, 'cancel')) {
            continue;
        }
        // A defense that has passed is finished, never overdue.
        $past = !empty($d['starts_at']) && date('Y-m-d', strtotime((string) $d['starts_at']) ?: 0) < $today;
        $type = trim((string) ($d['type'] ?? ''));
        $title = $type === '' ? 'Defense' : (stripos($type, 'defense') !== false ? $type : $type . ' Defense');
        $add($d['starts_at'] ?? null, 'defense', $title, (string) ($d['venue'] ?: 'Venue to be announced'), 'crad/defenses.php', $past || $status === 'completed' ? 'done' : '');
    }
    foreach ($timeline as $m) {
        $state = match ((string) ($m['status'] ?? '')) {
            'Approved', 'Completed' => 'done',
            'Submitted for Review' => 'review',
            default => '',
        };
        $detail = match ($state) {
            'done' => (string) $m['status'],
            'review' => 'With your adviser for review',
            default => (string) ($m['status'] ?: 'Not Started') . ', ' . (int) round((float) ($m['progress'] ?? 0)) . '%',
        };
        $add($m['target_date'] ?? null, 'milestone', (string) $m['name'], $detail, 'crad/step.php?do=progress', $state);
    }
    $plan = $research['plan'] ?? null;
    if (is_array($plan)) {
        $add($plan['target_completion_date'] ?? null, 'plan', 'Target completion', 'Whole research', 'crad/index.php', ($plan['status'] ?? '') === 'Completed' ? 'done' : '');
    }
    usort($out, static fn(array $a, array $b): int => [$a['date'], $a['kind'] !== 'defense'] <=> [$b['date'], $b['kind'] !== 'defense']);
    return $out;
}

/** Dates that still need attention: overdue first, then the nearest. */
function portal_open_dates(array $dates): array
{
    return array_values(array_filter($dates, static fn(array $d): bool => in_array($d['state'], ['overdue', 'soon', 'later'], true)));
}

/** "4 days late", "Today", "Tomorrow", "In 5 days" */
function portal_days_text(array $d): string
{
    if ($d['state'] === 'done') {
        return 'Done';
    }
    if ($d['state'] === 'review') {
        return 'In review';
    }
    $n = $d['days'];
    return match (true) {
        $n < 0 => abs($n) . ' day' . ($n === -1 ? '' : 's') . ' late',
        $n === 0 => 'Today',
        $n === 1 => 'Tomorrow',
        default => 'In ' . $n . ' days',
    };
}

/** One row per date: date tile, what it is, and how near it is. */
function portal_date_list(array $dates): string
{
    $html = '<ul class="sp-dates">';
    foreach ($dates as $d) {
        $ts = strtotime($d['date']);
        $html .= '<li class="is-' . e($d['state']) . '"><a href="' . e($d['href']) . '">'
            . '<span class="sp-date-tile"><small>' . date('M', $ts) . '</small><b>' . date('j', $ts) . '</b></span>'
            . '<span class="sp-date-text"><b>' . e($d['title']) . '</b><small>' . e(($d['time'] !== '' ? $d['time'] . ', ' : '') . $d['detail']) . '</small></span>'
            . '<span class="sp-date-when">' . e(portal_days_text($d)) . '</span></a></li>';
    }
    return $html . '</ul>';
}
