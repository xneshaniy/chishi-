<?php
final class ExpensesController {
    private const REQUIRED_CATEGORIES = [
        ['Factory Maintenance & Repair', 'factory-repair', 'factory', 'factory_maintenance'],
        ['Vehicle / Car Repair & Maintenance', 'vehicle-repair', 'vehicle', 'vehicle_repair'],
        ['Machinery & Equipment Repair', 'machinery-repair', 'machinery', 'machinery_repair'],
        ['Electricity & Utilities', 'electricity-utilities', 'utilities', 'utilities'],
        ['Fuel & Transport', 'fuel-transport', 'fuel', 'fuel_transport'],
        ['Employee Salary', 'employee-salary', 'salary', 'employee_salary'],
        ['Employee Bonus', 'employee-bonus', 'bonus', 'employee_bonus'],
        ['Gifts & Special Payments', 'gifts-special-payments', 'gift', 'gift'],
        ['Food & Refreshments', 'food-refreshments', 'food', 'food'],
        ['Office Expenses', 'office-expenses', 'office', 'office'],
        ['Raw Material & Supplies', 'raw-material-supplies', 'raw_material', 'raw_material'],
        ['Cleaning & Factory Maintenance', 'cleaning-factory-maintenance', 'cleaning', 'cleaning'],
        ['Travel Expenses', 'travel-expenses', 'travel', 'travel'],
        ['Medical Expenses', 'medical-expenses', 'medical', 'medical'],
        ['Miscellaneous / Other Expenses', 'miscellaneous-other', 'other', 'other'],
    ];

    public static function ensureSchema(): void {
        self::addColumn('expense_categories', 'slug', 'VARCHAR(80) NULL');
        self::addColumn('expense_categories', 'category_group', 'VARCHAR(60) NULL');
        self::addColumn('expense_categories', 'field_template', 'VARCHAR(60) NULL');
        self::addColumn('expense_categories', 'custom_fields', 'TEXT NULL');
        self::addColumn('expense_categories', 'sort_order', 'INT NOT NULL DEFAULT 0');
        self::addColumn('expenses', 'metadata', 'TEXT NULL');

        $defaultGl = (int)db_val("SELECT id FROM chart_of_accounts WHERE type = 'expense' AND allow_posting = 1 ORDER BY id LIMIT 1");
        if ($defaultGl <= 0) $defaultGl = (int)db_val("SELECT id FROM chart_of_accounts WHERE type = 'expense' ORDER BY id LIMIT 1");
        if ($defaultGl <= 0) return;

        $sort = 100;
        foreach (self::REQUIRED_CATEGORIES as [$name, $slug, $group, $template]) {
            $existing = db_one('SELECT id FROM expense_categories WHERE name = ?', [$name]);
            if (!$existing) {
                db_insert('expense_categories', [
                    'name' => $name,
                    'gl_account_id' => $defaultGl,
                    'is_active' => 1,
                    'is_archived' => 0,
                    'slug' => $slug,
                    'category_group' => $group,
                    'field_template' => $template,
                    'custom_fields' => null,
                    'sort_order' => $sort,
                ]);
            } else {
                db_exec('UPDATE expense_categories SET slug = COALESCE(NULLIF(slug, \'\'), ?), category_group = COALESCE(NULLIF(category_group, \'\'), ?), field_template = COALESCE(NULLIF(field_template, \'\'), ?) WHERE id = ?', [$slug, $group, $template, (int)$existing['id']]);
            }
            $sort += 10;
        }
    }

    private static function addColumn(string $table, string $column, string $definition): void {
        try {
            db_val("SELECT $column FROM $table LIMIT 0");
        } catch (Throwable $e) {
            try { db_exec("ALTER TABLE $table ADD COLUMN $column $definition"); }
            catch (Throwable $e2) { error_log("expense schema add column $table.$column: " . $e2->getMessage()); }
        }
    }

    private static function slugify(string $value): string {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        return trim($value, '-');
    }

    private static function collectMetadata(array $input): array {
        $out = [];
        foreach ($input as $key => $value) {
            $key = preg_replace('/[^a-z0-9_\-]/', '', (string)$key);
            if ($key === '') continue;
            if (is_array($value)) {
                $value = implode(', ', array_map(fn($v) => trim((string)$v), $value));
            }
            $value = trim((string)$value);
            if ($value === '') continue;
            $out[$key] = mb_substr($value, 0, 1000);
        }
        return $out;
    }

    public static function index(): void {
        self::ensureSchema();
        $q = inp('q'); $cat = intv(inp('category_id', inp('tab'))); $status = inp('status'); $from = inp('from', date('Y-m-01')); $to = inp('to', today());
        $where = ['e.date BETWEEN ? AND ?']; $params = [$from, $to];
        if ($q !== '') { $where[] = '(e.payee LIKE ? OR e.description LIKE ? OR e.expense_no LIKE ? OR e.notes LIKE ? OR e.metadata LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
        if ($cat) { $where[] = 'e.category_id = ?'; $params[] = $cat; }
        if ($status !== '') { $where[] = 'e.status = ?'; $params[] = $status; }
        $sql = "SELECT e.*, c.name AS category, c.slug AS category_slug, c.field_template FROM expenses e JOIN expense_categories c ON c.id = e.category_id WHERE " . implode(' AND ', $where) . " ORDER BY e.id DESC";
        $p = paginate($sql, $params, intv(inp('page', 1)), 20);
        $sum = db_val("SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE " . implode(' AND ', $where), $params);
        if (($_GET['export'] ?? '') === 'csv') {
            $rows = db_all($sql, $params);
            StockController::sendCsv('expenses.csv', ['No','Date','Category','Payee','Description','Payment','Status','Amount','Category details'],
                array_map(fn($r) => [$r['expense_no'], $r['date'], $r['category'], $r['payee'], $r['description'], $r['payment_type'], $r['status'], $r['amount'], $r['metadata'] ?? ''], $rows));
        }

        $categories = db_all('SELECT * FROM expense_categories WHERE is_active = 1 AND COALESCE(is_archived,0) = 0 ORDER BY sort_order, name');
        $categoryWhere = ['e.date BETWEEN ? AND ?', "e.status = 'posted'"];
        $categoryParams = [$from, $to];
        if ($q !== '') { $categoryWhere[] = '(e.payee LIKE ? OR e.description LIKE ? OR e.expense_no LIKE ? OR e.notes LIKE ? OR e.metadata LIKE ?)'; $categoryParams[] = "%$q%"; $categoryParams[] = "%$q%"; $categoryParams[] = "%$q%"; $categoryParams[] = "%$q%"; $categoryParams[] = "%$q%"; }
        if ($status !== '') { $categoryWhere[] = 'e.status = ?'; $categoryParams[] = $status; }
        $categoryTotals = db_all("SELECT c.id, c.name, c.slug, c.category_group, c.field_template,
                COUNT(e.id) AS n, COALESCE(SUM(e.amount),0) AS total
            FROM expense_categories c LEFT JOIN expenses e ON e.category_id = c.id AND " . implode(' AND ', $categoryWhere) . "
            WHERE c.is_active = 1 AND COALESCE(c.is_archived,0) = 0
            GROUP BY c.id, c.name, c.slug, c.category_group, c.field_template
            ORDER BY c.sort_order, c.name", $categoryParams);

        $postedTotal = (float)db_val("SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE e.status = 'posted' AND e.date BETWEEN ? AND ?", [$from, $to]);
        $monthTotal = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status = 'posted' AND date BETWEEN ? AND ?", [date('Y-m-01'), date('Y-m-t')]);
        $todayTotal = (float)db_val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status = 'posted' AND date = ?", [today()]);
        $factoryTotal = self::categoryTotal(['factory-repair', 'cleaning-factory-maintenance'], $from, $to);
        $vehicleTotal = self::categoryTotal(['vehicle-repair'], $from, $to);
        $bonusTotal = self::categoryTotal(['employee-bonus', 'gifts-special-payments'], $from, $to);
        $utilitiesTotal = self::categoryTotal(['electricity-utilities'], $from, $to);
        $knownSlugs = ['factory-repair','cleaning-factory-maintenance','vehicle-repair','employee-bonus','gifts-special-payments','electricity-utilities'];
        $otherCategoryTotals = array_values(array_filter($categoryTotals, fn($r) => !in_array((string)$r['slug'], $knownSlugs, true)));

        view('expenses/index', [
            'p' => $p, 'q' => $q, 'cat' => $cat, 'status' => $status, 'from' => $from, 'to' => $to, 'sum' => $sum,
            'categories' => $categories, 'categoryTotals' => $categoryTotals,
            'postedTotal' => $postedTotal, 'monthTotal' => $monthTotal, 'todayTotal' => $todayTotal,
            'factoryTotal' => $factoryTotal, 'vehicleTotal' => $vehicleTotal, 'bonusTotal' => $bonusTotal,
            'utilitiesTotal' => $utilitiesTotal, 'otherCategoryTotals' => $otherCategoryTotals,
            'title' => 'Expenses',
        ]);
    }

    private static function categoryTotal(array $slugs, string $from, string $to): float {
        if (!$slugs) return 0.0;
        $ph = implode(',', array_fill(0, count($slugs), '?'));
        return round((float)db_val("SELECT COALESCE(SUM(e.amount),0) FROM expenses e JOIN expense_categories c ON c.id = e.category_id
            WHERE e.status = 'posted' AND e.date BETWEEN ? AND ? AND c.slug IN ($ph)", array_merge([$from, $to], $slugs)), 2);
    }

    public static function newExpense(): void {
        self::ensureSchema();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            $categoryId = intv(inp('category_id'));
            $amount = round(num(inp('amount')), 2);
            $paymentType = in_array(inp('payment_type'), ['cash', 'bank', 'payable'], true) ? inp('payment_type') : 'cash';
            $accountId = in_array($paymentType, ['cash', 'bank'], true) ? intv(inp('account_id')) : null;
            if (!$categoryId || !db_val('SELECT 1 FROM expense_categories WHERE id = ? AND is_active = 1 AND COALESCE(is_archived,0) = 0', [$categoryId])) { flash('error', __('Category and a positive amount are required.')); redirect('expenses/new'); }
            if ($amount <= 0) { flash('error', __('Category and a positive amount are required.')); redirect('expenses/new'); }
            if ($paymentType !== 'payable' && !$accountId) { flash('error', __('Select the cash/bank account paid from (or choose “On credit/payable”).')); redirect('expenses/new'); }
            if (idempotency_seen('expenses/new', inp('idem_key'), (int)($_SESSION['user_id'] ?? 0))) { flash('info', __('Duplicate submission detected.')); redirect('expenses'); }

            $attachment = null;
            if (!empty($_FILES['attachment']['name'])) {
                $f = $_FILES['attachment'];
                $maxBytes = 5 * 1024 * 1024;
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($f['tmp_name']);
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf'];
                if ($f['size'] > $maxBytes) { flash('error', __('Attachment too large (max 5 MB).')); redirect('expenses/new'); }
                if (!isset($allowed[$mime])) { flash('error', __('Attachment must be a JPG/PNG/WebP/GIF image or a PDF.')); redirect('expenses/new'); }
                $dir = dirname(__DIR__, 2) . '/storage/uploads';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $attachment = 'exp_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $attachment)) { flash('error', __('Could not save the attachment.')); redirect('expenses/new'); }
            }

            $metadata = self::collectMetadata(is_array($_POST['metadata'] ?? null) ? $_POST['metadata'] : []);
            Database::transaction(function () use ($categoryId, $amount, $paymentType, $accountId, $attachment, $metadata) {
                $id = db_insert('expenses', [
                    'expense_no' => 'TMP-' . bin2hex(random_bytes(6)),
                    'category_id' => $categoryId,
                    'date' => inp('date', today()),
                    'amount' => $amount,
                    'payee' => trim(inp('payee')) ?: null,
                    'description' => trim(inp('description')) ?: null,
                    'payment_type' => $paymentType,
                    'account_id' => $accountId,
                    'status' => 'pending',
                    'created_by' => $_SESSION['user_id'] ?? null,
                    'created_at' => now_local(),
                    'person_name' => trim(inp('person_name')) ?: null,
                    'qty' => num(inp('qty')) > 0 ? round(num(inp('qty')), 3) : null,
                    'notes' => trim(inp('notes')) ?: null,
                    'attachment' => $attachment,
                    'metadata' => $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
                ]);
                $catName = db_val('SELECT name FROM expense_categories WHERE id = ?', [$categoryId]);
                Approvals::create('expense', 'expenses', $id, $amount, 'Expense — ' . ($catName ?: 'category') . (inp('payee') ? ' — ' . inp('payee') : ''), (int)($_SESSION['user_id'] ?? 0));
                audit('create', 'expenses', $id, "Expense Rs $amount — pending Admin approval");
            });
            flash('success', __('Expense recorded — Owner/Admin must approve it before it posts to the ledger.'));
            redirect('expenses');
        }
        view('expenses/new', [
            'categories' => db_all('SELECT * FROM expense_categories WHERE is_active = 1 AND COALESCE(is_archived,0) = 0 ORDER BY sort_order, name'),
            'accounts' => db_all("SELECT id, name, type FROM cash_bank_accounts WHERE is_active = 1 ORDER BY type, name"),
            'title' => 'New Expense',
        ]);
    }

    public static function expensePost(): void {
        require_post(); csrf_verify();
        $id = intv(inp('id'));
        if (!Auth::can('approvals.decide')) { flash('error', __('Approvals are decided by Owner/Admin in the Admin Console (/admin/approvals).')); redirect('expenses'); }
        $req = db_one("SELECT id FROM approval_requests WHERE reference_type = 'expenses' AND reference_id = ? AND request_type = 'expense' AND status = 'pending'", [$id]);
        if (!$req) { flash('error', __('No pending approval request found for this expense.')); redirect('expenses'); }
        try {
            Approvals::decide((int)$req['id'], true, 'Approved from expenses list', (int)($_SESSION['user_id'] ?? 0));
            flash('success', __('Expense approved — posted to the ledger exactly once.'));
        } catch (Throwable $e) { flash('error', $e->getMessage()); }
        redirect('expenses');
    }

    public static function view(): void {
        self::ensureSchema();
        $id = intv(inp('id'));
        $x = db_one("SELECT e.*, c.name AS category, a.name AS account FROM expenses e JOIN expense_categories c ON c.id = e.category_id LEFT JOIN cash_bank_accounts a ON a.id = e.account_id WHERE e.id = ?", [$id]);
        if (!$x) { http_response_code(404); exit('Expense not found'); }
        view('expenses/view', ['x' => $x, 'thermal' => inp('thermal') === '1', 'title' => 'Expense Voucher ' . $x['expense_no']]);
    }

    public static function expenseReverse(): void {
        require_post(); csrf_verify();
        $id = intv(inp('id'));
        try {
            Posting::reverseExpense($id, inp('reason', 'Manual reversal'));
            flash('success', __('Expense reversed — a reversal journal was posted.'));
        } catch (Throwable $e) { flash('error', $e->getMessage()); }
        redirect('expenses');
    }

    public static function categories(): void {
        if (!is_owner_or_admin()) { http_response_code(403); exit('Forbidden'); }
        self::ensureSchema();
        $rows = db_all('SELECT c.*, a.code, a.name AS account_name FROM expense_categories c LEFT JOIN chart_of_accounts a ON a.id = c.gl_account_id ORDER BY c.sort_order, c.name');
        view('expenses/categories', ['rows' => $rows, 'title' => 'Expense Categories']);
    }

    public static function categoryNew(): void {
        if (!is_owner_or_admin()) { http_response_code(403); exit('Forbidden'); }
        self::ensureSchema();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            $name = trim(inp('name')); $gl = intv(inp('gl_account_id'));
            if ($name === '' || !$gl) { flash('error', __('Name and GL account required.')); redirect('expenses/categories/new'); }
            db_insert('expense_categories', [
                'name' => $name, 'gl_account_id' => $gl, 'is_active' => inp('is_active') ? 1 : 1,
                'is_archived' => 0,
                'slug' => self::slugify(inp('slug') ?: $name),
                'category_group' => trim(inp('category_group')) ?: 'other',
                'field_template' => inp('field_template') ?: 'other',
                'custom_fields' => trim(inp('custom_fields')) ?: null,
                'sort_order' => intv(inp('sort_order')),
            ]);
            audit('create', 'expense_categories', null, $name);
            flash('success', __('Category added.'));
            redirect('expenses/categories');
        }
        view('expenses/category_new', ['accounts' => db_all("SELECT id, code, name FROM chart_of_accounts WHERE allow_posting = 1 AND type IN ('expense','equity') ORDER BY code"), 'title' => 'New Expense Category']);
    }

    public static function categoryEdit(): void {
        if (!is_owner_or_admin()) { http_response_code(403); exit('Forbidden'); }
        self::ensureSchema();
        $id = intv(inp('id'));
        $cat = db_one('SELECT * FROM expense_categories WHERE id = ?', [$id]);
        if (!$cat) { http_response_code(404); exit('Category not found'); }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            require_post(); csrf_verify();
            $name = trim(inp('name')); $gl = intv(inp('gl_account_id'));
            if ($name === '' || !$gl) { flash('error', __('Name and GL account required.')); redirect('expenses/categories/' . $id . '/edit'); }
            db_exec('UPDATE expense_categories SET name = ?, gl_account_id = ?, slug = ?, category_group = ?, field_template = ?, custom_fields = ?, sort_order = ?, is_active = ?, is_archived = ? WHERE id = ?', [
                $name, $gl, self::slugify(inp('slug') ?: $name), trim(inp('category_group')) ?: 'other', inp('field_template') ?: 'other',
                trim(inp('custom_fields')) ?: null, intv(inp('sort_order')), inp('is_active') ? 1 : 0, inp('is_archived') ? 1 : 0, $id,
            ]);
            audit('update', 'expense_categories', $id, $name);
            flash('success', __('Category updated.'));
            redirect('expenses/categories');
        }
        view('expenses/category_edit', ['cat' => $cat, 'accounts' => db_all("SELECT id, code, name FROM chart_of_accounts WHERE allow_posting = 1 AND type IN ('expense','equity') ORDER BY code"), 'title' => 'Edit Expense Category']);
    }
}
