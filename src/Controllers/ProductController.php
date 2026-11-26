<?php
declare(strict_types=1);

namespace AMH\Controllers;

use AMH\Auth;
use AMH\Authorization;
use AMH\Database;
use AMH\Security;
use AMH\View;
use AMH\AuditLogger;
use AMH\Settings;

/**
 * Master Product Catalog Controller
 *
 * Manages serialized mobile models and accessory catalog records,
 * product variations, barcodes, and bulk catalog creation.
 */
class ProductController
{
    private static function hasVariantCols(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $cols = Database::fetchAll("DESCRIBE products");
                $fields = array_column($cols, 'Field');
                $has = in_array('variant_name', $fields, true) && in_array('barcode', $fields, true);
            } catch (\Throwable) {
                try {
                    $cols = Database::fetchAll("PRAGMA table_info(products)");
                    $fields = array_column($cols, 'name');
                    $has = in_array('variant_name', $fields, true) && in_array('barcode', $fields, true);
                } catch (\Throwable) {
                    $has = false;
                }
            }
        }
        return $has;
    }
    /**
     * Display searchable, filterable, and paginated product catalog.
     */
    public function index(): void
    {
        Auth::requireLogin();

        $search       = trim($_GET['q'] ?? '');
        $categoryId   = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id'] : null;
        $itemType     = trim($_GET['item_type'] ?? 'ALL');
        $status       = trim($_GET['status'] ?? 'all');
        $stockStatus  = trim($_GET['stock_status'] ?? 'all');
        $page         = max(1, (int)($_GET['page'] ?? 1));
        $limit        = 20;
        $offset       = ($page - 1) * $limit;

        // Build parameterized query
        $where = [];
        $params = [];

        $hasVariants = self::hasVariantCols();

        if ($search !== '') {
            if ($hasVariants) {
                $where[] = "(p.brand LIKE :q1 OR p.model_name LIKE :q2 OR p.sku LIKE :q3 OR p.barcode LIKE :q4 OR p.variant_name LIKE :q5)";
                $params[':q1'] = '%' . $search . '%';
                $params[':q2'] = '%' . $search . '%';
                $params[':q3'] = '%' . $search . '%';
                $params[':q4'] = '%' . $search . '%';
                $params[':q5'] = '%' . $search . '%';
            } else {
                $where[] = "(p.brand LIKE :q1 OR p.model_name LIKE :q2 OR p.sku LIKE :q3)";
                $params[':q1'] = '%' . $search . '%';
                $params[':q2'] = '%' . $search . '%';
                $params[':q3'] = '%' . $search . '%';
            }
        }

        if ($categoryId !== null && $categoryId > 0) {
            $where[] = "p.category_id = :cat_id";
            $params[':cat_id'] = $categoryId;
        }

        if (in_array($itemType, ['SERIALIZED_PHONE', 'ACCESSORY'], true)) {
            $where[] = "p.item_type = :item_type";
            $params[':item_type'] = $itemType;
        }

        if ($status === 'active') {
            $where[] = "p.is_active = 1";
        } elseif ($status === 'inactive') {
            $where[] = "p.is_active = 0";
        }

        if ($stockStatus === 'in_stock') {
            $where[] = "COALESCE(s.quantity, 0) > p.min_stock_alert";
        } elseif ($stockStatus === 'low_stock') {
            $where[] = "(COALESCE(s.quantity, 0) > 0 AND COALESCE(s.quantity, 0) <= p.min_stock_alert)";
        } elseif ($stockStatus === 'out_of_stock') {
            $where[] = "COALESCE(s.quantity, 0) <= 0";
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        // Get total count for pagination
        $countSql = "
            SELECT COUNT(*)
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN inventory_stock s ON s.product_id = p.id
            {$whereClause}
        ";
        $totalRecords = (int)Database::fetchColumn($countSql, $params);
        $totalPages = max(1, (int)ceil($totalRecords / $limit));

        $variantColsSql = $hasVariants ? "p.parent_product_id, p.variant_name, p.variant_attributes, p.barcode," : "";

        // Fetch paginated products with category and stock info
        $dataSql = "
            SELECT p.id, p.category_id, p.brand, p.model_name, {$variantColsSql} p.item_type, p.sku,
                   p.min_stock_alert, p.default_sale_price, p.is_active, p.created_at,
                   c.name AS category_name,
                   COALESCE(s.quantity, 0) AS stock_quantity,
                   COALESCE(s.avg_unit_cost, 0.00) AS avg_unit_cost,
                   s.last_restocked_at
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN inventory_stock s ON s.product_id = p.id
            {$whereClause}
            ORDER BY p.brand ASC, p.model_name ASC
            LIMIT {$limit} OFFSET {$offset}
        ";

        $products = Database::fetchAll($dataSql, $params);

        // Fetch categories for filter dropdown
        $categories = Database::fetchAll("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC");

        View::render('products/index', [
            'pageTitle'       => 'Product Catalog',
            'products'        => $products,
            'categories'      => $categories,
            'search'          => $search,
            'selectedCat'     => $categoryId,
            'selectedType'    => $itemType,
            'selectedStatus'  => $status,
            'selectedStock'   => $stockStatus,
            'page'            => $page,
            'totalPages'      => $totalPages,
            'totalRecords'    => $totalRecords,
            'canManage'       => Authorization::hasPermission('manage_inventory'),
            'canViewCost'     => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Render the create product form.
     */
    public function create(): void
    {
        Authorization::requirePermission('manage_inventory');

        $categories = Database::fetchAll("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC");
        $variationAttrs = class_exists(Settings::class)
            ? Settings::getList('catalog_variation_attributes', ['RAM', 'Storage', 'Color', 'Wattage'])
            : ['RAM', 'Storage', 'Color', 'Wattage'];

        View::render('products/create', [
            'pageTitle'      => 'Add New Product',
            'categories'     => $categories,
            'variationAttrs' => $variationAttrs,
            'formData'       => [
                'min_stock_alert' => 2,
                'item_type'       => 'ACCESSORY',
                'is_active'       => 1,
            ],
            'canViewCost'    => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Store a newly created product in the catalog.
     */
    public function store(): void
    {
        Authorization::requirePermission('manage_inventory');

        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired). Please try again.');
            Security::safeRedirect('/products/create');
            return;
        }

        $categoryId      = (int)($_POST['category_id'] ?? 0);
        $brand           = trim($_POST['brand'] ?? '');
        $modelName       = trim($_POST['model_name'] ?? '');
        $itemType        = strtoupper(trim($_POST['item_type'] ?? 'ACCESSORY'));
        $sku             = trim($_POST['sku'] ?? '');
        $barcode         = trim($_POST['barcode'] ?? '');
        $variantName     = trim($_POST['variant_name'] ?? '');
        $rawAttrValues   = $_POST['variant_attrs'] ?? [];
        $minStockAlert   = max(0, (int)($_POST['min_stock_alert'] ?? 2));
        $defaultSalePrice= isset($_POST['default_sale_price']) && $_POST['default_sale_price'] !== '' ? (float)$_POST['default_sale_price'] : null;
        $isActive        = isset($_POST['is_active']) ? 1 : 0;

        // Opening stock optional inputs
        $openingStockQty = max(0, (int)($_POST['opening_stock_qty'] ?? 0));
        $openingUnitCost = max(0.0, (float)($_POST['opening_unit_cost'] ?? 0.00));

        $errors = [];

        // Validate Category
        $catExists = Database::fetchOne("SELECT id, name FROM categories WHERE id = :id", [':id' => $categoryId]);
        if (!$catExists) {
            $errors[] = 'Please select a valid product category.';
        }

        if (strlen($brand) < 1 || strlen($brand) > 100) {
            $errors[] = 'Brand must be between 1 and 100 characters.';
        }

        if (strlen($modelName) < 1 || strlen($modelName) > 150) {
            $errors[] = 'Model name must be between 1 and 150 characters.';
        }

        if (!in_array($itemType, ['SERIALIZED_PHONE', 'ACCESSORY'], true)) {
            $errors[] = 'Invalid item type selected.';
        }

        // Validate SKU if provided
        $cleanSku = null;
        if ($sku !== '') {
            $cleanSku = strtoupper(preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $sku));
            if (strlen($cleanSku) < 2 || strlen($cleanSku) > 50) {
                $errors[] = 'SKU must be between 2 and 50 alphanumeric characters.';
            } else {
                $existingSku = Database::fetchOne("SELECT id FROM products WHERE sku = :sku LIMIT 1", [':sku' => $cleanSku]);
                if ($existingSku) {
                    $errors[] = "The SKU '{$cleanSku}' is already registered to another product.";
                }
            }
        }

        if ($defaultSalePrice !== null && $defaultSalePrice < 0) {
            $errors[] = 'Default sale price cannot be negative.';
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            $categories = Database::fetchAll("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC");
            View::render('products/create', [
                'pageTitle'   => 'Add New Product',
                'categories'  => $categories,
                'formData'    => [
                    'category_id'        => $categoryId,
                    'brand'              => $brand,
                    'model_name'         => $modelName,
                    'item_type'          => $itemType,
                    'sku'                => $sku,
                    'min_stock_alert'    => $minStockAlert,
                    'default_sale_price' => $defaultSalePrice,
                    'is_active'          => $isActive,
                    'opening_stock_qty'  => $openingStockQty,
                    'opening_unit_cost'  => $openingUnitCost,
                ],
                'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
            ], 'main');
            return;
        }

        $operatorId = Auth::id() ?? 1;
        $hasVariants = self::hasVariantCols();
        $cleanBarcode = $barcode !== '' ? substr($barcode, 0, 100) : null;

        $attrMap = [];
        if (is_array($rawAttrValues)) {
            foreach ($rawAttrValues as $ak => $av) {
                $avClean = trim((string)$av);
                if ($avClean !== '') {
                    $attrMap[trim((string)$ak)] = $avClean;
                }
            }
        }
        if ($variantName === '' && !empty($attrMap)) {
            $variantName = implode(' / ', array_values($attrMap));
        }
        $variantAttrsJson = !empty($attrMap) ? json_encode($attrMap, JSON_UNESCAPED_UNICODE) : null;
        $cleanVariantName = $variantName !== '' ? substr($variantName, 0, 150) : null;

        // Check if multiple variation rows were submitted alongside the base product
        $extraVariants = $_POST['variants'] ?? [];

        $newProductId = Database::transaction(function() use (
            $categoryId, $brand, $modelName, $itemType, $cleanSku,
            $minStockAlert, $defaultSalePrice, $isActive, $openingStockQty,
            $openingUnitCost, $operatorId, $hasVariants, $cleanBarcode,
            $cleanVariantName, $variantAttrsJson, $extraVariants
        ) {
            if ($hasVariants) {
                Database::execute("
                    INSERT INTO products (
                        category_id, brand, model_name, variant_name, variant_attributes,
                        item_type, sku, barcode, min_stock_alert, default_sale_price, is_active,
                        created_at, updated_at
                    ) VALUES (
                        :cid, :brand, :model, :vname, :vattrs,
                        :itype, :sku, :barcode, :alert, :price, :act,
                        NOW(), NOW()
                    )
                ", [
                    ':cid'     => $categoryId,
                    ':brand'   => $brand,
                    ':model'   => $modelName,
                    ':vname'   => $cleanVariantName,
                    ':vattrs'  => $variantAttrsJson,
                    ':itype'   => $itemType,
                    ':sku'     => $cleanSku,
                    ':barcode' => $cleanBarcode,
                    ':alert'   => $minStockAlert,
                    ':price'   => $defaultSalePrice,
                    ':act'     => $isActive,
                ]);
            } else {
                Database::execute("
                    INSERT INTO products (
                        category_id, brand, model_name, item_type, sku,
                        min_stock_alert, default_sale_price, is_active,
                        created_at, updated_at
                    ) VALUES (
                        :cid, :brand, :model, :itype, :sku,
                        :alert, :price, :act,
                        NOW(), NOW()
                    )
                ", [
                    ':cid'   => $categoryId,
                    ':brand' => $brand,
                    ':model' => $modelName,
                    ':itype' => $itemType,
                    ':sku'   => $cleanSku,
                    ':alert' => $minStockAlert,
                    ':price' => $defaultSalePrice,
                    ':act'   => $isActive,
                ]);
            }

            $productId = (int)Database::fetchColumn("SELECT LAST_INSERT_ID()");
            if ($productId === 0) {
                // Fallback for drivers where LAST_INSERT_ID() query needs explicit column
                $productId = (int)Database::fetchColumn("SELECT MAX(id) FROM products");
            }

            // If item is an accessory, establish its inventory stock record
            if ($itemType === 'ACCESSORY') {
                Database::execute("
                    INSERT INTO inventory_stock (product_id, quantity, avg_unit_cost, last_restocked_at, updated_at)
                    VALUES (:pid, :qty, :cost, " . ($openingStockQty > 0 ? "NOW()" : "NULL") . ", NOW())
                ", [
                    ':pid'  => $productId,
                    ':qty'  => $openingStockQty,
                    ':cost' => $openingUnitCost,
                ]);

                // If opening stock quantity is provided, record it in stock_movements ledger
                if ($openingStockQty > 0) {
                    Database::execute("
                        INSERT INTO stock_movements (
                            product_id, movement_type, quantity_change, quantity_before, quantity_after,
                            unit_cost, reference_table, reference_id, notes, created_by, created_at
                        ) VALUES (
                            :pid, 'OPENING_STOCK', :qchange, 0, :qafter,
                            :cost, 'inventory_stock', :ref_id, 'Opening stock recorded at catalog creation', :cby, NOW()
                        )
                    ", [
                        ':pid'     => $productId,
                        ':qchange' => $openingStockQty,
                        ':qafter'  => $openingStockQty,
                        ':cost'    => $openingUnitCost,
                        ':ref_id'  => $productId,
                        ':cby'     => $operatorId,
                    ]);
                }
            }

            // Insert any additional variation rows linked via parent_product_id
            if ($hasVariants && is_array($extraVariants)) {
                foreach ($extraVariants as $varRow) {
                    $vName = trim((string)($varRow['variant_name'] ?? ''));
                    if ($vName === '') {
                        continue;
                    }
                    $vSku = trim((string)($varRow['sku'] ?? ''));
                    $vCleanSku = $vSku !== '' ? strtoupper(preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $vSku)) : null;
                    $vBarcode = trim((string)($varRow['barcode'] ?? '')) ?: null;
                    $vPrice = isset($varRow['default_sale_price']) && $varRow['default_sale_price'] !== ''
                        ? (float)$varRow['default_sale_price']
                        : $defaultSalePrice;
                    $vQty = max(0, (int)($varRow['opening_stock_qty'] ?? 0));
                    $vCost = max(0.0, (float)($varRow['opening_unit_cost'] ?? $openingUnitCost));

                    Database::execute("
                        INSERT INTO products (
                            parent_product_id, category_id, brand, model_name, variant_name,
                            item_type, sku, barcode, min_stock_alert, default_sale_price, is_active,
                            created_at, updated_at
                        ) VALUES (
                            :parent_id, :cid, :brand, :model, :vname,
                            :itype, :sku, :barcode, :alert, :price, :act,
                            NOW(), NOW()
                        )
                    ", [
                        ':parent_id' => $productId,
                        ':cid'       => $categoryId,
                        ':brand'     => $brand,
                        ':model'     => $modelName,
                        ':vname'     => substr($vName, 0, 150),
                        ':itype'     => $itemType,
                        ':sku'       => $vCleanSku,
                        ':barcode'   => $vBarcode,
                        ':alert'     => $minStockAlert,
                        ':price'     => $vPrice,
                        ':act'       => $isActive,
                    ]);

                    $varId = (int)Database::fetchColumn("SELECT LAST_INSERT_ID()");
                    if ($varId === 0) {
                        $varId = (int)Database::fetchColumn("SELECT MAX(id) FROM products");
                    }

                    if ($itemType === 'ACCESSORY') {
                        Database::execute("
                            INSERT INTO inventory_stock (product_id, quantity, avg_unit_cost, last_restocked_at, updated_at)
                            VALUES (:pid, :qty, :cost, " . ($vQty > 0 ? "NOW()" : "NULL") . ", NOW())
                        ", [
                            ':pid'  => $varId,
                            ':qty'  => $vQty,
                            ':cost' => $vCost,
                        ]);

                        if ($vQty > 0) {
                            Database::execute("
                                INSERT INTO stock_movements (
                                    product_id, movement_type, quantity_change, quantity_before, quantity_after,
                                    unit_cost, reference_table, reference_id, notes, created_by, created_at
                                ) VALUES (
                                    :pid, 'OPENING_STOCK', :qchange, 0, :qafter,
                                    :cost, 'inventory_stock', :ref_id, 'Opening stock for product variation', :cby, NOW()
                                )
                            ", [
                                ':pid'     => $varId,
                                ':qchange' => $vQty,
                                ':qafter'  => $vQty,
                                ':cost'    => $vCost,
                                ':ref_id'  => $varId,
                                ':cby'     => $operatorId,
                            ]);
                        }
                    }
                }
            }

            AuditLogger::log(
                'PRODUCT_CREATED',
                'products',
                $productId,
                null,
                [
                    'brand'        => $brand,
                    'model_name'   => $modelName,
                    'variant_name' => $cleanVariantName,
                    'sku'          => $cleanSku,
                    'barcode'      => $cleanBarcode,
                    'item_type'    => $itemType,
                    'stock'        => $openingStockQty,
                ],
                "Created product '{$brand} {$modelName}'",
                $operatorId
            );

            return $productId;
        });

        View::flash('success', "Product '{$brand} {$modelName}' added to catalog successfully.");
        Security::safeRedirect("/products/{$newProductId}");
    }

    /**
     * Show product details and complete stock movement ledger.
     */
    public function show(array $params): void
    {
        Auth::requireLogin();

        $id = (int)($params['id'] ?? 0);

        $product = Database::fetchOne("
            SELECT p.id, p.category_id, p.brand, p.model_name, p.item_type, p.sku,
                   p.min_stock_alert, p.default_sale_price, p.is_active, p.created_at, p.updated_at,
                   c.name AS category_name,
                   COALESCE(s.quantity, 0) AS stock_quantity,
                   COALESCE(s.avg_unit_cost, 0.00) AS avg_unit_cost,
                   s.last_restocked_at
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN inventory_stock s ON s.product_id = p.id
            WHERE p.id = :id
        ", [':id' => $id]);

        if (!$product) {
            View::flash('danger', 'Product not found.');
            Security::safeRedirect('/products');
            return;
        }

        // Fetch recent stock movements for this product
        $movements = Database::fetchAll("
            SELECT sm.id, sm.movement_type, sm.quantity_change, sm.quantity_before, sm.quantity_after,
                   sm.unit_cost, sm.reference_table, sm.reference_id, sm.notes, sm.created_at,
                   u.username AS operator_username, u.full_name AS operator_name
            FROM stock_movements sm
            LEFT JOIN users u ON u.id = sm.created_by
            WHERE sm.product_id = :pid
            ORDER BY sm.id DESC
            LIMIT 50
        ", [':pid' => $id]);

        View::render('products/show', [
            'pageTitle'   => "{$product['brand']} {$product['model_name']}",
            'product'     => $product,
            'movements'   => $movements,
            'canManage'   => Authorization::hasPermission('manage_inventory'),
            'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Render the edit product form.
     */
    public function edit(array $params): void
    {
        Authorization::requirePermission('manage_inventory');

        $id = (int)($params['id'] ?? 0);
        $product = Database::fetchOne("
            SELECT id, category_id, brand, model_name, item_type, sku,
                   min_stock_alert, default_sale_price, is_active
            FROM products
            WHERE id = :id
        ", [':id' => $id]);

        if (!$product) {
            View::flash('danger', 'Product not found.');
            Security::safeRedirect('/products');
            return;
        }

        $categories = Database::fetchAll("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC");

        View::render('products/edit', [
            'pageTitle'  => "Edit Product: {$product['brand']} {$product['model_name']}",
            'product'    => $product,
            'categories' => $categories,
        ], 'main');
    }

    /**
     * Process product update.
     */
    public function update(array $params): void
    {
        Authorization::requirePermission('manage_inventory');

        $id = (int)($params['id'] ?? 0);
        $product = Database::fetchOne("SELECT * FROM products WHERE id = :id", [':id' => $id]);

        if (!$product) {
            View::flash('danger', 'Product not found.');
            Security::safeRedirect('/products');
            return;
        }

        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired). Please try again.');
            Security::safeRedirect("/products/{$id}/edit");
            return;
        }

        $categoryId       = (int)($_POST['category_id'] ?? 0);
        $brand            = trim($_POST['brand'] ?? '');
        $modelName        = trim($_POST['model_name'] ?? '');
        $itemType         = strtoupper(trim($_POST['item_type'] ?? $product['item_type']));
        $sku              = trim($_POST['sku'] ?? '');
        $minStockAlert    = max(0, (int)($_POST['min_stock_alert'] ?? 2));
        $defaultSalePrice = isset($_POST['default_sale_price']) && $_POST['default_sale_price'] !== '' ? (float)$_POST['default_sale_price'] : null;
        $isActive         = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];

        $catExists = Database::fetchOne("SELECT id FROM categories WHERE id = :id", [':id' => $categoryId]);
        if (!$catExists) {
            $errors[] = 'Please select a valid product category.';
        }

        if (strlen($brand) < 1 || strlen($brand) > 100) {
            $errors[] = 'Brand must be between 1 and 100 characters.';
        }

        if (strlen($modelName) < 1 || strlen($modelName) > 150) {
            $errors[] = 'Model name must be between 1 and 150 characters.';
        }

        if (!in_array($itemType, ['SERIALIZED_PHONE', 'ACCESSORY'], true)) {
            $errors[] = 'Invalid item type selected.';
        }

        $cleanSku = null;
        if ($sku !== '') {
            $cleanSku = strtoupper(preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $sku));
            if (strlen($cleanSku) < 2 || strlen($cleanSku) > 50) {
                $errors[] = 'SKU must be between 2 and 50 alphanumeric characters.';
            } else {
                $existingSku = Database::fetchOne(
                    "SELECT id FROM products WHERE sku = :sku AND id != :id LIMIT 1",
                    [':sku' => $cleanSku, ':id' => $id]
                );
                if ($existingSku) {
                    $errors[] = "The SKU '{$cleanSku}' is already registered to another product.";
                }
            }
        }

        if ($defaultSalePrice !== null && $defaultSalePrice < 0) {
            $errors[] = 'Default sale price cannot be negative.';
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            $categories = Database::fetchAll("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC");
            View::render('products/edit', [
                'pageTitle'  => "Edit Product: {$product['brand']} {$product['model_name']}",
                'product'    => [
                    'id'                 => $id,
                    'category_id'        => $categoryId,
                    'brand'              => $brand,
                    'model_name'         => $modelName,
                    'item_type'          => $itemType,
                    'sku'                => $sku,
                    'min_stock_alert'    => $minStockAlert,
                    'default_sale_price' => $defaultSalePrice,
                    'is_active'          => $isActive,
                ],
                'categories' => $categories,
            ], 'main');
            return;
        }

        $operatorId = Auth::id() ?? 1;
        $hasVariants = self::hasVariantCols();
        $cleanBarcode = trim((string)($_POST['barcode'] ?? '')) ?: null;
        $cleanVariantName = trim((string)($_POST['variant_name'] ?? '')) ?: null;

        Database::transaction(function() use (
            $id, $categoryId, $brand, $modelName, $itemType, $cleanSku,
            $minStockAlert, $defaultSalePrice, $isActive, $product, $operatorId,
            $hasVariants, $cleanBarcode, $cleanVariantName
        ) {
            if ($hasVariants) {
                Database::execute("
                    UPDATE products
                    SET category_id = :cid, brand = :brand, model_name = :model,
                        variant_name = :vname, barcode = :barcode,
                        item_type = :itype, sku = :sku, min_stock_alert = :alert,
                        default_sale_price = :price, is_active = :act, updated_at = NOW()
                    WHERE id = :id
                ", [
                    ':cid'     => $categoryId,
                    ':brand'   => $brand,
                    ':model'   => $modelName,
                    ':vname'   => $cleanVariantName,
                    ':barcode' => $cleanBarcode,
                    ':itype'   => $itemType,
                    ':sku'     => $cleanSku,
                    ':alert'   => $minStockAlert,
                    ':price'   => $defaultSalePrice,
                    ':act'     => $isActive,
                    ':id'      => $id,
                ]);
            } else {
                Database::execute("
                    UPDATE products
                    SET category_id = :cid, brand = :brand, model_name = :model,
                        item_type = :itype, sku = :sku, min_stock_alert = :alert,
                        default_sale_price = :price, is_active = :act, updated_at = NOW()
                    WHERE id = :id
                ", [
                    ':cid'   => $categoryId,
                    ':brand' => $brand,
                    ':model' => $modelName,
                    ':itype' => $itemType,
                    ':sku'   => $cleanSku,
                    ':alert' => $minStockAlert,
                    ':price' => $defaultSalePrice,
                    ':act'   => $isActive,
                    ':id'    => $id,
                ]);
            }

            // Ensure inventory_stock row exists if accessory
            if ($itemType === 'ACCESSORY') {
                $stockRow = Database::fetchOne("SELECT product_id FROM inventory_stock WHERE product_id = :id", [':id' => $id]);
                if (!$stockRow) {
                    Database::execute("
                        INSERT INTO inventory_stock (product_id, quantity, avg_unit_cost, updated_at)
                        VALUES (:id, 0, 0.00, NOW())
                    ", [':id' => $id]);
                }
            }

            AuditLogger::log(
                'PRODUCT_UPDATED',
                'products',
                $id,
                [
                    'brand'      => $product['brand'],
                    'model_name' => $product['model_name'],
                    'sku'        => $product['sku'],
                    'item_type'  => $product['item_type'],
                    'is_active'  => $product['is_active'],
                ],
                [
                    'brand'      => $brand,
                    'model_name' => $modelName,
                    'sku'        => $cleanSku,
                    'item_type'  => $itemType,
                    'is_active'  => $isActive,
                ],
                "Updated product '{$brand} {$modelName}'",
                $operatorId
            );
        });

        View::flash('success', "Product '{$brand} {$modelName}' updated successfully.");
        Security::safeRedirect("/products/{$id}");
    }

    /**
     * Toggle active/inactive status of a product without deleting historical records.
     */
    public function toggleStatus(array $params): void
    {
        Authorization::requirePermission('manage_inventory');

        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!Security::validateCsrfToken($csrfToken)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired).');
            Security::safeRedirect('/products');
            return;
        }

        $id = (int)($params['id'] ?? 0);
        $product = Database::fetchOne("SELECT id, brand, model_name, is_active FROM products WHERE id = :id", [':id' => $id]);

        if (!$product) {
            View::flash('danger', 'Product not found.');
            Security::safeRedirect('/products');
            return;
        }

        $newStatus = ((int)$product['is_active'] === 1) ? 0 : 1;
        $operatorId = Auth::id() ?? 1;

        Database::execute("UPDATE products SET is_active = :act, updated_at = NOW() WHERE id = :id", [
            ':act' => $newStatus,
            ':id'  => $id,
        ]);

        AuditLogger::log(
            'PRODUCT_STATUS_TOGGLED',
            'products',
            $id,
            ['is_active' => $product['is_active']],
            ['is_active' => $newStatus],
            "Toggled product '{$product['brand']} {$product['model_name']}' to " . ($newStatus ? 'Active' : 'Inactive'),
            $operatorId
        );

        $actionText = $newStatus ? 'activated' : 'deactivated';
        View::flash('success', "Product '{$product['brand']} {$product['model_name']}' has been {$actionText}.");
        Security::safeRedirect('/products');
    }

    /**
     * Render bulk multi-record catalog creation page.
     */
    public function bulkCreate(): void
    {
        Authorization::requirePermission('manage_inventory');
        $categories = Database::fetchAll("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC");
        View::render('products/bulk_create', [
            'pageTitle'   => 'Bulk Add Products & Variations',
            'categories'  => $categories,
            'canViewCost' => Authorization::hasPermission('view_purchase_costs'),
        ], 'main');
    }

    /**
     * Store multiple products/variations in a single atomic transaction.
     */
    public function bulkStore(): void
    {
        Authorization::requirePermission('manage_inventory');
        Security::requireCsrfToken();

        $rows = $_POST['rows'] ?? [];
        if (!is_array($rows) || empty($rows)) {
            View::flash('danger', 'Please enter at least one product row.');
            Security::safeRedirect('/products/bulk-create');
            return;
        }

        $hasVariants = self::hasVariantCols();
        $operatorId = Auth::id() ?? 1;
        $insertedCount = 0;

        try {
            Database::transaction(function () use ($rows, $hasVariants, $operatorId, &$insertedCount) {
                foreach ($rows as $idx => $row) {
                    $brand = trim((string)($row['brand'] ?? ''));
                    $model = trim((string)($row['model_name'] ?? ''));
                    $catId = (int)($row['category_id'] ?? 0);
                    if ($brand === '' && $model === '') {
                        continue;
                    }
                    if ($brand === '' || $model === '' || $catId <= 0) {
                        throw new \RuntimeException('Row #' . ($idx + 1) . ': Category, Brand, and Model Name are required.');
                    }

                    $itemType = strtoupper(trim((string)($row['item_type'] ?? 'ACCESSORY')));
                    if (!in_array($itemType, ['SERIALIZED_PHONE', 'ACCESSORY'], true)) {
                        $itemType = 'ACCESSORY';
                    }

                    $variantName = trim((string)($row['variant_name'] ?? '')) ?: null;
                    $skuRaw = trim((string)($row['sku'] ?? ''));
                    $cleanSku = $skuRaw !== '' ? strtoupper(preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $skuRaw)) : null;
                    $barcode = trim((string)($row['barcode'] ?? '')) ?: null;
                    $price = isset($row['default_sale_price']) && $row['default_sale_price'] !== '' ? max(0.0, (float)$row['default_sale_price']) : null;
                    $alert = max(0, (int)($row['min_stock_alert'] ?? 2));
                    $qty = max(0, (int)($row['opening_stock_qty'] ?? 0));
                    $cost = max(0.0, (float)($row['opening_unit_cost'] ?? 0.00));

                    if ($hasVariants) {
                        Database::execute("
                            INSERT INTO products (
                                category_id, brand, model_name, variant_name, item_type,
                                sku, barcode, min_stock_alert, default_sale_price, is_active, created_at, updated_at
                            ) VALUES (
                                :cid, :brand, :model, :vname, :itype,
                                :sku, :barcode, :alert, :price, 1, NOW(), NOW()
                            )
                        ", [
                            ':cid'     => $catId,
                            ':brand'   => $brand,
                            ':model'   => $model,
                            ':vname'   => $variantName,
                            ':itype'   => $itemType,
                            ':sku'     => $cleanSku,
                            ':barcode' => $barcode,
                            ':alert'   => $alert,
                            ':price'   => $price,
                        ]);
                    } else {
                        Database::execute("
                            INSERT INTO products (
                                category_id, brand, model_name, item_type,
                                sku, min_stock_alert, default_sale_price, is_active, created_at, updated_at
                            ) VALUES (
                                :cid, :brand, :model, :itype,
                                :sku, :alert, :price, 1, NOW(), NOW()
                            )
                        ", [
                            ':cid'   => $catId,
                            ':brand' => $brand,
                            ':model' => $model,
                            ':itype' => $itemType,
                            ':sku'   => $cleanSku,
                            ':alert' => $alert,
                            ':price' => $price,
                        ]);
                    }

                    $productId = (int)Database::fetchColumn("SELECT LAST_INSERT_ID()");
                    if ($productId === 0) {
                        $productId = (int)Database::fetchColumn("SELECT MAX(id) FROM products");
                    }

                    if ($itemType === 'ACCESSORY') {
                        Database::execute("
                            INSERT INTO inventory_stock (product_id, quantity, avg_unit_cost, last_restocked_at, updated_at)
                            VALUES (:pid, :qty, :cost, " . ($qty > 0 ? "NOW()" : "NULL") . ", NOW())
                        ", [':pid' => $productId, ':qty' => $qty, ':cost' => $cost]);

                        if ($qty > 0) {
                            Database::execute("
                                INSERT INTO stock_movements (
                                    product_id, movement_type, quantity_change, quantity_before, quantity_after,
                                    unit_cost, reference_table, reference_id, notes, created_by, created_at
                                ) VALUES (
                                    :pid, 'OPENING_STOCK', :qchange, 0, :qafter,
                                    :cost, 'inventory_stock', :ref_id, 'Bulk catalog opening stock', :cby, NOW()
                                )
                            ", [
                                ':pid'     => $productId,
                                ':qchange' => $qty,
                                ':qafter'  => $qty,
                                ':cost'    => $cost,
                                ':ref_id'  => $productId,
                                ':cby'     => $operatorId,
                            ]);
                        }
                    }

                    $insertedCount++;
                }

                if ($insertedCount === 0) {
                    throw new \RuntimeException('No valid product rows were submitted.');
                }

                AuditLogger::log('PRODUCT_BULK_CREATED', 'products', 0, null, ['count' => $insertedCount], "Bulk created {$insertedCount} products", $operatorId);
            });

            View::flash('success', "Successfully added {$insertedCount} products to the catalog!");
            Security::safeRedirect('/products');
        } catch (\Throwable $e) {
            View::flash('danger', 'Bulk save failed: ' . $e->getMessage());
            Security::safeRedirect('/products/bulk-create');
        }
    }
}
