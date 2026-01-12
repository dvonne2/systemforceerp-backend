<?php
if (!defined('ABSPATH')) exit;
class SF_Auditor {
    public static function create_audit($da_id, $data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->insert($wpdb->prefix . 'sf_friday_audits', array_merge($data, ['tenant_id' => $tenant_id, 'da_id' => $da_id, 'auditor_id' => get_current_user_id(), 'created_at' => current_time('mysql')]));
        return $wpdb->insert_id;
    }
    public static function get_da_audits($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_friday_audits WHERE tenant_id = %d AND da_id = %d ORDER BY audit_date DESC", $tenant_id, $da_id));
    }
}
