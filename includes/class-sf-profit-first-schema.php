<?php
/**
 * SystemForce ERP - Profit First Database Schema
 * 
 * Tables for the Profit First financial management system.
 * Implements virtual accounts, allocations, and spend controls.
 */

if (!defined('ABSPATH')) exit;

class SF_ProfitFirst_Schema {
    
    /**
     * Create all Profit First tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. PROFIT FIRST ACCOUNTS (Virtual Buckets)
        // =====================================================
        // Each tenant has virtual accounts for money allocation
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_accounts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            account_code VARCHAR(50) NOT NULL,
            account_name VARCHAR(100) NOT NULL,
            account_type ENUM('income', 'profit', 'owner_pay', 'opex', 'tax', 'marketing', 'growth', 'inventory', 'custom') NOT NULL,
            description TEXT DEFAULT NULL,
            current_balance DECIMAL(15,2) DEFAULT 0.00,
            total_allocated DECIMAL(15,2) DEFAULT 0.00,
            total_spent DECIMAL(15,2) DEFAULT 0.00,
            is_locked TINYINT(1) DEFAULT 0,
            lock_reason VARCHAR(255) DEFAULT NULL,
            color VARCHAR(20) DEFAULT '#6366f1',
            icon VARCHAR(50) DEFAULT 'wallet',
            display_order INT DEFAULT 0,
            is_system TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_code (tenant_id, account_code),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, account_type),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. ALLOCATION RULES (How revenue is split)
        // =====================================================
        // Defines percentage allocation for each account
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_allocation_rules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            rule_name VARCHAR(100) NOT NULL,
            description TEXT DEFAULT NULL,
            is_default TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            effective_from DATE DEFAULT NULL,
            effective_to DATE DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_default (tenant_id, is_default),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. ALLOCATION PERCENTAGES (Per rule, per account)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_allocation_percentages (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            rule_id BIGINT UNSIGNED NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            min_percentage DECIMAL(5,2) DEFAULT NULL,
            max_percentage DECIMAL(5,2) DEFAULT NULL,
            is_locked TINYINT(1) DEFAULT 0,
            priority INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_rule_account (rule_id, account_id),
            KEY idx_tenant (tenant_id),
            KEY idx_rule (rule_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. PROFIT FIRST TRANSACTIONS (Ledger)
        // =====================================================
        // Every money movement is recorded here
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_type ENUM('allocation', 'spend', 'transfer', 'adjustment', 'refund', 'reversal') NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            direction ENUM('credit', 'debit') NOT NULL,
            balance_before DECIMAL(15,2) NOT NULL,
            balance_after DECIMAL(15,2) NOT NULL,
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            destination_account_id BIGINT UNSIGNED DEFAULT NULL,
            description TEXT DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (transaction_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_account (tenant_id, account_id),
            KEY idx_type (tenant_id, transaction_type),
            KEY idx_source (source_type, source_id),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. ALLOCATION BATCHES (Group transactions by payment)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_allocation_batches (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            batch_ref VARCHAR(50) NOT NULL,
            source_type ENUM('order', 'refund', 'manual', 'import', 'adjustment') NOT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            gross_amount DECIMAL(15,2) NOT NULL,
            net_amount DECIMAL(15,2) NOT NULL,
            rule_id BIGINT UNSIGNED DEFAULT NULL,
            status ENUM('pending', 'processed', 'failed', 'reversed') DEFAULT 'pending',
            processed_at DATETIME DEFAULT NULL,
            error_message TEXT DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_batch_ref (batch_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_source (source_type, source_id),
            KEY idx_status (tenant_id, status),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. SPEND REQUESTS (Bucket-Gated Spending)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_spend_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            request_ref VARCHAR(50) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            category VARCHAR(100) DEFAULT NULL,
            vendor VARCHAR(255) DEFAULT NULL,
            description TEXT NOT NULL,
            urgency ENUM('low', 'medium', 'high', 'critical') DEFAULT 'medium',
            status ENUM('draft', 'pending', 'approved', 'rejected', 'paid', 'cancelled') DEFAULT 'draft',
            requested_by BIGINT UNSIGNED NOT NULL,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            reviewed_by BIGINT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            review_notes TEXT DEFAULT NULL,
            paid_by BIGINT UNSIGNED DEFAULT NULL,
            paid_at DATETIME DEFAULT NULL,
            payment_method VARCHAR(50) DEFAULT NULL,
            payment_reference VARCHAR(100) DEFAULT NULL,
            receipt_url VARCHAR(500) DEFAULT NULL,
            transaction_id BIGINT UNSIGNED DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (request_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_account (tenant_id, account_id),
            KEY idx_status (tenant_id, status),
            KEY idx_requester (tenant_id, requested_by),
            KEY idx_date (tenant_id, requested_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. SPEND LIMITS (Zero-Temptation Controls)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_spend_limits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            account_id BIGINT UNSIGNED DEFAULT NULL,
            limit_type ENUM('daily', 'weekly', 'monthly', 'per_transaction', 'category') NOT NULL,
            category VARCHAR(100) DEFAULT NULL,
            max_amount DECIMAL(15,2) NOT NULL,
            current_spent DECIMAL(15,2) DEFAULT 0.00,
            period_start DATE DEFAULT NULL,
            period_end DATE DEFAULT NULL,
            requires_approval_above DECIMAL(15,2) DEFAULT NULL,
            approval_role VARCHAR(50) DEFAULT NULL,
            is_active TINYINT(1) DEFAULT 1,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_account (tenant_id, account_id),
            KEY idx_type (tenant_id, limit_type),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. ACCOUNT TRANSFER RULES (What can transfer where)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_transfer_rules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            from_account_id BIGINT UNSIGNED NOT NULL,
            to_account_id BIGINT UNSIGNED NOT NULL,
            is_allowed TINYINT(1) DEFAULT 1,
            requires_approval TINYINT(1) DEFAULT 0,
            approval_role VARCHAR(50) DEFAULT NULL,
            max_transfer_amount DECIMAL(15,2) DEFAULT NULL,
            max_transfer_percentage DECIMAL(5,2) DEFAULT NULL,
            cooldown_days INT DEFAULT 0,
            reason_required TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_from_to (tenant_id, from_account_id, to_account_id),
            KEY idx_tenant (tenant_id),
            KEY idx_from (tenant_id, from_account_id),
            KEY idx_to (tenant_id, to_account_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 9. DAILY SNAPSHOTS (For trending & graphs)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_daily_snapshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            snapshot_date DATE NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            opening_balance DECIMAL(15,2) NOT NULL,
            total_credits DECIMAL(15,2) DEFAULT 0.00,
            total_debits DECIMAL(15,2) DEFAULT 0.00,
            closing_balance DECIMAL(15,2) NOT NULL,
            transaction_count INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_date_account (tenant_id, snapshot_date, account_id),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, snapshot_date),
            KEY idx_account (tenant_id, account_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 10. WEEKLY SUMMARIES (For weekly reports)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_weekly_summaries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            week_start DATE NOT NULL,
            week_end DATE NOT NULL,
            year_week VARCHAR(10) NOT NULL,
            total_revenue DECIMAL(15,2) DEFAULT 0.00,
            total_allocated DECIMAL(15,2) DEFAULT 0.00,
            total_spent DECIMAL(15,2) DEFAULT 0.00,
            account_balances JSON DEFAULT NULL,
            allocation_breakdown JSON DEFAULT NULL,
            spend_breakdown JSON DEFAULT NULL,
            top_expenses JSON DEFAULT NULL,
            alerts JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_week (tenant_id, year_week),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, week_start)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 11. ALLOCATION AUDIT LOG (Compliance & Debugging)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_audit_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            action VARCHAR(100) NOT NULL,
            entity_type VARCHAR(50) NOT NULL,
            entity_id BIGINT UNSIGNED DEFAULT NULL,
            old_values JSON DEFAULT NULL,
            new_values JSON DEFAULT NULL,
            reason TEXT DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_action (tenant_id, action),
            KEY idx_entity (entity_type, entity_id),
            KEY idx_user (tenant_id, user_id),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 12. PROFIT FIRST SETTINGS (Per tenant config)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pf_settings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            setting_key VARCHAR(100) NOT NULL,
            setting_value LONGTEXT DEFAULT NULL,
            setting_type ENUM('string', 'number', 'boolean', 'json', 'date') DEFAULT 'string',
            is_locked TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_key (tenant_id, setting_key),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize default accounts for a new tenant
     */
    public static function initialize_tenant_accounts($tenant_id) {
        global $wpdb;
        
        $default_accounts = [
            [
                'account_code' => 'INCOME',
                'account_name' => 'Income',
                'account_type' => 'income',
                'description' => 'All revenue flows through here first',
                'color' => '#22c55e',
                'icon' => 'trending-up',
                'display_order' => 1,
                'is_system' => 1,
                'is_locked' => 1,
            ],
            [
                'account_code' => 'PROFIT',
                'account_name' => 'Profit',
                'account_type' => 'profit',
                'description' => 'Your reward for running a profitable business. Do not touch!',
                'color' => '#eab308',
                'icon' => 'trophy',
                'display_order' => 2,
                'is_system' => 1,
                'is_locked' => 1,
                'lock_reason' => 'Profit is sacred. Only withdraw quarterly.',
            ],
            [
                'account_code' => 'OWNER_PAY',
                'account_name' => 'Owner Pay',
                'account_type' => 'owner_pay',
                'description' => 'Your salary as the business owner',
                'color' => '#8b5cf6',
                'icon' => 'user',
                'display_order' => 3,
                'is_system' => 1,
            ],
            [
                'account_code' => 'TAX',
                'account_name' => 'Tax Reserve',
                'account_type' => 'tax',
                'description' => 'Set aside for VAT, PAYE, and corporate tax',
                'color' => '#ef4444',
                'icon' => 'landmark',
                'display_order' => 4,
                'is_system' => 1,
                'is_locked' => 1,
                'lock_reason' => 'Tax money belongs to the government. Do not touch.',
            ],
            [
                'account_code' => 'OPEX',
                'account_name' => 'Operating Expenses',
                'account_type' => 'opex',
                'description' => 'Day-to-day business expenses: rent, utilities, salaries, etc.',
                'color' => '#3b82f6',
                'icon' => 'building',
                'display_order' => 5,
                'is_system' => 1,
            ],
            [
                'account_code' => 'MARKETING',
                'account_name' => 'Marketing & Ads',
                'account_type' => 'marketing',
                'description' => 'Advertising, promotions, and customer acquisition',
                'color' => '#ec4899',
                'icon' => 'megaphone',
                'display_order' => 6,
                'is_system' => 1,
            ],
            [
                'account_code' => 'GROWTH',
                'account_name' => 'Growth & Investment',
                'account_type' => 'growth',
                'description' => 'Equipment, expansion, new products',
                'color' => '#14b8a6',
                'icon' => 'rocket',
                'display_order' => 7,
                'is_system' => 1,
            ],
            [
                'account_code' => 'INVENTORY',
                'account_name' => 'Inventory',
                'account_type' => 'inventory',
                'description' => 'Stock purchases and product sourcing',
                'color' => '#f97316',
                'icon' => 'package',
                'display_order' => 8,
                'is_system' => 1,
            ],
        ];
        
        foreach ($default_accounts as $account) {
            $account['tenant_id'] = $tenant_id;
            $account['created_at'] = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'sf_pf_accounts', $account);
        }
        
        // Create default allocation rule
        $wpdb->insert($wpdb->prefix . 'sf_pf_allocation_rules', [
            'tenant_id' => $tenant_id,
            'rule_name' => 'Standard Allocation',
            'description' => 'Default Profit First allocation based on business stage',
            'is_default' => 1,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
        
        $rule_id = $wpdb->insert_id;
        
        // Default percentages (Startup phase)
        $default_percentages = [
            'PROFIT' => 5.00,
            'OWNER_PAY' => 15.00,
            'TAX' => 10.00,
            'OPEX' => 40.00,
            'MARKETING' => 15.00,
            'GROWTH' => 5.00,
            'INVENTORY' => 10.00,
        ];
        
        foreach ($default_percentages as $code => $percentage) {
            $account = $wpdb->get_row($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sf_pf_accounts WHERE tenant_id = %d AND account_code = %s",
                $tenant_id, $code
            ));
            
            if ($account) {
                // Set locked status for Profit and Tax
                $is_locked = in_array($code, ['PROFIT', 'TAX']) ? 1 : 0;
                
                $wpdb->insert($wpdb->prefix . 'sf_pf_allocation_percentages', [
                    'tenant_id' => $tenant_id,
                    'rule_id' => $rule_id,
                    'account_id' => $account->id,
                    'percentage' => $percentage,
                    'min_percentage' => $code === 'PROFIT' ? 1.00 : null,
                    'is_locked' => $is_locked,
                    'priority' => $code === 'TAX' ? 1 : ($code === 'PROFIT' ? 2 : 10),
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
        
        // Create default transfer rules (Zero-Temptation Controls)
        self::create_default_transfer_rules($tenant_id);
        
        // Initialize default settings
        self::initialize_default_settings($tenant_id);
        
        return true;
    }
    
    /**
     * Create default transfer rules (Zero-Temptation)
     */
    private static function create_default_transfer_rules($tenant_id) {
        global $wpdb;
        
        // Get account IDs
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT id, account_code FROM {$wpdb->prefix}sf_pf_accounts WHERE tenant_id = %d",
            $tenant_id
        ), OBJECT_K);
        
        // Build lookup by code
        $by_code = [];
        foreach ($accounts as $acc) {
            $by_code[$acc->account_code] = $acc->id;
        }
        
        // Define blocked transfers (Zero-Temptation)
        $blocked_transfers = [
            // Cannot take from Profit
            ['PROFIT', 'OPEX', false, true],
            ['PROFIT', 'MARKETING', false, true],
            ['PROFIT', 'INVENTORY', false, true],
            // Cannot take from Tax
            ['TAX', 'OPEX', false, true],
            ['TAX', 'MARKETING', false, true],
            ['TAX', 'OWNER_PAY', false, true],
            ['TAX', 'PROFIT', false, true],
            ['TAX', 'GROWTH', false, true],
            ['TAX', 'INVENTORY', false, true],
            // Marketing cannot raid other buckets
            ['OPEX', 'MARKETING', true, true],
            ['GROWTH', 'MARKETING', true, true],
            // OPEX cannot raid growth
            ['GROWTH', 'OPEX', true, true],
        ];
        
        foreach ($blocked_transfers as $rule) {
            if (isset($by_code[$rule[0]]) && isset($by_code[$rule[1]])) {
                $wpdb->insert($wpdb->prefix . 'sf_pf_transfer_rules', [
                    'tenant_id' => $tenant_id,
                    'from_account_id' => $by_code[$rule[0]],
                    'to_account_id' => $by_code[$rule[1]],
                    'is_allowed' => $rule[2] ? 1 : 0,
                    'requires_approval' => $rule[3] ? 1 : 0,
                    'approval_role' => 'sf_ceo',
                    'reason_required' => 1,
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
    }
    
    /**
     * Initialize default Profit First settings
     */
    private static function initialize_default_settings($tenant_id) {
        global $wpdb;
        
        $defaults = [
            ['auto_allocate_on_payment', '1', 'boolean'],
            ['allocation_trigger', 'payment_confirmed', 'string'],
            ['profit_withdrawal_frequency', 'quarterly', 'string'],
            ['owner_pay_frequency', 'monthly', 'string'],
            ['tax_remittance_frequency', 'monthly', 'string'],
            ['require_approval_above', '100000', 'number'],
            ['default_approval_role', 'sf_ceo', 'string'],
            ['send_weekly_summary', '1', 'boolean'],
            ['send_daily_alerts', '1', 'boolean'],
            ['low_balance_threshold', '10000', 'number'],
            ['enable_spend_limits', '1', 'boolean'],
            ['enable_transfer_restrictions', '1', 'boolean'],
            ['fiscal_year_start', '01-01', 'string'],
        ];
        
        foreach ($defaults as $setting) {
            $wpdb->insert($wpdb->prefix . 'sf_pf_settings', [
                'tenant_id' => $tenant_id,
                'setting_key' => $setting[0],
                'setting_value' => $setting[1],
                'setting_type' => $setting[2],
                'created_at' => current_time('mysql'),
            ]);
        }
    }
}
