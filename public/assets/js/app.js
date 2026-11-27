/**
 * MOBILE STORE POS — Client-Side Foundation Utilities (Vanilla JS)
 *
 * File: public/assets/js/app.js
 */

document.addEventListener('DOMContentLoaded', () => {
    initFlashAlerts();
    initModalHandlers();
    initFormDoubleSubmitProtection();
    initScannerInputHelpers();
    initMobileNavigation();
});

/**
 * Mobile Navigation Drawer & Bottom Bar Handlers
 */
function initMobileNavigation() {
    const sidebar = document.querySelector('.app-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const toggleBtn = document.getElementById('sidebar-toggle');
    const bottomToggleBtn = document.getElementById('bottom-bar-toggle');
    const closeBtn = document.getElementById('sidebar-close');

    if (!sidebar) return;

    function openSidebar() {
        sidebar.classList.add('open');
        if (overlay) overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        sidebar.classList.remove('open');
        if (overlay) overlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (sidebar.classList.contains('open')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }

    if (bottomToggleBtn) {
        bottomToggleBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (sidebar.classList.contains('open')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            closeSidebar();
        });
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    // Close on Escape key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar.classList.contains('open')) {
            closeSidebar();
        }
    });

    // Close on navigating via any sidebar link on mobile screens
    sidebar.querySelectorAll('.nav-link').forEach(link => {
        link.addEventListener('click', () => {
            if (window.innerWidth <= 768) {
                closeSidebar();
            }
        });
    });
}

/**
 * Auto-dismiss flash alerts after 5 seconds and handle manual close clicks.
 */
function initFlashAlerts() {
    document.querySelectorAll('.alert').forEach(alert => {
        // Handle close button click
        const closeBtn = alert.querySelector('.alert-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 200);
            });
        }

        // Auto fade-out after 5 seconds for success/info alerts
        if (alert.classList.contains('alert-success') || alert.classList.contains('alert-info')) {
            setTimeout(() => {
                alert.style.transition = 'opacity 0.4s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 400);
            }, 5000);
        }
    });
}

/**
 * Modal dialog trigger and close listeners.
 */
function initModalHandlers() {
    // Open triggers: [data-modal-open="modalId"]
    document.querySelectorAll('[data-modal-open]').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const modalId = btn.getAttribute('data-modal-open');
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.add('show');
            }
        });
    });

    // Close triggers: [data-modal-close]
    document.querySelectorAll('[data-modal-close]').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const modal = btn.closest('.modal-backdrop');
            if (modal) {
                modal.classList.remove('show');
            }
        });
    });

    // Close when clicking directly on the backdrop outside the modal dialog
    document.querySelectorAll('.modal-backdrop').forEach(modal => {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                modal.classList.remove('show');
            }
        });
    });
}

/**
 * Prevent accidental double form submissions during financial/inventory operations.
 */
function initFormDoubleSubmitProtection() {
    document.querySelectorAll('form[data-prevent-double-submit]').forEach(form => {
        form.addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = 'Processing...';
                // Re-enable after 6 seconds in case of client-side validation stall
                setTimeout(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }, 6000);
            }
        });
    });
}

/**
 * Intercept barcode scanner Enter keystrokes to prevent accidental form submission.
 */
function initScannerInputHelpers() {
    document.querySelectorAll('input[data-barcode-input]').forEach(input => {
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                // Dispatch custom event for barcode/IMEI scanner handlers
                input.dispatchEvent(new CustomEvent('barcodeScanned', {
                    bubbles: true,
                    detail: { value: input.value.trim() }
                }));
            }
        });
    });
}

/**
 * Shared AMH UI Helpers (Party Picker, Quick Product Modal, IMEI Lookup)
 */
window.AMH = window.AMH || {};

window.AMH.getCsrfToken = function () {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.content) return meta.content;
    const inp = document.querySelector('input[name="csrf_token"]');
    return inp ? inp.value : '';
};

window.AMH.escHtml = function (str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
};

window.AMH.initPartyPicker = function (cfg) {
    const selectEl = typeof cfg.select === 'string' ? document.querySelector(cfg.select) : cfg.select;
    if (!selectEl || selectEl.dataset.amhPartyInit) return;
    selectEl.dataset.amhPartyInit = '1';

    const role = cfg.role || '';
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex; gap:6px; align-items:center; margin-bottom:6px; flex-wrap:wrap;';

    const searchInput = document.createElement('input');
    searchInput.type = 'text';
    searchInput.className = 'form-control';
    searchInput.placeholder = cfg.placeholder || 'Search saved party by name or phone...';
    searchInput.style.cssText = 'flex:1; min-width:180px; font-size:0.82rem; padding:5px 8px;';

    const quickBtn = document.createElement('button');
    quickBtn.type = 'button';
    quickBtn.className = 'btn btn-outline btn-sm';
    quickBtn.textContent = '+ Quick Party';
    quickBtn.style.cssText = 'white-space:nowrap; font-size:0.78rem; padding:4px 10px;';

    const badgeEl = document.createElement('div');
    badgeEl.style.cssText = 'font-size:0.75rem; margin-top:4px; color:var(--text-muted); display:none;';

    const resultsBox = document.createElement('div');
    resultsBox.style.cssText = 'display:none; position:relative; z-index:40; background:#fff; border:1px solid var(--border-color); border-radius:6px; box-shadow:0 6px 16px rgba(0,0,0,0.08); margin-bottom:6px; max-height:190px; overflow-y:auto;';

    bar.appendChild(searchInput);
    bar.appendChild(quickBtn);
    selectEl.parentNode.insertBefore(bar, selectEl);
    selectEl.parentNode.insertBefore(resultsBox, selectEl);
    selectEl.parentNode.appendChild(badgeEl);

    function showBalanceBadge(party) {
        if (!party || !party.balances) {
            badgeEl.style.display = 'none';
            return;
        }
        const roles = [];
        if (Number(party.is_customer)) roles.push('Customer');
        if (Number(party.is_supplier)) roles.push('Supplier');
        const rec = parseFloat(party.balances.receivable || 0);
        const pay = parseFloat(party.balances.payable || 0);
        const parts = [];
        if (roles.length) parts.push('Role: ' + roles.join(' & '));
        if (rec > 0) parts.push('Due from Party: ₹' + rec.toFixed(2));
        if (pay > 0) parts.push('Shop Owes Party: ₹' + pay.toFixed(2));
        badgeEl.textContent = parts.join(' • ');
        badgeEl.style.display = parts.length ? 'block' : 'none';
    }

    function pickParty(p) {
        let opt = Array.from(selectEl.options).find(o => String(o.value) === String(p.id));
        if (!opt) {
            opt = document.createElement('option');
            opt.value = p.id;
            const lbl = p.display_name + (p.business_name && p.business_name !== p.display_name ? ' (' + p.business_name + ')' : '') + (p.phone ? ' — ' + p.phone : '');
            opt.textContent = lbl;
            opt.setAttribute('data-name', p.display_name || '');
            opt.setAttribute('data-phone', p.phone || '');
            opt.setAttribute('data-business', p.business_name || '');
            selectEl.appendChild(opt);
        }
        selectEl.value = String(p.id);
        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
        resultsBox.style.display = 'none';
        searchInput.value = '';
        showBalanceBadge(p);
        if (typeof cfg.onSelect === 'function') cfg.onSelect(p);
    }

    let timer = null;
    searchInput.addEventListener('input', function () {
        clearTimeout(timer);
        const q = searchInput.value.trim();
        if (q.length < 2) {
            resultsBox.style.display = 'none';
            return;
        }
        timer = setTimeout(async () => {
            try {
                const res = await fetch('/api/parties/search?q=' + encodeURIComponent(q) + (role ? '&role=' + encodeURIComponent(role) : ''), { credentials: 'same-origin' });
                const data = await res.json();
                if (!data.ok || !data.parties || !data.parties.length) {
                    resultsBox.innerHTML = '<div style="padding:8px 10px; font-size:0.8rem; color:var(--text-muted);">No matching parties found. Use + Quick Party to add.</div>';
                    resultsBox.style.display = 'block';
                    return;
                }
                resultsBox.innerHTML = '';
                data.parties.forEach(p => {
                    const row = document.createElement('div');
                    row.style.cssText = 'padding:7px 10px; cursor:pointer; border-bottom:1px solid #f1f5f9; font-size:0.82rem; display:flex; justify-content:space-between; gap:8px;';
                    const rec = parseFloat((p.balances && p.balances.receivable) || 0);
                    const pay = parseFloat((p.balances && p.balances.payable) || 0);
                    const balTxt = rec > 0 ? 'Due ₹' + rec.toFixed(0) : (pay > 0 ? 'Payable ₹' + pay.toFixed(0) : '');
                    row.innerHTML = '<span><strong>' + window.AMH.escHtml(p.display_name) + '</strong>' + (p.business_name ? ' <small style="color:#64748b;">(' + window.AMH.escHtml(p.business_name) + ')</small>' : '') + (p.phone ? ' • ' + window.AMH.escHtml(p.phone) : '') + '</span><span style="color:#b45309; font-weight:600;">' + window.AMH.escHtml(balTxt) + '</span>';
                    row.addEventListener('click', () => pickParty(p));
                    resultsBox.appendChild(row);
                });
                resultsBox.style.display = 'block';
            } catch (_) {}
        }, 220);
    });

    quickBtn.addEventListener('click', function () {
        const modal = document.createElement('div');
        modal.style.cssText = 'position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:9999; display:flex; justify-content:center; align-items:center; padding:16px;';
        modal.innerHTML = `
            <div style="background:#fff; border-radius:10px; max-width:420px; width:100%; padding:20px; box-shadow:0 15px 35px rgba(0,0,0,0.2);">
                <h3 style="margin:0 0 12px 0; font-size:1.05rem;">+ Quick Add Party</h3>
                <div style="margin-bottom:10px;">
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Name *</label>
                    <input type="text" id="qp-name" class="form-control" placeholder="Full Name" style="width:100%;">
                </div>
                <div style="margin-bottom:10px;">
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Phone</label>
                    <input type="text" id="qp-phone" class="form-control" placeholder="10-digit mobile" style="width:100%;">
                </div>
                <div style="margin-bottom:10px;">
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Business / Shop Name (Optional)</label>
                    <input type="text" id="qp-biz" class="form-control" placeholder="Leave blank for individual" style="width:100%;">
                </div>
                <div style="display:flex; gap:14px; margin-bottom:14px; font-size:0.85rem;">
                    <label><input type="checkbox" id="qp-cust" ${role !== 'supplier' ? 'checked' : ''}> Customer</label>
                    <label><input type="checkbox" id="qp-supp" ${role === 'supplier' ? 'checked' : ''}> Supplier / Vendor</label>
                </div>
                <div id="qp-err" style="color:#dc2626; font-size:0.8rem; margin-bottom:10px; display:none;"></div>
                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" id="qp-cancel" class="btn btn-outline btn-sm">Cancel</button>
                    <button type="button" id="qp-save" class="btn btn-primary btn-sm">Save Party</button>
                </div>
            </div>`;
        document.body.appendChild(modal);
        modal.querySelector('#qp-name').focus();
        modal.querySelector('#qp-cancel').addEventListener('click', () => modal.remove());
        modal.querySelector('#qp-save').addEventListener('click', async () => {
            const name = modal.querySelector('#qp-name').value.trim();
            const phone = modal.querySelector('#qp-phone').value.trim();
            const biz = modal.querySelector('#qp-biz').value.trim();
            const isCust = modal.querySelector('#qp-cust').checked ? 1 : 0;
            const isSupp = modal.querySelector('#qp-supp').checked ? 1 : 0;
            const errEl = modal.querySelector('#qp-err');
            try {
                const res = await fetch('/api/parties/quick-create', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.AMH.getCsrfToken() },
                    body: JSON.stringify({
                        csrf_token: window.AMH.getCsrfToken(),
                        display_name: name,
                        phone: phone,
                        business_name: biz,
                        is_customer: isCust,
                        is_supplier: isSupp
                    })
                });
                const data = await res.json();
                if (!data.ok) {
                    errEl.textContent = data.error || 'Could not save party.';
                    errEl.style.display = 'block';
                    return;
                }
                pickParty(data.party);
                modal.remove();
            } catch (e) {
                errEl.textContent = 'Network error saving party.';
                errEl.style.display = 'block';
            }
        });
    });
};

window.AMH.openQuickProductModal = function (cfg) {
    const itemType = (cfg && cfg.itemType) || 'SERIALIZED_PHONE';
    const modal = document.createElement('div');
    modal.style.cssText = 'position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:9999; display:flex; justify-content:center; align-items:center; padding:16px;';
    modal.innerHTML = `
        <div style="background:#fff; border-radius:10px; max-width:440px; width:100%; padding:20px; box-shadow:0 15px 35px rgba(0,0,0,0.2);">
            <h3 style="margin:0 0 12px 0; font-size:1.05rem;">+ Quick Add Catalog Model</h3>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:10px;">
                <div>
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Brand *</label>
                    <input type="text" id="qprod-brand" class="form-control" placeholder="e.g. Apple, Samsung" style="width:100%;">
                </div>
                <div>
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Model Name *</label>
                    <input type="text" id="qprod-model" class="form-control" placeholder="e.g. iPhone 15" style="width:100%;">
                </div>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:10px;">
                <div>
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Variant (Optional)</label>
                    <input type="text" id="qprod-var" class="form-control" placeholder="e.g. 128GB Black" style="width:100%;">
                </div>
                <div>
                    <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Default Sale Price (₹)</label>
                    <input type="number" step="0.01" min="0" id="qprod-price" class="form-control" placeholder="0.00" style="width:100%;">
                </div>
            </div>
            <div style="margin-bottom:12px;">
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">SKU (Leave blank to auto-generate)</label>
                <input type="text" id="qprod-sku" class="form-control" placeholder="Auto-generated if empty" style="width:100%;">
            </div>
            <div id="qprod-err" style="color:#dc2626; font-size:0.8rem; margin-bottom:10px; display:none;"></div>
            <div style="display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" id="qprod-cancel" class="btn btn-outline btn-sm">Cancel</button>
                <button type="button" id="qprod-save" class="btn btn-primary btn-sm">Add Model</button>
            </div>
        </div>`;
    document.body.appendChild(modal);
    modal.querySelector('#qprod-brand').focus();
    modal.querySelector('#qprod-cancel').addEventListener('click', () => modal.remove());
    modal.querySelector('#qprod-save').addEventListener('click', async () => {
        const errEl = modal.querySelector('#qprod-err');
        try {
            const res = await fetch('/api/products/quick-create', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.AMH.getCsrfToken() },
                body: JSON.stringify({
                    csrf_token: window.AMH.getCsrfToken(),
                    brand: modal.querySelector('#qprod-brand').value.trim(),
                    model_name: modal.querySelector('#qprod-model').value.trim(),
                    variant_name: modal.querySelector('#qprod-var').value.trim(),
                    default_sale_price: modal.querySelector('#qprod-price').value.trim(),
                    sku: modal.querySelector('#qprod-sku').value.trim(),
                    item_type: itemType
                })
            });
            const data = await res.json();
            if (!data.ok) {
                errEl.textContent = data.error || 'Could not create model.';
                errEl.style.display = 'block';
                return;
            }
            if (cfg && cfg.select) {
                const sel = typeof cfg.select === 'string' ? document.querySelector(cfg.select) : cfg.select;
                if (sel) {
                    const p = data.product;
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = p.brand + ' ' + p.model_name + (p.variant_name ? ' (' + p.variant_name + ')' : '');
                    if (p.default_sale_price) opt.setAttribute('data-sale-price', p.default_sale_price);
                    sel.appendChild(opt);
                    sel.value = String(p.id);
                    sel.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            if (cfg && typeof cfg.onCreated === 'function') cfg.onCreated(data.product);
            modal.remove();
        } catch (e) {
            errEl.textContent = 'Network error creating model.';
            errEl.style.display = 'block';
        }
    });
};
