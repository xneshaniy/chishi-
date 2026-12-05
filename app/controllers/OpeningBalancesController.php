<?php
/**
 * Opening Balances & Historical Data Migration.
 * Every entry is dated with one common "Opening Date" so it can be identified
 * and reconciled later. Re-saving the same date replaces that date's opening
 * rows only; no trading/transaction data is ever touched.
 */
final class OpeningBalancesController {

    /** Common opening date, taken from the request or defaulting to today. */
    private static function openingDate(): string {
        $d = inp('opening_date', '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : today();
    }

    /** Existing opening rows for a date, keyed by entity id. */
    private static function savedRows(string $table, string $date, string $key): array {
        $rows = db_all("SELECT * FROM {$table} WHERE opening_date = ?", [$date]);
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r[$key]] = $r;
        }
        return $map;
    }

    /** ============ 1. Raw Material Opening Stock ============ */
    public static function rawMaterial(): void {
        $openingDate = self::openingDate();
        $materials = db_all("SELECT id, name, kind, pack_size FROM products WHERE kind = 'raw' ORDER BY name");
        $warehouses = db_all("SELECT id, name, code FROM warehouses ORDER BY name");
        $saved = self::savedRows('raw_material_opening_stocks', $openingDate, 'material_id');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, $materials, &$errors) {
                db_exec("DELETE FROM raw_material_opening_stocks WHERE opening_date = ?", [$openingDate]);
                foreach ($materials as $m) {
                    $mid = (int)$m['id'];
                    $oq = round(num(inp("raw_qty_{$mid}")), 3);
                    $uc = round(num(inp("raw_unit_cost_{$mid}")), 2);
                    $whId = intv(inp("raw_warehouse_{$mid}"));
                    $rm = inp("raw_material_{$mid}");

                    if ($oq < 0) $errors[] = "Opening quantity for material " . $m['name'] . " cannot be negative.";
                    if ($uc < 0) $errors[] = "Unit cost for material " . $m['name'] . " cannot be negative.";
                    if ($oq == 0 && $uc == 0 && $rm === '') continue;

                    db_insert('raw_material_opening_stocks', [
                        'material_id' => $mid,
                        'opening_quantity' => $oq,
                        'unit' => 'KG',
                        'unit_cost' => $uc,
                        'total_value' => round($oq * $uc, 2),
                        'warehouse_id' => $whId ?: null,
                        'opening_date' => $openingDate,
                        'remarks' => $rm !== '' ? $rm : null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Raw material opening stocks saved successfully.'));
            }
            redirect('openingbalances/raw-material');
        }

        view('openingbalances/raw_material', [
            'materials' => $materials,
            'warehouses' => $warehouses,
            'saved' => $saved,
            'openingDate' => $openingDate,
            'title' => __('Raw Material Opening Stock'),
        ]);
    }

    /** ============ 2. Finished Goods Opening Stock ============ */
    public static function finishedGoods(): void {
        $openingDate = self::openingDate();
        $products = db_all("SELECT id, name, kind, pack_size FROM products WHERE kind = 'finished' ORDER BY name");
        $warehouses = db_all("SELECT id, name, code FROM warehouses ORDER BY name");
        $saved = self::savedRows('finished_goods_opening_stocks', $openingDate, 'product_id');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, $products, &$errors) {
                db_exec("DELETE FROM finished_goods_opening_stocks WHERE opening_date = ?", [$openingDate]);
                foreach ($products as $p) {
                    $pid = (int)$p['id'];
                    $ob = round(num(inp("fg_bundles_{$pid}")), 3);
                    $op = round(num(inp("fg_packets_{$pid}")), 3);
                    $cb = round(num(inp("fg_cost_{$pid}")), 2);
                    $whId = intv(inp("fg_warehouse_{$pid}"));
                    $rm = inp("fg_{$pid}");

                    if ($ob < 0 || $op < 0 || $cb < 0) {
                        $errors[] = "Negative values not allowed for product " . $p['name'] . ".";
                    }
                    if ($ob == 0 && $op == 0 && $cb == 0 && $rm === '') continue;

                    // 1 Bundle = 10 Packets.
                    $totalPackets = ($ob * 10) + $op;
                    $value = round($totalPackets * $cb / 10, 2);

                    db_insert('finished_goods_opening_stocks', [
                        'product_id' => $pid,
                        'opening_bundles' => $ob,
                        'opening_packets' => $op,
                        'cost_per_bundle' => $cb,
                        'total_stock_value' => $value,
                        'warehouse_id' => $whId ?: null,
                        'opening_date' => $openingDate,
                        'remarks' => $rm !== '' ? $rm : null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Finished goods opening stocks saved successfully.'));
            }
            redirect('openingbalances/finished-goods');
        }

        view('openingbalances/finished_goods', [
            'products' => $products,
            'warehouses' => $warehouses,
            'saved' => $saved,
            'openingDate' => $openingDate,
            'title' => __('Finished Goods Opening Stock'),
        ]);
    }

    /** ============ 3. Cash & Bank Opening Balances ============ */
    public static function cashBank(): void {
        $openingDate = self::openingDate();
        $accounts = db_all("SELECT id, name, type, bank_name, account_no FROM cash_bank_accounts ORDER BY type, name");
        $saved = self::savedRows('cash_bank_opening_balances', $openingDate, 'account_id');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, $accounts, &$errors) {
                db_exec("DELETE FROM cash_bank_opening_balances WHERE opening_date = ?", [$openingDate]);
                foreach ($accounts as $a) {
                    $aid = (int)$a['id'];
                    $ob = round(num(inp("cb_balance_{$aid}")), 2);
                    $bt = inp("cb_type_{$aid}", 'cash');
                    $rm = inp("cb_remarks_{$aid}");

                    if ($ob < 0) $errors[] = "Opening balance for account " . $a['name'] . " cannot be negative.";
                    if ($ob == 0 && $rm === '') continue;

                    db_insert('cash_bank_opening_balances', [
                        'account_id' => $aid,
                        'opening_balance' => $ob,
                        'balance_type' => in_array($bt, ['cash', 'bank', 'owner-held', 'other'], true) ? $bt : 'cash',
                        'opening_date' => $openingDate,
                        'remarks' => $rm !== '' ? $rm : null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Cash & bank opening balances saved successfully.'));
            }
            redirect('openingbalances/cash-bank');
        }

        view('openingbalances/cash_bank', [
            'accounts' => $accounts,
            'saved' => $saved,
            'openingDate' => $openingDate,
            'title' => __('Cash & Bank Opening Balances'),
        ]);
    }

    /** ============ 4. Salesman Opening Accounts ============ */
    public static function salesmanAccounts(): void {
        $openingDate = self::openingDate();
        $salesmen = db_all("SELECT id, code, name FROM salesmen ORDER BY name");
        $saved = self::savedRows('salesman_opening_accounts', $openingDate, 'salesman_id');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, $salesmen, &$errors) {
                db_exec("DELETE FROM salesman_opening_accounts WHERE opening_date = ?", [$openingDate]);
                foreach ($salesmen as $s) {
                    $sid = (int)$s['id'];
                    $osi = round(num(inp("sm_osi_{$sid}")), 3);
                    $sch = round(num(inp("sm_sch_{$sid}")), 3);
                    $sas = round(num(inp("sm_sas_{$sid}")), 3);
                    $psa = round(num(inp("sm_psa_{$sid}")), 2);
                    $cr  = round(num(inp("sm_cr_{$sid}")), 2);
                    $br  = round(num(inp("sm_br_{$sid}")), 2);
                    $por = round(num(inp("sm_por_{$sid}")), 2);
                    $gr  = round(num(inp("sm_gr_{$sid}")), 3);
                    $dr  = round(num(inp("sm_dr_{$sid}")), 3);
                    $pe  = round(num(inp("sm_pe_{$sid}")), 2);
                    $oa  = round(num(inp("sm_oa_{$sid}")), 2);
                    $rm  = inp("sm_remarks_{$sid}");

                    $fo = $por + $pe - $cr - $br + $oa;
                    if ($fo < 0) $errors[] = "Calculated outstanding balance for salesman " . $s['name'] . " is negative. Check values.";

                    $blank = ($osi == 0 && $sch == 0 && $sas == 0 && $psa == 0 && $cr == 0 && $br == 0
                        && $por == 0 && $gr == 0 && $dr == 0 && $pe == 0 && $oa == 0 && $rm === '');
                    if ($blank) continue;

                    db_insert('salesman_opening_accounts', [
                        'salesman_id' => $sid,
                        'opening_stock_issued' => $osi,
                        'stock_currently_held' => $sch,
                        'stock_already_sold' => $sas,
                        'previous_sales_amount' => $psa,
                        'cash_received' => $cr,
                        'bank_received' => $br,
                        'previous_outstanding_receivable' => $por,
                        'good_returns' => $gr,
                        'damaged_returns' => $dr,
                        'previous_expenses' => $pe,
                        'other_adjustments' => $oa,
                        'final_outstanding_balance' => round($fo, 2),
                        'opening_date' => $openingDate,
                        'remarks' => $rm !== '' ? $rm : null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Salesman opening accounts saved successfully.'));
            }
            redirect('openingbalances/salesman-accounts');
        }

        view('openingbalances/salesman_accounts', [
            'salesmen' => $salesmen,
            'saved' => $saved,
            'openingDate' => $openingDate,
            'title' => __('Salesman Opening Accounts'),
        ]);
    }

    /** ============ 5. Supplier Opening Balances ============ */
    public static function supplierBalances(): void {
        $openingDate = self::openingDate();
        $suppliers = db_all("SELECT id, name, code FROM suppliers ORDER BY name");
        $saved = self::savedRows('supplier_opening_balances', $openingDate, 'supplier_id');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, $suppliers, &$errors) {
                db_exec("DELETE FROM supplier_opening_balances WHERE opening_date = ?", [$openingDate]);
                foreach ($suppliers as $s) {
                    $sid = (int)$s['id'];
                    $ppb = round(num(inp("sup_ppb_{$sid}")), 2);
                    $tpp = round(num(inp("sup_tpp_{$sid}")), 2);
                    $op  = round(num(inp("sup_op_{$sid}")), 2);
                    $ap  = round(num(inp("sup_ap_{$sid}")), 2);
                    $rm  = inp("sup_remarks_{$sid}");

                    if ($ppb < 0 || $tpp < 0 || $op < 0 || $ap < 0) {
                        $errors[] = "Amounts for supplier " . $s['name'] . " cannot be negative.";
                    }
                    if ($ppb == 0 && $tpp == 0 && $op == 0 && $ap == 0 && $rm === '') continue;

                    db_insert('supplier_opening_balances', [
                        'supplier_id' => $sid,
                        'previous_purchase_balance' => $ppb,
                        'total_previous_payments' => $tpp,
                        'outstanding_payable' => $op,
                        'advance_paid' => $ap,
                        'opening_date' => $openingDate,
                        'description' => $rm !== '' ? $rm : null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Supplier opening balances saved successfully.'));
            }
            redirect('openingbalances/supplier-balances');
        }

        view('openingbalances/supplier_balances', [
            'suppliers' => $suppliers,
            'saved' => $saved,
            'openingDate' => $openingDate,
            'title' => __('Supplier Opening Balances'),
        ]);
    }

    /** ============ 6. Employee & Labour Opening Balances ============ */
    public static function employeeBalances(): void {
        $openingDate = self::openingDate();
        $employees = db_all("SELECT id, code, name FROM employees ORDER BY name");
        $saved = self::savedRows('employee_opening_balances', $openingDate, 'employee_id');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, $employees, &$errors) {
                db_exec("DELETE FROM employee_opening_balances WHERE opening_date = ?", [$openingDate]);
                foreach ($employees as $e) {
                    $eid = (int)$e['id'];
                    $pa  = round(num(inp("emp_pa_{$eid}")), 2);
                    $aar = round(num(inp("emp_aar_{$eid}")), 2);
                    $oa  = round(num(inp("emp_oa_{$eid}")), 2);
                    $pus = round(num(inp("emp_pus_{$eid}")), 2);
                    $ooa = round(num(inp("emp_ooa_{$eid}")), 2);
                    $rm  = inp("emp_remarks_{$eid}");

                    if ($pa < 0 || $aar < 0 || $oa < 0 || $pus < 0 || $ooa < 0) {
                        $errors[] = "Amounts for employee " . $e['name'] . " cannot be negative.";
                    }
                    if ($pa == 0 && $aar == 0 && $oa == 0 && $pus == 0 && $ooa == 0 && $rm === '') continue;

                    db_insert('employee_opening_balances', [
                        'employee_id' => $eid,
                        'previous_advance' => $pa,
                        'advance_already_recovered' => $aar,
                        'outstanding_advance' => $oa,
                        'previous_unpaid_salary' => $pus,
                        'other_outstanding_amounts' => $ooa,
                        'opening_date' => $openingDate,
                        'remarks' => $rm !== '' ? $rm : null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Employee & labour opening balances saved successfully.'));
            }
            redirect('openingbalances/employee-balances');
        }

        view('openingbalances/employee_balances', [
            'employees' => $employees,
            'saved' => $saved,
            'openingDate' => $openingDate,
            'title' => __('Employee & Labour Opening Balances'),
        ]);
    }

    /** ============ 7. Capital, Loans and Liabilities ============ */
    public static function capitalLoans(): void {
        $openingDate = self::openingDate();
        $allEntries = db_all("SELECT * FROM capital_loans_ledger WHERE opening_date = ? ORDER BY id", [$openingDate]);
        $capitalEntries = array_values(array_filter($allEntries, fn($r) => in_array($r['category'], ['owner_capital', 'owner_drawings'], true)));
        $loanEntries = array_values(array_filter($allEntries, fn($r) => in_array($r['category'], ['loans_given', 'loans_taken'], true)));
        $assetEntries = array_values(array_filter($allEntries, fn($r) => (int)$r['is_asset'] === 1 && !in_array($r['category'], ['owner_capital'], true) && !in_array($r['category'], ['loans_given'], true)));
        $liabilityEntries = array_values(array_filter($allEntries, fn($r) => (int)$r['is_liability'] === 1 && $r['category'] !== 'owner_drawings' && $r['category'] !== 'loans_taken'));

        $savedCapital = 0.0;
        $savedDrawings = 0.0;
        foreach ($capitalEntries as $r) {
            if ($r['category'] === 'owner_capital') $savedCapital += (float)$r['amount'];
            if ($r['category'] === 'owner_drawings') $savedDrawings += (float)$r['amount'];
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            Database::transaction(function () use ($openingDate, &$errors) {
                db_exec("DELETE FROM capital_loans_ledger WHERE opening_date = ?", [$openingDate]);

                $capitalAmount = round(num(inp('capital_amount')), 2);
                $drawingsAmount = round(num(inp('drawings_amount')), 2);
                $description = inp('capital_description');

                if ($capitalAmount < 0) $errors[] = "Capital amount cannot be negative.";
                if ($drawingsAmount < 0) $errors[] = "Drawings amount cannot be negative.";

                $rows = [];
                $rows[] = ['category' => 'owner_capital', 'description' => $description !== '' ? $description : 'Opening Capital', 'amount' => $capitalAmount, 'is_asset' => 0, 'is_liability' => 0, 'related_entity' => 'Company'];
                $rows[] = ['category' => 'owner_drawings', 'description' => $description !== '' ? $description : 'Opening Drawings', 'amount' => $drawingsAmount, 'is_asset' => 0, 'is_liability' => 0, 'related_entity' => 'Owner'];

                $loansGiven = round(num(inp('loans_given')), 2);
                $loansTaken = round(num(inp('loans_taken')), 2);
                if ($loansGiven < 0) $errors[] = "Loans given cannot be negative.";
                if ($loansTaken < 0) $errors[] = "Loans taken cannot be negative.";
                if ($loansGiven > 0) $rows[] = ['category' => 'loans_given', 'description' => 'Opening Loans Given', 'amount' => $loansGiven, 'is_asset' => 1, 'is_liability' => 0, 'related_entity' => 'Various'];
                if ($loansTaken > 0) $rows[] = ['category' => 'loans_taken', 'description' => 'Opening Loans Taken', 'amount' => $loansTaken, 'is_asset' => 0, 'is_liability' => 1, 'related_entity' => 'Various'];

                $assetDesc = inp('asset_description');
                $assetAmt = round(num(inp('asset_amount')), 2);
                if ($assetAmt < 0) $errors[] = "Asset amount cannot be negative.";
                if ($assetAmt > 0) $rows[] = ['category' => 'asset', 'description' => $assetDesc !== '' ? $assetDesc : 'Opening Other Assets', 'amount' => $assetAmt, 'is_asset' => 1, 'is_liability' => 0, 'related_entity' => 'Company'];

                $liabDesc = inp('liability_description');
                $liabAmt = round(num(inp('liability_amount')), 2);
                if ($liabAmt < 0) $errors[] = "Liability amount cannot be negative.";
                if ($liabAmt > 0) $rows[] = ['category' => 'liability', 'description' => $liabDesc !== '' ? $liabDesc : 'Opening Other Liabilities', 'amount' => $liabAmt, 'is_asset' => 0, 'is_liability' => 1, 'related_entity' => 'Various'];

                foreach ($rows as $row) {
                    if ((float)$row['amount'] == 0.0) continue;
                    db_insert('capital_loans_ledger', [
                        'category' => $row['category'],
                        'description' => $row['description'],
                        'amount' => $row['amount'],
                        'opening_date' => $openingDate,
                        'is_asset' => $row['is_asset'],
                        'is_liability' => $row['is_liability'],
                        'related_entity' => $row['related_entity'],
                        'opening_date_full' => $openingDate,
                        'remarks' => null,
                        'created_at' => now_local(),
                    ]);
                }
            });

            if ($errors) {
                flash('error', implode(' ', $errors));
            } else {
                flash('success', __('Capital, loans and liabilities saved successfully.'));
            }
            redirect('openingbalances/capital-loans');
        }

        view('openingbalances/capital_loans', [
            'openingDate' => $openingDate,
            'capitalEntries' => $capitalEntries,
            'loanEntries' => $loanEntries,
            'assetEntries' => $assetEntries,
            'liabilityEntries' => $liabilityEntries,
            'savedCapital' => $savedCapital,
            'savedDrawings' => $savedDrawings,
            'title' => __('Capital, Loans and Liabilities'),
        ]);
    }

    /** ============ 8. Previous Expenses ============ */
    public static function previousExpenses(): void {
        $openingDate = self::openingDate();
        $expenseCategories = db_all("SELECT DISTINCT category FROM previous_expenses WHERE category IS NOT NULL ORDER BY category");
        $financialYears = db_all("SELECT DISTINCT financial_year FROM previous_expenses WHERE financial_year IS NOT NULL ORDER BY financial_year DESC");
        $saved = db_all("SELECT * FROM previous_expenses WHERE expense_date <= ? ORDER BY expense_date DESC, id DESC", [$openingDate]);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);
            $errors = [];

            $category = inp('exp_category');
            $finYear = inp('exp_financial_year');
            $expDate = inp('exp_date');
            $amount = round(num(inp('exp_amount')), 2);
            $description = inp('exp_description');
            $paymentSource = inp('exp_payment_source');

            if ($amount <= 0) $errors[] = "Expense amount must be greater than zero.";
            if ($paymentSource === '') $errors[] = "Payment source is required.";
            if ($expDate === '') $expDate = $openingDate;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate)) $errors[] = "Expense date is invalid.";

            if (!$errors) {
                db_insert('previous_expenses', [
                    'category' => $category !== '' ? $category : 'Other',
                    'financial_year' => $finYear !== '' ? $finYear : date('Y', strtotime($openingDate)),
                    'expense_date' => $expDate,
                    'amount' => $amount,
                    'description' => $description !== '' ? $description : null,
                    'payment_source' => $paymentSource,
                    'journal_posted' => 0,
                    'created_at' => now_local(),
                ]);
                flash('success', __('Previous expense saved successfully.'));
            } else {
                flash('error', implode(' ', $errors));
            }
            redirect('openingbalances/previous-expenses');
        }

        view('openingbalances/previous_expenses', [
            'openingDate' => $openingDate,
            'expenseCategories' => $expenseCategories,
            'financialYears' => $financialYears,
            'saved' => $saved,
            'title' => __('Previous Expenses'),
        ]);
    }

    /** ============ 9. Opening Balance Summary ============ */
    public static function summary(): void {
        $openingDate = self::openingDate();

        $rawMaterialValue = (float)db_val("SELECT COALESCE(SUM(total_value),0) FROM raw_material_opening_stocks WHERE opening_date = ?", [$openingDate]);
        $finishedGoodsValue = (float)db_val("SELECT COALESCE(SUM(total_stock_value),0) FROM finished_goods_opening_stocks WHERE opening_date = ?", [$openingDate]);
        $totalCash = (float)db_val("SELECT COALESCE(SUM(opening_balance),0) FROM cash_bank_opening_balances WHERE balance_type = 'cash' AND opening_date = ?", [$openingDate]);
        $totalBank = (float)db_val("SELECT COALESCE(SUM(opening_balance),0) FROM cash_bank_opening_balances WHERE balance_type = 'bank' AND opening_date = ?", [$openingDate]);
        $ownerHeld = (float)db_val("SELECT COALESCE(SUM(opening_balance),0) FROM cash_bank_opening_balances WHERE balance_type = 'owner-held' AND opening_date = ?", [$openingDate]);

        $salesmanReceivables = (float)db_val("SELECT COALESCE(SUM(final_outstanding_balance),0) FROM salesman_opening_accounts WHERE opening_date = ?", [$openingDate]);
        $salesmanStockQty = (float)db_val("SELECT COALESCE(SUM(stock_currently_held),0) FROM salesman_opening_accounts WHERE opening_date = ?", [$openingDate]);
        $fgCostPerBundle = (float)db_val("SELECT COALESCE(AVG(NULLIF(cost_per_bundle,0)),0) FROM finished_goods_opening_stocks WHERE opening_date = ?", [$openingDate]);
        $totalSalesmanStock = round($salesmanStockQty * $fgCostPerBundle, 2);

        $totalSupplierPayables = (float)db_val("SELECT COALESCE(SUM(outstanding_payable),0) FROM supplier_opening_balances WHERE opening_date = ?", [$openingDate]);
        $totalSupplierAdvances = (float)db_val("SELECT COALESCE(SUM(advance_paid),0) FROM supplier_opening_balances WHERE opening_date = ?", [$openingDate]);

        $totalEmployeeAdvances = (float)db_val("SELECT COALESCE(SUM(outstanding_advance),0) FROM employee_opening_balances WHERE opening_date = ?", [$openingDate]);
        $totalUnpaidSalaries = (float)db_val("SELECT COALESCE(SUM(previous_unpaid_salary),0) FROM employee_opening_balances WHERE opening_date = ?", [$openingDate]);

        $totalLoansReceivable = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM capital_loans_ledger WHERE category = 'loans_given' AND opening_date = ?", [$openingDate]);
        $totalLoansPayable = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM capital_loans_ledger WHERE category = 'loans_taken' AND opening_date = ?", [$openingDate]);
        $otherAssets = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM capital_loans_ledger WHERE is_asset = 1 AND category IN ('asset','other_asset') AND opening_date = ?", [$openingDate]);
        $otherLiabilities = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM capital_loans_ledger WHERE is_liability = 1 AND category IN ('liability','other_liability') AND opening_date = ?", [$openingDate]);

        $declaredCapital = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM capital_loans_ledger WHERE category = 'owner_capital' AND opening_date = ?", [$openingDate]);
        $declaredDrawings = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM capital_loans_ledger WHERE category = 'owner_drawings' AND opening_date = ?", [$openingDate]);
        $openingCapitalEquity = round($declaredCapital - $declaredDrawings, 2);

        // Assets = stock + cash/bank + receivables + advances + loans given + other assets.
        $totalAssetsCalculated = round(
            $rawMaterialValue + $finishedGoodsValue + $totalCash + $totalBank + $ownerHeld
            + $totalSalesmanStock + $salesmanReceivables + $totalSupplierAdvances
            + $totalEmployeeAdvances + $totalLoansReceivable + $otherAssets,
            2
        );

        // Liabilities = payables + unpaid salary + loans taken + other liabilities.
        $totalLiabilitiesCalculated = round(
            $totalSupplierPayables + $totalUnpaidSalaries + $totalLoansPayable + $otherLiabilities,
            2
        );

        $totalAssets = $totalAssetsCalculated;
        $totalLiabilities = $totalLiabilitiesCalculated;
        $netAssets = round($totalAssets - $totalLiabilities, 2);
        $difference = round($netAssets - $openingCapitalEquity, 2);
        $reconciled = abs($difference) < 0.01;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            self::guardPosted($openingDate);

            $payload = [
                'raw_material_value' => $rawMaterialValue,
                'finished_goods_value' => $finishedGoodsValue,
                'total_cash' => $totalCash,
                'total_bank_balance' => $totalBank,
                'owner_held_company_funds' => $ownerHeld,
                'total_salesman_stock_value' => $totalSalesmanStock,
                'total_salesman_receivables' => $salesmanReceivables,
                'total_supplier_payables' => $totalSupplierPayables,
                'total_employee_advances' => $totalEmployeeAdvances,
                'total_unpaid_salaries' => $totalUnpaidSalaries,
                'total_loans_receivable' => $totalLoansReceivable,
                'total_loans_payable' => $totalLoansPayable,
                'total_assets' => $totalAssets,
                'total_liabilities' => $totalLiabilities,
                'opening_capital_equity' => $openingCapitalEquity,
                'reconciled' => $reconciled ? 1 : 0,
                'difference' => $difference,
            ];

            $existingId = (int)db_val("SELECT id FROM opening_balance_summary WHERE opening_date = ? ORDER BY id DESC LIMIT 1", [$openingDate]);
            if ($existingId) {
                $payload['updated_at'] = now_local();
                $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($payload)));
                db_exec("UPDATE opening_balance_summary SET {$set} WHERE id = ?", array_merge(array_values($payload), [$existingId]));
            } else {
                $payload['opening_date'] = $openingDate;
                $payload['created_at'] = now_local();
                db_insert('opening_balance_summary', $payload);
            }

            flash('success', __('Opening balance summary snapshot saved successfully.'));
            redirect('openingbalances/summary');
        }

        view('openingbalances/summary', [
            'openingDate' => $openingDate,
            'rawMaterialValue' => $rawMaterialValue,
            'finishedGoodsValue' => $finishedGoodsValue,
            'totalCash' => $totalCash,
            'totalBank' => $totalBank,
            'ownerHeld' => $ownerHeld,
            'totalSalesmanStock' => $totalSalesmanStock,
            'salesmanStockQty' => $salesmanStockQty,
            'totalSalesmanReceivables' => $salesmanReceivables,
            'totalSupplierPayables' => $totalSupplierPayables,
            'totalSupplierAdvances' => $totalSupplierAdvances,
            'totalEmployeeAdvances' => $totalEmployeeAdvances,
            'totalUnpaidSalaries' => $totalUnpaidSalaries,
            'totalLoansReceivable' => $totalLoansReceivable,
            'totalLoansPayable' => $totalLoansPayable,
            'otherAssets' => $otherAssets,
            'otherLiabilities' => $otherLiabilities,
            'totalAssets' => $totalAssets,
            'totalLiabilities' => $totalLiabilities,
            'totalAssetsCalculated' => $totalAssetsCalculated,
            'totalLiabilitiesCalculated' => $totalLiabilitiesCalculated,
            'netAssets' => $netAssets,
            'openingCapitalEquity' => $openingCapitalEquity,
            'difference' => $difference,
            'reconciled' => $reconciled,
            'title' => __('Opening Balance Summary'),
        ]);
    }

    /* ============ Preview → Post → Reverse ============ */

    private static function requireOwnerAdmin(): void {
        if (!is_owner_or_admin()) {
            http_response_code(403);
            view('error/403', ['perm' => 'opening_balances (owner/admin only)']);
            exit;
        }
    }

    /** Refuse staged-row edits once an opening date has been posted (no silent overwrite). */
    private static function guardPosted(string $date): void {
        if (!OpeningPosting::isPosted($date)) return;
        flash('error', __('Opening balances for this date are already posted. Use Preview & Post → Reverse Opening Balance before editing staged rows.'));
        redirect('openingbalances/preview', ['opening_date' => $date]);
    }

    /** Preview before posting: every row, destination ledger, validation and reconciliation. */
    public static function preview(): void {
        self::requireOwnerAdmin();
        $openingDate = self::openingDate();
        $plan = OpeningPosting::plan($openingDate);

        view('openingbalances/preview', [
            'openingDate' => $openingDate,
            'plan' => $plan,
            'title' => __('Preview Opening Balance Posting'),
        ]);
    }

    /** Final Owner/Admin confirmation — posts into the existing ledgers (atomic). */
    public static function postOpening(): void {
        self::requireOwnerAdmin();
        require_post(); csrf_verify();
        $openingDate = self::openingDate();
        $authorize = (string)inp('authorize') !== '';
        $reason = (string)inp('auth_reason', '');

        try {
            $res = OpeningPosting::post($openingDate, $authorize, $reason);
            $msg = $res['message'] ?? __('Opening balances posted.');
            if (($res['status'] ?? '') === 'already_posted') flash('warning', $msg);
            else flash('success', $msg . (isset($res['entry_id']) && $res['entry_id'] ? ' (JV #' . (int)$res['entry_id'] . ')' : ''));
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('openingbalances/preview', ['opening_date' => $openingDate]);
    }

    /** Reversal/correction: keeps the original posted history, writes a reversal entry. */
    public static function reverseOpening(): void {
        self::requireOwnerAdmin();
        require_post(); csrf_verify();
        $openingDate = self::openingDate();
        try {
            $res = OpeningPosting::reverse($openingDate, (string)inp('reverse_reason', ''));
            flash('success', $res['message'] ?? __('Opening balances reversed.'));
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('openingbalances/preview', ['opening_date' => $openingDate]);
    }
}
