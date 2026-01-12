<?php
/**
 * SystemForce ERP - COGS & Product Costing Schema
 * 
 * Tables for tracking product costs, margins, and COGS booking.
 */

if (!defined('ABSPATH')) exit;

class SF_COGS_Schema {
    
    /**
     * Create all COGS tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. PRODUCT COSTS (Master cost structure per SKU)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_product_costs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            variant_id BIGINT UNSIGNED DEFAULT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            
            -- Purchase/Procurement Costs
            purchase_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            supplier_id BIGINT UNSIGNED DEFAULT NULL,
            supplier_name VARCHAR(255) DEFAULT NULL,
            currency VARCHAR(10) DEFAULT 'NGN',
            exchange_rate DECIMAL(10,4) DEFAULT 1.0000,
            purchase_price_ngn DECIMAL(15,2) GENERATED ALWAYS AS (purchase_price * exchange_rate) STORED,
            
            -- Import/Shipping Costs (per unit)
            shipping_cost DECIMAL(15,2) DEFAULT 0.00,
            customs_duty DECIMAL(15,2) DEFAULT 0.00,
            import_tax DECIMAL(15,2) DEFAULT 0.00,
            clearing_cost DECIMAL(15,2) DEFAULT 0.00,
            freight_cost DECIMAL(15,2) DEFAULT 0.00,
            
            -- Packaging Costs (per unit)
            packaging_cost DECIMAL(15,2) DEFAULT 0.00,
            label_cost DECIMAL(15,2) DEFAULT 0.00,
            box_cost DECIMAL(15,2) DEFAULT 0.00,
            insert_cost DECIMAL(15,2) DEFAULT 0.00,
            
            -- Handling/Warehouse Costs (per unit)
            handling_cost DECIMAL(15,2) DEFAULT 0.00,
            storage_cost DECIMAL(15,2) DEFAULT 0.00,
            quality_check_cost DECIMAL(15,2) DEFAULT 0.00,
            
            -- Calculated Totals
            landed_cost DECIMAL(15,2) GENERATED ALWAYS AS (
                purchase_price_ngn + shipping_cost + customs_duty + import_tax + 
                clearing_cost + freight_cost + packaging_cost + label_cost + 
                box_cost + insert_cost + handling_cost + storage_cost + quality_check_cost
            ) STORED,
            
            -- Pricing
            selling_price DECIMAL(15,2) DEFAULT 0.00,
            wholesale_price DECIMAL(15,2) DEFAULT 0.00,
            
            -- Calculated Margins
            gross_margin DECIMAL(15,2) GENERATED ALWAYS AS (selling_price - landed_cost) STORED,
            gross_margin_pct DECIMAL(5,2) GENERATED ALWAYS AS (
                CASE WHEN selling_price > 0 THEN ((selling_price - landed_cost) / selling_price) * 100 ELSE 0 END
            ) STORED,
            
            -- Costing Method
            costing_method ENUM('fifo', 'lifo', 'weighted_avg', 'specific') DEFAULT 'weighted_avg',
            
            -- Validity
            effective_from DATE DEFAULT NULL,
            effective_to DATE DEFAULT NULL,
            is_current TINYINT(1) DEFAULT 1,
            
            -- Metadata
            notes TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_product (tenant_id, product_id),
            KEY idx_variant (tenant_id, variant_id),
            KEY idx_sku (tenant_id, sku),
            KEY idx_current (tenant_id, is_current),
            KEY idx_supplier (tenant_id, supplier_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. COST HISTORY (Track cost changes over time)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cost_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            variant_id BIGINT UNSIGNED DEFAULT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            
            change_date DATE NOT NULL,
            change_type ENUM('purchase_price', 'packaging', 'shipping', 'other') NOT NULL,
            
            old_value DECIMAL(15,2) DEFAULT NULL,
            new_value DECIMAL(15,2) NOT NULL,
            old_landed_cost DECIMAL(15,2) DEFAULT NULL,
            new_landed_cost DECIMAL(15,2) NOT NULL,
            
            reason TEXT DEFAULT NULL,
            reference VARCHAR(100) DEFAULT NULL,
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_product (tenant_id, product_id),
            KEY idx_date (tenant_id, change_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. PURCHASE ORDERS (For tracking procurement)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_purchase_orders (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            po_number VARCHAR(50) NOT NULL,
            po_date DATE NOT NULL,
            
            -- Supplier
            supplier_id BIGINT UNSIGNED DEFAULT NULL,
            supplier_name VARCHAR(255) NOT NULL,
            supplier_contact VARCHAR(255) DEFAULT NULL,
            supplier_email VARCHAR(255) DEFAULT NULL,
            
            -- Amounts
            subtotal DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            shipping_cost DECIMAL(15,2) DEFAULT 0.00,
            customs_duty DECIMAL(15,2) DEFAULT 0.00,
            other_costs DECIMAL(15,2) DEFAULT 0.00,
            total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            
            -- Currency
            currency VARCHAR(10) DEFAULT 'NGN',
            exchange_rate DECIMAL(10,4) DEFAULT 1.0000,
            total_amount_ngn DECIMAL(15,2) DEFAULT 0.00,
            
            -- Status
            status ENUM('draft', 'sent', 'confirmed', 'partial', 'received', 'cancelled') DEFAULT 'draft',
            expected_date DATE DEFAULT NULL,
            received_date DATE DEFAULT NULL,
            
            -- Payment
            payment_status ENUM('unpaid', 'partial', 'paid') DEFAULT 'unpaid',
            payment_terms VARCHAR(100) DEFAULT NULL,
            amount_paid DECIMAL(15,2) DEFAULT 0.00,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_po_number (tenant_id, po_number),
            KEY idx_tenant (tenant_id),
            KEY idx_supplier (tenant_id, supplier_id),
            KEY idx_status (tenant_id, status),
            KEY idx_date (tenant_id, po_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. PURCHASE ORDER ITEMS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_purchase_order_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            po_id BIGINT UNSIGNED NOT NULL,
            
            product_id BIGINT UNSIGNED NOT NULL,
            variant_id BIGINT UNSIGNED DEFAULT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            product_name VARCHAR(255) NOT NULL,
            
            quantity_ordered INT NOT NULL,
            quantity_received INT DEFAULT 0,
            
            unit_price DECIMAL(15,2) NOT NULL,
            line_total DECIMAL(15,2) NOT NULL,
            
            -- For cost allocation
            allocated_shipping DECIMAL(15,2) DEFAULT 0.00,
            allocated_customs DECIMAL(15,2) DEFAULT 0.00,
            allocated_other DECIMAL(15,2) DEFAULT 0.00,
            landed_unit_cost DECIMAL(15,2) DEFAULT 0.00,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_po (po_id),
            KEY idx_tenant (tenant_id),
            KEY idx_product (tenant_id, product_id),
            CONSTRAINT fk_poi_po FOREIGN KEY (po_id) 
                REFERENCES {$wpdb->prefix}sf_purchase_orders(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. COGS TRANSACTIONS (Actual COGS bookings)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cogs_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            transaction_ref VARCHAR(50) NOT NULL,
            transaction_date DATE NOT NULL,
            transaction_type ENUM('sale', 'return', 'adjustment', 'write_off', 'transfer') NOT NULL,
            
            -- Source Reference
            source_type VARCHAR(50) NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            source_ref VARCHAR(100) DEFAULT NULL,
            
            -- Product
            product_id BIGINT UNSIGNED NOT NULL,
            variant_id BIGINT UNSIGNED DEFAULT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            product_name VARCHAR(255) DEFAULT NULL,
            
            -- Quantities & Costs
            quantity INT NOT NULL,
            unit_cost DECIMAL(15,2) NOT NULL,
            total_cost DECIMAL(15,2) NOT NULL,
            
            -- Revenue (for margin calculation)
            unit_price DECIMAL(15,2) DEFAULT NULL,
            total_revenue DECIMAL(15,2) DEFAULT NULL,
            gross_margin DECIMAL(15,2) DEFAULT NULL,
            
            -- Channel tracking
            sales_channel VARCHAR(50) DEFAULT NULL,
            
            -- Ledger integration
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            is_posted TINYINT(1) DEFAULT 0,
            posted_at DATETIME DEFAULT NULL,
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_ref (tenant_id, transaction_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, transaction_date),
            KEY idx_product (tenant_id, product_id),
            KEY idx_source (source_type, source_id),
            KEY idx_channel (tenant_id, sales_channel),
            KEY idx_journal (journal_entry_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. INVENTORY VALUATION (Running inventory value)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory_valuation (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            valuation_date DATE NOT NULL,
            
            product_id BIGINT UNSIGNED NOT NULL,
            variant_id BIGINT UNSIGNED DEFAULT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            
            -- Quantities
            quantity_on_hand INT NOT NULL,
            quantity_reserved INT DEFAULT 0,
            quantity_available INT GENERATED ALWAYS AS (quantity_on_hand - quantity_reserved) STORED,
            
            -- Valuation
            unit_cost DECIMAL(15,2) NOT NULL,
            total_value DECIMAL(15,2) NOT NULL,
            costing_method ENUM('fifo', 'lifo', 'weighted_avg', 'specific') DEFAULT 'weighted_avg',
            
            -- Comparison
            selling_price DECIMAL(15,2) DEFAULT NULL,
            potential_revenue DECIMAL(15,2) DEFAULT NULL,
            potential_margin DECIMAL(15,2) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_product_date (tenant_id, product_id, variant_id, valuation_date),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, valuation_date),
            KEY idx_product (tenant_id, product_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. CHANNEL MARGINS (Margin by sales channel)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_channel_margins (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            period_date DATE NOT NULL,
            period_type ENUM('daily', 'weekly', 'monthly') DEFAULT 'daily',
            
            sales_channel VARCHAR(50) NOT NULL,
            
            -- Volume
            orders_count INT DEFAULT 0,
            units_sold INT DEFAULT 0,
            
            -- Revenue
            gross_revenue DECIMAL(15,2) DEFAULT 0.00,
            discounts DECIMAL(15,2) DEFAULT 0.00,
            returns DECIMAL(15,2) DEFAULT 0.00,
            net_revenue DECIMAL(15,2) DEFAULT 0.00,
            
            -- Costs
            cogs DECIMAL(15,2) DEFAULT 0.00,
            shipping_cost DECIMAL(15,2) DEFAULT 0.00,
            ad_spend DECIMAL(15,2) DEFAULT 0.00,
            platform_fees DECIMAL(15,2) DEFAULT 0.00,
            
            -- Margins
            gross_margin DECIMAL(15,2) DEFAULT 0.00,
            gross_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            contribution_margin DECIMAL(15,2) DEFAULT 0.00,
            contribution_margin_pct DECIMAL(5,2) DEFAULT 0.00,
            
            -- Metrics
            avg_order_value DECIMAL(15,2) DEFAULT 0.00,
            cost_per_order DECIMAL(15,2) DEFAULT 0.00,
            roas DECIMAL(10,2) DEFAULT 0.00,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_channel_period (tenant_id, sales_channel, period_date, period_type),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, period_date),
            KEY idx_channel (tenant_id, sales_channel)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. SUPPLIERS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_suppliers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            supplier_code VARCHAR(20) NOT NULL,
            supplier_name VARCHAR(255) NOT NULL,
            
            contact_person VARCHAR(255) DEFAULT NULL,
            email VARCHAR(255) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            city VARCHAR(100) DEFAULT NULL,
            country VARCHAR(100) DEFAULT 'Nigeria',
            
            payment_terms VARCHAR(100) DEFAULT NULL,
            currency VARCHAR(10) DEFAULT 'NGN',
            tax_id VARCHAR(50) DEFAULT NULL,
            
            lead_time_days INT DEFAULT NULL,
            minimum_order DECIMAL(15,2) DEFAULT NULL,
            
            is_active TINYINT(1) DEFAULT 1,
            notes TEXT DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_code (tenant_id, supplier_code),
            KEY idx_tenant (tenant_id),
            KEY idx_active (tenant_id, is_active)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 9. COGS SETTINGS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_cogs_settings (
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
     * Initialize COGS settings for a tenant
     */
    public static function initialize_tenant_settings($tenant_id) {
        global $wpdb;
        
        $defaults = [
            'default_costing_method' => 'weighted_avg',
            'auto_book_cogs' => '1',
            'cogs_account_id' => '',
            'inventory_account_id' => '',
            'default_packaging_cost' => '0',
            'default_handling_cost' => '0',
            'track_channel_margins' => '1',
            'sales_channels' => json_encode([
                'facebook', 'instagram', 'tiktok', 'whatsapp', 
                'website', 'walk_in', 'referral', 'other'
            ]),
        ];
        
        foreach ($defaults as $key => $value) {
            $wpdb->replace($wpdb->prefix . 'sf_cogs_settings', [
                'tenant_id' => $tenant_id,
                'setting_key' => $key,
                'setting_value' => $value,
                'updated_at' => current_time('mysql'),
            ]);
        }
    }
}
