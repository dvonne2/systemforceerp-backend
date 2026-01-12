<?php
/**
 * SystemForce ERP - Operating Cost Tracking API
 * 
 * REST API endpoints for cost tracking, departments, and analysis.
 */

if (!defined('ABSPATH')) exit;

class SF_OpCost_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Operating Cost routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // DEPARTMENTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/departments', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_departments'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/departments', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_department'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/departments/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_department'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/departments/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_department'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/departments/(?P<id>\d+)/costs', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_department_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // COST CATEGORIES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cost-categories', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_categories'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cost-categories', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_category'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/cost-categories/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_category'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        // =========================================================================
        // COST ENTRIES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/costs', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_cost'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cost'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [__CLASS__, 'cancel_cost'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/fixed', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_fixed_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/variable', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_variable_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // RECURRING COSTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/costs/recurring', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_recurring'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/recurring', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_recurring'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/recurring/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_recurring'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/recurring/process', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'process_recurring'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // SUMMARIES & ANALYSIS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/costs/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/by-department', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_by_department'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/by-category', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_by_category'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/trend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_trend'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // COST PER ORDER
        // =========================================================================
        
        register_rest_route(self::$namespace, '/costs/per-order', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cost_per_order'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/order/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_order_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/order/(?P<id>\d+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_order_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // ALLOCATIONS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/costs/allocations', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'allocate_costs'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/costs/allocations', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_allocations'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // DASHBOARD
        // =========================================================================
        
        register_rest_route(self::$namespace, '/costs/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
    }
    
    // =========================================================================
    // DEPARTMENT ENDPOINTS
    // =========================================================================
    
    public static function list_departments($request) {
        $departments = SF_OpCost::get_departments();
        return SF_Response::success($departments);
    }
    
    public static function create_department($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'department_code' => 'required|string|max:20',
            'department_name' => 'required|string|max:100',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_OpCost::create_department($data);
        
        return SF_Response::created($result, 'Department created');
    }
    
    public static function get_department($request) {
        $id = intval($request->get_param('id'));
        
        $dept = SF_OpCost::get_department($id);
        
        if (!$dept) {
            return SF_Response::not_found('Department');
        }
        
        return SF_Response::success($dept);
    }
    
    public static function update_department($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_departments', [
            'department_name' => sanitize_text_field($data['department_name']),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'cost_center_code' => $data['cost_center_code'] ?? null,
            'manager_name' => sanitize_text_field($data['manager_name'] ?? ''),
            'monthly_budget' => floatval($data['monthly_budget'] ?? 0),
            'annual_budget' => floatval($data['annual_budget'] ?? 0),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Department updated');
    }
    
    public static function get_department_costs($request) {
        $id = intval($request->get_param('id'));
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $summary = SF_OpCost::get_period_summary($year, $month, $id);
        
        return SF_Response::success($summary);
    }
    
    // =========================================================================
    // CATEGORY ENDPOINTS
    // =========================================================================
    
    public static function list_categories($request) {
        $filters = [
            'cost_type' => $request->get_param('cost_type'),
            'classification' => $request->get_param('classification'),
        ];
        
        $categories = SF_OpCost::get_categories($filters);
        
        return SF_Response::success($categories);
    }
    
    public static function create_category($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'category_code' => 'required|string|max:20',
            'category_name' => 'required|string|max:100',
            'cost_type' => 'required|in:fixed,variable,semi_variable',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_OpCost::create_category($data);
        
        return SF_Response::created($result, 'Cost category created');
    }
    
    public static function update_category($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_cost_categories', [
            'category_name' => sanitize_text_field($data['category_name']),
            'cost_type' => $data['cost_type'],
            'classification' => $data['classification'] ?? 'other',
            'ledger_account_code' => $data['ledger_account_code'] ?? null,
            'cost_driver' => $data['cost_driver'] ?? 'none',
            'default_rate' => floatval($data['default_rate'] ?? 0),
            'monthly_budget' => floatval($data['monthly_budget'] ?? 0),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Cost category updated');
    }
    
    // =========================================================================
    // COST ENTRY ENDPOINTS
    // =========================================================================
    
    public static function list_costs($request) {
        $filters = [
            'category_id' => $request->get_param('category_id'),
            'department_id' => $request->get_param('department_id'),
            'cost_type' => $request->get_param('cost_type'),
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $entries = SF_OpCost::get_entries($filters);
        
        return SF_Response::success($entries);
    }
    
    public static function record_cost($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'category_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_OpCost::record_cost($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Cost recorded');
    }
    
    public static function get_cost($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        
        $cost = $wpdb->get_row($wpdb->prepare(
            "SELECT ce.*, cc.category_name, cc.cost_type as category_cost_type,
                    d.department_name
             FROM {$wpdb->prefix}sf_cost_entries ce
             JOIN {$wpdb->prefix}sf_cost_categories cc ON ce.category_id = cc.id
             LEFT JOIN {$wpdb->prefix}sf_departments d ON ce.department_id = d.id
             WHERE ce.id = %d AND ce.tenant_id = %d",
            $id, $t
        ));
        
        if (!$cost) {
            return SF_Response::not_found('Cost entry');
        }
        
        return SF_Response::success($cost);
    }
    
    public static function cancel_cost($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        
        $wpdb->update($wpdb->prefix . 'sf_cost_entries', [
            'status' => 'cancelled',
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Cost entry cancelled');
    }
    
    public static function list_fixed_costs($request) {
        $filters = [
            'cost_type' => 'fixed',
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $entries = SF_OpCost::get_entries($filters);
        
        return SF_Response::success($entries);
    }
    
    public static function list_variable_costs($request) {
        $filters = [
            'cost_type' => 'variable',
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $entries = SF_OpCost::get_entries($filters);
        
        return SF_Response::success($entries);
    }
    
    // =========================================================================
    // RECURRING COST ENDPOINTS
    // =========================================================================
    
    public static function list_recurring($request) {
        $recurring = SF_OpCost::get_recurring_costs();
        return SF_Response::success($recurring);
    }
    
    public static function create_recurring($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'recurrence_name' => 'required|string|max:100',
            'category_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'frequency' => 'required|in:daily,weekly,bi_weekly,monthly,quarterly,annually',
            'start_date' => 'required|date',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_OpCost::create_recurring($data);
        
        return SF_Response::created($result, 'Recurring cost created');
    }
    
    public static function update_recurring($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $updates = [
            'recurrence_name' => sanitize_text_field($data['recurrence_name']),
            'amount' => floatval($data['amount']),
            'vendor_name' => sanitize_text_field($data['vendor_name'] ?? ''),
            'description' => sanitize_text_field($data['description'] ?? ''),
            'is_active' => isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1,
            'updated_at' => current_time('mysql'),
        ];
        
        if (isset($data['end_date'])) {
            $updates['end_date'] = $data['end_date'];
        }
        
        $wpdb->update($wpdb->prefix . 'sf_recurring_costs', $updates, ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Recurring cost updated');
    }
    
    public static function process_recurring($request) {
        $result = SF_OpCost::process_recurring();
        
        return SF_Response::success($result, "Processed {$result['processed']} recurring costs");
    }
    
    // =========================================================================
    // SUMMARY & ANALYSIS ENDPOINTS
    // =========================================================================
    
    public static function get_summary($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        $department_id = $request->get_param('department_id');
        
        $summary = SF_OpCost::get_period_summary($year, $month, $department_id);
        
        return SF_Response::success($summary);
    }
    
    public static function get_by_department($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $data = SF_OpCost::get_costs_by_department($year, $month);
        
        return SF_Response::success([
            'period' => sprintf('%04d-%02d', $year, $month),
            'departments' => $data,
        ]);
    }
    
    public static function get_by_category($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        $data = $wpdb->get_results($wpdb->prepare(
            "SELECT cc.id, cc.category_code, cc.category_name, cc.cost_type, cc.classification,
                    cc.monthly_budget,
                    COALESCE(SUM(ce.amount), 0) as total_amount,
                    COUNT(ce.id) as entry_count
             FROM {$wpdb->prefix}sf_cost_categories cc
             LEFT JOIN {$wpdb->prefix}sf_cost_entries ce ON cc.id = ce.category_id 
                 AND ce.entry_date BETWEEN %s AND %s AND ce.status = 'posted'
             WHERE cc.tenant_id = %d AND cc.is_active = 1
             GROUP BY cc.id
             ORDER BY cc.cost_type, cc.category_name",
            $period_start, $period_end, $t
        ));
        
        foreach ($data as &$cat) {
            $cat->budget_variance = floatval($cat->monthly_budget) - floatval($cat->total_amount);
        }
        
        return SF_Response::success([
            'period' => sprintf('%04d-%02d', $year, $month),
            'categories' => $data,
        ]);
    }
    
    public static function get_trend($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $months = intval($request->get_param('months') ?: 6);
        
        $data = [];
        $current = strtotime(date('Y-m-01'));
        
        for ($i = $months - 1; $i >= 0; $i--) {
            $period = strtotime("-$i months", $current);
            $year = intval(date('Y', $period));
            $month = intval(date('m', $period));
            
            $summary = SF_OpCost::get_period_summary($year, $month);
            
            $data[] = [
                'period' => sprintf('%04d-%02d', $year, $month),
                'fixed' => $summary['fixed_costs']['total'],
                'variable' => $summary['variable_costs']['total'],
                'total' => $summary['total_costs'],
                'cost_per_order' => $summary['order_metrics']['cost_per_order'],
            ];
        }
        
        return SF_Response::success($data);
    }
    
    // =========================================================================
    // COST PER ORDER ENDPOINTS
    // =========================================================================
    
    public static function get_cost_per_order($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        $department_id = $request->get_param('department_id');
        
        $analysis = SF_OpCost::get_cost_per_order_analysis($year, $month, $department_id);
        
        return SF_Response::success($analysis);
    }
    
    public static function get_order_costs($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $order_id = intval($request->get_param('id'));
        
        $costs = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_order_costs
             WHERE tenant_id = %d AND order_id = %d",
            $t, $order_id
        ));
        
        if (!$costs) {
            return SF_Response::not_found('Order costs');
        }
        
        return SF_Response::success($costs);
    }
    
    public static function record_order_costs($request) {
        $order_id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_OpCost::record_order_costs($order_id, $data);
        
        return SF_Response::success($result, 'Order costs recorded');
    }
    
    // =========================================================================
    // ALLOCATION ENDPOINTS
    // =========================================================================
    
    public static function allocate_costs($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'target_department_id' => 'required|integer',
            'allocated_amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_OpCost::allocate_costs($data);
        
        return SF_Response::created($result, 'Cost allocated');
    }
    
    public static function list_allocations($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $allocations = $wpdb->get_results($wpdb->prepare(
            "SELECT ca.*, 
                    sd.department_name as source_department_name,
                    td.department_name as target_department_name
             FROM {$wpdb->prefix}sf_cost_allocations ca
             LEFT JOIN {$wpdb->prefix}sf_departments sd ON ca.source_department_id = sd.id
             JOIN {$wpdb->prefix}sf_departments td ON ca.target_department_id = td.id
             WHERE ca.tenant_id = %d AND ca.period_year = %d AND ca.period_month = %d
             ORDER BY ca.allocation_date DESC",
            $t, $year, $month
        ));
        
        return SF_Response::success($allocations);
    }
    
    // =========================================================================
    // DASHBOARD ENDPOINT
    // =========================================================================
    
    public static function get_dashboard($request) {
        $dashboard = SF_OpCost::get_dashboard();
        return SF_Response::success($dashboard);
    }
}

// Register routes
add_action('rest_api_init', ['SF_OpCost_API', 'register_routes']);
