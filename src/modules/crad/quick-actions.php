<?php
/**
 * Quick actions of the Dashboard as cards: icon, title, what the action does, its status, and an arrow.
 *
 * The actions, their labels and their order come from portal_sms2_actions() (module.php). This file only
 * adds the look: an action that is not listed in portal_quick_look() still gets a plain blue card.
 * The whole card is one link. The status is text, not a second link.
 */
declare(strict_types=1);

/** A Lucide icon (https://lucide.dev, v1.95, ISC License) as inline SVG. */
function portal_lucide(string $name, string $class = ''): string
{
    $sheet = '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/>';
    $icons = [
        'book-open' => '<path d="M12 5v16"/><path d="M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><path d="M16 3.128a4 4 0 0 1 0 7.744"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
        'file-up' => $sheet . '<path d="M12 12v6"/><path d="m15 15-3-3-3 3"/>',
        'file-text' => $sheet . '<path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'file-pen-line' => '<path d="M14.364 13.634a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506l4.013-4.009a1 1 0 0 0-3.004-3.004z"/><path d="M14.487 7.858A1 1 0 0 1 14 7V2"/><path d="M20 19.645V20a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l2.516 2.516"/><path d="M8 18h1"/>',
        'trending-up' => '<path d="M16 7h6v6"/><path d="m22 7-8.5 8.5-5-5L2 17"/>',
        'calendar-check' => '<path d="M8 2v3"/><path d="M16 2v3"/><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="m9 15 2 2 4-4"/>',
        'receipt' => '<path d="M12 17V7"/><path d="M16 8h-6a2 2 0 0 0 0 4h4a2 2 0 0 1 0 4H8"/><path d="M4 3a1 1 0 0 1 1-1 1.3 1.3 0 0 1 .7.2l.933.6a1.3 1.3 0 0 0 1.4 0l.934-.6a1.3 1.3 0 0 1 1.4 0l.933.6a1.3 1.3 0 0 0 1.4 0l.933-.6a1.3 1.3 0 0 1 1.4 0l.934.6a1.3 1.3 0 0 0 1.4 0l.933-.6A1.3 1.3 0 0 1 19 2a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1 1.3 1.3 0 0 1-.7-.2l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.934.6a1.3 1.3 0 0 1-1.4 0l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-1.4 0l-.934-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-.7.2 1 1 0 0 1-1-1z"/>',
        'clipboard-check' => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        'archive' => '<rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/>',
        'user-check' => '<path d="m16 11 2 2 4-4"/><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>',
        'hash' => '<path d="M4 9h16"/><path d="M4 15h16"/><path d="M10 3 8 21"/><path d="m16 3-2 18"/>',
        'messages-square' => '<path d="M16 10a2 2 0 0 1-2 2H6.828a2 2 0 0 0-1.414.586l-2.202 2.202A.71.71 0 0 1 2 14.286V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/><path d="M20 9a2 2 0 0 1 2 2v10.286a.71.71 0 0 1-1.212.502l-2.202-2.202A2 2 0 0 0 17.172 19H10a2 2 0 0 1-2-2v-1"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'arrow-up-right' => '<path d="M7 7h10v10"/><path d="M7 17 17 7"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        // Status of a step.
        'circle-check' => '<circle cx="12" cy="12" r="10"/><path d="m16 9-5.5 5.5L8 12"/>',
        'circle-alert' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
        'circle-dot' => '<circle cx="12" cy="12" r="1"/><circle cx="12" cy="12" r="10"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    ];
    return '<svg' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . ($icons[$name] ?? $icons['file-text']) . '</svg>';
}

/** Icon, accent colour (sp-qa-<accent> in daan.css) and one-line description of an action. */
function portal_quick_look(string $key): array
{
    return [
        'proposal' => ['book-open', 'blue', 'Send your research title (CRAD Form S2) for approval.'],
        'group' => ['users', 'teal', 'List your members and submit your group for approval.'],
        'chapters' => ['file-up', 'indigo', 'Upload Chapters 1 to 3 for checking.'],
        'progress' => ['trending-up', 'blue', 'Report your progress on each milestone.'],
        'panel' => ['calendar-check', 'violet', 'Apply for your proposal or final defense.'],
        'manuscript' => ['file-text', 'indigo', 'Upload your complete manuscript, Chapters 1 to 5.'],
        'payment' => ['receipt', 'amber', 'See your college payment and what is still needed.'],
        'clearance' => ['clipboard-check', 'emerald', 'Check your requirements and upload the signed form.'],
        'revisions' => ['file-pen-line', 'violet', 'Read the panel\'s remarks and upload your revised manuscript.'],
        'consultations' => ['messages-square', 'teal', 'Write down each meeting with your adviser.'],
        'repository' => ['archive', 'emerald', 'See the publication record of your finished research.'],
    ][$key] ?? ['file-text', 'blue', ''];
}

/**
 * Status line of an action: [text, state], or null when it is not known.
 * Payment and clearance use the same status as "Your research" above, so the page never says two things.
 */
function portal_quick_status(string $key, array $steps, ?string $payment, ?string $clearance): ?array
{
    if ($key === 'payment' || $key === 'clearance') {
        $status = trim((string) ($key === 'payment' ? $payment : $clearance));
        if ($status === '') {
            return [$key === 'payment' ? 'Not uploaded' : 'Not started', 'current'];
        }
        $state = match (true) {
            preg_match('/reject|returned|revision|failed|cancel/i', $status) === 1 => 'attention',
            preg_match('/approved|completed|cleared|confirmed|(?<!un)paid|done/i', $status) === 1 => 'done',
            default => 'waiting',
        };
        return [ucfirst(str_replace('_', ' ', $status)), $state];
    }
    $stepKey = ['proposal' => 'title', 'panel' => 'defense'][$key] ?? $key;
    foreach ($steps as $step) {
        if (($step['key'] ?? '') === $stepKey && trim((string) ($step['status'] ?? '')) !== '') {
            // SMS 2 sometimes joins two statuses, such as "Submitted · Submitted".
            $parts = array_unique(array_filter(array_map('trim', explode('·', (string) $step['status']))));
            return [implode(', ', $parts), (string) ($step['state'] ?? '')];
        }
    }
    return null;
}

/**
 * @param array $actions portal_sms2_actions()
 * @param array $steps   steps from GET me/research/statement ([] when they could not be loaded)
 */
function portal_quick_actions(array $actions, array $steps, ?string $payment, ?string $clearance): string
{
    $icons = ['done' => 'circle-check', 'waiting' => 'clock', 'attention' => 'circle-alert', 'locked' => 'lock'];
    $html = '<ul class="sp-qa-grid">';
    foreach ($actions as $key => $action) {
        [$icon, $accent, $text] = portal_quick_look((string) $key);
        $status = portal_quick_status((string) $key, $steps, $payment, $clearance);
        $html .= '<li><a class="sp-qa sp-qa-' . e($accent) . '" href="crad/step.php?do=' . e($key) . '">'
            . '<span class="sp-qa-ic">' . portal_lucide($icon) . '</span>'
            . '<span class="sp-qa-text"><b>' . e($action['label']) . '</b>' . ($text !== '' ? '<small>' . e($text) . '</small>' : '') . '</span>'
            . '<span class="sp-qa-foot">'
            . ($status ? '<span class="sp-qa-status is-' . e($status[1]) . '">' . portal_lucide($icons[$status[1]] ?? 'circle-dot') . '<span><span class="visually-hidden">Status: </span>' . e($status[0]) . '</span></span>' : '')
            . '<span class="sp-qa-go">' . portal_lucide('arrow-right') . '</span></span></a></li>';
    }
    return $html . '</ul>';
}
