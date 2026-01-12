<?php
/**
 * Controlled Logistics Transfer Costing (CLTC) - REST API
 * 
 * @package SystemForce_ERP
 * @since 5.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Logistics_Transfer_API {

    const NAMESPACE = 'erp/v1';

    /**
     * Register routes
     */
    public static function register_routes() {
        
        // =====================================================================
        // SETTINGS
        // =====================================================================
        
        // Get tenant settings
        register_rest_route(self::NAMESPACE, '/logistics-transfers/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Update tenant settings
        register_rest_route(self::NAMESPACE, '/logistics-transfers/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // TRANSFER CRUD
        // =====================================================================
        
        // List transfers
        register_rest_route(self::NAMESPACE, '/logistics-transfers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transfers'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Create transfer (Phase 1)
        register_rest_route(self::NAMESPACE, '/logistics-transfers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_transfer'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);
        
        // Get single transfer
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_transfer'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get transfer by reference
        register_rest_route(self::NAMESPACE, '/logistics-transfers/reference/(?P<reference>[A-Za-z0-9-]+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_transfer_by_reference'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // =====================================================================
        // PHASE 2: PARK ARRIVAL & COST ENTRY
        // =====================================================================
        
        // Mark arrived at park
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/arrived-at-park', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'mark_arrived_at_park'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);
        
        // Enter transport cost (KEY FRAUD CONTROL POINT)
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/transport-cost', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'enter_transport_cost'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);

        // =====================================================================
        // PHASE 3: APPROVAL WORKFLOW
        // =====================================================================
        
        // Get pending approvals
        register_rest_route(self::NAMESPACE, '/logistics-transfers/pending-approvals', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pending_approvals'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);
        
        // Approve transfer
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/approve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'approve_transfer'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);
        
        // Reject transfer
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/reject', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reject_transfer'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);
        
        // Request revision
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/request-revision', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'request_revision'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);

        // =====================================================================
        // PHASE 4: IN-TRANSIT
        // =====================================================================
        
        // Mark departed
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/departed', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'mark_departed'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);

        // =====================================================================
        // PHASE 5: DESTINATION CONFIRMATION
        // =====================================================================
        
        // Enter stockkeeper fee
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/stockkeeper-fee', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'enter_stockkeeper_fee'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);
        
        // Enter pickup fee
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/pickup-fee', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'enter_pickup_fee'],
            'permission_callback' => [__CLASS__, 'check_delivery_agent_permission']
        ]);
        
        // Mark picked up
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/picked-up', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'mark_picked_up'],
            'permission_callback' => [__CLASS__, 'check_delivery_agent_permission']
        ]);
        
        // Confirm items received
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/confirm-receipt', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'confirm_items_received'],
            'permission_callback' => [__CLASS__, 'check_delivery_agent_permission']
        ]);

        // =====================================================================
        // PHASE 6: COMPLETION
        // =====================================================================
        
        // Complete transfer
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/complete', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'complete_transfer'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);
        
        // Cancel transfer
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/cancel', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'cancel_transfer'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);

        // =====================================================================
        // AUDIT & HISTORY
        // =====================================================================
        
        // Get audit trail
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/audit', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_audit_trail'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get approval history
        register_rest_route(self::NAMESPACE, '/logistics-transfers/(?P<id>\d+)/approvals', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_approval_history'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // =====================================================================
        // ANALYTICS & FRAUD DETECTION
        // =====================================================================
        
        // Get fraud report
        register_rest_route(self::NAMESPACE, '/logistics-transfers/fraud-report', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_fraud_report'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get manager stats
        register_rest_route(self::NAMESPACE, '/logistics-transfers/manager-stats', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_manager_stats'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);
        
        // Get route stats
        register_rest_route(self::NAMESPACE, '/logistics-transfers/routes', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_route_stats'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get cost analytics
        register_rest_route(self::NAMESPACE, '/logistics-transfers/analytics', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_analytics'],
            'permission_callback' => [__CLASS__, 'check_manager_permission']
        ]);
        
        // Cost calculator/estimator
        register_rest_route(self::NAMESPACE, '/logistics-transfers/estimate-cost', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'estimate_cost'],
            'permission_callback' => [__CLASS__, 'check_logistics_permission']
        ]);
    }

    // =========================================================================
    // PERMISSION CALLBACKS
    // =========================================================================

    public static function check_permission($request) {
        return is_user_logged_in();
    }

    public static function check_admin_permission($request) {
        return current_user_can('manage_options') || current_user_can('sf_manage_settings');
    }

    public static function check_manager_permission($request) {
        return current_user_can('manage_options') || 
               current_user_can('sf_logistics_manager') ||
               current_user_can('sf_operations_manager') ||
               current_user_can('sf_gm');
    }

    public static function check_logistics_permission($request) {
        return current_user_can('sf_logistics') || 
               current_user_can('sf_logistics_manager') ||
               current_user_can('manage_options');
    }

    public static function check_delivery_agent_permission($request) {
        return current_user_can('sf_delivery_agent') || 
               current_user_can('sf_logistics') ||
               current_user_can('manage_options');
    }

    // =========================================================================
    // SETTINGS HANDLERS
    // =========================================================================

    public static function get_settings($request) {
        $settings = SF_Logistics_Transfer::get_settings();
        return rest_ensure_response($settings);
    }

    public static function update_settings($request) {
        $data = [
            'min_cost_per_product' => floatval($request->get_param('min_cost_per_product')),
            'max_cost_per_product' => floatval($request->get_param('max_cost_per_product')),
            'min_stockkeeper_fee' => floatval($request->get_param('min_stockkeeper_fee')),
            'max_stockkeeper_fee' => floatval($request->get_param('max_stockkeeper_fee')),
            'max_pickup_fee' => floatval($request->get_param('max_pickup_fee')),
            'min_products_per_transfer' => intval($request->get_param('min_products_per_transfer')),
            'auto_approve_threshold' => $request->get_param('auto_approve_threshold'),
            'escalation_enabled' => (bool)$request->get_param('escalation_enabled'),
            'escalation_after_minutes' => intval($request->get_param('escalation_after_minutes')),
            'require_photo_proof' => (bool)$request->get_param('require_photo_proof'),
            'require_park_receipt' => (bool)$request->get_param('require_park_receipt')
        ];
        
        $result = SF_Logistics_Transfer::update_settings($data);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    // =========================================================================
    // TRANSFER CRUD HANDLERS
    // =========================================================================

    public static function list_transfers($request) {
        $args = [
            'status' => $request->get_param('status'),
            'source_warehouse_id' => $request->get_param('source_warehouse_id'),
            'destination_agent_id' => $request->get_param('destination_agent_id'),
            'created_by' => $request->get_param('created_by'),
            'date_from' => $request->get_param('date_from'),
            'date_to' => $request->get_param('date_to'),
            'page' => $request->get_param('page') ?: 1,
            'per_page' => $request->get_param('per_page') ?: 20
        ];
        
        $result = SF_Logistics_Transfer::list_transfers($args);
        return rest_ensure_response($result);
    }

    public static function create_transfer($request) {
        $data = [
            'source_warehouse_id' => $request->get_param('source_warehouse_id'),
            'destination_agent_id' => $request->get_param('destination_agent_id'),
            'destination_park_name' => $request->get_param('destination_park_name'),
            'destination_park_location' => $request->get_param('destination_park_location'),
            'items' => $request->get_param('items')
        ];
        
        $result = SF_Logistics_Transfer::create_transfer($data);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function get_transfer($request) {
        $id = $request->get_param('id');
        $transfer = SF_Logistics_Transfer::get_transfer($id);
        
        if (!$transfer) {
            return new WP_REST_Response(['error' => 'Transfer not found'], 404);
        }
        
        return rest_ensure_response($transfer);
    }

    public static function get_transfer_by_reference($request) {
        global $wpdb;
        $reference = $request->get_param('reference');
        $tenant_id = get_current_tenant_id();
        
        $id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_logistics_transfers 
             WHERE transfer_reference = %s AND tenant_id = %d",
            $reference, $tenant_id
        ));
        
        if (!$id) {
            return new WP_REST_Response(['error' => 'Transfer not found'], 404);
        }
        
        $transfer = SF_Logistics_Transfer::get_transfer($id);
        return rest_ensure_response($transfer);
    }

    // =========================================================================
    // PHASE 2: PARK ARRIVAL & COST ENTRY HANDLERS
    // =========================================================================

    public static function mark_arrived_at_park($request) {
        $id = $request->get_param('id');
        $result = SF_Logistics_Transfer::mark_arrived_at_park($id);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function enter_transport_cost($request) {
        $id = $request->get_param('id');
        $cost = floatval($request->get_param('transport_cost'));
        $justification = $request->get_param('justification');
        
        if ($cost <= 0) {
            return new WP_REST_Response(['error' => 'Transport cost must be greater than zero'], 400);
        }
        
        $result = SF_Logistics_Transfer::enter_transport_cost($id, $cost, $justification);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    // =========================================================================
    // PHASE 3: APPROVAL HANDLERS
    // =========================================================================

    public static function get_pending_approvals($request) {
        $approvals = SF_Logistics_Transfer::get_pending_approvals();
        return rest_ensure_response($approvals);
    }

    public static function approve_transfer($request) {
        $id = $request->get_param('id');
        $notes = $request->get_param('notes');
        
        $result = SF_Logistics_Transfer::approve_transfer($id, $notes);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function reject_transfer($request) {
        $id = $request->get_param('id');
        $reason = $request->get_param('reason');
        
        if (empty($reason)) {
            return new WP_REST_Response(['error' => 'Rejection reason is required'], 400);
        }
        
        $result = SF_Logistics_Transfer::reject_transfer($id, $reason);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function request_revision($request) {
        $id = $request->get_param('id');
        $notes = $request->get_param('notes');
        
        $result = SF_Logistics_Transfer::request_revision($id, $notes);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    // =========================================================================
    // PHASE 4 & 5: TRANSIT & DESTINATION HANDLERS
    // =========================================================================

    public static function mark_departed($request) {
        $id = $request->get_param('id');
        $result = SF_Logistics_Transfer::mark_departed($id);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function enter_stockkeeper_fee($request) {
        $id = $request->get_param('id');
        $fee = floatval($request->get_param('fee'));
        
        $result = SF_Logistics_Transfer::enter_stockkeeper_fee($id, $fee);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function enter_pickup_fee($request) {
        $id = $request->get_param('id');
        $fee = floatval($request->get_param('fee'));
        
        $result = SF_Logistics_Transfer::enter_pickup_fee($id, $fee);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function mark_picked_up($request) {
        $id = $request->get_param('id');
        $result = SF_Logistics_Transfer::mark_picked_up($id);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function confirm_items_received($request) {
        $id = $request->get_param('id');
        $items = $request->get_param('items');
        
        if (empty($items) || !is_array($items)) {
            return new WP_REST_Response(['error' => 'Items receipt data required'], 400);
        }
        
        $result = SF_Logistics_Transfer::confirm_items_received($id, $items);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    // =========================================================================
    // PHASE 6: COMPLETION HANDLERS
    // =========================================================================

    public static function complete_transfer($request) {
        $id = $request->get_param('id');
        $result = SF_Logistics_Transfer::complete_transfer($id);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function cancel_transfer($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $reason = $request->get_param('reason');
        $tenant_id = get_current_tenant_id();
        
        $transfer = SF_Logistics_Transfer::get_transfer($id);
        
        if (!$transfer) {
            return new WP_REST_Response(['error' => 'Transfer not found'], 404);
        }
        
        // Can only cancel if not completed
        if ($transfer['status'] === 'COMPLETED') {
            return new WP_REST_Response(['error' => 'Cannot cancel completed transfer'], 400);
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => 'CANCELLED',
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        // Log audit
        $wpdb->insert($wpdb->prefix . 'sf_logistics_transfer_audit', [
            'tenant_id' => $tenant_id,
            'transfer_id' => $id,
            'action' => 'CANCELLED',
            'notes' => $reason,
            'performed_by' => get_current_user_id(),
            'performed_at' => current_time('mysql')
        ]);
        
        return rest_ensure_response(['success' => true, 'message' => 'Transfer cancelled']);
    }

    // =========================================================================
    // AUDIT & HISTORY HANDLERS
    // =========================================================================

    public static function get_audit_trail($request) {
        $id = $request->get_param('id');
        $audit = SF_Logistics_Transfer::get_audit_trail($id);
        return rest_ensure_response($audit);
    }

    public static function get_approval_history($request) {
        $id = $request->get_param('id');
        $history = SF_Logistics_Transfer::get_approval_history($id);
        return rest_ensure_response($history);
    }

    // =========================================================================
    // ANALYTICS & FRAUD HANDLERS
    // =========================================================================

    public static function get_fraud_report($request) {
        $args = [
            'month' => $request->get_param('month'),
            'year' => $request->get_param('year')
        ];
        
        $report = SF_Logistics_Transfer::get_fraud_report($args);
        return rest_ensure_response($report);
    }

    public static function get_manager_stats($request) {
        global $wpdb;
        $tenant_id = get_current_tenant_id();
        $user_id = $request->get_param('user_id') ?: get_current_user_id();
        $month = $request->get_param('month') ?: (int)date('n');
        $year = $request->get_param('year') ?: (int)date('Y');
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_manager_stats 
             WHERE tenant_id = %d AND user_id = %d AND period_month = %d AND period_year = %d",
            $tenant_id, $user_id, $month, $year
        ), ARRAY_A);
        
        return rest_ensure_response($stats ?: []);
    }

    public static function get_route_stats($request) {
        global $wpdb;
        $tenant_id = get_current_tenant_id();
        
        $routes = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_routes 
             WHERE tenant_id = %d AND is_active = 1
             ORDER BY total_transfers DESC",
            $tenant_id
        ), ARRAY_A);
        
        return rest_ensure_response($routes);
    }

    public static function get_analytics($request) {
        global $wpdb;
        $tenant_id = get_current_tenant_id();
        $date_from = $request->get_param('date_from') ?: date('Y-m-01');
        $date_to = $request->get_param('date_to') ?: date('Y-m-d');
        
        // Summary stats
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_transfers,
                SUM(total_products) as total_products,
                SUM(transport_cost) as total_transport_cost,
                AVG(cost_per_product) as avg_cost_per_product,
                SUM(stockkeeper_fee) as total_stockkeeper_fees,
                SUM(pickup_fee) as total_pickup_fees,
                SUM(total_logistics_cost) as total_logistics_cost,
                SUM(CASE WHEN cost_status = 'WITHIN_THRESHOLD' THEN 1 ELSE 0 END) as within_threshold,
                SUM(CASE WHEN cost_status = 'ABOVE_THRESHOLD' THEN 1 ELSE 0 END) as above_threshold,
                SUM(CASE WHEN status = 'REJECTED' THEN 1 ELSE 0 END) as rejected_count
             FROM {$wpdb->prefix}sf_logistics_transfers
             WHERE tenant_id = %d 
             AND created_at BETWEEN %s AND %s
             AND status != 'CANCELLED'",
            $tenant_id, $date_from, $date_to . ' 23:59:59'
        ), ARRAY_A);
        
        // Daily trend
        $daily = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DATE(created_at) as date,
                COUNT(*) as transfers,
                SUM(total_products) as products,
                AVG(cost_per_product) as avg_cost
             FROM {$wpdb->prefix}sf_logistics_transfers
             WHERE tenant_id = %d 
             AND created_at BETWEEN %s AND %s
             AND status != 'CANCELLED'
             GROUP BY DATE(created_at)
             ORDER BY date ASC",
            $tenant_id, $date_from, $date_to . ' 23:59:59'
        ), ARRAY_A);
        
        // By status
        $by_status = $wpdb->get_results($wpdb->prepare(
            "SELECT status, COUNT(*) as count
             FROM {$wpdb->prefix}sf_logistics_transfers
             WHERE tenant_id = %d 
             AND created_at BETWEEN %s AND %s
             GROUP BY status",
            $tenant_id, $date_from, $date_to . ' 23:59:59'
        ), ARRAY_A);
        
        return rest_ensure_response([
            'summary' => $summary,
            'daily_trend' => $daily,
            'by_status' => $by_status,
            'period' => [
                'from' => $date_from,
                'to' => $date_to
            ]
        ]);
    }

    public static function estimate_cost($request) {
        $product_count = intval($request->get_param('product_count'));
        $destination_park = $request->get_param('destination_park');
        
        $settings = SF_Logistics_Transfer::get_settings();
        
        // Get route history if available
        global $wpdb;
        $tenant_id = get_current_tenant_id();
        
        $route = null;
        if ($destination_park) {
            $route = $wpdb->get_row($wpdb->prepare(
                "SELECT avg_cost_per_product, avg_stockkeeper_fee, min_historical_cost, max_historical_cost
                 FROM {$wpdb->prefix}sf_logistics_routes 
                 WHERE tenant_id = %d AND destination_park_name LIKE %s",
                $tenant_id, '%' . $destination_park . '%'
            ), ARRAY_A);
        }
        
        $estimate = [
            'product_count' => $product_count,
            'threshold' => [
                'min_cost_per_product' => $settings['min_cost_per_product'],
                'max_cost_per_product' => $settings['max_cost_per_product']
            ],
            'estimated_transport' => [
                'min' => $product_count * $settings['min_cost_per_product'],
                'max' => $product_count * $settings['max_cost_per_product'],
                'target' => $product_count * (($settings['min_cost_per_product'] + $settings['max_cost_per_product']) / 2)
            ],
            'stockkeeper_fee' => [
                'min' => $settings['min_stockkeeper_fee'],
                'max' => $settings['max_stockkeeper_fee']
            ],
            'pickup_fee_max' => $settings['max_pickup_fee'],
            'route_history' => $route
        ];
        
        // Total estimate
        $estimate['total_estimated'] = [
            'min' => $estimate['estimated_transport']['min'] + $settings['min_stockkeeper_fee'],
            'max' => $estimate['estimated_transport']['max'] + $settings['max_stockkeeper_fee'] + $settings['max_pickup_fee']
        ];
        
        return rest_ensure_response($estimate);
    }
}

// Register routes on REST API init
add_action('rest_api_init', ['SF_Logistics_Transfer_API', 'register_routes']);
