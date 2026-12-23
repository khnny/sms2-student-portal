<?php
/** Research library: search the finished research CRAD published or archived (GET research/library). */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
$user = portal_require_login();
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$year = is_string($_GET['year'] ?? null) ? max(0, (int) $_GET['year']) : 0;
$page = is_string($_GET['page'] ?? null) ? max(1, (int) $_GET['page']) : 1;
$library = portal_api('research/library?' . http_build_query(['year' => $year, 'page' => $page, 'q' => $q]));
$items = $library['items'] ?? [];
$total = (int) ($library['total'] ?? 0);
$pageUrl = static fn(int $n): string => 'crad/library.php?' . http_build_query(array_filter(['q' => $q, 'year' => $year]) + ['page' => $n]);
portal_header('Research library', 'crad/library.php', $user, 'Finished research of the college. See what was already done before you choose a title.');
?>
<section class="portal-card">
    <form method="get" action="crad/library.php" class="row g-2 align-items-end mb-4" role="search">
        <div class="col-md"><label class="form-label" for="lib_q">Search</label><input class="form-control" type="search" id="lib_q" name="q" maxlength="100" value="<?= e($q) ?>" placeholder="Title, author or field of study"></div>
        <div class="col-8 col-md-3"><label class="form-label" for="lib_year">Year</label>
            <select class="form-select" id="lib_year" name="year"><option value="">All years</option><?php foreach ($library['years'] ?? [] as $y): ?><option<?= (int) $y === $year ? ' selected' : '' ?>><?= e((string) $y) ?></option><?php endforeach; ?></select></div>
        <div class="col-4 col-md-auto"><button class="btn btn-primary w-100" type="submit">Search</button></div>
    </form>
    <?php if ($library === null): ?>
        <?= portal_empty('The library could not be loaded right now. Please try again in a few minutes.') ?>
    <?php elseif (!$items): ?>
        <?= portal_empty($q !== '' || $year ? 'Nothing matches your search. Try fewer words or another year.' : 'No finished research is in the library yet.') ?>
    <?php else: ?>
        <p class="small text-muted" role="status"><?= $total ?> <?= $total === 1 ? 'research' : 'results' ?><?= $q !== '' ? ' for "' . e($q) . '"' : '' ?></p>
        <?php foreach ($items as $r): ?>
            <article class="border-top py-3" data-library-item="<?= e((string) $r['id']) ?>">
                <h2 class="h6 mb-1" style="color:var(--ink)"><?= e((string) $r['title']) ?></h2>
                <div class="small"><?= e((string) $r['authors']) ?></div>
                <div class="small text-muted"><?= e(implode(', ', array_filter([(string) $r['outlet'], (string) $r['year']]))) ?></div>
                <?php if ($facts = array_filter([(string) $r['department'], (string) $r['discipline'], (string) $r['sdg']])): ?><div class="small text-muted"><?= e(implode('; ', $facts)) ?></div><?php endif; ?>
                <?php if ((string) $r['link'] !== '' && preg_match('#^https?://#i', (string) $r['link'])): ?><a class="small" href="<?= e((string) $r['link']) ?>" target="_blank" rel="noopener noreferrer">Read where it was published<span class="visually-hidden"> (opens a new tab)</span></a><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if ((int) $library['pages'] > 1): $now = (int) $library['page']; ?>
            <nav class="d-flex justify-content-between align-items-center border-top pt-3" aria-label="Pages">
                <?php if ($now > 1): ?><a class="btn btn-soft btn-sm" href="<?= e($pageUrl($now - 1)) ?>">Previous</a><?php else: ?><span></span><?php endif; ?>
                <span class="small text-muted">Page <?= $now ?> of <?= (int) $library['pages'] ?></span>
                <?php if ($now < (int) $library['pages']): ?><a class="btn btn-soft btn-sm" href="<?= e($pageUrl($now + 1)) ?>">Next</a><?php else: ?><span></span><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php portal_footer();
