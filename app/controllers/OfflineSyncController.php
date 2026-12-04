<?php
/**
 * Offline Sync Controller
 * Handles Progressive Web App offline data synchronization, master data bootstrap,
 * GPS location tracking, and auto-ingestion of sales, recoveries, expenses & attendance.
 */
require_once __DIR__ . '/../services/Posting.php';
require_once __DIR__ . '/../services/Inventory.php';

class OfflineSyncController {

    /** Connectivity & session revalidation endpoint */
    public static function ping(): void {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        $u = Auth::user();
        echo json_encode([
            'status' => 'ok',
            'server_time' => now_local(),
            'app' => cfg('app.name', 'Private Limited Company'),
            'authenticated' => $u !== null,
            'user_id' => $u ? (int)$u['id'] : null,
            'username' => $u['username'] ?? null,
            'full_name' => $u['full_name'] ?? null,
            'role_codes' => $u ? Auth::roleCodes() : [],
            'permissions' => $u ? Auth::permission_codes() : [],
            'csrf' => csrf_token()
        ]);
        exit;
    }

    /** Master data bootstrap endpoint for offline storage */
    public static function bootstrap(): void {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        if (!Auth::check()) {
            http_response_code(401);
            echo json_encode(['status' => 'auth_required', 'error' => 'Please sign in to load master data.']);
            exit;
        }
        try {
            $products = db_all("
                SELECT p.id, p.sku, p.name, p.kind, p.pack_size, p.sale_price, p.issue_rate, p.min_price,
                       COALESCE(u.name, 'Packet') as unit_name
                FROM products p
                LEFT JOIN units u ON u.id = p.unit_id
                WHERE p.is_active = 1 AND COALESCE(p.is_archived, 0) = 0
                ORDER BY p.name
            ");

            $customers = db_all("
                SELECT id, code, name, phone, address, area, city, credit_limit
                FROM customers
                WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0
                ORDER BY name
            ");

            $salesmen = db_all("
                SELECT id, code, name, area
                FROM salesmen
                WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0
                ORDER BY name
            ");

            $employees = db_all("
                SELECT id, code AS emp_code, name AS full_name, department, designation
                FROM employees
                WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0
                ORDER BY name
            ");

            $suppliers = db_all("
                SELECT id, code, name, phone
                FROM suppliers
                WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0
                ORDER BY name
            ");

            $categories = db_all("
                SELECT id, name
                FROM expense_categories
                WHERE is_active = 1 AND COALESCE(is_archived, 0) = 0
                ORDER BY name
            ");

            $warehouses = db_all("SELECT id, code, name FROM warehouses WHERE is_active = 1 ORDER BY is_default DESC, id ASC");
            $accounts = db_all("SELECT id, name, type FROM cash_bank_accounts WHERE is_active = 1 ORDER BY id ASC");

            echo json_encode([
                'status' => 'ok',
                'timestamp' => now_local(),
                'company' => cfg('app.company', 'Chishti Tobacco Company'),
                'title' => cfg('app.name', 'Private Limited Company'),
                'currency' => cfg('app.currency', 'PKR'),
                'products' => $products,
                'customers' => $customers,
                'salesmen' => $salesmen,
                'employees' => $employees,
                'suppliers' => $suppliers,
                'expense_categories' => $categories,
                'warehouses' => $warehouses,
                'accounts' => $accounts
            ]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    /** Batch synchronization endpoint for offline queued entries */
    public static function sync(): void {
        header('Content-Type: application/json; charset=utf-8');

        if (!Auth::check()) {
            http_response_code(401);
            echo json_encode(['status' => 'auth_required', 'error' => 'Please sign in online before syncing.']);
            exit;
        }

        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ''));
        if (!hash_equals(csrf_token(), $csrf)) {
            http_response_code(419);
            echo json_encode(['status' => 'csrf_failed', 'error' => 'Invalid or expired security token. Please reload the page.']);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            exit;
        }

        // Rate-limit: max 60 sync calls per minute per IP (prevents abuse on shared hosting)
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $rlKey = 'sync_rl_' . md5($ip);
        $rlCount = (int)($_SESSION[$rlKey . '_count'] ?? 0);
        $rlTs    = (int)($_SESSION[$rlKey . '_ts']    ?? 0);
        $now     = time();
        if ($now - $rlTs > 60) { $rlCount = 0; $rlTs = $now; }
        $rlCount++;
        $_SESSION[$rlKey . '_count'] = $rlCount;
        $_SESSION[$rlKey . '_ts']    = $rlTs;
        if ($rlCount > 60) {
            http_response_code(429);
            echo json_encode(['error' => 'Too many sync requests. Please wait.']);
            exit;
        }

        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!$data || !isset($data['entries']) || !is_array($data['entries'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid sync payload']);
            exit;
        }

        // Max 200 entries per batch (protect server on huge queues)
        if (count($data['entries']) > 200) {
            http_response_code(400);
            echo json_encode(['error' => 'Batch too large — max 200 entries per request']);
            exit;
        }

        $user = Auth::user();
        $userId = $user ? (int)$user['id'] : null;
        $deviceId = trim($data['device_id'] ?? ($_SERVER['HTTP_X_DEVICE_ID'] ?? ''));
        $deviceName = trim($data['device_name'] ?? '');
        $platform = trim($data['platform'] ?? '');

        if ($deviceId !== '') {
            try {
                db_exec("INSERT INTO offline_devices (device_id, device_name, platform, user_id, last_seen_at, last_sync_at) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT(device_id) DO UPDATE SET device_name=COALESCE(NULLIF(excluded.device_name,''), offline_devices.device_name), platform=COALESCE(NULLIF(excluded.platform,''), offline_devices.platform), user_id=COALESCE(excluded.user_id, offline_devices.user_id), last_seen_at=excluded.last_seen_at, last_sync_at=excluded.last_sync_at", [
                    $deviceId, $deviceName ?: null, $platform ?: null, $userId, now_local(), now_local()
                ]);
            } catch (Throwable $e) {
                try {
                    db_exec("INSERT INTO offline_devices (device_id, device_name, platform, user_id, last_seen_at, last_sync_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE device_name=COALESCE(NULLIF(VALUES(device_name),''), device_name), platform=COALESCE(NULLIF(VALUES(platform),''), platform), user_id=COALESCE(VALUES(user_id), user_id), last_seen_at=VALUES(last_seen_at), last_sync_at=VALUES(last_sync_at)", [
                        $deviceId, $deviceName ?: null, $platform ?: null, $userId, now_local(), now_local()
                    ]);
                } catch (Throwable $e2) {}
            }
        }

        $syncedIds = [];
        $results = [];
        $errors = [];
        $permCache = [];

        foreach ($data['entries'] as $item) {
            $uuid = trim($item['uuid'] ?? '');
            if (!$uuid || strlen($uuid) > 100) continue;

            $itemDevId = trim($item['device_id'] ?? $deviceId);
            $type = substr(trim($item['type'] ?? 'generic'), 0, 40);
            $title = mb_substr(trim($item['title'] ?? 'Offline Entry'), 0, 255);
            $actionUrl = trim($item['action'] ?? '');
            $payload = is_array($item['payload'] ?? null) ? json_encode($item['payload']) : (string)($item['payload'] ?? '{}');

            // Each offline business entry must pass the same permission gate as its online form.
            $requiredPerm = match ($type) {
                'sales_invoice', 'sale' => 'sales.create',
                'collection', 'salesman_collection' => 'salesmen.settle',
                'expense' => 'expenses.create',
                'customer' => 'customers.create',
                'attendance' => 'attendance.mark',
                default => null,
            };
            if ($requiredPerm !== null) {
                if (!array_key_exists($requiredPerm, $permCache)) {
                    $permCache[$requiredPerm] = Auth::can($requiredPerm);
                }
                if (!$permCache[$requiredPerm]) {
                    $errors[] = ['uuid' => $uuid, 'error' => 'Permission denied for ' . $type . ' (' . $requiredPerm . ').'];
                    continue;
                }
            }
            $offlineCreatedAt = !empty($item['created_at']) ? date('Y-m-d H:i:s', strtotime($item['created_at'])) : now_local();

            // Geolocation data
            $geoLat = isset($item['location']['latitude']) && is_numeric($item['location']['latitude']) ? (float)$item['location']['latitude'] : null;
            $geoLng = isset($item['location']['longitude']) && is_numeric($item['location']['longitude']) ? (float)$item['location']['longitude'] : null;
            $geoAcc = isset($item['location']['accuracy']) && is_numeric($item['location']['accuracy']) ? (float)$item['location']['accuracy'] : null;
            $geoAddr = trim($item['location']['address'] ?? '') ?: null;

            // Check if already stored (idempotency by uuid)
            $existing = db_one("SELECT id, status, result_ref FROM offline_sync_entries WHERE entry_uuid = ?", [$uuid]);
            if ($existing) {
                if ($geoLat !== null && $geoLng !== null) {
                    db_exec("UPDATE offline_sync_entries SET geo_lat = ?, geo_lng = ?, geo_accuracy = ?, geo_address = ?, synced_at = ? WHERE id = ?", [
                        $geoLat, $geoLng, $geoAcc, $geoAddr, now_local(), $existing['id']
                    ]);
                }
                $syncedIds[] = $uuid;
                $results[$uuid] = ['ref' => $existing['result_ref'] ?? 'ALREADY_SYNCED', 'status' => $existing['status']];
                continue;
            }

            try {
                // Insert into offline_sync_entries
                $id = db_insert('offline_sync_entries', [
                    'entry_uuid' => $uuid,
                    'device_id' => $itemDevId ?: null,
                    'user_id' => $userId,
                    'entry_type' => $type,
                    'title' => $title,
                    'action_url' => $actionUrl ?: null,
                    'payload' => $payload,
                    'geo_lat' => $geoLat,
                    'geo_lng' => $geoLng,
                    'geo_accuracy' => $geoAcc,
                    'geo_address' => $geoAddr,
                    'offline_created_at' => $offlineCreatedAt,
                    'synced_at' => now_local(),
                    'status' => 'synced',
                    'result_ref' => null,
                    'notes' => 'PWA offline sync captured successfully',
                    'created_at' => now_local()
                ]);

                // Automatically process known types into core ERP business tables
                $payloadData = json_decode($payload, true);
                $refNo = null;
                if (is_array($payloadData)) {
                    $refNo = self::processOfflineEntry($id, $type, $payloadData, $userId, $geoLat, $geoLng);
                }

                try { audit('offline_sync', $type, $id, "UUID=$uuid Device=$itemDevId Ref=" . ($refNo ?? 'none')); } catch (Throwable $ae) {}

                $syncedIds[] = $uuid;
                $results[$uuid] = ['id' => $id, 'ref' => $refNo];
            } catch (Throwable $e) {
                $errors[] = ['uuid' => $uuid, 'error' => $e->getMessage()];
            }
        }

        echo json_encode([
            'status' => 'success',
            'synced_count' => count($syncedIds),
            'synced_ids' => $syncedIds,
            'results' => $results,
            'errors' => $errors
        ]);
        exit;
    }

    /** Process entry into specific business tables (Sales, Collections, Expenses, Customers, Attendance) */
    private static function processOfflineEntry(int $syncId, string $type, array $p, ?int $userId, ?float $lat, ?float $lng): ?string {
        try {
            // 1. SALES INVOICE (Complete multi-item sale)
            if ($type === 'sales_invoice' || $type === 'sale') {
                return Database::transaction(function () use ($syncId, $p, $userId, $lat, $lng) {
                    $salesmanId = (int)($p['salesman_id'] ?? 0);
                    $customerId = !empty($p['customer_id']) ? (int)$p['customer_id'] : null;
                    $date = !empty($p['date']) ? $p['date'] : date('Y-m-d');
                    $paymentType = in_array($p['payment_type'] ?? '', ['cash', 'credit'], true) ? $p['payment_type'] : 'cash';
                    
                    // Cash account
                    $cashAccountId = null;
                    if ($paymentType === 'cash') {
                        $cashAccountId = (int)db_val("SELECT id FROM cash_bank_accounts WHERE is_active = 1 AND type = 'cash' ORDER BY id LIMIT 1") ?: null;
                    }

                    // Warehouse (Main Warehouse or salesman's van)
                    $warehouseId = (int)db_val("SELECT id FROM warehouses WHERE code = 'WH-MAIN' LIMIT 1");
                    if ($salesmanId > 0) {
                        $smWh = db_val('SELECT warehouse_id FROM salesmen WHERE id = ?', [$salesmanId]);
                        if ($smWh) $warehouseId = (int)$smWh;
                    }

                    // Invoice number
                    $invNo = 'INV-OFF-' . date('ymd') . '-' . substr(uniqid(), -4);
                    
                    // Parse line items
                    $items = [];
                    $subtotal = 0.0;
                    $taxTotal = 0.0;
                    $rawItems = $p['items'] ?? [];

                    // If single product quick-sale from pad
                    if (empty($rawItems) && !empty($p['product_name'])) {
                        $pname = trim($p['product_name']);
                        $prodId = (int)db_val("SELECT id FROM products WHERE (name LIKE ? OR sku LIKE ?) AND is_active = 1 LIMIT 1", ["%$pname%", "%$pname%"]);
                        if (!$prodId) {
                            $prodId = (int)db_val("SELECT id FROM products WHERE kind = 'finished' AND is_active = 1 LIMIT 1");
                        }
                        $qty = max(1, (float)($p['qty'] ?? 1));
                        $rate = (float)($p['rate'] ?? 0);
                        if ($prodId && $rate <= 0) {
                            $rate = (float)db_val('SELECT sale_price FROM products WHERE id = ?', [$prodId]);
                        }
                        $rawItems = [[
                            'product_id' => $prodId,
                            'qty' => $qty,
                            'price' => $rate,
                            'discount' => 0,
                            'bonus_qty' => 0
                        ]];
                    }

                    foreach ($rawItems as $it) {
                        $pid = (int)($it['product_id'] ?? 0);
                        $qty = (float)($it['qty'] ?? 0);
                        $price = (float)($it['price'] ?? 0);
                        $disc = (float)($it['discount'] ?? 0);
                        $bonus = (float)($it['bonus_qty'] ?? 0);

                        if (!$pid || ($qty + $bonus) <= 0) continue;

                        if ($qty > 0) {
                            $net = max(0, round($qty * $price - $disc, 2));
                            $subtotal += $net;
                            $items[] = [
                                'product_id' => $pid,
                                'qty' => $qty,
                                'price' => $price,
                                'discount' => $disc,
                                
                                'tax_amount' => 0,
                                'line_total' => $net,
                                'net_before_tax' => $net,
                                'is_bonus' => 0
                            ];
                        }
                        if ($bonus > 0) {
                            $items[] = [
                                'product_id' => $pid,
                                'qty' => $bonus,
                                'price' => 0,
                                'discount' => 0,
                                
                                'tax_amount' => 0,
                                'line_total' => 0,
                                'net_before_tax' => 0,
                                'is_bonus' => 1
                            ];
                        }
                    }

                    $invoiceDiscount = round((float)($p['discount'] ?? 0), 2);
                    $total = round($subtotal - $invoiceDiscount + $taxTotal, 2);

                    if (!empty($items)) {
                        $invoiceId = db_insert('sales_invoices', [
                            'invoice_no' => $invNo,
                            'customer_id' => $customerId,
                            'salesman_id' => $salesmanId > 0 ? $salesmanId : null,
                            'warehouse_id' => $warehouseId,
                            'date' => $date,
                            'due_date' => $date,
                            'payment_type' => $paymentType,
                            'cash_account_id' => $cashAccountId,
                            'subtotal' => $subtotal,
                            'discount' => $invoiceDiscount,
                            'tax' => $taxTotal,
                            'total' => $total,
                            'cost_total' => 0,
                            'status' => 'posted',
                            'bonus_scheme' => null,
                            'authorized_by' => null,
                            'created_by' => $userId,
                            'created_at' => now_local()
                        ]);

                        foreach ($items as $it) {
                            db_insert('sales_invoice_items', [
                                'invoice_id' => $invoiceId,
                                'product_id' => $it['product_id'],
                                'qty' => $it['qty'],
                                'unit_price' => $it['price'],
                                'discount' => $it['discount'],
                                'tax_rate' => $it['tax_rate'],
                                'tax_amount' => $it['tax_amount'],
                                'line_total' => $it['line_total'],
                                'net_before_tax' => $it['net_before_tax'],
                                'cost_price' => 0,
                                'cost_total' => 0,
                                'is_bonus' => $it['is_bonus']
                            ]);
                        }

                        // Deduct stock and post accounting journal
                        $syncStatus = 'processed';
                        $conflictMsg = null;
                        try {
                            Posting::postSalesInvoice($invoiceId);
                        } catch (Throwable $pe) {
                            $syncStatus = 'conflict';
                            $conflictMsg = 'Posting/Stock conflict: ' . $pe->getMessage();
                            db_exec("UPDATE sales_invoices SET status = 'pending' WHERE id = ?", [$invoiceId]);
                        }

                        $finalInvNo = db_val('SELECT invoice_no FROM sales_invoices WHERE id = ?', [$invoiceId]) ?: $invNo;
                        db_exec("UPDATE offline_sync_entries SET result_ref = ?, status = ?, conflict_reason = ? WHERE id = ?", [
                            $finalInvNo, $syncStatus, $conflictMsg, $syncId
                        ]);
                        return $finalInvNo;
                    }
                    return null;
                });
            }

            // 2. PAYMENT COLLECTION / RECOVERY
            elseif ($type === 'collection' || $type === 'salesman_collection') {
                $salesmanId = (int)($p['salesman_id'] ?? 0);
                if ($salesmanId <= 0 && $userId > 0) {
                    $salesmanId = (int)db_val("SELECT id FROM salesmen WHERE user_id = ? OR id = ? LIMIT 1", [$userId, $userId]) ?: 0;
                }
                if ($salesmanId <= 0) {
                    throw new RuntimeException('A valid salesman is required for an offline collection.');
                }
                $amount = (float)($p['amount'] ?? 0);
                if ($amount > 0) {
                    $colNo = 'COL-OFF-' . date('ymd') . '-' . substr(uniqid(), -4);
                    $date = !empty($p['date']) ? $p['date'] : date('Y-m-d');
                    $notes = trim($p['notes'] ?? '') . ($lat ? " [GPS: $lat, $lng]" : '');
                    
                    db_insert('salesman_collections', [
                        'collection_no' => $colNo,
                        'salesman_id' => $salesmanId,
                        'customer_id' => !empty($p['customer_id']) ? (int)$p['customer_id'] : null,
                        'date' => $date,
                        'amount' => $amount,
                        'cash_amount' => $amount,
                        'bank_amount' => 0,
                        'reference' => trim($p['reference'] ?? 'Offline PWA'),
                        'notes' => $notes,
                        'created_by' => $userId,
                        'created_at' => now_local()
                    ]);

                    db_exec("UPDATE offline_sync_entries SET result_ref = ?, status = 'processed' WHERE id = ?", [$colNo, $syncId]);
                    return $colNo;
                }
            }

            // 3. FIELD EXPENSES
            elseif ($type === 'expense') {
                $amount = (float)($p['amount'] ?? 0);
                if ($amount > 0) {
                    $catId = !empty($p['category_id']) ? (int)$p['category_id'] : (((int)db_val("SELECT id FROM expense_categories LIMIT 1")) ?: 1);
                    $desc = trim($p['description'] ?? 'Field Expense (Offline)') . ($lat ? " [GPS: $lat, $lng]" : '');
                    $expNo = 'EXP-OFF-' . date('ymd') . '-' . substr(uniqid(), -4);
                    $date = !empty($p['date']) ? $p['date'] : date('Y-m-d');

                    db_insert('expenses', [
                        'expense_no' => $expNo,
                        'category_id' => $catId,
                        'date' => $date,
                        'amount' => $amount,
                        'description' => $desc,
                        'payment_type' => 'cash',
                        'status' => 'pending',
                        'created_by' => $userId,
                        'created_at' => now_local()
                    ]);

                    db_exec("UPDATE offline_sync_entries SET result_ref = ?, status = 'processed' WHERE id = ?", [$expNo, $syncId]);
                    return $expNo;
                }
            }

            // 4. NEW CUSTOMER / SHOP
            elseif ($type === 'customer') {
                $name = trim($p['name'] ?? '');
                if ($name !== '') {
                    $code = 'CUST-OFF-' . date('ymd') . '-' . substr(uniqid(), -3);
                    db_insert('customers', [
                        'code' => $code,
                        'name' => $name,
                        'phone' => trim($p['phone'] ?? ''),
                        'address' => trim($p['address'] ?? '') . ($lat ? " (GPS: $lat, $lng)" : ''),
                        'created_at' => now_local()
                    ]);
                    db_exec("UPDATE offline_sync_entries SET result_ref = ?, status = 'processed' WHERE id = ?", [$code, $syncId]);
                    return $code;
                }
            }

            // 5. ATTENDANCE & SHOP VISITS
            elseif ($type === 'attendance') {
                $salesmanId = (int)($p['salesman_id'] ?? 0);
                $employeeId = !empty($p['employee_id']) ? (int)$p['employee_id'] : null;
                $date = !empty($p['date']) ? $p['date'] : date('Y-m-d');
                $attStatus = in_array($p['status'] ?? '', ['present', 'absent', 'late', 'half_day'], true) ? $p['status'] : 'present';

                // Ensure exactly one is set
                if ($salesmanId <= 0 && $employeeId === null) {
                    throw new RuntimeException('Select a salesman or employee for offline attendance.');
                }

                if ($salesmanId > 0) $employeeId = null;

                try {
                    $attId = db_insert('staff_attendance', [
                        'employee_id' => $employeeId,
                        'salesman_id' => $salesmanId,
                        'date' => $date,
                        'status' => $attStatus,
                        'marked_by' => $userId,
                        'created_at' => now_local()
                    ]);
                    $attRef = 'ATT-' . $date . '-' . ($salesmanId ? "SM$salesmanId" : "EMP$employeeId");
                    db_exec("UPDATE offline_sync_entries SET result_ref = ?, status = 'processed' WHERE id = ?", [$attRef, $syncId]);
                    return $attRef;
                } catch (Throwable $e) {
                    // If already marked today, that is fine
                    db_exec("UPDATE offline_sync_entries SET result_ref = 'ATT-ALREADY-MARKED', status = 'processed' WHERE id = ?", [$syncId]);
                    return 'ATT-ALREADY-MARKED';
                }
            }
        } catch (Throwable $e) {
            db_exec("UPDATE offline_sync_entries SET notes = ?, status = 'failed' WHERE id = ?", ['Process note: ' . $e->getMessage(), $syncId]);
        }
        return null;
    }

    /** Lookup current DB record for side-by-side conflict comparison */
    private static function fetchOriginalRecord(array $entry): ?array {
        $p = json_decode((string)($entry['payload'] ?? '{}'), true);
        if (!is_array($p)) $p = [];
        if (!empty($entry['result_ref'])) {
            $inv = db_one("SELECT id, invoice_no, date, total, status, salesman_id, warehouse_id FROM sales_invoices WHERE invoice_no = ?", [$entry['result_ref']]);
            if ($inv) return ['table' => 'sales_invoices', 'record' => $inv];
            $col = db_one("SELECT id, collection_no, date, amount, salesman_id FROM salesman_collections WHERE collection_no = ?", [$entry['result_ref']]);
            if ($col) return ['table' => 'salesman_collections', 'record' => $col];
            $exp = db_one("SELECT id, expense_no, date, amount, status FROM expenses WHERE expense_no = ?", [$entry['result_ref']]);
            if ($exp) return ['table' => 'expenses', 'record' => $exp];
        }
        if (!empty($p['items']) && is_array($p['items'])) {
            $pids = array_filter(array_map(fn($it) => (int)($it['product_id'] ?? 0), $p['items']));
            if ($pids) {
                $bal = db_all("SELECT sb.product_id, pr.name, sb.warehouse_id, sb.qty FROM stock_balances sb JOIN products pr ON pr.id = sb.product_id WHERE sb.product_id IN (" . implode(',', $pids) . ")");
                return ['table' => 'stock_balances', 'record' => $bal];
            }
        }
        if (!empty($p['customer_id'])) {
            $cust = db_one("SELECT id, code, name, phone, area FROM customers WHERE id = ?", [(int)$p['customer_id']]);
            if ($cust) return ['table' => 'customers', 'record' => $cust];
        }
        return null;
    }

    /** View synced entries & conflict queue in admin/management panel */
    public static function index(): void {
        Auth::require_login();
        $q = trim(inp('q'));
        $statusFilter = trim(inp('status'));
        $where = ['1=1'];
        $params = [];

        if ($q !== '') {
            $where[] = '(o.title LIKE ? OR o.entry_type LIKE ? OR o.result_ref LIKE ? OR o.device_id LIKE ? OR u.username LIKE ?)';
            $like = "%$q%";
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($statusFilter === 'conflicts') {
            $where[] = "o.status IN ('conflict', 'failed')";
        } elseif ($statusFilter !== '' && in_array($statusFilter, ['synced', 'processed', 'conflict', 'failed', 'resolved', 'rejected'], true)) {
            $where[] = "o.status = ?";
            $params[] = $statusFilter;
        }

        $sql = "SELECT o.*, u.username as user_name 
                FROM offline_sync_entries o 
                LEFT JOIN users u ON u.id = o.user_id 
                WHERE " . implode(' AND ', $where) . " 
                ORDER BY CASE WHEN o.status IN ('conflict','failed') THEN 0 ELSE 1 END, o.synced_at DESC LIMIT 100";

        $entries = db_all($sql, $params);
        foreach ($entries as &$ent) {
            $ent['original_comparison'] = self::fetchOriginalRecord($ent);
        }
        unset($ent);

        $totalCount = (int)db_val("SELECT COUNT(*) FROM offline_sync_entries");
        $conflictCount = (int)db_val("SELECT COUNT(*) FROM offline_sync_entries WHERE status IN ('conflict', 'failed')");
        $isAdmin = !empty(array_intersect(Auth::roleCodes(), ['owner', 'admin']));

        view('admin/offline_sync', [
            'title' => 'Offline Synced Records & GPS Locations',
            'entries' => $entries,
            'totalCount' => $totalCount,
            'conflictCount' => $conflictCount,
            'isAdmin' => $isAdmin,
            'statusFilter' => $statusFilter,
            'q' => $q
        ]);
    }

    /** Admin-only conflict resolution endpoint (Retry / Approve / Reject / Mark Resolved) */
    public static function resolve(): void {
        Auth::require_login();
        require_post();
        csrf_verify();

        $roles = Auth::roleCodes();
        if (!in_array('owner', $roles, true) && !in_array('admin', $roles, true)) {
            http_response_code(403);
            flash('error', __('Only Owner/Admin can resolve offline sync conflicts.'));
            redirect('admin/offline-sync');
        }

        $id = (int)inp('id');
        $action = trim(inp('action'));
        $note = trim(inp('note'));
        $uid = (int)($_SESSION['user_id'] ?? 0);

        $entry = db_one("SELECT * FROM offline_sync_entries WHERE id = ?", [$id]);
        if (!$entry) {
            flash('error', __('Offline sync entry not found.'));
            redirect('admin/offline-sync');
        }

        if ($action === 'retry') {
            if (in_array($entry['status'], ['processed', 'resolved'], true)) {
                flash('error', __('This entry is already processed/resolved and cannot be duplicated.'));
                redirect('admin/offline-sync');
            }
            if (idempotency_seen('offline_resolve_retry', $entry['entry_uuid'], $uid)) {
                flash('error', __('Duplicate retry blocked by idempotency protection.'));
                redirect('admin/offline-sync');
            }
            $payloadData = json_decode((string)$entry['payload'], true);
            if (is_array($payloadData)) {
                $ref = self::processOfflineEntry($id, $entry['entry_type'], $payloadData, (int)($entry['user_id'] ?: $uid), $entry['geo_lat'] !== null ? (float)$entry['geo_lat'] : null, $entry['geo_lng'] !== null ? (float)$entry['geo_lng'] : null);
                $updated = db_one("SELECT status, conflict_reason FROM offline_sync_entries WHERE id = ?", [$id]);
                audit('offline_conflict_retry', 'offline_sync_entries', $id, "Admin retried UUID={$entry['entry_uuid']}; status=" . ($updated['status'] ?? '') . "; ref=" . ($ref ?? ''));
                if (($updated['status'] ?? '') === 'processed') {
                    flash('success', __('Retry succeeded! Reference: ') . ($ref ?? 'OK'));
                } else {
                    flash('error', __('Retry still has a conflict: ') . ($updated['conflict_reason'] ?? 'Check payload'));
                }
            } else {
                flash('error', __('Invalid payload — cannot retry automatically.'));
            }
        } elseif ($action === 'approve') {
            db_exec("UPDATE offline_sync_entries SET status = 'resolved', notes = ? WHERE id = ?", [
                trim(($entry['notes'] ?? '') . "\n[Approved by Admin #$uid at " . now_local() . "] " . $note), $id
            ]);
            audit('offline_conflict_approve', 'offline_sync_entries', $id, "Approved resolution for UUID={$entry['entry_uuid']}: $note");
            flash('success', __('Conflict approved & marked resolved.'));
        } elseif ($action === 'reject') {
            db_exec("UPDATE offline_sync_entries SET status = 'rejected', conflict_reason = ? WHERE id = ?", [
                trim(($entry['conflict_reason'] ?? '') . "\n[Rejected by Admin #$uid at " . now_local() . "] " . ($note ?: 'Rejected by Admin')), $id
            ]);
            audit('offline_conflict_reject', 'offline_sync_entries', $id, "Rejected incoming UUID={$entry['entry_uuid']}: $note");
            flash('success', __('Incoming offline record rejected safely (core tables untouched).'));
        } elseif ($action === 'mark_resolved') {
            db_exec("UPDATE offline_sync_entries SET status = 'resolved', notes = ? WHERE id = ?", [
                trim(($entry['notes'] ?? '') . "\n[Marked resolved by Admin #$uid at " . now_local() . "] " . $note), $id
            ]);
            audit('offline_conflict_resolved', 'offline_sync_entries', $id, "Marked resolved UUID={$entry['entry_uuid']}: $note");
            flash('success', __('Conflict marked as resolved.'));
        }

        redirect('admin/offline-sync');
    }
}
