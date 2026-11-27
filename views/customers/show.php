<?php
/**
 * Customer Profile View
 * File: views/customers/show.php
 */
use AMH\Security;
?>

<div class="page-header" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <div>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <a href="/customers" class="btn btn-secondary btn-sm">&larr; Customers</a>
            <h1 style="margin: 0; font-size: 1.45rem; font-weight: 700;"><?= Security::e($party['display_name']) ?></h1>
            <span class="badge badge-info">Customer</span>
            <?php if ((int)$party['is_supplier'] === 1): ?>
                <span class="badge badge-warning">Supplier</span>
            <?php endif; ?>
            <?php if ((int)$party['is_active'] === 0): ?>
                <span class="badge badge-secondary">Inactive</span>
            <?php endif; ?>
        </div>
        <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 6px;">
            <?php if (!empty($party['phone'])): ?>
                <strong>Phone:</strong> <span style="font-family: var(--font-mono);"><?= Security::e($party['phone']) ?></span>
            <?php endif; ?>
            <?php if (!empty($party['business_name'])): ?>
                &bull; <strong>Business:</strong> <?= Security::e($party['business_name']) ?>
            <?php endif; ?>
            <?php if (!empty($party['address'])): ?>
                &bull; <strong>Address:</strong> <?= Security::e($party['address']) ?>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="/sales/create?party_id=<?= (int)$party['id'] ?>" class="btn btn-primary btn-sm">+ New Sale</a>
        <a href="/repairs/customer/create?party_id=<?= (int)$party['id'] ?>" class="btn btn-secondary btn-sm">+ New Repair</a>
        <a href="/customers/<?= (int)$party['id'] ?>/edit" class="btn btn-secondary btn-sm">Edit</a>
        <form method="POST" action="/customers/<?= (int)$party['id'] ?>/toggle-status" style="margin: 0;">
            <?= Security::csrfField() ?>
            <button type="submit" class="btn btn-secondary btn-sm"><?= (int)$party['is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
        </form>
        <form method="POST" action="/customers/<?= (int)$party['id'] ?>/delete" style="margin: 0;" onsubmit="return confirm('Delete this customer record permanently?');">
            <?= Security::csrfField() ?>
            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
        </form>
    </div>
</div>

<!-- Financial Summary Cards -->
<?php if ($canViewCredit || $canViewSupplier): ?>
<div class="grid grid-cols-3" style="margin-bottom: 20px;">
    <?php if ($canViewCredit): ?>
    <div class="metric-card">
        <div class="metric-icon blue">&#128176;</div>
        <div class="metric-data">
            <div class="metric-label">Customer Receivable (Udhar)</div>
            <div class="metric-value" style="color: <?= (float)$balances['receivable'] > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                ₹ <?= number_format((float)$balances['receivable'], 2) ?>
            </div>
            <div class="metric-sub"><a href="/ledgers/customers/<?= urlencode($khataIdentifier) ?>">View Khata Statement &rarr;</a></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canViewSupplier): ?>
    <div class="metric-card">
        <div class="metric-icon amber">&#128229;</div>
        <div class="metric-data">
            <div class="metric-label">Supplier Payable (Dena)</div>
            <div class="metric-value" style="color: <?= (float)$balances['payable'] > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                ₹ <?= number_format((float)$balances['payable'], 2) ?>
            </div>
            <div class="metric-sub">
                <?php if ((int)$party['is_supplier'] === 1): ?>
                    <a href="/ledgers/vendors/<?= (int)$party['id'] ?>">View Payable Statement &rarr;</a>
                <?php else: ?>
                    No supplier activity yet
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canViewCredit && $canViewSupplier): ?>
    <div class="metric-card">
        <div class="metric-icon green">&#9878;</div>
        <div class="metric-data">
            <div class="metric-label">Net Party Balance</div>
            <div class="metric-value">₹ <?= number_format((float)$balances['net'], 2) ?></div>
            <div class="metric-sub"><?= (float)$balances['net'] >= 0 ? 'Receivable exceeds payable' : 'Shop owes party' ?></div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-2" style="gap: 20px; align-items: start;">
    <!-- Sales History -->
    <div class="card">
        <div class="card-header"><span class="card-title">&#128722; Sales History (<?= count($sales) ?>)</span></div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Date</th><th>Invoice #</th><th style="text-align: right;">Total</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if (empty($sales)): ?>
                            <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: 20px;">No sales recorded.</td></tr>
                        <?php else: foreach ($sales as $s): ?>
                            <tr>
                                <td><?= Security::e($s['sale_date']) ?></td>
                                <td><a href="/sales/<?= (int)$s['id'] ?>" style="font-weight: 600;"><?= Security::e($s['sale_number']) ?></a></td>
                                <td style="text-align: right; font-family: var(--font-mono);">₹ <?= number_format((float)$s['final_total_amount'], 2) ?></td>
                                <td><span class="badge <?= $s['is_voided'] ? 'badge-secondary' : ($s['payment_status'] === 'PAID' ? 'badge-success' : 'badge-warning') ?>"><?= $s['is_voided'] ? 'VOID' : Security::e($s['payment_status']) ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Repair History -->
    <div class="card">
        <div class="card-header"><span class="card-title">&#128295; Repair Jobs (<?= count($repairs) ?>)</span></div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Date</th><th>Job #</th><th>Device</th><th style="text-align: right;">Billed</th></tr></thead>
                    <tbody>
                        <?php if (empty($repairs)): ?>
                            <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: 20px;">No repairs recorded.</td></tr>
                        <?php else: foreach ($repairs as $r): ?>
                            <tr>
                                <td><?= Security::e($r['repair_date']) ?></td>
                                <td><a href="/repairs/<?= (int)$r['id'] ?>" style="font-weight: 600;"><?= Security::e($r['repair_number']) ?></a></td>
                                <td><?= Security::e((string)$r['device_model']) ?></td>
                                <td style="text-align: right; font-family: var(--font-mono);">₹ <?= number_format((float)$r['amount_charged'], 2) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Used Phones Sold to Shop -->
<?php if (!empty($soldPhones)): ?>
<div class="card">
    <div class="card-header"><span class="card-title">&#128260; Used Handsets Sold to Shop (<?= count($soldPhones) ?>)</span></div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Device</th><th>IMEI</th><?php if ($canViewSupplier): ?><th style="text-align: right;">Buyback Cost</th><?php endif; ?><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($soldPhones as $ph): ?>
                        <tr>
                            <td><?= Security::e($ph['purchase_date']) ?></td>
                            <td><a href="/phones/<?= (int)$ph['id'] ?>"><?= Security::e($ph['brand'] . ' ' . $ph['model_name']) ?></a></td>
                            <td style="font-family: var(--font-mono);"><?= Security::e($ph['imei_1']) ?></td>
                            <?php if ($canViewSupplier): ?>
                                <td style="text-align: right; font-family: var(--font-mono);">₹ <?= number_format((float)$ph['purchase_cost'], 2) ?></td>
                            <?php endif; ?>
                            <td><span class="badge badge-info"><?= Security::e($ph['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
