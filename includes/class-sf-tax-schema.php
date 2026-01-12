<?php
/**
 * SystemForce ERP - Taxation Module Schema
 * 
 * Tables for VAT, PAYE, WHT, CIT tracking and Nigerian tax compliance.
 */

if (!defined('ABSPATH')) exit;

class SF_Tax_Schema {
    
    /**
     * Create all Tax tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. TAX PERIODS (Monthly/Quarterly filing periods)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_tax_periods (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Period Info
            tax_type ENUM('vat', 'paye', 'wht', 'cit', 'pension', 'nhf', 'itf') NOT NULL,
            period_year INT NOT NULL,
            period_month INT DEFAULT NULL,
            period_quarter INT DEFAULT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- Amounts
            amount_calculated DECIMAL(15,2) DEFAULT 0.00,
            amount_reserved DECIMAL(15,2) DEFAULT 0.00,
            amount_paid DECIMAL(15,2) DEFAULT 0.00,
            amount_due DECIMAL(15,2) DEFAULT 0.00,
            
            -- For VAT
            output_vat DECIMAL(15,2) DEFAULT 0.00,
            input_vat DECIMAL(15,2) DEFAULT 0.00,
            net_vat DECIMAL(15,2) DEFAULT 0.00,
            
            -- Filing Info
            filing_deadline DATE DEFAULT NULL,
            filed_date DATE DEFAULT NULL,
            filing_reference VARCHAR(100) DEFAULT NULL,
            
            -- Payment Info
            payment_date DATE DEFAULT NULL,
            payment_reference VARCHAR(100) DEFAULT NULL,
            payment_method VARCHAR(50) DEFAULT NULL,
            
            -- Status
            status ENUM('open', 'calculated', 'reserved', 'filed', 'paid', 'overdue') DEFAULT 'open',
            is_locked TINYINT(1) DEFAULT 0,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, tax_type, period_year, period_month),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_deadline (tenant_id, filing_deadline)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. VAT TRANSACTIONS (Output & Input VAT)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_vat_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_date DATE NOT NULL,
            
            -- Type
            vat_type ENUM('output', 'input') NOT NULL,
            
            -- Source
            source_type VARCHAR(50) NOT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            
            -- Party
            party_name VARCHAR(255) DEFAULT NULL,
            party_tin VARCHAR(20) DEFAULT NULL,
            
            -- Amounts
            taxable_amount DECIMAL(15,2) NOT NULL,
            vat_rate DECIMAL(5,2) DEFAULT 7.50,
            vat_amount DECIMAL(15,2) NOT NULL,
            total_amount DECIMAL(15,2) NOT NULL,
            
            -- Category
            category VARCHAR(50) DEFAULT 'standard',
            is_exempt TINYINT(1) DEFAULT 0,
            is_zero_rated TINYINT(1) DEFAULT 0,
            
            -- Period Assignment
            tax_period_id BIGINT UNSIGNED DEFAULT NULL,
            period_year INT DEFAULT NULL,
            period_month INT DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'confirmed',
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_type (tenant_id, vat_type),
            KEY idx_period (tenant_id, period_year, period_month),
            KEY idx_source (source_type, source_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. PAYE RECORDS (Employee tax deductions)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_paye_records (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Period
            period_year INT NOT NULL,
            period_month INT NOT NULL,
            
            -- Employee
            employee_id BIGINT UNSIGNED DEFAULT NULL,
            employee_name VARCHAR(255) NOT NULL,
            employee_tin VARCHAR(20) DEFAULT NULL,
            
            -- Income
            gross_salary DECIMAL(15,2) NOT NULL,
            basic_salary DECIMAL(15,2) DEFAULT NULL,
            housing_allowance DECIMAL(15,2) DEFAULT 0.00,
            transport_allowance DECIMAL(15,2) DEFAULT 0.00,
            other_allowances DECIMAL(15,2) DEFAULT 0.00,
            
            -- Reliefs (Nigeria specific)
            consolidated_relief DECIMAL(15,2) DEFAULT 0.00,
            pension_contribution DECIMAL(15,2) DEFAULT 0.00,
            nhf_contribution DECIMAL(15,2) DEFAULT 0.00,
            life_insurance DECIMAL(15,2) DEFAULT 0.00,
            other_reliefs DECIMAL(15,2) DEFAULT 0.00,
            total_reliefs DECIMAL(15,2) DEFAULT 0.00,
            
            -- Taxable Income
            taxable_income DECIMAL(15,2) DEFAULT 0.00,
            
            -- Tax Calculation (Nigeria graduated rates)
            tax_band_1 DECIMAL(15,2) DEFAULT 0.00,
            tax_band_2 DECIMAL(15,2) DEFAULT 0.00,
            tax_band_3 DECIMAL(15,2) DEFAULT 0.00,
            tax_band_4 DECIMAL(15,2) DEFAULT 0.00,
            tax_band_5 DECIMAL(15,2) DEFAULT 0.00,
            tax_band_6 DECIMAL(15,2) DEFAULT 0.00,
            
            -- PAYE Amount
            paye_amount DECIMAL(15,2) NOT NULL,
            
            -- Annual Projections
            annual_gross DECIMAL(15,2) DEFAULT 0.00,
            annual_tax DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            status ENUM('calculated', 'deducted', 'remitted') DEFAULT 'calculated',
            remittance_date DATE DEFAULT NULL,
            remittance_ref VARCHAR(100) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_employee_period (tenant_id, employee_id, period_year, period_month),
            KEY idx_tenant (tenant_id),
            KEY idx_period (tenant_id, period_year, period_month)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. WHT TRANSACTIONS (Withholding Tax)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_wht_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_date DATE NOT NULL,
            
            -- Vendor/Payee
            payee_type ENUM('company', 'individual') NOT NULL,
            payee_name VARCHAR(255) NOT NULL,
            payee_tin VARCHAR(20) DEFAULT NULL,
            payee_address TEXT DEFAULT NULL,
            
            -- Transaction Type
            wht_category ENUM(
                'dividend', 'interest', 'royalty', 'rent', 'commission',
                'consultancy', 'management_fee', 'technical_fee', 'contract',
                'director_fee', 'other'
            ) NOT NULL,
            
            -- Amounts
            gross_amount DECIMAL(15,2) NOT NULL,
            wht_rate DECIMAL(5,2) NOT NULL,
            wht_amount DECIMAL(15,2) NOT NULL,
            net_amount DECIMAL(15,2) NOT NULL,
            
            -- Source Document
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            invoice_number VARCHAR(50) DEFAULT NULL,
            
            -- Period Assignment
            tax_period_id BIGINT UNSIGNED DEFAULT NULL,
            period_year INT DEFAULT NULL,
            period_month INT DEFAULT NULL,
            
            -- Credit Note (for vendor)
            credit_note_number VARCHAR(50) DEFAULT NULL,
            credit_note_date DATE DEFAULT NULL,
            credit_note_issued TINYINT(1) DEFAULT 0,
            
            -- Remittance
            status ENUM('deducted', 'remitted', 'cancelled') DEFAULT 'deducted',
            remittance_date DATE DEFAULT NULL,
            remittance_ref VARCHAR(100) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_payee (tenant_id, payee_name),
            KEY idx_period (tenant_id, period_year, period_month),
            KEY idx_category (tenant_id, wht_category)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. CIT ESTIMATES (Corporate Income Tax)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cit_estimates (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Fiscal Year
            fiscal_year INT NOT NULL,
            estimate_date DATE NOT NULL,
            
            -- Income
            gross_revenue DECIMAL(15,2) DEFAULT 0.00,
            cost_of_sales DECIMAL(15,2) DEFAULT 0.00,
            gross_profit DECIMAL(15,2) DEFAULT 0.00,
            
            -- Expenses
            operating_expenses DECIMAL(15,2) DEFAULT 0.00,
            depreciation DECIMAL(15,2) DEFAULT 0.00,
            interest_expense DECIMAL(15,2) DEFAULT 0.00,
            other_expenses DECIMAL(15,2) DEFAULT 0.00,
            
            -- Adjustments
            disallowed_expenses DECIMAL(15,2) DEFAULT 0.00,
            capital_allowances DECIMAL(15,2) DEFAULT 0.00,
            other_adjustments DECIMAL(15,2) DEFAULT 0.00,
            
            -- Taxable Profit
            profit_before_tax DECIMAL(15,2) DEFAULT 0.00,
            taxable_profit DECIMAL(15,2) DEFAULT 0.00,
            
            -- Tax Calculation (Nigeria rates)
            company_size ENUM('small', 'medium', 'large') DEFAULT 'medium',
            cit_rate DECIMAL(5,2) DEFAULT 30.00,
            cit_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Tertiary Education Tax (TET)
            tet_rate DECIMAL(5,2) DEFAULT 2.50,
            tet_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Total Tax
            total_tax DECIMAL(15,2) DEFAULT 0.00,
            
            -- Quarterly Installments
            q1_installment DECIMAL(15,2) DEFAULT 0.00,
            q2_installment DECIMAL(15,2) DEFAULT 0.00,
            q3_installment DECIMAL(15,2) DEFAULT 0.00,
            q4_installment DECIMAL(15,2) DEFAULT 0.00,
            
            -- Payments
            amount_paid DECIMAL(15,2) DEFAULT 0.00,
            amount_due DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            status ENUM('draft', 'estimated', 'filed', 'assessed', 'paid') DEFAULT 'draft',
            is_final TINYINT(1) DEFAULT 0,
            
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_year (tenant_id, fiscal_year, is_final),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. TAX PAYMENTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_tax_payments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            payment_ref VARCHAR(50) NOT NULL,
            payment_date DATE NOT NULL,
            
            -- Tax Type
            tax_type ENUM('vat', 'paye', 'wht', 'cit', 'tet', 'pension', 'nhf', 'itf') NOT NULL,
            
            -- Period
            period_id BIGINT UNSIGNED DEFAULT NULL,
            period_year INT NOT NULL,
            period_month INT DEFAULT NULL,
            period_quarter INT DEFAULT NULL,
            
            -- Amount
            amount DECIMAL(15,2) NOT NULL,
            penalty DECIMAL(15,2) DEFAULT 0.00,
            interest DECIMAL(15,2) DEFAULT 0.00,
            total_paid DECIMAL(15,2) NOT NULL,
            
            -- Payment Details
            payment_method VARCHAR(50) DEFAULT NULL,
            bank_name VARCHAR(100) DEFAULT NULL,
            bank_reference VARCHAR(100) DEFAULT NULL,
            
            -- FIRS/State Details
            tax_office VARCHAR(100) DEFAULT NULL,
            receipt_number VARCHAR(100) DEFAULT NULL,
            
            -- Profit First Integration
            profit_first_bucket VARCHAR(50) DEFAULT 'tax',
            allocation_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'confirmed', 'rejected') DEFAULT 'confirmed',
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, payment_date),
            KEY idx_type (tenant_id, tax_type),
            KEY idx_period (period_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. TAX RESERVES (Profit First Tax Bucket)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_tax_reserves (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            reserve_date DATE NOT NULL,
            
            -- Type
            tax_type ENUM('vat', 'paye', 'wht', 'cit', 'general') NOT NULL,
            
            -- Movement
            movement_type ENUM('reserve', 'release', 'payment') NOT NULL,
            
            -- Amount
            amount DECIMAL(15,2) NOT NULL,
            
            -- Running Balance
            balance_before DECIMAL(15,2) DEFAULT 0.00,
            balance_after DECIMAL(15,2) DEFAULT 0.00,
            
            -- Reference
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            
            -- Description
            description VARCHAR(255) DEFAULT NULL,
            
            -- Profit First Link
            allocation_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Lock Status
            is_locked TINYINT(1) DEFAULT 0,
            locked_until DATE DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, reserve_date),
            KEY idx_type (tenant_id, tax_type)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. TAX SETTINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_tax_settings (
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
     * Initialize tax settings for a tenant
     */
    public static function initialize_tenant_settings($tenant_id) {
        global $wpdb;
        
        $defaults = [
            // Company Info
            'company_tin' => '',
            'company_size' => 'medium',
            'tax_office' => '',
            'state_irs' => '',
            
            // VAT Settings
            'vat_rate' => '7.5',
            'vat_filing_frequency' => 'monthly',
            'vat_filing_deadline_day' => '21',
            'is_vat_registered' => '1',
            
            // PAYE Settings
            'paye_filing_frequency' => 'monthly',
            'paye_filing_deadline_day' => '10',
            'use_consolidated_relief' => '1',
            'pension_rate' => '8',
            'nhf_rate' => '2.5',
            
            // WHT Rates (Nigeria)
            'wht_rate_dividend' => '10',
            'wht_rate_interest' => '10',
            'wht_rate_royalty' => '10',
            'wht_rate_rent' => '10',
            'wht_rate_commission' => '10',
            'wht_rate_consultancy' => '10',
            'wht_rate_management_fee' => '10',
            'wht_rate_technical_fee' => '10',
            'wht_rate_contract' => '5',
            'wht_rate_director_fee' => '10',
            
            // CIT Settings
            'cit_rate_small' => '0',
            'cit_rate_medium' => '20',
            'cit_rate_large' => '30',
            'small_company_threshold' => '25000000',
            'medium_company_threshold' => '100000000',
            'tet_rate' => '2.5',
            'fiscal_year_end_month' => '12',
            
            // Tax Reserve Settings
            'auto_reserve_vat' => '1',
            'auto_reserve_paye' => '1',
            'auto_reserve_wht' => '1',
            'tax_reserve_buffer_pct' => '10',
            'tax_lock_enabled' => '1',
            'tax_lock_release_days_before' => '5',
        ];
        
        foreach ($defaults as $key => $value) {
            $wpdb->replace($wpdb->prefix . 'sf_tax_settings', [
                'tenant_id' => $tenant_id,
                'setting_key' => $key,
                'setting_value' => $value,
                'updated_at' => current_time('mysql'),
            ]);
        }
    }
}
