<?php
/**
 * Home summary for the Dashboard, same layout as the SMS 2 home summary:
 * a profile card and an adviser/section card side by side (about 2:1, stacked on
 * phones), then a large Announcements card whose newest item is shown as a banner.
 *
 * Data: GET me (profile), GET me/research (adviser), GET announcements.
 * Banner images go through announcement-image.php, never straight from SMS 2.
 * Announcements without an image (or from an SMS 2 that does not send
 * has_image yet) get a text banner in the BCP navy style.
 */
declare(strict_types=1);

/** Portal URL of an announcement's banner image, or null when it has none. */
function portal_announcement_image_url(array $a): ?string
{
    if (empty($a['has_image']) || (int) ($a['id'] ?? 0) <= 0) {
        return null;
    }
    $v = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($a['image_version'] ?? '1')) ?: '1';
    return 'announcement-image.php?id=' . (int) $a['id'] . '&v=' . rawurlencode(substr($v, 0, 64));
}

/** "4" -> "4th Year"; anything else is shown as given. */
function portal_year_level(?string $year): string
{
    $year = trim((string) $year);
    if (!preg_match('/^\d{1,2}$/', $year)) {
        return $year;
    }
    $n = (int) $year;
    $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
    return $n . $suffix . ' Year';
}

function portal_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn(string $p): bool => $p !== '' && ctype_alpha(mb_substr($p, 0, 1))));
    if (!$parts) {
        return '?';
    }
    $first = mb_strtoupper(mb_substr($parts[0], 0, 1));
    $last = count($parts) > 1 ? mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)) : '';
    return $first . $last;
}

/**
 * @param array      $user          the signed-in user (session)
 * @param array|null $me            GET me
 * @param array|null $research      GET me/research
 * @param array      $announcements GET announcements (newest first)
 * @param array      $fallback      program/section/school_year from the research statement, used when GET me lacks them
 */
function portal_home_summary(array $user, ?array $me, ?array $research, array $announcements, array $fallback = []): string
{
    $p = is_array($me['profile'] ?? null) ? $me['profile'] : [];
    $val = static fn(string $k): string => trim((string) ($p[$k] ?? $fallback[$k] ?? ''));
    $name = $val('name') !== '' ? $val('name') : (string) ($user['name'] ?? 'Student');
    $studentId = $val('student_id') !== '' ? $val('student_id') : (string) ($user['student_id'] ?? '');
    $dash = static fn(string $v): string => $v !== '' ? e($v) : '<span class="hs-none">Not on file</span>';
    $adviser = trim((string) ($research['group']['adviser'] ?? $fallback['adviser'] ?? ''));
    $group = trim((string) ($research['group']['group_number'] ?? ''));

    $rows = [
        'Course' => $val('program'),
        'Admission type' => $val('standing'),
        'Student ID' => $studentId,
        'Year level' => portal_year_level($val('year_level')),
    ];

    ob_start();
    ?>
<div class="hs-row">
    <section class="portal-card hs-profile" aria-label="My profile">
        <div class="hs-avatar" aria-hidden="true"><?= e(portal_initials($name)) ?></div>
        <div class="hs-profile-main">
            <div class="hs-kicker">Student</div>
            <h2 class="hs-name"><?= e($name) ?></h2>
            <dl class="hs-facts">
                <?php foreach ($rows as $label => $value): ?>
                    <div><dt><?= e($label) ?></dt><dd><?= $dash($value) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>
    </section>
    <section class="portal-card hs-role" aria-label="Adviser and section">
        <div class="hs-role-item">
            <span class="hs-role-ic" aria-hidden="true"><i class="fa-solid fa-user-tie"></i></span>
            <div class="min-w-0">
                <div class="hs-kicker">Adviser</div>
                <div class="hs-role-value"><?= $adviser !== '' ? e($adviser) : '<span class="hs-none">For assignment</span>' ?></div>
                <?php if ($group !== ''): ?><div class="hs-role-sub">Group <?= e($group) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="hs-role-item">
            <span class="hs-role-ic" aria-hidden="true"><i class="fa-solid fa-users-rectangle"></i></span>
            <div class="min-w-0">
                <div class="hs-kicker">My section</div>
                <div class="hs-role-value"><?= $dash($val('section')) ?></div>
                <?php if ($val('school_year') !== ''): ?><div class="hs-role-sub">AY <?= e($val('school_year')) ?></div><?php endif; ?>
            </div>
        </div>
    </section>
</div>
<section class="portal-card hs-ann" aria-label="Announcements">
    <div class="sp-section-h"><h2>Announcements</h2><a href="index.php" class="sp-link-more">View all</a></div>
    <?php if (!$announcements): ?>
        <?= portal_empty('No announcements right now.') ?>
    <?php else: $top = $announcements[0]; $img = portal_announcement_image_url($top); $ts = strtotime((string) ($top['posted_at'] ?? '')) ?: null; ?>
        <a class="hs-feature" href="index.php#ann-<?= e((string) (int) ($top['id'] ?? 0)) ?>">
            <?php if ($img !== null): ?>
                <img class="hs-banner" src="<?= e($img) ?>" alt="<?= e((string) $top['title']) ?>" loading="lazy">
            <?php else: ?>
                <div class="hs-banner hs-banner-text">
                    <img class="hs-banner-crest" src="assets/img/bcp-crest.png" alt="" aria-hidden="true">
                    <span class="hs-banner-chip"><?= e((string) ($top['category'] ?? 'Announcement')) ?></span>
                    <h3><?= e((string) $top['title']) ?></h3>
                    <p><?= e(mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) ($top['body'] ?? ''))), 0, 180, '…')) ?></p>
                </div>
            <?php endif; ?>
            <div class="hs-feature-meta">
                <?php if ($img !== null): ?><b><?= e((string) $top['title']) ?></b><?php endif; ?>
                <span><?= e($ts ? date('M j, Y', $ts) : (string) ($top['posted_at'] ?? '')) ?><?= !empty($top['posted_by']) ? ' · ' . e((string) $top['posted_by']) : '' ?></span>
            </div>
        </a>
        <?php foreach (array_slice($announcements, 1, 3) as $a): $ts = strtotime((string) ($a['posted_at'] ?? '')) ?: null; ?>
            <a class="hs-ann-item" href="index.php#ann-<?= e((string) (int) ($a['id'] ?? 0)) ?>">
                <span class="hs-ann-title"><?= e((string) $a['title']) ?></span>
                <span class="hs-ann-meta"><span class="sp-chip"><?= e((string) ($a['category'] ?? '')) ?></span><span><?= e($ts ? date('M j, Y', $ts) : '') ?></span></span>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
    <?php
    return (string) ob_get_clean();
}
