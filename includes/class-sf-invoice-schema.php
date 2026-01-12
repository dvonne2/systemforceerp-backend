<?php
/**
 * SystemForce ERP - Invoice Database Schema
 * 
 * Tables for invoicing, credit notes, and payment tracking.
 * Implements Nigerian VAT and tax compliance.
 */

if (!defined('ABSPATH')) exit;

class SF_Invoice_Schema {
    
    /**
     * Create all invoice tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // =====================================================
        // 1. INVOICES (Sales Invoices)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_invoices (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            invoice_number VARCHAR(50) NOT NULL,
            invoice_type ENUM('sales', 'proforma', 'delivery', 'tax') DEFAULT 'sales',
            invoice_date DATE NOT NULL,
            due_date DATE DEFAULT NULL,
            
            -- Customer Info
            customer_id BIGINT UNSIGNED DEFAULT NULL,
            customer_name VARCHAR(255) NOT NULL,
            customer_email VARCHAR(255) DEFAULT NULL,
            customer_phone VARCHAR(50) DEFAULT NULL,
            customer_address TEXT DEFAULT NULL,
            customer_tax_id VARCHAR(50) DEFAULT NULL,
            
            -- Billing Address
            billing_address TEXT DEFAULT NULL,
            billing_city VARCHAR(100) DEFAULT NULL,
            billing_state VARCHAR(100) DEFAULT NULL,
            billing_country VARCHAR(100) DEFAULT 'Nigeria',
            
            -- Shipping Address (for delivery invoices)
            shipping_address TEXT DEFAULT NULL,
            shipping_city VARCHAR(100) DEFAULT NULL,
            shipping_state VARCHAR(100) DEFAULT NULL,
            
            -- Amounts
            subtotal DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            discount_amount DECIMAL(15,2) DEFAULT 0.00,
            discount_type ENUM('fixed', 'percentage') DEFAULT 'fixed',
            discount_percentage DECIMAL(5,2) DEFAULT 0.00,
            shipping_amount DECIMAL(15,2) DEFAULT 0.00,
            tax_amount DECIMAL(15,2) DEFAULT 0.00,
            vat_amount DECIMAL(15,2) DEFAULT 0.00,
            wht_amount DECIMAL(15,2) DEFAULT 0.00,
            total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            amount_paid DECIMAL(15,2) DEFAULT 0.00,
            balance_due DECIMAL(15,2) DEFAULT 0.00,
            
            -- Tax Details
            vat_rate DECIMAL(5,2) DEFAULT 7.50,
            vat_inclusive TINYINT(1) DEFAULT 0,
            wht_rate DECIMAL(5,2) DEFAULT 0.00,
            tax_exempt TINYINT(1) DEFAULT 0,
            tax_exemption_reason VARCHAR(255) DEFAULT NULL,
            
            -- Source Reference
            source_type VARCHAR(50) DEFAULT NULL,
            source_id BIGINT UNSIGNED DEFAULT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            order_number VARCHAR(50) DEFAULT NULL,
            
            -- Status & Workflow
            status ENUM('draft', 'sent', 'viewed', 'partial', 'paid', 'overdue', 'cancelled', 'refunded') DEFAULT 'draft',
            payment_status ENUM('unpaid', 'partial', 'paid', 'refunded') DEFAULT 'unpaid',
            sent_at DATETIME DEFAULT NULL,
            viewed_at DATETIME DEFAULT NULL,
            paid_at DATETIME DEFAULT NULL,
            cancelled_at DATETIME DEFAULT NULL,
            cancellation_reason TEXT DEFAULT NULL,
            
            -- Payment Terms
            payment_terms VARCHAR(100) DEFAULT 'Due on Receipt',
            payment_instructions TEXT DEFAULT NULL,
            
            -- Notes
            notes TEXT DEFAULT NULL,
            internal_notes TEXT DEFAULT NULL,
            terms_and_conditions TEXT DEFAULT NULL,
            footer_text TEXT DEFAULT NULL,
            
            -- Immutability (once finalized)
            is_finalized TINYINT(1) DEFAULT 0,
            finalized_at DATETIME DEFAULT NULL,
            finalized_by BIGINT UNSIGNED DEFAULT NULL,
            hash_signature VARCHAR(64) DEFAULT NULL,
            
            -- File
            pdf_url VARCHAR(500) DEFAULT NULL,
            pdf_generated_at DATETIME DEFAULT NULL,
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_invoice_number (tenant_id, invoice_number),
            KEY idx_tenant (tenant_id),
            KEY idx_customer (tenant_id, customer_id),
            KEY idx_order (tenant_id, order_id),
            KEY idx_status (tenant_id, status),
            KEY idx_date (tenant_id, invoice_date),
            KEY idx_due_date (tenant_id, due_date),
            KEY idx_payment_status (tenant_id, payment_status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 2. INVOICE LINE ITEMS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_invoice_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            invoice_id BIGINT UNSIGNED NOT NULL,
            line_number INT NOT NULL,
            
            -- Product Reference
            product_id BIGINT UNSIGNED DEFAULT NULL,
            variant_id BIGINT UNSIGNED DEFAULT NULL,
            sku VARCHAR(100) DEFAULT NULL,
            
            -- Item Details
            item_type ENUM('product', 'service', 'shipping', 'discount', 'tax', 'other') DEFAULT 'product',
            description TEXT NOT NULL,
            unit VARCHAR(50) DEFAULT 'pcs',
            
            -- Quantities & Pricing
            quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
            unit_price DECIMAL(15,2) NOT NULL,
            discount_amount DECIMAL(15,2) DEFAULT 0.00,
            discount_percentage DECIMAL(5,2) DEFAULT 0.00,
            tax_rate DECIMAL(5,2) DEFAULT 0.00,
            tax_amount DECIMAL(15,2) DEFAULT 0.00,
            line_total DECIMAL(15,2) NOT NULL,
            
            -- Cost tracking (for margin calculation)
            unit_cost DECIMAL(15,2) DEFAULT NULL,
            total_cost DECIMAL(15,2) DEFAULT NULL,
            
            -- Metadata
            metadata JSON DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_invoice (invoice_id),
            KEY idx_tenant (tenant_id),
            KEY idx_product (tenant_id, product_id),
            CONSTRAINT fk_invoice_items FOREIGN KEY (invoice_id) 
                REFERENCES {$wpdb->prefix}sf_invoices(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 3. CREDIT NOTES / REFUND NOTES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_credit_notes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            credit_note_number VARCHAR(50) NOT NULL,
            credit_note_type ENUM('refund', 'return', 'adjustment', 'discount', 'goodwill') DEFAULT 'refund',
            credit_note_date DATE NOT NULL,
            
            -- Reference to original invoice
            invoice_id BIGINT UNSIGNED NOT NULL,
            invoice_number VARCHAR(50) NOT NULL,
            
            -- Customer Info (copied from invoice)
            customer_id BIGINT UNSIGNED DEFAULT NULL,
            customer_name VARCHAR(255) NOT NULL,
            
            -- Amounts
            subtotal DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            tax_amount DECIMAL(15,2) DEFAULT 0.00,
            vat_amount DECIMAL(15,2) DEFAULT 0.00,
            total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            
            -- Reason
            reason TEXT NOT NULL,
            internal_notes TEXT DEFAULT NULL,
            
            -- Status
            status ENUM('draft', 'issued', 'applied', 'voided') DEFAULT 'draft',
            applied_to_invoice_id BIGINT UNSIGNED DEFAULT NULL,
            applied_at DATETIME DEFAULT NULL,
            refund_method ENUM('cash', 'transfer', 'credit', 'replacement') DEFAULT NULL,
            refund_reference VARCHAR(100) DEFAULT NULL,
            
            -- Immutability
            is_finalized TINYINT(1) DEFAULT 0,
            finalized_at DATETIME DEFAULT NULL,
            hash_signature VARCHAR(64) DEFAULT NULL,
            
            -- Audit
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_cn_number (tenant_id, credit_note_number),
            KEY idx_tenant (tenant_id),
            KEY idx_invoice (invoice_id),
            KEY idx_customer (tenant_id, customer_id),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 4. CREDIT NOTE ITEMS
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_credit_note_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            credit_note_id BIGINT UNSIGNED NOT NULL,
            line_number INT NOT NULL,
            
            -- Reference to original invoice item
            invoice_item_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Item Details
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
            unit_price DECIMAL(15,2) NOT NULL,
            tax_amount DECIMAL(15,2) DEFAULT 0.00,
            line_total DECIMAL(15,2) NOT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_credit_note (credit_note_id),
            KEY idx_tenant (tenant_id),
            CONSTRAINT fk_cn_items FOREIGN KEY (credit_note_id) 
                REFERENCES {$wpdb->prefix}sf_credit_notes(id) ON DELETE CASCADE
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 5. INVOICE PAYMENTS (Bank Trail)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_invoice_payments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            payment_reference VARCHAR(50) NOT NULL,
            
            -- Invoice Reference
            invoice_id BIGINT UNSIGNED NOT NULL,
            invoice_number VARCHAR(50) NOT NULL,
            
            -- Payment Details
            payment_date DATE NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            payment_method ENUM('cash', 'transfer', 'card', 'pos', 'cheque', 'mobile_money', 'credit_note', 'other') NOT NULL,
            payment_channel VARCHAR(100) DEFAULT NULL,
            
            -- Bank/Transaction Details
            bank_name VARCHAR(100) DEFAULT NULL,
            bank_account VARCHAR(50) DEFAULT NULL,
            transaction_reference VARCHAR(100) DEFAULT NULL,
            confirmation_code VARCHAR(100) DEFAULT NULL,
            
            -- Verification
            is_verified TINYINT(1) DEFAULT 0,
            verified_by BIGINT UNSIGNED DEFAULT NULL,
            verified_at DATETIME DEFAULT NULL,
            verification_notes TEXT DEFAULT NULL,
            
            -- Bank Reconciliation Link
            bank_account_id BIGINT UNSIGNED DEFAULT NULL,
            cash_transaction_id BIGINT UNSIGNED DEFAULT NULL,
            journal_entry_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('pending', 'confirmed', 'failed', 'reversed') DEFAULT 'pending',
            failure_reason TEXT DEFAULT NULL,
            
            -- Credit Note Application
            credit_note_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_payment_ref (tenant_id, payment_reference),
            KEY idx_tenant (tenant_id),
            KEY idx_invoice (invoice_id),
            KEY idx_date (tenant_id, payment_date),
            KEY idx_status (tenant_id, status),
            KEY idx_cash_tx (cash_transaction_id),
            KEY idx_journal (journal_entry_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 6. INVOICE SEQUENCES (For numbering)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_invoice_sequences (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            sequence_type ENUM('invoice', 'proforma', 'credit_note', 'delivery', 'receipt') NOT NULL,
            prefix VARCHAR(20) DEFAULT 'INV',
            current_number INT UNSIGNED NOT NULL DEFAULT 0,
            number_format VARCHAR(50) DEFAULT '{PREFIX}-{YEAR}{MONTH}-{NUMBER}',
            number_padding INT DEFAULT 4,
            reset_period ENUM('never', 'yearly', 'monthly') DEFAULT 'never',
            last_reset_at DATETIME DEFAULT NULL,
            fiscal_year INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_tenant_type (tenant_id, sequence_type),
            KEY idx_tenant (tenant_id)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 7. INVOICE TEMPLATES
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_invoice_templates (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            template_name VARCHAR(100) NOT NULL,
            template_type ENUM('invoice', 'proforma', 'credit_note', 'delivery', 'receipt') NOT NULL,
            is_default TINYINT(1) DEFAULT 0,
            
            -- Design Settings
            logo_url VARCHAR(500) DEFAULT NULL,
            primary_color VARCHAR(20) DEFAULT '#1e3a5f',
            accent_color VARCHAR(20) DEFAULT '#f97316',
            font_family VARCHAR(100) DEFAULT 'Arial, sans-serif',
            
            -- Content
            header_text TEXT DEFAULT NULL,
            footer_text TEXT DEFAULT NULL,
            terms_and_conditions TEXT DEFAULT NULL,
            payment_instructions TEXT DEFAULT NULL,
            
            -- Bank Details
            bank_name VARCHAR(100) DEFAULT NULL,
            bank_account_name VARCHAR(255) DEFAULT NULL,
            bank_account_number VARCHAR(50) DEFAULT NULL,
            
            -- Layout Options
            show_logo TINYINT(1) DEFAULT 1,
            show_tax_breakdown TINYINT(1) DEFAULT 1,
            show_payment_qr TINYINT(1) DEFAULT 0,
            show_signature_line TINYINT(1) DEFAULT 0,
            
            -- Custom Fields
            custom_fields JSON DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, template_type),
            KEY idx_default (tenant_id, template_type, is_default)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 8. INVOICE ACTIVITY LOG
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_invoice_activity (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            invoice_id BIGINT UNSIGNED NOT NULL,
            activity_type VARCHAR(50) NOT NULL,
            description TEXT DEFAULT NULL,
            old_value TEXT DEFAULT NULL,
            new_value TEXT DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_invoice (invoice_id),
            KEY idx_tenant (tenant_id),
            KEY idx_type (tenant_id, activity_type)
        ) $charset_collate;";
        dbDelta($sql);
        
        // =====================================================
        // 9. RECURRING INVOICES (Future feature)
        // =====================================================
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_recurring_invoices (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            template_invoice_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            
            frequency ENUM('weekly', 'biweekly', 'monthly', 'quarterly', 'yearly') NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE DEFAULT NULL,
            next_invoice_date DATE NOT NULL,
            
            auto_send TINYINT(1) DEFAULT 0,
            auto_finalize TINYINT(1) DEFAULT 1,
            
            status ENUM('active', 'paused', 'completed', 'cancelled') DEFAULT 'active',
            invoices_generated INT DEFAULT 0,
            last_generated_at DATETIME DEFAULT NULL,
            
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            KEY idx_tenant (tenant_id),
            KEY idx_customer (tenant_id, customer_id),
            KEY idx_next_date (tenant_id, next_invoice_date, status)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Initialize invoice settings for a tenant
     */
    public static function initialize_tenant_invoice_settings($tenant_id) {
        global $wpdb;
        
        // Check if already initialized
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_invoice_sequences WHERE tenant_id = %d",
            $tenant_id
        ));
        
        if ($exists > 0) return;
        
        // Create default sequences
        $sequences = [
            ['invoice', 'INV', '{PREFIX}-{YEAR}-{NUMBER}'],
            ['proforma', 'PRO', '{PREFIX}-{YEAR}-{NUMBER}'],
            ['credit_note', 'CN', '{PREFIX}-{YEAR}-{NUMBER}'],
            ['delivery', 'DEL', '{PREFIX}-{YEAR}-{NUMBER}'],
            ['receipt', 'RCP', '{PREFIX}-{YEAR}-{NUMBER}'],
        ];
        
        foreach ($sequences as $seq) {
            $wpdb->insert($wpdb->prefix . 'sf_invoice_sequences', [
                'tenant_id' => $tenant_id,
                'sequence_type' => $seq[0],
                'prefix' => $seq[1],
                'current_number' => 0,
                'number_format' => $seq[2],
                'number_padding' => 6,
                'reset_period' => 'yearly',
                'fiscal_year' => intval(date('Y')),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        // Create default invoice template
        $wpdb->insert($wpdb->prefix . 'sf_invoice_templates', [
            'tenant_id' => $tenant_id,
            'template_name' => 'Default Invoice Template',
            'template_type' => 'invoice',
            'is_default' => 1,
            'primary_color' => '#1e3a5f',
            'accent_color' => '#f97316',
            'terms_and_conditions' => "1. Payment is due upon receipt unless otherwise stated.\n2. Late payments may incur additional charges.\n3. All goods remain the property of the seller until fully paid.",
            'payment_instructions' => "Please make payment via bank transfer to the account details shown above.",
            'show_logo' => 1,
            'show_tax_breakdown' => 1,
            'created_at' => current_time('mysql'),
        ]);
    }
}
