<?php
declare(strict_types=1);

/**
 * CLI Migration Script: V3 Unified Parties & Data Deduplication
 * File: bin/migrate_v3_parties.php
 *
 * Usage:
 *   php bin/migrate_v3_parties.php --dry-run
 *   php bin/migrate_v3_parties.php --confirm-backup
 */

if (!defined('AMH_BASE_PATH')) {
    define('AMH_BASE_PATH', dirname(__DIR__));
}
if (!defined('AMH_CONFIG_PATH')) {
    define('AMH_CONFIG_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'config');
}
if (!defined('AMH_SRC_PATH')) {
    define('AMH_SRC_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'src');
}
if (!defined('AMH_STORAGE_PATH')) {
    define('AMH_STORAGE_PATH', AMH_BASE_PATH . DIRECTORY_SEPARATOR . 'storage');
}

require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Database.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Financial.php';
require_once AMH_SRC_PATH . DIRECTORY_SEPARATOR . 'Party.php';

use AMH\Database;
use AMH\Party;

class PartyMigrator
{
    private \PDO $pdo;
    private string $driver;
    private bool $dryRun;
    private string $reviewCsvPath;

    public function __construct(\PDO $pdo, bool $dryRun = true, ?string $reviewCsvPath = null)
    {
        $this->pdo = $pdo;
        $this->driver = strtolower((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $this->dryRun = $dryRun;
        $this->reviewCsvPath = $reviewCsvPath ?? (AMH_STORAGE_PATH . DIRECTORY_SEPARATOR . 'migration_review.csv');
    }

    /**
     * Execute migration or dry-run analysis and return structured report.
     */
    public function run(): array
    {
        $report = [
            'driver'          => $this->driver,
            'dry_run'         => $this->dryRun,
            'parties_existing'=> 0,
            'parties_created' => 0,
            'merges'          => 0,
            'collisions'      => [],
            'review_rows'     => [],
            'backfilled'      => [
                'sales'          => 0,
                'repair_records' => 0,
                'phones'         => 0,
            ],
        ];

        $hasPartiesTable = $this->tableExists('parties');
        $hasVendorsTable = $this->tableExists('vendors');

        if (!$hasPartiesTable && !$hasVendorsTable) {
            throw new \RuntimeException('Neither vendors nor parties table exists in the database.');
        }

        if ($this->dryRun) {
            return $this->analyzeDryRun($hasPartiesTable, $hasVendorsTable, $report);
        }

        // Apply Schema / DDL Changes first (MySQL DDL triggers implicit commits)
        $this->applySchemaChanges($hasPartiesTable, $hasVendorsTable, $report);

        // Execute Data Backfill inside a Transaction
        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $this->migrateData($report);
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->writeReviewCsv($report['review_rows']);

        return $report;
    }

    private function analyzeDryRun(bool $hasParties, bool $hasVendors, array $report): array
    {
        $sourceTable = $hasParties ? 'parties' : 'vendors';
        $vendors = $this->pdo->query("SELECT * FROM {$sourceTable} ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        $report['parties_existing'] = count($vendors);

        $seenPhoneKeys = [];
        $vendorIds = [];

        foreach ($vendors as $v) {
            $vendorIds[(int)$v['id']] = true;
            $rawPhone = (string)($v['phone'] ?? '');
            $pk = Party::normalizePhone($rawPhone);
            $name = $v['display_name'] ?? $v['business_name'] ?? ('Party #' . $v['id']);
            if ($pk !== null) {
                if (isset($seenPhoneKeys[$pk])) {
                    $report['collisions'][] = [
                        'table'     => $sourceTable,
                        'id'        => (int)$v['id'],
                        'name'      => $name,
                        'phone_key' => $pk,
                        'kept_id'   => $seenPhoneKeys[$pk],
                    ];
                } else {
                    $seenPhoneKeys[$pk] = (int)$v['id'];
                }
            }
        }

        // Inspect sales, repair_records, phones
        $sales = $this->pdo->query("SELECT * FROM sales ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($sales as $s) {
            if (!empty($s['party_id'])) {
                continue;
            }
            $partyType = strtoupper((string)($s['sale_party_type'] ?? 'CUSTOMER'));
            $vid = (int)($s['vendor_id'] ?? 0);
            if ($partyType === 'VENDOR' && $vid > 0 && isset($vendorIds[$vid])) {
                $report['backfilled']['sales']++;
                continue;
            }
            $name = trim((string)($s['customer_name'] ?? ''));
            $phone = trim((string)($s['customer_phone'] ?? ''));
            $pk = Party::normalizePhone($phone);

            if ($pk !== null) {
                if (isset($seenPhoneKeys[$pk])) {
                    $report['merges']++;
                } else {
                    $seenPhoneKeys[$pk] = -1;
                    $report['parties_created']++;
                }
                $report['backfilled']['sales']++;
            } elseif ($name !== '') {
                $report['review_rows'][] = ['table' => 'sales', 'id' => (int)$s['id'], 'name' => $name];
            }
        }

        $repairs = $this->pdo->query("SELECT * FROM repair_records WHERE repair_type = 'CUSTOMER_SERVICE' ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($repairs as $r) {
            if (!empty($r['party_id'])) {
                continue;
            }
            $name = trim((string)($r['customer_name'] ?? ''));
            $phone = trim((string)($r['customer_phone'] ?? ''));
            $pk = Party::normalizePhone($phone);

            if ($pk !== null) {
                if (isset($seenPhoneKeys[$pk])) {
                    $report['merges']++;
                } else {
                    $seenPhoneKeys[$pk] = -1;
                    $report['parties_created']++;
                }
                $report['backfilled']['repair_records']++;
            } elseif ($name !== '') {
                $report['review_rows'][] = ['table' => 'repair_records', 'id' => (int)$r['id'], 'name' => $name];
            }
        }

        $phones = $this->pdo->query("SELECT * FROM phones ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($phones as $p) {
            if (!empty($p['seller_party_id'])) {
                continue;
            }
            $name = trim((string)($p['seller_name'] ?? ''));
            $phone = trim((string)($p['seller_phone'] ?? ''));
            $pk = Party::normalizePhone($phone);

            if ($pk !== null) {
                if (isset($seenPhoneKeys[$pk])) {
                    $report['merges']++;
                } else {
                    $seenPhoneKeys[$pk] = -1;
                    $report['parties_created']++;
                }
                $report['backfilled']['phones']++;
            } elseif ($name !== '' && strtoupper((string)($p['acquisition_source'] ?? '')) === 'CUSTOMER_BUYBACK') {
                $report['review_rows'][] = ['table' => 'phones', 'id' => (int)$p['id'], 'name' => $name];
            }
        }

        return $report;
    }

    private function applySchemaChanges(bool $hasParties, bool $hasVendors, array &$report): void
    {
        if ($this->driver === 'sqlite') {
            $this->applySqliteSchema($hasParties, $hasVendors, $report);
        } else {
            $this->applyMysqlSchema($hasParties, $hasVendors, $report);
        }
    }

    private function applyMysqlSchema(bool $hasParties, bool $hasVendors, array &$report): void
    {
        if (!$hasParties && $hasVendors) {
            $this->pdo->exec("RENAME TABLE `vendors` TO `parties`");
        }

        if (!$this->columnExists('parties', 'display_name')) {
            $this->pdo->exec("
                ALTER TABLE `parties`
                MODIFY COLUMN `business_name` VARCHAR(150) DEFAULT NULL,
                MODIFY COLUMN `phone` VARCHAR(20) DEFAULT NULL,
                ADD COLUMN `display_name` VARCHAR(150) NOT NULL DEFAULT '' AFTER `id`,
                ADD COLUMN `phone_key` CHAR(10) DEFAULT NULL AFTER `phone`,
                ADD COLUMN `is_customer` TINYINT(1) NOT NULL DEFAULT 1 AFTER `notes`,
                ADD COLUMN `is_supplier` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_customer`
            ");

            $this->pdo->exec("UPDATE `parties` SET `display_name` = COALESCE(NULLIF(`business_name`, ''), CONCAT('Vendor #', `id`)), `is_supplier` = 1, `is_customer` = 0");

            $this->backfillVendorPhoneKeys($report);

            $this->pdo->exec("
                ALTER TABLE `parties`
                ADD CONSTRAINT `uq_parties_phone_key` UNIQUE (`phone_key`),
                ADD INDEX `idx_parties_display_name` (`display_name`),
                ADD INDEX `idx_parties_roles` (`is_customer`, `is_supplier`, `is_active`)
            ");
        }

        if (!$this->columnExists('sales', 'party_id')) {
            $this->pdo->exec("
                ALTER TABLE `sales`
                ADD COLUMN `party_id` INT UNSIGNED DEFAULT NULL AFTER `sale_time`,
                ADD INDEX `idx_sales_party` (`party_id`),
                ADD CONSTRAINT `fk_sales_party` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ");
        }

        if (!$this->columnExists('repair_records', 'party_id')) {
            $this->pdo->exec("
                ALTER TABLE `repair_records`
                ADD COLUMN `party_id` INT UNSIGNED DEFAULT NULL AFTER `phone_id`,
                ADD INDEX `idx_repairs_party` (`party_id`),
                ADD CONSTRAINT `fk_repairs_party` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ");
        }

        if (!$this->columnExists('phones', 'seller_party_id')) {
            $this->pdo->exec("
                ALTER TABLE `phones`
                ADD COLUMN `seller_party_id` INT UNSIGNED DEFAULT NULL AFTER `vendor_id`,
                ADD INDEX `idx_phones_seller_party` (`seller_party_id`),
                ADD CONSTRAINT `fk_phones_seller_party` FOREIGN KEY (`seller_party_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ");
        }
    }

    private function applySqliteSchema(bool $hasParties, bool $hasVendors, array &$report): void
    {
        $this->pdo->exec("PRAGMA foreign_keys = OFF;");

        if (!$hasParties && $hasVendors) {
            $this->pdo->exec("
                CREATE TABLE parties (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    display_name TEXT NOT NULL,
                    business_name TEXT DEFAULT NULL,
                    contact_person TEXT DEFAULT NULL,
                    phone TEXT DEFAULT NULL,
                    phone_key TEXT DEFAULT NULL,
                    alt_phone TEXT DEFAULT NULL,
                    email TEXT DEFAULT NULL,
                    address TEXT DEFAULT NULL,
                    gstin TEXT DEFAULT NULL,
                    notes TEXT DEFAULT NULL,
                    is_customer INTEGER NOT NULL DEFAULT 1,
                    is_supplier INTEGER NOT NULL DEFAULT 0,
                    is_active INTEGER NOT NULL DEFAULT 1,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                );
            ");

            $this->pdo->exec("
                INSERT INTO parties (
                    id, display_name, business_name, contact_person, phone, alt_phone,
                    email, address, gstin, notes, is_customer, is_supplier, is_active, created_at, updated_at
                )
                SELECT
                    id, business_name, business_name, contact_person, phone, alt_phone,
                    email, address, gstin, notes, 0, 1, is_active, created_at, updated_at
                FROM vendors;
            ");

            $this->pdo->exec("DROP TABLE vendors;");
            $this->backfillVendorPhoneKeys($report);
            $this->pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_parties_phone_key ON parties (phone_key);");
        }

        if (!$this->columnExists('sales', 'party_id')) {
            $this->pdo->exec("ALTER TABLE sales ADD COLUMN party_id INTEGER DEFAULT NULL REFERENCES parties(id);");
        }
        if (!$this->columnExists('repair_records', 'party_id')) {
            $this->pdo->exec("ALTER TABLE repair_records ADD COLUMN party_id INTEGER DEFAULT NULL REFERENCES parties(id);");
        }
        if (!$this->columnExists('phones', 'seller_party_id')) {
            $this->pdo->exec("ALTER TABLE phones ADD COLUMN seller_party_id INTEGER DEFAULT NULL REFERENCES parties(id);");
        }

        $this->pdo->exec("PRAGMA foreign_keys = ON;");
    }

    private function backfillVendorPhoneKeys(array &$report): void
    {
        $rows = $this->pdo->query("SELECT id, display_name, business_name, phone FROM parties ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        $report['parties_existing'] = count($rows);

        $seen = [];
        $upd = $this->pdo->prepare("UPDATE parties SET phone_key = :pk WHERE id = :id");

        foreach ($rows as $row) {
            $pk = Party::normalizePhone((string)($row['phone'] ?? ''));
            if ($pk === null) {
                continue;
            }
            if (isset($seen[$pk])) {
                $report['collisions'][] = [
                    'table'     => 'parties',
                    'id'        => (int)$row['id'],
                    'name'      => $row['display_name'] ?: $row['business_name'],
                    'phone_key' => $pk,
                    'kept_id'   => $seen[$pk],
                ];
                continue;
            }
            $seen[$pk] = (int)$row['id'];
            $upd->execute([':pk' => $pk, ':id' => (int)$row['id']]);
        }
    }

    private function migrateData(array &$report): void
    {
        // Build lookup map of existing phone_keys
        $existingMap = [];
        $rows = $this->pdo->query("SELECT id, phone_key FROM parties")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            if (!empty($r['phone_key'])) {
                $existingMap[$r['phone_key']] = (int)$r['id'];
            }
        }
        if ($report['parties_existing'] === 0) {
            $report['parties_existing'] = count($rows);
        }

        $insParty = $this->pdo->prepare("
            INSERT INTO parties (display_name, phone, phone_key, is_customer, is_supplier, is_active, created_at, updated_at)
            VALUES (:name, :phone, :pk, :is_cust, :is_supp, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");

        $resolveOrCreate = function (string $name, string $phone, bool $asCustomer, bool $asSupplier) use (&$existingMap, &$report, $insParty): ?int {
            $pk = Party::normalizePhone($phone);
            if ($pk === null) {
                return null;
            }
            if (isset($existingMap[$pk])) {
                $report['merges']++;
                return $existingMap[$pk];
            }
            $insParty->execute([
                ':name'    => $name !== '' ? $name : $pk,
                ':phone'   => $phone,
                ':pk'      => $pk,
                ':is_cust' => $asCustomer ? 1 : 0,
                ':is_supp' => $asSupplier ? 1 : 0,
            ]);
            $newId = (int)$this->pdo->lastInsertId();
            $existingMap[$pk] = $newId;
            $report['parties_created']++;
            return $newId;
        };

        // 1. Backfill sales
        $updSale = $this->pdo->prepare("UPDATE sales SET party_id = :pid WHERE id = :id");
        $sales = $this->pdo->query("SELECT * FROM sales WHERE party_id IS NULL ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($sales as $s) {
            $partyType = strtoupper((string)($s['sale_party_type'] ?? 'CUSTOMER'));
            $vid = (int)($s['vendor_id'] ?? 0);
            if ($partyType === 'VENDOR' && $vid > 0) {
                $exists = $this->pdo->query("SELECT id FROM parties WHERE id = " . $vid)->fetchColumn();
                if ($exists) {
                    $updSale->execute([':pid' => $vid, ':id' => (int)$s['id']]);
                    $report['backfilled']['sales']++;
                    continue;
                }
            }

            $name = trim((string)($s['customer_name'] ?? ''));
            $phone = trim((string)($s['customer_phone'] ?? ''));
            $pid = $resolveOrCreate($name, $phone, true, false);
            if ($pid !== null) {
                $updSale->execute([':pid' => $pid, ':id' => (int)$s['id']]);
                $report['backfilled']['sales']++;
            } elseif ($name !== '') {
                $report['review_rows'][] = ['table' => 'sales', 'id' => (int)$s['id'], 'name' => $name];
            }
        }

        // 2. Backfill customer repair_records
        $updRepair = $this->pdo->prepare("UPDATE repair_records SET party_id = :pid WHERE id = :id");
        $repairs = $this->pdo->query("SELECT * FROM repair_records WHERE repair_type = 'CUSTOMER_SERVICE' AND party_id IS NULL ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($repairs as $r) {
            $name = trim((string)($r['customer_name'] ?? ''));
            $phone = trim((string)($r['customer_phone'] ?? ''));
            $pid = $resolveOrCreate($name, $phone, true, false);
            if ($pid !== null) {
                $updRepair->execute([':pid' => $pid, ':id' => (int)$r['id']]);
                $report['backfilled']['repair_records']++;
            } elseif ($name !== '') {
                $report['review_rows'][] = ['table' => 'repair_records', 'id' => (int)$r['id'], 'name' => $name];
            }
        }

        // 3. Backfill phones.seller_party_id
        $updPhone = $this->pdo->prepare("UPDATE phones SET seller_party_id = :pid WHERE id = :id");
        $phones = $this->pdo->query("SELECT * FROM phones WHERE seller_party_id IS NULL ORDER BY id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($phones as $p) {
            $name = trim((string)($p['seller_name'] ?? ''));
            $phone = trim((string)($p['seller_phone'] ?? ''));
            $pid = $resolveOrCreate($name, $phone, false, true);
            if ($pid !== null) {
                $updPhone->execute([':pid' => $pid, ':id' => (int)$p['id']]);
                $report['backfilled']['phones']++;
            } elseif ($name !== '' && strtoupper((string)($p['acquisition_source'] ?? '')) === 'CUSTOMER_BUYBACK') {
                $report['review_rows'][] = ['table' => 'phones', 'id' => (int)$p['id'], 'name' => $name];
            }
        }

        // 4. Sync authoritative role flags from linked transactions
        $this->pdo->exec("
            UPDATE parties SET is_customer = 1
            WHERE id IN (
                SELECT DISTINCT party_id FROM sales WHERE party_id IS NOT NULL
                UNION
                SELECT DISTINCT party_id FROM repair_records WHERE party_id IS NOT NULL
            )
        ");

        $this->pdo->exec("
            UPDATE parties SET is_supplier = 1
            WHERE id IN (
                SELECT DISTINCT vendor_id FROM purchases WHERE vendor_id IS NOT NULL
                UNION
                SELECT DISTINCT seller_party_id FROM phones WHERE seller_party_id IS NOT NULL
                UNION
                SELECT DISTINCT vendor_id FROM phones WHERE vendor_id IS NOT NULL
            )
        ");
    }

    private function writeReviewCsv(array $rows): void
    {
        $dir = dirname($this->reviewCsvPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fp = fopen($this->reviewCsvPath, 'w');
        if ($fp === false) {
            return;
        }
        fputcsv($fp, ['table', 'row_id', 'name']);
        foreach ($rows as $row) {
            fputcsv($fp, [$row['table'], $row['id'], $row['name']]);
        }
        fclose($fp);
    }

    private function tableExists(string $table): bool
    {
        if ($this->driver === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=:t");
            $stmt->execute([':t' => $table]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1");
        $stmt->execute([':t' => $table]);
        return (bool)$stmt->fetchColumn();
    }

    private function columnExists(string $table, string $column): bool
    {
        if ($this->driver === 'sqlite') {
            $cols = $this->pdo->query("PRAGMA table_info({$table})")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($cols as $c) {
                if (($c['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1");
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (bool)$stmt->fetchColumn();
    }
}

// CLI Entrypoint
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $args = array_slice($argv, 1);
    $dryRun = in_array('--dry-run', $args, true);
    $confirmBackup = in_array('--confirm-backup', $args, true);

    if (!$dryRun && !$confirmBackup) {
        fwrite(STDERR, "ERROR: Refusing to migrate live database without --confirm-backup.\n");
        fwrite(STDERR, "Please run a backup first (e.g. mysqldump -u USER -p DBNAME > backup_pre_v3.sql),\n");
        fwrite(STDERR, "or inspect changes first using: php bin/migrate_v3_parties.php --dry-run\n");
        exit(1);
    }

    try {
        $pdo = Database::getConnection();
        $migrator = new PartyMigrator($pdo, $dryRun);
        $report = $migrator->run();

        echo "============================================================\n";
        echo " V3 UNIFIED PARTIES MIGRATION " . ($dryRun ? "(DRY-RUN — NO WRITES)" : "(APPLIED)") . "\n";
        echo "============================================================\n";
        echo "Driver:            {$report['driver']}\n";
        echo "Existing parties:  {$report['parties_existing']}\n";
        echo "Parties created:   {$report['parties_created']}\n";
        echo "Phone merges:      {$report['merges']}\n";
        echo "Vendor collisions: " . count($report['collisions']) . "\n";
        foreach ($report['collisions'] as $col) {
            echo "  - Collision #{$col['id']} ({$col['name']}) phone_key={$col['phone_key']} (kept #{$col['kept_id']})\n";
        }
        echo "Backfilled rows:\n";
        echo "  - sales:          {$report['backfilled']['sales']}\n";
        echo "  - repair_records: {$report['backfilled']['repair_records']}\n";
        echo "  - phones:         {$report['backfilled']['phones']}\n";
        echo "Unmatched name-only review rows: " . count($report['review_rows']) . "\n";
        if (!$dryRun) {
            echo "Review CSV written to: storage/migration_review.csv\n";
        }
        echo "============================================================\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}
