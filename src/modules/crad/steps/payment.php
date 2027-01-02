<?php
/**
 * College payment (included by crad/step.php). Uses $data from GET me/research/payment. When "source" is "pms" the
 * fees come from the Payment Management System and there is nothing to upload; otherwise the student uploads a receipt.
 */
?>
<section class="portal-card">
    <?= portal_step_head('fa-receipt', 'College payment', $tone, $step, 'Payment', $status[1]) ?>
    <?php if (!is_array($data)): ?>
        <?= portal_empty('Your payments could not be loaded right now. Please refresh the page.') ?>
    <?php elseif (empty($data['available'])): ?>
        <?= portal_note($data['message'], 'fa-lock') ?>
    <?php elseif (($data['source'] ?? '') === 'pms'): ?>
        <?php require __DIR__ . '/payment-pms.php'; ?>
    <?php else: ?>
        <?php foreach ($data['stages'] as $p): ?>
            <div class="border rounded-3 p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2"><b style="color:var(--ink)"><?= e($p['label']) ?></b><?= portal_status_badge($p['status_label']) ?></div>
                <?php $members = array_values((array) ($p['members'] ?? [])); $editing = !empty($p['can_upload']) && $p['locked_reason'] === ''; $canSend = $editing && $members && !empty($p['can_send']); ?>
                <dl class="sp-facts mb-2">
                    <?php if (!$members || !$editing): ?><div><dt>O.R. / reference no.</dt><dd><?= e($members ? (implode(', ', array_unique(array_filter(array_column($members, 'or_number')))) ?: '—') : ($p['or_number'] ?: '—')) ?></dd></div><?php endif; ?>
                    <?php if ($p['file_name'] !== ''): ?><div><dt>Picture</dt><dd><?= e($p['file_name']) ?></dd></div><?php endif; ?>
                    <?php if ($p['remarks'] !== ''): ?><div><dt>Remarks</dt><dd><?= e($p['remarks']) ?></dd></div><?php endif; ?>
                </dl>
                <?php if ($p['locked_reason'] !== ''): ?>
                    <?= portal_note($p['locked_reason'], 'fa-lock') ?>
                <?php elseif ($editing && $members && !empty($data['receipt_per_member']) && ($p['file_name'] === '' || array_filter(array_column($members, 'receipt_file')))): ?>
                    <?php require __DIR__ . '/payment-receipts.php'; ?>
                <?php elseif ($editing): ?>
                    <?php if ($canSend): ?><?= portal_note($p['status'] === 'rejected' ? 'Admin returned this payment. Correct the numbers or choose a new picture, then press Send to Admin.' : 'Not sent to Admin yet. Check the O.R. number of each member, then press Send to Admin.', 'fa-circle-info', 'mb-3') ?><?php endif; ?>
                    <?php if ($p['status'] === 'pending'): ?><?= portal_note('Sent to Admin. Upload again only if the picture or a number is wrong.', 'fa-circle-check', 'mb-3') ?><?php endif; ?>
                    <form method="post" action="<?= e($self) ?>" enctype="multipart/form-data" data-sp-upload data-max-mb="<?= e((string) (int) $data['max_mb']) ?>">
                        <?= portal_csrf_field() ?><input type="hidden" name="stage" value="<?= e($p['stage']) ?>">
                        <?= portal_file_field('payment_file', $canSend ? 'New picture (only to replace the one above)' : 'Picture of the receipt', '.png,.jpg,.jpeg', 'PNG or JPG · up to ' . (int) $data['max_mb'] . ' MB', !$canSend, 'payment_file_' . $p['stage']) ?>
                        <?php if ($members): ?>
                            <fieldset class="sp-or mb-3" data-sp-or>
                                <legend class="form-label">O.R. / reference no. of each member</legend>
                                <?php foreach ($members as $i => $m): ?>
                                    <div class="sp-or-row">
                                        <label for="or_<?= e($p['stage'] . '_' . $m['id']) ?>"><?= e($m['name']) ?></label>
                                        <input class="form-control" id="or_<?= e($p['stage'] . '_' . $m['id']) ?>" name="member_or[<?= (int) $m['id'] ?>]" maxlength="80" autocomplete="off" value="<?= e($m['or_number']) ?>"<?= $canSend ? ' required' : '' ?>>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (count($members) > 1): ?><div class="form-text">Each member needs their own receipt. An O.R. number can be used only once.</div><?php endif; ?>
                                <?php if (!$canSend): ?><div class="form-text">Leave a number blank to have it read from the picture. You check it before it goes to Admin.</div><?php endif; ?>
                            </fieldset>
                        <?php else: ?>
                            <div class="mb-2"><label class="form-label" for="or_<?= e($p['stage']) ?>">O.R. / reference no. (optional, read from the picture if blank)</label><input class="form-control" id="or_<?= e($p['stage']) ?>" name="or_number" maxlength="60" value="<?= e($p['or_number']) ?>"></div>
                        <?php endif; ?>
                        <div class="text-end sp-form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid <?= $canSend ? 'fa-paper-plane' : 'fa-upload' ?> me-1"></i><?= $canSend ? 'Send to Admin' : 'Upload payment' ?></button></div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?= portal_note('Admin checks the payment in SMS 2. Once approved, its O.R. number appears on your research clearance.') ?>
    <?php endif; ?>
</section>
