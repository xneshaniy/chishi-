<?php
/**
 * Opening Balances → existing ledgers (posting / preview / reversal).
 *
 * Design rules (kept deliberately narrow):
 *  - Nothing here creates a new module: it only reads the already-staged Opening
 *    Balance tables and writes into the EXISTING ledger architecture:
 *      · stock_balances + stock_movements   (Inventory engine)
 *      · journal_entries + journal_lines    (Accounting engine, voucher OB)
 *      · salesman_ledger                    (salesman statement)
 *  - One consolidated journal entry per opening date
 *      reference_type = OPENING_BALANCE, idem_key = "OPENING_BALANCE:{date}"
 *    so refresh / retry / offline sync can never double-post.
 *  - Goods held by a salesman are booked as INVENTORY (stock), never as a
 *    receivable, and never through a Goods Issue invoice.
 *  - Previously paid historical expenses are NOT posted (their cash effect is
 *    already inside the staged cash/bank opening balance).
 *  - The balancing figure is never invented: if staged capital does not explain
 *    assets − liabilities, posting is BLOCKED until it is explicitly authorized
 *    with a written reason (stored + audited), and then it is parked in the
 *      visible "Opening Unreconciled Difference" account (3990).
 */
final class OpeningPosting {

    public const REF = 'OPENING_BALANCE';
    const DIFF_ACCOUNT = '3990';       // Opening Unreconciled Difference (created on demand)
    const LOANS_RECV   = '1190';       // Loans Receivable (created on demand)
    const OTHER_ASSET  = '1240';       // Other Assets (created on demand)
    const OTHER_LIAB   = '2150';       // Other Liabilities (created on demand)

    /* ============ status ============ */

    /** Summary/status row for an opening date (may be null). */
    public static function statusRow(string $date): ?array {
        self::ensureSchema();
        $r = db_one("SELECT s.*, u1.full_name AS posted_by_name, u2.full_name AS reversed_by_name
                     FROM opening_balance_summary s
                     LEFT JOIN users u1 ON u1.id = s.posted_by
                     LEFT JOIN users u2 ON u2.id = s.reversed_by
                     WHERE s.opening_date = ? ORDER BY s.id DESC LIMIT 1", [$date]);
        return $r ?: null;
    }

    /** Complete posting, reversal, and replacement audit history for an opening date. */
    public static function history(string $date): array {
        $journals = db_all("SELECT e.id, e.entry_no, e.date, e.reference_type, e.reversal_of, e.status, e.memo,
                                   e.idem_key, e.posted_at, e.created_at, u.full_name AS actor,
                                   (SELECT COALESCE(SUM(l.debit),0) FROM journal_lines l WHERE l.entry_id = e.id) AS total_debit
                            FROM journal_entries e
                            LEFT JOIN users u ON u.id = COALESCE(e.posted_by, e.created_by)
                            WHERE (e.reference_type = ? AND e.date = ?)
                               OR e.reversal_of IN (SELECT id FROM journal_entries WHERE reference_type = ? AND date = ?)
                            ORDER BY e.id DESC", [self::REF, $date, self::REF, $date]);
        $audits = db_all("SELECT a.action, a.details, a.created_at, u.full_name AS actor
                          FROM audit_logs a
                          LEFT JOIN users u ON u.id = a.user_id
                          WHERE a.entity = 'opening_balance_summary' AND a.details LIKE ?
                          ORDER BY a.id DESC LIMIT 30", ['%' . $date . '%']);
        return ['journals' => $journals, 'audits' => $audits];
    }

    /**
     * Idempotent, additive migration: the posting columns are added on demand
     * (MySQL and SQLite). Never drops or rewrites existing data.
     * Must run OUTSIDE a transaction — MySQL DDL implicitly commits.
     */
    private static function ensureSchema(): void {
        static $done = false;
        if ($done) return;
        $done = true;

        $sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $existing = [];
        if ($sqlite) {
            foreach (db_all('PRAGMA table_info(opening_balance_summary)') as $c) $existing[] = (string)$c['name'];
        } else {
            foreach (db_all("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'opening_balance_summary'") as $c) $existing[] = (string)$c['c'];
        }
        if (!$existing) return; // table not created yet — nothing to add

        $cols = [
            'status'             => "VARCHAR(20) NOT NULL DEFAULT 'draft'",
            'journal_entry_id'   => 'INT NULL',
            'posting_ref'        => 'VARCHAR(60) NULL',
            'posted_at'          => 'DATETIME NULL',
            'posted_by'          => 'INT NULL',
            'authorized'         => 'TINYINT(1) NOT NULL DEFAULT 0',
            'auth_reason'        => 'VARCHAR(255) NULL',
            'reversal_entry_id'  => 'INT NULL',
            'reversed_at'        => 'DATETIME NULL',
            'reversal_reason'    => 'VARCHAR(255) NULL',
            'reversed_by'        => 'INT NULL',
        ];
        foreach ($cols as $name => $def) {
            if (in_array($name, $existing, true)) continue;
            try { db_exec("ALTER TABLE opening_balance_summary ADD COLUMN {$name} {$def}"); }
            catch (Throwable $e) { /* column added concurrently — ignore */ }
        }
    }

    public static function isPosted(string $date): bool {
        $r = self::statusRow($date);
        return $r && (($r['status'] ?? '') === 'posted');
    }

    /* ============ PREVIEW (read-only) ============ */

    /**
     * Build the full preview plan for an opening date.
     * @return array{date:string,rows:array,excluded:array,totals:array,errors:array,warnings:array,posted:bool}
     */
    public static function plan(string $date): array {
        self::ensureSchema();
        $rows = [];
        $excluded = [];
        $errors = [];
        $warnings = [];

        // 1. Fiscal period must exist and be open for the opening date.
        try {
            Accounting::periodFor($date);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }

        // 2. Legacy Settings→Opening entries (customer/supplier/cashbank) would
        //    double-count against this module.
        foreach (['supplier_opening' => __('Suppliers (Settings → Opening)'), 'cashbank_opening' => __('Cash & Bank (Settings → Opening)')] as $ref => $label) {
            $n = (int)db_val('SELECT COUNT(*) FROM journal_entries WHERE reference_type = ?', [$ref]);
            if ($n > 0) $errors[] = sprintf(__('Legacy opening entries already exist for %s (%d journal entries) — reverse them in the Journal first or they will be counted twice.'), $label, $n);
        }
        $custOpen = (int)db_val("SELECT COUNT(*) FROM journal_entries WHERE reference_type = 'customer_opening'");
        if ($custOpen > 0) $warnings[] = sprintf(__('Customer opening balances already posted from Settings (%d entries) — they are kept separate and are not double counted.'), $custOpen);

        // 3. Raw material opening stock → Inventory (stock_balances + movements)
        foreach (db_all('SELECT r.*, p.name AS pname FROM raw_material_opening_stocks r LEFT JOIN products p ON p.id = r.material_id WHERE r.opening_date = ? ORDER BY r.id', [$date]) as $r) {
            $wh = (int)$r['warehouse_id'];
            $whName = '';
            if ($wh > 0) $whName = (string)db_val('SELECT name FROM warehouses WHERE id = ?', [$wh]);
            if ($wh <= 0) $errors[] = sprintf(__('Raw material "%s" has no warehouse — choose one before posting.'), $r['pname'] ?? '#'.$r['material_id']);
            $qty = (float)$r['opening_quantity'];
            $val = (float)$r['total_value'];
            if ($qty < 0 || $val < 0) $errors[] = sprintf(__('Raw material "%s" has a negative opening quantity/value — correct it before posting.'), $r['pname'] ?? '#'.$r['material_id']);
            $ex = self::stockOf((int)$r['material_id'], $wh);
            $rows[] = [
                'category'  => __('Raw Material Opening Stock'),
                'entity'    => (string)($r['pname'] ?? '#'.$r['material_id']),
                'qty'       => $qty, 'unit' => (string)$r['unit'],
                'unit_cost' => (float)$r['unit_cost'],
                'value'     => $val,
                'debit'     => $val > 0 ? $val : 0.0, 'credit' => $val < 0 ? -$val : 0.0,
                'ledger'    => __('Inventory') . ' (1130) — ' . $whName,
                'existing'  => self::qtyStr($ex['qty']) . ' @ ' . money($ex['cost']),
                'proposed'  => self::qtyStr($ex['qty'] + $qty) . ' @ ' . money($ex['cost'] + $val),
                'side'      => 'asset',
                'account'   => ['key' => 'INVENTORY'],
                'supplier_id' => null,
                'stock'     => ['product_id' => (int)$r['material_id'], 'warehouse_id' => $wh, 'qty' => $qty, 'unit_cost' => $qty > 0 ? round($val / $qty, 4) : (float)$r['unit_cost'], 'label' => (string)($r['pname'] ?? '#'.$r['material_id'])],
            ];
        }

        // 4. Finished goods opening stock → Inventory (1 Bundle = 10 Packets)
        foreach (db_all('SELECT f.*, p.name AS pname FROM finished_goods_opening_stocks f LEFT JOIN products p ON p.id = f.product_id WHERE f.opening_date = ? ORDER BY f.id', [$date]) as $r) {
            $wh = (int)$r['warehouse_id'];
            $whName = '';
            if ($wh > 0) $whName = (string)db_val('SELECT name FROM warehouses WHERE id = ?', [$wh]);
            if ($wh <= 0) $errors[] = sprintf(__('Finished good "%s" has no warehouse — choose one before posting.'), $r['pname'] ?? '#'.$r['product_id']);
            $packets = ((float)$r['opening_bundles'] * 10) + (float)$r['opening_packets'];
            $unitCost = round(((float)$r['cost_per_bundle']) / 10, 4);
            $val = (float)$r['total_stock_value'];
            if ($packets < 0 || $val < 0) $errors[] = sprintf(__('Finished good "%s" has a negative opening quantity/value — correct it before posting.'), $r['pname'] ?? '#'.$r['product_id']);
            $ex = self::stockOf((int)$r['product_id'], $wh);
            $rows[] = [
                'category'  => __('Finished Goods Opening Stock'),
                'entity'    => (string)($r['pname'] ?? '#'.$r['product_id']),
                'qty'       => $packets, 'unit' => __('packets'),
                'unit_cost' => $unitCost,
                'value'     => $val,
                'debit'     => $val > 0 ? $val : 0.0, 'credit' => $val < 0 ? -$val : 0.0,
                'ledger'    => __('Inventory') . ' (1130) — ' . $whName,
                'existing'  => self::qtyStr($ex['qty']) . ' @ ' . money($ex['cost']),
                'proposed'  => self::qtyStr($ex['qty'] + $packets) . ' @ ' . money($ex['cost'] + $val),
                'side'      => 'asset',
                'account'   => ['key' => 'INVENTORY'],
                'supplier_id' => null,
                'stock'     => ['product_id' => (int)$r['product_id'], 'warehouse_id' => $wh, 'qty' => $packets, 'unit_cost' => $unitCost, 'label' => (string)($r['pname'] ?? '#'.$r['product_id'])],
            ];
        }

        // 5. Cash in hand / Bank / Owner-held company funds → GL of that cash/bank account
        foreach (db_all('SELECT c.*, a.name AS aname, a.type AS atype, a.opening_balance AS legacy_ob FROM cash_bank_opening_balances c LEFT JOIN cash_bank_accounts a ON a.id = c.account_id WHERE c.opening_date = ? ORDER BY c.id', [$date]) as $r) {
            $amt = (float)$r['opening_balance'];
            if (abs((float)($r['legacy_ob'] ?? 0)) >= 0.01 && abs($amt) >= 0.01) {
                $warnings[] = sprintf(__('Account "%s" also has a legacy opening balance of Rs %s in Cash & Bank Accounts — zero it out there to avoid double counting.'), (string)($r['aname'] ?? '#'.$r['account_id']), number_format((float)$r['legacy_ob'], 2));
            }
            $gl = null; $glLabel = __('missing cash/bank account');
            try {
                $gl = Posting::accountGl((int)$r['account_id']);
                $glLabel = (string)db_val('SELECT CONCAT(code, " — ", name) FROM chart_of_accounts WHERE id = ?', [$gl]);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
            $exBal = $gl ? self::glBalance($gl) : 0.0;
            $rows[] = [
                'category'  => ($r['balance_type'] === 'owner-held' ? __('Owner Funds / Company Cash') : ($r['balance_type'] === 'bank' ? __('Cash & Bank Opening Balances') : __('Cash & Bank Opening Balances'))),
                'entity'    => (string)($r['aname'] ?? '#'.$r['account_id']) . ' (' . $r['balance_type'] . ($r['atype'] && $r['balance_type']==='bank' ? ', '.$r['atype'] : '') . ')',
                'qty'       => 0.0, 'unit' => '',
                'unit_cost' => 0.0,
                'value'     => $amt,
                'debit'     => $amt > 0 ? $amt : 0.0, 'credit' => $amt < 0 ? -$amt : 0.0,
                'ledger'    => $glLabel,
                'existing'  => money($exBal),
                'proposed'  => money($exBal + $amt),
                'side'      => 'asset',
                'account'   => $gl ? ['id' => (int)$gl] : ['key' => $r['atype'] === 'bank' ? 'BANK' : 'CASH'],
                'supplier_id' => null,
                'stock'     => null,
            ];
        }

        // 6. Salesman opening accounts — stock held is stock (never a receivable);
        //    only the previous outstanding is a receivable + a statement opening row.
        $fgCostPerBundle = (float)db_val("SELECT COALESCE(AVG(NULLIF(cost_per_bundle,0)),0) FROM finished_goods_opening_stocks WHERE opening_date = ?", [$date]);
        foreach (db_all('SELECT s.*, m.name AS smname FROM salesman_opening_accounts s LEFT JOIN salesmen m ON m.id = s.salesman_id WHERE s.opening_date = ? ORDER BY s.id', [$date]) as $r) {
            $smName = (string)($r['smname'] ?? '#'.$r['salesman_id']);
            $heldQty = (float)$r['stock_currently_held'];
            $heldVal = round($heldQty * $fgCostPerBundle, 2);
            if ($heldQty != 0) {
                if ($fgCostPerBundle <= 0) $warnings[] = sprintf(__('%s holds opening stock but no finished-goods cost is staged — valued at Rs 0. Stage Finished Goods opening stock first for a correct valuation.'), $smName);
                $rows[] = [
                    'category'  => __('Salesman Opening Accounts') . ' — ' . __('stock held'),
                    'entity'    => $smName,
                    'qty'       => $heldQty, 'unit' => __('units held'),
                    'unit_cost' => 0.0,
                    'value'     => $heldVal,
                    'debit'     => $heldVal > 0 ? $heldVal : 0.0, 'credit' => $heldVal < 0 ? -$heldVal : 0.0,
                    'ledger'    => __('Inventory') . ' (1130) — ' . __('goods held by salesman'),
                    'existing'  => __('stock, not receivable'),
                    'proposed'  => __('stock, not receivable'),
                    'side'      => 'asset',
                    'account'   => ['key' => 'INVENTORY'],
                    'supplier_id' => null,
                    'stock'     => null,   // product mix unknown → journal value only, no Goods Issue invoice
                    'note'      => __('Goods held by a salesman are recorded as stock, never as sold receivables.'),
                ];
            }
            $recv = (float)$r['final_outstanding_balance'];
            if ($recv != 0) {
                $exL = (float)db_val('SELECT COALESCE(SUM(debit) - SUM(credit),0) FROM salesman_ledger WHERE salesman_id = ?', [(int)$r['salesman_id']]);
                $rows[] = [
                    'category'  => __('Salesman Opening Accounts') . ' — ' . __('receivable'),
                    'entity'    => $smName,
                    'qty'       => 0.0, 'unit' => '',
                    'unit_cost' => 0.0,
                    'value'     => $recv,
                    'debit'     => $recv > 0 ? $recv : 0.0, 'credit' => $recv < 0 ? -$recv : 0.0,
                    'ledger'    => __('Salesman Receivable') . ' (1180) + ' . __('statement opening row'),
                    'existing'  => money($exL),
                    'proposed'  => money($exL + $recv),
                    'side'      => 'asset',
                    'account'   => ['key' => 'SM_RECEIVABLE'],
                    'supplier_id' => null,
                    'stock'     => null,
                    'ledger_row' => ['salesman_id' => (int)$r['salesman_id'], 'amount' => $recv, 'staged_id' => (int)$r['id'], 'name' => $smName],
                ];
            }
        }

        // 7. Supplier payables / advances → Accounts Payable (with supplier_id)
        foreach (db_all('SELECT s.*, p.name AS supname FROM supplier_opening_balances s LEFT JOIN suppliers p ON p.id = s.supplier_id WHERE s.opening_date = ? ORDER BY s.id', [$date]) as $r) {
            $sup = (string)($r['supname'] ?? '#'.$r['supplier_id']);
            $payable = (float)$r['outstanding_payable'];
            $advance = (float)$r['advance_paid'];
            if ($payable != 0) {
                $ex = self::glBalance(self::keyId('AP'), (int)$r['supplier_id']);
                $rows[] = [
                    'category' => __('Supplier Opening Balances') . ' — ' . __('payable'),
                    'entity' => $sup, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                    'value' => $payable, 'debit' => 0.0, 'credit' => $payable,
                    'ledger' => __('Accounts Payable') . ' (2110)',
                    'existing' => money($ex), 'proposed' => money($ex - $payable),
                    'side' => 'liability',
                    'account' => ['key' => 'AP'], 'supplier_id' => (int)$r['supplier_id'], 'stock' => null,
                ];
            }
            if ($advance != 0) {
                $ex = self::glBalance(self::keyId('AP'), (int)$r['supplier_id']);
                $rows[] = [
                    'category' => __('Supplier Opening Balances') . ' — ' . __('advance paid'),
                    'entity' => $sup, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                    'value' => $advance, 'debit' => $advance, 'credit' => 0.0,
                    'ledger' => __('Accounts Payable') . ' (2110) ' . __('(advance, debit balance)'),
                    'existing' => money($ex), 'proposed' => money($ex + $advance),
                    'side' => 'asset',
                    'account' => ['key' => 'AP'], 'supplier_id' => (int)$r['supplier_id'], 'stock' => null,
                ];
            }
        }

        // 8. Employee advances / unpaid salaries
        foreach (db_all('SELECT e.*, p.name AS ename FROM employee_opening_balances e LEFT JOIN employees p ON p.id = e.employee_id WHERE e.opening_date = ? ORDER BY e.id', [$date]) as $r) {
            $empId = (int)$r['employee_id'];
            $emp = (string)($r['ename'] ?? '#'.$empId);
            $adv = (float)$r['outstanding_advance'];
            $salary = (float)$r['previous_unpaid_salary'];
            if ($adv != 0) {
                $exAdv = (float)db_val("SELECT COALESCE(SUM(amount - deducted),0) FROM employee_advances WHERE employee_id = ? AND status = 'disbursed'", [$empId]);
                $rows[] = [
                    'category' => __('Employee & Labour Opening Balances') . ' — ' . __('advance'),
                    'entity' => $emp, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                    'value' => $adv, 'debit' => $adv, 'credit' => 0.0,
                    'ledger' => __('Employee Advances') . ' (1160) + ' . __('Advance Ledger'),
                    'existing' => money($exAdv), 'proposed' => money($exAdv + $adv),
                    'side' => 'asset', 'account' => ['key' => 'EMP_ADV'], 'supplier_id' => null, 'stock' => null,
                    'emp_advance' => ['employee_id' => $empId, 'amount' => $adv],
                    'note' => __('Only the outstanding advance is posted — amounts already recovered are not deducted twice.'),
                ];
            }
            if ($salary != 0) {
                $exSal = (float)db_val("SELECT COALESCE(SUM(net_pay - amount_paid),0) FROM payroll WHERE employee_id = ? AND status IN ('posted','partial')", [$empId]);
                $rows[] = [
                    'category' => __('Employee & Labour Opening Balances') . ' — ' . __('unpaid salary'),
                    'entity' => $emp, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                    'value' => $salary, 'debit' => 0.0, 'credit' => $salary,
                    'ledger' => __('Salaries Payable') . ' (2130) + ' . __('Payroll Payable'),
                    'existing' => money($exSal), 'proposed' => money($exSal + $salary),
                    'side' => 'liability', 'account' => ['key' => 'SAL_PAYABLE'], 'supplier_id' => null, 'stock' => null,
                    'emp_salary' => ['employee_id' => $empId, 'amount' => $salary],
                ];
            }
        }

        // 9. Capital, loans, other assets & liabilities
        foreach (db_all('SELECT * FROM capital_loans_ledger WHERE opening_date = ? ORDER BY id', [$date]) as $r) {
            $amt = (float)$r['amount'];
            if ($amt == 0.0) continue;
            $desc = (string)$r['description'];
            switch ((string)$r['category']) {
                case 'owner_capital':
                    $rows[] = ['category' => __('Capital & Drawings') . ' — ' . __('capital'), 'entity' => $desc, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                        'value' => $amt, 'debit' => 0.0, 'credit' => $amt,
                        'ledger' => __('Owner Capital') . ' (3100)', 'existing' => money(self::glBalance(self::keyId('CAPITAL'))), 'proposed' => money(self::glBalance(self::keyId('CAPITAL')) + $amt),
                        'side' => 'equity', 'account' => ['key' => 'CAPITAL'], 'supplier_id' => null, 'stock' => null];
                    break;
                case 'owner_drawings':
                    $rows[] = ['category' => __('Capital & Drawings') . ' — ' . __('drawings'), 'entity' => $desc, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                        'value' => $amt, 'debit' => $amt, 'credit' => 0.0,
                        'ledger' => __('Owner Drawings') . ' (3200)', 'existing' => money(self::glBalance(self::keyId('DRAWINGS'))), 'proposed' => money(self::glBalance(self::keyId('DRAWINGS')) + $amt),
                        'side' => 'equity', 'account' => ['key' => 'DRAWINGS'], 'supplier_id' => null, 'stock' => null];
                    break;
                case 'loans_given':
                    $acc = self::accByCode(self::LOANS_RECV, __('Loans Receivable'), 'asset');
                    $rows[] = ['category' => __('Loans & Other Receivables'), 'entity' => $desc, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                        'value' => $amt, 'debit' => $amt, 'credit' => 0.0,
                        'ledger' => $acc['label'], 'existing' => $acc['id'] ? money(self::glBalance($acc['id'])) : money(0), 'proposed' => $acc['id'] ? money(self::glBalance($acc['id']) + $amt) : money($amt),
                        'side' => 'asset', 'account' => ['code' => self::LOANS_RECV, 'name' => __('Loans Receivable'), 'type' => 'asset'], 'supplier_id' => null, 'stock' => null];
                    break;
                case 'loans_taken':
                    $acc = self::accByCode('2210', __('Bank Loans'), 'liability');
                    $rows[] = ['category' => __('Loans & Other Receivables'), 'entity' => $desc, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                        'value' => $amt, 'debit' => 0.0, 'credit' => $amt,
                        'ledger' => $acc['label'], 'existing' => $acc['id'] ? money(self::glBalance($acc['id'])) : money(0), 'proposed' => $acc['id'] ? money(self::glBalance($acc['id']) - $amt) : money(-$amt),
                        'side' => 'liability', 'account' => ['code' => '2210', 'name' => __('Bank Loans'), 'type' => 'liability'], 'supplier_id' => null, 'stock' => null];
                    break;
                default:
                    if ((int)$r['is_asset'] === 1) {
                        $code = self::assetAccountFor($desc);
                        $acc = self::accByCode($code[0], $code[1], 'asset');
                        $rows[] = ['category' => __('Other Assets & Liabilities') . ' — ' . __('asset'), 'entity' => $desc, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                            'value' => $amt, 'debit' => $amt, 'credit' => 0.0,
                            'ledger' => $acc['label'], 'existing' => $acc['id'] ? money(self::glBalance($acc['id'])) : money(0), 'proposed' => $acc['id'] ? money(self::glBalance($acc['id']) + $amt) : money($amt),
                            'side' => 'asset', 'account' => ['code' => $code[0], 'name' => $code[1], 'type' => 'asset'], 'supplier_id' => null, 'stock' => null];
                    } elseif ((int)$r['is_liability'] === 1) {
                        $code = self::liabilityAccountFor($desc);
                        $acc = self::accByCode($code[0], $code[1], 'liability');
                        $rows[] = ['category' => __('Other Assets & Liabilities') . ' — ' . __('liability'), 'entity' => $desc, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                            'value' => $amt, 'debit' => 0.0, 'credit' => $amt,
                            'ledger' => $acc['label'], 'existing' => $acc['id'] ? money(self::glBalance($acc['id'])) : money(0), 'proposed' => $acc['id'] ? money(self::glBalance($acc['id']) - $amt) : money(-$amt),
                            'side' => 'liability', 'account' => ['code' => $code[0], 'name' => $code[1], 'type' => 'liability'], 'supplier_id' => null, 'stock' => null];
                    }
                    break;
            }
        }

        // 10. Previous expenses — unpaid only (paid ones must not touch cash again)
        $stCheck = self::statusRow($date);
        $isCurrentlyPosted = $stCheck && (($stCheck['status'] ?? '') === 'posted');
        $expSql = $isCurrentlyPosted
            ? 'SELECT * FROM previous_expenses WHERE expense_date <= ? ORDER BY expense_date, id'
            : 'SELECT * FROM previous_expenses WHERE expense_date <= ? AND (payment_source <> \'none\' OR journal_posted = 0) ORDER BY expense_date, id';
        foreach (db_all($expSql, [$date]) as $r) {
            $amt = (float)$r['amount'];
            if ($amt <= 0) continue;
            $label = trim(($r['category'] !== '' ? $r['category'] : __('Other')) . ' — ' . (string)($r['description'] ?? ''));
            if ($r['payment_source'] === 'none') {
                $code = self::expenseAccountFor((string)$r['category'], (string)($r['description'] ?? ''));
                $acc = self::accByCode($code[0], $code[1], 'expense');
                $rows[] = ['category' => __('Previous Expenses') . ' — ' . __('unpaid'), 'entity' => $label, 'qty' => 0.0, 'unit' => '', 'unit_cost' => 0.0,
                    'value' => $amt, 'debit' => $amt, 'credit' => 0.0,
                    'ledger' => $acc['label'] . ' + ' . __('Accrued Expenses (2140)'),
                    'existing' => $acc['id'] ? money(self::glBalance($acc['id'])) : money(0),
                    'proposed' => $acc['id'] ? money(self::glBalance($acc['id']) + $amt) : money($amt),
                    'side' => 'liability', 'expense' => $amt,
                    'account' => ['code' => $code[0], 'name' => $code[1], 'type' => 'expense'], 'supplier_id' => null, 'stock' => null,
                    'note' => __('Unpaid historical expense — booked as expense with an accrued liability (no cash movement).')];
            } else {
                $excluded[] = ['label' => $label, 'amount' => $amt, 'date' => (string)$r['expense_date'],
                    'reason' => __('Already paid before the opening date — excluded so current Cash/Bank is not reduced again.')];
            }
        }

        // ============ totals / reconciliation ============
        $assets = 0.0; $liabilities = 0.0; $capital = 0.0; $drawings = 0.0;
        foreach ($rows as $r) {
            $v = (float)$r['value'];
            if ($r['side'] === 'asset') $assets += $v;
            elseif ($r['side'] === 'liability') $liabilities += $v;
            elseif ($r['side'] === 'equity') {
                $key = $r['account']['key'] ?? '';
                if ($key === 'DRAWINGS') $drawings += $v; else $capital += $v;
            }
        }
        $assets = round($assets, 2); $liabilities = round($liabilities, 2);
        $capital = round($capital, 2); $drawings = round($drawings, 2);
        $equity = round($capital - $drawings, 2);
        $difference = round($assets - $liabilities - $equity, 2);

        if (!$rows && !$excluded) $errors[] = __('Nothing is staged for this opening date — enter the opening records first.');

        // Reconciliation failures are shown as validation errors in the preview and
        // block posting unless the Owner explicitly authorizes them with a reason.
        $recon = [];
        if (abs($difference) >= 0.01 && $equity == 0.0 && $assets != 0.0) {
            $recon[] = sprintf(__('Owner capital is not staged: assets minus liabilities = Rs %s is unexplained. Enter the owner capital (and drawings) in Capital, Loans & Liabilities, or authorize the difference with a written reason.'), number_format($difference, 2));
        } elseif (abs($difference) >= 0.01) {
            $recon[] = sprintf(__('The balance sheet does not reconcile: assets Rs %s − liabilities Rs %s − equity Rs %s = Rs %s. Correct the staged figures or authorize the difference with a written reason.'), number_format($assets, 2), number_format($liabilities, 2), number_format($equity, 2), number_format($difference, 2));
        }

        $st = self::statusRow($date);
        return [
            'date' => $date,
            'rows' => $rows,
            'excluded' => $excluded,
            'totals' => ['assets' => $assets, 'liabilities' => $liabilities, 'capital' => $capital, 'drawings' => $drawings, 'equity' => $equity, 'difference' => $difference],
            'errors' => array_values(array_unique($errors)),
            'reconcile' => array_values(array_unique($recon)),
            'warnings' => array_values(array_unique($warnings)),
            'posted' => $st ? (($st['status'] ?? '') === 'posted') : false,
            'status' => $st,
            'history' => self::history($date),
        ];
    }

    /* ============ POST ============ */

    /**
     * Post one opening date into the existing ledgers (atomic + idempotent).
     * @param string $date opening date
     * @param bool   $authorize explicit authorization for a non-zero difference
     * @param string $reason written accounting reason (required with $authorize)
     */
    public static function post(string $date, bool $authorize, string $reason): array {
        $reason = trim($reason);
        if ($authorize && $reason === '') throw new RuntimeException(__('Explain the accounting treatment of the unreconciled difference.'));
        self::ensureSchema();   // DDL before the transaction (MySQL DDL commits implicitly)

        return Database::transaction(function () use ($date, $authorize, $reason) {
            // Lock the status row so a refresh / double submit / offline retry
            // can only run once.
            self::lockOpening($date);

            $st = self::statusRow($date);
            if ($st && ($st['status'] ?? '') === 'posted' && (int)($st['journal_entry_id'] ?? 0) > 0) {
                return ['status' => 'already_posted', 'entry_id' => (int)$st['journal_entry_id'], 'message' => __('Opening balances are already posted for this date.')];
            }

            $plan = self::plan($date);
            if ($plan['errors']) throw new RuntimeException(implode(' ', $plan['errors']));

            $diff = (float)$plan['totals']['difference'];
            $recon = $authorize ? [] : ($plan['reconcile'] ?? []);
            if ($recon) {
                throw new RuntimeException(sprintf(__('Posting blocked: unreconciled difference Rs %s. '), number_format($diff, 2)) . implode(' ', $recon));
            }
            if (abs($diff) >= 0.01 && !$authorize) {
                throw new RuntimeException(sprintf(__('Posting blocked: unreconciled difference Rs %s. Correct the staged figures or authorize the difference with a written reason.'), number_format($diff, 2)));
            }

            // ---- 1. Stock ledger (stock_balances + stock_movements) ----
            foreach ($plan['rows'] as $r) {
                if (empty($r['stock'])) continue;
                $s = $r['stock'];
                if ($s['warehouse_id'] <= 0 || $s['qty'] == 0) continue;
                if (self::stockAlreadyPosted($s['product_id'], $s['warehouse_id'], $date)) continue;
                Inventory::receive($s['product_id'], $s['warehouse_id'], (float)$s['qty'], (float)$s['unit_cost'],
                    'opening_balance', self::REF, null, null, null, self::REF . ' ' . $date);
            }

            // ---- 2. Salesman statement opening rows (receivable only) ----
            foreach ($plan['rows'] as $r) {
                if (empty($r['ledger_row'])) continue;
                $l = $r['ledger_row'];
                if ($l['amount'] == 0) continue;
                if (abs(self::salesmanOpeningNet($l['staged_id'])) >= 0.005) continue;   // already reflected (incl. after a reversal)
                $prev = (float)db_val('SELECT COALESCE(SUM(debit) - SUM(credit),0) FROM salesman_ledger WHERE salesman_id = ?', [$l['salesman_id']]);
                db_insert('salesman_ledger', [
                    'salesman_id' => $l['salesman_id'], 'date' => $date,
                    'doc_type' => 'opening', 'doc_id' => self::openingDocId((int)$l['staged_id'], 'opening'), 'doc_no' => 'OPENING',
                    'debit' => round(max(0, $l['amount']), 2), 'credit' => round(max(0, -$l['amount']), 2),
                    'balance' => round($prev + $l['amount'], 2),
                    'notes' => self::REF . ' — ' . __('previous outstanding'),
                    'created_by' => $_SESSION['user_id'] ?? null, 'created_at' => now_local(),
                ]);
            }

            // ---- 3. One consolidated journal entry (balanced; difference parked visibly) ----
            $entryId = self::postJournal($plan, $date, $diff, $authorize, $reason);

            // ---- 3b. Employee advances & unpaid salary subledgers ----
            foreach ($plan['rows'] as $r) {
                if (!empty($r['emp_advance'])) {
                    $ea = $r['emp_advance'];
                    $exists = db_val("SELECT id FROM employee_advances WHERE employee_id = ? AND date = ? AND status = 'disbursed' AND notes LIKE ? LIMIT 1",
                        [$ea['employee_id'], $date, self::REF . '%']);
                    if (!$exists) {
                        db_insert('employee_advances', [
                            'employee_id' => $ea['employee_id'],
                            'date' => $date,
                            'amount' => round((float)$ea['amount'], 2),
                            'notes' => self::REF . ' (' . $date . ')',
                            'status' => 'disbursed',
                            'approved_by' => $_SESSION['user_id'] ?? null,
                            'approved_at' => now_local(),
                            'deducted' => 0,
                            'journal_entry_id' => $entryId,
                            'account_id' => null,
                            'created_at' => now_local(),
                        ]);
                    }
                }
                if (!empty($r['emp_salary'])) {
                    $es = $r['emp_salary'];
                    $existingPay = db_one("SELECT id, status FROM payroll WHERE employee_id = ? AND period_start = ? AND period_end = ? LIMIT 1",
                        [$es['employee_id'], $date, $date]);
                    if ($existingPay && ($existingPay['status'] ?? '') === 'reversed') {
                        db_exec("UPDATE payroll SET basic = ?, net_pay = ?, amount_paid = 0, status = 'posted', journal_entry_id = ? WHERE id = ?",
                            [round((float)$es['amount'], 2), round((float)$es['amount'], 2), $entryId, (int)$existingPay['id']]);
                    } elseif (!$existingPay) {
                        db_insert('payroll', [
                            'employee_id' => $es['employee_id'],
                            'period_start' => $date,
                            'period_end' => $date,
                            'basic' => round((float)$es['amount'], 2),
                            'net_pay' => round((float)$es['amount'], 2),
                            'amount_paid' => 0,
                            'status' => 'posted',
                            'journal_entry_id' => $entryId,
                            'created_at' => now_local(),
                        ]);
                    }
                }
            }

            // ---- 4. Status / audit ----
            $totals = $plan['totals'];
            $row = [
                'opening_date' => $date,
                'raw_material_value' => self::sumBy($plan, __('Raw Material Opening Stock')),
                'finished_goods_value' => self::sumBy($plan, __('Finished Goods Opening Stock')),
                'total_cash' => self::sumBalance($date, 'cash'),
                'total_bank_balance' => self::sumBalance($date, 'bank'),
                'owner_held_company_funds' => self::sumBalance($date, 'owner-held'),
                'total_salesman_stock_value' => round(self::sumSide($plan, __('Salesman Opening Accounts'), 'asset', 'INVENTORY'), 2),
                'total_salesman_receivables' => self::sumSide($plan, __('Salesman Opening Accounts'), 'asset', 'SM_RECEIVABLE'),
                'total_supplier_payables' => round(self::sumSide($plan, __('Supplier Opening Balances'), 'liability', null), 2),
                'total_employee_advances' => round(self::sumKey($plan, 'EMP_ADV'), 2),
                'total_unpaid_salaries' => round(self::sumKey($plan, 'SAL_PAYABLE'), 2),
                'total_loans_receivable' => round(self::sumBy($plan, __('Loans & Other Receivables'), 'asset'), 2),
                'total_loans_payable' => round(self::sumBy($plan, __('Loans & Other Receivables'), 'liability'), 2),
                'total_assets' => $totals['assets'],
                'total_liabilities' => $totals['liabilities'],
                'opening_capital_equity' => $totals['equity'],
                'reconciled' => abs($diff) < 0.01 ? 1 : 0,
                'difference' => $diff,
                'status' => 'posted',
                'journal_entry_id' => $entryId,
                'posting_ref' => self::REF . ':' . $date,
                'posted_at' => now_local(),
                'posted_by' => $_SESSION['user_id'] ?? null,
                'authorized' => (abs($diff) >= 0.01 && $authorize) ? 1 : 0,
                'auth_reason' => $authorize ? $reason : null,
                'reversal_entry_id' => null, 'reversed_at' => null, 'reversal_reason' => null, 'reversed_by' => null,
            ];

            $existingId = $st ? (int)$st['id'] : 0;
            if ($existingId) {
                $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($row)));
                db_exec("UPDATE opening_balance_summary SET {$set} WHERE id = ?", array_merge(array_values($row), [$existingId]));
            } else {
                $row['created_at'] = now_local();
                db_insert('opening_balance_summary', $row);
            }

            // previous expenses: only the unpaid ones were posted
            foreach (db_all('SELECT id FROM previous_expenses WHERE expense_date <= ? AND payment_source = ? AND journal_posted = 0', [$date, 'none']) as $e) {
                db_exec('UPDATE previous_expenses SET journal_posted = 1 WHERE id = ?', [(int)$e['id']]);
            }

            audit('post', 'opening_balance_summary', $existingId ?: null,
                sprintf('Opening balance %s posted — journal #%d, assets %s, liabilities %s, equity %s, difference %s%s',
                    $date, $entryId, number_format($totals['assets'], 2), number_format($totals['liabilities'], 2),
                    number_format($totals['equity'], 2), number_format($diff, 2),
                    ($authorize && $reason !== '') ? ' — authorized: ' . $reason : ''));

            return ['status' => 'posted', 'entry_id' => $entryId, 'difference' => $diff,
                    'message' => __('Opening balances posted into the existing ledgers.')];
        });
    }

    /* ============ REVERSAL / CORRECTION ============ */

    /**
     * Reverse a posted opening balance. Never deletes the original: a reversal
     * journal entry + reversal stock movements + compensating statement rows are
     * written, and the staged rows stay untouched (they must be corrected and
     * re-posted by the Owner).
     */
    public static function reverse(string $date, string $reason): array {
        $reason = trim($reason);
        if ($reason === '') throw new RuntimeException(__('State the reason for the reversal.'));
        self::ensureSchema();   // DDL before the transaction

        return Database::transaction(function () use ($date, $reason) {
            self::lockOpening($date);
            $st = self::statusRow($date);
            if (!$st) throw new RuntimeException(__('This opening date is not posted.'));
            if (($st['status'] ?? '') === 'reversed') {
                return ['status' => 'already_reversed', 'entry_id' => (int)($st['reversal_entry_id'] ?? 0)];
            }
            if (($st['status'] ?? '') !== 'posted') throw new RuntimeException(__('This opening date is not posted.'));
            if ((int)($st['reversal_entry_id'] ?? 0) > 0) return ['status' => 'already_reversed', 'entry_id' => (int)$st['reversal_entry_id']];

            $entryId = (int)$st['journal_entry_id'];
            if ($entryId) {
                if ((float)db_val("SELECT COALESCE(SUM(deducted),0) FROM employee_advances WHERE journal_entry_id = ? AND status = 'disbursed'", [$entryId]) > 0) {
                    throw new RuntimeException(__('Cannot reverse: an opening employee advance has already been recovered in payroll.'));
                }
                if ((float)db_val("SELECT COALESCE(SUM(amount_paid),0) FROM payroll WHERE journal_entry_id = ? AND status <> 'reversed'", [$entryId]) > 0) {
                    throw new RuntimeException(__('Cannot reverse: an opening unpaid salary has already been paid.'));
                }
            }
            $revId = $entryId ? Accounting::reverseEntry($entryId, __('Opening balance reversal') . ' — ' . $reason, $date) : 0;

            if ($entryId) {
                db_exec("UPDATE employee_advances SET status = 'reversed' WHERE journal_entry_id = ? AND status = 'disbursed'", [$entryId]);
                db_exec("UPDATE payroll SET status = 'reversed' WHERE journal_entry_id = ? AND status <> 'reversed'", [$entryId]);
            }

            // stock movements back out (balances return to what they were)
            foreach (db_all('SELECT DISTINCT product_id, warehouse_id FROM stock_movements WHERE ref_type = ? AND notes = ? AND type = ?',
                            [self::REF, self::REF . ' ' . $date, 'opening_balance']) as $m) {
                $qty = (float)db_val('SELECT COALESCE(SUM(qty),0) FROM stock_movements WHERE ref_type = ? AND notes = ? AND type = ? AND product_id = ? AND warehouse_id = ?',
                    [self::REF, self::REF . ' ' . $date, 'opening_balance', (int)$m['product_id'], (int)$m['warehouse_id']]);
                if ($qty <= 0) continue;
                Inventory::issue((int)$m['product_id'], (int)$m['warehouse_id'], $qty, 'opening_balance_reversal',
                    self::REF, null, null, null, self::REF . ' reversal ' . $date, true);
            }

            // compensate the salesman statement rows
            foreach (db_all("SELECT * FROM salesman_ledger WHERE doc_type = 'opening' AND date = ?", [$date]) as $l) {
                $back = (float)$l['debit'] - (float)$l['credit'];
                if ($back == 0) continue;
                if (db_val("SELECT id FROM salesman_ledger WHERE doc_type = 'opening_rev' AND doc_id = ?", [(int)$l['doc_id']])) continue;
                $prev = (float)db_val('SELECT COALESCE(SUM(debit) - SUM(credit),0) FROM salesman_ledger WHERE salesman_id = ?', [(int)$l['salesman_id']]);
                db_insert('salesman_ledger', [
                    'salesman_id' => (int)$l['salesman_id'], 'date' => $date,
                    'doc_type' => 'opening_rev', 'doc_id' => (int)$l['doc_id'], 'doc_no' => 'OPENING-REV',
                    'debit' => round(max(0, -$back), 2), 'credit' => round(max(0, $back), 2),
                    'balance' => round($prev - $back, 2),
                    'notes' => self::REF . ' reversal — ' . $reason,
                    'created_by' => $_SESSION['user_id'] ?? null, 'created_at' => now_local(),
                ]);
            }

            db_exec("UPDATE previous_expenses SET journal_posted = 0 WHERE expense_date <= ? AND payment_source = 'none'", [$date]);
            db_exec("UPDATE opening_balance_summary SET status = 'reversed', reversal_entry_id = ?, reversed_at = ?, reversal_reason = ?, reversed_by = ? WHERE id = ?",
                [$revId ?: null, now_local(), $reason, $_SESSION['user_id'] ?? null, (int)$st['id']]);

            audit('reverse', 'opening_balance_summary', (int)$st['id'],
                sprintf('Opening balance %s reversed by journal #%d (original #%d) — %s', $date, $revId, $entryId, $reason));

            return ['status' => 'reversed', 'entry_id' => $revId, 'message' => __('Opening balances reversed. The original entry remains as history — correct the staged figures and post again.')];
        });
    }

    /* ============ internals ============ */

    /** Build + post the consolidated OB journal entry for a plan. */
    private static function postJournal(array $plan, string $date, float $diff, bool $authorize, string $reason): int {
        $agg = [];   // "accountId|supplierId" => ['debit'=>, 'credit'=>, 'supplier_id'=>]
        foreach ($plan['rows'] as $r) {
            $accId = self::resolvePlanAccount($r['account']);
            $sid = $r['supplier_id'] ?? null;
            $k = $accId . '|' . (int)$sid;
            if (!isset($agg[$k])) $agg[$k] = ['account' => $accId, 'supplier_id' => $sid, 'debit' => 0.0, 'credit' => 0.0];
            $agg[$k]['debit'] += (float)$r['debit'];
            $agg[$k]['credit'] += (float)$r['credit'];
            // unpaid historical expense also books the accrued liability
            if (!empty($r['expense'])) {
                $accr = self::ensureAccount('2140', __('Accrued Expenses'), 'liability');
                $k2 = $accr . '|0';
                if (!isset($agg[$k2])) $agg[$k2] = ['account' => $accr, 'supplier_id' => null, 'debit' => 0.0, 'credit' => 0.0];
                $agg[$k2]['credit'] += (float)$r['expense'];
            }
        }

        $lines = [];
        $sumD = 0.0; $sumC = 0.0;
        foreach ($agg as $a) {
            $d = round($a['debit'], 2); $c = round($a['credit'], 2);
            if ($d == 0 && $c == 0) continue;
            if ($d > 0) { $lines[] = ['account' => $a['account'], 'debit' => $d, 'credit' => 0.0, 'supplier_id' => $a['supplier_id']]; $sumD += $d; }
            if ($c > 0) { $lines[] = ['account' => $a['account'], 'debit' => 0.0, 'credit' => $c, 'supplier_id' => $a['supplier_id']]; $sumC += $c; }
        }
        $bal = round($sumD - $sumC, 2);
        if (abs($bal) >= 0.01) {
            $diffAcc = self::ensureAccount(self::DIFF_ACCOUNT, __('Opening Unreconciled Difference'), 'equity');
            $lines[] = ['account' => $diffAcc, 'debit' => $bal < 0 ? round(-$bal, 2) : 0.0, 'credit' => $bal > 0 ? round($bal, 2) : 0.0];
        }
        if (count($lines) < 2) throw new RuntimeException(__('Nothing to post — no opening records are staged.'));

        $memo = sprintf(__('Opening balance %s'), $date);
        if (abs($bal) >= 0.01) {
            $memo .= sprintf(' — %s: Rs %s', __('unreconciled difference'), number_format(abs($bal), 2));
        }
        if ($authorize && $reason !== '') $memo .= ' — ' . __('authorized: ') . $reason;

        // Idempotency: same date → same key, so a refresh / retry / offline re-sync
        // can never post twice. A reversed entry does not count — it must be able to
        // post again after a correction.
        $idem = self::REF . ':' . $date;
        $attempt = 1;
        while ($prev = db_one('SELECT id, status FROM journal_entries WHERE idem_key = ?', [$idem])) {
            if (($prev['status'] ?? '') !== 'reversed') return (int)$prev['id'];
            $attempt++;
            $idem = self::REF . ':' . $date . ':' . $attempt;
        }

        return Accounting::postEntry($lines, [
            'date' => $date,
            'voucher_type' => 'OB',
            'reference_type' => self::REF,
            'memo' => $memo,
            'idem_key' => $idem,
        ]);
    }

    /** Resolve a plan row's account descriptor to an account id (creating on demand). */
    private static function resolvePlanAccount(array $acc): int {
        if (isset($acc['id'])) return (int)$acc['id'];
        if (isset($acc['key'])) return self::keyId($acc['key']);
        return self::ensureAccount((string)$acc['code'], (string)$acc['name'], (string)$acc['type']);
    }

    /**
     * Net effect of an opening statement row (opening − reversal) for one staged
     * salesman row. The document id encodes the attempt (staged id + attempt × 1,000,000)
     * so a reversal + re-post can write a fresh row without violating uq_smr.
     */
    private static function salesmanOpeningNet(int $stagedId): float {
        $net = 0.0;
        foreach (db_all("SELECT doc_id, debit, credit FROM salesman_ledger WHERE doc_type IN ('opening','opening_rev') AND doc_id >= ? AND doc_id < ?",
                        [$stagedId, $stagedId + 1000000]) as $r) {
            if ((int)$r['doc_id'] !== $stagedId && ((int)$r['doc_id'] - $stagedId) % 1000000 !== 0) continue;
            $net += (float)$r['debit'] - (float)$r['credit'];
        }
        return round($net, 2);
    }

    private static function openingDocId(int $stagedId, string $type): int {
        $n = (int)db_val("SELECT COUNT(*) FROM salesman_ledger WHERE doc_type = ? AND doc_id >= ? AND doc_id < ?", [$type, $stagedId, $stagedId + 1000000]);
        return $stagedId + 1000000 * $n;
    }

    private static function keyId(string $key): int {
        $id = db_val('SELECT id FROM chart_of_accounts WHERE system_key = ?', [$key]);
        if (!$id) throw new RuntimeException(__('System account not configured: ') . $key);
        return (int)$id;
    }

    /** Read-only lookup used by the preview: label + id (id null when the account must be created). */
    private static function accByCode(string $code, string $name, string $type): array {
        $r = db_one('SELECT id, code, name, allow_posting FROM chart_of_accounts WHERE code = ?', [$code]);
        if (!$r) return ['id' => null, 'label' => $name . ' (' . $code . ', ' . __('new account') . ')'];
        if ((int)$r['allow_posting'] === 1) return ['id' => (int)$r['id'], 'label' => $r['code'] . ' — ' . $r['name']];
        // group header: show the posting-enabled child it will actually post into
        $child = db_one('SELECT id, code, name FROM chart_of_accounts WHERE parent_id = ? AND is_active = 1 AND allow_posting = 1 ORDER BY code LIMIT 1', [(int)$r['id']]);
        if ($child) return ['id' => (int)$child['id'], 'label' => $child['code'] . ' — ' . $child['name']];
        return ['id' => null, 'label' => $name . ' (' . $code . ' ' . __('leaf') . ', ' . __('new account') . ')'];
    }

    /**
     * Guard against header accounts: Accounting::postEntry() refuses them, so a
     * group header resolves to its first posting-enabled child (created on demand
     * when the group has none).
     */
    private static function postableId(int $id): int {
        $r = db_one('SELECT id, code, name, allow_posting FROM chart_of_accounts WHERE id = ?', [$id]);
        if (!$r || (int)$r['allow_posting'] === 1) return $id;
        $child = db_one('SELECT id FROM chart_of_accounts WHERE parent_id = ? AND is_active = 1 AND allow_posting = 1 ORDER BY code LIMIT 1', [$id]);
        if ($child) return (int)$child['id'];
        // no posting child yet → create one under the header (e.g. 5490 under 5400)
        $base = (int)$r['code'];
        $newCode = null;
        for ($k = 1; $k <= 99; $k++) {
            $cand = (string)($base + $k);
            if (!db_val('SELECT id FROM chart_of_accounts WHERE code = ?', [$cand])) { $newCode = $cand; break; }
        }
        if ($newCode === null) throw new RuntimeException(__('No posting-enabled account available under ') . $r['code']);
        db_insert('chart_of_accounts', [
            'code' => $newCode, 'name' => $r['name'], 'type' => db_val('SELECT type FROM chart_of_accounts WHERE id = ?', [$id]),
            'parent_id' => $id, 'is_system' => 1, 'allow_posting' => 1, 'is_active' => 1,
        ]);
        return (int)db_val('SELECT id FROM chart_of_accounts WHERE code = ?', [$newCode]);
    }

    /** Create a chart-of-accounts row if it does not exist yet (idempotent). */
    private static function ensureAccount(string $code, string $name, string $type): int {
        $id = db_val('SELECT id FROM chart_of_accounts WHERE code = ?', [$code]);
        if ($id) return self::postableId((int)$id);
        $parentCode = ['asset' => '1100', 'liability' => '2100', 'equity' => '3000', 'expense' => '5000', 'income' => '4000'][$type] ?? null;
        $parentId = $parentCode ? db_val('SELECT id FROM chart_of_accounts WHERE code = ?', [$parentCode]) : null;
        db_insert('chart_of_accounts', [
            'code' => $code, 'name' => $name, 'type' => $type,
            'parent_id' => $parentId ?: null, 'is_system' => 1, 'allow_posting' => 1,
            'is_active' => 1,
        ]);
        return (int)db_val('SELECT id FROM chart_of_accounts WHERE code = ?', [$code]);
    }

    /** GL account currently carrying a balance (optionally per supplier). */
    private static function glBalance(int $accountId, ?int $supplierId = null): float {
        $sql = 'SELECT COALESCE(SUM(l.debit) - SUM(l.credit),0) FROM journal_lines l JOIN journal_entries e ON e.id = l.entry_id WHERE l.account_id = ?';
        $p = [$accountId];
        if ($supplierId) { $sql .= ' AND l.supplier_id = ?'; $p[] = $supplierId; }
        return (float)db_val($sql, $p);
    }

    private static function stockOf(int $productId, int $warehouseId): array {
        if ($warehouseId <= 0) return ['qty' => 0.0, 'cost' => 0.0];
        $r = db_one('SELECT qty, avg_cost FROM stock_balances WHERE product_id = ? AND warehouse_id = ?', [$productId, $warehouseId]);
        return ['qty' => $r ? (float)$r['qty'] : 0.0, 'cost' => $r ? round((float)$r['qty'] * (float)$r['avg_cost'], 2) : 0.0];
    }

    /** Has this opening stock movement already been written (any later reversal cancels it)? */
    private static function stockAlreadyPosted(int $productId, int $warehouseId, string $date): bool {
        $in = (float)db_val("SELECT COALESCE(SUM(qty),0) FROM stock_movements WHERE ref_type = ? AND notes = ? AND type = 'opening_balance' AND product_id = ? AND warehouse_id = ?",
            [self::REF, self::REF . ' ' . $date, $productId, $warehouseId]);
        $out = (float)db_val("SELECT COALESCE(SUM(qty),0) FROM stock_movements WHERE ref_type = ? AND notes = ? AND type = 'opening_balance_reversal' AND product_id = ? AND warehouse_id = ?",
            [self::REF, self::REF . ' reversal ' . $date, $productId, $warehouseId]);
        return round($in + $out, 3) > 0.0;
    }

    /** Row-lock the opening status row (MySQL). SQLite has no FOR UPDATE — its single-writer lock is enough. */
    private static function lockOpening(string $date): void {
        if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            db_val('SELECT 1 FROM opening_balance_summary WHERE opening_date = ? LIMIT 1', [$date]);
            return;
        }
        db_val('SELECT id FROM opening_balance_summary WHERE opening_date = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$date]);
    }

    private static function sumBy(array $plan, string $categoryPrefix, ?string $side = null): float {
        $s = 0.0;
        foreach ($plan['rows'] as $r) {
            if (strpos((string)$r['category'], $categoryPrefix) !== 0) continue;
            if ($side !== null && $r['side'] !== $side) continue;
            $s += (float)$r['value'];
        }
        return round($s, 2);
    }

    private static function sumSide(array $plan, string $categoryPrefix, string $side, ?string $key): float {
        $s = 0.0;
        foreach ($plan['rows'] as $r) {
            if (strpos((string)$r['category'], $categoryPrefix) !== 0) continue;
            if ($r['side'] !== $side) continue;
            if ($key !== null && (($r['account']['key'] ?? '') !== $key)) continue;
            $s += (float)$r['value'];
        }
        return round($s, 2);
    }

    private static function sumKey(array $plan, string $key): float {
        $s = 0.0;
        foreach ($plan['rows'] as $r) {
            if (($r['account']['key'] ?? '') !== $key) continue;
            $s += (float)$r['value'];
        }
        return round($s, 2);
    }

    private static function sumBalance(string $date, string $type): float {
        return (float)db_val("SELECT COALESCE(SUM(opening_balance),0) FROM cash_bank_opening_balances WHERE balance_type = ? AND opening_date = ?", [$type, $date]);
    }

    private static function qtyStr(float $q): string {
        return rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
    }

    /** [code, name] for a free-text "other asset" description. */
    private static function assetAccountFor(string $desc): array {
        $d = strtolower($desc);
        if (preg_match('/vehicle|car|bike|truck|گاڑی|سائیکل/', $d)) return ['1220', __('Vehicles')];
        if (preg_match('/machine|machinery|plant|میشن|پلانٹ/', $d)) return ['1210', __('Plant & Machinery')];
        if (preg_match('/furniture|fixture|desk|chair|کرسی/', $d)) return ['1230', __('Furniture & Fixtures')];
        return [self::OTHER_ASSET, __('Other Assets')];
    }

    private static function liabilityAccountFor(string $desc): array {
        $d = strtolower($desc);
        if (preg_match('/loan|قرضہ/', $d)) return ['2210', __('Bank Loans')];
        return [self::OTHER_LIAB, __('Other Liabilities')];
    }

    /**
     * Map a free-text historical expense category/description onto an existing
     * POSTING-ENABLED expense account. The group headers (5400/5500/5600) do not
     * accept postings, so every branch resolves to a real leaf account — the ones
     * that do not exist yet are created on demand (5490 / 5590).
     */
    private static function expenseAccountFor(string $cat, string $desc): array {
        $d = strtolower($cat . ' ' . $desc);
        $officeRent = (bool)preg_match('/rent|کرایہ/', $d) && (bool)preg_match('/office|ادارہ/', $d);
        if ($officeRent)                               return ['5620', __('Office Expenses')];
        if (preg_match('/electricity|بجلی|power/', $d)) return ['5410', __('Electricity (Factory)')];
        if (preg_match('/\bgas\b|گیس/', $d))            return ['5420', __('Gas (Factory)')];
        if (preg_match('/rent|کرایہ/', $d))              return ['5430', __('Factory Rent')];
        if (preg_match('/repair|مرمت/', $d))             return ['5440', __('Repairs & Maintenance')];
        if (preg_match('/wage|labour|labor|مزدور/', $d)) return ['5450', __('Wages & Labor')];
        if (preg_match('/salary|staff|تنخواہ|پہاچہ/', $d)) return ['5610', __('Salaries & Wages')];
        if (preg_match('/fuel|petrol|diesel/', $d))      return ['5510', __('Fuel & Diesel')];
        if (preg_match('/freight|transport/', $d))       return ['5530', __('Freight / Transport')];
        if (preg_match('/commission/', $d))              return ['5550', __('Sales Commission')];
        if (preg_match('/travel|driver|salesman/', $d))  return ['5520', __('Driver & Salesman Allowance')];
        if (preg_match('/telephone|internet|phone/', $d)) return ['5630', __('Telephone & Internet')];
        if (preg_match('/professional|legal|audit/', $d)) return ['5650', __('Professional Fees')];
        if (preg_match('/utility|utilities/', $d))       return ['5640', __('Utilities (Office)')];
        if (preg_match('/office|stationery/', $d))       return ['5620', __('Office Expenses')];
        if (preg_match('/sale|distribution/', $d))       return ['5590', __('Other Selling Expenses')];
        if (preg_match('/factory|plant|پلانٹ/', $d))     return ['5490', __('Other Factory Expenses')];
        return ['5700', __('Other Expenses')];
    }
}
