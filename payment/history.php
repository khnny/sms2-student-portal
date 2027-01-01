<?php
/**
 * Payments — Unified Payment History (`GET /api/v1/me/payments/history`).
 * Displays Official Tuition/Fee Payments, School Store Purchases, and Pending/Past Attempts.
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$configured = pms_is_configured();
$activeTab = in_array((string) ($_GET['tab'] ?? 'official'), ['official', 'store', 'attempts'], true)
    ? (string) ($_GET['tab'] ?? 'official')
    : 'official';

$res = ($studentRef !== null && $configured)
    ? pms_api('GET', 'me/payments/history', $user, null, null, 'pms:history', 15)
    : null;

$data = ($res && $res['ok'] && is_array($res['data'])) ? $res['data'] : null;
$allPayments = is_array($data['payments'] ?? null) ? $data['payments'] : [];
if (isset($data['official_payments']) && is_array($data['official_payments'])) {
    $officialPayments = $data['official_payments'];
    $attempts = is_array($data['gateway_attempts'] ?? $data['attempts'] ?? null) ? ($data['gateway_attempts'] ?? $data['attempts']) : [];
} else {
    $officialPayments = [];
    $attempts = [];
    foreach ($allPayments as $pRow) {
        if (!is_array($pRow)) {
            continue;
        }
        if (strtolower(trim((string) ($pRow['payment_status'] ?? ''))) === 'verified') {
            $officialPayments[] = $pRow;
        } else {
            $attempts[] = $pRow;
        }
    }
}
$schoolSales = is_array($data['school_sales'] ?? null) ? $data['school_sales'] : [];

portal_header('Payment History', 'payment/history.php', $user, 'View verified tuition payments, school store purchases, and print payment acknowledgements.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=3">

<?= pms_quick_guide('history') ?>

<?php if ($studentRef === null): ?>
    <div class="pms-banner pms-banner--warn" role="alert">
        <i class="fa-solid fa-id-card" aria-hidden="true"></i>
        <div><strong>No student number on file.</strong> Please contact the Registrar or MIS Office so your payment history can be displayed.</div>
    </div>
<?php elseif (!$configured): ?>
    <?= portal_empty('The Payments module is not connected to the Payment Management System yet.') ?>
<?php elseif ($res !== null && !$res['ok']): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Unable to load payment history.</strong> <?= e((string) ($res['error'] ?? 'Please try again later.')) ?></div>
    </div>
<?php else: ?>
    <?php if (!empty($res['cached'])): ?>
        <?= pms_cached_banner($res['cached_at']) ?>
    <?php endif; ?>

    <!-- Tab Bar + Search -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="pms-filter-pills mb-0">
            <a class="pms-filter-pill <?= $activeTab === 'official' ? 'is-active' : '' ?>" href="payment/history.php?tab=official">
                <i class="fa-solid fa-circle-check me-1"></i>Official Payments (<?= count($officialPayments) ?>)
            </a>
            <a class="pms-filter-pill <?= $activeTab === 'store' ? 'is-active' : '' ?>" href="payment/history.php?tab=store">
                <i class="fa-solid fa-bag-shopping me-1"></i>School Store Purchases (<?= count($schoolSales) ?>)
            </a>
            <a class="pms-filter-pill <?= $activeTab === 'attempts' ? 'is-active' : '' ?>" href="payment/history.php?tab=attempts">
                <i class="fa-solid fa-clock me-1"></i>Pending &amp; Past Attempts (<?= count($attempts) ?>)
            </a>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a class="btn btn-soft btn-sm" href="payment/index.php"><i class="fa-solid fa-file-invoice-dollar me-1"></i>Back to SOA</a>
            <div style="min-width:200px;max-width:280px;">
                <input type="search" class="form-control form-control-sm" placeholder="Filter by receipt, ref, or item..." data-pms-filter-input=".pms-hist-row">
            </div>
        </div>
    </div>

    <section class="portal-card">
        <?php if ($activeTab === 'official'): ?>
            <?php if ($officialPayments === []): ?>
                <?= portal_empty('No official verified tuition or fee payments recorded yet.') ?>
            <?php else: ?>
                <div class="sp-table-wrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date Verified</th>
                                <th>Receipt / OR No.</th>
                                <th>Type / Term</th>
                                <th>Method</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th class="text-end">Acknowledgement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($officialPayments as $p):
                                $recNo = (string) ($p['receipt_number'] ?: $p['reference_number'] ?: '—');
                                $termStr = trim((string) ($p['semester'] ?? '') . ' ' . (string) ($p['academic_year'] ?? ''));
                                if ($termStr === '') {
                                    $termStr = trim((string) ($p['transaction_type'] ?? '')) ?: ('Billing #' . (int) ($p['billing_id'] ?? 0));
                                }
                                $chanStr = trim((string) ($p['payment_method'] ?? '') . ' ' . (string) ($p['payment_channel'] ?? ''));
                                $searchKey = strtolower($recNo . ' ' . (string) ($p['reference_number'] ?? '') . ' ' . $termStr . ' ' . $chanStr);
                            ?>
                                <tr class="pms-hist-row" data-search="<?= e($searchKey) ?>">
                                    <td><?= e(portal_date((string) ($p['verified_at'] ?? $p['payment_date'] ?? $p['created_at'] ?? ''), 'M j, Y g:i A')) ?></td>
                                    <td class="fw-semibold"><?= e($recNo) ?></td>
                                    <td><?= e($termStr) ?></td>
                                    <td><?= e($chanStr) ?></td>
                                    <td class="text-end fw-bold"><?= e(pms_peso(isset($p['amount']) ? (string) $p['amount'] : null)) ?></td>
                                    <td><?= pms_status_badge((string) ($p['payment_status'] ?? 'Verified')) ?></td>
                                    <td class="text-end">
                                        <?php if (!empty($p['payment_id'])): ?>
                                            <a class="btn btn-soft btn-sm" href="payment/receipt.php?type=payment&amp;id=<?= e((string) (int) $p['payment_id']) ?>">
                                                <i class="fa-solid fa-print me-1"></i>Print Acknowledgement
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        <?php elseif ($activeTab === 'store'): ?>
            <?php if ($schoolSales === []): ?>
                <?= portal_empty('No School Store purchases (uniforms, books, supplies) recorded on your account.') ?>
            <?php else: ?>
                <div class="sp-table-wrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Receipt No.</th>
                                <th>Items</th>
                                <th class="text-end">Gross</th>
                                <th class="text-end">Net Paid</th>
                                <th>Status</th>
                                <th class="text-end">Acknowledgement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($schoolSales as $s):
                                $sId = (int) ($s['cash_sale_id'] ?? $s['sale_id'] ?? 0);
                                $sRec = (string) ($s['receipt_number'] ?? '—');
                                $itemParts = [];
                                if (is_array($s['items'] ?? null)) {
                                    foreach ($s['items'] as $si) {
                                        if (!is_array($si)) {
                                            continue;
                                        }
                                        $nm = trim((string) ($si['item_name'] ?? 'Item'));
                                        $vr = trim((string) ($si['variant_name'] ?? ''));
                                        $qt = (int) ($si['quantity'] ?? 1);
                                        $itemParts[] = $nm . ($vr !== '' ? ' (' . $vr . ')' : '') . ' ×' . $qt;
                                    }
                                }
                                $sItems = $itemParts !== []
                                    ? implode(', ', $itemParts)
                                    : (string) ($s['items_summary'] ?? 'School Merchandise');
                                $gross = isset($s['gross_total']) ? (string) $s['gross_total'] : (isset($s['total_amount']) ? (string) $s['total_amount'] : null);
                                $net = isset($s['net_total']) ? (string) $s['net_total'] : (isset($s['net_amount']) ? (string) $s['net_amount'] : $gross);
                                $sStatus = (string) ($s['status'] ?? 'Completed');
                                $searchKey = strtolower($sRec . ' ' . $sItems . ' ' . $sStatus);
                            ?>
                                <tr class="pms-hist-row" data-search="<?= e($searchKey) ?>">
                                    <td><?= e(portal_date((string) ($s['sold_at'] ?? $s['created_at'] ?? ''), 'M j, Y g:i A')) ?></td>
                                    <td class="fw-semibold"><?= e($sRec) ?></td>
                                    <td><?= e($sItems) ?></td>
                                    <td class="text-end"><?= e(pms_peso($gross)) ?></td>
                                    <td class="text-end fw-bold"><?= e(pms_peso($net)) ?></td>
                                    <td><?= pms_status_badge($sStatus) ?></td>
                                    <td class="text-end">
                                        <?php if ($sId > 0): ?>
                                            <a class="btn btn-soft btn-sm" href="payment/receipt.php?type=cash_sale&amp;id=<?= e((string) $sId) ?>">
                                                <i class="fa-solid fa-print me-1"></i>Print Acknowledgement
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <?php if ($attempts === []): ?>
                <?= portal_empty('No pending, expired, or cancelled online checkout attempts.') ?>
            <?php else: ?>
                <div class="sp-table-wrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Reference No.</th>
                                <th>Channel</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attempts as $a):
                                $ref = (string) ($a['reference_number'] ?? '');
                                $st = (string) ($a['payment_status'] ?? 'Pending');
                                $searchKey = strtolower($ref . ' ' . (string) ($a['payment_channel'] ?? '') . ' ' . $st);
                            ?>
                                <tr class="pms-hist-row" data-search="<?= e($searchKey) ?>">
                                    <td><?= e(portal_date((string) ($a['created_at'] ?? ''), 'M j, Y g:i A')) ?></td>
                                    <td class="fw-semibold"><?= e($ref ?: '—') ?></td>
                                    <td><?= e((string) ($a['payment_channel'] ?? 'Online')) ?></td>
                                    <td class="text-end fw-semibold"><?= e(pms_peso((string) ($a['checkout_total'] ?? $a['amount'] ?? '0.00'))) ?></td>
                                    <td><?= pms_status_badge($st) ?></td>
                                    <td class="text-end">
                                        <?php if (strtolower($st) === 'pending' && $ref !== ''): ?>
                                            <a class="btn btn-primary btn-sm" href="payment/checkout.php?ref=<?= e(rawurlencode($ref)) ?>">Resume / Status</a>
                                        <?php else: ?>
                                            <span class="small text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<script src="assets/js/payment/checkout.js?v=3" defer></script>
<?php portal_footer();
