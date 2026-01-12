<?php
/**
 * SystemForce ERP - Inventory Financial Layer Schema
 * 
 * Tables for inventory valuation, costing, and financial analysis.
 */

if (!defined('ABSPATH')) exit;

class SF_InvFinance_Schema {
    
    /**
     * Create all Inventory Financial tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. INVENTORY ITEMS (Master)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            sku VARCHAR(50) NOT NULL,
            product_name VARCHAR(255) NOT NULL,
            
            -- Classification
            category VARCHAR(100) DEFAULT NULL,
            subcategory VARCHAR(100) DEFAULT NULL,
            
            -- Valuation Method
            valuation_method ENUM('fifo', 'lifo', 'average', 'specific') DEFAULT 'average',
            
            -- Current Quantities
            quantity_on_hand INT DEFAULT 0,
            quantity_reserved INT DEFAULT 0,
            quantity_available INT DEFAULT 0,
            reorder_point INT DEFAULT 0,
            reorder_quantity INT DEFAULT 0,
            
            -- Current Valuation
            unit_cost DECIMAL(15,4) DEFAULT 0.0000,
            total_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- FIFO Layers (JSON for quick access)
            fifo_layers JSON DEFAULT NULL,
            
            -- Selling Price
            selling_price DECIMAL(15,2) DEFAULT 0.00,
            
            -- Last Activity
            last_purchase_date DATE DEFAULT NULL,
            last_sale_date DATE DEFAULT NULL,
            last_movement_date DATE DEFAULT NULL,
            
            -- Dead Stock Tracking
            days_since_last_sale INT DEFAULT 0,
            is_dead_stock TINYINT(1) DEFAULT 0,
            dead_stock_threshold_days INT DEFAULT 90,
            
            -- Status
            is_active TINYINT(1) DEFAULT 1,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_sku (tenant_id, sku),
            KEY idx_tenant (tenant_id),
            KEY idx_category (tenant_id, category),
            KEY idx_dead_stock (tenant_id, is_dead_stock)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. INVENTORY LOTS (FIFO/Batch Tracking)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_lots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            item_id BIGINT UNSIGNED NOT NULL,
            lot_number VARCHAR(50) NOT NULL,
            
            -- Receipt Info
            receipt_date DATE NOT NULL,
            supplier_name VARCHAR(255) DEFAULT NULL,
            purchase_order VARCHAR(50) DEFAULT NULL,
            
            -- Quantities
            quantity_received INT NOT NULL,
            quantity_remaining INT NOT NULL,
            quantity_sold INT DEFAULT 0,
            
            -- Costing
            unit_cost DECIMAL(15,4) NOT NULL,
            total_cost DECIMAL(15,2) NOT NULL,
            remaining_value DECIMAL(15,2) NOT NULL,
            
            -- Expiry (if applicable)
            expiry_date DATE DEFAULT NULL,
            
            -- Status
            is_depleted TINYINT(1) DEFAULT 0,
            depleted_date DATE DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_item (item_id),
            KEY idx_lot (tenant_id, lot_number),
            KEY idx_fifo (item_id, is_depleted, receipt_date),
            CONSTRAINT fk_lot_item FOREIGN KEY (item_id) 
                REFERENCES {$wpdb->prefix}sf_inventory_items(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. INVENTORY TRANSACTIONS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_date DATETIME NOT NULL,
            
            -- Item
            item_id BIGINT UNSIGNED NOT NULL,
            lot_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Transaction Type
            transaction_type ENUM('purchase', 'sale', 'return_in', 'return_out', 
                'adjustment_in', 'adjustment_out', 'transfer', 'write_off') NOT NULL,
            
            -- Quantities
            quantity INT NOT NULL,
            quantity_before INT DEFAULT 0,
            quantity_after INT DEFAULT 0,
            
            -- Valuation
            unit_cost DECIMAL(15,4) NOT NULL,
            total_cost DECIMAL(15,2) NOT NULL,
            
            -- For Sales - COGS
            cogs_amount DECIMAL(15,2) DEFAULT NULL,
            
            -- Reference
            reference_type VARCHAR(50) DEFAULT NULL,
            reference_id BIGINT UNSIGNED DEFAULT NULL,
            reference_number VARCHAR(100) DEFAULT NULL,
            
            -- Notes
            description VARCHAR(255) DEFAULT NULL,
            
            -- Ledger Integration
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_item (item_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_type (tenant_id, transaction_type),
            KEY idx_ref (tenant_id, reference_type, reference_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. INVENTORY VALUATIONS (Periodic Snapshots)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_valuations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            valuation_date DATE NOT NULL,
            valuation_type ENUM('daily', 'weekly', 'monthly', 'manual') DEFAULT 'daily',
            
            -- Totals
            total_items INT DEFAULT 0,
            total_quantity INT DEFAULT 0,
            total_value_fifo DECIMAL(15,2) DEFAULT 0.00,
            total_value_average DECIMAL(15,2) DEFAULT 0.00,
            total_value_retail DECIMAL(15,2) DEFAULT 0.00,
            
            -- Dead Stock
            dead_stock_items INT DEFAULT 0,
            dead_stock_quantity INT DEFAULT 0,
            dead_stock_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- Slow Moving
            slow_moving_items INT DEFAULT 0,
            slow_moving_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- Turnover Metrics
            avg_turnover_days DECIMAL(10,2) DEFAULT 0.00,
            
            -- Breakdown by Category (JSON)
            category_breakdown JSON DEFAULT NULL,
            
            -- Notes
            notes TEXT DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_date (tenant_id, valuation_date, valuation_type),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. INVENTORY TURNOVER TRACKING
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_turnover (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            item_id BIGINT UNSIGNED NOT NULL,
            period_year INT NOT NULL,
            period_month INT NOT NULL,
            
            -- Opening
            opening_quantity INT DEFAULT 0,
            opening_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- Movements
            purchases_quantity INT DEFAULT 0,
            purchases_value DECIMAL(15,2) DEFAULT 0.00,
            sales_quantity INT DEFAULT 0,
            sales_cogs DECIMAL(15,2) DEFAULT 0.00,
            adjustments_quantity INT DEFAULT 0,
            adjustments_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- Closing
            closing_quantity INT DEFAULT 0,
            closing_value DECIMAL(15,2) DEFAULT 0.00,
            
            -- Metrics
            average_inventory DECIMAL(15,2) DEFAULT 0.00,
            turnover_ratio DECIMAL(10,4) DEFAULT 0.00,
            turnover_days DECIMAL(10,2) DEFAULT 0.00,
            
            -- Sales Metrics
            sales_revenue DECIMAL(15,2) DEFAULT 0.00,
            gross_margin DECIMAL(15,2) DEFAULT 0.00,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_period (tenant_id, item_id, period_year, period_month),
            KEY idx_tenant (tenant_id),
            KEY idx_item (item_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. INVENTORY SETTINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_settings (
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
            'default_valuation_method' => 'average',
            'dead_stock_threshold_days' => '90',
            'slow_moving_threshold_days' => '60',
            'auto_update_dead_stock' => '1',
            'low_turnover_threshold' => '30',
            'high_turnover_threshold' => '7',
            'inventory_account_code' => '1300',
            'cogs_account_code' => '5000',
            'inventory_adjustment_account' => '5050',
            'enable_lot_tracking' => '1',
            'enable_expiry_tracking' => '0',
        ];
        
        foreach ($defaults as $key => $value) {
            $wpdb->replace($wpdb->prefix . 'sf_inventory_settings', [
                'tenant_id' => $tenant_id,
                'setting_key' => $key,
                'setting_value' => $value,
                'updated_at' => current_time('mysql'),
            ]);
        }
    }
}
