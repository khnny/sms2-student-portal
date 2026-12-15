<?php
/** Calendar: defense schedules, milestone target dates and the target completion date, one month at a time. */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/crad/research-dates.php';
$user = portal_require_login();

$dates = portal_research_dates(portal_api('me/defenses') ?? [], portal_api('me/research/timeline') ?? [], portal_api('me/research') ?? []);
$open = portal_open_dates($dates);

$asked = is_string($_GET['m'] ?? null) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $_GET['m']) ? $_GET['m'] : date('Y-m');
$month = new DateTimeImmutable($asked . '-01');
$byDay = [];
foreach ($dates as $d) {
    $byDay[$d['date']][] = $d;
}
$inMonth = array_values(array_filter($dates, static fn(array $d): bool => str_starts_with($d['date'], $asked)));
$day = $month->modify('-' . $month->format('w') . ' days'); // the Sunday on or before the 1st
$weeks = (int) ceil(((int) $month->format('w') + (int) $month->format('t')) / 7);
$today = date('Y-m-d');
$link = static fn(DateTimeImmutable $m): string => 'crad/calendar.php?m=' . $m->format('Y-m');

portal_header('Calendar', 'crad/calendar.php', $user, 'Your defense schedules and research deadlines.');
?>
<div class="row g-3">
    <div class="col-xl-8">
        <section class="portal-card" aria-label="Month">
            <div class="sp-cal-head">
                <h2><?= e($month->format('F Y')) ?></h2>
                <?php if ($asked !== date('Y-m')): ?><a class="btn btn-sm btn-soft" href="crad/calendar.php">Today</a><?php endif; ?>
                <a class="sp-icon-btn" href="<?= e($link($month->modify('-1 month'))) ?>" aria-label="Previous month"><i class="fa-solid fa-chevron-left"></i></a>
                <a class="sp-icon-btn" href="<?= e($link($month->modify('+1 month'))) ?>" aria-label="Next month"><i class="fa-solid fa-chevron-right"></i></a>
            </div>
            <table class="sp-cal">
                <thead><tr><?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $w): ?><th scope="col" abbr="<?= $w ?>"><?= substr($w, 0, 3) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php for ($w = 0; $w < $weeks; $w++): ?>
                    <tr>
                    <?php for ($i = 0; $i < 7; $i++): $key = $day->format('Y-m-d'); $items = $byDay[$key] ?? []; ?>
                        <td class="<?= $day->format('Y-m') !== $asked ? 'is-out' : '' ?><?= $key === $today ? ' is-today' : '' ?>">
                            <span class="sp-cal-day"<?= $key === $today ? ' aria-current="date"' : '' ?>><?= $day->format('j') ?></span>
                            <?php foreach (array_slice($items, 0, 3) as $d): ?>
                                <a class="sp-cal-item is-<?= e($d['kind']) ?> is-<?= e($d['state']) ?>" href="<?= e($d['href']) ?>" title="<?= e($d['title'] . ($d['time'] !== '' ? ', ' . $d['time'] : '') . ' (' . portal_days_text($d) . ')') ?>"><span><?= e($d['title']) ?></span></a>
                            <?php endforeach; ?>
                            <?php if (count($items) > 3): ?><span class="sp-cal-more">+<?= count($items) - 3 ?><span> more</span></span><?php endif; ?>
                        </td>
                    <?php $day = $day->modify('+1 day'); endfor; ?>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
            <ul class="sp-cal-key">
                <li class="is-defense">Defense</li>
                <li class="is-milestone">Milestone</li>
                <li class="is-plan">Target completion</li>
                <li class="is-overdue">Overdue</li>
            </ul>
            <?php if ($inMonth): ?>
                <div class="sp-cal-month"><h3><?= e($month->format('F')) ?> dates</h3><?= portal_date_list($inMonth) ?></div>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-4">
        <section class="portal-card">
            <div class="sp-section-h"><h2>Upcoming deadlines</h2></div>
            <?php if ($open): ?>
                <?= portal_date_list(array_slice($open, 0, 8)) ?>
            <?php elseif ($dates): ?>
                <?= portal_empty('Nothing is due right now.') ?>
            <?php else: ?>
                <?= portal_empty('No dates yet. Milestone dates from your adviser and defense schedules from CRAD will appear here.') ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php portal_footer();
