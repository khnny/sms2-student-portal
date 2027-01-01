<?php
/**
 * Backward-compatible redirect to the unified Statement of Account (SOA) page.
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/core/bootstrap.php';
portal_require_login();

$billingId = (int) ($_GET['billing_id'] ?? 0);
portal_redirect(portal_url($billingId > 0 ? ('payment/index.php?billing_id=' . $billingId) : 'payment/index.php'));
