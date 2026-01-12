<?php
/**
 * SystemForce ERP Audit Logging - Multi-Tenant
 */

if (!defined('ABSPATH')) exit;

class SF_Audit {
    
    /**
     * Log an action
     */
    public static function log($action, $details = '', $entity_id = null, $tenant_id = null) {
        global $wpdb;
        
        if (!$tenant_id) {
            $tenant_id = SF_Database::get_current_tenant_id();
        }
        
        if (!$tenant_id) return false;
        
        $wpdb->insert($wpdb->prefix . 'sf_audit_log', array(
            'tenant_id' => $tenant_id,
            'user_id' => get_current_user_id() ?: null,
            'action' => sanitize_text_field($action),
            'entity_type' => self::get_entity_type($action),
            'entity_id' => $entity_id,
            'details' => $details,
            'ip_address' => self::get_client_ip(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : null,
            'created_at' => current_time('mysql'),
        ));
        
        return $wpdb->insert_id;
    }
    
    /**
     * Log with old/new values for tracking changes
     */
    public static function log_change($action, $entity_type, $entity_id, $old_values, $new_values, $tenant_id = null) {
        global $wpdb;
        
        if (!$tenant_id) {
            $tenant_id = SF_Database::get_current_tenant_id();
        }
        
        if (!$tenant_id) return false;
        
        $wpdb->insert($wpdb->prefix . 'sf_audit_log', array(
            'tenant_id' => $tenant_id,
            'user_id' => get_current_user_id() ?: null,
            'action' => sanitize_text_field($action),
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'old_values' => $old_values ? json_encode($old_values) : null,
            'new_values' => $new_values ? json_encode($new_values) : null,
            'ip_address' => self::get_client_ip(),
            'created_at' => current_time('mysql'),
        ));
        
        return $wpdb->insert_id;
    }
    
    /**
     * Get logs for an entity
     */
    public static function get_entity_logs($entity_type, $entity_id, $tenant_id = null) {
        global $wpdb;
        
        if (!$tenant_id) {
            $tenant_id = SF_Database::get_current_tenant_id();
        }
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT al.*, u.display_name as user_name
            FROM {$wpdb->prefix}sf_audit_log al
            LEFT JOIN {$wpdb->users} u ON al.user_id = u.ID
            WHERE al.tenant_id = %d AND al.entity_type = %s AND al.entity_id = %d
            ORDER BY al.created_at DESC
            LIMIT 100
        ", $tenant_id, $entity_type, $entity_id));
    }
    
    /**
     * Get recent logs
     */
    public static function get_recent($limit = 50, $tenant_id = null) {
        global $wpdb;
        
        if (!$tenant_id) {
            $tenant_id = SF_Database::get_current_tenant_id();
        }
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT al.*, u.display_name as user_name
            FROM {$wpdb->prefix}sf_audit_log al
            LEFT JOIN {$wpdb->users} u ON al.user_id = u.ID
            WHERE al.tenant_id = %d
            ORDER BY al.created_at DESC
            LIMIT %d
        ", $tenant_id, $limit));
    }
    
    /**
     * Get user activity
     */
    public static function get_user_activity($user_id, $limit = 50, $tenant_id = null) {
        global $wpdb;
        
        if (!$tenant_id) {
            $tenant_id = SF_Database::get_current_tenant_id();
        }
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT * FROM {$wpdb->prefix}sf_audit_log
            WHERE tenant_id = %d AND user_id = %d
            ORDER BY created_at DESC
            LIMIT %d
        ", $tenant_id, $user_id, $limit));
    }
    
    /**
     * Determine entity type from action
     */
    private static function get_entity_type($action) {
        $mappings = array(
            'order' => 'order',
            'customer' => 'customer',
            'product' => 'product',
            'package' => 'package',
            'delivery' => 'order',
            'stock' => 'inventory',
            'inventory' => 'inventory',
            'audit' => 'audit',
            'payment' => 'payment',
            'remittance' => 'remittance',
            'user' => 'user',
            'tenant' => 'tenant',
            'da' => 'delivery_agent',
        );
        
        foreach ($mappings as $key => $type) {
            if (strpos($action, $key) !== false) {
                return $type;
            }
        }
        
        return 'system';
    }
    
    /**
     * Get client IP address
     */
    private static function get_client_ip() {
        $ip_keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR');
        
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return 'unknown';
    }
    
    /**
     * Clean old logs
     */
    public static function cleanup($days = 90) {
        global $wpdb;
        
        return $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sf_audit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days
        ));
    }
}
