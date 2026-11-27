<?php
/**
 * Add Customer View
 * File: views/customers/create.php
 */
use AMH\Security;
?>

<div class="card" style="max-width: 680px; margin: 0 auto;">
    <div class="card-header">
        <div>
            <span class="card-title">&#128100; Add Customer</span>
            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 2px;">
                Only name and phone are needed. Existing contacts matching by phone are linked automatically.
            </div>
        </div>
        <a href="/customers" class="btn btn-secondary btn-sm">&larr; Back to Customers</a>
    </div>

    <div class="card-body">
        <form method="POST" action="/customers/create" data-prevent-double-submit autocomplete="off">
            <?= Security::csrfField() ?>

            <div class="grid grid-cols-2" style="gap: 16px;">
                <div class="form-group">
                    <label class="form-label required" for="display_name">Full Name</label>
                    <input type="text" id="display_name" name="display_name" class="form-control" value="<?= Security::e($formData['display_name'] ?? '') ?>" required autofocus placeholder="e.g. Ramesh Ghosh" maxlength="150">
                </div>

                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" class="form-control" value="<?= Security::e($formData['phone'] ?? '') ?>" placeholder="10-digit mobile number" maxlength="20">
                </div>
            </div>

            <div class="grid grid-cols-2" style="gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="business_name">Shop / Business Name (Optional)</label>
                    <input type="text" id="business_name" name="business_name" class="form-control" value="<?= Security::e($formData['business_name'] ?? '') ?>" placeholder="If a dealer or business buyer" maxlength="150">
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email (Optional)</label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= Security::e($formData['email'] ?? '') ?>" maxlength="100">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Address (Optional)</label>
                <textarea id="address" name="address" rows="2" class="form-control"><?= Security::e($formData['address'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label" for="notes">Notes (Optional)</label>
                <input type="text" id="notes" name="notes" class="form-control" value="<?= Security::e($formData['notes'] ?? '') ?>" placeholder="Credit preference, referral, etc.">
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <a href="/customers" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Customer</button>
            </div>
        </form>
    </div>
</div>
