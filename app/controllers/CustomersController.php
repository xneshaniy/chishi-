<?php
final class CustomersController {
    public static function index(): void {
        CustomerDelivery::ensureSchema();
        $q = inp('q');
        $salesmanId = intv(inp('salesman_id'));
        $type = inp('customer_type');
        $status = inp('status'); // '', 'active', 'inactive'
        $balanceFilter = inp('balance_filter'); // '', 'outstanding', 'paid'

        $where = ['COALESCE(c.is_archived, 0) = 0'];
        $params = [];
        if ($q !== '') {
            $where[] = '(c.code LIKE ? OR c.name LIKE ? OR c.contact_person LIKE ? OR c.phone LIKE ? OR c.area LIKE ? OR c.city LIKE ?)';
            $params = array_merge($params, array_fill(0, 6, "%$q%"));
        }
        if ($salesmanId > 0) {
            $where[] = '(c.salesman_id = ? OR EXISTS (SELECT 1 FROM salesman_customers sc WHERE sc.customer_id = c.id AND sc.salesman_id = ?))';
            $params[] = $salesmanId;
            $params[] = $salesmanId;
        }
        if (in_array($type, ['shop', 'retailer', 'large_shop', 'other'], true)) {
            $where[] = 'c.customer_type = ?';
            $params[] = $type;
        }
        if ($status === 'active') {
            $where[] = 'c.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'c.is_active = 0';
        }
        if (is_salesman_only()) {
            $my = my_salesman_id() ?: 0;
            $where[] = '(c.salesman_id = ? OR c.id IN (SELECT customer_id FROM salesman_customers WHERE salesman_id = ?))';
            $params[] = $my;
            $params[] = $my;
        }

        $outstandingExpr = "(CASE WHEN c.opening_type = 'credit' THEN -c.opening_balance ELSE c.opening_balance END
            + COALESCE((SELECT SUM(cd.total_amount) FROM customer_deliveries cd WHERE cd.customer_id = c.id AND cd.status = 'posted'), 0)
            - COALESCE((SELECT SUM(sc.amount) FROM salesman_collections sc WHERE sc.customer_id = c.id), 0)
            - COALESCE((SELECT SUM(sr.total) FROM sales_returns sr WHERE sr.customer_id = c.id AND sr.status = 'posted'), 0))";

        if ($balanceFilter === 'outstanding') {
            $where[] = "$outstandingExpr > 0.01";
        } elseif ($balanceFilter === 'paid') {
            $where[] = "$outstandingExpr <= 0.01";
        }

        $sql = "SELECT c.*, s.name AS salesman, p.name AS province_name,
                       COALESCE((SELECT SUM(cd.total_amount) FROM customer_deliveries cd WHERE cd.customer_id = c.id AND cd.status = 'posted'), 0) AS delivered_total,
                       COALESCE((SELECT SUM(sc.amount) FROM salesman_collections sc WHERE sc.customer_id = c.id), 0) AS collected_total,
                       $outstandingExpr AS delivery_balance,
                       (SELECT COALESCE(SUM(l.debit - l.credit),0) FROM journal_lines l JOIN journal_entries e ON e.id = l.entry_id WHERE e.status IN ('posted','reversed') AND l.customer_id = c.id) AS gl_balance
                FROM customers c
                LEFT JOIN salesmen s ON s.id = c.salesman_id
                LEFT JOIN pk_provinces p ON p.id = c.province_id
                WHERE " . implode(' AND ', $where) . ' ORDER BY c.name';
        $p = paginate($sql, $params, intv(inp('page', 1)), 25);
        $salesmen = db_all('SELECT id, name FROM salesmen WHERE is_active = 1 ORDER BY name');
        view('customers/index', [
            'p' => $p,
            'q' => $q,
            'salesmanId' => $salesmanId,
            'type' => $type,
            'status' => $status,
            'balanceFilter' => $balanceFilter,
            'salesmen' => $salesmen,
            'title' => __('Customers / Shops'),
        ]);
    }

    public static function newCustomer(): void { self::save(null); }
    public static function editCustomer(): void { self::save(intv(inp('id'))); }

    private static function save(?int $id): void {
        CustomerDelivery::ensureSchema();
        $customer = $id ? db_one('SELECT * FROM customers WHERE id = ?', [$id]) : null;
        if ($id && !$customer) { flash('error', __('Customer not found.')); redirect('customers'); }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            $code = strtoupper(trim(inp('code')));
            $name = trim(inp('name'));
            if ($name === '') {
                flash('error', __('Customer / Shop Name is required.'));
                redirect($id ? 'customers/' . $id . '/edit' : 'customers/new');
            }
            if ($code !== '' && db_val('SELECT 1 FROM customers WHERE code = ? AND id != ?', [$code, $id ?? 0])) {
                flash('error', __('Customer code already exists.'));
                redirect($id ? 'customers/' . $id . '/edit' : 'customers/new');
            }

            try {
                $savedId = CustomerDelivery::saveCustomer([
                    'code' => $code,
                    'name' => $name,
                    'contact_person' => inp('contact_person'),
                    'phone' => inp('phone'),
                    'province_id' => intv(inp('province_id')) ?: null,
                    'city' => inp('city'),
                    'area' => inp('area'),
                    'address' => inp('address'),
                    'salesman_id' => intv(inp('salesman_id')) ?: null,
                    'customer_type' => inp('customer_type', 'shop'),
                    'opening_balance' => round(num(inp('opening_balance')), 2),
                    'is_active' => $id ? (isset($_POST['is_active']) ? 1 : 0) : 1,
                    'notes' => inp('notes'),
                ], $id);

                // Preserve legacy fields (alt_phone, ntn, credit_limit, opening_type) if provided
                $altPhone = trim(inp('alt_phone')) ?: null;
                $ntn = trim(inp('ntn')) ?: null;
                $creditLimit = round(num(inp('credit_limit')), 2);
                $openingType = in_array(inp('opening_type'), ['debit', 'credit'], true) ? inp('opening_type') : 'debit';
                db_exec('UPDATE customers SET alt_phone=?, ntn=?, credit_limit=?, opening_type=? WHERE id=?', [
                    $altPhone, $ntn, $creditLimit, $openingType, $savedId
                ]);

                flash('success', $id ? __('Customer updated.') : __('Customer created.'));
                redirect('customers');
            } catch (Throwable $e) {
                flash('error', $e->getMessage());
                redirect($id ? 'customers/' . $id . '/edit' : 'customers/new');
            }
        }

        $suggestedCode = CustomerDelivery::nextCustomerCode();
        view('customers/form', [
            'customer' => $customer,
            'suggestedCode' => $suggestedCode,
            'salesmen' => db_all('SELECT id, name FROM salesmen WHERE is_active = 1 ORDER BY name'),
            'provinces' => location_provinces(),
            'title' => $customer ? __('Edit Customer') : __('New Customer / Shop'),
        ]);
    }

    public static function toggle(): void {
        require_post(); csrf_verify();
        CustomerDelivery::ensureSchema();
        $id = intv(inp('id'));
        $c = db_one('SELECT id, is_active, name FROM customers WHERE id = ?', [$id]);
        if (!$c) { flash('error', __('Customer not found.')); redirect('customers'); }
        $next = (int)$c['is_active'] ? 0 : 1;
        db_exec('UPDATE customers SET is_active = ? WHERE id = ?', [$next, $id]);
        audit('toggle', 'customers', $id, ($next ? 'Activated ' : 'Deactivated ') . $c['name']);
        flash('success', $next ? __('Customer activated.') : __('Customer deactivated.'));
        redirect('customers');
    }

    public static function ledger(): void {
        CustomerDelivery::ensureSchema();
        $id = intv(inp('id'));
        $customer = db_one('SELECT c.*, s.name AS salesman_name, p.name AS province_name FROM customers c LEFT JOIN salesmen s ON s.id = c.salesman_id LEFT JOIN pk_provinces p ON p.id = c.province_id WHERE c.id = ?', [$id]);
        if (!$customer) { flash('error', __('Customer not found.')); redirect('customers'); }
        if (is_salesman_only()) {
            $my = my_salesman_id() ?: 0;
            $assigned = db_val('SELECT 1 FROM salesman_customers WHERE salesman_id = ? AND customer_id = ?', [$my, $id]) || (int)$customer['salesman_id'] === $my;
            if (!$assigned) { http_response_code(403); exit('You can only view your assigned customers.'); }
        }

        $filters = [
            'from' => inp('from'),
            'to' => inp('to'),
            'salesman_id' => intv(inp('salesman_id')),
            'product_id' => intv(inp('product_id')),
            'payment_method' => inp('payment_method'),
        ];
        $ledger = CustomerDelivery::customerLedger($id, $filters);
        $salesmen = db_all('SELECT id, name FROM salesmen WHERE is_active = 1 ORDER BY name');
        $products = db_all('SELECT id, name, sku FROM products WHERE is_active = 1 ORDER BY name');
        $print = inp('print') === '1';

        view('customers/ledger', [
            'customer' => $customer,
            'ledger' => $ledger,
            'filters' => $filters,
            'salesmen' => $salesmen,
            'products' => $products,
            'print' => $print,
            'title' => __('Customer Ledger') . ' — ' . $customer['name'],
        ], $print);
    }

    public static function statement(): void {
        $id = intv(inp('id'));
        $customer = db_one('SELECT * FROM customers WHERE id = ?', [$id]);
        if (!$customer) { flash('error', __('Customer not found.')); redirect('customers'); }
        if (is_salesman_only()) {
            $my = my_salesman_id() ?: 0;
            $assigned = db_val('SELECT 1 FROM salesman_customers WHERE salesman_id = ? AND customer_id = ?', [$my, $id]) || (int)$customer['salesman_id'] === $my;
            if (!$assigned) { http_response_code(403); exit('You can only view your assigned customers.'); }
        }
        $from = inp('from') ?: null; $to = inp('to') ?: null;
        $lines = Accounting::partyLedger('customer', $id, $from, $to);
        $openingSigned = $customer['opening_type'] === 'debit' ? (float)$customer['opening_balance'] : -(float)$customer['opening_balance'];
        $prior = 0.0;
        if ($from) {
            $prior = (float)db_val("SELECT COALESCE(SUM(l.debit - l.credit),0) FROM journal_lines l JOIN journal_entries e ON e.id = l.entry_id WHERE e.status IN ('posted','reversed') AND l.customer_id = ? AND e.date < ?", [$id, $from]);
        }
        $periodOpening = $openingSigned + $prior;
        $gl = Accounting::customerBalance($id);
        $aging = Reporting::aging('customer', $id);
        view('customers/statement', ['customer' => $customer, 'lines' => $lines, 'openingSigned' => $openingSigned, 'periodOpening' => $periodOpening,
            'gl' => $gl, 'aging' => $aging, 'from' => $from, 'to' => $to,
            'title' => 'Customer Statement — ' . $customer['name']]);
    }

    /* ============ Customer Invoice System ============ */

    /** All customer product-issue invoices, searchable by customer or invoice number. */
    public static function customerInvoices(): void {
        CustomerDelivery::ensureSchema();
        $q = trim((string)inp('q'));
        $customerId = intv(inp('customer_id'));

        $where = ['i.customer_id IS NOT NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(i.invoice_no LIKE ? OR c.code LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)';
            $like = "%$q%";
            $params = array_merge($params, [$like, $like, $like, $like]);
        }
        if ($customerId > 0) {
            $where[] = 'i.customer_id = ?';
            $params[] = $customerId;
        }
        if (is_salesman_only()) {
            $where[] = 'i.salesman_id = ?';
            $params[] = (int)(my_salesman_id() ?: 0);
        }

        $sql = "SELECT i.*, c.code AS customer_code, c.name AS customer_name, c.phone AS customer_phone,
                       s.name AS salesman, s.code AS salesman_code,
                       (SELECT COUNT(*) FROM sales_invoice_items ii WHERE ii.invoice_id = i.id) AS item_count
                FROM sales_invoices i
                LEFT JOIN customers c ON c.id = i.customer_id
                LEFT JOIN salesmen s ON s.id = i.salesman_id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY i.date DESC, i.id DESC';
        $p = paginate($sql, $params, intv(inp('page', 1)), 25);

        $customers = db_all("SELECT id, code, name, phone FROM customers WHERE is_active = 1 AND COALESCE(is_archived,0) = 0 ORDER BY name");
        $selectedCustomer = $customerId > 0
            ? db_one('SELECT id, code, name, phone, address FROM customers WHERE id = ?', [$customerId])
            : null;

        view('customers/invoices', [
            'p' => $p,
            'q' => $q,
            'customerId' => $customerId,
            'selectedCustomer' => $selectedCustomer,
            'customers' => $customers,
            'title' => __('Customer Invoices'),
        ]);
    }

    /** Dedicated customer product-issue invoice form. */
    public static function customerInvoiceNew(): void {
        CustomerDelivery::ensureSchema();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            try {
                $date = (string)inp('date');
                $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : today();

                $salesmanId = is_salesman_only()
                    ? (int)(my_salesman_id() ?: 0)
                    : intv(inp('salesman_id'));
                if ($salesmanId <= 0) {
                    throw new RuntimeException(__('Select the salesman who is taking / delivering these products.'));
                }
                $sm = db_one('SELECT id, code, name, warehouse_id FROM salesmen WHERE id = ? AND is_active = 1 AND COALESCE(is_archived,0) = 0', [$salesmanId]);
                if (!$sm) {
                    throw new RuntimeException(__('Select a valid active salesman.'));
                }

                $customerId = intv(inp('customer_id'));
                $newCustomer = null;
                if ($customerId <= 0) {
                    $newName = trim((string)inp('new_customer_name'));
                    if ($newName === '') {
                        throw new RuntimeException(__('Select an existing customer or enter a new customer name.'));
                    }
                    $newCustomer = [
                        'code' => CustomerDelivery::nextCustomerCode(),
                        'name' => $newName,
                        'contact_person' => $newName,
                        'phone' => trim((string)inp('new_customer_phone')),
                        'address' => trim((string)inp('new_customer_address')),
                        'salesman_id' => $salesmanId,
                        'customer_type' => 'shop',
                        'opening_balance' => 0,
                        'is_active' => 1,
                    ];
                } else {
                    if (!db_val('SELECT 1 FROM customers WHERE id = ? AND is_active = 1 AND COALESCE(is_archived,0) = 0', [$customerId])) {
                        throw new RuntimeException(__('Select a valid active customer.'));
                    }
                }

                // The warehouse is fixed: company main stock, or the signed-in salesman's van.
                $warehouseId = (int)db_val("SELECT id FROM warehouses WHERE code = 'WH-MAIN' LIMIT 1");
                $warehouseId = (int)($sm['warehouse_id'] ?? 0) ?: $warehouseId;
                if ($warehouseId <= 0) {
                    $warehouseId = (int)db_val('SELECT id FROM warehouses WHERE is_default = 1 LIMIT 1');
                }
                if ($warehouseId <= 0) {
                    throw new RuntimeException(__('No stock warehouse is configured.'));
                }

                $productIds = (array)($_POST['items']['product_id'] ?? []);
                $qtys = (array)($_POST['items']['qty'] ?? []);
                $items = [];
                $wantedQty = [];
                foreach ($qtys as $i => $q) {
                    $pid = (int)($productIds[$i] ?? 0);
                    $qty = round((float)$q, 3);
                    if ($pid <= 0 || $qty <= 0) continue;
                    $p = db_one('SELECT id, sku, name, kind, issue_rate, sale_price FROM products WHERE id = ? AND is_active = 1', [$pid]);
                    if (!$p || $p['kind'] !== 'finished') {
                        throw new RuntimeException(__('Only finished goods can be issued to customers.'));
                    }
                    $rate = round((float)($p['issue_rate'] ?? 0) > 0 ? (float)$p['issue_rate'] : (float)($p['sale_price'] ?? 0), 2);
                    $items[] = [
                        'product_id' => $pid,
                        'sku' => $p['sku'],
                        'name' => $p['name'],
                        'qty' => $qty,
                        'rate' => $rate,
                        'price' => $rate,
                        'line_total' => round($qty * $rate, 2),
                        'is_bonus' => 0,
                    ];
                    $wantedQty[$pid] = ($wantedQty[$pid] ?? 0) + $qty;
                }
                if (!$items) {
                    throw new RuntimeException(__('Add at least one product with quantity.'));
                }
                foreach ($wantedQty as $pid => $qty) {
                    $available = (float)db_val('SELECT COALESCE(qty,0) FROM stock_balances WHERE product_id = ? AND warehouse_id = ?', [$pid, $warehouseId]);
                    if ($qty > $available + 1e-9) {
                        $sku = db_val('SELECT sku FROM products WHERE id = ?', [$pid]);
                        throw new RuntimeException(__('Insufficient stock for ') . $sku . ': ' . __('available') . ' ' . number_format($available, 3) . ' ' . __('Packets') . ', ' . __('requested') . ' ' . number_format($qty, 3) . '.');
                    }
                }
                $subtotal = round(array_sum(array_column($items, 'line_total')), 2);
                $total = $subtotal;

                $idem = trim((string)inp('idem_key'));
                $userId = (int)($_SESSION['user_id'] ?? 0);
                if (idempotency_seen('customers/invoices/new', $idem, $userId)) {
                    flash('info', __('This form was already submitted. Loading the invoice list.'));
                    redirect('customers/invoices');
                }

                $invoiceId = 0;
                $createdCustomerId = $customerId;
                Database::transaction(function () use ($newCustomer, &$createdCustomerId, $salesmanId, $warehouseId, $date, $total, $subtotal, $items, $userId, &$invoiceId) {
                    if ($newCustomer) {
                        $createdCustomerId = CustomerDelivery::saveCustomer($newCustomer, null);
                    }
                    CustomerDelivery::linkSalesmanCustomer($salesmanId, $createdCustomerId);

                    $invoiceId = db_insert('sales_invoices', [
                        'invoice_no' => 'TMP-' . bin2hex(random_bytes(6)),
                        'customer_id' => $createdCustomerId,
                        'salesman_id' => $salesmanId,
                        'warehouse_id' => $warehouseId,
                        'date' => $date,
                        'due_date' => null,
                        'payment_type' => 'credit',
                        'cash_account_id' => null,
                        'subtotal' => $subtotal,
                        'discount' => 0,
                        'tax' => 0,
                        'total' => $total,
                        'cost_total' => 0,
                        'status' => 'posted',
                        'created_by' => $userId ?: null,
                        'created_at' => now_local(),
                    ]);
                    foreach ($items as $it) {
                        db_insert('sales_invoice_items', [
                            'invoice_id' => $invoiceId, 'product_id' => $it['product_id'], 'qty' => $it['qty'],
                            'unit_price' => $it['rate'], 'discount' => 0,
                            'line_total' => $it['line_total'], 'net_before_tax' => $it['line_total'],
                            'cost_price' => 0, 'cost_total' => 0, 'is_bonus' => 0,
                        ]);
                    }
                    // Stock leaves the warehouse exactly once; the mirrored issue is an accountability record only.
                    Posting::postSalesInvoice((int)$invoiceId);
                    CustomerDelivery::mirrorInvoiceAsIssue((int)$invoiceId);
                    $issueId = (int)db_val('SELECT salesman_issue_id FROM sales_invoices WHERE id = ?', [$invoiceId]);
                    CustomerDelivery::recordDelivery([
                        'customer_id' => $createdCustomerId,
                        'salesman_id' => $salesmanId,
                        'salesman_issue_id' => $issueId ?: null,
                        'sales_invoice_id' => $invoiceId,
                        'date' => $date,
                        'notes' => __('Customer product issue invoice'),
                        'idem_key' => 'CUSTINV-' . $invoiceId,
                        'items' => $items,
                    ], $userId, false);
                    CustomerDelivery::syncInvoiceBalances((int)$invoiceId);
                });

                flash('success', __('Customer invoice saved — stock deducted, journal posted, invoice number generated, and salesman / customer history updated.'));
                redirect('customers/invoices/' . (int)$invoiceId);
            } catch (Throwable $e) {
                error_log('Customer invoice failed: ' . $e->getMessage());
                flash('error', __('Invoice failed: ') . $e->getMessage());
                redirect('customers/invoices/new');
            }
        }

        $salesmen = db_all('SELECT id, code, name, area, warehouse_id FROM salesmen WHERE is_active = 1 AND COALESCE(is_archived,0) = 0 ORDER BY name');
        $mySalesman = null;
        if (is_salesman_only()) {
            $mySalesman = db_one('SELECT id, code, name, area, warehouse_id FROM salesmen WHERE id = ?', [(int)(my_salesman_id() ?: 0)]);
        }
        $customers = db_all("SELECT id, code, name, phone, address, area, city, salesman_id
            FROM customers WHERE is_active = 1 AND COALESCE(is_archived,0) = 0 ORDER BY name");
        $productsFinished = StockController::productOptions(['finished']);

        $mainWarehouseId = (int)db_val("SELECT id FROM warehouses WHERE code = 'WH-MAIN' LIMIT 1");
        if ($mainWarehouseId <= 0) {
            $mainWarehouseId = (int)db_val('SELECT id FROM warehouses WHERE is_default = 1 LIMIT 1');
        }
        $preselectSalesman = intv(inp('salesman_id')) ?: (int)(my_salesman_id() ?: 0);
        $whForView = $mainWarehouseId;
        if ($preselectSalesman > 0) {
            $v = db_val('SELECT warehouse_id FROM salesmen WHERE id = ?', [$preselectSalesman]);
            if ($v) $whForView = (int)$v;
        }

        $stockByWarehouse = [];
        $stockMapFor = static function (int $warehouseId) use (&$stockByWarehouse): array {
            if (!isset($stockByWarehouse[$warehouseId])) {
                $map = [];
                foreach (db_all('SELECT product_id, qty FROM stock_balances WHERE warehouse_id = ?', [$warehouseId]) as $r) {
                    $map[(int)$r['product_id']] = round((float)$r['qty'], 3);
                }
                $stockByWarehouse[$warehouseId] = $map;
            }
            return $stockByWarehouse[$warehouseId];
        };
        $stockMap = $stockMapFor($whForView);
        $salesmanWarehouses = [];
        $stockBySalesman = [];
        foreach ($salesmen as $s) {
            $wid = (int)($s['warehouse_id'] ?? 0) ?: $mainWarehouseId;
            $salesmanWarehouses[(int)$s['id']] = $wid;
            $stockBySalesman[(int)$s['id']] = $stockMapFor($wid);
        }
        if ($mySalesman) {
            $sid = (int)$mySalesman['id'];
            $wid = (int)($mySalesman['warehouse_id'] ?? 0) ?: $mainWarehouseId;
            $salesmanWarehouses[$sid] = $wid;
            $stockBySalesman[$sid] = $stockMapFor($wid);
            $stockMap = $stockBySalesman[$sid];
        }

        $productRows = array_map(function ($p) use ($stockMap) {
            return [
                'id' => (int)$p['id'],
                'sku' => $p['sku'],
                'name' => $p['name'],
                'sale_price' => (float)($p['sale_price'] ?? 0),
                'issue_rate' => (float)($p['issue_rate'] ?? 0),
                'stock' => $stockMap[(int)$p['id']] ?? 0,
            ];
        }, $productsFinished);

        view('customers/invoice_new', [
            'salesmen' => $salesmen,
            'mySalesman' => $mySalesman,
            'customers' => $customers,
            'products' => $productRows,
            'stockBySalesman' => $stockBySalesman,
            'mainWarehouseStock' => $stockMapFor($mainWarehouseId),
            'nextCustomerCode' => CustomerDelivery::nextCustomerCode(),
            'preselectCustomer' => intv(inp('customer_id')),
            'preselectSalesman' => $preselectSalesman,
            'title' => __('Create Customer Invoice'),
        ]);
    }

    /** View / print one customer product-issue invoice. */
    public static function customerInvoiceView(): void {
        CustomerDelivery::ensureSchema();
        $id = intv(inp('id'));
        $inv = db_one("SELECT i.*, COALESCE(c.name, 'Walk-in') AS customer, c.code AS customer_code,
                              c.address AS customer_address, c.phone AS customer_phone, c.area, c.ntn AS customer_ntn,
                              s.name AS salesman, s.code AS salesman_code, s.area AS salesman_area
                       FROM sales_invoices i
                       LEFT JOIN customers c ON c.id = i.customer_id
                       LEFT JOIN salesmen s ON s.id = i.salesman_id
                       WHERE i.id = ?", [$id]);
        if (!$inv) {
            flash('error', __('Invoice not found.'));
            redirect('customers/invoices');
        }
        if (is_salesman_only() && (int)$inv['salesman_id'] !== (int)(my_salesman_id() ?: 0)) {
            http_response_code(403);
            exit('Not your invoice.');
        }
        $items = db_all("SELECT ii.*, p.sku, p.name, u.short AS unit
            FROM sales_invoice_items ii JOIN products p ON p.id = ii.product_id
            LEFT JOIN units u ON u.id = p.unit_id WHERE ii.invoice_id = ?", [$id]);
        $payments = db_all("SELECT p.*, s.name AS collector FROM salesman_payments p
            LEFT JOIN salesmen s ON s.id = p.collected_by_salesman_id
            JOIN salesman_payment_allocations a ON a.payment_id = p.id
            WHERE a.sales_invoice_id = ? AND p.status = 'posted' ORDER BY p.date, p.id", [$id]);
        $backParams = !empty($inv['customer_id']) ? ['customer_id' => (int)$inv['customer_id']] : [];
        view('sales/invoice_view', [
            'inv' => $inv, 'items' => $items, 'payments' => $payments,
            'salesmen' => db_all('SELECT id, code, name FROM salesmen WHERE is_active = 1 AND COALESCE(is_archived,0)=0 ORDER BY name'),
            'cashAccounts' => db_all("SELECT id, name FROM cash_bank_accounts WHERE is_active = 1 AND type = 'cash' ORDER BY name"),
            'bankAccounts' => db_all("SELECT id, name FROM cash_bank_accounts WHERE is_active = 1 AND type = 'bank' ORDER BY name"),
            'backUrl' => url('customers/invoices', $backParams),
            'title' => __('Customer Invoice') . ' ' . $inv['invoice_no'],
        ], inp('print') === '1');
    }
}
