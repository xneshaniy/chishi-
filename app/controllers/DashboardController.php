<?php
final class DashboardController {
    public static function index(): void {
        $today = today();
        $monthStart = date('Y-m-01');
        $yearStart = date('Y-01-01');
        $salesmanScope = is_salesman_only();
        $mySm = $salesmanScope ? my_salesman_id() : null;
        $smFilter = ($salesmanScope && $mySm) ? ' AND salesman_id = ' . (int)$mySm . ' ' : '';

        // Sales KPIs (posted only)
        $salesToday = (float)db_val("SELECT COALESCE(SUM(total),0) FROM sales_invoices WHERE status='posted' AND date = ? $smFilter", [$today]);
        $salesMonth = (float)db_val("SELECT COALESCE(SUM(total),0) FROM sales_invoices WHERE status='posted' AND date >= ? $smFilter", [$monthStart]);
        $salesYear  = (float)db_val("SELECT COALESCE(SUM(total),0) FROM sales_invoices WHERE status='posted' AND date >= ? $smFilter", [$yearStart]);
        $invoicesMonth = (int)db_val("SELECT COUNT(*) FROM sales_invoices WHERE status='posted' AND date >= ? $smFilter", [$monthStart]);

        // Cash & bank balances = opening + GL movement
        $cashBank = db_all("SELECT a.*, COALESCE(g.net,0) AS gl_net FROM cash_bank_accounts a
            LEFT JOIN (SELECT account_id, SUM(debit - credit) AS net FROM journal_lines GROUP BY account_id) g
              ON g.account_id = a.gl_account_id WHERE a.is_active = 1 ORDER BY a.type, a.id");
        $cashTotal = 0.0; $bankTotal = 0.0;
        foreach ($cashBank as &$a) {
            $a['balance'] = round((float)$a['opening_balance'] + (float)$a['gl_net'], 2);
            if ($a['type'] === 'cash') $cashTotal += $a['balance']; else $bankTotal += $a['balance'];
        }
        unset($a);
        $cashBankIds = array_filter(array_column($cashBank, 'gl_account_id'));
        $cashBankIds = array_map('intval', $cashBankIds);
        $todayIn = 0.0; $todayOut = 0.0;
        if ($cashBankIds) {
            $inMarks = implode(',', array_fill(0, count($cashBankIds), '?'));
            $todayIn = (float)db_val("SELECT COALESCE(SUM(l.debit),0) FROM journal_lines l JOIN journal_entries e ON e.id = l.entry_id WHERE e.date = ? AND e.status = 'posted' AND l.account_id IN ($inMarks)", array_merge([$today], $cashBankIds));
            $todayOut = (float)db_val("SELECT COALESCE(SUM(l.credit),0) FROM journal_lines l JOIN journal_entries e ON e.id = l.entry_id WHERE e.date = ? AND e.status = 'posted' AND l.account_id IN ($inMarks)", array_merge([$today], $cashBankIds));
        }
        $netCashMovement = round($todayIn - $todayOut, 2);

        // Purchases this month (posted only)
        $purchasesMonth = (float)db_val("SELECT COALESCE(SUM(total),0) FROM purchase_invoices WHERE status = 'posted' AND date >= ?", [$monthStart]);
        // Salesman outstanding (goods payable) across all salesmen
        $salesmanOutstanding = (float)db_val("SELECT COALESCE(SUM(debit) - SUM(credit),0) FROM salesman_ledger");

        // AR / AP
        $receivable = (float)db_val("SELECT COALESCE(SUM(l.debit) - SUM(l.credit),0) FROM journal_lines l JOIN journal_entries e ON e.id=l.entry_id JOIN chart_of_accounts a ON a.id = l.account_id WHERE e.status IN ('posted','reversed') AND a.system_key = 'AR'");
        $payable = (float)db_val("SELECT COALESCE(SUM(l.credit) - SUM(l.debit),0) FROM journal_lines l JOIN journal_entries e ON e.id=l.entry_id JOIN chart_of_accounts a ON a.id = l.account_id WHERE e.status IN ('posted','reversed') AND a.system_key = 'AP'");

        // Plus opening balances stored on customer/supplier masters (until posted via Opening Balances wizard)
        $custOpen = (float)db_val("SELECT COALESCE(SUM(CASE WHEN opening_type='debit' THEN opening_balance ELSE -opening_balance END),0) FROM customers WHERE is_active=1");
        $supOpen = (float)db_val("SELECT COALESCE(SUM(CASE WHEN opening_type='credit' THEN opening_balance ELSE -opening_balance END),0) FROM suppliers WHERE is_active=1");

        // Production & stock
        $producedMonth = (float)db_val("SELECT COALESCE(SUM(qty_produced),0) FROM production_orders WHERE status='completed' AND completed_at >= ?", [$monthStart . ' 00:00:00']);
        $openOrders = (int)db_val("SELECT COUNT(*) FROM production_orders WHERE status IN ('draft','released')");
        $stockValue = Inventory::stockValue();
        $lowStock = Inventory::lowStock();

        // Raw material vs finished-goods separation — separate dashboards under the hood (company-custody only)
        $rmAgg = db_one("SELECT COALESCE(SUM(x.qty),0) AS qty, COALESCE(SUM(x.value),0) AS value
                         FROM (SELECT sb.product_id, SUM(sb.qty) AS qty, SUM(sb.qty * sb.avg_cost) AS value FROM stock_balances sb JOIN warehouses w ON w.id = sb.warehouse_id AND w.type <> 'salesman' GROUP BY sb.product_id) x
                         JOIN products p ON p.id = x.product_id WHERE p.kind IN ('raw','packaging')");
        $fgAgg = db_one("SELECT COALESCE(SUM(x.qty),0) AS qty, COALESCE(SUM(x.value),0) AS value
                         FROM (SELECT sb.product_id, SUM(sb.qty) AS qty, SUM(sb.qty * sb.avg_cost) AS value FROM stock_balances sb JOIN warehouses w ON w.id = sb.warehouse_id AND w.type <> 'salesman' GROUP BY sb.product_id) x
                         JOIN products p ON p.id = x.product_id WHERE p.kind = 'finished'");
        // Comprehensive today's factory calculations:
        $rmUsageToday = (float)db_val("SELECT COALESCE(SUM(qty_kg),0) FROM rm_daily_usage WHERE status = 'posted' AND usage_date = ?", [$today]);
        $rmProdToday  = (float)db_val("SELECT COALESCE(SUM(pi.qty),0) FROM production_inputs pi JOIN production_orders po ON po.id = pi.production_order_id JOIN products p ON p.id = pi.product_id WHERE po.status = 'completed' AND date(po.completed_at) = ? AND p.kind IN ('raw','packaging')", [$today]);
        $rmUsedToday = round($rmUsageToday + $rmProdToday, 3);

        $fgDailyToday = (float)db_val("SELECT COALESCE(SUM(dpi.qty),0) FROM daily_production_items dpi JOIN daily_production dp ON dp.id = dpi.run_id WHERE dp.status = 'posted' AND dp.date = ?", [$today]);
        $fgOrdersToday = (float)db_val("SELECT COALESCE(SUM(po.qty_produced),0) FROM production_orders po WHERE po.status = 'completed' AND date(po.completed_at) = ?", [$today]);
        $fgProducedToday = round($fgDailyToday + $fgOrdersToday, 3);
        $fgIssuedToday = (float)db_val("SELECT COALESCE(SUM(sii.qty),0) FROM salesman_issue_items sii JOIN salesman_issues i ON i.id = sii.issue_id WHERE date(i.date) = ?", [$today]);

        $salesCountToday = (int)db_val("SELECT COUNT(*) FROM sales_invoices WHERE status='posted' AND date = ? $smFilter", [$today]);
        $todayExpenses = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status = 'posted' AND date = ?", [$today]);
        $todaySalaries = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM payroll_payments WHERE date = ?", [$today])
                       + (float)db_val("SELECT COALESCE(SUM(amount),0) FROM salesman_salary_payments WHERE date = ?", [$today]);
        $todayExpensesAndSalaries = round($todayExpenses + $todaySalaries, 2);
        $rmLow = (int)db_val("SELECT COUNT(*) FROM products p WHERE p.is_active = 1 AND p.reorder_level > 0 AND p.kind IN ('raw','packaging') AND COALESCE((SELECT SUM(qty) FROM stock_balances sb JOIN warehouses w ON w.id = sb.warehouse_id AND w.type <> 'salesman' WHERE sb.product_id = p.id),0) <= p.reorder_level");
        $fgLow = (int)db_val("SELECT COUNT(*) FROM products p WHERE p.is_active = 1 AND p.reorder_level > 0 AND p.kind = 'finished' AND COALESCE((SELECT SUM(qty) FROM stock_balances sb JOIN warehouses w ON w.id = sb.warehouse_id AND w.type <> 'salesman' WHERE sb.product_id = p.id),0) <= p.reorder_level");
        $rmStock = (float)$rmAgg['qty']; $rmValue = (float)$rmAgg['value'];
        $fgStock = (float)$fgAgg['qty']; $fgValue = (float)$fgAgg['value'];
        $mntMonth = (float)db_val("SELECT COALESCE(SUM(total_cost),0) FROM maintenance_records WHERE status = 'posted' AND date(problem_date) >= ?", [$monthStart]);
        $mntPending = (int)db_val("SELECT COUNT(*) FROM maintenance_records WHERE status = 'pending'");
        $mntTotal = (float)db_val("SELECT COALESCE(SUM(total_cost),0) FROM maintenance_records");

        // Expenses & profit this month
        $expensesMonth = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status='posted' AND date >= ?", [$monthStart]);
        $pl = Accounting::profitAndLoss($monthStart, $today);
        $cogsMonth = (float)db_val("SELECT COALESCE(SUM(cost_total),0) FROM sales_invoices WHERE status='posted' AND date >= ?", [$monthStart]);

        // Salesman performance (this month)
        $salesmen = db_all("SELECT s.id, s.name, s.code,
            COALESCE(SUM(i.total),0) AS sales, COUNT(i.id) AS invoices
            FROM salesmen s LEFT JOIN sales_invoices i ON i.salesman_id = s.id AND i.status='posted' AND i.date >= ?
            WHERE s.is_active = 1 GROUP BY s.id ORDER BY sales DESC LIMIT 8", [$monthStart]);

        // Salesman section — aggregate stock value kept in salesman warehouses
        $smCount = (int)db_val("SELECT COUNT(*) FROM salesmen WHERE is_active = 1");
        $smStockValue = (float)db_val("SELECT COALESCE(SUM(sb.qty * sb.avg_cost),0) FROM stock_balances sb JOIN warehouses w ON w.id = sb.warehouse_id WHERE w.type = 'salesman'");

        // Collections today (receipts)
        $collectionsToday = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM receipts WHERE date = ?", [$today]) + (float)db_val("SELECT COALESCE(SUM(credit),0) FROM salesman_ledger WHERE doc_type IN ('payment','receipt') AND date = ?", [$today]);

        // Overdue credit invoices
        $overdue = db_all("SELECT i.id, i.invoice_no, i.date, i.due_date, i.total, c.name AS customer
            FROM sales_invoices i JOIN customers c ON c.id = i.customer_id
            WHERE i.status='posted' AND i.payment_type='credit' AND i.due_date IS NOT NULL AND i.due_date < ?
            " . ($smFilter ? 'AND i.salesman_id = ' . (int)$mySm . ' ' : '') . "
            ORDER BY i.due_date ASC LIMIT 10", [$today]);

        // Pending work submitted today is not posted yet, but it must be visible on the
        // live summary. Otherwise the Owner sees zeroes after a Manager submits a
        // production/receipt/collection request and assumes nothing was entered.
        $pendingToday = self::pendingTodaySummary($today);

        // Real-time alerts — evaluated on dashboard load, deduped per record per day
        try { Notifications::checkLowStock(); } catch (Throwable $e) { error_log('low stock notify: ' . $e->getMessage()); }
        try { Notifications::checkOutOfStock(); } catch (Throwable $e) { error_log('out of stock notify: ' . $e->getMessage()); }
        try { Notifications::checkSalesmanOutstanding(); } catch (Throwable $e) { error_log('outstanding notify: ' . $e->getMessage()); }
        try { Notifications::checkOverdue(); } catch (Throwable $e) { error_log('overdue notify: ' . $e->getMessage()); }
        $pendingApprovals = Approvals::pendingCount();

        // Low stock shown only to stock/sales roles, AR etc to finance roles — keep dashboard role-agnostic but simple
        $title = 'Dashboard';
        view('dashboard/index', compact('today','salesToday','salesCountToday','todayExpensesAndSalaries','salesMonth','salesYear','invoicesMonth','cashBank','cashTotal','bankTotal','todayIn','todayOut','netCashMovement','receivable','payable','custOpen','supOpen','producedMonth','openOrders','stockValue','lowStock','expensesMonth','pl','cogsMonth','salesmen','collectionsToday','overdue','monthStart','salesmanScope','rmStock','rmValue','rmUsedToday','rmLow','fgStock','fgValue','fgProducedToday','fgIssuedToday','fgLow','mntMonth','mntPending','mntTotal','pendingApprovals','purchasesMonth','salesmanOutstanding','smCount','smStockValue','pendingToday'));
    }

    /** Pending create/edit requests filed today, summarized for the live factory strip. */
    private static function pendingTodaySummary(string $today): array {
        $out = [
            'count' => 0, 'edit_count' => 0, 'amount' => 0.0,
            'production_packets' => 0.0, 'rm_kg' => 0.0,
            'receipt_amount' => 0.0, 'collection_amount' => 0.0,
            'issue_packets' => 0.0, 'loan_amount' => 0.0, 'raw_amount' => 0.0,
        ];
        try {
            $rows = db_all("SELECT request_type, payload, amount FROM create_change_requests
                            WHERE status = 'pending' AND date(requested_at) = ?", [$today]);
            foreach ($rows as $row) {
                $out['count']++;
                $type = (string)$row['request_type'];
                $amount = (float)$row['amount'];
                $out['amount'] += $amount;
                $payload = json_decode((string)$row['payload'], true);
                $payload = is_array($payload) ? $payload : [];

                if ($type === 'receipt') {
                    $out['receipt_amount'] += $amount;
                } elseif ($type === 'salesman_collection') {
                    $out['collection_amount'] += $amount;
                } elseif ($type === 'dasti_loan') {
                    $out['loan_amount'] += $amount;
                } elseif ($type === 'raw_restock') {
                    $out['raw_amount'] += $amount;
                } elseif ($type === 'salesman_issue') {
                    $out['issue_packets'] += (float)($payload['paid_qty'] ?? 0) + (float)($payload['bonus_qty'] ?? 0);
                } elseif ($type === 'production') {
                    foreach ((array)($payload['items']['qty'] ?? []) as $q) $out['production_packets'] += (float)$q;

                    $rmKg = 0.0;
                    foreach ((array)($payload['rm_items']['qty_kg'] ?? []) as $q) $rmKg += (float)$q;
                    if ($rmKg <= 0 && (!empty($payload['auto_deduct_bom']) || isset($payload['auto_deduct']))) {
                        foreach ((array)($payload['items']['product_id'] ?? []) as $i => $pid) {
                            $pid = (int)$pid;
                            $q = (float)(($payload['items']['qty'] ?? [])[$i] ?? 0);
                            if ($pid <= 0 || $q <= 0) continue;
                            $bom = db_one('SELECT id, output_qty FROM bills_of_materials WHERE product_id = ? AND is_active = 1 LIMIT 1', [$pid]);
                            if (!$bom) continue;
                            $ratio = (float)$bom['output_qty'] > 0 ? $q / (float)$bom['output_qty'] : $q;
                            foreach (db_all('SELECT material_id, qty FROM bom_lines WHERE bom_id = ?', [(int)$bom['id']]) as $line) {
                                $rmKg += (float)$line['qty'] * $ratio;
                            }
                        }
                    }
                    $out['rm_kg'] += $rmKg;
                }
            }
        } catch (Throwable $e) {
            // Older installs may not have the create-queue table yet; the live posted
            // figures above still work, and the runtime migration adds it on first submit.
        }
        try {
            $out['edit_count'] = (int)db_val("SELECT COUNT(*) FROM edit_change_requests
                WHERE status = 'pending' AND date(requested_at) = ?", [$today]);
        } catch (Throwable $e) {}
        $out['amount'] = round($out['amount'], 2);
        $out['production_packets'] = round($out['production_packets'], 3);
        $out['rm_kg'] = round($out['rm_kg'], 3);
        return $out;
    }
}
