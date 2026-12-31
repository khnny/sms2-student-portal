<?php
/**
 * Payments — Printable Statement of Account (`GET /api/v1/me/payments/soa/{billingId}`).
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$billingId = (int) ($_GET['billing_id'] ?? 0);

if ($billingId <= 0) {
    portal_flash('Select a term from Balance & Pay to view its Statement of Account.', 'info');
    portal_redirect('payment/index.php');
}

$soaRes = ($studentRef !== null && pms_is_configured())
    ? pms_api('GET', 'me/payments/soa/' . $billingId, $user, null, null, 'pms:soa:' . $billingId, 15)
    : null;

$data = ($soaRes && $soaRes['ok'] && is_array($soaRes['data'])) ? $soaRes['data'] : null;
$billing = is_array($data['billing'] ?? null) ? $data['billing'] : (is_array($data) ? $data : null);
$items = is_array($billing['items'] ?? null) ? $billing['items'] : [];
$payments = is_array($data['official_payments'] ?? null) ? $data['official_payments'] : [];

portal_header('Statement of Account (SOA)', 'payment/index.php', $user, 'Official itemized assessment, adjustments, credits, and verified payments.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=1">

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pms-no-print">
    <a class="btn btn-soft btn-sm" href="payment/index.php"><i class="fa-solid fa-arrow-left me-1"></i>Back to Balance &amp; Pay</a>
    <?php if ($billing !== null): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i>Print / Save SOA as PDF
        </button>
    <?php endif; ?>
</div>

<?php if ($studentRef === null): ?>
    <div class="pms-banner pms-banner--warn" role="alert">
        <i class="fa-solid fa-id-card" aria-hidden="true"></i>
        <div><strong>No student number on file.</strong></div>
    </div>
<?php elseif ($soaRes === null || !$soaRes['ok'] || $billing === null): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Statement of Account unavailable.</strong> <?= e((string) ($soaRes['error'] ?? 'Billing record not found.')) ?></div>
    </div>
<?php else: ?>
    <?php if (!empty($soaRes['cached'])): ?>
        <?= pms_cached_banner($soaRes['cached_at']) ?>
    <?php endif; ?>

    <section class="portal-card p-4">
        <div class="text-center border-bottom pb-3 mb-4">
            <img src="assets/img/bcp-crest.png" alt="BCP" style="width:52px;height:auto;" class="mb-2">
            <h2 class="h5 fw-bold mb-1">BESTLINK COLLEGE OF THE PHILIPPINES, INC.</h2>
            <p class="small text-muted mb-1">1071 Quirino Highway, Kaligayahan, Novaliches, Quezon City</p>
            <div class="fw-bold text-uppercase small text-primary">Official Statement of Account (SOA)</div>
        </div>

        <div class="row g-3 mb-4 small">
            <div class="col-md-6">
                <div><span class="text-muted">Student Name:</span> <strong><?= e((string) ($billing['full_name'] ?? $user['name'])) ?></strong></div>
                <div><span class="text-muted">Student Number:</span> <strong><?= e((string) ($billing['student_number'] ?? $studentRef)) ?></strong></div>
            </div>
            <div class="col-md-6 text-md-end">
                <div><span class="text-muted">Academic Term:</span> <strong><?= e(trim((string) ($billing['semester'] ?? '') . ' · AY ' . (string) ($billing['academic_year'] ?? ''))) ?></strong></div>
                <div><span class="text-muted">Status:</span> <?= pms_status_badge((string) ($billing['billing_status'] ?? 'Unpaid')) ?></div>
            </div>
        </div>

        <h3 class="h6 fw-bold mb-2">Assessed Fees &amp; Adjustments</h3>
        <div class="sp-table-wrap mb-4">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th>Fee Description</th>
                        <th class="text-end">Original</th>
                        <th class="text-end">Adjustments</th>
                        <th class="text-end">Effective</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it):
                        $deb = pms_decimal_to_centavos((string) ($it['debit_adjustments'] ?? '0.00'));
                        $crd = pms_decimal_to_centavos((string) ($it['credit_adjustments'] ?? '0.00'));
                        $adjNet = $deb - $crd;
                    ?>
                        <tr>
                            <td class="fw-semibold"><?= e((string) ($it['fee_name'] ?? 'Fee')) ?></td>
                            <td class="text-end"><?= e(pms_peso((string) ($it['original_amount'] ?? '0.00'))) ?></td>
                            <td class="text-end"><?= e($adjNet === 0 ? '₱0.00' : pms_peso(pms_centavos_to_decimal($adjNet))) ?></td>
                            <td class="text-end"><?= e(pms_peso((string) ($it['effective_amount'] ?? '0.00'))) ?></td>
                            <td class="text-end text-success"><?= e(pms_peso((string) ($it['net_allocated'] ?? '0.00'))) ?></td>
                            <td class="text-end fw-bold"><?= e(pms_peso((string) ($it['outstanding'] ?? '0.00'))) ?></td>
                            <td><?= pms_status_badge((string) ($it['status'] ?? 'Unpaid')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3" class="text-end">Totals</th>
                        <th class="text-end"><?= e(pms_peso((string) ($billing['effective_total'] ?? '0.00'))) ?></th>
                        <th class="text-end text-success"><?= e(pms_peso((string) ($billing['net_allocated'] ?? '0.00'))) ?></th>
                        <th class="text-end text-danger"><?= e(pms_peso((string) ($billing['outstanding_balance'] ?? '0.00'))) ?></th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <h3 class="h6 fw-bold mb-2">Verified Payments Applied</h3>
        <?php if ($payments === []): ?>
            <p class="small text-muted mb-0">No verified payments have been applied to this term yet.</p>
        <?php else: ?>
            <div class="sp-table-wrap">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Receipt / OR No.</th>
                            <th>Channel</th>
                            <th class="text-end">Amount</th>
                            <th class="pms-no-print text-end">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?= e(portal_date((string) ($p['verified_at'] ?? $p['created_at'] ?? ''), 'M j, Y g:i A')) ?></td>
                                <td class="fw-semibold"><?= e((string) ($p['receipt_number'] ?: $p['reference_number'] ?: '—')) ?></td>
                                <td><?= e(trim((string) ($p['payment_method'] ?? '') . ' ' . (string) ($p['payment_channel'] ?? ''))) ?></td>
                                <td class="text-end fw-semibold"><?= e(pms_peso((string) ($p['amount'] ?? '0.00'))) ?></td>
                                <td class="pms-no-print text-end">
                                    <?php if (!empty($p['payment_id'])): ?>
                                        <a class="btn btn-soft btn-sm" href="payment/receipt.php?type=payment&amp;id=<?= e((string) (int) $p['payment_id']) ?>">
                                            <i class="fa-solid fa-receipt me-1"></i>Invoice
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php portal_footer();
