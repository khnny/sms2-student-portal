<?php
/** Chapters 1 to 3: one stepper, and the upload form of the chapter that is open (included by crad/step.php). Uses $chapters from GET me/research/chapters. */
$stepper = [];
$current = null;
foreach (($chapters['chapters'] ?? []) as $c) {
    $sent = strtolower((string) ($c['latest']['status'] ?? ''));
    [$key, $label, $icon] = match (true) {
        $sent === 'accepted' => ['done', 'Accepted', 'fa-check'],
        $sent === 'needs revision' => ['fix', 'For revision', 'fa-rotate-left'],
        $sent !== '' => ['wait', 'Under review', 'fa-hourglass-half'],
        !empty($c['can_submit']) => ['open', 'Ready', ''],
        default => ['locked', 'Locked', 'fa-lock'],
    };
    $version = $c['latest'] ? 'Version ' . $c['latest']['version'] : '';
    $c['note'] = match ($key) {
        'done' => $version . ', accepted' . (!empty($c['latest']['updated_at']) ? ' ' . portal_date($c['latest']['updated_at']) : ''),
        'wait' => $version . ', sent ' . portal_date($c['latest']['submitted_at'] ?? null),
        'fix' => !empty($c['can_submit']) ? 'Send version ' . $c['next_version'] : (string) $c['reason'],
        'open' => 'Send your first version',
        // SMS 2 gives a short reason; say what has to happen first.
        default => strcasecmp((string) $c['reason'], 'Adviser Approval Required') === 0
            ? 'Your adviser must approve the progress update for this chapter first'
            : (string) $c['reason'],
    };
    $stepper[] = $c + ['key' => $key, 'state' => $label, 'icon' => $icon];
    $current ??= !empty($c['can_submit']) ? $c : null;
}
$canAny = $current !== null;
?>
<section class="portal-card">
    <div class="d-flex align-items-center gap-3 mb-3">
        <span class="sp-ic <?= e($tone) ?>"><i class="fa-solid fa-file-arrow-up"></i></span>
        <div class="flex-grow-1"><div class="small text-muted fw-semibold text-uppercase"><?= $step ? 'Step ' . e((string) $step['no']) : 'Chapters 1 to 3' ?></div><div class="fw-bold fs-5" style="color:var(--ink)">Upload a chapter</div></div>
        <?php if (empty($chapters['available'])): // With the steps below, each chapter shows its own status. ?><?= portal_status_badge($step['status'] ?? null) ?><?php endif; ?>
    </div>
    <?php if (!is_array($chapters)): ?>
        <?= portal_empty('Your chapters could not be loaded right now. Please refresh the page.') ?>
    <?php elseif (empty($chapters['available'])): ?>
        <div class="sp-note"><i class="fa-solid fa-lock mt-1"></i><span><?= e($chapters['message'] ?: 'Chapter submission opens once your research group is officially registered.') ?></span></div>
    <?php else: ?>
        <form method="post" action="<?= e($self) ?>" enctype="multipart/form-data" data-sp-upload data-max-mb="<?= e((string) (int) ($chapters['max_mb'] ?? 10)) ?>">
            <?= portal_csrf_field() ?>
            <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(32))) ?>">
            <ol class="sp-steps" aria-label="Chapters 1 to 3">
                <?php foreach ($stepper as $c): $id = 'chapter_' . (int) $c['number']; $open = !empty($c['can_submit']); ?>
                    <li class="sp-step is-<?= e($c['key']) ?>">
                        <?php if ($open): ?>
                            <input class="visually-hidden" type="radio" name="chapter_number" id="<?= e($id) ?>" value="<?= e((string) $c['number']) ?>" required
                                   data-sp-chapter="<?= e($c['label'] . ', version ' . $c['next_version']) ?>" <?= $c['number'] === $current['number'] ? 'checked' : '' ?>>
                        <?php endif; ?>
                        <<?= $open ? 'label for="' . e($id) . '"' : 'div' ?> class="sp-step-body">
                            <span class="sp-step-dot" aria-hidden="true"><?= $c['icon'] !== '' ? '<i class="fa-solid ' . e($c['icon']) . '"></i>' : e((string) $c['number']) ?></span>
                            <span class="sp-step-text">
                                <b><?= e($c['label']) ?></b>
                                <span class="sp-step-state"><?= e($c['state']) ?></span>
                                <small><?= e($c['note']) ?></small>
                            </span>
                        </<?= $open ? 'label' : 'div' ?>>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php if (!$canAny): $allDone = !array_filter($stepper, static fn(array $c): bool => $c['key'] !== 'done'); ?>
                <?= $allDone
                    ? portal_note('All three chapters are accepted.', 'fa-circle-check')
                    : portal_note('Nothing to send right now. You will get a notification when a chapter opens or is reviewed.') ?>
            <?php else: ?>
            <h3 class="sp-form-title">Upload <span data-sp-chapter-name><?= e($current['label'] . ', version ' . $current['next_version']) ?></span></h3>
            <div class="mb-3">
                <label class="form-label" for="document">File</label>
                <label class="sp-drop d-block" for="document">
                    <i class="fa-solid fa-cloud-arrow-up d-block"></i>
                    <b style="color:var(--ink)">Choose your PDF or Word file</b><br>
                    <span class="small">.pdf, .doc, .docx · up to <?= e((string) (int) ($chapters['max_mb'] ?? 10)) ?> MB</span><br>
                    <span class="small fw-semibold" data-file-name>No file selected</span>
                </label>
                <input class="visually-hidden" type="file" id="document" name="document" accept=".pdf,.doc,.docx" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="notes">Note to the evaluator (optional)</label>
                <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000" placeholder="What changed in this version?"></textarea>
            </div>
            <div class="sp-note"><i class="fa-solid fa-circle-info mt-1"></i><span>Your file goes straight to SMS 2 for Grammarian evaluation. You get a notification when it is reviewed.</span></div>
            <div class="d-flex gap-2 justify-content-end mt-4 sp-form-actions">
                <a href="crad/index.php" class="btn btn-soft">Cancel</a>
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane me-1"></i>Submit chapter</button>
            </div>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</section>
<?php
// M12 (Dec 2026 audit): the latest file of each chapter, downloaded through the portal (crad/file.php).
$sentFiles = array_values(array_filter($stepper, static fn(array $c): bool => !empty($c['latest']['id'])));
?>
<?php if ($sentFiles): ?>
    <section class="portal-card mt-3">
        <div class="sp-section-h"><h2>Your latest files</h2></div>
        <ul class="list-unstyled mb-0 small">
            <?php foreach ($sentFiles as $c): ?>
                <li class="mb-1"><a href="crad/file.php?kind=chapter&amp;id=<?= e((string) (int) $c['latest']['id']) ?>"><i class="fa-solid fa-download me-1"></i><?= e($c['label'] . ', version ' . $c['latest']['version']) ?></a> <?= portal_status_badge($c['latest']['status'] ?? null) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
