<?php
/** Student profile from SMS 2 (Registrar data). */
declare(strict_types=1);
require_once __DIR__ . '/src/core/bootstrap.php';
require_once __DIR__ . '/src/core/layout.php';
$user = portal_require_login();
$me = portal_api('me') ?? [];
$p = $me['profile'] ?? [];
$rows = [
    'Student number' => $p['student_id'] ?? null, 'Name' => $p['name'] ?? $user['name'], 'Email' => $p['email'] ?? $user['email'],
    'Program' => $p['program'] ?? null, 'Year level' => $p['year_level'] ?? null, 'Section' => $p['section'] ?? null,
    'Semester' => $p['semester'] ?? null, 'School year' => $p['school_year'] ?? null, 'Enrollment status' => $p['enrollment_status'] ?? null,
    'Standing' => $p['standing'] ?? null, 'Mobile' => $p['mobile'] ?? null, 'Address' => $p['address'] ?? null,
    'Guardian' => $p['guardian'] ?? null, 'Guardian contact' => $p['guardian_contact'] ?? null,
];
$initials = '';
foreach (array_slice(preg_split('/\s+/', trim((string) ($p['name'] ?? $user['name']))) ?: [], 0, 2) as $part) {
    $initials .= strtoupper(substr($part, 0, 1));
}
portal_header('My profile', 'profile', $user, 'Your student record from the Registrar.');
?>
<section class="portal-card mb-3">
    <div class="sp-profile-head">
        <span class="sp-profile-avatar"><?= e($initials ?: 'ST') ?></span>
        <div class="min-w-0">
            <h2><?= e(($p['name'] ?? '') !== '' ? $p['name'] : $user['name']) ?></h2>
            <div class="text-muted small"><?= e(implode(' · ', array_filter([$p['student_id'] ?? $user['student_id'] ?? '', $p['program'] ?? '', $p['section'] ?? '']))) ?></div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <?php if (!empty($p['enrollment_status'])): ?><?= portal_status_badge($p['enrollment_status']) ?><?php endif; ?>
                <?php if (!empty($p['school_year'])): ?><span class="badge text-bg-light">AY <?= e($p['school_year']) ?></span><?php endif; ?>
            </div>
        </div>
    </div>
</section>
<section class="portal-card">
    <div class="sp-section-h"><h2>Student information</h2></div>
    <dl class="sp-kv">
        <?php foreach ($rows as $label => $value): ?>
            <div><dt><?= e($label) ?></dt><dd><?= ($value ?? '') !== '' ? e((string) $value) : '<span class="hs-none">Not on file</span>' ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if (($p['on_file'] ?? true) === false): ?>
        <?= portal_note('The Registrar has no record for you in SMS 2 yet, so these details are not on file. Ask the Registrar to add your record.', 'fa-triangle-exclamation', 'mt-3') ?>
    <?php else: ?>
    <?= portal_note('Records are kept by the Registrar in SMS 2. Ask the Registrar to correct anything here.', 'fa-circle-info', 'mt-3') ?>
    <?php endif; ?>
</section>
<?php portal_footer();
