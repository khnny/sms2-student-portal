<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = dirname(__DIR__);
require_once $root . '/src/modules/payment/client.php';
require_once $root . '/src/modules/payment/helpers.php';

$pass = 0;
$fail = 0;
function pmsSmokeCheck(bool $ok, string $label): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// 1. Fail-open when PORTAL_PMS_* constants are not configured
pmsSmokeCheck(pms_is_configured() === false, 'pms_is_configured() is false when env constants are unset');
pmsSmokeCheck(pms_dashboard_balance_summary(['student_id' => 'S269990001']) === null, 'Dashboard balance hides cleanly when PMS is unconfigured');

// 2. Canonical student_id normalization & empty guard
pmsSmokeCheck(pms_student_ref(['student_id' => ' s269990001 ']) === 'S269990001', 'pms_student_ref() normalizes ^S[0-9]{9}$ via strtoupper(trim())');
pmsSmokeCheck(pms_student_ref(['student_id' => '   ']) === null, 'pms_student_ref() returns null on empty student_id');
$noNumRes = pms_api('GET', 'me/payments/summary', ['student_id' => '']);
pmsSmokeCheck($noNumRes['ok'] === false && $noNumRes['code'] === 'NO_STUDENT_NUMBER', 'pms_api() never calls PMS when student_id is empty');

// 3. Exact 7-line PMS-HMAC-v1 signature vector parity
$testSecret = str_repeat('a', 48);
$ts = 1798700000;
$corr = '11111111-2222-4333-8444-555555555555';
$ep = pms_resolve_endpoint('me/payments/summary', 'https://payment.bestlinksms2portal.com/api/v1');
pmsSmokeCheck($ep['signed_path'] === '/api/v1/me/payments/summary', 'pms_resolve_endpoint() extracts canonical /api/v1/... path');

$headers = pms_build_signed_headers('GET', $ep['signed_path'], '', 's269990001', '', $ts, $corr, 'student-portal-2026a', $testSecret);
$expectedCanonical = implode("\n", [
    'PMS-HMAC-v1',
    'GET',
    '/api/v1/me/payments/summary',
    (string) $ts,
    hash('sha256', ''),
    '',
    'S269990001',
]);
$expectedSig = 'X-Signature: v1=' . hash_hmac('sha256', $expectedCanonical, $testSecret);
pmsSmokeCheck(in_array($expectedSig, $headers, true), 'pms_build_signed_headers() matches PMS 7-line PMS-HMAC-v1 canonical signature');
pmsSmokeCheck(in_array('X-Student-Ref: S269990001', $headers, true), 'pms_build_signed_headers() sends uppercase X-Student-Ref');

// 4. Exact integer-centavo formatting, nullable parsing & words (zero floats)
pmsSmokeCheck(pms_decimal_to_centavos('12345.67') === 1234567, 'pms_decimal_to_centavos() parses valid positive decimal');
pmsSmokeCheck(pms_decimal_to_centavos('-500.00') === -50000, 'pms_decimal_to_centavos() parses valid negative decimal');
pmsSmokeCheck(pms_decimal_to_centavos('0.00') === 0, 'pms_decimal_to_centavos() parses explicit zero as 0');
pmsSmokeCheck(pms_decimal_to_centavos(null) === null, 'pms_decimal_to_centavos(null) returns null instead of 0');
pmsSmokeCheck(pms_decimal_to_centavos('') === null, 'pms_decimal_to_centavos("") returns null instead of 0');
pmsSmokeCheck(pms_decimal_to_centavos('not-a-number') === null, 'pms_decimal_to_centavos() returns null on invalid input');
pmsSmokeCheck(pms_peso('12345.67') === '₱12,345.67', 'pms_peso() formats positive amounts cleanly');
pmsSmokeCheck(pms_peso('-500.00') === '-₱500.00', 'pms_peso() formats negative adjustments cleanly');
pmsSmokeCheck(pms_peso(null) === 'Unavailable' && pms_peso('invalid') === 'Unavailable', 'pms_peso() returns Unavailable on missing/invalid input');
pmsSmokeCheck(pms_amount_in_words('1500.00') === 'One Thousand Five Hundred Pesos Only', 'pms_amount_in_words() formats whole pesos');
pmsSmokeCheck(pms_amount_in_words('1500.75') === 'One Thousand Five Hundred Pesos and 75/100 Only', 'pms_amount_in_words() formats centavos');
pmsSmokeCheck(pms_amount_in_words(null) === 'Amount Unavailable', 'pms_amount_in_words(null) returns Amount Unavailable');

// 5. SOA grouping (exact centavos, Tuition excluded from non-Tuition online selector)
$grouped = pms_group_soa_items([
    ['billing_item_id' => 1, 'fee_name' => 'Academic Tuition Fee', 'section_bucket' => 'tuition', 'online_payable' => false, 'effective_amount' => '6877.00', 'net_allocated' => '5377.00', 'credit_applications' => '0.00', 'outstanding' => '1500.00'],
    ['billing_item_id' => 2, 'fee_name' => 'Library', 'section_bucket' => 'miscellaneous', 'online_payable' => true, 'source_context' => 'Enrollment Assessment', 'effective_amount' => '600.00', 'net_allocated' => '100.00', 'credit_applications' => '0.00', 'outstanding' => '500.00'],
    ['billing_item_id' => 3, 'fee_name' => 'Laboratory', 'section_bucket' => 'supplementary', 'online_payable' => true, 'source_context' => 'Manual', 'effective_amount' => '614.00', 'net_allocated' => '0.00', 'credit_applications' => '0.00', 'outstanding' => '614.00'],
    ['billing_item_id' => 4, 'fee_name' => 'SSC Membership', 'section_bucket' => 'supplementary', 'online_payable' => true, 'source_context' => 'Manual', 'effective_amount' => '50.00', 'net_allocated' => '50.00', 'credit_applications' => '0.00', 'outstanding' => '0.00'],
]);
pmsSmokeCheck($grouped['tuition']['balance_centavos'] === 150000, 'pms_group_soa_items() computes exact Tuition centavo balance');
pmsSmokeCheck($grouped['miscellaneous']['balance_centavos'] === 50000, 'pms_group_soa_items() computes exact Miscellaneous centavo balance');
pmsSmokeCheck($grouped['supplementary']['balance_centavos'] === 61400, 'pms_group_soa_items() computes exact Supplementary centavo balance');
pmsSmokeCheck(
    ($grouped['tuition']['balance_centavos'] + $grouped['miscellaneous']['balance_centavos'] + $grouped['supplementary']['balance_centavos']) === 261400,
    'pms_group_soa_items() sums grand balance in exact centavos'
);
pmsSmokeCheck(count($grouped['payable_options']) === 2, 'pms_group_soa_items() excludes Tuition and already-paid items from payable_options');
pmsSmokeCheck(
    ($grouped['payable_options'][0]['allocation_context'] ?? '') === 'ENROLLMENT_PRIORITY'
    && ($grouped['payable_options'][0]['amount_centavos'] ?? 0) === 50000
    && ($grouped['payable_options'][1]['allocation_context'] ?? '') === 'SPECIFIC_ITEM'
    && ($grouped['payable_options'][1]['billing_item_id'] ?? 0) === 3
    && ($grouped['payable_options'][1]['amount_centavos'] ?? 0) === 61400,
    'pms_group_soa_items() separates ENROLLMENT_PRIORITY miscellaneous vs SPECIFIC_ITEM supplementary options'
);
$partial = pms_group_soa_items([
    ['billing_item_id' => 1, 'fee_name' => 'Tuition Fee', 'effective_amount' => '5000.00', 'net_allocated' => '5000.00', 'outstanding' => '0.00'],
    ['billing_item_id' => 2, 'fee_name' => 'Library Fee', 'effective_amount' => '500.00', 'net_allocated' => '500.00'],
    ['billing_item_id' => 3, 'fee_name' => 'Medical Fee', 'effective_amount' => '300.00', 'outstanding' => '300.00'],
    ['billing_item_id' => 4, 'fee_name' => 'RFID Card', 'effective_amount' => '150.00', 'outstanding' => 'n/a'],
]);
pmsSmokeCheck($partial['tuition']['balance_centavos'] === 0 && $partial['tuition']['status'] === 'Paid', 'pms_group_soa_items() keeps a settled group Paid');
pmsSmokeCheck($partial['miscellaneous']['balance_centavos'] === null && $partial['miscellaneous']['status'] === 'Unavailable', 'pms_group_soa_items() marks a group Unavailable when an item has no balance');
pmsSmokeCheck($partial['supplementary']['balance_centavos'] === null && $partial['supplementary']['status'] === 'Unavailable', 'pms_group_soa_items() marks a group Unavailable when a balance is unreadable');
pmsSmokeCheck(array_column($partial['payable_options'], 'amount_centavos') === [30000], 'pms_group_soa_items() offers online payment only for known balances');

$phpCheckFiles = [
    'src/modules/payment/client.php',
    'src/modules/payment/helpers.php',
    'src/modules/payment/module.php',
    'payment/index.php',
    'payment/soa.php',
    'payment/checkout.php',
    'payment/checkout-status.php',
    'payment/history.php',
    'payment/receipt.php',
    'payment/concerns.php',
    'payment/concern-detail.php',
];
foreach ($phpCheckFiles as $rel) {
    $src = (string) file_get_contents($root . '/' . $rel);
    pmsSmokeCheck(!preg_match('/\(\s*float\s*\)|\bfloatval\s*\(/i', $src), "Zero PHP float casts in {$rel}");
}

// 6. Module contract (hidden menu when unconfigured, webhooks stay active) & message handlers
$mod = require $root . '/src/modules/payment/module.php';
pmsSmokeCheck(($mod['enabled'] ?? false) === true, 'src/modules/payment/module.php has enabled => true');
pmsSmokeCheck(($mod['menu'] ?? null) === [] && ($mod['nav'] ?? null) === [], 'Sidebar Payments menu is hidden (empty) when PORTAL_PMS_* are unconfigured');
pmsSmokeCheck(in_array('payment.', (array) ($mod['webhooks'] ?? []), true), 'Payments module owns payment.* webhooks even when unconfigured');

$msgFn = $mod['message'];
pmsSmokeCheck($msgFn('payment.required', ['message' => 'CRAD fee due'])[0] === 'Payment Required', 'CRAD payment.required webhook title');
pmsSmokeCheck($msgFn('payment.billing_posted', ['is_mid_term' => true, 'message' => 'Added Lab Fee'])[0] === 'New Mid-Term Fee Added', 'Mid-term billing webhook title');
pmsSmokeCheck($msgFn('payment.billing_posted', ['is_mid_term' => false, 'message' => 'Semester billed'])[0] === 'New Semester Billing Posted', 'Semester billing webhook title');
pmsSmokeCheck($msgFn('payment.verified', ['message' => 'Paid'])[0] === 'Payment Verified', 'Payment verified webhook title');
pmsSmokeCheck($msgFn('payment.concern_updated', ['message' => 'Replied'])[0] === 'Payment Concern Updated', 'Payment concern updated webhook title');
pmsSmokeCheck($msgFn('payment.credit_updated', ['message' => 'Credited'])[0] === 'Student Account Credit Updated', 'Student credit updated webhook title');

// 7. 1:1 PMS API payload key parity, redirects, optional concern ref & SOA error guards
$checkoutSrc = (string) file_get_contents($root . '/payment/checkout.php');
pmsSmokeCheck(str_contains($checkoutSrc, "'allocation_context'") && str_contains($checkoutSrc, "'billing_item_id'") && !str_contains($checkoutSrc, "'allocation_mode'"), 'payment/checkout.php uses exact PMS allocation_context & billing_item_id keys');

foreach (['payment/index.php', 'payment/soa.php', 'payment/checkout.php', 'payment/history.php', 'payment/receipt.php', 'payment/concerns.php', 'payment/concern-detail.php'] as $pageRel) {
    $pageSrc = (string) file_get_contents($root . '/' . $pageRel);
    pmsSmokeCheck(
        !preg_match('/portal_redirect\s*\(\s*[\'"]payment\//', $pageSrc),
        "{$pageRel} wraps all payment redirects in portal_url()"
    );
}

$concernsSrc = (string) file_get_contents($root . '/payment/concerns.php');
pmsSmokeCheck(
    str_contains($concernsSrc, "'concern_category'")
    && str_contains($concernsSrc, "'hellomoney_reference'")
    && str_contains($concernsSrc, "'aub_reference'")
    && str_contains($concernsSrc, "'payment_date'")
    && str_contains($concernsSrc, "'claimed_amount'"),
    'payment/concerns.php submits exact PMS concern allowlist keys'
);
pmsSmokeCheck(
    str_contains($concernsSrc, '$optionalRefCategories')
    && str_contains($concernsSrc, 'Missing or Invalid Payment Reference')
    && str_contains($concernsSrc, 'pms_concern_old')
    && str_contains($concernsSrc, 'data-pms-reopen-modal="1"'),
    'payment/concerns.php allows optional ref for missing-reference categories and preserves typed form state'
);

$soaSrc = (string) file_get_contents($root . '/payment/index.php');
pmsSmokeCheck(str_contains($soaSrc, 'Statement of Account (SOA)') && str_contains($soaSrc, 'How to Pay Online via QR Ph'), 'payment/index.php renders SOA layout & student QR Ph payment guide');
pmsSmokeCheck(
    str_contains($soaSrc, '$soaLoadFailed')
    && !str_contains($soaSrc, '$soaTerm = is_array($soaPayload[\'soa\'] ?? null) ? $soaPayload[\'soa\'] : $selectedTerm'),
    'payment/index.php fails closed on failed SOA fetch without falling back to summary'
);
pmsSmokeCheck(str_contains($soaSrc, 'Balance Unavailable'), 'payment/index.php displays Balance Unavailable when balance cannot be parsed');

// 8. Payment Acknowledgement (no fake BIR/TIN placeholders)
$receiptSrc = (string) file_get_contents($root . '/payment/receipt.php');
pmsSmokeCheck(
    str_contains($receiptSrc, 'Payment Acknowledgement')
    && !str_contains($receiptSrc, '[SCHOOL TIN]')
    && !str_contains($receiptSrc, 'INVOICE (EXEMPT)')
    && !str_contains($receiptSrc, 'OR-SER-'),
    'payment/receipt.php renders Payment Acknowledgement without placeholder TIN or fabricated invoice series'
);

// 9. Non-blocking status polling, 3s cache, expiry backoff & HTTP 429 resilience
$statusSrc = (string) file_get_contents($root . '/payment/checkout-status.php');
$closePos = strpos($statusSrc, 'session_write_close()');
$apiPos = strpos($statusSrc, "pms_api('GET'");
pmsSmokeCheck(
    $closePos !== false && $apiPos !== false && $closePos < $apiPos && str_contains($statusSrc, 'pms:status:'),
    'payment/checkout-status.php releases session lock before pms_api() and implements 3s status cache'
);

$jsSrc = (string) file_get_contents($root . '/assets/js/payment/checkout.js');
pmsSmokeCheck(
    str_contains($jsSrc, 'inFlight')
    && str_contains($jsSrc, 'expiryHandled')
    && str_contains($jsSrc, 'MAX_POST_EXPIRY_POLLS')
    && str_contains($jsSrc, 'r.status === 429'),
    'assets/js/payment/checkout.js enforces single in-flight poll, one-shot bounded expiry polling, and 429 backoff'
);

$clientSrc = (string) file_get_contents($root . '/src/modules/payment/client.php');
pmsSmokeCheck(
    str_contains($clientSrc, '$status === 429') && str_contains($clientSrc, "'Unavailable'"),
    'src/modules/payment/client.php falls back to cache on HTTP 429 and returns Unavailable for unparseable dashboard balance'
);

// 10. Dual-secret webhook verification preserving CRAD payment.required & scoping PMS secret
$whSrc = (string) file_get_contents($root . '/webhook.php');
pmsSmokeCheck(str_contains($whSrc, 'pms_webhook_signature_valid('), 'webhook.php delegates dual-secret HMAC check to pms_webhook_signature_valid()');

$portalSec = str_repeat('P', 40);
$pmsSec = str_repeat('M', 40);
$whTs = 1798701234;
$whBody = '{"event":"payment.required","student_id":"S269990001"}';
$sigPortal = 'sha256=' . hash_hmac('sha256', $whTs . '.' . $whBody, $portalSec);
$sigPms = 'sha256=' . hash_hmac('sha256', $whTs . '.' . $whBody, $pmsSec);
pmsSmokeCheck(
    pms_webhook_signature_valid('payment.required', $whTs, $whBody, $sigPortal, $portalSec, $pmsSec) === true,
    'Dual-secret webhook: SMS 2 / CRAD payment.required signed with PORTAL_WEBHOOK_SECRET passes when PMS secret is also set'
);
pmsSmokeCheck(
    pms_webhook_signature_valid('payment.billing_posted', $whTs, $whBody, $sigPms, $portalSec, $pmsSec) === true,
    'Dual-secret webhook: PMS payment.billing_posted signed with PORTAL_PMS_WEBHOOK_SECRET passes'
);
pmsSmokeCheck(
    pms_webhook_signature_valid('research.title_status_changed', $whTs, $whBody, $sigPms, $portalSec, $pmsSec) === false,
    'Dual-secret webhook: non-payment event signed with PORTAL_PMS_WEBHOOK_SECRET is rejected'
);
pmsSmokeCheck(
    pms_webhook_signature_valid('research.title_status_changed', $whTs, $whBody, $sigPortal, $portalSec, $pmsSec) === true,
    'Dual-secret webhook: non-payment event signed with PORTAL_WEBHOOK_SECRET passes'
);

// 11. Dark-mode CSS token alignment & CRAD Step 9 check
$cssSrc = (string) file_get_contents($root . '/assets/css/payment/payment.css');
pmsSmokeCheck(
    !str_contains($cssSrc, 'var(--card')
    && !str_contains($cssSrc, 'var(--bg-soft')
    && str_contains($cssSrc, 'var(--surface')
    && str_contains($cssSrc, '[data-theme="dark"]'),
    'assets/css/payment/payment.css uses portal --surface/--surface-muted tokens and defines [data-theme="dark"] styles'
);

$step9Src = (string) file_get_contents($root . '/src/modules/crad/steps/payment-pms.php');
pmsSmokeCheck(str_contains($step9Src, 'href="payment/index.php"') && str_contains($step9Src, '$pms[\'pay_url\']'), 'CRAD Step 9 points Pay in PMS to payment/index.php with pay_url fallback');

// 12. Configured sidebar menu visibility (must run last since constants are global)
define('PORTAL_PMS_API_URL', 'https://payment.bestlinksms2portal.com/api/v1');
define('PORTAL_PMS_CLIENT_ID', 'student-portal-test');
define('PORTAL_PMS_CLIENT_SECRET', str_repeat('S', 40));
$modConfigured = require $root . '/src/modules/payment/module.php';
pmsSmokeCheck(
    pms_is_configured() === true
    && ($modConfigured['menu'][0][1] ?? '') === 'SOA'
    && ($modConfigured['nav'][0][1] ?? '') === 'SOA'
    && count((array) ($modConfigured['menu'] ?? [])) === 3,
    'Sidebar Payments menu renders all 3 links (SOA, Payment History, Payment Concerns) once PORTAL_PMS_* are configured'
);

echo "Student Portal Payment Module Smoke Summary: {$pass} passed, {$fail} failed.\n";
exit($fail === 0 ? 0 : 1);
