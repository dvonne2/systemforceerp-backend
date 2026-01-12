<?php
/**
 * SystemForce ERP - Revenue Recognition API
 * 
 * REST API endpoints for payment confirmation and revenue recognition.
 */

if (!defined('ABSPATH')) exit;

class SF_RevRec_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Revenue Recognition routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // ORDER REVENUE STATUS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/revenue/orders', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_order_statuses'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/orders/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_order_status'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/orders/(?P<id>\d+)/initialize', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'initialize_order'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/orders/(?P<id>\d+)/stage', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_order_stage'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/lifecycle', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_lifecycle_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // PAYMENT CONFIRMATION
        // =========================================================================
        
        register_rest_route(self::$namespace, '/revenue/confirmations', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_confirmations'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/confirmations', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'confirm_payment'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/confirmations/bulk-from-bank', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'bulk_confirm_from_bank'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/unconfirmed', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_unconfirmed'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // REVENUE RECOGNITION
        // =========================================================================
        
        register_rest_route(self::$namespace, '/revenue/recognitions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_recognitions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/recognize', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'recognize_revenue'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/recognitions/(?P<id>\d+)/reverse', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reverse_recognition'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/unrecognized', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_unrecognized'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/process-return-windows', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'process_return_windows'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // DEFERRED REVENUE
        // =========================================================================
        
        register_rest_route(self::$namespace, '/revenue/deferred', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_deferred'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/deferred', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'defer_revenue'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/deferred/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_deferred_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // REVENUE RULES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/revenue/rules', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_rules'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/rules', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_rule'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/rules/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_rule'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/rules/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [__CLASS__, 'delete_rule'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        // =========================================================================
        // REPORTS & DASHBOARD
        // =========================================================================
        
        register_rest_route(self::$namespace, '/revenue/report', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_report'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/revenue/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
    }
    
    // =========================================================================
    // ORDER STATUS ENDPOINTS
    // =========================================================================
    
    public static function list_order_statuses($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $stage = $request->get_param('stage');
        
        $where = "WHERE ors.tenant_id = %d";
        $params = [$t];
        
        if ($stage) {
            $where .= " AND ors.current_stage = %s";
            $params[] = $stage;
        }
        
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT ors.*, o.order_number, o.customer_name
             FROM {$wpdb->prefix}sf_order_revenue_status ors
             LEFT JOIN {$wpdb->prefix}sf_orders o ON ors.order_id = o.id
             $where ORDER BY ors.updated_at DESC LIMIT 500",
            $params
        ));
        
        return SF_Response::success($orders);
    }
    
    public static function get_order_status($request) {
        $order_id = intval($request->get_param('id'));
        
        $status = SF_RevRec::get_order_status($order_id);
        
        if (!$status) {
            return SF_Response::not_found('Order revenue status');
        }
        
        return SF_Response::success($status);
    }
    
    public static function initialize_order($request) {
        $order_id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_RevRec::initialize_order($order_id, floatval($data['order_total']));
        
        return SF_Response::success($result, 'Order revenue tracking initialized');
    }
    
    public static function update_order_stage($request) {
        $order_id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'stage' => 'required|string',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_RevRec::update_order_stage($order_id, $data['stage'], $data);
        
        return SF_Response::success($result, 'Order stage updated');
    }
    
    public static function get_lifecycle_summary($request) {
        $summary = SF_RevRec::get_lifecycle_summary();
        
        return SF_Response::success($summary);
    }
    
    // =========================================================================
    // PAYMENT CONFIRMATION ENDPOINTS
    // =========================================================================
    
    public static function list_confirmations($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $confirmations = $wpdb->get_results($wpdb->prepare(
            "SELECT pc.*, o.order_number
             FROM {$wpdb->prefix}sf_payment_confirmations pc
             LEFT JOIN {$wpdb->prefix}sf_orders o ON pc.order_id = o.id
             WHERE pc.tenant_id = %d
             ORDER BY pc.confirmation_date DESC LIMIT 500",
            $t
        ));
        
        return SF_Response::success($confirmations);
    }
    
    public static function confirm_payment($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'payment_id' => 'required|integer',
            'payment_amount' => 'required|numeric|min:0',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_RevRec::confirm_payment($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Payment confirmed (bank-verified)');
    }
    
    public static function bulk_confirm_from_bank($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'statement_id' => 'required|integer',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_RevRec::bulk_confirm_from_bank($data['statement_id']);
        
        return SF_Response::success($result, "Confirmed {$result['confirmed_count']} payments from bank statement");
    }
    
    public static function get_unconfirmed($request) {
        $payments = SF_RevRec::get_unconfirmed_payments();
        
        return SF_Response::success($payments);
    }
    
    // =========================================================================
    // REVENUE RECOGNITION ENDPOINTS
    // =========================================================================
    
    public static function list_recognitions($request) {
        $filters = [
            'year' => $request->get_param('year'),
            'month' => $request->get_param('month'),
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $report = SF_RevRec::get_recognition_report($filters);
        
        return SF_Response::success($report);
    }
    
    public static function recognize_revenue($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'order_id' => 'required|integer',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_RevRec::recognize_revenue($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Revenue recognized');
    }
    
    public static function reverse_recognition($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_RevRec::reverse_recognition($id, $data['reason'] ?? '');
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::success($result, 'Revenue recognition reversed');
    }
    
    public static function get_unrecognized($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT ors.*, o.order_number, o.customer_name
             FROM {$wpdb->prefix}sf_order_revenue_status ors
             LEFT JOIN {$wpdb->prefix}sf_orders o ON ors.order_id = o.id
             WHERE ors.tenant_id = %d 
             AND ors.is_payment_confirmed = 1 
             AND ors.is_revenue_recognized = 0
             ORDER BY ors.payment_confirmed_at ASC",
            $t
        ));
        
        return SF_Response::success($orders);
    }
    
    public static function process_return_windows($request) {
        $result = SF_RevRec::process_expired_return_windows();
        
        return SF_Response::success($result, "Processed {$result['processed']} expired return windows");
    }
    
    // =========================================================================
    // DEFERRED REVENUE ENDPOINTS
    // =========================================================================
    
    public static function list_deferred($request) {
        $deferred = SF_RevRec::get_deferred_revenue();
        
        return SF_Response::success($deferred);
    }
    
    public static function defer_revenue($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'order_id' => 'required|integer',
            'amount' => 'required|numeric|min:0',
            'deferral_reason' => 'required|string',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_RevRec::defer_revenue($data);
        
        return SF_Response::created($result, 'Revenue deferred');
    }
    
    public static function get_deferred_summary($request) {
        $summary = SF_RevRec::get_deferred_summary();
        
        return SF_Response::success($summary);
    }
    
    // =========================================================================
    // RULE ENDPOINTS
    // =========================================================================
    
    public static function list_rules($request) {
        $rules = SF_RevRec::get_rules();
        
        return SF_Response::success($rules);
    }
    
    public static function create_rule($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'rule_name' => 'required|string|max:100',
            'recognize_on' => 'required|string',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_RevRec::create_rule($data);
        
        return SF_Response::created($result, 'Revenue rule created');
    }
    
    public static function update_rule($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_revenue_rules', [
            'rule_name' => sanitize_text_field($data['rule_name']),
            'applies_to' => $data['applies_to'],
            'applies_to_value' => $data['applies_to_value'] ?? null,
            'recognize_on' => $data['recognize_on'],
            'return_window_days' => intval($data['return_window_days'] ?? 7),
            'reserve_for_returns' => $data['reserve_for_returns'] ?? 0,
            'return_reserve_percentage' => floatval($data['return_reserve_percentage'] ?? 0),
            'require_payment_confirmation' => $data['require_payment_confirmation'] ?? 1,
            'require_delivery_confirmation' => $data['require_delivery_confirmation'] ?? 1,
            'auto_recognize' => $data['auto_recognize'] ?? 1,
            'priority' => intval($data['priority'] ?? 100),
            'is_active' => $data['is_active'] ?? 1,
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Revenue rule updated');
    }
    
    public static function delete_rule($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        
        $wpdb->delete($wpdb->prefix . 'sf_revenue_rules', ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Revenue rule deleted');
    }
    
    // =========================================================================
    // REPORT ENDPOINTS
    // =========================================================================
    
    public static function get_report($request) {
        $filters = [
            'year' => $request->get_param('year') ?: date('Y'),
            'month' => $request->get_param('month'),
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $report = SF_RevRec::get_recognition_report($filters);
        
        return SF_Response::success($report);
    }
    
    public static function get_summary($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $year = intval($request->get_param('year') ?: date('Y'));
        
        $summaries = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_revenue_summary
             WHERE tenant_id = %d AND period_year = %d
             ORDER BY period_month",
            $t, $year
        ));
        
        return SF_Response::success($summaries);
    }
    
    public static function get_dashboard($request) {
        $dashboard = SF_RevRec::get_dashboard();
        
        return SF_Response::success($dashboard);
    }
}

// Register routes
add_action('rest_api_init', ['SF_RevRec_API', 'register_routes']);
