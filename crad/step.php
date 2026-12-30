<?php
/**
 * One CRAD step inside the portal, in the same look as CRAD.
 * Every student step (group, title, chapters, progress, panel, manuscript,
 * payment, clearance) is done here through the SMS 2 API; CRAD reviews it in
 * SMS 2. The form for each step is src/modules/crad/steps/<key>.php. An action that still has
 * an SMS 2 'path' (src/modules/crad/module.php) shows its status and opens SMS 2 instead.
 *
 * With &view=window the same step comes without the page around it, for its window in My Research
 * (assets/js/crad/research-window.js). Reading, sending and every check are the same code either way.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/crad/change-request.php';
$user = portal_require_login();

require_once __DIR__ . '/../src/modules/crad/step-window.php';
$actions = portal_sms2_actions() + portal_module('crad')['views'];
$do = (string) ($_GET['do'] ?? '');
if (!isset($actions[$do])) {
    portal_redirect(portal_url('crad/index.php'));
}
$action = $actions[$do];
$inWindow = portal_is_fragment();
$self = 'crad/step.php?do=' . rawurlencode($do) . ($inWindow ? '&view=window' : '');

/* ---------------------------------------------------------------- submit */
// Each CRAD step has one SMS 2 API endpoint: GET for its state, POST for the student's action.
$endpoints = [
    'group' => 'me/research/group', 'proposal' => 'me/research/title', 'chapters' => 'me/research/chapters',
    'progress' => 'me/research/progress', 'panel' => 'me/research/panel', 'manuscript' => 'me/research/manuscript',
    'payment' => 'me/research/payment', 'clearance' => 'me/research/clearance-form',
    'revisions' => 'me/research/revisions', 'repository' => 'me/research/publication',
    'consultations' => 'me/research/consultations',
];
$images = ['png', 'jpg', 'jpeg'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($endpoints[$do])) {
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        portal_flash('That file is too big to upload. Please choose a smaller file.', 'danger');
        portal_redirect(portal_url($self));
    }
    if (!portal_csrf_ok()) {
        portal_flash('Your form expired. Please try again.', 'danger');
        portal_redirect(portal_url($self));
    }
    if (isset($_POST['change_action']) && in_array($do, ['proposal', 'group'], true)) {
        $result = portal_api('me/research/change-requests', 'POST', portal_change_form($_POST));
        portal_flash(is_array($result) && !empty($result['ok']) ? (string) $result['message'] : (string) ($GLOBALS['portal_api_last_error'] ?? 'That could not be sent right now. Please try again.'),
            is_array($result) && !empty($result['ok']) ? 'success' : 'danger');
        portal_redirect(portal_url($self) . '#change');
    }
    if (isset($_POST['ai_consent']) && $do === 'progress') {
        $result = portal_api('me/research/ai-consent', 'POST', ['decision' => $_POST['ai_consent'] === 'agreed' ? 'agreed' : 'refused']);
        $saved = is_array($result) && !empty($result['ok']);
        portal_flash($saved ? (string) $result['message'] : (string) ($GLOBALS['portal_api_last_error'] ?? 'That could not be sent right now. Please try again.'), $saved ? 'success' : 'danger');
        portal_redirect(portal_url($self));
    }
    $in = static fn(string $k, int $max = 2000): string => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $max);
    $token = static function (): string {
        $t = (string) ($_POST['submission_token'] ?? '');
        return preg_match('/^[a-f0-9]{64}$/', $t) ? $t : bin2hex(random_bytes(32));
    };
    $form = [];
    $file = null;
    switch ($do) {
        case 'chapters':
        case 'manuscript':
            $field = $do === 'chapters' ? 'document' : 'manuscript';
            $file = [$field, portal_upload_from_request($field, $do === 'chapters' ? 10 : 20)];
            $form = ['notes' => $in('notes')];
            if ($do === 'chapters') {
                $form['chapter_number'] = (string) (int) ($_POST['chapter_number'] ?? 0);
                $form['submission_token'] = $token();
            }
            break;
        case 'group':
            $names = (array) ($_POST['member_name'] ?? []);
            $ids = (array) ($_POST['member_student_id'] ?? []);
            $sections = (array) ($_POST['member_section'] ?? []);
            $form['members'] = [];
            foreach (array_keys($names) as $i) {
                if (trim((string) ($names[$i] ?? '')) === '' && trim((string) ($ids[$i] ?? '')) === '') {
                    continue;
                }
                $form['members'][] = ['full_name' => mb_substr(trim((string) $names[$i]), 0, 160), 'student_id' => mb_substr(trim((string) ($ids[$i] ?? '')), 0, 40), 'section' => mb_substr(trim((string) ($sections[$i] ?? '')), 0, 60)];
            }
            $form['incomplete_reason'] = $in('incomplete_reason', 1000);
            $form['action'] = ($_POST['action'] ?? '') === 'draft' ? 'draft' : 'submit';
            break;
        case 'proposal':
            foreach (['research_title' => 500, 'department' => 120, 'discipline' => 200, 'research_agenda' => 255, 'research_agenda_others' => 255, 'primary_sdg' => 120, 'justification' => 5000] as $k => $max) {
                $form[$k] = $in($k, $max);
            }
            break;
        case 'progress':
            foreach (['milestone_id' => 12, 'new_progress' => 6, 'milestone_status' => 40, 'update_title' => 300, 'accomplishments' => 4000, 'problems_blockers' => 4000, 'next_planned_activity' => 4000] as $k => $max) {
                $form[$k] = $in($k, $max);
            }
            $form['submission_token'] = $token();
            $doc = portal_optional_upload('document', 10, ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']);
            $file = $doc === null ? null : ['document', $doc];
            break;
        case 'panel':
            $form['action'] = in_array($_POST['action'] ?? '', ['save_details', 'upload_document', 'submit'], true) ? (string) $_POST['action'] : '';
            if ($form['action'] === 'save_details') {
                $form += ['research_title' => $in('research_title', 255), 'adviser_name' => $in('adviser_name', 160), 'members_text' => $in('members_text', 2000), 'defense_type' => $in('defense_type', 40)];
            } elseif ($form['action'] === 'upload_document') {
                $form['doc_type'] = $in('doc_type', 40);
                $file = ['document', portal_upload_from_request('document', 10, ['pdf', 'png', 'jpg', 'jpeg'])];
            }
            break;
        case 'payment':
            if ((int) ($_POST['member_id'] ?? 0) > 0) { // the receipt of one member
                $form = ['stage' => $in('stage', 20), 'member_id' => (string) (int) $_POST['member_id']];
                $file = ['payment_file', portal_upload_from_request('payment_file', 10, $images)];
                break;
            }
            $numbers = [];
            foreach ((array) ($_POST['member_or'] ?? []) as $memberId => $number) {
                $numbers[(string) (int) $memberId] = is_scalar($number) ? mb_substr(trim((string) $number), 0, 80) : '';
            }
            $form = ['stage' => $in('stage', 20), 'or_number' => $in('or_number', 60), 'member_or_numbers' => (string) json_encode((object) $numbers)];
            // No new picture: send the numbers of the receipt that is already uploaded.
            $doc = $numbers === [] ? portal_upload_from_request('payment_file', 10, $images) : portal_optional_upload('payment_file', 10, $images);
            $file = $doc === null ? null : ['payment_file', $doc];
            break;
        case 'clearance':
            $form = ['id' => (string) (int) ($_POST['id'] ?? 0)];
            $file = ['clearance_file', portal_upload_from_request('clearance_file', 10, $images)];
            break;
        case 'revisions':
            $answers = array_filter((array) ($_POST['answers'] ?? []), 'is_scalar');
            if ($answers) {
                $form['answers'] = (string) json_encode((object) array_map(static fn($v): string => mb_substr(trim((string) $v), 0, 1000), $answers));
            }
            $file = ['revision_file', portal_upload_from_request('revision_file', 16, ['pdf', 'doc', 'docx'])];
            break;
        case 'consultations':
            $form = ($_POST['consult_action'] ?? '') === 'remove'
                ? ['action' => 'remove', 'id' => (string) (int) ($_POST['consult_id'] ?? 0)]
                : ['action' => 'add', 'date' => $in('date', 10), 'mode' => $in('mode', 20), 'topics' => $in('topics'), 'next_steps' => $in('next_steps')];
            break;
        case 'repository':
            portal_redirect(portal_url($self)); // read-only step
    }
    if ($file !== null) {
        if (is_string($file[1])) {
            portal_flash($file[1], 'danger');
            portal_redirect(portal_url($self));
        }
        $form[$file[0]] = $file[1];
    }
    $result = portal_api($endpoints[$do], 'POST', $form);
    if (is_array($result) && !empty($result['ok'])) {
        if ($do === 'chapters' || $do === 'manuscript') {
            $what = $do === 'chapters' ? 'Chapter ' . $form['chapter_number'] : 'Final manuscript';
            portal_flash($what . ' version ' . (int) $result['version'] . ' was submitted. You will get a notification once it is reviewed.', 'success');
        } else {
            portal_flash((string) ($result['message'] ?? 'Saved.'), 'success');
        }
    } else {
        if ($do === 'consultations' && $form['action'] === 'add') {
            $_SESSION['portal_consult_old'] = $form;
        }
        portal_flash($GLOBALS['portal_api_last_error'] ?? 'That could not be sent right now. Please try again.', 'danger');
    }
    portal_redirect(portal_url($self));
}

/* ------------------------------------------------------------------ data */
$statement = portal_api('me/research/statement');
$step = portal_step_of($do, $statement['steps'] ?? []);
$data = isset($endpoints[$do]) && empty($action['path']) ? portal_api($endpoints[$do]) : null;
$chapters = $manuscript = $data;
// Title and members can still change after the official group number, by request.
$isOfficial = !in_array(substr(strtoupper((string) ($statement['summary']['group_number'] ?? '')), 0, 4), ['', 'STU-'], true);
$changes = $isOfficial && in_array($do, ['proposal', 'group'], true) ? portal_api('me/research/change-requests') : null;
$state = (string) ($step['state'] ?? 'current');
$status = portal_card_status($do, $statement['steps'] ?? [], [$do => $data]); // the same words as the card of this step
$tone = ['done' => 'green', 'attention' => 'rose', 'locked' => 'slate', 'waiting' => 'blue', 'current' => 'blue'][$state] ?? 'blue';
$inPortal = empty($action['path']);

$lead = $step ? 'Step ' . $step['no'] . ' of the CRAD process' . (!empty($step['summary']) ? ' · ' . $step['summary'] : '') : 'CRAD research step';
$band = null;
if (!$inWindow && portal_new_design() && is_array($statement) && !empty($statement['steps'])) {
    // College payment has no step of its own in SMS 2: it belongs to the two clearance steps.
    $viewing = $do === 'payment' ? ['clearance_r1', 'clearance'] : array_values(array_filter(
        array_column($statement['steps'], 'key'),
        static fn($k): bool => portal_step_for_key((string) $k) === $do
    ));
    $isOpen = $step && in_array($state, ['current', 'waiting', 'attention'], true);
    if ($do === 'chapters' && $state === 'current' && !array_filter($chapters['chapters'] ?? [], static fn($c): bool => !empty($c['can_submit']))) {
        $isOpen = false; // the step is open, but no chapter can be sent yet: the page says why
    }
    $band = '<div class="sp-band-text"><h1>' . e($isOpen ? portal_step_headline($step) : $action['label']) . '</h1><p>'
        . e($step ? 'Step ' . $step['no'] . ' of ' . count($statement['steps']) . '. ' . ($isOpen ? portal_step_text($step) : (string) ($step['summary'] ?? '')) : ($do === 'consultations' ? 'What you and your adviser discussed, and what comes next.' : 'Part of the payment and clearance steps.'))
        . '</p></div>' . portal_step_track($statement['steps'], $statement['summary']['next_step'] ?? null, $viewing);
}
// In a window: no records that the form already lists, and no remarks it already quotes.
$records = $step && !empty($step['list']['rows']) && !($inWindow && in_array($do, ['group', 'chapters', 'progress', 'panel', 'manuscript', 'clearance'], true));
$remarks = array_slice(array_filter(
    $step['remarks'] ?? [],
    static fn(array $r): bool => !$inWindow || $do !== 'proposal' || !in_array($r['from'], ['Adviser', 'Research coordinator'], true)
), 0, 3);
$details = array_diff_key(in_array($do, ['group', 'proposal', 'progress'], true) ? (array) ($step['rows'] ?? []) : [], array_flip([
    'Group reference', 'Sent to adviser', 'Research Adviser', 'Research Coordinator', 'CRAD', // in the form already
]));
$details = $inWindow && $state !== 'locked' ? array_filter($details, static fn($v): bool => trim((string) $v) !== '') : [];

if ($inWindow) {
    portal_window_open($do, $action['label'], $step, count($statement['steps'] ?? []), $status);
} else {
    portal_header($action['label'], $self, $user, $lead, $band);
}
?>
<div class="row g-3 sp-step-page">
    <div class="col-lg-7">
        <?php if ($inPortal && is_file(__DIR__ . '/../src/modules/crad/steps/' . $do . '.php')): ?>
            <?php require __DIR__ . '/../src/modules/crad/steps/' . $do . '.php'; ?>
            <?php portal_change_section(is_array($changes) ? $changes : null, $do === 'proposal' ? 'title' : 'members', $self); ?>
        <?php else: ?>
            <section class="portal-card">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="sp-ic <?= e($tone) ?>"><i class="fa-solid <?= e($action['icon']) ?>"></i></span>
                    <div class="flex-grow-1"><div class="small text-muted fw-semibold text-uppercase"><?= $step ? 'Step ' . e((string) $step['no']) : 'CRAD step' ?></div><div class="fw-bold fs-5" style="color:var(--ink)"><?= e($step['title'] ?? $action['label']) ?></div></div>
                    <?= portal_status_badge($step['status'] ?? null) ?>
                </div>
                <?php if ($step && !empty($step['rows'])): ?>
                    <dl class="sp-facts">
                        <?php foreach ($step['rows'] as $label => $value): if (trim((string) $value) === '') { continue; } ?>
                            <div><dt><?= e((string) $label) ?></dt><dd><?= e((string) $value) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
                <?php if ($state === 'locked'): ?>
                    <div class="sp-note"><i class="fa-solid fa-lock mt-1"></i><span>This step opens later. <?= e($step['summary'] ?? '') ?></span></div>
                <?php else: ?>
                    <div class="sp-note mb-3"><i class="fa-solid fa-circle-info mt-1"></i><span>This form is still in SMS 2. It opens in this same tab with your same sign-in. Use the back button to come back here.</span></div>
                    <div class="d-flex justify-content-end gap-2">
                        <a href="crad/index.php" class="btn btn-soft">Back to My Research</a>
                        <a href="open.php?to=<?= e($do) ?>" class="btn btn-primary"><?= e($step['action']['label'] ?? 'Open ' . strtolower($action['label'])) ?> <i class="fa-solid fa-arrow-right ms-1"></i></a>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($status[0] === 'locked' && !empty($statement['steps'])): ?><?= portal_step_before($do, $statement['steps'] ?? []) ?><?php endif; ?>
    </div>
    <div class="col-lg-5">
        <?php $guide = $do === 'chapters' && is_array($chapters) ? portal_file_size_guide((int) ($chapters['max_mb'] ?? 10)) : ''; ?>
        <?= $inWindow ? '' : $guide // in a window the feedback comes first ?>
        <?php if ($details): ?>
            <section class="portal-card mb-3">
                <div class="sp-section-h"><h2>Details</h2></div>
                <dl class="sp-about"><?php foreach ($details as $label => $value): ?><div><dt><?= e((string) $label) ?></dt><dd><?= e((string) $value) ?></dd></div><?php endforeach; ?></dl>
            </section>
        <?php endif; ?>
        <?php if ($records): ?>
            <section class="portal-card mb-3">
                <div class="sp-section-h"><h2>Records</h2></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><?php foreach ($step['list']['columns'] as $c): ?><th><?= e((string) $c) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach ($step['list']['rows'] as $r): ?>
                            <tr><?php foreach ($r as $i => $cell): ?><td><?= stripos((string) ($step['list']['columns'][$i] ?? ''), 'status') !== false ? portal_status_badge((string) $cell) : e((string) $cell) ?></td><?php endforeach; ?></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            </section>
        <?php endif; ?>
        <?php foreach ($remarks as $r): ?>
            <div class="sp-note mb-2"><i class="fa-regular fa-comment mt-1"></i><span><b><?= e((string) $r['from']) ?>:</b> “<?= e((string) $r['text']) ?>”<?php if (!empty($r['at'])): ?> <span class="text-muted small">· <?= e((string) $r['at']) ?></span><?php endif; ?></span></div>
        <?php endforeach; ?>
        <?= $inWindow ? $guide : '' ?>
        <?php if (!$step && !$inPortal): ?>
            <section class="portal-card"><?= portal_empty('Your research steps could not be loaded right now.') ?></section>
        <?php endif; ?>
    </div>
</div>
<?php
if ($inWindow) {
    portal_window_close();
    exit;
}
?>
<script src="assets/js/crad/step-forms.js?v=2" defer></script>
<?php portal_footer();
