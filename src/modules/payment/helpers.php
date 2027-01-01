<?php
/**
 * Shared exact-centavo formatting, receipt attachment validation, and UI helpers
 * for the Student Portal Payments module (zero PHP floating-point money math).
 */
declare(strict_types=1);

/**
 * Converts a decimal string (e.g. "1234.50", "-50.25") into exact signed integer centavos.
 * Returns null for missing, empty, or unparseable input so callers never treat invalid
 * amounts as zero ("Fully Paid").
 */
function pms_decimal_to_centavos(?string $value): ?int
{
    if ($value === null) {
        return null;
    }
    $clean = trim($value);
    if ($clean === '') {
        return null;
    }
    $clean = str_replace([',', '₱', 'PHP', ' '], '', $clean);
    if ($clean === '') {
        return null;
    }
    $neg = str_starts_with($clean, '-');
    $clean = ltrim($clean, '+-');
    if (!preg_match('/^(\d+)(?:\.(\d+))?$/', $clean, $m)) {
        return null;
    }
    $whole = (int) $m[1];
    $frac = substr(str_pad($m[2] ?? '00', 2, '0'), 0, 2);
    $centavos = ($whole * 100) + (int) $frac;
    return $neg ? -$centavos : $centavos;
}

/**
 * Verifies an incoming webhook HMAC-SHA256 signature (`sha256=HMAC(timestamp.body, secret)`).
 * - Non-`payment.*` events strictly require `PORTAL_WEBHOOK_SECRET`.
 * - `payment.*` events accept either configured secret (`PORTAL_WEBHOOK_SECRET` for SMS 2 / CRAD
 *   events such as `payment.required`, or `PORTAL_PMS_WEBHOOK_SECRET` for PMS events such as
 *   `payment.billing_posted`, `payment.verified`, `payment.concern_updated`, `payment.credit_updated`).
 */
function pms_webhook_signature_valid(
    string $eventType,
    int $timestamp,
    string $body,
    string $signature,
    string $portalSecret,
    string $pmsSecret
): bool {
    if ($signature === '' || $timestamp <= 0) {
        return false;
    }
    $candidates = [];
    if (str_starts_with($eventType, 'payment.')) {
        if ($eventType === 'payment.required') {
            if ($portalSecret !== '') {
                $candidates[] = $portalSecret;
            }
            if ($pmsSecret !== '' && $pmsSecret !== $portalSecret) {
                $candidates[] = $pmsSecret;
            }
        } else {
            if ($pmsSecret !== '') {
                $candidates[] = $pmsSecret;
            }
            if ($portalSecret !== '' && $portalSecret !== $pmsSecret) {
                $candidates[] = $portalSecret;
            }
        }
    } else {
        if ($portalSecret !== '') {
            $candidates[] = $portalSecret;
        }
    }

    if ($candidates === []) {
        return false;
    }

    $signedPayload = $timestamp . '.' . $body;
    foreach ($candidates as $secret) {
        $expected = 'sha256=' . hash_hmac('sha256', $signedPayload, $secret);
        if (hash_equals($expected, $signature)) {
            return true;
        }
    }
    return false;
}

/**
 * Formats integer centavos as an exact decimal string ("1234.50").
 */
function pms_centavos_to_decimal(int $centavos): string
{
    $neg = $centavos < 0;
    $abs = abs($centavos);
    $whole = intdiv($abs, 100);
    $rem = $abs % 100;
    return ($neg ? '-' : '') . $whole . '.' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
}

/**
 * Formats an exact decimal money string with Philippine Peso symbol and thousand separators.
 * Returns 'Unavailable' when the value is missing or unparseable.
 */
function pms_peso(?string $decimal): string
{
    $centavos = pms_decimal_to_centavos($decimal);
    if ($centavos === null) {
        return 'Unavailable';
    }
    $neg = $centavos < 0;
    $abs = abs($centavos);
    $wholeStr = (string) intdiv($abs, 100);
    $remStr = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

    // Insert thousand separators via integer string chunking (zero floats)
    $rev = strrev($wholeStr);
    $grouped = strrev(implode(',', str_split($rev, 3)));
    return ($neg ? '-₱' : '₱') . $grouped . '.' . $remStr;
}

/**
 * Converts exact integer centavos into institutional English peso words for acknowledgement printing.
 */
function pms_amount_in_words(?string $decimal): string
{
    $parsed = pms_decimal_to_centavos($decimal);
    if ($parsed === null) {
        return 'Amount Unavailable';
    }
    $centavos = abs($parsed);
    $pesos = intdiv($centavos, 100);
    $cents = $centavos % 100;

    $ones = [
        0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
        5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen',
        15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
    ];
    $tens = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
    ];
    $scales = ['', 'Thousand', 'Million', 'Billion'];

    $underThousand = static function (int $n) use ($ones, $tens): string {
        $parts = [];
        if ($n >= 100) {
            $parts[] = $ones[intdiv($n, 100)] . ' Hundred';
            $n %= 100;
        }
        if ($n >= 20) {
            $t = $tens[intdiv($n, 10)];
            $r = $n % 10;
            $parts[] = $r > 0 ? ($t . '-' . $ones[$r]) : $t;
        } elseif ($n > 0) {
            $parts[] = $ones[$n];
        }
        return implode(' ', $parts);
    };

    if ($pesos === 0) {
        $pesoWords = 'Zero';
    } else {
        $chunks = [];
        $scaleIdx = 0;
        $tmp = $pesos;
        while ($tmp > 0 && $scaleIdx < count($scales)) {
            $rem = $tmp % 1000;
            if ($rem > 0) {
                $chunkWords = $underThousand($rem);
                $chunks[] = $scales[$scaleIdx] !== '' ? ($chunkWords . ' ' . $scales[$scaleIdx]) : $chunkWords;
            }
            $tmp = intdiv($tmp, 1000);
            $scaleIdx++;
        }
        $pesoWords = implode(' ', array_reverse($chunks));
    }

    $pesoUnit = $pesos === 1 ? 'Peso' : 'Pesos';
    if ($cents === 0) {
        return $pesoWords . ' ' . $pesoUnit . ' Only';
    }
    return $pesoWords . ' ' . $pesoUnit . ' and ' . str_pad((string) $cents, 2, '0', STR_PAD_LEFT) . '/100 Only';
}

/**
 * Semantic status pill badge for Payment statuses and Concern workflow statuses.
 */
function pms_status_badge(string $status): string
{
    $norm = strtolower(trim($status));
    $cls = match ($norm) {
        'paid', 'verified', 'completed', 'settled', 'resolved', 'cleared' => 'pms-pill pms-pill--success',
        'partial', 'pending', 'waiting for student', 'waiting for bank verification', 'needs manual verification' => 'pms-pill pms-pill--warning',
        'submitted', 'open', 'in review', 'under review' => 'pms-pill pms-pill--info',
        'unpaid', 'rejected', 'expired', 'cancelled', 'voided', 'partially refunded' => 'pms-pill pms-pill--danger',
        default => 'pms-pill pms-pill--neutral',
    };
    return '<span class="' . $cls . '">' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</span>';
}

/**
 * Validates an optional uploaded image receipt (JPEG/PNG/WebP <= 5 MB) for Concerns & Replies.
 *
 * @return array{present:bool,ok:bool,error:?string,attachment:?array{filename:string,mime_type:string,content_base64:string}}
 */
function pms_read_receipt_upload(string $fieldName): array
{
    $f = $_FILES[$fieldName] ?? null;
    if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['present' => false, 'ok' => true, 'error' => null, 'attachment' => null];
    }

    $maxBytes = 5 * 1024 * 1024; // 5 MB (matches PMS server-side policy)
    $errCode = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if (in_array($errCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) ($f['size'] ?? 0) > $maxBytes) {
        return ['present' => true, 'ok' => false, 'error' => 'Receipt image is too large. Maximum allowed size is 5 MB.', 'attachment' => null];
    }
    if ($errCode !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
        return ['present' => true, 'ok' => false, 'error' => 'The receipt image did not upload completely. Please try again.', 'attachment' => null];
    }

    $tmpPath = (string) $f['tmp_name'];
    $rawBytes = @file_get_contents($tmpPath);
    if (!is_string($rawBytes) || $rawBytes === '' || strlen($rawBytes) > $maxBytes) {
        return ['present' => true, 'ok' => false, 'error' => 'Receipt image is empty or exceeds the 5 MB limit.', 'attachment' => null];
    }

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    $detectedMime = class_exists('finfo')
        ? ((new finfo(FILEINFO_MIME_TYPE))->buffer($rawBytes) ?: '')
        : '';
    if (!in_array($detectedMime, $allowedMimes, true)) {
        return ['present' => true, 'ok' => false, 'error' => 'Only JPG, PNG, or WebP receipt images are accepted (PDF/HTML files are not allowed).', 'attachment' => null];
    }

    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename(str_replace('\\', '/', (string) ($f['name'] ?? 'receipt.jpg'))));
    if (!is_string($safeName) || $safeName === '') {
        $safeName = 'receipt.jpg';
    }

    return [
        'present' => true,
        'ok' => true,
        'error' => null,
        'attachment' => [
            'filename' => $safeName,
            'mime_type' => $detectedMime,
            'content_base64' => base64_encode($rawBytes),
        ],
    ];
}

/**
 * Renders the cached-data banner when PMS is temporarily unreachable.
 */
function pms_cached_banner(?int $cachedAt): string
{
    $when = $cachedAt ? date('M j, Y g:i A', $cachedAt) : 'recently';
    return '<div class="pms-banner pms-banner--warn" role="status"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i><div><strong>Showing last saved payment data</strong> (saved ' . htmlspecialchars($when, ENT_QUOTES, 'UTF-8') . '). The Payments service is temporarily unreachable — online payments and concern submissions will resume automatically once connected.</div></div>';
}

/**
 * Renders a compact collapsible plain-English Student Quick Guide for the active Payments page.
 */
function pms_quick_guide(string $section): string
{
    $guides = [
        'balance' => [
            'title' => 'How to check your balance & pay online',
            'steps' => [
                'Review your remaining balance for each academic term and click View SOA for the full itemized breakdown.',
                'Click Pay Online to choose an available payment method (QR Ph, GCash, Maya, or Card). Any online processing fee is shown clearly before you pay.',
                'If you already started an online payment, use Resume Payment or Cancel Attempt in the Pending banner above.',
                'Available Student Credit is shown separately and can be applied by Accounting upon request.',
            ],
        ],
        'history' => [
            'title' => 'Understanding your Payment History & Acknowledgements',
            'steps' => [
                'Official Payments lists verified walk-in Cashier payments, online payments, and confirmed bank transfers.',
                'School Store Purchases lists uniforms, PE shirts, textbooks, and supplies separately from tuition.',
                'Click Print Acknowledgement on any verified payment or store purchase to save or print your digital copy.',
            ],
        ],
        'concerns' => [
            'title' => 'How to file or reply to a Payment Concern',
            'steps' => [
                'Use Submit Payment Concern if a bank transfer or online payment has not appeared on your balance, or if you have a question about a charge.',
                'Attach a clear JPG, PNG, or WebP photo of your receipt (up to 5 MB) so the Accounting Officer can verify faster.',
                'Watch your Notifications bell — if the status becomes Waiting for Student, open the ticket to reply or upload a clearer photo.',
            ],
        ],
    ];
    $g = $guides[$section] ?? $guides['balance'];
    $html = '<details class="pms-help-card"><summary><i class="fa-solid fa-circle-question" aria-hidden="true"></i><span>Need help? ' . htmlspecialchars($g['title'], ENT_QUOTES, 'UTF-8') . '</span></summary><ol class="pms-help-list">';
    foreach ($g['steps'] as $step) {
        $html .= '<li>' . htmlspecialchars($step, ENT_QUOTES, 'UTF-8') . '</li>';
    }
    $html .= '</ol></details>';
    return $html;
}
