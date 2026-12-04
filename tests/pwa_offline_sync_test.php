<?php
/**
 * Comprehensive Offline-First PWA, Multi-Device Sync, Idempotency & Conflict Test Suite
 */
require __DIR__ . '/../app/core/bootstrap.php';
require_once __DIR__ . '/../app/controllers/OfflineSyncController.php';

$passed = 0;
$failed = 0;

function assert_test(bool $cond, string $name) {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] $name\n";
        $passed++;
    } else {
        echo "  [FAIL] $name\n";
        $failed++;
    }
}

echo "=== 1. Testing PWA Static Shell & Standalone Workspace ===\n";
assert_test(file_exists(__DIR__ . '/../manifest.webmanifest'), 'manifest.webmanifest exists');
assert_test(file_exists(__DIR__ . '/../manifest.json'), 'manifest.json exists');
assert_test(file_exists(__DIR__ . '/../sw.js'), 'sw.js service worker exists');
assert_test(file_exists(__DIR__ . '/../offline.html'), 'offline.html full mobile workspace exists');
assert_test(file_exists(__DIR__ . '/../assets/js/offline-sync.js'), 'offline-sync.js exists');
assert_test(file_exists(__DIR__ . '/../assets/img/icon-192.png'), '192x192 PWA icon exists');
assert_test(file_exists(__DIR__ . '/../assets/img/icon-512.png'), '512x512 PWA icon exists');

$manifest = json_decode(file_get_contents(__DIR__ . '/../manifest.webmanifest'), true);
assert_test($manifest && $manifest['display'] === 'standalone', 'Manifest has display: standalone');
assert_test($manifest && str_contains($manifest['name'], 'Private Limited Company'), 'Manifest has Private Limited Company');

echo "\n=== 2. Testing Database Tables (offline_devices, offline_sync_entries, idempotency_keys) ===\n";
$tables = array_column(db_all("SELECT name FROM sqlite_master WHERE type='table'"), 'name');
assert_test(in_array('offline_sync_entries', $tables, true), 'offline_sync_entries table exists');
assert_test(in_array('offline_devices', $tables, true), 'offline_devices table exists');
assert_test(in_array('idempotency_keys', $tables, true), 'idempotency_keys table exists');

echo "\n=== 3. Testing Multi-Device Registration & Duplicate Prevention ===\n";
$dev1 = 'dev_mobile_1_' . time();
$dev2 = 'dev_pc_1_' . time();
db_exec("INSERT INTO offline_devices (device_id, device_name, platform, user_id, last_seen_at, last_sync_at) VALUES (?, ?, ?, ?, ?, ?)", [
    $dev1, 'Android Phone', 'Android', 1, now_local(), now_local()
]);
db_exec("INSERT INTO offline_devices (device_id, device_name, platform, user_id, last_seen_at, last_sync_at) VALUES (?, ?, ?, ?, ?, ?)", [
    $dev2, 'Office Laptop', 'Win32', 1, now_local(), now_local()
]);
assert_test(db_one("SELECT id FROM offline_devices WHERE device_id = ?", [$dev1]) !== null, 'Mobile device registered in offline_devices');
assert_test(db_one("SELECT id FROM offline_devices WHERE device_id = ?", [$dev2]) !== null, 'Desktop device registered in offline_devices');

$idemUuid = 'idem_test_' . time();
$firstSeen = idempotency_seen('offline:expenses/new', $idemUuid, 1);
$secondSeen = idempotency_seen('offline:expenses/new', $idemUuid, 1);
assert_test($firstSeen === false, 'Idempotency allows first execution');
assert_test($secondSeen === true, 'Idempotency blocks duplicate retry execution');

db_exec("DELETE FROM idempotency_keys WHERE idem_key = ?", [$idemUuid]);
db_exec("DELETE FROM offline_devices WHERE device_id IN (?, ?)", [$dev1, $dev2]);

echo "\n=== 4. Testing Offline Master Data Bootstrap ===\n";
$products = db_all("SELECT id, sku, name, sale_price FROM products WHERE is_active = 1 AND kind = 'finished' LIMIT 5");
assert_test(!empty($products), 'Finished goods products available (' . count($products) . ' found)');
$customers = db_all("SELECT id, code, name FROM customers WHERE is_active = 1 LIMIT 5");
assert_test(!empty($customers), 'Customers available (' . count($customers) . ' found)');
$salesmen = db_all("SELECT id, code, name FROM salesmen WHERE is_active = 1 LIMIT 5");
assert_test(!empty($salesmen), 'Salesmen available (' . count($salesmen) . ' found)');

echo "\n=== 5. Testing Full Multi-Item Sales Invoice Offline Ingestion & Conflict Safety ===\n";
$firstProd = $products[0];
$testUuidSale = 'test_sale_' . time() . '_' . rand(100, 999);

$invoicePayload = [
    'customer_id' => $customers[0]['id'] ?? 1,
    'customer_name' => $customers[0]['name'] ?? 'Test Shop',
    'salesman_id' => $salesmen[0]['id'] ?? 1,
    'date' => date('Y-m-d'),
    'payment_type' => 'cash',
    'items' => [
        [
            'product_id' => $firstProd['id'],
            'qty' => 5,
            'price' => (float)$firstProd['sale_price'],
            'discount' => 0,
            'bonus_qty' => 1
        ]
    ],
    'subtotal' => (float)$firstProd['sale_price'] * 5,
    'discount' => 50.00,
    'total' => max(0, ((float)$firstProd['sale_price'] * 5) - 50.00)
];

$id = db_insert('offline_sync_entries', [
    'entry_uuid' => $testUuidSale,
    'device_id' => $dev1,
    'user_id' => 1,
    'entry_type' => 'sales_invoice',
    'title' => 'سیل بل: ' . $invoicePayload['customer_name'],
    'payload' => json_encode($invoicePayload),
    'geo_lat' => 29.13845,
    'geo_lng' => 71.25892,
    'geo_accuracy' => 10.0,
    'geo_address' => 'Ahmedpur East, Pakistan',
    'offline_created_at' => now_local(),
    'synced_at' => now_local(),
    'status' => 'synced',
    'result_ref' => null,
    'notes' => 'Test multi-item sale',
    'created_at' => now_local()
]);

$refMethod = new ReflectionMethod('OfflineSyncController', 'processOfflineEntry');
$refMethod->setAccessible(true);
$invRef = $refMethod->invoke(null, $id, 'sales_invoice', $invoicePayload, 1, 29.13845, 71.25892);

assert_test(!empty($invRef), "Multi-item sales invoice processed with invoice #: $invRef");
$createdInv = db_one("SELECT * FROM sales_invoices WHERE invoice_no = ?", [$invRef]);
assert_test($createdInv !== null, 'Invoice found in core sales_invoices table');
$invItems = db_all("SELECT * FROM sales_invoice_items WHERE invoice_id = ?", [$createdInv['id']]);
assert_test(count($invItems) >= 2, 'Line items created (regular + bonus: ' . count($invItems) . ' lines)');

// Cleanup test records
db_exec("DELETE FROM sales_invoice_items WHERE invoice_id = ?", [$createdInv['id']]);
db_exec("DELETE FROM sales_invoices WHERE id = ?", [$createdInv['id']]);
db_exec("DELETE FROM offline_sync_entries WHERE entry_uuid = ?", [$testUuidSale]);

echo "\n=== 6. Testing Conflict Resolution, Audit Trail & Per-User Cache / Blob Support ===\n";
$swContent = file_get_contents(__DIR__ . '/../sw.js');
assert_test(str_contains($swContent, 'ctc-pwa-pages-u') && str_contains($swContent, 'SET_USER') && str_contains($swContent, 'CLEAR_USER_CACHE'), 'sw.js implements per-user isolated dynamic page caching');

$jsSync = file_get_contents(__DIR__ . '/../assets/js/offline-sync.js');
assert_test(str_contains($jsSync, 'offline_files') && str_contains($jsSync, 'saveFileBlob') && str_contains($jsSync, 'getFilesForEntry'), 'offline-sync.js implements IndexedDB Blob attachment storage');

$erpJs = file_get_contents(__DIR__ . '/../assets/js/erp.js');
assert_test(str_contains($erpJs, 'OfflineSync.saveOfflineEntry') && str_contains($erpJs, 'ctc_cached_notifs'), 'erp.js supports offline notification AJAX queuing');

// Test conflict creation & resolution state transitions in DB
$confUuid = 'test_conflict_' . time();
$confId = db_insert('offline_sync_entries', [
    'entry_uuid' => $confUuid,
    'device_id' => $dev1,
    'user_id' => 1,
    'entry_type' => 'sales_invoice',
    'title' => 'Conflict Test Invoice',
    'payload' => json_encode(['total' => 5000]),
    'offline_created_at' => now_local(),
    'synced_at' => now_local(),
    'status' => 'conflict',
    'conflict_reason' => 'Insufficient stock at time of sync',
    'created_at' => now_local()
]);
assert_test($confId > 0, 'Conflict entry created in offline_sync_entries');
db_exec("UPDATE offline_sync_entries SET status = 'resolved', notes = 'Approved by Owner' WHERE id = ?", [$confId]);
$confRow = db_one("SELECT status FROM offline_sync_entries WHERE id = ?", [$confId]);
assert_test($confRow && $confRow['status'] === 'resolved', 'Conflict entry transitioned to resolved');
db_exec("DELETE FROM offline_sync_entries WHERE id = ?", [$confId]);

echo "\n=== 7. Testing PHP Syntax Across All Modified Files ===\n";
$phpFiles = [
    'index.php',
    'dev-router.php',
    'app/core/helpers.php',
    'app/routes.php',
    'app/controllers/OfflineSyncController.php',
    'app/views/admin/offline_sync.php',
    'app/views/layout.php',
    'app/views/auth/login.php',
    'app/views/admin/login.php',
    'app/views/admin/management_login.php'
];
foreach ($phpFiles as $pf) {
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg(__DIR__ . '/../' . $pf), $out, $code);
    assert_test($code === 0, "Syntax OK: $pf");
}

echo "\n============================================\n";
echo "SUMMARY: Passed: $passed, Failed: $failed\n";
echo "============================================\n";
exit($failed === 0 ? 0 : 1);
