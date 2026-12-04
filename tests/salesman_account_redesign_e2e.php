<?php
/**
 * Salesman Account redesign E2E — per-issue area/customer, invoice-linked collections,
 * invoice-linked expenses, and goods returns credited to the original customer.
 *
 * Scenario: two invoices (Rs 2,000 and Rs 8,000), cash Rs 1,500 on invoice 1,
 * bank Rs 3,000 on invoice 2, a Rs 500 expense on invoice 2, and one accepted
 * Packet worth Rs 200 returned from invoice 1. Expected remaining = Rs 4,800.
 */
$base = 'http://127.0.0.1:8080';
$pdo = new PDO('sqlite:' . dirname(__DIR__) . '/storage/dev.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$results = [];
function ok(string $label, bool $cond): void { global $results; $results[] = [$label, $cond]; echo ($cond ? 'PASS' : 'FAIL'), "  $label\n"; }
function val(string $sql, array $args = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($args); return $s->fetchColumn(); }
function one(string $sql, array $args = []): ?array { global $pdo; $s = $pdo->prepare($sql); $s->execute($args); $r = $s->fetch(PDO::FETCH_ASSOC); return $r === false ? null : $r; }
function all(string $sql, array $args = []): array { global $pdo; $s = $pdo->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC); }

function http_req(string $route, ?array $post = null, array &$cookies = []): array {
    global $base;
    if (str_contains($route, '?')) { [$r, $qs] = explode('?', $route, 2); $url = $base . '/index.php?r=' . rawurlencode($r) . '&' . $qs; }
    else $url = $base . '/index.php?r=' . rawurlencode($route);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30]);
    if ($cookies) { $cj = ''; foreach ($cookies as $k => $v) $cj .= "$k=$v; "; curl_setopt($ch, CURLOPT_COOKIE, rtrim($cj, '; ')); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']); }
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $len = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $body = substr($raw, $len);
    foreach (preg_split('/\r?\n/', substr($raw, 0, $len)) as $line) {
        if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) $cookies[trim($m[1])] = trim($m[2]);
    }
    curl_close($ch);
    return [$code, $body];
}
function login(string $user, string $pass, array &$cookies): void {
    [, $body] = http_req('auth/login', null, $cookies);
    if (!preg_match('/name="csrf" value="([^"]+)"/', $body, $m)) { echo "no csrf on login\n"; exit(1); }
    http_req('auth/login', ['csrf' => $m[1], 'username' => $user, 'password' => $pass], $cookies);
}
function csrf(string $route, array &$cookies): string {
    [, $body] = http_req($route, null, $cookies);
    if (!preg_match('/name="csrf" value="([^"]+)"/', $body, $m)) { echo "no csrf at $route\n"; exit(1); }
    return $m[1];
}
function chip(string $html, string $label, string $value): bool {
    return preg_match('/' . preg_quote($label, '/') . '<\/div>\s*<div class="sc-val"[^>]*>Rs ' . preg_quote($value, '/') . '/', $html) === 1;
}
function section_html(string $html, string $id): string {
    $start = strpos($html, 'id="' . $id . '"');
    if ($start === false) return '';
    $next = strpos($html, '<section', $start);
    $end = $next === false ? strlen($html) : $next;
    return substr($html, $start, $end - $start);
}

/* ---------- isolated snapshot ---------- */
$bak = 'storage/backups/dev.sqlite.before-account-redesign-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.bak';
@mkdir(dirname(__DIR__) . '/storage/backups', 0777, true);
copy(dirname(__DIR__) . '/storage/dev.sqlite', dirname(__DIR__) . '/' . $bak);
register_shutdown_function(function () use ($bak) {
    if (getenv('KEEP_DB') === '1') { echo "[cleanup] skipped (KEEP_DB=1)\n"; return; }
    $src = dirname(__DIR__) . '/' . $bak;
    if (file_exists($src)) { copy($src, dirname(__DIR__) . '/storage/dev.sqlite'); echo "[cleanup] dev.sqlite restored ($bak)\n"; }
});

/* ---------- isolated fixtures ---------- */
$tz = new DateTimeZone('Asia/Karachi');
$today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
$day1 = (new DateTimeImmutable('-1 day', $tz))->format('Y-m-d');
$day2 = $today;
$prodDate = (new DateTimeImmutable('-2 days', $tz))->format('Y-m-d');
$stamp = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
$now = $today . ' 08:00:00';
$vanCode = 'E2E-AC-V' . $stamp; $smCode = 'E2E-AC-S' . $stamp;
$sku = 'E2E-AC-P' . $stamp; $area1 = 'E2E-AREA-A-' . $stamp; $area2 = 'E2E-AREA-B-' . $stamp;
$custCode1 = 'E2E-AC-C1-' . $stamp; $custCode2 = 'E2E-AC-C2-' . $stamp;
$pdo->exec("INSERT INTO areas (name, is_active, created_at) VALUES ('$area1', 1, '$now')");
$areaId1 = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO areas (name, is_active, created_at) VALUES ('$area2', 1, '$now')");
$areaId2 = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO warehouses (code, name, type, is_active, created_at) VALUES ('$vanCode', 'E2E Account Van $stamp', 'salesman', 1, '$now')");
$vanId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO salesmen (code, name, phone, salary, join_date, is_active, warehouse_id, created_at) VALUES ('$smCode', 'E2E Account Salesman', '03000000000', 0, '2026-01-01', 1, $vanId, '$now')");
$smId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO products (sku, name, kind, sale_price, issue_rate, min_price, is_active, created_at) VALUES ('$sku', 'E2E Account Packet', 'finished', 200, 200, 0, 1, '$now')");
$pid = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO customers (code, name, phone, area, salesman_id, is_active, created_at) VALUES ('$custCode1', 'E2E Customer One', '03000000001', '$area1', $smId, 1, '$now')");
$cust1 = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO customers (code, name, phone, area, salesman_id, is_active, created_at) VALUES ('$custCode2', 'E2E Customer Two', '03000000002', '$area2', $smId, 1, '$now')");
$cust2 = (int)$pdo->lastInsertId();
$mainId = (int)val("SELECT id FROM warehouses WHERE code = 'WH-MAIN' LIMIT 1");
$cashAcct = (int)val("SELECT id FROM cash_bank_accounts WHERE is_active = 1 AND type = 'cash' ORDER BY id LIMIT 1");
$bankAcct = (int)val("SELECT id FROM cash_bank_accounts WHERE is_active = 1 AND type = 'bank' ORDER BY id LIMIT 1");
echo "salesman=$smId van=$vanId product=$pid cust1=$cust1 cust2=$cust2 | day1=$day1 day2=$day2\n\n";

$owner = [];
login('owner', 'test1234', $owner);

echo "=== 1. Seed 50 Packets and issue two customer-specific invoices ===\n";
$ignored = http_req('production/run', [
    'csrf' => csrf('production/run', $owner), 'idem_key' => 'e2e-acc-prod-' . $stamp,
    'date' => $prodDate, 'notes' => 'E2E account redesign',
    'items' => ['product_id' => [$pid], 'qty' => ['50'], 'batch_no' => ['E2E-AB'], 'line_notes' => ['']],
], $owner);
foreach ([[$day1, 10, 2000.0, $cust1, $area1, 'a'], [$day2, 40, 8000.0, $cust2, $area2, 'b']] as [$date, $qty, $expected, $customer, $area, $tag]) {
    $ignored = http_req('salesmen/' . $smId . '/account', [
        'csrf' => csrf('salesmen/' . $smId . '/account', $owner), 'recovery_action' => 'issue',
        'idem_key' => 'e2e-acc-issue-' . $tag . '-' . $stamp,
        'date' => $date, 'customer_id' => (string)$customer, 'area' => $area,
        'product_id' => (string)$pid, 'paid_qty' => (string)$qty, 'bonus_qty' => '0', 'issue_rate' => '200',
        'reference' => 'E2E-' . $tag, 'notes' => 'E2E account issue',
    ], $owner);
    $issue = one("SELECT * FROM salesman_issues WHERE salesman_id = ? AND issue_type = 'credit_issue' ORDER BY id DESC LIMIT 1", [$smId]);
    $line = one('SELECT * FROM salesman_issue_items WHERE issue_id = ? ORDER BY id DESC LIMIT 1', [(int)$issue['id']]);
    ok("invoice $tag payable Rs " . number_format($expected, 2), $issue['status'] === 'posted' && abs((float)$line['line_payable'] - $expected) < 0.01);
    ok("invoice $tag stores area $area", (string)($issue['area'] ?? '') === $area && (int)($issue['area_id'] ?? 0) > 0);
    ok("invoice $tag stores customer #$customer", (int)($issue['customer_id'] ?? 0) === (int)$customer);
    if ($tag === 'a') $issue1 = $issue; else $issue2 = $issue;
}

echo "\n=== 2. One page, four sections, per-issue area/customer in history ===\n";
[$code, $body] = http_req('salesmen/' . $smId . '/account', null, $owner);
ok('account page loads inside the Salesman section', $code === 200);
preg_match_all('/<section[^>]*id="([^"]+)"/', $body, $m);
$sectionIds = $m[1] ?? [];
ok('sections are in the required order', array_slice($sectionIds, 0, 3) === ['goods-issued', 'money-collection', 'goods-return']);
ok('current van stock section is present', in_array('van-stock', $sectionIds, true));
ok('searchable salesman selector is present', strpos($body, 'id="accountSmSearch"') !== false && strpos($body, 'id="accountSmSelect"') !== false);
$goodsSection = section_html($body, 'goods-issued');
$moneySection = section_html($body, 'money-collection');
$returnSection = section_html($body, 'goods-return');
ok('Goods Issued history shows both areas', strpos($goodsSection, $area1) !== false && strpos($goodsSection, $area2) !== false);
ok('Goods Issued history shows both customers', strpos($goodsSection, 'E2E Customer One') !== false && strpos($goodsSection, 'E2E Customer Two') !== false);
ok('Goods Issued form has area and customer selects', strpos($goodsSection, 'name="area"') !== false && strpos($goodsSection, 'name="customer_id"') !== false);
ok('Money Collection form has customer and invoice selects (no manual invoice field)',
    strpos($moneySection, 'name="customer_id"') !== false && strpos($moneySection, 'name="invoice_id"') !== false
    && !preg_match('/<input[^>]+name="invoice_id"/', $moneySection));
ok('Invoice-linked Expenses section and form are present', strpos($moneySection, 'id="accountExpenseForm"') !== false);
ok('Goods Return form lists products from the selected invoice', strpos($returnSection, 'id="accountRetProduct"') !== false && strpos($returnSection, 'data-invoice-id=') !== false);

echo "\n=== 3. Two invoice-linked money collections ===\n";
$pay1Key = 'e2e-acc-pay1-' . $stamp;
$ignored = http_req('salesmen/' . $smId . '/account', [
    'csrf' => csrf('salesmen/' . $smId . '/account', $owner), 'recovery_action' => 'payment',
    'date' => $day2, 'customer_id' => (string)$cust1, 'invoice_id' => (string)$issue1['id'],
    'cash_amount' => '1500', 'bank_amount' => '0', 'total_amount' => '1500',
    'cash_account_id' => (string)$cashAcct, 'bank_reference' => '', 'notes' => 'E2E cash on invoice 1',
    'idem_key' => $pay1Key,
], $owner);
$pay1 = one('SELECT * FROM salesman_payments WHERE idem_key = ?', [$pay1Key]);
ok('cash collection posted', $pay1 && abs((float)$pay1['total_amount'] - 1500) < 0.01 && $pay1['payment_method'] === 'cash');
$pay2Key = 'e2e-acc-pay2-' . $stamp;
$ignored = http_req('salesmen/' . $smId . '/account', [
    'csrf' => csrf('salesmen/' . $smId . '/account', $owner), 'recovery_action' => 'payment',
    'date' => $day2, 'customer_id' => (string)$cust2, 'invoice_id' => (string)$issue2['id'],
    'cash_amount' => '0', 'bank_amount' => '3000', 'total_amount' => '3000',
    'bank_account_id' => (string)$bankAcct, 'bank_reference' => 'E2E-ACC-TRX-' . $stamp, 'notes' => 'E2E bank on invoice 2',
    'idem_key' => $pay2Key,
], $owner);
$pay2 = one('SELECT * FROM salesman_payments WHERE idem_key = ?', [$pay2Key]);
ok('bank collection posted', $pay2 && abs((float)$pay2['total_amount'] - 3000) < 0.01 && $pay2['payment_method'] === 'bank');
ok('first collection allocated only to invoice 1',
    (int)val('SELECT COUNT(*) FROM salesman_payment_allocations WHERE payment_id = ? AND issue_id = ?', [(int)($pay1['id'] ?? 0), (int)$issue1['id']]) === 1);
ok('second collection allocated only to invoice 2',
    (int)val('SELECT COUNT(*) FROM salesman_payment_allocations WHERE payment_id = ? AND issue_id = ?', [(int)($pay2['id'] ?? 0), (int)$issue2['id']]) === 1);
ok('invoice 1 status is Partial after payment', (string)val('SELECT payment_status FROM salesman_issues WHERE id = ?', [(int)$issue1['id']]) === 'partial');
ok('invoice 2 status is Partial after payment', (string)val('SELECT payment_status FROM salesman_issues WHERE id = ?', [(int)$issue2['id']]) === 'partial');

echo "\n=== 4. Invoice-linked expense reduces only invoice 2 ===\n";
$ignored = http_req('salesmen/' . $smId . '/account', [
    'csrf' => csrf('salesmen/' . $smId . '/account', $owner), 'recovery_action' => 'expense',
    'date' => $day2, 'salesman_issue_id' => (string)$issue2['id'], 'expense_type' => 'vehicle',
    'amount' => '500', 'description' => 'E2E diesel', 'paid_from' => 'company',
    'account_id' => (string)$cashAcct, 'payment_type' => 'cash', 'notes' => 'E2E invoice expense',
], $owner);
$exp = one("SELECT * FROM salesman_expenses WHERE salesman_id = ? AND description = 'E2E diesel' ORDER BY id DESC LIMIT 1", [$smId]);
ok('expense stored with invoice link', $exp && (int)($exp['salesman_issue_id'] ?? 0) === (int)$issue2['id'] && $exp['status'] === 'posted');
ok('expense journal posted exactly once', (int)val("SELECT COUNT(*) FROM journal_entries WHERE reference_type = 'salesman_expense' AND reference_id = ?", [(int)($exp['id'] ?? 0)]) === 1);

echo "\n=== 5. Manager expense entry waits for approval ===\n";
$manager = [];
login('manager1', 'Test@1234', $manager);
$ignored = http_req('salesmen/' . $smId . '/account', [
    'csrf' => csrf('salesmen/' . $smId . '/account', $manager), 'recovery_action' => 'expense',
    'date' => $day2, 'salesman_issue_id' => (string)$issue2['id'], 'expense_type' => 'other',
    'amount' => '100', 'description' => 'E2E pending expense', 'paid_from' => 'company',
    'account_id' => (string)$cashAcct, 'payment_type' => 'cash', 'notes' => '',
], $manager);
$pendingExp = one("SELECT * FROM salesman_expenses WHERE salesman_id = ? AND description = 'E2E pending expense' ORDER BY id DESC LIMIT 1", [$smId]);
ok('manager expense created as pending', $pendingExp && $pendingExp['status'] === 'pending');
ok('manager expense created an approval request',
    (int)val("SELECT COUNT(*) FROM approval_requests WHERE reference_type = 'salesman_expenses' AND request_type = 'expense' AND reference_id = ?", [(int)($pendingExp['id'] ?? 0)]) === 1);
ok('pending expense did not reduce the invoice',
    abs((float)val("SELECT COALESCE(SUM(amount),0) FROM salesman_expenses WHERE salesman_issue_id = ? AND status = 'posted'", [(int)$issue2['id']]) - 500) < 0.01);

echo "\n=== 6. Goods return at original rate credits customer ledger ===\n";
$ignored = http_req('salesmen/' . $smId . '/account', [
    'csrf' => csrf('salesmen/' . $smId . '/account', $owner), 'recovery_action' => 'return',
    'date' => $day2, 'related_issue_id' => (string)$issue1['id'], 'product_id' => (string)$pid,
    'qty' => '1', 'return_condition' => 'good', 'reference' => 'E2E-ACC-GR-' . $stamp,
    'notes' => 'E2E accepted packet',
], $owner);
$ret = one("SELECT * FROM salesman_issues WHERE salesman_id = ? AND issue_type = 'salesman_return' ORDER BY id DESC LIMIT 1", [$smId]);
$retLine = $ret ? one('SELECT * FROM salesman_issue_items WHERE issue_id = ? ORDER BY id DESC LIMIT 1', [(int)$ret['id']]) : null;
ok('goods return posted through the existing return engine', $ret && $ret['status'] === 'posted');
ok('return linked to the original invoice', $ret && (int)($ret['related_issue_id'] ?? 0) === (int)$issue1['id']);
ok('original issue rate used (Rs 200)', $retLine && abs((float)$retLine['issue_rate'] - 200) < 0.01);
ok('accepted return credit = Rs 200', $retLine && abs((float)$retLine['line_payable'] - 200) < 0.01);
$credit = one('SELECT * FROM salesman_return_customer_credits WHERE return_id = ?', [(int)($ret['id'] ?? 0)]);
ok('customer ledger credit recorded with original rate', $credit && (int)$credit['customer_id'] === $cust1 && abs((float)$credit['rate'] - 200) < 0.01 && abs((float)$credit['amount'] - 200) < 0.01);
ok('customer credit linked to original invoice', $credit && (int)($credit['related_issue_id'] ?? 0) === (int)$issue1['id']);
ok('return created no cash/bank payment', (int)val('SELECT COUNT(*) FROM salesman_payments WHERE salesman_id = ?', [$smId]) === 2);

echo "\n=== 7. Final figures, histories and customer ledger ===\n";
[$code, $body] = http_req('salesmen/' . $smId . '/account', null, $owner);
$goodsSection = section_html($body, 'goods-issued');
$moneySection = section_html($body, 'money-collection');
$returnSection = section_html($body, 'goods-return');
ok('Goods Issued outstanding = Rs 4,800.00', chip($goodsSection, 'Outstanding Invoice Amount', '4,800.00'));
ok('Remaining Amount Payable = Rs 4,800.00', chip($moneySection, 'Remaining Amount Payable', '4,800.00'));
ok('Total Cash Received = Rs 1,500.00', chip($moneySection, 'Total Cash Received', '1,500.00'));
ok('Total Bank Received = Rs 3,000.00', chip($moneySection, 'Total Bank Received', '3,000.00'));
ok('Approved Goods Return Credit = Rs 200.00', chip($returnSection, 'Approved Goods Return Credit', '200.00'));
ok('collection history shows invoice numbers and customers', strpos($moneySection, $issue1['issue_no']) !== false && strpos($moneySection, $issue2['issue_no']) !== false && strpos($moneySection, 'E2E Customer One') !== false);
ok('expense history shows invoice, customer and salesman', strpos($moneySection, 'E2E diesel') !== false && strpos($moneySection, 'E2E Customer Two') !== false && strpos($moneySection, 'E2E Account Salesman') !== false);
ok('return history shows original rate, value and adjusted balance', strpos($returnSection, 'Adjusted Balance') !== false && strpos($returnSection, $sku) !== false && strpos($returnSection, '300.00') !== false);
[$code, $ledger] = http_req('customers/' . $cust1 . '/ledger', null, $owner);
ok('customer ledger opens', $code === 200);
ok('customer ledger shows the goods-return credit event', strpos($ledger, 'Salesman goods return') !== false && strpos($ledger, 'Rs 200.00') !== false && strpos($ledger, $issue1['issue_no']) !== false);

echo "\n=== 8. Date filter, statement, receipt and permissions ===\n";
[$code, $filtered] = http_req('salesmen/' . $smId . '/account?from=' . $day2 . '&to=' . $day2, null, $owner);
$fg = section_html($filtered, 'goods-issued');
ok('date filter loads', $code === 200);
ok('filtered issued table excludes Day 1 invoice', strpos($fg, $issue1['issue_no']) === false && strpos($fg, $issue2['issue_no']) !== false);
[$code, $statement] = http_req('salesmen/' . $smId . '/recovery/statement?from=' . $day1 . '&to=' . $day2, null, $owner);
ok('date-wise printable statement opens', $code === 200 && strpos($statement, '4,800.00') !== false);
[$code, $receipt] = http_req('salesmen/' . $smId . '/payments/' . (int)$pay1['id'] . '/print', null, $owner);
ok('individual collection receipt opens', $code === 200 && strpos($receipt, $issue1['issue_no']) !== false);
$viewer = [];
login('accountant1', 'Test@1234', $viewer);
[$code, $viewBody] = http_req('salesmen/' . $smId . '/account', null, $viewer);
ok('viewer can read the account page', $code === 200);
ok('viewer does not see entry forms', strpos($viewBody, 'moneyCollectionForm') === false && strpos($viewBody, 'goodsReturnForm') === false && strpos($viewBody, 'accountExpenseForm') === false);
[$code] = http_req('salesmen/' . $smId . '/account', [
    'recovery_action' => 'payment', 'date' => $day2, 'customer_id' => (string)$cust1,
    'invoice_id' => (string)$issue1['id'], 'cash_amount' => '100', 'bank_amount' => '0', 'total_amount' => '100',
    'idem_key' => 'e2e-acc-forbidden-' . $stamp,
], $viewer);
ok('viewer POST is forbidden (403)', $code === 403);

$fail = count(array_filter($results, fn($r) => !$r[1]));
echo "\nSALESMAN ACCOUNT REDESIGN E2E: ", count($results), " tests, $fail failures\n";
exit($fail ? 1 : 0);
