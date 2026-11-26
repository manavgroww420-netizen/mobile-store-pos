-- ============================================================================
-- MOBILE STORE POS & INVENTORY MANAGEMENT SYSTEM — V2 Schema Migration
-- Safe, idempotent migration for MariaDB 10.4+ / MySQL
-- Zero GST Policy strictly preserved.
-- ============================================================================

-- 1. Store Settings Table (Zero Hardcoding)
CREATE TABLE IF NOT EXISTS `store_settings` (
    `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
    `setting_value` TEXT DEFAULT NULL,
    `setting_group` VARCHAR(50) NOT NULL DEFAULT 'general',
    `label` VARCHAR(150) NOT NULL,
    `field_type` ENUM('text', 'textarea', 'number', 'boolean', 'json') NOT NULL DEFAULT 'text',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_settings_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Product Variations & Barcode Columns
ALTER TABLE `products`
    ADD COLUMN IF NOT EXISTS `parent_product_id` INT UNSIGNED DEFAULT NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `variant_name` VARCHAR(150) DEFAULT NULL AFTER `model_name`,
    ADD COLUMN IF NOT EXISTS `variant_attributes` TEXT DEFAULT NULL AFTER `variant_name`,
    ADD COLUMN IF NOT EXISTS `barcode` VARCHAR(100) DEFAULT NULL AFTER `sku`;

CREATE INDEX IF NOT EXISTS `idx_products_barcode` ON `products` (`barcode`);
CREATE INDEX IF NOT EXISTS `idx_products_parent` ON `products` (`parent_product_id`);

-- 3. Vendor Sales (B2B) Columns on Sales Table
ALTER TABLE `sales`
    ADD COLUMN IF NOT EXISTS `sale_party_type` ENUM('CUSTOMER', 'VENDOR') NOT NULL DEFAULT 'CUSTOMER' AFTER `sale_time`,
    ADD COLUMN IF NOT EXISTS `vendor_id` INT UNSIGNED DEFAULT NULL AFTER `sale_party_type`;

CREATE INDEX IF NOT EXISTS `idx_sales_vendor` ON `sales` (`vendor_id`);

-- 4. Repair Warranties Table
CREATE TABLE IF NOT EXISTS `repair_warranties` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `repair_id` BIGINT UNSIGNED NOT NULL,
    `part_name` VARCHAR(100) NOT NULL,
    `duration_label` VARCHAR(50) NOT NULL,
    `duration_days` INT UNSIGNED NOT NULL DEFAULT 0,
    `start_date` DATE NOT NULL,
    `expiry_date` DATE DEFAULT NULL,
    `notes` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rw_repair` (`repair_id`),
    INDEX `idx_rw_expiry` (`expiry_date`),
    CONSTRAINT `fk_rw_repair` FOREIGN KEY (`repair_id`) REFERENCES `repair_records` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Aadhaar Card Front & Back Photo KYC Paths on Phones
ALTER TABLE `phones`
    ADD COLUMN IF NOT EXISTS `seller_aadhaar_front_path` VARCHAR(255) DEFAULT NULL AFTER `seller_id_number_masked`,
    ADD COLUMN IF NOT EXISTS `seller_aadhaar_back_path` VARCHAR(255) DEFAULT NULL AFTER `seller_aadhaar_front_path`;
