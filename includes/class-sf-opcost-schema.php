<?php
/**
 * SystemForce ERP - Operating Cost Tracking Schema
 * 
 * Tables for fixed costs, variable costs, departments, and cost allocation.
 */

if (!defined('ABSPATH')) exit;

class SF_OpCost_Schema {
    
    /**
     * Create all Operating Cost tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. DEPARTMENTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_departments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            department_code VARCHAR(20) NOT NULL,
            department_name VARCHAR(100) NOT NULL,
            
            -- Hierarchy
            parent_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Details
            description TEXT DEFAULT NULL,
            cost_center_code VARCHAR(20) DEFAULT NULL,
            manager_name VARCHAR(100) DEFAULT NULL,
            
            -- Budget
            monthly_budget DECIMAL(15,2) DEFAULT 0.00,
            annual_budget DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_code (tenant_id, department_code),
            KEY idx_tenant (tenant_id),
            KEY idx_parent (parent_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. COST CATEGORIES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cost_categories (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            category_code VARCHAR(20) NOT NULL,
            category_name VARCHAR(100) NOT NULL,
            
            -- Type
            cost_type ENUM('fixed', 'variable', 'semi_variable') NOT NULL DEFAULT 'fixed',
            
            -- Classification
            classification ENUM(
                'rent', 'utilities', 'subscriptions', 'salaries', 'insurance',
                'advertising', 'packaging', 'shipping', 'returns', 'commissions',
                'maintenance', 'supplies', 'travel', 'professional_fees', 'other'
            ) DEFAULT 'other',
            
            -- Parent Category
            parent_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Ledger Integration
            ledger_account_code VARCHAR(20) DEFAULT NULL,
            
            -- For Variable Costs
            cost_driver ENUM('per_order', 'per_unit', 'per_shipment', 'per_return', 'percentage', 'none') DEFAULT 'none',
            default_rate DECIMAL(15,4) DEFAULT 0.0000,
            
            -- Budget
            monthly_budget DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_code (tenant_id, category_code),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, cost_type)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. COST ENTRIES (Individual cost records)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cost_entries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            entry_ref VARCHAR(50) NOT NULL,
            entry_date DATE NOT NULL,
            
            -- Category & Department
            category_id BIGINT UNSIGNED NOT NULL,
            department_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Cost Type (denormalized for performance)
            cost_type ENUM('fixed', 'variable', 'semi_variable') NOT NULL,
            
            -- Amounts
            amount DECIMAL(15,2) NOT NULL,
            quantity DECIMAL(10,2) DEFAULT 1.00,
            unit_cost DECIMAL(15,4) DEFAULT NULL,
            
            -- Description
            description VARCHAR(255) DEFAULT NULL,
            vendor_name VARCHAR(100) DEFAULT NULL,
            
            -- Reference
            reference_type VARCHAR(50) DEFAULT NULL,
            reference_id BIGINT UNSIGNED DEFAULT NULL,
            reference_number VARCHAR(100) DEFAULT NULL,
            invoice_number VARCHAR(50) DEFAULT NULL,
            
            -- Period (for recurring)
            period_start DATE DEFAULT NULL,
            period_end DATE DEFAULT NULL,
            
            -- For Variable Costs
            order_count INT DEFAULT NULL,
            unit_count INT DEFAULT NULL,
            
            -- Recurrence
            is_recurring TINYINT(1) DEFAULT 0,
            recurrence_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Ledger
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('draft', 'posted', 'cancelled') DEFAULT 'posted',
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, entry_date),
            KEY idx_category (category_id),
            KEY idx_department (department_id),
            KEY idx_type (tenant_id, cost_type),
            KEY idx_period (tenant_id, period_start, period_end)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. RECURRING COSTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_recurring_costs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            recurrence_name VARCHAR(100) NOT NULL,
            
            -- Category & Department
            category_id BIGINT UNSIGNED NOT NULL,
            department_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Amount
            amount DECIMAL(15,2) NOT NULL,
            
            -- Frequency
            frequency ENUM('daily', 'weekly', 'bi_weekly', 'monthly', 'quarterly', 'annually') DEFAULT 'monthly',
            day_of_month INT DEFAULT NULL,
            day_of_week INT DEFAULT NULL,
            
            -- Period
            start_date DATE NOT NULL,
            end_date DATE DEFAULT NULL,
            next_due_date DATE DEFAULT NULL,
            
            -- Vendor
            vendor_name VARCHAR(100) DEFAULT NULL,
            description VARCHAR(255) DEFAULT NULL,
            
            -- Auto-post
            auto_post TINYINT(1) DEFAULT 1,
            
            -- Tracking
            last_posted_date DATE DEFAULT NULL,
            total_posted DECIMAL(15,2) DEFAULT 0.00,
            post_count INT DEFAULT 0,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_category (category_id),
            KEY idx_next_due (tenant_id, next_due_date),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. DEPARTMENT COST ALLOCATIONS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cost_allocations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            allocation_date DATE NOT NULL,
            
            -- Source
            cost_entry_id BIGINT UNSIGNED DEFAULT NULL,
            source_department_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Target
            target_department_id BIGINT UNSIGNED NOT NULL,
            
            -- Allocation
            allocation_method ENUM('percentage', 'fixed', 'headcount', 'order_volume', 'revenue') DEFAULT 'percentage',
            allocation_percentage DECIMAL(5,2) DEFAULT NULL,
            allocated_amount DECIMAL(15,2) NOT NULL,
            
            -- Period
            period_year INT NOT NULL,
            period_month INT NOT NULL,
            
            -- Description
            description VARCHAR(255) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, allocation_date),
            KEY idx_target (target_department_id),
            KEY idx_period (tenant_id, period_year, period_month)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. ORDER COST TRACKING
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_costs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_date DATE NOT NULL,
            
            -- Department
            department_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Direct Costs
            product_cost DECIMAL(15,2) DEFAULT 0.00,
            packaging_cost DECIMAL(15,2) DEFAULT 0.00,
            shipping_cost DECIMAL(15,2) DEFAULT 0.00,
            da_fee DECIMAL(15,2) DEFAULT 0.00,
            payment_processing DECIMAL(15,2) DEFAULT 0.00,
            
            -- Allocated Overhead
            allocated_fixed DECIMAL(15,2) DEFAULT 0.00,
            allocated_variable DECIMAL(15,2) DEFAULT 0.00,
            
            -- Totals
            total_direct_cost DECIMAL(15,2) DEFAULT 0.00,
            total_overhead DECIMAL(15,2) DEFAULT 0.00,
            total_cost DECIMAL(15,2) DEFAULT 0.00,
            
            -- Order Value
            order_value DECIMAL(15,2) DEFAULT 0.00,
            gross_margin DECIMAL(15,2) DEFAULT 0.00,
            margin_percentage DECIMAL(5,2) DEFAULT 0.00,
            
            -- Status
            order_status VARCHAR(50) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, order_date),
            KEY idx_department (department_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. COST PERIOD SUMMARIES (Monthly snapshots)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cost_summaries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            period_year INT NOT NULL,
            period_month INT NOT NULL,
            
            -- Department (NULL = company-wide)
            department_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Fixed Costs
            total_fixed DECIMAL(15,2) DEFAULT 0.00,
            rent DECIMAL(15,2) DEFAULT 0.00,
            utilities DECIMAL(15,2) DEFAULT 0.00,
            subscriptions DECIMAL(15,2) DEFAULT 0.00,
            salaries DECIMAL(15,2) DEFAULT 0.00,
            insurance DECIMAL(15,2) DEFAULT 0.00,
            other_fixed DECIMAL(15,2) DEFAULT 0.00,
            
            -- Variable Costs
            total_variable DECIMAL(15,2) DEFAULT 0.00,
            advertising DECIMAL(15,2) DEFAULT 0.00,
            packaging DECIMAL(15,2) DEFAULT 0.00,
            shipping DECIMAL(15,2) DEFAULT 0.00,
            returns_cost DECIMAL(15,2) DEFAULT 0.00,
            commissions DECIMAL(15,2) DEFAULT 0.00,
            other_variable DECIMAL(15,2) DEFAULT 0.00,
            
            -- Totals
            total_costs DECIMAL(15,2) DEFAULT 0.00,
            
            -- Order Metrics
            order_count INT DEFAULT 0,
            cost_per_order DECIMAL(15,4) DEFAULT 0.00,
            fixed_per_order DECIMAL(15,4) DEFAULT 0.00,
            variable_per_order DECIMAL(15,4) DEFAULT 0.00,
            
            -- Budget Comparison
            budgeted_amount DECIMAL(15,2) DEFAULT 0.00,
            variance DECIMAL(15,2) DEFAULT 0.00,
            variance_percentage DECIMAL(5,2) DEFAULT 0.00,
            
            -- Generated
            generated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, period_year, period_month, department_id),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize default departments for a tenant
     */
    public static function initialize_default_departments($tenant_id) {
        global $wpdb;
        
        $departments = [
            ['ADMIN', 'Administration', null, 'General administration and management'],
            ['SALES', 'Sales', null, 'Sales and customer acquisition'],
            ['OPS', 'Operations', null, 'Order fulfillment and logistics'],
            ['MKTG', 'Marketing', null, 'Marketing and advertising'],
            ['CS', 'Customer Service', null, 'Customer support and returns'],
            ['FIN', 'Finance', null, 'Finance and accounting'],
            ['IT', 'Information Technology', null, 'IT and systems'],
            ['WH', 'Warehouse', 'OPS', 'Warehouse operations'],
        ];
        
        // First pass - create departments without parents
        foreach ($departments as $dept) {
            if ($dept[2] === null) {
                $wpdb->insert($wpdb->prefix . 'sf_departments', [
                    'tenant_id' => $tenant_id,
                    'department_code' => $dept[0],
                    'department_name' => $dept[1],
                    'description' => $dept[3],
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
        
        // Second pass - create child departments
        foreach ($departments as $dept) {
            if ($dept[2] !== null) {
                $parent_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}sf_departments 
                     WHERE tenant_id = %d AND department_code = %s",
                    $tenant_id, $dept[2]
                ));
                
                $wpdb->insert($wpdb->prefix . 'sf_departments', [
                    'tenant_id' => $tenant_id,
                    'department_code' => $dept[0],
                    'department_name' => $dept[1],
                    'parent_id' => $parent_id,
                    'description' => $dept[3],
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
    }
    
    /**
     * Initialize default cost categories for a tenant
     */
    public static function initialize_default_categories($tenant_id) {
        global $wpdb;
        
        $categories = [
            // Fixed Costs
            ['RENT', 'Office/Warehouse Rent', 'fixed', 'rent', '5100', 'none'],
            ['UTIL', 'Utilities', 'fixed', 'utilities', '5110', 'none'],
            ['SUBS', 'Software Subscriptions', 'fixed', 'subscriptions', '5120', 'none'],
            ['SAL', 'Salaries & Wages', 'fixed', 'salaries', '5200', 'none'],
            ['INS', 'Insurance', 'fixed', 'insurance', '5130', 'none'],
            ['MAINT', 'Maintenance & Repairs', 'fixed', 'maintenance', '5140', 'none'],
            
            // Variable Costs
            ['ADS', 'Advertising & Marketing', 'variable', 'advertising', '5300', 'percentage'],
            ['PKG', 'Packaging Materials', 'variable', 'packaging', '5310', 'per_order'],
            ['SHIP', 'Shipping & Delivery', 'variable', 'shipping', '5320', 'per_shipment'],
            ['RET', 'Returns Processing', 'variable', 'returns', '5330', 'per_return'],
            ['COMM', 'Sales Commissions', 'variable', 'commissions', '5340', 'percentage'],
            ['SUPP', 'Office Supplies', 'variable', 'supplies', '5350', 'none'],
            
            // Semi-Variable
            ['TRAV', 'Travel & Transportation', 'semi_variable', 'travel', '5400', 'none'],
            ['PROF', 'Professional Fees', 'semi_variable', 'professional_fees', '5410', 'none'],
            ['OTHER', 'Other Operating Costs', 'semi_variable', 'other', '5900', 'none'],
        ];
        
        foreach ($categories as $cat) {
            $wpdb->insert($wpdb->prefix . 'sf_cost_categories', [
                'tenant_id' => $tenant_id,
                'category_code' => $cat[0],
                'category_name' => $cat[1],
                'cost_type' => $cat[2],
                'classification' => $cat[3],
                'ledger_account_code' => $cat[4],
                'cost_driver' => $cat[5],
                'created_at' => current_time('mysql'),
            ]);
        }
    }
}
