<?php
/**
 * SystemForce ERP Database Schema - Multi-Tenant
 * 
 * All tables include tenant_id for complete data isolation.
 * Foreign keys reference tenant-specific data only.
 */

if (!defined('ABSPATH')) exit;

class SF_Database {
    
    /**
     * Create all database tables on plugin activation
     */
    public static function activate() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. TENANTS TABLE (Master table - no tenant_id)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_tenants (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            slug VARCHAR(100) NOT NULL UNIQUE,
            domain VARCHAR(255) DEFAULT NULL,
            logo_url VARCHAR(500) DEFAULT NULL,
            primary_color VARCHAR(20) DEFAULT '#f97316',
            secondary_color VARCHAR(20) DEFAULT '#1e3a5f',
            currency VARCHAR(10) DEFAULT 'NGN',
            timezone VARCHAR(50) DEFAULT 'Africa/Lagos',
            address TEXT DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            email VARCHAR(255) DEFAULT NULL,
            order_prefix VARCHAR(10) DEFAULT 'ORD',
            status ENUM('active', 'suspended', 'trial', 'cancelled') DEFAULT 'active',
            plan ENUM('starter', 'growth', 'enterprise') DEFAULT 'starter',
            max_users INT DEFAULT 10,
            max_orders_per_month INT DEFAULT 1000,
            trial_ends_at DATETIME DEFAULT NULL,
            subscription_ends_at DATETIME DEFAULT NULL,
            settings LONGTEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_slug (slug),
            KEY idx_status (status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. TENANT USERS MAPPING
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_tenant_users (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            role VARCHAR(50) NOT NULL,
            is_owner TINYINT(1) DEFAULT 0,
            invited_by BIGINT UNSIGNED DEFAULT NULL,
            joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_active_at DATETIME DEFAULT NULL,
            permissions LONGTEXT DEFAULT NULL,
            status ENUM('active', 'suspended', 'pending') DEFAULT 'active',
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_user (tenant_id, user_id),
            KEY idx_tenant (tenant_id),
            KEY idx_user (user_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2.5 USER SESSIONS (JWT refresh token tracking)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_sessions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id VARCHAR(64) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            tenant_id BIGINT UNSIGNED NOT NULL,
            token_family VARCHAR(64) NOT NULL,
            refresh_token_hash VARCHAR(255) NOT NULL,
            device_info LONGTEXT DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            last_active_at DATETIME DEFAULT NULL,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_session (session_id),
            KEY idx_user (user_id),
            KEY idx_tenant_user (tenant_id, user_id),
            KEY idx_family (token_family),
            KEY idx_expires (expires_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. PRODUCTS TABLE
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_products (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT DEFAULT NULL,
            category VARCHAR(100) DEFAULT NULL,
            cost_price DECIMAL(12,2) DEFAULT 0,
            selling_price DECIMAL(12,2) NOT NULL,
            weight DECIMAL(8,2) DEFAULT NULL,
            image_url VARCHAR(500) DEFAULT NULL,
            status ENUM('active', 'inactive', 'discontinued') DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_sku (tenant_id, sku),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. PACKAGES (Product bundles/offers)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_packages (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT DEFAULT NULL,
            products JSON DEFAULT NULL,
            price DECIMAL(12,2) NOT NULL,
            compare_price DECIMAL(12,2) DEFAULT NULL,
            shipping_fee DECIMAL(10,2) DEFAULT 0,
            da_fee DECIMAL(10,2) DEFAULT 0,
            telesales_commission DECIMAL(10,2) DEFAULT 0,
            image_url VARCHAR(500) DEFAULT NULL,
            status ENUM('active', 'inactive') DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. CUSTOMERS TABLE
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_customers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            phone VARCHAR(20) NOT NULL,
            name VARCHAR(255) DEFAULT NULL,
            email VARCHAR(255) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            city VARCHAR(100) DEFAULT NULL,
            state VARCHAR(100) DEFAULT NULL,
            lga VARCHAR(100) DEFAULT NULL,
            landmark TEXT DEFAULT NULL,
            alt_phone VARCHAR(20) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            tags JSON DEFAULT NULL,
            total_orders INT DEFAULT 0,
            total_spent DECIMAL(12,2) DEFAULT 0,
            last_order_at DATETIME DEFAULT NULL,
            status ENUM('active', 'blacklisted', 'vip') DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_phone (tenant_id, phone),
            KEY idx_tenant (tenant_id),
            KEY idx_state (tenant_id, state)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. DELIVERY AGENTS TABLE
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_delivery_agents (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            hub_code VARCHAR(20) NOT NULL,
            name VARCHAR(255) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            email VARCHAR(255) DEFAULT NULL,
            state VARCHAR(100) NOT NULL,
            lga VARCHAR(100) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            bank_name VARCHAR(100) DEFAULT NULL,
            account_number VARCHAR(20) DEFAULT NULL,
            account_name VARCHAR(255) DEFAULT NULL,
            base_fee DECIMAL(10,2) DEFAULT 0,
            fee_per_km DECIMAL(10,2) DEFAULT 0,
            current_balance DECIMAL(12,2) DEFAULT 0,
            total_earnings DECIMAL(12,2) DEFAULT 0,
            total_deliveries INT DEFAULT 0,
            current_dsr DECIMAL(5,2) DEFAULT 0,
            is_frozen TINYINT(1) DEFAULT 0,
            frozen_reason TEXT DEFAULT NULL,
            status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
            verified_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_hub (tenant_id, hub_code),
            KEY idx_tenant (tenant_id),
            KEY idx_state (tenant_id, state),
            KEY idx_status (tenant_id, status),
            KEY idx_user (user_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. ORDERS TABLE (Core table)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_orders (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_number VARCHAR(50) NOT NULL,
            customer_id BIGINT UNSIGNED DEFAULT NULL,
            customer_name VARCHAR(255) NOT NULL,
            customer_phone VARCHAR(20) NOT NULL,
            customer_email VARCHAR(255) DEFAULT NULL,
            customer_address TEXT NOT NULL,
            customer_city VARCHAR(100) DEFAULT NULL,
            customer_state VARCHAR(100) NOT NULL,
            customer_lga VARCHAR(100) DEFAULT NULL,
            customer_landmark TEXT DEFAULT NULL,
            package_id BIGINT UNSIGNED DEFAULT NULL,
            product_details JSON DEFAULT NULL,
            quantity INT DEFAULT 1,
            subtotal DECIMAL(12,2) DEFAULT 0,
            shipping_fee DECIMAL(10,2) DEFAULT 0,
            discount DECIMAL(10,2) DEFAULT 0,
            total_amount DECIMAL(12,2) NOT NULL,
            payment_method ENUM('cod', 'transfer', 'card', 'pos') DEFAULT 'cod',
            payment_status ENUM('pending', 'partial', 'paid', 'refunded') DEFAULT 'pending',
            amount_paid DECIMAL(12,2) DEFAULT 0,
            da_fee DECIMAL(10,2) DEFAULT 0,
            telesales_commission DECIMAL(10,2) DEFAULT 0,
            status ENUM('pending', 'called', 'confirmed', 'assigned', 'in_transit', 'delivered', 'returned', 'cancelled', 'rescheduled') DEFAULT 'pending',
            telesales_id BIGINT UNSIGNED DEFAULT NULL,
            da_id BIGINT UNSIGNED DEFAULT NULL,
            assigned_at DATETIME DEFAULT NULL,
            picked_up_at DATETIME DEFAULT NULL,
            delivered_at DATETIME DEFAULT NULL,
            delivery_proof_url VARCHAR(500) DEFAULT NULL,
            delivery_notes TEXT DEFAULT NULL,
            cancel_reason TEXT DEFAULT NULL,
            return_reason TEXT DEFAULT NULL,
            source VARCHAR(50) DEFAULT 'manual',
            utm_source VARCHAR(100) DEFAULT NULL,
            utm_medium VARCHAR(100) DEFAULT NULL,
            utm_campaign VARCHAR(100) DEFAULT NULL,
            utm_content VARCHAR(255) DEFAULT NULL,
            landing_page VARCHAR(500) DEFAULT NULL,
            ip_address VARCHAR(50) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_order (tenant_id, order_number),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_customer (tenant_id, customer_phone),
            KEY idx_telesales (tenant_id, telesales_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_date (tenant_id, created_at),
            KEY idx_utm (tenant_id, utm_source, utm_campaign)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. ORDER STATUS HISTORY
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_order_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(50) NOT NULL,
            notes TEXT DEFAULT NULL,
            changed_by BIGINT UNSIGNED DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_order (tenant_id, order_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 9. CALL LOGS (Telesales)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_call_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            customer_id BIGINT UNSIGNED DEFAULT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            phone VARCHAR(20) NOT NULL,
            direction ENUM('outbound', 'inbound') DEFAULT 'outbound',
            outcome ENUM('answered', 'no_answer', 'busy', 'wrong_number', 'callback', 'confirmed', 'cancelled') NOT NULL,
            duration INT DEFAULT 0,
            notes TEXT DEFAULT NULL,
            recording_url VARCHAR(500) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_order (tenant_id, order_id),
            KEY idx_user (tenant_id, user_id),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 10. INVENTORY TABLE
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_inventory (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            location_type ENUM('central', 'hub', 'da') DEFAULT 'central',
            location_id BIGINT UNSIGNED DEFAULT NULL,
            quantity INT NOT NULL DEFAULT 0,
            reserved INT DEFAULT 0,
            reorder_level INT DEFAULT 10,
            last_counted_at DATETIME DEFAULT NULL,
            last_counted_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_location (tenant_id, product_id, location_type, location_id),
            KEY idx_tenant (tenant_id),
            KEY idx_product (tenant_id, product_id),
            KEY idx_low_stock (tenant_id, quantity, reorder_level)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 11. STOCK MOVEMENTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_stock_movements (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            movement_type ENUM('receive', 'dispatch', 'transfer', 'adjustment', 'return', 'damage', 'sale') NOT NULL,
            quantity INT NOT NULL,
            from_location_type VARCHAR(20) DEFAULT NULL,
            from_location_id BIGINT UNSIGNED DEFAULT NULL,
            to_location_type VARCHAR(20) DEFAULT NULL,
            to_location_id BIGINT UNSIGNED DEFAULT NULL,
            reference_type VARCHAR(50) DEFAULT NULL,
            reference_id BIGINT UNSIGNED DEFAULT NULL,
            batch_number VARCHAR(100) DEFAULT NULL,
            unit_cost DECIMAL(10,2) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_product (tenant_id, product_id),
            KEY idx_type (tenant_id, movement_type),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 12. TRIPS (DA delivery trips)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_trips (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            delivery_ids JSON NOT NULL,
            total_orders INT DEFAULT 0,
            delivered_orders INT DEFAULT 0,
            total_amount DECIMAL(12,2) DEFAULT 0,
            collected_amount DECIMAL(12,2) DEFAULT 0,
            started_at DATETIME NOT NULL,
            ended_at DATETIME DEFAULT NULL,
            start_location JSON DEFAULT NULL,
            end_location JSON DEFAULT NULL,
            distance_km DECIMAL(8,2) DEFAULT NULL,
            status ENUM('active', 'completed', 'cancelled') DEFAULT 'active',
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_date (tenant_id, started_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 13. ROUTES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_routes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            state VARCHAR(100) NOT NULL,
            lgas JSON DEFAULT NULL,
            da_id BIGINT UNSIGNED DEFAULT NULL,
            priority INT DEFAULT 0,
            status ENUM('active', 'inactive') DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_state (tenant_id, state)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 14. FRIDAY AUDITS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_friday_audits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            auditor_id BIGINT UNSIGNED NOT NULL,
            audit_date DATE NOT NULL,
            expected_cash DECIMAL(12,2) DEFAULT 0,
            actual_cash DECIMAL(12,2) DEFAULT 0,
            cash_difference DECIMAL(12,2) DEFAULT 0,
            expected_stock JSON DEFAULT NULL,
            actual_stock JSON DEFAULT NULL,
            stock_discrepancies JSON DEFAULT NULL,
            has_discrepancy TINYINT(1) DEFAULT 0,
            photo_urls JSON DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            status ENUM('pending', 'reviewed', 'resolved', 'escalated') DEFAULT 'pending',
            reviewed_by BIGINT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_date (tenant_id, audit_date),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 15. DISCREPANCIES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_discrepancies (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            audit_id BIGINT UNSIGNED DEFAULT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            type ENUM('cash_shortage', 'cash_excess', 'stock_shortage', 'stock_excess', 'other') NOT NULL,
            amount DECIMAL(12,2) DEFAULT 0,
            product_id BIGINT UNSIGNED DEFAULT NULL,
            quantity INT DEFAULT 0,
            description TEXT DEFAULT NULL,
            evidence_urls JSON DEFAULT NULL,
            status ENUM('open', 'investigating', 'resolved', 'written_off', 'recovered') DEFAULT 'open',
            resolution TEXT DEFAULT NULL,
            resolved_by BIGINT UNSIGNED DEFAULT NULL,
            resolved_at DATETIME DEFAULT NULL,
            recovery_amount DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 16. REMITTANCES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_remittances (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            batch_number VARCHAR(50) NOT NULL,
            order_ids JSON NOT NULL,
            expected_amount DECIMAL(12,2) NOT NULL,
            remitted_amount DECIMAL(12,2) DEFAULT 0,
            difference DECIMAL(12,2) DEFAULT 0,
            payment_method VARCHAR(50) DEFAULT NULL,
            payment_reference VARCHAR(100) DEFAULT NULL,
            bank_name VARCHAR(100) DEFAULT NULL,
            status ENUM('pending', 'partial', 'completed', 'disputed') DEFAULT 'pending',
            verified_by BIGINT UNSIGNED DEFAULT NULL,
            verified_at DATETIME DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_status (tenant_id, status),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 17. DA PAYMENTS (Paying DAs their fees)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_payments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            total_deliveries INT DEFAULT 0,
            gross_amount DECIMAL(12,2) NOT NULL,
            deductions DECIMAL(12,2) DEFAULT 0,
            deduction_details JSON DEFAULT NULL,
            net_amount DECIMAL(12,2) NOT NULL,
            payment_method VARCHAR(50) DEFAULT NULL,
            payment_reference VARCHAR(100) DEFAULT NULL,
            status ENUM('pending', 'processing', 'paid', 'failed') DEFAULT 'pending',
            paid_at DATETIME DEFAULT NULL,
            paid_by BIGINT UNSIGNED DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 18. RECOVERIES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_recoveries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            discrepancy_id BIGINT UNSIGNED DEFAULT NULL,
            amount DECIMAL(12,2) NOT NULL,
            recovery_type ENUM('salary_deduction', 'cash', 'transfer', 'other') NOT NULL,
            reference VARCHAR(100) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            recovered_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 19. APPROVALS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_approvals (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            type ENUM('refund', 'discount', 'write_off', 'expense', 'adjustment', 'other') NOT NULL,
            reference_type VARCHAR(50) DEFAULT NULL,
            reference_id BIGINT UNSIGNED DEFAULT NULL,
            amount DECIMAL(12,2) DEFAULT 0,
            reason TEXT NOT NULL,
            requested_by BIGINT UNSIGNED NOT NULL,
            status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            rejection_reason TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_type (tenant_id, type)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 20. ESCALATIONS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_escalations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            type ENUM('customer_complaint', 'da_issue', 'payment_dispute', 'fraud', 'other') NOT NULL,
            priority ENUM('low', 'medium', 'high', 'critical') DEFAULT 'medium',
            reference_type VARCHAR(50) DEFAULT NULL,
            reference_id BIGINT UNSIGNED DEFAULT NULL,
            subject VARCHAR(255) NOT NULL,
            description TEXT NOT NULL,
            reported_by BIGINT UNSIGNED NOT NULL,
            assigned_to BIGINT UNSIGNED DEFAULT NULL,
            status ENUM('open', 'in_progress', 'resolved', 'closed') DEFAULT 'open',
            resolution TEXT DEFAULT NULL,
            resolved_by BIGINT UNSIGNED DEFAULT NULL,
            resolved_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_priority (tenant_id, priority)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 21. PRODUCTIVITY/ATTENDANCE
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_productivity (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            work_date DATE NOT NULL,
            clock_in DATETIME DEFAULT NULL,
            clock_out DATETIME DEFAULT NULL,
            clock_in_location JSON DEFAULT NULL,
            clock_out_location JSON DEFAULT NULL,
            break_minutes INT DEFAULT 0,
            total_hours DECIMAL(5,2) DEFAULT 0,
            orders_processed INT DEFAULT 0,
            calls_made INT DEFAULT 0,
            deliveries_made INT DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_user_date (tenant_id, user_id, work_date),
            KEY idx_tenant (tenant_id),
            KEY idx_date (tenant_id, work_date)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 22. LEAVE REQUESTS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_leave_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            leave_type ENUM('annual', 'sick', 'emergency', 'unpaid', 'other') NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days INT NOT NULL,
            reason TEXT DEFAULT NULL,
            status ENUM('pending', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            rejection_reason TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_user (tenant_id, user_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 23. PAYROLL
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_payroll (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            pay_period VARCHAR(20) NOT NULL,
            basic_salary DECIMAL(12,2) DEFAULT 0,
            commissions DECIMAL(12,2) DEFAULT 0,
            bonuses DECIMAL(12,2) DEFAULT 0,
            deductions DECIMAL(12,2) DEFAULT 0,
            deduction_details JSON DEFAULT NULL,
            net_pay DECIMAL(12,2) NOT NULL,
            payment_method VARCHAR(50) DEFAULT NULL,
            payment_reference VARCHAR(100) DEFAULT NULL,
            status ENUM('pending', 'processing', 'paid', 'failed') DEFAULT 'pending',
            paid_at DATETIME DEFAULT NULL,
            paid_by BIGINT UNSIGNED DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_user (tenant_id, user_id),
            KEY idx_period (tenant_id, pay_period)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 24. AUDIT LOG
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_audit_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            action VARCHAR(100) NOT NULL,
            entity_type VARCHAR(50) DEFAULT NULL,
            entity_id BIGINT UNSIGNED DEFAULT NULL,
            old_values JSON DEFAULT NULL,
            new_values JSON DEFAULT NULL,
            details TEXT DEFAULT NULL,
            ip_address VARCHAR(50) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_user (tenant_id, user_id),
            KEY idx_action (tenant_id, action),
            KEY idx_entity (tenant_id, entity_type, entity_id),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 25. SETTINGS (Tenant-specific)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_settings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            setting_key VARCHAR(100) NOT NULL,
            setting_value LONGTEXT DEFAULT NULL,
            autoload TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_key (tenant_id, setting_key),
            KEY idx_autoload (tenant_id, autoload)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 26. NOTIFICATIONS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_notifications (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT DEFAULT NULL,
            action_url VARCHAR(500) DEFAULT NULL,
            is_read TINYINT(1) DEFAULT 0,
            read_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant_user (tenant_id, user_id),
            KEY idx_unread (tenant_id, user_id, is_read)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 27. WEBHOOKS (External Form Integration)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_webhooks (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            tenant_name VARCHAR(255) DEFAULT NULL,
            webhook_code VARCHAR(50) NOT NULL UNIQUE,
            webhook_url VARCHAR(500) DEFAULT NULL,
            api_key VARCHAR(100) DEFAULT NULL,
            order_prefix VARCHAR(10) DEFAULT 'ORD',
            field_mappings JSON DEFAULT NULL,
            status ENUM('active', 'inactive') DEFAULT 'active',
            requests_count INT DEFAULT 0,
            last_request_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_code (webhook_code),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 28. PARTIAL LEADS (Webhook Captured Leads)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_partial_leads (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id VARCHAR(50) NOT NULL,
            name VARCHAR(255) DEFAULT NULL,
            phone VARCHAR(20) NOT NULL,
            email VARCHAR(255) DEFAULT NULL,
            package JSON DEFAULT NULL,
            address TEXT DEFAULT NULL,
            state VARCHAR(100) DEFAULT NULL,
            lga VARCHAR(100) DEFAULT NULL,
            landmark TEXT DEFAULT NULL,
            amount DECIMAL(12,2) DEFAULT NULL,
            status ENUM('partial', 'complete', 'converted', 'abandoned') DEFAULT 'partial',
            progress ENUM('phone_captured', 'name_captured', 'package_selected', 'address_captured', 'completed') DEFAULT 'phone_captured',
            source VARCHAR(50) DEFAULT 'webhook',
            utm_source VARCHAR(100) DEFAULT NULL,
            utm_medium VARCHAR(100) DEFAULT NULL,
            utm_campaign VARCHAR(100) DEFAULT NULL,
            converted_order_id BIGINT UNSIGNED DEFAULT NULL,
            converted_at DATETIME DEFAULT NULL,
            raw_data JSON DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_phone (tenant_id, phone),
            KEY idx_order (tenant_id, order_id),
            KEY idx_status (tenant_id, status),
            KEY idx_progress (tenant_id, progress),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 29. WEBHOOK LOGS (Request Tracking)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_webhook_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            webhook_code VARCHAR(50) NOT NULL,
            request_data JSON DEFAULT NULL,
            response_status VARCHAR(20) DEFAULT NULL,
            response_message TEXT DEFAULT NULL,
            ip_address VARCHAR(50) DEFAULT NULL,
            user_agent VARCHAR(500) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_code (webhook_code),
            KEY idx_date (tenant_id, created_at)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 30. CONNECTED SITES (Form Tracker Installations)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_connected_sites (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            webhook_code VARCHAR(50) NOT NULL,
            site_url VARCHAR(500) NOT NULL,
            site_name VARCHAR(255) DEFAULT NULL,
            plugin_version VARCHAR(20) DEFAULT '1.0.0',
            wordpress_version VARCHAR(20) DEFAULT NULL,
            tracking_enabled TINYINT(1) DEFAULT 1,
            status ENUM('active', 'inactive', 'disconnected') DEFAULT 'active',
            leads_captured INT DEFAULT 0,
            last_seen_at DATETIME DEFAULT NULL,
            connected_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_site (tenant_id, site_url),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 31. CAMPAIGNS (Marketing)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_campaigns (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            platform VARCHAR(50) DEFAULT 'Facebook',
            utm_source VARCHAR(100) DEFAULT NULL,
            utm_medium VARCHAR(100) DEFAULT NULL,
            utm_campaign VARCHAR(100) DEFAULT NULL,
            daily_budget DECIMAL(12,2) DEFAULT 0,
            total_spend DECIMAL(12,2) DEFAULT 0,
            status ENUM('active', 'paused', 'ended') DEFAULT 'active',
            start_date DATE DEFAULT NULL,
            end_date DATE DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_status (tenant_id, status),
            KEY idx_utm (tenant_id, utm_campaign)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 32. FRAUD FLAGS (Staff Investigation)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_fraud_flags (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            staff_id BIGINT UNSIGNED NOT NULL,
            staff_type ENUM('telesales', 'delivery_agent', 'other') DEFAULT 'other',
            reason TEXT NOT NULL,
            alert_reference VARCHAR(100) DEFAULT NULL,
            evidence JSON DEFAULT NULL,
            flagged_by BIGINT UNSIGNED NOT NULL,
            status ENUM('pending', 'investigating', 'confirmed', 'cleared') DEFAULT 'pending',
            resolution_notes TEXT DEFAULT NULL,
            resolved_by BIGINT UNSIGNED DEFAULT NULL,
            resolved_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_staff (tenant_id, staff_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_campaigns (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            platform VARCHAR(50) DEFAULT NULL,
            utm_source VARCHAR(100) DEFAULT NULL,
            utm_medium VARCHAR(100) DEFAULT NULL,
            utm_campaign VARCHAR(100) DEFAULT NULL,
            budget DECIMAL(12,2) DEFAULT 0,
            spent DECIMAL(12,2) DEFAULT 0,
            leads INT DEFAULT 0,
            conversions INT DEFAULT 0,
            revenue DECIMAL(12,2) DEFAULT 0,
            start_date DATE DEFAULT NULL,
            end_date DATE DEFAULT NULL,
            status ENUM('active', 'paused', 'completed') DEFAULT 'active',
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_utm (tenant_id, utm_source, utm_campaign),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 33. AGENT PERFORMANCE (Leaderboard tracking)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_agent_performance (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            agent_id BIGINT UNSIGNED NOT NULL,
            agent_code VARCHAR(10) DEFAULT NULL,
            orders_assigned INT DEFAULT 0,
            orders_confirmed INT DEFAULT 0,
            orders_delivered INT DEFAULT 0,
            orders_cancelled INT DEFAULT 0,
            success_rate DECIMAL(5,2) DEFAULT 0,
            current_tier ENUM('HIGH', 'STANDARD', 'TRAINING') DEFAULT 'STANDARD',
            weeks_below_threshold INT DEFAULT 0,
            last_rate DECIMAL(5,2) DEFAULT 0,
            total_revenue DECIMAL(12,2) DEFAULT 0,
            total_commission DECIMAL(12,2) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_agent (tenant_id, agent_id),
            KEY idx_tenant (tenant_id),
            KEY idx_code (tenant_id, agent_code),
            KEY idx_tier (tenant_id, current_tier)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 34. CUSTOMER RETENTION FOLLOW-UPS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_retention_followups (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            followup_day INT NOT NULL,
            scheduled_date DATE NOT NULL,
            status ENUM('scheduled', 'sent', 'responded', 'converted', 'skipped') DEFAULT 'scheduled',
            sent_date DATETIME DEFAULT NULL,
            response TEXT DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            sent_via ENUM('whatsapp', 'sms', 'email', 'manual') DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_customer (tenant_id, customer_id),
            KEY idx_scheduled (tenant_id, status, scheduled_date),
            KEY idx_day (tenant_id, followup_day)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 35. STOCK AUDITS (Friday audits)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_stock_audits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            system_quantity INT DEFAULT 0,
            reported_quantity INT DEFAULT 0,
            discrepancy INT DEFAULT 0,
            photo_url VARCHAR(500) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            audit_date DATE NOT NULL,
            submitted_by BIGINT UNSIGNED DEFAULT NULL,
            submitted_at DATETIME DEFAULT NULL,
            reviewed_by BIGINT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            review_status ENUM('pending', 'approved', 'flagged', 'resolved') DEFAULT 'pending',
            resolution_notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_da (tenant_id, da_id),
            KEY idx_date (tenant_id, audit_date),
            KEY idx_status (tenant_id, review_status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 36. POS TRANSACTIONS (Moniepoint tracking)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_pos_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            transaction_ref VARCHAR(100) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            narration VARCHAR(255) DEFAULT NULL,
            payment_method VARCHAR(50) DEFAULT 'pos',
            terminal_id VARCHAR(50) DEFAULT NULL,
            status ENUM('pending', 'verified', 'failed', 'disputed') DEFAULT 'pending',
            verified_at DATETIME DEFAULT NULL,
            raw_response LONGTEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_transaction_ref (transaction_ref),
            KEY idx_tenant (tenant_id),
            KEY idx_order (tenant_id, order_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 37. WHATSAPP MESSAGE LOG
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_whatsapp_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            phone VARCHAR(20) NOT NULL,
            message_type VARCHAR(50) DEFAULT NULL,
            template_name VARCHAR(100) DEFAULT NULL,
            message_text TEXT DEFAULT NULL,
            direction ENUM('outbound', 'inbound') DEFAULT 'outbound',
            status ENUM('queued', 'sent', 'delivered', 'read', 'failed') DEFAULT 'queued',
            error_message TEXT DEFAULT NULL,
            external_id VARCHAR(100) DEFAULT NULL,
            related_type VARCHAR(50) DEFAULT NULL,
            related_id BIGINT UNSIGNED DEFAULT NULL,
            sent_at DATETIME DEFAULT NULL,
            delivered_at DATETIME DEFAULT NULL,
            read_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_phone (tenant_id, phone),
            KEY idx_status (tenant_id, status),
            KEY idx_related (tenant_id, related_type, related_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // ADD COLUMNS TO EXISTING TABLES
        // =====================================================
        
        // Add agent_code and badge columns to tenant_users
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_tenant_users 
            ADD COLUMN IF NOT EXISTS agent_code VARCHAR(10) DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS badge_emoji VARCHAR(10) DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS badge_color VARCHAR(20) DEFAULT NULL");
        
        // Add index for agent_code
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_tenant_users 
            ADD INDEX IF NOT EXISTS idx_agent_code (tenant_id, agent_code)");
        
        // Add is_locked column to orders (row locking after delivery)
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_orders 
            ADD COLUMN IF NOT EXISTS is_locked TINYINT(1) DEFAULT 0,
            ADD COLUMN IF NOT EXISTS locked_at DATETIME DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS locked_reason VARCHAR(100) DEFAULT NULL");
        
        // Add Profit First allocation tracking to orders
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_orders 
            ADD COLUMN IF NOT EXISTS pf_allocation_batch_id BIGINT UNSIGNED DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS pf_allocated_at DATETIME DEFAULT NULL");
        
        // Add revenue recognition and COGS tracking to orders (Phase 3)
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_orders 
            ADD COLUMN IF NOT EXISTS revenue_recognized TINYINT(1) DEFAULT 0,
            ADD COLUMN IF NOT EXISTS revenue_recognized_at DATETIME DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS cogs_booked TINYINT(1) DEFAULT 0,
            ADD COLUMN IF NOT EXISTS cogs_amount DECIMAL(14,2) DEFAULT NULL");
        
        // Add retention_status to customers
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sf_customers 
            ADD COLUMN IF NOT EXISTS retention_status ENUM('active', 'engaged', 'at_risk', 'lapsed', 'lost', 'vip') DEFAULT 'active',
            ADD COLUMN IF NOT EXISTS first_order_at DATETIME DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS days_since_order INT DEFAULT 0");
        
        // =====================================================
        // PROFIT FIRST TABLES (v4.0.0)
        // =====================================================
        SF_ProfitFirst_Schema::create_tables();
        
        // =====================================================
        // CASH LEDGER TABLES (v4.1.0)
        // =====================================================
        SF_Ledger_Schema::create_tables();
        
        // =====================================================
        // INVOICE TABLES (v4.2.0)
        // =====================================================
        SF_Invoice_Schema::create_tables();
        
        // =====================================================
        // COGS TABLES (v4.3.0)
        // =====================================================
        SF_COGS_Schema::create_tables();
        
        // =====================================================
        // P&L TABLES (v4.4.0)
        // =====================================================
        SF_PL_Schema::create_tables();
        
        // =====================================================
        // CASH FLOW TABLES (v4.5.0)
        // =====================================================
        SF_CashFlow_Schema::create_tables();
        
        // =====================================================
        // BALANCE SHEET TABLES (v4.6.0)
        // =====================================================
        SF_BalanceSheet_Schema::create_tables();
        
        // =====================================================
        // TAX MODULE TABLES (v4.7.0)
        // =====================================================
        SF_Tax_Schema::create_tables();
        
        // =====================================================
        // CAPITAL & LOANS TABLES (v4.8.0)
        // =====================================================
        SF_Capital_Schema::create_tables();
        
        // =====================================================
        // OPERATING COST TABLES (v4.9.0)
        // =====================================================
        SF_OpCost_Schema::create_tables();
        
        // =====================================================
        // INVENTORY FINANCIAL TABLES (v4.10.0)
        // =====================================================
        SF_InvFinance_Schema::create_tables();
        
        // =====================================================
        // FINANCIAL CONTROLS TABLES (v4.11.0)
        // =====================================================
        SF_FinControls_Schema::create_tables();
        
        // =====================================================
        // REVENUE RECOGNITION TABLES (v4.12.0)
        // =====================================================
        SF_RevRec_Schema::create_tables();
        
        // =====================================================
        // PHASE 1 COD DECENTRALIZED INVENTORY TABLES (v5.0.0)
        // =====================================================
        SF_Inventory_Schema::create_tables();
        
        // =====================================================
        // PHASE 3 INTELLIGENCE LAYER - FORECASTING (v5.0.0)
        // =====================================================
        SF_Stock_Forecast::create_tables();
        
        // =====================================================
        // PHASE 3 INTELLIGENCE LAYER - CASH REPLENISHMENT (v5.0.0)
        // =====================================================
        SF_Replenishment_Engine::create_tables();
        
        // =====================================================
        // PHASE 3 INTELLIGENCE LAYER - MARGIN ANALYTICS (v5.0.0)
        // =====================================================
        SF_Margin_Analytics::create_tables();
        
        // =====================================================
        // PHASE 3 INTELLIGENCE LAYER - RISK SCORING (v5.0.0)
        // =====================================================
        SF_Risk_Scoring::create_tables();
        
        // Create default tenant if none exists
        self::create_default_tenant();
        
        // Initialize roles
        SF_Roles::init();
        
        // Update version
        update_option('sf_version', SF_VERSION);
    }
    
    /**
     * Create default tenant for existing installations
     */
    private static function create_default_tenant() {
        global $wpdb;
        
        $exists = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants");
        
        if ($exists == 0) {
            $wpdb->insert($wpdb->prefix . 'sf_tenants', array(
                'name' => get_bloginfo('name') ?: 'Default Business',
                'slug' => 'default',
                'email' => get_option('admin_email'),
                'status' => 'active',
                'plan' => 'enterprise',
                'max_users' => 999,
                'max_orders_per_month' => 999999,
                'created_at' => current_time('mysql'),
            ));
            
            $tenant_id = $wpdb->insert_id;
            
            // Assign admin user to default tenant
            $admin_id = get_option('admin_user_id', 1);
            $wpdb->insert($wpdb->prefix . 'sf_tenant_users', array(
                'tenant_id' => $tenant_id,
                'user_id' => $admin_id,
                'role' => 'administrator',
                'is_owner' => 1,
                'joined_at' => current_time('mysql'),
                'status' => 'active',
            ));
            
            // Also store in user meta for backward compatibility
            update_user_meta($admin_id, 'sf_tenant_id', $tenant_id);
            
            // Initialize Profit First accounts for default tenant
            SF_ProfitFirst_Schema::initialize_tenant_accounts($tenant_id);
            
            // Initialize Chart of Accounts for default tenant
            SF_Ledger_Schema::initialize_chart_of_accounts($tenant_id);
            
            // Initialize Invoice settings for default tenant
            SF_Invoice_Schema::initialize_tenant_invoice_settings($tenant_id);
            
            // Initialize COGS settings for default tenant
            SF_COGS_Schema::initialize_tenant_settings($tenant_id);
            
            // Initialize P&L account mappings for default tenant
            SF_PL_Schema::initialize_account_mappings($tenant_id);
            
            // Initialize Cash Flow settings for default tenant
            SF_CashFlow_Schema::initialize_tenant_settings($tenant_id);
            
            // Initialize Balance Sheet account mappings for default tenant
            SF_BalanceSheet_Schema::initialize_account_mappings($tenant_id);
            SF_BalanceSheet_Schema::initialize_retained_earnings($tenant_id);
            
            // Initialize Tax settings for default tenant
            SF_Tax_Schema::initialize_tenant_settings($tenant_id);
            
            // Initialize Capital & Loans settings for default tenant
            SF_Capital_Schema::initialize_tenant_settings($tenant_id);
            
            // Initialize Operating Cost defaults for default tenant
            SF_OpCost_Schema::initialize_default_departments($tenant_id);
            SF_OpCost_Schema::initialize_default_categories($tenant_id);
            
            // Initialize Inventory Financial settings for default tenant
            SF_InvFinance_Schema::initialize_tenant_settings($tenant_id);
            
            // Initialize Financial Controls settings for default tenant
            SF_FinControls_Schema::initialize_tenant_settings($tenant_id);
            
            // Initialize Revenue Recognition rules for default tenant
            SF_RevRec_Schema::initialize_tenant_rules($tenant_id);
        } else {
            // Initialize Profit First accounts for existing tenants that don't have them
            $tenants = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}sf_tenants");
            foreach ($tenants as $tenant_id) {
                $has_accounts = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_pf_accounts WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_accounts) {
                    SF_ProfitFirst_Schema::initialize_tenant_accounts($tenant_id);
                }
                
                // Initialize Chart of Accounts for existing tenants
                $has_ledger = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_ledger_accounts WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_ledger) {
                    SF_Ledger_Schema::initialize_chart_of_accounts($tenant_id);
                }
                
                // Initialize Invoice settings for existing tenants
                $has_sequences = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_invoice_sequences WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_sequences) {
                    SF_Invoice_Schema::initialize_tenant_invoice_settings($tenant_id);
                }
                
                // Initialize COGS settings for existing tenants
                $has_cogs = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_cogs_settings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_cogs) {
                    SF_COGS_Schema::initialize_tenant_settings($tenant_id);
                }
                
                // Initialize P&L account mappings for existing tenants
                $has_pl_mappings = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_pl_account_mappings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_pl_mappings) {
                    SF_PL_Schema::initialize_account_mappings($tenant_id);
                }
                
                // Initialize Cash Flow settings for existing tenants
                $has_cashflow = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_cashflow_settings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_cashflow) {
                    SF_CashFlow_Schema::initialize_tenant_settings($tenant_id);
                }
                
                // Initialize Balance Sheet mappings for existing tenants
                $has_bs_mappings = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_bs_account_mappings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_bs_mappings) {
                    SF_BalanceSheet_Schema::initialize_account_mappings($tenant_id);
                    SF_BalanceSheet_Schema::initialize_retained_earnings($tenant_id);
                }
                
                // Initialize Tax settings for existing tenants
                $has_tax_settings = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_tax_settings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_tax_settings) {
                    SF_Tax_Schema::initialize_tenant_settings($tenant_id);
                }
                
                // Initialize Capital & Loans settings for existing tenants
                $has_capital_settings = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_loan_settings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_capital_settings) {
                    SF_Capital_Schema::initialize_tenant_settings($tenant_id);
                }
                
                // Initialize Operating Cost defaults for existing tenants
                $has_departments = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_departments WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_departments) {
                    SF_OpCost_Schema::initialize_default_departments($tenant_id);
                    SF_OpCost_Schema::initialize_default_categories($tenant_id);
                }
                
                // Initialize Inventory Financial settings for existing tenants
                $has_inv_settings = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_inventory_settings WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_inv_settings) {
                    SF_InvFinance_Schema::initialize_tenant_settings($tenant_id);
                }
                
                // Initialize Financial Controls settings for existing tenants
                $has_fin_controls = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_date_controls WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_fin_controls) {
                    SF_FinControls_Schema::initialize_tenant_settings($tenant_id);
                }
                
                // Initialize Revenue Recognition rules for existing tenants
                $has_rev_rules = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_revenue_rules WHERE tenant_id = %d",
                    $tenant_id
                ));
                if (!$has_rev_rules) {
                    SF_RevRec_Schema::initialize_tenant_rules($tenant_id);
                }
            }
        }
    }
    
    /**
     * Plugin deactivation
     */
    public static function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Get tenant ID for current user
     */
    public static function get_current_tenant_id() {
        $user_id = get_current_user_id();
        if (!$user_id) return null;
        
        global $wpdb;
        
        // Check tenant_users table first
        $tenant_id = $wpdb->get_var($wpdb->prepare(
            "SELECT tenant_id FROM {$wpdb->prefix}sf_tenant_users 
            WHERE user_id = %d AND status = 'active' 
            ORDER BY is_owner DESC LIMIT 1",
            $user_id
        ));
        
        if (!$tenant_id) {
            // Fallback to user meta
            $tenant_id = get_user_meta($user_id, 'sf_tenant_id', true);
        }
        
        return $tenant_id ?: 1;
    }
}
