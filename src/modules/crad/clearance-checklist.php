<?php
/**
 * What a group still needs for its research clearance, one checklist per stage (Research 1 and Research 2).
 *
 * The rules are the ones SMS 2 applies (rscStudentInbox in the SMS 2 repo): Research 1 needs Chapters 1 to 3
 * accepted; Research 2 needs the Research 1 clearance and the approved final manuscript; both need the college
 * payment approved, then the signed form uploaded, then CRAD's approval. SMS 2 stays the judge: this only explains.
 */
declare(strict_types=1);

/**
 * @param array      $stage      one entry of "stages" from GET me/research/clearance-form
 * @param array|null $payment    GET me/research/payment
 * @param array|null $chapters   GET me/research/chapters
 * @param array|null $manuscript GET me/research/manuscript
 * @param array      $stages     all "stages", to look up the Research 1 clearance
 * @return list<array{state: string, label: string, detail: string, href: string, action: string}> state: done, wait, fix, todo or locked
 */
function portal_clearance_items(array $stage, ?array $payment, ?array $chapters, ?array $manuscript, array $stages): array
{
    $isFirst = $stage['stage'] === 'research_1';
    $status = (string) $stage['status'];
    $cleared = $status === 'clearance_done';
    $item = static fn(string $state, string $label, string $detail, string $href = '', string $action = ''): array
        => ['state' => $cleared ? 'done' : $state, 'label' => $label, 'detail' => $cleared ? '' : $detail, 'href' => $cleared ? '' : $href, 'action' => $action];
    $items = [];

    if ($isFirst) {
        $accepted = count(array_filter($chapters['chapters'] ?? [], static fn(array $c): bool => ($c['latest']['status'] ?? '') === 'Accepted'));
        $review = array_filter($chapters['chapters'] ?? [], static fn(array $c): bool => in_array($c['latest']['status'] ?? '', ['Submitted', 'Under Review'], true));
        // Accepted chapters can still wait for their evaluation result: then SMS 2 keeps naming the chapters.
        $scoring = $accepted === 3 && stripos((string) $stage['locked_reason'], 'chapter') !== false;
        $items[] = match (true) {
            $scoring => $item('wait', 'Chapters 1 to 3 accepted', 'Waiting for the evaluation result'),
            $accepted === 3 => $item('done', 'Chapters 1 to 3 accepted', ''),
            $review !== [] => $item('wait', 'Chapters 1 to 3 accepted', $accepted . ' of 3 accepted, one is under review', 'crad/step.php?do=chapters', 'View chapters'),
            default => $item('todo', 'Chapters 1 to 3 accepted', $accepted . ' of 3 accepted', 'crad/step.php?do=chapters', 'Go to chapters'),
        };
    } else {
        $first = array_values(array_filter($stages, static fn(array $s): bool => $s['stage'] === 'research_1'))[0] ?? null;
        $firstDone = ($first['status'] ?? '') === 'clearance_done';
        $items[] = $firstDone ? $item('done', 'Research 1 clearance done', '') : $item('todo', 'Research 1 clearance done', 'Finish the Research 1 checklist first');
        $latest = (string) ($manuscript['submissions'][0]['status'] ?? '');
        $items[] = match (true) {
            $latest === 'Approved' => $item('done', 'Final manuscript approved', ''),
            $latest === 'For Revision' => $item('fix', 'Final manuscript approved', 'Returned for revision', 'crad/step.php?do=manuscript', 'Send a new version'),
            $latest !== '' => $item('wait', 'Final manuscript approved', 'Under review', 'crad/step.php?do=manuscript', 'View manuscript'),
            !empty($manuscript['can_submit']) => $item('todo', 'Final manuscript approved', 'Not submitted yet', 'crad/step.php?do=manuscript', 'Submit manuscript'),
            default => $item('locked', 'Final manuscript approved', 'Opens when your adviser recommends your group for Final Defense'),
        };
    }

    $pay = array_values(array_filter($payment['stages'] ?? [], static fn(array $p): bool => $p['stage'] === $stage['stage']))[0] ?? null;
    $paid = (string) ($pay['status'] ?? '');
    $payHref = 'crad/step.php?do=payment';
    $viaPms = ($payment['source'] ?? '') === 'pms'; // PMS confirms the payment; there is no receipt to upload
    $items[] = match (true) {
        $paid === 'approved' => $item('done', 'College payment approved', $pay['or_number'] !== '' ? 'Reference no. ' . $pay['or_number'] : ''),
        $viaPms => $item('wait', 'College payment approved', $pay !== null && $pay['remarks'] !== '' ? $pay['remarks'] : 'Every member pays through PMS', $payHref, 'View fees'),
        $paid === 'rejected' => $item('fix', 'College payment approved', $pay['remarks'] !== '' ? 'Returned: ' . $pay['remarks'] : 'Returned, upload the receipt again', $payHref, 'Upload again'),
        $paid === 'draft' && $pay['locked_reason'] === '' => $item('fix', 'College payment approved', 'Not sent yet: check the O.R. numbers, then send it to Admin', $payHref, 'Finish payment'),
        $paid === 'pending' => $item('wait', 'College payment approved', 'Waiting for Admin to check your receipt'),
        $pay !== null && $pay['locked_reason'] === '' => $item('todo', 'College payment approved', 'No receipt uploaded yet', $payHref, 'Upload receipt'),
        default => $item('locked', 'College payment approved', 'Opens after the items above'),
    };

    $formHref = 'crad/step.php?do=clearance#clearance-' . $stage['stage'];
    $sent = $status === 'crad_received';
    $items[] = match (true) {
        $sent => $item('done', 'Signed form uploaded', ''),
        $status === 'rejected' => $item('fix', 'Signed form uploaded', 'CRAD returned your form', $formHref, 'Upload again'),
        $stage['locked_reason'] === '' && !empty($stage['can_upload']) => $item('todo', 'Signed form uploaded', 'Print the form, have it signed, then upload a picture', $formHref, 'Open the form'),
        default => $item('locked', 'Signed form uploaded', 'Opens after the items above'),
    };
    $items[] = $sent ? $item('wait', 'Approved by CRAD', 'CRAD is checking your signed form') : $item('locked', 'Approved by CRAD', 'CRAD checks the form after you upload it');

    return $items;
}

/** @param bool $onFormPage true on the clearance step itself, where the form is right below the list */
function portal_clearance_checklist(string $label, array $items, bool $onFormPage = false): string
{
    $done = count(array_filter($items, static fn(array $i): bool => $i['state'] === 'done'));
    $total = count($items);
    $icons = ['done' => 'fa-check', 'wait' => 'fa-hourglass-half', 'fix' => 'fa-rotate-left', 'todo' => '', 'locked' => 'fa-lock'];
    $words = ['done' => 'Done', 'wait' => 'Waiting', 'fix' => 'Needs your action', 'todo' => 'To do', 'locked' => 'Not open yet'];
    $html = '<div class="sp-reqs' . ($done === $total ? ' is-complete' : '') . '"><div class="sp-reqs-head"><h3>' . e($label) . '</h3><span>' . ($done === $total ? 'Cleared' : $done . ' of ' . $total . ' done') . '</span></div>'
        . '<div class="sp-reqs-bar" aria-hidden="true"><span style="width:' . (int) round($done / max(1, $total) * 100) . '%"></span></div><ul>';
    foreach ($items as $i) {
        $link = $i['href'] !== '' && !($onFormPage && str_contains($i['href'], 'do=clearance'))
            ? '<a class="btn btn-sm ' . (in_array($i['state'], ['todo', 'fix'], true) ? 'btn-primary' : 'btn-soft') . '" href="' . e($i['href']) . '">' . e($i['action']) . '</a>' : '';
        $html .= '<li class="is-' . e($i['state']) . '"><span class="sp-req-dot" aria-hidden="true">' . ($icons[$i['state']] !== '' ? '<i class="fa-solid ' . $icons[$i['state']] . '"></i>' : '') . '</span>'
            . '<span class="sp-req-text"><b>' . e($i['label']) . '</b><span class="visually-hidden">: ' . $words[$i['state']] . '</span>' . ($i['detail'] !== '' ? '<small>' . e($i['detail']) . '</small>' : '') . '</span>' . $link . '</li>';
    }
    return $html . '</ul></div>';
}

/** Who has signed or checked a clearance. @param array $c one entry of "clearances" from GET me/clearance */
function portal_clearance_signatures(array $c): string
{
    $html = '';
    foreach (['adviser_signed' => 'Adviser signature', 'crad_signed' => 'CRAD signature', 'mis_verified' => 'MIS verified', 'aa_verified' => 'Academic Affairs verified'] as $key => $label) {
        $html .= '<li class="' . ($c[$key] ? 'ok' : '') . '"><i class="fa-solid ' . ($c[$key] ? 'fa-check' : 'fa-minus') . '" aria-hidden="true"></i>' . e($label) . '<span class="visually-hidden">: ' . ($c[$key] ? 'done' : 'not yet') . '</span></li>';
    }
    return '<ul class="sp-checklist mb-3">' . $html . '</ul>';
}
