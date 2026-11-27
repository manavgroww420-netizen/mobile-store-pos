<?php
/**
 * New Mobile Intake Form View
 * File: views/phones/create_new.php
 */
use AMH\Security;
?>

<div class="page-header" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; gap: 12px;">
        <a href="/phones" class="btn btn-outline btn-sm">&larr; Back to Mobiles</a>
        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--text-main); margin: 0;">
            <?= Security::e($pageTitle) ?>
        </h1>
    </div>
    <p style="color: var(--text-muted); font-size: 0.875rem; margin-top: 6px;">
        Receive brand-new serialized mobile phones into inventory with dual IMEI tracking and Luhn validation.
    </p>
</div>

<div class="card" style="max-width: 840px;">
    <div class="card-header" style="background: #fff;">
        <div class="card-title">
            <span>&#128241;</span> Brand-New Mobile Device Specifications
        </div>
    </div>
    <div class="card-body">
        <form method="POST" action="/phones/create-new" id="newPhoneForm">
            <?= Security::csrfField() ?>

            <!-- Product Catalog Linkage -->
            <div style="margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label style="font-weight: 600; font-size: 0.875rem; margin: 0;">
                        Mobile Brand &amp; Model (Catalog) <span style="color: var(--danger);">*</span>
                    </label>
                    <button type="button" class="btn btn-outline btn-sm" onclick="AMH.openQuickProductModal({select: '#product_id', itemType: 'SERIALIZED_PHONE'})" style="padding: 2px 10px; font-size: 0.78rem;">
                        + Quick Model
                    </button>
                </div>
                <?php if (empty($products)): ?>
                    <div class="alert alert-warning" style="margin-bottom: 12px; font-size: 0.875rem;">
                        <strong>No Serialized Phone Models Found!</strong> Please use <em>+ Quick Model</em> above or add a model in the <a href="/products/create" style="font-weight: 700; color: var(--primary);">Product Catalog</a>.
                    </div>
                <?php endif; ?>
                <select name="product_id" id="product_id" class="form-control" required style="width: 100%;" onchange="autoFillPrice(this)">
                    <option value="">-- Select Phone Model from Catalog --</option>
                    <?php foreach ($products as $prod): ?>
                        <option value="<?= (int)$prod['id'] ?>" 
                                data-default-price="<?= Security::e((string)($prod['default_sale_price'] ?? '')) ?>"
                                <?= (isset($formData['product_id']) && (int)$formData['product_id'] === (int)$prod['id']) ? 'selected' : '' ?>>
                            <?= Security::e($prod['brand']) ?> <?= Security::e($prod['model_name']) ?>
                            <?= !empty($prod['variant_name']) ? '(' . Security::e($prod['variant_name']) . ')' : '' ?>
                            <?php if ($prod['default_sale_price'] !== null): ?>
                                (MRP: ₹<?= number_format((float)$prod['default_sale_price'], 2) ?>)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Hardware IMEI Registry (Single or Batch) -->
            <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;">
                    <h3 style="font-size: 0.95rem; font-weight: 700; margin: 0; color: var(--text-main);">
                        <span>&#128269;</span> IMEI Transceivers (Strict 15-Digit Luhn Validation)
                    </h3>
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.8rem; font-weight: 600; cursor: pointer; margin: 0;">
                        <input type="checkbox" id="batchToggle" onchange="toggleBatchMode()" <?= !empty($formData['batch_imeis']) ? 'checked' : '' ?>>
                        <span>Batch Intake (Multiple IMEIs)</span>
                    </label>
                </div>

                <div id="singleImeiBlock">
                    <div class="grid grid-cols-2" style="gap: 16px;">
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                <label style="font-weight: 600; font-size: 0.85rem; margin: 0;">
                                    IMEI 1 <span style="color: var(--danger);">*</span>
                                </label>
                                <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('imei_1').focus()" style="padding: 1px 7px; font-size: 0.72rem;">Scan</button>
                            </div>
                            <input type="text" name="imei_1" id="imei_1" class="form-control" 
                                   value="<?= Security::e($formData['imei_1'] ?? '') ?>" 
                                   maxlength="15" required placeholder="e.g. 861234567890123" 
                                   style="width: 100%; font-family: var(--font-mono); font-weight: 600;"
                                   oninput="validateImeiInput(this, 'imei1_status')">
                            <div id="imei1_status" style="font-size: 0.76rem; margin-top: 4px; font-weight: 600;"></div>
                        </div>

                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                                IMEI 2 <span style="color: var(--text-muted); font-size: 0.78rem;">(Optional for dual-SIM)</span>
                            </label>
                            <input type="text" name="imei_2" id="imei_2" class="form-control" 
                                   value="<?= Security::e($formData['imei_2'] ?? '') ?>" 
                                   maxlength="15" placeholder="e.g. 861234567890124" 
                                   style="width: 100%; font-family: var(--font-mono); font-weight: 600;"
                                   oninput="validateImeiInput(this, 'imei2_status')">
                            <div id="imei2_status" style="font-size: 0.76rem; margin-top: 4px; font-weight: 600;"></div>
                        </div>
                    </div>

                    <div style="margin-top: 14px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Serial Number (S/N) <span style="color: var(--text-muted); font-size: 0.78rem;">(Optional manufacturer serial)</span>
                        </label>
                        <input type="text" name="serial_number" class="form-control" 
                               value="<?= Security::e($formData['serial_number'] ?? '') ?>" 
                               maxlength="50" placeholder="e.g. F2LXM0ABC123" 
                               style="width: 100%; font-family: var(--font-mono);">
                    </div>
                </div>

                <div id="batchImeiBlock" style="display: none;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Paste or Scan Multiple IMEI 1s (One per line or comma-separated) <span style="color: var(--danger);">*</span>
                    </label>
                    <textarea name="batch_imeis" id="batch_imeis" class="form-control" rows="4"
                              placeholder="861234567890123&#10;861234567890124"
                              style="width: 100%; font-family: var(--font-mono);"><?= Security::e($formData['batch_imeis'] ?? '') ?></textarea>
                    <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                        All units in batch share the selected model, specs, purchase cost, and supplier.
                    </div>
                </div>
            </div>

            <!-- Phone Variants / Specs -->
            <div class="grid grid-cols-3" style="gap: 16px; margin-bottom: 20px;">
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Color Variant
                    </label>
                    <input type="text" name="color" class="form-control" 
                           value="<?= Security::e($formData['color'] ?? '') ?>" 
                           placeholder="e.g. Titanium Black, Blue" style="width: 100%;">
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        RAM
                    </label>
                    <input type="text" name="ram" class="form-control" 
                           value="<?= Security::e($formData['ram'] ?? '') ?>" 
                           placeholder="e.g. 6 GB, 8 GB, 12 GB" style="width: 100%;">
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Internal Storage
                    </label>
                    <input type="text" name="storage" class="form-control" 
                           value="<?= Security::e($formData['storage'] ?? '') ?>" 
                           placeholder="e.g. 128 GB, 256 GB" style="width: 100%;">
                </div>
            </div>

            <!-- Commercial Procurement & Financials -->
            <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 24px;">
                <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 14px; color: var(--text-main);">
                    <span>&#128176;</span> Financial &amp; Procurement Details
                </h3>

                <div class="grid grid-cols-3" style="gap: 16px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Intake / Invoice Date <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="date" name="purchase_date" class="form-control" 
                               value="<?= Security::e($formData['purchase_date'] ?? date('Y-m-d')) ?>" 
                               required style="width: 100%;">
                    </div>

                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Wholesale Purchase Cost (₹) <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="number" step="0.01" min="0" name="purchase_cost" id="purchase_cost" class="form-control" 
                               value="<?= Security::e($formData['purchase_cost'] ?? '') ?>" 
                               required placeholder="0.00" style="width: 100%; font-weight: 700; font-family: var(--font-mono);">
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                            Shop's net acquisition cost basis.
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Expected Counter Sale Price (₹)
                        </label>
                        <input type="number" step="0.01" min="0" name="expected_sale_price" id="expected_sale_price" class="form-control" 
                               value="<?= Security::e($formData['expected_sale_price'] ?? '') ?>" 
                               placeholder="0.00" style="width: 100%; font-family: var(--font-mono);">
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                            Default counter selling target.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Optional Supplier & Purchase Linkage -->
            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 24px;">
                <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 10px; color: var(--text-main);">
                    <span>&#127970;</span> Supplier &amp; Payable Linkage (Optional)
                </h3>
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Supplier / Vendor <span style="font-weight: 400; color: var(--text-muted);">(Leave blank for Stock-Only intake)</span>
                    </label>
                    <select name="vendor_id" id="vendor_id" class="form-control" style="width: 100%;" onchange="toggleNewPhonePay()">
                        <option value="">-- Stock Only (No Purchase / Payable Entry) --</option>
                        <?php foreach ($vendors ?? [] as $v): ?>
                            <?php $vLbl = !empty($v['business_name']) ? $v['business_name'] . ' (' . $v['display_name'] . ')' : $v['display_name']; ?>
                            <option value="<?= (int)$v['id'] ?>" <?= ((string)($formData['vendor_id'] ?? '') === (string)$v['id']) ? 'selected' : '' ?>>
                                <?= Security::e($vLbl) ?><?= !empty($v['phone']) ? ' — ' . Security::e($v['phone']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="newPhonePayOpts" style="display: none; padding-top: 10px; border-top: 1px dashed var(--border-color);">
                    <div style="display: flex; gap: 16px; margin-bottom: 10px; font-size: 0.85rem;">
                        <label style="cursor: pointer;"><input type="radio" name="payment_option" value="PAY_LATER" <?= (($formData['payment_option'] ?? 'PAY_LATER') === 'PAY_LATER') ? 'checked' : '' ?>> Add to Vendor Payable (Pay Later)</label>
                        <label style="cursor: pointer;"><input type="radio" name="payment_option" value="PAID_NOW" <?= (($formData['payment_option'] ?? '') === 'PAID_NOW') ? 'checked' : '' ?>> Paid in Full Now</label>
                    </div>
                    <div class="grid grid-cols-2" style="gap: 12px;">
                        <div>
                            <label style="font-size: 0.82rem; font-weight: 600; display: block; margin-bottom: 4px;">Payment Mode</label>
                            <select name="payment_mode" class="form-control" style="width: 100%;">
                                <option value="BANK_TRANSFER">Bank Transfer / IMPS</option>
                                <option value="CASH">Cash Drawer</option>
                                <option value="UPI">UPI / QR</option>
                                <option value="CARD">Card</option>
                            </select>
                        </div>
                        <div>
                            <label style="font-size: 0.82rem; font-weight: 600; display: block; margin-bottom: 4px;">Reference / UTR</label>
                            <input type="text" name="transaction_ref" class="form-control" placeholder="Optional UTR / Bill #" style="width: 100%;">
                        </div>
                    </div>
                </div>
            </div>

            <div style="display: flex; gap: 12px; align-items: center;">
                <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-size: 0.95rem;">
                    <span>&#10003;</span> Receive New Mobile Into Stock
                </button>
                <a href="/phones" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
// Standard Luhn verification algorithm in pure Vanilla JS
function checkLuhn(str) {
    if (!/^[0-9]{15}$/.test(str)) return false;
    let sum = 0;
    let parity = str.length % 2;
    for (let i = 0; i < str.length; i++) {
        let digit = parseInt(str.charAt(i), 10);
        if (i % 2 === parity) {
            digit *= 2;
            if (digit > 9) digit -= 9;
        }
        sum += digit;
    }
    return (sum % 10 === 0);
}

function validateImeiInput(input, statusId) {
    const val = input.value.trim();
    const statusEl = document.getElementById(statusId);
    if (!val) {
        statusEl.innerHTML = '';
        input.style.borderColor = 'var(--border-color)';
        return;
    }

    if (val.length < 15) {
        statusEl.innerHTML = `<span style="color: #64748b;">${val.length}/15 digits entered</span>`;
        input.style.borderColor = 'var(--border-color)';
    } else if (val.length === 15) {
        if (checkLuhn(val)) {
            statusEl.innerHTML = '<span style="color: #059669;">&#10003; Valid 15-digit Luhn check</span>';
            input.style.borderColor = '#059669';
        } else {
            statusEl.innerHTML = '<span style="color: #dc2626;">&#10007; Invalid 15th Luhn check digit</span>';
            input.style.borderColor = '#dc2626';
        }
    } else {
        statusEl.innerHTML = '<span style="color: #dc2626;">&#10007; Exceeds 15 digits</span>';
        input.style.borderColor = '#dc2626';
    }
}

function autoFillPrice(selectEl) {
    const opt = selectEl.options[selectEl.selectedIndex];
    const defaultPrice = opt.getAttribute('data-default-price');
    const priceInput = document.getElementById('expected_sale_price');
    if (defaultPrice && !priceInput.value) {
        priceInput.value = defaultPrice;
    }
}

function toggleBatchMode() {
    const isBatch = document.getElementById('batchToggle').checked;
    document.getElementById('singleImeiBlock').style.display = isBatch ? 'none' : 'block';
    document.getElementById('batchImeiBlock').style.display = isBatch ? 'block' : 'none';
    const im1 = document.getElementById('imei_1');
    const bEl = document.getElementById('batch_imeis');
    if (im1) im1.required = !isBatch;
    if (bEl) bEl.required = isBatch;
}

function toggleNewPhonePay() {
    const vSel = document.getElementById('vendor_id');
    const box = document.getElementById('newPhonePayOpts');
    if (vSel && box) {
        box.style.display = vSel.value ? 'block' : 'none';
    }
}

// Initial trigger if values pre-populated
document.addEventListener('DOMContentLoaded', () => {
    const im1 = document.getElementById('imei_1');
    const im2 = document.getElementById('imei_2');
    if (im1 && im1.value) validateImeiInput(im1, 'imei1_status');
    if (im2 && im2.value) validateImeiInput(im2, 'imei2_status');
    toggleBatchMode();
    toggleNewPhonePay();
    if (window.AMH && typeof window.AMH.initPartyPicker === 'function') {
        window.AMH.initPartyPicker({ select: '#vendor_id', role: 'supplier', placeholder: 'Search supplier / vendor...' });
    }
});
</script>
