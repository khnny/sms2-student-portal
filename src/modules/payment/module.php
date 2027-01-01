<?php
/**
 * Payments module: Statement of Account (SOA), Online Checkout (PayMongo),
 * Payment History & Acknowledgement, Payment Concerns, and Real-Time Billing Webhooks.
 *
 * Contract: see src/core/modules.php. Pages live in payment/ at the portal root.
 * Kept enabled so `payment.*` webhooks remain registered; sidebar menu items are
 * shown only once `PORTAL_PMS_*` credentials are configured.
 */
declare(strict_types=1);

require_once __DIR__ . '/client.php';

$pmsMenuItems = pms_is_configured()
    ? [
        ['payment/index.php', 'SOA', 'fa-file-invoice-dollar'],
        ['payment/history.php', 'Payment History', 'fa-clock-rotate-left'],
        ['payment/concerns.php', 'Payment Concerns', 'fa-circle-question'],
    ]
    : [];

return [
    'key' => 'payment',
    'label' => 'Payments',
    'icon' => 'fa-credit-card',
    'enabled' => true,
    'api_prefix' => 'me/payments',
    'menu' => $pmsMenuItems,
    'nav' => $pmsMenuItems,
    'actions' => [],
    'webhooks' => ['payment.'],
    'message' => static function (string $type, array $d): ?array {
        $msg = trim((string) ($d['message'] ?? ''));
        return match ($type) {
            'payment.required' => [
                'Payment Required',
                $msg !== '' ? $msg : 'A required college or research fee payment is ready to settle. Check your portal for details.',
            ],
            'payment.billing_posted' => [
                !empty($d['is_mid_term']) ? 'New Mid-Term Fee Added' : 'New Semester Billing Posted',
                $msg !== '' ? $msg : 'A new fee has been added to your Statement of Account. Open SOA to view details.',
            ],
            'payment.verified' => [
                'Payment Verified',
                $msg !== '' ? $msg : 'Your payment has been verified and credited to your account balance.',
            ],
            'payment.concern_updated' => [
                'Payment Concern Updated',
                $msg !== '' ? $msg : 'Accounting updated your payment concern ticket. Open Payment Concerns to view the message.',
            ],
            'payment.credit_updated' => [
                'Student Account Credit Updated',
                $msg !== '' ? $msg : 'Your available Student Credit balance has been updated.',
            ],
            default => [
                'Payments update',
                $msg !== '' ? $msg : 'There is an update on your payment account.',
            ],
        };
    },
];
