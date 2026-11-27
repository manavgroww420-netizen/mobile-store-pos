<?php
declare(strict_types=1);

namespace AMH\Controllers;

use AMH\Auth;
use AMH\Authorization;
use AMH\Database;
use AMH\Party;
use AMH\Security;
use AMH\Settings;
use AMH\Financial;
use AMH\AuditLogger;
use AMH\View;

/**
 * Serialized Mobile Phone Management Controller
 *
 * Handles new and second-hand mobile intake, physical device tracking,
 * commercial ownership episodes, IMEI validation, Aadhaar security,
 * and direct refurbishment cost accounting.
 */
class PhoneController
{
    /**
     * List serialized mobile inventory with filtering and pagination.
     */
    public function index(array|string $filterType = 'ALL'): void
    {
        Auth::requireLogin();

        $selectedType = is_array($filterType) ? 'ALL' : $filterType;
        $selectedType = strtoupper(trim($_GET['type'] ?? $selectedType));
        if (!in_array($selectedType, ['ALL', 'NEW', 'SECOND_HAND'], true)) {
            $selectedType = 'ALL';
        }

        $status = strtoupper(trim($_GET['status'] ?? 'ALL'));
        if (!in_array($status, ['ALL', 'IN_STOCK', 'SOLD', 'RETURNED_TO_VENDOR', 'SCRAPPED'], true)) {
            $status = 'ALL';
        }

        $search = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        // Build query conditions
        $whereClauses = [];
        $params = [];

        if ($selectedType !== 'ALL') {
            $whereClauses[] = "ph.phone_type = :type";
            $params[':type'] = $selectedType;
        }

        if ($status !== 'ALL') {
            $whereClauses[] = "ph.status = :status";
            $params[':status'] = $status;
        }

        if ($search !== '') {
            $whereClauses[] = "(
                d.imei_1 LIKE :q1 OR 
                d.imei_2 LIKE :q2 OR 
                d.serial_number LIKE :q3 OR 
                d.brand LIKE :q4 OR 
                d.model_name LIKE :q5 OR 
                ph.seller_name LIKE :q6 OR 
                ph.seller_phone LIKE :q7
            )";
            $qWild = '%' . $search . '%';
            $params[':q1'] = $qWild;
            $params[':q2'] = $qWild;
            $params[':q3'] = $qWild;
            $params[':q4'] = $qWild;
            $params[':q5'] = $qWild;
            $params[':q6'] = $qWild;
            $params[':q7'] = $qWild;
        }

        $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

        // Total count for pagination
        $countSql = "
            SELECT COUNT(*) 
            FROM phones ph
            JOIN devices d ON d.id = ph.device_id
            JOIN products p ON p.id = ph.product_id
            {$whereSql}
        ";
        $totalItems = (int)Database::fetchColumn($countSql, $params);
        $totalPages = max(1, (int)ceil($totalItems / $perPage));

        // Retrieve paginated records
        $sql = "
            SELECT ph.id, ph.device_id, ph.product_id, ph.phone_type, ph.ram, ph.storage,
                   ph.color, ph.device_condition, ph.status, ph.acquisition_source,
                   ph.seller_name, ph.seller_phone, ph.seller_id_number_masked,
                   ph.purchase_date, ph.purchase_cost, ph.repair_cost, ph.other_cost,
                   ph.total_cost_basis, ph.expected_sale_price, ph.created_at,
                   d.imei_1, d.imei_2, d.serial_number, d.brand, d.model_name,
                   d.active_phone_id,
                   u.username AS operator_username
            FROM phones ph
            JOIN devices d ON d.id = ph.device_id
            JOIN products p ON p.id = ph.product_id
            LEFT JOIN users u ON u.id = ph.created_by
            {$whereSql}
            ORDER BY ph.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $phones = Database::fetchAll($sql, $params);

        // Permissions
        $canViewCost = Authorization::hasPermission('view_purchase_costs');
        $canIntakeNew = Authorization::hasPermission('manage_inventory');
        $canIntakeUsed = Authorization::hasPermission('buy_used_phones') || Authorization::hasPermission('manage_inventory');

        // Mask costs if user does not have permission
        if (!$canViewCost) {
            foreach ($phones as &$p) {
                $p['purchase_cost'] = null;
                $p['repair_cost'] = null;
                $p['other_cost'] = null;
                $p['total_cost_basis'] = null;
            }
            unset($p);
        }

        View::render('phones/index', [
            'pageTitle'     => $selectedType === 'NEW' ? 'New Mobiles Inventory' : ($selectedType === 'SECOND_HAND' ? 'Second-Hand Mobiles' : 'All Mobile Phones'),
            'phones'        => $phones,
            'selectedType'  => $selectedType,
            'selectedStatus'=> $status,
            'search'        => $search,
            'currentPage'   => $page,
            'totalPages'    => $totalPages,
            'totalItems'    => $totalItems,
            'canViewCost'   => $canViewCost,
            'canIntakeNew'  => $canIntakeNew,
            'canIntakeUsed' => $canIntakeUsed,
        ], 'main');
    }

    /**
     * Dedicated entry point for New Mobiles tab.
     */
    public function indexNew(): void
    {
        $this->index('NEW');
    }

    /**
     * Dedicated entry point for Second-Hand Mobiles tab.
     */
    public function indexUsed(): void
    {
        $this->index('SECOND_HAND');
    }

    /**
     * Render the intake form for a new mobile phone.
     */
    public function createNew(): void
    {
        Authorization::requirePermission('manage_inventory');

        $products = Database::fetchAll("
            SELECT id, brand, model_name, variant_name, default_sale_price 
            FROM products 
            WHERE item_type = 'SERIALIZED_PHONE' AND is_active = 1 
            ORDER BY brand ASC, model_name ASC
        ");

        $vendors = Database::fetchAll("
            SELECT id, display_name, business_name, phone, is_supplier
            FROM parties
            WHERE is_active = 1
            ORDER BY is_supplier DESC, display_name ASC
        ");

        View::render('phones/create_new', [
            'pageTitle'   => 'New Mobile Intake',
            'products'    => $products,
            'vendors'     => $vendors,
            'formData'    => [
                'purchase_date'  => date('Y-m-d'),
                'ram'            => '',
                'storage'        => '',
                'color'          => '',
                'payment_option' => 'PAY_LATER',
                'payment_mode'   => 'BANK_TRANSFER',
            ],
            'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Process new mobile intake.
     */
    public function storeNew(): void
    {
        Authorization::requirePermission('manage_inventory');

        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired). Please try again.');
            Security::safeRedirect('/phones/create-new');
            return;
        }

        $productId         = (int)($_POST['product_id'] ?? 0);
        $imei1             = trim($_POST['imei_1'] ?? '');
        $imei2             = trim($_POST['imei_2'] ?? '');
        $batchImeisRaw     = trim((string)($_POST['batch_imeis'] ?? ''));
        $serialNumber      = trim($_POST['serial_number'] ?? '');
        $ram               = trim($_POST['ram'] ?? '');
        $storage           = trim($_POST['storage'] ?? '');
        $color             = trim($_POST['color'] ?? '');
        $purchaseDate      = trim($_POST['purchase_date'] ?? date('Y-m-d'));
        $purchaseCostRaw   = trim($_POST['purchase_cost'] ?? '');
        $expectedSalePrice = isset($_POST['expected_sale_price']) && $_POST['expected_sale_price'] !== '' ? trim($_POST['expected_sale_price']) : null;
        $vendorId          = (int)($_POST['vendor_id'] ?? 0);
        $paymentOption     = strtoupper(trim((string)($_POST['payment_option'] ?? 'PAY_LATER')));
        if (!in_array($paymentOption, ['PAID_NOW', 'PAY_LATER'], true)) {
            $paymentOption = 'PAY_LATER';
        }
        $paymentMode       = strtoupper(trim((string)($_POST['payment_mode'] ?? 'BANK_TRANSFER')));
        if (!in_array($paymentMode, ['CASH', 'UPI', 'CARD', 'BANK_TRANSFER'], true)) {
            $paymentMode = 'BANK_TRANSFER';
        }
        $transactionRef    = trim((string)($_POST['transaction_ref'] ?? ''));

        $errors = [];

        // Validate product
        $product = Database::fetchOne("
            SELECT id, brand, model_name, item_type 
            FROM products 
            WHERE id = :id AND is_active = 1
        ", [':id' => $productId]);

        if (!$product || $product['item_type'] !== 'SERIALIZED_PHONE') {
            $errors[] = 'Please select a valid serialized mobile phone model from the catalog.';
        }

        $vendor = null;
        if ($vendorId > 0) {
            $vendor = Party::findById($vendorId);
            if (!$vendor || (int)$vendor['is_active'] !== 1) {
                $errors[] = 'Selected supplier / vendor is invalid or inactive.';
            }
        }

        // Parse single IMEI vs multi-IMEI batch
        $batchList = [];
        if ($batchImeisRaw !== '') {
            $tokens = preg_split('/[\s,;]+/', $batchImeisRaw, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($tokens as $tok) {
                $tok = trim($tok);
                if (!Security::validateImei($tok, true)) {
                    $errors[] = "Batch IMEI '{$tok}' must be 15 numeric digits and pass Luhn verification.";
                } elseif (in_array($tok, $batchList, true)) {
                    $errors[] = "Duplicate IMEI '{$tok}' in batch list.";
                } else {
                    $batchList[] = $tok;
                }
            }
            if (empty($batchList) && empty($errors)) {
                $errors[] = 'Batch IMEI list cannot be empty.';
            }
        } else {
            // Validate IMEI 1
            if ($imei1 === '') {
                $errors[] = 'IMEI 1 is strictly mandatory.';
            } elseif (!Security::validateImei($imei1, true)) {
                $errors[] = 'IMEI 1 must be exactly 15 numeric digits and pass Luhn check-digit verification.';
            }

            // Validate IMEI 2 (optional)
            if ($imei2 !== '') {
                if (!Security::validateImei($imei2, true)) {
                    $errors[] = 'IMEI 2 must be exactly 15 numeric digits and pass Luhn check-digit verification.';
                } elseif ($imei1 === $imei2) {
                    $errors[] = 'IMEI 2 cannot be identical to IMEI 1.';
                }
            } else {
                $imei2 = null;
            }
        }

        // Validate purchase date
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
            $errors[] = 'Purchase date must be in YYYY-MM-DD format.';
        }

        // Validate financial cost
        $purchaseCost = '0.00';
        if (!is_numeric($purchaseCostRaw) || (float)$purchaseCostRaw < 0) {
            $errors[] = 'Purchase cost must be a non-negative decimal amount.';
        } else {
            $purchaseCost = Financial::toDecimal((float)$purchaseCostRaw);
        }

        // Validate expected sale price
        $formattedExpectedSale = null;
        if ($expectedSalePrice !== null) {
            if (!is_numeric($expectedSalePrice) || (float)$expectedSalePrice < 0) {
                $errors[] = 'Expected sale price cannot be negative.';
            } else {
                $formattedExpectedSale = Financial::toDecimal((float)$expectedSalePrice);
            }
        }

        // Cross-field IMEI uniqueness checks
        if (empty($errors)) {
            if (!empty($batchList)) {
                foreach ($batchList as $bImei) {
                    $deviceConflict = $this->checkImeiConflicts($bImei, null);
                    if ($deviceConflict !== null) {
                        $errors[] = $deviceConflict;
                        break;
                    }
                }
            } else {
                $deviceConflict = $this->checkImeiConflicts($imei1, $imei2);
                if ($deviceConflict !== null) {
                    $errors[] = $deviceConflict;
                }
            }
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            $products = Database::fetchAll("
                SELECT id, brand, model_name, variant_name, default_sale_price 
                FROM products 
                WHERE item_type = 'SERIALIZED_PHONE' AND is_active = 1 
                ORDER BY brand ASC, model_name ASC
            ");
            $vendors = Database::fetchAll("
                SELECT id, display_name, business_name, phone, is_supplier
                FROM parties
                WHERE is_active = 1
                ORDER BY is_supplier DESC, display_name ASC
            ");
            View::render('phones/create_new', [
                'pageTitle'   => 'New Mobile Intake',
                'products'    => $products,
                'vendors'     => $vendors,
                'formData'    => [
                    'product_id'          => $productId,
                    'imei_1'              => $imei1,
                    'imei_2'              => $imei2,
                    'batch_imeis'         => $batchImeisRaw,
                    'serial_number'       => $serialNumber,
                    'ram'                 => $ram,
                    'storage'             => $storage,
                    'color'               => $color,
                    'purchase_date'       => $purchaseDate,
                    'purchase_cost'       => $purchaseCostRaw,
                    'expected_sale_price' => $expectedSalePrice,
                    'vendor_id'           => $vendorId > 0 ? $vendorId : '',
                    'payment_option'      => $paymentOption,
                    'payment_mode'        => $paymentMode,
                    'transaction_ref'     => $transactionRef,
                ],
                'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
            ], 'main');
            return;
        }

        $operatorId = Auth::id() ?? 1;
        $imeisToInsert = !empty($batchList)
            ? array_map(fn($im) => ['imei_1' => $im, 'imei_2' => null, 'serial_number' => null], $batchList)
            : [['imei_1' => $imei1, 'imei_2' => $imei2, 'serial_number' => $serialNumber !== '' ? $serialNumber : null]];

        // Perform atomic intake transaction
        try {
            $firstPhoneId = Database::transaction(function() use (
                $product, $productId, $imeisToInsert,
                $ram, $storage, $color, $purchaseDate, $purchaseCost,
                $formattedExpectedSale, $vendor, $vendorId,
                $paymentOption, $paymentMode, $transactionRef, $operatorId
            ) {
                $purchaseItemId = null;
                $newPurchaseId = null;
                $unitCount = count($imeisToInsert);

                if ($vendor) {
                    Party::touchRole($vendorId, 'supplier');
                    $totalAmount = Financial::multiply((string)$unitCount, $purchaseCost);
                    $paidAmount = ($paymentOption === 'PAID_NOW') ? $totalAmount : '0.00';
                    $dueAmount = Financial::subtract($totalAmount, $paidAmount);
                    $paymentStatus = (bccomp($totalAmount, '0.00', 2) === 0 || bccomp($paidAmount, $totalAmount, 2) >= 0) ? 'PAID' : 'UNPAID';
                    $purchaseNumber = 'PUR-' . date('Ymd', strtotime($purchaseDate)) . '-' . strtoupper(bin2hex(random_bytes(3)));

                    Database::execute("
                        INSERT INTO purchases (
                            purchase_number, vendor_id, purchase_date, vendor_invoice_no,
                            total_amount, paid_amount, due_amount, payment_status,
                            notes, created_by, created_at, updated_at
                        ) VALUES (
                            :pnum, :vid, :pdate, NULL,
                            :tot, :paid, :due, :pstatus,
                            :notes, :cby, NOW(), NOW()
                        )
                    ", [
                        ':pnum'    => $purchaseNumber,
                        ':vid'     => $vendorId,
                        ':pdate'   => $purchaseDate,
                        ':tot'     => $totalAmount,
                        ':paid'    => $paidAmount,
                        ':due'     => $dueAmount,
                        ':pstatus' => $paymentStatus,
                        ':notes'   => "New mobile intake ({$unitCount}x {$product['brand']} {$product['model_name']})",
                        ':cby'     => $operatorId,
                    ]);

                    $newPurchaseId = (int)Database::lastInsertId();
                    if ($newPurchaseId === 0) {
                        $newPurchaseId = (int)Database::fetchColumn("SELECT id FROM purchases WHERE purchase_number = :pnum", [':pnum' => $purchaseNumber]);
                    }

                    Database::execute("
                        INSERT INTO purchase_items (
                            purchase_id, product_id, item_type, quantity,
                            unit_cost, subtotal_cost, created_at
                        ) VALUES (
                            :pid, :prod_id, 'SERIALIZED_PHONE', :qty,
                            :ucost, :scost, NOW()
                        )
                    ", [
                        ':pid'     => $newPurchaseId,
                        ':prod_id' => $productId,
                        ':qty'     => $unitCount,
                        ':ucost'   => $purchaseCost,
                        ':scost'   => $totalAmount,
                    ]);

                    $purchaseItemId = (int)Database::lastInsertId();
                    if ($purchaseItemId === 0) {
                        $purchaseItemId = (int)Database::fetchColumn("SELECT MAX(id) FROM purchase_items WHERE purchase_id = :pid", [':pid' => $newPurchaseId]);
                    }

                    if ((float)$paidAmount > 0) {
                        $paymentNumber = 'PAY-' . date('Ymd', strtotime($purchaseDate)) . '-' . strtoupper(bin2hex(random_bytes(3)));
                        Database::execute("
                            INSERT INTO payments (
                                payment_number, transaction_type, reference_table,
                                reference_id, vendor_id, payment_date, amount,
                                payment_mode, transaction_ref, notes, received_by, created_at
                            ) VALUES (
                                :pnum, 'PURCHASE_PAYMENT', 'purchases',
                                :ref_id, :vid, :pdate, :amt,
                                :pmode, :txref, :notes, :rcv_by, NOW()
                            )
                        ", [
                            ':pnum'   => $paymentNumber,
                            ':ref_id' => $newPurchaseId,
                            ':vid'    => $vendorId,
                            ':pdate'  => $purchaseDate,
                            ':amt'    => $paidAmount,
                            ':pmode'  => $paymentMode,
                            ':txref'  => $transactionRef !== '' ? $transactionRef : null,
                            ':notes'  => "New phone intake payment [{$purchaseNumber}]",
                            ':rcv_by' => $operatorId,
                        ]);
                    }
                }

                $firstId = 0;
                foreach ($imeisToInsert as $unit) {
                    // 1. Insert physical device record
                    Database::execute("
                        INSERT INTO devices (imei_1, imei_2, serial_number, brand, model_name, created_at, updated_at)
                        VALUES (:i1, :i2, :sn, :brand, :model, NOW(), NOW())
                    ", [
                        ':i1'    => $unit['imei_1'],
                        ':i2'    => $unit['imei_2'],
                        ':sn'    => $unit['serial_number'],
                        ':brand' => $product['brand'],
                        ':model' => $product['model_name'],
                    ]);

                    $deviceId = (int)Database::lastInsertId();
                    if ($deviceId === 0) {
                        $deviceId = (int)Database::fetchColumn("SELECT id FROM devices WHERE imei_1 = :i1", [':i1' => $unit['imei_1']]);
                    }

                    // 2. Insert commercial phone episode
                    Database::execute("
                        INSERT INTO phones (
                            device_id, product_id, phone_type, ram, storage, color,
                            device_condition, status, acquisition_source, vendor_id, seller_party_id,
                            purchase_item_id, purchase_date, purchase_cost, repair_cost, other_cost,
                            total_cost_basis, expected_sale_price, created_by,
                            created_at, updated_at
                        ) VALUES (
                            :dev_id, :prod_id, 'NEW', :ram, :storage, :color,
                            'Brand New / Sealed Box', 'IN_STOCK', 'VENDOR_PURCHASE', :vid, :spid,
                            :pi_id, :pdate, :pcost, 0.00, 0.00,
                            :tcost, :expected_sale, :cby,
                            NOW(), NOW()
                        )
                    ", [
                        ':dev_id'        => $deviceId,
                        ':prod_id'       => $productId,
                        ':ram'           => $ram !== '' ? $ram : null,
                        ':storage'       => $storage !== '' ? $storage : null,
                        ':color'         => $color !== '' ? $color : null,
                        ':vid'           => $vendor ? $vendorId : null,
                        ':spid'          => $vendor ? $vendorId : null,
                        ':pi_id'         => $purchaseItemId,
                        ':pdate'         => $purchaseDate,
                        ':pcost'         => $purchaseCost,
                        ':tcost'         => $purchaseCost,
                        ':expected_sale' => $formattedExpectedSale,
                        ':cby'           => $operatorId,
                    ]);

                    $newPhoneId = (int)Database::lastInsertId();
                    if ($newPhoneId === 0) {
                        $newPhoneId = (int)Database::fetchColumn("SELECT MAX(id) FROM phones WHERE device_id = :did", [':did' => $deviceId]);
                    }
                    if ($firstId === 0) {
                        $firstId = $newPhoneId;
                    }

                    // 3. Link active phone episode to device
                    Database::execute("
                        UPDATE devices 
                        SET active_phone_id = :pid, updated_at = NOW() 
                        WHERE id = :did
                    ", [
                        ':pid' => $newPhoneId,
                        ':did' => $deviceId,
                    ]);

                    // 4. Audit Log
                    AuditLogger::log(
                        'NEW_PHONE_INTAKE',
                        'phones',
                        $newPhoneId,
                        null,
                        [
                            'device_id'   => $deviceId,
                            'product_id'  => $productId,
                            'brand'       => $product['brand'],
                            'model_name'  => $product['model_name'],
                            'imei_1'      => $unit['imei_1'],
                            'imei_2'      => $unit['imei_2'],
                            'vendor_id'   => $vendor ? $vendorId : null,
                            'purchase_id' => $newPurchaseId,
                        ],
                        "Intake new mobile: {$product['brand']} {$product['model_name']} (IMEI: {$unit['imei_1']})"
                    );
                }

                return $firstId;
            });

            $cnt = count($imeisToInsert);
            if ($cnt > 1) {
                View::flash('success', "{$cnt} new [{$product['brand']} {$product['model_name']}] units received into stock.");
                Security::safeRedirect('/phones/new');
            } else {
                View::flash('success', "New mobile phone [{$product['brand']} {$product['model_name']}] successfully received into stock (Episode #{$firstPhoneId}).");
                Security::safeRedirect("/phones/{$firstPhoneId}");
            }
        } catch (\Throwable $e) {
            View::flash('danger', 'System error while recording mobile intake: ' . $e->getMessage());
            Security::safeRedirect('/phones/create-new');
        }
    }

    /**
     * Render the intake form for a second-hand mobile phone.
     */
    public function createUsed(): void
    {
        $hasPerm = Authorization::hasPermission('buy_used_phones') || Authorization::hasPermission('manage_inventory');
        if (!$hasPerm) {
            Authorization::requirePermission('buy_used_phones');
        }

        $products = Database::fetchAll("
            SELECT id, brand, model_name, default_sale_price 
            FROM products 
            WHERE item_type = 'SERIALIZED_PHONE' AND is_active = 1 
            ORDER BY brand ASC, model_name ASC
        ");

        $parties = Database::fetchAll("
            SELECT pt.id, pt.display_name, pt.business_name, pt.phone, pt.is_customer, pt.is_supplier,
                   CASE WHEN EXISTS (
                       SELECT 1 FROM phones ph
                       WHERE ph.seller_party_id = pt.id
                         AND (ph.seller_aadhaar_encrypted IS NOT NULL OR ph.seller_id_number_masked IS NOT NULL)
                   ) THEN 1 ELSE 0 END AS has_saved_kyc
            FROM parties pt
            WHERE pt.is_active = 1
            ORDER BY pt.display_name ASC
        ");

        $preselectedPartyId = (int)($_GET['party_id'] ?? 0);
        $preParty = $preselectedPartyId > 0 ? Party::findById($preselectedPartyId) : null;
        $defaultBoughtFrom = ($preParty && trim((string)($preParty['business_name'] ?? '')) !== '') ? 'VENDOR' : 'CUSTOMER';

        View::render('phones/create_used', [
            'pageTitle'             => 'Second-Hand Mobile Intake',
            'products'              => $products,
            'parties'               => $parties,
            'kycRequiredForVendors' => Settings::get('kyc_required_for_vendors', '0') === '1',
            'formData'              => [
                'bought_from'     => $defaultBoughtFrom,
                'seller_party_id' => $preParty ? (int)$preParty['id'] : '',
                'seller_name'     => $preParty ? $preParty['display_name'] : '',
                'seller_phone'    => $preParty ? (string)($preParty['phone'] ?? '') : '',
                'purchase_date'   => date('Y-m-d'),
                'seller_id_type'  => 'AADHAAR',
                'payment_option'  => 'PAID_NOW',
                'payment_mode'    => 'CASH',
            ],
            'canViewCost'           => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Process second-hand mobile intake with seller identity & Aadhaar privacy.
     */
    public function storeUsed(): void
    {
        $hasPerm = Authorization::hasPermission('buy_used_phones') || Authorization::hasPermission('manage_inventory');
        if (!$hasPerm) {
            Authorization::requirePermission('buy_used_phones');
        }

        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired). Please try again.');
            Security::safeRedirect('/phones/create-used');
            return;
        }

        $boughtFrom        = strtoupper(trim($_POST['bought_from'] ?? 'CUSTOMER'));
        if (!in_array($boughtFrom, ['CUSTOMER', 'VENDOR'], true)) {
            $boughtFrom = 'CUSTOMER';
        }
        $sellerPartyId     = (int)($_POST['seller_party_id'] ?? 0);
        $reuseSavedKyc     = isset($_POST['reuse_saved_kyc']) && (string)$_POST['reuse_saved_kyc'] === '1';

        $productId         = (int)($_POST['product_id'] ?? 0);
        $imei1             = trim($_POST['imei_1'] ?? '');
        $imei2             = trim($_POST['imei_2'] ?? '');
        $serialNumber      = trim($_POST['serial_number'] ?? '');
        $ram               = trim($_POST['ram'] ?? '');
        $storage           = trim($_POST['storage'] ?? '');
        $color             = trim($_POST['color'] ?? '');
        $deviceCondition   = trim($_POST['device_condition'] ?? '');
        $sellerName        = trim($_POST['seller_name'] ?? '');
        $sellerPhone       = trim($_POST['seller_phone'] ?? '');
        $sellerIdTypeRaw   = strtoupper(trim($_POST['seller_id_type'] ?? 'AADHAAR'));
        $sellerIdType      = $sellerIdTypeRaw !== '' ? $sellerIdTypeRaw : 'AADHAAR';
        $rawIdNumber       = trim($_POST['seller_id_number'] ?? '');
        $purchaseDate      = trim($_POST['purchase_date'] ?? date('Y-m-d'));
        $purchaseCostRaw   = trim($_POST['purchase_cost'] ?? '');
        $expectedSalePrice = isset($_POST['expected_sale_price']) && $_POST['expected_sale_price'] !== '' ? trim($_POST['expected_sale_price']) : null;

        $paymentOption     = strtoupper(trim($_POST['payment_option'] ?? 'PAID_NOW'));
        if (!in_array($paymentOption, ['PAID_NOW', 'PAY_LATER'], true)) {
            $paymentOption = 'PAID_NOW';
        }
        $paidAmountRaw     = trim((string)($_POST['paid_amount'] ?? ''));
        $paymentMode       = strtoupper(trim($_POST['payment_mode'] ?? 'CASH'));
        if (!in_array($paymentMode, ['CASH', 'UPI', 'CARD', 'BANK_TRANSFER'], true)) {
            $paymentMode = 'CASH';
        }
        $transactionRef    = trim((string)($_POST['transaction_ref'] ?? ''));

        $errors = [];

        $selectedParty = $sellerPartyId > 0 ? Party::findById($sellerPartyId) : null;
        if ($sellerPartyId > 0 && !$selectedParty) {
            $errors[] = 'Selected seller party was not found.';
        } elseif ($selectedParty) {
            if ($sellerName === '') {
                $sellerName = $selectedParty['display_name'];
            }
            if ($sellerPhone === '') {
                $sellerPhone = (string)($selectedParty['phone'] ?? '');
            }
        }

        // Validate product
        $product = Database::fetchOne("
            SELECT id, brand, model_name, item_type 
            FROM products 
            WHERE id = :id AND is_active = 1
        ", [':id' => $productId]);

        if (!$product || $product['item_type'] !== 'SERIALIZED_PHONE') {
            $errors[] = 'Please select a valid serialized mobile phone model from the catalog.';
        }

        // Validate IMEI 1
        if ($imei1 === '') {
            $errors[] = 'IMEI 1 is strictly mandatory.';
        } elseif (!Security::validateImei($imei1, true)) {
            $errors[] = 'IMEI 1 must be exactly 15 numeric digits and pass Luhn check-digit verification.';
        }

        // Validate IMEI 2 (optional)
        if ($imei2 !== '') {
            if (!Security::validateImei($imei2, true)) {
                $errors[] = 'IMEI 2 must be exactly 15 numeric digits and pass Luhn check-digit verification.';
            } elseif ($imei1 === $imei2) {
                $errors[] = 'IMEI 2 cannot be identical to IMEI 1.';
            }
        } else {
            $imei2 = null;
        }

        // Validate device condition
        if ($deviceCondition === '') {
            $errors[] = 'Device condition / cosmetic assessment description is required.';
        }

        // Validate seller information
        if ($sellerName === '' || strlen($sellerName) > 100) {
            $errors[] = 'Seller full name is required (up to 100 characters).';
        }

        if ($sellerPhone !== '') {
            if (!Security::validatePhone($sellerPhone)) {
                $errors[] = 'Valid seller contact phone number (10 to 15 digits) is required.';
            }
        } elseif (!$selectedParty) {
            $errors[] = 'Valid seller contact phone number (10 to 15 digits) is required.';
        }

        // Determine dynamic KYC requirement:
        // Mandatory when seller party has NO business_name (walk-in / individual) OR when kyc_required_for_vendors = '1'
        $partyForKycCheck = $selectedParty ?: ($sellerPhone !== '' ? Party::findByPhone($sellerPhone) : null);
        $hasBusinessName = $partyForKycCheck && trim((string)($partyForKycCheck['business_name'] ?? '')) !== '';
        $kycRequiredForVendors = Settings::get('kyc_required_for_vendors', '0') === '1';
        $kycMandatory = !$hasBusinessName || $kycRequiredForVendors;

        // Validate Seller ID / Aadhaar (or reuse encrypted KYC from saved party)
        $aadhaarLast4 = null;
        $aadhaarHash = null;
        $aadhaarEncrypted = null;
        $idNumberMasked = null;
        $reusedFrontPath = null;
        $reusedBackPath = null;

        if ($reuseSavedKyc && $selectedParty) {
            $savedKyc = Database::fetchOne("
                SELECT seller_id_type, seller_aadhaar_last4, seller_aadhaar_hash,
                       seller_aadhaar_encrypted, seller_id_number_masked,
                       seller_aadhaar_front_path, seller_aadhaar_back_path
                FROM phones
                WHERE seller_party_id = :pid
                  AND (seller_aadhaar_encrypted IS NOT NULL OR seller_id_number_masked IS NOT NULL)
                ORDER BY id DESC
                LIMIT 1
            ", [':pid' => (int)$selectedParty['id']]);

            if ($savedKyc) {
                $sellerIdType     = $savedKyc['seller_id_type'] ?: 'AADHAAR';
                $aadhaarLast4     = $savedKyc['seller_aadhaar_last4'];
                $aadhaarHash      = $savedKyc['seller_aadhaar_hash'];
                $aadhaarEncrypted = $savedKyc['seller_aadhaar_encrypted'];
                $idNumberMasked   = $savedKyc['seller_id_number_masked'];
                $reusedFrontPath  = $savedKyc['seller_aadhaar_front_path'] ?? null;
                $reusedBackPath   = $savedKyc['seller_aadhaar_back_path'] ?? null;
            } elseif ($kycMandatory) {
                $errors[] = 'No saved KYC record found for this seller. Please enter their ID number.';
            } else {
                $sellerIdType = null;
            }
        } elseif ($rawIdNumber !== '') {
            $cleanIdDigits = preg_replace('/[^0-9]/', '', $rawIdNumber);
            if ($sellerIdType === 'AADHAAR') {
                if (strlen($cleanIdDigits) !== 12) {
                    $errors[] = 'Aadhaar number must contain exactly 12 numeric digits.';
                } else {
                    $aadhaarLast4 = substr($cleanIdDigits, -4);
                    $aadhaarHash = Security::hashAadhaar($cleanIdDigits);
                    $aadhaarEncrypted = Security::encryptAadhaar($cleanIdDigits);
                    $idNumberMasked = Security::maskAadhaar($cleanIdDigits);
                }
            } else {
                $idNumberMasked = Security::maskAadhaar($rawIdNumber);
            }
        } elseif ($kycMandatory) {
            if ($sellerIdType === 'AADHAAR') {
                $errors[] = 'Aadhaar number must contain exactly 12 numeric digits.';
            } else {
                $errors[] = 'Seller identification document number is required.';
            }
        } else {
            $sellerIdType = null;
        }

        // Validate purchase date
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
            $errors[] = 'Purchase date must be in YYYY-MM-DD format.';
        }

        // Validate financial cost & payment
        $purchaseCost = '0.00';
        $paidAmount = '0.00';
        if (!is_numeric($purchaseCostRaw) || (float)$purchaseCostRaw < 0) {
            $errors[] = 'Purchase cost must be a non-negative decimal amount.';
        } else {
            $purchaseCost = Financial::toDecimal((float)$purchaseCostRaw);
            if ($paymentOption === 'PAY_LATER') {
                $paidAmount = '0.00';
            } else {
                if ($paidAmountRaw === '') {
                    $paidAmount = $purchaseCost;
                } elseif (!is_numeric($paidAmountRaw) || (float)$paidAmountRaw < 0) {
                    $errors[] = 'Paid amount must be a non-negative decimal amount.';
                } else {
                    $paidAmount = Financial::toDecimal((float)$paidAmountRaw);
                    if (bccomp($paidAmount, $purchaseCost, 2) > 0) {
                        $errors[] = 'Paid amount cannot exceed buyback price.';
                    }
                }
            }
        }

        // Validate expected sale price
        $formattedExpectedSale = null;
        if ($expectedSalePrice !== null) {
            if (!is_numeric($expectedSalePrice) || (float)$expectedSalePrice < 0) {
                $errors[] = 'Expected sale price cannot be negative.';
            } else {
                $formattedExpectedSale = Financial::toDecimal((float)$expectedSalePrice);
            }
        }

        // Handle optional Aadhaar Front & Back Photo uploads (or preserve reused paths)
        $frontPhotoPath = $this->saveKycPhoto('aadhaar_front_photo', 'front', $errors);
        $backPhotoPath  = $this->saveKycPhoto('aadhaar_back_photo', 'back', $errors);
        if ($frontPhotoPath === null && $reusedFrontPath !== null) {
            $frontPhotoPath = $reusedFrontPath;
        }
        if ($backPhotoPath === null && $reusedBackPath !== null) {
            $backPhotoPath = $reusedBackPath;
        }

        // Check IMEI existence & handling for second-hand phone
        $existingDevice = null;
        if (empty($errors)) {
            // Find if this physical device already exists
            $existingDevice = $this->findExistingDevice($imei1, $imei2);

            if ($existingDevice) {
                // If it already has an active phone in IN_STOCK status, reject!
                if (!empty($existingDevice['active_phone_id'])) {
                    $activePhone = Database::fetchOne("
                        SELECT id, status 
                        FROM phones 
                        WHERE id = :id
                    ", [':id' => $existingDevice['active_phone_id']]);

                    if ($activePhone && $activePhone['status'] === 'IN_STOCK') {
                        $errors[] = "Device with IMEI {$imei1} is already active in stock (Episode #{$activePhone['id']}). Duplicate intake is prohibited.";
                    }
                }
            } else {
                // Check if individual IMEIs conflict across different devices
                $deviceConflict = $this->checkImeiConflicts($imei1, $imei2);
                if ($deviceConflict !== null) {
                    $errors[] = $deviceConflict;
                }
            }
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            $products = Database::fetchAll("
                SELECT id, brand, model_name, default_sale_price 
                FROM products 
                WHERE item_type = 'SERIALIZED_PHONE' AND is_active = 1 
                ORDER BY brand ASC, model_name ASC
            ");
            $parties = Database::fetchAll("
                SELECT pt.id, pt.display_name, pt.business_name, pt.phone, pt.is_customer, pt.is_supplier,
                       CASE WHEN EXISTS (
                           SELECT 1 FROM phones ph
                           WHERE ph.seller_party_id = pt.id
                             AND (ph.seller_aadhaar_encrypted IS NOT NULL OR ph.seller_id_number_masked IS NOT NULL)
                       ) THEN 1 ELSE 0 END AS has_saved_kyc
                FROM parties pt
                WHERE pt.is_active = 1
                ORDER BY pt.display_name ASC
            ");
            View::render('phones/create_used', [
                'pageTitle'             => 'Second-Hand Mobile Intake',
                'products'              => $products,
                'parties'               => $parties,
                'kycRequiredForVendors' => $kycRequiredForVendors,
                'formData'              => [
                    'bought_from'         => $boughtFrom,
                    'seller_party_id'     => $sellerPartyId > 0 ? $sellerPartyId : '',
                    'reuse_saved_kyc'     => $reuseSavedKyc ? '1' : '0',
                    'product_id'          => $productId,
                    'imei_1'              => $imei1,
                    'imei_2'              => $imei2,
                    'serial_number'       => $serialNumber,
                    'ram'                 => $ram,
                    'storage'             => $storage,
                    'color'               => $color,
                    'device_condition'    => $deviceCondition,
                    'seller_name'         => $sellerName,
                    'seller_phone'        => $sellerPhone,
                    'seller_id_type'      => $sellerIdType ?? 'AADHAAR',
                    'seller_id_number'    => '', // NEVER retain plaintext Aadhaar in view
                    'purchase_date'       => $purchaseDate,
                    'purchase_cost'       => $purchaseCostRaw,
                    'expected_sale_price' => $expectedSalePrice,
                    'payment_option'      => $paymentOption,
                    'paid_amount'         => $paidAmountRaw,
                    'payment_mode'        => $paymentMode,
                    'transaction_ref'     => $transactionRef,
                ],
                'canViewCost'           => Authorization::hasPermission('view_purchase_costs'),
            ], 'main');
            return;
        }

        $operatorId = Auth::id() ?? 1;

        // Perform atomic second-hand intake transaction
        try {
            $phoneId = Database::transaction(function() use (
                $boughtFrom, $selectedParty, $product, $productId, $existingDevice, $imei1, $imei2,
                $serialNumber, $ram, $storage, $color, $deviceCondition,
                $sellerName, $sellerPhone, $sellerIdType, $aadhaarLast4,
                $aadhaarHash, $aadhaarEncrypted, $idNumberMasked,
                $frontPhotoPath, $backPhotoPath,
                $purchaseDate, $purchaseCost, $paidAmount, $paymentMode, $transactionRef,
                $formattedExpectedSale, $operatorId
            ) {
                // 0. Resolve or create Seller Party and mark supplier role
                if ($selectedParty) {
                    $resolvedPartyId = (int)$selectedParty['id'];
                    Party::touchRole($resolvedPartyId, 'supplier');
                } else {
                    $resolvedPartyId = Party::findOrCreate([
                        'display_name' => $sellerName,
                        'phone'        => $sellerPhone,
                        'is_customer'  => 1,
                        'is_supplier'  => 1,
                    ]);
                }

                // 0b. Create linked Purchase Header & Item for unified payable / cashflow tracking
                $acquisitionSource = ($boughtFrom === 'VENDOR') ? 'VENDOR_PURCHASE' : 'CUSTOMER_BUYBACK';
                $dueAmount = Financial::subtract($purchaseCost, $paidAmount);
                $paymentStatus = 'UNPAID';
                if (bccomp($purchaseCost, '0.00', 2) === 0 || bccomp($paidAmount, $purchaseCost, 2) >= 0) {
                    $paymentStatus = 'PAID';
                } elseif ((float)$paidAmount > 0) {
                    $paymentStatus = 'PARTIAL';
                }

                $purchaseNumber = 'PUR-' . date('Ymd', strtotime($purchaseDate)) . '-' . strtoupper(bin2hex(random_bytes(3)));
                $purchaseNote = ($boughtFrom === 'VENDOR' ? 'Used phone purchase from vendor: ' : 'Used phone buyback: ')
                    . "{$product['brand']} {$product['model_name']} (IMEI: {$imei1})";

                Database::execute("
                    INSERT INTO purchases (
                        purchase_number, vendor_id, purchase_date, vendor_invoice_no,
                        total_amount, paid_amount, due_amount, payment_status,
                        notes, created_by, created_at, updated_at
                    ) VALUES (
                        :pnum, :vid, :pdate, NULL,
                        :tot, :paid, :due, :pstatus,
                        :notes, :cby, NOW(), NOW()
                    )
                ", [
                    ':pnum'    => $purchaseNumber,
                    ':vid'     => $resolvedPartyId,
                    ':pdate'   => $purchaseDate,
                    ':tot'     => $purchaseCost,
                    ':paid'    => $paidAmount,
                    ':due'     => $dueAmount,
                    ':pstatus' => $paymentStatus,
                    ':notes'   => $purchaseNote,
                    ':cby'     => $operatorId,
                ]);

                $newPurchaseId = (int)Database::lastInsertId();
                if ($newPurchaseId === 0) {
                    $newPurchaseId = (int)Database::fetchColumn("SELECT id FROM purchases WHERE purchase_number = :pnum", [':pnum' => $purchaseNumber]);
                }

                Database::execute("
                    INSERT INTO purchase_items (
                        purchase_id, product_id, item_type, quantity,
                        unit_cost, subtotal_cost, created_at
                    ) VALUES (
                        :pid, :prod_id, 'SERIALIZED_PHONE', 1,
                        :ucost, :scost, NOW()
                    )
                ", [
                    ':pid'     => $newPurchaseId,
                    ':prod_id' => $productId,
                    ':ucost'   => $purchaseCost,
                    ':scost'   => $purchaseCost,
                ]);

                $purchaseItemId = (int)Database::lastInsertId();
                if ($purchaseItemId === 0) {
                    $purchaseItemId = (int)Database::fetchColumn("SELECT MAX(id) FROM purchase_items WHERE purchase_id = :pid", [':pid' => $newPurchaseId]);
                }

                // 1. Resolve or create physical device record
                if ($existingDevice) {
                    $deviceId = (int)$existingDevice['id'];
                    // Update optional specs if not set
                    Database::execute("
                        UPDATE devices 
                        SET brand = :b, model_name = :m, updated_at = NOW() 
                        WHERE id = :id
                    ", [
                        ':b'  => $product['brand'],
                        ':m'  => $product['model_name'],
                        ':id' => $deviceId,
                    ]);
                } else {
                    Database::execute("
                        INSERT INTO devices (imei_1, imei_2, serial_number, brand, model_name, created_at, updated_at)
                        VALUES (:i1, :i2, :sn, :brand, :model, NOW(), NOW())
                    ", [
                        ':i1'    => $imei1,
                        ':i2'    => $imei2,
                        ':sn'    => $serialNumber !== '' ? $serialNumber : null,
                        ':brand' => $product['brand'],
                        ':model' => $product['model_name'],
                    ]);

                    $deviceId = (int)Database::lastInsertId();
                    if ($deviceId === 0) {
                        $deviceId = (int)Database::fetchColumn("SELECT id FROM devices WHERE imei_1 = :i1", [':i1' => $imei1]);
                    }
                }

                // 2. Insert new commercial phone episode
                $hasKycPhotoCols = false;
                try {
                    if (Database::isSqlite()) {
                        $pCols = Database::fetchAll("PRAGMA table_info(phones)");
                        $hasKycPhotoCols = in_array('seller_aadhaar_front_path', array_column($pCols, 'name'), true);
                    } else {
                        $pCols = Database::fetchAll("DESCRIBE phones");
                        $hasKycPhotoCols = in_array('seller_aadhaar_front_path', array_column($pCols, 'Field'), true);
                    }
                } catch (\Throwable) {}

                $vendorIdForPhone = ($boughtFrom === 'VENDOR') ? $resolvedPartyId : null;

                if ($hasKycPhotoCols) {
                    Database::execute("
                        INSERT INTO phones (
                            device_id, product_id, phone_type, ram, storage, color,
                            device_condition, status, acquisition_source, vendor_id, seller_party_id,
                            purchase_item_id, seller_name, seller_phone, seller_id_type,
                            seller_aadhaar_last4, seller_aadhaar_hash, seller_aadhaar_encrypted,
                            seller_id_number_masked, seller_aadhaar_front_path, seller_aadhaar_back_path,
                            purchase_date, purchase_cost,
                            repair_cost, other_cost, total_cost_basis,
                            expected_sale_price, created_by, created_at, updated_at
                        ) VALUES (
                            :dev_id, :prod_id, 'SECOND_HAND', :ram, :storage, :color,
                            :cond, 'IN_STOCK', :acq_src, :vid, :spid,
                            :pi_id, :sname, :sphone, :sid_type,
                            :slast4, :shash, :senc,
                            :smasked, :fpath, :bpath,
                            :pdate, :pcost,
                            0.00, 0.00, :tcost,
                            :expected_sale, :cby, NOW(), NOW()
                        )
                    ", [
                        ':dev_id'        => $deviceId,
                        ':prod_id'       => $productId,
                        ':ram'           => $ram !== '' ? $ram : null,
                        ':storage'       => $storage !== '' ? $storage : null,
                        ':color'         => $color !== '' ? $color : null,
                        ':cond'          => $deviceCondition,
                        ':acq_src'       => $acquisitionSource,
                        ':vid'           => $vendorIdForPhone,
                        ':spid'          => $resolvedPartyId,
                        ':pi_id'         => $purchaseItemId,
                        ':sname'         => $sellerName,
                        ':sphone'        => $sellerPhone !== '' ? $sellerPhone : null,
                        ':sid_type'      => $sellerIdType,
                        ':slast4'        => $aadhaarLast4,
                        ':shash'         => $aadhaarHash,
                        ':senc'          => $aadhaarEncrypted,
                        ':smasked'       => $idNumberMasked,
                        ':fpath'         => $frontPhotoPath,
                        ':bpath'         => $backPhotoPath,
                        ':pdate'         => $purchaseDate,
                        ':pcost'         => $purchaseCost,
                        ':tcost'         => $purchaseCost,
                        ':expected_sale' => $formattedExpectedSale,
                        ':cby'           => $operatorId,
                    ]);
                } else {
                    Database::execute("
                        INSERT INTO phones (
                            device_id, product_id, phone_type, ram, storage, color,
                            device_condition, status, acquisition_source, vendor_id, seller_party_id,
                            purchase_item_id, seller_name, seller_phone, seller_id_type,
                            seller_aadhaar_last4, seller_aadhaar_hash, seller_aadhaar_encrypted,
                            seller_id_number_masked, purchase_date, purchase_cost,
                            repair_cost, other_cost, total_cost_basis,
                            expected_sale_price, created_by, created_at, updated_at
                        ) VALUES (
                            :dev_id, :prod_id, 'SECOND_HAND', :ram, :storage, :color,
                            :cond, 'IN_STOCK', :acq_src, :vid, :spid,
                            :pi_id, :sname, :sphone, :sid_type,
                            :slast4, :shash, :senc,
                            :smasked, :pdate, :pcost,
                            0.00, 0.00, :tcost,
                            :expected_sale, :cby, NOW(), NOW()
                        )
                    ", [
                        ':dev_id'        => $deviceId,
                        ':prod_id'       => $productId,
                        ':ram'           => $ram !== '' ? $ram : null,
                        ':storage'       => $storage !== '' ? $storage : null,
                        ':color'         => $color !== '' ? $color : null,
                        ':cond'          => $deviceCondition,
                        ':acq_src'       => $acquisitionSource,
                        ':vid'           => $vendorIdForPhone,
                        ':spid'          => $resolvedPartyId,
                        ':pi_id'         => $purchaseItemId,
                        ':sname'         => $sellerName,
                        ':sphone'        => $sellerPhone !== '' ? $sellerPhone : null,
                        ':sid_type'      => $sellerIdType,
                        ':slast4'        => $aadhaarLast4,
                        ':shash'         => $aadhaarHash,
                        ':senc'          => $aadhaarEncrypted,
                        ':smasked'       => $idNumberMasked,
                        ':pdate'         => $purchaseDate,
                        ':pcost'         => $purchaseCost,
                        ':tcost'         => $purchaseCost,
                        ':expected_sale' => $formattedExpectedSale,
                        ':cby'           => $operatorId,
                    ]);
                }

                $newPhoneId = (int)Database::lastInsertId();
                if ($newPhoneId === 0) {
                    $newPhoneId = (int)Database::fetchColumn("SELECT MAX(id) FROM phones WHERE device_id = :did", [':did' => $deviceId]);
                }

                // 3. Point physical device's active episode to newly created episode
                Database::execute("
                    UPDATE devices 
                    SET active_phone_id = :pid, updated_at = NOW() 
                    WHERE id = :did
                ", [
                    ':pid' => $newPhoneId,
                    ':did' => $deviceId,
                ]);

                // 3b. Record payment row if paid_amount > 0
                if ((float)$paidAmount > 0) {
                    $paymentNumber = 'PAY-' . date('Ymd', strtotime($purchaseDate)) . '-' . strtoupper(bin2hex(random_bytes(3)));
                    Database::execute("
                        INSERT INTO payments (
                            payment_number, transaction_type, reference_table,
                            reference_id, vendor_id, payment_date, amount,
                            payment_mode, transaction_ref, notes, received_by, created_at
                        ) VALUES (
                            :pnum, 'PURCHASE_PAYMENT', 'purchases',
                            :ref_id, :vid, :pdate, :amt,
                            :pmode, :txref, :notes, :rcv_by, NOW()
                        )
                    ", [
                        ':pnum'   => $paymentNumber,
                        ':ref_id' => $newPurchaseId,
                        ':vid'    => $resolvedPartyId,
                        ':pdate'  => $purchaseDate,
                        ':amt'    => $paidAmount,
                        ':pmode'  => $paymentMode,
                        ':txref'  => $transactionRef !== '' ? $transactionRef : null,
                        ':notes'  => "Used phone intake payment [{$purchaseNumber}]",
                        ':rcv_by' => $operatorId,
                    ]);

                    $paymentId = (int)Database::lastInsertId();
                    AuditLogger::log(
                        'PURCHASE_PAYMENT_RECORDED',
                        'payments',
                        $paymentId,
                        null,
                        [
                            'purchase_id' => $newPurchaseId,
                            'phone_id'    => $newPhoneId,
                            'amount'      => $paidAmount,
                            'mode'        => $paymentMode,
                        ],
                        "Recorded used phone buyback payment of ₹{$paidAmount} for {$purchaseNumber}"
                    );
                }

                // 4. Audit Log (Plaintext Aadhaar is strictly excluded)
                AuditLogger::log(
                    'USED_PHONE_INTAKE',
                    'phones',
                    $newPhoneId,
                    null,
                    [
                        'device_id'          => $deviceId,
                        'product_id'         => $productId,
                        'brand'              => $product['brand'],
                        'model_name'         => $product['model_name'],
                        'imei_1'             => $imei1,
                        'imei_2'             => $imei2,
                        'phone_type'         => 'SECOND_HAND',
                        'acquisition_source' => $acquisitionSource,
                        'seller_party_id'    => $resolvedPartyId,
                        'purchase_id'        => $newPurchaseId,
                        'seller_name'        => $sellerName,
                        'seller_phone'       => $sellerPhone,
                        'seller_id_type'     => $sellerIdType,
                        'seller_id_masked'   => $idNumberMasked,
                    ],
                    "Intake second-hand mobile from {$boughtFrom} {$sellerName}: {$product['brand']} {$product['model_name']} (IMEI: {$imei1})"
                );

                return $newPhoneId;
            });

            View::flash('success', "Second-hand mobile phone [{$product['brand']} {$product['model_name']}] successfully purchased and logged into inventory (Episode #{$phoneId}).");
            Security::safeRedirect("/phones/{$phoneId}");
        } catch (\Throwable $e) {
            View::flash('danger', 'System error while recording second-hand phone intake: ' . $e->getMessage());
            Security::safeRedirect('/phones/create-used');
        }
    }

    /**
     * Show full commercial episode detail for a serialized phone.
     */
    public function show(array $params): void
    {
        Auth::requireLogin();

        $id = (int)($params['id'] ?? 0);
        $phone = Database::fetchOne("
            SELECT ph.*, 
                   d.imei_1, d.imei_2, d.serial_number, d.brand, d.model_name,
                   d.active_phone_id,
                   p.sku, c.name AS category_name,
                   u.username AS operator_username, u.full_name AS operator_name,
                   pt.id AS linked_party_id, pt.display_name AS linked_party_name, pt.business_name AS linked_party_business,
                   pur.id AS linked_purchase_id, pur.purchase_number AS linked_purchase_number, pur.payment_status AS linked_purchase_status
            FROM phones ph
            JOIN devices d ON d.id = ph.device_id
            JOIN products p ON p.id = ph.product_id
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN users u ON u.id = ph.created_by
            LEFT JOIN parties pt ON pt.id = COALESCE(ph.seller_party_id, ph.vendor_id)
            LEFT JOIN purchase_items pi ON pi.id = ph.purchase_item_id
            LEFT JOIN purchases pur ON pur.id = pi.purchase_id
            WHERE ph.id = :id
        ", [':id' => $id]);

        if (!$phone) {
            View::flash('danger', 'Mobile phone record not found.');
            Security::safeRedirect('/phones');
            return;
        }

        // Direct costs ledger
        $directCosts = Database::fetchAll("
            SELECT pdc.*, u.username AS added_by_username
            FROM phone_direct_costs pdc
            LEFT JOIN users u ON u.id = pdc.created_by
            WHERE pdc.phone_id = :pid
            ORDER BY pdc.cost_date DESC, pdc.id DESC
        ", [':pid' => $id]);

        // Commercial history of the physical device (past episodes)
        $episodes = Database::fetchAll("
            SELECT ph.id, ph.phone_type, ph.status, ph.acquisition_source,
                   ph.purchase_date, ph.sold_at, ph.purchase_cost, ph.total_cost_basis,
                   ph.expected_sale_price, ph.seller_name,
                   u.username AS operator_username
            FROM phones ph
            LEFT JOIN users u ON u.id = ph.created_by
            WHERE ph.device_id = :did
            ORDER BY ph.id DESC
        ", [':did' => $phone['device_id']]);

        // Permissions
        $canViewCost = Authorization::hasPermission('view_purchase_costs');
        $canViewSensitiveId = Authorization::hasPermission('view_sensitive_id');
        $canAddCost = Authorization::hasPermission('manage_repairs') || Authorization::hasPermission('manage_inventory') || Auth::isOwner();

        // Server-side cost suppression if unprivileged
        if (!$canViewCost) {
            $phone['purchase_cost'] = null;
            $phone['repair_cost'] = null;
            $phone['other_cost'] = null;
            $phone['total_cost_basis'] = null;

            foreach ($directCosts as &$dc) {
                $dc['amount'] = null;
            }
            unset($dc);

            foreach ($episodes as &$ep) {
                $ep['purchase_cost'] = null;
                $ep['total_cost_basis'] = null;
            }
            unset($ep);
        }

        View::render('phones/show', [
            'pageTitle'          => "{$phone['brand']} {$phone['model_name']} (#{$phone['id']})",
            'phone'              => $phone,
            'directCosts'        => $directCosts,
            'episodes'           => $episodes,
            'canViewCost'        => $canViewCost,
            'canViewSensitiveId' => $canViewSensitiveId,
            'canAddCost'         => $canAddCost,
        ], 'main');
    }

    /**
     * Controlled decryption endpoint for sensitive Aadhaar ID.
     */
    public function revealAadhaar(array $params): void
    {
        Authorization::requirePermission('view_sensitive_id');

        $id = (int)($params['id'] ?? 0);
        $phone = Database::fetchOne("
            SELECT id, seller_name, seller_phone, seller_aadhaar_encrypted, seller_id_number_masked
            FROM phones 
            WHERE id = :id
        ", [':id' => $id]);

        if (!$phone) {
            $this->jsonResponse(['success' => false, 'error' => 'Phone record not found.'], 404);
            return;
        }

        $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            $this->jsonResponse(['success' => false, 'error' => 'CSRF verification failed.'], 403);
            return;
        }

        if (empty($phone['seller_aadhaar_encrypted'])) {
            $this->jsonResponse(['success' => false, 'error' => 'No encrypted Aadhaar payload exists for this record.'], 400);
            return;
        }

        $decrypted = Security::decryptAadhaar($phone['seller_aadhaar_encrypted']);
        if ($decrypted === null) {
            $this->jsonResponse(['success' => false, 'error' => 'Decryption failed: cryptographic payload corrupted or invalid key.'], 500);
            return;
        }

        // Format Aadhaar with spaces (XXXX XXXX XXXX)
        $formatted = trim(chunk_split($decrypted, 4, ' '));

        // Audit Log sensitive ID access
        AuditLogger::log(
            'SENSITIVE_ID_VIEWED',
            'phones',
            $id,
            null,
            ['seller_name' => $phone['seller_name'], 'action' => 'REVEAL_AADHAAR'],
            "Operator revealed Aadhaar number for seller {$phone['seller_name']} on Phone Episode #{$id}"
        );

        $this->jsonResponse([
            'success'   => true,
            'aadhaar'   => $formatted,
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Render the form to add a direct cost to a phone episode.
     */
    public function showAddCost(array $params): void
    {
        $hasPerm = Authorization::hasPermission('manage_repairs') || Authorization::hasPermission('manage_inventory') || Auth::isOwner();
        if (!$hasPerm) {
            Authorization::requirePermission('manage_repairs');
        }

        $id = (int)($params['id'] ?? 0);
        $phone = Database::fetchOne("
            SELECT ph.id, ph.status, ph.total_cost_basis, ph.repair_cost, ph.other_cost,
                   d.brand, d.model_name, d.imei_1
            FROM phones ph
            JOIN devices d ON d.id = ph.device_id
            WHERE ph.id = :id
        ", [':id' => $id]);

        if (!$phone) {
            View::flash('danger', 'Phone record not found.');
            Security::safeRedirect('/phones');
            return;
        }

        if ($phone['status'] !== 'IN_STOCK') {
            View::flash('danger', "Direct costs can only be added to phones that are currently IN_STOCK (Current status: {$phone['status']}).");
            Security::safeRedirect("/phones/{$id}");
            return;
        }

        View::render('phones/add_cost', [
            'pageTitle'   => "Add Direct Cost: {$phone['brand']} {$phone['model_name']}",
            'phone'       => $phone,
            'formData'    => [
                'cost_date' => date('Y-m-d'),
                'cost_type' => 'DISPLAY',
            ],
            'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Process adding a direct cost and atomically update the phone's cost basis.
     */
    public function addCost(array $params): void
    {
        $hasPerm = Authorization::hasPermission('manage_repairs') || Authorization::hasPermission('manage_inventory') || Auth::isOwner();
        if (!$hasPerm) {
            Authorization::requirePermission('manage_repairs');
        }

        $id = (int)($params['id'] ?? 0);
        $phone = Database::fetchOne("
            SELECT ph.id, ph.status, ph.purchase_cost, ph.repair_cost, ph.other_cost, ph.total_cost_basis,
                   d.brand, d.model_name, d.imei_1
            FROM phones ph
            JOIN devices d ON d.id = ph.device_id
            WHERE ph.id = :id
        ", [':id' => $id]);

        if (!$phone) {
            View::flash('danger', 'Phone record not found.');
            Security::safeRedirect('/phones');
            return;
        }

        if ($phone['status'] !== 'IN_STOCK') {
            View::flash('danger', "Direct costs can only be added to phones that are currently IN_STOCK.");
            Security::safeRedirect("/phones/{$id}");
            return;
        }

        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired). Please try again.');
            Security::safeRedirect("/phones/{$id}/costs/create");
            return;
        }

        $costType    = strtoupper(trim($_POST['cost_type'] ?? ''));
        $description = trim($_POST['description'] ?? '');
        $amountRaw   = trim($_POST['amount'] ?? '');
        $costDate    = trim($_POST['cost_date'] ?? date('Y-m-d'));

        $errors = [];

        // Valid cost types
        $allowedTypes = [
            'DISPLAY', 'BATTERY', 'PARTS', 'LABOR', 'REPAIR_OTHER', 'REPAIR',
            'CLEANING', 'PACKAGING', 'LOGISTICS', 'OTHER'
        ];

        if (!in_array($costType, $allowedTypes, true)) {
            $errors[] = 'Please select a valid cost classification.';
        }

        if ($description === '' || strlen($description) > 255) {
            $errors[] = 'A descriptive reason or invoice note (up to 255 characters) is required.';
        }

        if (!is_numeric($amountRaw) || (float)$amountRaw <= 0) {
            $errors[] = 'Cost amount must be a positive decimal number greater than 0.00.';
        } else {
            $amount = Financial::format((string)(float)$amountRaw);
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $costDate)) {
            $errors[] = 'Cost date must be in YYYY-MM-DD format.';
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            View::render('phones/add_cost', [
                'pageTitle'   => "Add Direct Cost: {$phone['brand']} {$phone['model_name']}",
                'phone'       => $phone,
                'formData'    => [
                    'cost_type'   => $costType,
                    'description' => $description,
                    'amount'      => $amountRaw,
                    'cost_date'   => $costDate,
                ],
                'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
            ], 'main');
            return;
        }

        $operatorId = Auth::id() ?? 1;

        // Atomic transaction: Insert direct cost & recalculate cost basis
        try {
            Database::transaction(function() use ($phone, $id, $costType, $description, $amount, $costDate, $operatorId) {
                // 1. Insert direct cost record
                Database::execute("
                    INSERT INTO phone_direct_costs (phone_id, cost_type, description, amount, cost_date, created_by, created_at)
                    VALUES (:pid, :ctype, :desc, :amt, :cdate, :cby, NOW())
                ", [
                    ':pid'   => $id,
                    ':ctype' => $costType,
                    ':desc'  => $description,
                    ':amt'   => $amount,
                    ':cdate' => $costDate,
                    ':cby'   => $operatorId,
                ]);

                $costId = (int)Database::lastInsertId();

                // 2. Fetch all direct costs for this phone to recalculate repair_cost vs other_cost accurately
                $allCosts = Database::fetchAll("SELECT cost_type, amount FROM phone_direct_costs WHERE phone_id = :pid", [':pid' => $id]);

                $totalRepair = '0.00';
                $totalOther = '0.00';
                $repairTypes = ['DISPLAY', 'BATTERY', 'PARTS', 'LABOR', 'REPAIR_OTHER', 'REPAIR'];

                foreach ($allCosts as $c) {
                    if (in_array($c['cost_type'], $repairTypes, true)) {
                        $totalRepair = Financial::add($totalRepair, (string)$c['amount']);
                    } else {
                        $totalOther = Financial::add($totalOther, (string)$c['amount']);
                    }
                }

                // 3. Formulate total cost basis: purchase_cost + repair_cost + other_cost
                $totalCostBasis = Financial::calculateUsedPhoneCostBasis(
                    (string)$phone['purchase_cost'],
                    $totalRepair,
                    $totalOther
                );

                // 4. Update phones row
                Database::execute("
                    UPDATE phones 
                    SET repair_cost = :rcost, 
                        other_cost = :ocost, 
                        total_cost_basis = :tcost,
                        updated_at = NOW()
                    WHERE id = :id
                ", [
                    ':rcost' => $totalRepair,
                    ':ocost' => $totalOther,
                    ':tcost' => $totalCostBasis,
                    ':id'    => $id,
                ]);

                // 5. Audit Log
                AuditLogger::log(
                    'PHONE_COST_ADDED',
                    'phone_direct_costs',
                    $costId,
                    null,
                    [
                        'phone_id'         => $id,
                        'cost_type'        => $costType,
                        'amount'           => $amount,
                        'total_cost_basis' => $totalCostBasis,
                    ],
                    "Added {$costType} cost of ₹{$amount} to Phone Episode #{$id} ({$description})"
                );
            });

            View::flash('success', "Direct cost of ₹{$amount} successfully logged. Phone cost basis updated.");
            Security::safeRedirect("/phones/{$id}");
        } catch (\Throwable $e) {
            View::flash('danger', 'System error while adding direct cost: ' . $e->getMessage());
            Security::safeRedirect("/phones/{$id}/costs/create");
        }
    }

    /**
     * Check if an IMEI (1 or 2) collides with an existing device record.
     * Returns conflict description string if conflict exists, null otherwise.
     */
    private function checkImeiConflicts(string $imei1, ?string $imei2): ?string
    {
        // 1. Check IMEI 1 in devices (imei_1 or imei_2)
        $conflict1 = Database::fetchOne("
            SELECT id, brand, model_name, imei_1, imei_2 
            FROM devices 
            WHERE imei_1 = :i1 OR imei_2 = :i1 
            LIMIT 1
        ", [':i1' => $imei1]);

        if ($conflict1) {
            return "IMEI 1 ({$imei1}) is already registered to Device #{$conflict1['id']} ({$conflict1['brand']} {$conflict1['model_name']}).";
        }

        // 2. Check IMEI 2 in devices (imei_1 or imei_2)
        if ($imei2 !== null) {
            $conflict2 = Database::fetchOne("
                SELECT id, brand, model_name, imei_1, imei_2 
                FROM devices 
                WHERE imei_1 = :i2 OR imei_2 = :i2 
                LIMIT 1
            ", [':i2' => $imei2]);

            if ($conflict2) {
                return "IMEI 2 ({$imei2}) is already registered to Device #{$conflict2['id']} ({$conflict2['brand']} {$conflict2['model_name']}).";
            }
        }

        return null;
    }

    /**
     * Find existing physical device matching either IMEI 1 or IMEI 2.
     */
    private function findExistingDevice(string $imei1, ?string $imei2): ?array
    {
        if ($imei2 !== null) {
            return Database::fetchOne("
                SELECT * 
                FROM devices 
                WHERE imei_1 = :i1 OR imei_2 = :i1 OR imei_1 = :i2 OR imei_2 = :i2 
                LIMIT 1
            ", [':i1' => $imei1, ':i2' => $imei2]);
        }

        return Database::fetchOne("
            SELECT * 
            FROM devices 
            WHERE imei_1 = :i1 OR imei_2 = :i1 
            LIMIT 1
        ", [':i1' => $imei1]);
    }

    /**
     * Securely stream Aadhaar front/back KYC photo to authorized staff/owner.
     */
    public function viewKycPhoto(array $params): void
    {
        Auth::requireLogin();
        if (!Authorization::hasPermission('manage_phones') && !Auth::isOwner()) {
            http_response_code(403);
            die('Access denied.');
        }

        $id = (int)($params['id'] ?? 0);
        $side = strtolower(trim((string)($params['side'] ?? '')));
        if ($id <= 0 || !in_array($side, ['front', 'back'], true)) {
            http_response_code(404);
            die('KYC photo not found.');
        }

        $col = ($side === 'front') ? 'seller_aadhaar_front_path' : 'seller_aadhaar_back_path';
        $row = Database::fetchOne("SELECT {$col} AS kyc_file FROM phones WHERE id = :id", [':id' => $id]);
        $filename = $row['kyc_file'] ?? '';
        if ($filename === '' || str_contains($filename, '/') || str_contains($filename, '\\') || str_contains($filename, '..')) {
            http_response_code(404);
            die('KYC photo not available.');
        }

        $fullPath = AMH_STORAGE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'kyc' . DIRECTORY_SEPARATOR . $filename;
        if (!file_exists($fullPath)) {
            http_response_code(404);
            die('KYC file missing on disk.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $fullPath) : 'image/jpeg';
        if ($finfo) finfo_close($finfo);

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($fullPath));
        header('Cache-Control: private, max-age=3600');
        readfile($fullPath);
        exit;
    }

    /**
     * Validate and store an uploaded KYC image securely outside public/.
     */
    private function saveKycPhoto(string $fieldName, string $side, array &$errors): ?string
    {
        if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $file = $_FILES[$fieldName];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Failed to upload Aadhaar {$side} photo (error code {$file['error']}).";
            return null;
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            $errors[] = "Aadhaar {$side} photo must be under 5 MB.";
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);

        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($extMap[$mime])) {
            $errors[] = "Aadhaar {$side} photo must be a valid JPEG, PNG, or WEBP image.";
            return null;
        }

        $dir = AMH_STORAGE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'kyc';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $filename = 'kyc_' . $side . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
        $dest = $dir . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $errors[] = "Could not save Aadhaar {$side} photo to secure storage.";
            return null;
        }

        return $filename;
    }

    /**
     * Helper to output JSON response.
     */
    private function jsonResponse(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
}
