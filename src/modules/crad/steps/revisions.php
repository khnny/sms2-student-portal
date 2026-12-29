<?php
/**
 * Post-defense revisions (included by crad/step.php). Uses $data from GET me/research/revisions:
 * available, can_upload, message, cycle{id, status, status_label, rejected, official_result, file_name, uploaded_at}, panel_remarks[], checklist[], max_mb.
 * Both servers cap one upload at 16 MB, so the form never offers more than that.
 */
$rev = is_array($data) ? $data : null;
$revMax = min(16, (int) ($rev['max_mb'] ?? 16));
$cycle = is_array($rev['cycle'] ?? null) ? $rev['cycle'] : null;
// One row per panel comment (id, from, comment, answer, done). An older SMS 2 sends none and the remarks are listed as before.
$checklist = is_array($rev['checklist'] ?? null) ? $rev['checklist'] : [];
$openItems = array_filter($checklist, static fn(array $c): bool => empty($c['done']));
$otherRemarks = array_filter($rev['panel_remarks'] ?? [], static fn(array $r): bool => !$checklist || ($r['result'] ?? '') === 'APPROVED');
?>
<section class="portal-card mb-3">
    <div class="d-flex align-items-center gap-3 mb-3">
        <span class="sp-ic <?= e($tone) ?>"><i class="fa-solid fa-pen-ruler"></i></span>
        <div class="flex-grow-1"><div class="small text-muted fw-semibold text-uppercase"><?= $step ? 'Step ' . e((string) $step['no']) : 'Revisions' ?></div><div class="fw-bold fs-5" style="color:var(--ink)">Revisions after the defense</div></div>
        <?= portal_status_badge($cycle['status_label'] ?? $cycle['status'] ?? ($step['status'] ?? null)) ?>
    </div>
    <?php if ($rev === null): ?>
        <?= portal_empty('Your revision status could not be loaded right now. Please refresh the page.') ?>
    <?php else: ?>
        <?php if (($rev['message'] ?? '') !== ''): ?>
            <div class="sp-note mb-3"<?= !empty($cycle['rejected']) ? ' role="alert"' : '' ?>><i class="fa-solid <?= empty($rev['available']) ? 'fa-lock' : (!empty($cycle['rejected']) ? 'fa-rotate-left' : 'fa-circle-info') ?> mt-1"></i><span><?= e((string) $rev['message']) ?></span></div>
        <?php endif; ?>
        <?php if ($cycle): ?>
            <dl class="row small mb-3">
                <?php if (($cycle['defense_type'] ?? '') !== ''): ?><dt class="col-sm-4">Defense</dt><dd class="col-sm-8"><?= e(portal_defense_label((string) $cycle['defense_type'])) ?></dd><?php endif; ?>
                <dt class="col-sm-4">Defense result</dt><dd class="col-sm-8"><?= e(($cycle['result_label'] ?? $cycle['official_result']) ?: 'Not on file') ?></dd>
                <dt class="col-sm-4">Revised file</dt>
                <dd class="col-sm-8 text-break">
                    <?php if (($cycle['file_name'] ?? '') !== '' && !empty($cycle['uploaded_at'])): ?>
                        <a href="crad/file.php?kind=revision&amp;id=<?= e((string) (int) $cycle['id']) ?>"><i class="fa-solid fa-download me-1"></i><?= e($cycle['file_name']) ?></a>
                        <span class="text-muted">· sent <?= e(portal_date($cycle['uploaded_at'])) ?></span>
                    <?php else: ?>Not sent yet<?php endif; ?>
                </dd>
            </dl>
        <?php endif; ?>
        <?php if (!empty($rev['can_upload'])): ?>
            <form method="post" action="<?= e($self) ?>" enctype="multipart/form-data" data-sp-upload data-max-mb="<?= e((string) $revMax) ?>">
                <?= portal_csrf_field() ?>
                <?php if ($openItems): ?>
                    <p class="fw-semibold mb-1" style="color:var(--ink)">Comments to fix (<?= count($openItems) ?>)</p>
                    <p class="small text-muted">Write what you changed for each comment and on which page.</p>
                    <?php foreach ($openItems as $c): $cid = (int) $c['id']; ?>
                        <div class="mb-3">
                            <label class="form-label mb-1" for="answer_<?= $cid ?>"><?= e((string) $c['comment']) ?> <span class="text-muted fw-normal small"><?= e((string) $c['from']) ?></span></label>
                            <textarea class="form-control" id="answer_<?= $cid ?>" name="answers[<?= $cid ?>]" rows="2" minlength="3" maxlength="1000" placeholder="Example: Page 12, rewrote the scope" required><?= e((string) $c['answer']) ?></textarea>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label" for="revision_file">Revised manuscript</label>
                    <label class="sp-drop d-block" for="revision_file">
                        <i class="fa-solid fa-cloud-arrow-up d-block"></i>
                        <b style="color:var(--ink)">Choose your PDF or Word file</b><br>
                        <span class="small">.pdf, .doc, .docx · up to <?= e((string) $revMax) ?> MB</span><br>
                        <span class="small fw-semibold" data-file-name>No file selected</span>
                    </label>
                    <input class="visually-hidden" type="file" id="revision_file" name="revision_file" accept=".pdf,.doc,.docx" required>
                </div>
                <div class="d-flex gap-2 justify-content-end sp-form-actions">
                    <a href="crad/index.php" class="btn btn-soft">Cancel</a>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane me-1"></i>Send revisions</button>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php $listed = !empty($rev['can_upload']) ? array_filter($checklist, static fn(array $c): bool => !empty($c['done'])) : $checklist; ?>
<?php if ($listed): ?>
    <section class="portal-card mb-3">
        <div class="sp-section-h"><h2><?= !empty($rev['can_upload']) ? 'Already done' : 'Comments of the panel' ?></h2></div>
        <ul class="list-unstyled mb-0">
            <?php foreach ($listed as $c): ?>
                <li class="d-flex gap-2 mb-3">
                    <i class="<?= !empty($c['done']) ? 'fa-solid fa-circle-check text-success' : 'fa-regular fa-circle text-muted' ?> mt-1" aria-hidden="true"></i>
                    <div>
                        <div class="fw-semibold" style="color:var(--ink)"><?= e((string) $c['comment']) ?><span class="visually-hidden">, <?= !empty($c['done']) ? 'done' : 'being checked' ?></span></div>
                        <div class="small text-muted"><?= e((string) $c['from']) ?></div>
                        <?php if ((string) $c['answer'] !== ''): ?><div class="small" style="white-space:pre-line">What you did: <?= e((string) $c['answer']) ?></div><?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php if ($otherRemarks): ?>
    <section class="portal-card">
        <div class="sp-section-h"><h2>Panel remarks</h2></div>
        <ul class="list-unstyled mb-0">
            <?php foreach ($otherRemarks as $r): ?>
                <li class="mb-3">
                    <div class="fw-semibold" style="color:var(--ink)"><?= e((string) ($r['from'] ?? 'Panel member')) ?> <?= portal_status_badge($r['result'] ?? null) ?></div>
                    <div class="small text-muted mb-1"><?= e(portal_date($r['at'] ?? null)) ?></div>
                    <div class="small" style="white-space:pre-line"><?= e((string) ($r['text'] ?? '') !== '' ? (string) $r['text'] : 'No written remarks.') ?></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
