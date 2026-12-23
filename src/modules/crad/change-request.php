<?php
/**
 * Asking for a new title or new members after the official group number (GET/POST me/research/change-requests).
 * Shown under the title form ($type "title") and the research group ($type "members"); the reviewers answer in SMS 2.
 */
declare(strict_types=1);

/** "Old title" and "new title", or who leaves and who joins. */
function portal_change_what(array $r): string
{
    if (($r['type'] ?? '') === 'title') {
        return '<div class="small text-muted">From: ' . e((string) $r['old_title']) . '</div><div class="fw-semibold" style="color:var(--ink)">' . e((string) $r['new_title']) . '</div>';
    }
    $html = '';
    foreach (['removed' => 'Leaves', 'added' => 'Joins'] as $key => $label) {
        foreach ($r[$key] ?? [] as $m) {
            $html .= '<div><span class="text-muted">' . $label . ':</span> <span class="fw-semibold" style="color:var(--ink)">' . e((string) $m['name']) . '</span> (' . e((string) $m['student_id']) . ')</div>';
        }
    }
    return $html;
}

/** @param array|null $changes GET me/research/change-requests; null or not available shows nothing */
function portal_change_section(?array $changes, string $type, string $self): void
{
    if (empty($changes['available'])) {
        return;
    }
    $isTitle = $type === 'title';
    $mine = array_values(array_filter($changes['requests'] ?? [], static fn(array $r): bool => ($r['type'] ?? '') === $type));
    $can = !empty($changes[$isTitle ? 'can_request_title' : 'can_request_members']);
    $status = ['Pending Adviser' => 'Waiting for your adviser', 'Pending CRAD' => 'Waiting for the CRAD Officer'];
    $free = max(0, (int) ($changes['max_members'] ?? 5) - count($changes['members'] ?? []));
    ?>
    <section class="portal-card mt-3" id="change">
        <div class="sp-section-h"><h2><?= $isTitle ? 'Change your title' : 'Change your members' ?></h2></div>
        <p class="small text-muted"><?= $isTitle
            ? 'For a group that already has its official number. Your adviser checks the new title first, then the CRAD Officer. Your group number stays the same.'
            : 'For a group that already has its official number. The CRAD Officer decides. The leader cannot be changed here.' ?></p>
        <?php foreach (array_slice($mine, 0, 5) as $r): ?>
            <div class="border rounded-3 p-3 mb-3" data-change="<?= e((string) $r['id']) ?>">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                    <span class="small text-muted">Sent <?= e(portal_date($r['sent_at'])) ?></span>
                    <?= portal_status_badge($status[$r['status']] ?? $r['status']) ?>
                </div>
                <?= portal_change_what($r) ?>
                <?php foreach (['adviser' => 'Adviser', 'crad' => 'CRAD Officer'] as $by => $label): if (!empty($r[$by]['remarks'])): ?>
                    <?= portal_note($label . ': ' . $r[$by]['remarks'], 'fa-comment', 'mt-2') ?>
                <?php endif; endforeach; ?>
                <?php if (!empty($r['can_cancel'])): ?>
                    <form method="post" action="<?= e($self) ?>" class="text-end mt-2">
                        <?= portal_csrf_field() ?><input type="hidden" name="change_id" value="<?= e((string) $r['id']) ?>">
                        <button class="btn btn-soft btn-sm" type="submit" name="change_action" value="cancel">Cancel this request</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (($changes['message'] ?? '') !== ''): ?>
            <?= portal_note((string) $changes['message'], 'fa-lock') ?>
        <?php elseif ($can): ?>
            <details>
                <summary class="btn btn-soft"><?= $isTitle ? 'Ask for a new title' : 'Ask to change members' ?></summary>
                <form method="post" action="<?= e($self) ?>" class="mt-3">
                    <?= portal_csrf_field() ?>
                    <?php if ($isTitle): ?>
                        <div class="mb-3">
                            <label class="form-label" for="new_title">New research title</label>
                            <textarea class="form-control" id="new_title" name="new_title" rows="2" minlength="10" maxlength="<?= e((string) (int) ($changes['title_max'] ?? 255)) ?>" required></textarea>
                        </div>
                    <?php else: ?>
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6">Who leaves the group?</legend>
                            <?php foreach ($changes['members'] ?? [] as $i => $m): if (!empty($m['is_leader'])) { continue; } ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="remove_<?= e((string) $i) ?>" name="remove_member[]" value="<?= e((string) $m['student_id']) ?>">
                                    <label class="form-check-label" for="remove_<?= e((string) $i) ?>"><?= e((string) $m['name']) ?> <span class="text-muted">(<?= e((string) $m['student_id']) ?>)</span></label>
                                </div>
                            <?php endforeach; ?>
                        </fieldset>
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 mb-1">Who joins the group?</legend>
                            <p class="small text-muted mb-2"><?= $free > 0
                                ? 'You have room for ' . $free . ' more. Leave blank if nobody joins.'
                                : 'Your group is full, so someone has to leave for each new member. Leave blank if nobody joins.' ?></p>
                            <?php for ($i = 0; $i < 2; $i++): ?>
                                <div class="row g-2 mb-2">
                                    <div class="col-7"><input class="form-control" name="add_student_id[]" placeholder="Student no." aria-label="New member <?= $i + 1 ?>, student number" maxlength="40"></div>
                                    <div class="col-5"><input class="form-control" name="add_section[]" placeholder="Section" aria-label="New member <?= $i + 1 ?>, section" maxlength="60"></div>
                                </div>
                            <?php endfor; ?>
                            <p class="small text-muted mb-0">The name comes from the student's account.</p>
                        </fieldset>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label" for="change_reason">Reason</label>
                        <textarea class="form-control" id="change_reason" name="change_reason" rows="3" minlength="10" maxlength="1000" required></textarea>
                    </div>
                    <div class="text-end">
                        <button class="btn btn-primary" type="submit" name="change_action" value="<?= $isTitle ? 'title' : 'members' ?>"><i class="fa-solid fa-paper-plane me-1"></i><?= $isTitle ? 'Send to adviser' : 'Send to CRAD' ?></button>
                    </div>
                </form>
            </details>
        <?php endif; ?>
    </section>
    <?php
}

/** The leader's form as API fields; lists are JSON text because a form cannot hold a list. @param array<string, mixed> $post */
function portal_change_form(array $post): array
{
    $text = static fn(mixed $v, int $max): string => is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    $action = $text($post['change_action'] ?? '', 10);
    if ($action === 'cancel') {
        return ['action' => 'cancel', 'id' => (string) (int) $text($post['change_id'] ?? '', 12)];
    }
    $form = ['action' => $action === 'title' ? 'title' : 'members', 'reason' => $text($post['change_reason'] ?? '', 1000)];
    if ($action === 'title') {
        return $form + ['title' => $text($post['new_title'] ?? '', 500)];
    }
    $sections = (array) ($post['add_section'] ?? []);
    $add = [];
    foreach ((array) ($post['add_student_id'] ?? []) as $i => $studentId) {
        if ($text($studentId, 40) !== '') {
            $add[] = ['student_id' => $text($studentId, 40), 'section' => $text($sections[$i] ?? '', 60)];
        }
    }
    $remove = array_values(array_filter(array_map(static fn($v): string => $text($v, 40), (array) ($post['remove_member'] ?? [])), 'strlen'));
    return $form + ['remove' => (string) json_encode($remove), 'add' => (string) json_encode($add)];
}
