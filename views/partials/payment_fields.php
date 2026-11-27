<?php
/**
 * Reusable Payment Fields Partial
 * File: views/partials/payment_fields.php
 *
 * Expected optional variables:
 *   $paymentAmountName   (default: 'paid_amount')
 *   $paymentAmountId     (default: 'paid_amount')
 *   $paymentAmountLabel  (default: 'Amount Paid Now (₹)')
 *   $paymentAmountValue  (default: '')
 *   $paymentAmountOnInput (default: '')
 *   $paymentModeName     (default: 'payment_mode')
 *   $paymentModeId       (default: 'payment_mode')
 *   $paymentModeValue    (default: 'CASH')
 *   $paymentRefName      (default: 'transaction_ref')
 *   $paymentRefId        (default: 'transaction_ref')
 *   $paymentRefValue     (default: '')
 *   $paidInFullHandler   (default: '')
 */
use AMH\Security;

$amtName   = $paymentAmountName ?? 'paid_amount';
$amtId     = $paymentAmountId ?? 'paid_amount';
$amtLabel  = $paymentAmountLabel ?? 'Amount Paid Now (₹)';
$amtVal    = $paymentAmountValue ?? '';
$amtInput  = $paymentAmountOnInput ?? '';
$modeName  = $paymentModeName ?? 'payment_mode';
$modeId    = $paymentModeId ?? 'payment_mode';
$modeVal   = $paymentModeValue ?? 'CASH';
$refName   = $paymentRefName ?? 'transaction_ref';
$refId     = $paymentRefId ?? 'transaction_ref';
$refVal    = $paymentRefValue ?? '';
$fullClick = $paidInFullHandler ?? '';
?>
<div class="grid grid-cols-3" style="gap: 12px; align-items: end;">
    <div>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
            <label for="<?= Security::e($amtId) ?>" style="font-weight: 600; font-size: 0.82rem; margin: 0;">
                <?= Security::e($amtLabel) ?>
            </label>
            <?php if ($fullClick !== ''): ?>
                <button type="button" class="btn btn-outline btn-sm" onclick="<?= Security::e($fullClick) ?>" style="padding: 1px 7px; font-size: 0.72rem;">
                    Paid in Full
                </button>
            <?php endif; ?>
        </div>
        <input type="number" step="0.01" min="0"
               name="<?= Security::e($amtName) ?>" id="<?= Security::e($amtId) ?>"
               class="form-control" value="<?= Security::e((string)$amtVal) ?>"
               placeholder="0.00" style="width: 100%; font-family: var(--font-mono); font-weight: 700;"
               <?= $amtInput !== '' ? 'oninput="' . Security::e($amtInput) . '"' : '' ?>>
    </div>
    <div>
        <label for="<?= Security::e($modeId) ?>" style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 0.82rem;">
            Payment Mode
        </label>
        <select name="<?= Security::e($modeName) ?>" id="<?= Security::e($modeId) ?>" class="form-control" style="width: 100%;">
            <option value="CASH" <?= $modeVal === 'CASH' ? 'selected' : '' ?>>Cash Drawer</option>
            <option value="UPI" <?= $modeVal === 'UPI' ? 'selected' : '' ?>>UPI / QR</option>
            <option value="CARD" <?= $modeVal === 'CARD' ? 'selected' : '' ?>>Card POS</option>
            <option value="BANK_TRANSFER" <?= $modeVal === 'BANK_TRANSFER' ? 'selected' : '' ?>>Bank Transfer / IMPS</option>
        </select>
    </div>
    <div>
        <label for="<?= Security::e($refId) ?>" style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 0.82rem;">
            Reference / UTR (Optional)
        </label>
        <input type="text" name="<?= Security::e($refName) ?>" id="<?= Security::e($refId) ?>"
               class="form-control" value="<?= Security::e((string)$refVal) ?>"
               placeholder="UPI / Ref / Cheque #" style="width: 100%;">
    </div>
</div>
