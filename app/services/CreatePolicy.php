<?php
/**
 * New-record approval control.
 *
 * Owner/Admin: creates are applied immediately (existing controller behaviour).
 * Manager/Accountant: the real POST handler is executed inside a rolled-back
 * transaction to validate it, then only a normalized whitelisted payload is
 * queued. Nothing exists in the live tables until Owner/Admin approves it.
 *
 * Rejection leaves no source document behind, so there is nothing to reverse.
 */

final class CreatePolicyRollback extends RuntimeException {}

final class CreatePolicy {
    private static bool $schemaChecked = false;
    private static bool $validating = false;

    /** The redirect helper uses EditPolicy's capture flag; reuse it for create dry-runs too. */
    public static function setCapturing(bool $on): void {
        if (class_exists('EditPolicy')) EditPolicy::setCapturing($on);
    }

    /** True while a manager submission is being validated against the real controller. */
    public static function isValidating(): bool { return self::$validating; }

    public static function ensureSchema(): void {
        if (self::$schemaChecked) return;
        self::$schemaChecked = true;
        // Runtime backfill so existing installs grant Manager the loan permission
        // required by the new pending-create route without a manual reseed.
        try {
            $roleId = (int)db_val("SELECT id FROM roles WHERE code = 'manager' LIMIT 1");
            $permId = (int)db_val("SELECT id FROM permissions WHERE code = 'personal_loans.manage' LIMIT 1");
            if ($roleId > 0 && $permId > 0) {
                db_exec('INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId, $permId]);
                Auth::clearPermCache();
            }
        } catch (Throwable $e) {
            try {
                db_exec('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId ?? 0, $permId ?? 0]);
            } catch (Throwable $e2) {}
        }
        try {
            db_val('SELECT COUNT(*) FROM create_change_requests');
            return;
        } catch (Throwable $e) {
            // Create below.
        }
        try {
            if (Database::driver() === 'sqlite') {
                db_exec('CREATE TABLE IF NOT EXISTS create_change_requests (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    route VARCHAR(160) NOT NULL,
                    request_type VARCHAR(40) NOT NULL,
                    party VARCHAR(160) NULL,
                    amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                    requested_by INT NOT NULL,
                    requested_at DATETIME NOT NULL,
                    status VARCHAR(12) NOT NULL DEFAULT \'pending\',
                    payload TEXT NOT NULL,
                    query TEXT NULL,
                    payload_hash VARCHAR(64) NOT NULL,
                    approval_request_id INT NULL,
                    controller VARCHAR(120) NULL,
                    method VARCHAR(120) NULL,
                    decided_by INT NULL,
                    decided_at DATETIME NULL,
                    decision_note TEXT NULL,
                    applied_by INT NULL,
                    applied_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                )');
                db_exec('CREATE INDEX IF NOT EXISTS idx_ccr_status ON create_change_requests (status, requested_at)');
                db_exec('CREATE INDEX IF NOT EXISTS idx_ccr_hash ON create_change_requests (requested_by, payload_hash)');
            } else {
                db_exec('CREATE TABLE IF NOT EXISTS create_change_requests (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    route VARCHAR(160) NOT NULL,
                    request_type VARCHAR(40) NOT NULL,
                    party VARCHAR(160) NULL,
                    amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                    requested_by INT NOT NULL,
                    requested_at DATETIME NOT NULL,
                    status VARCHAR(12) NOT NULL DEFAULT \'pending\',
                    payload LONGTEXT NOT NULL,
                    query LONGTEXT NULL,
                    payload_hash VARCHAR(64) NOT NULL,
                    approval_request_id INT NULL,
                    controller VARCHAR(120) NULL,
                    method VARCHAR(120) NULL,
                    decided_by INT NULL,
                    decided_at DATETIME NULL,
                    decision_note TEXT NULL,
                    applied_by INT NULL,
                    applied_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_ccr_status (status, requested_at),
                    INDEX idx_ccr_hash (requested_by, payload_hash)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            }
        } catch (Throwable $e) {
            error_log('create policy schema: ' . $e->getMessage());
        }
    }

    /**
     * Central POST guard. Returns true only when this request was fully handled
     * as a pending approval; the caller must not invoke the original controller.
     */
    public static function guard(string $route, string $class, string $action): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return false;
        [$pattern, $rule, $params] = self::matchRule($route);
        if (!$rule) return false;
        if (!empty($rule['when']) && !$rule['when']()) return false;
        // Owner/Admin keep the existing direct behaviour and are not asked to
        // approve their own work.
        if (is_owner_or_admin()) return false;

        $roles = Auth::roleCodes();
        if (!array_intersect(['manager', 'accountant'], $roles)) return false;
        if (!empty($rule['manager_only']) && !in_array('manager', $roles, true)) return false;

        // Runtime migrations/backfills must run before permission checks so existing
        // installs gain newly required permissions without a manual reseed.
        self::ensureSchema();
        if (!empty($rule['perm']) && !Auth::can((string)$rule['perm'])) return false;
        csrf_verify(); // The guard bypasses the controller, so verify here.

        $payload = self::normalize($rule);
        if (!$payload) {
            self::fail(__('No valid fields were submitted.'), $pattern, $params);
            return true;
        }
        $query = self::normalizeQuery();
        $hash = hash('sha256', json_encode([$route, $query, $payload], JSON_UNESCAPED_UNICODE));
        $duplicate = db_one('SELECT id FROM create_change_requests WHERE requested_by = ? AND payload_hash = ? AND status = \'pending\'',
            [(int)($_SESSION['user_id'] ?? 0), $hash]);
        if ($duplicate) {
            $approvalId = (int)db_val('SELECT approval_request_id FROM create_change_requests WHERE id = ?', [(int)$duplicate['id']]);
            flash('info', __('This request is already awaiting Owner/Admin approval.'));
            redirect('approvals/mine/' . $approvalId);
            return true;
        }

        // Validate through the real controller, then roll back every write it made.
        $dry = self::runDry(function () use ($payload, $query, $class, $action) {
            $_POST = array_merge($payload, ['csrf' => csrf_token()]);
            $_GET = array_merge($_GET, $query);
            call_user_func([$class, $action]);
        });
        if (!$dry['ok']) {
            self::fail($dry['message'] ?: __('The submitted details are invalid.'), $pattern, $params);
        }

        $requestType = self::requestType($rule, $payload, $query);
        $label = self::label($rule, $payload, $query);
        $party = self::party($rule, $payload, $query);
        $amount = self::amount($rule, $payload, $query);
        $reason = self::description($rule, $payload, $query, $label);
        $uid = (int)($_SESSION['user_id'] ?? 0);

        $id = db_insert('create_change_requests', [
            'route' => $route,
            'request_type' => $requestType,
            'party' => $party !== '' ? mb_substr($party, 0, 160) : null,
            'amount' => $amount,
            'requested_by' => $uid,
            'requested_at' => now_local(),
            'status' => 'pending',
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'query' => $query ? json_encode($query, JSON_UNESCAPED_UNICODE) : null,
            'payload_hash' => $hash,
            'controller' => $class,
            'method' => $action,
            'created_at' => now_local(),
        ]);
        $approvalId = Approvals::create($requestType, 'create_change_request', (int)$id, $amount, $reason, $uid);
        db_exec('UPDATE create_change_requests SET approval_request_id = ? WHERE id = ?', [$approvalId, $id]);
        audit('request', 'create_change_requests', (int)$id, $label . ' submitted — pending approval #' . $approvalId . ' (no record was saved yet)');
        flash('success', __('Request sent to Owner/Admin for approval. Nothing has been added yet.'));
        redirect('approvals/mine/' . $approvalId);
        return true;
    }

    /** Apply a pending create after Owner/Admin approval. Called inside Approvals::decide transaction. */
    public static function applyDecision(int $id, int $deciderId): array {
        self::ensureSchema();
        $row = db_one('SELECT * FROM create_change_requests WHERE id = ?', [$id]);
        if (!$row) throw new RuntimeException(__('Request not found.'));
        if ($row['status'] !== 'pending') throw new RuntimeException(__('This request has already been decided.'));
        [$pattern, $rule, $params] = self::matchRule((string)$row['route']);
        if (!$rule) throw new RuntimeException(__('The handler for this request is no longer available.'));

        $payload = json_decode((string)$row['payload'], true);
        $query = json_decode((string)$row['query'], true);
        if (!is_array($payload)) throw new RuntimeException(__('The stored request is invalid.'));
        $query = is_array($query) ? $query : [];

        $controller = (string)($row['controller'] ?? '');
        $method = (string)($row['method'] ?? '');
        if ($controller === '' || $method === '' || !class_exists($controller) || !method_exists($controller, $method)) {
            throw new RuntimeException(__('The original handler is no longer available.'));
        }

        $label = self::label($rule, $payload, is_array($query) ? $query : []);
        if (class_exists('EditPolicy')) {
            EditPolicy::setCreatorContext((int)$row['requested_by'], (string)($row['requested_at'] ?? now_local()));
        }
        try {
            $result = self::runApply(function () use ($payload, $query, $controller, $method) {
                $_POST = array_merge($payload, ['csrf' => csrf_token()]);
                $_GET = is_array($query) ? array_merge($_GET, $query) : $_GET;
                call_user_func([$controller, $method]);
            });
        } finally {
            if (class_exists('EditPolicy')) EditPolicy::setCreatorContext(null, null);
        }
        if (!$result['ok']) throw new RuntimeException($result['message'] ?: __('The request could not be applied.'));

        db_exec("UPDATE create_change_requests SET status = 'approved', decided_by = ?, decided_at = ?, applied_by = ?, applied_at = ? WHERE id = ?",
            [$deciderId, now_local(), $deciderId, now_local(), $id]);
        audit('create_apply', 'create_change_requests', $id, $label . ' approved and added by user #' . $deciderId
            . ' — approval #' . (int)$row['approval_request_id']);
        return ['approved', $id, 'new record applied: ' . $label];
    }

    /** Reject a pending create. No live record exists, so nothing is reversed. */
    public static function rejectDecision(int $id, int $deciderId, string $note): void {
        self::ensureSchema();
        $row = db_one('SELECT * FROM create_change_requests WHERE id = ?', [$id]);
        if (!$row || $row['status'] !== 'pending') return;
        db_exec("UPDATE create_change_requests SET status = 'rejected', decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?",
            [$deciderId, now_local(), $note, $id]);
        audit('create_reject', 'create_change_requests', $id, 'Pending new record rejected: ' . $note
            . ' — approval #' . (int)$row['approval_request_id']);
    }

    /** Approval inbox/detail information for a queued create. */
    public static function source(int $id): array {
        self::ensureSchema();
        $row = db_one('SELECT * FROM create_change_requests WHERE id = ?', [$id]);
        if (!$row) {
            return ['party' => null, 'description' => __('Request not found.'), 'status' => null,
                'create' => ['rows' => []]];
        }
        $payload = json_decode((string)$row['payload'], true);
        $query = json_decode((string)$row['query'], true);
        $payload = is_array($payload) ? $payload : [];
        $query = is_array($query) ? $query : [];
        [$pattern, $rule, $params] = self::matchRule((string)$row['route']);
        $rule = $rule ?? [];
        $label = self::label($rule, $payload, $query);
        $rows = [];
        foreach ($payload as $key => $value) {
            if (in_array($key, ['csrf', 'idem_key'], true)) continue;
            if (is_array($value)) {
                $display = count($value) . ' ' . __('line(s)');
            } else {
                $display = (string)$value;
            }
            $rows[] = ['field' => ucwords(str_replace('_', ' ', (string)$key)), 'value' => mb_substr($display, 0, 180)];
        }
        return [
            'party' => (string)($row['party'] ?? '') ?: $label,
            'party_code' => $label,
            'description' => self::description($rule, $payload, $query, $label),
            'date' => self::dateFor($rule, $payload, $query),
            'status' => (string)$row['status'],
            'amount' => (float)$row['amount'],
            'create' => ['rows' => $rows],
        ];
    }

    /* ================= internals ================= */

    /** Route pattern => whitelisted POST fields. Nothing else is ever queued. */
    private static function rules(): array {
        $salesmanPaymentFields = [
            'salesman_id' => true, 'date' => true, 'total_amount' => true,
            'cash_amount' => true, 'bank_amount' => true, 'cash_account_id' => true,
            'bank_account_id' => true, 'bank_reference' => true, 'invoice_id' => true,
            'collected_by_salesman_id' => true,
            'customer_id' => true, 'notes' => true, 'idem_key' => true,
            'allocation_mode' => true, 'allocations' => true,
        ];
        $salesmanIssueFields = [
            'recovery_action' => true, 'date' => true, 'product_id' => true,
            'paid_qty' => true, 'bonus_qty' => true, 'issue_rate' => true,
            'reference' => true, 'notes' => true, 'customer_id' => true,
            'area' => true, 'idem_key' => true,
        ];
        return [
            'cashbank/receipts/new' => [
                'label' => __('Customer Receipt'), 'request_type' => 'receipt', 'perm' => 'cashbank.receipt',
                'fields' => ['customer_id', 'contact_name', 'account_id', 'date', 'amount', 'reference', 'notes', 'idem_key'],
                'amount_field' => 'amount', 'date_field' => 'date', 'party_field' => 'contact_name',
                'party_kind' => 'customer', 'party_id_field' => 'customer_id',
                'summary_fields' => ['date', 'amount', 'contact_name', 'account_id', 'reference'],
            ],
            'salesmen/money-collection' => [
                'label' => __('Salesman Money Collection'), 'request_type' => 'salesman_collection', 'perm' => 'salesmen.settle',
                'fields' => $salesmanPaymentFields, 'amount_field' => 'total_amount', 'date_field' => 'date',
                'party_kind' => 'salesman', 'party_id_field' => 'salesman_id',
                'summary_fields' => ['date', 'salesman_id', 'invoice_id', 'total_amount', 'cash_amount', 'bank_amount', 'notes'],
            ],
            'salesmen/{id}/account' => [
                'when' => static fn(): bool => in_array((string)inp('recovery_action'), ['issue', 'payment'], true),
                'perm' => 'salesmen.settle',
                'label' => static fn(array $p): string => (($p['recovery_action'] ?? '') === 'issue')
                    ? __('Salesman Goods Issue') : __('Salesman Money Collection'),
                'request_type' => static fn(array $p): string => (($p['recovery_action'] ?? '') === 'issue')
                    ? 'salesman_issue' : 'salesman_collection',
                'fields' => $salesmanPaymentFields + $salesmanIssueFields,
                'amount' => static fn(array $p, array $q): float => (($p['recovery_action'] ?? '') === 'issue')
                    ? round(num($p['paid_qty'] ?? 0) * num($p['issue_rate'] ?? 0), 2)
                    : round(num($p['total_amount'] ?? 0), 2),
                'date_field' => 'date', 'party_kind' => 'salesman', 'party_id_field' => 'id',
                'summary_fields' => ['recovery_action', 'date', 'invoice_id', 'total_amount', 'product_id', 'paid_qty', 'bonus_qty', 'issue_rate', 'customer_id', 'notes'],
            ],
            'salesmen/{id}/recovery' => [
                'when' => static fn(): bool => (string)inp('recovery_action') !== 'return',
                'perm' => 'salesmen.settle',
                'label' => __('Salesman Money Collection'), 'request_type' => 'salesman_collection',
                'fields' => $salesmanPaymentFields, 'amount_field' => 'total_amount', 'date_field' => 'date',
                'party_kind' => 'salesman', 'party_id_field' => 'id',
                'summary_fields' => ['date', 'invoice_id', 'total_amount', 'cash_amount', 'bank_amount', 'notes'],
            ],
            'salesmen/{id}/pay' => [
                'label' => __('Salesman Repayment'), 'request_type' => 'salesman_collection', 'perm' => 'salesmen.settle',
                'fields' => ['id', 'amount', 'account_id', 'notes'], 'amount_field' => 'amount',
                'party_kind' => 'salesman', 'party_id_field' => 'id',
                'summary_fields' => ['amount', 'account_id', 'notes'],
            ],
            'attendance' => [
                'label' => __('Daily Attendance'), 'request_type' => 'attendance', 'perm' => 'attendance.mark',
                'fields' => ['date', 'q', 'kind', 'designation', 'status'],
                'date_field' => 'date', 'summary_fields' => ['date', 'status'],
            ],
            'production/run' => [
                'label' => __('Daily Production Entry'), 'request_type' => 'production', 'perm' => 'production.create',
                'fields' => [
                    'date', 'notes', 'idem_key', 'auto_deduct_bom', 'auto_deduct',
                    'items', 'rm_items',
                ],
                'date_field' => 'date', 'party_field' => 'notes',
                'amount' => static fn(array $p): float => round(array_sum(array_map('num', (array)($p['items']['qty'] ?? []))), 2),
                'summary_fields' => ['date', 'notes', 'items', 'rm_items'],
            ],
            'purchase/invoices/new' => [
                'when' => static fn(): bool => !empty($_POST['is_raw']) || !empty($_GET['raw']),
                'label' => __('Raw Material Restock'), 'request_type' => 'raw_restock', 'perm' => 'purchase.receive',
                'fields' => [
                    'supplier_id', 'warehouse_id', 'date', 'discount', 'supplier_invoice_no',
                    'amount_paid', 'cash_account_id', 'po_id', 'is_raw', 'idem_key', 'items',
                ],
                'date_field' => 'date', 'party_kind' => 'supplier', 'party_id_field' => 'supplier_id',
                'amount' => static fn(array $p): float => round(array_sum(array_map('num', (array)($p['items']['line_total'] ?? []))), 2),
                'summary_fields' => ['date', 'supplier_id', 'warehouse_id', 'supplier_invoice_no', 'amount_paid', 'items'],
            ],
            'customers/invoices/new' => [
                'label' => __('Customer Product Issue Invoice'), 'request_type' => 'customer_invoice', 'perm' => 'sales.create',
                'fields' => [
                    'customer_id', 'new_customer_name', 'new_customer_phone', 'new_customer_address',
                    'salesman_id', 'date', 'items', 'idem_key',
                ],
                'amount' => static function (array $p): float {
                    $total = 0.0;
                    foreach ((array)($p['items']['qty'] ?? []) as $i => $qty) {
                        $rate = (array)($p['items']['rate'] ?? []);
                        $total += round(num($qty) * num($rate[$i] ?? 0), 2);
                    }
                    return round($total, 2);
                },
                'date_field' => 'date', 'party_field' => 'new_customer_name',
                'party_kind' => 'customer', 'party_id_field' => 'customer_id',
                'summary_fields' => ['customer_id', 'new_customer_name', 'new_customer_phone', 'salesman_id', 'date', 'items'],
            ],
            'personal-loans/new' => self::loanRule(),
            'dasti/new' => self::loanRule(),
        ];
    }

    private static function loanRule(): array {
        return [
            'label' => __('Loan / Dasti'), 'request_type' => 'dasti_loan', 'perm' => 'personal_loans.manage',
            'fields' => ['person_name', 'phone', 'loan_date', 'expected_date', 'original_amount', 'account_id', 'description', 'notes'],
            'amount_field' => 'original_amount', 'date_field' => 'loan_date', 'party_field' => 'person_name',
            'summary_fields' => ['person_name', 'loan_date', 'original_amount', 'expected_date', 'account_id', 'notes'],
        ];
    }

    private static function matchRule(string $route): array {
        $rules = self::rules();
        if (isset($rules[$route])) return [$route, $rules[$route], []];
        $rp = explode('/', $route);
        foreach ($rules as $pattern => $rule) {
            $pp = explode('/', $pattern);
            if (count($pp) !== count($rp)) continue;
            $params = [];
            $ok = true;
            foreach ($pp as $i => $seg) {
                if (preg_match('/^\{(\w+)\}$/', $seg, $m)) $params[$m[1]] = $rp[$i];
                elseif ($seg !== $rp[$i]) { $ok = false; break; }
            }
            if ($ok) return [$pattern, $rule, $params];
        }
        return [$route, null, []];
    }

    /** Copy only whitelisted fields, recursively normalized and size-capped. */
    private static function normalize(array $rule): array {
        $out = [];
        foreach (($rule['fields'] ?? []) as $field) {
            if (!array_key_exists($field, $_POST)) continue;
            $value = self::clean($_POST[$field], 0);
            if ($value !== null) $out[$field] = $value;
        }
        return $out;
    }

    private static function clean($value, int $depth) {
        if (is_array($value)) {
            if ($depth >= 3) return null;
            $out = [];
            foreach ($value as $key => $item) {
                if (count($out) >= 200) break;
                $key = (string)$key;
                if (!preg_match('/^[A-Za-z0-9_:\[\]\-]+$/', $key)) continue;
                $clean = self::clean($item, $depth + 1);
                if ($clean !== null) $out[$key] = $clean;
            }
            return $out;
        }
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_int($value) || is_float($value)) return (string)$value;
        if (is_string($value)) return mb_substr(trim($value), 0, 2000);
        return null;
    }

    /** Keep the query string deterministic; route params and filters only. */
    private static function normalizeQuery(): array {
        $out = [];
        foreach ($_GET as $key => $value) {
            if (!is_string($key) || !preg_match('/^[A-Za-z0-9_]+$/', $key)) continue;
            if (is_scalar($value)) $out[$key] = mb_substr(trim((string)$value), 0, 200);
        }
        ksort($out);
        return $out;
    }

    private static function requestType(array $rule, array $payload, array $query): string {
        $type = $rule['request_type'] ?? 'other';
        if (is_callable($type)) $type = $type($payload, $query);
        return mb_substr((string)$type, 0, 40);
    }

    private static function label(array $rule, array $payload, array $query): string {
        $label = $rule['label'] ?? __('New Record');
        if (is_callable($label)) $label = $label($payload, $query);
        return (string)$label;
    }

    private static function amount(array $rule, array $payload, array $query): float {
        if (!empty($rule['amount']) && is_callable($rule['amount'])) {
            return round((float)$rule['amount']($payload, $query), 2);
        }
        $field = $rule['amount_field'] ?? 'amount';
        return round(num($payload[$field] ?? 0), 2);
    }

    private static function party(array $rule, array $payload, array $query): string {
        $field = $rule['party_field'] ?? null;
        if ($field && isset($payload[$field]) && (string)$payload[$field] !== '') return (string)$payload[$field];
        $kind = $rule['party_kind'] ?? '';
        $idField = $rule['party_id_field'] ?? '';
        $id = (int)($payload[$idField] ?? $query[$idField] ?? 0);
        if ($kind === 'salesman' && $id > 0) {
            return (string)db_val('SELECT name FROM salesmen WHERE id = ?', [$id]);
        }
        if ($kind === 'customer' && $id > 0) {
            return (string)db_val('SELECT name FROM customers WHERE id = ?', [$id]);
        }
        if ($kind === 'supplier' && $id > 0) {
            return (string)db_val('SELECT name FROM suppliers WHERE id = ?', [$id]);
        }
        return '';
    }

    private static function dateFor(array $rule, array $payload, array $query): ?string {
        $field = $rule['date_field'] ?? 'date';
        $date = (string)($payload[$field] ?? $query[$field] ?? '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;
    }

    private static function description(array $rule, array $payload, array $query, string $label): string {
        $parts = [$label];
        foreach (($rule['summary_fields'] ?? []) as $field) {
            $value = $payload[$field] ?? $query[$field] ?? null;
            if ($value === null || $value === '') continue;
            if (is_array($value)) {
                $parts[] = ucwords(str_replace('_', ' ', $field)) . ': ' . count($value) . ' ' . __('line(s)');
            } else {
                $parts[] = ucwords(str_replace('_', ' ', $field)) . ': ' . mb_substr((string)$value, 0, 80);
            }
        }
        return implode(' · ', $parts) . ' · ' . __('Awaiting Owner/Admin approval');
    }

    private static function backRoute(string $pattern, array $params): string {
        foreach ($params as $key => $value) {
            $pattern = str_replace('{' . $key . '}', (string)$value, $pattern);
        }
        return $pattern;
    }

    private static function fail(string $message, string $pattern, array $params): void {
        flash('error', $message);
        redirect(self::backRoute($pattern, $params));
    }

    private static function capture(callable $fn): array {
        $flashBefore = $_SESSION['flash'] ?? [];
        $postBefore = $_POST;
        $getBefore = $_GET;
        $filesBefore = $_FILES;
        $methodBefore = $_SERVER['REQUEST_METHOD'] ?? 'POST';
        $wasCapturing = class_exists('EditPolicy') && EditPolicy::capturing();
        $redirect = null;
        $error = '';
        $newFlashes = [];
        self::setCapturing(true);
        $level = ob_get_level();
        ob_start();
        try {
            $fn();
        } catch (EditPolicyRedirect $e) {
            $redirect = [$e->redirectRoute, $e->redirectParams];
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            $newFlashes = array_slice($_SESSION['flash'] ?? [], count($flashBefore));
            while (ob_get_level() > $level) ob_end_clean();
            self::setCapturing($wasCapturing);
            $_SESSION['flash'] = $flashBefore;
            $_POST = $postBefore;
            $_GET = $getBefore;
            $_FILES = $filesBefore;
            $_SERVER['REQUEST_METHOD'] = $methodBefore;
        }
        $sentinel = EditPolicyRedirect::SENTINEL;
        // Some controllers wrap redirects in try/catch and re-flash the sentinel as
        // "Purchase failed: edit policy redirect". It still means the controller
        // completed; only real validation messages must block the queue.
        $isSentinel = static fn(string $msg): bool => str_contains(mb_strtolower($msg), $sentinel);
        $newFlashes = array_values(array_filter($newFlashes,
            static fn($f) => !$isSentinel((string)($f['msg'] ?? ''))));
        if ($isSentinel($error) || $error === '') {
            foreach ($newFlashes as $f) {
                if (($f['type'] ?? '') === 'error') { $error = (string)($f['msg'] ?? 'Request failed.'); break; }
            }
        }
        if ($isSentinel($error)) $error = '';
        if ($redirect === null && $error === '') $error = 'The form did not complete.';
        return ['ok' => $error === '' && $redirect !== null, 'message' => $error, 'redirect' => $redirect];
    }

    private static function runDry(callable $fn): array {
        $result = null;
        self::$validating = true;
        try {
            Database::transaction(function () use (&$result, $fn) {
                $result = self::capture($fn);
                throw new CreatePolicyRollback();
            });
        } catch (CreatePolicyRollback $e) {
            // Expected: validation ran, but no live record was kept.
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'redirect' => null];
        } finally {
            self::$validating = false;
        }
        return $result ?: ['ok' => false, 'message' => 'Validation failed.', 'redirect' => null];
    }

    private static function runApply(callable $fn): array {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            return self::capture($fn);
        } finally {
            $_SERVER['REQUEST_METHOD'] = 'POST';
        }
    }
}
