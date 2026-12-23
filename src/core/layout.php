<?php
/** Page shell: top bar, side navigation, flash message. */
declare(strict_types=1);

/** True when the signed-in pages use the new design (PORTAL_NEW_DESIGN, default on). */
function portal_new_design(): bool
{
    return !in_array(strtolower(trim((string) PORTAL_NEW_DESIGN)), ['0', 'off', 'no', 'false'], true);
}

/**
 * @param string|null $band New design only: HTML for the blue band at the top of the page, in place of
 *                          the plain heading. It must hold the page's h1. Already escaped by the caller.
 */
function portal_header(string $title, string $active, array $user, string $lead = '', ?string $band = null): void
{
    // Sidebar, grouped like the CRAD (SMS 2) sidebar: small section labels, then links.
    // Each enabled module (src/modules/*/module.php) adds its own section between Main and Account.
    // The Announcement Bulletin comes first: it is the page students land on after sign-in.
    $nav = [['label' => 'Main'], ['index', 'Announcement Bulletin', 'fa-bullhorn'], ['dashboard', 'Dashboard', 'fa-gauge']];
    foreach (portal_modules() as $module) {
        if ($module['nav']) {
            $nav[] = ['label' => (string) $module['label']];
            array_push($nav, ...$module['nav']);
        }
    }
    array_push($nav, ['label' => 'Account'], ['notifications', 'Notifications', 'fa-bell'], ['profile', 'My profile', 'fa-id-card']);
    $isActive = static function (string $key) use ($active): bool {
        return $key === $active;
    };
    $href = static fn(string $key): string => str_contains($key, '.php') ? $key : $key . '.php';
    $flash = portal_flash();
    $initials = '';
    foreach (array_slice(preg_split('/\s+/', trim((string) $user['name'])) ?: [], 0, 2) as $part) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
    $unread = portal_unread_count($user);
    $crumbs = $active === 'index' ? [] : [$title];
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="light" data-bs-theme="light"<?= portal_new_design() ? ' data-ui="daan"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e(PORTAL_APP_NAME) ?></title>
    <base href="<?= e(portal_base_url()) ?>/"><?php /* links are relative to the portal root, also from module folders like crad/ */ ?>
    <link rel="icon" href="assets/img/bcp-crest.png" type="image/png">
    <script>try{var t=localStorage.getItem('portal-theme');if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}}catch(e){}</script>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/vendor/fonts/inter.css">
    <link rel="stylesheet" href="assets/css/portal.css?v=13">
    <link rel="stylesheet" href="assets/css/buttons.css?v=1">
    <?php if (portal_new_design()): ?><link rel="stylesheet" href="assets/css/daan.css?v=2"><?php endif; ?>

</head>
<body class="sms-app" data-sp-idle="<?= e((string) portal_idle_seconds()) ?>" data-sp-user="<?= e((string) $user['id']) ?>" data-sp-page="<?= e(portal_current_page()) ?>" data-sp-csrf="<?= e(portal_csrf_token()) ?>">
<header class="sp-topbar">
    <button class="sp-icon-btn sp-menu" type="button" data-sp-menu aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    <a class="sp-brand" href="index.php"><img src="assets/img/bcp-crest.png" alt=""><span>BCP</span><small>Student Portal</small></a>
    <div class="sp-search" role="search">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" placeholder="Search pages..." aria-label="Search portal pages" autocomplete="off" data-sp-search aria-controls="spSearchList">
        <ul class="sp-search-list" id="spSearchList" hidden></ul>
    </div>
    <div class="sp-top-right">
        <span class="sp-clock d-none d-md-inline" data-sp-clock><?= e(date('h:i:s A')) ?></span>
        <button class="sp-icon-btn sp-theme" type="button" data-sp-theme aria-label="Dark mode"><i class="fa-regular fa-moon"></i></button>
        <a class="sp-icon-btn sp-bell" href="notifications.php" aria-label="Notifications"><i class="fa-regular fa-bell"></i><?php if ($unread > 0): ?><span class="sp-badge"><?= e((string) min(99, $unread)) ?></span><?php endif; ?></a>
        <div class="dropdown">
            <button class="sp-user dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="sp-avatar"><?= e($initials ?: 'ST') ?></span><span class="d-none d-sm-inline"><?= e($user['name']) ?></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end sp-user-menu">
                <div class="sp-user-head"><span class="sp-avatar"><?= e($initials ?: 'ST') ?></span><div><b><?= e($user['name']) ?></b><small><?= e($user['student_id'] ?? 'Student') ?></small></div></div>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item" href="profile.php"><i class="fa-regular fa-id-card me-2"></i>My profile</a>
                <a class="dropdown-item" href="notifications.php"><i class="fa-regular fa-bell me-2"></i>Notifications</a>
                <div class="dropdown-divider"></div>
                <form method="post" action="logout.php" class="m-0" data-sp-signout>
                    <?= portal_csrf_field() ?>
                    <button class="dropdown-item text-danger" type="submit"><i class="fa-solid fa-right-from-bracket me-2"></i>Sign out</button>
                </form>
            </div>
        </div>
    </div>
</header>
<div class="sp-backdrop" data-sp-menu></div>
<nav class="sp-sidebar" id="portalNav" aria-label="Portal">
    <ul class="sp-nav">
        <?php foreach ($nav as $i => $item): ?>
            <?php if (isset($item['label'])): ?>
                <li class="sp-nav-label"><?= e($item['label']) ?></li>
            <?php elseif (isset($item['group'])):
                $open = false;
                foreach ($item['items'] as [$k]) { $open = $open || $isActive($k); } ?>
                <li class="sp-group<?= $open ? ' open' : '' ?>">
                    <button type="button" class="sp-link" data-sp-group aria-expanded="<?= $open ? 'true' : 'false' ?>"><i class="fa-solid <?= e($item['icon']) ?>"></i><span><?= e($item['group']) ?></span><i class="fa-solid fa-chevron-down sp-chev"></i></button>
                    <ul>
                        <?php foreach ($item['items'] as [$key, $label, $icon]): ?>
                            <li><a class="sp-link sp-sub<?= $isActive($key) ? ' active' : '' ?>" href="<?= e($href($key)) ?>"><i class="fa-solid <?= e($icon) ?>"></i><span><?= e($label) ?></span></a></li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php else: [$key, $label, $icon] = $item; ?>
                <li><a class="sp-link<?= $isActive($key) ? ' active' : '' ?>" href="<?= e($href($key)) ?>"><i class="fa-solid <?= e($icon) ?>"></i><span><?= e($label) ?></span></a></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
    <div class="sp-side-foot"><img src="assets/img/bcp-crest.png" alt=""><span>Bestlink College of the Philippines</span></div>
</nav>
<div class="sp-content">
    <main class="sp-main">
        <nav class="sp-crumbs" aria-label="breadcrumb"><a href="index.php" aria-label="Home"><i class="fa-solid fa-house"></i></a><span>/</span><a href="index.php">Student Portal</a><span>/</span><b><?= e($active === 'index' ? 'Announcement Bulletin' : $title) ?></b></nav>
        <?php if ($band !== null && portal_new_design()): ?>
        <div class="sp-page-head sp-band"><?= $band ?></div>
        <?php else: ?>
        <div class="sp-page-head"><div><h1 class="sp-title"><?= e($title) ?></h1><?php if ($lead !== ''): ?><p class="sp-lead"><?= e($lead) ?></p><?php endif; ?></div></div>
        <?php endif; ?>
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" data-sp-flash="<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?php if (!empty($GLOBALS['portal_stale_at'])): ?>
            <div class="alert alert-warning d-flex gap-2"><i class="fa-solid fa-plug-circle-exclamation mt-1"></i><span>SMS 2 cannot be reached right now. You are seeing your last known status from <b><?= e(date('M j, Y g:i A', (int) $GLOBALS['portal_stale_at'])) ?></b>. Uploads and forms will work again once it is back.</span></div>
        <?php endif; ?>
    <?php
}

function portal_footer(): void
{
    if (!empty($GLOBALS['portal_api_errors'])) {
        echo '<div class="alert alert-warning mt-4 small">' . (!empty($GLOBALS['portal_offline'])
            ? 'SMS 2 cannot be reached right now and there is no saved status for some parts of this page yet. Please try again later.'
            : 'Some information could not be loaded from SMS 2 right now. Refresh the page to try again.') . '</div>';
    }
    ?>
    </main>
    <footer class="sp-footer"><span>&copy; <?= e(date('Y')) ?> Bestlink College of the Philippines. All rights reserved.</span><span>BCP Student Portal</span></footer>
</div>
<?php /* Shown by assets/js/session.js shortly before an inactive student is signed out. */ ?>
<div class="modal fade sp-modal sp-idle" id="spIdle" tabindex="-1" role="alertdialog" aria-labelledby="spIdleTitle" aria-describedby="spIdleText" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body">
                <div class="sp-idle-clock" data-sp-idle-ring><span data-sp-idle-left aria-hidden="true">2:00</span></div>
                <h2 id="spIdleTitle">Are you still there?</h2>
                <p id="spIdleText">You will be signed out because there was no activity. Anything you typed is kept, except chosen files.</p>
                <div class="sp-idle-actions">
                    <button type="button" class="btn btn-primary" data-sp-idle-stay>Stay signed in</button>
                    <button type="button" class="btn btn-link" data-sp-idle-out>Sign out now</button>
                </div>
                <div class="visually-hidden" aria-live="assertive" data-sp-idle-say></div>
            </div>
        </div>
    </div>
</div>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/portal.js?v=3" defer></script>
<script src="assets/js/session.js?v=1" defer></script>
</body>
</html>
    <?php
}

function portal_status_badge(?string $status): string
{
    $s = strtolower((string) $status);
    $class = 'text-bg-secondary';
    if (preg_match('/approved|accepted|completed|cleared|confirmed|(?<!un)paid|done/', $s)) {
        $class = 'text-bg-success';
    } elseif (preg_match('/reject|returned|revision|failed|cancel|not correct/', $s)) {
        $class = 'text-bg-danger';
    } elseif (preg_match('/scheduled/', $s)) {
        $class = 'text-bg-info';
    } elseif (preg_match('/pending|review|submitted|progress|sent|assigned|active/', $s)) {
        $class = 'text-bg-primary';
    }
    $label = $status !== null && $status !== '' ? (string) $status : 'None';
    if (preg_match('/^[a-z0-9_]+$/', $label)) {
        $label = ucfirst(str_replace('_', ' ', $label)); // clearance_done -> Clearance done
    }
    return '<span class="badge ' . $class . '">' . e($label) . '</span>';
}

function portal_empty(string $text): string
{
    return '<p class="sp-empty"><i class="fa-regular fa-folder-open"></i><span>' . e($text) . '</span></p>';
}

/** Card heading used by the step forms (src/modules/<key>/steps/*.php). */
function portal_step_head(string $icon, string $title, string $tone, ?array $step, string $fallback): string
{
    return '<div class="d-flex align-items-center gap-3 mb-3"><span class="sp-ic ' . e($tone) . '"><i class="fa-solid ' . e($icon) . '"></i></span>'
        . '<div class="flex-grow-1"><div class="small text-muted fw-semibold text-uppercase">' . e($step ? 'Step ' . $step['no'] : $fallback) . '</div>'
        . '<div class="fw-bold fs-5" style="color:var(--ink)">' . e($title) . '</div></div>' . portal_status_badge($step['status'] ?? null) . '</div>';
}

function portal_note(string $text, string $icon = 'fa-circle-info', string $class = ''): string
{
    return '<div class="sp-note ' . e($class) . '"><i class="fa-solid ' . e($icon) . ' mt-1"></i><span>' . e($text) . '</span></div>';
}

/** "File too big?" guide: how a student makes a PDF or Word file small enough to upload. */
function portal_file_size_guide(int $maxMb): string
{
    $steps = [
        '<b>Shrink the pictures first (Word).</b> Click any picture, then Picture Format &rarr; Compress Pictures. Uncheck "Apply only to this picture", choose 150 ppi (Web), then save.',
        '<b>Save as a smaller PDF (Word).</b> File &rarr; Save As &rarr; PDF, then choose "Minimum size (publishing online)" before saving.',
        '<b>Already a PDF?</b> Compress it with a free tool such as iLovePDF (Compress PDF) or Adobe Acrobat online, then upload the smaller file. These tools upload your file to their site.',
        '<b>Scanned pages?</b> Scan at 150 to 200 dpi in grayscale instead of color photos.',
    ];
    return '<section class="portal-card mb-3" data-sp-size-guide><div class="sp-section-h"><h2><i class="fa-solid fa-file-zipper me-2"></i>File too big?</h2></div>'
        . '<p class="small text-muted mb-2">The limit is ' . e((string) $maxMb) . ' MB per file. Most large files are big because of pictures or scans, and get much smaller with these steps:</p>'
        . '<ol class="small mb-0 ps-3">' . implode('', array_map(static fn(string $s): string => '<li class="mb-2">' . $s . '</li>', $steps)) . '</ol></section>';
}

/** File picker in the portal's drop-zone style. */
function portal_file_field(string $name, string $label, string $accept, string $hint, bool $required = true, ?string $id = null): string
{
    $id = $id ?? $name;
    return '<div class="mb-3"><label class="form-label" for="' . e($id) . '">' . e($label) . '</label>'
        . '<label class="sp-drop d-block" for="' . e($id) . '"><i class="fa-solid fa-cloud-arrow-up d-block"></i>'
        . '<b style="color:var(--ink)">Choose a file</b><br><span class="small">' . e($hint) . '</span><br><span class="small fw-semibold" data-file-name>No file selected</span></label>'
        . '<input class="visually-hidden" type="file" id="' . e($id) . '" name="' . e($name) . '" accept="' . e($accept) . '"' . ($required ? ' required' : '') . '></div>';
}
