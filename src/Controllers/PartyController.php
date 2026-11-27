<?php
declare(strict_types=1);

namespace AMH\Controllers;

use AMH\Auth;
use AMH\Authorization;
use AMH\Database;
use AMH\Financial;
use AMH\Party;
use AMH\Security;
use AMH\AuditLogger;
use AMH\View;

/**
 * Unified Party & Customer Directory Controller
 * File: src/Controllers/PartyController.php
 *
 * Serves /customers/* and /parties/* routes using existing permissions
 * (perform_sales, manage_sales, manage_repairs, or Owner).
 */
class PartyController
{
    private function requireCustomerAccess(): void
    {
        Auth::requireLogin();
        if (
            !Auth::isOwner()
            && !Authorization::hasPermission('perform_sales')
            && !Authorization::hasPermission('manage_sales')
            && !Authorization::hasPermission('manage_repairs')
        ) {
            View::flash('danger', 'You do not have permission to access the customer directory.');
            Security::safeRedirect('/');
            exit;
        }
    }

    private function canViewCustomerCredit(): bool
    {
        return Auth::isOwner()
            || Authorization::hasPermission('manage_sales')
            || Authorization::hasPermission('perform_sales');
    }

    private function canViewSupplierCosts(): bool
    {
        return Auth::isOwner()
            || Authorization::hasPermission('view_purchase_costs')
            || Authorization::hasPermission('view_vendor_costs')
            || Authorization::hasPermission('manage_purchases');
    }

    /**
     * Customer Directory (/customers).
     */
    public function customersIndex(): void
    {
        $this->requireCustomerAccess();

        $search = trim($_GET['q'] ?? '');
        $filter = strtoupper(trim($_GET['filter'] ?? 'ALL')); // ALL, DUES, SUPPLIERS, INACTIVE
        if (!in_array($filter, ['ALL', 'DUES', 'SUPPLIERS', 'INACTIVE'], true)) {
            $filter = 'ALL';
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $where = ["p.is_customer = 1"];
        $params = [];

        if ($filter === 'INACTIVE') {
            $where[] = "p.is_active = 0";
        } else {
            $where[] = "p.is_active = 1";
        }

        if ($filter === 'SUPPLIERS') {
            $where[] = "p.is_supplier = 1";
        }

        if ($search !== '') {
            $where[] = "(p.display_name LIKE :q1 OR p.business_name LIKE :q2 OR p.phone LIKE :q3 OR p.phone_key LIKE :q4)";
            $qWild = '%' . $search . '%';
            $params[':q1'] = $qWild;
            $params[':q2'] = $qWild;
            $params[':q3'] = $qWild;
            $params[':q4'] = $qWild;
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $rows = Database::fetchAll("
            SELECT p.*
            FROM parties p
            {$whereSql}
            ORDER BY p.display_name ASC
        ", $params);

        $canViewCredit = $this->canViewCustomerCredit();

        // Batch compute totals & last visit
        $salesAgg = [];
        $salesRows = Database::fetchAll("
            SELECT party_id,
                   COALESCE(SUM(final_total_amount), 0) AS total_sales,
                   COALESCE(SUM(due_amount), 0) AS due_sales,
                   MAX(sale_date) AS last_sale_date
            FROM sales
            WHERE party_id IS NOT NULL AND is_voided = 0
            GROUP BY party_id
        ");
        foreach ($salesRows as $sr) {
            $salesAgg[(int)$sr['party_id']] = $sr;
        }

        $repAgg = [];
        $repRows = Database::fetchAll("
            SELECT party_id,
                   COALESCE(SUM(amount_charged), 0) AS total_repairs,
                   COALESCE(SUM(due_amount), 0) AS due_repairs,
                   MAX(repair_date) AS last_repair_date
            FROM repair_records
            WHERE party_id IS NOT NULL AND repair_type = 'CUSTOMER_SERVICE'
            GROUP BY party_id
        ");
        foreach ($repRows as $rr) {
            $repAgg[(int)$rr['party_id']] = $rr;
        }

        $enriched = [];
        foreach ($rows as $row) {
            $pid = (int)$row['id'];
            $sData = $salesAgg[$pid] ?? ['total_sales' => '0', 'due_sales' => '0', 'last_sale_date' => null];
            $rData = $repAgg[$pid] ?? ['total_repairs' => '0', 'due_repairs' => '0', 'last_repair_date' => null];

            $totalPurchases = Financial::add((string)$sData['total_sales'], (string)$rData['total_repairs']);
            $openDue        = Financial::add((string)$sData['due_sales'], (string)$rData['due_repairs']);

            if ($filter === 'DUES' && (float)$openDue <= 0.00) {
                continue;
            }

            $dates = array_filter([$sData['last_sale_date'], $rData['last_repair_date']]);
            rsort($dates);
            $lastVisit = $dates[0] ?? substr((string)$row['created_at'], 0, 10);

            $row['total_purchases'] = $canViewCredit ? $totalPurchases : null;
            $row['open_due']        = $canViewCredit ? $openDue : null;
            $row['last_visit']      = $lastVisit;
            $enriched[] = $row;
        }

        $totalItems = count($enriched);
        $totalPages = max(1, (int)ceil($totalItems / $perPage));
        $pagedCustomers = array_slice($enriched, $offset, $perPage);

        View::render('customers/index', [
            'pageTitle'     => 'Customers Directory',
            'customers'     => $pagedCustomers,
            'search'        => $search,
            'filter'        => $filter,
            'currentPage'   => $page,
            'totalPages'    => $totalPages,
            'totalItems'    => $totalItems,
            'canViewCredit' => $canViewCredit,
        ], 'main');
    }

    /**
     * All Parties Directory (/parties).
     */
    public function index(): void
    {
        $this->customersIndex();
    }

    /**
     * Render Create Customer form.
     */
    public function create(): void
    {
        $this->requireCustomerAccess();

        View::render('customers/create', [
            'pageTitle' => 'Add Customer',
            'formData'  => [
                'display_name'  => '',
                'phone'         => '',
                'business_name' => '',
                'email'         => '',
                'address'       => '',
                'notes'         => '',
            ],
        ], 'main');
    }

    /**
     * Store Customer (deduplicating automatically by phone_key).
     */
    public function store(): void
    {
        $this->requireCustomerAccess();

        if (!Security::validateCsrfToken($_POST['csrf_token'] ?? null)) {
            View::flash('danger', 'Security verification failed (CSRF token missing or expired).');
            Security::safeRedirect('/customers/create');
            return;
        }

        $displayName  = trim($_POST['display_name'] ?? '');
        $phone        = trim($_POST['phone'] ?? '');
        $businessName = trim($_POST['business_name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $address      = trim($_POST['address'] ?? '');
        $notes        = trim($_POST['notes'] ?? '');

        $errors = [];
        if ($displayName === '' || strlen($displayName) > 150) {
            $errors[] = 'Customer name is required (up to 150 characters).';
        }
        if ($phone !== '' && !Security::validatePhone($phone)) {
            $errors[] = 'Phone number must contain 10 to 15 digits.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            View::render('customers/create', [
                'pageTitle' => 'Add Customer',
                'formData'  => compact('display_name', 'phone', 'business_name', 'email', 'address', 'notes'),
            ], 'main');
            return;
        }

        $existing = $phone !== '' ? Party::findByPhone($phone) : null;
        $partyId = Party::findOrCreate([
            'display_name'  => $displayName,
            'business_name' => $businessName,
            'phone'         => $phone,
            'email'         => $email,
            'address'       => $address,
            'notes'         => $notes,
            'is_customer'   => 1,
        ]);

        if ($existing) {
            View::flash('info', "Existing contact matched by phone and linked as Customer (#{$partyId}).");
        } else {
            AuditLogger::log(
                'PARTY_CREATED',
                'parties',
                $partyId,
                null,
                ['display_name' => $displayName, 'phone' => $phone, 'is_customer' => 1],
                "Created customer {$displayName} (ID #{$partyId})"
            );
            View::flash('success', "Customer '{$displayName}' added.");
        }

        Security::safeRedirect("/customers/{$partyId}");
    }

    /**
     * Customer / Unified Party Profile (/customers/{id}).
     */
    public function show(array $params): void
    {
        $this->requireCustomerAccess();

        $id = (int)($params['id'] ?? 0);
        $party = Party::findById($id);
        if (!$party) {
            View::flash('danger', 'Customer profile not found.');
            Security::safeRedirect('/customers');
            return;
        }

        $canViewCredit = $this->canViewCustomerCredit();
        $canViewSupplier = $this->canViewSupplierCosts();
        $balances = Party::balances($id);

        // Sales history
        $sales = Database::fetchAll("
            SELECT s.id, s.sale_number, s.sale_date, s.sale_time, s.final_total_amount, s.paid_amount, s.due_amount, s.payment_status, s.is_voided
            FROM sales s
            WHERE s.party_id = :pid
            ORDER BY s.sale_date DESC, s.id DESC
            LIMIT 50
        ", [':pid' => $id]);

        // Customer repairs history
        $repairs = Database::fetchAll("
            SELECT r.id, r.repair_number, r.repair_date, r.device_model, r.repair_description, r.amount_charged, r.paid_amount, r.due_amount, r.payment_status
            FROM repair_records r
            WHERE r.party_id = :pid AND r.repair_type = 'CUSTOMER_SERVICE'
            ORDER BY r.repair_date DESC, r.id DESC
            LIMIT 50
        ", [':pid' => $id]);

        // Used phones sold to shop by this party
        $soldPhones = Database::fetchAll("
            SELECT ph.id, ph.purchase_date, ph.purchase_cost, ph.status, ph.acquisition_source,
                   d.imei_1, pr.brand, pr.model_name
            FROM phones ph
            JOIN devices d ON d.id = ph.device_id
            JOIN products pr ON pr.id = ph.product_id
            WHERE ph.seller_party_id = :pid
            ORDER BY ph.purchase_date DESC, ph.id DESC
            LIMIT 30
        ", [':pid' => $id]);

        // Purchases history if supplier
        $purchases = [];
        if ((int)$party['is_supplier'] === 1 && $canViewSupplier) {
            $purchases = Database::fetchAll("
                SELECT p.id, p.purchase_number, p.purchase_date, p.total_amount, p.paid_amount, p.due_amount, p.payment_status
                FROM purchases p
                WHERE p.vendor_id = :pid
                ORDER BY p.purchase_date DESC, p.id DESC
                LIMIT 30
            ", [':pid' => $id]);
        }

        // Determine Khata statement identifier
        $khataIdentifier = !empty($party['phone']) ? $party['phone'] : ('party:' . $id);

        View::render('customers/show', [
            'pageTitle'       => $party['display_name'],
            'party'           => $party,
            'balances'        => $balances,
            'sales'           => $sales,
            'repairs'         => $repairs,
            'soldPhones'      => $soldPhones,
            'purchases'       => $purchases,
            'canViewCredit'   => $canViewCredit,
            'canViewSupplier' => $canViewSupplier,
            'khataIdentifier' => $khataIdentifier,
        ], 'main');
    }

    /**
     * Edit Customer form.
     */
    public function edit(array $params): void
    {
        $this->requireCustomerAccess();

        $id = (int)($params['id'] ?? 0);
        $party = Party::findById($id);
        if (!$party) {
            View::flash('danger', 'Customer not found.');
            Security::safeRedirect('/customers');
            return;
        }

        View::render('customers/edit', [
            'pageTitle' => 'Edit Customer: ' . $party['display_name'],
            'party'     => $party,
        ], 'main');
    }

    /**
     * Update Customer profile.
     */
    public function update(array $params): void
    {
        $this->requireCustomerAccess();

        $id = (int)($params['id'] ?? 0);
        $party = Party::findById($id);
        if (!$party) {
            View::flash('danger', 'Customer not found.');
            Security::safeRedirect('/customers');
            return;
        }

        if (!Security::validateCsrfToken($_POST['csrf_token'] ?? null)) {
            View::flash('danger', 'Security verification failed.');
            Security::safeRedirect("/customers/{$id}/edit");
            return;
        }

        $displayName  = trim($_POST['display_name'] ?? '');
        $phone        = trim($_POST['phone'] ?? '');
        $businessName = trim($_POST['business_name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $address      = trim($_POST['address'] ?? '');
        $notes        = trim($_POST['notes'] ?? '');
        $isActive     = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];
        if ($displayName === '' || strlen($displayName) > 150) {
            $errors[] = 'Customer name is required.';
        }
        if ($phone !== '' && !Security::validatePhone($phone)) {
            $errors[] = 'Phone number must contain 10 to 15 digits.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format.';
        }

        $phoneKey = Party::normalizePhone($phone);
        if ($phoneKey !== null) {
            $dup = Party::findByPhone($phoneKey);
            if ($dup && (int)$dup['id'] !== $id) {
                $errors[] = "Phone number already belongs to existing party '{$dup['display_name']}'.";
            }
        }

        if (!empty($errors)) {
            View::flash('danger', implode(' ', $errors));
            View::render('customers/edit', [
                'pageTitle' => 'Edit Customer: ' . $party['display_name'],
                'party'     => array_merge($party, compact('display_name', 'phone', 'business_name', 'email', 'address', 'notes')),
            ], 'main');
            return;
        }

        Database::execute("
            UPDATE parties
            SET display_name = :dn,
                business_name = :bn,
                phone = :ph,
                phone_key = :pk,
                email = :em,
                address = :addr,
                notes = :notes,
                is_active = :act,
                updated_at = NOW()
            WHERE id = :id
        ", [
            ':dn'    => $displayName,
            ':bn'    => $businessName !== '' ? $businessName : null,
            ':ph'    => $phone !== '' ? $phone : null,
            ':pk'    => $phoneKey,
            ':em'    => $email !== '' ? $email : null,
            ':addr'  => $address !== '' ? $address : null,
            ':notes' => $notes !== '' ? $notes : null,
            ':act'   => $isActive,
            ':id'    => $id,
        ]);

        AuditLogger::log(
            'PARTY_UPDATED',
            'parties',
            $id,
            ['display_name' => $party['display_name'], 'phone' => $party['phone']],
            ['display_name' => $displayName, 'phone' => $phone, 'is_active' => $isActive],
            "Updated party #{$id} ({$displayName})"
        );

        View::flash('success', "Customer '{$displayName}' updated.");
        Security::safeRedirect("/customers/{$id}");
    }

    /**
     * Toggle active status.
     */
    public function toggleStatus(array $params): void
    {
        $this->requireCustomerAccess();

        $id = (int)($params['id'] ?? 0);
        $party = Party::findById($id);
        if (!$party) {
            View::flash('danger', 'Customer not found.');
            Security::safeRedirect('/customers');
            return;
        }

        if (!Security::validateCsrfToken($_POST['csrf_token'] ?? null)) {
            View::flash('danger', 'Security verification failed.');
            Security::safeRedirect("/customers/{$id}");
            return;
        }

        $newStatus = (int)$party['is_active'] === 1 ? 0 : 1;
        Database::execute("UPDATE parties SET is_active = :st, updated_at = NOW() WHERE id = :id", [
            ':st' => $newStatus,
            ':id' => $id,
        ]);

        AuditLogger::log('PARTY_STATUS_TOGGLED', 'parties', $id, ['is_active' => $party['is_active']], ['is_active' => $newStatus]);
        View::flash('success', $newStatus ? 'Customer activated.' : 'Customer deactivated.');
        Security::safeRedirect("/customers/{$id}");
    }

    /**
     * Delete customer only if zero linked sales, repairs, purchases, or phones exist.
     */
    public function delete(array $params): void
    {
        $this->requireCustomerAccess();

        $id = (int)($params['id'] ?? 0);
        $party = Party::findById($id);
        if (!$party) {
            View::flash('danger', 'Customer not found.');
            Security::safeRedirect('/customers');
            return;
        }

        if (!Security::validateCsrfToken($_POST['csrf_token'] ?? null)) {
            View::flash('danger', 'Security verification failed.');
            Security::safeRedirect("/customers/{$id}");
            return;
        }

        $salesCnt     = (int)Database::fetchColumn("SELECT COUNT(*) FROM sales WHERE party_id = :id OR vendor_id = :id2", [':id' => $id, ':id2' => $id]);
        $repairsCnt   = (int)Database::fetchColumn("SELECT COUNT(*) FROM repair_records WHERE party_id = :id", [':id' => $id]);
        $purchasesCnt = (int)Database::fetchColumn("SELECT COUNT(*) FROM purchases WHERE vendor_id = :id", [':id' => $id]);
        $phonesCnt    = (int)Database::fetchColumn("SELECT COUNT(*) FROM phones WHERE vendor_id = :id OR seller_party_id = :id2", [':id' => $id, ':id2' => $id]);

        if (($salesCnt + $repairsCnt + $purchasesCnt + $phonesCnt) > 0) {
            View::flash('danger', "Cannot delete '{$party['display_name']}' because linked records exist. Please deactivate instead to preserve transaction history.");
            Security::safeRedirect("/customers/{$id}");
            return;
        }

        Database::execute("DELETE FROM parties WHERE id = :id", [':id' => $id]);
        AuditLogger::log('PARTY_DELETED', 'parties', $id, ['display_name' => $party['display_name']], null);
        View::flash('success', "Customer '{$party['display_name']}' deleted.");
        Security::safeRedirect('/customers');
    }
}
