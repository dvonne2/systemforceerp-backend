<?php
/**
 * SystemForce ERP - Settings Management
 * 
 * Handles two levels of settings:
 * 1. GLOBAL (SaaS-level) - Managed by SystemForce admin
 * 2. PER-TENANT - Managed by each merchant
 * 
 * @version 1.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Settings {
    
    // =========================================================================
    // GLOBAL SETTINGS KEYS (SaaS-level - you manage)
    // =========================================================================
    const GLOBAL_SETTINGS = array(
        // WhatsApp via eBulkSMS (you pay for this)
        'ebulksms_username' => '',
        'ebulksms_api_key' => '',
        'ebulksms_whatsapp_number' => '',  // Your registered WhatsApp number
        
        // Email SMTP (configure later)
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => 'SystemForce',
        
        // Platform branding
        'platform_name' => 'SystemForce',
        'platform_logo' => '',
        'support_email' => 'support@systemforce.ng',
        'support_whatsapp' => '',  // Support WhatsApp number
        
        // Default settings for new tenants
        'default_trial_days' => 14,
        'default_max_users' => 10,
        'default_max_orders' => 1000,
    );
    
    // =========================================================================
    // PER-TENANT SETTINGS KEYS (merchant manages)
    // =========================================================================
    const TENANT_SETTINGS = array(
        // Payment/POS (each merchant has own terminal)
        'moniepoint_webhook_secret' => '',
        'moniepoint_terminal_id' => '',
        'moniepoint_merchant_id' => '',
        'bank_name' => '',
        'bank_account_number' => '',
        'bank_account_name' => '',
        
        // Business Info
        'business_name' => '',
        'business_phone' => '',
        'business_email' => '',
        'business_address' => '',
        'business_logo' => '',
        
        // Delivery Fee Structure
        'delivery_fee_default' => 2000,
        'delivery_fee_lagos' => 2000,
        'delivery_fee_southwest' => 2500,
        'delivery_fee_southeast' => 3000,
        'delivery_fee_north' => 3500,
        'free_delivery_threshold' => 0,  // 0 = no free delivery
        
        // Notification Preferences
        'notify_owner_new_order' => true,
        'notify_owner_delivery' => true,
        'notify_owner_payment' => true,
        'notify_customer_order_received' => true,
        'notify_customer_status_change' => true,
        'notify_customer_delivery' => true,
        'notify_telesales_assignment' => true,
        'notify_da_assignment' => true,
        
        // WhatsApp Message Templates
        'template_order_received' => 'Hi {customer_name}! 🎉 Your order #{order_number} from {business_name} has been received. We\'ll call you shortly to confirm.',
        'template_order_confirmed' => 'Hi {customer_name}! ✅ Your order #{order_number} is confirmed. Delivery: {delivery_date}. Total: ₦{total_amount}',
        'template_out_for_delivery' => 'Hi {customer_name}! 🚚 Your order #{order_number} is out for delivery. DA: {da_name}, Phone: {da_phone}',
        'template_delivered' => 'Hi {customer_name}! ✅ Order #{order_number} delivered! Thank you for shopping with {business_name}! 💚',
        
        // Order Settings
        'auto_assign_telesales' => true,
        'require_pos_for_delivery' => true,  // POS-only remittance
        'allow_manual_remittance' => false,  // Block manual remit
        'lock_orders_after_delivery' => true,
        
        // DA Speed Incentives
        'da_incentive_fast' => 3500,      // Under 10 hours
        'da_incentive_standard' => 3000,  // Within 24 hours
        'da_incentive_slow' => 2500,      // After 24 hours
        
        // Telesales Performance
        'high_performer_threshold' => 80,
        'standard_performer_threshold' => 70,
        'high_performer_bonus' => 200,
        'standard_performer_bonus' => 100,
        'upsell_bonus' => 200,
        
        // Retention Settings
        'retention_enabled' => true,
        'retention_schedule' => '7,14,30,60,90,120,150,180',
        
        // Stock Audit
        'friday_audit_enabled' => true,
        'friday_audit_time' => '10:00',
        'low_stock_threshold' => 5,
        
        // Form Webhook
        'form_webhook_enabled' => true,
        'form_field_mapping' => '',  // JSON mapping
    );
    
    /**
     * Initialize
     */
    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
    }
    
    /**
     * Register REST API routes
     */
    public static function register_routes() {
        $namespace = 'systemforce/v1';
        
        // =====================================================
        // GLOBAL SETTINGS (SaaS Admin only)
        // =====================================================
        
        register_rest_route($namespace, '/settings/global', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_global_settings'),
            'permission_callback' => array(__CLASS__, 'check_saas_admin'),
        ));
        
        register_rest_route($namespace, '/settings/global', array(
            'methods' => 'PUT',
            'callback' => array(__CLASS__, 'update_global_settings'),
            'permission_callback' => array(__CLASS__, 'check_saas_admin'),
        ));
        
        // =====================================================
        // TENANT SETTINGS (Merchant manages their own)
        // =====================================================
        
        register_rest_route($namespace, '/settings/tenant', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_tenant_settings'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        register_rest_route($namespace, '/settings/tenant', array(
            'methods' => 'PUT',
            'callback' => array(__CLASS__, 'update_tenant_settings'),
            'permission_callback' => array(__CLASS__, 'check_tenant_admin'),
        ));
        
        // Get specific setting
        register_rest_route($namespace, '/settings/tenant/(?P<key>[a-z_]+)', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_tenant_setting'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // =====================================================
        // SETTINGS SCHEMA (for frontend forms)
        // =====================================================
        
        register_rest_route($namespace, '/settings/schema', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_settings_schema'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
    }
    
    // =========================================================================
    // PERMISSION CALLBACKS
    // =========================================================================
    
    /**
     * Check if user is SaaS admin (WordPress admin)
     */
    public static function check_saas_admin() {
        return current_user_can('manage_options');
    }
    
    /**
     * Check if user is tenant admin/owner
     */
    public static function check_tenant_admin() {
        if (!is_user_logged_in()) return false;
        
        global $wpdb;
        $user_id = get_current_user_id();
        $tenant_id = SF_API::tenant_id();
        
        $role = $wpdb->get_var($wpdb->prepare(
            "SELECT role FROM {$wpdb->prefix}sf_tenant_users 
             WHERE tenant_id = %d AND user_id = %d",
            $tenant_id, $user_id
        ));
        
        // Owner or admin can manage settings
        return in_array($role, array('owner', 'administrator', 'sf_ceo', 'sf_admin'));
    }
    
    // =========================================================================
    // GLOBAL SETTINGS (SaaS Level)
    // =========================================================================
    
    /**
     * Get all global settings
     */
    public static function get_global_settings($request) {
        $settings = array();
        
        foreach (self::GLOBAL_SETTINGS as $key => $default) {
            $settings[$key] = get_option('sf_global_' . $key, $default);
        }
        
        // Mask sensitive data
        if (!empty($settings['ebulksms_api_key'])) {
            $settings['ebulksms_api_key'] = '••••••••' . substr($settings['ebulksms_api_key'], -4);
        }
        if (!empty($settings['smtp_password'])) {
            $settings['smtp_password'] = '••••••••';
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'settings' => $settings,
            'is_saas_admin' => true,
        ));
    }
    
    /**
     * Update global settings
     */
    public static function update_global_settings($request) {
        $data = $request->get_json_params();
        $updated = array();
        
        foreach ($data as $key => $value) {
            if (!array_key_exists($key, self::GLOBAL_SETTINGS)) {
                continue; // Skip unknown keys
            }
            
            // Don't update masked passwords
            if ($key === 'ebulksms_api_key' && strpos($value, '••••') !== false) continue;
            if ($key === 'smtp_password' && $value === '••••••••') continue;
            
            $sanitized = self::sanitize_setting($key, $value);
            update_option('sf_global_' . $key, $sanitized);
            $updated[$key] = $sanitized;
        }
        
        // Log
        SF_Audit::log(0, 'global_settings_updated', 'Global settings updated: ' . implode(', ', array_keys($updated)));
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Global settings updated',
            'updated' => array_keys($updated),
        ));
    }
    
    /**
     * Get a single global setting (internal use)
     */
    public static function get_global($key) {
        $default = isset(self::GLOBAL_SETTINGS[$key]) ? self::GLOBAL_SETTINGS[$key] : '';
        return get_option('sf_global_' . $key, $default);
    }
    
    // =========================================================================
    // TENANT SETTINGS (Per-Merchant)
    // =========================================================================
    
    /**
     * Get all tenant settings
     */
    public static function get_tenant_settings($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        // Get settings JSON from tenant record
        $settings_json = $wpdb->get_var($wpdb->prepare(
            "SELECT settings FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        $stored_settings = SF_Validator::safe_json_decode($settings_json, []) ?: array();
        
        // Merge with defaults
        $settings = array();
        foreach (self::TENANT_SETTINGS as $key => $default) {
            $settings[$key] = isset($stored_settings[$key]) ? $stored_settings[$key] : $default;
        }
        
        // Mask sensitive data
        if (!empty($settings['moniepoint_webhook_secret'])) {
            $settings['moniepoint_webhook_secret'] = '••••••••' . substr($settings['moniepoint_webhook_secret'], -4);
        }
        
        // Get tenant info
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT name, slug, email, phone, logo_url FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'settings' => $settings,
            'tenant' => $tenant,
            'can_edit' => self::check_tenant_admin(),
        ));
    }
    
    /**
     * Update tenant settings
     */
    public static function update_tenant_settings($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $data = $request->get_json_params();
        
        // Get current settings
        $settings_json = $wpdb->get_var($wpdb->prepare(
            "SELECT settings FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        $settings = SF_Validator::safe_json_decode($settings_json, []) ?: array();
        
        $updated = array();
        
        foreach ($data as $key => $value) {
            if (!array_key_exists($key, self::TENANT_SETTINGS)) {
                continue; // Skip unknown keys
            }
            
            // Don't update masked passwords
            if ($key === 'moniepoint_webhook_secret' && strpos($value, '••••') !== false) continue;
            
            $sanitized = self::sanitize_setting($key, $value);
            $settings[$key] = $sanitized;
            $updated[$key] = $sanitized;
        }
        
        // Save back to tenant
        $wpdb->update(
            $wpdb->prefix . 'sf_tenants',
            array('settings' => json_encode($settings)),
            array('id' => $tenant_id)
        );
        
        // Log
        SF_Audit::log($tenant_id, 'tenant_settings_updated', 'Settings updated: ' . implode(', ', array_keys($updated)));
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Settings updated',
            'updated' => array_keys($updated),
        ));
    }
    
    /**
     * Get single tenant setting
     */
    public static function get_tenant_setting($request) {
        $key = $request->get_param('key');
        $value = self::get_tenant($key);
        
        return new WP_REST_Response(array(
            'success' => true,
            'key' => $key,
            'value' => $value,
        ));
    }
    
    /**
     * Get a single tenant setting (internal use)
     */
    public static function get_tenant($key, $tenant_id = null) {
        global $wpdb;
        
        if (!$tenant_id) {
            $tenant_id = SF_API::tenant_id();
        }
        
        $settings_json = $wpdb->get_var($wpdb->prepare(
            "SELECT settings FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        $settings = SF_Validator::safe_json_decode($settings_json, []) ?: array();
        
        $default = isset(self::TENANT_SETTINGS[$key]) ? self::TENANT_SETTINGS[$key] : '';
        
        return isset($settings[$key]) ? $settings[$key] : $default;
    }
    
    // =========================================================================
    // SETTINGS SCHEMA (for frontend form generation)
    // =========================================================================
    
    /**
     * Get settings schema for frontend
     */
    public static function get_settings_schema($request) {
        $is_saas_admin = current_user_can('manage_options');
        $is_tenant_admin = self::check_tenant_admin();
        
        $schema = array(
            'tenant' => array(
                'payment' => array(
                    'title' => 'Payment & POS Settings',
                    'description' => 'Configure your Moniepoint POS and bank details',
                    'icon' => '💳',
                    'fields' => array(
                        array(
                            'key' => 'moniepoint_webhook_secret',
                            'label' => 'Moniepoint Webhook Secret',
                            'type' => 'password',
                            'description' => 'Get this from your Moniepoint dashboard',
                            'required' => false,
                        ),
                        array(
                            'key' => 'moniepoint_terminal_id',
                            'label' => 'Terminal ID',
                            'type' => 'text',
                            'description' => 'Your POS terminal ID',
                            'required' => false,
                        ),
                        array(
                            'key' => 'bank_name',
                            'label' => 'Bank Name',
                            'type' => 'text',
                            'required' => false,
                        ),
                        array(
                            'key' => 'bank_account_number',
                            'label' => 'Account Number',
                            'type' => 'text',
                            'required' => false,
                        ),
                        array(
                            'key' => 'bank_account_name',
                            'label' => 'Account Name',
                            'type' => 'text',
                            'required' => false,
                        ),
                    ),
                ),
                'business' => array(
                    'title' => 'Business Information',
                    'description' => 'Your business details for customer communication',
                    'icon' => '🏪',
                    'fields' => array(
                        array(
                            'key' => 'business_name',
                            'label' => 'Business Name',
                            'type' => 'text',
                            'description' => 'This appears in WhatsApp messages to customers',
                            'required' => true,
                        ),
                        array(
                            'key' => 'business_phone',
                            'label' => 'Business Phone',
                            'type' => 'tel',
                            'required' => true,
                        ),
                        array(
                            'key' => 'business_email',
                            'label' => 'Business Email',
                            'type' => 'email',
                            'required' => true,
                        ),
                        array(
                            'key' => 'business_address',
                            'label' => 'Business Address',
                            'type' => 'textarea',
                            'required' => false,
                        ),
                        array(
                            'key' => 'business_logo',
                            'label' => 'Business Logo',
                            'type' => 'image',
                            'required' => false,
                        ),
                    ),
                ),
                'delivery' => array(
                    'title' => 'Delivery Fee Structure',
                    'description' => 'Configure delivery fees by region',
                    'icon' => '🚚',
                    'fields' => array(
                        array(
                            'key' => 'delivery_fee_lagos',
                            'label' => 'Lagos Delivery Fee',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 2000,
                        ),
                        array(
                            'key' => 'delivery_fee_southwest',
                            'label' => 'Southwest (Ogun, Oyo, Osun, Ondo, Ekiti)',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 2500,
                        ),
                        array(
                            'key' => 'delivery_fee_southeast',
                            'label' => 'Southeast / South-South',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 3000,
                        ),
                        array(
                            'key' => 'delivery_fee_north',
                            'label' => 'Northern States',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 3500,
                        ),
                        array(
                            'key' => 'delivery_fee_default',
                            'label' => 'Default (other locations)',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 2000,
                        ),
                        array(
                            'key' => 'free_delivery_threshold',
                            'label' => 'Free delivery above (0 = disabled)',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 0,
                        ),
                    ),
                ),
                'webhook' => array(
                    'title' => 'Form Webhook',
                    'description' => 'Connect your landing page forms to SystemForce',
                    'icon' => '🔗',
                    'fields' => array(
                        array(
                            'key' => 'form_webhook_enabled',
                            'label' => 'Enable form webhook',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'webhook_url',
                            'label' => 'Your Webhook URL',
                            'type' => 'readonly',
                            'description' => 'Add this URL to your form builder',
                            'computed' => true,  // Frontend will compute this
                        ),
                        array(
                            'key' => 'form_field_mapping',
                            'label' => 'Field Mapping',
                            'type' => 'json',
                            'description' => 'Map your form fields to SystemForce fields',
                            'default' => '',
                        ),
                    ),
                ),
                'templates' => array(
                    'title' => 'WhatsApp Message Templates',
                    'description' => 'Customize messages sent to customers. Use {placeholders} for dynamic content.',
                    'icon' => '💬',
                    'fields' => array(
                        array(
                            'key' => 'template_order_received',
                            'label' => 'Order Received',
                            'type' => 'textarea',
                            'default' => 'Hi {customer_name}! 🎉 Your order #{order_number} from {business_name} has been received. We\'ll call you shortly to confirm.',
                            'description' => 'Available: {customer_name}, {order_number}, {business_name}, {total_amount}',
                        ),
                        array(
                            'key' => 'template_order_confirmed',
                            'label' => 'Order Confirmed',
                            'type' => 'textarea',
                            'default' => 'Hi {customer_name}! ✅ Your order #{order_number} is confirmed. Total: ₦{total_amount}. We\'ll deliver soon!',
                            'description' => 'Available: {customer_name}, {order_number}, {total_amount}, {delivery_fee}',
                        ),
                        array(
                            'key' => 'template_out_for_delivery',
                            'label' => 'Out for Delivery',
                            'type' => 'textarea',
                            'default' => 'Hi {customer_name}! 🚚 Your order #{order_number} is out for delivery. DA: {da_name}, Phone: {da_phone}',
                            'description' => 'Available: {customer_name}, {order_number}, {da_name}, {da_phone}',
                        ),
                        array(
                            'key' => 'template_delivered',
                            'label' => 'Order Delivered',
                            'type' => 'textarea',
                            'default' => 'Hi {customer_name}! ✅ Order #{order_number} delivered! Thank you for shopping with {business_name}! 💚',
                            'description' => 'Available: {customer_name}, {order_number}, {business_name}',
                        ),
                    ),
                ),
                'notifications' => array(
                    'title' => 'Notification Settings',
                    'description' => 'Control what notifications are sent',
                    'icon' => '🔔',
                    'fields' => array(
                        array(
                            'key' => 'notify_owner_new_order',
                            'label' => 'Notify me on new orders',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'notify_owner_delivery',
                            'label' => 'Notify me on deliveries',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'notify_customer_order_received',
                            'label' => 'Send order confirmation to customers',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'notify_customer_status_change',
                            'label' => 'Send status updates to customers',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'notify_telesales_assignment',
                            'label' => 'Notify telesales on order assignment',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'notify_da_assignment',
                            'label' => 'Notify DA on order assignment',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                    ),
                ),
                'orders' => array(
                    'title' => 'Order Settings',
                    'description' => 'Control order processing behavior',
                    'icon' => '📦',
                    'fields' => array(
                        array(
                            'key' => 'auto_assign_telesales',
                            'label' => 'Auto-assign orders to telesales (round-robin)',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'require_pos_for_delivery',
                            'label' => 'Require POS payment before delivery confirmation',
                            'type' => 'toggle',
                            'default' => true,
                            'description' => 'Prevents fraud - orders must be paid via POS before marking delivered',
                        ),
                        array(
                            'key' => 'lock_orders_after_delivery',
                            'label' => 'Lock orders after delivery (prevent edits)',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                    ),
                ),
                'incentives' => array(
                    'title' => 'Staff Incentives',
                    'description' => 'Configure performance-based pay',
                    'icon' => '💰',
                    'fields' => array(
                        array(
                            'key' => 'da_incentive_fast',
                            'label' => 'DA Bonus - Fast Delivery (under 10hrs)',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 3500,
                        ),
                        array(
                            'key' => 'da_incentive_standard',
                            'label' => 'DA Bonus - Standard (within 24hrs)',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 3000,
                        ),
                        array(
                            'key' => 'da_incentive_slow',
                            'label' => 'DA Bonus - Slow (after 24hrs)',
                            'type' => 'number',
                            'prefix' => '₦',
                            'default' => 2500,
                        ),
                        array(
                            'key' => 'high_performer_threshold',
                            'label' => 'High Performer Threshold',
                            'type' => 'number',
                            'suffix' => '%',
                            'default' => 80,
                        ),
                        array(
                            'key' => 'standard_performer_threshold',
                            'label' => 'Standard Performer Threshold',
                            'type' => 'number',
                            'suffix' => '%',
                            'default' => 70,
                        ),
                    ),
                ),
                'retention' => array(
                    'title' => 'Customer Retention',
                    'description' => 'Automated follow-up settings',
                    'icon' => '🔄',
                    'fields' => array(
                        array(
                            'key' => 'retention_enabled',
                            'label' => 'Enable customer retention follow-ups',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'retention_schedule',
                            'label' => 'Follow-up days after purchase',
                            'type' => 'text',
                            'default' => '7,14,30,60,90,120,150,180',
                            'description' => 'Comma-separated days',
                        ),
                    ),
                ),
                'inventory' => array(
                    'title' => 'Inventory & Audits',
                    'description' => 'Stock management settings',
                    'icon' => '📊',
                    'fields' => array(
                        array(
                            'key' => 'friday_audit_enabled',
                            'label' => 'Enable Friday stock audit reminders',
                            'type' => 'toggle',
                            'default' => true,
                        ),
                        array(
                            'key' => 'low_stock_threshold',
                            'label' => 'Low stock alert threshold',
                            'type' => 'number',
                            'default' => 5,
                            'description' => 'Alert when stock falls below this number',
                        ),
                    ),
                ),
            ),
        );
        
        // Only include global schema for SaaS admins
        if ($is_saas_admin) {
            $schema['global'] = array(
                'whatsapp' => array(
                    'title' => 'WhatsApp API (eBulkSMS)',
                    'description' => 'Global WhatsApp configuration - applies to all tenants',
                    'icon' => '📱',
                    'fields' => array(
                        array(
                            'key' => 'ebulksms_username',
                            'label' => 'eBulkSMS Username',
                            'type' => 'text',
                            'required' => true,
                        ),
                        array(
                            'key' => 'ebulksms_api_key',
                            'label' => 'eBulkSMS API Key',
                            'type' => 'password',
                            'required' => true,
                        ),
                        array(
                            'key' => 'ebulksms_whatsapp_number',
                            'label' => 'Registered WhatsApp Number',
                            'type' => 'tel',
                            'description' => 'Your eBulkSMS registered WhatsApp number',
                        ),
                    ),
                ),
                'platform' => array(
                    'title' => 'Platform Settings',
                    'description' => 'SystemForce platform configuration',
                    'icon' => '⚙️',
                    'fields' => array(
                        array(
                            'key' => 'platform_name',
                            'label' => 'Platform Name',
                            'type' => 'text',
                            'default' => 'SystemForce',
                        ),
                        array(
                            'key' => 'platform_logo',
                            'label' => 'Platform Logo',
                            'type' => 'image',
                        ),
                        array(
                            'key' => 'support_email',
                            'label' => 'Support Email',
                            'type' => 'email',
                        ),
                        array(
                            'key' => 'support_whatsapp',
                            'label' => 'Support WhatsApp Number',
                            'type' => 'tel',
                        ),
                        array(
                            'key' => 'default_trial_days',
                            'label' => 'Default Trial Period (days)',
                            'type' => 'number',
                            'default' => 14,
                        ),
                    ),
                ),
                'email' => array(
                    'title' => 'Email SMTP',
                    'description' => 'Email configuration (optional - configure later)',
                    'icon' => '✉️',
                    'fields' => array(
                        array(
                            'key' => 'smtp_host',
                            'label' => 'SMTP Host',
                            'type' => 'text',
                        ),
                        array(
                            'key' => 'smtp_port',
                            'label' => 'SMTP Port',
                            'type' => 'number',
                            'default' => 587,
                        ),
                        array(
                            'key' => 'smtp_username',
                            'label' => 'SMTP Username',
                            'type' => 'text',
                        ),
                        array(
                            'key' => 'smtp_password',
                            'label' => 'SMTP Password',
                            'type' => 'password',
                        ),
                        array(
                            'key' => 'smtp_from_email',
                            'label' => 'From Email',
                            'type' => 'email',
                        ),
                        array(
                            'key' => 'smtp_from_name',
                            'label' => 'From Name',
                            'type' => 'text',
                            'default' => 'SystemForce',
                        ),
                    ),
                ),
            );
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'schema' => $schema,
            'is_saas_admin' => $is_saas_admin,
            'is_tenant_admin' => $is_tenant_admin,
        ));
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    /**
     * Sanitize setting value based on key
     */
    private static function sanitize_setting($key, $value) {
        // Boolean fields
        $boolean_fields = array(
            'notify_owner_new_order', 'notify_owner_delivery', 'notify_owner_payment',
            'notify_customer_order_received', 'notify_customer_status_change', 'notify_customer_delivery',
            'notify_telesales_assignment', 'notify_da_assignment',
            'auto_assign_telesales', 'require_pos_for_delivery', 'allow_manual_remittance',
            'lock_orders_after_delivery', 'retention_enabled', 'friday_audit_enabled', 'form_webhook_enabled',
        );
        
        if (in_array($key, $boolean_fields)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        
        // Number fields
        $number_fields = array(
            'da_incentive_fast', 'da_incentive_standard', 'da_incentive_slow',
            'high_performer_threshold', 'standard_performer_threshold',
            'high_performer_bonus', 'standard_performer_bonus', 'upsell_bonus',
            'low_stock_threshold', 'default_trial_days', 'default_max_users', 'default_max_orders',
        );
        
        if (in_array($key, $number_fields)) {
            return intval($value);
        }
        
        // Email fields
        if (strpos($key, 'email') !== false) {
            return sanitize_email($value);
        }
        
        // URL fields
        if (strpos($key, 'url') !== false || strpos($key, 'logo') !== false) {
            return esc_url_raw($value);
        }
        
        // Default: sanitize as text
        return sanitize_text_field($value);
    }
}

// Initialize
SF_Settings::init();
