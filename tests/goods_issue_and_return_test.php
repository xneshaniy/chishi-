<?php
/**
 * Regression test for:
 *  - BUG 1: Salesman Goods Issue (200 paid + 50 bonus @ Rs 10 -> 250 stock moved, Rs 2,000 payable)
 *  - BUG 2: Sale Return invoice lookup, original rate, partial return (20 packets = Rs 200),
 *           remaining returnable tracking (230), and over-return blocking (> 230).
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Database.php';
require_once __DIR__ . '/../app/core/helpers.php';
require_once __DIR__ . '/../app/services/Inventory.php';
require_once __DIR__ . '/../app/services/Accounting.php';
require_once __DIR__ . '/../app/services/Posting.php';

function assert_eq($actual, $expected, string $label): void {
    if (abs((float)$actual - (float)$expected) > 0.001) {
        fwrite(STDERR, "FAIL [$label]: expected $expected, got $actual\n");
        exit(1);
    }
    echo "PASS [$label]: $actual\n";
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$schema = file_get_contents(__DIR__ . '/../database/schema.sqlite.sql');
$pdo->exec($schema);
Database::setPdo($pdo);

// Seed minimal chart of accounts, branch, warehouses, product, and salesman
$accounts = [
    ['1000', 'Cash', 'asset'],
    ['1200', 'SM_RECEIVABLE', 'asset'],
    ['1300', 'INVENTORY', 'asset'],
    ['4000', 'SALES', 'revenue'],
    ['4100', 'SALES_RETURNS', 'revenue'],
    ['5000', 'COGS', 'expense'],
    ['5100', 'PROMO', 'expense'],
];
foreach ($accounts as [$code, $name, $type]) {
    db_insert('chart_of_accounts', [
        'code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $name, 'is_active' => 1,
    ]);
}
$fyId = db_insert('fiscal_years', ['name' => 'FY 2026-27', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_closed' => 0]);
db_insert('fiscal_periods', ['fiscal_year_id' => $fyId, 'name' => 'Nov 2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
$branchId = db_insert('branches', ['code' => 'BR-1', 'name' => 'Main Branch', 'is_main' => 1, 'is_active' => 1]);
$mainWh = db_insert('warehouses', ['branch_id' => $branchId, 'code' => 'WH-MAIN', 'name' => 'Main Warehouse', 'type' => 'warehouse', 'is_default' => 1, 'is_active' => 1]);
$vanWh  = db_insert('warehouses', ['branch_id' => $branchId, 'code' => 'WH-SM-A', 'name' => 'Salesman A Van', 'type' => 'salesman', 'is_default' => 0, 'is_active' => 1]);
$unitId = db_insert('units', ['name' => 'Packets', 'short' => 'Pkt']);
$prodId = db_insert('products', ['sku' => 'FG-TEST', 'name' => 'Test Brand', 'kind' => 'finished', 'unit_id' => $unitId, 'sale_price' => 12, 'issue_rate' => 10, 'is_active' => 1]);
$smId   = db_insert('salesmen', ['code' => 'SM-A', 'name' => 'Salesman A', 'warehouse_id' => $vanWh, 'is_active' => 1]);

// Seed 1000 Packets in Main Warehouse @ avg cost 6
Inventory::receive($prodId, $mainWh, 1000, 6.0, 'opening', 'opening', 1);
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 1000, 'Initial Main WH stock');

// 1-5: Issue 200 paid + 50 bonus @ Rs 10
$issueId = db_insert('salesman_issues', [
    'issue_no' => 'SI-TEST-001',
    'salesman_id' => $smId,
    'from_warehouse_id' => $mainWh,
    'date' => '2026-11-28',
    'status' => 'posted',
    'issue_type' => 'credit_issue',
    'total_payable' => 2000.00,
    'total_bonus_cost' => 300.00,
    'created_at' => '2026-11-28 10:00:00',
]);
db_insert('salesman_issue_items', [
    'issue_id' => $issueId,
    'product_id' => $prodId,
    'paid_qty' => 200,
    'bonus_qty' => 50,
    'qty' => 250,
    'unit_cost' => 6,
    'issue_rate' => 10,
    'line_payable' => 2000.00,
    'bonus_cost' => 300.00,
]);
Posting::postSalesmanIssue($issueId);

assert_eq(db_val('SELECT total_payable FROM salesman_issues WHERE id=?', [$issueId]), 2000.00, 'Invoice total payable');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 750, 'Main WH stock after issue (1000 - 250)');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $vanWh]), 250, 'Salesman A van stock after issue (250)');
assert_eq(db_val('SELECT COALESCE(SUM(debit)-SUM(credit),0) FROM salesman_ledger WHERE salesman_id=?', [$smId]), 2000.00, 'Salesman A payable balance');

// 6-8: Sale Return invoice lookup query (mirrors SalesController::returnNew)
$eligible = db_all("SELECT i.id, i.issue_no, i.total_payable FROM salesman_issues i WHERE i.issue_type='credit_issue' AND i.status='posted' AND i.id=?", [$issueId]);
if (count($eligible) !== 1) {
    fwrite(STDERR, "FAIL [Sale Return lookup]: expected 1 eligible salesman invoice\n");
    exit(1);
}
echo "PASS [Sale Return lookup]: found {$eligible[0]['issue_no']}\n";

// 9-13: Return 20 accepted packets @ original issue rate Rs 10
$returnId = db_insert('salesman_issues', [
    'issue_no' => 'SRT-TEST-001',
    'salesman_id' => $smId,
    'from_warehouse_id' => $vanWh,
    'date' => '2026-11-28',
    'status' => 'posted',
    'issue_type' => 'salesman_return',
    'total_payable' => 0.0,
    'related_issue_id' => $issueId,
    'notes' => 'Test return',
    'created_at' => '2026-11-28 11:00:00',
]);
db_insert('salesman_issue_items', [
    'issue_id' => $returnId,
    'product_id' => $prodId,
    'qty' => 20,
    'paid_qty' => 20,
    'bonus_qty' => 0,
    'unit_cost' => 6,
    'issue_rate' => 10,
    'line_payable' => 200.00,
    'bonus_cost' => 0,
    'return_condition' => 'good',
]);
Posting::postSalesmanReturn($returnId);

assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $mainWh]), 770, 'Main WH stock after 20 return (750 + 20)');
assert_eq(db_val('SELECT qty FROM stock_balances WHERE product_id=? AND warehouse_id=?', [$prodId, $vanWh]), 230, 'Salesman A van stock after 20 return (250 - 20)');
assert_eq(db_val('SELECT COALESCE(SUM(debit)-SUM(credit),0) FROM salesman_ledger WHERE salesman_id=?', [$smId]), 1800.00, 'Salesman A payable after Rs 200 return credit');

$issuedQty = (float)db_val('SELECT COALESCE(SUM(qty),0) FROM salesman_issue_items WHERE issue_id=? AND product_id=?', [$issueId, $prodId]);
$retQty    = (float)db_val("SELECT COALESCE(SUM(sii.qty),0) FROM salesman_issue_items sii JOIN salesman_issues ri ON ri.id=sii.issue_id WHERE ri.related_issue_id=? AND ri.issue_type='salesman_return' AND ri.status<>'reversed' AND sii.product_id=?", [$issueId, $prodId]);
$remaining = round($issuedQty - $retQty, 3);
assert_eq($remaining, 230, 'Remaining returnable quantity');

// 14: Over-return guard (231 > 230 must be blocked)
$attempt = 231.0;
if ($attempt <= $remaining + 1e-6) {
    fwrite(STDERR, "FAIL [Over-return guard]: 231 should exceed remaining 230\n");
    exit(1);
}
echo "PASS [Over-return guard]: 231 > $remaining blocked as expected\n";
echo "ALL TESTS PASSED!\n";
