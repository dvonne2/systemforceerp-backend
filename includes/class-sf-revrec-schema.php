<?php
/**
 * SystemForce ERP - Revenue Recognition Schema
 * 
 * Tables for payment confirmation, revenue recognition, and revenue lifecycle tracking.
 */

if (!defined('ABSPATH')) exit;

class SF_RevRec_Schema {
    
    /**
     * Create all Revenue Recognition tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. PAYMENT CONFIRMATIONS (Bank-Verified)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_payment_confirmations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            confirmation_ref VARCHAR(50) NOT NULL,
            
            -- Payment Reference
            payment_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Confirmation Details
            confirmation_date DATE NOT NULL,
            confirmation_method ENUM('bank_match', 'manual', 'gateway_webhook', 'bank_statement', 'pos_terminal') DEFAULT 'manual',
            
            -- Bank Matching (if applicable)
            bank_transaction_id BIGINT UNSIGNED DEFAULT NULL,
            bank_statement_id BIGINT UNSIGNED DEFAULT NULL,
            bank_reference VARCHAR(100) DEFAULT NULL,
            
            -- Amounts
            payment_amount DECIMAL(15,2) NOT NULL,
            confirmed_amount DECIMAL(15,2) NOT NULL,
            variance DECIMAL(15,2) DEFAULT 0.00,
            
            -- For Partial Confirmations
            is_partial TINYINT(1) DEFAULT 0,
            remaining_unconfirmed DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            status ENUM('confirmed', 'partial', 'disputed', 'reversed') DEFAULT 'confirmed',
            
            -- Evidence
            evidence_type VARCHAR(50) DEFAULT NULL,
            evidence_reference VARCHAR(255) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            
            -- Audit
            confirmed_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (tenant_id, confirmation_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_payment (payment_id),
            KEY idx_order (order_id),
            KEY idx_date (tenant_id, confirmation_date),
            KEY idx_bank_txn (bank_transaction_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. REVENUE RECOGNITION EVENTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_revenue_recognition (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            recognition_ref VARCHAR(50) NOT NULL,
            
            -- Source
            order_id BIGINT UNSIGNED NOT NULL,
            invoice_id BIGINT UNSIGNED DEFAULT NULL,
            payment_id BIGINT UNSIGNED DEFAULT NULL,
            confirmation_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Recognition Details
            recognition_date DATE NOT NULL,
            recognition_period_year INT NOT NULL,
            recognition_period_month INT NOT NULL,
            
            -- Recognition Trigger
            recognition_trigger ENUM(
                'delivery_confirmed', 'payment_received', 'payment_confirmed',
                'return_window_expired', 'manual', 'contract_milestone'
            ) NOT NULL,
            
            -- Amounts
            gross_amount DECIMAL(15,2) NOT NULL,
            discount_amount DECIMAL(15,2) DEFAULT 0.00,
            return_reserve DECIMAL(15,2) DEFAULT 0.00,
            net_revenue DECIMAL(15,2) NOT NULL,
            
            -- COGS (for matching)
            cogs_amount DECIMAL(15,2) DEFAULT 0.00,
            gross_profit DECIMAL(15,2) DEFAULT 0.00,
            
            -- Tax
            vat_amount DECIMAL(15,2) DEFAULT 0.00,
            wht_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Channel/Product Attribution
            channel VARCHAR(50) DEFAULT NULL,
            product_id BIGINT UNSIGNED DEFAULT NULL,
            product_sku VARCHAR(50) DEFAULT NULL,
            
            -- Status
            status ENUM('recognized', 'deferred', 'reversed', 'adjusted') DEFAULT 'recognized',
            
            -- For Reversals/Adjustments
            original_recognition_id BIGINT UNSIGNED DEFAULT NULL,
            reversal_reason VARCHAR(255) DEFAULT NULL,
            
            -- Ledger Integration
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Audit
            recognized_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (tenant_id, recognition_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_order (order_id),
            KEY idx_payment (payment_id),
            KEY idx_period (tenant_id, recognition_period_year, recognition_period_month),
            KEY idx_date (tenant_id, recognition_date),
            KEY idx_channel (tenant_id, channel),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. DEFERRED REVENUE
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_deferred_revenue (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Source
            order_id BIGINT UNSIGNED NOT NULL,
            payment_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Deferral Details
            deferral_date DATE NOT NULL,
            deferral_reason ENUM(
                'pending_delivery', 'pending_confirmation', 'return_window',
                'subscription_advance', 'prepayment', 'other'
            ) NOT NULL,
            
            -- Amount
            deferred_amount DECIMAL(15,2) NOT NULL,
            recognized_amount DECIMAL(15,2) DEFAULT 0.00,
            remaining_amount DECIMAL(15,2) NOT NULL,
            
            -- Schedule (for subscriptions/advance payments)
            recognition_start_date DATE DEFAULT NULL,
            recognition_end_date DATE DEFAULT NULL,
            recognition_frequency ENUM('immediate', 'daily', 'weekly', 'monthly') DEFAULT 'immediate',
            
            -- Status
            status ENUM('active', 'partially_recognized', 'fully_recognized', 'cancelled') DEFAULT 'active',
            
            -- Resolution
            resolved_date DATE DEFAULT NULL,
            resolution_type VARCHAR(50) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_order (order_id),
            KEY idx_status (tenant_id, status),
            KEY idx_date (tenant_id, deferral_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. REVENUE RECOGNITION RULES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_revenue_rules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            rule_name VARCHAR(100) NOT NULL,
            
            -- Applicability
            applies_to ENUM('all', 'channel', 'product_category', 'payment_method', 'order_type') DEFAULT 'all',
            applies_to_value VARCHAR(100) DEFAULT NULL,
            
            -- Recognition Timing
            recognize_on ENUM(
                'order_placed', 'order_confirmed', 'order_shipped', 
                'order_delivered', 'payment_received', 'payment_confirmed',
                'return_window_expired', 'manual'
            ) DEFAULT 'payment_confirmed',
            
            -- Return Window
            return_window_days INT DEFAULT 0,
            reserve_for_returns TINYINT(1) DEFAULT 0,
            return_reserve_percentage DECIMAL(5,2) DEFAULT 0.00,
            
            -- Confirmation Required
            require_payment_confirmation TINYINT(1) DEFAULT 1,
            require_delivery_confirmation TINYINT(1) DEFAULT 1,
            
            -- Auto-Recognition
            auto_recognize TINYINT(1) DEFAULT 1,
            
            -- Priority (lower = higher priority)
            priority INT DEFAULT 100,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_active (tenant_id, is_active),
            KEY idx_priority (tenant_id, priority)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. ORDER REVENUE STATUS (Tracking Lifecycle)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_revenue_status (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            
            -- Order Info
            order_total DECIMAL(15,2) NOT NULL,
            
            -- Delivery Status
            is_delivered TINYINT(1) DEFAULT 0,
            delivered_at DATETIME DEFAULT NULL,
            delivery_confirmed_at DATETIME DEFAULT NULL,
            
            -- Payment Status
            is_paid TINYINT(1) DEFAULT 0,
            paid_at DATETIME DEFAULT NULL,
            payment_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Confirmation Status (Bank-Verified)
            is_payment_confirmed TINYINT(1) DEFAULT 0,
            payment_confirmed_at DATETIME DEFAULT NULL,
            confirmation_id BIGINT UNSIGNED DEFAULT NULL,
            confirmed_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Revenue Recognition Status
            is_revenue_recognized TINYINT(1) DEFAULT 0,
            revenue_recognized_at DATETIME DEFAULT NULL,
            recognition_id BIGINT UNSIGNED DEFAULT NULL,
            recognized_amount DECIMAL(15,2) DEFAULT 0.00,
            
            -- Return Window
            return_window_expires_at DATETIME DEFAULT NULL,
            is_return_window_expired TINYINT(1) DEFAULT 0,
            
            -- Current Stage
            current_stage ENUM(
                'order_placed', 'order_confirmed', 'order_shipped', 'order_delivered',
                'payment_received', 'payment_confirmed', 'revenue_recognized',
                'returned', 'cancelled', 'disputed'
            ) DEFAULT 'order_placed',
            
            -- Flags
            has_return TINYINT(1) DEFAULT 0,
            has_dispute TINYINT(1) DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_tenant (tenant_id),
            KEY idx_stage (tenant_id, current_stage),
            KEY idx_unconfirmed (tenant_id, is_paid, is_payment_confirmed),
            KEY idx_unrecognized (tenant_id, is_payment_confirmed, is_revenue_recognized)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. REVENUE RECOGNITION SUMMARY (Monthly)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_revenue_summary (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            period_year INT NOT NULL,
            period_month INT NOT NULL,
            
            -- Gross Revenue
            gross_revenue DECIMAL(15,2) DEFAULT 0.00,
            discounts DECIMAL(15,2) DEFAULT 0.00,
            returns DECIMAL(15,2) DEFAULT 0.00,
            net_revenue DECIMAL(15,2) DEFAULT 0.00,
            
            -- Recognition Counts
            orders_recognized INT DEFAULT 0,
            orders_deferred INT DEFAULT 0,
            orders_reversed INT DEFAULT 0,
            
            -- Deferred Revenue Movement
            deferred_opening DECIMAL(15,2) DEFAULT 0.00,
            deferred_additions DECIMAL(15,2) DEFAULT 0.00,
            deferred_recognized DECIMAL(15,2) DEFAULT 0.00,
            deferred_closing DECIMAL(15,2) DEFAULT 0.00,
            
            -- By Trigger
            recognized_on_delivery DECIMAL(15,2) DEFAULT 0.00,
            recognized_on_payment DECIMAL(15,2) DEFAULT 0.00,
            recognized_on_confirmation DECIMAL(15,2) DEFAULT 0.00,
            recognized_on_window_expiry DECIMAL(15,2) DEFAULT 0.00,
            recognized_manual DECIMAL(15,2) DEFAULT 0.00,
            
            -- By Channel
            channel_breakdown JSON DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, period_year, period_month),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize default rules for a tenant
     */
    public static function initialize_tenant_rules($tenant_id) {
        global $wpdb;
        
        // Default rule: Recognize on payment confirmation (COD standard)
        $wpdb->insert($wpdb->prefix . 'sf_revenue_rules', [
            'tenant_id' => $tenant_id,
            'rule_name' => 'COD Standard - Payment Confirmed',
            'applies_to' => 'all',
            'recognize_on' => 'payment_confirmed',
            'return_window_days' => 7,
            'reserve_for_returns' => 0,
            'return_reserve_percentage' => 0,
            'require_payment_confirmation' => 1,
            'require_delivery_confirmation' => 1,
            'auto_recognize' => 1,
            'priority' => 100,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
        
        // Alternative rule: Recognize after return window
        $wpdb->insert($wpdb->prefix . 'sf_revenue_rules', [
            'tenant_id' => $tenant_id,
            'rule_name' => 'Conservative - After Return Window',
            'applies_to' => 'all',
            'recognize_on' => 'return_window_expired',
            'return_window_days' => 7,
            'reserve_for_returns' => 1,
            'return_reserve_percentage' => 5.00,
            'require_payment_confirmation' => 1,
            'require_delivery_confirmation' => 1,
            'auto_recognize' => 1,
            'priority' => 200,
            'is_active' => 0,  // Not active by default
            'created_at' => current_time('mysql'),
        ]);
    }
}
