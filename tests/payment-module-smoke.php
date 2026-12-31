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

// 4. Exact integer-centavo formatting & words (zero floats)
pmsSmokeCheck(pms_peso('12345.67') === '₱12,345.67', 'pms_peso() formats positive amounts cleanly');
pmsSmokeCheck(pms_peso('-500.00') === '-₱500.00', 'pms_peso() formats negative adjustments cleanly');
pmsSmokeCheck(pms_amount_in_words('1500.00') === 'One Thousand Five Hundred Pesos Only', 'pms_amount_in_words() formats whole pesos');
pmsSmokeCheck(pms_amount_in_words('1500.75') === 'One Thousand Five Hundred Pesos and 75/100 Only', 'pms_amount_in_words() formats centavos');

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

// 6. Module contract, SOA rename & webhook notifications
$mod = require $root . '/src/modules/payment/module.php';
pmsSmokeCheck(($mod['enabled'] ?? false) === true, 'src/modules/payment/module.php has enabled => true');
pmsSmokeCheck(($mod['nav'][0][1] ?? '') === 'SOA' && ($mod['menu'][0][1] ?? '') === 'SOA', 'Sidebar primary Payment item is renamed to SOA');
pmsSmokeCheck(in_array('payment.', (array) ($mod['webhooks'] ?? []), true), 'Payments module owns payment.* webhooks');

$msgFn = $mod['message'];
pmsSmokeCheck($msgFn('payment.billing_posted', ['is_mid_term' => true, 'message' => 'Added Lab Fee'])[0] === 'New Mid-Term Fee Added', 'Mid-term billing webhook title');
pmsSmokeCheck($msgFn('payment.billing_posted', ['is_mid_term' => false, 'message' => 'Semester billed'])[0] === 'New Semester Billing Posted', 'Semester billing webhook title');
pmsSmokeCheck($msgFn('payment.verified', ['message' => 'Paid'])[0] === 'Payment Verified', 'Payment verified webhook title');
pmsSmokeCheck($msgFn('payment.concern_updated', ['message' => 'Replied'])[0] === 'Payment Concern Updated', 'Payment concern updated webhook title');
pmsSmokeCheck($msgFn('payment.credit_updated', ['message' => 'Credited'])[0] === 'Student Account Credit Updated', 'Student credit updated webhook title');

// 7. 1:1 PMS API payload key parity & QR Ph practical student guide checks
$checkoutSrc = (string) file_get_contents($root . '/payment/checkout.php');
pmsSmokeCheck(str_contains($checkoutSrc, "'allocation_context'") && str_contains($checkoutSrc, "'billing_item_id'") && !str_contains($checkoutSrc, "'allocation_mode'"), 'payment/checkout.php uses exact PMS allocation_context & billing_item_id keys');

$concernsSrc = (string) file_get_contents($root . '/payment/concerns.php');
pmsSmokeCheck(
    str_contains($concernsSrc, "'concern_category'")
    && str_contains($concernsSrc, "'hellomoney_reference'")
    && str_contains($concernsSrc, "'aub_reference'")
    && str_contains($concernsSrc, "'payment_date'")
    && str_contains($concernsSrc, "'claimed_amount'"),
    'payment/concerns.php submits exact PMS concern allowlist keys'
);

$soaSrc = (string) file_get_contents($root . '/payment/index.php');
pmsSmokeCheck(str_contains($soaSrc, 'Statement of Account (SOA)') && str_contains($soaSrc, 'How to Pay Online via QR Ph'), 'payment/index.php renders SOA layout & student QR Ph payment guide');

// 8. Webhook dual-secret event-scoping & CRAD Step 9 button check
$whSrc = (string) file_get_contents($root . '/webhook.php');
pmsSmokeCheck(str_contains($whSrc, "str_starts_with(\$eventType, 'payment.')") && str_contains($whSrc, 'PORTAL_PMS_WEBHOOK_SECRET'), 'webhook.php scopes PORTAL_PMS_WEBHOOK_SECRET strictly to payment.* events');
pmsSmokeCheck(str_contains($whSrc, 'hash_equals($expected, $signature)'), 'webhook.php uses constant-time hash_equals');

$step9Src = (string) file_get_contents($root . '/src/modules/crad/steps/payment-pms.php');
pmsSmokeCheck(str_contains($step9Src, 'href="payment/index.php"') && str_contains($step9Src, '$pms[\'pay_url\']'), 'CRAD Step 9 points Pay in PMS to payment/index.php with pay_url fallback');

echo "Student Portal Payment Module Smoke Summary: {$pass} passed, {$fail} failed.\n";
exit($fail === 0 ? 0 : 1);
