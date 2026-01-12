<?php
/**
 * SystemForce ERP - StructureAtLast Features
 * 
 * Migrated features from StructureAtLast Google Sheets ERP:
 * - Agent Codes (TS01, TS02, DA01, etc.) with badges
 * - Performance Leaderboard with tiers
 * - Customer Retention System (7-180 day follow-ups)
 * - POS-Only Remittance (Moniepoint webhook)
 * - Order Row Locking
 * - Performance-based pay tiers
 * 
 * @version 1.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_StructureAtLast {
    
    // Agent badge configurations
    const AGENT_BADGES = array(
        'TS01' => array('emoji' => '🟣', 'color' => '#9333ea', 'name' => 'Purple'),
        'TS02' => array('emoji' => '🟢', 'color' => '#22c55e', 'name' => 'Green'),
        'TS03' => array('emoji' => '🔵', 'color' => '#3b82f6', 'name' => 'Blue'),
        'TS04' => array('emoji' => '🟠', 'color' => '#f97316', 'name' => 'Orange'),
        'TS05' => array('emoji' => '🔴', 'color' => '#ef4444', 'name' => 'Red'),
        'TS06' => array('emoji' => '🟡', 'color' => '#eab308', 'name' => 'Yellow'),
        'TS07' => array('emoji' => '⚪', 'color' => '#6b7280', 'name' => 'Gray'),
        'TS08' => array('emoji' => '🟤', 'color' => '#78350f', 'name' => 'Brown'),
        'DA01' => array('emoji' => '🚚', 'color' => '#0891b2', 'name' => 'Cyan'),
        'DA02' => array('emoji' => '🚚', 'color' => '#0d9488', 'name' => 'Teal'),
        'DA03' => array('emoji' => '🚚', 'color' => '#059669', 'name' => 'Emerald'),
        'DA04' => array('emoji' => '🚚', 'color' => '#16a34a', 'name' => 'Green'),
        'DA05' => array('emoji' => '🚚', 'color' => '#ca8a04', 'name' => 'Yellow'),
        'IM01' => array('emoji' => '📦', 'color' => '#7c3aed', 'name' => 'Violet'),
        'IM02' => array('emoji' => '📦', 'color' => '#a855f7', 'name' => 'Purple'),
    );
    
    // Performance tier thresholds
    const PERFORMANCE_TIERS = array(
        'HIGH' => array('min_rate' => 80, 'label' => '🏆 HIGH PERFORMER', 'multiplier' => 1.0),
        'STANDARD' => array('min_rate' => 70, 'label' => '📊 STANDARD', 'multiplier' => 0.7),
        'TRAINING' => array('min_rate' => 0, 'label' => '⚠️ TRAINING', 'multiplier' => 0.5),
    );
    
    // Customer retention schedule (days after purchase)
    const RETENTION_SCHEDULE = array(7, 14, 30, 60, 90, 120, 150, 180);
    
    // DA Speed incentive tiers (hours)
    const DA_INCENTIVES = array(
        'FAST' => array('max_hours' => 10, 'bonus_percent' => 40),      // Under 10 hours
        'STANDARD' => array('max_hours' => 24, 'bonus_percent' => 20),  // Within 24 hours
        'SLOW' => array('max_hours' => 999, 'bonus_percent' => 0),      // After 24 hours
    );
    
    /**
     * Initialize
     */
    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
        
        // Cron jobs for automated tasks
        add_action('sf_daily_retention_check', array(__CLASS__, 'process_retention_followups'));
        add_action('sf_weekly_performance_check', array(__CLASS__, 'weekly_performance_review'));
        add_action('sf_friday_stock_audit', array(__CLASS__, 'send_friday_stock_reminders'));
        
        // Hook into order status changes
        add_action('sf_order_status_changed', array(__CLASS__, 'on_order_status_change'), 10, 4);
    }
    
    /**
     * Register REST API routes
     */
    public static function register_routes() {
        $namespace = 'systemforce/v1';
        
        // =====================================================
        // AGENT MANAGEMENT
        // =====================================================
        
        // Get all agents with codes and performance
        register_rest_route($namespace, '/agents', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_agents'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Get next available agent code
        register_rest_route($namespace, '/agents/next-code', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_next_agent_code'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Assign agent code to user
        register_rest_route($namespace, '/agents/assign-code', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'assign_agent_code'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // =====================================================
        // LEADERBOARD & PERFORMANCE
        // =====================================================
        
        // Get telesales leaderboard
        register_rest_route($namespace, '/leaderboard/telesales', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_telesales_leaderboard'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Get DA leaderboard
        register_rest_route($namespace, '/leaderboard/da', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_da_leaderboard'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Get agent performance details
        register_rest_route($namespace, '/agents/(?P<agent_code>[A-Z]{2}\d{2})/performance', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_agent_performance'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // =====================================================
        // ROUND-ROBIN ASSIGNMENT
        // =====================================================
        
        // Get next telesales agent (round-robin)
        register_rest_route($namespace, '/assignment/next-telesales', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_next_telesales'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Reset rotation
        register_rest_route($namespace, '/assignment/reset-rotation', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'reset_rotation'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // =====================================================
        // CUSTOMER RETENTION
        // =====================================================
        
        // Get customer retention data
        register_rest_route($namespace, '/retention/customers', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_retention_customers'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Get scheduled follow-ups
        register_rest_route($namespace, '/retention/followups', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_scheduled_followups'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Mark follow-up as sent/completed
        register_rest_route($namespace, '/retention/followups/(?P<id>\d+)', array(
            'methods' => 'PUT',
            'callback' => array(__CLASS__, 'update_followup'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // =====================================================
        // POS REMITTANCE (MONIEPOINT WEBHOOK)
        // =====================================================
        
        // Moniepoint payment webhook (public - uses secret validation)
        register_rest_route($namespace, '/webhook/moniepoint', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'handle_moniepoint_webhook'),
            'permission_callback' => '__return_true',
        ));
        
        // Check if order can be marked as delivered
        register_rest_route($namespace, '/orders/(?P<id>\d+)/can-deliver', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'check_can_deliver'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // =====================================================
        // STOCK AUDIT
        // =====================================================
        
        // Get DA stock for audit
        register_rest_route($namespace, '/audit/da-stock', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_da_stock_audit'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
        
        // Submit stock audit
        register_rest_route($namespace, '/audit/submit', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'submit_stock_audit'),
            'permission_callback' => array('SF_API', 'check_auth'),
        ));
    }
    
    // =========================================================================
    // AGENT MANAGEMENT
    // =========================================================================
    
    /**
     * Get all agents with codes and performance
     */
    public static function get_agents($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        $role = $request->get_param('role'); // telesales, da, im
        
        $agents = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                tu.id,
                tu.user_id,
                tu.role,
                tu.agent_code,
                tu.badge_emoji,
                tu.badge_color,
                tu.status,
                tu.joined_at,
                tu.last_active_at,
                u.display_name,
                u.user_email,
                ap.orders_assigned,
                ap.orders_confirmed,
                ap.orders_delivered,
                ap.orders_cancelled,
                ap.success_rate,
                ap.current_tier,
                ap.weeks_below_threshold,
                ap.last_rate,
                ap.updated_at as performance_updated
             FROM {$wpdb->prefix}sf_tenant_users tu
             LEFT JOIN {$wpdb->users} u ON tu.user_id = u.ID
             LEFT JOIN {$wpdb->prefix}sf_agent_performance ap ON tu.id = ap.agent_id AND ap.tenant_id = %d
             WHERE tu.tenant_id = %d
             AND tu.status = 'active'
             " . ($role ? "AND tu.role = %s" : "") . "
             ORDER BY tu.agent_code ASC",
            $tenant_id,
            $tenant_id,
            $role
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'agents' => $agents,
            'badges' => self::AGENT_BADGES,
            'tiers' => self::PERFORMANCE_TIERS,
        ));
    }
    
    /**
     * Get next available agent code
     */
    public static function get_next_agent_code($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $role = $request->get_param('role') ?: 'telesales';
        
        $prefix = 'TS';
        if ($role === 'delivery_agent' || $role === 'da') $prefix = 'DA';
        if ($role === 'inventory_manager' || $role === 'im') $prefix = 'IM';
        
        // Get highest existing code for this prefix
        $highest = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(CAST(SUBSTRING(agent_code, 3) AS UNSIGNED)) 
             FROM {$wpdb->prefix}sf_tenant_users 
             WHERE tenant_id = %d AND agent_code LIKE %s",
            $tenant_id,
            $prefix . '%'
        ));
        
        $next_num = ($highest ?: 0) + 1;
        $next_code = $prefix . str_pad($next_num, 2, '0', STR_PAD_LEFT);
        
        // Get badge for this code
        $badge = isset(self::AGENT_BADGES[$next_code]) 
            ? self::AGENT_BADGES[$next_code] 
            : array('emoji' => '⚪', 'color' => '#6b7280', 'name' => 'Default');
        
        return new WP_REST_Response(array(
            'success' => true,
            'next_code' => $next_code,
            'badge' => $badge,
        ));
    }
    
    /**
     * Assign agent code to user
     */
    public static function assign_agent_code($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        $user_id = intval($request->get_param('user_id'));
        $agent_code = strtoupper(sanitize_text_field($request->get_param('agent_code')));
        
        // Validate code format
        if (!preg_match('/^(TS|DA|IM)\d{2}$/', $agent_code)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Invalid agent code format. Use TS01, DA01, or IM01 format.',
            ), 400);
        }
        
        // Check if code already exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenant_users 
             WHERE tenant_id = %d AND agent_code = %s AND user_id != %d",
            $tenant_id, $agent_code, $user_id
        ));
        
        if ($exists) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'This agent code is already assigned to another user.',
            ), 400);
        }
        
        // Get badge for this code
        $badge = isset(self::AGENT_BADGES[$agent_code]) 
            ? self::AGENT_BADGES[$agent_code] 
            : array('emoji' => '⚪', 'color' => '#6b7280', 'name' => 'Default');
        
        // Update user
        $wpdb->update(
            $wpdb->prefix . 'sf_tenant_users',
            array(
                'agent_code' => $agent_code,
                'badge_emoji' => $badge['emoji'],
                'badge_color' => $badge['color'],
            ),
            array('tenant_id' => $tenant_id, 'user_id' => $user_id)
        );
        
        // Initialize performance record
        self::init_agent_performance($tenant_id, $user_id, $agent_code);
        
        // Log
        SF_Audit::log($tenant_id, 'agent_code_assigned', "Agent code {$agent_code} assigned to user {$user_id}");
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => "Agent code {$agent_code} assigned successfully.",
            'badge' => $badge,
        ));
    }
    
    /**
     * Initialize agent performance record
     */
    private static function init_agent_performance($tenant_id, $user_id, $agent_code) {
        global $wpdb;
        
        // Get agent_id from tenant_users
        $agent_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenant_users 
             WHERE tenant_id = %d AND user_id = %d",
            $tenant_id, $user_id
        ));
        
        if (!$agent_id) return;
        
        // Check if record exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_agent_performance 
             WHERE tenant_id = %d AND agent_id = %d",
            $tenant_id, $agent_id
        ));
        
        if (!$exists) {
            $wpdb->insert($wpdb->prefix . 'sf_agent_performance', array(
                'tenant_id' => $tenant_id,
                'agent_id' => $agent_id,
                'agent_code' => $agent_code,
                'orders_assigned' => 0,
                'orders_confirmed' => 0,
                'orders_delivered' => 0,
                'orders_cancelled' => 0,
                'success_rate' => 0,
                'current_tier' => 'STANDARD',
                'weeks_below_threshold' => 0,
                'last_rate' => 0,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ));
        }
    }
    
    // =========================================================================
    // LEADERBOARD & PERFORMANCE
    // =========================================================================
    
    /**
     * Get telesales leaderboard
     */
    public static function get_telesales_leaderboard($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $period = $request->get_param('period') ?: 'month'; // today, week, month, all
        
        $date_filter = self::get_date_filter($period);
        
        $leaderboard = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                tu.agent_code,
                tu.badge_emoji,
                tu.badge_color,
                u.display_name,
                COUNT(o.id) as orders_assigned,
                SUM(CASE WHEN o.status IN ('confirmed', 'assigned', 'in_transit', 'delivered') THEN 1 ELSE 0 END) as orders_confirmed,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as orders_delivered,
                SUM(CASE WHEN o.status IN ('cancelled', 'returned') THEN 1 ELSE 0 END) as orders_cancelled,
                SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as revenue_generated,
                ap.current_tier,
                ap.weeks_below_threshold,
                ap.last_rate
             FROM {$wpdb->prefix}sf_tenant_users tu
             LEFT JOIN {$wpdb->users} u ON tu.user_id = u.ID
             LEFT JOIN {$wpdb->prefix}sf_orders o ON o.telesales_id = tu.user_id 
                AND o.tenant_id = %d {$date_filter}
             LEFT JOIN {$wpdb->prefix}sf_agent_performance ap ON tu.id = ap.agent_id
             WHERE tu.tenant_id = %d
             AND tu.role = 'sf_telesales'
             AND tu.status = 'active'
             AND tu.agent_code IS NOT NULL
             GROUP BY tu.id
             ORDER BY orders_delivered DESC, orders_confirmed DESC",
            $tenant_id,
            $tenant_id
        ));
        
        // Calculate success rates and add rank
        $rank = 1;
        foreach ($leaderboard as &$agent) {
            $completed = $agent->orders_delivered + $agent->orders_cancelled;
            $agent->success_rate = $completed > 0 
                ? round(($agent->orders_delivered / $completed) * 100, 1) 
                : 0;
            
            // Determine tier
            $agent->tier = self::get_performance_tier($agent->success_rate);
            $agent->tier_label = self::PERFORMANCE_TIERS[$agent->tier]['label'];
            
            // Rate change indicator
            $agent->rate_change = $agent->success_rate - ($agent->last_rate ?: 0);
            $agent->rate_change_indicator = $agent->rate_change > 0 ? '📈' : ($agent->rate_change < 0 ? '📉' : '➡️');
            
            // Rank
            $agent->rank = $rank++;
            $agent->medal = $agent->rank === 1 ? '🥇' : ($agent->rank === 2 ? '🥈' : ($agent->rank === 3 ? '🥉' : ''));
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'leaderboard' => $leaderboard,
            'period' => $period,
            'tiers' => self::PERFORMANCE_TIERS,
        ));
    }
    
    /**
     * Get DA leaderboard
     */
    public static function get_da_leaderboard($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $period = $request->get_param('period') ?: 'month';
        
        $date_filter = self::get_date_filter($period);
        
        $leaderboard = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                da.hub_code as agent_code,
                da.name as display_name,
                da.phone,
                da.state,
                COUNT(o.id) as orders_assigned,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as orders_delivered,
                SUM(CASE WHEN o.status IN ('cancelled', 'returned') THEN 1 ELSE 0 END) as orders_failed,
                SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as revenue_delivered,
                SUM(CASE WHEN o.status = 'delivered' THEN o.da_fee ELSE 0 END) as earnings,
                AVG(CASE WHEN o.status = 'delivered' AND o.delivered_at IS NOT NULL AND o.assigned_at IS NOT NULL 
                    THEN TIMESTAMPDIFF(HOUR, o.assigned_at, o.delivered_at) ELSE NULL END) as avg_delivery_hours,
                da.current_dsr
             FROM {$wpdb->prefix}sf_delivery_agents da
             LEFT JOIN {$wpdb->prefix}sf_orders o ON o.da_id = da.id 
                AND o.tenant_id = %d {$date_filter}
             WHERE da.tenant_id = %d
             AND da.status = 'active'
             GROUP BY da.id
             ORDER BY orders_delivered DESC",
            $tenant_id,
            $tenant_id
        ));
        
        // Calculate metrics and add badges
        $rank = 1;
        foreach ($leaderboard as &$da) {
            $total = $da->orders_delivered + $da->orders_failed;
            $da->success_rate = $total > 0 ? round(($da->orders_delivered / $total) * 100, 1) : 0;
            
            // Speed incentive tier
            $da->speed_tier = 'SLOW';
            if ($da->avg_delivery_hours !== null) {
                if ($da->avg_delivery_hours < 10) $da->speed_tier = 'FAST';
                elseif ($da->avg_delivery_hours < 24) $da->speed_tier = 'STANDARD';
            }
            $da->speed_bonus_percent = self::DA_INCENTIVES[$da->speed_tier]['bonus_percent'];
            
            // Emoji badge based on code
            $badge_key = $da->agent_code;
            $da->badge_emoji = isset(self::AGENT_BADGES[$badge_key]) ? self::AGENT_BADGES[$badge_key]['emoji'] : '🚚';
            $da->badge_color = isset(self::AGENT_BADGES[$badge_key]) ? self::AGENT_BADGES[$badge_key]['color'] : '#6b7280';
            
            $da->rank = $rank++;
            $da->medal = $da->rank === 1 ? '🥇' : ($da->rank === 2 ? '🥈' : ($da->rank === 3 ? '🥉' : ''));
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'leaderboard' => $leaderboard,
            'period' => $period,
            'speed_incentives' => self::DA_INCENTIVES,
        ));
    }
    
    /**
     * Get agent performance details
     */
    public static function get_agent_performance($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $agent_code = $request->get_param('agent_code');
        
        $performance = $wpdb->get_row($wpdb->prepare(
            "SELECT ap.*, tu.agent_code, tu.badge_emoji, tu.badge_color, u.display_name
             FROM {$wpdb->prefix}sf_agent_performance ap
             JOIN {$wpdb->prefix}sf_tenant_users tu ON ap.agent_id = tu.id
             JOIN {$wpdb->users} u ON tu.user_id = u.ID
             WHERE ap.tenant_id = %d AND tu.agent_code = %s",
            $tenant_id, $agent_code
        ));
        
        if (!$performance) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Agent not found',
            ), 404);
        }
        
        // Get recent orders
        $recent_orders = $wpdb->get_results($wpdb->prepare(
            "SELECT order_number, status, total_amount, created_at
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND telesales_id = (
                SELECT user_id FROM {$wpdb->prefix}sf_tenant_users 
                WHERE tenant_id = %d AND agent_code = %s
             )
             ORDER BY created_at DESC
             LIMIT 10",
            $tenant_id, $tenant_id, $agent_code
        ));
        
        // Get weekly trend
        $weekly_trend = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                YEARWEEK(created_at) as week,
                COUNT(*) as orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND telesales_id = (
                SELECT user_id FROM {$wpdb->prefix}sf_tenant_users 
                WHERE tenant_id = %d AND agent_code = %s
             )
             AND created_at >= DATE_SUB(NOW(), INTERVAL 8 WEEK)
             GROUP BY YEARWEEK(created_at)
             ORDER BY week DESC",
            $tenant_id, $tenant_id, $agent_code
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'performance' => $performance,
            'recent_orders' => $recent_orders,
            'weekly_trend' => $weekly_trend,
            'tiers' => self::PERFORMANCE_TIERS,
        ));
    }
    
    // =========================================================================
    // ROUND-ROBIN ASSIGNMENT
    // =========================================================================
    
    /**
     * Get next telesales agent (round-robin)
     */
    public static function get_next_telesales($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        // Get all active telesales agents with codes
        $agents = $wpdb->get_results($wpdb->prepare(
            "SELECT tu.id, tu.user_id, tu.agent_code, tu.badge_emoji, tu.badge_color, u.display_name
             FROM {$wpdb->prefix}sf_tenant_users tu
             JOIN {$wpdb->users} u ON tu.user_id = u.ID
             WHERE tu.tenant_id = %d
             AND tu.role = 'sf_telesales'
             AND tu.status = 'active'
             AND tu.agent_code IS NOT NULL
             ORDER BY tu.agent_code ASC",
            $tenant_id
        ));
        
        if (empty($agents)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'No active telesales agents available',
            ), 404);
        }
        
        // Get last assigned index
        $last_index = intval(get_option("sf_tenant_{$tenant_id}_last_ts_index", -1));
        
        // Calculate next index (round-robin)
        $next_index = ($last_index + 1) % count($agents);
        
        // Save new index
        update_option("sf_tenant_{$tenant_id}_last_ts_index", $next_index);
        
        $assigned = $agents[$next_index];
        
        // Update last active
        $wpdb->update(
            $wpdb->prefix . 'sf_tenant_users',
            array('last_active_at' => current_time('mysql')),
            array('id' => $assigned->id)
        );
        
        // Increment orders assigned in performance
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_agent_performance 
             SET orders_assigned = orders_assigned + 1, updated_at = NOW()
             WHERE tenant_id = %d AND agent_id = %d",
            $tenant_id, $assigned->id
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'agent' => $assigned,
            'rotation_index' => $next_index,
            'total_agents' => count($agents),
        ));
    }
    
    /**
     * Reset rotation
     */
    public static function reset_rotation($request) {
        $tenant_id = SF_API::tenant_id();
        delete_option("sf_tenant_{$tenant_id}_last_ts_index");
        
        SF_Audit::log($tenant_id, 'rotation_reset', 'Telesales rotation reset');
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Rotation reset successfully',
        ));
    }
    
    // =========================================================================
    // CUSTOMER RETENTION
    // =========================================================================
    
    /**
     * Get customer retention data
     */
    public static function get_retention_customers($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $status = $request->get_param('status'); // active, at_risk, lapsed, lost, vip
        
        $customers = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                c.*,
                DATEDIFF(NOW(), c.last_order_at) as days_since_order,
                CASE 
                    WHEN c.total_orders >= 3 THEN 'vip'
                    WHEN DATEDIFF(NOW(), c.last_order_at) > 180 THEN 'lost'
                    WHEN DATEDIFF(NOW(), c.last_order_at) > 90 THEN 'lapsed'
                    WHEN DATEDIFF(NOW(), c.last_order_at) > 60 THEN 'at_risk'
                    WHEN DATEDIFF(NOW(), c.last_order_at) > 30 THEN 'engaged'
                    ELSE 'active'
                END as retention_status
             FROM {$wpdb->prefix}sf_customers c
             WHERE c.tenant_id = %d
             AND c.last_order_at IS NOT NULL
             " . ($status ? "HAVING retention_status = %s" : "") . "
             ORDER BY c.last_order_at DESC",
            $tenant_id,
            $status
        ));
        
        // Summary stats
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_customers,
                SUM(CASE WHEN total_orders >= 3 THEN 1 ELSE 0 END) as vip_count,
                SUM(CASE WHEN DATEDIFF(NOW(), last_order_at) <= 30 THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN DATEDIFF(NOW(), last_order_at) BETWEEN 31 AND 60 THEN 1 ELSE 0 END) as engaged_count,
                SUM(CASE WHEN DATEDIFF(NOW(), last_order_at) BETWEEN 61 AND 90 THEN 1 ELSE 0 END) as at_risk_count,
                SUM(CASE WHEN DATEDIFF(NOW(), last_order_at) BETWEEN 91 AND 180 THEN 1 ELSE 0 END) as lapsed_count,
                SUM(CASE WHEN DATEDIFF(NOW(), last_order_at) > 180 THEN 1 ELSE 0 END) as lost_count
             FROM {$wpdb->prefix}sf_customers
             WHERE tenant_id = %d AND last_order_at IS NOT NULL",
            $tenant_id
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'customers' => $customers,
            'summary' => $summary,
            'retention_schedule' => self::RETENTION_SCHEDULE,
        ));
    }
    
    /**
     * Get scheduled follow-ups
     */
    public static function get_scheduled_followups($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $status = $request->get_param('status') ?: 'scheduled'; // scheduled, sent, responded, converted
        
        $followups = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                rf.*,
                c.name as customer_name,
                c.phone,
                c.email,
                c.total_orders,
                c.total_spent
             FROM {$wpdb->prefix}sf_retention_followups rf
             JOIN {$wpdb->prefix}sf_customers c ON rf.customer_id = c.id
             WHERE rf.tenant_id = %d
             AND rf.status = %s
             ORDER BY rf.scheduled_date ASC",
            $tenant_id, $status
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'followups' => $followups,
        ));
    }
    
    /**
     * Update follow-up status
     */
    public static function update_followup($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $followup_id = $request->get_param('id');
        
        $status = sanitize_text_field($request->get_param('status'));
        $response = sanitize_textarea_field($request->get_param('response'));
        $notes = sanitize_textarea_field($request->get_param('notes'));
        
        $wpdb->update(
            $wpdb->prefix . 'sf_retention_followups',
            array(
                'status' => $status,
                'sent_date' => $status === 'sent' ? current_time('mysql') : null,
                'response' => $response,
                'notes' => $notes,
                'updated_at' => current_time('mysql'),
            ),
            array('id' => $followup_id, 'tenant_id' => $tenant_id)
        );
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Follow-up updated',
        ));
    }
    
    /**
     * Schedule customer follow-ups after order delivery
     */
    public static function schedule_customer_followups($tenant_id, $customer_id, $order_date) {
        global $wpdb;
        
        // Remove existing scheduled (not sent) follow-ups
        $wpdb->delete(
            $wpdb->prefix . 'sf_retention_followups',
            array(
                'tenant_id' => $tenant_id,
                'customer_id' => $customer_id,
                'status' => 'scheduled',
            )
        );
        
        // Schedule new follow-ups
        foreach (self::RETENTION_SCHEDULE as $days) {
            $scheduled_date = date('Y-m-d', strtotime($order_date . " + {$days} days"));
            
            $wpdb->insert($wpdb->prefix . 'sf_retention_followups', array(
                'tenant_id' => $tenant_id,
                'customer_id' => $customer_id,
                'followup_day' => $days,
                'scheduled_date' => $scheduled_date,
                'status' => 'scheduled',
                'created_at' => current_time('mysql'),
            ));
        }
    }
    
    /**
     * Process retention follow-ups (cron job - daily)
     */
    public static function process_retention_followups() {
        global $wpdb;
        
        // Get all tenants
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status IN ('active', 'trial')");
        
        foreach ($tenants as $tenant) {
            // Get today's scheduled follow-ups
            $followups = $wpdb->get_results($wpdb->prepare(
                "SELECT rf.*, c.phone, c.name, c.email
                 FROM {$wpdb->prefix}sf_retention_followups rf
                 JOIN {$wpdb->prefix}sf_customers c ON rf.customer_id = c.id
                 WHERE rf.tenant_id = %d
                 AND rf.status = 'scheduled'
                 AND rf.scheduled_date <= CURDATE()",
                $tenant->id
            ));
            
            foreach ($followups as $followup) {
                // Get retention message
                $message = self::get_retention_message($followup->followup_day, $followup->name);
                
                // TODO: Send via WhatsApp/SMS integration
                // For now, just mark as ready to send
                
                // Log the follow-up
                SF_Audit::log($tenant->id, 'retention_followup_due', 
                    "Day {$followup->followup_day} follow-up due for customer {$followup->phone}");
            }
        }
    }
    
    /**
     * Get retention message template
     */
    private static function get_retention_message($days, $name) {
        $templates = array(
            7 => "Hi {$name}! 💚 It's been a week since your order! How's everything going? We'd love your feedback!",
            14 => "Hey {$name}! 👋 2 weeks with your products! Any questions? We're here to help!",
            30 => "Hi {$name}! 💚 Your products might be running low. Ready for a refill? Reply REORDER!",
            60 => "Hi {$name}! We miss you! 💚 It's been 2 months. Reply HELLO for a special offer!",
            90 => "Hey {$name}! 👋 3 months already! Ready to restart? Reply YES!",
            120 => "Hi {$name}! 💚 We'd love to welcome you back. Reply anytime!",
            150 => "Hi {$name}! 👋 Just checking in! We're here when you're ready!",
            180 => "Hey {$name}! 💚 It's been 6 months! Your hair is waiting! Reply anytime.",
        );
        
        return isset($templates[$days]) ? $templates[$days] : null;
    }
    
    // =========================================================================
    // POS REMITTANCE (MONIEPOINT WEBHOOK)
    // =========================================================================
    
    /**
     * Handle Moniepoint payment webhook
     */
    public static function handle_moniepoint_webhook($request) {
        global $wpdb;
        
        $data = $request->get_json_params();
        
        // Validate webhook secret
        $secret = $request->get_header('X-Webhook-Secret');
        $tenant_secret = get_option('sf_moniepoint_webhook_secret');
        
        if ($secret !== $tenant_secret) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Invalid webhook secret',
            ), 401);
        }
        
        // Parse narration: ORDER_NUMBER-PHONE
        $narration = $data['narration'] ?? '';
        $parts = explode('-', $narration);
        
        if (count($parts) < 2) {
            // Log unmatched payment
            SF_Audit::log(0, 'unmatched_payment', "Unmatched payment: {$narration}, Amount: {$data['amount']}");
            
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Could not parse order from narration',
            ), 400);
        }
        
        $order_number = $parts[0];
        $phone = $parts[1];
        $amount = floatval($data['amount']);
        $transaction_ref = $data['transaction_ref'] ?? '';
        
        // Find order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE order_number = %s",
            $order_number
        ));
        
        if (!$order) {
            SF_Audit::log(0, 'payment_order_not_found', "Payment for unknown order: {$order_number}");
            
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Order not found',
            ), 404);
        }
        
        // Verify amount
        $expected = $order->total_amount;
        if (abs($amount - $expected) > 100) {
            SF_Audit::log($order->tenant_id, 'payment_amount_mismatch', 
                "Payment mismatch for {$order_number}: Expected ₦{$expected}, Got ₦{$amount}");
        }
        
        // Update order - mark as REMITTED
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            array(
                'payment_status' => 'paid',
                'amount_paid' => $amount,
                'status' => $order->status === 'in_transit' ? 'in_transit' : $order->status, // Don't change if already in transit
                'metadata' => json_encode(array_merge(
                    SF_Validator::safe_json_decode($order->metadata, []),
                    array(
                        'pos_remitted' => true,
                        'pos_transaction_ref' => $transaction_ref,
                        'pos_amount' => $amount,
                        'pos_remitted_at' => current_time('mysql'),
                    )
                )),
                'updated_at' => current_time('mysql'),
            ),
            array('id' => $order->id)
        );
        
        // Log
        SF_Audit::log($order->tenant_id, 'pos_payment_verified', 
            "POS payment verified for {$order_number}: ₦{$amount}, Ref: {$transaction_ref}");
        
        // TODO: Send notifications via WhatsApp
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Payment recorded',
            'order_number' => $order_number,
        ));
    }
    
    /**
     * Check if order can be marked as delivered
     */
    public static function check_can_deliver($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $order_id = $request->get_param('id');
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return new WP_REST_Response(array('success' => false, 'message' => 'Order not found'), 404);
        }
        
        $metadata = SF_Validator::safe_json_decode($order->metadata, []);
        $pos_remitted = !empty($metadata['pos_remitted']);
        
        $can_deliver = $pos_remitted || $order->payment_status === 'paid';
        
        return new WP_REST_Response(array(
            'success' => true,
            'can_deliver' => $can_deliver,
            'reason' => $can_deliver ? 'Payment verified' : 'Payment not yet verified via POS',
            'payment_status' => $order->payment_status,
            'pos_remitted' => $pos_remitted,
        ));
    }
    
    // =========================================================================
    // ORDER STATUS CHANGE HOOKS
    // =========================================================================
    
    /**
     * Handle order status change
     */
    public static function on_order_status_change($tenant_id, $order_id, $old_status, $new_status) {
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $order_id
        ));
        
        if (!$order) return;
        
        // Update agent performance
        if ($order->telesales_id) {
            self::update_agent_performance_on_status($tenant_id, $order->telesales_id, $new_status);
        }
        
        // On delivery, schedule retention follow-ups
        if ($new_status === 'delivered' && $order->customer_id) {
            self::schedule_customer_followups($tenant_id, $order->customer_id, current_time('mysql'));
            
            // Update customer stats
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_customers 
                 SET total_orders = total_orders + 1,
                     total_spent = total_spent + %f,
                     last_order_at = NOW()
                 WHERE id = %d",
                $order->total_amount,
                $order->customer_id
            ));
        }
        
        // Check for returning customer
        if ($new_status === 'confirmed' && $order->customer_id) {
            $customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d",
                $order->customer_id
            ));
            
            if ($customer && $customer->total_orders > 0) {
                // Log returning customer
                $order_number = $customer->total_orders + 1;
                SF_Audit::log($tenant_id, 'returning_customer', 
                    "Returning customer! {$customer->name} ({$customer->phone}) - Order #{$order_number}");
            }
        }
    }
    
    /**
     * Update agent performance on status change
     */
    private static function update_agent_performance_on_status($tenant_id, $user_id, $status) {
        global $wpdb;
        
        $agent_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenant_users 
             WHERE tenant_id = %d AND user_id = %d",
            $tenant_id, $user_id
        ));
        
        if (!$agent_id) return;
        
        $field = null;
        if ($status === 'confirmed') $field = 'orders_confirmed';
        elseif ($status === 'delivered') $field = 'orders_delivered';
        elseif ($status === 'cancelled' || $status === 'returned') $field = 'orders_cancelled';
        
        if ($field) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_agent_performance 
                 SET {$field} = {$field} + 1, updated_at = NOW()
                 WHERE tenant_id = %d AND agent_id = %d",
                $tenant_id, $agent_id
            ));
            
            // Recalculate success rate
            self::recalculate_agent_success_rate($tenant_id, $agent_id);
        }
    }
    
    /**
     * Recalculate agent success rate
     */
    private static function recalculate_agent_success_rate($tenant_id, $agent_id) {
        global $wpdb;
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT orders_delivered, orders_cancelled, success_rate as old_rate
             FROM {$wpdb->prefix}sf_agent_performance
             WHERE tenant_id = %d AND agent_id = %d",
            $tenant_id, $agent_id
        ));
        
        if (!$stats) return;
        
        $total = $stats->orders_delivered + $stats->orders_cancelled;
        $new_rate = $total > 0 ? round(($stats->orders_delivered / $total) * 100, 1) : 0;
        
        $new_tier = self::get_performance_tier($new_rate);
        $old_tier = self::get_performance_tier($stats->old_rate);
        
        $wpdb->update(
            $wpdb->prefix . 'sf_agent_performance',
            array(
                'success_rate' => $new_rate,
                'last_rate' => $stats->old_rate,
                'current_tier' => $new_tier,
                'updated_at' => current_time('mysql'),
            ),
            array('tenant_id' => $tenant_id, 'agent_id' => $agent_id)
        );
        
        // Check for tier change and notify
        if ($new_tier !== $old_tier && $total >= 5) {
            self::notify_tier_change($tenant_id, $agent_id, $stats->old_rate, $new_rate, $old_tier, $new_tier);
        }
    }
    
    /**
     * Notify on tier change
     */
    private static function notify_tier_change($tenant_id, $agent_id, $old_rate, $new_rate, $old_tier, $new_tier) {
        global $wpdb;
        
        $agent = $wpdb->get_row($wpdb->prepare(
            "SELECT tu.agent_code, tu.badge_emoji, u.display_name
             FROM {$wpdb->prefix}sf_tenant_users tu
             JOIN {$wpdb->users} u ON tu.user_id = u.ID
             WHERE tu.id = %d",
            $agent_id
        ));
        
        if (!$agent) return;
        
        $message = '';
        
        if ($new_tier === 'HIGH' && $old_tier !== 'HIGH') {
            $message = "🏆 CONGRATULATIONS {$agent->agent_code}! You hit {$new_rate}% - HIGH PERFORMER tier!";
        } elseif ($old_tier === 'HIGH' && $new_tier !== 'HIGH') {
            $message = "⚠️ {$agent->agent_code} dropped to {$new_rate}% - Now in {$new_tier} tier";
        } elseif ($new_rate < 70 && $old_rate >= 70) {
            $message = "⚠️ {$agent->agent_code} dropped below 70% ({$new_rate}%) - TRAINING tier warning!";
        }
        
        if ($message) {
            SF_Audit::log($tenant_id, 'tier_change', $message);
            // TODO: Send WhatsApp notification
        }
    }
    
    /**
     * Weekly performance review (cron)
     */
    public static function weekly_performance_review() {
        global $wpdb;
        
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status IN ('active', 'trial')");
        
        foreach ($tenants as $tenant) {
            $agents = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_agent_performance WHERE tenant_id = %d",
                $tenant->id
            ));
            
            foreach ($agents as $agent) {
                if ($agent->success_rate < 70) {
                    // Increment weeks below threshold
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$wpdb->prefix}sf_agent_performance 
                         SET weeks_below_threshold = weeks_below_threshold + 1
                         WHERE id = %d",
                        $agent->id
                    ));
                    
                    if ($agent->weeks_below_threshold >= 1) {
                        SF_Audit::log($tenant->id, 'performance_warning', 
                            "Agent {$agent->agent_code} at {$agent->success_rate}% for {$agent->weeks_below_threshold} weeks");
                    }
                } else {
                    // Reset counter
                    $wpdb->update(
                        $wpdb->prefix . 'sf_agent_performance',
                        array('weeks_below_threshold' => 0),
                        array('id' => $agent->id)
                    );
                }
            }
        }
    }
    
    // =========================================================================
    // STOCK AUDIT
    // =========================================================================
    
    /**
     * Get DA stock for audit
     */
    public static function get_da_stock_audit($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                da.id,
                da.hub_code,
                da.name,
                da.phone,
                da.state,
                inv.product_id,
                p.name as product_name,
                inv.quantity as system_quantity,
                sa.reported_quantity,
                sa.photo_url,
                sa.submitted_at
             FROM {$wpdb->prefix}sf_delivery_agents da
             LEFT JOIN {$wpdb->prefix}sf_inventory inv ON da.id = inv.location_id 
                AND inv.location_type = 'da' AND inv.tenant_id = %d
             LEFT JOIN {$wpdb->prefix}sf_products p ON inv.product_id = p.id
             LEFT JOIN {$wpdb->prefix}sf_stock_audits sa ON da.id = sa.da_id 
                AND sa.tenant_id = %d AND sa.audit_date = CURDATE()
             WHERE da.tenant_id = %d AND da.status = 'active'
             ORDER BY da.hub_code, p.name",
            $tenant_id, $tenant_id, $tenant_id
        ));
        
        return new WP_REST_Response(array(
            'success' => true,
            'audit_data' => $das,
            'audit_date' => date('Y-m-d'),
        ));
    }
    
    /**
     * Submit stock audit
     */
    public static function submit_stock_audit($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        $da_id = intval($request->get_param('da_id'));
        $products = $request->get_param('products'); // array of {product_id, quantity}
        $photo_url = sanitize_url($request->get_param('photo_url'));
        $notes = sanitize_textarea_field($request->get_param('notes'));
        
        foreach ($products as $product) {
            $wpdb->insert($wpdb->prefix . 'sf_stock_audits', array(
                'tenant_id' => $tenant_id,
                'da_id' => $da_id,
                'product_id' => $product['product_id'],
                'reported_quantity' => $product['quantity'],
                'photo_url' => $photo_url,
                'notes' => $notes,
                'audit_date' => date('Y-m-d'),
                'submitted_by' => get_current_user_id(),
                'submitted_at' => current_time('mysql'),
            ));
            
            // Check for discrepancy
            $system_qty = $wpdb->get_var($wpdb->prepare(
                "SELECT quantity FROM {$wpdb->prefix}sf_inventory 
                 WHERE tenant_id = %d AND location_type = 'da' AND location_id = %d AND product_id = %d",
                $tenant_id, $da_id, $product['product_id']
            ));
            
            if ($system_qty !== null && abs($system_qty - $product['quantity']) > 0) {
                SF_Audit::log($tenant_id, 'stock_discrepancy', 
                    "DA {$da_id} Product {$product['product_id']}: System={$system_qty}, Reported={$product['quantity']}");
            }
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Stock audit submitted',
        ));
    }
    
    /**
     * Send Friday stock reminders (cron)
     */
    public static function send_friday_stock_reminders() {
        // Only run on Fridays
        if (date('N') != 5) return;
        
        global $wpdb;
        
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status IN ('active', 'trial')");
        
        foreach ($tenants as $tenant) {
            $das = $wpdb->get_results($wpdb->prepare(
                "SELECT hub_code, name, phone FROM {$wpdb->prefix}sf_delivery_agents 
                 WHERE tenant_id = %d AND status = 'active'",
                $tenant->id
            ));
            
            foreach ($das as $da) {
                // TODO: Send WhatsApp reminder
                SF_Audit::log($tenant->id, 'stock_audit_reminder', 
                    "Friday stock audit reminder sent to {$da->hub_code} ({$da->phone})");
            }
        }
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    /**
     * Get performance tier from rate
     */
    private static function get_performance_tier($rate) {
        if ($rate >= self::PERFORMANCE_TIERS['HIGH']['min_rate']) return 'HIGH';
        if ($rate >= self::PERFORMANCE_TIERS['STANDARD']['min_rate']) return 'STANDARD';
        return 'TRAINING';
    }
    
    /**
     * Get date filter SQL
     */
    private static function get_date_filter($period) {
        switch ($period) {
            case 'today':
                return "AND DATE(o.created_at) = CURDATE()";
            case 'week':
                return "AND o.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case 'month':
                return "AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            default:
                return "";
        }
    }
}

// Initialize
SF_StructureAtLast::init();
