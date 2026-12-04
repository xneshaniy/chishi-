<?php
/**
 * E2E test for Invoice-Wise Salesman Expenses & Collection:
 *  1. Issue Rs 50,000 and Rs 20,000 invoices for Salesman A.
 *  2. Record & approve Rs 8,000 expenses against Rs 50,000 invoice (company-paid & salesman-paid).
 *  3. Confirm Invoice 1 outstanding = Rs 42,000, Invoice 2 = Rs 20,000.
 *  4. Receive Rs 10,000 allocated to Invoice 1 -> Invoice 1 = Rs 32,000, Invoice 2 = Rs 20,000.
 *  5. Verify duplicate approvals and over-deductions are blocked.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Database.php';
require_once __DIR__ . '/../app/core/helpers.php';
require_once __DIR__ . '/../app/services/Inventory.php';
require_once __DIR__ . '/../app/services/Accounting.php';
require_once __DIR__ . '/../app/services/Posting.php';

function assert_eq($actual, $expected, string $label): void {
    if (abs((float)$actual - (float)$expected) > 0.01) {
        fwrite(STDERR, "FAIL [$label]: expected $expected, got $actual\n");
        exit(1);
    }
    echo "PASS [$label]: $actual\n";
}

function invoice_remaining(int $issueId): float {
    $orig = (float)db_val('SELECT total_payable FROM salesman_issues WHERE id = ?', [$issueId]);
    $exp  = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM salesman_expenses WHERE salesman_issue_id = ? AND status = 'posted'", [$issueId]);
    $pay  = (float)db_val("SELECT COALESCE(SUM(spa.amount),0) FROM salesman_payment_allocations spa JOIN salesman_payments sp ON sp.id = spa.payment_id WHERE spa.issue_id = ? AND sp.status = 'posted'", [$issueId]);
    $ret  = (float)db_val("SELECT COALESCE(SUM(sii.line_payable),0) FROM salesman_issue_items sii JOIN salesman_issues ri ON ri.id = sii.issue_id WHERE ri.related_issue_id = ? AND ri.issue_type = 'salesman_return' AND ri.status <> 'reversed' AND COALESCE(sii.return_condition,'good') <> 'damaged'", [$issueId]);
    return round($orig - $exp - $pay - $ret, 2);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sqlite.sql'));
Database::setPdo($pdo);

$accounts = [
    ['1000', 'Cash', 'asset', 'CASH'],
    ['1200', 'SM_RECEIVABLE', 'asset', 'SM_RECEIVABLE'],
    ['1300', 'INVENTORY', 'asset', 'INVENTORY'],
    ['4000', 'SALES', 'revenue', 'SALES'],
    ['5000', 'COGS', 'expense', 'COGS'],
    ['5200', 'Salesman Expenses', 'expense', 'SM_EXPENSE'],
];
$cashGlId = 0; $expGlId = 0;
foreach ($accounts as [$code, $name, $type, $sys]) {
    $aid = db_insert('chart_of_accounts', ['code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $sys, 'is_active' => 1]);
    if ($sys === 'CASH') $cashGlId = $aid;
    if ($sys === 'SM_EXPENSE') $expGlId = $aid;
}
$cashAcctId = db_insert('cash_bank_accounts', ['name' => 'Main Cash', 'type' => 'cash', 'gl_account_id' => $cashGlId, 'is_active' => 1]);
db_insert('expense_categories', ['name' => 'Salesman Expenses', 'gl_account_id' => $expGlId]);

$fyId = db_insert('fiscal_years', ['name' => 'FY 2026-27', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_closed' => 0]);
db_insert('fiscal_periods', ['fiscal_year_id' => $fyId, 'name' => 'Nov 2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
$branchId = db_insert('branches', ['code' => 'BR-1', 'name' => 'Main Branch', 'is_main' => 1, 'is_active' => 1]);
$mainWh = db_insert('warehouses', ['branch_id' => $branchId, 'code' => 'WH-MAIN', 'name' => 'Main Warehouse', 'type' => 'warehouse', 'is_default' => 1, 'is_active' => 1]);
$vanWh  = db_insert('warehouses', ['branch_id' => $branchId, 'code' => 'WH-SM-A', 'name' => 'Salesman A Van', 'type' => 'salesman', 'is_default' => 0, 'is_active' => 1]);
$unitId = db_insert('units', ['name' => 'Packets', 'short' => 'Pkt']);
$prodId = db_insert('products', ['sku' => 'FG-1', 'name' => 'Brand 1', 'kind' => 'finished', 'unit_id' => $unitId, 'sale_price' => 120, 'issue_rate' => 100, 'is_active' => 1]);
$smId   = db_insert('salesmen', ['code' => 'SM-A', 'name' => 'Salesman A', 'warehouse_id' => $vanWh, 'is_active' => 1]);

Inventory::receive($prodId, $mainWh, 1000, 60.0, 'opening', 'opening', 1);

// 1 & 2: Issue Rs 50,000 (500 @ 100) and Rs 20,000 (200 @ 100)
$inv1 = db_insert('salesman_issues', ['issue_no' => 'SI-50K', 'salesman_id' => $smId, 'from_warehouse_id' => $mainWh, 'date' => '2026-11-28', 'status' => 'posted', 'issue_type' => 'credit_issue', 'total_payable' => 50000, 'created_at' => '2026-11-28 09:00:00']);
db_insert('salesman_issue_items', ['issue_id' => $inv1, 'product_id' => $prodId, 'paid_qty' => 500, 'bonus_qty' => 0, 'qty' => 500, 'unit_cost' => 60, 'issue_rate' => 100, 'line_payable' => 50000, 'bonus_cost' => 0]);
Posting::postSalesmanIssue($inv1);

$inv2 = db_insert('salesman_issues', ['issue_no' => 'SI-20K', 'salesman_id' => $smId, 'from_warehouse_id' => $mainWh, 'date' => '2026-11-28', 'status' => 'posted', 'issue_type' => 'credit_issue', 'total_payable' => 20000, 'created_at' => '2026-11-28 09:30:00']);
db_insert('salesman_issue_items', ['issue_id' => $inv2, 'product_id' => $prodId, 'paid_qty' => 200, 'bonus_qty' => 0, 'qty' => 200, 'unit_cost' => 60, 'issue_rate' => 100, 'line_payable' => 20000, 'bonus_cost' => 0]);
Posting::postSalesmanIssue($inv2);

assert_eq(invoice_remaining($inv1), 50000, 'Inv1 initial outstanding');
assert_eq(invoice_remaining($inv2), 20000, 'Inv2 initial outstanding');

// 3-6: Record & approve Rs 5,000 company-paid + Rs 3,000 salesman-paid expenses against Inv1 (= Rs 8,000)
$exp1 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-28',
    'expense_type' => 'vehicle', 'amount' => 5000, 'description' => 'Petrol',
    'payment_type' => 'cash', 'account_id' => $cashAcctId, 'paid_from' => 'company',
    'status' => 'approved', 'created_at' => '2026-11-28 10:00:00',
]);
Posting::postSalesmanExpense($exp1);
// Duplicate approval call must be idempotent (no second journal entry)
Posting::postSalesmanExpense($exp1);

$exp2 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-28',
    'expense_type' => 'food', 'amount' => 3000, 'description' => 'Food',
    'payment_type' => 'cash', 'account_id' => null, 'paid_from' => 'collection',
    'status' => 'approved', 'created_at' => '2026-11-28 10:05:00',
]);
Posting::postSalesmanExpense($exp2);

assert_eq(invoice_remaining($inv1), 42000, 'Inv1 after Rs 8,000 approved expenses');
assert_eq(invoice_remaining($inv2), 20000, 'Inv2 unchanged after Inv1 expenses');
assert_eq(db_val("SELECT COUNT(*) FROM journal_entries WHERE reference_type='salesman_expense'"), 2, 'Exactly 2 expense journal entries posted (no duplicate)');

// Verify company cash credited once for Rs 5,000 (not for Rs 3,000 salesman-paid)
$cashCredit = (float)db_val("SELECT COALESCE(SUM(jl.credit),0) FROM journal_lines jl JOIN journal_entries je ON je.id=jl.entry_id WHERE je.reference_type='salesman_expense' AND jl.account_id=?", [$cashGlId]);
assert_eq($cashCredit, 5000, 'Company cash credited only for company-paid Rs 5,000');

// 7-9: Receive Rs 10,000 against Inv1
$pid = db_insert('salesman_payments', [
    'salesman_id' => $smId, 'date' => '2026-11-28', 'total_amount' => 10000,
    'cash_amount' => 10000, 'bank_amount' => 0, 'cash_account_id' => $cashAcctId,
    'payment_method' => 'cash', 'status' => 'posted', 'idem_key' => 'test-pay-1',
    'created_at' => '2026-11-28 11:00:00',
]);
db_insert('salesman_payment_allocations', ['payment_id' => $pid, 'issue_id' => $inv1, 'salesman_id' => $smId, 'amount' => 10000, 'created_at' => '2026-11-28 11:00:00']);

assert_eq(invoice_remaining($inv1), 32000, 'Inv1 after Rs 10,000 payment (42,000 - 10,000)');
assert_eq(invoice_remaining($inv2), 20000, 'Inv2 remains Rs 20,000');

// 11: Over-deduction blocked (Rs 35,000 > Rs 32,000 remaining)
$overExp = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-28',
    'expense_type' => 'other', 'amount' => 35000, 'description' => 'Too big',
    'payment_type' => 'cash', 'account_id' => null, 'paid_from' => 'collection',
    'status' => 'approved', 'created_at' => '2026-11-28 12:00:00',
]);
$blocked = false;
try {
    Posting::postSalesmanExpense($overExp);
} catch (RuntimeException $ex) {
    $blocked = true;
    echo "PASS [Over-deduction blocked]: " . $ex->getMessage() . "\n";
}
if (!$blocked) {
    fwrite(STDERR, "FAIL [Over-deduction guard]: Rs 35,000 should have been blocked\n");
    exit(1);
}
echo "ALL INVOICE EXPENSE TESTS PASSED!\n";
