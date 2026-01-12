<?php
/**
 * SystemForce ERP Tenant Management
 * 
 * Handles all tenant (business) operations:
 * - Creating new tenants
 * - Managing tenant settings
 * - User-tenant relationships
 * - Tenant switching
 */

if (!defined('ABSPATH')) exit;

class SF_Tenant {
    
    /**
     * Create a new tenant
     */
    public static function create($data) {
        global $wpdb;
        
        $slug = sanitize_title($data['name']);
        
        // Ensure unique slug
        $base_slug = $slug;
        $counter = 1;
        while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE slug = %s", $slug))) {
            $slug = $base_slug . '-' . $counter++;
        }
        
        $result = $wpdb->insert($wpdb->prefix . 'sf_tenants', array(
            'name' => sanitize_text_field($data['name']),
            'slug' => $slug,
            'domain' => isset($data['domain']) ? sanitize_text_field($data['domain']) : null,
            'logo_url' => isset($data['logo_url']) ? esc_url_raw($data['logo_url']) : null,
            'primary_color' => isset($data['primary_color']) ? sanitize_hex_color($data['primary_color']) : '#f97316',
            'secondary_color' => isset($data['secondary_color']) ? sanitize_hex_color($data['secondary_color']) : '#1e3a5f',
            'currency' => isset($data['currency']) ? sanitize_text_field($data['currency']) : 'NGN',
            'timezone' => isset($data['timezone']) ? sanitize_text_field($data['timezone']) : 'Africa/Lagos',
            'address' => isset($data['address']) ? sanitize_textarea_field($data['address']) : null,
            'phone' => isset($data['phone']) ? sanitize_text_field($data['phone']) : null,
            'email' => isset($data['email']) ? sanitize_email($data['email']) : null,
            'status' => 'active',
            'plan' => isset($data['plan']) ? sanitize_text_field($data['plan']) : 'starter',
            'max_users' => isset($data['max_users']) ? intval($data['max_users']) : 10,
            'max_orders_per_month' => isset($data['max_orders_per_month']) ? intval($data['max_orders_per_month']) : 1000,
            'trial_ends_at' => isset($data['trial_days']) ? date('Y-m-d H:i:s', strtotime("+{$data['trial_days']} days")) : null,
            'created_at' => current_time('mysql'),
        ));
        
        if ($result === false) {
            return new WP_Error('db_error', __('Failed to create tenant', 'systemforce-erp'));
        }
        
        $tenant_id = $wpdb->insert_id;
        
        // If owner user provided, add them
        if (isset($data['owner_user_id'])) {
            self::add_user($tenant_id, $data['owner_user_id'], 'administrator', true);
        }
        
        // Log the creation
        SF_Audit::log('tenant_created', "Tenant '{$data['name']}' created", $tenant_id, $tenant_id);
        
        return $tenant_id;
    }
    
    /**
     * Get tenant by ID
     */
    public static function get($tenant_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
    }
    
    /**
     * Get tenant by slug
     */
    public static function get_by_slug($slug) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE slug = %s",
            $slug
        ));
    }
    
    /**
     * Get tenant by domain
     */
    public static function get_by_domain($domain) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE domain = %s",
            $domain
        ));
    }
    
    /**
     * Update tenant
     */
    public static function update($tenant_id, $data) {
        global $wpdb;
        
        $update_data = array();
        $allowed_fields = array(
            'name', 'domain', 'logo_url', 'primary_color', 'secondary_color',
            'currency', 'timezone', 'address', 'phone', 'email', 'status',
            'plan', 'max_users', 'max_orders_per_month', 'settings'
        );
        
        foreach ($allowed_fields as $field) {
            if (isset($data[$field])) {
                if ($field === 'settings') {
                    $update_data[$field] = is_array($data[$field]) ? json_encode($data[$field]) : $data[$field];
                } else {
                    $update_data[$field] = sanitize_text_field($data[$field]);
                }
            }
        }
        
        if (empty($update_data)) {
            return false;
        }
        
        $update_data['updated_at'] = current_time('mysql');
        
        return $wpdb->update(
            $wpdb->prefix . 'sf_tenants',
            $update_data,
            array('id' => $tenant_id)
        );
    }
    
    /**
     * Get all tenants
     */
    public static function get_all($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'status' => null,
            'limit' => 100,
            'offset' => 0,
            'orderby' => 'name',
            'order' => 'ASC',
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $where = "1=1";
        if ($args['status']) {
            $where .= $wpdb->prepare(" AND status = %s", $args['status']);
        }
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT * FROM {$wpdb->prefix}sf_tenants
            WHERE $where
            ORDER BY {$args['orderby']} {$args['order']}
            LIMIT %d OFFSET %d
        ", $args['limit'], $args['offset']));
    }
    
    /**
     * Add user to tenant
     */
    public static function add_user($tenant_id, $user_id, $role = 'sf_telesales', $is_owner = false) {
        global $wpdb;
        
        // Check if already exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenant_users WHERE tenant_id = %d AND user_id = %d",
            $tenant_id, $user_id
        ));
        
        if ($exists) {
            // Update existing
            return $wpdb->update(
                $wpdb->prefix . 'sf_tenant_users',
                array('role' => $role, 'status' => 'active'),
                array('id' => $exists)
            );
        }
        
        // Insert new
        $result = $wpdb->insert($wpdb->prefix . 'sf_tenant_users', array(
            'tenant_id' => $tenant_id,
            'user_id' => $user_id,
            'role' => $role,
            'is_owner' => $is_owner ? 1 : 0,
            'joined_at' => current_time('mysql'),
            'status' => 'active',
        ));
        
        // Also set user meta for quick access
        update_user_meta($user_id, 'sf_tenant_id', $tenant_id);
        
        // Set WordPress role
        $user = new WP_User($user_id);
        $user->set_role($role);
        
        return $result;
    }
    
    /**
     * Remove user from tenant
     */
    public static function remove_user($tenant_id, $user_id) {
        global $wpdb;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_tenant_users',
            array('status' => 'suspended'),
            array('tenant_id' => $tenant_id, 'user_id' => $user_id)
        );
        
        delete_user_meta($user_id, 'sf_tenant_id');
    }
    
    /**
     * Get tenant users
     */
    public static function get_users($tenant_id, $status = 'active') {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT tu.*, u.user_login, u.user_email, u.display_name
            FROM {$wpdb->prefix}sf_tenant_users tu
            JOIN {$wpdb->users} u ON tu.user_id = u.ID
            WHERE tu.tenant_id = %d AND tu.status = %s
            ORDER BY tu.is_owner DESC, u.display_name ASC
        ", $tenant_id, $status));
    }
    
    /**
     * Get user's tenants
     */
    public static function get_user_tenants($user_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT t.*, tu.role, tu.is_owner
            FROM {$wpdb->prefix}sf_tenants t
            JOIN {$wpdb->prefix}sf_tenant_users tu ON t.id = tu.tenant_id
            WHERE tu.user_id = %d AND tu.status = 'active' AND t.status = 'active'
            ORDER BY tu.is_owner DESC, t.name ASC
        ", $user_id));
    }
    
    /**
     * Check if user belongs to tenant
     */
    public static function user_belongs_to($user_id, $tenant_id) {
        global $wpdb;
        
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenant_users 
            WHERE user_id = %d AND tenant_id = %d AND status = 'active'",
            $user_id, $tenant_id
        ));
    }
    
    /**
     * Check tenant limits
     */
    public static function check_limits($tenant_id) {
        global $wpdb;
        
        $tenant = self::get($tenant_id);
        if (!$tenant) return array('allowed' => false, 'reason' => 'Tenant not found');
        
        // Check status
        if ($tenant->status !== 'active' && $tenant->status !== 'trial') {
            return array('allowed' => false, 'reason' => 'Tenant is ' . $tenant->status);
        }
        
        // Check trial expiry
        if ($tenant->status === 'trial' && $tenant->trial_ends_at) {
            if (strtotime($tenant->trial_ends_at) < time()) {
                return array('allowed' => false, 'reason' => 'Trial has expired');
            }
        }
        
        // Check subscription expiry
        if ($tenant->subscription_ends_at && strtotime($tenant->subscription_ends_at) < time()) {
            return array('allowed' => false, 'reason' => 'Subscription has expired');
        }
        
        // Check user limit
        $user_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenant_users WHERE tenant_id = %d AND status = 'active'",
            $tenant_id
        ));
        
        if ($user_count >= $tenant->max_users) {
            return array('allowed' => true, 'warning' => 'User limit reached');
        }
        
        // Check orders limit
        $order_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
            WHERE tenant_id = %d AND created_at >= DATE_FORMAT(NOW(), '%%Y-%%m-01')",
            $tenant_id
        ));
        
        if ($order_count >= $tenant->max_orders_per_month) {
            return array('allowed' => true, 'warning' => 'Monthly order limit reached');
        }
        
        return array('allowed' => true);
    }
    
    /**
     * Get tenant statistics
     */
    public static function get_stats($tenant_id) {
        global $wpdb;
        
        return array(
            'users' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenant_users WHERE tenant_id = %d AND status = 'active'",
                $tenant_id
            )),
            'orders_total' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d",
                $tenant_id
            )),
            'orders_month' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
                WHERE tenant_id = %d AND created_at >= DATE_FORMAT(NOW(), '%%Y-%%m-01')",
                $tenant_id
            )),
            'revenue_month' => $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders 
                WHERE tenant_id = %d AND status = 'delivered' AND created_at >= DATE_FORMAT(NOW(), '%%Y-%%m-01')",
                $tenant_id
            )),
            'products' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_products WHERE tenant_id = %d AND status = 'active'",
                $tenant_id
            )),
            'delivery_agents' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d AND status = 'active'",
                $tenant_id
            )),
        );
    }
    
    /**
     * Get current tenant for API/requests
     */
    public static function get_current() {
        $tenant_id = SF_Database::get_current_tenant_id();
        return $tenant_id ? self::get($tenant_id) : null;
    }
    
    /**
     * Update last active timestamp
     */
    public static function update_user_activity($tenant_id, $user_id) {
        global $wpdb;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_tenant_users',
            array('last_active_at' => current_time('mysql')),
            array('tenant_id' => $tenant_id, 'user_id' => $user_id)
        );
    }
    
    /**
     * Get tenant setting
     */
    public static function get_setting($tenant_id, $key, $default = null) {
        global $wpdb;
        
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$wpdb->prefix}sf_settings WHERE tenant_id = %d AND setting_key = %s",
            $tenant_id, $key
        ));
        
        return $value !== null ? $value : $default;
    }
    
    /**
     * Update tenant setting
     */
    public static function update_setting($tenant_id, $key, $value) {
        global $wpdb;
        
        return $wpdb->replace($wpdb->prefix . 'sf_settings', array(
            'tenant_id' => $tenant_id,
            'setting_key' => $key,
            'setting_value' => is_array($value) ? json_encode($value) : $value,
            'updated_at' => current_time('mysql'),
        ));
    }
    
    /**
     * Get all tenant settings
     */
    public static function get_all_settings($tenant_id) {
        global $wpdb;
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value FROM {$wpdb->prefix}sf_settings WHERE tenant_id = %d",
            $tenant_id
        ));
        
        $settings = array();
        foreach ($rows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }
        
        return $settings;
    }
}
