<?php
if (!defined('ABSPATH')) exit;
class SF_Customers {
    public static function get($id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d AND tenant_id = %d", $id, $tenant_id));
    }
    public static function find_by_phone($phone, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_customers WHERE phone = %s AND tenant_id = %d", $phone, $tenant_id));
    }
    public static function create($data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->insert($wpdb->prefix . 'sf_customers', array_merge($data, ['tenant_id' => $tenant_id, 'created_at' => current_time('mysql')]));
        return $wpdb->insert_id;
    }
}
