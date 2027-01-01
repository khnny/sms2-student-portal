<?php
/**
 * College payment read from the Payment Management System (included by payment.php when "source" is "pms").
 * Amounts are the signed-in student's own. Groupmates show only cleared or not.
 */
$pms = $data['pms'];
$money = static fn(array $f, string $key): string => is_numeric($f[$key]) ? ($f['currency'] === 'PHP' ? '₱' : $f['currency'] . ' ') . number_format((float) $f[$key], 2) : '—';
?>
<?php if ($pms['message'] !== ''): ?><?= portal_note($pms['message'], $pms['live'] ? 'fa-circle-info' : 'fa-triangle-exclamation', 'mb-3') ?><?php endif; ?>
<?php if ($pms['fees']): ?>
    <h3 class="fs-6 fw-bold mb-2" style="color:var(--ink)">Your fees</h3>
    <div class="sp-table-wrap mb-3"><table class="table table-sm align-middle">
        <thead><tr><th>Fee</th><th class="text-end">Balance</th><th>Status</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th>Term</th></tr></thead><tbody>
        <?php foreach ($pms['fees'] as $f): ?>
            <tr>
                <td class="fw-semibold"><?= e($f['description'] ?: $f['fee_code']) ?></td>
                <td class="text-end fw-semibold"><?= e($money($f, 'remaining_balance')) ?></td>
                <td><?= portal_status_badge($f['cleared'] ? 'Cleared' : $f['payment_status']) ?></td>
                <td class="text-end"><?= e($money($f, 'amount_due')) ?></td>
                <td class="text-end"><?= e($money($f, 'amount_paid')) ?></td>
                <td><?= e(trim($f['semester'] . ' ' . $f['academic_year']) ?: '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
<?php endif; ?>
<?php foreach ($data['stages'] as $p): ?>
    <div class="border rounded-3 p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center mb-2"><b style="color:var(--ink)"><?= e($p['label']) ?></b><?= portal_status_badge($p['status_label']) ?></div>
        <?php if ($p['status'] === 'approved'): ?>
            <dl class="sp-facts mb-0"><div><dt>O.R. / reference no.</dt><dd><?= e($p['or_number'] ?: '—') ?></dd></div></dl>
        <?php else: ?>
            <ul class="list-unstyled small mb-0">
                <?php foreach ($pms['members'][$p['stage']] ?? [] as $m): ?>
                    <li class="d-flex justify-content-between gap-3 py-1"><span><?= e($m['name']) ?></span><?= portal_status_badge($m['cleared'] ? 'Cleared' : 'Not yet') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php
    require_once __DIR__ . '/../../payment/client.php';
    $payInPortal = portal_module('payment') !== null && pms_is_configured();
    if ($payInPortal): ?>
        <a class="btn btn-primary" href="payment/index.php"><i class="fa-solid fa-wallet me-1"></i>Pay in PMS</a>
    <?php elseif ($pms['pay_url'] !== ''): ?>
        <a class="btn btn-primary" href="<?= e($pms['pay_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-up-right-from-square me-1"></i>Pay in PMS</a>
    <?php endif; ?>
    <a class="btn btn-soft" href="<?= e($self) ?>"><i class="fa-solid fa-rotate me-1"></i>Refresh status</a>
</div>
<?= portal_note('Pay at the Cashier, in the PMS student portal, or by HelloMoney / AUB. The step opens once PMS shows every member of your group as fully paid.') ?>
