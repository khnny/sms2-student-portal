<?php
/**
 * Repository and publication record (read-only; included by crad/step.php).
 * Uses $data from GET me/research/publication: available, message, publication{title, authors, outlet, date, doi_link, status}.
 * CRAD records the publication in SMS 2; the student only sees it here.
 */
$pub = is_array($data) ? $data : null;
$rec = is_array($pub['publication'] ?? null) ? $pub['publication'] : null;
$link = (string) ($rec['doi_link'] ?? '');
$safeLink = preg_match('#^https?://#i', $link) === 1 ? $link : '';
?>
<section class="portal-card mb-3">
    <div class="d-flex align-items-center gap-3 mb-3">
        <span class="sp-ic <?= e($tone) ?>"><i class="fa-solid fa-box-archive"></i></span>
        <div class="flex-grow-1"><div class="small text-muted fw-semibold text-uppercase"><?= $step ? 'Step ' . e((string) $step['no']) : 'Repository' ?></div><div class="fw-bold fs-5" style="color:var(--ink)">Repository and publication</div></div>
        <?= portal_status_badge($rec['status'] ?? ($step['status'] ?? null)) ?>
    </div>
    <?php if ($pub === null): ?>
        <?= portal_empty('Your repository record could not be loaded right now. Please refresh the page.') ?>
    <?php elseif ($rec === null): ?>
        <div class="sp-note"><i class="fa-solid fa-circle-info mt-1"></i><span><?= e((string) ($pub['message'] ?? '') ?: 'CRAD has not recorded your research in the repository yet.') ?></span></div>
    <?php else: ?>
        <dl class="row small mb-0">
            <dt class="col-sm-4">Title</dt><dd class="col-sm-8"><?= e($rec['title'] !== '' ? $rec['title'] : 'Not on file') ?></dd>
            <dt class="col-sm-4">Authors</dt><dd class="col-sm-8"><?= e(($rec['authors'] ?? '') !== '' ? $rec['authors'] : 'Not on file') ?></dd>
            <dt class="col-sm-4">Outlet</dt><dd class="col-sm-8"><?= e(($rec['outlet'] ?? '') !== '' ? $rec['outlet'] : 'Not on file') ?></dd>
            <dt class="col-sm-4">Date</dt><dd class="col-sm-8"><?= e(!empty($rec['date']) ? portal_date($rec['date']) : 'Not on file') ?></dd>
            <dt class="col-sm-4">Link / DOI</dt>
            <dd class="col-sm-8 text-break"><?php if ($safeLink !== ''): ?><a href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer"><?= e($safeLink) ?></a><?php elseif ($link !== ''): ?><?= e($link) ?><?php else: ?>Not on file<?php endif; ?></dd>
        </dl>
        <p class="small text-muted mt-3 mb-0">This record is kept by CRAD. If something is wrong, contact your CRAD Officer.</p>
    <?php endif; ?>
</section>
