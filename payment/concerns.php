<?php
/**
 * Payments — Student Payment Concerns List & Submit Form
 * Consumes:
 *   GET  /api/v1/me/payments/concerns
 *   POST /api/v1/me/payments/concerns
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$configured = pms_is_configured();

$allowedCategories = [
    'Payment Not Reflected',
    'Incorrect Payment Amount',
    'Duplicate Payment',
    'Incorrect Payment Allocation',
    'Missing or Invalid Payment Reference',
    'Bank Transfer Verification',
    'Other Payment-Related Concerns',
];
$optionalRefCategories = [
    'Missing or Invalid Payment Reference',
    'Incorrect Payment Allocation',
    'Other Payment-Related Concerns',
];

// Handle New Concern Submission (1:1 parity with StudentPortalRestController::buildAllowedConcernPayload)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!portal_csrf_ok()) {
        portal_flash('Your form session expired. Please try again.', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }
    if ($studentRef === null || !$configured) {
        portal_flash($studentRef === null ? 'No student number on file.' : 'Payments service is not configured yet.', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }

    $concernCategory = trim((string) ($_POST['concern_category'] ?? ''));
    $hmRef = strtoupper(trim((string) ($_POST['hellomoney_reference'] ?? '')));
    $aubRef = strtoupper(trim((string) ($_POST['aub_reference'] ?? '')));
    $paymentDate = trim((string) ($_POST['payment_date'] ?? ''));
    $claimedAmount = trim((string) ($_POST['claimed_amount'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $idemKey = trim((string) ($_POST['idempotency_key'] ?? '')) ?: pms_uuid_v4();

    $saveOldConcern = static function () use ($concernCategory, $hmRef, $aubRef, $paymentDate, $claimedAmount, $description): void {
        $_SESSION['pms_concern_old'] = [
            'concern_category' => $concernCategory,
            'hellomoney_reference' => $hmRef,
            'aub_reference' => $aubRef,
            'payment_date' => $paymentDate,
            'claimed_amount' => $claimedAmount,
            'description' => $description,
        ];
    };

    if (!in_array($concernCategory, $allowedCategories, true)) {
        $saveOldConcern();
        portal_flash('Please select one of the supported payment concern categories.', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }
    $refIsOptional = in_array($concernCategory, $optionalRefCategories, true);
    if ((!$refIsOptional && $hmRef === '') || mb_strlen($hmRef) > 120) {
        $saveOldConcern();
        portal_flash($hmRef === ''
            ? 'Please enter your HelloMoney or online payment reference number.'
            : 'HelloMoney / payment reference must not exceed 120 characters.', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }
    if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $paymentDate)) {
        $saveOldConcern();
        portal_flash('Please provide a valid payment date (YYYY-MM-DD).', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }
    $claimedCents = pms_decimal_to_centavos($claimedAmount);
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $claimedAmount) || $claimedCents === null || $claimedCents <= 0) {
        $saveOldConcern();
        portal_flash('Please enter a valid claimed payment amount greater than zero.', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }
    if ($description === '' || mb_strlen($description) < 10) {
        $saveOldConcern();
        portal_flash('Please describe your payment concern clearly (at least 10 characters).', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }

    $upload = pms_read_receipt_upload('receipt_image');
    if (!$upload['ok']) {
        $saveOldConcern();
        portal_flash((string) ($upload['error'] ?? 'Invalid receipt image.'), 'danger');
        portal_redirect(portal_url('payment/concerns.php'));
    }

    $payload = [
        'concern_category' => $concernCategory,
        'hellomoney_reference' => $hmRef,
        'aub_reference' => $aubRef,
        'payment_date' => $paymentDate,
        'claimed_amount' => pms_centavos_to_decimal($claimedCents),
        'description' => $description,
    ];
    if ($upload['present'] && is_array($upload['attachment'])) {
        $payload['receipt_attachment'] = $upload['attachment'];
    }

    $res = pms_api('POST', 'me/payments/concerns', $user, $payload, $idemKey, null, 20);
    if ($res['ok']) {
        unset($_SESSION['pms_concern_old']);
        $cid = (int) ($res['data']['concern_id'] ?? $res['data']['id'] ?? 0);
        portal_flash('Your payment concern has been submitted to Accounting. You will be notified once an officer updates it.', 'success');
        if ($cid > 0) {
            portal_redirect(portal_url('payment/concern-detail.php?id=' . $cid));
        }
    } else {
        $saveOldConcern();
        portal_flash((string) ($res['error'] ?? 'Could not submit your payment concern. Please try again.'), 'danger');
    }
    portal_redirect(portal_url('payment/concerns.php'));
}

// Restore and clear any saved form input after a validation or API error
$oldConcern = is_array($_SESSION['pms_concern_old'] ?? null) ? $_SESSION['pms_concern_old'] : [];
unset($_SESSION['pms_concern_old']);
$reopenConcernModal = $oldConcern !== [];

// GET Concerns List
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$res = ($studentRef !== null && $configured)
    ? pms_api('GET', 'me/payments/concerns', $user, null, null, 'pms:concerns', 15)
    : null;

$concerns = ($res && $res['ok'] && is_array($res['data']))
    ? (is_array($res['data']['concerns'] ?? null) ? $res['data']['concerns'] : [])
    : [];

$statuses = [
    'Submitted',
    'Under Review',
    'Waiting for Student',
    'Waiting for Bank Verification',
    'Needs Manual Verification',
    'Resolved',
    'Rejected',
];
$todayIso = date('Y-m-d');
$oldCategory = (string) ($oldConcern['concern_category'] ?? $allowedCategories[0]);
$oldHmRef = (string) ($oldConcern['hellomoney_reference'] ?? '');
$oldAubRef = (string) ($oldConcern['aub_reference'] ?? '');
$oldDate = (string) ($oldConcern['payment_date'] ?? $todayIso);
$oldAmount = (string) ($oldConcern['claimed_amount'] ?? '');
$oldDesc = (string) ($oldConcern['description'] ?? '');
$oldRefOptional = in_array($oldCategory, $optionalRefCategories, true);

portal_header('Payment Concerns', 'payment/concerns.php', $user, 'Submit payment questions or bank deposit proofs and track Accounting Officer responses.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=3">

<?= pms_quick_guide('concerns') ?>

<?php if ($studentRef === null): ?>
    <div class="pms-banner pms-banner--warn" role="alert">
        <i class="fa-solid fa-id-card" aria-hidden="true"></i>
        <div><strong>No student number on file.</strong> Please contact the Registrar or MIS Office so you can file payment concerns.</div>
    </div>
<?php elseif (!$configured): ?>
    <?= portal_empty('The Payments module is not connected to the Payment Management System yet.') ?>
<?php else: ?>
    <?php if ($res !== null && !$res['ok']): ?>
        <div class="pms-banner pms-banner--danger" role="alert">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <div><strong>Unable to load payment concerns.</strong> <?= e((string) ($res['error'] ?? 'Please try again later.')) ?></div>
        </div>
    <?php elseif (!empty($res['cached'])): ?>
        <?= pms_cached_banner($res['cached_at']) ?>
    <?php endif; ?>

    <!-- Top Actions + New Concern Modal Trigger -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="pms-filter-pills mb-0">
            <?php foreach ($statuses as $st):
                $isActive = strcasecmp($statusFilter, $st) === 0;
                $href = $isActive ? 'payment/concerns.php' : ('payment/concerns.php?status=' . rawurlencode($st));
            ?>
                <a class="pms-filter-pill <?= $isActive ? 'is-active' : '' ?>" href="<?= e($href) ?>" title="<?= $isActive ? 'Click to unselect filter' : 'Filter by ' . e($st) ?>">
                    <?= e($st) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-soft btn-sm" href="payment/index.php"><i class="fa-solid fa-file-invoice-dollar me-1"></i>Back to SOA</a>
            <?php if (empty($res['cached'])): ?>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pmsNewConcernModal">
                    <i class="fa-solid fa-plus me-1"></i>Submit Payment Concern
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="mb-3" style="max-width:340px;">
        <input type="search" class="form-control form-control-sm" placeholder="Search ticket #, category, reference, or status..." data-pms-filter-input=".pms-concern-row">
    </div>

    <section class="portal-card">
        <?php
        $visible = array_values(array_filter($concerns, static function (array $c) use ($statusFilter): bool {
            if ($statusFilter === '') {
                return true;
            }
            return strcasecmp((string) ($c['workflow_status'] ?? $c['status'] ?? ''), $statusFilter) === 0;
        }));
        ?>
        <?php if ($visible === []): ?>
            <?= portal_empty($statusFilter !== '' ? 'No payment concerns match the selected status filter. Click the active status pill to show all.' : 'You have not submitted any payment concerns yet.') ?>
        <?php else: ?>
            <div class="sp-table-wrap">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Ticket</th>
                            <th>Category</th>
                            <th>Reference No.</th>
                            <th class="text-end">Claimed Amount</th>
                            <th>Status</th>
                            <th>Last Updated</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($visible as $c):
                            $cid = (int) ($c['concern_id'] ?? $c['id'] ?? 0);
                            $st = (string) ($c['workflow_status'] ?? $c['status'] ?? 'Submitted');
                            $canReply = !empty($c['can_reply']);
                            $hm = trim((string) ($c['hellomoney_reference'] ?? ''));
                            $aub = trim((string) ($c['aub_reference'] ?? ''));
                            $refDisplay = $hm !== '' ? $hm : ($aub !== '' ? $aub : '—');
                            $cCat = (string) ($c['concern_category'] ?? $c['concern_type'] ?? 'Payment Concern');
                            $cAmt = (string) ($c['claimed_amount'] ?? '0.00');
                            $searchKey = strtolower('#' . $cid . ' ' . $cCat . ' ' . $hm . ' ' . $aub . ' ' . $st);
                        ?>
                            <tr class="pms-concern-row" data-search="<?= e($searchKey) ?>">
                                <td class="fw-bold">#<?= e((string) $cid) ?></td>
                                <td>
                                    <?= e($cCat) ?>
                                    <?php if ($canReply): ?>
                                        <span class="pms-pill pms-pill--warning ms-1"><i class="fa-solid fa-reply"></i> Reply Needed</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?= e($refDisplay) ?></div>
                                    <?php if ($hm !== '' && $aub !== ''): ?>
                                        <div class="small text-muted">AUB: <?= e($aub) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold"><?= e(pms_peso($cAmt)) ?></td>
                                <td><?= pms_status_badge($st) ?></td>
                                <td class="small text-muted"><?= e(portal_date((string) ($c['updated_at'] ?? $c['submitted_at'] ?? $c['created_at'] ?? ''), 'M j, Y g:i A')) ?></td>
                                <td class="text-end">
                                    <a class="btn <?= $canReply ? 'btn-primary' : 'btn-soft' ?> btn-sm" href="payment/concern-detail.php?id=<?= e((string) $cid) ?>">
                                        <?= $canReply ? 'Reply Now' : 'View Details' ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Submit New Concern Modal -->
    <div class="modal fade" id="pmsNewConcernModal" tabindex="-1" aria-labelledby="pmsNewConcernModalLabel" aria-hidden="true"<?= $reopenConcernModal ? ' data-pms-reopen-modal="1"' : '' ?>>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="payment/concerns.php" enctype="multipart/form-data">
                    <?= portal_csrf_field() ?>
                    <input type="hidden" name="idempotency_key" value="<?= e(pms_uuid_v4()) ?>">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="pmsNewConcernModalLabel">Submit Payment Concern</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="pmsConcernCategory">Concern Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="pmsConcernCategory" name="concern_category" required>
                                <?php foreach ($allowedCategories as $catOption): ?>
                                    <option value="<?= e($catOption) ?>" <?= $oldCategory === $catOption ? 'selected' : '' ?>><?= e($catOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="pmsHelloMoneyRef">
                                    HelloMoney / Payment Ref.
                                    <span id="pmsHelloMoneyRefReq" class="text-danger"<?= $oldRefOptional ? ' hidden' : '' ?>>*</span>
                                    <span id="pmsHelloMoneyRefOpt" class="text-muted fw-normal"<?= $oldRefOptional ? '' : ' hidden' ?>>(Optional)</span>
                                </label>
                                <input type="text" class="form-control" id="pmsHelloMoneyRef" name="hellomoney_reference" maxlength="120" value="<?= e($oldHmRef) ?>"<?= $oldRefOptional ? '' : ' required' ?> placeholder="e.g., HM-2026-88412">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="pmsAubRef">AUB Bank Ref. <span class="text-muted fw-normal">(Optional)</span></label>
                                <input type="text" class="form-control" id="pmsAubRef" name="aub_reference" maxlength="120" value="<?= e($oldAubRef) ?>" placeholder="e.g., AUB-99214">
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="pmsPaymentDate">Payment Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="pmsPaymentDate" name="payment_date" max="<?= e($todayIso) ?>" value="<?= e($oldDate !== '' ? $oldDate : $todayIso) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="pmsClaimedAmount">Claimed Amount (PHP) <span class="text-danger">*</span></label>
                                <input type="text" inputmode="decimal" class="form-control" id="pmsClaimedAmount" name="claimed_amount" pattern="^\d+(\.\d{1,2})?$" value="<?= e($oldAmount) ?>" required placeholder="e.g., 1500.00">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="pmsConcernDesc">Details <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="pmsConcernDesc" name="description" rows="4" minlength="10" maxlength="2000" required placeholder="Explain what happened, the payment channel used, and which fee you paid."><?= e($oldDesc) ?></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold" for="pmsConcernFile">Receipt Photo <span class="text-muted fw-normal">(Optional · JPG, PNG, WebP · max 5 MB)</span></label>
                            <input type="file" class="form-control" id="pmsConcernFile" name="receipt_image" accept="image/jpeg,image/png,image/webp">
                            <div class="form-text">Upload a clear screenshot or photo of your deposit slip or e-wallet receipt.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane me-1"></i>Submit Concern</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script src="assets/js/payment/checkout.js?v=3" defer></script>
<?php portal_footer();
