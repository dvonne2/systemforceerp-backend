<?php
/**
 * SystemForce ERP - Logistics Module
 * 
 * Order queue management and DA auto-assignment algorithm
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) exit;

class SF_Logistics {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('wp_ajax_sf_get_logistics_queue', [$this, 'ajax_get_queue']);
        add_action('wp_ajax_sf_assign_da', [$this, 'ajax_assign_da']);
        add_action('wp_ajax_sf_auto_assign_orders', [$this, 'ajax_auto_assign']);
        add_action('wp_ajax_sf_get_da_availability', [$this, 'ajax_get_da_availability']);
    }
    
    /**
     * Assign DA to order (Legacy + Enhanced)
     */
    public static function assign_da($order_id, $da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Verify DA is valid and has capacity
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents 
             WHERE id = %d AND tenant_id = %d AND status = 'active'",
            $da_id, $tenant_id
        ));
        
        if (!$da) {
            return new WP_Error('invalid_da', __('Delivery agent not found or inactive', 'systemforce-erp'));
        }
        
        if ($da->current_assigned >= $da->max_daily_orders) {
            return new WP_Error('da_full', __('Delivery agent at capacity', 'systemforce-erp'));
        }
        
        if ($da->cash_balance >= $da->cash_liability_limit) {
            return new WP_Error('cash_limit', __('Delivery agent cash liability limit reached', 'systemforce-erp'));
        }
        
        if ($da->reconciliation_status === 'failed') {
            return new WP_Error('reconciliation_failed', __('Delivery agent has failed reconciliation', 'systemforce-erp'));
        }
        
        // Fire assignment hook (this handles status update, stock transfer, etc.)
        do_action('sf_order_assigned', $order_id, $da_id, $tenant_id);
        
        SF_Audit::log('order_assigned', "Order #$order_id assigned to DA #$da_id", $order_id, $tenant_id);
        
        return true;
    }
    
    /**
     * Get pending orders (Legacy + Enhanced)
     */
    public static function get_pending_orders($tenant_id = null, $filters = []) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $where = "o.tenant_id = %d AND o.status = 'confirmed' AND o.da_id IS NULL";
        $params = [$tenant_id];
        
        if (!empty($filters['state'])) {
            $where .= " AND o.customer_state = %s";
            $params[] = $filters['state'];
        }
        
        if (!empty($filters['priority'])) {
            $where .= " AND lq.priority = %s";
            $params[] = $filters['priority'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT o.*, lq.priority, lq.created_at as queued_at,
                    TIMESTAMPDIFF(HOUR, o.created_at, NOW()) as hours_waiting
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_logistics_queue lq ON o.id = lq.order_id
             WHERE $where
             ORDER BY 
                 CASE lq.priority 
                     WHEN 'urgent' THEN 1 
                     WHEN 'high' THEN 2 
                     WHEN 'normal' THEN 3 
                     WHEN 'low' THEN 4 
                     ELSE 5 
                 END,
                 o.created_at ASC",
            ...$params
        ));
    }
    
    /**
     * Auto-assign orders to DAs
     */
    public function auto_assign_orders($tenant_id, $limit = 50) {
        $pending = self::get_pending_orders($tenant_id);
        $assigned = 0;
        $errors = [];
        
        foreach (array_slice($pending, 0, $limit) as $order) {
            $da = $this->find_best_da($order, $tenant_id);
            
            if ($da) {
                $result = self::assign_da($order->id, $da->id, $tenant_id);
                if (is_wp_error($result)) {
                    $errors[] = "Order #{$order->id}: " . $result->get_error_message();
                } else {
                    $assigned++;
                }
            } else {
                $errors[] = "Order #{$order->id}: No available DA for {$order->customer_state}";
            }
        }
        
        return [
            'assigned' => $assigned,
            'pending' => count($pending) - $assigned,
            'errors' => $errors
        ];
    }
    
    /**
     * Find best DA for order
     */
    public function find_best_da($order, $tenant_id) {
        global $wpdb;
        
        // Score-based selection:
        // - Same state (required)
        // - Has capacity (required)
        // - Under cash limit (required)
        // - Reconciliation passed (required)
        // - Higher DSR (better)
        // - Lower current load (better)
        // - Covers customer's LGA (bonus)
        
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT da.*,
                    (da.max_daily_orders - da.current_assigned) as available_capacity,
                    (da.cash_liability_limit - da.cash_balance) as available_cash_limit,
                    (
                        (da.delivery_success_rate / 10) +
                        ((da.max_daily_orders - da.current_assigned) * 2) +
                        CASE WHEN JSON_CONTAINS(da.lgas, %s) THEN 10 ELSE 0 END
                    ) as score
             FROM {$wpdb->prefix}sf_delivery_agents da
             WHERE da.tenant_id = %d
             AND da.state = %s
             AND da.status = 'active'
             AND da.current_assigned < da.max_daily_orders
             AND da.cash_balance < da.cash_liability_limit
             AND (da.reconciliation_status IS NULL OR da.reconciliation_status != 'failed')
             ORDER BY score DESC
             LIMIT 1",
            json_encode($order->customer_lga),
            $tenant_id,
            $order->customer_state
        ));
        
        return $da;
    }
    
    /**
     * Get DA availability by state
     */
    public function get_da_availability($tenant_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                state,
                COUNT(*) as total_das,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_das,
                SUM(max_daily_orders) as total_capacity,
                SUM(current_assigned) as current_load,
                SUM(max_daily_orders - current_assigned) as available_capacity,
                AVG(delivery_success_rate) as avg_dsr
             FROM {$wpdb->prefix}sf_delivery_agents
             WHERE tenant_id = %d
             GROUP BY state
             ORDER BY state",
            $tenant_id
        ));
    }
    
    /**
     * Get queue statistics
     */
    public function get_queue_stats($tenant_id) {
        global $wpdb;
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_pending,
                SUM(CASE WHEN lq.priority = 'urgent' THEN 1 ELSE 0 END) as urgent,
                SUM(CASE WHEN lq.priority = 'high' THEN 1 ELSE 0 END) as high,
                SUM(CASE WHEN lq.priority = 'normal' THEN 1 ELSE 0 END) as normal,
                SUM(CASE WHEN TIMESTAMPDIFF(HOUR, o.created_at, NOW()) > 24 THEN 1 ELSE 0 END) as over_24h,
                AVG(TIMESTAMPDIFF(HOUR, o.created_at, NOW())) as avg_wait_hours
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_logistics_queue lq ON o.id = lq.order_id
             WHERE o.tenant_id = %d AND o.status = 'confirmed' AND o.da_id IS NULL",
            $tenant_id
        ));
        
        // By state
        $by_state = $wpdb->get_results($wpdb->prepare(
            "SELECT customer_state as state, COUNT(*) as count
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'confirmed' AND da_id IS NULL
             GROUP BY customer_state
             ORDER BY count DESC",
            $tenant_id
        ));
        
        return [
            'total' => (int) $stats->total_pending,
            'by_priority' => [
                'urgent' => (int) $stats->urgent,
                'high' => (int) $stats->high,
                'normal' => (int) $stats->normal
            ],
            'over_24h' => (int) $stats->over_24h,
            'avg_wait_hours' => round($stats->avg_wait_hours ?? 0, 1),
            'by_state' => $by_state
        ];
    }
    
    // AJAX Handlers
    public function ajax_get_queue() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only logistics/warehouse staff can view queue
        if (!current_user_can('sf_logistics_manager') && 
            !current_user_can('sf_warehouse_manager') &&
            !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        // Sanitize filter inputs
        $filters = [
            'state' => sanitize_text_field($_POST['state'] ?? ''),
            'status' => sanitize_text_field($_POST['status'] ?? ''),
            'priority' => sanitize_text_field($_POST['priority'] ?? ''),
            'da_id' => (int) ($_POST['da_id'] ?? 0),
            'limit' => min(100, max(1, (int) ($_POST['limit'] ?? 50))),
            'offset' => max(0, (int) ($_POST['offset'] ?? 0))
        ];
        
        $orders = self::get_pending_orders($tenant_id, $filters);
        $stats = $this->get_queue_stats($tenant_id);
        
        wp_send_json_success(['orders' => $orders, 'stats' => $stats]);
    }
    
    public function ajax_assign_da() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_logistics_manager') && !current_user_can('sf_warehouse_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $order_id = (int) $_POST['order_id'];
        $da_id = (int) $_POST['da_id'];
        
        if ($order_id <= 0 || $da_id <= 0) {
            wp_send_json_error(__('Invalid order or DA ID', 'systemforce-erp'));
        }
        
        $result = self::assign_da($order_id, $da_id);
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_auto_assign() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_logistics_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $limit = min(100, max(1, (int) ($_POST['limit'] ?? 50)));
        $result = $this->auto_assign_orders(SF_Tenant::get_current_tenant_id(), $limit);
        wp_send_json_success($result);
    }
    
    public function ajax_get_da_availability() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only logistics staff can view DA availability
        if (!current_user_can('sf_logistics_manager') && 
            !current_user_can('sf_warehouse_manager') &&
            !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        wp_send_json_success($this->get_da_availability(SF_Tenant::get_current_tenant_id()));
    }
}

SF_Logistics::get_instance();
