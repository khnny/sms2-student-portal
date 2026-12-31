<?php
/**
 * Payments — Online Checkout Initiation, QR Ph Display, Live Status Polling & Cancel
 * Consumes:
 *   POST /api/v1/me/payments/checkout
 *   GET  /api/v1/me/payments/checkout/{ref}/status
 *   POST /api/v1/me/payments/checkout/{ref}/cancel
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
require_once __DIR__ . '/../src/core/layout.php';
require_once __DIR__ . '/../src/modules/payment/client.php';
require_once __DIR__ . '/../src/modules/payment/helpers.php';

$user = portal_require_login();
$studentRef = pms_student_ref($user);

if ($studentRef === null || !pms_is_configured()) {
    portal_flash($studentRef === null ? 'No student number on file.' : 'Payments service is not configured yet.', 'warning');
    portal_redirect('payment/index.php');
}

// Handle POST actions (create or cancel)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!portal_csrf_ok()) {
        portal_flash('Your form session expired. Please try again.', 'warning');
        portal_redirect('payment/index.php');
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'cancel') {
        $ref = trim((string) ($_POST['reference_number'] ?? ''));
        if ($ref === '') {
            portal_flash('Missing payment reference to cancel.', 'warning');
            portal_redirect('payment/index.php');
        }
        $res = pms_api('POST', 'me/payments/checkout/' . rawurlencode($ref) . '/cancel', $user, [], pms_uuid_v4(), null, 15);
        unset($_SESSION['pms_qr_cache'][$ref]);
        if ($res['ok']) {
            portal_flash('Pending payment attempt ' . $ref . ' has been cancelled.', 'success');
        } else {
            portal_flash((string) ($res['error'] ?? 'Could not cancel payment attempt.'), 'danger');
        }
        portal_redirect('payment/index.php');
    }

    if ($action === 'create') {
        $billingId = (int) ($_POST['billing_id'] ?? 0);
        $amount = trim((string) ($_POST['amount'] ?? ''));
        $channel = strtolower(trim((string) ($_POST['channel'] ?? 'qrph')));
        $allocRaw = trim((string) ($_POST['allocation_mode_target'] ?? 'ENROLLMENT_PRIORITY|0'));
        $parts = explode('|', $allocRaw, 2);
        $allocMode = ($parts[0] ?? 'ENROLLMENT_PRIORITY') === 'SPECIFIC_ITEM' ? 'SPECIFIC_ITEM' : 'ENROLLMENT_PRIORITY';
        $targetItemId = (int) ($parts[1] ?? 0);
        $idemKey = trim((string) ($_POST['idempotency_key'] ?? '')) ?: pms_uuid_v4();

        if ($billingId <= 0 || !preg_match('/^\d+(\.\d{1,2})?$/', $amount) || pms_decimal_to_centavos($amount) <= 0) {
            portal_flash('Please enter a valid payment amount.', 'warning');
            portal_redirect('payment/index.php');
        }

        $baseUrl = rtrim(portal_base_url(), '/');
        $payload = [
            'billing_id' => $billingId,
            'amount' => $amount,
            'channel' => $channel,
            'allocation_mode' => $allocMode,
            'success_url' => $baseUrl . '/payment/checkout.php?returned=1',
            'cancel_url' => $baseUrl . '/payment/index.php',
        ];
        if ($allocMode === 'SPECIFIC_ITEM' && $targetItemId > 0) {
            $payload['target_billing_item_id'] = $targetItemId;
        }

        $res = pms_api('POST', 'me/payments/checkout', $user, $payload, $idemKey, null, 20);
        if (!$res['ok'] || !is_array($res['data'])) {
            $msg = (string) ($res['error'] ?? 'Unable to start online checkout right now.');
            if (($res['code'] ?? '') === 'PENDING_PAYMENT_EXISTS') {
                $msg = 'You already have an active pending online payment. Please resume or cancel it from the Pending banner before starting a new one.';
            }
            portal_flash($msg, 'warning');
            portal_redirect('payment/index.php');
        }

        $d = $res['data'];
        $ref = (string) ($d['reference_number'] ?? '');
        $checkoutUrl = trim((string) ($d['checkout_url'] ?? ''));
        $qrImage = trim((string) ($d['qr_image'] ?? ''));

        if ($ref !== '' && $qrImage !== '') {
            $_SESSION['pms_qr_cache'][$ref] = [
                'qr_image' => $qrImage,
                'amount' => (string) ($d['amount'] ?? $amount),
                'processing_fee' => (string) ($d['processing_fee'] ?? '0.00'),
                'checkout_total' => (string) ($d['checkout_total'] ?? $amount),
                'expires_at' => (string) ($d['expires_at'] ?? ''),
                'channel' => (string) ($d['payment_channel'] ?? $channel),
            ];
        }

        // Hosted Checkout Session (GCash, Maya, Card)
        if ($checkoutUrl !== '' && str_starts_with($checkoutUrl, 'https://')) {
            header('Location: ' . $checkoutUrl, true, 303);
            exit;
        }

        if ($ref !== '') {
            portal_redirect('payment/checkout.php?ref=' . rawurlencode($ref));
        }

        portal_flash('Checkout initiated. Check your Payment History for updates.', 'info');
        portal_redirect('payment/index.php');
    }

    portal_redirect('payment/index.php');
}

// GET view: show live checkout status & QR code if available
$ref = trim((string) ($_GET['ref'] ?? ''));
if ($ref === '') {
    portal_flash('Returned from payment gateway. Review your updated balance below.', 'info');
    portal_redirect('payment/index.php');
}

$statusRes = pms_api('GET', 'me/payments/checkout/' . rawurlencode($ref) . '/status', $user, null, null, null, 15);
$stData = ($statusRes['ok'] && is_array($statusRes['data'])) ? $statusRes['data'] : null;
$qrCache = $_SESSION['pms_qr_cache'][$ref] ?? null;

$paymentStatus = (string) ($stData['payment_status'] ?? $stData['status'] ?? 'Pending');
$paymentId = (int) ($stData['payment_id'] ?? 0);
$amountStr = (string) ($stData['amount'] ?? ($qrCache['amount'] ?? '0.00'));
$feeStr = (string) ($stData['processing_fee'] ?? ($qrCache['processing_fee'] ?? '0.00'));
$totalStr = (string) ($stData['checkout_total'] ?? ($qrCache['checkout_total'] ?? $amountStr));
$expiresAt = (string) ($stData['expires_at'] ?? ($qrCache['expires_at'] ?? ''));
$qrImage = is_array($qrCache) ? (string) ($qrCache['qr_image'] ?? '') : '';
$isPending = strtolower($paymentStatus) === 'pending';
$isVerified = in_array(strtolower($paymentStatus), ['verified', 'paid'], true);

portal_header('Online Payment Checkout', 'payment/index.php', $user, 'Complete your online payment and wait for automatic verification.');
?>
<link rel="stylesheet" href="assets/css/payment/payment.css?v=1">

<div class="mb-3">
    <a class="btn btn-soft btn-sm" href="payment/index.php"><i class="fa-solid fa-arrow-left me-1"></i>Back to Balance &amp; Pay</a>
</div>

<?php if ($stData === null): ?>
    <div class="pms-banner pms-banner--danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div><strong>Checkout record not found.</strong> <?= e((string) ($statusRes['error'] ?? 'Unable to load payment status.')) ?></div>
    </div>
<?php else: ?>
    <div id="pmsCheckoutPoller"
         class="pms-qr-box"
         data-status-url="payment/checkout-status.php?ref=<?= e(rawurlencode($ref)) ?>"
         data-receipt-url="payment/receipt.php?type=payment&amp;id="
         data-expires-at="<?= e($expiresAt) ?>">

        <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="small text-muted">Ref: <strong><?= e($ref) ?></strong></span>
            <span id="pmsCheckoutStatusBadge" class="pms-pill <?= $isVerified ? 'pms-pill--success' : ($isPending ? 'pms-pill--warning' : 'pms-pill--danger') ?>">
                <?= e($paymentStatus) ?>
            </span>
        </div>

        <!-- Pending QR View -->
        <div id="pmsCheckoutPendingPanel" <?= $isPending ? '' : 'hidden' ?>>
            <h2 class="h5 fw-bold mb-1">Scan QR Ph to Pay</h2>
            <p class="small text-muted mb-3">Use GCash, Maya, or any QR Ph-enabled Philippine bank app.</p>

            <?php if ($qrImage !== ''): ?>
                <div class="mb-3">
                    <img class="pms-qr-img" src="<?= e($qrImage) ?>" alt="PayMongo QR Ph Code">
                </div>
                <div class="mb-3">
                    <a class="btn btn-soft btn-sm" href="<?= e($qrImage) ?>" download="BCP-QRPh-<?= e($ref) ?>.png">
                        <i class="fa-solid fa-download me-1"></i>Download QR Image
                    </a>
                </div>
            <?php else: ?>
                <div class="pms-banner pms-banner--info text-start">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    <div>This payment is currently pending confirmation. If you no longer have the QR image open, cancel this attempt below and start a fresh checkout.</div>
                </div>
            <?php endif; ?>

            <div class="border rounded-3 p-3 bg-light text-start small mb-3">
                <div class="d-flex justify-content-between"><span>Fee Amount</span><strong><?= e(pms_peso($amountStr)) ?></strong></div>
                <?php if (pms_decimal_to_centavos($feeStr) > 0): ?>
                    <div class="d-flex justify-content-between"><span>Online Convenience Fee</span><span><?= e(pms_peso($feeStr)) ?></span></div>
                <?php endif; ?>
                <div class="d-flex justify-content-between border-top pt-2 mt-2 fw-bold">
                    <span>Total to Pay</span>
                    <span class="text-primary"><?= e(pms_peso($totalStr)) ?></span>
                </div>
                <?php if ($expiresAt !== ''): ?>
                    <div class="d-flex justify-content-between mt-2 text-muted">
                        <span>Expires in</span>
                        <strong id="pmsCheckoutCountdown">Checking…</strong>
                    </div>
                <?php endif; ?>
            </div>

            <p class="small text-muted mb-3"><i class="fa-solid fa-spinner fa-spin me-1"></i>Checking payment status automatically every 4 seconds…</p>

            <form method="post" action="payment/checkout.php" class="m-0">
                <?= portal_csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="reference_number" value="<?= e($ref) ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Cancel this pending payment?');">
                    <i class="fa-solid fa-xmark me-1"></i>Cancel Payment Attempt
                </button>
            </form>
        </div>

        <!-- Verified Celebration View -->
        <div id="pmsCheckoutVerifiedPanel" <?= $isVerified ? '' : 'hidden' ?>>
            <div class="text-success mb-2" style="font-size:2.6rem;"><i class="fa-solid fa-circle-check"></i></div>
            <h2 class="h5 fw-bold mb-1">Payment Verified!</h2>
            <p class="small text-muted mb-3">Your payment of <strong><?= e(pms_peso($amountStr)) ?></strong> has been posted to your Student Account.</p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a id="pmsCheckoutReceiptLink"
                   class="btn btn-primary btn-sm"
                   href="payment/receipt.php?type=payment&amp;id=<?= e((string) $paymentId) ?>"
                   <?= $paymentId > 0 ? '' : 'hidden' ?>>
                    <i class="fa-solid fa-receipt me-1"></i>View / Print Official Invoice
                </a>
                <a class="btn btn-soft btn-sm" href="payment/index.php">Back to Balance &amp; Pay</a>
            </div>
        </div>

        <!-- Expired / Cancelled View -->
        <div id="pmsCheckoutClosedPanel" <?= (!$isPending && !$isVerified) ? '' : 'hidden' ?>>
            <div class="text-danger mb-2" style="font-size:2.4rem;"><i class="fa-solid fa-circle-xmark"></i></div>
            <h2 class="h5 fw-bold mb-1">Payment <?= e($paymentStatus) ?></h2>
            <p id="pmsCheckoutClosedText" class="small text-muted mb-3">This payment attempt is no longer active. You can start a new checkout anytime.</p>
            <a class="btn btn-primary btn-sm" href="payment/index.php"><i class="fa-solid fa-rotate-right me-1"></i>Return to Balance &amp; Pay</a>
        </div>
    </div>
<?php endif; ?>

<script src="assets/js/payment/checkout.js?v=1" defer></script>
<?php portal_footer();
