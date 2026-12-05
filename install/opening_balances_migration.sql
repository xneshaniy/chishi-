-- ==========================================================
-- JUSTI NUMBER ONE ERP - Opening Balances tables (MySQL/MariaDB)
-- Safe to run multiple times: creates the 9 opening tables and only
-- WIDENS six short status/type columns that caused truncated values
-- (e.g. 'credit_iss' instead of 'credit_issue'). No row is deleted.
-- Foreign keys are omitted on purpose so this can be imported even if
-- referenced tables differ.
-- Import in hPanel -> phpMyAdmin -> select the database -> Import.
-- ==========================================================

CREATE TABLE IF NOT EXISTS raw_material_opening_stocks (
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
  INDEX idx_rmo_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS finished_goods_opening_stocks (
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
  INDEX fg_o_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cash_bank_opening_balances (
  id INT AUTO_INCREMENT PRIMARY KEY,
  account_id INT NOT NULL,
  opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0,
  balance_type VARCHAR(20) NOT NULL,
  opening_date DATE NOT NULL,
  remarks VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX cb_o_acc (account_id),
  INDEX cb_o_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS salesman_opening_accounts (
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
  INDEX sm_o_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_opening_balances (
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
  INDEX sup_o_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS employee_opening_balances (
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
  INDEX emp_o_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS capital_loans_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(20) NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  opening_date DATE NOT NULL,
  is_asset TINYINT(1) NOT NULL DEFAULT 0,
  is_liability TINYINT(1) NOT NULL DEFAULT 0,
  related_entity VARCHAR(100) NULL,
  opening_date_full DATE NULL,
  remarks VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX cll_date (opening_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS previous_expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(50) NOT NULL,
  financial_year VARCHAR(9) NOT NULL,
  expense_date DATE NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  description VARCHAR(255) NULL,
  payment_source VARCHAR(20) NOT NULL,
  journal_posted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX pe_date (expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS opening_balance_summary (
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
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  journal_entry_id INT NULL,
  posting_ref VARCHAR(60) NULL,
  posted_at DATETIME NULL,
  posted_by INT NULL,
  authorized TINYINT(1) NOT NULL DEFAULT 0,
  auth_reason VARCHAR(255) NULL,
  reversal_entry_id INT NULL,
  reversed_at DATETIME NULL,
  reversal_reason VARCHAR(255) NULL,
  reversed_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ==========================================================
-- Widen columns that were too short for the values the app writes.
-- MySQL in non-strict mode was truncating issue_type / status values,
-- which broke Goods Issue accounting. MODIFY is idempotent.
-- ==========================================================
ALTER TABLE salesman_issues
  MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'posted',
  MODIFY COLUMN issue_type VARCHAR(20) NOT NULL DEFAULT 'transfer';
ALTER TABLE payroll          MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft';
ALTER TABLE purchase_orders  MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft';
ALTER TABLE purchase_invoices MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'posted';
ALTER TABLE sales_invoices   MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'posted';
