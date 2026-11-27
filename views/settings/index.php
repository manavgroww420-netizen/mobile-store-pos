<?php
/**
 * Dynamic Store Settings & Customization View
 * File: views/settings/index.php
 */
use AMH\Security;
?>

<div class="page-header" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0;">&#9881; Store Settings &amp; Customization</h1>
        <p style="font-size: 0.875rem; color: var(--text-muted); margin: 4px 0 0 0;">
            Customize shop identity, owner auto-timeout, repair warranty options, product variations, and Bill Terms &amp; Conditions (TOC). Nothing is hardcoded.
        </p>
    </div>
</div>

<form method="POST" action="/settings">
    <?= Security::csrfField() ?>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 20px; margin-bottom: 24px;">
        <!-- 1. Shop Identity -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">&#127978; Shop Profile &amp; Branding</div>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600;">Shop / Business Name</label>
                    <input type="text" name="shop_name" class="form-control" value="<?= Security::e($settings['shop_name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600;">Tagline / Subtitle</label>
                    <input type="text" name="shop_tagline" class="form-control" value="<?= Security::e($settings['shop_tagline'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600;">Shop Address</label>
                    <textarea name="shop_address" rows="2" class="form-control"><?= Security::e($settings['shop_address'] ?? '') ?></textarea>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600;">Phone Number(s)</label>
                        <input type="text" name="shop_phone" class="form-control" value="<?= Security::e($settings['shop_phone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600;">Currency Symbol</label>
                        <input type="text" name="shop_currency_symbol" class="form-control" value="<?= Security::e($settings['shop_currency_symbol'] ?? '₹') ?>" maxlength="5">
                    </div>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 600;">Business Email</label>
                    <input type="email" name="shop_email" class="form-control" value="<?= Security::e($settings['shop_email'] ?? '') ?>">
                </div>
            </div>
        </div>

        <!-- 2. Security & Auto-Timeout -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">&#128274; Security &amp; Auto-Timeout Login</div>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600;">Owner Auto-Timeout (Minutes of Inactivity)</label>
                    <input type="number" name="owner_idle_timeout_minutes" min="0" max="1440" class="form-control" value="<?= (int)($settings['owner_idle_timeout_minutes'] ?? 15) ?>">
                    <small style="color: var(--text-muted);">Automatically logs out the Owner after this many idle minutes (e.g. 15). Set to 0 to disable.</small>
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600;">Staff Auto-Timeout (Minutes of Inactivity)</label>
                    <input type="number" name="staff_idle_timeout_minutes" min="0" max="1440" class="form-control" value="<?= (int)($settings['staff_idle_timeout_minutes'] ?? 0) ?>">
                    <small style="color: var(--text-muted);">Optional idle timeout for Staff accounts. Set to 0 to keep staff signed in during their shift.</small>
                </div>
                <hr style="margin: 16px 0; border-color: var(--border-color);">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600;">
                        <input type="checkbox" name="scanner_autofocus" value="1" <?= ($settings['scanner_autofocus'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <span>Auto-Focus Barcode / QR Scanner Input on Sales &amp; Purchases</span>
                    </label>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600;">
                        <input type="checkbox" name="kyc_required_for_vendors" value="1" <?= ($settings['kyc_required_for_vendors'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <span>Require KYC (Aadhaar/ID) When Buying Used Phones From Vendors/Dealers</span>
                    </label>
                    <small style="color: var(--text-muted);">Always mandatory for walk-in customers; optional for registered vendors unless checked.</small>
                </div>
            </div>
        </div>

        <!-- 3. Repair Warranties -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">&#128737; Customer Repair Warranty Options</div>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600;">Repairable Parts / Components (One per line)</label>
                    <textarea name="warranty_parts_text" rows="5" class="form-control" placeholder="Battery&#10;Motherboard&#10;Display"><?= Security::e($warrantyPartsText) ?></textarea>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" style="font-weight: 600; margin: 0;">Warranty Durations (Label &amp; Days)</label>
                        <button type="button" id="btn-add-duration" class="btn btn-outline btn-sm">+ Add Duration</button>
                    </div>
                    <div id="durations-container" style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($warrantyDurations as $d): ?>
                            <div class="duration-row" style="display: grid; grid-template-columns: 1fr 110px 40px; gap: 8px; align-items: center;">
                                <input type="text" name="dur_label[]" class="form-control" value="<?= Security::e((string)($d['label'] ?? '')) ?>" placeholder="e.g. 6 Months" required>
                                <input type="number" name="dur_days[]" class="form-control" value="<?= (int)($d['days'] ?? 0) ?>" min="0" placeholder="Days" title="Number of days">
                                <button type="button" class="btn btn-outline btn-sm btn-remove-dur" style="color: #dc2626;" title="Remove">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Catalog Variations -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">&#127991; Product Catalogue Variation Attributes</div>
            </div>
            <div class="card-body">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 600;">Variation Attribute Keys (One per line)</label>
                    <textarea name="variation_attrs_text" rows="8" class="form-control" placeholder="RAM&#10;Storage&#10;Color&#10;Wattage"><?= Security::e($variationAttrsText) ?></textarea>
                    <small style="color: var(--text-muted);">These attributes appear when creating products with variations (e.g., RAM, Storage, Color, Wattage, Length).</small>
                </div>
            </div>
        </div>
    </div>

    <!-- 5. Bills & Terms & Conditions (TOC) -->
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <div class="card-title">&#128220; Bills, Receipts &amp; Terms &amp; Conditions (TOC)</div>
        </div>
        <div class="card-body">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px;">
                <div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600;">Sales Bill Heading</label>
                        <input type="text" name="bill_sales_title" class="form-control" value="<?= Security::e($settings['bill_sales_title'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 600;">Sales Bill Terms &amp; Conditions (TOC)</label>
                        <textarea name="bill_sales_toc" rows="5" class="form-control"><?= Security::e($settings['bill_sales_toc'] ?? '') ?></textarea>
                    </div>
                </div>
                <div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600;">Repair Receipt Heading</label>
                        <input type="text" name="bill_repair_title" class="form-control" value="<?= Security::e($settings['bill_repair_title'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 600;">Repair Receipt Terms &amp; Conditions (TOC)</label>
                        <textarea name="bill_repair_toc" rows="5" class="form-control"><?= Security::e($settings['bill_repair_toc'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="form-group" style="margin-top: 16px; margin-bottom: 0;">
                <label class="form-label" style="font-weight: 600;">Receipt Footer Greeting</label>
                <input type="text" name="bill_footer_text" class="form-control" value="<?= Security::e($settings['bill_footer_text'] ?? '') ?>">
            </div>
        </div>
    </div>

    <div style="display: flex; justify-content: flex-end; gap: 12px;">
        <a href="/" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary" style="padding: 10px 28px; font-weight: 700;">
            &#128190; Save All Settings
        </button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('durations-container');
    document.getElementById('btn-add-duration').addEventListener('click', function() {
        const div = document.createElement('div');
        div.className = 'duration-row';
        div.style.cssText = 'display: grid; grid-template-columns: 1fr 110px 40px; gap: 8px; align-items: center;';
        div.innerHTML = `
            <input type="text" name="dur_label[]" class="form-control" placeholder="e.g. 2 Years" required>
            <input type="number" name="dur_days[]" class="form-control" value="730" min="0" placeholder="Days">
            <button type="button" class="btn btn-outline btn-sm btn-remove-dur" style="color: #dc2626;" title="Remove">&times;</button>
        `;
        container.appendChild(div);
    });
    container.addEventListener('click', function(e) {
        if (e.target.classList.contains('btn-remove-dur')) {
            if (container.querySelectorAll('.duration-row').length > 1) {
                e.target.closest('.duration-row').remove();
            }
        }
    });
});
</script>
