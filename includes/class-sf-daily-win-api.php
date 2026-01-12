<?php
/**
 * Daily Win REST API Endpoints
 * 
 * Provides API for managing daily win preferences and sending messages
 * 
 * @package SystemForce_ERP
 * @since 5.4.1
 */

if (!defined('ABSPATH')) exit;

class SF_Daily_Win_API {
    
    private static $instance = null;
    
    public static function get_instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    /**
     * Register REST API routes
     */
    public function register_routes(): void {
        $namespace = 'systemforce/v1';
        
        // Get daily win preferences
        register_rest_route($namespace, '/daily-win/preferences', [
            'methods' => 'GET',
            'callback' => [$this, 'get_preferences'],
            'permission_callback' => [$this, 'check_permission'],
        ]);
        
        // Update daily win preferences
        register_rest_route($namespace, '/daily-win/preferences', [
            'methods' => 'POST',
            'callback' => [$this, 'update_preferences'],
            'permission_callback' => [$this, 'check_permission'],
            'args' => [
                'enabled' => ['type' => 'boolean', 'default' => true],
                'whatsapp_enabled' => ['type' => 'boolean', 'default' => true],
                'email_enabled' => ['type' => 'boolean', 'default' => false],
                'preferred_time' => ['type' => 'string', 'default' => '07:00'],
                'phone_number' => ['type' => 'string'],
            ]
        ]);
        
        // Get daily win stats (for dashboard widget)
        register_rest_route($namespace, '/daily-win/stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_stats'],
            'permission_callback' => [$this, 'check_permission'],
        ]);
        
        // Get daily win history
        register_rest_route($namespace, '/daily-win/history', [
            'methods' => 'GET',
            'callback' => [$this, 'get_history'],
            'permission_callback' => [$this, 'check_permission'],
            'args' => [
                'limit' => ['type' => 'integer', 'default' => 30],
            ]
        ]);
        
        // Send test daily win message
        register_rest_route($namespace, '/daily-win/test', [
            'methods' => 'POST',
            'callback' => [$this, 'send_test'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);
        
        // Manual trigger all (admin only)
        register_rest_route($namespace, '/daily-win/trigger', [
            'methods' => 'POST',
            'callback' => [$this, 'trigger_all'],
            'permission_callback' => [$this, 'check_super_admin'],
        ]);
        
        // Preview message without sending
        register_rest_route($namespace, '/daily-win/preview', [
            'methods' => 'GET',
            'callback' => [$this, 'preview_message'],
            'permission_callback' => [$this, 'check_permission'],
        ]);
    }
    
    /**
     * Get tenant's daily win preferences
     */
    public function get_preferences(WP_REST_Request $request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        global $wpdb;
        $prefs = $wpdb->get_row($wpdb->prepare("
            SELECT * FROM {$wpdb->prefix}sf_daily_win_preferences
            WHERE tenant_id = %d
        ", $tenant_id));
        
        // Get tenant phone as fallback
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT phone FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        if (!$prefs) {
            return new WP_REST_Response([
                'enabled' => true,
                'whatsapp_enabled' => true,
                'email_enabled' => false,
                'preferred_time' => '07:00',
                'phone_number' => $tenant->phone ?? '',
                'streak_count' => 0,
                'last_sent_at' => null,
            ]);
        }
        
        return new WP_REST_Response([
            'enabled' => (bool)$prefs->enabled,
            'whatsapp_enabled' => (bool)$prefs->whatsapp_enabled,
            'email_enabled' => (bool)$prefs->email_enabled,
            'preferred_time' => substr($prefs->preferred_time ?? '07:00:00', 0, 5),
            'phone_number' => $prefs->phone_number ?: ($tenant->phone ?? ''),
            'streak_count' => (int)$prefs->streak_count,
            'last_sent_at' => $prefs->last_sent_at,
        ]);
    }
    
    /**
     * Update tenant's daily win preferences
     */
    public function update_preferences(WP_REST_Request $request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'sf_daily_win_preferences';
        
        $params = $request->get_json_params();
        
        $data = [
            'tenant_id' => $tenant_id,
            'enabled' => isset($params['enabled']) ? (int)$params['enabled'] : 1,
            'whatsapp_enabled' => isset($params['whatsapp_enabled']) ? (int)$params['whatsapp_enabled'] : 1,
            'email_enabled' => isset($params['email_enabled']) ? (int)$params['email_enabled'] : 0,
            'preferred_time' => ($params['preferred_time'] ?? '07:00') . ':00',
        ];
        
        if (isset($params['phone_number'])) {
            $data['phone_number'] = sanitize_text_field($params['phone_number']);
        }
        
        // Upsert
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE tenant_id = %d",
            $tenant_id
        ));
        
        if ($exists) {
            unset($data['tenant_id']);
            $wpdb->update($table, $data, ['tenant_id' => $tenant_id]);
        } else {
            $wpdb->insert($table, $data);
        }
        
        SF_Logger::info('Daily Win preferences updated', [
            'tenant_id' => $tenant_id,
            'enabled' => $data['enabled']
        ]);
        
        return new WP_REST_Response(['success' => true]);
    }
    
    /**
     * Get stats for dashboard widget
     */
    public function get_stats(WP_REST_Request $request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        $service = SF_Daily_Win_Service::get_instance();
        $stats = $service->get_merchant_stats($tenant_id);
        
        // Get streak
        global $wpdb;
        $streak = $wpdb->get_var($wpdb->prepare("
            SELECT streak_count FROM {$wpdb->prefix}sf_daily_win_preferences
            WHERE tenant_id = %d
        ", $tenant_id)) ?: 0;
        
        $stats['streak'] = (int)$streak;
        
        return new WP_REST_Response($stats);
    }
    
    /**
     * Get daily win history
     */
    public function get_history(WP_REST_Request $request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        $limit = min(100, max(1, (int)$request->get_param('limit')));
        
        global $wpdb;
        $history = $wpdb->get_results($wpdb->prepare("
            SELECT sent_at, channel, status, message_preview
            FROM {$wpdb->prefix}sf_daily_win_log
            WHERE tenant_id = %d
            ORDER BY sent_at DESC
            LIMIT %d
        ", $tenant_id, $limit));
        
        return new WP_REST_Response([
            'history' => $history,
            'count' => count($history)
        ]);
    }
    
    /**
     * Send test daily win message
     */
    public function send_test(WP_REST_Request $request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        global $wpdb;
        
        // Get tenant with preferences
        $merchant = $wpdb->get_row($wpdb->prepare("
            SELECT 
                t.id as tenant_id,
                t.name as business_name,
                COALESCE(dwp.phone_number, t.phone) as phone_number,
                COALESCE(dwp.streak_count, 0) as streak_count,
                u.display_name as owner_name
            FROM {$wpdb->prefix}sf_tenants t
            LEFT JOIN {$wpdb->prefix}sf_daily_win_preferences dwp ON t.id = dwp.tenant_id
            LEFT JOIN {$wpdb->prefix}sf_tenant_users tu ON t.id = tu.tenant_id
            LEFT JOIN {$wpdb->users} u ON tu.user_id = u.ID
            WHERE t.id = %d
            LIMIT 1
        ", $tenant_id));
        
        if (!$merchant || empty($merchant->phone_number)) {
            return new WP_REST_Response([
                'success' => false,
                'error' => __('Phone number not configured', 'systemforce-erp')
            ], 400);
        }
        
        $service = SF_Daily_Win_Service::get_instance();
        $result = $service->send_daily_win($merchant);
        
        return new WP_REST_Response($result);
    }
    
    /**
     * Trigger all daily wins (super admin)
     */
    public function trigger_all(WP_REST_Request $request): WP_REST_Response {
        $service = SF_Daily_Win_Service::get_instance();
        $results = $service->send_all_daily_wins();
        
        return new WP_REST_Response($results);
    }
    
    /**
     * Preview message without sending
     */
    public function preview_message(WP_REST_Request $request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        $service = SF_Daily_Win_Service::get_instance();
        $stats = $service->get_merchant_stats($tenant_id);
        
        global $wpdb;
        $merchant = $wpdb->get_row($wpdb->prepare("
            SELECT 
                t.name as business_name,
                COALESCE(dwp.streak_count, 0) as streak_count,
                u.display_name as owner_name
            FROM {$wpdb->prefix}sf_tenants t
            LEFT JOIN {$wpdb->prefix}sf_daily_win_preferences dwp ON t.id = dwp.tenant_id
            LEFT JOIN {$wpdb->prefix}sf_tenant_users tu ON t.id = tu.tenant_id
            LEFT JOIN {$wpdb->users} u ON tu.user_id = u.ID
            WHERE t.id = %d
            LIMIT 1
        ", $tenant_id));
        
        // Use reflection to call private method (for preview only)
        $reflection = new ReflectionClass($service);
        $method = $reflection->getMethod('generate_message');
        $method->setAccessible(true);
        
        $message = $method->invoke($service, $merchant, $stats);
        
        return new WP_REST_Response([
            'message' => $message,
            'stats' => $stats
        ]);
    }
    
    /**
     * Permission check - authenticated user
     */
    public function check_permission(): bool {
        return is_user_logged_in() && SF_Tenant::get_current_tenant_id() !== null;
    }
    
    /**
     * Permission check - tenant admin
     */
    public function check_admin_permission(): bool {
        return current_user_can('sf_manage_tenant');
    }
    
    /**
     * Permission check - super admin
     */
    public function check_super_admin(): bool {
        return current_user_can('manage_options');
    }
}

// Initialize
add_action('rest_api_init', function() {
    SF_Daily_Win_API::get_instance();
});
