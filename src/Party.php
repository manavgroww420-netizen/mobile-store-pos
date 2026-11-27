<?php
declare(strict_types=1);

namespace AMH;

use InvalidArgumentException;
use PDOException;

/**
 * Unified Party Model (Customers, Suppliers, Dealers & Dual-Role Contacts)
 * File: src/Party.php
 *
 * Replaces fragmented vendor/customer duplication with phone_key deduplication,
 * automatic role tracking, and exact BCMath receivable/payable balances.
 */
class Party
{
    /**
     * Normalize a phone input to a canonical 10-digit lookup key.
     * Strips spaces/punctuation/country codes and returns the last 10 digits,
     * or null if fewer than 10 digits remain.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === null || strlen($digits) < 10) {
            return null;
        }
        return substr($digits, -10);
    }

    /**
     * Find a party record by primary ID.
     */
    public static function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = Database::fetchOne("SELECT * FROM parties WHERE id = :id", [':id' => $id]);
        return $row ?: null;
    }

    /**
     * Find an existing party by any phone string (via normalized 10-digit phone_key).
     */
    public static function findByPhone(?string $phone): ?array
    {
        $key = self::normalizePhone($phone);
        if ($key === null) {
            return null;
        }
        $row = Database::fetchOne("SELECT * FROM parties WHERE phone_key = :pk LIMIT 1", [':pk' => $key]);
        return $row ?: null;
    }

    /**
     * Search active parties by name or phone (for live checkout/intake autocomplete).
     *
     * @param string      $q     Search query (min 2 chars recommended)
     * @param string|null $role  Optional role filter: 'customer' | 'supplier' | null
     * @param int         $limit Max records to return
     */
    public static function search(string $q, ?string $role = null, int $limit = 10): array
    {
        $q = trim($q);
        if (strlen($q) < 2) {
            return [];
        }

        $limit = max(1, min(25, $limit));
        $digits = preg_replace('/\D+/', '', $q) ?? '';

        $where = ["is_active = 1"];
        $params = [
            ':q1' => '%' . $q . '%',
            ':q2' => '%' . $q . '%',
            ':q3' => '%' . $q . '%',
        ];

        $matchSql = "(display_name LIKE :q1 OR business_name LIKE :q2 OR phone LIKE :q3";
        if (strlen($digits) >= 2) {
            $matchSql .= " OR phone_key LIKE :q4";
            $params[':q4'] = '%' . $digits . '%';
        }
        $matchSql .= ")";
        $where[] = $matchSql;

        if ($role === 'customer') {
            $where[] = "is_customer = 1";
        } elseif ($role === 'supplier') {
            $where[] = "is_supplier = 1";
        }

        $sql = "SELECT id, display_name, business_name, contact_person, phone, phone_key,
                       is_customer, is_supplier, is_active
                FROM parties
                WHERE " . implode(' AND ', $where) . "
                ORDER BY display_name ASC
                LIMIT {$limit}";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Find an existing party by phone_key or create a new party record.
     * Duplicate phone_key always returns the existing party ID without creating a second row.
     */
    public static function findOrCreate(array $data): int
    {
        $displayName  = trim((string)($data['display_name'] ?? ''));
        $businessName = trim((string)($data['business_name'] ?? ''));
        $phoneRaw     = trim((string)($data['phone'] ?? ''));
        $phoneKey     = self::normalizePhone($phoneRaw);

        if ($displayName === '' && $businessName !== '') {
            $displayName = $businessName;
        }

        if ($phoneKey !== null) {
            $existing = self::findByPhone($phoneKey);
            if ($existing) {
                $existingId = (int)$existing['id'];
                if (!empty($data['is_customer'])) {
                    self::touchRole($existingId, 'customer');
                }
                if (!empty($data['is_supplier'])) {
                    self::touchRole($existingId, 'supplier');
                }
                if ($businessName !== '' && empty($existing['business_name'])) {
                    Database::execute(
                        "UPDATE parties SET business_name = :bn WHERE id = :id AND (business_name IS NULL OR business_name = '')",
                        [':bn' => $businessName, ':id' => $existingId]
                    );
                }
                return $existingId;
            }
        }

        if ($displayName === '') {
            throw new InvalidArgumentException('Party display name or business name is required.');
        }

        $isCustomer = array_key_exists('is_customer', $data) ? ((int)$data['is_customer'] ? 1 : 0) : 1;
        $isSupplier = array_key_exists('is_supplier', $data) ? ((int)$data['is_supplier'] ? 1 : 0) : 0;
        $isActive   = array_key_exists('is_active', $data) ? ((int)$data['is_active'] ? 1 : 0) : 1;

        $params = [
            ':display_name'   => $displayName,
            ':business_name'  => $businessName !== '' ? $businessName : null,
            ':contact_person' => trim((string)($data['contact_person'] ?? '')) ?: null,
            ':phone'          => $phoneRaw !== '' ? $phoneRaw : null,
            ':phone_key'      => $phoneKey,
            ':alt_phone'      => trim((string)($data['alt_phone'] ?? '')) ?: null,
            ':email'          => trim((string)($data['email'] ?? '')) ?: null,
            ':address'        => trim((string)($data['address'] ?? '')) ?: null,
            ':gstin'          => trim((string)($data['gstin'] ?? '')) ?: null,
            ':notes'          => trim((string)($data['notes'] ?? '')) ?: null,
            ':is_customer'    => $isCustomer,
            ':is_supplier'    => $isSupplier,
            ':is_active'      => $isActive,
        ];

        try {
            Database::execute("
                INSERT INTO parties (
                    display_name, business_name, contact_person, phone, phone_key,
                    alt_phone, email, address, gstin, notes,
                    is_customer, is_supplier, is_active, created_at, updated_at
                ) VALUES (
                    :display_name, :business_name, :contact_person, :phone, :phone_key,
                    :alt_phone, :email, :address, :gstin, :notes,
                    :is_customer, :is_supplier, :is_active, NOW(), NOW()
                )
            ", $params);

            $id = (int)Database::lastInsertId();
            if ($id <= 0) {
                $id = (int)Database::fetchColumn("SELECT MAX(id) FROM parties");
            }
            return $id;
        } catch (PDOException $e) {
            // Handle concurrent insert on unique phone_key
            if ($phoneKey !== null) {
                $existing = self::findByPhone($phoneKey);
                if ($existing) {
                    return (int)$existing['id'];
                }
            }
            throw $e;
        }
    }

    /**
     * Activate a role flag ('customer' or 'supplier') on first real transaction.
     */
    public static function touchRole(int $id, string $role): void
    {
        if ($id <= 0) {
            return;
        }
        $role = strtolower(trim($role));
        if ($role === 'customer') {
            Database::execute("UPDATE parties SET is_customer = 1 WHERE id = :id AND is_customer = 0", [':id' => $id]);
        } elseif ($role === 'supplier') {
            Database::execute("UPDATE parties SET is_supplier = 1 WHERE id = :id AND is_supplier = 0", [':id' => $id]);
        }
    }

    /**
     * Calculate exact BCMath financial balances for a party:
     * - receivable: unpaid sales (non-voided) + unpaid customer service repairs
     * - payable: unpaid purchase consignments
     * - net: receivable - payable (positive = party owes shop; negative = shop owes party)
     *
     * @return array{receivable: string, payable: string, net: string}
     */
    public static function balances(int $id): array
    {
        if ($id <= 0) {
            return [
                'receivable' => '0.00',
                'payable'    => '0.00',
                'net'        => '0.00',
            ];
        }

        $saleDue = (string)(Database::fetchColumn("
            SELECT COALESCE(SUM(due_amount), 0)
            FROM sales
            WHERE party_id = :id AND is_voided = 0 AND due_amount > 0
        ", [':id' => $id]) ?? '0');

        $repairDue = (string)(Database::fetchColumn("
            SELECT COALESCE(SUM(due_amount), 0)
            FROM repair_records
            WHERE party_id = :id AND repair_type = 'CUSTOMER_SERVICE' AND due_amount > 0
        ", [':id' => $id]) ?? '0');

        $purchaseDue = (string)(Database::fetchColumn("
            SELECT COALESCE(SUM(due_amount), 0)
            FROM purchases
            WHERE vendor_id = :id AND due_amount > 0
        ", [':id' => $id]) ?? '0');

        $receivable = Financial::add($saleDue, $repairDue);
        $payable    = Financial::add($purchaseDue, '0.00');
        $net        = Financial::sub($receivable, $payable);

        return [
            'receivable' => $receivable,
            'payable'    => $payable,
            'net'        => $net,
        ];
    }
}
