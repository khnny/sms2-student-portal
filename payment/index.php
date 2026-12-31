<?php
/**
 * Payments — Account Balance & Pay Online Hub (`GET /api/v1/me/payments/summary`).
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$configured = pms_is_configured();

$summaryRes = null;
if ($studentRef !== null && $configured) {
    $summaryRes = pms_api('GET', 'me/payments/summary', $user, null, null, 'pms:summary', 15);
}

$data = ($summaryRes && $summaryRes['ok'] && is_array($summaryRes['data'])) ? $summaryRes['data'] : null;
$terms = is_array($data['terms'] ?? null) ? $data['terms'] : [];
$pendingIntents = is_array($data['pending_intents'] ?? null) ? $data['pending_intents'] : [];
$channels = is_array($data['available_channels'] ?? null) ? $data['available_channels'] : [];
$studentCredit = is_array($data['student_credit'] ?? null) ? $data['student_credit'] : ['available_credit' => '0.00'];
$activeEnv = (string) ($data['active_environment'] ?? 'live');
$consolidatedOutstanding = (string) ($data['consolidated_outstanding'] ?? '0.00');
$consolidatedPaid = (string) ($data['consolidated_paid'] ?? '0.00');
$consolidatedEffective = (string) ($data['consolidated_effective'] ?? '0.00');

portal_header(
    'Balance & Pay',
    'payment/index.php',
    $user,
    'Review your tuition and fee balances across academic terms, inspect Statements of Account, and pay online.'
);
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=1">

<?= pms_quick_guide('balance') ?>

<?php if ($studentRef === null): ?>
    <div class="pms-banner pms-banner--warn" role="alert">
        <i class="fa-solid fa-id-card" aria-hidden="true"></i>
        <div><strong>No student number on file.</strong> Your portal account does not have an assigned student number yet. Please contact the Registrar or MIS Office so your payment records can be linked.</div>
    </div>
<?php elseif (!$configured): ?>
    <?= portal_empty('The Payments module is not connected to the Payment Management System yet. Please check back once your school administrator completes setup.') ?>
<?php elseif ($summaryRes !== null && !$summaryRes['ok']): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Unable to load account balance.</strong> <?= e((string) ($summaryRes['error'] ?? 'Please try again later.')) ?></div>
    </div>
<?php else: ?>
    <?php if (!empty($summaryRes['cached'])): ?>
        <?= pms_cached_banner($summaryRes['cached_at']) ?>
    <?php endif; ?>

    <?php if ($activeEnv === 'test'): ?>
        <div class="pms-banner pms-banner--info" role="status">
            <i class="fa-solid fa-flask" aria-hidden="true"></i>
            <div><strong>PayMongo Test Mode is active.</strong> Online checkout payments use test/sandbox credentials.</div>
        </div>
    <?php endif; ?>

    <!-- Top KPI Strip -->
    <section class="pms-kpi-grid" aria-label="Account balance overview">
        <article class="pms-kpi-card <?= pms_decimal_to_centavos($consolidatedOutstanding) > 0 ? 'pms-kpi-card--danger' : 'pms-kpi-card--success' ?>">
            <div class="pms-kpi-label"><span>Total Remaining Balance</span><i class="fa-solid fa-wallet" aria-hidden="true"></i></div>
            <p class="pms-kpi-val"><?= e(pms_peso($consolidatedOutstanding)) ?></p>
            <div class="pms-kpi-sub"><?= pms_decimal_to_centavos($consolidatedOutstanding) > 0 ? 'Across all open academic terms' : 'All billed terms settled' ?></div>
        </article>
        <article class="pms-kpi-card pms-kpi-card--success">
            <div class="pms-kpi-label"><span>Total Verified Paid</span><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
            <p class="pms-kpi-val"><?= e(pms_peso($consolidatedPaid)) ?></p>
            <div class="pms-kpi-sub">Total assessed: <?= e(pms_peso($consolidatedEffective)) ?></div>
        </article>
        <article class="pms-kpi-card pms-kpi-card--slate">
            <div class="pms-kpi-label"><span>Available Student Credit</span><i class="fa-solid fa-piggy-bank" aria-hidden="true"></i></div>
            <p class="pms-kpi-val"><?= e(pms_peso((string) ($studentCredit['available_credit'] ?? '0.00'))) ?></p>
            <div class="pms-kpi-sub">Tracked separately · never auto-expires</div>
        </article>
        <article class="pms-kpi-card pms-kpi-card--warn">
            <div class="pms-kpi-label"><span>Pending Online Checkouts</span><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
            <p class="pms-kpi-val"><?= e((string) count($pendingIntents)) ?></p>
            <div class="pms-kpi-sub"><?= count($pendingIntents) > 0 ? 'Resume or cancel below' : 'No active online attempts' ?></div>
        </article>
    </section>

    <!-- Active Pending Online Payment Banner -->
    <?php if ($pendingIntents !== [] && empty($summaryRes['cached'])): ?>
        <section class="pms-banner pms-banner--warn flex-column align-items-stretch" aria-label="Pending online payments">
            <div class="d-flex align-items-center gap-2 fw-bold">
                <i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>
                <span>You have an active pending online payment</span>
            </div>
            <?php foreach ($pendingIntents as $pi):
                $piRef = (string) ($pi['reference_number'] ?? '');
                $piAmt = (string) ($pi['checkout_total'] ?? $pi['amount'] ?? '0.00');
                $piChannel = (string) ($pi['payment_channel'] ?? 'Online');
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
                            <i class="fa-solid fa-qrcode me-1"></i>Check / Resume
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

    <!-- Quick Links -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 fw-bold mb-0">Academic Term Balances</h2>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-soft btn-sm" href="payment/history.php"><i class="fa-solid fa-clock-rotate-left me-1"></i>Payment History</a>
            <a class="btn btn-soft btn-sm" href="payment/concerns.php"><i class="fa-solid fa-circle-question me-1"></i>File a Concern</a>
        </div>
    </div>

    <?php if ($terms === []): ?>
        <?= portal_empty('No academic billings are posted on your account yet.') ?>
    <?php else: ?>
        <?php foreach ($terms as $t):
            $billingId = (int) ($t['billing_id'] ?? 0);
            $termTitle = trim((string) ($t['semester'] ?? '') . ' Semester · AY ' . (string) ($t['academic_year'] ?? ''));
            if (strtolower((string) ($t['semester'] ?? '')) === 'summer') {
                $termTitle = 'Summer Term · AY ' . (string) ($t['academic_year'] ?? '');
            }
            $outStr = (string) ($t['outstanding_balance'] ?? '0.00');
            $outC = pms_decimal_to_centavos($outStr);
            $termStatus = (string) ($t['billing_status'] ?? ($outC === 0 ? 'Paid' : 'Unpaid'));
            $items = is_array($t['items'] ?? null) ? $t['items'] : [];
            $modalId = 'pmsPayModal_' . $billingId;
        ?>
            <article class="pms-term-card">
                <div class="pms-term-head">
                    <div>
                        <h3 class="h6 fw-bold mb-1"><?= e($termTitle) ?></h3>
                        <span class="small text-muted">Student ID: <?= e($studentRef) ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <?= pms_status_badge($termStatus) ?>
                        <a class="btn btn-soft btn-sm" href="payment/soa.php?billing_id=<?= e((string) $billingId) ?>">
                            <i class="fa-solid fa-file-invoice me-1"></i>View SOA
                        </a>
                        <?php if ($outC > 0 && empty($summaryRes['cached']) && $channels !== []): ?>
                            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#<?= e($modalId) ?>">
                                <i class="fa-solid fa-credit-card me-1"></i>Pay Online
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="pms-term-nums">
                    <div><small>Assessed Total</small><strong><?= e(pms_peso((string) ($t['effective_total'] ?? $t['original_gross'] ?? '0.00'))) ?></strong></div>
                    <div><small>Verified Paid</small><strong class="text-success"><?= e(pms_peso((string) ($t['net_allocated'] ?? '0.00'))) ?></strong></div>
                    <div><small>Credit Applied</small><strong><?= e(pms_peso((string) ($t['credit_applications'] ?? '0.00'))) ?></strong></div>
                    <div><small>Remaining Balance</small><strong class="<?= $outC > 0 ? 'text-danger' : 'text-success' ?>"><?= e(pms_peso($outStr)) ?></strong></div>
                </div>

                <?php if ($items !== []): ?>
                    <div class="sp-table-wrap">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Fee Item</th>
                                    <th class="text-end">Assessed</th>
                                    <th class="text-end">Paid</th>
                                    <th class="text-end">Balance</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $it): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e((string) ($it['fee_name'] ?? 'Fee')) ?></td>
                                        <td class="text-end"><?= e(pms_peso((string) ($it['effective_amount'] ?? $it['original_amount'] ?? '0.00'))) ?></td>
                                        <td class="text-end"><?= e(pms_peso((string) ($it['net_allocated'] ?? '0.00'))) ?></td>
                                        <td class="text-end fw-semibold"><?= e(pms_peso((string) ($it['outstanding'] ?? '0.00'))) ?></td>
                                        <td><?= pms_status_badge((string) ($it['status'] ?? 'Unpaid')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </article>

            <?php if ($outC > 0 && empty($summaryRes['cached']) && $channels !== []): ?>
                <!-- Pay Online Modal -->
                <div class="modal fade" id="<?= e($modalId) ?>" tabindex="-1" aria-labelledby="<?= e($modalId) ?>Label" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <form method="post" action="payment/checkout.php" data-pms-pay-form>
                                <?= portal_csrf_field() ?>
                                <input type="hidden" name="action" value="create">
                                <input type="hidden" name="billing_id" value="<?= e((string) $billingId) ?>">
                                <input type="hidden" name="idempotency_key" value="<?= e(pms_uuid_v4()) ?>">

                                <div class="modal-header">
                                    <h5 class="modal-title fw-bold" id="<?= e($modalId) ?>Label">Pay Online — <?= e($termTitle) ?></h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold" for="alloc_<?= e((string) $billingId) ?>">What would you like to pay?</label>
                                        <select class="form-select" id="alloc_<?= e((string) $billingId) ?>" name="allocation_mode_target">
                                            <option value="ENROLLMENT_PRIORITY|0">Auto-Allocate Eligible Fees (Remaining: <?= e(pms_peso($outStr)) ?>)</option>
                                            <?php foreach ($items as $it):
                                                $itOut = (string) ($it['outstanding'] ?? '0.00');
                                                if (pms_decimal_to_centavos($itOut) <= 0) {
                                                    continue;
                                                }
                                            ?>
                                                <option value="SPECIFIC_ITEM|<?= e((string) (int) ($it['billing_item_id'] ?? 0)) ?>">
                                                    <?= e((string) ($it['fee_name'] ?? 'Fee')) ?> (Balance: <?= e(pms_peso($itOut)) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="form-text">Note: Tuition fees excluded from online checkout by school policy can be paid at the Cashier window or verified AUB bank transfer.</div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold" for="amt_<?= e((string) $billingId) ?>">Amount to Pay (PHP)</label>
                                        <input type="text"
                                               inputmode="decimal"
                                               class="form-control"
                                               id="amt_<?= e((string) $billingId) ?>"
                                               name="amount"
                                               value="<?= e($outStr) ?>"
                                               pattern="^\d+(\.\d{1,2})?$"
                                               required>
                                    </div>

                                    <div class="mb-3">
                                        <span class="form-label fw-semibold d-block">Payment Channel</span>
                                        <div class="pms-channel-grid">
                                            <?php foreach ($channels as $idx => $ch):
                                                $chCode = strtolower((string) ($ch['code'] ?? $ch['channel'] ?? 'qrph'));
                                                $chLabel = (string) ($ch['label'] ?? strtoupper($chCode));
                                                $chFeeNote = !empty($ch['fee_note']) ? (string) $ch['fee_note'] : '';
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
                                                    <?php if ($chFeeNote !== ''): ?>
                                                        <small class="text-muted"><?= e($chFeeNote) ?></small>
                                                    <?php endif; ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <div class="small text-muted border rounded-3 p-2 bg-light" data-pms-fee-preview></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fa-solid fa-lock me-1"></i>Proceed to Checkout
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>

<script src="assets/js/payment/checkout.js?v=1" defer></script>
<?php portal_footer();
