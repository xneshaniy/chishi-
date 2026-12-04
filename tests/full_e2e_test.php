<?php
/**
 * COMPREHENSIVE END-TO-END TEST — Salesman Invoice-Wise Accounting
 *
 * Scenario (from Section 8 requirements):
 *  1. Goods Issue Invoice INV-001 for Rs. 50,000 (500 pkts @ Rs 100)
 *  2. Goods Issue Invoice INV-002 for Rs. 20,000 (200 pkts @ Rs 100)
 *  3. Record Rs. 8,000 total expenses against INV-001:
 *       - Food Rs 2,000 (company cash)
 *       - Vehicle Petrol Rs 3,000 (salesman collection)
 *       - Challan Rs 1,000 (company cash)
 *       - Maintenance Rs 2,000 (salesman collection)
 *  4. Record Rs. 10,000 money collection against INV-001 (cash)
 *  5. Record Rs. 3,000 accepted goods return credit against INV-001 (30 pkts @ Rs 100)
 *  6. Verify INV-001 balance = 50,000 - 8,000 - 10,000 - 3,000 = Rs. 29,000
 *  7. Verify INV-002 remains Rs. 20,000
 *  8. Verify every transaction in its own section (separate DB records)
 *  9. Verify all transactions appear in invoice statement
 * 10. Verify no duplicate accounting entries
 * 11. Verify stock movements correct
 * 12. Verify 6 expense categories accepted
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Database.php';
require_once __DIR__ . '/../app/core/helpers.php';
require_once __DIR__ . '/../app/services/Inventory.php';
require_once __DIR__ . '/../app/services/Accounting.php';
require_once __DIR__ . '/../app/services/Posting.php';

$passed = 0; $failed = 0;

function assert_eq($actual, $expected, string $label): void {
    global $passed, $failed;
    if (abs((float)$actual - (float)$expected) > 0.01) {
        fwrite(STDERR, "FAIL [$label]: expected $expected, got $actual\n");
        $failed++;
        return;
    }
    echo "PASS [$label]: $actual\n";
    $passed++;
}

function assert_true(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if (!$cond) {
        fwrite(STDERR, "FAIL [$label]: $detail\n");
        $failed++;
        return;
    }
    echo "PASS [$label]\n";
    $passed++;
}

function invoice_remaining(int $issueId): float {
    $orig = (float)db_val('SELECT total_payable FROM salesman_issues WHERE id = ?', [$issueId]);
    $exp  = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM salesman_expenses WHERE salesman_issue_id = ? AND status = 'posted'", [$issueId]);
    $pay  = (float)db_val("SELECT COALESCE(SUM(spa.amount),0) FROM salesman_payment_allocations spa JOIN salesman_payments sp ON sp.id = spa.payment_id WHERE spa.issue_id = ? AND sp.status = 'posted'", [$issueId]);
    $ret  = (float)db_val("SELECT COALESCE(SUM(sii.line_payable),0) FROM salesman_issue_items sii JOIN salesman_issues ri ON ri.id = sii.issue_id WHERE ri.related_issue_id = ? AND ri.issue_type = 'salesman_return' AND ri.status <> 'reversed' AND COALESCE(sii.return_condition,'good') <> 'damaged'", [$issueId]);
    return round($orig - $exp - $pay - $ret, 2);
}

// ----- Setup: SQLite in-memory DB with full schema -----
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sqlite.sql'));
Database::setPdo($pdo);

// ----- Seed Accounts -----
$accounts = [
    ['1000', 'Cash',              'asset',   'CASH'],
    ['1200', 'SM_RECEIVABLE',     'asset',   'SM_RECEIVABLE'],
    ['1300', 'INVENTORY',         'asset',   'INVENTORY'],
    ['4000', 'SALES',             'revenue', 'SALES'],
    ['4100', 'SALES_RETURNS',     'revenue', 'SALES_RETURNS'],
    ['5000', 'COGS',              'expense', 'COGS'],
    ['5100', 'PROMO',             'expense', 'PROMO'],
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
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 1000, 'Initial Main WH stock');

echo "\n=== STEP 1: Goods Issue Invoice INV-001 (Rs.50,000 = 500 pkts @ Rs.100) ===\n";
$inv1 = db_insert('salesman_issues', ['issue_no' => 'INV-001', 'salesman_id' => $smId, 'from_warehouse_id' => $mainWh, 'date' => '2026-11-29', 'status' => 'posted', 'issue_type' => 'credit_issue', 'total_payable' => 50000, 'created_at' => '2026-11-29 09:00:00']);
db_insert('salesman_issue_items', ['issue_id' => $inv1, 'product_id' => $prodId, 'paid_qty' => 500, 'bonus_qty' => 0, 'qty' => 500, 'unit_cost' => 60, 'issue_rate' => 100, 'line_payable' => 50000, 'bonus_cost' => 0]);
Posting::postSalesmanIssue($inv1);

assert_eq(invoice_remaining($inv1), 50000, 'INV-001 initial outstanding');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 500, 'Main WH after INV-001 (1000 - 500)');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $vanWh]), 500, 'Salesman van after INV-001');

echo "\n=== STEP 2: Goods Issue Invoice INV-002 (Rs.20,000 = 200 pkts @ Rs.100) ===\n";
$inv2 = db_insert('salesman_issues', ['issue_no' => 'INV-002', 'salesman_id' => $smId, 'from_warehouse_id' => $mainWh, 'date' => '2026-11-29', 'status' => 'posted', 'issue_type' => 'credit_issue', 'total_payable' => 20000, 'created_at' => '2026-11-29 09:30:00']);
db_insert('salesman_issue_items', ['issue_id' => $inv2, 'product_id' => $prodId, 'paid_qty' => 200, 'bonus_qty' => 0, 'qty' => 200, 'unit_cost' => 60, 'issue_rate' => 100, 'line_payable' => 20000, 'bonus_cost' => 0]);
Posting::postSalesmanIssue($inv2);

assert_eq(invoice_remaining($inv2), 20000, 'INV-002 initial outstanding');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 300, 'Main WH after INV-002 (500 - 200)');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $vanWh]), 700, 'Salesman van after INV-002 (500 + 200)');

echo "\n=== STEP 3: Record Rs.8,000 expenses against INV-001 (4 categories) ===\n";

// 3a. Food & Meals — Rs 2,000 — Company Cash
$e1 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'food', 'amount' => 2000, 'description' => 'Lunch for route',
    'payment_type' => 'cash', 'account_id' => $cashAcctId, 'paid_from' => 'company',
    'status' => 'approved', 'created_at' => '2026-11-29 10:00:00',
]);
Posting::postSalesmanExpense($e1);

// 3b. Vehicle Petrol — Rs 3,000 — Salesman Collection
$e2 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'vehicle', 'amount' => 3000, 'description' => 'Diesel for van',
    'payment_type' => 'cash', 'account_id' => null, 'paid_from' => 'collection',
    'status' => 'approved', 'created_at' => '2026-11-29 10:05:00',
]);
Posting::postSalesmanExpense($e2);

// 3c. Vehicle Challan — Rs 1,000 — Company Cash
$e3 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'challan', 'amount' => 1000, 'description' => 'Traffic fine LEA-1234',
    'payment_type' => 'cash', 'account_id' => $cashAcctId, 'paid_from' => 'company',
    'status' => 'approved', 'created_at' => '2026-11-29 10:10:00',
]);
Posting::postSalesmanExpense($e3);

// 3d. Vehicle Maintenance — Rs 2,000 — Salesman Collection
$e4 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'maintenance', 'amount' => 2000, 'description' => 'Tyre replacement',
    'payment_type' => 'cash', 'account_id' => null, 'paid_from' => 'collection',
    'status' => 'approved', 'created_at' => '2026-11-29 10:15:00',
]);
Posting::postSalesmanExpense($e4);

// Duplicate approval must be idempotent
Posting::postSalesmanExpense($e1);

$totalExp = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM salesman_expenses WHERE salesman_issue_id = ? AND status = 'posted'", [$inv1]);
assert_eq($totalExp, 8000, 'Total expenses against INV-001');
assert_eq(invoice_remaining($inv1), 42000, 'INV-001 after Rs 8,000 expenses');
assert_eq(invoice_remaining($inv2), 20000, 'INV-002 unchanged after INV-001 expenses');

// Verify 4 expense journal entries (not 5 — duplicate e1 must NOT create extra)
$jCount = (int)db_val("SELECT COUNT(*) FROM journal_entries WHERE reference_type='salesman_expense'");
assert_eq($jCount, 4, 'Exactly 4 expense journal entries (no duplicate)');

// Verify company cash credited only for company-paid: food Rs 2,000 + challan Rs 1,000 = Rs 3,000
$cashCredit = (float)db_val("SELECT COALESCE(SUM(jl.credit),0) FROM journal_lines jl JOIN journal_entries je ON je.id=jl.entry_id WHERE je.reference_type='salesman_expense' AND jl.account_id=?", [$cashGlId]);
assert_eq($cashCredit, 3000, 'Company cash credited Rs 3,000 (food 2k + challan 1k)');

// Verify expense categories are correct
assert_eq(db_val("SELECT COUNT(*) FROM salesman_expenses WHERE expense_type='food' AND salesman_issue_id=?", [$inv1]), 1, 'Food expense exists');
assert_eq(db_val("SELECT COUNT(*) FROM salesman_expenses WHERE expense_type='vehicle' AND salesman_issue_id=?", [$inv1]), 1, 'Vehicle expense exists');
assert_eq(db_val("SELECT COUNT(*) FROM salesman_expenses WHERE expense_type='challan' AND salesman_issue_id=?", [$inv1]), 1, 'Challan expense exists');
assert_eq(db_val("SELECT COUNT(*) FROM salesman_expenses WHERE expense_type='maintenance' AND salesman_issue_id=?", [$inv1]), 1, 'Maintenance expense exists');

echo "\n=== STEP 4: Record Rs 10,000 money collection against INV-001 ===\n";
$pid = db_insert('salesman_payments', [
    'salesman_id' => $smId, 'date' => '2026-11-29', 'total_amount' => 10000,
    'cash_amount' => 10000, 'bank_amount' => 0, 'cash_account_id' => $cashAcctId,
    'payment_method' => 'cash', 'status' => 'posted', 'idem_key' => 'coll-001',
    'created_at' => '2026-11-29 11:00:00',
]);
db_insert('salesman_payment_allocations', ['payment_id' => $pid, 'issue_id' => $inv1, 'salesman_id' => $smId, 'amount' => 10000, 'created_at' => '2026-11-29 11:00:00']);

assert_eq(invoice_remaining($inv1), 32000, 'INV-001 after Rs 10,000 collection (42k - 10k)');
assert_eq(invoice_remaining($inv2), 20000, 'INV-002 still Rs 20,000');

echo "\n=== STEP 5: Record Rs 3,000 accepted goods return credit against INV-001 ===\n";
$retId = db_insert('salesman_issues', [
    'issue_no' => 'SRT-001', 'salesman_id' => $smId, 'from_warehouse_id' => $vanWh,
    'date' => '2026-11-29', 'status' => 'posted', 'issue_type' => 'salesman_return',
    'total_payable' => 0.0, 'related_issue_id' => $inv1, 'notes' => 'Return 30 pkts',
    'created_at' => '2026-11-29 12:00:00',
]);
db_insert('salesman_issue_items', [
    'issue_id' => $retId, 'product_id' => $prodId, 'qty' => 30, 'paid_qty' => 30,
    'bonus_qty' => 0, 'unit_cost' => 60, 'issue_rate' => 100, 'line_payable' => 3000.00,
    'bonus_cost' => 0, 'return_condition' => 'good',
]);
Posting::postSalesmanReturn($retId);

echo "\n=== STEP 6: Verify INV-001 balance = Rs 29,000 ===\n";
assert_eq(invoice_remaining($inv1), 29000, 'INV-001 final balance (50k - 8k exp - 10k coll - 3k ret)');

echo "\n=== STEP 7: Verify INV-002 remains Rs 20,000 ===\n";
assert_eq(invoice_remaining($inv2), 20000, 'INV-002 unchanged at Rs 20,000');

echo "\n=== STEP 8: Verify separate DB records for each transaction type ===\n";
$expCount = (int)db_val("SELECT COUNT(*) FROM salesman_expenses WHERE salesman_issue_id=?", [$inv1]);
assert_eq($expCount, 4, '4 separate expense records for INV-001');

$payCount = (int)db_val("SELECT COUNT(*) FROM salesman_payment_allocations WHERE issue_id=?", [$inv1]);
assert_eq($payCount, 1, '1 payment allocation for INV-001');

$retCount = (int)db_val("SELECT COUNT(*) FROM salesman_issues WHERE related_issue_id=? AND issue_type='salesman_return'", [$inv1]);
assert_eq($retCount, 1, '1 return record for INV-001');

// No transactions against INV-002
$exp2Count = (int)db_val("SELECT COUNT(*) FROM salesman_expenses WHERE salesman_issue_id=?", [$inv2]);
$pay2Count = (int)db_val("SELECT COUNT(*) FROM salesman_payment_allocations WHERE issue_id=?", [$inv2]);
$ret2Count = (int)db_val("SELECT COUNT(*) FROM salesman_issues WHERE related_issue_id=? AND issue_type='salesman_return'", [$inv2]);
assert_eq($exp2Count, 0, 'No expenses leaked to INV-002');
assert_eq($pay2Count, 0, 'No payments leaked to INV-002');
assert_eq($ret2Count, 0, 'No returns leaked to INV-002');

echo "\n=== STEP 9: Verify stock movements ===\n";
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 330, 'Main WH stock (300 + 30 returned)');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $vanWh]), 670, 'Salesman van stock (700 - 30 returned)');

echo "\n=== STEP 10: Verify no duplicate journal entries ===\n";
// Issue journals: 2 (one per invoice)
$issueJournals = (int)db_val("SELECT COUNT(*) FROM journal_entries WHERE reference_type='salesman_issue'");
assert_eq($issueJournals, 2, '2 issue journal entries (one per invoice)');

// Expense journals: 4 (one per expense, duplicate blocked)
$expJournals = (int)db_val("SELECT COUNT(*) FROM journal_entries WHERE reference_type='salesman_expense'");
assert_eq($expJournals, 4, '4 expense journals (no duplicates)');

// Return journals: 1
$retJournals = (int)db_val("SELECT COUNT(*) FROM journal_entries WHERE reference_type='salesman_return'");
assert_eq($retJournals, 1, '1 return journal entry');

echo "\n=== STEP 11: Over-deduction guard ===\n";
$overExp = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'transport', 'amount' => 30000, 'description' => 'Too big',
    'payment_type' => 'cash', 'account_id' => null, 'paid_from' => 'collection',
    'status' => 'approved', 'created_at' => '2026-11-29 13:00:00',
]);
$blocked = false;
try {
    Posting::postSalesmanExpense($overExp);
} catch (RuntimeException $ex) {
    $blocked = true;
    echo "PASS [Over-deduction blocked]: " . $ex->getMessage() . "\n";
    $passed++;
}
if (!$blocked) {
    fwrite(STDERR, "FAIL [Over-deduction guard]: Rs 30,000 should exceed Rs 29,000 remaining\n");
    $failed++;
}

echo "\n=== STEP 12: Test additional expense categories (transport, other) ===\n";
// Add transport expense Rs 1,000
$e5 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'transport', 'amount' => 1000, 'description' => 'Courier charges',
    'payment_type' => 'cash', 'account_id' => $cashAcctId, 'paid_from' => 'company',
    'status' => 'approved', 'created_at' => '2026-11-29 14:00:00',
]);
Posting::postSalesmanExpense($e5);
assert_eq(invoice_remaining($inv1), 28000, 'INV-001 after transport expense (29k - 1k)');
assert_eq(db_val("SELECT COUNT(*) FROM salesman_expenses WHERE expense_type='transport' AND salesman_issue_id=? AND status='posted'", [$inv1]), 1, 'Transport category posted');

// Add other expense Rs 500
$e6 = db_insert('salesman_expenses', [
    'salesman_id' => $smId, 'salesman_issue_id' => $inv1, 'date' => '2026-11-29',
    'expense_type' => 'other', 'amount' => 500, 'description' => 'Misc supplies',
    'payment_type' => 'cash', 'account_id' => null, 'paid_from' => 'collection',
    'status' => 'approved', 'created_at' => '2026-11-29 14:05:00',
]);
Posting::postSalesmanExpense($e6);
assert_eq(invoice_remaining($inv1), 27500, 'INV-001 after other expense (28k - 0.5k)');
assert_eq(db_val("SELECT COUNT(*) FROM salesman_expenses WHERE expense_type='other' AND salesman_issue_id=?", [$inv1]), 1, 'Other category accepted');

// All 6 categories now have at least one expense (across all tests)
$allCats = db_all("SELECT DISTINCT expense_type FROM salesman_expenses ORDER BY expense_type");
$catNames = array_column($allCats, 'expense_type');
assert_true(
    count(array_intersect(['food','vehicle','challan','maintenance','transport','other'], $catNames)) === 6,
    'All 6 expense categories stored',
    'Found: ' . implode(', ', $catNames)
);

echo "\n" . str_repeat('=', 60) . "\n";
echo "RESULTS: $passed passed, $failed failed\n";
if ($failed > 0) {
    echo "SOME TESTS FAILED!\n";
    exit(1);
} else {
    echo "ALL COMPREHENSIVE E2E TESTS PASSED!\n";
    exit(0);
}
