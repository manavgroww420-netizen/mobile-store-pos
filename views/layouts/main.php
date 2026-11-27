<?php
/**
 * Main Application Shell Layout
 * File: views/layouts/main.php
 */
use AMH\View;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="<?= e($csrfToken ?? '') ?>">
    <title><?= e($pageTitle ?? 'Management System') ?> — <?= e($appName ?? 'Mobile Hub POS') ?></title>
    
    <!-- Core Application Styling -->
    <link rel="stylesheet" href="/assets/css/app.css?v=<?= @filemtime(AMH_PUBLIC_PATH . '/assets/css/app.css') ?: time() ?>">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= @filemtime(AMH_PUBLIC_PATH . '/assets/css/components.css') ?: time() ?>">
</head>
<body>
    <div class="app-layout">
        <!-- Mobile Sidebar Overlay Backdrop -->
        <div id="sidebar-overlay" class="sidebar-overlay"></div>

        <!-- Reusable Navigation Sidebar -->
        <?= View::partial('sidebar', get_defined_vars()) ?>

        <div class="app-main">
            <!-- Reusable Top Navigation Bar -->
            <?= View::partial('header', get_defined_vars()) ?>

            <!-- Main Dynamic Content Area -->
            <main class="app-content">
                <!-- System Flash Notifications -->
                <?= View::partial('alerts', get_defined_vars()) ?>

                <!-- Page Body Content -->
                <?= $content ?? '' ?>
            </main>

            <!-- Reusable Application Footer -->
            <?= View::partial('footer', get_defined_vars()) ?>

            <!-- Mobile Quick Bottom Action Bar -->
            <?php
            $navPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            ?>
            <nav class="mobile-bottom-bar" aria-label="Quick mobile navigation">
                <a href="/" class="bottom-bar-item <?= ($navPath === '/' || $navPath === '' || $navPath === '/dashboard') ? 'active' : '' ?>">
                    <span class="bottom-bar-icon">&#9638;</span>
                    <span class="bottom-bar-label">Home</span>
                </a>
                <a href="/sales/create" class="bottom-bar-item <?= (str_starts_with($navPath, '/sales/create')) ? 'active' : '' ?>">
                    <span class="bottom-bar-icon highlight">&#128722;</span>
                    <span class="bottom-bar-label">+ Sale</span>
                </a>
                <a href="/repairs" class="bottom-bar-item <?= (str_starts_with($navPath, '/repairs')) ? 'active' : '' ?>">
                    <span class="bottom-bar-icon">&#128295;</span>
                    <span class="bottom-bar-label">Repairs</span>
                </a>
                <a href="/inventory" class="bottom-bar-item <?= (str_starts_with($navPath, '/inventory')) ? 'active' : '' ?>">
                    <span class="bottom-bar-icon">&#128230;</span>
                    <span class="bottom-bar-label">Stock</span>
                </a>
                <button type="button" class="bottom-bar-item bottom-bar-menu-btn" id="bottom-bar-toggle">
                    <span class="bottom-bar-icon">&#9776;</span>
                    <span class="bottom-bar-label">Menu</span>
                </button>
            </nav>
        </div>
    </div>

    <!-- Client-Side Foundation Utilities -->
    <script src="/assets/js/app.js?v=<?= @filemtime(AMH_PUBLIC_PATH . '/assets/js/app.js') ?: time() ?>"></script>
    <script src="/assets/js/scanner.js?v=<?= @filemtime(AMH_PUBLIC_PATH . '/assets/js/scanner.js') ?: time() ?>"></script>

    <?php
    $idleTimeoutSec = \AMH\Auth::check() ? \AMH\Auth::getIdleTimeoutSeconds() : 0;
    if ($idleTimeoutSec > 0):
    ?>
    <div id="idle-timeout-modal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:9999; justify-content:center; align-items:center; padding:20px;">
        <div style="background:#fff; border-radius:10px; max-width:420px; width:100%; padding:24px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.2);">
            <h3 style="margin:0 0 8px 0; color:#b45309; font-size:1.15rem;">&#9200; Session Inactivity Warning</h3>
            <p style="font-size:0.9rem; color:#475569; margin:0 0 16px 0;">
                Your session will automatically lock in <strong id="idle-countdown">60</strong> seconds due to inactivity.
            </p>
            <div style="display:flex; justify-content:flex-end; gap:10px;">
                <form method="POST" action="/logout" style="margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline btn-sm">Sign Out Now</button>
                </form>
                <button type="button" id="btn-stay-logged-in" class="btn btn-primary btn-sm">Stay Signed In</button>
            </div>
        </div>
    </div>
    <form id="auto-logout-form" method="POST" action="/logout" style="display:none;">
        <?= csrf_field() ?>
    </form>
    <script>
    (function() {
        const timeoutMs = <?= (int)$idleTimeoutSec ?> * 1000;
        const warnBeforeMs = Math.min(60000, Math.floor(timeoutMs * 0.25));
        let lastActivity = Date.now();
        let warningShown = false;
        const modal = document.getElementById('idle-timeout-modal');
        const countdownEl = document.getElementById('idle-countdown');
        const stayBtn = document.getElementById('btn-stay-logged-in');

        function resetActivity() {
            if (!warningShown) {
                lastActivity = Date.now();
            }
        }

        ['mousemove', 'keydown', 'click', 'touchstart', 'scroll'].forEach(evt => {
            document.addEventListener(evt, resetActivity, { passive: true });
        });

        if (stayBtn) {
            stayBtn.addEventListener('click', function() {
                warningShown = false;
                modal.style.display = 'none';
                lastActivity = Date.now();
                fetch('/health', { credentials: 'same-origin' }).catch(() => {});
            });
        }

        setInterval(function() {
            const elapsed = Date.now() - lastActivity;
            const remaining = timeoutMs - elapsed;
            if (remaining <= 0) {
                document.getElementById('auto-logout-form').submit();
            } else if (remaining <= warnBeforeMs) {
                warningShown = true;
                modal.style.display = 'flex';
                countdownEl.textContent = Math.max(1, Math.ceil(remaining / 1000));
            }
        }, 1000);
    })();
    </script>
    <?php endif; ?>
</body>
</html>
