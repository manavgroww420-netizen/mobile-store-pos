<?php
/**
 * Second-Hand Mobile Intake Form View
 * File: views/phones/create_used.php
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
        Buy back used and second-hand mobile devices from walk-in customers with mandatory seller identification and AES-256-GCM Aadhaar protection.
    </p>
</div>

<div class="card" style="max-width: 880px;">
    <div class="card-header" style="background: #fff;">
        <div class="card-title">
            <span>&#128260;</span> Customer Buyback &amp; Second-Hand Mobile Registration
        </div>
    </div>
    <div class="card-body">
        <form method="POST" action="/phones/create-used" id="usedPhoneForm" enctype="multipart/form-data">
            <?= Security::csrfField() ?>

            <!-- Catalog Model Selection -->
            <div style="margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label style="font-weight: 600; font-size: 0.875rem; margin: 0;">
                        Mobile Brand &amp; Model (Catalog) <span style="color: var(--danger);">*</span>
                    </label>
                    <button type="button" class="btn btn-outline btn-sm" onclick="AMH.openQuickProductModal({select: '#product_id', itemType: 'SERIALIZED_PHONE'})" style="padding: 2px 10px; font-size: 0.78rem;">
                        + Quick Model
                    </button>
                </div>
                <select name="product_id" id="product_id" class="form-control" required style="width: 100%;" onchange="autoFillUsedPrice(this)">
                    <option value="">-- Select Phone Model from Catalog --</option>
                    <?php foreach ($products as $prod): ?>
                        <option value="<?= (int)$prod['id'] ?>" 
                                data-sale-price="<?= Security::e((string)($prod['default_sale_price'] ?? '')) ?>"
                                <?= (isset($formData['product_id']) && (int)$formData['product_id'] === (int)$prod['id']) ? 'selected' : '' ?>>
                            <?= Security::e($prod['brand']) ?> <?= Security::e($prod['model_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Seller Source Toggle & Identification Section -->
            <?php
                $boughtFromVal = $formData['bought_from'] ?? 'CUSTOMER';
                $selectedPartyIdVal = (string)($formData['seller_party_id'] ?? '');
                $kycVendorRequired = !empty($kycRequiredForVendors);
            ?>
            <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius-md); padding: 18px; margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                    <h3 style="font-size: 0.95rem; font-weight: 700; margin: 0; color: #92400e; display: flex; align-items: center; gap: 8px;">
                        <span>&#128100;</span> Seller Source &amp; Identification Records
                    </h3>
                    <div style="display: inline-flex; background: #fef3c7; border: 1px solid #f59e0b; border-radius: 6px; padding: 3px; gap: 4px;">
                        <label style="cursor: pointer; padding: 4px 12px; border-radius: 4px; font-size: 0.8rem; font-weight: 700; margin: 0;" id="toggleCustomerLbl">
                            <input type="radio" name="bought_from" value="CUSTOMER" <?= $boughtFromVal === 'CUSTOMER' ? 'checked' : '' ?> onchange="onBoughtFromChange()" style="margin-right: 4px;">
                            Customer
                        </label>
                        <label style="cursor: pointer; padding: 4px 12px; border-radius: 4px; font-size: 0.8rem; font-weight: 700; margin: 0;" id="toggleVendorLbl">
                            <input type="radio" name="bought_from" value="VENDOR" <?= $boughtFromVal === 'VENDOR' ? 'checked' : '' ?> onchange="onBoughtFromChange()" style="margin-right: 4px;">
                            Vendor / Dealer
                        </label>
                    </div>
                </div>
                <p style="font-size: 0.78rem; color: #78350f; margin-bottom: 14px;" id="kycRuleNotice">
                    Mandatory for walk-in customers. Full Aadhaar numbers are encrypted using AES-256-GCM and masked (XXXXXXXX1234).
                </p>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem; color: #78350f;">
                        Existing Saved Party / Vendor <span style="font-weight: 400;">(Optional — or enter new seller below)</span>
                    </label>
                    <select name="seller_party_id" id="seller_party_id" class="form-control" style="width: 100%;" onchange="onSellerPartyChange(this)">
                        <option value="">-- New Walk-In / One-Time Seller --</option>
                        <?php foreach ($parties ?? [] as $pt): ?>
                            <?php
                                $ptLabel = $pt['display_name'];
                                if (!empty($pt['business_name']) && $pt['business_name'] !== $pt['display_name']) {
                                    $ptLabel .= ' (' . $pt['business_name'] . ')';
                                }
                                if (!empty($pt['phone'])) {
                                    $ptLabel .= ' — ' . $pt['phone'];
                                }
                            ?>
                            <option value="<?= (int)$pt['id'] ?>"
                                    data-name="<?= Security::e($pt['display_name']) ?>"
                                    data-phone="<?= Security::e($pt['phone'] ?? '') ?>"
                                    data-business="<?= Security::e($pt['business_name'] ?? '') ?>"
                                    data-has-kyc="<?= (int)($pt['has_saved_kyc'] ?? 0) ?>"
                                    data-is-supplier="<?= (int)($pt['is_supplier'] ?? 0) ?>"
                                    <?= $selectedPartyIdVal === (string)$pt['id'] ? 'selected' : '' ?>>
                                <?= Security::e($ptLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="reuseKycBox" style="display: none; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; padding: 10px 12px; margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; font-size: 0.85rem; color: #065f46; margin: 0;">
                        <input type="checkbox" name="reuse_saved_kyc" id="reuse_saved_kyc" value="1"
                               <?= (($formData['reuse_saved_kyc'] ?? '0') === '1') ? 'checked' : '' ?>
                               onchange="toggleReuseKyc()">
                        <span>Reuse saved KYC / ID on file (encrypted Aadhaar &amp; photos copied securely)</span>
                    </label>
                </div>

                <div class="grid grid-cols-2" style="gap: 16px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem; color: #78350f;">
                            Seller Full Name <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="text" name="seller_name" id="seller_name" class="form-control" 
                               value="<?= Security::e($formData['seller_name'] ?? '') ?>" 
                               maxlength="100" required placeholder="Full legal name of seller" style="width: 100%;">
                    </div>

                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem; color: #78350f;">
                            Seller Phone Number <span id="sellerPhoneReq" style="color: var(--danger);">*</span>
                        </label>
                        <input type="text" name="seller_phone" id="seller_phone" class="form-control" 
                               value="<?= Security::e($formData['seller_phone'] ?? '') ?>" 
                               maxlength="15" required placeholder="10-digit mobile number" style="width: 100%;">
                    </div>
                </div>

                <div class="grid grid-cols-2" style="gap: 16px;" id="kycInputsGrid">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem; color: #78350f;">
                            ID Document Type <span class="kyc-req-star" style="color: var(--danger);">*</span>
                        </label>
                        <select name="seller_id_type" id="seller_id_type" class="form-control" style="width: 100%;" onchange="updateIdHelpText(this)">
                            <option value="AADHAAR" <?= (($formData['seller_id_type'] ?? 'AADHAAR') === 'AADHAAR') ? 'selected' : '' ?>>Aadhaar Card (12 Digits)</option>
                            <option value="VOTER_ID" <?= (($formData['seller_id_type'] ?? '') === 'VOTER_ID') ? 'selected' : '' ?>>Voter ID Card</option>
                            <option value="PAN" <?= (($formData['seller_id_type'] ?? '') === 'PAN') ? 'selected' : '' ?>>PAN Card</option>
                            <option value="DRIVING_LICENSE" <?= (($formData['seller_id_type'] ?? '') === 'DRIVING_LICENSE') ? 'selected' : '' ?>>Driving License</option>
                            <option value="OTHER" <?= (($formData['seller_id_type'] ?? '') === 'OTHER') ? 'selected' : '' ?>>Other Official ID</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem; color: #78350f;" id="idNumberLabel">
                            Aadhaar Number (12 Digits) <span class="kyc-req-star" style="color: var(--danger);">*</span>
                        </label>
                        <input type="text" name="seller_id_number" id="seller_id_number" class="form-control" 
                               required placeholder="e.g. 1234 5678 9012" style="width: 100%; font-family: var(--font-mono);">
                        <div id="idHelpText" style="font-size: 0.75rem; color: #92400e; margin-top: 4px;">
                            Encrypted with AES-256-GCM. Masked in UI views.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hardware IMEI Registry -->
            <div style="background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 20px;">
                <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 14px; color: var(--text-main);">
                    <span>&#128269;</span> Physical Hardware IMEI Registry
                </h3>

                <div class="grid grid-cols-2" style="gap: 16px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            IMEI 1 <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="text" name="imei_1" id="imei_1" class="form-control" 
                               value="<?= Security::e($formData['imei_1'] ?? '') ?>" 
                               maxlength="15" required placeholder="15-digit numeric IMEI" 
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
                               maxlength="15" placeholder="15-digit numeric IMEI" 
                               style="width: 100%; font-family: var(--font-mono); font-weight: 600;"
                               oninput="validateImeiInput(this, 'imei2_status')">
                        <div id="imei2_status" style="font-size: 0.76rem; margin-top: 4px; font-weight: 600;"></div>
                    </div>
                </div>

                <div style="margin-top: 14px;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Serial Number (S/N) <span style="color: var(--text-muted); font-size: 0.78rem;">(Optional)</span>
                    </label>
                    <input type="text" name="serial_number" class="form-control" 
                           value="<?= Security::e($formData['serial_number'] ?? '') ?>" 
                           maxlength="50" placeholder="e.g. Serial on device or box" 
                           style="width: 100%; font-family: var(--font-mono);">
                </div>
            </div>

            <!-- Device Physical Condition Assessment -->
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.875rem;">
                    Device Physical Assessment &amp; Cosmetic Condition <span style="color: var(--danger);">*</span>
                </label>
                <textarea name="device_condition" class="form-control" rows="3" required 
                          placeholder="e.g. Minor scratches on back glass, original display intact with no touch issues, battery health 86%, includes original box and bill." 
                          style="width: 100%; resize: vertical;"><?= Security::e($formData['device_condition'] ?? '') ?></textarea>
                <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                    Include observations on screen condition, body scratches, battery health, accessories included, and camera working state.
                </div>
            </div>

            <!-- Specifications & Hardware Variants -->
            <div class="grid grid-cols-3" style="gap: 16px; margin-bottom: 20px;">
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Color Variant
                    </label>
                    <input type="text" name="color" class="form-control" 
                           value="<?= Security::e($formData['color'] ?? '') ?>" 
                           placeholder="e.g. Midnight Black, Silver" style="width: 100%;">
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        RAM
                    </label>
                    <input type="text" name="ram" class="form-control" 
                           value="<?= Security::e($formData['ram'] ?? '') ?>" 
                           placeholder="e.g. 6 GB, 8 GB" style="width: 100%;">
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                        Storage
                    </label>
                    <input type="text" name="storage" class="form-control" 
                           value="<?= Security::e($formData['storage'] ?? '') ?>" 
                           placeholder="e.g. 128 GB, 256 GB" style="width: 100%;">
                </div>
            </div>

            <!-- Purchase Financials -->
            <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 24px;">
                <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 14px; color: var(--text-main);">
                    <span>&#128176;</span> Buyback Price &amp; Resale Target
                </h3>

                <div class="grid grid-cols-3" style="gap: 16px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Purchase Date <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="date" name="purchase_date" class="form-control" 
                               value="<?= Security::e($formData['purchase_date'] ?? date('Y-m-d')) ?>" 
                               required style="width: 100%;">
                    </div>

                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Buyback Price Paid / Agreed (₹) <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="number" step="0.01" min="0" name="purchase_cost" id="purchase_cost" class="form-control" 
                               value="<?= Security::e($formData['purchase_cost'] ?? '') ?>" 
                               required placeholder="0.00" style="width: 100%; font-weight: 700; font-family: var(--font-mono);"
                               oninput="syncUsedPaidAmount()">
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                            Total agreed buyback price.
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Target Resale Price (₹)
                        </label>
                        <input type="number" step="0.01" min="0" name="expected_sale_price" class="form-control" 
                               value="<?= Security::e($formData['expected_sale_price'] ?? '') ?>" 
                               placeholder="0.00" style="width: 100%; font-family: var(--font-mono);">
                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                            Estimated resale value after refurbishment.
                        </div>
                    </div>
                </div>

                <!-- Payment Settlement Options -->
                <?php
                    $payOpt = $formData['payment_option'] ?? 'PAID_NOW';
                    $payMode = $formData['payment_mode'] ?? 'CASH';
                ?>
                <div style="margin-top: 16px; padding-top: 14px; border-top: 1px dashed var(--border-color);">
                    <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 12px;">
                        <span style="font-weight: 700; font-size: 0.85rem; color: var(--text-main);">Payment Status:</span>
                        <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600; font-size: 0.85rem; margin: 0;">
                            <input type="radio" name="payment_option" value="PAID_NOW" <?= $payOpt === 'PAID_NOW' ? 'checked' : '' ?> onchange="onPaymentOptionChange()">
                            Paid Now (Instant Settlement)
                        </label>
                        <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600; font-size: 0.85rem; margin: 0;">
                            <input type="radio" name="payment_option" value="PAY_LATER" <?= $payOpt === 'PAY_LATER' ? 'checked' : '' ?> onchange="onPaymentOptionChange()">
                            Pay Later (Add to Vendor / Party Payable)
                        </label>
                    </div>
                    <div class="grid grid-cols-3" style="gap: 12px;" id="paymentDetailsGrid">
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 0.82rem;">Amount Paid Now (₹)</label>
                            <input type="number" step="0.01" min="0" name="paid_amount" id="paid_amount" class="form-control"
                                   value="<?= Security::e($formData['paid_amount'] ?? '') ?>"
                                   placeholder="Full buyback price" style="width: 100%; font-family: var(--font-mono);">
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 0.82rem;">Payment Mode</label>
                            <select name="payment_mode" id="payment_mode" class="form-control" style="width: 100%;">
                                <option value="CASH" <?= $payMode === 'CASH' ? 'selected' : '' ?>>Cash Drawer</option>
                                <option value="UPI" <?= $payMode === 'UPI' ? 'selected' : '' ?>>UPI / QR</option>
                                <option value="BANK_TRANSFER" <?= $payMode === 'BANK_TRANSFER' ? 'selected' : '' ?>>Bank Transfer / IMPS</option>
                                <option value="CARD" <?= $payMode === 'CARD' ? 'selected' : '' ?>>Card</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 0.82rem;">Reference / UTR (Optional)</label>
                            <input type="text" name="transaction_ref" id="transaction_ref" class="form-control"
                                   value="<?= Security::e($formData['transaction_ref'] ?? '') ?>"
                                   placeholder="UPI / Cheque / Ref #" style="width: 100%;">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Aadhaar Card Front & Back Photo KYC -->
            <div id="kycPhotoSection" style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 24px;">
                <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 12px; color: var(--text-main);">
                    <span>&#128247;</span> Aadhaar / ID Card Photo Upload (Front &amp; Back)
                </h3>
                <div class="grid grid-cols-2" style="gap: 16px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Aadhaar Front Photo
                        </label>
                        <input type="file" name="aadhaar_front_photo" id="aadhaar_front_photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="form-control" onchange="previewKyc(this, 'prev-front')">
                        <img id="prev-front" style="display: none; margin-top: 8px; max-height: 120px; border-radius: 6px; border: 1px solid #cbd5e1;">
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">
                            Aadhaar Back Photo
                        </label>
                        <input type="file" name="aadhaar_back_photo" id="aadhaar_back_photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="form-control" onchange="previewKyc(this, 'prev-back')">
                        <img id="prev-back" style="display: none; margin-top: 8px; max-height: 120px; border-radius: 6px; border: 1px solid #cbd5e1;">
                    </div>
                </div>
                <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 6px;">
                    Stored privately outside the web root (JPEG/PNG/WEBP, max 5MB each). Only authorized staff can view.
                </div>
            </div>

            <div style="display: flex; gap: 12px; align-items: center;">
                <button type="submit" class="btn btn-secondary" style="padding: 10px 24px; font-size: 0.95rem;">
                    <span>&#10003;</span> Purchase &amp; Register Second-Hand Mobile
                </button>
                <a href="/phones" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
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

function updateIdHelpText(selectEl) {
    const val = selectEl.value;
    const label = document.getElementById('idNumberLabel');
    const help = document.getElementById('idHelpText');
    const input = document.getElementById('seller_id_number');

    if (val === 'AADHAAR') {
        label.innerHTML = 'Aadhaar Number (12 Digits) <span style="color: var(--danger);">*</span>';
        help.textContent = 'Encrypted with AES-256-GCM. Masked in UI views.';
        input.placeholder = 'e.g. 1234 5678 9012';
    } else {
        label.innerHTML = val.replace('_', ' ') + ' Number <span style="color: var(--danger);">*</span>';
        help.textContent = 'Stored securely for KYC records.';
        input.placeholder = 'Enter identification document number';
    }
}

const KYC_REQUIRED_FOR_VENDORS = <?= $kycVendorRequired ? 'true' : 'false' ?>;

function refreshKycRequirementUI() {
    const partySel = document.getElementById('seller_party_id');
    const opt = partySel && partySel.selectedIndex >= 0 ? partySel.options[partySel.selectedIndex] : null;
    const hasBusiness = opt && opt.value && (opt.getAttribute('data-business') || '').trim() !== '';
    const hasSavedKyc = opt && opt.value && opt.getAttribute('data-has-kyc') === '1';

    const reuseBox = document.getElementById('reuseKycBox');
    const reuseChk = document.getElementById('reuse_saved_kyc');
    if (reuseBox && reuseChk) {
        reuseBox.style.display = hasSavedKyc ? 'block' : 'none';
        if (!hasSavedKyc) reuseChk.checked = false;
    }

    const kycMandatory = !hasBusiness || KYC_REQUIRED_FOR_VENDORS;
    const reusing = reuseChk && reuseChk.checked;
    const idInput = document.getElementById('seller_id_number');
    const kycGrid = document.getElementById('kycInputsGrid');
    const photoSec = document.getElementById('kycPhotoSection');
    const notice = document.getElementById('kycRuleNotice');

    document.querySelectorAll('.kyc-req-star').forEach(el => {
        el.style.display = (kycMandatory && !reusing) ? 'inline' : 'none';
    });

    if (idInput) {
        idInput.required = (kycMandatory && !reusing);
    }
    if (kycGrid) {
        kycGrid.style.opacity = reusing ? '0.5' : '1';
    }
    if (photoSec) {
        photoSec.style.opacity = reusing ? '0.6' : '1';
    }
    if (notice) {
        if (reusing) {
            notice.textContent = 'Using saved encrypted KYC & photos on file for this seller.';
        } else if (!kycMandatory) {
            notice.textContent = 'KYC is optional for registered vendors/dealers (setting: Vendor KYC Optional).';
        } else {
            notice.textContent = 'Mandatory for walk-in customers. Full Aadhaar numbers are encrypted using AES-256-GCM and masked (XXXXXXXX1234).';
        }
    }
}

function onBoughtFromChange() {
    const boughtFrom = document.querySelector('input[name="bought_from"]:checked')?.value || 'CUSTOMER';
    const custLbl = document.getElementById('toggleCustomerLbl');
    const vendLbl = document.getElementById('toggleVendorLbl');
    if (custLbl && vendLbl) {
        custLbl.style.background = boughtFrom === 'CUSTOMER' ? '#ffffff' : 'transparent';
        vendLbl.style.background = boughtFrom === 'VENDOR' ? '#ffffff' : 'transparent';
    }
    refreshKycRequirementUI();
}

function onSellerPartyChange(sel) {
    const opt = sel.options[sel.selectedIndex];
    const nameEl = document.getElementById('seller_name');
    const phoneEl = document.getElementById('seller_phone');
    if (opt && opt.value) {
        if (nameEl) nameEl.value = opt.getAttribute('data-name') || '';
        if (phoneEl) phoneEl.value = opt.getAttribute('data-phone') || '';
        const hasBusiness = (opt.getAttribute('data-business') || '').trim() !== '';
        const targetRadio = document.querySelector(`input[name="bought_from"][value="${hasBusiness ? 'VENDOR' : 'CUSTOMER'}"]`);
        if (targetRadio) targetRadio.checked = true;
    }
    onBoughtFromChange();
}

function toggleReuseKyc() {
    refreshKycRequirementUI();
}

function onPaymentOptionChange() {
    const opt = document.querySelector('input[name="payment_option"]:checked')?.value || 'PAID_NOW';
    const grid = document.getElementById('paymentDetailsGrid');
    const paidEl = document.getElementById('paid_amount');
    if (grid) {
        grid.style.display = (opt === 'PAY_LATER') ? 'none' : 'grid';
    }
    if (paidEl && opt === 'PAY_LATER') {
        paidEl.value = '0.00';
    } else if (paidEl && opt === 'PAID_NOW' && !paidEl.value) {
        syncUsedPaidAmount();
    }
}

function syncUsedPaidAmount() {
    const opt = document.querySelector('input[name="payment_option"]:checked')?.value || 'PAID_NOW';
    const costEl = document.getElementById('purchase_cost');
    const paidEl = document.getElementById('paid_amount');
    if (opt === 'PAID_NOW' && costEl && paidEl && (!paidEl.dataset.edited || paidEl.value === '')) {
        paidEl.value = costEl.value;
    }
}

function autoFillUsedPrice(sel) {
    const opt = sel.options[sel.selectedIndex];
    const p = opt ? (opt.getAttribute('data-sale-price') || opt.getAttribute('data-default-price')) : '';
    const target = document.querySelector('input[name="expected_sale_price"]');
    if (p && target && !target.value) target.value = p;
}

document.addEventListener('DOMContentLoaded', () => {
    const im1 = document.getElementById('imei_1');
    const im2 = document.getElementById('imei_2');
    if (im1 && im1.value) validateImeiInput(im1, 'imei1_status');
    if (im2 && im2.value) validateImeiInput(im2, 'imei2_status');
    const paidEl = document.getElementById('paid_amount');
    if (paidEl) {
        paidEl.addEventListener('input', () => { paidEl.dataset.edited = '1'; });
    }
    onBoughtFromChange();
    onPaymentOptionChange();
    if (window.AMH && typeof window.AMH.initPartyPicker === 'function') {
        window.AMH.initPartyPicker({ select: '#seller_party_id', placeholder: 'Search saved customer or vendor...' });
    }
});

function previewKyc(input, imgId) {
    const img = document.getElementById(imgId);
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            img.src = e.target.result;
            img.style.display = 'block';
        };
        reader.readAsDataURL(input.files[0]);
    } else {
        img.style.display = 'none';
    }
}
</script>
