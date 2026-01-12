<?php
/**
 * Controlled Logistics Transfer Costing (CLTC) - Database Schema
 * 
 * Fraud Prevention Module for Warehouse → Delivery Agent Transfers
 * 
 * @package SystemForce_ERP
 * @since 5.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Logistics_Transfer_Schema {

    /**
     * Create all CLTC tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        // =====================================================================
        // TABLE 1: sf_logistics_transfer_settings - Tenant-configurable thresholds
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_transfer_settings';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Transport Cost Thresholds (per product)
            min_cost_per_product DECIMAL(10,2) NOT NULL DEFAULT 150.00,
            max_cost_per_product DECIMAL(10,2) NOT NULL DEFAULT 200.00,
            
            -- Stockkeeper Fee Thresholds
            min_stockkeeper_fee DECIMAL(10,2) NOT NULL DEFAULT 500.00,
            max_stockkeeper_fee DECIMAL(10,2) NOT NULL DEFAULT 1000.00,
            
            -- Delivery Agent Pickup Allowance
            max_pickup_fee DECIMAL(10,2) NOT NULL DEFAULT 1500.00,
            
            -- Minimum Products per Transfer (anti-fraud: prevents tiny shipments)
            min_products_per_transfer INT NOT NULL DEFAULT 5,
            
            -- Auto-approval threshold (if cost_per_product <= this, auto-approve)
            auto_approve_threshold DECIMAL(10,2) DEFAULT NULL,
            
            -- Escalation settings
            escalation_enabled TINYINT(1) DEFAULT 1,
            escalation_after_minutes INT DEFAULT 30,
            
            -- Approval requirements
            require_photo_proof TINYINT(1) DEFAULT 0,
            require_park_receipt TINYINT(1) DEFAULT 0,
            
            -- Currency
            currency VARCHAR(3) DEFAULT 'NGN',
            
            -- Audit
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 2: sf_logistics_transfers - Main transfer records
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_transfers';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Reference
            transfer_reference VARCHAR(50) NOT NULL,
            
            -- Status (State Machine)
            status ENUM(
                'DRAFT',
                'AWAITING_COST_ENTRY',
                'PENDING_APPROVAL',
                'APPROVED',
                'REJECTED',
                'IN_TRANSIT',
                'AWAITING_PICKUP_CONFIRMATION',
                'COMPLETED',
                'CANCELLED'
            ) DEFAULT 'DRAFT',
            
            -- Source & Destination
            source_warehouse_id BIGINT UNSIGNED NOT NULL,
            destination_agent_id BIGINT UNSIGNED NOT NULL,
            destination_park_name VARCHAR(255) DEFAULT NULL,
            destination_park_location VARCHAR(255) DEFAULT NULL,
            
            -- Products
            total_products INT NOT NULL DEFAULT 0,
            total_skus INT NOT NULL DEFAULT 0,
            
            -- Transport Cost (entered at park - LOCKED until park arrival)
            transport_cost DECIMAL(14,2) DEFAULT NULL,
            transport_cost_entered_at DATETIME DEFAULT NULL,
            cost_per_product DECIMAL(10,2) DEFAULT NULL,
            
            -- Cost Validation
            cost_status ENUM('PENDING', 'WITHIN_THRESHOLD', 'BELOW_THRESHOLD', 'ABOVE_THRESHOLD') DEFAULT 'PENDING',
            threshold_variance DECIMAL(10,2) DEFAULT NULL,
            threshold_variance_percent DECIMAL(5,2) DEFAULT NULL,
            
            -- Stockkeeper Fee (entered at destination)
            stockkeeper_fee DECIMAL(10,2) DEFAULT NULL,
            stockkeeper_fee_entered_at DATETIME DEFAULT NULL,
            stockkeeper_fee_status ENUM('PENDING', 'WITHIN_THRESHOLD', 'ABOVE_THRESHOLD') DEFAULT 'PENDING',
            
            -- Delivery Agent Pickup Fee
            pickup_fee DECIMAL(10,2) DEFAULT NULL,
            pickup_fee_entered_at DATETIME DEFAULT NULL,
            pickup_fee_status ENUM('PENDING', 'WITHIN_THRESHOLD', 'ABOVE_THRESHOLD') DEFAULT 'PENDING',
            
            -- Total Logistics Cost
            total_logistics_cost DECIMAL(14,2) DEFAULT NULL,
            total_cost_per_product DECIMAL(10,2) DEFAULT NULL,
            
            -- Approval Workflow
            approval_required TINYINT(1) DEFAULT 1,
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            approval_notes TEXT DEFAULT NULL,
            rejection_reason TEXT DEFAULT NULL,
            
            -- Evidence/Proof
            park_receipt_url VARCHAR(500) DEFAULT NULL,
            photo_proof_url VARCHAR(500) DEFAULT NULL,
            
            -- Timestamps
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by BIGINT UNSIGNED NOT NULL,
            departed_at DATETIME DEFAULT NULL,
            arrived_at_park_at DATETIME DEFAULT NULL,
            picked_up_at DATETIME DEFAULT NULL,
            completed_at DATETIME DEFAULT NULL,
            
            -- Audit
            last_modified_by BIGINT UNSIGNED DEFAULT NULL,
            last_modified_at DATETIME DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_reference (tenant_id, transfer_reference),
            KEY idx_status (tenant_id, status),
            KEY idx_source (source_warehouse_id),
            KEY idx_destination (destination_agent_id),
            KEY idx_created (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 3: sf_logistics_transfer_items - Products in each transfer
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_transfer_items';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transfer_id BIGINT UNSIGNED NOT NULL,
            
            -- Product Details
            sku_id BIGINT UNSIGNED NOT NULL,
            sku_code VARCHAR(50) NOT NULL,
            product_name VARCHAR(255) NOT NULL,
            quantity INT NOT NULL,
            
            -- Value (for insurance/tracking)
            unit_cost DECIMAL(14,2) DEFAULT NULL,
            total_value DECIMAL(14,2) DEFAULT NULL,
            
            -- Receipt Confirmation
            quantity_received INT DEFAULT NULL,
            quantity_damaged INT DEFAULT 0,
            quantity_missing INT DEFAULT 0,
            received_at DATETIME DEFAULT NULL,
            received_by BIGINT UNSIGNED DEFAULT NULL,
            
            -- Notes
            notes TEXT DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_transfer (transfer_id),
            KEY idx_sku (sku_id)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 4: sf_logistics_transfer_approvals - Approval workflow history
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_transfer_approvals';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transfer_id BIGINT UNSIGNED NOT NULL,
            
            -- Request Details
            requested_by BIGINT UNSIGNED NOT NULL,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            -- Cost Being Approved
            transport_cost DECIMAL(14,2) NOT NULL,
            cost_per_product DECIMAL(10,2) NOT NULL,
            cost_status ENUM('WITHIN_THRESHOLD', 'BELOW_THRESHOLD', 'ABOVE_THRESHOLD') NOT NULL,
            
            -- Threshold at time of request
            threshold_min DECIMAL(10,2) NOT NULL,
            threshold_max DECIMAL(10,2) NOT NULL,
            
            -- Justification (required if above threshold)
            justification TEXT DEFAULT NULL,
            
            -- Decision
            decision ENUM('PENDING', 'APPROVED', 'REJECTED', 'REVISION_REQUESTED') DEFAULT 'PENDING',
            decided_by BIGINT UNSIGNED DEFAULT NULL,
            decided_at DATETIME DEFAULT NULL,
            decision_notes TEXT DEFAULT NULL,
            
            -- Escalation
            escalated TINYINT(1) DEFAULT 0,
            escalated_at DATETIME DEFAULT NULL,
            escalated_to BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_transfer (transfer_id),
            KEY idx_status (tenant_id, decision),
            KEY idx_requested (tenant_id, requested_at)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 5: sf_logistics_transfer_audit - Immutable audit trail
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_transfer_audit';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transfer_id BIGINT UNSIGNED NOT NULL,
            
            -- Action
            action ENUM(
                'CREATED',
                'ITEMS_ADDED',
                'ARRIVED_AT_PARK',
                'COST_ENTERED',
                'APPROVAL_REQUESTED',
                'APPROVED',
                'REJECTED',
                'REVISION_REQUESTED',
                'DEPARTED',
                'STOCKKEEPER_FEE_ENTERED',
                'PICKUP_FEE_ENTERED',
                'PICKED_UP',
                'ITEMS_RECEIVED',
                'COMPLETED',
                'CANCELLED',
                'COST_OVERRIDDEN',
                'THRESHOLD_CHANGED',
                'ESCALATED'
            ) NOT NULL,
            
            -- Details
            old_value TEXT DEFAULT NULL,
            new_value TEXT DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            
            -- Actor
            performed_by BIGINT UNSIGNED NOT NULL,
            performed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            -- IP & Device (fraud detection)
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_transfer (transfer_id),
            KEY idx_action (tenant_id, action),
            KEY idx_performed (tenant_id, performed_at)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 6: sf_logistics_routes - Common routes with historical pricing
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_routes';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Route Definition
            source_warehouse_id BIGINT UNSIGNED NOT NULL,
            destination_park_name VARCHAR(255) NOT NULL,
            destination_city VARCHAR(100) DEFAULT NULL,
            destination_state VARCHAR(100) DEFAULT NULL,
            
            -- Historical Pricing (auto-updated)
            avg_cost_per_product DECIMAL(10,2) DEFAULT NULL,
            min_historical_cost DECIMAL(10,2) DEFAULT NULL,
            max_historical_cost DECIMAL(10,2) DEFAULT NULL,
            avg_stockkeeper_fee DECIMAL(10,2) DEFAULT NULL,
            
            -- Usage Stats
            total_transfers INT DEFAULT 0,
            last_transfer_date DATE DEFAULT NULL,
            
            -- Fraud Score (0-100, higher = more suspicious)
            fraud_risk_score INT DEFAULT 0,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            PRIMARY KEY (id),
            KEY idx_route (tenant_id, source_warehouse_id, destination_park_name),
            KEY idx_fraud_score (tenant_id, fraud_risk_score)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 7: sf_logistics_manager_stats - Per-manager fraud monitoring
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_logistics_manager_stats';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            
            -- Transfer Stats
            total_transfers INT DEFAULT 0,
            total_products_transferred INT DEFAULT 0,
            total_transport_cost DECIMAL(14,2) DEFAULT 0.00,
            
            -- Avg Metrics
            avg_cost_per_product DECIMAL(10,2) DEFAULT NULL,
            
            -- Threshold Compliance
            transfers_within_threshold INT DEFAULT 0,
            transfers_above_threshold INT DEFAULT 0,
            transfers_below_threshold INT DEFAULT 0,
            
            -- Approval Stats
            approvals_requested INT DEFAULT 0,
            approvals_granted INT DEFAULT 0,
            approvals_rejected INT DEFAULT 0,
            
            -- Fraud Indicators
            fraud_risk_score INT DEFAULT 0,
            flags_raised INT DEFAULT 0,
            
            -- Last Activity
            last_transfer_date DATE DEFAULT NULL,
            
            -- Period
            period_month INT NOT NULL,
            period_year INT NOT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_user_period (tenant_id, user_id, period_year, period_month),
            KEY idx_fraud_score (tenant_id, fraud_risk_score DESC)
        ) $charset_collate;";
        dbDelta($sql);
    }
}
