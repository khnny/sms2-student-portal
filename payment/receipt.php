<?php
/**
 * Payments — Printable Payment Acknowledgement (Student Digital Copy)
 * Consumes `GET /api/v1/me/payments/receipt/{type}/{id}` (`payment` | `cash_sale`).
 * Displays only verified PMS fields (no placeholder TIN, fabricated series, or BIR tax lines).
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$type = (string) ($_GET['type'] ?? 'payment');
$id = (int) ($_GET['id'] ?? 0);

if (!in_array($type, ['payment', 'cash_sale'], true) || $id <= 0) {
    portal_flash('Invalid payment acknowledgement link.', 'warning');
    portal_redirect(portal_url('payment/history.php'));
}

$res = ($studentRef !== null && pms_is_configured())
    ? pms_api('GET', 'me/payments/receipt/' . rawurlencode($type) . '/' . $id, $user, null, null, null, 15)
    : null;

$r = ($res && $res['ok'] && is_array($res['data'])) ? $res['data'] : null;

portal_header('Payment Acknowledgement', 'payment/history.php', $user, 'Printable digital payment acknowledgement for your verified payment or school store purchase.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=3">

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pms-no-print">
    <a class="btn btn-soft btn-sm" href="payment/history.php<?= $type === 'cash_sale' ? '?tab=store' : '' ?>">
        <i class="fa-solid fa-arrow-left me-1"></i>Back to Payment History
    </a>
    <?php if ($r !== null): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i>Print Acknowledgement
        </button>
    <?php endif; ?>
</div>

<?php if ($r === null): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Payment acknowledgement unavailable.</strong> <?= e((string) ($res['error'] ?? 'Payment record could not be found.')) ?></div>
    </div>
<?php else:
    $receiptNo = trim((string) ($r['receipt_number'] ?? ''));
    $referenceNo = trim((string) ($r['reference_number'] ?? ''));
    $docNo = $receiptNo !== '' ? $receiptNo : ($referenceNo !== '' ? $referenceNo : ('REF-' . $id));
    $issuedRaw = (string) ($r['verified_at'] ?? $r['sold_at'] ?? $r['payment_date'] ?? $r['created_at'] ?? '');
    $issuedDisplay = $issuedRaw !== '' ? portal_date($issuedRaw, 'M j, Y g:i A') : '—';
    $studentName = (string) ($r['full_name'] ?? $r['student_name'] ?? $user['name']);
    $studentNo = (string) ($r['student_number'] ?? $studentRef);
    $termDisplay = trim((string) ($r['academic_year'] ?? '') . ' ' . (string) ($r['semester'] ?? ''));
    $lines = is_array($r['items'] ?? $r['allocations'] ?? null) ? ($r['items'] ?? $r['allocations']) : [];
    $grossRaw = $r['gross_total'] ?? $r['gross_amount'] ?? $r['total_amount'] ?? $r['amount'] ?? null;
    $refundRaw = $r['refunded_total'] ?? $r['refunded_amount'] ?? '0.00';
    $netRaw = $r['net_total'] ?? $r['net_amount'] ?? $r['amount'] ?? $grossRaw;
    $grossStr = is_string($grossRaw) || is_int($grossRaw) ? (string) $grossRaw : null;
    $refundStr = is_string($refundRaw) || is_int($refundRaw) ? (string) $refundRaw : '0.00';
    $netStr = is_string($netRaw) || is_int($netRaw) ? (string) $netRaw : null;
    $refundC = pms_decimal_to_centavos($refundStr) ?? 0;
    $netC = pms_decimal_to_centavos($netStr);
    $words = $netC !== null ? pms_amount_in_words($netStr) : 'Amount unavailable';
    $channelDisplay = $type === 'cash_sale'
        ? 'Cashier School Store (Cash)'
        : (trim((string) ($r['payment_method'] ?? '') . ' ' . (string) ($r['payment_channel'] ?? '')) ?: 'Verified Payment');
    $statusLabel = (string) ($r['status'] ?? $r['payment_status'] ?? 'Verified');
?>
    <article class="pms-ack-doc" aria-label="Bestlink College of the Philippines Payment Acknowledgement">
        <div class="pms-ack-head">
            <img class="pms-ack-crest" src="assets/img/bcp-crest.png" alt="Bestlink College Crest">
            <div class="pms-ack-school">
                <h1>BESTLINK COLLEGE OF THE PHILIPPINES, INC.</h1>
                <p>1071 Quirino Highway, Kaligayahan, Novaliches, Quezon City</p>
                <p>Tel. # 3417-4355 / 8930-1565</p>
            </div>
            <div class="pms-ack-tag">
                <strong>PAYMENT ACKNOWLEDGEMENT</strong>
                <span>STUDENT DIGITAL COPY</span>
            </div>
        </div>

        <div class="pms-ack-meta-grid">
            <div>
                <small>Student Name</small>
                <strong><?= e($studentName) ?></strong>
            </div>
            <div>
                <small>Student Number</small>
                <strong><?= e($studentNo) ?></strong>
            </div>
            <div>
                <small>Receipt / Reference No.</small>
                <strong class="pms-ack-ref"><?= e($docNo) ?></strong>
            </div>
            <div>
                <small>Date Verified</small>
                <strong><?= e($issuedDisplay) ?></strong>
            </div>
            <div>
                <small>Payment Method / Channel</small>
                <strong><?= e($channelDisplay) ?></strong>
            </div>
            <div>
                <small>Status</small>
                <div><?= pms_status_badge($statusLabel) ?></div>
            </div>
            <?php if ($termDisplay !== ''): ?>
                <div>
                    <small>Academic Term</small>
                    <strong><?= e($termDisplay) ?></strong>
                </div>
            <?php endif; ?>
            <?php if ($receiptNo !== '' && $referenceNo !== '' && $receiptNo !== $referenceNo): ?>
                <div>
                    <small>Transaction Reference</small>
                    <strong><?= e($referenceNo) ?></strong>
                </div>
            <?php endif; ?>
        </div>

        <div class="sp-table-wrap mb-3">
            <table class="table table-sm align-middle mb-0 pms-ack-table">
                <thead>
                    <tr>
                        <th style="width:52%;">Particulars / Item Description</th>
                        <th class="text-center" style="width:12%;">Qty</th>
                        <th class="text-end" style="width:18%;">Unit Price</th>
                        <th class="text-end" style="width:18%;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($lines === []): ?>
                        <tr>
                            <td><?= e($type === 'cash_sale' ? 'School Store Purchase' : 'Academic Tuition / Fee Payment') ?></td>
                            <td class="text-center">1</td>
                            <td class="text-end"><?= e(pms_peso($grossStr)) ?></td>
                            <td class="text-end fw-semibold"><?= e(pms_peso($grossStr)) ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($lines as $ln):
                            $baseDesc = (string) ($ln['item_name'] ?? $ln['fee_name'] ?? $ln['description'] ?? 'Fee Item');
                            $variantStr = trim((string) ($ln['variant_name'] ?? ''));
                            $desc = $variantStr !== '' ? ($baseDesc . ' (' . $variantStr . ')') : $baseDesc;
                            $qty = (int) ($ln['quantity'] ?? 1);
                            $unitAmt = isset($ln['unit_price']) ? (string) $ln['unit_price'] : (isset($ln['allocated_amount']) ? (string) $ln['allocated_amount'] : (isset($ln['gross_line_total']) ? (string) $ln['gross_line_total'] : null));
                            $lineAmt = isset($ln['gross_line_total']) ? (string) $ln['gross_line_total'] : (isset($ln['allocated_amount']) ? (string) $ln['allocated_amount'] : (isset($ln['line_total']) ? (string) $ln['line_total'] : $unitAmt));
                        ?>
                            <tr>
                                <td><?= e($desc) ?></td>
                                <td class="text-center"><?= e((string) $qty) ?></td>
                                <td class="text-end"><?= e(pms_peso($unitAmt)) ?></td>
                                <td class="text-end fw-semibold"><?= e(pms_peso($lineAmt)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pms-ack-totals-grid">
            <div class="pms-ack-words">
                <small>Amount in Words</small>
                <strong><?= e($words) ?></strong>
            </div>
            <div class="pms-ack-summary">
                <div class="pms-ack-summary-row">
                    <span>Gross Amount</span>
                    <strong><?= e(pms_peso($grossStr)) ?></strong>
                </div>
                <?php if ($refundC > 0): ?>
                    <div class="pms-ack-summary-row text-danger">
                        <span>Less: Approved Refund</span>
                        <strong>-<?= e(pms_peso($refundStr)) ?></strong>
                    </div>
                <?php endif; ?>
                <div class="pms-ack-summary-row pms-ack-summary-row--total">
                    <span>Net Amount Paid</span>
                    <strong><?= e(pms_peso($netStr)) ?></strong>
                </div>
            </div>
        </div>

        <div class="pms-ack-footer">
            <p class="mb-0">
                <strong>Digital Payment Acknowledgement:</strong> Generated by the Bestlink College of the Philippines Student Portal from verified Payment Management System records. This is not an official BIR invoice; request a counter-signed official receipt from the Cashier Office when required.
            </p>
        </div>
    </article>
<?php endif; ?>

<?php portal_footer();
