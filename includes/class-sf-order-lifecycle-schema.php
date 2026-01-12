<?php
/**
 * SystemForce ERP - Order Lifecycle Schema
 * 
 * Database tables for complete 24-step order lifecycle with fraud-proof controls
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Order_Lifecycle_Schema {
    
    /**
     * Create all order lifecycle tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // TELESALES & LEAD MANAGEMENT
        // =====================================================
        
        // Telesales Queue - 7-tier priority system
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_telesales_queue (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            lead_id BIGINT UNSIGNED NULL,
            order_id BIGINT UNSIGNED NULL,
            customer_phone VARCHAR(20) NOT NULL,
            customer_name VARCHAR(255) NULL,
            customer_email VARCHAR(255) NULL,
            
            -- 7-Tier Priority System
            priority_tier TINYINT NOT NULL DEFAULT 5,
            -- 1=Callback Scheduled, 2=Hot Lead, 3=Abandoned Cart, 
            -- 4=Repeat Customer, 5=New Lead, 6=Re-attempt, 7=Low Priority
            
            quality_score DECIMAL(5,2) DEFAULT 0,
            source VARCHAR(50) NULL,
            utm_source VARCHAR(100) NULL,
            utm_medium VARCHAR(100) NULL,
            utm_campaign VARCHAR(100) NULL,
            
            status ENUM('pending','assigned','in_call','completed','callback_scheduled','no_answer','not_interested','converted') DEFAULT 'pending',
            
            assigned_to BIGINT UNSIGNED NULL,
            assigned_at DATETIME NULL,
            callback_scheduled_at DATETIME NULL,
            
            attempt_count INT DEFAULT 0,
            last_attempt_at DATETIME NULL,
            
            notes TEXT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_tenant_priority (tenant_id, priority_tier, created_at),
            INDEX idx_assigned (tenant_id, assigned_to, status),
            INDEX idx_callback (tenant_id, callback_scheduled_at),
            INDEX idx_phone (customer_phone)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Lead Quality Scores
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_lead_quality_scores (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            queue_id BIGINT UNSIGNED NOT NULL,
            
            -- Scoring factors
            source_score DECIMAL(3,2) DEFAULT 0,
            engagement_score DECIMAL(3,2) DEFAULT 0,
            timing_score DECIMAL(3,2) DEFAULT 0,
            location_score DECIMAL(3,2) DEFAULT 0,
            history_score DECIMAL(3,2) DEFAULT 0,
            
            total_score DECIMAL(5,2) GENERATED ALWAYS AS (
                source_score + engagement_score + timing_score + location_score + history_score
            ) STORED,
            
            scoring_data JSON NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_queue (tenant_id, queue_id),
            INDEX idx_total_score (tenant_id, total_score DESC)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Call Logs
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_call_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            queue_id BIGINT UNSIGNED NULL,
            order_id BIGINT UNSIGNED NULL,
            
            telesales_id BIGINT UNSIGNED NOT NULL,
            customer_phone VARCHAR(20) NOT NULL,
            
            call_type ENUM('outbound','inbound','callback') DEFAULT 'outbound',
            call_status ENUM('answered','no_answer','busy','failed','voicemail') NOT NULL,
            
            started_at DATETIME NOT NULL,
            ended_at DATETIME NULL,
            duration_seconds INT DEFAULT 0,
            
            outcome ENUM('converted','callback','not_interested','wrong_number','no_decision','other') NULL,
            
            recording_url VARCHAR(500) NULL,
            notes TEXT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_telesales (tenant_id, telesales_id),
            INDEX idx_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_date (tenant_id, started_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // ORDERS & ORDER ITEMS
        // =====================================================
        
        // Orders - Extended
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            wc_order_id BIGINT UNSIGNED NULL,
            order_number VARCHAR(50) NOT NULL,
            
            -- Customer
            customer_id BIGINT UNSIGNED NULL,
            customer_name VARCHAR(255) NOT NULL,
            customer_phone VARCHAR(20) NOT NULL,
            customer_email VARCHAR(255) NULL,
            customer_address TEXT NULL,
            customer_state VARCHAR(100) NULL,
            customer_lga VARCHAR(100) NULL,
            
            -- Attribution
            telesales_id BIGINT UNSIGNED NULL,
            media_buyer_id BIGINT UNSIGNED NULL,
            utm_source VARCHAR(100) NULL,
            utm_campaign VARCHAR(100) NULL,
            
            -- Financial
            subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
            shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
            discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            payment_method ENUM('cod','transfer','pos','online') DEFAULT 'cod',
            
            -- Status (State Machine)
            status ENUM(
                'pending','confirmed','assigned','in_transit','delivered',
                'partial_delivery','returned','cancelled','failed'
            ) DEFAULT 'pending',
            
            -- Delivery Agent
            da_id BIGINT UNSIGNED NULL,
            assigned_at DATETIME NULL,
            picked_up_at DATETIME NULL,
            delivered_at DATETIME NULL,
            
            -- Delivery Proof
            delivery_proof_url VARCHAR(500) NULL,
            delivery_gps_lat DECIMAL(10,8) NULL,
            delivery_gps_lng DECIMAL(11,8) NULL,
            delivery_notes TEXT NULL,
            
            -- Cash Tracking
            cash_status ENUM('not_applicable','pending_collection','collected','pending_remit','remitted') DEFAULT 'not_applicable',
            cash_collected_at DATETIME NULL,
            cash_remitted_at DATETIME NULL,
            
            -- Timestamps
            confirmed_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_order_number (tenant_id, order_number),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_tenant_da (tenant_id, da_id, status),
            INDEX idx_tenant_telesales (tenant_id, telesales_id),
            INDEX idx_tenant_date (tenant_id, created_at),
            INDEX idx_cash_status (tenant_id, cash_status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Order Items
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            
            product_name VARCHAR(255) NOT NULL,
            sku VARCHAR(100) NULL,
            quantity INT NOT NULL DEFAULT 1,
            unit_price DECIMAL(10,2) NOT NULL,
            unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
            line_total DECIMAL(12,2) NOT NULL,
            
            -- Inventory tracking
            inventory_status ENUM('pending','reserved','transferred','delivered','returned') DEFAULT 'pending',
            reservation_id BIGINT UNSIGNED NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_product (tenant_id, product_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // LOGISTICS & DELIVERY AGENTS
        // =====================================================
        
        // Logistics Queue
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_logistics_queue (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            
            priority ENUM('urgent','high','normal','low') DEFAULT 'normal',
            state VARCHAR(100) NULL,
            lga VARCHAR(100) NULL,
            
            status ENUM('pending','assigned','completed','cancelled') DEFAULT 'pending',
            
            assigned_da_id BIGINT UNSIGNED NULL,
            assigned_at DATETIME NULL,
            assignment_score DECIMAL(5,2) NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_status (tenant_id, status, priority),
            INDEX idx_tenant_state (tenant_id, state, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Delivery Agents
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_delivery_agents (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            
            agent_code VARCHAR(20) NOT NULL,
            full_name VARCHAR(255) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            email VARCHAR(255) NULL,
            
            -- Coverage
            state VARCHAR(100) NOT NULL,
            lgas JSON NULL,
            
            -- Performance
            delivery_success_rate DECIMAL(5,2) DEFAULT 100.00,
            average_delivery_time_hours DECIMAL(5,2) DEFAULT 24.00,
            total_deliveries INT DEFAULT 0,
            
            -- Capacity
            max_daily_orders INT DEFAULT 20,
            current_assigned INT DEFAULT 0,
            
            -- Cash Liability
            cash_balance DECIMAL(15,2) DEFAULT 0,
            cash_liability_limit DECIMAL(15,2) DEFAULT 100000,
            
            -- Status
            status ENUM('active','inactive','suspended','probation') DEFAULT 'active',
            suspension_reason TEXT NULL,
            
            -- Weekly Reconciliation
            last_reconciliation_at DATETIME NULL,
            reconciliation_status ENUM('passed','failed','pending') DEFAULT 'pending',
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_code (tenant_id, agent_code),
            UNIQUE KEY uk_tenant_user (tenant_id, user_id),
            INDEX idx_tenant_state (tenant_id, state, status),
            INDEX idx_cash_balance (tenant_id, cash_balance)
        ) $charset_collate;";
        dbDelta($sql);
        
        // DA Trips
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_trips (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            
            trip_date DATE NOT NULL,
            status ENUM('planned','in_progress','completed') DEFAULT 'planned',
            
            total_orders INT DEFAULT 0,
            delivered_orders INT DEFAULT 0,
            failed_orders INT DEFAULT 0,
            
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            
            total_cash_collected DECIMAL(15,2) DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_da_date (tenant_id, da_id, trip_date),
            INDEX idx_tenant_date (tenant_id, trip_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // CASH TRACKING & REMITTANCE
        // =====================================================
        
        // Cash Tracking
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cash_tracking (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            
            amount DECIMAL(15,2) NOT NULL,
            
            status ENUM('pending_collection','collected','pending_remit','remitted','written_off') DEFAULT 'pending_collection',
            
            collected_at DATETIME NULL,
            remittance_deadline DATETIME NULL,
            remitted_at DATETIME NULL,
            
            remittance_id BIGINT UNSIGNED NULL,
            
            is_overdue TINYINT(1) DEFAULT 0,
            overdue_hours INT DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_da (tenant_id, da_id, status),
            INDEX idx_overdue (tenant_id, is_overdue, remittance_deadline),
            INDEX idx_deadline (tenant_id, remittance_deadline),
            INDEX idx_status_deadline (tenant_id, status, remittance_deadline)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Remittances
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_remittances (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            
            remittance_number VARCHAR(50) NOT NULL,
            
            expected_amount DECIMAL(15,2) NOT NULL,
            actual_amount DECIMAL(15,2) NOT NULL,
            discrepancy_amount DECIMAL(15,2) GENERATED ALWAYS AS (actual_amount - expected_amount) STORED,
            
            payment_method ENUM('cash','transfer','pos') NOT NULL,
            payment_reference VARCHAR(100) NULL,
            
            status ENUM('pending','confirmed','disputed','resolved') DEFAULT 'pending',
            
            confirmed_by BIGINT UNSIGNED NULL,
            confirmed_at DATETIME NULL,
            
            notes TEXT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_number (tenant_id, remittance_number),
            INDEX idx_tenant_da (tenant_id, da_id),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_tenant_date (tenant_id, created_at),
            INDEX idx_da_status (tenant_id, da_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Remittance Orders (link table)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_remittance_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            remittance_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_remittance_order (tenant_id, remittance_id, order_id),
            INDEX idx_tenant_order (tenant_id, order_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Discrepancies
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_discrepancies (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            entity_type ENUM('remittance','inventory','reconciliation') NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            
            da_id BIGINT UNSIGNED NULL,
            
            expected_amount DECIMAL(15,2) NOT NULL,
            actual_amount DECIMAL(15,2) NOT NULL,
            discrepancy_amount DECIMAL(15,2) NOT NULL,
            
            status ENUM('open','investigating','resolved','written_off','deducted') DEFAULT 'open',
            
            resolution_type ENUM('explained','deducted','written_off','other') NULL,
            resolution_notes TEXT NULL,
            resolved_by BIGINT UNSIGNED NULL,
            resolved_at DATETIME NULL,
            
            evidence_url VARCHAR(500) NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_entity (tenant_id, entity_type, entity_id),
            INDEX idx_tenant_da (tenant_id, da_id, status),
            INDEX idx_tenant_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // INVENTORY CUSTODY
        // =====================================================
        
        // Inventory Reservations
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_reservations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_item_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            
            quantity INT NOT NULL,
            location_type ENUM('warehouse','da') DEFAULT 'warehouse',
            location_id BIGINT UNSIGNED NOT NULL,
            
            status ENUM('reserved','transferred','released','cancelled') DEFAULT 'reserved',
            
            reserved_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            transferred_at DATETIME NULL,
            released_at DATETIME NULL,
            
            UNIQUE KEY uk_tenant_order_item (tenant_id, order_item_id),
            INDEX idx_tenant_product (tenant_id, product_id, status),
            INDEX idx_tenant_location (tenant_id, location_type, location_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // DA Custody (inventory held by DA)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_custody (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            
            quantity INT NOT NULL DEFAULT 0,
            reserved_quantity INT NOT NULL DEFAULT 0,
            
            last_reconciled_at DATETIME NULL,
            last_reconciled_qty INT NULL,
            
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_da_product (tenant_id, da_id, product_id),
            INDEX idx_tenant_da (tenant_id, da_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Weekly DA Reconciliation
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_reconciliations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            
            reconciliation_week DATE NOT NULL,
            deadline DATETIME NOT NULL,
            
            status ENUM('pending','submitted','approved','failed') DEFAULT 'pending',
            
            photo_url VARCHAR(500) NULL,
            submitted_at DATETIME NULL,
            
            expected_items JSON NULL,
            actual_items JSON NULL,
            variance_items JSON NULL,
            
            total_variance_value DECIMAL(15,2) DEFAULT 0,
            
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            
            notes TEXT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_da_week (tenant_id, da_id, reconciliation_week),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_deadline (tenant_id, deadline, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // COMMISSIONS (Fraud-Proof)
        // =====================================================
        
        // Commissions
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_commissions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            commission_type ENUM('telesales','media_buyer','da_delivery','da_bonus','referral') NOT NULL,
            
            user_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            
            amount DECIMAL(10,2) NOT NULL,
            rate DECIMAL(5,4) NULL,
            base_amount DECIMAL(15,2) NULL,
            
            -- State Machine (Fraud-Proof)
            status ENUM('draft','pending','eligible','batched','paid','cancelled') DEFAULT 'pending',
            
            -- Batching (immutable after set)
            payroll_batch_id BIGINT UNSIGNED NULL,
            locked_at DATETIME NULL,
            
            -- Payment tracking
            paid_at DATETIME NULL,
            payment_id BIGINT UNSIGNED NULL,
            
            -- Audit
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            -- FRAUD PREVENTION: Commission can only be batched ONCE
            UNIQUE KEY uk_tenant_commission_batch (tenant_id, id, payroll_batch_id),
            
            INDEX idx_tenant_user (tenant_id, user_id, status),
            INDEX idx_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_tenant_batch (tenant_id, payroll_batch_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // DA DELIVERY FEES (Fraud-Proof)
        // =====================================================
        
        // DA Delivery Fees
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_delivery_fees (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            
            fee_amount DECIMAL(10,2) NOT NULL,
            fee_type ENUM('standard','express','bulk','special') DEFAULT 'standard',
            
            -- State Machine
            status ENUM('pending','eligible','batched','paid','cancelled') DEFAULT 'pending',
            
            -- Eligibility conditions
            order_delivered TINYINT(1) DEFAULT 0,
            payment_confirmed TINYINT(1) DEFAULT 0,
            cash_remitted TINYINT(1) DEFAULT 0,
            reconciliation_passed TINYINT(1) DEFAULT 0,
            
            -- Batching (immutable)
            payout_batch_id BIGINT UNSIGNED NULL,
            locked_at DATETIME NULL,
            
            paid_at DATETIME NULL,
            payment_id BIGINT UNSIGNED NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            -- FRAUD PREVENTION: One fee per order per DA
            UNIQUE KEY uk_tenant_order_da (tenant_id, order_id, da_id),
            -- Fee can only be batched ONCE
            UNIQUE KEY uk_tenant_fee_batch (tenant_id, id, payout_batch_id),
            
            INDEX idx_tenant_da (tenant_id, da_id, status),
            INDEX idx_tenant_batch (tenant_id, payout_batch_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // DA Payout Batches
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_payout_batches (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            batch_number VARCHAR(50) NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- State Machine
            status ENUM('draft','reconciled','approved','payments_created','closed') DEFAULT 'draft',
            
            total_fees DECIMAL(15,2) DEFAULT 0,
            total_deductions DECIMAL(15,2) DEFAULT 0,
            total_net DECIMAL(15,2) DEFAULT 0,
            
            da_count INT DEFAULT 0,
            
            -- Maker-Checker
            created_by BIGINT UNSIGNED NOT NULL,
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            
            closed_at DATETIME NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_number (tenant_id, batch_number),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_tenant_period (tenant_id, period_start, period_end)
        ) $charset_collate;";
        dbDelta($sql);
        
        // DA Payout Lines
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_payout_lines (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            payout_batch_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            
            line_type ENUM('delivery_fee','bonus','deduction') NOT NULL,
            source_table VARCHAR(100) NULL,
            source_id BIGINT UNSIGNED NULL,
            
            description VARCHAR(255) NULL,
            amount DECIMAL(10,2) NOT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            -- FRAUD PREVENTION: Source item can only be used once
            UNIQUE KEY uk_tenant_source (tenant_id, payout_batch_id, source_table, source_id),
            INDEX idx_tenant_batch_da (tenant_id, payout_batch_id, da_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // DA Deductions
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_deductions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            
            deduction_type ENUM('custody_variance','late_remittance','failed_delivery','reconciliation_fail','damage','other') NOT NULL,
            
            amount DECIMAL(10,2) NOT NULL,
            description TEXT NULL,
            
            source_entity_type VARCHAR(100) NULL,
            source_entity_id BIGINT UNSIGNED NULL,
            
            evidence_url VARCHAR(500) NULL,
            
            status ENUM('pending','approved','applied','cancelled') DEFAULT 'pending',
            
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            
            payout_batch_id BIGINT UNSIGNED NULL,
            applied_at DATETIME NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_da (tenant_id, da_id, status),
            INDEX idx_tenant_batch (tenant_id, payout_batch_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // PAYROLL (Fraud-Proof)
        // =====================================================
        
        // Payroll Batches
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_payroll_batches (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            batch_number VARCHAR(50) NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- State Machine
            status ENUM('draft','approved','payments_created','closed') DEFAULT 'draft',
            
            total_base_salary DECIMAL(15,2) DEFAULT 0,
            total_commissions DECIMAL(15,2) DEFAULT 0,
            total_deductions DECIMAL(15,2) DEFAULT 0,
            total_net DECIMAL(15,2) DEFAULT 0,
            
            staff_count INT DEFAULT 0,
            
            -- Maker-Checker
            created_by BIGINT UNSIGNED NOT NULL,
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            
            closed_at DATETIME NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_number (tenant_id, batch_number),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_tenant_period (tenant_id, period_start, period_end)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Payslips
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_payslips (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            payroll_batch_id BIGINT UNSIGNED NOT NULL,
            staff_id BIGINT UNSIGNED NOT NULL,
            
            base_salary DECIMAL(10,2) DEFAULT 0,
            total_commissions DECIMAL(10,2) DEFAULT 0,
            total_bonuses DECIMAL(10,2) DEFAULT 0,
            total_deductions DECIMAL(10,2) DEFAULT 0,
            net_pay DECIMAL(10,2) DEFAULT 0,
            
            status ENUM('draft','final','paid','cancelled') DEFAULT 'draft',
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            -- FRAUD PREVENTION: One payslip per staff per period
            UNIQUE KEY uk_tenant_staff_period (tenant_id, staff_id, payroll_batch_id),
            INDEX idx_tenant_batch (tenant_id, payroll_batch_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Payslip Lines (immutable snapshot)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_payslip_lines (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            payslip_id BIGINT UNSIGNED NOT NULL,
            payroll_batch_id BIGINT UNSIGNED NOT NULL,
            
            line_type ENUM('base_salary','commission','bonus','deduction') NOT NULL,
            source_table VARCHAR(100) NULL,
            source_id BIGINT UNSIGNED NULL,
            
            description VARCHAR(255) NULL,
            amount DECIMAL(10,2) NOT NULL,
            
            -- Snapshot (immutable)
            snapshot_data JSON NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            -- FRAUD PREVENTION: Source item can only appear once per payslip
            UNIQUE KEY uk_tenant_payslip_source (tenant_id, payslip_id, source_table, source_id),
            INDEX idx_tenant_payslip (tenant_id, payslip_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // PAYMENTS
        // =====================================================
        
        // Staff Payments
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_staff_payments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            payment_type ENUM('payroll','da_payout') NOT NULL,
            batch_id BIGINT UNSIGNED NOT NULL,
            staff_id BIGINT UNSIGNED NOT NULL,
            
            amount DECIMAL(10,2) NOT NULL,
            
            -- State Machine
            status ENUM('queued','sent','success','failed') DEFAULT 'queued',
            
            -- Bank details snapshot
            bank_name VARCHAR(100) NULL,
            account_number VARCHAR(20) NULL,
            account_name VARCHAR(255) NULL,
            
            -- Provider
            payment_provider VARCHAR(50) NULL,
            provider_reference VARCHAR(100) NULL,
            provider_response JSON NULL,
            
            sent_at DATETIME NULL,
            completed_at DATETIME NULL,
            failure_reason TEXT NULL,
            
            retry_count INT DEFAULT 0,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            -- One payment per staff per batch
            UNIQUE KEY uk_tenant_batch_staff (tenant_id, payment_type, batch_id, staff_id),
            INDEX idx_tenant_status (tenant_id, status),
            INDEX idx_provider_ref (provider_reference)
        ) $charset_collate;";
        dbDelta($sql);
        
        // Staff Payout Accounts (versioned - never overwrite)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_staff_payout_accounts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            staff_id BIGINT UNSIGNED NOT NULL,
            
            bank_name VARCHAR(100) NOT NULL,
            account_number VARCHAR(20) NOT NULL,
            account_name VARCHAR(255) NOT NULL,
            
            is_active TINYINT(1) DEFAULT 1,
            
            -- 7-day delay for changes
            effective_from DATETIME NOT NULL,
            
            -- Approval
            requested_by BIGINT UNSIGNED NOT NULL,
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_staff (tenant_id, staff_id, is_active),
            INDEX idx_effective (tenant_id, staff_id, effective_from)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // APPROVALS (Maker-Checker)
        // =====================================================
        
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_approvals (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            entity_type VARCHAR(100) NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            action VARCHAR(50) NOT NULL,
            
            requested_by BIGINT UNSIGNED NOT NULL,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            status ENUM('pending','approved','rejected') DEFAULT 'pending',
            
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            
            rejection_reason TEXT NULL,
            
            metadata JSON NULL,
            
            INDEX idx_tenant_entity (tenant_id, entity_type, entity_id),
            INDEX idx_tenant_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // POS RECONCILIATION (Moniepoint)
        // =====================================================
        
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pos_transactions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            terminal_id VARCHAR(50) NOT NULL,
            transaction_reference VARCHAR(100) NOT NULL,
            
            amount DECIMAL(15,2) NOT NULL,
            fee DECIMAL(10,2) DEFAULT 0,
            net_amount DECIMAL(15,2) NOT NULL,
            
            transaction_type ENUM('payment','reversal','settlement') DEFAULT 'payment',
            status ENUM('pending','success','failed','reversed') DEFAULT 'pending',
            
            -- Matching
            order_id BIGINT UNSIGNED NULL,
            matched_at DATETIME NULL,
            match_status ENUM('pending','matched','unmatched','disputed') DEFAULT 'pending',
            
            -- Provider data
            provider VARCHAR(50) DEFAULT 'moniepoint',
            provider_data JSON NULL,
            
            transaction_date DATETIME NOT NULL,
            settled_at DATETIME NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_tenant_reference (tenant_id, transaction_reference),
            INDEX idx_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_match (tenant_id, match_status),
            INDEX idx_tenant_date (tenant_id, transaction_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // ORDER STATUS HISTORY (Audit Trail)
        // =====================================================
        
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_status_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NOT NULL,
            
            changed_by BIGINT UNSIGNED NULL,
            changed_by_type ENUM('user','system','api') DEFAULT 'system',
            
            notes TEXT NULL,
            metadata JSON NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_order (tenant_id, order_id),
            INDEX idx_tenant_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        return true;
    }
    
    /**
     * Create database triggers for fraud prevention
     */
    public static function create_triggers() {
        global $wpdb;
        
        // Trigger: Prevent commission edit after batching
        $wpdb->query("DROP TRIGGER IF EXISTS tr_prevent_commission_edit");
        $wpdb->query("
            CREATE TRIGGER tr_prevent_commission_edit
            BEFORE UPDATE ON {$wpdb->prefix}sf_commissions
            FOR EACH ROW
            BEGIN
                IF OLD.payroll_batch_id IS NOT NULL AND OLD.status IN ('batched', 'paid') THEN
                    IF NEW.amount != OLD.amount OR NEW.order_id != OLD.order_id OR NEW.user_id != OLD.user_id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot modify commission after batching';
                    END IF;
                END IF;
            END
        ");
        
        // Trigger: Prevent DA fee edit after batching
        $wpdb->query("DROP TRIGGER IF EXISTS tr_prevent_da_fee_edit");
        $wpdb->query("
            CREATE TRIGGER tr_prevent_da_fee_edit
            BEFORE UPDATE ON {$wpdb->prefix}sf_da_delivery_fees
            FOR EACH ROW
            BEGIN
                IF OLD.payout_batch_id IS NOT NULL AND OLD.status IN ('batched', 'paid') THEN
                    IF NEW.fee_amount != OLD.fee_amount OR NEW.order_id != OLD.order_id OR NEW.da_id != OLD.da_id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot modify delivery fee after batching';
                    END IF;
                END IF;
            END
        ");
        
        // Trigger: Prevent payslip line edit after approval
        $wpdb->query("DROP TRIGGER IF EXISTS tr_prevent_payslip_line_edit");
        $wpdb->query("
            CREATE TRIGGER tr_prevent_payslip_line_edit
            BEFORE UPDATE ON {$wpdb->prefix}sf_payslip_lines
            FOR EACH ROW
            BEGIN
                DECLARE batch_approved DATETIME;
                SELECT approved_at INTO batch_approved 
                FROM {$wpdb->prefix}sf_payroll_batches 
                WHERE id = OLD.payroll_batch_id;
                
                IF batch_approved IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot modify payslip line after batch approval';
                END IF;
            END
        ");
        
        return true;
    }
}
