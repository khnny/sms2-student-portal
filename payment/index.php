<?php
/**
 * Payments — Statement of Account (SOA) & Online Payment Hub
 * Consumes:
 *   GET /api/v1/me/payments/summary        (terms list, student credit, available channels, pending intents)
 *   GET /api/v1/me/payments/soa/{billingId} (authoritative SOA breakdown + official_payments for LESS: PAYMENTS)
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$configured = pms_is_configured();

$summaryRes = ($studentRef !== null && $configured)
    ? pms_api('GET', 'me/payments/summary', $user, null, null, 'pms:summary', 15)
    : null;

$sumData = ($summaryRes && $summaryRes['ok'] && is_array($summaryRes['data'])) ? $summaryRes['data'] : null;
$acctSummary = is_array($sumData['account_summary'] ?? null) ? $sumData['account_summary'] : ($sumData ?? []);
$terms = is_array($acctSummary['terms'] ?? null) ? $acctSummary['terms'] : [];
$pendingIntents = is_array($sumData['pending_intents'] ?? null) ? $sumData['pending_intents'] : [];
$channels = is_array($sumData['available_channels'] ?? null) ? $sumData['available_channels'] : [];
$studentCredit = is_array($acctSummary['student_credit'] ?? null) ? $acctSummary['student_credit'] : [];
$activeEnv = (string) ($sumData['active_environment'] ?? 'live');
$consolidatedOutstanding = isset($acctSummary['consolidated_outstanding']) ? (string) $acctSummary['consolidated_outstanding'] : null;

// Resolve selected Academic Term (explicit ?billing_id=..., else active OPEN term, else latest term)
$requestedBillingId = (int) ($_GET['billing_id'] ?? 0);
$selectedTerm = null;
if ($terms !== []) {
    if ($requestedBillingId > 0) {
        foreach ($terms as $t) {
            if ((int) ($t['billing_id'] ?? 0) === $requestedBillingId) {
                $selectedTerm = $t;
                break;
            }
        }
    }
    if ($selectedTerm === null) {
        foreach (array_reverse($terms) as $t) {
            if (strtoupper((string) ($t['term_status'] ?? '')) === 'OPEN') {
                $selectedTerm = $t;
                break;
            }
        }
    }
    if ($selectedTerm === null) {
        $selectedTerm = $terms[count($terms) - 1];
    }
}

$selectedBillingId = is_array($selectedTerm) ? (int) ($selectedTerm['billing_id'] ?? 0) : 0;
$soaRes = ($selectedBillingId > 0 && $studentRef !== null && $configured)
    ? pms_api('GET', 'me/payments/soa/' . $selectedBillingId, $user, null, null, 'pms:soa:' . $selectedBillingId, 15)
    : null;

$soaLoadFailed = ($soaRes !== null && !$soaRes['ok']);
$soaPayload = (!$soaLoadFailed && $soaRes && is_array($soaRes['data'])) ? $soaRes['data'] : null;
$soaTerm = (!$soaLoadFailed && is_array($soaPayload['soa'] ?? null)) ? $soaPayload['soa'] : null;
$officialPayments = (!$soaLoadFailed && is_array($soaPayload['official_payments'] ?? null)) ? $soaPayload['official_payments'] : [];
$isCached = !empty($summaryRes['cached']) || !empty($soaRes['cached']);
$cachedAt = !empty($soaRes['cached']) ? ($soaRes['cached_at'] ?? null) : ($summaryRes['cached_at'] ?? null);

$termLabel = static function (array $t): string {
    $ay = (string) ($t['academic_year'] ?? '');
    $sem = (string) ($t['semester'] ?? '');
    $semLabel = strtolower($sem) === 'summer' ? 'Summer Term' : ($sem !== '' ? ($sem . ' Semester') : '');
    $activeTag = strtoupper((string) ($t['term_status'] ?? '')) === 'OPEN' ? ' (Active)' : '';
    return trim($ay . ' ' . $semLabel) . $activeTag;
};

portal_header(
    'Statement of Account (SOA)',
    'payment/index.php',
    $user,
    'Review your itemized tuition, miscellaneous, and supplementary fees, verified payments, and pay eligible balances online via QR Ph.'
);
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=3">

<?php if ($studentRef === null): ?>
    <div class="pms-banner pms-banner--warn" role="alert">
        <i class="fa-solid fa-id-card" aria-hidden="true"></i>
        <div><strong>No student number on file.</strong> Your portal account does not have an assigned student number yet. Please contact the Registrar or MIS Office so your Statement of Account can be linked.</div>
    </div>
<?php elseif (!$configured): ?>
    <?= portal_empty('The Payments module is not connected to the Payment Management System yet. Please check back once your school administrator completes setup.') ?>
<?php elseif ($summaryRes !== null && !$summaryRes['ok']): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Unable to load Statement of Account.</strong> <?= e((string) ($summaryRes['error'] ?? 'Please try again later.')) ?></div>
    </div>
<?php else: ?>
    <?php if ($isCached): ?>
        <?= pms_cached_banner($cachedAt) ?>
    <?php endif; ?>

    <?php if ($activeEnv === 'test'): ?>
        <div class="pms-banner pms-banner--info pms-no-print" role="status">
            <i class="fa-solid fa-flask" aria-hidden="true"></i>
            <div><strong>PayMongo Test Mode is active.</strong> Online checkout uses sandbox test credentials.</div>
        </div>
    <?php endif; ?>

    <!-- Top Term Switcher + Print Button -->
    <div class="pms-soa-topbar pms-no-print">
        <div class="small text-muted">
            Student: <strong><?= e((string) ($sumData['full_name'] ?? $user['name'])) ?></strong>
            · ID: <strong><?= e($studentRef) ?></strong>
            <?php if (!empty($sumData['course'])): ?>
                · <?= e((string) $sumData['course']) ?><?= !empty($sumData['year_level']) ? (' Year ' . e((string) $sumData['year_level'])) : '' ?>
            <?php endif; ?>
        </div>
        <div class="d-flex flex-wrap align-items-end gap-2">
            <?php if (count($terms) > 0): ?>
                <form method="get" action="payment/index.php" class="m-0">
                    <label for="pmsSoaTermSelect" class="form-label small fw-semibold mb-1 d-block">Academic Year / Semester</label>
                    <select id="pmsSoaTermSelect" name="billing_id" class="form-select form-select-sm" style="min-width:250px;" onchange="this.form.submit()">
                        <?php foreach (array_reverse($terms) as $t):
                            $tid = (int) ($t['billing_id'] ?? 0);
                        ?>
                            <option value="<?= e((string) $tid) ?>" <?= $tid === $selectedBillingId ? 'selected' : '' ?>>
                                <?= e($termLabel($t)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
            <?php if (!$soaLoadFailed && $soaTerm !== null): ?>
                <button type="button" class="btn btn-soft btn-sm" onclick="window.print()">
                    <i class="fa-solid fa-print me-1"></i>Print SOA
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Print-Only Institutional SOA Header -->
    <?php if (!$soaLoadFailed && $soaTerm !== null): ?>
        <div class="d-none d-print-block text-center border-bottom pb-3 mb-3">
            <img src="assets/img/bcp-crest.png" alt="BCP" style="width:48px;height:auto;" class="mb-1">
            <h2 class="h5 fw-bold mb-0">BESTLINK COLLEGE OF THE PHILIPPINES, INC.</h2>
            <p class="small text-muted mb-1">1071 Quirino Highway, Kaligayahan, Novaliches, Quezon City</p>
            <div class="fw-bold text-uppercase small">Statement of Account (SOA) — <?= e($termLabel($soaTerm)) ?></div>
            <div class="small mt-1"><?= e((string) ($sumData['full_name'] ?? $user['name'])) ?> · <?= e($studentRef) ?></div>
        </div>
    <?php endif; ?>

    <!-- Active Pending Online Payment Banner -->
    <?php if ($pendingIntents !== [] && !$isCached): ?>
        <section class="pms-banner pms-banner--warn flex-column align-items-stretch pms-no-print" aria-label="Pending online payments">
            <div class="d-flex align-items-center gap-2 fw-bold">
                <i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>
                <span>You have an active pending online payment</span>
            </div>
            <?php foreach ($pendingIntents as $pi):
                $piRef = (string) ($pi['reference_number'] ?? '');
                $piAmt = (string) ($pi['checkout_total'] ?? $pi['amount'] ?? '0.00');
                $piChannel = (string) ($pi['payment_channel'] ?? 'QRPh');
            ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-warning-subtle">
                    <div>
                        <strong><?= e($piRef) ?></strong> · <?= e($piChannel) ?> · <strong><?= e(pms_peso($piAmt)) ?></strong>
                        <?php if (!empty($pi['expires_at'])): ?>
                            <span class="small text-muted ms-1">(expires <?= e(portal_date((string) $pi['expires_at'], 'M j, g:i A')) ?>)</span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-primary btn-sm" href="payment/checkout.php?ref=<?= e(rawurlencode($piRef)) ?>">
                            <i class="fa-solid fa-qrcode me-1"></i>Resume / Check Status
                        </a>
                        <form method="post" action="payment/checkout.php" class="m-0">
                            <?= portal_csrf_field() ?>
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="reference_number" value="<?= e($piRef) ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Cancel this pending payment attempt?');">
                                <i class="fa-solid fa-xmark me-1"></i>Cancel Attempt
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($soaLoadFailed): ?>
        <div class="pms-banner pms-banner--danger" role="alert">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <div>
                <strong>Unable to load itemized Statement of Account.</strong>
                <?= e((string) ($soaRes['error'] ?? 'The Payments service could not return your SOA breakdown for this term. Please try again shortly.')) ?>
            </div>
        </div>
    <?php elseif ($soaTerm === null): ?>
        <?= portal_empty('No academic Statement of Account is posted on your account yet.') ?>
    <?php else:
        $items = is_array($soaTerm['items'] ?? null) ? $soaTerm['items'] : [];
        $grouped = pms_group_soa_items($items, isset($soaTerm['created_at']) ? (string) $soaTerm['created_at'] : null);
        $tuitionB = $grouped['tuition'];
        $miscB = $grouped['miscellaneous'];
        $suppB = $grouped['supplementary'];
        $payableOptions = $grouped['payable_options'];
        // null = PMS sent no readable balance for an item of the group
        $groupBalance = static fn (?int $c): string => pms_peso($c === null ? null : pms_centavos_to_decimal($c));
        $groupBalanceClass = static fn (?int $c): string => $c === null ? 'text-muted' : ($c > 0 ? 'text-danger' : 'text-success');

        $termBalanceStr = isset($soaTerm['outstanding_balance']) ? (string) $soaTerm['outstanding_balance'] : null;
        $termBalanceC = pms_decimal_to_centavos($termBalanceStr);
        $termPaidStr = isset($soaTerm['net_allocated']) ? (string) $soaTerm['net_allocated'] : null;
        $termAssessedStr = isset($soaTerm['effective_total']) ? (string) $soaTerm['effective_total'] : (isset($soaTerm['original_gross']) ? (string) $soaTerm['original_gross'] : null);
        $creditStr = isset($studentCredit['available_credit']) ? (string) $studentCredit['available_credit'] : null;
        $canPayOnlineNow = !$isCached && $termBalanceC !== null && $termBalanceC > 0 && $payableOptions !== [] && $channels !== [];
    ?>

        <!-- 1. Hero Balance Summary Row (BCP Account Statement Style + Payment Button) -->
        <section class="pms-soa-hero-grid" aria-label="Current semester balance">
            <article class="pms-soa-hero-card">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold text-muted small"><?= e($termLabel($soaTerm)) ?></div>
                        <div class="small text-muted mt-1">Current Balance</div>
                        <div class="pms-soa-balance-big <?= $termBalanceC === null ? 'text-muted' : ($termBalanceC > 0 ? '' : 'text-success') ?>"><?= e(pms_peso($termBalanceStr)) ?></div>
                    </div>
                    <?= pms_status_badge((string) ($soaTerm['billing_status'] ?? ($termBalanceC === null ? 'Unavailable' : ($termBalanceC === 0 ? 'Paid' : 'Unpaid')))) ?>
                </div>

                <!-- Tuition + Misc + Supplementary Formula Strip -->
                <div class="pms-soa-formula" aria-label="Balance breakdown by fee group">
                    <div class="pms-soa-formula-part">
                        <small>Tuition Fee</small>
                        <strong><?= e($groupBalance($tuitionB['balance_centavos'])) ?></strong>
                    </div>
                    <span class="pms-soa-formula-plus" aria-hidden="true">+</span>
                    <div class="pms-soa-formula-part">
                        <small>Misc. Fee</small>
                        <strong><?= e($groupBalance($miscB['balance_centavos'])) ?></strong>
                    </div>
                    <span class="pms-soa-formula-plus" aria-hidden="true">+</span>
                    <div class="pms-soa-formula-part">
                        <small>Supp. Fee</small>
                        <strong><?= e($groupBalance($suppB['balance_centavos'])) ?></strong>
                    </div>
                </div>

                <?php if (count($terms) > 1): ?>
                    <div class="small text-muted mt-2">
                        Consolidated balance across all <?= count($terms) ?> terms: <strong><?= e(pms_peso($consolidatedOutstanding)) ?></strong>
                    </div>
                <?php endif; ?>
            </article>

            <!-- Companion Payment Action & Student Credit Card -->
            <article class="pms-soa-hero-card d-flex flex-column justify-content-between gap-3 pms-no-print">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-uppercase text-muted">Online Payment</span>
                        <span class="pms-pill pms-pill--info"><i class="fa-solid fa-qrcode"></i> QR Ph Ready</span>
                    </div>
                    <div class="small text-muted mb-2">
                        Assessed: <strong><?= e(pms_peso($termAssessedStr)) ?></strong> · Paid: <strong class="text-success"><?= e(pms_peso($termPaidStr)) ?></strong>
                    </div>
                    <div class="small text-muted">
                        Available Student Credit: <strong><?= e(pms_peso($creditStr)) ?></strong> <span class="text-muted">(tracked separately)</span>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <?php if ($termBalanceC === null): ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>
                            <i class="fa-solid fa-circle-exclamation me-1"></i>Balance Unavailable
                        </button>
                    <?php elseif ($termBalanceC <= 0): ?>
                        <button type="button" class="btn btn-success btn-sm fw-bold" disabled>
                            <i class="fa-solid fa-circle-check me-1"></i>Fully Paid
                        </button>
                    <?php elseif ($canPayOnlineNow): ?>
                        <button type="button" class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#pmsPayOnlineModal">
                            <i class="fa-solid fa-credit-card me-1"></i>Pay Online (QR Ph)
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" disabled title="Only Cashier/Bank-payable fees remain or Payments is offline">
                            <i class="fa-solid fa-building-columns me-1"></i>Pay at Cashier / Bank
                        </button>
                    <?php endif; ?>
                    <a class="btn btn-soft btn-sm" href="payment/history.php"><i class="fa-solid fa-clock-rotate-left me-1"></i>History</a>
                    <a class="btn btn-soft btn-sm" href="payment/concerns.php"><i class="fa-solid fa-circle-question me-1"></i>Concerns</a>
                </div>
            </article>
        </section>

        <!-- 2. Card 1: TUITION & ACADEMIC FEES -->
        <?php if ($tuitionB['items'] !== []): ?>
            <section class="pms-soa-section" aria-label="Tuition and academic fees">
                <div class="pms-soa-section-head">
                    <div class="pms-soa-section-title">
                        <span>Tuition &amp; Academic Fees</span>
                        <?= pms_status_badge($tuitionB['status']) ?>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Amount:</small>
                        <strong><?= e(pms_peso(pms_centavos_to_decimal($tuitionB['assessed_centavos']))) ?></strong>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Billing Date:</small>
                        <strong><?= e($tuitionB['billing_date'] ? portal_date($tuitionB['billing_date'], 'M j, Y') : '—') ?></strong>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Balance:</small>
                        <strong class="<?= $groupBalanceClass($tuitionB['balance_centavos']) ?>">
                            <?= e($groupBalance($tuitionB['balance_centavos'])) ?>
                        </strong>
                    </div>
                </div>

                <div class="sp-table-wrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Fee Particulars</th>
                                <th class="text-end">Amount</th>
                                <th class="text-end">Paid</th>
                                <th class="text-end">Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tuitionB['items'] as $it):
                                $iBalC = pms_decimal_to_centavos(isset($it['outstanding']) ? (string) $it['outstanding'] : null);
                                $iPaidC = (pms_decimal_to_centavos(isset($it['net_allocated']) ? (string) $it['net_allocated'] : '0.00') ?? 0)
                                    + (pms_decimal_to_centavos(isset($it['credit_applications']) ? (string) $it['credit_applications'] : '0.00') ?? 0);
                            ?>
                                <tr>
                                    <td class="fw-semibold"><?= e((string) ($it['fee_name'] ?? 'Tuition Fee')) ?></td>
                                    <td class="text-end"><?= e(pms_peso(isset($it['effective_amount']) ? (string) $it['effective_amount'] : (isset($it['original_amount']) ? (string) $it['original_amount'] : null))) ?></td>
                                    <td class="text-end text-success"><?= e(pms_peso(pms_centavos_to_decimal($iPaidC))) ?></td>
                                    <td class="text-end fw-bold <?= $iBalC === null ? 'text-muted' : ($iBalC > 0 ? 'text-danger' : 'text-success') ?>"><?= e(pms_peso(isset($it['outstanding']) ? (string) $it['outstanding'] : null)) ?></td>
                                    <td><?= pms_status_badge((string) ($it['status'] ?? ($iBalC === null ? 'Unavailable' : 'Unpaid'))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($tuitionB['balance_centavos'] > 0): ?>
                    <p class="small text-muted mt-2 mb-0"><i class="fa-solid fa-circle-info me-1"></i>Tuition fees are payable over the counter at the Cashier window or via verified Bank Transfer.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <!-- 3. Card 2: MISCELLANEOUS FEES (NON-ACADEMIC) -->
        <?php if ($miscB['items'] !== []): ?>
            <section class="pms-soa-section" aria-label="Miscellaneous non-academic fees">
                <div class="pms-soa-section-head">
                    <div class="pms-soa-section-title">
                        <span>Miscellaneous Fee (Non-Academic)</span>
                        <?= pms_status_badge($miscB['status']) ?>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Amount:</small>
                        <strong><?= e(pms_peso(pms_centavos_to_decimal($miscB['assessed_centavos']))) ?></strong>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Billing Date:</small>
                        <strong><?= e($miscB['billing_date'] ? portal_date($miscB['billing_date'], 'M j, Y') : '—') ?></strong>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Balance:</small>
                        <strong class="<?= $groupBalanceClass($miscB['balance_centavos']) ?>">
                            <?= e($groupBalance($miscB['balance_centavos'])) ?>
                        </strong>
                    </div>
                </div>

                <ul class="pms-soa-list">
                    <?php foreach ($miscB['items'] as $it): ?>
                        <li>
                            <span><?= e((string) ($it['fee_name'] ?? 'Miscellaneous Fee')) ?></span>
                            <strong style="font-variant-numeric:tabular-nums;"><?= e(pms_peso((string) ($it['effective_amount'] ?? $it['original_amount'] ?? '0.00'))) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <!-- 4. Card 3: SUPPLEMENTARY / ADDITIONAL FEES -->
        <?php if ($suppB['items'] !== []): ?>
            <section class="pms-soa-section" aria-label="Supplementary and additional fees">
                <div class="pms-soa-section-head">
                    <div class="pms-soa-section-title">
                        <span>Supplementary Fees</span>
                        <?= pms_status_badge($suppB['status']) ?>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Amount:</small>
                        <strong><?= e(pms_peso(pms_centavos_to_decimal($suppB['assessed_centavos']))) ?></strong>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Items:</small>
                        <strong><?= count($suppB['items']) ?> fee(s)</strong>
                    </div>
                    <div class="pms-soa-meta-col">
                        <small>Balance:</small>
                        <strong class="<?= $groupBalanceClass($suppB['balance_centavos']) ?>">
                            <?= e($groupBalance($suppB['balance_centavos'])) ?>
                        </strong>
                    </div>
                </div>

                <div class="sp-table-wrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Fee Particulars</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th>Billing Date</th>
                                <th>Payment Date</th>
                                <th class="text-end">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($suppB['items'] as $it):
                                $sBalC = pms_decimal_to_centavos(isset($it['outstanding']) ? (string) $it['outstanding'] : null);
                                $sPayDt = !empty($it['last_payment_date']) ? portal_date((string) $it['last_payment_date'], 'M j, Y') : '—';
                                $sBillDt = !empty($it['billing_date']) ? portal_date((string) $it['billing_date'], 'M j, Y') : '—';
                            ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?= e((string) ($it['fee_name'] ?? 'Supplementary Fee')) ?>
                                        <?php if (!empty($it['source_context']) && !in_array((string) $it['source_context'], ['Enrollment Assessment', 'Enrollment'], true)): ?>
                                            <span class="badge pms-surface-muted border fw-normal ms-1"><?= e((string) $it['source_context']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end"><?= e(pms_peso(isset($it['effective_amount']) ? (string) $it['effective_amount'] : (isset($it['original_amount']) ? (string) $it['original_amount'] : null))) ?></td>
                                    <td><?= pms_status_badge((string) ($it['status'] ?? ($sBalC === null ? 'Unavailable' : 'Unpaid'))) ?></td>
                                    <td class="small text-muted"><?= e($sBillDt) ?></td>
                                    <td class="small text-muted"><?= e($sPayDt) ?></td>
                                    <td class="text-end fw-bold <?= $sBalC === null ? 'text-muted' : ($sBalC > 0 ? 'text-danger' : 'text-success') ?>">
                                        <?= e(pms_peso(isset($it['outstanding']) ? (string) $it['outstanding'] : null)) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <!-- 5. Card 4: LESS: PAYMENTS -->
        <section class="pms-soa-section" aria-label="Verified payments applied">
            <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom">
                <span class="pms-soa-section-title">Less: Payments</span>
                <span class="small text-muted"><?= count($officialPayments) ?> verified payment(s)</span>
            </div>

            <?php if ($officialPayments === []): ?>
                <p class="small text-muted mb-0">No verified payments have been applied to this term yet.</p>
            <?php else: ?>
                <div class="sp-table-wrap">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Receipt / OR No.</th>
                                <th class="text-end">Amount</th>
                                <th>Particulars / Channel</th>
                                <th>Payment Date</th>
                                <th class="text-end pms-no-print">Acknowledgement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($officialPayments as $p):
                                $recNo = (string) ($p['receipt_number'] ?: $p['reference_number'] ?: '—');
                                $chan = trim((string) ($p['payment_method'] ?? '') . ' · ' . (string) ($p['payment_channel'] ?? ''));
                            ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($recNo) ?></td>
                                    <td class="text-end fw-bold text-success"><?= e(pms_peso((string) ($p['amount'] ?? '0.00'))) ?></td>
                                    <td><?= e(trim($chan, ' ·') ?: 'Official Payment') ?></td>
                                    <td class="small text-muted"><?= e(portal_date((string) ($p['verified_at'] ?? $p['payment_date'] ?? $p['created_at'] ?? ''), 'M j, Y')) ?></td>
                                    <td class="text-end pms-no-print">
                                        <?php if (!empty($p['payment_id'])): ?>
                                            <a class="btn btn-soft btn-sm" href="payment/receipt.php?type=payment&amp;id=<?= e((string) (int) $p['payment_id']) ?>">
                                                <i class="fa-solid fa-print me-1"></i>Print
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

        <!-- Bottom Action Bar (Ported from Backup Student Portal) -->
        <div class="d-flex flex-wrap gap-2 mb-4 pms-no-print">
            <?php if ($termBalanceC === null): ?>
                <button type="button" class="btn btn-secondary fw-bold" disabled>
                    <i class="fa-solid fa-circle-exclamation me-1"></i>Balance Unavailable
                </button>
            <?php elseif ($termBalanceC <= 0): ?>
                <button type="button" class="btn btn-success fw-bold" disabled>
                    <i class="fa-solid fa-circle-check me-1"></i>Fully Paid
                </button>
            <?php elseif ($canPayOnlineNow): ?>
                <button type="button" class="btn btn-primary fw-bold px-4" data-bs-toggle="modal" data-bs-target="#pmsPayOnlineModal">
                    <i class="fa-solid fa-credit-card me-1"></i>Pay Remaining Balance
                </button>
            <?php endif; ?>
            <button type="button" class="btn btn-soft fw-semibold" onclick="window.print()">
                <i class="fa-solid fa-file-invoice me-1"></i>Print Statement of Account
            </button>
        </div>

        <!-- 6. Card 5: Practical Student Guide — How to Pay Online via QR Ph -->
        <section class="pms-soa-guide-card pms-no-print" aria-label="How to pay online via QR Ph">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <h2 class="h6 fw-bold mb-1"><i class="fa-solid fa-qrcode text-primary me-1"></i>How to Pay Online via QR Ph</h2>
                    <p class="small text-muted mb-0">Works with GCash, Maya, BPI, BDO, GoTyme, MariBank, UnionBank, Landbank, and any QR Ph-enabled app.</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#pmsQrGuideModal">
                    <i class="fa-solid fa-book-open me-1"></i>View Step-by-Step QR Ph Guide
                </button>
            </div>

            <div class="pms-qr-steps-grid">
                <div class="pms-qr-step-box">
                    <div class="fw-bold mb-1"><span class="pms-qr-step-num">1</span>Click Pay Online &amp; Get QR</div>
                    Click <strong>Pay Online</strong> above, pick your eligible fee and exact amount, select <strong>QR Ph</strong>, then click <strong>Proceed to Checkout</strong> to show your QR code.
                </div>
                <div class="pms-qr-step-box">
                    <div class="fw-bold mb-1"><span class="pms-qr-step-num">2</span>Scan or Upload QR in Your App</div>
                    <strong>Using another phone:</strong> Open GCash / Maya / Bank App → <em>Scan QR</em>.<br>
                    <strong>Using the same phone:</strong> Tap <em>Download QR Code</em> → open your app → <em>Scan QR</em> → <em>Upload from Gallery</em>.
                </div>
                <div class="pms-qr-step-box">
                    <div class="fw-bold mb-1"><span class="pms-qr-step-num">3</span>Confirm Details &amp; Pay</div>
                    Verify the recipient shows <strong>Bestlink College of the Philippines</strong> and the exact total amount, then enter your MPIN / OTP to complete payment.
                </div>
                <div class="pms-qr-step-box">
                    <div class="fw-bold mb-1"><span class="pms-qr-step-num">4</span>Save Payment Acknowledgement</div>
                    Return to this tab — once it updates to <strong>Payment Verified</strong>, click <strong>Print Acknowledgement</strong> to save your digital copy.
                </div>
            </div>

            <p class="small text-muted mt-3 mb-0">
                <strong>Friendly Reminder:</strong> Each QR Ph code is valid for 10 minutes — never pay an expired QR code. If money was deducted from your e-wallet/bank but did not appear after a few minutes, take a screenshot of your receipt and submit it in <a href="payment/concerns.php">Payment Concerns</a>.
            </p>
        </section>

        <!-- Modal: Practical Step-by-Step QR Ph Guide -->
        <div class="modal fade pms-no-print" id="pmsQrGuideModal" tabindex="-1" aria-labelledby="pmsQrGuideModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="pmsQrGuideModalLabel"><i class="fa-solid fa-qrcode text-primary me-2"></i>Step-by-Step: How to Pay Using QR Ph</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="pms-qr-apps justify-content-start mb-3">
                            <span class="pms-qr-app-chip pms-qr-app-chip--gcash">GCash</span>
                            <span class="pms-qr-app-chip pms-qr-app-chip--maya">Maya</span>
                            <span class="pms-qr-app-chip pms-qr-app-chip--bpi">BPI</span>
                            <span class="pms-qr-app-chip pms-qr-app-chip--bdo">BDO</span>
                            <span class="pms-qr-app-chip pms-qr-app-chip--gotyme">GoTyme</span>
                            <span class="pms-qr-app-chip pms-qr-app-chip--maribank">MariBank</span>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 h-100 pms-surface-muted">
                                    <h6 class="fw-bold mb-2"><i class="fa-solid fa-mobile-screen-button text-primary me-1"></i>Option A — Paying on the SAME Phone</h6>
                                    <ol class="small mb-0 ps-3 d-flex flex-column gap-1">
                                        <li>On the QR checkout screen, tap <strong>Download QR Code</strong> to save the image to your phone gallery.</li>
                                        <li>Open <strong>GCash, Maya, or your Bank App</strong> and tap <strong>QR / Scan QR</strong>.</li>
                                        <li>Tap <strong>Upload QR / Select from Gallery</strong> and choose the downloaded QR image.</li>
                                        <li>Verify the exact amount &amp; recipient (<strong>Bestlink College of the Philippines</strong>), then confirm with your MPIN/OTP.</li>
                                        <li>Switch back to your browser tab — your payment will verify automatically.</li>
                                    </ol>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 h-100 pms-surface-muted">
                                    <h6 class="fw-bold mb-2"><i class="fa-solid fa-laptop text-primary me-1"></i>Option B — Paying Using ANOTHER Phone</h6>
                                    <ol class="small mb-0 ps-3 d-flex flex-column gap-1">
                                        <li>Keep the QR Ph checkout screen open on your laptop or first phone.</li>
                                        <li>Open <strong>GCash, Maya, or your Bank App</strong> on your phone and tap <strong>Scan QR</strong>.</li>
                                        <li>Point your camera directly at the QR Ph code inside the white frame.</li>
                                        <li>Check that the total peso amount matches, then confirm with your MPIN/OTP.</li>
                                        <li>Wait a few seconds on the portal screen until <strong>Payment Verified</strong> appears, then print your Payment Acknowledgement.</li>
                                    </ol>
                                </div>
                            </div>
                        </div>

                        <div class="pms-banner pms-banner--warn mb-0">
                            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                            <div class="small">
                                <strong>Important Tips:</strong>
                                <ul class="mb-0 ps-3 mt-1">
                                    <li>Do not pay a QR code after the 10-minute timer reaches <code>00:00</code> — click Cancel and generate a new QR code.</li>
                                    <li>For <strong>Tuition</strong> or <strong>HelloMoney / AUB Bank Transfers</strong>, pay at the Cashier or upload your bank receipt in <a href="payment/concerns.php">Payment Concerns</a>.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Got it</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal: Context-Aware Pay Online (Ported from Backup Student Portal) -->
        <?php if ($canPayOnlineNow): ?>
            <div class="modal fade pms-no-print" id="pmsPayOnlineModal" tabindex="-1" aria-labelledby="pmsPayOnlineModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="post" action="payment/checkout.php" data-pms-pay-form>
                            <?= portal_csrf_field() ?>
                            <input type="hidden" name="action" value="create">
                            <input type="hidden" name="billing_id" value="<?= e((string) $selectedBillingId) ?>">
                            <input type="hidden" name="idempotency_key" value="<?= e(pms_uuid_v4()) ?>">

                            <div class="modal-header">
                                <h5 class="modal-title fw-bold" id="pmsPayOnlineModalLabel">
                                    <i class="fa-solid fa-wallet text-primary me-2"></i>Pay Online — <?= e($termLabel($soaTerm)) ?>
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="small text-muted mb-3">
                                    <i class="fa-solid fa-circle-info me-1"></i>Tuition fees cannot be paid online. Select an eligible fee below — the exact remaining balance fills in automatically.
                                </p>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold small" for="pmsPayFeeSelect">Select Fee to Pay</label>
                                    <select class="form-select" id="pmsPayFeeSelect" name="allocation_mode_target" data-pms-fee-select required>
                                        <?php foreach ($payableOptions as $opt): ?>
                                            <option value="<?= e($opt['value']) ?>" data-amount="<?= e($opt['amount']) ?>">
                                                <?= e($opt['label']) ?> (<?= e(pms_peso($opt['amount'])) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold small" for="pmsPayAmountInput">Amount to Pay (PHP)</label>
                                    <input type="text"
                                           inputmode="decimal"
                                           class="form-control"
                                           id="pmsPayAmountInput"
                                           name="amount"
                                           value="<?= e((string) ($payableOptions[0]['amount'] ?? '0.00')) ?>"
                                           pattern="^\d+(\.\d{1,2})?$"
                                           required>
                                </div>

                                <div class="mb-3">
                                    <span class="form-label fw-semibold small d-block">Choose Payment Method</span>
                                    <div class="pms-channel-grid">
                                        <?php foreach ($channels as $idx => $ch):
                                            $chCode = strtolower((string) ($ch['code'] ?? 'qrph'));
                                            $chLabel = (string) ($ch['label'] ?? strtoupper($chCode));
                                            $feePolicy = (string) ($ch['fee_policy'] ?? 'absorb_by_school');
                                            $feeRule = is_array($ch['fee_rule'] ?? null) ? $ch['fee_rule'] : [];
                                            $chFeeNote = $feePolicy === 'pass_to_student'
                                                ? ('Convenience fee applies (e.g. ' . pms_peso((string) ($feeRule['sample_1000_processing_fee'] ?? '0.00')) . ' per ₱1,000)')
                                                : 'Zero extra convenience fee';
                                        ?>
                                            <label class="pms-channel-opt">
                                                <span class="d-flex align-items-center gap-2">
                                                    <input type="radio"
                                                           name="channel"
                                                           value="<?= e($chCode) ?>"
                                                           data-channel-label="<?= e($chLabel) ?>"
                                                           data-fee-policy="<?= e($chFeeNote) ?>"
                                                           <?= $idx === 0 ? 'checked' : '' ?>
                                                           required>
                                                    <strong><?= e($chLabel) ?></strong>
                                                </span>
                                                <small class="text-muted"><?= e($chFeeNote) ?></small>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="small text-muted border rounded-3 p-2 pms-surface-muted" data-pms-fee-preview></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary fw-bold">
                                    <i class="fa-solid fa-qrcode me-1"></i>Proceed to Checkout
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

<script src="assets/js/payment/checkout.js?v=3" defer></script>
<?php portal_footer();
