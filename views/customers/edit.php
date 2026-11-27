<?php
/**
 * Edit Customer View
 * File: views/customers/edit.php
 */
use AMH\Security;
?>

<div class="card" style="max-width: 680px; margin: 0 auto;">
    <div class="card-header">
        <div>
            <span class="card-title">&#9998; Edit Customer</span>
            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 2px;">
                Update contact details for <?= Security::e($party['display_name']) ?>
            </div>
        </div>
        <a href="/customers/<?= (int)$party['id'] ?>" class="btn btn-secondary btn-sm">&larr; Back</a>
    </div>

    <div class="card-body">
        <form method="POST" action="/customers/<?= (int)$party['id'] ?>/edit" data-prevent-double-submit>
            <?= Security::csrfField() ?>

            <div class="grid grid-cols-2" style="gap: 16px;">
                <div class="form-group">
                    <label class="form-label required" for="display_name">Full Name</label>
                    <input type="text" id="display_name" name="display_name" class="form-control" value="<?= Security::e($party['display_name'] ?? '') ?>" required maxlength="150">
                </div>

                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" class="form-control" value="<?= Security::e((string)($party['phone'] ?? '')) ?>" maxlength="20">
                </div>
            </div>

            <div class="grid grid-cols-2" style="gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="business_name">Shop / Business Name (Optional)</label>
                    <input type="text" id="business_name" name="business_name" class="form-control" value="<?= Security::e((string)($party['business_name'] ?? '')) ?>" maxlength="150">
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email (Optional)</label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= Security::e((string)($party['email'] ?? '')) ?>" maxlength="100">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Address (Optional)</label>
                <textarea id="address" name="address" rows="2" class="form-control"><?= Security::e((string)($party['address'] ?? '')) ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label" for="notes">Notes (Optional)</label>
                <input type="text" id="notes" name="notes" class="form-control" value="<?= Security::e((string)($party['notes'] ?? '')) ?>">
            </div>

            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" <?= ((int)$party['is_active'] === 1) ? 'checked' : '' ?>>
                    <span>Active Contact</span>
                </label>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <a href="/customers/<?= (int)$party['id'] ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
