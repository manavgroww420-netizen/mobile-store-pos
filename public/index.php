<?php
declare(strict_types=1);

// Route static files directly when running under PHP built-in CLI server
if (php_sapi_name() === 'cli-server') {
    $urlPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($urlPath !== '/' && file_exists(__DIR__ . $urlPath)) {
        return false;
    }
}

/**
 * MOBILE STORE POS & INVENTORY MANAGEMENT SYSTEM
 * Front Controller & Application Bootstrap
 *
 * File: public/index.php
 */

// Define application base path constants
defined('AMH_BASE_PATH') or define('AMH_BASE_PATH', dirname(__DIR__));
defined('AMH_CONFIG_PATH') or define('AMH_CONFIG_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'config');
defined('AMH_SRC_PATH') or define('AMH_SRC_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'src');
defined('AMH_VIEWS_PATH') or define('AMH_VIEWS_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'views');
defined('AMH_PUBLIC_PATH') or define('AMH_PUBLIC_PATH', __DIR__);
defined('AMH_STORAGE_PATH') or define('AMH_STORAGE_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'storage');
defined('AMH_LOGS_PATH') or define('AMH_LOGS_PATH', AMH_STORAGE_PATH . DIRECTORY_SEPARATOR . 'logs');

// Load Core Foundation Classes
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'ErrorHandler.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Database.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Settings.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Party.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Security.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Financial.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'RateLimiter.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Auth.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Authorization.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'AuditLogger.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'View.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Router.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Helpers.php';

// Load Controllers
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'AuthController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'UserController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'CategoryController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'ProductController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'InventoryController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'PhoneController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'ImeiController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'PartyController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'VendorController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'PurchaseController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'SaleController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'RepairController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'ReturnController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'LedgerController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'ProfitLossController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'ReportController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'DashboardController.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'SettingsController.php';

// Load Configuration
$config = require AMH_CONFIG_PATH . DIRECTORY_SEPARATOR . 'config.php';

// Register Global Error & Exception Handlers
AMH\ErrorHandler::register(
    $config['app']['debug'] ?? true,
    $config['logging']['error_file'] ?? ''
);

// Initialize Hardened Session & Emit Hardened Security Headers
AMH\Auth::startSession();
AMH\Security::sendSecurityHeaders();

// Define Routes
use AMH\Router;
use AMH\View;
use AMH\Auth;
use AMH\Database;
use AMH\Security;
use AMH\Controllers\AuthController;
use AMH\Controllers\UserController;
use AMH\Controllers\CategoryController;
use AMH\Controllers\ProductController;
use AMH\Controllers\InventoryController;
use AMH\Controllers\PhoneController;
use AMH\Controllers\ImeiController;
use AMH\Controllers\PartyController;
use AMH\Controllers\VendorController;
use AMH\Controllers\PurchaseController;
use AMH\Controllers\SaleController;
use AMH\Controllers\RepairController;
use AMH\Controllers\ReturnController;
use AMH\Controllers\LedgerController;
use AMH\Controllers\ProfitLossController;
use AMH\Controllers\ReportController;
use AMH\Controllers\DashboardController;
use AMH\Controllers\SettingsController;

// --- Barcode / QR / IMEI Scanner API Lookup ---
Router::get('/api/scanner/lookup', function () {
    Auth::requireLogin();
    header('Content-Type: application/json; charset=utf-8');

    $code = trim((string)($_GET['code'] ?? ''));
    if ($code === '') {
        echo json_encode(['found' => false]);
        return;
    }

    // 1. Check In-Stock Serialized Phone by IMEI-1, IMEI-2, or Serial Number
    $phone = Database::fetchOne("
        SELECT ph.id AS phone_id, ph.product_id, ph.phone_type, ph.ram, ph.storage, ph.color,
               ph.expected_sale_price, d.imei_1, d.imei_2, d.serial_number,
               pr.brand, pr.model_name, pr.default_sale_price
        FROM phones ph
        JOIN devices d ON d.id = ph.device_id
        JOIN products pr ON pr.id = ph.product_id
        WHERE ph.status = 'IN_STOCK'
          AND (d.imei_1 = :c1 OR d.imei_2 = :c2 OR d.serial_number = :c3)
        LIMIT 1
    ", [':c1' => $code, ':c2' => $code, ':c3' => $code]);

    if ($phone) {
        $price = (float)($phone['expected_sale_price'] ?: ($phone['default_sale_price'] ?: 0));
        echo json_encode([
            'found' => true,
            'type'  => 'SERIALIZED_PHONE',
            'item'  => [
                'phone_id'   => (int)$phone['phone_id'],
                'product_id' => (int)$phone['product_id'],
                'label'      => trim($phone['brand'] . ' ' . $phone['model_name']),
                'imei_1'     => $phone['imei_1'],
                'phone_type' => $phone['phone_type'],
                'storage'    => $phone['storage'],
                'price'      => number_format($price, 2, '.', ''),
            ],
        ]);
        return;
    }

    // 2. Check Active Product by Barcode or SKU
    $product = null;
    try {
        $product = Database::fetchOne("
            SELECT p.id, p.brand, p.model_name, p.variant_name, p.item_type, p.sku, p.barcode,
                   p.default_sale_price, COALESCE(s.quantity, 0) AS stock_qty,
                   COALESCE(s.avg_unit_cost, 0.00) AS avg_unit_cost
            FROM products p
            LEFT JOIN inventory_stock s ON s.product_id = p.id
            WHERE p.is_active = 1 AND (p.barcode = :c1 OR p.sku = :c2)
            LIMIT 1
        ", [':c1' => $code, ':c2' => $code]);
    } catch (\Throwable) {
        $product = Database::fetchOne("
            SELECT p.id, p.brand, p.model_name, p.item_type, p.sku,
                   p.default_sale_price, COALESCE(s.quantity, 0) AS stock_qty,
                   COALESCE(s.avg_unit_cost, 0.00) AS avg_unit_cost
            FROM products p
            LEFT JOIN inventory_stock s ON s.product_id = p.id
            WHERE p.is_active = 1 AND p.sku = :c1
            LIMIT 1
        ", [':c1' => $code]);
    }

    if ($product) {
        $label = trim($product['brand'] . ' ' . $product['model_name'] . (!empty($product['variant_name']) ? ' (' . $product['variant_name'] . ')' : ''));
        echo json_encode([
            'found' => true,
            'type'  => $product['item_type'],
            'item'  => [
                'product_id' => (int)$product['id'],
                'label'      => $label,
                'sku'        => $product['sku'],
                'stock_qty'  => (int)$product['stock_qty'],
                'price'      => number_format((float)($product['default_sale_price'] ?: 0), 2, '.', ''),
                'avg_cost'   => number_format((float)($product['avg_unit_cost'] ?: 0), 2, '.', ''),
            ],
        ]);
        return;
    }

    echo json_encode(['found' => false]);
});

// --- Phase D JSON APIs: Parties, Quick Product, and IMEI Lookup ---
Router::post('/api/parties/quick-create', function () {
    header('Content-Type: application/json; charset=utf-8');
    if (!Auth::check()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
        return;
    }

    $input = $_POST;
    if (empty($input)) {
        $raw = file_get_contents('php://input');
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }

    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!Security::validateCsrfToken(is_string($csrf) ? $csrf : null)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token.']);
        return;
    }

    $allowed = Authorization::hasPermission('perform_sales')
        || Authorization::hasPermission('manage_purchases')
        || Authorization::hasPermission('manage_repairs')
        || Authorization::hasPermission('buy_used_phones')
        || Authorization::hasPermission('manage_inventory')
        || Authorization::hasPermission('manage_vendors');
    if (!$allowed) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Permission denied.']);
        return;
    }

    $displayName  = trim((string)($input['display_name'] ?? ''));
    $phone        = trim((string)($input['phone'] ?? ''));
    $businessName = trim((string)($input['business_name'] ?? ''));
    $isCustomer   = isset($input['is_customer']) ? ((int)$input['is_customer'] ? 1 : 0) : 1;
    $isSupplier   = isset($input['is_supplier']) ? ((int)$input['is_supplier'] ? 1 : 0) : 0;

    if ($displayName === '' || strlen($displayName) > 120) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Party name is required (max 120 chars).']);
        return;
    }
    if ($phone !== '' && !Security::validatePhone($phone)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Phone must be 10 to 15 digits.']);
        return;
    }

    try {
        $partyId = \AMH\Party::findOrCreate([
            'display_name'  => $displayName,
            'business_name' => $businessName !== '' ? $businessName : null,
            'phone'         => $phone !== '' ? $phone : null,
            'is_customer'   => $isCustomer,
            'is_supplier'   => $isSupplier,
        ]);
        $party = \AMH\Party::findById($partyId);
        $party['balances'] = \AMH\Party::balances($partyId);
        echo json_encode(['ok' => true, 'party' => $party]);
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to create party: ' . $e->getMessage()]);
    }
});

Router::get('/api/parties/search', function () {
    header('Content-Type: application/json; charset=utf-8');
    if (!Auth::check()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
        return;
    }

    $q    = trim((string)($_GET['q'] ?? ''));
    $role = isset($_GET['role']) && $_GET['role'] !== '' ? strtolower(trim((string)$_GET['role'])) : null;
    if (!in_array($role, ['customer', 'supplier', null], true)) {
        $role = null;
    }

    if (mb_strlen($q) < 2) {
        echo json_encode(['ok' => true, 'parties' => []]);
        return;
    }

    $matches = \AMH\Party::search($q, $role, 10);
    $out = [];
    foreach ($matches as $m) {
        $pid = (int)$m['id'];
        $bal = \AMH\Party::balances($pid);
        $out[] = [
            'id'            => $pid,
            'display_name'  => $m['display_name'],
            'business_name' => $m['business_name'],
            'phone'         => $m['phone'],
            'is_customer'   => (int)$m['is_customer'],
            'is_supplier'   => (int)$m['is_supplier'],
            'balances'      => $bal,
        ];
    }

    echo json_encode(['ok' => true, 'parties' => $out]);
});

Router::post('/api/products/quick-create', function () {
    header('Content-Type: application/json; charset=utf-8');
    if (!Auth::check()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
        return;
    }

    $input = $_POST;
    if (empty($input)) {
        $raw = file_get_contents('php://input');
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }

    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!Security::validateCsrfToken(is_string($csrf) ? $csrf : null)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token.']);
        return;
    }

    $allowed = Authorization::hasPermission('manage_catalog')
        || Authorization::hasPermission('manage_inventory')
        || Authorization::hasPermission('manage_purchases')
        || Authorization::hasPermission('buy_used_phones');
    if (!$allowed) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Permission denied.']);
        return;
    }

    $brand     = trim((string)($input['brand'] ?? ''));
    $modelName = trim((string)($input['model_name'] ?? ''));
    $itemType  = strtoupper(trim((string)($input['item_type'] ?? 'SERIALIZED_PHONE')));
    if (!in_array($itemType, ['SERIALIZED_PHONE', 'ACCESSORY'], true)) {
        $itemType = 'SERIALIZED_PHONE';
    }
    $categoryId = (int)($input['category_id'] ?? 0);
    $sku        = trim((string)($input['sku'] ?? ''));
    $barcode    = trim((string)($input['barcode'] ?? ''));
    $variant    = trim((string)($input['variant_name'] ?? ''));
    $salePrice  = isset($input['default_sale_price']) && $input['default_sale_price'] !== '' ? (float)$input['default_sale_price'] : null;

    if ($brand === '' || $modelName === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Brand and Model Name are required.']);
        return;
    }

    if ($categoryId <= 0) {
        $catRow = Database::fetchOne("SELECT id FROM categories WHERE is_active = 1 ORDER BY id ASC LIMIT 1");
        $categoryId = $catRow ? (int)$catRow['id'] : 1;
    }

    if ($sku === '') {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', substr($brand, 0, 4))) ?: 'SKU';
        $sku = $prefix . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    $dupSku = Database::fetchOne("SELECT id FROM products WHERE sku = :sku LIMIT 1", [':sku' => $sku]);
    if ($dupSku) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => "SKU '{$sku}' already exists."]);
        return;
    }

    if ($barcode !== '') {
        $dupBar = Database::fetchOne("SELECT id FROM products WHERE barcode = :bc LIMIT 1", [':bc' => $barcode]);
        if ($dupBar) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => "Barcode '{$barcode}' already exists."]);
            return;
        }
    }

    try {
        $prodId = Database::transaction(function () use ($categoryId, $itemType, $sku, $barcode, $brand, $modelName, $variant, $salePrice) {
            Database::execute("
                INSERT INTO products (
                    category_id, item_type, sku, barcode, brand, model_name,
                    variant_name, default_sale_price, is_active, created_at, updated_at
                ) VALUES (
                    :cid, :itype, :sku, :bc, :brand, :model,
                    :var, :price, 1, NOW(), NOW()
                )
            ", [
                ':cid'   => $categoryId,
                ':itype' => $itemType,
                ':sku'   => $sku,
                ':bc'    => $barcode !== '' ? $barcode : null,
                ':brand' => $brand,
                ':model' => $modelName,
                ':var'   => $variant !== '' ? $variant : null,
                ':price' => $salePrice !== null ? \AMH\Financial::toDecimal($salePrice) : null,
            ]);
            $newId = (int)Database::lastInsertId();
            if ($itemType === 'ACCESSORY') {
                Database::execute("
                    INSERT INTO inventory_stock (product_id, quantity, avg_unit_cost, updated_at)
                    VALUES (:pid, 0, 0.00, NOW())
                ", [':pid' => $newId]);
            }
            \AMH\AuditLogger::log('PRODUCT_CREATED', 'products', $newId, null, [
                'sku'        => $sku,
                'brand'      => $brand,
                'model_name' => $modelName,
                'item_type'  => $itemType,
            ], "Quick-created product {$brand} {$modelName} ({$sku})");
            return $newId;
        });

        $product = Database::fetchOne("SELECT id, category_id, item_type, sku, barcode, brand, model_name, variant_name, default_sale_price FROM products WHERE id = :id", [':id' => $prodId]);
        echo json_encode(['ok' => true, 'product' => $product]);
    } catch (\Throwable $e) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Could not create product: ' . $e->getMessage()]);
    }
});

Router::get('/api/phones/by-imei', function () {
    header('Content-Type: application/json; charset=utf-8');
    if (!Auth::check()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
        return;
    }

    $imei = trim((string)($_GET['imei'] ?? ''));
    if ($imei === '') {
        echo json_encode(['ok' => true, 'found' => false]);
        return;
    }

    $row = Database::fetchOne("
        SELECT d.id AS device_id, d.imei_1, d.imei_2, d.serial_number,
               ph.id AS phone_id, ph.product_id, ph.phone_type, ph.status,
               ph.ram, ph.storage, ph.color, ph.expected_sale_price,
               pr.brand, pr.model_name
        FROM devices d
        LEFT JOIN phones ph ON ph.id = d.active_phone_id
        LEFT JOIN products pr ON pr.id = ph.product_id
        WHERE d.imei_1 = :i1 OR d.imei_2 = :i2 OR d.serial_number = :sn
        LIMIT 1
    ", [':i1' => $imei, ':i2' => $imei, ':sn' => $imei]);

    if (!$row) {
        echo json_encode(['ok' => true, 'found' => false]);
        return;
    }

    $lastSale = null;
    if (!empty($row['phone_id'])) {
        $lastSale = Database::fetchOne("
            SELECT s.party_id, COALESCE(pt.display_name, s.customer_name) AS customer_name,
                   COALESCE(pt.phone, s.customer_phone) AS customer_phone
            FROM sale_items si
            JOIN sales s ON s.id = si.sale_id
            LEFT JOIN parties pt ON pt.id = s.party_id
            WHERE si.phone_id = :pid AND s.is_voided = 0
            ORDER BY s.id DESC
            LIMIT 1
        ", [':pid' => (int)$row['phone_id']]);
    }

    echo json_encode([
        'ok'             => true,
        'found'          => true,
        'device_id'      => (int)$row['device_id'],
        'phone_id'       => $row['phone_id'] ? (int)$row['phone_id'] : null,
        'product_id'     => $row['product_id'] ? (int)$row['product_id'] : null,
        'brand'          => $row['brand'] ?? null,
        'model_name'     => $row['model_name'] ?? null,
        'imei_1'         => $row['imei_1'],
        'imei_2'         => $row['imei_2'],
        'serial_number'  => $row['serial_number'],
        'ram'            => $row['ram'],
        'storage'        => $row['storage'],
        'color'          => $row['color'],
        'status'         => $row['status'],
        'phone_type'     => $row['phone_type'],
        'party_id'       => $lastSale && $lastSale['party_id'] ? (int)$lastSale['party_id'] : null,
        'customer_name'  => $lastSale['customer_name'] ?? null,
        'customer_phone' => $lastSale['customer_phone'] ?? null,
    ]);
});

// --- Store Settings Routes (Owner Only) ---
Router::get('/settings', [SettingsController::class, 'index']);
Router::post('/settings', [SettingsController::class, 'update']);

// --- Authentication Routes ---
Router::get('/login', [AuthController::class, 'showLogin']);
Router::post('/login', [AuthController::class, 'login']);
Router::post('/logout', [AuthController::class, 'logout']);

// --- Protected Core Home / Executive Command Center (Prompt 12) ---
Router::get('/', [DashboardController::class, 'index']);
Router::get('/index.php', [DashboardController::class, 'index']);
Router::get('/index.html', function() {
    Security::safeRedirect('/');
});
Router::get('/dashboard', [DashboardController::class, 'index']);

Router::get('/foundation', function() use ($config) {
    Auth::requireLogin('/login');

    $dbConnected = false;
    $dbError = null;
    $tableCount = 0;

    try {
        $pdo = Database::getConnection();
        $dbConnected = true;
        $tables = Database::fetchAll("SHOW TABLES");
        $tableCount = count($tables);
    } catch (\Throwable $e) {
        $dbError = $e->getMessage();
    }

    View::render('home/index', [
        'pageTitle'    => 'System Foundation Status',
        'dbConnected'  => $dbConnected,
        'dbError'      => $dbError,
        'tableCount'   => $tableCount,
        'phpVersion'   => PHP_VERSION,
        'serverTime'   => date('Y-m-d H:i:s T'),
        'timezone'     => date_default_timezone_get(),
        'appConfig'    => $config['app'],
    ], 'main');
});

// --- User Profile & Self Password Change ---
Router::get('/profile/change-password', [UserController::class, 'showChangePassword']);
Router::post('/profile/change-password', [UserController::class, 'changePassword']);

// --- User & Permission Management (Restricted to manage_users / Owner) ---
Router::get('/users', [UserController::class, 'index']);
Router::get('/users/create', [UserController::class, 'create']);
Router::post('/users/create', [UserController::class, 'store']);
Router::get('/users/{id}/edit', [UserController::class, 'edit']);
Router::post('/users/{id}/edit', [UserController::class, 'update']);
Router::post('/users/{id}/toggle-status', [UserController::class, 'toggleStatus']);
Router::get('/users/{id}/reset-password', [UserController::class, 'showResetPassword']);
Router::post('/users/{id}/reset-password', [UserController::class, 'resetPassword']);
Router::get('/users/{id}/permissions', [UserController::class, 'showPermissions']);
Router::post('/users/{id}/permissions', [UserController::class, 'updatePermissions']);

// --- Category Management Routes ---
Router::get('/categories', [CategoryController::class, 'index']);
Router::get('/categories/create', [CategoryController::class, 'create']);
Router::post('/categories/create', [CategoryController::class, 'store']);
Router::get('/categories/{id}/edit', [CategoryController::class, 'edit']);
Router::post('/categories/{id}/edit', [CategoryController::class, 'update']);
Router::post('/categories/{id}/toggle-status', [CategoryController::class, 'toggleStatus']);
Router::post('/categories/{id}/delete', [CategoryController::class, 'delete']);

// --- Product Catalog Management Routes ---
Router::get('/products', [ProductController::class, 'index']);
Router::get('/products/create', [ProductController::class, 'create']);
Router::post('/products/create', [ProductController::class, 'store']);
Router::get('/products/bulk-create', [ProductController::class, 'bulkCreate']);
Router::post('/products/bulk-create', [ProductController::class, 'bulkStore']);
Router::get('/products/{id}', [ProductController::class, 'show']);
Router::get('/products/{id}/edit', [ProductController::class, 'edit']);
Router::post('/products/{id}/edit', [ProductController::class, 'update']);
Router::post('/products/{id}/toggle-status', [ProductController::class, 'toggleStatus']);

// --- Inventory & Stock Ledger Routes ---
Router::get('/inventory', [InventoryController::class, 'index']);
Router::get('/inventory/{id}/adjust', [InventoryController::class, 'showAdjust']);
Router::post('/inventory/{id}/adjust', [InventoryController::class, 'adjust']);

// --- Serialized Mobile Management Routes (Prompt 4) ---
Router::get('/phones', [PhoneController::class, 'index']);
Router::get('/phones/new', [PhoneController::class, 'indexNew']);
Router::get('/phones/used', [PhoneController::class, 'indexUsed']);
Router::get('/phones/create-new', [PhoneController::class, 'createNew']);
Router::post('/phones/create-new', [PhoneController::class, 'storeNew']);
Router::get('/phones/new/create', [PhoneController::class, 'createNew']);
Router::post('/phones/new/create', [PhoneController::class, 'storeNew']);
Router::get('/phones/create-used', [PhoneController::class, 'createUsed']);
Router::post('/phones/create-used', [PhoneController::class, 'storeUsed']);
Router::get('/phones/{id}/kyc/{side}', [PhoneController::class, 'viewKycPhoto']);
Router::get('/phones/used/create', [PhoneController::class, 'createUsed']);
Router::post('/phones/used/create', [PhoneController::class, 'storeUsed']);
Router::get('/phones/{id}', [PhoneController::class, 'show']);
Router::post('/phones/{id}/reveal-id', [PhoneController::class, 'revealAadhaar']);
Router::get('/phones/{id}/costs/create', [PhoneController::class, 'showAddCost']);
Router::post('/phones/{id}/costs/create', [PhoneController::class, 'addCost']);

// --- Dedicated Counter IMEI Search Tool ---
Router::get('/imei', [ImeiController::class, 'search']);

// --- Customers Directory & Unified Parties Routes ---
Router::get('/customers', [PartyController::class, 'customersIndex']);
Router::get('/customers/create', [PartyController::class, 'create']);
Router::post('/customers/create', [PartyController::class, 'store']);
Router::get('/customers/{id}', [PartyController::class, 'show']);
Router::get('/customers/{id}/edit', [PartyController::class, 'edit']);
Router::post('/customers/{id}/edit', [PartyController::class, 'update']);
Router::post('/customers/{id}/toggle-status', [PartyController::class, 'toggleStatus']);
Router::post('/customers/{id}/delete', [PartyController::class, 'delete']);

Router::get('/parties', [PartyController::class, 'index']);
Router::get('/parties/create', [PartyController::class, 'create']);
Router::post('/parties/create', [PartyController::class, 'store']);
Router::get('/parties/{id}', [PartyController::class, 'show']);
Router::get('/parties/{id}/edit', [PartyController::class, 'edit']);
Router::post('/parties/{id}/edit', [PartyController::class, 'update']);

// --- Vendor Management Routes (Prompt 5) ---
Router::get('/vendors', [VendorController::class, 'index']);
Router::get('/vendors/create', [VendorController::class, 'create']);
Router::post('/vendors/create', [VendorController::class, 'store']);
Router::get('/vendors/{id}', [VendorController::class, 'show']);
Router::get('/vendors/{id}/edit', [VendorController::class, 'edit']);
Router::post('/vendors/{id}/edit', [VendorController::class, 'update']);
Router::post('/vendors/{id}/toggle-status', [VendorController::class, 'toggleStatus']);
Router::post('/vendors/{id}/delete', [VendorController::class, 'delete']);

// --- Purchase & Consignment Procurement Routes (Prompt 5) ---
Router::get('/purchases', [PurchaseController::class, 'index']);
Router::get('/purchases/create', [PurchaseController::class, 'create']);
Router::post('/purchases/create', [PurchaseController::class, 'store']);
Router::get('/purchases/bulk-create', [PurchaseController::class, 'bulkCreate']);
Router::post('/purchases/bulk-create', [PurchaseController::class, 'bulkStore']);
Router::get('/purchases/{id}', [PurchaseController::class, 'show']);
Router::get('/purchases/{id}/payments/create', [PurchaseController::class, 'showRecordPayment']);
Router::post('/purchases/{id}/payments/create', [PurchaseController::class, 'recordPayment']);

// --- Counter Sales & Customer Credit Routes (Prompt 6) ---
Router::get('/sales', [SaleController::class, 'index']);
Router::get('/sales/create', [SaleController::class, 'create']);
Router::post('/sales/create', [SaleController::class, 'store']);
Router::get('/sales/{id}', [SaleController::class, 'show']);
Router::post('/sales/{id}/edit-prices', [SaleController::class, 'editPrices']);
Router::get('/sales/{id}/payments/create', [SaleController::class, 'showRecordPayment']);
Router::post('/sales/{id}/payments/create', [SaleController::class, 'recordPayment']);
Router::get('/sales/{id}/return', [ReturnController::class, 'create']);
Router::post('/sales/{id}/return', [ReturnController::class, 'store']);
Router::post('/sales/{id}/void', [ReturnController::class, 'voidSale']);
Router::get('/returns', [ReturnController::class, 'index']);
Router::get('/returns/{id}', [ReturnController::class, 'show']);
// --- Repair Records & Phone Refurbishment Routes (Prompt 7) ---
Router::get('/repairs', [RepairController::class, 'index']);
Router::get('/repairs/customer/create', [RepairController::class, 'createCustomerRepair']);
Router::post('/repairs/customer/create', [RepairController::class, 'storeCustomerRepair']);
Router::post('/repairs/customer', [RepairController::class, 'storeCustomerRepair']);
Router::get('/repairs/refurbish/create', [RepairController::class, 'createRefurbishment']);
Router::post('/repairs/refurbish/create', [RepairController::class, 'storeRefurbishment']);
Router::post('/repairs/refurbish', [RepairController::class, 'storeRefurbishment']);
Router::get('/repairs/{id}', [RepairController::class, 'show']);
Router::get('/repairs/{id}/payments/create', [RepairController::class, 'showRecordPayment']);
Router::post('/repairs/{id}/payments/create', [RepairController::class, 'recordPayment']);
Router::post('/repairs/{id}/payments', [RepairController::class, 'recordPayment']);

// --- Customer Credit Ledger & Vendor Payables Routes (Prompt 9) ---
Router::get('/ledgers/customers', [LedgerController::class, 'customers']);
Router::get('/ledgers/customers/{identifier}', [LedgerController::class, 'customerStatement']);
Router::get('/ledgers/customers/{identifier}/settle', [LedgerController::class, 'showSettleCustomer']);
Router::post('/ledgers/customers/{identifier}/settle', [LedgerController::class, 'settleCustomer']);

Router::get('/ledgers/vendors', [LedgerController::class, 'vendors']);
Router::get('/ledgers/vendors/{id}', [LedgerController::class, 'vendorStatement']);
Router::get('/ledgers/vendors/{id}/settle', [LedgerController::class, 'showSettleVendor']);
Router::post('/ledgers/vendors/{id}/settle', [LedgerController::class, 'settleVendor']);

Router::get('/ledgers/payments', [LedgerController::class, 'payments']);
Router::get('/payments', function() {
    \AMH\Security::safeRedirect('/ledgers/payments');
});
Router::get('/credit', function() {
    \AMH\Security::safeRedirect('/ledgers/customers');
});

// --- Profit & Loss (P&L) Routes (Prompt 10) ---
Router::get('/profit-loss', [ProfitLossController::class, 'index']);
Router::get('/profit-loss/print', [ProfitLossController::class, 'print']);

// --- Management Reports & Native Export Engine Routes (Prompt 11) ---
Router::get('/reports', [ReportController::class, 'index']);
Router::get('/reports/sales', [ReportController::class, 'sales']);
Router::get('/reports/inventory', [ReportController::class, 'inventory']);
Router::get('/reports/mobiles', [ReportController::class, 'mobiles']);
Router::get('/reports/credit', [ReportController::class, 'credit']);
Router::get('/reports/purchases', [ReportController::class, 'purchases']);
Router::get('/reports/repairs', [ReportController::class, 'repairs']);
Router::get('/reports/daily-close', [ReportController::class, 'dailyClose']);

// --- Comprehensive Production Health & Diagnostic Endpoint (Prompt 12) ---
Router::get('/health', function() {
    header('Content-Type: application/json; charset=UTF-8');
    $dbOk = false;
    $dbError = null;
    $tables = [];

    try {
        Database::getConnection();
        $dbOk = true;
        // Check core tables
        $tables = Database::fetchAll("SHOW TABLES");
    } catch (\Throwable $e) {
        $dbOk = false;
        $dbError = $e->getMessage();
    }

    $storageWritable = is_writable(AMH_STORAGE_PATH);
    $logsWritable    = is_writable(AMH_LOGS_PATH);
    $phpCompatible   = version_compare(PHP_VERSION, '8.2.0', '>=');

    $isHealthy = $dbOk && $storageWritable && $logsWritable && $phpCompatible;

    echo json_encode([
        'status'           => $isHealthy ? 'healthy' : 'degraded',
        'application'      => $config['app']['name'] ?? 'Mobile Hub POS',
        'shop_location'    => $config['app']['address'] ?? '',
        'tax_policy'       => 'Zero GST Sitewide (Strictly Enforced)',
        'php_version'      => PHP_VERSION,
        'php_compatible'   => $phpCompatible,
        'database'         => $dbOk ? 'connected' : 'disconnected',
        'database_tables'  => count($tables),
        'storage_writable' => $storageWritable,
        'logs_writable'    => $logsWritable,
        'timezone'         => date_default_timezone_get(),
        'server_time'      => date('Y-m-d H:i:s T'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
});

// Dispatch the Request
Router::dispatch();
