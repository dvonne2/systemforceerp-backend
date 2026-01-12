<?php
if (!defined('ABSPATH')) exit;
class SF_Marketing {
    public static function get_source_stats($days = 30, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_results($wpdb->prepare("SELECT COALESCE(utm_source, 'Direct') as source, COUNT(*) as leads, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as conversions, SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) GROUP BY utm_source ORDER BY leads DESC", $tenant_id, $days));
    }
}
