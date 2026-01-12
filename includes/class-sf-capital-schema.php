<?php
/**
 * SystemForce ERP - Capital & Loans Schema
 * 
 * Tables for capital injections, loans, and repayment tracking.
 */

if (!defined('ABSPATH')) exit;

class SF_Capital_Schema {
    
    /**
     * Create all Capital & Loans tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. CAPITAL ACCOUNTS (Owners/Investors)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_capital_accounts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            account_ref VARCHAR(50) NOT NULL,
            
            -- Owner/Investor Info
            owner_type ENUM('individual', 'company', 'partner') DEFAULT 'individual',
            owner_name VARCHAR(255) NOT NULL,
            owner_email VARCHAR(255) DEFAULT NULL,
            owner_phone VARCHAR(50) DEFAULT NULL,
            owner_address TEXT DEFAULT NULL,
            ownership_percentage DECIMAL(5,2) DEFAULT 0.00,
            
            -- Account Totals (Running)
            total_contributed DECIMAL(15,2) DEFAULT 0.00,
            total_withdrawn DECIMAL(15,2) DEFAULT 0.00,
            current_balance DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (tenant_id, account_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_owner (tenant_id, owner_name)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. CAPITAL TRANSACTIONS (Injections & Withdrawals)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_capital_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_date DATE NOT NULL,
            
            -- Account Link
            capital_account_id BIGINT UNSIGNED NOT NULL,
            
            -- Transaction Type
            transaction_type ENUM('injection', 'withdrawal', 'dividend', 'adjustment') NOT NULL,
            
            -- Amount
            amount DECIMAL(15,2) NOT NULL,
            
            -- Details
            description VARCHAR(255) DEFAULT NULL,
            payment_method VARCHAR(50) DEFAULT NULL,
            bank_reference VARCHAR(100) DEFAULT NULL,
            
            -- For Injections
            injection_type ENUM('cash', 'equipment', 'inventory', 'other_asset') DEFAULT 'cash',
            asset_description VARCHAR(255) DEFAULT NULL,
            
            -- Running Balance
            balance_before DECIMAL(15,2) DEFAULT 0.00,
            balance_after DECIMAL(15,2) DEFAULT 0.00,
            
            -- Ledger Integration
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Profit First Integration
            allocation_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'confirmed',
            
            -- Audit
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_account (capital_account_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_type (tenant_id, transaction_type),
            CONSTRAINT fk_capital_account FOREIGN KEY (capital_account_id) 
                REFERENCES {$wpdb->prefix}sf_capital_accounts(id) ON DELETE RESTRICT
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. LOANS (Both Received & Given)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_loans (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            loan_ref VARCHAR(50) NOT NULL,
            
            -- Loan Direction
            loan_direction ENUM('received', 'given') NOT NULL DEFAULT 'received',
            
            -- Lender/Borrower Info
            counterparty_type ENUM('bank', 'individual', 'company', 'owner', 'employee') NOT NULL,
            counterparty_name VARCHAR(255) NOT NULL,
            counterparty_contact VARCHAR(255) DEFAULT NULL,
            
            -- Loan Details
            loan_type ENUM('term', 'revolving', 'overdraft', 'asset_finance', 'personal', 'other') DEFAULT 'term',
            loan_purpose VARCHAR(255) DEFAULT NULL,
            
            -- Principal
            principal_amount DECIMAL(15,2) NOT NULL,
            currency VARCHAR(3) DEFAULT 'NGN',
            
            -- Interest
            interest_type ENUM('fixed', 'variable', 'zero') DEFAULT 'fixed',
            annual_interest_rate DECIMAL(5,2) DEFAULT 0.00,
            interest_calculation ENUM('simple', 'compound', 'flat', 'reducing_balance') DEFAULT 'reducing_balance',
            compounding_frequency ENUM('monthly', 'quarterly', 'annually') DEFAULT 'monthly',
            
            -- Term
            term_months INT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            first_payment_date DATE DEFAULT NULL,
            
            -- Payment Schedule
            payment_frequency ENUM('weekly', 'bi_weekly', 'monthly', 'quarterly', 'annually', 'bullet') DEFAULT 'monthly',
            payment_day INT DEFAULT NULL,
            
            -- Calculated Totals
            total_interest DECIMAL(15,2) DEFAULT 0.00,
            total_payable DECIMAL(15,2) DEFAULT 0.00,
            monthly_payment DECIMAL(15,2) DEFAULT 0.00,
            
            -- Tracking
            principal_paid DECIMAL(15,2) DEFAULT 0.00,
            interest_paid DECIMAL(15,2) DEFAULT 0.00,
            total_paid DECIMAL(15,2) DEFAULT 0.00,
            principal_outstanding DECIMAL(15,2) DEFAULT 0.00,
            
            -- Fees
            origination_fee DECIMAL(15,2) DEFAULT 0.00,
            other_fees DECIMAL(15,2) DEFAULT 0.00,
            
            -- Collateral
            is_secured TINYINT(1) DEFAULT 0,
            collateral_description TEXT DEFAULT NULL,
            collateral_value DECIMAL(15,2) DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'active', 'paid_off', 'defaulted', 'cancelled', 'written_off') DEFAULT 'pending',
            disbursement_date DATE DEFAULT NULL,
            payoff_date DATE DEFAULT NULL,
            
            -- Ledger Integration
            ledger_account_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (tenant_id, loan_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_direction (tenant_id, loan_direction),
            KEY idx_counterparty (tenant_id, counterparty_name)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. LOAN SCHEDULE (Amortization)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_loan_schedule (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            loan_id BIGINT UNSIGNED NOT NULL,
            
            -- Payment Number
            payment_number INT NOT NULL,
            
            -- Due Date
            due_date DATE NOT NULL,
            
            -- Scheduled Amounts
            scheduled_payment DECIMAL(15,2) NOT NULL,
            principal_portion DECIMAL(15,2) NOT NULL,
            interest_portion DECIMAL(15,2) NOT NULL,
            
            -- Balance
            opening_balance DECIMAL(15,2) NOT NULL,
            closing_balance DECIMAL(15,2) NOT NULL,
            
            -- Actual Payment
            actual_payment DECIMAL(15,2) DEFAULT 0.00,
            actual_principal DECIMAL(15,2) DEFAULT 0.00,
            actual_interest DECIMAL(15,2) DEFAULT 0.00,
            payment_date DATE DEFAULT NULL,
            
            -- Late Fees
            days_overdue INT DEFAULT 0,
            late_fee DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            status ENUM('scheduled', 'partial', 'paid', 'overdue', 'waived') DEFAULT 'scheduled',
            
            -- Payment Reference
            payment_id BIGINT UNSIGNED DEFAULT NULL,
            payment_ref VARCHAR(100) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_schedule (loan_id, payment_number),
            KEY idx_tenant (tenant_id),
            KEY idx_loan (loan_id),
            KEY idx_due (tenant_id, due_date),
            KEY idx_status (tenant_id, status),
            CONSTRAINT fk_loan_schedule FOREIGN KEY (loan_id) 
                REFERENCES {$wpdb->prefix}sf_loans(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. LOAN PAYMENTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_loan_payments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            payment_ref VARCHAR(50) NOT NULL,
            loan_id BIGINT UNSIGNED NOT NULL,
            payment_date DATE NOT NULL,
            
            -- Amount
            total_amount DECIMAL(15,2) NOT NULL,
            principal_amount DECIMAL(15,2) NOT NULL,
            interest_amount DECIMAL(15,2) NOT NULL,
            late_fee_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Payment Details
            payment_method VARCHAR(50) DEFAULT NULL,
            bank_reference VARCHAR(100) DEFAULT NULL,
            
            -- Schedule Link
            schedule_ids VARCHAR(255) DEFAULT NULL,
            
            -- Balances After Payment
            principal_remaining DECIMAL(15,2) DEFAULT 0.00,
            
            -- Ledger Integration
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'confirmed', 'reversed') DEFAULT 'confirmed',
            
            -- Audit
            notes VARCHAR(255) DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_loan (loan_id),
            KEY idx_date (tenant_id, payment_date),
            CONSTRAINT fk_loan_payment FOREIGN KEY (loan_id) 
                REFERENCES {$wpdb->prefix}sf_loans(id) ON DELETE RESTRICT
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. LOAN SETTINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_loan_settings (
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
     * Initialize settings for a tenant
     */
    public static function initialize_tenant_settings($tenant_id) {
        global $wpdb;
        
        $defaults = [
            'default_interest_rate' => '15',
            'default_term_months' => '12',
            'default_payment_frequency' => 'monthly',
            'late_payment_grace_days' => '5',
            'late_fee_type' => 'percentage',
            'late_fee_amount' => '2',
            'auto_create_schedule' => '1',
            'send_payment_reminders' => '1',
            'reminder_days_before' => '3',
            'capital_requires_approval' => '0',
            'minimum_capital_injection' => '0',
        ];
        
        foreach ($defaults as $key => $value) {
            $wpdb->replace($wpdb->prefix . 'sf_loan_settings', [
                'tenant_id' => $tenant_id,
                'setting_key' => $key,
                'setting_value' => $value,
                'updated_at' => current_time('mysql'),
            ]);
        }
    }
}
