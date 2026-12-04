<?php
/**
 * Record-edit control.
 *
 * Owner/Admin: field edits are applied immediately, then audited + notified.
 * Manager/Accountant: edits are validated with a rolled-back dry run, stored as a
 * pending change, and applied only after an Owner/Admin approves the request.
 * Every request is tied to provable creator metadata; legacy rows with unclear
 * ownership are refused instead of being guessed.
 */

final class EditPolicyRedirect extends RuntimeException {
    public const SENTINEL = 'edit policy redirect';
    public string $redirectRoute;
    public array $redirectParams;
    public function __construct(string $route, array $params = []) {
        parent::__construct(self::SENTINEL);
        $this->redirectRoute = $route;
        $this->redirectParams = $params;
    }
}

final class EditPolicyRollback extends RuntimeException {}

final class EditPolicy {
    private static bool $capturing = false;
    private static bool $schemaChecked = false;
    private static bool $trackingInsert = false;
    private static array $columnCache = [];
    private static ?int $creatorOverride = null;
    private static ?string $creatorDateOverride = null;

    public static function capturing(): bool { return self::$capturing; }

    /** Shared with CreatePolicy so the same redirect capture works for create dry-runs. */
    public static function setCapturing(bool $on): void { self::$capturing = $on; }

    /** Replay of an approved create must credit the original requester, not the approving Owner/Admin. */
    public static function setCreatorContext(?int $userId, ?string $createdAt = null): void {
        self::$creatorOverride = $userId;
        self::$creatorDateOverride = $createdAt;
    }

    /** Runtime setup for existing installs that predate this feature. */
    public static function ensureSchema(): void {
        if (self::$schemaChecked) return;
        self::$schemaChecked = true;
        try {
            db_val('SELECT COUNT(*) FROM edit_change_requests');
        } catch (Throwable $e) {
            try {
                if (Database::driver() === 'sqlite') {
                    db_exec('CREATE TABLE IF NOT EXISTS edit_record_owners (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        entity VARCHAR(80) NOT NULL,
                        entity_id INT NOT NULL,
                        created_by INT NOT NULL,
                        created_at DATETIME NOT NULL,
                        updated_by INT NULL,
                        updated_at DATETIME NULL,
                        source VARCHAR(30) NOT NULL DEFAULT \'insert\',
                        UNIQUE (entity, entity_id)
                    )');
                    db_exec('CREATE TABLE IF NOT EXISTS edit_change_requests (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        entity VARCHAR(80) NOT NULL,
                        entity_id INT NOT NULL,
                        route VARCHAR(160) NOT NULL,
                        requested_by INT NOT NULL,
                        requested_at DATETIME NOT NULL,
                        status VARCHAR(12) NOT NULL DEFAULT \'pending\',
                        proposed_changes TEXT NOT NULL,
                        before_values TEXT NULL,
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
                    db_exec('CREATE INDEX IF NOT EXISTS idx_eco_entity ON edit_record_owners (entity, entity_id)');
                    db_exec('CREATE INDEX IF NOT EXISTS idx_ecr_status ON edit_change_requests (status, requested_at)');
                    db_exec('CREATE INDEX IF NOT EXISTS idx_ecr_entity ON edit_change_requests (entity, entity_id)');
                } else {
                    db_exec('CREATE TABLE IF NOT EXISTS edit_record_owners (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        entity VARCHAR(80) NOT NULL,
                        entity_id INT NOT NULL,
                        created_by INT NOT NULL,
                        created_at DATETIME NOT NULL,
                        updated_by INT NULL,
                        updated_at DATETIME NULL,
                        source VARCHAR(30) NOT NULL DEFAULT \'insert\',
                        UNIQUE KEY uq_eco_entity (entity, entity_id),
                        INDEX idx_eco_creator (created_by, created_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
                    db_exec('CREATE TABLE IF NOT EXISTS edit_change_requests (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        entity VARCHAR(80) NOT NULL,
                        entity_id INT NOT NULL,
                        route VARCHAR(160) NOT NULL,
                        requested_by INT NOT NULL,
                        requested_at DATETIME NOT NULL,
                        status VARCHAR(12) NOT NULL DEFAULT \'pending\',
                        proposed_changes LONGTEXT NOT NULL,
                        before_values LONGTEXT NULL,
                        approval_request_id INT NULL,
                        controller VARCHAR(120) NULL,
                        method VARCHAR(120) NULL,
                        decided_by INT NULL,
                        decided_at DATETIME NULL,
                        decision_note TEXT NULL,
                        applied_by INT NULL,
                        applied_at DATETIME NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_ecr_status (status, requested_at),
                        INDEX idx_ecr_entity (entity, entity_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
                }
            } catch (Throwable $e) {
                error_log('edit policy schema: ' . $e->getMessage());
            }
        }
        self::ensureColumn('edit_change_requests', 'controller', 'VARCHAR(120) NULL');
        self::ensureColumn('edit_change_requests', 'method', 'VARCHAR(120) NULL');
    }

    private static function ensureColumn(string $table, string $column, string $definition): void {
        try {
            if (in_array($column, self::columns($table, true), true)) return;
            db_exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
        } catch (Throwable $e) {
            error_log('edit policy column ' . $column . ': ' . $e->getMessage());
        }
    }

    /** Whitelisted entity tables whose inserts should record their creator. */
    public static function trackedTables(): array {
        $tables = [];
        foreach (self::rules() as $rule) {
            if (!empty($rule['settings'])) continue;
            $tables[$rule['table']] = true;
        }
        return array_keys($tables);
    }

    /** Called by db_insert() at insert time, inside the caller's transaction. */
    public static function trackInsert(string $table, int $id): void {
        if ($id <= 0 || self::$trackingInsert) return;
        if (!in_array($table, self::trackedTables(), true)) return;
        $uid = self::$creatorOverride ?? (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) return;
        $createdAt = self::$creatorDateOverride ?: now_local();
        self::ensureSchema();
        self::$trackingInsert = true;
        try {
            $exists = db_val('SELECT id FROM edit_record_owners WHERE entity = ? AND entity_id = ?', [$table, $id]);
            if ($exists) {
                db_exec('UPDATE edit_record_owners SET created_by = ?, created_at = ?, source = ? WHERE entity = ? AND entity_id = ?',
                    [$uid, $createdAt, 'insert', $table, $id]);
            } else {
                db_exec('INSERT INTO edit_record_owners (entity, entity_id, created_by, created_at, updated_by, updated_at, source) VALUES (?,?,?,?,?,?,?)',
                    [$table, $id, $uid, $createdAt, null, null, 'insert']);
            }
        } catch (Throwable $e) {
            error_log('edit owner track: ' . $e->getMessage());
        } finally {
            self::$trackingInsert = false;
        }
    }

    /**
     * Central POST guard. Returns true when the request was fully handled here.
     * The caller must not invoke the original controller when this returns true.
     */
    public static function guard(string $route, string $class, string $action): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return false;
        [$rule, $params] = self::matchRule($route);
        if (!$rule) return false;
        if (!empty($rule['when']) && !$rule['when']()) return false;

        self::ensureSchema();
        csrf_verify(); // This guard bypasses the controller, so CSRF must be checked here.
        $rule['controller'] = $class;
        $rule['method'] = $action;

        if (!empty($rule['settings'])) {
            $id = 0;
            $row = self::settingsRow($rule);
        } else {
            $id = (int)($params['id'] ?? ($_POST['id'] ?? 0));
            if ($id <= 0) { self::fail(__('Invalid record.'), $rule); }
            $row = self::fetchRow($rule['table'], $id);
            if (!$row) { self::fail(__('Record not found.'), $rule); }
        }
        $before = self::snapshot($rule, $row);

        if (is_owner_or_admin()) {
            $result = self::runDirect(function () use ($class, $action) { call_user_func([$class, $action]); });
            if (!$result['ok']) {
                $_SESSION['flash'] = $result['flashBefore'];
                self::fail($result['message'] ?: __('The edit could not be saved.'), $rule);
            }
            $afterRow = !empty($rule['settings']) ? self::settingsRow($rule) : self::fetchRow($rule['table'], $id);
            $diff = self::diff($before, self::snapshot($rule, $afterRow), $rule);
            if ($diff) {
                $label = self::recordLabel($rule, $afterRow ?: $row, $id);
                audit('edit', $rule['table'], $id, self::auditText($rule, $label, $diff));
                self::notifyEditors($rule, $id, $label, $diff, (int)($_SESSION['user_id'] ?? 0),
                    'record_edit', __('Record edited'));
            }
            self::redirectNow($result['redirect'], $rule);
            return true;
        }

        if (!($rule['manager_allowed'] ?? true)) {
            http_response_code(403);
            exit('Forbidden — this record may only be changed by Owner/Admin.');
        }
        $roles = Auth::roleCodes();
        if (!array_intersect(['manager', 'accountant'], $roles)) {
            http_response_code(403);
            exit('Forbidden — only Owner/Admin may edit records directly.');
        }
        if (self::hasUploads()) {
            self::fail(__('File and photo changes must be made by Owner/Admin. Please save text fields first.'), $rule);
        }

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $owner = self::ownership($rule, $row, $id);
        if (!$owner || (int)$owner['created_by'] !== $uid) {
            self::fail(__('You can only submit edits for records you created. Older records without clear ownership cannot be edited.'), $rule);
        }
        if (substr((string)$owner['created_at'], 0, 10) !== today()) {
            self::fail(__('Edits are only allowed on the same calendar day the record was created.'), $rule);
        }
        if (!empty($rule['settings'])) {
            self::fail(__('Company settings may only be changed by Owner/Admin.'), $rule);
        }
        $existing = db_one("SELECT id FROM edit_change_requests WHERE entity = ? AND entity_id = ? AND status = 'pending'", [$rule['table'], $id]);
        if ($existing) {
            self::fail(__('An edit for this record is already awaiting approval.'), $rule);
        }

        $proposed = self::proposedValues($rule, false);
        if (!$proposed) { self::fail(__('No editable fields were submitted.'), $rule); }
        foreach ($proposed as $value) {
            if (is_array($value) || is_object($value)) {
                self::fail(__('Invalid field value in the submitted edit.'), $rule);
            }
        }

        // Validate through the real controller, then roll back every write it made.
        $dry = self::runDry(function () use ($rule, $id, $proposed, $class, $action) {
            $_POST = self::controllerPost($rule, $id, $proposed);
            call_user_func([$class, $action]);
        });
        if (!$dry['ok']) {
            self::fail($dry['message'] ?: __('The submitted changes are invalid.'), $rule);
        }

        $label = self::recordLabel($rule, $row, $id);
        $diff = self::diff(array_intersect_key($before, $proposed), $proposed, $rule);
        if (!$diff) { self::fail(__('No values were changed.'), $rule); }

        [$editId, $approvalId] = self::queue($rule, $id, $route, $proposed, $before, $uid, $label);
        audit('edit_request', $rule['table'], $id, self::auditText($rule, $label, $diff) . ' — pending approval #' . $approvalId);
        flash('success', __('Edit submitted for Owner/Admin approval. No changes have been applied yet.'));
        redirect('approvals/mine/' . $approvalId);
        return true;
    }

    /** Apply a pending edit. Called from Approvals::decide() inside its transaction. */
    public static function applyDecision(int $editId, int $deciderId): array {
        self::ensureSchema();
        $edit = db_one('SELECT * FROM edit_change_requests WHERE id = ?', [$editId]);
        if (!$edit) throw new RuntimeException(__('Edit request not found.'));
        if ($edit['status'] !== 'pending') throw new RuntimeException(__('This edit request has already been decided.'));
        [$rule] = self::matchRule((string)$edit['route']);
        if (!$rule) throw new RuntimeException(__('The edit rule for this request is no longer available.'));
        $id = (int)$edit['entity_id'];
        $beforeRow = !empty($rule['settings']) ? self::settingsRow($rule) : self::fetchRow($rule['table'], $id);
        if (!$beforeRow && empty($rule['settings'])) throw new RuntimeException(__('The record being edited no longer exists.'));

        $proposed = json_decode((string)$edit['proposed_changes'], true);
        if (!is_array($proposed)) throw new RuntimeException(__('The stored edit changes are invalid.'));
        $before = self::snapshot($rule, $beforeRow);

        $controller = (string)($edit['controller'] ?? '');
        $method = (string)($edit['method'] ?? '');
        $result = self::runApply($rule, $id, $proposed, $controller, $method, (string)$edit['route']);
        if (!$result['ok']) throw new RuntimeException($result['message'] ?: __('The edit could not be applied.'));

        $afterRow = !empty($rule['settings']) ? self::settingsRow($rule) : self::fetchRow($rule['table'], $id);
        $diff = self::diff($before, self::snapshot($rule, $afterRow), $rule);
        db_exec("UPDATE edit_change_requests SET status = 'approved', decided_by = ?, decided_at = ?, applied_by = ?, applied_at = ? WHERE id = ?",
            [$deciderId, now_local(), $deciderId, now_local(), $editId]);
        $label = self::recordLabel($rule, $afterRow ?: $beforeRow, $id);
        audit('edit_apply', $rule['table'], $id, self::auditText($rule, $label, $diff) . ' — approval #' . (int)$edit['approval_request_id']);
        self::notifyEditors($rule, $id, $label, $diff, $deciderId, 'record_edit', __('Pending edit applied'),
            (int)$edit['requested_by']);
        return ['approved', $id, 'record edit applied'];
    }

    /** Reject a pending edit without touching the source record. */
    public static function rejectDecision(int $editId, int $deciderId, string $note): void {
        self::ensureSchema();
        $edit = db_one('SELECT * FROM edit_change_requests WHERE id = ?', [$editId]);
        if (!$edit || $edit['status'] !== 'pending') return;
        db_exec("UPDATE edit_change_requests SET status = 'rejected', decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?",
            [$deciderId, now_local(), $note, $editId]);
        [$rule] = self::matchRule((string)$edit['route']);
        audit('edit_reject', $rule['table'] ?? 'edit_change_requests', (int)$edit['entity_id'],
            'Pending edit rejected: ' . $note);
    }

    /** Source details for the approval inbox/detail views. */
    public static function source(int $editId): array {
        self::ensureSchema();
        $edit = db_one('SELECT * FROM edit_change_requests WHERE id = ?', [$editId]);
        if (!$edit) return ['party' => null, 'description' => __('Edit request not found.'), 'status' => null, 'edit' => []];
        [$rule] = self::matchRule((string)$edit['route']);
        $rule = $rule ?? ['table' => 'record', 'fields' => []];
        $label = self::entityLabel($rule['table'] ?? 'record');
        $recordLabel = self::recordLabel($rule, null, (int)$edit['entity_id']);
        $before = json_decode((string)$edit['before_values'], true);
        $proposed = json_decode((string)$edit['proposed_changes'], true);
        $before = is_array($before) ? $before : [];
        $proposed = is_array($proposed) ? $proposed : [];
        // Only fields the requester actually proposed may appear as changes.
        $diff = self::diff(array_intersect_key($before, $proposed), $proposed, $rule);
        return [
            'party' => $recordLabel,
            'party_code' => $label,
            'description' => __('Proposed changes to ') . $label . ' #' . (int)$edit['entity_id'],
            'status' => $edit['status'],
            'date' => $edit['requested_at'],
            'edit' => [
                'entity' => $rule['table'] ?? null,
                'entity_id' => (int)$edit['entity_id'],
                'label' => $label,
                'route' => $edit['route'],
                'diff' => $diff,
                'status' => $edit['status'],
                'applied_at' => $edit['applied_at'] ?? null,
                'decision_note' => $edit['decision_note'] ?? null,
            ],
        ];
    }

    /* ================= internals ================= */

    /** Route pattern => controller, table, and whitelisted form fields. */
    private static function rules(): array {
        return [
            'products/{id}/edit' => [
                'table' => 'products', 'view' => 'products/{id}/edit',
                'fields' => [
                    'sku' => 'sku', 'name' => 'name', 'description' => 'description',
                    'category_id' => 'category_id', 'unit_id' => 'unit_id', 'kind' => 'kind', 'pack_size' => 'pack_size',
                    'purchase_price' => 'purchase_price', 'sale_price' => 'sale_price', 'issue_rate' => 'issue_rate',
                    'min_price' => 'min_price', 'reorder_level' => 'reorder_level',
                    'has_expiry' => 'has_expiry', 'is_active' => 'is_active',
                    'pack_pieces' => null, 'bundle_packs' => null, 'packet_bundles' => null, 'from' => null,
                ],
                'checkboxes' => ['has_expiry', 'is_active'],
            ],
            'customers/{id}/edit' => [
                'table' => 'customers', 'view' => 'customers/{id}/edit',
                'fields' => [
                    'code' => 'code', 'name' => 'name', 'contact_person' => 'contact_person', 'phone' => 'phone',
                    'province_id' => 'province_id', 'city' => 'city', 'area' => 'area', 'address' => 'address',
                    'salesman_id' => 'salesman_id', 'customer_type' => 'customer_type',
                    'opening_balance' => 'opening_balance', 'is_active' => 'is_active', 'notes' => 'notes',
                    'alt_phone' => 'alt_phone', 'ntn' => 'ntn', 'credit_limit' => 'credit_limit', 'opening_type' => 'opening_type',
                ],
                'checkboxes' => ['is_active'],
            ],
            'suppliers/{id}/edit' => [
                'table' => 'suppliers', 'view' => 'suppliers/{id}/edit',
                'fields' => [
                    'code' => 'code', 'name' => 'name', 'phone' => 'phone', 'address' => 'address', 'city' => 'city',
                    'ntn' => 'ntn', 'opening_balance' => 'opening_balance', 'opening_type' => 'opening_type', 'is_active' => 'is_active',
                ],
                'checkboxes' => ['is_active'],
            ],
            'salesmen/{id}/edit' => [
                'table' => 'salesmen', 'view' => 'salesmen/{id}/edit',
                'fields' => [
                    'code' => 'code', 'name' => 'name', 'phone' => 'phone', 'cnic' => 'cnic', 'address' => 'address',
                    'area' => 'area', 'province_id' => 'province_id', 'city_id' => 'city_id',
                    'commission_percent' => 'commission_percent', 'salary' => 'salary', 'salary_frequency' => 'salary_frequency',
                    'join_date' => 'join_date', 'vehicle_type' => 'vehicle_type', 'vehicle_reg' => 'vehicle_reg',
                    'vehicle_note' => 'vehicle_note', 'is_active' => 'is_active',
                ],
                'owner_only' => ['commission_percent', 'salary', 'salary_frequency', 'is_active'],
                'checkboxes' => ['is_active'],
            ],
            'employees/{id}/edit' => [
                'table' => 'employees', 'view' => 'employees/{id}/edit',
                'fields' => [
                    'name' => 'name', 'cnic' => 'cnic', 'phone' => 'phone', 'address' => 'address',
                    'designation' => 'designation', 'designation_custom' => null, 'department' => 'department',
                    'join_date' => 'join_date', 'salary_frequency' => 'salary_frequency', 'salary_type' => null,
                    'salary_rate' => 'salary_rate', 'payment_method' => 'payment_method',
                ],
                'owner_only' => ['salary_frequency', 'salary_type', 'salary_rate'],
            ],
            'users/{id}/edit' => [
                'table' => 'users', 'view' => 'users/{id}/edit',
                'fields' => [
                    'full_name' => 'full_name', 'email' => 'email', 'phone' => 'phone', 'branch_id' => 'branch_id',
                    'password' => null, 'roles' => null, 'perms' => null,
                ],
                'owner_only' => ['password', 'roles', 'perms'],
                'defaults' => static function (int $id): array {
                    return [
                        'roles' => array_map('intval', array_column(db_all('SELECT role_id FROM user_roles WHERE user_id = ?', [$id]), 'role_id')),
                        'perms' => user_custom_permission_ids($id),
                    ];
                },
            ],
            'personal-loans/{id}/edit' => [
                'table' => 'personal_loans', 'view' => 'personal-loans/{id}/edit',
                'fields' => [
                    'person_name' => 'person_name', 'phone' => 'phone', 'loan_date' => 'loan_date',
                    'original_amount' => 'original_amount', 'expected_date' => 'expected_date', 'account_id' => 'account_id',
                    'description' => 'description', 'notes' => 'notes',
                ],
            ],
            'company-expenses/{id}/edit' => [
                'table' => 'company_expenses', 'view' => 'company-expenses/{id}/edit',
                'fields' => [
                    'expense_date' => 'expense_date', 'category_id' => 'category_id', 'item_name' => 'item_name',
                    'quantity' => 'quantity', 'unit' => 'unit', 'rate' => 'rate', 'amount' => 'amount',
                    'payment_method' => 'payment_type', 'account_id_cash' => null, 'account_id_bank' => null, 'account_id' => 'account_id',
                    'supplier' => 'supplier', 'description' => 'description', 'notes' => 'notes',
                ],
            ],
            'maintenance/assets/{id}/edit' => [
                'table' => 'maintenance_assets', 'view' => 'maintenance/assets/{id}/edit',
                'fields' => [
                    'name' => 'name', 'asset_no' => 'asset_no', 'department' => 'department', 'location' => 'location',
                    'notes' => 'notes', 'category' => 'category', 'purchase_date' => 'purchase_date',
                    'description' => 'description', 'status' => 'status',
                ],
            ],
            'settings/warehouses' => [
                'table' => 'warehouses', 'view' => 'settings/warehouses',
                'when' => static fn(): bool => inp('action') === 'edit',
                'fields' => [
                    'action' => null, 'name' => 'name', 'branch_id' => 'branch_id', 'type' => 'type', 'is_default' => 'is_default',
                ],
                'owner_only' => ['is_default'],
                'checkboxes' => ['is_default'],
            ],
            'settings/company' => [
                'settings' => true, 'table' => 'company_settings', 'view' => 'settings/company', 'manager_allowed' => false,
                'settings_keys' => ['company_name','address','phone','email','website','ntn','strn','bank_name','bank_account_title','bank_account_no','invoice_footer','terms','advance_max_amount'],
                'fields' => [
                    'company_name' => 'company_name', 'address' => 'address', 'phone' => 'phone', 'email' => 'email',
                    'website' => 'website', 'ntn' => 'ntn', 'strn' => 'strn', 'bank_name' => 'bank_name',
                    'bank_account_title' => 'bank_account_title', 'bank_account_no' => 'bank_account_no',
                    'invoice_footer' => 'invoice_footer', 'terms' => 'terms', 'advance_max_amount' => 'advance_max_amount',
                ],
            ],
            'settings/units' => [
                'settings' => true, 'table' => 'company_settings', 'view' => 'settings/units', 'manager_allowed' => false,
                'settings_keys' => ['rm_unit_ton','rm_unit_man','packaging_pack_pieces','packaging_bundle_packs','packaging_packet_bundles','rm_consumption_approval'],
                'fields' => [
                    'rm_unit_ton' => 'rm_unit_ton', 'rm_unit_man' => 'rm_unit_man',
                    'packaging_pack_pieces' => 'packaging_pack_pieces', 'packaging_bundle_packs' => 'packaging_bundle_packs',
                    'packaging_packet_bundles' => 'packaging_packet_bundles', 'rm_consumption_approval' => 'rm_consumption_approval',
                ],
                'checkboxes' => ['rm_consumption_approval'],
            ],
            'settings/bonus-schemes' => [
                'settings' => true, 'table' => 'company_settings', 'view' => 'settings/bonus-schemes', 'manager_allowed' => false,
                'when' => static fn(): bool => inp('action') === 'save_rules',
                'settings_keys' => ['bonus_approval_threshold'],
                'fields' => ['bonus_approval_threshold' => 'bonus_approval_threshold'],
            ],
            'admin/team/{id}/edit/post' => [
                'table' => 'employees', 'view' => 'admin/team/{id}/edit', 'manager_allowed' => false,
                'fields' => [
                    'full_name' => 'name', 'cnic' => 'cnic', 'phone' => 'phone', 'designation' => 'designation',
                    'department' => 'department', 'join_date' => 'join_date', 'salary_type' => 'salary_type',
                    'salary_rate' => 'salary_rate', 'payment_method' => 'payment_method', 'is_active' => 'is_active',
                    'role' => null, 'password' => null, 'branch_id' => null, 'email' => null,
                ],
            ],
            'admin/team/{id}/salary' => [
                'table' => 'employees', 'view' => 'admin/team/{id}', 'manager_allowed' => false,
                'fields' => [
                    'salary_type' => 'salary_type', 'salary_rate' => 'salary_rate', 'effective_date' => null, 'note' => null,
                ],
            ],
        ];
    }

    private static function matchRule(string $route): array {
        $rules = self::rules();
        if (isset($rules[$route])) return [$rules[$route], []];
        $rp = explode('/', $route);
        foreach ($rules as $pattern => $rule) {
            $pp = explode('/', $pattern);
            if (count($pp) !== count($rp)) continue;
            $params = [];
            $ok = true;
            foreach ($pp as $i => $seg) {
                if (preg_match('/^\{(\w+)\}$/', $seg, $m)) { $params[$m[1]] = $rp[$i]; }
                elseif ($seg !== $rp[$i]) { $ok = false; break; }
            }
            if ($ok) return [$rule, $params];
        }
        return [null, []];
    }

    private static function fetchRow(string $table, int $id): ?array {
        return db_one('SELECT * FROM ' . $table . ' WHERE id = ?', [$id]);
    }

    private static function settingsRow(array $rule): array {
        $out = array_fill_keys($rule['settings_keys'] ?? array_values($rule['fields'] ?? []), null);
        foreach (db_all('SELECT setting_key, setting_value FROM company_settings') as $row) {
            $out[$row['setting_key']] = $row['setting_value'];
        }
        return $out;
    }

    private static function controllerPost(array $rule, int $id, array $proposed): array {
        $post = ['id' => $id, 'csrf' => csrf_token()];
        if (!empty($rule['defaults']) && is_callable($rule['defaults'])) {
            $post = array_merge($post, (array)$rule['defaults']($id));
        }
        return array_merge($post, $proposed);
    }

    private static function capture(callable $fn): array {
        $flashBefore = $_SESSION['flash'] ?? [];
        self::$capturing = true;
        ob_start();
        $redirect = null;
        $error = '';
        try {
            $fn();
        } catch (EditPolicyRedirect $e) {
            $redirect = [$e->redirectRoute, $e->redirectParams];
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        $output = ob_get_contents();
        ob_end_clean();
        self::$capturing = false;

        $newFlashes = array_slice($_SESSION['flash'] ?? [], count($flashBefore));
        // Controllers often wrap their success redirect in try/catch (Throwable).
        // Our redirect sentinel gets swallowed there and turned into a bogus error
        // flash. Drop those sentinel flashes and keep any genuine validation errors.
        $sentinel = EditPolicyRedirect::SENTINEL;
        $newFlashes = array_values(array_filter($newFlashes, static fn($f) => ($f['msg'] ?? '') !== $sentinel));
        $_SESSION['flash'] = array_merge($flashBefore, $newFlashes);
        if ($error === $sentinel) $error = '';
        if ($error === '') {
            foreach ($newFlashes as $f) {
                if (($f['type'] ?? '') === 'error') { $error = (string)($f['msg'] ?? 'Edit failed.'); break; }
            }
        }
        if ($redirect === null && $error === '') $error = 'The edit form did not complete.';
        return [
            'ok' => $error === '' && $redirect !== null,
            'message' => $error,
            'redirect' => $redirect,
            'newFlashes' => $newFlashes,
            'flashBefore' => $flashBefore,
            'output' => $output,
        ];
    }

    private static function runDirect(callable $fn): array {
        $result = null;
        try {
            Database::transaction(function () use (&$result, $fn) {
                $result = self::capture($fn);
                if (!$result['ok']) throw new RuntimeException($result['message']);
            });
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
                'redirect' => null,
                'flashBefore' => $result['flashBefore'] ?? ($_SESSION['flash'] ?? []),
            ];
        }
        return $result;
    }

    private static function runDry(callable $fn): array {
        $flashBefore = $_SESSION['flash'] ?? [];
        $postBefore = $_POST;
        $filesBefore = $_FILES;
        $methodBefore = $_SERVER['REQUEST_METHOD'] ?? 'POST';
        $_FILES = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $result = null;
        try {
            Database::transaction(function () use (&$result, $fn) {
                $result = self::capture($fn);
                throw new EditPolicyRollback();
            });
        } catch (EditPolicyRollback $e) {
            // Expected: validation ran, but nothing was committed.
        } catch (Throwable $e) {
            $result = ['ok' => false, 'message' => $e->getMessage(), 'redirect' => null, 'flashBefore' => $flashBefore];
        } finally {
            $_POST = $postBefore;
            $_FILES = $filesBefore;
            $_SERVER['REQUEST_METHOD'] = $methodBefore;
            $_SESSION['flash'] = $flashBefore;
        }
        return $result ?: ['ok' => false, 'message' => 'Validation failed.', 'redirect' => null, 'flashBefore' => $flashBefore];
    }

    private static function runApply(array $rule, int $id, array $proposed, string $controller, string $method, string $route): array {
        if ($controller === '' || $method === '' || !class_exists($controller) || !method_exists($controller, $method)) {
            return ['ok' => false, 'message' => __('The original edit handler is no longer available.'), 'redirect' => null];
        }
        $getBefore = $_GET;
        $postBefore = $_POST;
        $filesBefore = $_FILES;
        $methodBefore = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $flashBefore = $_SESSION['flash'] ?? [];
        // Reproduce the original request context exactly: route param, route name,
        // and ONLY whitelisted proposed values (plus csrf/id/action defaults).
        $_GET = array_merge($_GET, ['r' => $route, 'id' => $id]);
        $_POST = self::controllerPost($rule, $id, $proposed);
        $_FILES = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            return self::capture(function () use ($controller, $method) {
                call_user_func([$controller, $method]);
            });
        } finally {
            $_GET = $getBefore;
            $_POST = $postBefore;
            $_FILES = $filesBefore;
            $_SERVER['REQUEST_METHOD'] = $methodBefore;
            $_SESSION['flash'] = $flashBefore;
        }
    }

    private static function queue(array $rule, int $id, string $route, array $proposed, array $before, int $userId, string $label): array {
        return Database::transaction(function () use ($rule, $id, $route, $proposed, $before, $userId, $label) {
            $editId = db_insert('edit_change_requests', [
                'entity' => $rule['table'],
                'entity_id' => $id,
                'route' => $route,
                'requested_by' => $userId,
                'requested_at' => now_local(),
                'status' => 'pending',
                'proposed_changes' => json_encode($proposed, JSON_UNESCAPED_UNICODE),
                'before_values' => json_encode($before, JSON_UNESCAPED_UNICODE),
                'approval_request_id' => null,
                'controller' => $rule['controller'] ?? null,
                'method' => $rule['method'] ?? null,
                'created_at' => now_local(),
            ]);
            $approvalId = Approvals::create(
                'record_edit',
                'edit_change_request',
                (int)$editId,
                0,
                __('Approve edit to ') . $label . ' #' . $id,
                $userId
            );
            db_exec('UPDATE edit_change_requests SET approval_request_id = ? WHERE id = ?', [$approvalId, $editId]);
            return [(int)$editId, (int)$approvalId];
        });
    }

    private static function redirectNow(?array $redirect, array $rule): void {
        if ($redirect) { redirect($redirect[0], $redirect[1] ?? []); }
        $view = str_replace('{id}', (string)(int)($_GET['id'] ?? 0), $rule['view'] ?? 'dashboard');
        redirect($view);
    }

    private static function fail(string $message, array $rule): void {
        flash('error', $message);
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $view = str_replace('{id}', (string)$id, $rule['view'] ?? 'dashboard');
        redirect($view);
    }

    private static function hasUploads(): bool {
        foreach ($_FILES as $file) {
            if (!is_array($file)) continue;
            if (!empty($file['name']) || !empty($file['tmp_name'])) return true;
            foreach ($file as $v) {
                if (is_array($v) && (!empty($v['name']) || !empty($v['tmp_name']))) return true;
            }
        }
        return false;
    }

    private static function columns(string $table, bool $force = false): array {
        if (!$force && isset(self::$columnCache[$table])) return self::$columnCache[$table];
        try {
            if (Database::driver() === 'sqlite') {
                $cols = array_column(db_all('PRAGMA table_info(' . $table . ')'), 'name');
            } else {
                $cols = array_column(db_all('SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]), 'name');
            }
        } catch (Throwable $e) { $cols = []; }
        return self::$columnCache[$table] = $cols;
    }

    /** Resolve creator from explicit tracking, then the row, then a clear create audit. */
    private static function ownership(array $rule, array $row, int $id): ?array {
        $table = $rule['table'];
        self::ensureSchema();
        $explicit = db_one('SELECT created_by, created_at FROM edit_record_owners WHERE entity = ? AND entity_id = ?', [$table, $id]);

        $by = null; $bySource = null;
        $date = null; $dateSource = null;
        $authoritativeDate = false;

        if ($explicit && (int)$explicit['created_by'] > 0) {
            $by = (int)$explicit['created_by']; $bySource = 'tracking';
            if (!empty($explicit['created_at'])) {
                $date = (string)$explicit['created_at']; $dateSource = 'tracking'; $authoritativeDate = true;
            }
        }

        $cols = self::columns($table);
        $rowBy = null;
        foreach (['created_by', 'created_by_user_id', 'requested_by'] as $col) {
            if (!in_array($col, $cols, true) || !array_key_exists($col, $row) || $row[$col] === null || $row[$col] === '') continue;
            $candidate = (int)$row[$col];
            if ($candidate <= 0) continue;
            $rowBy = $candidate;
            break;
        }
        if ($rowBy !== null) {
            if ($by !== null && $by !== $rowBy) return null; // conflicting creator metadata is not proof
            if ($by === null) { $by = $rowBy; $bySource = 'row'; }
        }

        $audit = db_one("SELECT user_id, created_at FROM audit_logs WHERE entity = ? AND entity_id = ? AND user_id IS NOT NULL AND action IN ('create','created','register','registration') ORDER BY id ASC LIMIT 1",
            [$table, (string)$id]);
        if ($audit && (int)$audit['user_id'] > 0) {
            $auditBy = (int)$audit['user_id'];
            if ($by !== null && $by !== $auditBy) return null;
            if ($by === null) { $by = $auditBy; $bySource = 'audit'; }
        }
        if (!$by) return null;

        if (!$authoritativeDate) {
            $rowDate = null;
            if (array_key_exists('created_at', $row) && $row['created_at'] !== null && $row['created_at'] !== '') {
                $rowDate = (string)$row['created_at'];
            }
            if ($rowDate !== null) { $date = $rowDate; $dateSource = 'row'; }
            if ($audit && !empty($audit['created_at'])) {
                $auditDate = (string)$audit['created_at'];
                if ($date !== null && substr($date, 0, 10) !== substr($auditDate, 0, 10)) return null;
                if ($date === null) { $date = $auditDate; $dateSource = 'audit'; }
            }
        }
        if (!$date || !$dateSource) return null;
        return ['created_by' => $by, 'created_at' => $date, 'source' => $bySource . '+' . $dateSource];
    }

    private static function snapshot(array $rule, ?array $row): array {
        $out = [];
        if (!$row) return $out;
        foreach (($rule['fields'] ?? []) as $input => $column) {
            if ($column === null) continue;
            if (array_key_exists($column, $row)) $out[$input] = $row[$column];
        }
        return $out;
    }

    private static function proposedValues(array $rule, bool $admin): array {
        $out = [];
        $restricted = $admin ? [] : ($rule['owner_only'] ?? []);
        foreach (($rule['fields'] ?? []) as $input => $column) {
            if (!$admin && in_array($input, $restricted, true)) continue;
            if (array_key_exists($input, $_POST)) {
                $out[$input] = $_POST[$input];
            } elseif (!$admin && !empty($rule['checkboxes']) && in_array($input, $rule['checkboxes'], true)) {
                $out[$input] = 0;
            }
        }
        return $out;
    }

    private static function diff(array $before, array $after, array $rule): array {
        $rows = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        foreach ($keys as $key) {
            // Helper inputs (action, roles, pack_pieces, ...) are needed by controllers
            // but do not map to a stored column — never show them as changed data.
            if (array_key_exists($key, ($rule['fields'] ?? [])) && ($rule['fields'][$key] === null)) continue;
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            if (self::displayValue($old) === self::displayValue($new)) continue;
            $rows[] = [
                'field' => self::fieldLabel($key, $rule),
                'from' => self::displayValue($old),
                'to' => self::displayValue($new),
            ];
        }
        return $rows;
    }

    private static function displayValue($v): string {
        if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
        if ($v === null) return '—';
        if (is_bool($v)) return $v ? 'Yes' : 'No';
        return (string)$v;
    }

    private static function fieldLabel(string $key, array $rule): string {
        if (!empty($rule['labels'][$key])) return (string)$rule['labels'][$key];
        $map = [
            'name' => __('Name'), 'code' => __('Code'), 'sku' => __('SKU'), 'full_name' => __('Full Name'),
            'phone' => __('Phone'), 'email' => __('Email'), 'address' => __('Address'),
            'description' => __('Description'), 'category_id' => __('Category'), 'unit_id' => __('Unit'),
            'sale_price' => __('Sale Price'), 'purchase_price' => __('Purchase Price'), 'is_active' => __('Active'),
            'customer_type' => __('Customer Type'), 'opening_balance' => __('Opening Balance'),
            'opening_type' => __('Opening Type'), 'credit_limit' => __('Credit Limit'),
            'cnic' => __('CNIC'), 'area' => __('Area'), 'salary' => __('Salary'),
            'salary_rate' => __('Salary Rate'), 'salary_frequency' => __('Salary Frequency'),
            'commission_percent' => __('Commission %'), 'designation' => __('Designation'),
            'department' => __('Department'), 'join_date' => __('Join Date'), 'payment_method' => __('Payment Method'),
            'branch_id' => __('Branch'), 'person_name' => __('Person Name'), 'loan_date' => __('Loan Date'),
            'original_amount' => __('Amount'), 'expected_date' => __('Expected Date'), 'account_id' => __('Account'),
            'expense_date' => __('Expense Date'), 'item_name' => __('Item'), 'quantity' => __('Quantity'),
            'rate' => __('Rate'), 'amount' => __('Amount'), 'supplier' => __('Supplier'),
            'asset_no' => __('Asset No'), 'location' => __('Location'), 'status' => __('Status'),
            'type' => __('Type'), 'is_default' => __('Default'),
            'company_name' => __('Company Name'), 'invoice_footer' => __('Invoice Footer'),
            'terms' => __('Terms'), 'advance_max_amount' => __('Advance Limit'),
            'bank_name' => __('Bank'), 'bank_account_title' => __('Account Title'), 'bank_account_no' => __('Account No'),
            'bonus_approval_threshold' => __('Bonus Approval Threshold'),
        ];
        return $map[$key] ?? ucwords(str_replace('_', ' ', $key));
    }

    private static function recordLabel(array $rule, ?array $row, int $id): string {
        if (!empty($rule['settings'])) return self::entityLabel($rule['table'] ?? 'company_settings') . ' settings';
        if ($row) {
            foreach (['name', 'full_name', 'person_name', 'item_name', 'title', 'code', 'sku', 'asset_no', 'expense_no', 'loan_no'] as $col) {
                if (!empty($row[$col])) return (string)$row[$col] . ' #' . $id;
            }
        }
        return self::entityLabel($rule['table'] ?? 'record') . ' #' . $id;
    }

    private static function entityLabel(string $table): string {
        $map = [
            'products' => __('Product'), 'customers' => __('Customer'), 'suppliers' => __('Supplier'),
            'salesmen' => __('Salesman'), 'employees' => __('Employee'), 'users' => __('User'),
            'units' => __('Unit'), 'product_categories' => __('Product Category'),
            'branches' => __('Branch'), 'warehouses' => __('Warehouse'),
            'personal_loans' => __('Personal Loan'), 'company_expenses' => __('Company Expense'),
            'maintenance_assets' => __('Maintenance Asset'), 'expense_categories' => __('Expense Category'),
            'cash_bank_accounts' => __('Cash/Bank Account'), 'bonus_schemes' => __('Bonus Scheme'),
            'company_settings' => __('Company'),
        ];
        return $map[$table] ?? ucwords(str_replace('_', ' ', $table));
    }

    private static function auditText(array $rule, string $label, array $diff): string {
        return self::entityLabel($rule['table'] ?? 'record') . ' ' . $label . ' — '
            . json_encode($diff, JSON_UNESCAPED_UNICODE);
    }

    private static function notifyEditors(array $rule, int $id, string $label, array $diff, int $actorId, string $type, string $title, ?int $extraUserId = null): void {
        $users = Notifications::usersWithRoles(['owner', 'admin']);
        if ($extraUserId) $users[] = $extraUserId;
        $users = array_values(array_unique(array_filter(array_merge($users, [$actorId]), static fn($u) => (int)$u > 0)));
        $view = str_replace('{id}', (string)$id, $rule['view'] ?? 'dashboard');
        $lines = [];
        foreach ($diff as $d) { $lines[] = $d['field'] . ': ' . $d['from'] . ' → ' . $d['to']; }
        Notifications::send(
            $users,
            $type,
            $title . ': ' . $label,
            implode("\n", $lines),
            url($view),
            'edit_change_request',
            $id,
            'record_edit:' . bin2hex(random_bytes(8))
        );
    }
}
