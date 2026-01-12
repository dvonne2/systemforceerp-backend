<?php
if (!defined('ABSPATH')) exit;
class SF_Inventory {
    public static function get_stock($product_id, $location_type = 'central', $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_var($wpdb->prepare("SELECT quantity FROM {$wpdb->prefix}sf_inventory WHERE tenant_id = %d AND product_id = %d AND location_type = %s", $tenant_id, $product_id, $location_type)) ?: 0;
    }
    public static function adjust($product_id, $quantity, $type, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}sf_inventory SET quantity = quantity + %d WHERE tenant_id = %d AND product_id = %d", $quantity, $tenant_id, $product_id));
        $wpdb->insert($wpdb->prefix . 'sf_stock_movements', ['tenant_id' => $tenant_id, 'product_id' => $product_id, 'movement_type' => $type, 'quantity' => $quantity, 'user_id' => get_current_user_id(), 'created_at' => current_time('mysql')]);
    }
}
