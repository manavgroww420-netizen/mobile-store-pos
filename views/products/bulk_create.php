<?php
/**
 * Bulk Multi-Record Product Catalog & Variations Creation
 * File: views/products/bulk_create.php
 */
use AMH\Security;
?>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <span class="card-title">&#128203; Bulk Add Products &amp; Variations</span>
            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 2px;">
                Add multiple products or variations at once in a single atomic batch.
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="button" id="btn-add-bulk-row" class="btn btn-outline btn-sm">+ Add Row</button>
            <a href="/products" class="btn btn-secondary btn-sm">&larr; Back to Catalog</a>
        </div>
    </div>

    <div class="card-body">
        <form method="POST" action="/products/bulk-create" data-prevent-double-submit autocomplete="off">
            <?= Security::csrfField() ?>

            <div class="table-responsive" style="margin-bottom: 16px;">
                <table class="data-table" id="bulk-products-table">
                    <thead>
                        <tr>
                            <th>Category *</th>
                            <th>Type</th>
                            <th>Brand *</th>
                            <th>Model Name *</th>
                            <th>Variation</th>
                            <th>SKU</th>
                            <th>Barcode</th>
                            <th style="width: 100px;">Sale Price (₹)</th>
                            <th style="width: 85px;">Open Qty</th>
                            <?php if ($canViewCost): ?>
                                <th style="width: 100px;">Unit Cost (₹)</th>
                            <?php endif; ?>
                            <th style="width: 75px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="bulk-rows-body">
                        <?php for ($i = 0; $i < 3; $i++): ?>
                        <tr class="bulk-row">
                            <td>
                                <select name="rows[<?= $i ?>][category_id]" class="form-control form-control-sm">
                                    <option value="">Select...</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="rows[<?= $i ?>][item_type]" class="form-control form-control-sm">
                                    <option value="ACCESSORY">Accessory</option>
                                    <option value="SERIALIZED_PHONE">Phone</option>
                                </select>
                            </td>
                            <td><input type="text" name="rows[<?= $i ?>][brand]" class="form-control form-control-sm" placeholder="Brand"></td>
                            <td><input type="text" name="rows[<?= $i ?>][model_name]" class="form-control form-control-sm" placeholder="Model"></td>
                            <td><input type="text" name="rows[<?= $i ?>][variant_name]" class="form-control form-control-sm" placeholder="e.g. 128GB Black"></td>
                            <td><input type="text" name="rows[<?= $i ?>][sku]" class="form-control form-control-sm" placeholder="SKU"></td>
                            <td><input type="text" name="rows[<?= $i ?>][barcode]" class="form-control form-control-sm" placeholder="Barcode"></td>
                            <td><input type="number" name="rows[<?= $i ?>][default_sale_price]" step="0.01" min="0" class="form-control form-control-sm" placeholder="0.00"></td>
                            <td><input type="number" name="rows[<?= $i ?>][opening_stock_qty]" min="0" value="0" class="form-control form-control-sm"></td>
                            <?php if ($canViewCost): ?>
                                <td><input type="number" name="rows[<?= $i ?>][opening_unit_cost]" step="0.01" min="0" value="0.00" class="form-control form-control-sm"></td>
                            <?php endif; ?>
                            <td style="white-space: nowrap;">
                                <button type="button" class="btn btn-outline btn-sm btn-clone-row" title="Duplicate Row">&#128203;</button>
                                <button type="button" class="btn btn-outline btn-sm btn-del-row" style="color: #dc2626;" title="Remove">&times;</button>
                            </td>
                        </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                <a href="/products" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" style="font-weight: 700;">&#128190; Save All Products</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let nextIdx = 3;
    const tbody = document.getElementById('bulk-rows-body');

    function cloneRow(sourceTr, copyValues) {
        const idx = nextIdx++;
        const newTr = sourceTr.cloneNode(true);
        newTr.querySelectorAll('input, select').forEach(el => {
            const name = el.getAttribute('name');
            if (name) {
                el.setAttribute('name', name.replace(/rows\[\d+\]/, 'rows[' + idx + ']'));
            }
            if (!copyValues) {
                if (el.tagName === 'INPUT') {
                    el.value = (el.type === 'number' && el.name.includes('qty')) ? '0' : (el.type === 'number' && el.name.includes('cost') ? '0.00' : '');
                }
            } else if (sourceTr.querySelector(`[name="${name}"]`)) {
                el.value = sourceTr.querySelector(`[name="${name}"]`).value;
                if (el.name.includes('[sku]') || el.name.includes('[barcode]')) {
                    el.value = ''; // Clear unique SKU/barcode on clone
                }
            }
        });
        tbody.appendChild(newTr);
    }

    document.getElementById('btn-add-bulk-row').addEventListener('click', function() {
        const firstRow = tbody.querySelector('.bulk-row');
        if (firstRow) cloneRow(firstRow, false);
    });

    tbody.addEventListener('click', function(e) {
        const tr = e.target.closest('.bulk-row');
        if (!tr) return;
        if (e.target.classList.contains('btn-del-row')) {
            if (tbody.querySelectorAll('.bulk-row').length > 1) {
                tr.remove();
            }
        } else if (e.target.classList.contains('btn-clone-row')) {
            cloneRow(tr, true);
        }
    });
});
</script>
