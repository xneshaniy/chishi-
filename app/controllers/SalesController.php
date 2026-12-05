<?php
final class SalesController {

    private static function salesmanScope(string $alias = 'sales_invoices'): string {
        if (is_salesman_only()) {
            $my = my_salesman_id() ?: 0;
            return " AND $alias.salesman_id = " . (int)$my;
        }
        return '';
    }

    /* ============ ORDERS ============ */
    public static function orders(): void {
        $status = inp('status');
        $where = []; $params = [];
        if ($status !== '') { $where[] = 'so.status = ?'; $params[] = $status; }
        if (is_salesman_only()) { $where[] = 'so.salesman_id = ?'; $params[] = my_salesman_id() ?: 0; }
        $sql = "SELECT so.*, COALESCE(c.name, 'Walk-in') AS customer, s.name AS salesman FROM sales_orders so LEFT JOIN customers c ON c.id = so.customer_id LEFT JOIN salesmen s ON s.id = so.salesman_id" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY so.id DESC";
        $p = paginate($sql, $params, intv(inp('page', 1)), 20);
        view('sales/orders', ['p' => $p, 'status' => $status, 'title' => 'Sales Orders']);
    }

    public static function orderNew(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            $customerId = intv(inp('customer_id'));
            $productIds = $_POST['items']['product_id'] ?? [];
            $qtys = $_POST['items']['qty'] ?? [];
            $prices = $_POST['items']['price'] ?? [];
            $items = [];
            foreach ($productIds as $i => $pid) {
                $pid = (int)$pid; $q = (float)($qtys[$i] ?? 0); $pr = (float)($prices[$i] ?? 0);
                if ($pid && $q > 0) $items[] = ['product_id' => $pid, 'qty' => $q, 'price' => $pr, 'total' => round($q * $pr, 2)];
            }
            if (!$items) { flash('error', __('Add at least one item.')); redirect('sales/orders/new'); }
            $total = array_sum(array_column($items, 'total'));
            try {
                Database::transaction(function () use ($customerId, $items, $total) {
                    $soId = db_insert('sales_orders', ['so_no' => 'SO-' . date('YmdHis') . substr(str_replace('.', '', (string)microtime(true)), -4), 'customer_id' => $customerId > 0 ? $customerId : null, 'salesman_id' => intv(inp('salesman_id')) ?: null, 'order_date' => inp('order_date', today()), 'delivery_date' => inp('delivery_date') ?: null, 'status' => 'confirmed', 'subtotal' => $total, 'total' => $total, 'notes' => inp('notes'), 'created_by' => $_SESSION['user_id'] ?? null, 'created_at' => now_local()]);
                    foreach ($items as $it) db_insert('sales_order_items', ['sales_order_id' => $soId, 'product_id' => $it['product_id'], 'qty' => $it['qty'], 'unit_price' => $it['price'], 'line_total' => $it['total']]);
                    audit('create', 'sales_orders', $soId, 'Order total Rs ' . number_format($total, 2));
                });
                flash('success', __('Sales order created. Create the invoice when delivering.'));
                redirect('sales/orders');
            } catch (Throwable $e) { flash('error', $e->getMessage()); redirect('sales/orders/new'); }
        }
        view('sales/order_new', ['customers' => self::customerOptions(), 'products' => json_encode(StockController::productOptions(['finished'])), 'salesmen' => db_all('SELECT id, name FROM salesmen WHERE is_active = 1'), 'title' => 'New Sales Order']);
    }

    public static function orderConfirm(): void {
        require_post(); csrf_verify();
        $id = intv(inp('id'));
        db_exec("UPDATE sales_orders SET status = 'confirmed' WHERE id = ? AND status = 'draft'", [$id]);
        audit('confirm', 'sales_orders', $id, '');
        redirect('sales/orders');
    }

    /* ============ INVOICES ============ */
    public static function invoices(): void {
        $q = inp('q'); $status = inp('status'); $from = inp('from', date('Y-m-01')); $to = inp('to', today());
        $where = ['i.date >= ?', 'i.date <= ?']; $params = [$from, $to];
        if ($status !== '') { $where[] = 'i.status = ?'; $params[] = $status; }
        if ($q !== '') { $where[] = '(i.invoice_no LIKE ? OR c.name LIKE ? OR s.name LIKE ? OR s.code LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
        $whereStr = implode(' AND ', $where);
        if (is_salesman_only()) { $whereStr .= ' AND i.salesman_id = ' . (int)(my_salesman_id() ?: 0); }
        $sql = "SELECT i.*, COALESCE(c.name, 'Walk-in') AS customer, s.name AS salesman FROM sales_invoices i LEFT JOIN customers c ON c.id = i.customer_id LEFT JOIN salesmen s ON s.id = i.salesman_id WHERE $whereStr ORDER BY i.id DESC";
        if (($_GET['export'] ?? '') === 'csv') {
            $rows = db_all($sql, $params);
            StockController::sendCsv('sales_invoices.csv', ['Invoice','Date','Customer','Salesman','Type','Subtotal','Discount','Tax','Total','Status'],
                array_map(fn($r) => [$r['invoice_no'], $r['date'], $r['customer'], $r['salesman'], $r['payment_type'], $r['subtotal'], $r['discount'], $r['tax'], $r['total'], $r['status']], $rows));
        }
        $p = paginate($sql, $params, intv(inp('page', 1)), 20);
        $totals = db_one("SELECT COALESCE(SUM(i.total),0) AS t, COALESCE(SUM(i.tax),0) AS x FROM sales_invoices i LEFT JOIN customers c ON c.id = i.customer_id LEFT JOIN salesmen s ON s.id = i.salesman_id WHERE $whereStr", $params);
        view('sales/invoices', ['p' => $p, 'q' => $q, 'status' => $status, 'from' => $from, 'to' => $to, 'totals' => $totals, 'title' => 'Sales Invoices']);
    }

    public static function invoiceNew(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            CustomerDelivery::ensureSchema();
            $idem = inp('idem_key');

            // This screen is dedicated to issuing finished goods to a salesman.
            $salesmanId = is_salesman_only() ? (int)(my_salesman_id() ?: 0) : intv(inp('salesman_id'));
            if ($salesmanId <= 0) {
                flash('error', __('Please select a salesman.'));
                redirect('sales/invoices/new');
            }
            $smOk = db_val('SELECT 1 FROM salesmen WHERE id = ? AND is_active = 1 AND COALESCE(is_archived, 0) = 0', [$salesmanId]);
            if (!$smOk) {
                flash('error', __('Select a valid active salesman.'));
                redirect('sales/invoices/new');
            }

            // No payment is requested on this screen. Goods issued to a salesman are credit until collected.
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)inp('date', '')) ? (string)inp('date') : today();
            $warehouseId = (int)db_val("SELECT id FROM warehouses WHERE code = 'WH-MAIN' LIMIT 1")
                ?: (int)db_val('SELECT id FROM warehouses WHERE is_default = 1 LIMIT 1');
            if ($warehouseId <= 0) {
                flash('error', __('Main warehouse not found.'));
                redirect('sales/invoices/new');
            }

            $productIds = $_POST['items']['product_id'] ?? [];
            $qtys = $_POST['items']['qty'] ?? [];
            $prices = $_POST['items']['price'] ?? [];

            $items = [];
            $subtotal = 0.0;
            foreach (($qtys ?? []) as $i => $q) {
                $pid = (int)($productIds[$i] ?? 0);
                $q = round((float)$q, 3);
                $price = round((float)($prices[$i] ?? 0), 2);
                if ($pid > 0 && $price <= 0) {
                    $price = round((float)db_val('SELECT issue_rate FROM products WHERE id = ?', [$pid]), 2);
                }
                if (!$pid || $q <= 0) continue;
                $lineTotal = round($q * $price, 2);
                $subtotal += $lineTotal;
                $items[] = [
                    'product_id' => $pid,
                    'qty' => $q,
                    'price' => $price,
                    'line_total' => $lineTotal,
                ];
            }
            if (!$items) {
                flash('error', __('Add at least one product with quantity.'));
                redirect('sales/invoices/new');
            }

            // Raw materials and packaging can never be issued as finished products.
            $badId = (int)db_val(
                "SELECT COUNT(*) FROM products WHERE id IN (" . implode(',', array_fill(0, count($items), '?')) . ") AND kind != 'finished'",
                array_map(fn($i) => (int)$i['product_id'], $items)
            );
            if ($badId > 0) {
                flash('error', __('Only finished goods can be issued. Raw materials and packaging cannot be invoiced.'));
                redirect('sales/invoices/new');
            }

            // Stock check — aggregated by product against Main Warehouse before anything is written.
            $wantedQty = [];
            foreach ($items as $it) {
                $wantedQty[(int)$it['product_id']] = ($wantedQty[(int)$it['product_id']] ?? 0) + (float)$it['qty'];
            }
            foreach ($wantedQty as $pid => $q) {
                $bal = (float)db_val('SELECT COALESCE(qty, 0) FROM stock_balances WHERE product_id = ? AND warehouse_id = ?', [$pid, $warehouseId]);
                if ($q > $bal + 1e-9) {
                    $sku = db_val('SELECT sku FROM products WHERE id = ?', [$pid]);
                    flash('error', __('Insufficient stock for ') . $sku . ': ' . __('available') . ' ' . number_format($bal, 3) . ' ' . __('Packets') . ', ' . __('requested') . ' ' . number_format($q, 3) . ' ' . __('Packets') . '. ' . __('Please add stock first.'));
                    redirect('sales/invoices/new');
                }
            }

            $netSubtotal = round($subtotal, 2);
            $total = $netSubtotal;

            if (idempotency_seen('sales/invoices/new', $idem, (int)($_SESSION['user_id'] ?? 0))) {
                $existing = db_val('SELECT id FROM sales_invoices WHERE created_by = ? ORDER BY id DESC LIMIT 1', [$_SESSION['user_id'] ?? 0]);
                flash('info', __('This form was already submitted. Loading the existing invoice.'));
                redirect($existing ? 'sales/invoices/' . $existing : 'sales/invoices');
            }

            $sm = db_one('SELECT id, code, name, warehouse_id FROM salesmen WHERE id = ?', [$salesmanId]);
            $smWarehouse = (int)($sm['warehouse_id'] ?? 0);
            if (!$smWarehouse && $sm) {
                $branchId = (int)db_val('SELECT id FROM branches WHERE is_main = 1 LIMIT 1');
                $whCode = 'WH-' . $sm['code'];
                $smWarehouse = (int)db_val('SELECT id FROM warehouses WHERE code = ?', [$whCode]);
                if (!$smWarehouse) {
                    $smWarehouse = db_insert('warehouses', [
                        'branch_id' => $branchId ?: null,
                        'code' => $whCode,
                        'name' => $sm['name'] . ' — Sales Stock',
                        'type' => 'salesman',
                        'is_default' => 0,
                        'is_active' => 1,
                        'created_at' => now_local(),
                    ]);
                }
                db_exec('UPDATE salesmen SET warehouse_id = ? WHERE id = ?', [$smWarehouse, $salesmanId]);
            }
            if (!$smWarehouse) {
                flash('error', __('Selected salesman has no stock location. Assign a van first.'));
                redirect('sales/invoices/new');
            }

            // Use the visible invoice number when supplied; otherwise generate a unique one.
            $issueNo = trim((string)inp('invoice_no', ''));
            $numberExists = $issueNo !== '' && (
                db_val('SELECT 1 FROM salesman_issues WHERE issue_no = ?', [$issueNo]) ||
                db_val('SELECT 1 FROM sales_invoices WHERE invoice_no = ?', [$issueNo])
            );
            if ($issueNo === '' || $numberExists) {
                $issueNo = 'SI-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
            }

            $invoiceId = null;
            try {
                Database::transaction(function () use ($items, $salesmanId, $warehouseId, $date, $total, &$invoiceId, $issueNo) {
                    $issueId = db_insert('salesman_issues', [
                        'issue_no' => $issueNo,
                        'salesman_id' => $salesmanId,
                        'from_warehouse_id' => $warehouseId,
                        'date' => $date,
                        'status' => 'posted',
                        'issue_type' => 'credit_issue',
                        'total_payable' => $total,
                        'total_bonus_cost' => 0.0,
                        'bonus_scheme' => null,
                        'bonus_reason' => null,
                        'notes' => null,
                        'customer_id' => null,
                        'area' => null,
                        'area_id' => null,
                        'payment_status' => 'unpaid',
                        'created_by' => $_SESSION['user_id'] ?? null,
                        'created_at' => now_local(),
                    ]);

                    $grouped = [];
                    foreach ($items as $it) {
                        $pid = (int)$it['product_id'];
                        if (!isset($grouped[$pid])) $grouped[$pid] = ['paid' => 0.0, 'rate' => 0.0];
                        $grouped[$pid]['paid'] += (float)$it['qty'];
                        $grouped[$pid]['rate'] = (float)$it['price'];
                    }
                    foreach ($grouped as $pid => $g) {
                        $cost = Inventory::avgCost((int)$pid, $warehouseId);
                        $paid = round((float)$g['paid'], 3);
                        $rate = round((float)$g['rate'], 2);
                        $linePayable = round($paid * $rate, 2);
                        db_insert('salesman_issue_items', [
                            'issue_id' => $issueId,
                            'product_id' => (int)$pid,
                            'paid_qty' => $paid,
                            'bonus_qty' => 0.0,
                            'qty' => $paid,
                            'unit_cost' => $cost,
                            'issue_rate' => $rate,
                            'line_payable' => $linePayable,
                            'bonus_cost' => 0.0,
                        ]);
                    }

                    // Existing posting engine: move stock, post journal once, mirror salesman + sales invoice, sync balances.
                    Posting::postSalesmanIssue((int)$issueId);
                    $invoiceId = (int)db_val('SELECT sales_invoice_id FROM salesman_issues WHERE id = ?', [(int)$issueId]);
                });

                flash('success', __('Goods issued to salesman. Stock transferred and salesman records updated. No payment is required now.'));
                // A Goods Issue is not always a customer sales invoice (free / rate-0 issues have no mirror).
                // Open the Goods Issue record itself instead of a false "Invoice not found."
                if ((int)$invoiceId > 0) {
                    redirect('sales/invoices/' . (int)$invoiceId);
                }
                redirect('salesmen/' . (int)$salesmanId . '/issues/' . (int)$issueId . '/view');
            } catch (Throwable $e) {
                error_log('Sales invoice failed: ' . $e->getMessage());
                flash('error', __('Invoice failed: ') . $e->getMessage());
                redirect('sales/invoices/new');
            }
        }

        $salesmen = db_all('SELECT id, code, name, area, phone, warehouse_id FROM salesmen WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0 ORDER BY name');
        $mySalesman = null;
        if (is_salesman_only()) {
            $mySalesman = db_one('SELECT id, code, name, area, phone, warehouse_id FROM salesmen WHERE id = ?', [(int)(my_salesman_id() ?: 0)]);
        }
        $preselectSalesman = (int)(inp('salesman_id') ?: (my_salesman_id() ?: 0));

        $productsFinished = StockController::productOptions(['finished']);
        $whForView = (int)db_val("SELECT id FROM warehouses WHERE code = 'WH-MAIN' LIMIT 1");
        $stockMap = [];
        if ($whForView > 0) {
            foreach (db_all('SELECT product_id, qty FROM stock_balances WHERE warehouse_id = ?', [$whForView]) as $r) {
                $stockMap[(int)$r['product_id']] = round((float)$r['qty'], 3);
            }
        }
        $productsFinished = array_map(fn($p) => $p + ['stock' => $stockMap[(int)$p['id']] ?? 0], $productsFinished);
        $productsFinishedJson = json_encode($productsFinished);
        $invoiceNumber = 'SI-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

        view('sales/invoice_new', [
            'salesmen' => $salesmen,
            'mySalesman' => $mySalesman,
            'preselectSalesman' => $preselectSalesman,
            'products' => $productsFinishedJson,
            'invoiceNumber' => $invoiceNumber,
            'title' => 'New Sales Invoice',
        ]);
    }

    public static function invoiceView(): void {
        $id = intv(inp('id'));
        $inv = db_one("SELECT i.*, COALESCE(c.name, 'Walk-in') AS customer, c.address AS customer_address, c.phone AS customer_phone, c.area, c.ntn AS customer_ntn, s.name AS salesman, s.code AS salesman_code, s.area AS salesman_area FROM sales_invoices i LEFT JOIN customers c ON c.id = i.customer_id LEFT JOIN salesmen s ON s.id = i.salesman_id WHERE i.id = ?", [$id]);
        if (!$inv) { flash('error', __('Invoice not found.')); redirect('sales/invoices'); }
        if (is_salesman_only() && (int)$inv['salesman_id'] !== (int)(my_salesman_id() ?: 0)) { http_response_code(403); exit('Not your invoice.'); }
        CustomerDelivery::ensureSchema();
        $items = db_all("SELECT ii.*, p.sku, p.name, u.short AS unit FROM sales_invoice_items ii JOIN products p ON p.id = ii.product_id LEFT JOIN units u ON u.id = p.unit_id WHERE ii.invoice_id = ?", [$id]);
        $payments = db_all("SELECT p.*, s.name AS collector FROM salesman_payments p LEFT JOIN salesmen s ON s.id = p.collected_by_salesman_id
            JOIN salesman_payment_allocations a ON a.payment_id = p.id
            WHERE a.sales_invoice_id = ? AND p.status = 'posted' ORDER BY p.date, p.id", [$id]);
        view('sales/invoice_view', [
            'inv' => $inv, 'items' => $items, 'payments' => $payments,
            'salesmen' => db_all('SELECT id, code, name FROM salesmen WHERE is_active = 1 AND COALESCE(is_archived,0)=0 ORDER BY name'),
            'cashAccounts' => db_all("SELECT id, name FROM cash_bank_accounts WHERE is_active = 1 AND type = 'cash' ORDER BY name"),
            'bankAccounts' => db_all("SELECT id, name FROM cash_bank_accounts WHERE is_active = 1 AND type = 'bank' ORDER BY name"),
            'title' => 'Invoice ' . $inv['invoice_no'],
        ]);
    }

    /** Collect money against one Sales Invoice, even when a different salesman collects it. */
    public static function invoiceCollect(): void {
        require_post(); csrf_verify();
        if (!Auth::can('sales.create') && !Auth::can('salesmen.settle')) { http_response_code(403); exit('Forbidden'); }
        CustomerDelivery::ensureSchema();
        Posting::ensureExpenseInvoiceSchema();
        $id = intv(inp('id'));
        $inv = db_one("SELECT i.*, si.id AS issue_id
            FROM sales_invoices i LEFT JOIN salesman_issues si ON si.sales_invoice_id = i.id
            WHERE i.id = ? AND i.status = 'posted'", [$id]);
        if (!$inv) { flash('error', __('Posted Sales Invoice not found.')); redirect('sales/invoices'); }
        $balance = round((float)db_val('SELECT balance_amount FROM sales_invoices WHERE id = ?', [$id]), 2);
        if ($balance <= 0.009) { flash('error', __('This invoice is already fully paid.')); redirect('sales/invoices/' . $id); }

        $date = inp('date'); $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date) ? $date : today();
        $total = round(num(inp('total_amount')), 2);
        $cash = round(num(inp('cash_amount')), 2);
        $bank = round(num(inp('bank_amount')), 2);
        $cashAcct = intv(inp('cash_account_id'));
        $bankAcct = intv(inp('bank_account_id'));
        $bankRef = trim(inp('bank_reference'));
        $notes = trim(inp('notes'));
        $idem = trim(inp('idem_key'));
        $collectorId = intv(inp('collected_by_salesman_id')) ?: (int)($inv['salesman_id'] ?? 0);
        $errors = [];
        if ($total <= 0) $errors[] = __('Total payment must be positive.');
        if ($cash < 0 || $bank < 0) $errors[] = __('Amounts cannot be negative.');
        if (abs($cash + $bank - $total) > 0.009) $errors[] = __('Cash + Bank must equal the total collected amount.');
        if ($total > $balance + 0.009) $errors[] = sprintf(__('Payment exceeds the remaining invoice balance (Rs %s).'), number_format($balance, 2));
        if ($cash > 0 && !db_val('SELECT 1 FROM cash_bank_accounts WHERE id = ? AND is_active = 1 AND type = ?', [$cashAcct, 'cash'])) $errors[] = __('Select the cash account.');
        if ($bank > 0) {
            if (!db_val('SELECT 1 FROM cash_bank_accounts WHERE id = ? AND is_active = 1 AND type = ?', [$bankAcct, 'bank'])) $errors[] = __('Select the bank account.');
            if ($bankRef === '') $errors[] = __('Enter the bank reference.');
        }
        if ($collectorId <= 0 || !db_val('SELECT 1 FROM salesmen WHERE id = ? AND is_active = 1', [$collectorId])) $errors[] = __('Select the salesman who collected this payment.');
        if ($errors) { flash('error', implode(' ', $errors)); redirect('sales/invoices/' . $id); }
        if ($idem !== '' && idempotency_seen('sales/invoices/' . $id . '/collect', $idem, (int)($_SESSION['user_id'] ?? 0))) {
            flash('info', __('Duplicate submission detected — payment already recorded.')); redirect('sales/invoices/' . $id);
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $method = ($cash > 0 && $bank > 0) ? 'split' : ($bank > 0 ? 'bank' : 'cash');
        try {
            $pid = 0;
            Database::transaction(function () use ($inv, $id, $date, $total, $cash, $bank, $cashAcct, $bankAcct, $bankRef, $notes, $method, $userId, $idem, $collectorId, &$pid) {
                $responsibleSalesmanId = (int)($inv['salesman_id'] ?? 0) ?: $collectorId;
                $pid = db_insert('salesman_payments', [
                    'salesman_id' => $responsibleSalesmanId, 'collected_by_salesman_id' => $collectorId,
                    'date' => $date, 'entry_type' => 'invoice_collection',
                    'total_amount' => $total, 'cash_amount' => $cash, 'bank_amount' => $bank,
                    'cash_account_id' => $cash > 0 ? $cashAcct : null,
                    'bank_account_id' => $bank > 0 ? $bankAcct : null,
                    'bank_reference' => $bankRef ?: null, 'payment_method' => $method,
                    'notes' => $notes ?: ('Collection against ' . $inv['invoice_no']),
                    'received_by' => $userId ?: null,
                    'idem_key' => $idem !== '' ? $idem : bin2hex(random_bytes(12)),
                    'status' => 'posted', 'created_by' => $userId ?: null, 'created_at' => now_local(),
                ]);
                $lines = [];
                if ($cash > 0) $lines[] = ['account' => Posting::accountGl($cashAcct), 'debit' => $cash, 'memo' => 'Cash collection — ' . $inv['invoice_no']];
                if ($bank > 0) $lines[] = ['account' => Posting::accountGl($bankAcct), 'debit' => $bank, 'memo' => 'Bank collection — ' . $inv['invoice_no']];
                $lines[] = !empty($inv['customer_id'])
                    ? ['account' => 'AR', 'credit' => $total, 'customer_id' => (int)$inv['customer_id'], 'memo' => 'Customer collection — ' . $inv['invoice_no']]
                    : ['account' => 'SM_RECEIVABLE', 'credit' => $total, 'memo' => 'Collection — ' . $inv['invoice_no']];
                $journalId = Accounting::postEntry($lines, [
                    'date' => $date, 'voucher_type' => 'SRCP', 'reference_type' => 'sales_invoice_collection',
                    'reference_id' => $pid, 'memo' => 'Collection against Sales Invoice ' . $inv['invoice_no'],
                    'idem_key' => 'sales_invoice_collection:' . $pid,
                ]);
                $entryNo = db_val('SELECT entry_no FROM journal_entries WHERE id = ?', [$journalId]);
                db_exec('UPDATE salesman_payments SET journal_entry_id = ?, receipt_no = ? WHERE id = ?', [$journalId, $entryNo, $pid]);
                $ledgerBalance = (float)db_val('SELECT COALESCE(SUM(debit)-SUM(credit),0) FROM salesman_ledger WHERE salesman_id = ?', [$collectorId]);
                db_insert('salesman_ledger', [
                    'salesman_id' => $collectorId, 'date' => $date, 'doc_type' => 'payment', 'doc_id' => $pid,
                    'doc_no' => $entryNo, 'debit' => 0, 'credit' => $total,
                    'balance' => round($ledgerBalance - $total, 2),
                    'notes' => 'Collection against ' . $inv['invoice_no'], 'created_by' => $userId ?: null, 'created_at' => now_local(),
                ]);
                if (!empty($inv['customer_id'])) {
                    db_insert('salesman_collections', [
                        'collection_no' => 'SC-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)),
                        'salesman_id' => $collectorId, 'customer_id' => (int)$inv['customer_id'],
                        'date' => $date, 'sales_invoice_id' => $id, 'amount' => $total,
                        'cash_amount' => $cash, 'bank_amount' => $bank, 'payment_method' => $method,
                        'account_id' => $bank > 0 ? $bankAcct : ($cash > 0 ? $cashAcct : null),
                        'reference' => $bankRef ?: null, 'notes' => $notes ?: null,
                        'created_by' => $userId ?: null, 'created_at' => now_local(),
                    ]);
                }
                if ((int)($inv['issue_id'] ?? 0) > 0) {
                    db_insert('salesman_payment_allocations', [
                        'payment_id' => $pid, 'issue_id' => (int)$inv['issue_id'], 'sales_invoice_id' => $id,
                        'salesman_id' => $responsibleSalesmanId, 'amount' => $total, 'created_at' => now_local(),
                    ]);
                    Posting::syncSalesmanIssuePaymentStatus((int)$inv['issue_id']);
                } else {
                    CustomerDelivery::syncInvoiceBalances($id);
                }
                audit('payment', 'sales_invoices', $id, 'Collection Rs ' . number_format($total, 2) . ' against ' . $inv['invoice_no'] . ', receipt ' . ($entryNo ?: ('SP-' . $pid)));
            });
            $after = round((float)db_val('SELECT balance_amount FROM sales_invoices WHERE id = ?', [$id]), 2);
            flash('success', sprintf(__('Collection posted against invoice %s — remaining balance Rs %s.'), e($inv['invoice_no']), number_format($after, 2)));
        } catch (Throwable $e) {
            error_log('invoice collection: ' . $e->getMessage());
            flash('error', __('Collection could not be posted: ') . $e->getMessage());
        }
        redirect('sales/invoices/' . $id);
    }

    /** Owner/Admin can move the collection responsibility to another salesman. */
    public static function invoiceChangeSalesman(): void {
        require_post(); csrf_verify();
        if (!is_owner_or_admin()) { http_response_code(403); exit('Forbidden'); }
        CustomerDelivery::ensureSchema();
        $id = intv(inp('id'));
        $newId = intv(inp('salesman_id'));
        if ($id <= 0 || $newId <= 0) { flash('error', __('Select a salesman.')); redirect('sales/invoices/' . $id); }
        try {
            CustomerDelivery::reassignInvoiceSalesman($id, $newId, (int)($_SESSION['user_id'] ?? 0));
            flash('success', __('Salesman changed on this invoice. The invoice number and balance are unchanged.'));
        } catch (Throwable $e) {
            flash('error', __('Salesman could not be changed: ') . $e->getMessage());
        }
        redirect('sales/invoices/' . $id);
    }

    public static function invoiceReverse(): void {
        require_post(); csrf_verify();
        $id = intv(inp('id'));
        $reason = inp('reason', 'Manual reversal');
        try {
            Posting::reverseSalesInvoice($id, $reason);
            flash('success', __('Invoice reversed — stock restored and a reversal journal was posted.'));
        } catch (Throwable $e) { flash('error', __('Reversal failed: ') . $e->getMessage()); }
        redirect('sales/invoices/' . $id);
    }

    /* ============ RETURNS ============ */
    public static function returnNew(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            $rawRef = trim((string)inp('invoice_id'));
            if (str_starts_with($rawRef, 'sm:')) {
                $issueId = (int)substr($rawRef, 3);
                $issue = $issueId > 0 ? db_one("SELECT i.*, s.name AS salesman_name, s.code AS salesman_code, s.warehouse_id AS van_id FROM salesman_issues i JOIN salesmen s ON s.id = i.salesman_id WHERE i.id = ? AND i.issue_type = 'credit_issue' AND i.status = 'posted'", [$issueId]) : null;
                if (!$issue) { flash('error', __('Select a posted salesman goods issue invoice.')); redirect('sales/returns/new'); }
                $vanId = (int)($issue['van_id'] ?? 0);
                if (!$vanId) { flash('error', __('Salesman has no van stock location.')); redirect('sales/returns/new', ['invoice_id' => $rawRef]); }

                $productIds = $_POST['items']['product_id'] ?? [];
                $qtys = $_POST['items']['qty'] ?? [];
                $conditions = $_POST['items']['return_condition'] ?? [];
                $items = [];
                foreach ($productIds as $k => $pid) {
                    $pid = (int)$pid;
                    $q = round((float)($qtys[$k] ?? 0), 3);
                    if (!$pid || $q <= 0) continue;
                    $origLine = db_one("SELECT product_id, COALESCE(SUM(paid_qty),0) AS paid_qty, COALESCE(SUM(bonus_qty),0) AS bonus_qty, COALESCE(SUM(qty),0) AS issued_qty, MAX(issue_rate) AS issue_rate FROM salesman_issue_items WHERE issue_id = ? AND product_id = ? GROUP BY product_id", [$issueId, $pid]);
                    if (!$origLine) continue;
                    $alreadyReturned = (float)db_val("SELECT COALESCE(SUM(sii.qty),0) FROM salesman_issue_items sii JOIN salesman_issues ri ON ri.id = sii.issue_id WHERE ri.related_issue_id = ? AND ri.issue_type = 'salesman_return' AND ri.status <> 'reversed' AND sii.product_id = ?", [$issueId, $pid]);
                    $remaining = round((float)$origLine['issued_qty'] - $alreadyReturned, 3);
                    if ($q > $remaining + 1e-6) {
                        $sku = db_val('SELECT sku FROM products WHERE id = ?', [$pid]);
                        flash('error', sprintf(__('Return quantity (%s) for %s exceeds remaining returnable quantity (%s Packets).'), qty($q), e($sku), qty(max(0, $remaining))));
                        redirect('sales/returns/new', ['invoice_id' => $rawRef]);
                    }
                    $vanAvail = (float)db_val('SELECT COALESCE(qty,0) FROM stock_balances WHERE product_id = ? AND warehouse_id = ?', [$pid, $vanId]);
                    if ($q > $vanAvail + 1e-6) {
                        $sku = db_val('SELECT sku FROM products WHERE id = ?', [$pid]);
                        flash('error', sprintf(__('Return quantity (%s) for %s exceeds salesman van stock (%s Packets).'), qty($q), e($sku), qty($vanAvail)));
                        redirect('sales/returns/new', ['invoice_id' => $rawRef]);
                    }
                    $cond = (($conditions[$k] ?? 'good') === 'damaged') ? 'damaged' : 'good';
                    $origRate = round((float)$origLine['issue_rate'], 2);
                    $alreadyPaidRet = (float)db_val("SELECT COALESCE(SUM(sii.paid_qty),0) FROM salesman_issue_items sii JOIN salesman_issues ri ON ri.id = sii.issue_id WHERE ri.related_issue_id = ? AND ri.issue_type = 'salesman_return' AND ri.status <> 'reversed' AND sii.product_id = ?", [$issueId, $pid]);
                    $remPaid = max(0.0, round((float)$origLine['paid_qty'] - $alreadyPaidRet, 3));
                    $paidPart = min($q, $remPaid);
                    $bonusPart = round($q - $paidPart, 3);
                    $linePayable = ($cond === 'good') ? round($paidPart * $origRate, 2) : 0.0;
                    $items[] = [
                        'product_id' => $pid, 'qty' => $q, 'paid_qty' => $paidPart, 'bonus_qty' => $bonusPart,
                        'issue_rate' => $origRate, 'line_payable' => $linePayable, 'return_condition' => $cond,
                    ];
                }
                if (!$items) {
                    flash('error', __('Enter a valid return quantity for at least one product.'));
                    redirect('sales/returns/new', ['invoice_id' => $rawRef]);
                }
                $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)inp('date', '')) ? (string)inp('date') : today();
                $reason = trim((string)inp('reason'));
                try {
                    $returnId = 0;
                    Database::transaction(function () use ($issue, $issueId, $vanId, $date, $reason, $items, &$returnId) {
                        $returnId = db_insert('salesman_issues', [
                            'issue_no' => 'SRT-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)),
                            'salesman_id' => (int)$issue['salesman_id'],
                            'from_warehouse_id' => $vanId,
                            'date' => $date,
                            'status' => 'posted',
                            'issue_type' => 'salesman_return',
                            'total_payable' => 0.0,
                            'notes' => $reason ?: null,
                            'related_issue_id' => $issueId,
                            'created_by' => $_SESSION['user_id'] ?? null,
                            'created_at' => now_local(),
                        ]);
                        foreach ($items as $it) {
                            $cost = Inventory::avgCost((int)$it['product_id'], $vanId);
                            db_insert('salesman_issue_items', [
                                'issue_id' => $returnId, 'product_id' => $it['product_id'],
                                'qty' => $it['qty'], 'paid_qty' => $it['paid_qty'], 'bonus_qty' => $it['bonus_qty'],
                                'unit_cost' => $cost, 'issue_rate' => $it['issue_rate'],
                                'line_payable' => $it['line_payable'], 'bonus_cost' => 0,
                                'return_condition' => $it['return_condition'],
                            ]);
                        }
                        Posting::postSalesmanReturn($returnId);
                    });
                    flash('success', __('Salesman invoice return posted — stock restocked and salesman payable reduced at original invoice rate.'));
                    redirect('sales/returns/new', ['invoice_id' => $rawRef]);
                } catch (Throwable $e) {
                    flash('error', __('Return failed: ') . $e->getMessage());
                    redirect('sales/returns/new', ['invoice_id' => $rawRef]);
                }
            }

            $invoiceId = str_starts_with($rawRef, 'inv:') ? (int)substr($rawRef, 4) : (int)$rawRef;
            $invoice = db_one("SELECT * FROM sales_invoices WHERE id = ? AND status = 'posted'", [$invoiceId]);
            if (!$invoice) { flash('error', __('Select a posted invoice.')); redirect('sales/returns/new'); }
            $productIds = $_POST['items']['product_id'] ?? [];
            $qtys = $_POST['items']['qty'] ?? [];
            $items = [];
            foreach ($productIds as $i => $pid) {
                $pid = (int)$pid; $q = (float)($qtys[$i] ?? 0);
                if (!$pid || $q <= 0) continue;
                $line = db_one('SELECT * FROM sales_invoice_items WHERE invoice_id = ? AND product_id = ?', [$invoiceId, $pid]);
                if (!$line) continue;
                // quantity already returned for this invoice/product
                $already = (float)db_val("SELECT COALESCE(SUM(ri.qty),0) FROM sales_return_items ri JOIN sales_returns r ON r.id = ri.return_id WHERE r.sales_invoice_id = ? AND ri.product_id = ? AND r.status = 'posted'", [$invoiceId, $pid]);
                $maxReturn = (float)$line['qty'] - $already;
                if ($q > $maxReturn + 1e-6) {
                    flash('error', __('Return quantity exceeds remaining eligible quantity.'));
                    redirect('sales/returns/new', ['invoice_id' => $rawRef]);
                }
                $items[] = ['product_id' => $pid, 'qty' => $q,
                    'unit_price' => (float)$line['unit_price'],
                    'line_total' => round($q * (float)$line['unit_price'], 2),
                    'cost_price' => (float)$line['cost_price']];
            }
            if (!$items) { flash('error', __('Nothing to return (quantities exceed invoiced/returned amounts).')); redirect('sales/returns/new'); }
            try {
                Database::transaction(function () use ($invoice, $items, $invoiceId) {
                    $returnId = db_insert('sales_returns', ['return_no' => 'TMP-' . bin2hex(random_bytes(6)), 'sales_invoice_id' => $invoiceId, 'customer_id' => !empty($invoice['customer_id']) ? (int)$invoice['customer_id'] : null, 'date' => inp('date', today()), 'reason' => inp('reason'), 'total' => 0, 'status' => 'posted', 'created_by' => $_SESSION['user_id'] ?? null, 'created_at' => now_local()]);
                    foreach ($items as $it) db_insert('sales_return_items', ['return_id' => $returnId, 'product_id' => $it['product_id'], 'qty' => $it['qty'], 'unit_price' => $it['unit_price'], 'line_total' => $it['line_total'], 'cost_price' => $it['cost_price']]);
                    Posting::postSalesReturn($returnId);
                });
                flash('success', __('Sales return posted — stock restocked and journal created.'));
                redirect('sales/invoices');
            } catch (Throwable $e) { flash('error', __('Return failed: ') . $e->getMessage()); redirect('sales/returns/new'); }
        }
        $rawRef = trim((string)inp('invoice_id'));
        $isSmIssue = str_starts_with($rawRef, 'sm:');
        $invoice = null;
        $items = [];
        if ($isSmIssue) {
            $issueId = (int)substr($rawRef, 3);
            $invoice = $issueId > 0 ? db_one("SELECT i.*, s.name AS salesman_name, s.code AS salesman_code FROM salesman_issues i JOIN salesmen s ON s.id = i.salesman_id WHERE i.id = ? AND i.issue_type = 'credit_issue' AND i.status = 'posted'", [$issueId]) : null;
            if ($invoice) {
                $invoice['ref_value'] = 'sm:' . $issueId;
                $invoice['invoice_no'] = $invoice['issue_no'];
                $invoice['customer'] = $invoice['salesman_code'] . ' — ' . $invoice['salesman_name'];
                $invoice['is_salesman_issue'] = true;
                $items = db_all("SELECT ii.product_id, p.sku, p.name, u.short AS unit,
                        COALESCE(SUM(ii.paid_qty),0) AS paid_qty,
                        COALESCE(SUM(ii.bonus_qty),0) AS bonus_qty,
                        COALESCE(SUM(ii.qty),0) AS qty,
                        MAX(ii.issue_rate) AS issue_rate,
                        COALESCE((SELECT SUM(sii.qty) FROM salesman_issue_items sii JOIN salesman_issues ri ON ri.id = sii.issue_id WHERE ri.related_issue_id = ? AND ri.issue_type = 'salesman_return' AND ri.status <> 'reversed' AND sii.product_id = ii.product_id), 0) AS returned_qty
                    FROM salesman_issue_items ii
                    JOIN products p ON p.id = ii.product_id
                    LEFT JOIN units u ON u.id = p.unit_id
                    WHERE ii.issue_id = ?
                    GROUP BY ii.product_id, p.sku, p.name, u.short", [$issueId, $issueId]);
            }
        } elseif ($rawRef !== '') {
            $invoiceId = str_starts_with($rawRef, 'inv:') ? (int)substr($rawRef, 4) : (int)$rawRef;
            $invoice = $invoiceId ? db_one("SELECT i.*, COALESCE(c.name, COALESCE(s.name, 'Walk-in')) AS customer FROM sales_invoices i LEFT JOIN customers c ON c.id = i.customer_id LEFT JOIN salesmen s ON s.id = i.salesman_id WHERE i.id = ? AND i.status = 'posted'", [$invoiceId]) : null;
            if ($invoice) {
                $invoice['ref_value'] = 'inv:' . $invoiceId;
                $invoice['is_salesman_issue'] = false;
                $items = db_all("SELECT ii.*, p.sku, p.name, u.short AS unit, ii.unit_price AS issue_rate,
                    (SELECT COALESCE(SUM(ri.qty),0) FROM sales_return_items ri JOIN sales_returns r ON r.id = ri.return_id WHERE r.sales_invoice_id = ? AND ri.product_id = ii.product_id AND r.status='posted') AS returned_qty
                    FROM sales_invoice_items ii JOIN products p ON p.id = ii.product_id LEFT JOIN units u ON u.id = p.unit_id WHERE ii.invoice_id = ?", [$invoiceId, $invoiceId]);
            }
        }
        $smIssuesList = db_all("SELECT CONCAT('sm:', i.id) AS ref_id, i.issue_no AS invoice_no, i.date, CONCAT(s.code, ' — ', s.name) AS party_name, i.total_payable AS total, 'Salesman Issue' AS src_label
            FROM salesman_issues i
            JOIN salesmen s ON s.id = i.salesman_id
            WHERE i.issue_type = 'credit_issue' AND i.status = 'posted'
            ORDER BY i.id DESC LIMIT 200");
        $custInvoicesList = db_all("SELECT CONCAT('inv:', i.id) AS ref_id, i.invoice_no, i.date, COALESCE(c.name, COALESCE(s.name, 'Walk-in')) AS party_name, i.total, 'Sales Invoice' AS src_label
            FROM sales_invoices i
            LEFT JOIN customers c ON c.id = i.customer_id
            LEFT JOIN salesmen s ON s.id = i.salesman_id
            WHERE i.status = 'posted'
            ORDER BY i.id DESC LIMIT 200");
        $invoices = array_merge($smIssuesList, $custInvoicesList);
        usort($invoices, fn($a, $b) => strcmp((string)$b['date'], (string)$a['date']));
        view('sales/return_new', ['invoice' => $invoice, 'items' => $items, 'invoices' => $invoices, 'title' => 'New Sales Return']);
    }

    public static function returnReverse(): void {
        require_post(); csrf_verify();
        try {
            Posting::reverseSalesReturn(intv(inp('id')), inp('reason', 'Manual reversal'));
            flash('success', __('Return reversed.'));
        } catch (Throwable $e) { flash('error', $e->getMessage()); }
        redirect('sales/invoices');
    }

    /* ============ helpers ============ */
    private static function customerOptions(): array {
        if (is_salesman_only()) {
            $my = (int)(my_salesman_id() ?: 0);
            return db_all("SELECT c.id, c.code, c.name, c.credit_limit FROM customers c WHERE c.is_active = 1 AND (c.salesman_id = ? OR c.id IN (SELECT customer_id FROM salesman_customers WHERE salesman_id = ?)) ORDER BY c.name", [$my, $my]);
        }
        return db_all('SELECT id, code, name, credit_limit FROM customers WHERE is_active = 1 ORDER BY name');
    }
}


