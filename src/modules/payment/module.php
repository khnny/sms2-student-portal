<?php
/**
 * Payments module: Account Balance & SOA, Online Checkout (PayMongo),
 * Payment History & Printable BCP Invoice, Payment Concerns, and Real-Time Billing Webhooks.
 *
 * Contract: see src/core/modules.php. Pages live in payment/ at the portal root.
 * Enabled so all payment.* webhooks deliver rich student notifications.
 */
declare(strict_types=1);

return [
    'key' => 'payment',
    'label' => 'Payments',
    'icon' => 'fa-credit-card',
    'enabled' => true,
    'api_prefix' => 'me/payments',
    'menu' => [
        ['payment/index.php', 'Balance & Pay', 'fa-wallet'],
        ['payment/history.php', 'Payment History', 'fa-clock-rotate-left'],
        ['payment/concerns.php', 'Payment Concerns', 'fa-circle-question'],
    ],
    'nav' => [
        ['payment/index.php', 'Balance & Pay', 'fa-wallet'],
        ['payment/history.php', 'Payment History', 'fa-clock-rotate-left'],
        ['payment/concerns.php', 'Payment Concerns', 'fa-circle-question'],
    ],
    'actions' => [],
    'webhooks' => ['payment.'],
    'message' => static function (string $type, array $d): ?array {
        $msg = trim((string) ($d['message'] ?? ''));
        return match ($type) {
            'payment.billing_posted' => [
                !empty($d['is_mid_term']) ? 'New Mid-Term Fee Added' : 'New Semester Billing Posted',
                $msg !== '' ? $msg : 'A new fee has been added to your Statement of Account. Open Balance & Pay to view details.',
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
