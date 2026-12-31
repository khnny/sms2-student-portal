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

// Handle New Concern Submission
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!portal_csrf_ok()) {
        portal_flash('Your form session expired. Please try again.', 'warning');
        portal_redirect('payment/concerns.php');
    }
    if ($studentRef === null || !$configured) {
        portal_flash($studentRef === null ? 'No student number on file.' : 'Payments service is not configured yet.', 'warning');
        portal_redirect('payment/concerns.php');
    }

    $concernType = trim((string) ($_POST['concern_type'] ?? 'Missing Payment'));
    $referenceNo = trim((string) ($_POST['reference_number'] ?? ''));
    $amountClaimed = trim((string) ($_POST['amount'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $idemKey = trim((string) ($_POST['idempotency_key'] ?? '')) ?: pms_uuid_v4();

    if ($description === '' || mb_strlen($description) < 10) {
        portal_flash('Please describe your payment concern clearly (at least 10 characters).', 'warning');
        portal_redirect('payment/concerns.php');
    }

    $upload = pms_read_receipt_upload('receipt_image');
    if (!$upload['ok']) {
        portal_flash((string) ($upload['error'] ?? 'Invalid receipt image.'), 'danger');
        portal_redirect('payment/concerns.php');
    }

    $payload = [
        'concern_type' => $concernType,
        'description' => $description,
    ];
    if ($referenceNo !== '') {
        $payload['reference_number'] = $referenceNo;
    }
    if ($amountClaimed !== '' && preg_match('/^\d+(\.\d{1,2})?$/', $amountClaimed)) {
        $payload['amount'] = $amountClaimed;
    }
    if ($upload['present'] && is_array($upload['attachment'])) {
        $payload['receipt_attachment'] = $upload['attachment'];
    }

    $res = pms_api('POST', 'me/payments/concerns', $user, $payload, $idemKey, null, 20);
    if ($res['ok']) {
        $cid = (int) ($res['data']['concern_id'] ?? $res['data']['id'] ?? 0);
        portal_flash('Your payment concern has been submitted to Accounting. You will be notified once an officer updates it.', 'success');
        if ($cid > 0) {
            portal_redirect('payment/concern-detail.php?id=' . $cid);
        }
    } else {
        portal_flash((string) ($res['error'] ?? 'Could not submit your payment concern. Please try again.'), 'danger');
    }
    portal_redirect('payment/concerns.php');
}

// GET Concerns List
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$res = ($studentRef !== null && $configured)
    ? pms_api('GET', 'me/payments/concerns', $user, null, null, 'pms:concerns', 15)
    : null;

$concerns = ($res && $res['ok'] && is_array($res['data']))
    ? (is_array($res['data']['concerns'] ?? null) ? $res['data']['concerns'] : [])
    : [];

$statuses = ['Submitted', 'Waiting for Bank Verification', 'Waiting for Student', 'Needs Manual Verification', 'Resolved', 'Rejected'];

portal_header('Payment Concerns', 'payment/concerns.php', $user, 'Submit payment questions or bank deposit proofs and track Accounting Officer responses.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=1">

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
        <?php if (empty($res['cached'])): ?>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pmsNewConcernModal">
                <i class="fa-solid fa-plus me-1"></i>Submit Payment Concern
            </button>
        <?php endif; ?>
    </div>

    <div class="mb-3" style="max-width:340px;">
        <input type="search" class="form-control form-control-sm" placeholder="Search ticket #, reference, or status..." data-pms-filter-input=".pms-concern-row">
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
                            <th>Concern Type</th>
                            <th>Reference No.</th>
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
                            $ref = (string) ($c['aub_reference'] ?? $c['reference_number'] ?? '—');
                            $cType = (string) ($c['concern_type'] ?? 'Payment Concern');
                            $searchKey = strtolower('#' . $cid . ' ' . $cType . ' ' . $ref . ' ' . $st);
                        ?>
                            <tr class="pms-concern-row" data-search="<?= e($searchKey) ?>">
                                <td class="fw-bold">#<?= e((string) $cid) ?></td>
                                <td>
                                    <?= e($cType) ?>
                                    <?php if ($canReply): ?>
                                        <span class="pms-pill pms-pill--warning ms-1"><i class="fa-solid fa-reply"></i> Reply Needed</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($ref) ?></td>
                                <td><?= pms_status_badge($st) ?></td>
                                <td class="small text-muted"><?= e(portal_date((string) ($c['updated_at'] ?? $c['created_at'] ?? ''), 'M j, Y g:i A')) ?></td>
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
    <div class="modal fade" id="pmsNewConcernModal" tabindex="-1" aria-labelledby="pmsNewConcernModalLabel" aria-hidden="true">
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
                            <label class="form-label fw-semibold" for="pmsConcernType">Concern Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="pmsConcernType" name="concern_type" required>
                                <option value="Bank Transfer Verification">Bank Transfer / HelloMoney / AUB Verification</option>
                                <option value="Missing Online Payment">Missing Online Payment (QR Ph / GCash / Maya)</option>
                                <option value="Wrong Amount / Balance Inquiry">Wrong Amount or Balance Inquiry</option>
                                <option value="Duplicate Charge">Duplicate Charge</option>
                                <option value="Other Payment Concern">Other Payment Concern</option>
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="pmsConcernRef">Reference / OR No. <span class="text-muted fw-normal">(Optional)</span></label>
                                <input type="text" class="form-control" id="pmsConcernRef" name="reference_number" maxlength="80" placeholder="e.g., AUB-2026-12345">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="pmsConcernAmt">Amount Paid (PHP) <span class="text-muted fw-normal">(Optional)</span></label>
                                <input type="text" inputmode="decimal" class="form-control" id="pmsConcernAmt" name="amount" pattern="^\d+(\.\d{1,2})?$" placeholder="e.g., 1500.00">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="pmsConcernDesc">Details <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="pmsConcernDesc" name="description" rows="4" minlength="10" maxlength="2000" required placeholder="Explain what happened, the payment date, and which fee you paid."></textarea>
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

<script src="assets/js/payment/checkout.js?v=1" defer></script>
<?php portal_footer();
