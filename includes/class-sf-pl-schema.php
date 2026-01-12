<?php
/**
 * SystemForce ERP - P&L Statement Schema
 * 
 * Tables for P&L generation, snapshots, and dimensional reporting.
 */

if (!defined('ABSPATH')) exit;

class SF_PL_Schema {
    
    /**
     * Create all P&L tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. P&L SNAPSHOTS (Stored P&L reports)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pl_snapshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_name VARCHAR(100) NOT NULL,
            
            -- Period
            period_type ENUM('daily', 'weekly', 'monthly', 'quarterly', 'yearly', 'custom') NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            fiscal_year INT NOT NULL,
            fiscal_quarter INT DEFAULT NULL,
            fiscal_month INT DEFAULT NULL,
            
            -- Revenue
            gross_revenue DECIMAL(15,2) DEFAULT 0.00,
            returns_refunds DECIMAL(15,2) DEFAULT 0.00,
            discounts DECIMAL(15,2) DEFAULT 0.00,
            net_revenue DECIMAL(15,2) DEFAULT 0.00,
            
            -- Cost of Goods Sold
            cogs DECIMAL(15,2) DEFAULT 0.00,
            cogs_products DECIMAL(15,2) DEFAULT 0.00,
            cogs_shipping DECIMAL(15,2) DEFAULT 0.00,
            cogs_packaging DECIMAL(15,2) DEFAULT 0.00,
            
            -- Gross Profit
            gross_profit DECIMAL(15,2) DEFAULT 0.00,
            gross_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            
            -- Operating Expenses
            marketing_expense DECIMAL(15,2) DEFAULT 0.00,
            ad_spend DECIMAL(15,2) DEFAULT 0.00,
            da_fees DECIMAL(15,2) DEFAULT 0.00,
            telesales_commission DECIMAL(15,2) DEFAULT 0.00,
            payroll_expense DECIMAL(15,2) DEFAULT 0.00,
            rent_expense DECIMAL(15,2) DEFAULT 0.00,
            utilities_expense DECIMAL(15,2) DEFAULT 0.00,
            admin_expense DECIMAL(15,2) DEFAULT 0.00,
            other_expense DECIMAL(15,2) DEFAULT 0.00,
            total_operating_expense DECIMAL(15,2) DEFAULT 0.00,
            
            -- Operating Income
            operating_income DECIMAL(15,2) DEFAULT 0.00,
            operating_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            
            -- Other Income/Expense
            other_income DECIMAL(15,2) DEFAULT 0.00,
            interest_expense DECIMAL(15,2) DEFAULT 0.00,
            interest_income DECIMAL(15,2) DEFAULT 0.00,
            
            -- Taxes
            tax_expense DECIMAL(15,2) DEFAULT 0.00,
            vat_collected DECIMAL(15,2) DEFAULT 0.00,
            vat_paid DECIMAL(15,2) DEFAULT 0.00,
            wht_deducted DECIMAL(15,2) DEFAULT 0.00,
            
            -- Net Income
            income_before_tax DECIMAL(15,2) DEFAULT 0.00,
            net_income DECIMAL(15,2) DEFAULT 0.00,
            net_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            
            -- Metrics
            orders_count INT DEFAULT 0,
            units_sold INT DEFAULT 0,
            avg_order_value DECIMAL(15,2) DEFAULT 0.00,
            customer_count INT DEFAULT 0,
            
            -- Comparison (for YoY)
            comparison_period_id BIGINT UNSIGNED DEFAULT NULL,
            revenue_change_pct DECIMAL(5,2) DEFAULT NULL,
            profit_change_pct DECIMAL(5,2) DEFAULT NULL,
            
            -- Status
            status ENUM('draft', 'final', 'adjusted') DEFAULT 'draft',
            is_locked TINYINT(1) DEFAULT 0,
            locked_at DATETIME DEFAULT NULL,
            locked_by BIGINT UNSIGNED DEFAULT NULL,
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, period_type, period_start, period_end),
            KEY idx_tenant (tenant_id),
            KEY idx_fiscal (tenant_id, fiscal_year, fiscal_quarter),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. P&L BY DIMENSION (Product, Channel, DA, Campaign)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pl_dimensional (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Period
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- Dimension
            dimension_type ENUM('product', 'channel', 'da', 'campaign', 'category', 'region') NOT NULL,
            dimension_id BIGINT UNSIGNED DEFAULT NULL,
            dimension_name VARCHAR(255) NOT NULL,
            
            -- Revenue
            gross_revenue DECIMAL(15,2) DEFAULT 0.00,
            returns_refunds DECIMAL(15,2) DEFAULT 0.00,
            net_revenue DECIMAL(15,2) DEFAULT 0.00,
            
            -- COGS
            cogs DECIMAL(15,2) DEFAULT 0.00,
            
            -- Gross Profit
            gross_profit DECIMAL(15,2) DEFAULT 0.00,
            gross_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            
            -- Direct Costs (attributable)
            ad_spend DECIMAL(15,2) DEFAULT 0.00,
            da_fees DECIMAL(15,2) DEFAULT 0.00,
            commission DECIMAL(15,2) DEFAULT 0.00,
            other_direct_cost DECIMAL(15,2) DEFAULT 0.00,
            
            -- Contribution Margin
            contribution_margin DECIMAL(15,2) DEFAULT 0.00,
            contribution_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            
            -- Metrics
            orders_count INT DEFAULT 0,
            units_sold INT DEFAULT 0,
            avg_order_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- ROI Metrics
            roas DECIMAL(10,2) DEFAULT NULL,
            cpa DECIMAL(15,2) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_dimension_period (tenant_id, dimension_type, dimension_id, period_start, period_end),
            KEY idx_tenant (tenant_id),
            KEY idx_snapshot (snapshot_id),
            KEY idx_dimension (tenant_id, dimension_type),
            KEY idx_period (tenant_id, period_start)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. P&L LINE ITEMS (Detailed breakdown)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pl_line_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_id BIGINT UNSIGNED NOT NULL,
            
            -- Category
            category ENUM('revenue', 'cogs', 'operating_expense', 'other_income', 'tax') NOT NULL,
            subcategory VARCHAR(100) NOT NULL,
            
            -- Ledger Reference
            account_id BIGINT UNSIGNED DEFAULT NULL,
            account_code VARCHAR(20) DEFAULT NULL,
            account_name VARCHAR(255) DEFAULT NULL,
            
            -- Amounts
            amount DECIMAL(15,2) NOT NULL,
            budget_amount DECIMAL(15,2) DEFAULT NULL,
            variance DECIMAL(15,2) DEFAULT NULL,
            variance_pct DECIMAL(5,2) DEFAULT NULL,
            
            -- Prior Period
            prior_amount DECIMAL(15,2) DEFAULT NULL,
            change_amount DECIMAL(15,2) DEFAULT NULL,
            change_pct DECIMAL(5,2) DEFAULT NULL,
            
            -- Notes
            notes TEXT DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_snapshot (snapshot_id),
            KEY idx_tenant (tenant_id),
            KEY idx_category (snapshot_id, category),
            KEY idx_account (tenant_id, account_id),
            CONSTRAINT fk_pl_items FOREIGN KEY (snapshot_id) 
                REFERENCES {$wpdb->prefix}sf_pl_snapshots(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. BUDGET ENTRIES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pl_budgets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            budget_name VARCHAR(100) NOT NULL,
            
            -- Period
            fiscal_year INT NOT NULL,
            fiscal_month INT NOT NULL,
            
            -- Category
            category ENUM('revenue', 'cogs', 'operating_expense', 'other_income', 'tax') NOT NULL,
            subcategory VARCHAR(100) NOT NULL,
            account_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Amount
            budget_amount DECIMAL(15,2) NOT NULL,
            
            -- Notes
            notes TEXT DEFAULT NULL,
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_budget_line (tenant_id, fiscal_year, fiscal_month, category, subcategory),
            KEY idx_tenant (tenant_id),
            KEY idx_period (tenant_id, fiscal_year, fiscal_month)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. P&L ACCOUNT MAPPINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pl_account_mappings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Ledger Account
            account_id BIGINT UNSIGNED NOT NULL,
            account_code VARCHAR(20) NOT NULL,
            account_name VARCHAR(255) NOT NULL,
            
            -- P&L Classification
            pl_category ENUM('revenue', 'cogs', 'operating_expense', 'other_income', 'tax') NOT NULL,
            pl_subcategory VARCHAR(100) NOT NULL,
            pl_line_item VARCHAR(100) NOT NULL,
            
            -- Display Order
            display_order INT DEFAULT 0,
            
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_account (tenant_id, account_id),
            KEY idx_tenant (tenant_id),
            KEY idx_category (tenant_id, pl_category)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize P&L account mappings for a tenant
     */
    public static function initialize_account_mappings($tenant_id) {
        global $wpdb;
        
        // Check if already initialized
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_pl_account_mappings WHERE tenant_id = %d",
            $tenant_id
        ));
        
        if ($exists > 0) return;
        
        // Get Chart of Accounts and create mappings
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT id, account_code, account_name, account_type FROM {$wpdb->prefix}sf_ledger_accounts WHERE tenant_id = %d",
            $tenant_id
        ));
        
        $mappings = [
            // Revenue (4xxx)
            ['4110', 'revenue', 'sales', 'Product Sales', 10],
            ['4120', 'revenue', 'sales', 'Service Revenue', 20],
            ['4130', 'revenue', 'sales', 'Delivery Fees Collected', 30],
            ['4140', 'revenue', 'sales', 'Sales Returns', 40],
            ['4150', 'revenue', 'sales', 'Sales Discounts', 50],
            ['4210', 'revenue', 'other_income', 'Interest Income', 60],
            ['4220', 'revenue', 'other_income', 'Other Income', 70],
            
            // COGS (5xxx)
            ['5110', 'cogs', 'direct_costs', 'Product Cost', 100],
            ['5120', 'cogs', 'direct_costs', 'Packaging Materials', 110],
            ['5130', 'cogs', 'direct_costs', 'Shipping/Freight', 120],
            ['5140', 'cogs', 'direct_costs', 'Import Duties', 130],
            ['5150', 'cogs', 'direct_costs', 'Inventory Adjustments', 140],
            
            // Operating Expenses - Delivery (61xx)
            ['6110', 'operating_expense', 'delivery', 'DA Fees', 200],
            ['6120', 'operating_expense', 'delivery', 'DA Bonuses', 210],
            ['6130', 'operating_expense', 'delivery', 'Vehicle Expenses', 220],
            ['6140', 'operating_expense', 'delivery', 'Fuel', 230],
            
            // Operating Expenses - Marketing (62xx)
            ['6210', 'operating_expense', 'marketing', 'Facebook Ads', 300],
            ['6220', 'operating_expense', 'marketing', 'Instagram Ads', 310],
            ['6230', 'operating_expense', 'marketing', 'TikTok Ads', 320],
            ['6240', 'operating_expense', 'marketing', 'Google Ads', 330],
            ['6250', 'operating_expense', 'marketing', 'Influencer Marketing', 340],
            ['6260', 'operating_expense', 'marketing', 'Telesales Commission', 350],
            ['6270', 'operating_expense', 'marketing', 'Other Marketing', 360],
            
            // Operating Expenses - Payroll (63xx)
            ['6310', 'operating_expense', 'payroll', 'Salaries & Wages', 400],
            ['6320', 'operating_expense', 'payroll', 'Employee Benefits', 410],
            ['6330', 'operating_expense', 'payroll', 'PAYE Tax', 420],
            ['6340', 'operating_expense', 'payroll', 'Pension Contributions', 430],
            
            // Operating Expenses - Facilities (64xx)
            ['6410', 'operating_expense', 'facilities', 'Office Rent', 500],
            ['6420', 'operating_expense', 'facilities', 'Warehouse Rent', 510],
            ['6430', 'operating_expense', 'facilities', 'Utilities', 520],
            ['6440', 'operating_expense', 'facilities', 'Internet & Phone', 530],
            
            // Operating Expenses - Admin (65xx)
            ['6510', 'operating_expense', 'admin', 'Office Supplies', 600],
            ['6520', 'operating_expense', 'admin', 'Software & Subscriptions', 610],
            ['6530', 'operating_expense', 'admin', 'Professional Fees', 620],
            ['6540', 'operating_expense', 'admin', 'Insurance', 630],
            ['6550', 'operating_expense', 'admin', 'Bank Charges', 640],
            ['6560', 'operating_expense', 'admin', 'Depreciation', 650],
            ['6590', 'operating_expense', 'admin', 'Other Admin Expenses', 690],
            
            // Tax
            ['2310', 'tax', 'tax_liability', 'VAT Payable', 800],
            ['2320', 'tax', 'tax_liability', 'WHT Payable', 810],
            ['2340', 'tax', 'tax_liability', 'Company Income Tax', 820],
        ];
        
        foreach ($accounts as $account) {
            foreach ($mappings as $map) {
                if ($account->account_code === $map[0]) {
                    $wpdb->insert($wpdb->prefix . 'sf_pl_account_mappings', [
                        'tenant_id' => $tenant_id,
                        'account_id' => $account->id,
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'pl_category' => $map[1],
                        'pl_subcategory' => $map[2],
                        'pl_line_item' => $map[3],
                        'display_order' => $map[4],
                        'created_at' => current_time('mysql'),
                    ]);
                    break;
                }
            }
        }
    }
}
