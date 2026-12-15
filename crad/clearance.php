<?php
/** Research clearance and college payment status. */
declare(strict_types=1);
require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/crad/clearance-checklist.php';
$user = portal_require_login();
$data = portal_api('me/clearance') ?? ['clearances' => [], 'payments' => []];
$form = portal_api('me/research/clearance-form');
$stages = !empty($form['available']) ? $form['stages'] : [];
$payment = $stages ? portal_api('me/research/payment') : null;
$chapters = $stages ? portal_api('me/research/chapters') : null;
$manuscript = $stages ? portal_api('me/research/manuscript') : null;
$stage = static fn($s) => ucwords(str_replace('_', ' ', (string) $s));
portal_header('Clearance & payment', 'crad/clearance.php', $user, 'Your college payment and research clearance status.');
?>
<?php if ($stages): ?>
<section class="portal-card mb-3">
    <div class="sp-section-h mb-3"><h2>Clearance requirements</h2></div>
    <div class="sp-reqs-grid">
        <?php foreach ($stages as $s): ?>
            <?= portal_clearance_checklist($s['label'] . ' clearance', portal_clearance_items($s, $payment, $chapters, $manuscript, $stages)) ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<div class="row g-3">
    <div class="col-xl-6">
        <section class="portal-card h-100">
            <div class="sp-card-head">
                <span class="sp-ic rose"><i class="fa-solid fa-receipt"></i></span>
                <div><h2>College payment</h2><p>Proof of payment you uploaded for each stage</p></div>
                <a class="btn btn-sm btn-soft" href="crad/step.php?do=payment">Upload payment</a>
            </div>
            <?php if ($data['payments']): ?>
                <div class="sp-table-wrap"><table class="table table-sm align-middle"><thead><tr><th>Stage</th><th>OR number</th><th>Uploaded</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($data['payments'] as $p): ?>
                    <tr><td class="fw-semibold"><?= e($stage($p['stage'])) ?></td><td><?= e($p['or_number'] ?: '—') ?></td><td><?= e(portal_date($p['uploaded_at'])) ?></td><td><?= portal_status_badge($p['status']) ?></td></tr>
                    <?php if (!empty($p['remarks'])): ?><tr><td colspan="4" class="small text-muted" style="white-space:normal"><i class="fa-regular fa-comment me-1"></i><?= e($p['remarks']) ?></td></tr><?php endif; ?>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php else: ?>
                <?= portal_empty('No payment uploaded yet.') ?>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="portal-card h-100">
            <div class="sp-card-head">
                <span class="sp-ic green"><i class="fa-solid fa-clipboard-check"></i></span>
                <div><h2>Research clearance</h2><p>Signatures and checks for each stage</p></div>
                <a class="btn btn-sm btn-soft" href="crad/step.php?do=clearance">Open clearance form</a>
            </div>
            <?php if ($data['clearances']): ?>
                <?php foreach ($data['clearances'] as $n => $c): ?>
                    <div class="<?= $n ? 'border-top pt-3 mt-3' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center"><strong style="color:var(--ink)"><?= e($stage($c['stage'])) ?></strong><?= portal_status_badge($c['status']) ?></div>
                        <ul class="sp-checklist">
                            <?php foreach (['adviser_signed' => 'Adviser signature', 'crad_signed' => 'CRAD signature', 'mis_verified' => 'MIS verified', 'aa_verified' => 'Academic Affairs verified'] as $k => $label): ?>
                                <li class="<?= $c[$k] ? 'ok' : '' ?>"><i class="fa-solid <?= $c[$k] ? 'fa-check' : 'fa-minus' ?>"></i><?= e($label) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (!empty($c['crad_remarks'])): ?><?= portal_note('CRAD: ' . $c['crad_remarks'], 'fa-comment', 'mt-2') ?><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <?= portal_empty('No clearance started yet.') ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php portal_footer();
