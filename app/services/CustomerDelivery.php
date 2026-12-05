<?php
/**
 * Customer, Shop, Retailer & Salesman-Wise Delivery and 2-Stage Collection Service.
 * Reuses existing `customers`, `salesman_customers`, `salesman_collections`,
 * `salesman_payments`, `salesman_issues`, `sales_invoices`, `Inventory`, and `Accounting`.
 */
final class CustomerDelivery {
    private static bool $schemaChecked = false;

    /** Safely ensure new columns & tables exist on both SQLite and MySQL. */
    public static function ensureSchema(): void {
        if (self::$schemaChecked) return;
        self::$schemaChecked = true;
        $driver = Database::driver();

        // Add missing columns safely
        self::addColIfMissing('customers', 'contact_person', 'VARCHAR(120) NULL');
        self::addColIfMissing('customers', 'customer_type', "VARCHAR(30) NOT NULL DEFAULT 'shop'");
        self::addColIfMissing('customers', 'notes', 'TEXT NULL');
        self::addColIfMissing('salesman_issues', 'customer_id', 'INT NULL');
        self::addColIfMissing('salesman_issues', 'area', 'VARCHAR(100) NULL');
        self::addColIfMissing('salesman_issues', 'area_id', 'INT NULL');
        self::addColIfMissing('salesman_issues', 'payment_status', "VARCHAR(12) NOT NULL DEFAULT 'unpaid'");
        self::addColIfMissing('salesman_issues', 'sales_invoice_id', 'INT NULL');
        self::addColIfMissing('sales_invoices', 'salesman_issue_id', 'INT NULL');
        self::addColIfMissing('sales_invoices', 'paid_amount', 'DECIMAL(18,2) NOT NULL DEFAULT 0');
        self::addColIfMissing('sales_invoices', 'balance_amount', 'DECIMAL(18,2) NOT NULL DEFAULT 0');
        self::addColIfMissing('salesman_payments', 'collected_by_salesman_id', 'INT NULL');
        self::addColIfMissing('salesman_payment_allocations', 'sales_invoice_id', 'INT NULL');
        self::addColIfMissing('salesman_expenses', 'sales_invoice_id', 'INT NULL');
        self::addColIfMissing('salesman_return_customer_credits', 'sales_invoice_id', 'INT NULL');
        self::addColIfMissing('salesman_collections', 'delivery_id', 'INT NULL');
        self::addColIfMissing('salesman_collections', 'payment_method', "VARCHAR(10) NOT NULL DEFAULT 'cash'");
        self::addColIfMissing('salesman_collections', 'remitted_amount', 'DECIMAL(18,2) NOT NULL DEFAULT 0');

        if ($driver === 'sqlite') {
            db()->exec("CREATE TABLE IF NOT EXISTS customer_deliveries (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                delivery_no VARCHAR(40) NOT NULL UNIQUE,
                customer_id INT NOT NULL,
                salesman_id INT NOT NULL,
                salesman_issue_id INT NULL,
                sales_invoice_id INT NULL,
                date DATE NOT NULL,
                total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                amount_received DECIMAL(18,2) NOT NULL DEFAULT 0,
                notes VARCHAR(255) NULL,
                idem_key VARCHAR(80) NULL UNIQUE,
                status VARCHAR(12) NOT NULL DEFAULT 'posted',
                stock_deducted INTEGER NOT NULL DEFAULT 1,
                reported_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            db()->exec("CREATE TABLE IF NOT EXISTS customer_delivery_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                delivery_id INT NOT NULL,
                product_id INT NOT NULL,
                qty DECIMAL(18,3) NOT NULL,
                rate DECIMAL(18,2) NOT NULL,
                line_total DECIMAL(18,2) NOT NULL,
                CONSTRAINT fk_cdi_del FOREIGN KEY (delivery_id) REFERENCES customer_deliveries(id) ON DELETE CASCADE
            )");
            db()->exec("CREATE TABLE IF NOT EXISTS salesman_collection_remittances (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_id INT NOT NULL,
                collection_id INT NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                cash_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                bank_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            db()->exec("CREATE TABLE IF NOT EXISTS salesman_return_customer_credits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                return_id INT NOT NULL,
                customer_id INT NULL,
                salesman_id INT NOT NULL,
                related_issue_id INT NULL,
                sales_invoice_id INT NULL,
                date DATE NOT NULL,
                qty DECIMAL(18,3) NOT NULL DEFAULT 0,
                rate DECIMAL(18,2) NOT NULL DEFAULT 0,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                balance_after DECIMAL(18,2) NOT NULL DEFAULT 0,
                notes VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (return_id)
            )");
        } else {
            db()->exec("CREATE TABLE IF NOT EXISTS customer_deliveries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                delivery_no VARCHAR(40) NOT NULL UNIQUE,
                customer_id INT NOT NULL,
                salesman_id INT NOT NULL,
                salesman_issue_id INT NULL,
                sales_invoice_id INT NULL,
                date DATE NOT NULL,
                total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                amount_received DECIMAL(18,2) NOT NULL DEFAULT 0,
                notes VARCHAR(255) NULL,
                idem_key VARCHAR(80) NULL UNIQUE,
                status VARCHAR(12) NOT NULL DEFAULT 'posted',
                stock_deducted TINYINT(1) NOT NULL DEFAULT 1,
                reported_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_cd_cust (customer_id),
                INDEX idx_cd_sm (salesman_id),
                INDEX idx_cd_date (date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            db()->exec("CREATE TABLE IF NOT EXISTS customer_delivery_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                delivery_id INT NOT NULL,
                product_id INT NOT NULL,
                qty DECIMAL(18,3) NOT NULL,
                rate DECIMAL(18,2) NOT NULL,
                line_total DECIMAL(18,2) NOT NULL,
                CONSTRAINT fk_cdi_del FOREIGN KEY (delivery_id) REFERENCES customer_deliveries(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            db()->exec("CREATE TABLE IF NOT EXISTS salesman_collection_remittances (
                id INT AUTO_INCREMENT PRIMARY KEY,
                payment_id INT NOT NULL,
                collection_id INT NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                cash_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                bank_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_scr_pay (payment_id),
                INDEX idx_scr_col (collection_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            db()->exec("CREATE TABLE IF NOT EXISTS salesman_return_customer_credits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                return_id INT NOT NULL,
                customer_id INT NULL,
                salesman_id INT NOT NULL,
                related_issue_id INT NULL,
                sales_invoice_id INT NULL,
                date DATE NOT NULL,
                qty DECIMAL(18,3) NOT NULL DEFAULT 0,
                rate DECIMAL(18,2) NOT NULL DEFAULT 0,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                balance_after DECIMAL(18,2) NOT NULL DEFAULT 0,
                notes VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_src_return (return_id),
                KEY idx_src_customer (customer_id),
                KEY idx_src_issue (related_issue_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    }

    /**
     * One goods issue = one Sales Invoice. The issue remains the operational record
     * (van stock / collections / returns) while this mirrored invoice is the document
     * shown under Sales Invoices. Both share the same invoice number.
     */
    public static function createInvoiceMirror(int $issueId): int {
        self::ensureSchema();
        $issue = db_one('SELECT * FROM salesman_issues WHERE id = ?', [$issueId]);
        if (!$issue || Posting::issueType((string)$issue['issue_type']) !== 'credit_issue') return 0;
        $linked = (int)($issue['sales_invoice_id'] ?? 0);
        if ($linked > 0 && db_val('SELECT 1 FROM sales_invoices WHERE id = ?', [$linked])) {
            self::syncInvoiceBalances($linked);
            return $linked;
        }
        $existing = (int)db_val('SELECT id FROM sales_invoices WHERE invoice_no = ?', [$issue['issue_no']]);
        if ($existing > 0) {
            db_exec('UPDATE salesman_issues SET sales_invoice_id = ? WHERE id = ?', [$existing, $issueId]);
            db_exec('UPDATE sales_invoices SET salesman_issue_id = ? WHERE id = ? AND salesman_issue_id IS NULL', [$issueId, $existing]);
            db_exec('UPDATE customer_deliveries SET sales_invoice_id = ? WHERE salesman_issue_id = ?', [$existing, $issueId]);
            self::syncInvoiceBalances($existing);
            return $existing;
        }

        $items = db_all('SELECT * FROM salesman_issue_items WHERE issue_id = ? ORDER BY id', [$issueId]);
        $total = 0.0; $costTotal = 0.0;
        foreach ($items as $it) {
            $total = round($total + (float)$it['line_payable'], 2);
            $costTotal = round($costTotal + (float)$it['unit_cost'] * (float)$it['qty'], 2);
        }
        if ($total <= 0 && (float)$issue['total_payable'] > 0) $total = round((float)$issue['total_payable'], 2);

        $invoiceId = db_insert('sales_invoices', [
            'invoice_no' => (string)$issue['issue_no'],
            'customer_id' => !empty($issue['customer_id']) ? (int)$issue['customer_id'] : null,
            'salesman_id' => (int)$issue['salesman_id'],
            'warehouse_id' => (int)$issue['from_warehouse_id'],
            'date' => (string)$issue['date'],
            'due_date' => null,
            'payment_type' => 'credit',
            'cash_account_id' => null,
            'subtotal' => $total,
            'discount' => 0,
            'tax' => 0,
            'total' => $total,
            'cost_total' => $costTotal,
            'authorized_by' => null,
            'bonus_scheme' => $issue['bonus_scheme'] ?? null,
            'status' => ((string)$issue['status'] === 'reversed' ? 'reversed' : 'posted'),
            'journal_entry_id' => !empty($issue['journal_entry_id']) ? (int)$issue['journal_entry_id'] : null,
            'salesman_issue_id' => $issueId,
            'paid_amount' => 0,
            'balance_amount' => $total,
            'created_by' => (int)($issue['created_by'] ?? 0) ?: null,
            'created_at' => $issue['created_at'] ?: now_local(),
        ]);

        foreach ($items as $it) {
            $paid = round((float)$it['paid_qty'], 3);
            $bonus = round((float)$it['bonus_qty'], 3);
            $rate = round((float)$it['issue_rate'], 2);
            $unitCost = round((float)$it['unit_cost'], 4);
            if ($paid > 0) {
                db_insert('sales_invoice_items', [
                    'invoice_id' => $invoiceId, 'product_id' => (int)$it['product_id'], 'qty' => $paid,
                    'unit_price' => $rate, 'discount' => 0, 
                    'line_total' => round((float)$it['line_payable'], 2), 'net_before_tax' => round((float)$it['line_payable'], 2),
                    'cost_price' => $unitCost, 'cost_total' => round($unitCost * $paid, 2), 'is_bonus' => 0,
                ]);
            }
            if ($bonus > 0) {
                db_insert('sales_invoice_items', [
                    'invoice_id' => $invoiceId, 'product_id' => (int)$it['product_id'], 'qty' => $bonus,
                    'unit_price' => 0, 'discount' => 0, 
                    'line_total' => 0, 'net_before_tax' => 0,
                    'cost_price' => $unitCost, 'cost_total' => round($unitCost * $bonus, 2), 'is_bonus' => 1,
                ]);
            }
        }

        db_exec('UPDATE salesman_issues SET sales_invoice_id = ? WHERE id = ?', [$invoiceId, $issueId]);
        db_exec('UPDATE customer_deliveries SET sales_invoice_id = ? WHERE salesman_issue_id = ?', [$invoiceId, $issueId]);
        self::syncInvoiceBalances($invoiceId);
        audit('create', 'sales_invoices', $invoiceId, 'Goods Issue ' . $issue['issue_no'] . ' mirrored as a credit Sales Invoice');
        return $invoiceId;
    }

    /** Reverse direction: an ordinary credit Sales Invoice also appears in the salesman account. */
    public static function mirrorInvoiceAsIssue(int $invoiceId): int {
        self::ensureSchema();
        $inv = db_one('SELECT * FROM sales_invoices WHERE id = ?', [$invoiceId]);
        if (!$inv || $inv['payment_type'] !== 'credit' || $inv['status'] === 'reversed') return 0;
        $linked = (int)($inv['salesman_issue_id'] ?? 0);
        if ($linked > 0 && db_val('SELECT 1 FROM salesman_issues WHERE id = ?', [$linked])) return $linked;
        $existing = (int)db_val('SELECT id FROM salesman_issues WHERE issue_no = ?', [$inv['invoice_no']]);
        if ($existing > 0) {
            db_exec('UPDATE sales_invoices SET salesman_issue_id = ? WHERE id = ?', [$existing, $invoiceId]);
            db_exec('UPDATE salesman_issues SET sales_invoice_id = ? WHERE id = ?', [$invoiceId, $existing]);
            self::syncInvoiceBalances($invoiceId);
            return $existing;
        }
        $customerId = (int)($inv['customer_id'] ?? 0);
        $customer = $customerId > 0 ? db_one('SELECT name, area FROM customers WHERE id = ?', [$customerId]) : null;
        $issueId = db_insert('salesman_issues', [
            'issue_no' => (string)$inv['invoice_no'],
            'salesman_id' => (int)($inv['salesman_id'] ?? 0) ?: 0,
            'from_warehouse_id' => (int)$inv['warehouse_id'],
            'date' => (string)$inv['date'],
            'status' => ((string)$inv['status'] === 'posted' ? 'posted' : 'pending_approval'),
            'issue_type' => 'credit_issue',
            'total_payable' => (float)$inv['total'],
            'total_bonus_cost' => 0,
            'journal_entry_id' => !empty($inv['journal_entry_id']) ? (int)$inv['journal_entry_id'] : null,
            'bonus_scheme' => $inv['bonus_scheme'] ?? null,
            'notes' => 'Sales Invoice ' . $inv['invoice_no'],
            'related_issue_id' => null,
            'sales_invoice_id' => $invoiceId,
            'customer_id' => $customerId ?: null,
            'area' => $customer['area'] ?? null,
            'payment_status' => 'unpaid',
            'created_by' => (int)($inv['created_by'] ?? 0) ?: null,
            'created_at' => $inv['created_at'] ?: now_local(),
        ]);
        foreach (db_all('SELECT * FROM sales_invoice_items WHERE invoice_id = ? ORDER BY id', [$invoiceId]) as $it) {
            $isBonus = (int)$it['is_bonus'] === 1;
            db_insert('salesman_issue_items', [
                'issue_id' => $issueId, 'product_id' => (int)$it['product_id'],
                'paid_qty' => $isBonus ? 0 : (float)$it['qty'],
                'bonus_qty' => $isBonus ? (float)$it['qty'] : 0,
                'qty' => (float)$it['qty'],
                'unit_cost' => (float)$it['cost_price'],
                'issue_rate' => $isBonus ? 0 : (float)$it['unit_price'],
                'line_payable' => (float)$it['line_total'],
                'bonus_cost' => $isBonus ? (float)$it['cost_total'] : 0,
            ]);
        }
        db_exec('UPDATE sales_invoices SET salesman_issue_id = ? WHERE id = ?', [$issueId, $invoiceId]);
        if ($customerId > 0) self::linkSalesmanCustomer((int)$inv['salesman_id'], $customerId);
        self::syncInvoiceBalances($invoiceId);
        return $issueId;
    }

    /** Recompute paid / balance on the Sales Invoice from all posted source documents. */
    public static function syncInvoiceBalances(int $invoiceId): void {
        self::ensureSchema();
        $inv = db_one('SELECT id, total FROM sales_invoices WHERE id = ?', [$invoiceId]);
        if (!$inv) return;
        $paid = (float)db_val("SELECT COALESCE(SUM(a.amount),0)
            FROM salesman_payment_allocations a
            JOIN salesman_payments p ON p.id = a.payment_id
            LEFT JOIN salesman_issues si ON si.id = a.issue_id
            WHERE (a.sales_invoice_id = ? OR si.sales_invoice_id = ?) AND p.status = 'posted'", [$invoiceId, $invoiceId]);
        $returns = (float)db_val("SELECT COALESCE(SUM(src.amount),0)
            FROM salesman_return_customer_credits src
            LEFT JOIN salesman_issues si ON si.id = src.related_issue_id
            WHERE (src.sales_invoice_id = ? OR si.sales_invoice_id = ?)", [$invoiceId, $invoiceId]);
        $expenses = (float)db_val("SELECT COALESCE(SUM(e.amount),0)
            FROM salesman_expenses e
            LEFT JOIN salesman_issues si ON si.id = e.salesman_issue_id
            WHERE (e.sales_invoice_id = ? OR si.sales_invoice_id = ?) AND e.status = 'posted'", [$invoiceId, $invoiceId]);
        $balance = round((float)$inv['total'] - $paid - $returns - $expenses, 2);
        db_exec('UPDATE sales_invoices SET paid_amount = ?, balance_amount = ? WHERE id = ?',
            [round($paid, 2), max(0, $balance), $invoiceId]);
    }

    /** Move an invoice (and its operational records) to another salesman without changing its number. */
    public static function reassignInvoiceSalesman(int $invoiceId, int $newSalesmanId, int $userId): void {
        self::ensureSchema();
        $inv = db_one('SELECT * FROM sales_invoices WHERE id = ?', [$invoiceId]);
        if (!$inv) throw new RuntimeException(__('Invoice not found.'));
        $oldId = (int)($inv['salesman_id'] ?? 0);
        if ($oldId === $newSalesmanId) return;
        $sm = db_one('SELECT id, name FROM salesmen WHERE id = ? AND is_active = 1 AND COALESCE(is_archived,0) = 0', [$newSalesmanId]);
        if (!$sm) throw new RuntimeException(__('Select an active salesman.'));
        Database::transaction(function () use ($invoiceId, $newSalesmanId, $oldId, $sm, $userId, $inv) {
            db_exec('UPDATE sales_invoices SET salesman_id = ? WHERE id = ?', [$newSalesmanId, $invoiceId]);
            db_exec('UPDATE salesman_issues SET salesman_id = ? WHERE sales_invoice_id = ?', [$newSalesmanId, $invoiceId]);
            db_exec('UPDATE customer_deliveries SET salesman_id = ? WHERE sales_invoice_id = ?', [$newSalesmanId, $invoiceId]);
            // Keep prior collections attached to this same invoice under the new account;
            // collected_by_salesman_id still records who actually handed over the money.
            $allocRows = db_all("SELECT DISTINCT payment_id FROM salesman_payment_allocations
                WHERE sales_invoice_id = ? OR issue_id IN (SELECT id FROM salesman_issues WHERE sales_invoice_id = ?)", [$invoiceId, $invoiceId]);
            db_exec("UPDATE salesman_payment_allocations
                SET salesman_id = ?, sales_invoice_id = COALESCE(sales_invoice_id, ?)
                WHERE sales_invoice_id = ? OR issue_id IN (SELECT id FROM salesman_issues WHERE sales_invoice_id = ?)",
                [$newSalesmanId, $invoiceId, $invoiceId, $invoiceId]);
            $paymentIds = array_values(array_unique(array_map('intval', array_column($allocRows, 'payment_id'))));
            if ($paymentIds) {
                $ph = implode(',', array_fill(0, count($paymentIds), '?'));
                db_exec("UPDATE salesman_payments SET salesman_id = ? WHERE id IN ($ph)", array_merge([$newSalesmanId], $paymentIds));
            }
            if (!empty($inv['customer_id'])) self::linkSalesmanCustomer($newSalesmanId, (int)$inv['customer_id']);
            $balance = (float)db_val('SELECT balance_amount FROM sales_invoices WHERE id = ?', [$invoiceId]);
            if ($balance > 0) {
                if ($oldId > 0) {
                    $oldBal = (float)db_val('SELECT COALESCE(SUM(debit)-SUM(credit),0) FROM salesman_ledger WHERE salesman_id = ?', [$oldId]);
                    db_insert('salesman_ledger', [
                        'salesman_id' => $oldId, 'date' => today(), 'doc_type' => 'adjustment', 'doc_id' => -$invoiceId,
                        'doc_no' => 'REASSIGN-' . $invoiceId, 'debit' => 0, 'credit' => $balance,
                        'balance' => round($oldBal - $balance, 2),
                        'notes' => 'Invoice ' . $inv['invoice_no'] . ' reassigned to ' . $sm['name'],
                        'created_by' => $userId ?: null, 'created_at' => now_local(),
                    ]);
                }
                $newBal = (float)db_val('SELECT COALESCE(SUM(debit)-SUM(credit),0) FROM salesman_ledger WHERE salesman_id = ?', [$newSalesmanId]);
                db_insert('salesman_ledger', [
                    'salesman_id' => $newSalesmanId, 'date' => today(), 'doc_type' => 'adjustment', 'doc_id' => $invoiceId,
                    'doc_no' => 'REASSIGN-' . $invoiceId, 'debit' => $balance, 'credit' => 0,
                    'balance' => round($newBal + $balance, 2),
                    'notes' => 'Invoice ' . $inv['invoice_no'] . ' reassigned from salesman #' . $oldId,
                    'created_by' => $userId ?: null, 'created_at' => now_local(),
                ]);
            }
            audit('edit', 'sales_invoices', $invoiceId, 'Salesman changed from #' . $oldId . ' to ' . $sm['name'] . ' (' . $newSalesmanId . ')');
        });
    }

    private static function addColIfMissing(string $table, string $col, string $def): void {
        try {
            if (Database::driver() === 'sqlite') {
                $cols = db_all("PRAGMA table_info($table)");
                foreach ($cols as $c) {
                    if (strcasecmp($c['name'] ?? '', $col) === 0) return;
                }
                db()->exec("ALTER TABLE $table ADD COLUMN $col $def");
            } else {
                $exists = db_val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?", [$table, $col]);
                if ((int)$exists > 0) return;
                db()->exec("ALTER TABLE $table ADD COLUMN $col $def");
            }
        } catch (Throwable $e) {
            // Ignore if already exists
        }
    }

    /** Generate next unique Customer ID (e.g. CUST-0001). */
    public static function nextCustomerCode(): string {
        self::ensureSchema();
        $maxId = (int)db_val('SELECT COALESCE(MAX(id), 0) FROM customers');
        $n = $maxId + 1;
        do {
            $code = 'CUST-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (db_val('SELECT 1 FROM customers WHERE code = ?', [$code]));
        return $code;
    }

    /** Generate next unique Delivery No (e.g. DEL-0001). */
    public static function nextDeliveryNo(): string {
        self::ensureSchema();
        $maxId = (int)db_val('SELECT COALESCE(MAX(id), 0) FROM customer_deliveries');
        $n = $maxId + 1;
        do {
            $no = 'DEL-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (db_val('SELECT 1 FROM customer_deliveries WHERE delivery_no = ?', [$no]));
        return $no;
    }

    /** Create or update a Customer / Shop / Retailer profile. */
    public static function saveCustomer(array $data, ?int $id = null): int {
        self::ensureSchema();
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') throw new InvalidArgumentException(__('Customer / Shop Name is required.'));

        $type = in_array($data['customer_type'] ?? 'shop', ['shop', 'retailer', 'large_shop', 'other'], true)
            ? (string)$data['customer_type'] : 'shop';
        $salesmanId = !empty($data['salesman_id']) ? (int)$data['salesman_id'] : null;
        $provinceId = !empty($data['province_id']) ? (int)$data['province_id'] : null;
        $opening = round((float)($data['opening_balance'] ?? 0), 2);
        $isActive = isset($data['is_active']) ? ((int)$data['is_active'] ? 1 : 0) : 1;

        $row = [
            'name' => $name,
            'contact_person' => trim((string)($data['contact_person'] ?? '')) ?: null,
            'phone' => trim((string)($data['phone'] ?? '')) ?: null,
            'province_id' => $provinceId,
            'city' => trim((string)($data['city'] ?? '')) ?: null,
            'area' => trim((string)($data['area'] ?? '')) ?: null,
            'address' => trim((string)($data['address'] ?? '')) ?: null,
            'salesman_id' => $salesmanId,
            'customer_type' => $type,
            'opening_balance' => $opening,
            'is_active' => $isActive,
            'notes' => trim((string)($data['notes'] ?? '')) ?: null,
        ];

        if ($id) {
            $sets = [];
            $vals = [];
            foreach ($row as $k => $v) { $sets[] = "$k = ?"; $vals[] = $v; }
            $vals[] = $id;
            db_exec('UPDATE customers SET ' . implode(', ', $sets) . ' WHERE id = ?', $vals);
            if ($salesmanId) {
                self::linkSalesmanCustomer($salesmanId, $id);
            }
            audit('update', 'customers', $id, 'Customer updated: ' . $name);
            return $id;
        }

        $code = trim((string)($data['code'] ?? ''));
        if ($code === '' || db_val('SELECT 1 FROM customers WHERE code = ?', [$code])) {
            $code = self::nextCustomerCode();
        }
        $row['code'] = $code;
        $row['opening_type'] = 'debit';
        $row['created_at'] = now_local();
        $newId = db_insert('customers', $row);
        if ($salesmanId) {
            self::linkSalesmanCustomer($salesmanId, $newId);
        }
        audit('create', 'customers', $newId, 'Customer created: ' . $code . ' — ' . $name);
        return $newId;
    }

    public static function linkSalesmanCustomer(int $salesmanId, int $customerId): void {
        if ($salesmanId <= 0 || $customerId <= 0) return;
        try {
            $exists = db_val('SELECT 1 FROM salesman_customers WHERE salesman_id = ? AND customer_id = ?', [$salesmanId, $customerId]);
            if (!$exists) {
                db_insert('salesman_customers', ['salesman_id' => $salesmanId, 'customer_id' => $customerId]);
            }
        } catch (Throwable $e) {}
    }

    /**
     * Record a customer-wise goods delivery.
     * - When $deductFromVanStock is true (direct delivery from salesman van), deducts Packets from salesman's van warehouse ONCE.
     * - When $deductFromVanStock is false (already deducted via sales_invoice / salesman_issue), links without double-deducting.
     * - Prevents duplicates via $idemKey and optional existing invoice/issue check.
     */
    public static function recordDelivery(array $data, int $userId, bool $deductFromVanStock = true): int {
        self::ensureSchema();
        $customerId = (int)($data['customer_id'] ?? 0);
        $salesmanId = (int)($data['salesman_id'] ?? 0);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($data['date'] ?? '')) ? (string)$data['date'] : today();
        $issueId = !empty($data['salesman_issue_id']) ? (int)$data['salesman_issue_id'] : null;
        $invoiceId = !empty($data['sales_invoice_id']) ? (int)$data['sales_invoice_id'] : null;
        $notes = trim((string)($data['notes'] ?? '')) ?: null;
        $idem = trim((string)($data['idem_key'] ?? ''));

        if ($customerId <= 0) throw new InvalidArgumentException(__('Select a customer / shop.'));
        if ($salesmanId <= 0) throw new InvalidArgumentException(__('Select a salesman.'));

        // Prevent duplicate delivery for the same invoice/issue or idem_key
        if ($idem !== '') {
            $dup = db_val('SELECT id FROM customer_deliveries WHERE idem_key = ?', [$idem]);
            if ($dup) return (int)$dup;
        }
        if ($invoiceId) {
            $dupInv = db_val("SELECT id FROM customer_deliveries WHERE sales_invoice_id = ? AND status = 'posted'", [$invoiceId]);
            if ($dupInv) return (int)$dupInv;
        }
        if ($issueId) {
            $dupIss = db_val("SELECT id FROM customer_deliveries WHERE salesman_issue_id = ? AND status = 'posted'", [$issueId]);
            if ($dupIss) return (int)$dupIss;
        }

        $rawItems = $data['items'] ?? [];
        $items = [];
        $totalAmount = 0.0;
        foreach ($rawItems as $it) {
            $pid = (int)($it['product_id'] ?? 0);
            $qty = round((float)($it['qty'] ?? 0), 3);
            $rate = round((float)($it['rate'] ?? ($it['price'] ?? 0)), 2);
            if ($pid <= 0 || $qty <= 0) continue;
            if ($rate < 0) $rate = 0.0;
            $lineTotal = round($qty * $rate, 2);
            $totalAmount = round($totalAmount + $lineTotal, 2);
            $items[] = [
                'product_id' => $pid,
                'qty' => $qty,
                'rate' => $rate,
                'line_total' => $lineTotal,
            ];
        }
        if (!$items) throw new InvalidArgumentException(__('Add at least one product with quantity > 0.'));

        $sm = db_one('SELECT * FROM salesmen WHERE id = ?', [$salesmanId]);
        if (!$sm) throw new RuntimeException(__('Salesman not found.'));
        $vanWh = (int)($sm['warehouse_id'] ?? 0);
        if ($deductFromVanStock && $vanWh <= 0) {
            throw new RuntimeException(__('Salesman has no van stock warehouse assigned.'));
        }

        return Database::transaction(function () use ($customerId, $salesmanId, $issueId, $invoiceId, $date, $totalAmount, $notes, $idem, $deductFromVanStock, $vanWh, $items, $userId) {
            $deliveryNo = self::nextDeliveryNo();
            $deliveryId = db_insert('customer_deliveries', [
                'delivery_no' => $deliveryNo,
                'customer_id' => $customerId,
                'salesman_id' => $salesmanId,
                'salesman_issue_id' => $issueId,
                'sales_invoice_id' => $invoiceId,
                'date' => $date,
                'total_amount' => $totalAmount,
                'amount_received' => 0,
                'notes' => $notes,
                'idem_key' => $idem !== '' ? $idem : ('DEL-' . bin2hex(random_bytes(10))),
                'status' => 'posted',
                'stock_deducted' => $deductFromVanStock ? 1 : 0,
                'reported_by' => $userId ?: null,
                'created_at' => now_local(),
            ]);

            foreach ($items as $it) {
                if ($deductFromVanStock) {
                    $avail = (float)db_val('SELECT COALESCE(qty,0) FROM stock_balances WHERE product_id = ? AND warehouse_id = ?', [$it['product_id'], $vanWh]);
                    if ($it['qty'] > $avail + 1e-9) {
                        $pname = db_val('SELECT name FROM products WHERE id = ?', [$it['product_id']]) ?: ('#' . $it['product_id']);
                        throw new RuntimeException(sprintf(__('Insufficient van stock for %s — available %s Packets, requested %s Packets.'), $pname, number_format($avail, 3), number_format($it['qty'], 3)));
                    }
                    Inventory::issue($it['product_id'], $vanWh, $it['qty'], 'customer_delivery', 'customer_delivery', $deliveryId, null, null, 'Delivered to customer #' . $customerId . ' (' . $deliveryNo . ')');
                }
                db_insert('customer_delivery_items', [
                    'delivery_id' => $deliveryId,
                    'product_id' => $it['product_id'],
                    'qty' => $it['qty'],
                    'rate' => $it['rate'],
                    'line_total' => $it['line_total'],
                ]);
            }

            self::linkSalesmanCustomer($salesmanId, $customerId);
            audit('create', 'customer_deliveries', $deliveryId, "Delivery $deliveryNo to customer #$customerId by salesman #$salesmanId, total Rs " . number_format($totalAmount, 2));
            return $deliveryId;
        });
    }

    /**
     * Stage A — Record collection from customer by salesman (NO company cash/bank GL until Stage B remittance).
     */
    public static function recordCustomerCollection(array $data, int $userId): int {
        self::ensureSchema();
        $salesmanId = (int)($data['salesman_id'] ?? 0);
        $customerId = (int)($data['customer_id'] ?? 0);
        $deliveryId = !empty($data['delivery_id']) ? (int)$data['delivery_id'] : null;
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($data['date'] ?? '')) ? (string)$data['date'] : today();
        $amount = round((float)($data['amount'] ?? 0), 2);
        $method = strtolower(trim((string)($data['payment_method'] ?? 'cash')));
        if (!in_array($method, ['cash', 'bank'], true)) $method = 'cash';
        $accountId = !empty($data['account_id']) ? (int)$data['account_id'] : null;
        $reference = trim((string)($data['reference'] ?? '')) ?: null;
        $notes = trim((string)($data['notes'] ?? '')) ?: null;
        $contactName = trim((string)($data['contact_name'] ?? '')) ?: null;
        $idem = trim((string)($data['idem_key'] ?? ''));

        if ($salesmanId <= 0) throw new InvalidArgumentException(__('Select a salesman.'));
        if ($customerId <= 0 && !$contactName) throw new InvalidArgumentException(__('Select a customer / shop.'));
        if ($amount <= 0) throw new InvalidArgumentException(__('Amount received must be greater than zero.'));
        if ($method === 'bank' && !$accountId) throw new InvalidArgumentException(__('Select a Bank Account when payment method is Bank.'));

        if ($idem !== '' && idempotency_seen('customer_collection', $idem, $userId)) {
            throw new RuntimeException(__('Duplicate collection submission blocked.'));
        }

        $cash = $method === 'cash' ? $amount : 0.0;
        $bank = $method === 'bank' ? $amount : 0.0;

        return Database::transaction(function () use ($salesmanId, $customerId, $deliveryId, $date, $amount, $cash, $bank, $method, $accountId, $reference, $notes, $contactName, $userId) {
            $collectionNo = 'SC-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
            $colId = db_insert('salesman_collections', [
                'collection_no' => $collectionNo,
                'salesman_id' => $salesmanId,
                'customer_id' => $customerId > 0 ? $customerId : null,
                'delivery_id' => $deliveryId,
                'contact_name' => $contactName,
                'date' => $date,
                'amount' => $amount,
                'cash_amount' => $cash,
                'bank_amount' => $bank,
                'payment_method' => $method,
                'account_id' => $method === 'bank' ? $accountId : null,
                'reference' => $reference,
                'notes' => $notes,
                'remitted_amount' => 0,
                'created_by' => $userId ?: null,
                'created_at' => now_local(),
            ]);

            if ($deliveryId) {
                db_exec('UPDATE customer_deliveries SET amount_received = amount_received + ? WHERE id = ?', [$amount, $deliveryId]);
            }
            if ($customerId > 0) {
                self::linkSalesmanCustomer($salesmanId, $customerId);
            }
            audit('create', 'salesman_collections', $colId, "Stage A collection $collectionNo: Rs " . number_format($amount, 2) . " ($method) by salesman #$salesmanId from customer #$customerId");
            return $colId;
        });
    }

    /**
     * Stage B — Salesman submits collected money to company (Cash-in-Hand / Bank Account).
     * Updates company cash/bank balance ONCE via Accounting::postEntry and links to Stage A collections.
     */
    public static function remitToCompany(array $data, int $userId): int {
        self::ensureSchema();
        $salesmanId = (int)($data['salesman_id'] ?? 0);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($data['date'] ?? '')) ? (string)$data['date'] : today();
        $cash = round((float)($data['cash_amount'] ?? 0), 2);
        $bank = round((float)($data['bank_amount'] ?? 0), 2);
        $total = round($cash + $bank, 2);
        $cashAcct = !empty($data['cash_account_id']) ? (int)$data['cash_account_id'] : null;
        $bankAcct = !empty($data['bank_account_id']) ? (int)$data['bank_account_id'] : null;
        $bankRef = trim((string)($data['bank_reference'] ?? '')) ?: null;
        $notes = trim((string)($data['notes'] ?? '')) ?: null;
        $idem = trim((string)($data['idem_key'] ?? ''));
        $selectedColIds = array_values(array_filter(array_map('intval', (array)($data['collection_ids'] ?? []))));

        if ($salesmanId <= 0) throw new InvalidArgumentException(__('Select a salesman.'));
        if ($total <= 0) throw new InvalidArgumentException(__('Submitted amount must be greater than zero.'));
        if ($cash > 0) {
            if (!$cashAcct) $cashAcct = (int)db_val("SELECT id FROM cash_bank_accounts WHERE is_active = 1 AND type = 'cash' ORDER BY id LIMIT 1");
            if (!$cashAcct) throw new InvalidArgumentException(__('Select a Cash-in-Hand account.'));
        }
        if ($bank > 0 && !$bankAcct) {
            throw new InvalidArgumentException(__('Select a Bank Account for bank submission.'));
        }
        if ($idem !== '') {
            $dup = db_val('SELECT id FROM salesman_payments WHERE idem_key = ?', [$idem]);
            if ($dup) return (int)$dup;
        }

        $sm = db_one('SELECT * FROM salesmen WHERE id = ?', [$salesmanId]);
        if (!$sm) throw new RuntimeException(__('Salesman not found.'));

        // Check how much unremitted collection is held by this salesman
        $heldStats = self::salesmanCollectionHoldings($salesmanId);
        if ($total > $heldStats['held_total'] + 0.01) {
            throw new RuntimeException(sprintf(__('Amount (Rs %s) exceeds unsubmitted collection held by salesman (Rs %s).'), number_format($total, 2), number_format($heldStats['held_total'], 2)));
        }

        $method = ($cash > 0 && $bank > 0) ? 'split' : ($bank > 0 ? 'bank' : 'cash');

        return Database::transaction(function () use ($sm, $salesmanId, $date, $total, $cash, $bank, $cashAcct, $bankAcct, $bankRef, $notes, $method, $idem, $selectedColIds, $userId) {
            $pid = db_insert('salesman_payments', [
                'salesman_id' => $salesmanId,
                'date' => $date,
                'total_amount' => $total,
                'cash_amount' => $cash,
                'bank_amount' => $bank,
                'cash_account_id' => $cash > 0 ? $cashAcct : null,
                'bank_account_id' => $bank > 0 ? $bankAcct : null,
                'bank_reference' => $bankRef,
                'payment_method' => $method,
                'notes' => $notes ?: 'Customer collection remittance to company',
                'received_by' => $userId ?: null,
                'idem_key' => $idem !== '' ? $idem : ('REM-' . bin2hex(random_bytes(10))),
                'status' => 'posted',
                'created_by' => $userId ?: null,
                'created_at' => now_local(),
            ]);

            // Post exactly once to company Cash / Bank GL
            $lines = [];
            if ($cash > 0) $lines[] = ['account' => Posting::accountGl($cashAcct), 'debit' => $cash, 'memo' => 'Collection remittance cash — ' . $sm['name']];
            if ($bank > 0) $lines[] = ['account' => Posting::accountGl($bankAcct), 'debit' => $bank, 'memo' => 'Collection remittance bank — ' . $sm['name']];
            $lines[] = ['account' => 'AR', 'credit' => $total, 'memo' => 'Customer collections remitted — ' . $sm['name']];

            $journalId = Accounting::postEntry($lines, [
                'date' => $date,
                'voucher_type' => 'CR',
                'reference_type' => 'salesman_remittance',
                'reference_id' => $pid,
                'memo' => 'Salesman collection remittance — ' . $sm['name'],
                'idem_key' => 'salesman_remittance:' . $pid,
            ]);
            $entryNo = db_val('SELECT entry_no FROM journal_entries WHERE id = ?', [$journalId]);
            db_exec('UPDATE salesman_payments SET journal_entry_id = ?, receipt_no = ? WHERE id = ?', [$journalId, $entryNo, $pid]);

            // Link to original customer collections (selected first, or FIFO)
            $whereCol = 'salesman_id = ? AND amount > COALESCE(remitted_amount, 0)';
            $params = [$salesmanId];
            if ($selectedColIds) {
                $placeholders = implode(',', array_fill(0, count($selectedColIds), '?'));
                $whereCol .= " AND id IN ($placeholders)";
                $params = array_merge($params, $selectedColIds);
            }
            $pendingCols = db_all("SELECT * FROM salesman_collections WHERE $whereCol ORDER BY date ASC, id ASC", $params);
            $remCash = $cash;
            $remBank = $bank;
            foreach ($pendingCols as $col) {
                $avail = round((float)$col['amount'] - (float)($col['remitted_amount'] ?? 0), 2);
                if ($avail <= 0 || ($remCash + $remBank) <= 0.009) break;
                $takeCash = min($remCash, $avail);
                $takeBank = min($remBank, round($avail - $takeCash, 2));
                $takeTotal = round($takeCash + $takeBank, 2);
                if ($takeTotal <= 0) continue;
                db_exec('UPDATE salesman_collections SET remitted_amount = COALESCE(remitted_amount, 0) + ? WHERE id = ?', [$takeTotal, (int)$col['id']]);
                db_insert('salesman_collection_remittances', [
                    'payment_id' => $pid,
                    'collection_id' => (int)$col['id'],
                    'amount' => $takeTotal,
                    'cash_amount' => $takeCash,
                    'bank_amount' => $takeBank,
                    'created_at' => now_local(),
                ]);
                $remCash = round($remCash - $takeCash, 2);
                $remBank = round($remBank - $takeBank, 2);
            }

            audit('remit', 'salesman_payments', $pid, "Stage B remittance $entryNo: Rs " . number_format($total, 2) . " (Cash $cash / Bank $bank) by salesman #$salesmanId");
            return $pid;
        });
    }

    /** Compute Stage A collected vs Stage B remitted vs currently held by salesman. */
    public static function salesmanCollectionHoldings(int $salesmanId): array {
        self::ensureSchema();
        $col = db_one("SELECT COALESCE(SUM(amount),0) AS total_collected,
                              COALESCE(SUM(cash_amount),0) AS cash_collected,
                              COALESCE(SUM(bank_amount),0) AS bank_collected,
                              COALESCE(SUM(remitted_amount),0) AS remitted_from_cols
                         FROM salesman_collections WHERE salesman_id = ?", [$salesmanId]);
        $rem = db_one("SELECT COALESCE(SUM(r.amount),0) AS total_remitted,
                              COALESCE(SUM(r.cash_amount),0) AS cash_remitted,
                              COALESCE(SUM(r.bank_amount),0) AS bank_remitted
                         FROM salesman_collection_remittances r
                         JOIN salesman_payments sp ON sp.id = r.payment_id
                        WHERE sp.salesman_id = ? AND sp.status = 'posted'", [$salesmanId]);

        $totalCollected = round((float)($col['total_collected'] ?? 0), 2);
        $cashCollected  = round((float)($col['cash_collected'] ?? 0), 2);
        $bankCollected  = round((float)($col['bank_collected'] ?? 0), 2);
        $totalRemitted  = round((float)($rem['total_remitted'] ?? 0), 2);
        $cashRemitted   = round((float)($rem['cash_remitted'] ?? 0), 2);
        $bankRemitted   = round((float)($rem['bank_remitted'] ?? 0), 2);

        return [
            'total_collected' => $totalCollected,
            'cash_collected'  => $cashCollected,
            'bank_collected'  => $bankCollected,
            'total_remitted'  => $totalRemitted,
            'cash_remitted'   => $cashRemitted,
            'bank_remitted'   => $bankRemitted,
            'held_total'      => round(max(0, $totalCollected - $totalRemitted), 2),
            'held_cash'       => round(max(0, $cashCollected - $cashRemitted), 2),
            'held_bank'       => round(max(0, $bankCollected - $bankRemitted), 2),
        ];
    }

    /** Complete Customer Ledger + Outstanding Balance. */
    public static function customerLedger(int $customerId, array $filters = []): array {
        self::ensureSchema();
        $cust = db_one('SELECT * FROM customers WHERE id = ?', [$customerId]);
        if (!$cust) return [];

        $from = !empty($filters['from']) ? (string)$filters['from'] : '';
        $to   = !empty($filters['to']) ? (string)$filters['to'] : '';
        $smId = !empty($filters['salesman_id']) ? (int)$filters['salesman_id'] : 0;
        $prodId = !empty($filters['product_id']) ? (int)$filters['product_id'] : 0;
        $method = !empty($filters['payment_method']) ? (string)$filters['payment_method'] : '';

        $opening = round((float)($cust['opening_balance'] ?? 0), 2);
        if (($cust['opening_type'] ?? 'debit') === 'credit') $opening = -$opening;

        // Deliveries
        $dWhere = ["cd.customer_id = ?", "cd.status = 'posted'"];
        $dParams = [$customerId];
        if ($from !== '') { $dWhere[] = "cd.date >= ?"; $dParams[] = $from; }
        if ($to !== '') { $dWhere[] = "cd.date <= ?"; $dParams[] = $to; }
        if ($smId > 0) { $dWhere[] = "cd.salesman_id = ?"; $dParams[] = $smId; }
        if ($prodId > 0) { $dWhere[] = "EXISTS (SELECT 1 FROM customer_delivery_items cdi WHERE cdi.delivery_id = cd.id AND cdi.product_id = ?)"; $dParams[] = $prodId; }

        $deliveries = db_all("SELECT cd.*, s.name AS salesman_name, s.code AS salesman_code,
                                     si.issue_no AS issue_ref, inv.invoice_no AS invoice_ref,
                                     u.username AS reported_by_name
                                FROM customer_deliveries cd
                                LEFT JOIN salesmen s ON s.id = cd.salesman_id
                                LEFT JOIN salesman_issues si ON si.id = cd.salesman_issue_id
                                LEFT JOIN sales_invoices inv ON inv.id = cd.sales_invoice_id
                                LEFT JOIN users u ON u.id = cd.reported_by
                               WHERE " . implode(' AND ', $dWhere) . "
                               ORDER BY cd.date ASC, cd.id ASC", $dParams);

        foreach ($deliveries as &$d) {
            $d['items'] = db_all("SELECT cdi.*, p.name AS product_name, p.sku AS product_sku
                                    FROM customer_delivery_items cdi
                                    JOIN products p ON p.id = cdi.product_id
                                   WHERE cdi.delivery_id = ?", [(int)$d['id']]);
        }
        unset($d);

        // Collections
        $cWhere = ["sc.customer_id = ?"];
        $cParams = [$customerId];
        if ($from !== '') { $cWhere[] = "sc.date >= ?"; $cParams[] = $from; }
        if ($to !== '') { $cWhere[] = "sc.date <= ?"; $cParams[] = $to; }
        if ($smId > 0) { $cWhere[] = "sc.salesman_id = ?"; $cParams[] = $smId; }
        if ($method !== '' && in_array($method, ['cash', 'bank'], true)) {
            $cWhere[] = $method === 'cash' ? "sc.cash_amount > 0" : "sc.bank_amount > 0";
        }
        $collections = db_all("SELECT sc.*, s.name AS salesman_name, ca.name AS account_name, cd.delivery_no
                                 FROM salesman_collections sc
                                 LEFT JOIN salesmen s ON s.id = sc.salesman_id
                                 LEFT JOIN cash_bank_accounts ca ON ca.id = sc.account_id
                                 LEFT JOIN customer_deliveries cd ON cd.id = sc.delivery_id
                                WHERE " . implode(' AND ', $cWhere) . "
                                ORDER BY sc.date ASC, sc.id ASC", $cParams);

        // Returns / approved credits linked to this customer
        $returns = db_all("SELECT sr.* FROM sales_returns sr WHERE sr.customer_id = ? AND sr.status = 'posted' ORDER BY sr.date ASC, sr.id ASC", [$customerId]);

        // Goods returned by a salesman against an invoice delivered to this customer.
        // These credit the customer ledger without touching any cash/bank collection record.
        $srWhere = ["src.customer_id = ?"];
        $srParams = [$customerId];
        if ($from !== '') { $srWhere[] = "src.date >= ?"; $srParams[] = $from; }
        if ($to !== '') { $srWhere[] = "src.date <= ?"; $srParams[] = $to; }
        if ($smId > 0) { $srWhere[] = "src.salesman_id = ?"; $srParams[] = $smId; }
        $salesmanReturns = db_all("SELECT src.*, si.issue_no AS invoice_no, s.name AS salesman_name
            FROM salesman_return_customer_credits src
            LEFT JOIN salesman_issues si ON si.id = src.related_issue_id
            LEFT JOIN salesmen s ON s.id = src.salesman_id
            WHERE " . implode(' AND ', $srWhere) . "
            ORDER BY src.date ASC, src.id ASC", $srParams);

        $events = [];
        foreach ($deliveries as $d) {
            $prodSummary = implode(', ', array_map(fn($it) => $it['product_name'] . ' (' . qty($it['qty']) . ' Pkt @ Rs ' . number_format((float)$it['rate'], 2) . ')', $d['items']));
            $events[] = [
                'date' => $d['date'],
                'sort_id' => 'D-' . str_pad((string)$d['id'], 8, '0', STR_PAD_LEFT),
                'type' => 'delivery',
                'ref' => $d['delivery_no'] . ($d['invoice_ref'] ? ' / ' . $d['invoice_ref'] : ($d['issue_ref'] ? ' / ' . $d['issue_ref'] : '')),
                'salesman' => $d['salesman_name'] ?? '—',
                'details' => $prodSummary ?: ($d['notes'] ?: 'Goods Delivered'),
                'debit' => round((float)$d['total_amount'], 2),
                'credit' => 0.0,
            ];
        }
        foreach ($collections as $c) {
            $events[] = [
                'date' => $c['date'],
                'sort_id' => 'C-' . str_pad((string)$c['id'], 8, '0', STR_PAD_LEFT),
                'type' => 'collection',
                'ref' => $c['collection_no'] . ($c['delivery_no'] ? ' (' . $c['delivery_no'] . ')' : ''),
                'salesman' => $c['salesman_name'] ?? '—',
                'details' => strtoupper($c['payment_method'] ?? ($c['bank_amount'] > 0 ? 'bank' : 'cash')) . ($c['account_name'] ? ' — ' . $c['account_name'] : '') . ($c['reference'] ? ' · Ref: ' . $c['reference'] : ''),
                'debit' => 0.0,
                'credit' => round((float)$c['amount'], 2),
            ];
        }
        foreach ($returns as $r) {
            $events[] = [
                'date' => $r['date'],
                'sort_id' => 'R-' . str_pad((string)$r['id'], 8, '0', STR_PAD_LEFT),
                'type' => 'return',
                'ref' => $r['return_no'] ?? ('RET-' . $r['id']),
                'salesman' => '—',
                'details' => 'Sales Return / Credit' . (!empty($r['notes']) ? ' — ' . $r['notes'] : ''),
                'debit' => 0.0,
                'credit' => round((float)$r['total'], 2),
            ];
        }
        foreach ($salesmanReturns as $r) {
            $events[] = [
                'date' => $r['date'],
                'sort_id' => 'SR-' . str_pad((string)$r['id'], 8, '0', STR_PAD_LEFT),
                'type' => 'return',
                'ref' => 'SRT #' . (int)$r['return_id'] . (!empty($r['invoice_no']) ? ' / ' . $r['invoice_no'] : ''),
                'salesman' => $r['salesman_name'] ?? '—',
                'details' => sprintf('Salesman goods return — %s Pkt @ Rs %s', qty($r['qty']), number_format((float)$r['rate'], 2))
                    . (!empty($r['notes']) ? ' — ' . $r['notes'] : ''),
                'debit' => 0.0,
                'credit' => round((float)$r['amount'], 2),
                'balance_after' => round((float)$r['balance_after'], 2),
                'invoice_no' => $r['invoice_no'] ?? '',
            ];
        }
        usort($events, fn($a, $b) => strcmp($a['date'], $b['date']) ?: strcmp($a['sort_id'], $b['sort_id']));

        $running = $opening;
        foreach ($events as &$ev) {
            $running = round($running + $ev['debit'] - $ev['credit'], 2);
            $ev['balance'] = $running;
        }
        unset($ev);

        $deliveredTotal = round(array_sum(array_column($deliveries, 'total_amount')), 2);
        $collectedTotal = round(array_sum(array_column($collections, 'amount')), 2);
        $returnsTotal   = round(array_sum(array_column($returns, 'total')) + array_sum(array_column($salesmanReturns, 'amount')), 2);

        return [
            'customer' => $cust,
            'opening_balance' => $opening,
            'delivered_total' => $deliveredTotal,
            'collected_total' => $collectedTotal,
            'returns_total'   => $returnsTotal,
            'remaining_balance' => round($opening + $deliveredTotal - $collectedTotal - $returnsTotal, 2),
            'deliveries' => $deliveries,
            'collections' => $collections,
            'returns' => $returns,
            'salesman_returns' => $salesmanReturns,
            'events' => $events,
        ];
    }

    /** Complete Customer Deliveries & Collection Summary inside a Salesman Profile. */
    public static function salesmanCustomerSummary(int $salesmanId, array $filters = []): array {
        self::ensureSchema();
        $from = !empty($filters['from']) ? (string)$filters['from'] : '';
        $to   = !empty($filters['to']) ? (string)$filters['to'] : '';

        // All customers assigned to or delivered by this salesman
        $customers = db_all("SELECT DISTINCT c.*
                               FROM customers c
                              WHERE c.is_archived = 0
                                AND (c.salesman_id = ?
                                     OR EXISTS (SELECT 1 FROM salesman_customers sc WHERE sc.customer_id = c.id AND sc.salesman_id = ?)
                                     OR EXISTS (SELECT 1 FROM customer_deliveries cd WHERE cd.customer_id = c.id AND cd.salesman_id = ?))
                              ORDER BY c.name", [$salesmanId, $salesmanId, $salesmanId]);

        $totalDeliveredPackets = 0.0;
        $totalDeliveredValue = 0.0;
        $totalCustomerOutstanding = 0.0;
        $customerRows = [];

        foreach ($customers as $c) {
            $cid = (int)$c['id'];
            $delStats = db_one("SELECT COALESCE(SUM(cd.total_amount),0) AS val,
                                       MAX(cd.date) AS last_date,
                                       COALESCE((SELECT SUM(cdi.qty) FROM customer_delivery_items cdi JOIN customer_deliveries d2 ON d2.id = cdi.delivery_id WHERE d2.customer_id = ? AND d2.salesman_id = ? AND d2.status = 'posted'), 0) AS pkts
                                  FROM customer_deliveries cd
                                 WHERE cd.customer_id = ? AND cd.salesman_id = ? AND cd.status = 'posted'", [$cid, $salesmanId, $cid, $salesmanId]);
            $colVal = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM salesman_collections WHERE customer_id = ? AND salesman_id = ?", [$cid, $salesmanId]);
            $prodBreakdown = db_all("SELECT p.name, p.sku, COALESCE(SUM(cdi.qty),0) AS qty
                                       FROM customer_delivery_items cdi
                                       JOIN customer_deliveries cd ON cd.id = cdi.delivery_id
                                       JOIN products p ON p.id = cdi.product_id
                                      WHERE cd.customer_id = ? AND cd.salesman_id = ? AND cd.status = 'posted'
                                      GROUP BY p.id, p.name, p.sku
                                      ORDER BY p.name", [$cid, $salesmanId]);

            $val = round((float)($delStats['val'] ?? 0), 2);
            $pkts = round((float)($delStats['pkts'] ?? 0), 3);
            $col = round($colVal, 2);
            // Overall customer balance (opening + all deliveries - all collections - returns)
            $fullLedger = self::customerLedger($cid);
            $rem = (float)($fullLedger['remaining_balance'] ?? 0);

            $totalDeliveredPackets = round($totalDeliveredPackets + $pkts, 3);
            $totalDeliveredValue = round($totalDeliveredValue + $val, 2);
            $totalCustomerOutstanding = round($totalCustomerOutstanding + max(0, $rem), 2);

            $customerRows[] = [
                'customer' => $c,
                'packets' => $pkts,
                'delivered_value' => $val,
                'collected_amount' => $col,
                'remaining_due' => $rem,
                'last_delivery_date' => $delStats['last_date'] ?? null,
                'products' => $prodBreakdown,
            ];
        }

        // Delivery history for this salesman
        $dWhere = ["cd.salesman_id = ?", "cd.status = 'posted'"];
        $dParams = [$salesmanId];
        if ($from !== '') { $dWhere[] = "cd.date >= ?"; $dParams[] = $from; }
        if ($to !== '') { $dWhere[] = "cd.date <= ?"; $dParams[] = $to; }
        $deliveryHistory = db_all("SELECT cd.*, c.name AS customer_name, c.code AS customer_code
                                     FROM customer_deliveries cd
                                     JOIN customers c ON c.id = cd.customer_id
                                    WHERE " . implode(' AND ', $dWhere) . "
                                    ORDER BY cd.date DESC, cd.id DESC LIMIT 100", $dParams);
        foreach ($deliveryHistory as &$dh) {
            $dh['items'] = db_all("SELECT cdi.*, p.name AS product_name FROM customer_delivery_items cdi JOIN products p ON p.id = cdi.product_id WHERE cdi.delivery_id = ?", [(int)$dh['id']]);
        }
        unset($dh);

        // Detailed customer-wise collection list
        $cWhere = ["sc.salesman_id = ?"];
        $cParams = [$salesmanId];
        if ($from !== '') { $cWhere[] = "sc.date >= ?"; $cParams[] = $from; }
        if ($to !== '') { $cWhere[] = "sc.date <= ?"; $cParams[] = $to; }
        $collectionList = db_all("SELECT sc.*, COALESCE(c.name, sc.contact_name) AS customer_name, c.code AS customer_code,
                                         s.name AS salesman_name, ca.name AS account_name, cd.delivery_no
                                    FROM salesman_collections sc
                                    LEFT JOIN customers c ON c.id = sc.customer_id
                                    LEFT JOIN salesmen s ON s.id = sc.salesman_id
                                    LEFT JOIN cash_bank_accounts ca ON ca.id = sc.account_id
                                    LEFT JOIN customer_deliveries cd ON cd.id = sc.delivery_id
                                   WHERE " . implode(' AND ', $cWhere) . "
                                   ORDER BY sc.date DESC, sc.id DESC LIMIT 100", $cParams);

        $holdings = self::salesmanCollectionHoldings($salesmanId);

        return [
            'customers' => $customerRows,
            'delivery_history' => $deliveryHistory,
            'collection_list' => $collectionList,
            'holdings' => $holdings,
            'totals' => [
                'delivered_packets' => $totalDeliveredPackets,
                'delivered_value' => $totalDeliveredValue,
                'total_collected' => $holdings['total_collected'],
                'cash_collected' => $holdings['cash_collected'],
                'bank_collected' => $holdings['bank_collected'],
                'total_submitted' => $holdings['total_remitted'],
                'held_cash' => $holdings['held_cash'],
                'held_bank' => $holdings['held_bank'],
                'held_total' => $holdings['held_total'],
                'customer_outstanding' => $totalCustomerOutstanding,
            ],
        ];
    }
}
