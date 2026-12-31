<?php
/**
 * Dashboard in the new design (included by dashboard.php, which loads the data).
 * Order: what to do now and how far the group is, then the research, dates and news, then the student's details.
 */
require_once __DIR__ . '/../../modules/crad/quick-actions.php';
$steps = is_array($statement) ? ($statement['steps'] ?? []) : [];
$hello = 'Hi, ' . ($firstName ?: 'Student') . '.';
ob_start(); ?>
<div class="sp-band-text">
    <p class="sp-band-hello"><?= e($hello) ?><?php if ($steps): ?> <?= e((string) ($summary['steps_done'] ?? 0)) ?> of <?= e((string) ($summary['steps_total'] ?? count($steps))) ?> steps done.<?php endif; ?></p>
    <?php if ($nextStep): ?>
        <h1><?= e(portal_step_headline($nextStep)) ?></h1>
        <p><?= e(portal_step_text($nextStep)) ?></p>
        <?php if ($button = portal_step_button($nextStep)): ?>
            <a class="btn btn-primary" href="<?= e($button['href']) ?>"><i class="fa-solid fa-arrow-right"></i><?= e($button['label']) ?></a>
        <?php endif; ?>
    <?php elseif ($steps): ?>
        <h1>All steps are complete</h1>
        <p>Great work. Nothing to do right now.</p>
    <?php else: ?>
        <h1>Welcome to your portal</h1>
        <p>Your research steps could not be loaded right now. Please refresh the page or try again later.</p>
    <?php endif; ?>
</div>
<?= portal_step_track($steps, $nextStep['key'] ?? null) ?>
<?php
portal_header('Dashboard', 'dashboard', $user, '', (string) ob_get_clean());

$profile = is_array($me['profile'] ?? null) ? $me['profile'] : [];
$own = static fn(string $k): string => trim((string) ($profile[$k] ?? $student[$k] ?? ''));
$title = trim((string) ($summary['research_title'] ?? $research['title'] ?? ''));
$groupNo = trim((string) ($summary['group_number'] ?? ($research['group']['group_number'] ?? '')));
$rows = [
    ['fa-book-open', 'crad/index.php', $title !== '' ? $title : 'No research title yet', $groupNo !== '' ? 'Group ' . $groupNo : 'No group number yet', '<b class="sp-row-num">' . $progress . '%</b> overall'],
    ['fa-user-tie', 'crad/index.php', $adviser ?: 'For assignment', 'Adviser', ''],
    ['fa-person-chalkboard', 'crad/defenses.php', 'Next defense', $upcoming ? portal_date($upcoming['starts_at'], 'D, M j, g:i A') . (!empty($upcoming['venue']) ? ', ' . $upcoming['venue'] : '') : 'Not scheduled', ''],
    ['fa-receipt', 'crad/clearance.php', 'College payment', '', portal_status_badge($latestPayment['status'] ?? 'Not uploaded')],
    ['fa-clipboard-check', 'crad/clearance.php', 'Research clearance', '', portal_status_badge($latestClearance['status'] ?? 'Not started')],
];
if (isset($pmsBalance) && is_array($pmsBalance)) {
    $balSub = $pmsBalance['available']
        ? ($pmsBalance['cached'] && $pmsBalance['cached_at']
            ? 'Last saved ' . date('M j, Y g:i A', $pmsBalance['cached_at'])
            : ($pmsBalance['has_due'] ? 'View SOA or pay online' : 'All balances settled'))
        : 'Payments service temporarily unavailable';
    $balSide = $pmsBalance['available']
        ? '<b class="sp-row-num">' . e($pmsBalance['balance']) . '</b>'
        : portal_status_badge('Unavailable');
    $rows[] = ['fa-wallet', 'payment/index.php', 'Account Balance', $balSub, $balSide];
}
$about = [
    'Course' => $own('program'), 'Student ID' => $own('student_id') ?: (string) ($user['student_id'] ?? ''), 'Year level' => portal_year_level($own('year_level')),
    'Section' => $own('section'), 'School year' => $own('school_year') !== '' ? 'AY ' . $own('school_year') : '', 'Admission type' => $own('standing'),
];
?>
<div class="sp-cols">
    <div>
        <section aria-labelledby="homeResearch">
            <div class="sp-section-h"><h2 id="homeResearch">Your research</h2><a href="crad/index.php" class="sp-link-more">All steps</a></div>
            <ul class="sp-rows">
                <?php foreach ($rows as [$icon, $href, $main, $sub, $side]): ?>
                    <li><a href="<?= e($href) ?>">
                        <span class="sp-row-ic" aria-hidden="true"><i class="fa-solid <?= e($icon) ?>"></i></span>
                        <span class="sp-row-text"><b><?= e($main) ?></b><?php if ($sub !== ''): ?><small><?= e($sub) ?></small><?php endif; ?></span>
                        <?php if ($side !== ''): ?><span class="sp-row-side"><?= $side ?></span><?php endif; ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section aria-labelledby="homeNews">
            <div class="sp-section-h"><h2 id="homeNews">Announcements</h2><a href="index.php" class="sp-link-more">View all</a></div>
            <?php if (!$announcements): ?><?= portal_empty('No announcements right now.') ?><?php else: ?>
            <ul class="sp-rows">
                <?php foreach ($announcements as $i => $a): $ts = strtotime((string) ($a['posted_at'] ?? '')) ?: null; $img = $i === 0 ? portal_announcement_image_url($a) : null; ?>
                    <li><a href="index.php#ann-<?= e((string) (int) ($a['id'] ?? 0)) ?>">
                        <?php if ($ts): ?><span class="sp-date-tile" aria-hidden="true"><small><?= date('M', $ts) ?></small><b><?= date('j', $ts) ?></b></span>
                        <?php else: ?><span class="sp-row-ic" aria-hidden="true"><i class="fa-solid fa-bullhorn"></i></span><?php endif; ?>
                        <span class="sp-row-text"><b><?= e((string) $a['title']) ?></b><small><?= e((string) ($a['category'] ?? '')) ?><?= !empty($a['posted_by']) ? ', from ' . e((string) $a['posted_by']) : '' ?></small></span>
                        <?php if ($img !== null): ?><img class="sp-row-img" src="<?= e($img) ?>" alt="" loading="lazy"><?php endif; ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
    </div>
    <div>
        <section aria-labelledby="homeDates">
            <div class="sp-section-h"><h2 id="homeDates">Coming up</h2><a href="crad/calendar.php" class="sp-link-more">Open calendar</a></div>
            <?= $deadlines ? portal_date_list($deadlines) : portal_empty('Nothing is due right now. Defense schedules and milestone dates appear here.') ?>
        </section>
        <section aria-labelledby="homeUpdates">
            <div class="sp-section-h"><h2 id="homeUpdates">Latest updates</h2><a href="notifications.php" class="sp-link-more">All</a></div>
            <?php if ($notifications): ?>
                <ul class="list-unstyled mb-0 portal-feed">
                    <?php foreach ($notifications as $n): ?>
                        <li class="<?= $n['read_at'] ? '' : 'unread' ?>"><strong><?= e($n['title']) ?></strong><br><span class="small text-muted"><?= e($n['body']) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= portal_empty('No updates yet. Updates from the college appear here as they happen.') ?>
            <?php endif; ?>
        </section>
        <section aria-labelledby="homeAbout">
            <div class="sp-section-h"><h2 id="homeAbout">Your details</h2><a href="profile.php" class="sp-link-more">My profile</a></div>
            <dl class="sp-about">
                <?php foreach ($about as $label => $value): ?>
                    <div><dt><?= e($label) ?></dt><dd><?= $value !== '' ? e($value) : '<span class="hs-none">Not on file</span>' ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>
</div>
<section class="sp-quick" aria-labelledby="homeQuick">
    <div class="sp-section-h"><h2 id="homeQuick">Quick actions</h2></div>
    <?= portal_quick_actions(portal_sms2_actions(), $steps, $latestPayment['status'] ?? null, $latestClearance['status'] ?? null) ?>
</section>
<?php portal_footer();
