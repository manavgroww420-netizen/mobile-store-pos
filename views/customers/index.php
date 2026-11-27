<?php
/**
 * Customers Directory View
 * File: views/customers/index.php
 */
use AMH\Security;
?>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <span class="card-title">&#128100; Customers Directory</span>
            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 2px;">
                Unified customer &amp; repeat buyer directory across counter sales and repair jobs (<?= (int)$totalItems ?> matching)
            </div>
        </div>
        <div>
            <a href="/customers/create" class="btn btn-primary btn-sm">+ New Customer</a>
        </div>
    </div>

    <div class="card-body">
        <!-- Search & Role Filters -->
        <form method="GET" action="/customers" style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px;">
            <input type="text" name="q" value="<?= Security::e($search) ?>" class="form-control" style="flex: 1; min-width: 200px;" placeholder="Search by name, business, or 10-digit phone...">
            <select name="filter" class="form-control" style="width: 190px;" onchange="this.form.submit()">
                <option value="ALL" <?= $filter === 'ALL' ? 'selected' : '' ?>>Active Customers</option>
                <option value="DUES" <?= $filter === 'DUES' ? 'selected' : '' ?>>With Open Dues</option>
                <option value="SUPPLIERS" <?= $filter === 'SUPPLIERS' ? 'selected' : '' ?>>Also Suppliers</option>
                <option value="INACTIVE" <?= $filter === 'INACTIVE' ? 'selected' : '' ?>>Inactive Customers</option>
            </select>
            <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
            <?php if ($search !== '' || $filter !== 'ALL'): ?>
                <a href="/customers" class="btn btn-outline btn-sm">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Roles</th>
                        <?php if ($canViewCredit): ?>
                            <th style="text-align: right;">Total Purchases</th>
                            <th style="text-align: right;">Open Due</th>
                        <?php endif; ?>
                        <th>Last Visit</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="<?= $canViewCredit ? 7 : 5 ?>" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                No customers match the current filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($customers as $c): ?>
                            <tr>
                                <td>
                                    <a href="/customers/<?= (int)$c['id'] ?>" style="font-weight: 700; color: var(--primary); text-decoration: none;">
                                        <?= Security::e($c['display_name']) ?>
                                    </a>
                                    <?php if (!empty($c['business_name']) && $c['business_name'] !== $c['display_name']): ?>
                                        <div style="font-size: 0.76rem; color: var(--text-muted);"><?= Security::e($c['business_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if ((int)$c['is_active'] === 0): ?>
                                        <span class="badge badge-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-family: var(--font-mono);">
                                    <?= !empty($c['phone']) ? Security::e($c['phone']) : '<span style="color: var(--text-muted);">—</span>' ?>
                                </td>
                                <td>
                                    <span class="badge badge-info">Customer</span>
                                    <?php if ((int)$c['is_supplier'] === 1): ?>
                                        <span class="badge badge-warning">Supplier</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canViewCredit): ?>
                                    <td style="text-align: right; font-family: var(--font-mono); font-weight: 600;">
                                        ₹ <?= number_format((float)$c['total_purchases'], 2) ?>
                                    </td>
                                    <td style="text-align: right; font-family: var(--font-mono); font-weight: 700; color: <?= (float)$c['open_due'] > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                                        ₹ <?= number_format((float)$c['open_due'], 2) ?>
                                    </td>
                                <?php endif; ?>
                                <td><?= Security::e((string)$c['last_visit']) ?></td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a href="/customers/<?= (int)$c['id'] ?>" class="btn btn-secondary btn-sm">Profile</a>
                                    <a href="/sales/create?party_id=<?= (int)$c['id'] ?>" class="btn btn-primary btn-sm">+ Sale</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div style="display: flex; justify-content: center; gap: 8px; margin-top: 16px; flex-wrap: wrap;">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <a href="/customers?page=<?= $p ?>&q=<?= urlencode($search) ?>&filter=<?= urlencode($filter) ?>" class="btn btn-sm <?= $p === $currentPage ? 'btn-primary' : 'btn-secondary' ?>">
                        <?= $p ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
