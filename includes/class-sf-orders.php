<?php
if (!defined('ABSPATH')) exit;

class SF_Orders {
    
    /**
     * Generate sequential order number using tenant's brand prefix
     * Format: {TENANT_PREFIX}-{YEAR}-{NUMBER}
     * Example: HIL-2026-0001, BWC-2026-0042
     */
    public static function generate_order_number($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get tenant's brand prefix
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT order_prefix FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $t
        ));
        
        $prefix = $tenant && $tenant->order_prefix ? $tenant->order_prefix : 'ORD';
        $current_year = intval(date('Y'));
        
        // Lock for update to prevent duplicates
        $wpdb->query('START TRANSACTION');
        
        // Get or create order sequence
        $sequence = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_sequences 
             WHERE tenant_id = %d AND sequence_type = 'order' FOR UPDATE",
            $t
        ));
        
        if (!$sequence) {
            // Create order sequence
            $wpdb->insert($wpdb->prefix . 'sf_invoice_sequences', [
                'tenant_id' => $t,
                'sequence_type' => 'order',
                'prefix' => $prefix,
                'current_number' => 0,
                'number_format' => '{PREFIX}-{YEAR}-{NUMBER}',
                'number_padding' => 4,
                'reset_period' => 'yearly',
                'fiscal_year' => $current_year,
                'created_at' => current_time('mysql'),
            ]);
            
            $sequence = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_invoice_sequences 
                 WHERE tenant_id = %d AND sequence_type = 'order' FOR UPDATE",
                $t
            ));
        }
        
        // Check if yearly reset needed
        if ($sequence->fiscal_year != $current_year) {
            $wpdb->update($wpdb->prefix . 'sf_invoice_sequences', [
                'current_number' => 0,
                'fiscal_year' => $current_year,
                'prefix' => $prefix, // Update prefix in case tenant changed it
                'last_reset_at' => current_time('mysql'),
            ], ['id' => $sequence->id]);
            $sequence->current_number = 0;
        }
        
        // Increment
        $next_number = $sequence->current_number + 1;
        
        $wpdb->update($wpdb->prefix . 'sf_invoice_sequences', [
            'current_number' => $next_number,
            'prefix' => $prefix, // Always update to current tenant prefix
            'updated_at' => current_time('mysql'),
        ], ['id' => $sequence->id]);
        
        $wpdb->query('COMMIT');
        
        // Format: PREFIX-YEAR-NUMBER (4 digits)
        $order_number = sprintf('%s-%d-%s', $prefix, $current_year, str_pad($next_number, 4, '0', STR_PAD_LEFT));
        
        return $order_number;
    }
    
    public static function create($data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $order_number = self::generate_order_number($tenant_id);
        $wpdb->insert($wpdb->prefix . 'sf_orders', array_merge($data, [
            'tenant_id' => $tenant_id,
            'order_number' => $order_number,
            'created_at' => current_time('mysql'),
        ]));
        
        $order_id = $wpdb->insert_id;
        SF_Audit::log('order_created', "Order $order_number created", $order_id, $tenant_id);
        return $order_id;
    }
    
    public static function get($id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $id, $tenant_id
        ));
    }
    
    public static function get_by_order_number($order_number, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE order_number = %s AND tenant_id = %d",
            $order_number, $tenant_id
        ));
    }
    
    public static function update_status($id, $status, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $old = self::get($id, $tenant_id);
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        // Log history
        $wpdb->insert($wpdb->prefix . 'sf_order_history', [
            'tenant_id' => $tenant_id,
            'order_id' => $id,
            'status' => $status,
            'changed_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        SF_Audit::log('order_status_changed', "Order #{$old->order_number}: {$old->status} → $status", $id, $tenant_id);
    }
    
    public static function get_by_status($status, $tenant_id = null, $limit = 100) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = %s ORDER BY created_at DESC LIMIT %d",
            $tenant_id, $status, $limit
        ));
    }
    
    /**
     * Update tenant's brand prefix for orders
     */
    public static function update_order_prefix($prefix, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Validate prefix (2-5 uppercase letters)
        $prefix = strtoupper(preg_replace('/[^A-Z]/', '', $prefix));
        if (strlen($prefix) < 2 || strlen($prefix) > 5) {
            return new WP_Error('invalid_prefix', __('Prefix must be 2-5 letters', 'systemforce-erp'));
        }
        
        // Update tenant
        $wpdb->update($wpdb->prefix . 'sf_tenants', [
            'order_prefix' => $prefix,
            'updated_at' => current_time('mysql'),
        ], ['id' => $t]);
        
        // Update sequence
        $wpdb->update($wpdb->prefix . 'sf_invoice_sequences', [
            'prefix' => $prefix,
            'updated_at' => current_time('mysql'),
        ], ['tenant_id' => $t, 'sequence_type' => 'order']);
        
        return true;
    }
}
