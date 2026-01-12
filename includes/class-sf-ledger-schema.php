<?php
/**
 * SystemForce ERP - Cash Ledger Database Schema
 * 
 * Implements a complete double-entry accounting ledger system.
 * This is the single source of truth for all money movements.
 * 
 * Accounting Equation: Assets = Liabilities + Equity
 * Every transaction: Total Debits = Total Credits
 */

if (!defined('ABSPATH')) exit;

class SF_Ledger_Schema {
    
    /**
     * Create all ledger tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. CHART OF ACCOUNTS (Account Categories)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_ledger_accounts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            account_code VARCHAR(20) NOT NULL,
            account_name VARCHAR(100) NOT NULL,
            account_type ENUM('asset', 'liability', 'equity', 'revenue', 'expense') NOT NULL,
            account_subtype VARCHAR(50) DEFAULT NULL,
            parent_id BIGINT UNSIGNED DEFAULT NULL,
            description TEXT DEFAULT NULL,
            normal_balance ENUM('debit', 'credit') NOT NULL,
            current_balance DECIMAL(15,2) DEFAULT 0.00,
            is_system TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            is_bank_account TINYINT(1) DEFAULT 0,
            bank_account_id BIGINT UNSIGNED DEFAULT NULL,
            display_order INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_code (tenant_id, account_code),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, account_type),
            KEY idx_parent (tenant_id, parent_id),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. BANK ACCOUNTS (Physical Bank Accounts)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bank_accounts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            account_name VARCHAR(100) NOT NULL,
            bank_name VARCHAR(100) NOT NULL,
            account_number VARCHAR(50) NOT NULL,
            account_type ENUM('current', 'savings', 'domiciliary', 'mobile_money', 'cash') DEFAULT 'current',
            currency VARCHAR(10) DEFAULT 'NGN',
            opening_balance DECIMAL(15,2) DEFAULT 0.00,
            current_balance DECIMAL(15,2) DEFAULT 0.00,
            last_reconciled_at DATETIME DEFAULT NULL,
            last_reconciled_balance DECIMAL(15,2) DEFAULT NULL,
            ledger_account_id BIGINT UNSIGNED DEFAULT NULL,
            is_primary TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            metadata JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_active (tenant_id, is_active),
            KEY idx_ledger (ledger_account_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. JOURNAL ENTRIES (Transaction Headers)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_journal_entries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            entry_number VARCHAR(30) NOT NULL,
            entry_date DATE NOT NULL,
            entry_type ENUM('standard', 'adjusting', 'closing', 'reversing', 'opening') DEFAULT 'standard',
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            description TEXT NOT NULL,
            total_debit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            total_credit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            is_balanced TINYINT(1) GENERATED ALWAYS AS (total_debit = total_credit) STORED,
            status ENUM('draft', 'posted', 'voided') DEFAULT 'draft',
            posted_at DATETIME DEFAULT NULL,
            posted_by BIGINT UNSIGNED DEFAULT NULL,
            voided_at DATETIME DEFAULT NULL,
            voided_by BIGINT UNSIGNED DEFAULT NULL,
            void_reason TEXT DEFAULT NULL,
            fiscal_year INT DEFAULT NULL,
            fiscal_period INT DEFAULT NULL,
            tags JSON DEFAULT NULL,
            attachments JSON DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_entry_number (tenant_id, entry_number),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, entry_date),
            KEY idx_source (source_type, source_id),
            KEY idx_status (tenant_id, status),
            KEY idx_fiscal (tenant_id, fiscal_year, fiscal_period)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. JOURNAL ENTRY LINES (Debits & Credits)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_journal_lines (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            journal_entry_id BIGINT UNSIGNED NOT NULL,
            line_number INT NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            debit_amount DECIMAL(15,2) DEFAULT 0.00,
            credit_amount DECIMAL(15,2) DEFAULT 0.00,
            description VARCHAR(255) DEFAULT NULL,
            cost_center VARCHAR(50) DEFAULT NULL,
            project_code VARCHAR(50) DEFAULT NULL,
            department VARCHAR(50) DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_journal (journal_entry_id),
            KEY idx_account (tenant_id, account_id),
            KEY idx_cost_center (tenant_id, cost_center),
            CONSTRAINT fk_journal_entry FOREIGN KEY (journal_entry_id) 
                REFERENCES {$wpdb->prefix}sf_journal_entries(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. CASH TRANSACTIONS (Cash Register / Petty Cash)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cash_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(30) NOT NULL,
            transaction_date DATETIME NOT NULL,
            transaction_type ENUM('receipt', 'payment', 'transfer', 'adjustment') NOT NULL,
            bank_account_id BIGINT UNSIGNED DEFAULT NULL,
            amount DECIMAL(15,2) NOT NULL,
            direction ENUM('in', 'out') NOT NULL,
            balance_before DECIMAL(15,2) NOT NULL,
            balance_after DECIMAL(15,2) NOT NULL,
            payment_method ENUM('cash', 'transfer', 'card', 'pos', 'cheque', 'mobile_money', 'other') DEFAULT 'cash',
            payment_reference VARCHAR(100) DEFAULT NULL,
            payer_payee VARCHAR(255) DEFAULT NULL,
            category VARCHAR(100) DEFAULT NULL,
            purpose TEXT NOT NULL,
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            reconciled TINYINT(1) DEFAULT 0,
            reconciled_at DATETIME DEFAULT NULL,
            receipt_url VARCHAR(500) DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (tenant_id, transaction_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_bank (tenant_id, bank_account_id),
            KEY idx_type (tenant_id, transaction_type),
            KEY idx_source (source_type, source_id),
            KEY idx_journal (journal_entry_id),
            KEY idx_reconciled (tenant_id, reconciled)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. ACCOUNT BALANCES (Period-End Snapshots)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_ledger_balances (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            period_date DATE NOT NULL,
            period_type ENUM('daily', 'monthly', 'quarterly', 'yearly') DEFAULT 'daily',
            opening_balance DECIMAL(15,2) NOT NULL,
            total_debits DECIMAL(15,2) DEFAULT 0.00,
            total_credits DECIMAL(15,2) DEFAULT 0.00,
            closing_balance DECIMAL(15,2) NOT NULL,
            transaction_count INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_account_period (tenant_id, account_id, period_date, period_type),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, period_date),
            KEY idx_account (tenant_id, account_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. RECONCILIATIONS (Bank Reconciliation)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_reconciliations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            bank_account_id BIGINT UNSIGNED NOT NULL,
            reconciliation_date DATE NOT NULL,
            statement_balance DECIMAL(15,2) NOT NULL,
            book_balance DECIMAL(15,2) NOT NULL,
            adjusted_balance DECIMAL(15,2) NOT NULL,
            difference DECIMAL(15,2) NOT NULL,
            status ENUM('in_progress', 'completed', 'discrepancy') DEFAULT 'in_progress',
            notes TEXT DEFAULT NULL,
            completed_by BIGINT UNSIGNED DEFAULT NULL,
            completed_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_bank (tenant_id, bank_account_id),
            KEY idx_date (tenant_id, reconciliation_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. RECONCILIATION ITEMS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_reconciliation_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            reconciliation_id BIGINT UNSIGNED NOT NULL,
            cash_transaction_id BIGINT UNSIGNED DEFAULT NULL,
            item_type ENUM('outstanding_cheque', 'deposit_in_transit', 'bank_charge', 'bank_interest', 'error', 'other') NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            description VARCHAR(255) DEFAULT NULL,
            matched TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_reconciliation (reconciliation_id),
            KEY idx_transaction (cash_transaction_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 9. LEDGER AUDIT TRAIL
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_ledger_audit (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            action VARCHAR(50) NOT NULL,
            entity_type VARCHAR(50) NOT NULL,
            entity_id BIGINT UNSIGNED DEFAULT NULL,
            entry_number VARCHAR(30) DEFAULT NULL,
            old_values JSON DEFAULT NULL,
            new_values JSON DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_action (tenant_id, action),
            KEY idx_entity (entity_type, entity_id),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 10. FISCAL PERIODS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_fiscal_periods (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            fiscal_year INT NOT NULL,
            period_number INT NOT NULL,
            period_name VARCHAR(50) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_closed TINYINT(1) DEFAULT 0,
            closed_by BIGINT UNSIGNED DEFAULT NULL,
            closed_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_year_period (tenant_id, fiscal_year, period_number),
            KEY idx_tenant (tenant_id),
            KEY idx_dates (tenant_id, start_date, end_date)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize default chart of accounts for a tenant
     */
    public static function initialize_chart_of_accounts($tenant_id) {
        global $wpdb;
        
        // Check if already initialized
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_ledger_accounts WHERE tenant_id = %d",
            $tenant_id
        ));
        
        if ($exists > 0) return;
        
        // Standard Chart of Accounts for Nigerian SME
        $accounts = [
            // ASSETS (1000-1999) - Normal balance: DEBIT
            ['1000', 'Assets', 'asset', 'header', null, 'debit', 1],
            ['1100', 'Current Assets', 'asset', 'header', '1000', 'debit', 1],
            ['1110', 'Cash on Hand', 'asset', 'cash', '1100', 'debit', 1],
            ['1120', 'Petty Cash', 'asset', 'cash', '1100', 'debit', 1],
            ['1130', 'Bank - Main Account', 'asset', 'bank', '1100', 'debit', 1],
            ['1131', 'Bank - Operations', 'asset', 'bank', '1100', 'debit', 0],
            ['1132', 'Bank - Payroll', 'asset', 'bank', '1100', 'debit', 0],
            ['1140', 'Mobile Money', 'asset', 'bank', '1100', 'debit', 0],
            ['1200', 'Accounts Receivable', 'asset', 'receivable', '1100', 'debit', 1],
            ['1210', 'Customer Receivables', 'asset', 'receivable', '1200', 'debit', 1],
            ['1220', 'Staff Advances', 'asset', 'receivable', '1200', 'debit', 0],
            ['1230', 'DA Receivables', 'asset', 'receivable', '1200', 'debit', 1],
            ['1300', 'Inventory', 'asset', 'inventory', '1100', 'debit', 1],
            ['1310', 'Merchandise Inventory', 'asset', 'inventory', '1300', 'debit', 1],
            ['1320', 'Packaging Materials', 'asset', 'inventory', '1300', 'debit', 0],
            ['1400', 'Prepaid Expenses', 'asset', 'prepaid', '1100', 'debit', 0],
            ['1410', 'Prepaid Rent', 'asset', 'prepaid', '1400', 'debit', 0],
            ['1420', 'Prepaid Insurance', 'asset', 'prepaid', '1400', 'debit', 0],
            ['1500', 'Fixed Assets', 'asset', 'fixed', '1000', 'debit', 0],
            ['1510', 'Equipment', 'asset', 'fixed', '1500', 'debit', 0],
            ['1520', 'Furniture & Fixtures', 'asset', 'fixed', '1500', 'debit', 0],
            ['1530', 'Vehicles', 'asset', 'fixed', '1500', 'debit', 0],
            ['1590', 'Accumulated Depreciation', 'asset', 'contra', '1500', 'credit', 0],
            
            // LIABILITIES (2000-2999) - Normal balance: CREDIT
            ['2000', 'Liabilities', 'liability', 'header', null, 'credit', 1],
            ['2100', 'Current Liabilities', 'liability', 'header', '2000', 'credit', 1],
            ['2110', 'Accounts Payable', 'liability', 'payable', '2100', 'credit', 1],
            ['2120', 'Supplier Payables', 'liability', 'payable', '2110', 'credit', 1],
            ['2130', 'DA Payables', 'liability', 'payable', '2110', 'credit', 1],
            ['2140', 'Telesales Commissions Payable', 'liability', 'payable', '2110', 'credit', 1],
            ['2200', 'Accrued Expenses', 'liability', 'accrued', '2100', 'credit', 0],
            ['2210', 'Accrued Salaries', 'liability', 'accrued', '2200', 'credit', 1],
            ['2220', 'Accrued Utilities', 'liability', 'accrued', '2200', 'credit', 0],
            ['2300', 'Tax Liabilities', 'liability', 'tax', '2100', 'credit', 1],
            ['2310', 'VAT Payable', 'liability', 'tax', '2300', 'credit', 1],
            ['2320', 'Withholding Tax Payable', 'liability', 'tax', '2300', 'credit', 1],
            ['2330', 'PAYE Payable', 'liability', 'tax', '2300', 'credit', 1],
            ['2340', 'Company Income Tax Payable', 'liability', 'tax', '2300', 'credit', 1],
            ['2400', 'Customer Deposits', 'liability', 'deposit', '2100', 'credit', 0],
            ['2500', 'Refunds Payable', 'liability', 'payable', '2100', 'credit', 1],
            ['2600', 'Long-term Liabilities', 'liability', 'header', '2000', 'credit', 0],
            ['2610', 'Bank Loans', 'liability', 'loan', '2600', 'credit', 0],
            ['2620', 'Owner Loans', 'liability', 'loan', '2600', 'credit', 0],
            
            // EQUITY (3000-3999) - Normal balance: CREDIT
            ['3000', 'Equity', 'equity', 'header', null, 'credit', 1],
            ['3100', 'Owner\'s Capital', 'equity', 'capital', '3000', 'credit', 1],
            ['3200', 'Owner\'s Drawings', 'equity', 'drawings', '3000', 'debit', 1],
            ['3300', 'Retained Earnings', 'equity', 'retained', '3000', 'credit', 1],
            ['3400', 'Current Year Earnings', 'equity', 'earnings', '3000', 'credit', 1],
            
            // REVENUE (4000-4999) - Normal balance: CREDIT
            ['4000', 'Revenue', 'revenue', 'header', null, 'credit', 1],
            ['4100', 'Sales Revenue', 'revenue', 'sales', '4000', 'credit', 1],
            ['4110', 'Product Sales', 'revenue', 'sales', '4100', 'credit', 1],
            ['4120', 'Delivery Fees Collected', 'revenue', 'sales', '4100', 'credit', 0],
            ['4200', 'Sales Returns & Allowances', 'revenue', 'contra', '4000', 'debit', 1],
            ['4300', 'Sales Discounts', 'revenue', 'contra', '4000', 'debit', 0],
            ['4900', 'Other Income', 'revenue', 'other', '4000', 'credit', 0],
            
            // EXPENSES (5000-5999) - Normal balance: DEBIT
            ['5000', 'Cost of Goods Sold', 'expense', 'header', null, 'debit', 1],
            ['5100', 'Product Cost', 'expense', 'cogs', '5000', 'debit', 1],
            ['5110', 'Purchase Cost', 'expense', 'cogs', '5100', 'debit', 1],
            ['5120', 'Shipping & Import', 'expense', 'cogs', '5100', 'debit', 0],
            ['5130', 'Packaging Cost', 'expense', 'cogs', '5100', 'debit', 0],
            
            ['6000', 'Operating Expenses', 'expense', 'header', null, 'debit', 1],
            ['6100', 'Delivery Expenses', 'expense', 'delivery', '6000', 'debit', 1],
            ['6110', 'DA Fees', 'expense', 'delivery', '6100', 'debit', 1],
            ['6120', 'Logistics Partner Fees', 'expense', 'delivery', '6100', 'debit', 0],
            ['6130', 'Fuel & Transport', 'expense', 'delivery', '6100', 'debit', 0],
            
            ['6200', 'Sales & Marketing', 'expense', 'marketing', '6000', 'debit', 1],
            ['6210', 'Advertising - Facebook', 'expense', 'marketing', '6200', 'debit', 1],
            ['6220', 'Advertising - Instagram', 'expense', 'marketing', '6200', 'debit', 1],
            ['6230', 'Advertising - Google', 'expense', 'marketing', '6200', 'debit', 0],
            ['6240', 'Advertising - TikTok', 'expense', 'marketing', '6200', 'debit', 0],
            ['6250', 'Influencer Marketing', 'expense', 'marketing', '6200', 'debit', 0],
            ['6260', 'Telesales Commissions', 'expense', 'marketing', '6200', 'debit', 1],
            
            ['6300', 'Personnel Expenses', 'expense', 'personnel', '6000', 'debit', 1],
            ['6310', 'Salaries & Wages', 'expense', 'personnel', '6300', 'debit', 1],
            ['6320', 'Bonuses', 'expense', 'personnel', '6300', 'debit', 0],
            ['6330', 'Staff Welfare', 'expense', 'personnel', '6300', 'debit', 0],
            ['6340', 'Pension Contributions', 'expense', 'personnel', '6300', 'debit', 0],
            
            ['6400', 'Rent & Utilities', 'expense', 'occupancy', '6000', 'debit', 1],
            ['6410', 'Office Rent', 'expense', 'occupancy', '6400', 'debit', 1],
            ['6420', 'Warehouse Rent', 'expense', 'occupancy', '6400', 'debit', 1],
            ['6430', 'Electricity', 'expense', 'occupancy', '6400', 'debit', 1],
            ['6440', 'Internet & Phone', 'expense', 'occupancy', '6400', 'debit', 0],
            
            ['6500', 'Administrative Expenses', 'expense', 'admin', '6000', 'debit', 1],
            ['6510', 'Office Supplies', 'expense', 'admin', '6500', 'debit', 0],
            ['6520', 'Software & Subscriptions', 'expense', 'admin', '6500', 'debit', 0],
            ['6530', 'Bank Charges', 'expense', 'admin', '6500', 'debit', 1],
            ['6540', 'Payment Gateway Fees', 'expense', 'admin', '6500', 'debit', 0],
            ['6550', 'Professional Fees', 'expense', 'admin', '6500', 'debit', 0],
            ['6560', 'Insurance', 'expense', 'admin', '6500', 'debit', 0],
            
            ['6600', 'Depreciation', 'expense', 'depreciation', '6000', 'debit', 0],
            
            ['6900', 'Other Expenses', 'expense', 'other', '6000', 'debit', 0],
            ['6910', 'Losses from Returns', 'expense', 'other', '6900', 'debit', 1],
            ['6920', 'Bad Debts', 'expense', 'other', '6900', 'debit', 0],
            ['6930', 'Miscellaneous', 'expense', 'other', '6900', 'debit', 0],
        ];
        
        // Insert accounts
        $parent_map = [];
        foreach ($accounts as $acc) {
            $parent_id = null;
            if ($acc[4] && isset($parent_map[$acc[4]])) {
                $parent_id = $parent_map[$acc[4]];
            }
            
            $wpdb->insert($wpdb->prefix . 'sf_ledger_accounts', [
                'tenant_id' => $tenant_id,
                'account_code' => $acc[0],
                'account_name' => $acc[1],
                'account_type' => $acc[2],
                'account_subtype' => $acc[3],
                'parent_id' => $parent_id,
                'normal_balance' => $acc[5],
                'is_system' => $acc[6],
                'is_active' => 1,
                'display_order' => intval($acc[0]),
                'created_at' => current_time('mysql'),
            ]);
            
            $parent_map[$acc[0]] = $wpdb->insert_id;
        }
        
        // Create default bank account
        self::create_default_bank_account($tenant_id, $parent_map['1130']);
        
        // Initialize fiscal periods for current year
        self::initialize_fiscal_periods($tenant_id);
    }
    
    /**
     * Create default bank account
     */
    private static function create_default_bank_account($tenant_id, $ledger_account_id) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_bank_accounts', [
            'tenant_id' => $tenant_id,
            'account_name' => 'Main Business Account',
            'bank_name' => 'Default Bank',
            'account_number' => '0000000000',
            'account_type' => 'current',
            'currency' => 'NGN',
            'ledger_account_id' => $ledger_account_id,
            'is_primary' => 1,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
        
        $bank_id = $wpdb->insert_id;
        
        // Link ledger account to bank
        $wpdb->update(
            $wpdb->prefix . 'sf_ledger_accounts',
            ['is_bank_account' => 1, 'bank_account_id' => $bank_id],
            ['id' => $ledger_account_id]
        );
    }
    
    /**
     * Initialize fiscal periods for current year
     */
    private static function initialize_fiscal_periods($tenant_id) {
        global $wpdb;
        
        $year = intval(date('Y'));
        $months = [
            1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
            5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
            9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
        ];
        
        foreach ($months as $num => $name) {
            $start = sprintf('%04d-%02d-01', $year, $num);
            $end = date('Y-m-t', strtotime($start));
            
            $wpdb->insert($wpdb->prefix . 'sf_fiscal_periods', [
                'tenant_id' => $tenant_id,
                'fiscal_year' => $year,
                'period_number' => $num,
                'period_name' => $name . ' ' . $year,
                'start_date' => $start,
                'end_date' => $end,
                'is_closed' => 0,
                'created_at' => current_time('mysql'),
            ]);
        }
    }
}
