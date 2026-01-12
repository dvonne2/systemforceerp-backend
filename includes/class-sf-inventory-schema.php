<?php
/**
 * SystemForce ERP - Phase 1 COD Decentralized Inventory Schema
 * 
 * Hard Production Gate: All tables required for inventory truth + control
 * 
 * Tables Created:
 * - sf_warehouses (Warehouse topology - CENTRAL/DA)
 * - sf_skus (Base inventory unit)
 * - sf_bundles (Bundle definitions)
 * - sf_bundle_components (SKU composition of bundles)
 * - sf_inventory_movements (Append-only ledger - SOURCE OF TRUTH)
 * - sf_inventory_movement_lines (SKU-level movement details)
 * - sf_inventory_balances (Derived state per warehouse/SKU/state)
 * - sf_order_sku_lines (Immutable exploded SKUs per order)
 * - sf_cod_receivables (COD cash expectations)
 * - sf_bank_transactions (Bank credits)
 * - sf_bank_matches (Order-to-bank matching)
 * - sf_bank_match_orders (Many-to-many for bulk settlements)
 * - sf_da_daily_reconciliation (DA snapshots)
 * - sf_da_limits (Control limits per DA)
 * - sf_pricing_plans (Bundle pricing rules)
 * - sf_pricing_plan_skus (Eligible SKUs per plan)
 * - sf_pricing_rules (Price computation rules)
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Inventory_Schema {
    
    /**
     * Inventory States - Backend enforced, no UI-only states
     */
    const STATE_AVAILABLE = 'AVAILABLE';
    const STATE_BUFFER = 'BUFFER';
    const STATE_CROSS_DOCK = 'CROSS_DOCK';
    const STATE_DELIVERED_PENDING = 'DELIVERED_PENDING_REMITTANCE';
    const STATE_RETURNS = 'RETURNS';
    const STATE_DAMAGED = 'DAMAGED';
    
    /**
     * Warehouse Types
     */
    const WAREHOUSE_CENTRAL = 'CENTRAL';
    const WAREHOUSE_DA = 'DA';
    
    /**
     * Movement Types - Only allowed movements
     */
    const MOVEMENT_CENTRAL_TO_DA = 'CENTRAL_TO_DA_ISSUE';
    const MOVEMENT_DA_TO_CENTRAL = 'DA_TO_CENTRAL_RETURN';
    const MOVEMENT_DELIVERY = 'DELIVERY_TO_CUSTOMER';
    const MOVEMENT_BANK_DEDUCTION = 'BANK_CONFIRMED_DEDUCTION';
    const MOVEMENT_CENTRAL_ADJUSTMENT = 'CENTRAL_ADJUSTMENT';
    const MOVEMENT_DAMAGE_WRITE_OFF = 'DAMAGE_WRITE_OFF';
    
    /**
     * Valid state transitions (state machine)
     */
    public static function get_valid_transitions() {
        return [
            self::STATE_AVAILABLE => [self::STATE_BUFFER, self::STATE_CROSS_DOCK],
            self::STATE_BUFFER => [self::STATE_AVAILABLE, self::STATE_CROSS_DOCK, self::STATE_DELIVERED_PENDING],
            self::STATE_CROSS_DOCK => [self::STATE_AVAILABLE, self::STATE_BUFFER, self::STATE_DELIVERED_PENDING],
            self::STATE_DELIVERED_PENDING => [self::STATE_RETURNS], // Can only go to returns (failed delivery) or be deducted (bank confirm)
            self::STATE_RETURNS => [self::STATE_AVAILABLE, self::STATE_DAMAGED], // Central inspection determines outcome
            self::STATE_DAMAGED => [], // Terminal state - only admin can write off
        ];
    }
    
    /**
     * Create all Phase 1 inventory tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. WAREHOUSES TABLE (Topology foundation)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_warehouses (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(50) NOT NULL,
            name VARCHAR(255) NOT NULL,
            warehouse_type ENUM('CENTRAL', 'DA') NOT NULL,
            da_id BIGINT UNSIGNED DEFAULT NULL,
            address TEXT DEFAULT NULL,
            city VARCHAR(100) DEFAULT NULL,
            state VARCHAR(100) DEFAULT NULL,
            contact_name VARCHAR(255) DEFAULT NULL,
            contact_phone VARCHAR(20) DEFAULT NULL,
            status ENUM('ACTIVE', 'INACTIVE') DEFAULT 'ACTIVE',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_code (tenant_id, code),
            UNIQUE KEY idx_tenant_da (tenant_id, da_id),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, warehouse_type),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. SKUS TABLE (Lowest unit of inventory)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_skus (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(100) NOT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT DEFAULT NULL,
            category VARCHAR(100) DEFAULT NULL,
            uom VARCHAR(20) DEFAULT 'UNIT',
            cost_price DECIMAL(12,2) DEFAULT 0,
            selling_price DECIMAL(12,2) DEFAULT 0,
            weight_kg DECIMAL(8,3) DEFAULT NULL,
            dimensions_cm VARCHAR(50) DEFAULT NULL,
            barcode VARCHAR(100) DEFAULT NULL,
            image_url VARCHAR(500) DEFAULT NULL,
            is_premium TINYINT(1) DEFAULT 0,
            premium_surcharge DECIMAL(12,2) DEFAULT 0,
            reorder_level INT DEFAULT 10,
            status ENUM('ACTIVE', 'INACTIVE', 'DISCONTINUED') DEFAULT 'ACTIVE',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_code (tenant_id, code),
            KEY idx_tenant (tenant_id),
            KEY idx_category (tenant_id, category),
            KEY idx_status (tenant_id, status),
            KEY idx_barcode (tenant_id, barcode)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. BUNDLES TABLE (Product bundles/packages)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bundles (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(100) NOT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT DEFAULT NULL,
            image_url VARCHAR(500) DEFAULT NULL,
            status ENUM('ACTIVE', 'INACTIVE') DEFAULT 'ACTIVE',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_code (tenant_id, code),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. BUNDLE COMPONENTS (SKU composition)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bundle_components (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            bundle_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            qty_per_bundle INT NOT NULL DEFAULT 1,
            is_default TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_bundle_sku (tenant_id, bundle_id, sku_id),
            KEY idx_tenant (tenant_id),
            KEY idx_bundle (tenant_id, bundle_id),
            KEY idx_sku (tenant_id, sku_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. INVENTORY MOVEMENTS (Append-only ledger - SOURCE OF TRUTH)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_movements (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            movement_ref VARCHAR(50) NOT NULL,
            movement_type ENUM(
                'CENTRAL_TO_DA_ISSUE',
                'DA_TO_CENTRAL_RETURN',
                'DELIVERY_TO_CUSTOMER',
                'BANK_CONFIRMED_DEDUCTION',
                'CENTRAL_ADJUSTMENT',
                'DAMAGE_WRITE_OFF'
            ) NOT NULL,
            from_warehouse_id BIGINT UNSIGNED DEFAULT NULL,
            to_warehouse_id BIGINT UNSIGNED DEFAULT NULL,
            from_state ENUM('AVAILABLE', 'BUFFER', 'CROSS_DOCK', 'DELIVERED_PENDING_REMITTANCE', 'RETURNS', 'DAMAGED') DEFAULT NULL,
            to_state ENUM('AVAILABLE', 'BUFFER', 'CROSS_DOCK', 'DELIVERED_PENDING_REMITTANCE', 'RETURNS', 'DAMAGED') DEFAULT NULL,
            reference_type ENUM('ORDER', 'BANK_TXN', 'TRANSFER', 'ADJUSTMENT', 'RETURN', 'DAMAGE') NOT NULL,
            reference_id VARCHAR(100) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            voided_at DATETIME DEFAULT NULL,
            voided_by BIGINT UNSIGNED DEFAULT NULL,
            void_reason TEXT DEFAULT NULL,
            void_reversal_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_movement_ref (tenant_id, movement_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, movement_type),
            KEY idx_reference (tenant_id, reference_type, reference_id),
            KEY idx_from_warehouse (tenant_id, from_warehouse_id),
            KEY idx_to_warehouse (tenant_id, to_warehouse_id),
            KEY idx_created (tenant_id, created_at),
            KEY idx_voided (tenant_id, voided_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. INVENTORY MOVEMENT LINES (SKU-level details)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_movement_lines (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            movement_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            qty INT NOT NULL,
            unit_cost DECIMAL(12,2) DEFAULT NULL,
            unit_price DECIMAL(12,2) DEFAULT NULL,
            batch_number VARCHAR(100) DEFAULT NULL,
            expiry_date DATE DEFAULT NULL,
            serial_numbers JSON DEFAULT NULL,
            meta JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_movement (tenant_id, movement_id),
            KEY idx_sku (tenant_id, sku_id),
            KEY idx_batch (tenant_id, batch_number)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. INVENTORY BALANCES (Derived state - denormalized for performance)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_balances (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            warehouse_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            state ENUM('AVAILABLE', 'BUFFER', 'CROSS_DOCK', 'DELIVERED_PENDING_REMITTANCE', 'RETURNS', 'DAMAGED') NOT NULL,
            qty INT NOT NULL DEFAULT 0,
            value DECIMAL(14,2) DEFAULT 0,
            last_movement_id BIGINT UNSIGNED DEFAULT NULL,
            last_movement_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_warehouse_sku_state (tenant_id, warehouse_id, sku_id, state),
            KEY idx_tenant (tenant_id),
            KEY idx_warehouse (tenant_id, warehouse_id),
            KEY idx_sku (tenant_id, sku_id),
            KEY idx_state (tenant_id, state),
            KEY idx_low_stock (tenant_id, warehouse_id, qty)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. ORDER SKU LINES (Immutable exploded SKUs - TRUTH)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_sku_lines (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_number VARCHAR(50) NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            qty INT NOT NULL,
            unit_price DECIMAL(12,2) DEFAULT 0,
            line_total DECIMAL(12,2) DEFAULT 0,
            source_type ENUM('DEFAULT_BUNDLE', 'SUBSTITUTION', 'MANUAL', 'SINGLE_SKU') NOT NULL,
            source_bundle_id BIGINT UNSIGNED DEFAULT NULL,
            source_line_id BIGINT UNSIGNED DEFAULT NULL,
            pricing_plan_id BIGINT UNSIGNED DEFAULT NULL,
            is_finalized TINYINT(1) DEFAULT 0,
            finalized_at DATETIME DEFAULT NULL,
            finalized_by BIGINT UNSIGNED DEFAULT NULL,
            deducted_at DATETIME DEFAULT NULL,
            deducted_movement_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_order_sku_source (tenant_id, order_id, sku_id, source_line_id),
            KEY idx_tenant (tenant_id),
            KEY idx_order (tenant_id, order_id),
            KEY idx_order_number (tenant_id, order_number),
            KEY idx_sku (tenant_id, sku_id),
            KEY idx_finalized (tenant_id, is_finalized),
            KEY idx_deducted (tenant_id, deducted_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 9. COD RECEIVABLES (Cash expectations from deliveries)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cod_receivables (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_number VARCHAR(50) NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            da_warehouse_id BIGINT UNSIGNED NOT NULL,
            expected_amount DECIMAL(12,2) NOT NULL,
            received_amount DECIMAL(12,2) DEFAULT 0,
            variance_amount DECIMAL(12,2) DEFAULT 0,
            status ENUM('EXPECTED', 'PARTIAL', 'SETTLED', 'MISMATCH', 'WRITTEN_OFF') DEFAULT 'EXPECTED',
            delivered_at DATETIME NOT NULL,
            settled_at DATETIME DEFAULT NULL,
            bank_match_id BIGINT UNSIGNED DEFAULT NULL,
            aging_days INT DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_status (tenant_id, status),
            KEY idx_delivered (tenant_id, delivered_at),
            KEY idx_aging (tenant_id, status, aging_days)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 10. BANK TRANSACTIONS (Bank credits)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bank_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(100) NOT NULL,
            bank_account_id BIGINT UNSIGNED DEFAULT NULL,
            bank_name VARCHAR(100) DEFAULT NULL,
            account_number VARCHAR(50) DEFAULT NULL,
            amount DECIMAL(14,2) NOT NULL,
            currency VARCHAR(10) DEFAULT 'NGN',
            transaction_date DATE NOT NULL,
            value_date DATE DEFAULT NULL,
            narration TEXT DEFAULT NULL,
            payer_name VARCHAR(255) DEFAULT NULL,
            payer_account VARCHAR(50) DEFAULT NULL,
            source ENUM('WEBHOOK', 'MANUAL_IMPORT', 'CSV_IMPORT', 'API') DEFAULT 'MANUAL_IMPORT',
            raw_data JSON DEFAULT NULL,
            is_matched TINYINT(1) DEFAULT 0,
            matched_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_transaction_ref (tenant_id, transaction_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_amount (tenant_id, amount),
            KEY idx_matched (tenant_id, is_matched),
            KEY idx_narration (tenant_id, narration(100))
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 11. BANK MATCHES (Order-to-bank matching)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bank_matches (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            match_ref VARCHAR(50) NOT NULL,
            bank_txn_id BIGINT UNSIGNED NOT NULL,
            match_type ENUM('SINGLE_ORDER', 'BULK_REMITTANCE', 'PARTIAL') NOT NULL,
            expected_amount DECIMAL(14,2) NOT NULL,
            matched_amount DECIMAL(14,2) NOT NULL,
            variance_amount DECIMAL(14,2) DEFAULT 0,
            variance_reason TEXT DEFAULT NULL,
            status ENUM('PROPOSED', 'CONFIRMED', 'REJECTED', 'REVERSED') DEFAULT 'PROPOSED',
            proposed_by BIGINT UNSIGNED DEFAULT NULL,
            proposed_at DATETIME DEFAULT NULL,
            confirmed_by BIGINT UNSIGNED DEFAULT NULL,
            confirmed_at DATETIME DEFAULT NULL,
            rejected_by BIGINT UNSIGNED DEFAULT NULL,
            rejected_at DATETIME DEFAULT NULL,
            rejection_reason TEXT DEFAULT NULL,
            reversed_by BIGINT UNSIGNED DEFAULT NULL,
            reversed_at DATETIME DEFAULT NULL,
            reversal_reason TEXT DEFAULT NULL,
            inventory_deducted TINYINT(1) DEFAULT 0,
            deduction_movement_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_match_ref (tenant_id, match_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_bank_txn (tenant_id, bank_txn_id),
            KEY idx_status (tenant_id, status),
            KEY idx_confirmed (tenant_id, confirmed_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 12. BANK MATCH ORDERS (Many-to-many for bulk settlements)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_bank_match_orders (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            bank_match_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_number VARCHAR(50) NOT NULL,
            expected_amount DECIMAL(12,2) NOT NULL,
            allocated_amount DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_match_order (tenant_id, bank_match_id, order_id),
            KEY idx_tenant (tenant_id),
            KEY idx_match (tenant_id, bank_match_id),
            KEY idx_order (tenant_id, order_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 13. DA DAILY RECONCILIATION (Snapshots)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_daily_reconciliation (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            warehouse_id BIGINT UNSIGNED NOT NULL,
            reconciliation_date DATE NOT NULL,
            opening_qty INT DEFAULT 0,
            opening_value DECIMAL(14,2) DEFAULT 0,
            issued_qty INT DEFAULT 0,
            issued_value DECIMAL(14,2) DEFAULT 0,
            delivered_pending_qty INT DEFAULT 0,
            delivered_pending_value DECIMAL(14,2) DEFAULT 0,
            returned_qty INT DEFAULT 0,
            returned_value DECIMAL(14,2) DEFAULT 0,
            deducted_qty INT DEFAULT 0,
            deducted_value DECIMAL(14,2) DEFAULT 0,
            closing_qty INT DEFAULT 0,
            closing_value DECIMAL(14,2) DEFAULT 0,
            cash_expected DECIMAL(14,2) DEFAULT 0,
            cash_received DECIMAL(14,2) DEFAULT 0,
            cash_exposure DECIMAL(14,2) DEFAULT 0,
            pending_orders_count INT DEFAULT 0,
            oldest_pending_days INT DEFAULT 0,
            variance_flag TINYINT(1) DEFAULT 0,
            variance_notes TEXT DEFAULT NULL,
            computed_at DATETIME DEFAULT NULL,
            verified_by BIGINT UNSIGNED DEFAULT NULL,
            verified_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_da_date (tenant_id, da_id, reconciliation_date),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_date (tenant_id, reconciliation_date),
            KEY idx_variance (tenant_id, variance_flag)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 14. DA LIMITS (Control limits per DA)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_limits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            max_stock_qty INT DEFAULT 100,
            max_stock_value DECIMAL(14,2) DEFAULT 500000,
            max_cash_exposure DECIMAL(14,2) DEFAULT 200000,
            max_pending_days INT DEFAULT 7,
            max_pending_orders INT DEFAULT 50,
            auto_block_enabled TINYINT(1) DEFAULT 1,
            alert_threshold_percent INT DEFAULT 80,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_da (tenant_id, da_id),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 15. DA LIMIT VIOLATIONS (Audit trail for blocks)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_limit_violations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            violation_type ENUM('MAX_STOCK_QTY', 'MAX_STOCK_VALUE', 'MAX_CASH_EXPOSURE', 'MAX_PENDING_DAYS', 'MAX_PENDING_ORDERS') NOT NULL,
            limit_value DECIMAL(14,2) NOT NULL,
            current_value DECIMAL(14,2) NOT NULL,
            action_taken ENUM('BLOCKED', 'ALERTED', 'OVERRIDDEN') NOT NULL,
            blocked_movement_type VARCHAR(50) DEFAULT NULL,
            override_by BIGINT UNSIGNED DEFAULT NULL,
            override_reason TEXT DEFAULT NULL,
            resolved_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_type (tenant_id, violation_type),
            KEY idx_created (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 16. PRICING PLANS (Bundle pricing rules)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pricing_plans (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(50) NOT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT DEFAULT NULL,
            required_qty INT NOT NULL DEFAULT 1,
            base_price DECIMAL(12,2) NOT NULL,
            compare_price DECIMAL(12,2) DEFAULT NULL,
            shipping_fee DECIMAL(10,2) DEFAULT 0,
            da_fee DECIMAL(10,2) DEFAULT 0,
            telesales_commission DECIMAL(10,2) DEFAULT 0,
            allow_substitution TINYINT(1) DEFAULT 1,
            allow_manual_override TINYINT(1) DEFAULT 0,
            require_approval_for_override TINYINT(1) DEFAULT 1,
            status ENUM('ACTIVE', 'INACTIVE') DEFAULT 'ACTIVE',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_code (tenant_id, code),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 17. PRICING PLAN SKUS (Eligible SKUs per plan)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pricing_plan_skus (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            plan_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            is_premium TINYINT(1) DEFAULT 0,
            max_qty_per_order INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_plan_sku (tenant_id, plan_id, sku_id),
            KEY idx_tenant (tenant_id),
            KEY idx_plan (tenant_id, plan_id),
            KEY idx_sku (tenant_id, sku_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 18. PRICING RULES (Price computation rules)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pricing_rules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            plan_id BIGINT UNSIGNED NOT NULL,
            rule_name VARCHAR(100) NOT NULL,
            priority INT DEFAULT 0,
            condition_type ENUM('SKU_COUNT', 'PREMIUM_COUNT', 'SPECIFIC_SKU_COUNT', 'TOTAL_VALUE', 'CUSTOM') NOT NULL,
            condition_operator ENUM('EQUALS', 'GREATER_THAN', 'LESS_THAN', 'GREATER_EQUAL', 'LESS_EQUAL', 'BETWEEN') NOT NULL,
            condition_value VARCHAR(100) NOT NULL,
            condition_sku_id BIGINT UNSIGNED DEFAULT NULL,
            price_action ENUM('SET_PRICE', 'ADD_AMOUNT', 'SUBTRACT_AMOUNT', 'MULTIPLY', 'PERCENT_DISCOUNT') NOT NULL,
            price_value DECIMAL(12,2) NOT NULL,
            status ENUM('ACTIVE', 'INACTIVE') DEFAULT 'ACTIVE',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_plan (tenant_id, plan_id),
            KEY idx_priority (tenant_id, plan_id, priority),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 19. ORDER FULFILLMENT AUDIT (Price lock audit trail)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_fulfillment_audit (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_number VARCHAR(50) NOT NULL,
            pricing_plan_id BIGINT UNSIGNED DEFAULT NULL,
            computed_price DECIMAL(12,2) NOT NULL,
            final_price DECIMAL(12,2) NOT NULL,
            price_locked TINYINT(1) DEFAULT 0,
            price_override TINYINT(1) DEFAULT 0,
            override_reason TEXT DEFAULT NULL,
            override_by BIGINT UNSIGNED DEFAULT NULL,
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            sku_composition JSON NOT NULL,
            rules_applied JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_tenant (tenant_id),
            KEY idx_plan (tenant_id, pricing_plan_id),
            KEY idx_override (tenant_id, price_override)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // ADD COLUMNS TO EXISTING ORDERS TABLE
        // =====================================================
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_orders 
            ADD COLUMN IF NOT EXISTS pricing_plan_id BIGINT UNSIGNED DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS sku_finalized TINYINT(1) DEFAULT 0,
            ADD COLUMN IF NOT EXISTS sku_finalized_at DATETIME DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS inventory_state ENUM('NONE', 'ISSUED', 'DELIVERED_PENDING', 'DEDUCTED', 'RETURNED') DEFAULT 'NONE',
            ADD COLUMN IF NOT EXISTS inventory_deducted_at DATETIME DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS bank_match_id BIGINT UNSIGNED DEFAULT NULL");
        
        // Add index for inventory state
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_orders 
            ADD INDEX IF NOT EXISTS idx_inventory_state (tenant_id, inventory_state)");
        
        // =====================================================
        // ADD COLUMNS TO DELIVERY AGENTS FOR WAREHOUSE LINK
        // =====================================================
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_delivery_agents 
            ADD COLUMN IF NOT EXISTS warehouse_id BIGINT UNSIGNED DEFAULT NULL");
        
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_delivery_agents 
            ADD INDEX IF NOT EXISTS idx_warehouse (tenant_id, warehouse_id)");
    }
    
    /**
     * Verify schema integrity - call after create_tables
     */
    public static function verify_schema() {
        global $wpdb;
        
        $required_tables = [
            'sf_warehouses',
            'sf_skus',
            'sf_bundles',
            'sf_bundle_components',
            'sf_inventory_movements',
            'sf_inventory_movement_lines',
            'sf_inventory_balances',
            'sf_order_sku_lines',
            'sf_cod_receivables',
            'sf_bank_transactions',
            'sf_bank_matches',
            'sf_bank_match_orders',
            'sf_da_daily_reconciliation',
            'sf_da_limits',
            'sf_da_limit_violations',
            'sf_pricing_plans',
            'sf_pricing_plan_skus',
            'sf_pricing_rules',
            'sf_order_fulfillment_audit',
        ];
        
        $missing = [];
        foreach ($required_tables as $table) {
            $exists = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}{$table}'");
            if (!$exists) {
                $missing[] = $table;
            }
        }
        
        return [
            'success' => empty($missing),
            'missing_tables' => $missing,
            'total_tables' => count($required_tables),
            'created_tables' => count($required_tables) - count($missing),
        ];
    }
}
