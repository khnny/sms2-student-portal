<?php
/**
 * Payments — Concern Detail, Safe Timeline & Student Reply (`Waiting for Student`)
 * Consumes:
 *   GET  /api/v1/me/payments/concerns/{concernId}
 *   POST /api/v1/me/payments/concerns/{concernId}/reply
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);
$concernId = (int) ($_GET['id'] ?? $_POST['concern_id'] ?? 0);

if ($concernId <= 0) {
    portal_redirect(portal_url('payment/concerns.php'));
}

// Handle Student Reply POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!portal_csrf_ok()) {
        portal_flash('Your form session expired. Please try again.', 'warning');
        portal_redirect(portal_url('payment/concern-detail.php?id=' . $concernId));
    }
    if ($studentRef === null || !pms_is_configured()) {
        portal_flash('Unable to send reply right now.', 'warning');
        portal_redirect(portal_url('payment/concerns.php'));
    }

    $message = trim((string) ($_POST['message'] ?? ''));
    $idemKey = trim((string) ($_POST['idempotency_key'] ?? '')) ?: pms_uuid_v4();

    if ($message === '' || mb_strlen($message) < 3) {
        portal_flash('Please enter your reply message before sending.', 'warning');
        portal_redirect(portal_url('payment/concern-detail.php?id=' . $concernId));
    }

    $upload = pms_read_receipt_upload('receipt_image');
    if (!$upload['ok']) {
        portal_flash((string) ($upload['error'] ?? 'Invalid receipt image.'), 'danger');
        portal_redirect(portal_url('payment/concern-detail.php?id=' . $concernId));
    }

    $payload = ['message' => $message];
    if ($upload['present'] && is_array($upload['attachment'])) {
        $payload['receipt_attachment'] = $upload['attachment'];
    }

    $replyRes = pms_api('POST', 'me/payments/concerns/' . $concernId . '/reply', $user, $payload, $idemKey, null, 20);
    if ($replyRes['ok']) {
        portal_flash('Your reply has been sent back to Accounting for review.', 'success');
    } else {
        portal_flash((string) ($replyRes['error'] ?? 'Unable to submit reply.'), 'danger');
    }
    portal_redirect(portal_url('payment/concern-detail.php?id=' . $concernId));
}

$res = ($studentRef !== null && pms_is_configured())
    ? pms_api('GET', 'me/payments/concerns/' . $concernId, $user, null, null, null, 15)
    : null;

$c = ($res && $res['ok'] && is_array($res['data'])) ? $res['data'] : null;
$timeline = is_array($c['timeline'] ?? null) ? $c['timeline'] : [];
$canReply = !empty($c['can_reply']);
$latestRequest = is_array($c['latest_officer_request'] ?? null) ? $c['latest_officer_request'] : null;

portal_header('Payment Concern #' . $concernId, 'payment/concerns.php', $user, 'Track Accounting Officer review progress and reply if additional information is requested.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=3">

<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-soft btn-sm" href="payment/concerns.php"><i class="fa-solid fa-arrow-left me-1"></i>Back to Payment Concerns</a>
    <a class="btn btn-soft btn-sm" href="payment/index.php"><i class="fa-solid fa-file-invoice-dollar me-1"></i>View SOA</a>
</div>

<?php if ($c === null): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Concern ticket not found.</strong> <?= e((string) ($res['error'] ?? 'This concern does not exist or cannot be loaded right now.')) ?></div>
    </div>
<?php else:
    $wfStatus = (string) ($c['workflow_status'] ?? $c['status'] ?? 'Submitted');
    $categoryLabel = (string) ($c['concern_category'] ?? $c['concern_type'] ?? 'Payment Concern');
    $hmRef = trim((string) ($c['hellomoney_reference'] ?? ''));
    $aubRef = trim((string) ($c['aub_reference'] ?? $c['reference_number'] ?? ''));
    $claimedAmt = (string) ($c['claimed_amount'] ?? '0.00');
    $claimedDate = trim((string) ($c['claimed_payment_date'] ?? ''));
    $submittedAt = (string) ($c['submitted_at'] ?? $c['created_at'] ?? '');
    $resSummary = trim((string) ($c['resolution_summary'] ?? ''));
    $rejReason = trim((string) ($c['rejection_reason'] ?? ''));
?>
    <?php if ($canReply): ?>
        <div class="pms-banner pms-banner--warn" role="alert">
            <i class="fa-solid fa-reply" aria-hidden="true"></i>
            <div>
                <strong>Action Required — Accounting requested more information.</strong>
                <?php if ($latestRequest !== null && !empty($latestRequest['message'])): ?>
                    <div class="mt-1"><?= nl2br(e((string) $latestRequest['message'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif (strcasecmp($wfStatus, 'Resolved') === 0 && $resSummary !== ''): ?>
        <div class="pms-banner pms-banner--success" role="status">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <div>
                <strong>Concern Resolved</strong>
                <div class="mt-1"><?= nl2br(e($resSummary)) ?></div>
            </div>
        </div>
    <?php elseif (strcasecmp($wfStatus, 'Rejected') === 0 && $rejReason !== ''): ?>
        <div class="pms-banner pms-banner--danger" role="alert">
            <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
            <div>
                <strong>Concern Rejected</strong>
                <div class="mt-1"><?= nl2br(e($rejReason)) ?></div>
            </div>
        </div>
    <?php endif; ?>

    <section class="portal-card mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 mb-3 border-bottom">
            <div>
                <h2 class="h5 fw-bold mb-1"><?= e($categoryLabel) ?> · #<?= e((string) $concernId) ?></h2>
                <div class="small text-muted">
                    Submitted <?= e(portal_date($submittedAt, 'M j, Y g:i A')) ?>
                    <?php if ($hmRef !== ''): ?>
                        · HelloMoney Ref: <strong><?= e($hmRef) ?></strong>
                    <?php endif; ?>
                    <?php if ($aubRef !== ''): ?>
                        · AUB Ref: <strong><?= e($aubRef) ?></strong>
                    <?php endif; ?>
                </div>
            </div>
            <?= pms_status_badge($wfStatus) ?>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-sm-4">
                <div class="small text-muted">Claimed Amount</div>
                <div class="fw-bold"><?= e(pms_peso($claimedAmt)) ?></div>
            </div>
            <div class="col-sm-4">
                <div class="small text-muted">Claimed Payment Date</div>
                <div class="fw-semibold"><?= e($claimedDate !== '' ? portal_date($claimedDate, 'M j, Y') : '—') ?></div>
            </div>
            <div class="col-sm-4">
                <div class="small text-muted">Last Updated</div>
                <div class="fw-semibold"><?= e(portal_date((string) ($c['updated_at'] ?? $submittedAt), 'M j, Y g:i A')) ?></div>
            </div>
        </div>

        <p class="mb-3"><?= nl2br(e((string) ($c['description'] ?? ''))) ?></p>

        <?php if (!empty($c['receipt']['has_receipt']) || !empty($c['has_receipt'])): ?>
            <div class="small text-muted border rounded-3 p-2 pms-surface-muted">
                <i class="fa-solid fa-paperclip me-1"></i>
                Attached receipt on file: <strong><?= e((string) ($c['receipt']['file_name'] ?? $c['receipt']['filename'] ?? 'Receipt Image')) ?></strong>
                <?php if (!empty($c['receipt']['mime_type'])): ?>
                    (<?= e((string) $c['receipt']['mime_type']) ?>)
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($canReply): ?>
        <section class="portal-card mb-3" aria-label="Reply to Accounting">
            <h3 class="h6 fw-bold mb-3"><i class="fa-solid fa-reply text-primary me-1"></i>Send Your Response</h3>
            <form method="post" action="payment/concern-detail.php?id=<?= e((string) $concernId) ?>" enctype="multipart/form-data">
                <?= portal_csrf_field() ?>
                <input type="hidden" name="concern_id" value="<?= e((string) $concernId) ?>">
                <input type="hidden" name="idempotency_key" value="<?= e(pms_uuid_v4()) ?>">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="pmsReplyMsg">Your Reply <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="pmsReplyMsg" name="message" rows="3" minlength="3" maxlength="2000" required placeholder="Provide the details requested by Accounting."></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="pmsReplyFile">Replacement Receipt Image <span class="text-muted fw-normal">(Optional · JPG, PNG, WebP · max 5 MB)</span></label>
                    <input type="file" class="form-control" id="pmsReplyFile" name="receipt_image" accept="image/jpeg,image/png,image/webp">
                </div>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-paper-plane me-1"></i>Send Reply</button>
            </form>
        </section>
    <?php endif; ?>

    <section class="portal-card">
        <h3 class="h6 fw-bold mb-3"><i class="fa-solid fa-clock-rotate-left text-primary me-1"></i>Activity Timeline</h3>
        <?php if ($timeline === []): ?>
            <p class="small text-muted mb-0">No status updates recorded yet.</p>
        <?php else: ?>
            <ul class="pms-timeline">
                <?php foreach ($timeline as $ev):
                    $actor = strtolower((string) ($ev['actor'] ?? $ev['actor_role'] ?? 'accounting'));
                    $isStu = str_contains($actor, 'student');
                    $evHeading = (string) ($ev['summary'] ?? $ev['label'] ?? $ev['action'] ?? ($isStu ? 'Student Response' : 'Accounting Update'));
                    $evMsg = trim((string) ($ev['message'] ?? $ev['note'] ?? ''));
                ?>
                    <li class="pms-timeline-item <?= $isStu ? 'pms-timeline-item--student' : 'pms-timeline-item--staff' ?>">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                            <strong><?= e($evHeading) ?></strong>
                            <span class="small text-muted"><?= e(portal_date((string) ($ev['created_at'] ?? ''), 'M j, Y g:i A')) ?></span>
                        </div>
                        <?php if ($evMsg !== ''): ?>
                            <div class="small"><?= nl2br(e($evMsg)) ?></div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php portal_footer();
