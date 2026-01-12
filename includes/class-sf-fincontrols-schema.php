<?php
/**
 * SystemForce ERP - Financial Controls Schema
 * 
 * Tables for period locking, bank reconciliation, variance alerts, and transaction controls.
 */

if (!defined('ABSPATH')) exit;

class SF_FinControls_Schema {
    
    /**
     * Create all Financial Controls tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. LOCKED PERIODS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_locked_periods (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Period Definition
            period_type ENUM('month', 'quarter', 'year', 'custom') DEFAULT 'month',
            period_year INT NOT NULL,
            period_month INT DEFAULT NULL,
            period_quarter INT DEFAULT NULL,
            
            -- Custom Date Range
            start_date DATE DEFAULT NULL,
            end_date DATE DEFAULT NULL,
            
            -- Lock Details
            locked_at DATETIME NOT NULL,
            locked_by BIGINT UNSIGNED NOT NULL,
            lock_reason VARCHAR(255) DEFAULT NULL,
            
            -- Unlock (if ever unlocked)
            is_locked TINYINT(1) DEFAULT 1,
            unlocked_at DATETIME DEFAULT NULL,
            unlocked_by BIGINT UNSIGNED DEFAULT NULL,
            unlock_reason VARCHAR(255) DEFAULT NULL,
            
            -- Approval (optional multi-level)
            requires_approval TINYINT(1) DEFAULT 0,
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, period_type, period_year, period_month, period_quarter),
            KEY idx_tenant (tenant_id),
            KEY idx_dates (tenant_id, start_date, end_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. BANK STATEMENTS (Imported)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bank_statements (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Bank Account
            bank_account_id BIGINT UNSIGNED DEFAULT NULL,
            bank_name VARCHAR(100) DEFAULT NULL,
            account_number VARCHAR(50) DEFAULT NULL,
            
            -- Statement Period
            statement_date DATE NOT NULL,
            period_start DATE DEFAULT NULL,
            period_end DATE DEFAULT NULL,
            
            -- Balances
            opening_balance DECIMAL(15,2) DEFAULT 0.00,
            closing_balance DECIMAL(15,2) DEFAULT 0.00,
            
            -- Import Info
            import_source ENUM('manual', 'csv', 'ofx', 'api') DEFAULT 'manual',
            file_name VARCHAR(255) DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'in_progress', 'reconciled', 'discrepancy') DEFAULT 'pending',
            transaction_count INT DEFAULT 0,
            matched_count INT DEFAULT 0,
            unmatched_count INT DEFAULT 0,
            
            -- Reconciliation
            reconciled_at DATETIME DEFAULT NULL,
            reconciled_by BIGINT UNSIGNED DEFAULT NULL,
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, statement_date),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. BANK TRANSACTIONS (From Statements)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bank_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            statement_id BIGINT UNSIGNED NOT NULL,
            
            -- Transaction Details
            transaction_date DATE NOT NULL,
            value_date DATE DEFAULT NULL,
            reference VARCHAR(100) DEFAULT NULL,
            description VARCHAR(500) DEFAULT NULL,
            
            -- Amount
            debit DECIMAL(15,2) DEFAULT 0.00,
            credit DECIMAL(15,2) DEFAULT 0.00,
            balance DECIMAL(15,2) DEFAULT NULL,
            
            -- Matching
            match_status ENUM('unmatched', 'matched', 'partial', 'manual', 'excluded') DEFAULT 'unmatched',
            matched_type VARCHAR(50) DEFAULT NULL,
            matched_id BIGINT UNSIGNED DEFAULT NULL,
            matched_ref VARCHAR(100) DEFAULT NULL,
            match_confidence DECIMAL(5,2) DEFAULT NULL,
            
            -- For Payments
            payment_id BIGINT UNSIGNED DEFAULT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Manual Override
            manually_matched TINYINT(1) DEFAULT 0,
            matched_by BIGINT UNSIGNED DEFAULT NULL,
            matched_at DATETIME DEFAULT NULL,
            match_notes VARCHAR(255) DEFAULT NULL,
            
            -- Exclusion
            is_excluded TINYINT(1) DEFAULT 0,
            exclusion_reason VARCHAR(255) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_statement (statement_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_status (tenant_id, match_status),
            KEY idx_reference (tenant_id, reference)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. VARIANCE RULES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_variance_rules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            rule_name VARCHAR(100) NOT NULL,
            
            -- What to Monitor
            metric_type ENUM(
                'revenue', 'cogs', 'gross_margin', 'operating_cost', 'net_profit',
                'cash_balance', 'inventory_value', 'receivables', 'payables',
                'order_count', 'average_order_value', 'return_rate', 'da_remittance',
                'custom'
            ) NOT NULL,
            custom_metric VARCHAR(100) DEFAULT NULL,
            
            -- Comparison
            comparison_type ENUM('budget', 'previous_period', 'same_period_last_year', 'target', 'threshold') DEFAULT 'budget',
            comparison_value DECIMAL(15,2) DEFAULT NULL,
            
            -- Thresholds
            variance_type ENUM('percentage', 'absolute') DEFAULT 'percentage',
            warning_threshold DECIMAL(10,2) DEFAULT 10.00,
            critical_threshold DECIMAL(10,2) DEFAULT 25.00,
            
            -- Direction
            alert_on ENUM('over', 'under', 'both') DEFAULT 'both',
            
            -- Frequency
            check_frequency ENUM('daily', 'weekly', 'monthly') DEFAULT 'daily',
            last_checked DATETIME DEFAULT NULL,
            
            -- Notifications
            notify_email TINYINT(1) DEFAULT 1,
            notify_dashboard TINYINT(1) DEFAULT 1,
            notification_emails TEXT DEFAULT NULL,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_metric (tenant_id, metric_type),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. VARIANCE ALERTS (Generated)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_variance_alerts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            rule_id BIGINT UNSIGNED NOT NULL,
            
            -- Alert Details
            alert_date DATE NOT NULL,
            alert_level ENUM('info', 'warning', 'critical') NOT NULL,
            
            -- Values
            expected_value DECIMAL(15,2) NOT NULL,
            actual_value DECIMAL(15,2) NOT NULL,
            variance_amount DECIMAL(15,2) NOT NULL,
            variance_percentage DECIMAL(10,2) NOT NULL,
            
            -- Context
            metric_type VARCHAR(50) NOT NULL,
            period_description VARCHAR(100) DEFAULT NULL,
            
            -- Message
            alert_message TEXT DEFAULT NULL,
            
            -- Status
            status ENUM('new', 'acknowledged', 'resolved', 'dismissed') DEFAULT 'new',
            acknowledged_by BIGINT UNSIGNED DEFAULT NULL,
            acknowledged_at DATETIME DEFAULT NULL,
            resolution_notes TEXT DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_rule (rule_id),
            KEY idx_date (tenant_id, alert_date),
            KEY idx_status (tenant_id, status),
            KEY idx_level (tenant_id, alert_level)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. TRANSACTION DATE CONTROLS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_date_controls (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Control Settings
            prevent_backdating TINYINT(1) DEFAULT 1,
            max_backdate_days INT DEFAULT 0,
            prevent_future_dating TINYINT(1) DEFAULT 1,
            max_future_days INT DEFAULT 0,
            
            -- Exceptions
            allow_backdate_with_approval TINYINT(1) DEFAULT 1,
            backdate_approvers TEXT DEFAULT NULL,
            
            -- Affected Transaction Types
            applies_to_journals TINYINT(1) DEFAULT 1,
            applies_to_invoices TINYINT(1) DEFAULT 1,
            applies_to_payments TINYINT(1) DEFAULT 1,
            applies_to_inventory TINYINT(1) DEFAULT 1,
            applies_to_orders TINYINT(1) DEFAULT 0,
            
            -- Audit
            log_violations TINYINT(1) DEFAULT 1,
            notify_on_violation TINYINT(1) DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. BACKDATE REQUESTS (Approval Workflow)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_backdate_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Request Details
            transaction_type VARCHAR(50) NOT NULL,
            requested_date DATE NOT NULL,
            current_date DATE NOT NULL,
            days_back INT NOT NULL,
            
            -- Reason
            reason TEXT NOT NULL,
            
            -- Transaction Data (JSON)
            transaction_data JSON DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'approved', 'rejected', 'expired') DEFAULT 'pending',
            
            -- Workflow
            requested_by BIGINT UNSIGNED NOT NULL,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            reviewed_by BIGINT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            review_notes TEXT DEFAULT NULL,
            
            -- If Approved - Created Transaction
            created_transaction_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Expiry
            expires_at DATETIME DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_requester (requested_by)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. CONTROL VIOLATIONS LOG
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_control_violations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Violation Type
            violation_type ENUM(
                'backdate_attempt', 'future_date_attempt', 'locked_period_attempt',
                'unauthorized_unlock', 'variance_threshold', 'reconciliation_mismatch',
                'duplicate_payment', 'amount_threshold', 'other'
            ) NOT NULL,
            
            -- Details
            violation_date DATETIME NOT NULL,
            attempted_action VARCHAR(100) NOT NULL,
            transaction_type VARCHAR(50) DEFAULT NULL,
            attempted_date DATE DEFAULT NULL,
            
            -- Context
            details JSON DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            
            -- User
            user_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Resolution
            was_blocked TINYINT(1) DEFAULT 1,
            override_granted TINYINT(1) DEFAULT 0,
            override_by BIGINT UNSIGNED DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, violation_type),
            KEY idx_date (tenant_id, violation_date),
            KEY idx_user (user_id)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize settings for a tenant
     */
    public static function initialize_tenant_settings($tenant_id) {
        global $wpdb;
        
        // Create default date controls
        $wpdb->replace($wpdb->prefix . 'sf_date_controls', [
            'tenant_id' => $tenant_id,
            'prevent_backdating' => 1,
            'max_backdate_days' => 0,
            'prevent_future_dating' => 1,
            'max_future_days' => 0,
            'allow_backdate_with_approval' => 1,
            'applies_to_journals' => 1,
            'applies_to_invoices' => 1,
            'applies_to_payments' => 1,
            'applies_to_inventory' => 1,
            'applies_to_orders' => 0,
            'log_violations' => 1,
            'updated_at' => current_time('mysql'),
        ]);
        
        // Create default variance rules
        $default_rules = [
            ['Revenue vs Budget', 'revenue', 'budget', 'percentage', 10, 25, 'under'],
            ['COGS Alert', 'cogs', 'budget', 'percentage', 10, 20, 'over'],
            ['Cash Balance Low', 'cash_balance', 'threshold', 'absolute', 500000, 100000, 'under'],
            ['DA Remittance Delay', 'da_remittance', 'threshold', 'percentage', 15, 30, 'over'],
            ['Return Rate High', 'return_rate', 'threshold', 'percentage', 10, 20, 'over'],
        ];
        
        foreach ($default_rules as $rule) {
            $wpdb->insert($wpdb->prefix . 'sf_variance_rules', [
                'tenant_id' => $tenant_id,
                'rule_name' => $rule[0],
                'metric_type' => $rule[1],
                'comparison_type' => $rule[2],
                'variance_type' => $rule[3],
                'warning_threshold' => $rule[4],
                'critical_threshold' => $rule[5],
                'alert_on' => $rule[6],
                'check_frequency' => 'daily',
                'is_active' => 1,
                'created_at' => current_time('mysql'),
            ]);
        }
    }
}
