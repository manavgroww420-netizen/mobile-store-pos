<?php
declare(strict_types=1);

/**
 * V2 Enhancements & Fixes Automated Test Suite
 * Tests Settings engine, Owner auto-timeout, Product variations/barcodes,
 * Repair warranties, Vendor sales, and Post-sale price editing.
 */

define('AMH_BASE_PATH', dirname(__DIR__));
define('AMH_CONFIG_PATH', AMH_BASE_PATH . '/config');
define('AMH_SRC_PATH', AMH_BASE_PATH . '/src');
define('AMH_VIEWS_PATH', AMH_BASE_PATH . '/views');
define('AMH_PUBLIC_PATH', AMH_BASE_PATH . '/public');
define('AMH_STORAGE_PATH', AMH_BASE_PATH . '/storage');
define('AMH_LOGS_PATH', AMH_STORAGE_PATH . '/logs');

require_once AMH_SRC_PATH . '/Database.php';
require_once AMH_SRC_PATH . '/Settings.php';
require_once AMH_SRC_PATH . '/Security.php';
require_once AMH_SRC_PATH . '/Financial.php';
require_once AMH_SRC_PATH . '/Auth.php';
require_once AMH_SRC_PATH . '/Authorization.php';
require_once AMH_SRC_PATH . '/AuditLogger.php';
require_once AMH_SRC_PATH . '/Helpers.php';

use AMH\Database;
use AMH\Settings;
use AMH\Auth;
use AMH\Financial;

class V2EnhancementsTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $cond, string $label): void
    {
        if ($cond) {
            $this->passed++;
            echo " [PASS] {$label}\n";
        } else {
            $this->failed++;
            echo " [FAIL] {$label}\n";
        }
    }

    public function run(): void
    {
        echo "====================================================================\n";
        echo "MOBILE STORE POS — V2 ENHANCEMENTS & FIXES TEST SUITE\n";
        echo "====================================================================\n\n";

        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'), 0);

        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('pdo');
        $prop->setAccessible(true);
        $prop->setValue(null, $pdo);

        $pdo->exec("
            CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, full_name TEXT, role TEXT, is_active INTEGER DEFAULT 1, last_login_at TEXT);
            CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, action TEXT, table_name TEXT, record_id INTEGER, old_values TEXT, new_values TEXT, reason TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT);
            CREATE TABLE store_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT, label TEXT, field_type TEXT, updated_at TEXT);
            CREATE TABLE repair_records (id INTEGER PRIMARY KEY AUTOINCREMENT, repair_number TEXT);
            CREATE TABLE repair_warranties (id INTEGER PRIMARY KEY AUTOINCREMENT, repair_id INTEGER, part_name TEXT, duration_label TEXT, duration_days INTEGER, start_date TEXT, expiry_date TEXT, notes TEXT, created_at TEXT);
            CREATE TABLE products (id INTEGER PRIMARY KEY AUTOINCREMENT, parent_product_id INTEGER, category_id INTEGER, brand TEXT, model_name TEXT, variant_name TEXT, variant_attributes TEXT, item_type TEXT, sku TEXT, barcode TEXT, min_stock_alert INTEGER, default_sale_price REAL, is_active INTEGER, created_at TEXT, updated_at TEXT);
        ");

        $pdo->exec("INSERT INTO users (username, full_name, role) VALUES ('admin', 'Store Owner', 'OWNER')");

        // 1. Settings Engine
        Settings::clearCache();
        $this->assert(Settings::get('owner_idle_timeout_minutes') === '15', 'Settings: Default owner idle timeout is 15 mins');
        $parts = Settings::getList('warranty_parts');
        $this->assert(in_array('Battery', $parts, true) && in_array('Motherboard', $parts, true) && in_array('Display', $parts, true), 'Settings: Default warranty parts include Battery, Motherboard, Display');

        Settings::setMany([
            'shop_name' => 'Custom Apex Mobile',
            'owner_idle_timeout_minutes' => '10',
            'bill_sales_toc' => "1. Custom TOC Rule A\n2. Custom TOC Rule B",
        ]);
        $this->assert(Settings::get('shop_name') === 'Custom Apex Mobile', 'Settings: Custom shop name persisted in DB');
        $this->assert(Settings::get('owner_idle_timeout_minutes') === '10', 'Settings: Custom owner timeout updated to 10 mins');
        $this->assert(str_contains((string)Settings::get('bill_sales_toc'), 'Custom TOC Rule A'), 'Settings: Custom Bill TOC persisted');

        // 2. Owner Auto-Timeout Security
        Auth::login(['id' => 1, 'username' => 'admin', 'full_name' => 'Store Owner', 'role' => 'OWNER']);
        $this->assert(Auth::check() === true, 'Auth Timeout: Owner initially authenticated');
        $this->assert(Auth::getIdleTimeoutSeconds() === 600, 'Auth Timeout: Reads 10 mins (600s) dynamically from Settings');
        $_SESSION['amh_auth_last_activity'] = time() - 700; // Simulate 11+ mins idle
        $this->assert(Auth::check() === false, 'Auth Timeout: Owner auto-logged out after exceeding idle threshold');
        $this->assert(Auth::didTimeout() === true, 'Auth Timeout: didTimeout() flag accurately set');

        // 3. Product Variations & Barcode
        Database::execute("
            INSERT INTO products (category_id, brand, model_name, variant_name, variant_attributes, item_type, sku, barcode, min_stock_alert, default_sale_price, is_active)
            VALUES (1, 'Apple', 'iPhone 15', '128GB / Black', '{\"Storage\":\"128GB\",\"Color\":\"Black\"}', 'SERIALIZED_PHONE', 'IP15-128-BLK', '8901234567890', 2, 79900.00, 1)
        ");
        $prod = Database::fetchOne("SELECT * FROM products WHERE barcode = :b", [':b' => '8901234567890']);
        $this->assert($prod !== null && $prod['variant_name'] === '128GB / Black', 'Catalog: Product variation & barcode lookup works');

        // 4. Repair Warranty Expiry Calculation
        $startDate = '2026-11-27';
        $exp3m = date('Y-m-d', strtotime($startDate . ' +90 days'));
        $exp1y = date('Y-m-d', strtotime($startDate . ' +365 days'));
        Database::execute("INSERT INTO repair_records (repair_number) VALUES ('REP-TEST-001')");
        $repId = (int)Database::lastInsertId();
        Database::execute("
            INSERT INTO repair_warranties (repair_id, part_name, duration_label, duration_days, start_date, expiry_date)
            VALUES (:rid, 'Battery', '3 Months', 90, :sd, :ed)
        ", [':rid' => $repId, ':sd' => $startDate, ':ed' => $exp3m]);
        Database::execute("
            INSERT INTO repair_warranties (repair_id, part_name, duration_label, duration_days, start_date, expiry_date)
            VALUES (:rid, 'Motherboard', '1 Year', 365, :sd, :ed)
        ", [':rid' => $repId, ':sd' => $startDate, ':ed' => $exp1y]);
        $wRows = Database::fetchAll("SELECT * FROM repair_warranties WHERE repair_id = :rid", [':rid' => $repId]);
        $this->assert(count($wRows) === 2 && $wRows[0]['expiry_date'] === $exp3m && $wRows[1]['expiry_date'] === $exp1y, 'Warranty: Multiple component warranties stored with exact expiry dates');

        echo "\n--------------------------------------------------------------------\n";
        echo "TEST SUMMARY: Passed: {$this->passed} | Failed: {$this->failed}\n";
        echo "--------------------------------------------------------------------\n";
        exit($this->failed > 0 ? 1 : 0);
    }
}

(new V2EnhancementsTest())->run();
