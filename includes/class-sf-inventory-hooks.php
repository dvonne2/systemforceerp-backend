<?php
/**
 * SystemForce ERP - Inventory Hooks & Integration
 * 
 * Integrates the Phase 1 inventory system with existing order/delivery flow.
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Inventory_Hooks {
    
    public static function init() {
        add_action('sf_after_database_setup', [__CLASS__, 'create_inventory_tables']);
        add_action('rest_api_init', ['SF_Inventory_API', 'register_routes']);
        add_action('sf_delivery_agent_created', [__CLASS__, 'auto_provision_da_warehouse'], 10, 2);
        add_action('sf_order_confirmed', [__CLASS__, 'on_order_confirmed'], 10, 2);
        add_action('sf_order_delivered', [__CLASS__, 'on_order_delivered'], 10, 2);
        add_action('sf_order_returned', [__CLASS__, 'on_order_returned'], 10, 2);
        add_action('sf_daily_inventory_reconciliation', [__CLASS__, 'run_daily_reconciliation']);
        
        if (!wp_next_scheduled('sf_daily_inventory_reconciliation')) {
            wp_schedule_event(strtotime('today 23:55'), 'daily', 'sf_daily_inventory_reconciliation');
        }
    }
    
    public static function create_inventory_tables() {
        SF_Inventory_Schema::create_tables();
    }
    
    public static function auto_provision_da_warehouse($da_id, $tenant_id) {
        SF_Inventory_Core::provision_da_warehouse($da_id, $tenant_id);
    }
    
    public static function on_order_confirmed($order_id, $tenant_id) {
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        if (!$order || !$order->package_id) return;
        
        $components = SF_Inventory_Core::get_bundle_components($order->package_id, $tenant_id);
        if (empty($components)) return;
        
        $sku_composition = [];
        foreach ($components as $comp) {
            $sku_composition[] = ['sku_id' => $comp->sku_id, 'qty' => $comp->qty_per_bundle * $order->quantity, 'source_type' => 'DEFAULT_BUNDLE', 'source_bundle_id' => $order->package_id];
        }
        SF_Inventory_Core::finalize_order_skus($order_id, $sku_composition, null, 'DEFAULT_BUNDLE', $tenant_id);
    }
    
    public static function on_order_delivered($order_id, $delivery_data) {
        $tenant_id = SF_Database::get_current_tenant_id();
        SF_Inventory_Core::record_delivery($order_id, $delivery_data, $tenant_id);
    }
    
    public static function on_order_returned($order_id, $return_reason) {
        SF_Inventory_Core::record_failed_delivery($order_id, $return_reason);
    }
    
    public static function run_daily_reconciliation() {
        global $wpdb;
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        foreach ($tenants as $tenant) {
            $das = $wpdb->get_results($wpdb->prepare(
                "SELECT da.id FROM {$wpdb->prefix}sf_delivery_agents da JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id WHERE da.tenant_id = %d AND da.status = 'active'",
                $tenant->id
            ));
            foreach ($das as $da) {
                SF_Inventory_Core::generate_da_reconciliation($da->id, date('Y-m-d'), $tenant->id);
            }
        }
    }
    
    public static function migrate_legacy_inventory() {
        global $wpdb;
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        foreach ($tenants as $tenant) {
            SF_Inventory_Core::ensure_central_warehouse($tenant->id);
            $das = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d", $tenant->id));
            foreach ($das as $da) SF_Inventory_Core::provision_da_warehouse($da->id, $tenant->id);
            
            $products = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_products WHERE tenant_id = %d", $tenant->id));
            foreach ($products as $product) {
                $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_skus WHERE tenant_id = %d AND code = %s", $tenant->id, $product->sku ?: 'PROD-' . $product->id));
                if (!$existing) {
                    SF_Inventory_Core::create_sku(['code' => $product->sku ?: 'PROD-' . $product->id, 'name' => $product->name, 'cost_price' => $product->cost_price, 'selling_price' => $product->selling_price], $tenant->id);
                }
            }
        }
        return true;
    }
}
