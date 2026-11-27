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
