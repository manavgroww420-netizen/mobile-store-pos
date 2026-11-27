<?php
declare(strict_types=1);

namespace AMH;

/**
 * Dynamic Store Settings Engine
 *
 * Centralizes all customizable shop metadata, security timeouts, warranty options,
 * catalog variation attributes, and bill Terms & Conditions (TOC) in the database
 * with automatic fallback to config/config.php (.env).
 */
class Settings
{
    private static ?array $cache = null;

    /**
     * Canonical default definitions for all customizable settings.
     */
    public static function defaults(): array
    {
        $cfg = file_exists(AMH_CONFIG_PATH . DIRECTORY_SEPARATOR . 'config.php')
            ? (require AMH_CONFIG_PATH . DIRECTORY_SEPARATOR . 'config.php')
            : [];
        $app = $cfg['app'] ?? [];

        return [
            'shop_name' => [
                'value' => (string)($app['name'] ?? 'Mobile Hub POS'),
                'group' => 'shop',
                'label' => 'Shop / Business Name',
                'type'  => 'text',
            ],
            'shop_tagline' => [
                'value' => (string)($app['tagline'] ?? 'A Complete Mobile & Electronics Store'),
                'group' => 'shop',
                'label' => 'Shop Tagline / Subtitle',
                'type'  => 'text',
            ],
            'shop_address' => [
                'value' => (string)($app['address'] ?? 'Commercial Market, Main Road'),
                'group' => 'shop',
                'label' => 'Shop Full Address',
                'type'  => 'textarea',
            ],
            'shop_phone' => [
                'value' => (string)($app['phone'] ?? '9800000000'),
                'group' => 'shop',
                'label' => 'Contact Phone Number(s)',
                'type'  => 'text',
            ],
            'shop_email' => [
                'value' => (string)($app['email'] ?? 'contact@mobilestore.local'),
                'group' => 'shop',
                'label' => 'Business Email',
                'type'  => 'text',
            ],
            'shop_currency_symbol' => [
                'value' => (string)($app['currency_symbol'] ?? '₹'),
                'group' => 'shop',
                'label' => 'Currency Symbol',
                'type'  => 'text',
            ],
            'owner_idle_timeout_minutes' => [
                'value' => '15',
                'group' => 'security',
                'label' => 'Owner Auto-Timeout (Minutes of Inactivity, 0 = Disabled)',
                'type'  => 'number',
            ],
            'staff_idle_timeout_minutes' => [
                'value' => '0',
                'group' => 'security',
                'label' => 'Staff Auto-Timeout (Minutes of Inactivity, 0 = Disabled)',
                'type'  => 'number',
            ],
            'kyc_required_for_vendors' => [
                'value' => '0',
                'group' => 'security',
                'label' => 'Require Aadhaar KYC when buying used phones from business dealers/vendors',
                'type'  => 'boolean',
            ],
            'warranty_parts' => [
                'value' => json_encode([
                    'Battery',
                    'Motherboard',
                    'Display',
                    'Charging Port',
                    'Speaker / Mic',
                    'Camera Module',
                    'Software',
                    'Full Device',
                ], JSON_UNESCAPED_UNICODE),
                'group' => 'warranty',
                'label' => 'Repair Warranty Parts / Components (one per line or JSON)',
                'type'  => 'json',
            ],
            'warranty_durations' => [
                'value' => json_encode([
                    ['label' => 'No Warranty', 'days' => 0],
                    ['label' => '1 Month', 'days' => 30],
                    ['label' => '3 Months', 'days' => 90],
                    ['label' => '6 Months', 'days' => 180],
                    ['label' => '1 Year', 'days' => 365],
                ], JSON_UNESCAPED_UNICODE),
                'group' => 'warranty',
                'label' => 'Repair Warranty Durations',
                'type'  => 'json',
            ],
            'catalog_variation_attributes' => [
                'value' => json_encode([
                    'RAM',
                    'Storage',
                    'Color',
                    'Wattage',
                    'Length',
                    'Connector',
                    'Edition',
                ], JSON_UNESCAPED_UNICODE),
                'group' => 'catalog',
                'label' => 'Product Variation Attributes',
                'type'  => 'json',
            ],
            'scanner_autofocus' => [
                'value' => '1',
                'group' => 'catalog',
                'label' => 'Auto-Focus Barcode / QR Scanner Input on POS',
                'type'  => 'boolean',
            ],
            'bill_sales_title' => [
                'value' => 'RETAIL SALE ESTIMATE / CASH SLIP',
                'group' => 'billing',
                'label' => 'Sales Bill Heading',
                'type'  => 'text',
            ],
            'bill_sales_toc' => [
                'value' => "1. Goods once sold cannot be returned without the original receipt slip.\n2. Manufacturer warranty applies only as per brand policy; physical or liquid damage is not covered.\n3. All disputes are subject to local jurisdiction only.",
                'group' => 'billing',
                'label' => 'Sales Bill Terms & Conditions (TOC)',
                'type'  => 'textarea',
            ],
            'bill_repair_title' => [
                'value' => 'SERVICE & REPAIR RECEIPT',
                'group' => 'billing',
                'label' => 'Repair Receipt Heading',
                'type'  => 'text',
            ],
            'bill_repair_toc' => [
                'value' => "1. Repair warranty covers ONLY the specific component listed above for the stated duration.\n2. Physical damage, liquid ingress, or third-party tampering voids repair warranty immediately.\n3. Please collect repaired devices within 15 days of completion; store is not liable for data loss.",
                'group' => 'billing',
                'label' => 'Repair Receipt Terms & Conditions (TOC)',
                'type'  => 'textarea',
            ],
            'bill_footer_text' => [
                'value' => 'THANK YOU FOR YOUR VISIT!',
                'group' => 'billing',
                'label' => 'Bill Footer Greeting',
                'type'  => 'text',
            ],
        ];
    }

    /**
     * Load all settings (cached per request), merging DB overrides with defaults.
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $defaults = self::defaults();
        $result = [];
        foreach ($defaults as $k => $meta) {
            $result[$k] = $meta['value'];
        }

        try {
            $rows = Database::fetchAll("SELECT setting_key, setting_value FROM store_settings");
            foreach ($rows as $row) {
                $key = (string)$row['setting_key'];
                if ($row['setting_value'] !== null && $row['setting_value'] !== '') {
                    $result[$key] = (string)$row['setting_value'];
                } elseif (array_key_exists($key, $result) && $row['setting_value'] === '') {
                    // Allow explicit empty string for optional fields
                    $result[$key] = '';
                }
            }
        } catch (\Throwable) {
            // Gracefully fall back to defaults if store_settings table does not exist yet
        }

        self::$cache = $result;
        return self::$cache;
    }

    /**
     * Get a single setting value.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Get a JSON-encoded list setting as a PHP array.
     */
    public static function getList(string $key, array $fallback = []): array
    {
        $raw = (string)self::get($key, '');
        if ($raw === '') {
            return $fallback;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $fallback;
    }

    /**
     * Save multiple settings at once (Owner action).
     */
    public static function setMany(array $pairs): void
    {
        $defaults = self::defaults();

        Database::transaction(function () use ($pairs, $defaults) {
            foreach ($pairs as $key => $value) {
                if (!isset($defaults[$key])) {
                    continue;
                }
                $meta = $defaults[$key];
                $valStr = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string)$value;

                // Upsert compatible with both MySQL and SQLite
                $existing = Database::fetchOne(
                    "SELECT setting_key FROM store_settings WHERE setting_key = :k",
                    [':k' => $key]
                );

                if ($existing) {
                    Database::execute(
                        "UPDATE store_settings SET setting_value = :v, updated_at = CURRENT_TIMESTAMP WHERE setting_key = :k",
                        [':v' => $valStr, ':k' => $key]
                    );
                } else {
                    Database::execute(
                        "INSERT INTO store_settings (setting_key, setting_value, setting_group, label, field_type, updated_at)
                         VALUES (:k, :v, :g, :l, :t, CURRENT_TIMESTAMP)",
                        [
                            ':k' => $key,
                            ':v' => $valStr,
                            ':g' => $meta['group'],
                            ':l' => $meta['label'],
                            ':t' => $meta['type'],
                        ]
                    );
                }
            }
        });

        self::clearCache();
    }

    /**
     * Clear in-memory settings cache.
     */
    public static function clearCache(): void
    {
        self::$cache = null;
    }
}
