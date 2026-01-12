<?php
if (!defined('ABSPATH')) exit;
class SF_Products {
    public static function get($id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_products WHERE id = %d AND tenant_id = %d", $id, $tenant_id));
    }
    public static function get_active($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_products WHERE tenant_id = %d AND status = 'active' ORDER BY name", $tenant_id));
    }
    public static function create($data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->insert($wpdb->prefix . 'sf_products', array_merge($data, ['tenant_id' => $tenant_id, 'created_at' => current_time('mysql')]));
        return $wpdb->insert_id;
    }
}
