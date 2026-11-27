<?php
/**
 * Bulk Multi-Record Purchase Entry View
 * File: views/purchases/bulk_create.php
 */
use AMH\Security;
?>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <span class="card-title">&#128203; Bulk Purchase Records Entry</span>
            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 2px;">
                Record multiple wholesale purchase consignments at once in a single atomic batch.
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="button" id="btn-add-pur-row" class="btn btn-outline btn-sm">+ Add Row</button>
            <a href="/purchases" class="btn btn-secondary btn-sm">&larr; Back to Purchases</a>
        </div>
    </div>

    <div class="card-body">
        <form method="POST" action="/purchases/bulk-create" data-prevent-double-submit autocomplete="off">
            <?= Security::csrfField() ?>

            <!-- Shared Batch Header (Syncs Date & Vendor across rows) -->
            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 6px; padding: 12px 14px; margin-bottom: 14px; display: flex; gap: 14px; align-items: end; flex-wrap: wrap;">
                <div style="flex: 1; min-width: 240px;">
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">Shared Vendor (Applies to all rows)</label>
                    <select id="bulk-shared-vendor" class="form-control form-control-sm" onchange="syncBulkVendor(this.value)">
                        <option value="">-- Optional: Select Shared Vendor --</option>
                        <?php foreach ($vendors as $v): ?>
                            <option value="<?= (int)$v['id'] ?>"><?= Security::e($v['vendor_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="width: 180px;">
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">Shared Date</label>
                    <input type="date" id="bulk-shared-date" value="<?= e($todayDate) ?>" class="form-control form-control-sm" onchange="syncBulkDate(this.value)">
                </div>
            </div>

            <div class="table-responsive" style="margin-bottom: 16px;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Vendor *</th>
                            <th>Product (Accessory) *</th>
                            <th>Vendor Inv #</th>
                            <th style="width: 80px;">Qty *</th>
                            <th style="width: 110px;">Unit Cost (₹) *</th>
                            <th style="width: 110px;">Paid (₹)</th>
                            <th>Mode</th>
                            <th style="width: 45px;"></th>
                        </tr>
                    </thead>
                    <tbody id="bulk-pur-tbody">
                        <?php for ($i = 0; $i < 3; $i++): ?>
                        <tr class="pur-row">
                            <td><input type="date" name="rows[<?= $i ?>][purchase_date]" value="<?= e($todayDate) ?>" class="form-control form-control-sm"></td>
                            <td>
                                <select name="rows[<?= $i ?>][vendor_id]" class="form-control form-control-sm">
                                    <option value="">Select Vendor...</option>
                                    <?php foreach ($vendors as $v): ?>
                                        <option value="<?= (int)$v['id'] ?>"><?= Security::e($v['vendor_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="rows[<?= $i ?>][product_id]" class="form-control form-control-sm">
                                    <option value="">Select Product...</option>
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>"><?= Security::e($p['brand'] . ' ' . $p['model_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="rows[<?= $i ?>][vendor_invoice_no]" class="form-control form-control-sm" placeholder="Inv #"></td>
                            <td><input type="number" name="rows[<?= $i ?>][quantity]" min="1" value="1" class="form-control form-control-sm"></td>
                            <td><input type="number" name="rows[<?= $i ?>][unit_cost]" step="0.01" min="0" value="0.00" class="form-control form-control-sm"></td>
                            <td><input type="number" name="rows[<?= $i ?>][paid_amount]" step="0.01" min="0" value="0.00" class="form-control form-control-sm"></td>
                            <td>
                                <select name="rows[<?= $i ?>][payment_mode]" class="form-control form-control-sm">
                                    <option value="CASH">CASH</option>
                                    <option value="UPI">UPI</option>
                                    <option value="BANK_TRANSFER">BANK</option>
                                    <option value="CARD">CARD</option>
                                </select>
                            </td>
                            <td><button type="button" class="btn btn-outline btn-sm btn-del-pur" style="color: #dc2626;">&times;</button></td>
                        </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                <a href="/purchases" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" style="font-weight: 700;">&#128190; Save All Purchases</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let idx = 3;
    const tbody = document.getElementById('bulk-pur-tbody');
    document.getElementById('btn-add-pur-row').addEventListener('click', function() {
        const first = tbody.querySelector('.pur-row');
        if (!first) return;
        const clone = first.cloneNode(true);
        const cur = idx++;
        clone.querySelectorAll('input, select').forEach(el => {
            const name = el.getAttribute('name');
            if (name) el.setAttribute('name', name.replace(/rows\[\d+\]/, 'rows[' + cur + ']'));
            if (el.name.includes('[vendor_invoice_no]')) el.value = '';
            if (el.name.includes('[quantity]')) el.value = '1';
            if (el.name.includes('[unit_cost]') || el.name.includes('[paid_amount]')) el.value = '0.00';
        });
        tbody.appendChild(clone);
    });
    tbody.addEventListener('click', function(e) {
        if (e.target.classList.contains('btn-del-pur') && tbody.querySelectorAll('.pur-row').length > 1) {
            e.target.closest('.pur-row').remove();
        }
    });
    if (window.AMH && typeof window.AMH.initPartyPicker === 'function') {
        window.AMH.initPartyPicker({ select: '#bulk-shared-vendor', role: 'supplier', placeholder: 'Search shared vendor...' });
    }
});

function syncBulkVendor(val) {
    if (!val) return;
    document.querySelectorAll('#bulk-pur-tbody select[name*="[vendor_id]"]').forEach(sel => {
        sel.value = val;
    });
}

function syncBulkDate(val) {
    if (!val) return;
    document.querySelectorAll('#bulk-pur-tbody input[name*="[purchase_date]"]').forEach(inp => {
        inp.value = val;
    });
}
</script>
