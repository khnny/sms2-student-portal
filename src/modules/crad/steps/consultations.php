<?php
/**
 * Consultation log of the group and its adviser (included by crad/step.php; not a step of the CRAD process).
 * Uses $data from GET me/research/consultations: available, message, adviser, modes[], entries[{id, date, mode, topics,
 * next_steps, written_by, status, remarks, can_remove}]. Any member writes an entry; the adviser confirms it in SMS 2.
 */
$log = is_array($data) ? $data : null;
$adviser = trim((string) ($log['adviser'] ?? '')) ?: 'your adviser';
$entries = $log['entries'] ?? [];
$old = (array) ($_SESSION['portal_consult_old'] ?? []); // what was typed when SMS 2 refused the entry
unset($_SESSION['portal_consult_old']);
?>
<section class="portal-card mb-3">
    <div class="d-flex align-items-center gap-3 mb-3">
        <span class="sp-ic blue"><i class="fa-solid fa-comments"></i></span>
        <div class="flex-grow-1 fw-bold fs-5" style="color:var(--ink)">Log a consultation</div>
    </div>
    <?php if ($log === null): ?>
        <?= portal_empty('Your consultation log could not be loaded right now. Please refresh the page.') ?>
    <?php elseif (empty($log['available'])): ?>
        <div class="sp-note"><i class="fa-solid fa-lock mt-1"></i><span><?= e((string) ($log['message'] ?? '')) ?></span></div>
    <?php else: ?>
        <p class="small text-muted">Write it after each meeting with <?= e($adviser) ?>. Your adviser confirms it, then it stays in the log.</p>
        <form method="post" action="<?= e($self) ?>">
            <?= portal_csrf_field() ?>
            <div class="row g-3 mb-3">
                <div class="col-sm-6"><label class="form-label" for="consult_date">Date</label><input class="form-control" type="date" id="consult_date" name="date" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($old['date'] ?? date('Y-m-d'))) ?>" required></div>
                <div class="col-sm-6"><label class="form-label" for="consult_mode">How you met</label>
                    <select class="form-select" id="consult_mode" name="mode"><?php foreach ($log['modes'] ?? [] as $m): ?><option<?= $m === ($old['mode'] ?? '') ? ' selected' : '' ?>><?= e((string) $m) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="mb-3"><label class="form-label" for="consult_topics">What you discussed</label><textarea class="form-control" id="consult_topics" name="topics" rows="3" minlength="5" maxlength="2000" required><?= e((string) ($old['topics'] ?? '')) ?></textarea></div>
            <div class="mb-3"><label class="form-label" for="consult_next">Next steps</label><textarea class="form-control" id="consult_next" name="next_steps" rows="3" minlength="5" maxlength="2000" required><?= e((string) ($old['next_steps'] ?? '')) ?></textarea></div>
            <div class="text-end sp-form-actions"><button class="btn btn-primary" type="submit" name="consult_action" value="add">Save consultation</button></div>
        </form>
    <?php endif; ?>
</section>
<?php if (!empty($log['available'])): ?>
    <section class="portal-card">
        <div class="sp-section-h"><h2>Your log<?= $entries ? ' (' . count($entries) . ')' : '' ?></h2></div>
        <?php if (!$entries): ?><?= portal_empty('No consultation yet. Your first entry will show here.') ?><?php endif; ?>
        <?php foreach ($entries as $c): ?>
            <div class="border rounded-3 p-3 mb-3" data-consultation="<?= e((string) $c['id']) ?>">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div><div class="fw-semibold" style="color:var(--ink)"><?= e(portal_date($c['date'])) ?></div><div class="small text-muted"><?= e((string) $c['mode']) ?>, written by <?= e((string) $c['written_by']) ?></div></div>
                    <?= portal_status_badge($c['status'] === 'Waiting' ? 'Waiting for your adviser' : $c['status']) ?>
                </div>
                <div class="small text-muted">Discussed</div><div class="mb-2" style="white-space:pre-line"><?= e((string) $c['topics']) ?></div>
                <div class="small text-muted">Next steps</div><div style="white-space:pre-line"><?= e((string) $c['next_steps']) ?></div>
                <?php if ((string) $c['remarks'] !== ''): ?><?= portal_note('Adviser: ' . $c['remarks'], 'fa-comment', 'mt-2') ?><?php endif; ?>
                <?php if (!empty($c['can_remove'])): ?>
                    <form method="post" action="<?= e($self) ?>" class="text-end mt-2">
                        <?= portal_csrf_field() ?><input type="hidden" name="consult_id" value="<?= e((string) $c['id']) ?>">
                        <button class="btn btn-soft btn-sm" type="submit" name="consult_action" value="remove">Remove</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
