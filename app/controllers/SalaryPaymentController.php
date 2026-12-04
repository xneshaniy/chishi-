<?php
/**
 * Salary Payment Record — dedicated tab for viewing and paying employee salaries.
 * Reuses existing payroll / payroll_payments / employee_advances tables and the Owner Approval flow.
 * No new database tables; no duplicate salary module.
 */
final class SalaryPaymentController {

    /* ============ Main view: salary payment records with filters ============ */

    public static function index(): void {
        $month   = inp('month');      // YYYY-MM
        $year    = inp('year');       // YYYY
        $weekStart = inp('week_start'); // YYYY-MM-DD
        $weekEnd   = inp('week_end');     // YYYY-MM-DD
        $search  = trim(inp('q'));
        $status  = in_array(inp('status'), ['all', 'paid', 'unpaid', 'partial'], true) ? inp('status') : 'all';

        // ---------- Determine date range from filters ----------
        $from = null; $to = null; $periodLabel = '';

        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $from = $month . '-01';
            $to   = date('Y-m-t', strtotime($from));
            $periodLabel = date('F Y', strtotime($from));
        } elseif ($weekStart && $weekEnd) {
            $from = $weekStart;
            $to   = $weekEnd;
            $periodLabel = date_display($from) . ' → ' . date_display($to);
        } elseif ($year && preg_match('/^\d{4}$/', $year)) {
            $from = $year . '-01-01';
            $to   = $year . '-12-31';
            $periodLabel = $year;
        } else {
            $from = date('Y-m-01');
            $to   = date('Y-m-t');
            $periodLabel = date('F Y');
        }

        // ---------- Fetch payroll records for the period ----------
        $sql = 'SELECT p.*, e.name AS employee, e.code, e.photo_path, e.salary_type,
                       e.salary_frequency, e.join_date
                FROM payroll p
                JOIN employees e ON e.id = p.employee_id
                WHERE p.period_start >= ? AND p.period_end <= ?';
        $params = [$from, $to];

        if ($search !== '') {
            $sql .= ' AND (e.name LIKE ? OR e.code LIKE ?)';
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $sql .= ' ORDER BY e.name';
        $rows = db_all($sql, $params);

        // ---------- Advance balances per employee ----------
        $advanceBalances = [];
        foreach (db_all("SELECT employee_id,
                                COALESCE(SUM(amount),0) AS total_advance,
                                COALESCE(SUM(deducted),0) AS total_deducted
                         FROM employee_advances
                         WHERE status = 'disbursed'
                         GROUP BY employee_id") as $a) {
            $advanceBalances[(int)$a['employee_id']] = [
                'total'   => (float)$a['total_advance'],
                'deducted'=> (float)$a['total_deducted'],
                'outstanding' => round((float)$a['total_advance'] - (float)$a['total_deducted'], 2),
            ];
        }

        // ---------- Advance already deducted in this payslip ----------
        $advanceDeductedInPayslip = [];
        foreach (db_all("SELECT payroll_id, COALESCE(SUM(amount),0) AS adv_deducted
                         FROM payroll_deductions
                         WHERE source_type = 'advance'
                         GROUP BY payroll_id") as $d) {
            $advanceDeductedInPayslip[(int)$d['payroll_id']] = (float)$d['adv_deducted'];
        }

        // ---------- Compute display status & dashboard stats ----------
        $totalGenerated = 0.0; $totalPaid = 0.0; $totalRemaining = 0.0;
        $totalUnpaid = 0.0; $totalPartial = 0.0; $totalAdvanceOutstanding = 0.0;
        $paidCount = 0; $unpaidCount = 0; $partialCount = 0;
        $filtered = [];

        foreach ($rows as $r) {
            $empId = (int)$r['employee_id'];
            $net  = (float)$r['net_pay'];
            $paid = (float)$r['amount_paid'];
            $rem  = round(max(0, $net - $paid), 2);
            $adv  = $advanceBalances[$empId] ?? ['total'=>0,'deducted'=>0,'outstanding'=>0];
            $advOutstanding = $adv['outstanding'];
            $advDeductedThisPeriod = $advanceDeductedInPayslip[(int)$r['id']] ?? 0.0;
            $gross = round((float)$r['basic'] + (float)$r['allowances'] + (float)$r['overtime'] + (float)$r['bonus'], 2);

            if ($r['status'] === 'reversed') {
                $dispStatus = 'reversed';
            } elseif ($r['status'] === 'paid' || $rem <= 0.005) {
                $dispStatus = 'paid';   $paidCount++;
            } elseif ($paid > 0.005) {
                $dispStatus = 'partial'; $partialCount++;
                $totalPartial += $rem;
            } else {
                $dispStatus = 'unpaid';  $unpaidCount++;
                $totalUnpaid += $net;
            }

            if ($status === 'all' || $dispStatus === $status) {
                $r['disp_status'] = $dispStatus;
                $r['remaining']   = $rem;
                $r['gross']       = $gross;
                $r['adv_outstanding'] = $advOutstanding;
                $r['adv_deducted_this_period'] = $advDeductedThisPeriod;
                $filtered[] = $r;
            }

            // Reversed payslips must not inflate live totals.
            if ($r['status'] === 'reversed') { continue; }

            $totalGenerated += $net;
            $totalPaid      += $paid;
            $totalRemaining += $rem;
        }

        // Advance outstanding is a per-employee balance — count each employee once.
        $advanceSeen = [];
        foreach ($rows as $r) {
            $empId = (int)$r['employee_id'];
            if (isset($advanceSeen[$empId])) { continue; }
            $advanceSeen[$empId] = true;
            $totalAdvanceOutstanding += (float)($advanceBalances[$empId]['outstanding'] ?? 0);
        }

        // ---------- Salary payments already awaiting Owner/Admin approval ----------
        $pendingPay = [];
        foreach (db_all("SELECT pp.payroll_id, SUM(pp.amount) AS amt
                         FROM payroll_payments pp
                         JOIN payroll p ON p.id = pp.payroll_id
                         WHERE pp.status = 'pending' AND p.period_start >= ? AND p.period_end <= ?
                         GROUP BY pp.payroll_id", [$from, $to]) as $pp) {
            $pendingPay[(int)$pp['payroll_id']] = (float)$pp['amt'];
        }

        // Distinct employees represented in the range (a custom range can contain several periods)
        $employeeIds = [];
        foreach ($rows as $r) { $employeeIds[(int)$r['employee_id']] = true; }

        // ---------- Cash/bank accounts for payment modal ----------
        $accounts = db_all("SELECT id, name, type FROM cash_bank_accounts
                            WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0
                            ORDER BY type, name");

        view('salary/payments', [
            'rows' => $filtered,
            'pendingPay' => $pendingPay,
            'from' => $from, 'to' => $to, 'periodLabel' => $periodLabel,
            'month' => $month, 'year' => $year,
            'weekStart' => $weekStart, 'weekEnd' => $weekEnd,
            'search' => $search, 'status' => $status,
            'totalGenerated' => round($totalGenerated, 2),
            'totalPaid' => round($totalPaid, 2),
            'totalRemaining' => round($totalRemaining, 2),
            'totalUnpaid' => round($totalUnpaid, 2),
            'totalPartial' => round($totalPartial, 2),
            'totalAdvanceOutstanding' => round($totalAdvanceOutstanding, 2),
            'paidCount' => $paidCount, 'unpaidCount' => $unpaidCount, 'partialCount' => $partialCount,
            'employeeCount' => count($employeeIds),
            'accounts' => $accounts,
            'title' => __('Salary Payment Record'),
        ]);
    }

    /* ============ Record a salary payment (creates pending + approval request) ============ */

    public static function pay(): void {
        require_post(); csrf_verify();

        $payrollId = intv(inp('payroll_id'));
        $amount    = round(num(inp('amount')), 2);
        $date      = inp('date', today());
        $accountId = intv(inp('account_id'));
        $notes     = trim(inp('notes'));

        $p = db_one('SELECT p.*, e.name AS employee, e.id AS employee_id FROM payroll p
                     JOIN employees e ON e.id = p.employee_id WHERE p.id = ?', [$payrollId]);
        if (!$p) { flash('error', __('Salary record not found.')); redirect('salary-payments'); }
        if (!in_array($p['status'], ['draft', 'partial'], true)) {
            flash('error', __('Only draft or partially paid payslips can be submitted for payment.'));
            redirect('salary-payments');
        }

        $net       = (float)$p['net_pay'];
        $paidBefore= (float)$p['amount_paid'];
        $remaining = round(max(0, $net - $paidBefore), 2);

        if ($amount <= 0) {
            flash('error', __('Payment amount must be positive.'));
            redirect('salary-payments');
        }
        if ($amount > $remaining + 0.005) {
            flash('error', __('Payment exceeds remaining payable (') . money($remaining) . ').');
            redirect('salary-payments');
        }
        if (!$accountId) {
            flash('error', __('Select cash or bank account.'));
            redirect('salary-payments');
        }

        // Prevent duplicate pending payment for same payroll
        if (db_val("SELECT 1 FROM payroll_payments WHERE payroll_id = ? AND status = 'pending' LIMIT 1", [$payrollId])) {
            flash('error', __('A payment for this salary is already awaiting approval.'));
            redirect('salary-payments');
        }

        $uid = (int)($_SESSION['user_id'] ?? 0);

        Database::transaction(function () use ($payrollId, $amount, $date, $accountId, $notes, $p, $uid, &$ppId) {
            $ppId = db_insert('payroll_payments', [
                'payroll_id' => $payrollId,
                'date'       => $date,
                'amount'     => $amount,
                'account_id' => $accountId,
                'notes'      => $notes ?: null,
                'status'     => 'pending',
                'requested_by' => $uid,
                'created_at' => now_local(),
            ]);
            Approvals::create('payroll_payment', 'payroll_payments', $ppId, $amount,
                'Salary payment ' . date_display($p['period_start']) . ' → ' . date_display($p['period_end']) . ' — ' . $p['employee'],
                $uid);
        });

        audit('request', 'payroll_payments', $ppId, 'Salary payment of Rs ' . number_format($amount, 2) . ' submitted for approval');
        flash('success', __('Salary payment submitted — Owner/Admin must approve it before the journal posts.'));
        redirect('salary-payments');
    }

    /* ============ Payment history for one salary record ============ */

    public static function paymentHistory(): void {
        $payrollId = intv(inp('id'));
        $p = db_one('SELECT p.*, e.name AS employee, e.code, e.salary_type, e.salary_frequency, e.photo_path
                     FROM payroll p JOIN employees e ON e.id = p.employee_id WHERE p.id = ?', [$payrollId]);
        if (!$p) { flash('error', __('Salary record not found.')); redirect('salary-payments'); }

        $payments = db_all("SELECT pp.*, cb.name AS account, cb.type AS account_type, u.full_name AS recorded_by
                            FROM payroll_payments pp
                            LEFT JOIN cash_bank_accounts cb ON cb.id = pp.account_id
                            LEFT JOIN users u ON u.id = pp.requested_by
                            WHERE pp.payroll_id = ?
                            ORDER BY pp.date DESC, pp.id DESC", [$payrollId]);

        // Advance history for this employee
        $advances = db_all("SELECT * FROM employee_advances WHERE employee_id = ? ORDER BY date DESC, id DESC", [(int)$p['employee_id']]);

        view('salary/payment-history', [
            'p' => $p, 'payments' => $payments, 'advances' => $advances,
            'title' => __('Payment History — ') . $p['employee'],
        ]);
    }
}
