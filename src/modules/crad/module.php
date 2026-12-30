<?php
/**
 * CRAD (Research) module: every research step the student must finish.
 * Contract: see src/core/modules.php. Pages: crad/ at the portal root; step forms: steps/. CRAD officers, advisers and panels still
 * review everything inside SMS 2; the portal only shows status and sends
 * the student's own actions through the SMS 2 API.
 */
declare(strict_types=1);

return [
    'key' => 'crad',
    'label' => 'Research',
    'icon' => 'fa-flask',
    'enabled' => true,
    'api_prefix' => 'me/research',
    // Every step opens from My Research, so the menu needs only these three. The pages in 'nav' keep working:
    // the page search still finds them, and PORTAL_NEW_DESIGN=0 shows them in the menu again.
    'menu' => [
        ['crad/index.php', 'My Research', 'fa-flask'],
        ['crad/calendar.php', 'Calendar', 'fa-calendar-days'],
        ['crad/library.php', 'Research library', 'fa-book-open'],
    ],
    'nav' => [
        ['crad/index.php', 'My Research', 'fa-flask'],
        ['crad/calendar.php', 'Calendar', 'fa-calendar-days'],
        ['crad/step.php?do=consultations', 'Consultation log', 'fa-comments'],
        ['crad/library.php', 'Research library', 'fa-book-open'],
        ['group' => 'Research Steps', 'icon' => 'fa-list-check', 'items' => [
            ['crad/step.php?do=group', 'Research group', 'fa-user-group'],
            ['crad/step.php?do=proposal', 'Title approval', 'fa-file-signature'],
            ['crad/step.php?do=chapters', 'Submit chapters', 'fa-file-arrow-up'],
            ['crad/step.php?do=progress', 'Progress updates', 'fa-chart-line'],
            ['crad/step.php?do=revisions', 'Revisions after defense', 'fa-pen-to-square'],
            ['crad/step.php?do=manuscript', 'Final manuscript', 'fa-book'],
            ['crad/step.php?do=repository', 'Repository', 'fa-box-archive'],
        ]],
        ['group' => 'Defense', 'icon' => 'fa-chalkboard-user', 'items' => [
            ['crad/step.php?do=panel', 'Defense application', 'fa-people-group'],
            ['crad/defenses.php', 'Defense schedule', 'fa-calendar-check'],
        ]],
        ['group' => 'Financial', 'icon' => 'fa-wallet', 'items' => [
            ['crad/step.php?do=payment', 'College payment', 'fa-receipt'],
            ['crad/clearance.php', 'Clearance & payment', 'fa-clipboard-check'],
        ]],
    ],
    // Every CRAD student step is done in the portal (crad/step.php?do=<key>, form in steps/<key>.php). An action
    // with a 'path' would instead open that SMS 2 page through open.php.
    'actions' => [
        'proposal' => ['label' => 'Research proposal / title', 'icon' => 'fa-file-signature'],
        'group' => ['label' => 'Research group', 'icon' => 'fa-users'],
        'chapters' => ['label' => 'Submit chapters', 'icon' => 'fa-file-arrow-up'],
        'progress' => ['label' => 'Progress updates', 'icon' => 'fa-chart-line'],
        'panel' => ['label' => 'Defense application', 'icon' => 'fa-people-group'],
        'manuscript' => ['label' => 'Final manuscript', 'icon' => 'fa-book'],
        'payment' => ['label' => 'College payment', 'icon' => 'fa-receipt'],
        'clearance' => ['label' => 'Research clearance', 'icon' => 'fa-clipboard-check'],
        'revisions' => ['label' => 'Revisions after defense', 'icon' => 'fa-pen-to-square'],
        'repository' => ['label' => 'Research repository', 'icon' => 'fa-box-archive'],
        'consultations' => ['label' => 'Consultation log', 'icon' => 'fa-comments'],
    ],
    // Steps the student only reads (crad/step.php?do=<key>): there is nothing to send, so they are not actions.
    'views' => [
        'assignment' => ['label' => 'Adviser assignment', 'icon' => 'fa-user-check'],
        'registry' => ['label' => 'Official group number', 'icon' => 'fa-hashtag'],
    ],
    // Research-statement step key => portal action or view key.
    'step_actions' => [
        'group' => 'group', 'assignment' => 'assignment', 'title' => 'proposal', 'registry' => 'registry',
        'chapters' => 'chapters', 'progress' => 'progress', 'defense' => 'panel',
        'manuscript' => 'manuscript', 'clearance' => 'clearance',
        // Dec 2026 audit (M14, H7): Research 1 clearance, revisions and the repository record.
        'clearance_r1' => 'clearance', 'revisions' => 'revisions', 'repository' => 'repository',
    ],
    'webhooks' => ['research.', 'submission.', 'defense.', 'clearance.', 'manuscript.'],
    'message' => static function (string $type, array $d): ?array {
        $when = static fn($iso) => $iso ? date('M j, Y g:i A', strtotime((string) $iso) ?: time()) : 'a date to be announced';
        $defense = portal_defense_label(trim((string) ($d['defense_type'] ?? '')));
        switch ($type) {
            case 'research.title_status_changed':
                return ['Title status: ' . ($d['status'] ?? 'updated'), 'Your research title "' . ($d['title'] ?? '') . '" is now ' . ($d['status'] ?? 'updated') . '.'];
            case 'research.panel_application_status_changed':
                $status = (string) ($d['status'] ?? 'updated');
                $ref = !empty($d['application_ref']) ? ' ' . $d['application_ref'] : '';
                $body = [
                    'Under Review' => 'CRAD is reviewing your defense application' . $ref . '.',
                    'Approved' => 'Your defense application' . $ref . ' was approved. CRAD will assign your panel and set the schedule.',
                    'Scheduled' => 'Your defense application' . $ref . ' is scheduled. Open Defense application to see the date and venue.',
                    'Completed' => 'Your defense for application' . $ref . ' is completed.',
                    'Rejected' => 'Your defense application' . $ref . ' was returned by CRAD. Edit it and submit again.',
                ][$status] ?? 'Your defense application' . $ref . ' is now ' . $status . '.';
                return ['Defense application: ' . ($status === 'Rejected' ? 'Returned' : $status), $body];
            case 'research.group_number_assigned':
                return ['Official group number: ' . ($d['group_number'] ?? ''), 'CRAD gave your group its official number, ' . ($d['group_number'] ?? '') . '. Open My Research to see your next step.'];
            case 'research.adviser_assigned':
                return ['Adviser assigned', ($d['adviser'] ?? 'An adviser') . ' is now the adviser of group ' . ($d['group_number'] ?? '') . '.'];
            case 'submission.reviewed':
                if (($d['source'] ?? '') === 'chapter') {
                    return ['Chapter ' . ($d['chapter'] ?? '') . ' reviewed', 'Chapter ' . ($d['chapter'] ?? '') . ' (version ' . ($d['version'] ?? '') . ') is now ' . ($d['status'] ?? 'reviewed') . '.'];
                }
                return ['New adviser feedback', ($d['from'] ?? 'Your adviser') . ' left feedback on "' . ($d['update_title'] ?? 'your progress update') . '".'];
            case 'defense.scheduled':
                return [$defense . ' scheduled', 'Your ' . $defense . ' is set for ' . $when($d['starts_at'] ?? null) . ' at ' . ($d['venue'] ?? 'a venue to be announced') . '.'];
            case 'defense.rescheduled':
                return [$defense . ' rescheduled', 'Your ' . $defense . ' moved to ' . $when($d['starts_at'] ?? null) . ' at ' . ($d['venue'] ?? 'a venue to be announced') . '.'];
            case 'defense.status_changed':
                return ['Defense status: ' . ($d['status'] ?? 'updated'), 'Your ' . $defense . ' is now ' . ($d['status'] ?? 'updated') . '.'
                    . (!empty($d['reason']) ? ' Reason: ' . $d['reason'] : '')];
            case 'defense.result_recorded':
                $result = (string) ($d['result'] ?? '');
                $text = [
                    'APPROVED' => 'The panel approved your ' . $defense . '.',
                    'APPROVED WITH REVISION' => ($d['revision_level'] ?? '') === 'major'
                        ? 'Your ' . $defense . ' needs a major revision. Upload the revised paper in Revisions after defense, then defend it again to your adviser. When your adviser approves it, it goes to CRAD.'
                        : 'Your ' . $defense . ' needs a minor revision. Upload the revised paper in Revisions after defense. Your adviser checks it first, then CRAD.',
                    'FAILED' => 'The panel did not pass your ' . $defense . '. You may apply for a re-defense in Defense application.',
                ][$result] ?? 'The panel recorded the result of your ' . $defense . '.';
                return [$defense . ' result: ' . ($d['result_label'] ?? ucwords(strtolower($result))), $text];
            case 'research.revision_status_changed':
                $returned = ($d['previous_status'] ?? '') === 'Under Review';
                if (($d['decision'] ?? '') === 'adviser_approved') {
                    return ['Revisions approved by your adviser', 'CRAD is checking the papers of your ' . $defense . ' now.'];
                }
                $reason = trim((string) ($d['remarks'] ?? ''));
                return ['Revisions: ' . ($returned && ($d['status'] ?? '') === 'Needs Revision' ? 'Rejected' : (($d['status'] ?? '') === 'Compliant' ? 'Approved' : ($d['status'] ?? 'updated'))), [
                    'Needs Revision' => $returned
                        ? 'Your revised manuscript was rejected.' . ($reason !== '' ? ' Reason: ' . rtrim($reason, '. ') . '.' : '') . ' Make the changes, then upload it again in Revisions after defense.'
                        : 'Revisions are needed after your ' . $defense . '. Upload the revised manuscript in Revisions after defense.',
                    'Under Review' => 'Your revised manuscript is being checked.',
                    'Compliant' => 'Your revisions are approved.',
                ][$d['status'] ?? ''] ?? 'Your revisions are now ' . ($d['status'] ?? 'updated') . '.'];
            case 'research.consultation_logged':
                $day = !empty($d['date']) ? date('M j, Y', strtotime((string) $d['date']) ?: time()) : 'your meeting';
                if (($d['status'] ?? '') === 'Not correct') {
                    return ['Consultation not confirmed', 'Your adviser says the entry for ' . $day . ' is not correct: ' . ($d['remarks'] ?? '') . ' Please log it again.'];
                }
                return ($d['written_by'] ?? '') === 'adviser'
                    ? ['New consultation entry', 'Your adviser wrote what you discussed on ' . $day . ' and your next steps.']
                    : ['Consultation confirmed', 'Your adviser confirmed your entry for ' . $day . '.'];
            case 'research.change_request_status_changed':
                $isTitle = ($d['change_type'] ?? '') === 'title';
                $status = (string) ($d['status'] ?? '');
                $people = implode(' ', array_filter([
                    !empty($d['removed']) ? 'Left the group: ' . implode(', ', (array) $d['removed']) . '.' : '',
                    !empty($d['added']) ? 'Joined the group: ' . implode(', ', (array) $d['added']) . '.' : '',
                ]));
                return [($isTitle ? 'New title: ' : 'Change of members: ') . ([
                    'Pending Adviser' => 'waiting for your adviser', 'Pending CRAD' => 'waiting for CRAD', 'Approved' => 'approved', 'Rejected' => 'not approved',
                ][$status] ?? $status), [
                    'Pending Adviser' => 'Your group asked for a new title. Your adviser checks it first, then the CRAD Officer.',
                    'Pending CRAD' => $isTitle ? 'Your adviser approved the new title. The CRAD Officer checks it next.' : 'Your group asked to change its members. The CRAD Officer is checking it.',
                    'Approved' => $isTitle ? 'Your research title is now "' . ($d['title'] ?? '') . '". Your group number stays the same.' : 'CRAD changed the members of group ' . ($d['group_number'] ?? '') . '. ' . $people,
                    'Rejected' => 'Nothing was changed. Reason: ' . ($d['remarks'] ?? ''),
                ][$status] ?? 'Your request is now ' . $status . '.'];
            case 'manuscript.reviewed':
                return ['Final manuscript reviewed', 'Version ' . ($d['version'] ?? '') . ' of your final manuscript is now ' . ($d['status'] ?? 'reviewed') . '.'];
            case 'research.coordinator_assigned':
                return ['Research coordinator assigned', ($d['coordinator'] ?? 'A coordinator') . ' is now the research coordinator of group ' . ($d['group_number'] ?? '') . '.'];
            case 'research.assignment_declined':
                return ['Assignment declined', 'Your coordinator or adviser assignment was declined. The Department Head will assign again.'];
            case 'research.publication_recorded':
                return ['Research repository: ' . ($d['status'] ?? 'updated'), 'Your research "' . ($d['title'] ?? '') . '" is recorded in the repository as ' . ($d['status'] ?? 'updated') . '.'];
            case 'clearance.status_changed':
                $what = ($d['kind'] ?? '') === 'payment' ? 'payment' : 'research clearance';
                return [ucfirst($what) . ': ' . ($d['status'] ?? 'updated'), 'Your ' . $what . ' (' . str_replace('_', ' ', (string) ($d['stage'] ?? '')) . ') is now ' . ($d['status'] ?? 'updated') . '.'];
            case 'manuscript.final_approved':
                return ['Final manuscript approved', 'Your final manuscript was approved' . (!empty($d['approved_by']) ? ' by ' . $d['approved_by'] : '') . '.'];
        }
        return ['Research update', 'There is an update on your research.'];
    },
];
