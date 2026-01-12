<?php
/**
 * SystemForce ERP - Balance Sheet Schema
 * 
 * Tables for balance sheet generation and account classifications.
 */

if (!defined('ABSPATH')) exit;

class SF_BalanceSheet_Schema {
    
    /**
     * Create all Balance Sheet tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. BALANCE SHEET SNAPSHOTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_balance_sheet_snapshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_name VARCHAR(100) NOT NULL,
            snapshot_date DATE NOT NULL,
            
            -- Period Type
            period_type ENUM('monthly', 'quarterly', 'yearly', 'custom') DEFAULT 'monthly',
            fiscal_year INT NOT NULL,
            fiscal_month INT DEFAULT NULL,
            fiscal_quarter INT DEFAULT NULL,
            
            -- ASSETS
            -- Current Assets
            cash_and_equivalents DECIMAL(15,2) DEFAULT 0.00,
            accounts_receivable DECIMAL(15,2) DEFAULT 0.00,
            inventory DECIMAL(15,2) DEFAULT 0.00,
            prepaid_expenses DECIMAL(15,2) DEFAULT 0.00,
            other_current_assets DECIMAL(15,2) DEFAULT 0.00,
            total_current_assets DECIMAL(15,2) DEFAULT 0.00,
            
            -- Non-Current Assets
            property_equipment DECIMAL(15,2) DEFAULT 0.00,
            accumulated_depreciation DECIMAL(15,2) DEFAULT 0.00,
            intangible_assets DECIMAL(15,2) DEFAULT 0.00,
            other_non_current_assets DECIMAL(15,2) DEFAULT 0.00,
            total_non_current_assets DECIMAL(15,2) DEFAULT 0.00,
            
            total_assets DECIMAL(15,2) DEFAULT 0.00,
            
            -- LIABILITIES
            -- Current Liabilities
            accounts_payable DECIMAL(15,2) DEFAULT 0.00,
            accrued_expenses DECIMAL(15,2) DEFAULT 0.00,
            vat_payable DECIMAL(15,2) DEFAULT 0.00,
            wht_payable DECIMAL(15,2) DEFAULT 0.00,
            paye_payable DECIMAL(15,2) DEFAULT 0.00,
            other_taxes_payable DECIMAL(15,2) DEFAULT 0.00,
            short_term_loans DECIMAL(15,2) DEFAULT 0.00,
            deferred_revenue DECIMAL(15,2) DEFAULT 0.00,
            other_current_liabilities DECIMAL(15,2) DEFAULT 0.00,
            total_current_liabilities DECIMAL(15,2) DEFAULT 0.00,
            
            -- Non-Current Liabilities
            long_term_loans DECIMAL(15,2) DEFAULT 0.00,
            other_non_current_liabilities DECIMAL(15,2) DEFAULT 0.00,
            total_non_current_liabilities DECIMAL(15,2) DEFAULT 0.00,
            
            total_liabilities DECIMAL(15,2) DEFAULT 0.00,
            
            -- EQUITY
            owner_capital DECIMAL(15,2) DEFAULT 0.00,
            additional_paid_in_capital DECIMAL(15,2) DEFAULT 0.00,
            retained_earnings DECIMAL(15,2) DEFAULT 0.00,
            current_year_earnings DECIMAL(15,2) DEFAULT 0.00,
            owner_drawings DECIMAL(15,2) DEFAULT 0.00,
            other_equity DECIMAL(15,2) DEFAULT 0.00,
            total_equity DECIMAL(15,2) DEFAULT 0.00,
            
            -- Validation
            total_liabilities_equity DECIMAL(15,2) DEFAULT 0.00,
            is_balanced TINYINT(1) DEFAULT 0,
            balance_difference DECIMAL(15,2) DEFAULT 0.00,
            
            -- Ratios
            current_ratio DECIMAL(10,4) DEFAULT NULL,
            quick_ratio DECIMAL(10,4) DEFAULT NULL,
            debt_to_equity DECIMAL(10,4) DEFAULT NULL,
            working_capital DECIMAL(15,2) DEFAULT NULL,
            
            -- Status
            status ENUM('draft', 'final', 'adjusted') DEFAULT 'draft',
            is_locked TINYINT(1) DEFAULT 0,
            locked_at DATETIME DEFAULT NULL,
            locked_by BIGINT UNSIGNED DEFAULT NULL,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_snapshot (tenant_id, snapshot_date, period_type),
            KEY idx_tenant (tenant_id),
            KEY idx_fiscal (tenant_id, fiscal_year, fiscal_month)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. BALANCE SHEET LINE ITEMS (Detailed breakdown)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_balance_sheet_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_id BIGINT UNSIGNED NOT NULL,
            
            -- Classification
            section ENUM('assets', 'liabilities', 'equity') NOT NULL,
            subsection VARCHAR(50) NOT NULL,
            line_item VARCHAR(100) NOT NULL,
            
            -- Ledger Reference
            account_id BIGINT UNSIGNED DEFAULT NULL,
            account_code VARCHAR(20) DEFAULT NULL,
            account_name VARCHAR(255) DEFAULT NULL,
            
            -- Amounts
            amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            
            -- Prior Period Comparison
            prior_amount DECIMAL(15,2) DEFAULT NULL,
            change_amount DECIMAL(15,2) DEFAULT NULL,
            change_pct DECIMAL(5,2) DEFAULT NULL,
            
            -- Display
            display_order INT DEFAULT 0,
            is_subtotal TINYINT(1) DEFAULT 0,
            is_total TINYINT(1) DEFAULT 0,
            indent_level INT DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_snapshot (snapshot_id),
            KEY idx_tenant (tenant_id),
            KEY idx_section (snapshot_id, section),
            CONSTRAINT fk_bs_items FOREIGN KEY (snapshot_id) 
                REFERENCES {$wpdb->prefix}sf_balance_sheet_snapshots(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. ACCOUNT BALANCE SHEET MAPPINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bs_account_mappings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Ledger Account
            account_id BIGINT UNSIGNED NOT NULL,
            account_code VARCHAR(20) NOT NULL,
            account_name VARCHAR(255) NOT NULL,
            account_type VARCHAR(50) NOT NULL,
            
            -- Balance Sheet Classification
            bs_section ENUM('assets', 'liabilities', 'equity') NOT NULL,
            bs_subsection VARCHAR(50) NOT NULL,
            bs_line_item VARCHAR(100) NOT NULL,
            
            -- Current/Non-Current
            is_current TINYINT(1) DEFAULT 1,
            
            -- Display Order
            display_order INT DEFAULT 0,
            
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_account (tenant_id, account_id),
            KEY idx_tenant (tenant_id),
            KEY idx_section (tenant_id, bs_section)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. RETAINED EARNINGS TRACKING
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_retained_earnings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            fiscal_year INT NOT NULL,
            
            -- Opening Balance
            opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            
            -- Changes
            net_income DECIMAL(15,2) DEFAULT 0.00,
            dividends_declared DECIMAL(15,2) DEFAULT 0.00,
            owner_drawings DECIMAL(15,2) DEFAULT 0.00,
            prior_period_adjustments DECIMAL(15,2) DEFAULT 0.00,
            other_adjustments DECIMAL(15,2) DEFAULT 0.00,
            
            -- Closing Balance
            closing_balance DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            is_closed TINYINT(1) DEFAULT 0,
            closed_at DATETIME DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_year (tenant_id, fiscal_year),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize balance sheet account mappings for a tenant
     */
    public static function initialize_account_mappings($tenant_id) {
        global $wpdb;
        
        // Check if already initialized
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_bs_account_mappings WHERE tenant_id = %d",
            $tenant_id
        ));
        
        if ($exists > 0) return;
        
        // Get Chart of Accounts
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT id, account_code, account_name, account_type 
             FROM {$wpdb->prefix}sf_ledger_accounts 
             WHERE tenant_id = %d",
            $tenant_id
        ));
        
        // Standard mappings based on account codes
        $mappings = [
            // ASSETS - Current
            ['11', 'assets', 'current_assets', 'Cash and Cash Equivalents', 1, 100],
            ['12', 'assets', 'current_assets', 'Accounts Receivable', 1, 200],
            ['13', 'assets', 'current_assets', 'Inventory', 1, 300],
            ['14', 'assets', 'current_assets', 'Prepaid Expenses', 1, 400],
            ['15', 'assets', 'current_assets', 'Other Current Assets', 1, 500],
            
            // ASSETS - Non-Current
            ['16', 'assets', 'non_current_assets', 'Property and Equipment', 0, 600],
            ['17', 'assets', 'non_current_assets', 'Accumulated Depreciation', 0, 700],
            ['18', 'assets', 'non_current_assets', 'Intangible Assets', 0, 800],
            ['19', 'assets', 'non_current_assets', 'Other Non-Current Assets', 0, 900],
            
            // LIABILITIES - Current
            ['21', 'liabilities', 'current_liabilities', 'Accounts Payable', 1, 1000],
            ['22', 'liabilities', 'current_liabilities', 'Accrued Expenses', 1, 1100],
            ['23', 'liabilities', 'current_liabilities', 'Taxes Payable', 1, 1200],
            ['24', 'liabilities', 'current_liabilities', 'Short-Term Loans', 1, 1300],
            ['25', 'liabilities', 'current_liabilities', 'Deferred Revenue', 1, 1400],
            ['26', 'liabilities', 'current_liabilities', 'Other Current Liabilities', 1, 1500],
            
            // LIABILITIES - Non-Current
            ['27', 'liabilities', 'non_current_liabilities', 'Long-Term Loans', 0, 1600],
            ['28', 'liabilities', 'non_current_liabilities', 'Other Non-Current Liabilities', 0, 1700],
            
            // EQUITY
            ['31', 'equity', 'equity', 'Owner Capital', 1, 1800],
            ['32', 'equity', 'equity', 'Additional Paid-In Capital', 1, 1900],
            ['33', 'equity', 'equity', 'Retained Earnings', 1, 2000],
            ['34', 'equity', 'equity', 'Owner Drawings', 1, 2100],
            ['35', 'equity', 'equity', 'Other Equity', 1, 2200],
        ];
        
        foreach ($accounts as $account) {
            foreach ($mappings as $map) {
                if (strpos($account->account_code, $map[0]) === 0) {
                    $wpdb->insert($wpdb->prefix . 'sf_bs_account_mappings', [
                        'tenant_id' => $tenant_id,
                        'account_id' => $account->id,
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'account_type' => $account->account_type,
                        'bs_section' => $map[1],
                        'bs_subsection' => $map[2],
                        'bs_line_item' => $map[3],
                        'is_current' => $map[4],
                        'display_order' => $map[5],
                        'created_at' => current_time('mysql'),
                    ]);
                    break;
                }
            }
        }
    }
    
    /**
     * Initialize retained earnings for a tenant
     */
    public static function initialize_retained_earnings($tenant_id, $fiscal_year = null) {
        global $wpdb;
        
        $fiscal_year = $fiscal_year ?: intval(date('Y'));
        
        // Check if already exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_retained_earnings 
             WHERE tenant_id = %d AND fiscal_year = %d",
            $tenant_id, $fiscal_year
        ));
        
        if ($exists) return $exists;
        
        // Get prior year closing balance
        $prior_closing = $wpdb->get_var($wpdb->prepare(
            "SELECT closing_balance FROM {$wpdb->prefix}sf_retained_earnings 
             WHERE tenant_id = %d AND fiscal_year = %d",
            $tenant_id, $fiscal_year - 1
        )) ?: 0;
        
        $wpdb->insert($wpdb->prefix . 'sf_retained_earnings', [
            'tenant_id' => $tenant_id,
            'fiscal_year' => $fiscal_year,
            'opening_balance' => floatval($prior_closing),
            'closing_balance' => floatval($prior_closing),
            'created_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id;
    }
}
