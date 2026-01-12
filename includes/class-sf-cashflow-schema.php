<?php
/**
 * SystemForce ERP - Cash Flow Statement Schema
 * 
 * Tables for cash flow tracking, runway analysis, and COD-specific metrics.
 */

if (!defined('ABSPATH')) exit;

class SF_CashFlow_Schema {
    
    /**
     * Create all Cash Flow tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. CASH FLOW SNAPSHOTS (Saved cash flow statements)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cashflow_snapshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_name VARCHAR(100) NOT NULL,
            
            -- Period
            period_type ENUM('daily', 'weekly', 'monthly', 'quarterly', 'yearly', 'custom') NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- Opening/Closing Cash
            opening_cash DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            closing_cash DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            net_change DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            
            -- Operating Activities
            cash_from_sales DECIMAL(15,2) DEFAULT 0.00,
            cash_from_collections DECIMAL(15,2) DEFAULT 0.00,
            cash_paid_to_suppliers DECIMAL(15,2) DEFAULT 0.00,
            cash_paid_to_das DECIMAL(15,2) DEFAULT 0.00,
            cash_paid_to_employees DECIMAL(15,2) DEFAULT 0.00,
            cash_paid_for_rent DECIMAL(15,2) DEFAULT 0.00,
            cash_paid_for_marketing DECIMAL(15,2) DEFAULT 0.00,
            cash_paid_for_operations DECIMAL(15,2) DEFAULT 0.00,
            other_operating_inflows DECIMAL(15,2) DEFAULT 0.00,
            other_operating_outflows DECIMAL(15,2) DEFAULT 0.00,
            net_operating_cashflow DECIMAL(15,2) DEFAULT 0.00,
            
            -- Investing Activities
            purchase_of_equipment DECIMAL(15,2) DEFAULT 0.00,
            sale_of_equipment DECIMAL(15,2) DEFAULT 0.00,
            purchase_of_inventory DECIMAL(15,2) DEFAULT 0.00,
            other_investing_inflows DECIMAL(15,2) DEFAULT 0.00,
            other_investing_outflows DECIMAL(15,2) DEFAULT 0.00,
            net_investing_cashflow DECIMAL(15,2) DEFAULT 0.00,
            
            -- Financing Activities
            owner_contributions DECIMAL(15,2) DEFAULT 0.00,
            owner_withdrawals DECIMAL(15,2) DEFAULT 0.00,
            loan_proceeds DECIMAL(15,2) DEFAULT 0.00,
            loan_repayments DECIMAL(15,2) DEFAULT 0.00,
            other_financing_inflows DECIMAL(15,2) DEFAULT 0.00,
            other_financing_outflows DECIMAL(15,2) DEFAULT 0.00,
            net_financing_cashflow DECIMAL(15,2) DEFAULT 0.00,
            
            -- COD-Specific Metrics
            cod_collected DECIMAL(15,2) DEFAULT 0.00,
            cod_pending DECIMAL(15,2) DEFAULT 0.00,
            da_cash_held DECIMAL(15,2) DEFAULT 0.00,
            cash_in_transit DECIMAL(15,2) DEFAULT 0.00,
            collection_rate DECIMAL(5,2) DEFAULT 0.00,
            avg_collection_days DECIMAL(5,2) DEFAULT 0.00,
            
            -- Runway & Burn Rate
            monthly_burn_rate DECIMAL(15,2) DEFAULT 0.00,
            weekly_burn_rate DECIMAL(15,2) DEFAULT 0.00,
            daily_burn_rate DECIMAL(15,2) DEFAULT 0.00,
            runway_days INT DEFAULT 0,
            runway_weeks INT DEFAULT 0,
            runway_months DECIMAL(5,2) DEFAULT 0.00,
            
            -- Cash Gap Analysis
            order_to_cash_days DECIMAL(5,2) DEFAULT 0.00,
            cash_gap_amount DECIMAL(15,2) DEFAULT 0.00,
            working_capital DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            status ENUM('draft', 'final') DEFAULT 'draft',
            is_locked TINYINT(1) DEFAULT 0,
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, period_type, period_start, period_end),
            KEY idx_tenant (tenant_id),
            KEY idx_dates (tenant_id, period_start, period_end)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. DAILY CASH POSITION (Detailed daily tracking)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cash_position (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            position_date DATE NOT NULL,
            
            -- Cash Balances
            opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            closing_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            
            -- Inflows
            cod_collections DECIMAL(15,2) DEFAULT 0.00,
            bank_deposits DECIMAL(15,2) DEFAULT 0.00,
            transfer_in DECIMAL(15,2) DEFAULT 0.00,
            other_inflows DECIMAL(15,2) DEFAULT 0.00,
            total_inflows DECIMAL(15,2) DEFAULT 0.00,
            
            -- Outflows
            supplier_payments DECIMAL(15,2) DEFAULT 0.00,
            da_payments DECIMAL(15,2) DEFAULT 0.00,
            staff_payments DECIMAL(15,2) DEFAULT 0.00,
            marketing_spend DECIMAL(15,2) DEFAULT 0.00,
            rent_utilities DECIMAL(15,2) DEFAULT 0.00,
            other_outflows DECIMAL(15,2) DEFAULT 0.00,
            total_outflows DECIMAL(15,2) DEFAULT 0.00,
            
            -- Net
            net_change DECIMAL(15,2) DEFAULT 0.00,
            
            -- COD Metrics
            orders_delivered INT DEFAULT 0,
            orders_returned INT DEFAULT 0,
            cod_value_delivered DECIMAL(15,2) DEFAULT 0.00,
            cod_value_collected DECIMAL(15,2) DEFAULT 0.00,
            collection_rate DECIMAL(5,2) DEFAULT 0.00,
            
            -- DA Cash
            da_cash_received DECIMAL(15,2) DEFAULT 0.00,
            da_cash_outstanding DECIMAL(15,2) DEFAULT 0.00,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_date (tenant_id, position_date),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. CASH TRANSACTIONS (All cash movements)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cash_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_date DATE NOT NULL,
            transaction_time DATETIME NOT NULL,
            
            -- Classification
            flow_type ENUM('operating', 'investing', 'financing') NOT NULL,
            category VARCHAR(50) NOT NULL,
            subcategory VARCHAR(50) DEFAULT NULL,
            
            -- Direction
            direction ENUM('inflow', 'outflow') NOT NULL,
            
            -- Amount
            amount DECIMAL(15,2) NOT NULL,
            
            -- Source/Destination
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            
            -- Bank/Account
            bank_account_id BIGINT UNSIGNED DEFAULT NULL,
            payment_method VARCHAR(50) DEFAULT NULL,
            
            -- Description
            description TEXT DEFAULT NULL,
            
            -- Ledger Link
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'confirmed',
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_flow (tenant_id, flow_type),
            KEY idx_category (tenant_id, category),
            KEY idx_source (source_type, source_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. BURN RATE HISTORY
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_burn_rate_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            calculation_date DATE NOT NULL,
            
            -- Period
            period_type ENUM('daily', 'weekly', 'monthly') NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- Cash Position
            starting_cash DECIMAL(15,2) NOT NULL,
            ending_cash DECIMAL(15,2) NOT NULL,
            
            -- Burn Rate
            gross_burn DECIMAL(15,2) NOT NULL,
            net_burn DECIMAL(15,2) NOT NULL,
            
            -- Revenue
            revenue_collected DECIMAL(15,2) DEFAULT 0.00,
            
            -- Runway
            runway_at_gross_burn INT DEFAULT NULL,
            runway_at_net_burn INT DEFAULT NULL,
            
            -- Flags
            is_profitable TINYINT(1) DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, calculation_date),
            KEY idx_period (tenant_id, period_type)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. COD COLLECTION TRACKING
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cod_collections (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            collection_date DATE NOT NULL,
            
            -- Order Reference
            order_id BIGINT UNSIGNED NOT NULL,
            order_number VARCHAR(50) NOT NULL,
            order_date DATE NOT NULL,
            delivery_date DATE DEFAULT NULL,
            
            -- DA
            da_id BIGINT UNSIGNED DEFAULT NULL,
            da_name VARCHAR(255) DEFAULT NULL,
            
            -- Amounts
            order_amount DECIMAL(15,2) NOT NULL,
            collected_amount DECIMAL(15,2) NOT NULL,
            da_fee DECIMAL(15,2) DEFAULT 0.00,
            net_collected DECIMAL(15,2) DEFAULT 0.00,
            
            -- Timing
            days_to_collect INT DEFAULT 0,
            
            -- Status
            remittance_status ENUM('pending', 'received', 'deposited') DEFAULT 'pending',
            remittance_date DATE DEFAULT NULL,
            deposit_date DATE DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, collection_date),
            KEY idx_order (order_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_status (tenant_id, remittance_status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. CASH FORECASTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cash_forecasts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            forecast_name VARCHAR(100) NOT NULL,
            created_date DATE NOT NULL,
            
            -- Period
            forecast_start DATE NOT NULL,
            forecast_end DATE NOT NULL,
            forecast_days INT NOT NULL,
            
            -- Starting Position
            starting_cash DECIMAL(15,2) NOT NULL,
            
            -- Projected Inflows
            projected_revenue DECIMAL(15,2) DEFAULT 0.00,
            projected_collections DECIMAL(15,2) DEFAULT 0.00,
            other_projected_inflows DECIMAL(15,2) DEFAULT 0.00,
            
            -- Projected Outflows
            projected_cogs DECIMAL(15,2) DEFAULT 0.00,
            projected_da_fees DECIMAL(15,2) DEFAULT 0.00,
            projected_marketing DECIMAL(15,2) DEFAULT 0.00,
            projected_payroll DECIMAL(15,2) DEFAULT 0.00,
            projected_rent DECIMAL(15,2) DEFAULT 0.00,
            projected_other DECIMAL(15,2) DEFAULT 0.00,
            
            -- Projections
            projected_ending_cash DECIMAL(15,2) DEFAULT 0.00,
            projected_minimum_cash DECIMAL(15,2) DEFAULT 0.00,
            projected_shortfall DECIMAL(15,2) DEFAULT 0.00,
            
            -- Assumptions
            assumptions JSON DEFAULT NULL,
            
            -- Status
            status ENUM('draft', 'active', 'archived') DEFAULT 'draft',
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_dates (tenant_id, forecast_start, forecast_end),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. CASH FLOW SETTINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cashflow_settings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            setting_key VARCHAR(100) NOT NULL,
            setting_value TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_key (tenant_id, setting_key),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize cash flow settings for a tenant
     */
    public static function initialize_tenant_settings($tenant_id) {
        global $wpdb;
        
        $defaults = [
            'target_collection_days' => '3',
            'minimum_cash_reserve' => '500000',
            'target_runway_months' => '3',
            'cod_collection_target_rate' => '95',
            'da_remittance_sla_hours' => '24',
            'burn_rate_calculation_period' => '30',
            'cash_account_ids' => json_encode([]),
            'operating_expense_categories' => json_encode([
                'supplier_payments', 'da_payments', 'staff_payments', 
                'marketing_spend', 'rent_utilities', 'office_supplies',
                'bank_charges', 'professional_fees'
            ]),
        ];
        
        foreach ($defaults as $key => $value) {
            $wpdb->replace($wpdb->prefix . 'sf_cashflow_settings', [
                'tenant_id' => $tenant_id,
                'setting_key' => $key,
                'setting_value' => $value,
                'updated_at' => current_time('mysql'),
            ]);
        }
    }
}
