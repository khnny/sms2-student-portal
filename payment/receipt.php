<?php
/**
 * Payments — Official Printable BCP `INVOICE (EXEMPT) — STUDENT'S COPY`
 * Consumes `GET /api/v1/me/payments/receipt/{type}/{id}` (`payment` | `cash_sale`).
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
    portal_flash('Invalid receipt link.', 'warning');
    portal_redirect('payment/history.php');
}

$res = ($studentRef !== null && pms_is_configured())
    ? pms_api('GET', 'me/payments/receipt/' . rawurlencode($type) . '/' . $id, $user, null, null, null, 15)
    : null;

$r = ($res && $res['ok'] && is_array($res['data'])) ? $res['data'] : null;

portal_header('Official Invoice (Student\'s Copy)', 'payment/history.php', $user, 'Printable Bestlink College of the Philippines Invoice (Exempt).');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=2">

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pms-no-print">
    <a class="btn btn-soft btn-sm" href="payment/history.php<?= $type === 'cash_sale' ? '?tab=store' : '' ?>">
        <i class="fa-solid fa-arrow-left me-1"></i>Back to Payment History
    </a>
    <?php if ($r !== null): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i>Print Student Copy
        </button>
    <?php endif; ?>
</div>

<?php if ($r === null): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Receipt unavailable.</strong> <?= e((string) ($res['error'] ?? 'Official receipt could not be found.')) ?></div>
    </div>
<?php else:
    $invNo = (string) ($r['receipt_number'] ?: $r['reference_number'] ?: ('INV-' . $id));
    $issuedRaw = (string) ($r['verified_at'] ?? $r['sold_at'] ?? $r['payment_date'] ?? $r['created_at'] ?? '');
    $issuedSlash = $issuedRaw !== '' ? date('m/d/Y', strtotime($issuedRaw) ?: time()) : date('m/d/Y');
    $issuedDash = $issuedRaw !== '' ? date('m-d-Y', strtotime($issuedRaw) ?: time()) : date('m-d-Y');
    $seriesNo = ($type === 'cash_sale' ? 'SS-SER-' : 'OR-SER-') . ($issuedRaw !== '' ? date('Y', strtotime($issuedRaw) ?: time()) : date('Y'));
    $studentName = (string) ($r['full_name'] ?? $r['student_name'] ?? $user['name']);
    $studentNo = (string) ($r['student_number'] ?? $studentRef);
    $lines = is_array($r['items'] ?? $r['allocations'] ?? null) ? ($r['items'] ?? $r['allocations']) : [];
    $grossStr = (string) ($r['gross_total'] ?? $r['gross_amount'] ?? $r['total_amount'] ?? $r['amount'] ?? '0.00');
    $refundStr = (string) ($r['refunded_total'] ?? $r['refunded_amount'] ?? '0.00');
    $netStr = (string) ($r['net_total'] ?? $r['net_amount'] ?? $r['amount'] ?? $grossStr);
    $refundC = pms_decimal_to_centavos($refundStr);
    $words = pms_amount_in_words($netStr);
    $cashierName = (string) ($r['cashier_name'] ?? $r['verified_by_name'] ?? 'Official System Verification');
    $blankRows = max(0, 6 - max(1, count($lines)));
    $channelDisplay = $type === 'cash_sale'
        ? 'Cashier School Store (Cash)'
        : (trim((string) ($r['payment_method'] ?? '') . ' ' . (string) ($r['payment_channel'] ?? '')) ?: 'Official Payment');
?>
    <article class="pms-bcp-invoice" aria-label="Bestlink College of the Philippines Invoice Exempt">
        <div class="pms-bcp-head">
            <img class="pms-bcp-crest" src="assets/img/bcp-crest.png" alt="Bestlink College Crest">
            <div class="pms-bcp-school">
                <h1>BESTLINK COLLEGE OF THE PHILIPPINES, INC.</h1>
                <p>NON-VAT REG. TIN [SCHOOL TIN]</p>
                <p>1071 QUIRINO HIGHWAY KALIGAYAHAN NOVALICHES 1124</p>
                <p>QUEZON CITY NCR, SECOND DISTRICT PHILIPPINES</p>
                <p>TEL. # 3417-4355 / 8930-1565</p>
            </div>
        </div>

        <div class="pms-bcp-title-row">
            <div>
                <div class="fw-bold" style="font-size:13px;"><?= e($seriesNo) ?></div>
                <div style="font-size:12px;">&#9745; CASH SALES &nbsp; &#9744; CHARGE SALES</div>
            </div>
            <div class="pms-bcp-inv-word">
                <strong>INVOICE</strong>
                <span>(EXEMPT)</span>
                <div style="margin-top:4px;font-family:Arial,sans-serif;font-size:12px;">
                    Invoice No. <span class="pms-bcp-inv-no"><?= e($invNo) ?></span>
                </div>
                <div style="margin-top:4px;border:1px solid #1f1f1f;padding:2px 8px;font-family:Arial,sans-serif;font-size:12px;display:inline-block;">
                    Date: <strong><?= e($issuedSlash) ?></strong>
                </div>
            </div>
        </div>

        <div class="pms-bcp-box">
            <div class="fw-bold mb-1">SOLD TO:</div>
            <div>Registered Name: <strong><?= e($studentName) ?></strong> (<?= e($studentNo) ?>)</div>
            <div>TIN: —</div>
            <div>Payment Channel: <?= e($channelDisplay) ?></div>
        </div>

        <table class="pms-bcp-table">
            <thead>
                <tr>
                    <th style="width:52%;">Item Description / Nature of Service</th>
                    <th style="width:12%;">Quantity</th>
                    <th style="width:18%;">Unit Price</th>
                    <th style="width:18%;">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($lines === []): ?>
                    <tr>
                        <td><?= e($type === 'cash_sale' ? 'School Merchandise Purchase' : 'Academic Tuition / Fee Payment') ?></td>
                        <td class="text-center">1</td>
                        <td class="text-end"><?= e(pms_peso($grossStr)) ?></td>
                        <td class="text-end"><?= e(pms_peso($grossStr)) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lines as $ln):
                        $baseDesc = (string) ($ln['item_name'] ?? $ln['fee_name'] ?? $ln['description'] ?? 'Fee Item');
                        $variantStr = trim((string) ($ln['variant_name'] ?? ''));
                        $desc = $variantStr !== '' ? ($baseDesc . ' (' . $variantStr . ')') : $baseDesc;
                        $qty = (int) ($ln['quantity'] ?? 1);
                        $unitAmt = (string) ($ln['unit_price'] ?? $ln['allocated_amount'] ?? $ln['gross_line_total'] ?? $ln['line_total'] ?? $ln['amount'] ?? '0.00');
                        $lineAmt = (string) ($ln['gross_line_total'] ?? $ln['line_total'] ?? $ln['allocated_amount'] ?? $ln['amount'] ?? $unitAmt);
                    ?>
                        <tr>
                            <td><?= e($desc) ?></td>
                            <td class="text-center"><?= e((string) $qty) ?></td>
                            <td class="text-end"><?= e(pms_peso($unitAmt)) ?></td>
                            <td class="text-end"><?= e(pms_peso($lineAmt)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php for ($i = 0; $i < $blankRows; $i++): ?>
                    <tr><td>&nbsp;</td><td></td><td></td><td></td></tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="pms-bcp-bottom">
            <div>
                <div class="mb-2">&#9745; Received the amount of:</div>
                <div style="border-bottom:1px solid #1f1f1f;padding-bottom:3px;font-weight:700;"><?= e($words) ?></div>
                <div class="text-center small text-muted mb-3">(in words)</div>

                <div style="margin-top:18px;border-bottom:1px solid #1f1f1f;text-align:center;font-weight:700;padding-bottom:2px;"><?= e($cashierName) ?></div>
                <div class="text-center fw-bold" style="font-size:11px;">CASHIER / VERIFIED BY</div>
                <div class="text-center" style="font-size:10px;margin-top:4px;">VALID ONLY IF COUNTER SIGNED BY CASHIER</div>
                <div class="text-center" style="font-size:10px;text-decoration:underline;">THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAXES.</div>
            </div>

            <div>
                <table class="pms-bcp-table mb-2">
                    <tr><td>Total Sales</td><td class="text-end fw-semibold"><?= e(pms_peso($grossStr)) ?></td></tr>
                    <tr><td>Less: Discount (SC/PWD/NAAC/MOVI/SP)</td><td class="text-end">₱0.00</td></tr>
                    <tr><td>Less: Withholding Tax</td><td class="text-end">₱0.00</td></tr>
                    <?php if ($refundC > 0): ?>
                        <tr><td style="color:#b91c1c;">Less: Approved Refund</td><td class="text-end" style="color:#b91c1c;">-<?= e(pms_peso($refundStr)) ?></td></tr>
                    <?php endif; ?>
                    <tr><td class="fw-bold">TOTAL AMOUNT DUE</td><td class="text-end fw-bold"><?= e(pms_peso($netStr)) ?></td></tr>
                </table>
                <div class="pms-bcp-box mb-0" style="font-size:10.5px;">
                    <div>SC/PWD/NAAC/MOVI / Solo Parent ID No.: ___________________</div>
                    <div class="mt-1">SC/PWD/NAAC/MOVI / SP Signature: ________________________</div>
                </div>
            </div>
        </div>

        <div class="pms-bcp-footer">
            <div>
                <div class="pms-bcp-copy">STUDENT'S COPY</div>
                <div>BIR Permit OCN: — &nbsp;|&nbsp; Loose Leaf Permit No.: —</div>
            </div>
            <div class="text-end">
                <div>Date of ATP: — &nbsp;|&nbsp; Date Issued: <?= e($issuedDash) ?></div>
                <div style="color:#6b7280;font-weight:600;">STUDENT PORTAL DIGITAL COPY</div>
            </div>
        </div>
    </article>
<?php endif; ?>

<?php portal_footer();
