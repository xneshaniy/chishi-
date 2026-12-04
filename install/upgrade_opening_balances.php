<?php
/**
 * JUSTI NUMBER ONE ERP — Opening Balances & Previous Records upgrade for EXISTING installations.
 * Creates the opening-balance tables only. Does NOT modify or delete any existing business data.
 * Safe to run multiple times (all statements use IF NOT EXISTS).
 *
 * Usage (on the server):  php install/upgrade_opening_balances.php
 * Web: only from a token-guarded bootstrap that defines OPENING_MIGRATION_WEB.
 */
if (PHP_SAPI !== 'cli' && !defined('OPENING_MIGRATION_WEB')) {
    http_response_code(403);
    exit('CLI only');
}
$root = dirname(__DIR__);
$configPath = $root . '/config/config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, "config/config.php missing — run the installer first.\n");
    exit(1);
}
$config = require $configPath;
$db = $config['db'] ?? [];
$driver = $db['driver'] ?? 'mysql';

if ($driver === 'sqlite') {
    $dsn = (string)($db['dsn'] ?? '');
    $pdo = new PDO(strpos($dsn, 'sqlite:') === 0 ? $dsn : 'sqlite:' . $dsn);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $statements = [
        "CREATE TABLE IF NOT EXISTS raw_material_opening_stocks (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          material_id INT NOT NULL,
          opening_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
          unit VARCHAR(20) NOT NULL DEFAULT 'KG',
          unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          warehouse_id INT NULL,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          CONSTRAINT fk_rm_o_ware FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL,
          CONSTRAINT fk_rm_o_matl FOREIGN KEY (material_id) REFERENCES products(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS finished_goods_opening_stocks (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          product_id INT NOT NULL,
          opening_bundles DECIMAL(18,3) NOT NULL DEFAULT 0,
          opening_packets DECIMAL(18,3) NOT NULL DEFAULT 0,
          cost_per_bundle DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_stock_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          warehouse_id INT NULL,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          CONSTRAINT fk_fg_o_ware FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL,
          CONSTRAINT fk_fg_o_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS cash_bank_opening_balances (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          account_id INT NOT NULL,
          opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          balance_type VARCHAR(20) NOT NULL,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          CONSTRAINT fk_cb_o_acc FOREIGN KEY (account_id) REFERENCES cash_bank_accounts(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS salesman_opening_accounts (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          salesman_id INT NOT NULL,
          opening_stock_issued DECIMAL(18,3) NOT NULL DEFAULT 0,
          stock_currently_held DECIMAL(18,3) NOT NULL DEFAULT 0,
          stock_already_sold DECIMAL(18,3) NOT NULL DEFAULT 0,
          previous_sales_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
          cash_received DECIMAL(18,2) NOT NULL DEFAULT 0,
          bank_received DECIMAL(18,2) NOT NULL DEFAULT 0,
          previous_outstanding_receivable DECIMAL(18,2) NOT NULL DEFAULT 0,
          good_returns DECIMAL(18,3) NOT NULL DEFAULT 0,
          damaged_returns DECIMAL(18,3) NOT NULL DEFAULT 0,
          previous_expenses DECIMAL(18,2) NOT NULL DEFAULT 0,
          other_adjustments DECIMAL(18,2) NOT NULL DEFAULT 0,
          final_outstanding_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          CONSTRAINT fk_sm_o_sman FOREIGN KEY (salesman_id) REFERENCES salesmen(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS supplier_opening_balances (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          supplier_id INT NOT NULL,
          previous_purchase_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_previous_payments DECIMAL(18,2) NOT NULL DEFAULT 0,
          outstanding_payable DECIMAL(18,2) NOT NULL DEFAULT 0,
          advance_paid DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          description VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          CONSTRAINT fk_sup_o_sup FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS employee_opening_balances (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          employee_id INT NOT NULL,
          previous_advance DECIMAL(18,2) NOT NULL DEFAULT 0,
          advance_already_recovered DECIMAL(18,2) NOT NULL DEFAULT 0,
          outstanding_advance DECIMAL(18,2) NOT NULL DEFAULT 0,
          previous_unpaid_salary DECIMAL(18,2) NOT NULL DEFAULT 0,
          other_outstanding_amounts DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          CONSTRAINT fk_emp_o_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS capital_loans_ledger (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          category VARCHAR(20) NOT NULL,
          description VARCHAR(255) NOT NULL,
          amount DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          is_asset TINYINT(1) NOT NULL DEFAULT 0,
          is_liability TINYINT(1) NOT NULL DEFAULT 0,
          related_entity VARCHAR(100) NULL,
          opening_date_full DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS previous_expenses (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          category VARCHAR(50) NOT NULL,
          financial_year VARCHAR(9) NOT NULL,
          expense_date DATE NOT NULL,
          amount DECIMAL(18,2) NOT NULL DEFAULT 0,
          description VARCHAR(255) NULL,
          payment_source VARCHAR(20) NOT NULL,
          journal_posted TINYINT(1) NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS opening_balance_summary (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          opening_date DATE NOT NULL,
          raw_material_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          finished_goods_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_cash DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_bank_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          owner_held_company_funds DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_salesman_stock_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_salesman_receivables DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_supplier_payables DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_employee_advances DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_unpaid_salaries DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_loans_receivable DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_loans_payable DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_assets DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_liabilities DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_capital_equity DECIMAL(18,2) NOT NULL DEFAULT 0,
          reconciled TINYINT(1) NOT NULL DEFAULT 0,
          difference DECIMAL(18,2) NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NULL
        )",
    ];
} else {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'] ?? 'localhost', $db['port'] ?? 3306, $db['name'] ?? ''),
        $db['user'] ?? '',
        $db['pass'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $statements = [
        "CREATE TABLE IF NOT EXISTS raw_material_opening_stocks (
          id INT AUTO_INCREMENT PRIMARY KEY,
          material_id INT NOT NULL,
          opening_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
          unit VARCHAR(20) NOT NULL DEFAULT 'KG',
          unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          warehouse_id INT NULL,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_rmo_matl (material_id),
          INDEX idx_rmo_date (opening_date),
          CONSTRAINT fk_rmo_matl FOREIGN KEY (material_id) REFERENCES products(id) ON DELETE CASCADE,
          CONSTRAINT fk_rmo_ware FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS finished_goods_opening_stocks (
          id INT AUTO_INCREMENT PRIMARY KEY,
          product_id INT NOT NULL,
          opening_bundles DECIMAL(18,3) NOT NULL DEFAULT 0,
          opening_packets DECIMAL(18,3) NOT NULL DEFAULT 0,
          cost_per_bundle DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_stock_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          warehouse_id INT NULL,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX fg_o_prod (product_id),
          INDEX fg_o_date (opening_date),
          CONSTRAINT fg_o_matl FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
          CONSTRAINT fg_o_ware FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS cash_bank_opening_balances (
          id INT AUTO_INCREMENT PRIMARY KEY,
          account_id INT NOT NULL,
          opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          balance_type VARCHAR(20) NOT NULL,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX cb_o_acc (account_id),
          INDEX cb_o_date (opening_date),
          CONSTRAINT cb_o_acc FOREIGN KEY (account_id) REFERENCES cash_bank_accounts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS salesman_opening_accounts (
          id INT AUTO_INCREMENT PRIMARY KEY,
          salesman_id INT NOT NULL,
          opening_stock_issued DECIMAL(18,3) NOT NULL DEFAULT 0,
          stock_currently_held DECIMAL(18,3) NOT NULL DEFAULT 0,
          stock_already_sold DECIMAL(18,3) NOT NULL DEFAULT 0,
          previous_sales_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
          cash_received DECIMAL(18,2) NOT NULL DEFAULT 0,
          bank_received DECIMAL(18,2) NOT NULL DEFAULT 0,
          previous_outstanding_receivable DECIMAL(18,2) NOT NULL DEFAULT 0,
          good_returns DECIMAL(18,3) NOT NULL DEFAULT 0,
          damaged_returns DECIMAL(18,3) NOT NULL DEFAULT 0,
          previous_expenses DECIMAL(18,2) NOT NULL DEFAULT 0,
          other_adjustments DECIMAL(18,2) NOT NULL DEFAULT 0,
          final_outstanding_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX sm_o_sman (salesman_id),
          INDEX sm_o_date (opening_date),
          CONSTRAINT sm_o_sman FOREIGN KEY (salesman_id) REFERENCES salesmen(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS supplier_opening_balances (
          id INT AUTO_INCREMENT PRIMARY KEY,
          supplier_id INT NOT NULL,
          previous_purchase_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_previous_payments DECIMAL(18,2) NOT NULL DEFAULT 0,
          outstanding_payable DECIMAL(18,2) NOT NULL DEFAULT 0,
          advance_paid DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          description VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX sup_o_sup (supplier_id),
          INDEX sup_o_date (opening_date),
          CONSTRAINT sup_o_sup FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS employee_opening_balances (
          id INT AUTO_INCREMENT PRIMARY KEY,
          employee_id INT NOT NULL,
          previous_advance DECIMAL(18,2) NOT NULL DEFAULT 0,
          advance_already_recovered DECIMAL(18,2) NOT NULL DEFAULT 0,
          outstanding_advance DECIMAL(18,2) NOT NULL DEFAULT 0,
          previous_unpaid_salary DECIMAL(18,2) NOT NULL DEFAULT 0,
          other_outstanding_amounts DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX emp_o_emp (employee_id),
          INDEX emp_o_date (opening_date),
          CONSTRAINT emp_o_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS capital_loans_ledger (
          id INT AUTO_INCREMENT PRIMARY KEY,
          category VARCHAR(20) NOT NULL,
          description VARCHAR(255) NOT NULL,
          amount DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_date DATE NOT NULL,
          is_asset TINYINT(1) NOT NULL DEFAULT 0,
          is_liability TINYINT(1) NOT NULL DEFAULT 0,
          related_entity VARCHAR(100) NULL,
          opening_date_full DATE NOT NULL,
          remarks VARCHAR(255) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS previous_expenses (
          id INT AUTO_INCREMENT PRIMARY KEY,
          category VARCHAR(50) NOT NULL,
          financial_year VARCHAR(9) NOT NULL,
          expense_date DATE NOT NULL,
          amount DECIMAL(18,2) NOT NULL DEFAULT 0,
          description VARCHAR(255) NULL,
          payment_source VARCHAR(20) NOT NULL,
          journal_posted TINYINT(1) NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS opening_balance_summary (
          id INT AUTO_INCREMENT PRIMARY KEY,
          opening_date DATE NOT NULL,
          raw_material_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          finished_goods_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_cash DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_bank_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
          owner_held_company_funds DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_salesman_stock_value DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_salesman_receivables DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_supplier_payables DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_employee_advances DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_unpaid_salaries DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_loans_receivable DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_loans_payable DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_assets DECIMAL(18,2) NOT NULL DEFAULT 0,
          total_liabilities DECIMAL(18,2) NOT NULL DEFAULT 0,
          opening_capital_equity DECIMAL(18,2) NOT NULL DEFAULT 0,
          reconciled TINYINT(1) NOT NULL DEFAULT 0,
          difference DECIMAL(18,2) NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

$n = 0;
foreach ($statements as $sql) {
    $pdo->exec($sql);
    $n++;
}

/**
 * If a table already existed with an older shape, add any missing columns.
 * Existing rows are preserved; MySQL/SQLite fill the declared defaults.
 */
$requiredColumns = [
    'raw_material_opening_stocks' => [
        'material_id' => 'INT NOT NULL DEFAULT 0',
        'opening_quantity' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'unit' => "VARCHAR(20) NOT NULL DEFAULT 'KG'",
        'unit_cost' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_value' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'warehouse_id' => 'INT NULL',
        'opening_date' => 'DATE NOT NULL',
        'remarks' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'finished_goods_opening_stocks' => [
        'product_id' => 'INT NOT NULL DEFAULT 0',
        'opening_bundles' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'opening_packets' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'cost_per_bundle' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_stock_value' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'warehouse_id' => 'INT NULL',
        'opening_date' => 'DATE NOT NULL',
        'remarks' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'cash_bank_opening_balances' => [
        'account_id' => 'INT NOT NULL DEFAULT 0',
        'opening_balance' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'balance_type' => "VARCHAR(20) NOT NULL DEFAULT 'cash'",
        'opening_date' => 'DATE NOT NULL',
        'remarks' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'salesman_opening_accounts' => [
        'salesman_id' => 'INT NOT NULL DEFAULT 0',
        'opening_stock_issued' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'stock_currently_held' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'stock_already_sold' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'previous_sales_amount' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'cash_received' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'bank_received' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'previous_outstanding_receivable' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'good_returns' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'damaged_returns' => 'DECIMAL(18,3) NOT NULL DEFAULT 0',
        'previous_expenses' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'other_adjustments' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'final_outstanding_balance' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'opening_date' => 'DATE NOT NULL',
        'remarks' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'supplier_opening_balances' => [
        'supplier_id' => 'INT NOT NULL DEFAULT 0',
        'previous_purchase_balance' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_previous_payments' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'outstanding_payable' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'advance_paid' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'opening_date' => 'DATE NOT NULL',
        'description' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'employee_opening_balances' => [
        'employee_id' => 'INT NOT NULL DEFAULT 0',
        'previous_advance' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'advance_already_recovered' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'outstanding_advance' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'previous_unpaid_salary' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'other_outstanding_amounts' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'opening_date' => 'DATE NOT NULL',
        'remarks' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'capital_loans_ledger' => [
        'category' => "VARCHAR(20) NOT NULL DEFAULT 'asset'",
        'description' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'amount' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'opening_date' => 'DATE NOT NULL',
        'is_asset' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'is_liability' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'related_entity' => 'VARCHAR(100) NULL',
        'opening_date_full' => 'DATE NULL',
        'remarks' => 'VARCHAR(255) NULL',
        'created_at' => 'DATETIME NULL',
    ],
    'previous_expenses' => [
        'category' => "VARCHAR(50) NOT NULL DEFAULT 'Other'",
        'financial_year' => "VARCHAR(9) NOT NULL DEFAULT ''",
        'expense_date' => 'DATE NOT NULL',
        'amount' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'description' => 'VARCHAR(255) NULL',
        'payment_source' => "VARCHAR(20) NOT NULL DEFAULT 'cash'",
        'journal_posted' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'created_at' => 'DATETIME NULL',
    ],
    'opening_balance_summary' => [
        'opening_date' => 'DATE NOT NULL',
        'raw_material_value' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'finished_goods_value' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_cash' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_bank_balance' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'owner_held_company_funds' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_salesman_stock_value' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_salesman_receivables' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_supplier_payables' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_employee_advances' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_unpaid_salaries' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_loans_receivable' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_loans_payable' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_assets' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'total_liabilities' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'opening_capital_equity' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'reconciled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'difference' => 'DECIMAL(18,2) NOT NULL DEFAULT 0',
        'created_at' => 'DATETIME NULL',
        'updated_at' => 'DATETIME NULL',
    ],
];

$added = 0;
foreach ($requiredColumns as $table => $cols) {
    try {
        if ($driver === 'sqlite') {
            $existing = [];
            foreach ($pdo->query("PRAGMA table_info({$table})") as $r) {
                $existing[] = $r['name'];
            }
            if (!$existing) continue;
            foreach ($cols as $col => $def) {
                if (!in_array($col, $existing, true)) {
                    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$col} {$def}");
                    $added++;
                }
            }
        } else {
            $existing = array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
            if (!$existing) continue;
            foreach ($cols as $col => $def) {
                if (!in_array($col, $existing, true)) {
                    $def = str_ireplace(['AUTO_INCREMENT', 'PRIMARY KEY'], '', $def);
                    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
                    $added++;
                }
            }
        }
    } catch (Throwable $e) {
        fwrite(STDERR, "column check failed for {$table}: " . $e->getMessage() . "\n");
    }
}

echo "opening balances upgrade: ensured {$n} tables, added {$added} missing columns (no existing data touched).\n";
