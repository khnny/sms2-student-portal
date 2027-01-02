<?php
/**
 * College payment, one receipt per member (included by payment.php for one stage). Uses $p, $members, $data, $self.
 * Each picture is sent on its own; SMS 2 reads its O.R. number and puts all of them in one collage for Admin.
 */
$have = count(array_filter(array_column($members, 'receipt_file')));
$all = $have === count($members);
?>
<?php if ($p['status'] === 'rejected'): ?>
    <?= portal_note('Admin returned this payment. Replace the wrong receipt or correct the number, then press Send to Admin.', 'fa-circle-info', 'mb-3') ?>
<?php elseif ($p['status'] === 'pending'): ?>
    <?= portal_note('Sent to Admin. Replace a receipt only if it is wrong. You then have to send the payment again.', 'fa-circle-check', 'mb-3') ?>
<?php endif; ?>
<div class="sp-guide mb-3">
    <b>How to take the picture</b>
    <ul>
        <li>One receipt in each picture. Do not make a collage; the system makes it for you.</li>
        <li>Show the whole receipt, with all four corners.</li>
        <li>The O.R. number must be clear and easy to read.</li>
        <li>Use good light. No blur, no shadow and no fingers over the text.</li>
    </ul>
</div>
<h3 class="sp-receipts-h">1. Upload the receipt of each member <span><?= $have ?> of <?= count($members) ?> uploaded</span></h3>
<ul class="sp-receipts mb-3">
    <?php foreach ($members as $m): ?>
        <?php $id = 'receipt_' . $p['stage'] . '_' . $m['id']; $done = $m['receipt_file'] !== ''; ?>
        <li>
            <form method="post" action="<?= e($self) ?>" enctype="multipart/form-data" data-sp-upload data-max-mb="<?= e((string) (int) $data['max_mb']) ?>">
                <?= portal_csrf_field() ?><input type="hidden" name="stage" value="<?= e($p['stage']) ?>"><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>">
                <label class="sp-receipt-name" for="<?= e($id) ?>"><?= e($m['name']) ?>
                    <small class="<?= $done ? 'is-done' : '' ?>"><i class="fa-solid <?= $done ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i>
                        <?= $done ? e($m['receipt_file'] . ($m['scanned_number'] !== '' ? ' · read: ' . $m['scanned_number'] : ' · number not readable, type it below')) : 'No receipt yet' ?></small>
                </label>
                <div class="sp-receipt-pick">
                    <input class="form-control" type="file" id="<?= e($id) ?>" name="payment_file" accept=".png,.jpg,.jpeg" required>
                    <button class="btn <?= $done ? 'btn-soft' : 'btn-primary' ?>" type="submit"><?= $done ? 'Replace' : 'Upload' ?></button>
                </div>
            </form>
        </li>
    <?php endforeach; ?>
</ul>
<h3 class="sp-receipts-h">2. Check the O.R. numbers and send</h3>
<?php if (!$all): ?>
    <?= portal_note('Opens when every member has a receipt.', 'fa-lock') ?>
<?php elseif ($p['status'] === 'pending'): ?>
    <?= portal_note('Sent: ' . implode(', ', array_map(static fn(array $m): string => $m['name'] . ' ' . $m['or_number'], $members)), 'fa-circle-check') ?>
<?php else: ?>
    <form method="post" action="<?= e($self) ?>">
        <?= portal_csrf_field() ?><input type="hidden" name="stage" value="<?= e($p['stage']) ?>">
        <fieldset class="sp-or mb-3" data-sp-or>
            <legend class="visually-hidden">O.R. / reference no. of each member</legend>
            <?php foreach ($members as $m): ?>
                <div class="sp-or-row">
                    <label for="or_<?= e($p['stage'] . '_' . $m['id']) ?>"><?= e($m['name']) ?></label>
                    <input class="form-control" id="or_<?= e($p['stage'] . '_' . $m['id']) ?>" name="member_or[<?= (int) $m['id'] ?>]" maxlength="80" autocomplete="off" value="<?= e($m['or_number']) ?>" required>
                </div>
            <?php endforeach; ?>
            <div class="form-text">Compare each number with the receipt. An O.R. number can be used only once.</div>
        </fieldset>
        <div class="text-end sp-form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane me-1"></i>Send to Admin</button></div>
    </form>
<?php endif; ?>
