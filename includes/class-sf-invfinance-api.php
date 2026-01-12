<?php
/**
 * SystemForce ERP - Inventory Financial Layer API
 * 
 * REST API endpoints for inventory valuation, dead stock, and turnover analysis.
 */

if (!defined('ABSPATH')) exit;

class SF_InvFinance_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Inventory Financial routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // INVENTORY ITEMS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/items', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_items'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/items', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'upsert_item'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/items/(?P<id>[\w-]+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_item'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // INVENTORY MOVEMENTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/receive', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'receive_inventory'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/sell', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'sell_inventory'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/adjust', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'adjust_inventory'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transactions'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // INVENTORY VALUATION
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/valuation', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_valuation'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/valuation/by-category', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_valuation_by_category'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/valuation/compare', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'compare_valuation_methods'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // DEAD STOCK
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/dead-stock', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dead_stock'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/dead-stock/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dead_stock_summary'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/dead-stock/update', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'update_dead_stock'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/aging', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_aging_report'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // CASH LOCKED IN INVENTORY
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/cash-locked', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cash_locked'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/cash-at-risk', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cash_at_risk'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // INVENTORY TURNOVER
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/turnover', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_turnover'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/turnover/calculate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'calculate_turnover'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/turnover/analysis', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_turnover_analysis'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/turnover/trend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_turnover_trend'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // LOTS (FIFO Tracking)
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/lots', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_lots'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/items/(?P<id>\d+)/lots', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_item_lots'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        // =========================================================================
        // DASHBOARD & REPORTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/snapshot', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        // =========================================================================
        // SETTINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/inventory/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/inventory/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // ITEM ENDPOINTS
    // =========================================================================
    
    public static function list_items($request) {
        $filters = [
            'category' => $request->get_param('category'),
            'dead_stock' => $request->get_param('dead_stock'),
            'low_stock' => $request->get_param('low_stock'),
        ];
        
        $items = SF_InvFinance::get_items($filters);
        
        return SF_Response::success($items);
    }
    
    public static function upsert_item($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'sku' => 'required|string|max:50',
            'product_name' => 'required|string|max:255',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_InvFinance::upsert_item($data);
        
        return SF_Response::success($result, "Item {$result['action']}");
    }
    
    public static function get_item($request) {
        $id = $request->get_param('id');
        
        $item = SF_InvFinance::get_item($id);
        
        if (!$item) {
            return SF_Response::not_found('Inventory item');
        }
        
        // Parse FIFO layers
        $item->fifo_layers_parsed = SF_Validator::safe_json_decode($item->fifo_layers, []);
        
        return SF_Response::success($item);
    }
    
    // =========================================================================
    // MOVEMENT ENDPOINTS
    // =========================================================================
    
    public static function receive_inventory($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'quantity' => 'required|integer|min:1',
            'unit_cost' => 'required|numeric|min:0',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        if (empty($data['item_id']) && empty($data['sku'])) {
            return SF_Response::validation_error(['item' => 'Either item_id or sku is required']);
        }
        
        $result = SF_InvFinance::receive_inventory($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Inventory received');
    }
    
    public static function sell_inventory($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'quantity' => 'required|integer|min:1',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        if (empty($data['item_id']) && empty($data['sku'])) {
            return SF_Response::validation_error(['item' => 'Either item_id or sku is required']);
        }
        
        $result = SF_InvFinance::sell_inventory($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::success($result, 'Inventory sold, COGS calculated');
    }
    
    public static function adjust_inventory($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $item = SF_InvFinance::get_item($data['item_id'] ?? $data['sku']);
        if (!$item) {
            return SF_Response::not_found('Inventory item');
        }
        
        $adjustment = intval($data['quantity']); // Positive or negative
        $reason = $data['reason'] ?? 'Manual adjustment';
        
        $new_quantity = max(0, $item->quantity_on_hand + $adjustment);
        $type = $adjustment >= 0 ? 'adjustment_in' : 'adjustment_out';
        
        // Calculate value change
        $value_change = abs($adjustment) * floatval($item->unit_cost);
        $new_value = $adjustment >= 0 
            ? floatval($item->total_value) + $value_change
            : max(0, floatval($item->total_value) - $value_change);
        
        $wpdb->update($wpdb->prefix . 'sf_inventory_items', [
            'quantity_on_hand' => $new_quantity,
            'quantity_available' => $new_quantity - $item->quantity_reserved,
            'total_value' => $new_value,
            'last_movement_date' => date('Y-m-d'),
            'updated_at' => current_time('mysql'),
        ], ['id' => $item->id]);
        
        return SF_Response::success([
            'item_id' => $item->id,
            'adjustment' => $adjustment,
            'reason' => $reason,
            'new_quantity' => $new_quantity,
            'new_value' => $new_value,
        ], 'Inventory adjusted');
    }
    
    public static function list_transactions($request) {
        $filters = [
            'item_id' => $request->get_param('item_id'),
            'type' => $request->get_param('type'),
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $transactions = SF_InvFinance::get_transactions($filters);
        
        return SF_Response::success($transactions);
    }
    
    // =========================================================================
    // VALUATION ENDPOINTS
    // =========================================================================
    
    public static function get_valuation($request) {
        $method = $request->get_param('method'); // fifo, average, or null for both
        
        $valuation = SF_InvFinance::get_valuation($method);
        
        return SF_Response::success($valuation);
    }
    
    public static function get_valuation_by_category($request) {
        $valuation = SF_InvFinance::get_valuation_by_category();
        
        return SF_Response::success($valuation);
    }
    
    public static function compare_valuation_methods($request) {
        $valuation = SF_InvFinance::get_valuation();
        
        $comparison = [
            'fifo_value' => $valuation['totals']['fifo'],
            'average_value' => $valuation['totals']['average'],
            'difference' => $valuation['totals']['fifo'] - $valuation['totals']['average'],
            'percentage_difference' => $valuation['totals']['average'] > 0 
                ? round((($valuation['totals']['fifo'] - $valuation['totals']['average']) / $valuation['totals']['average']) * 100, 2)
                : 0,
            'retail_value' => $valuation['totals']['retail'],
            'items' => array_map(function($item) {
                return [
                    'sku' => $item['sku'],
                    'product_name' => $item['product_name'],
                    'quantity' => $item['quantity'],
                    'fifo' => $item['value_fifo'],
                    'average' => $item['value_average'],
                    'difference' => $item['value_fifo'] - $item['value_average'],
                ];
            }, $valuation['items']),
        ];
        
        return SF_Response::success($comparison);
    }
    
    // =========================================================================
    // DEAD STOCK ENDPOINTS
    // =========================================================================
    
    public static function get_dead_stock($request) {
        $items = SF_InvFinance::get_dead_stock();
        
        return SF_Response::success($items);
    }
    
    public static function get_dead_stock_summary($request) {
        $summary = SF_InvFinance::get_dead_stock_summary();
        
        return SF_Response::success($summary);
    }
    
    public static function update_dead_stock($request) {
        $summary = SF_InvFinance::update_dead_stock_status();
        
        return SF_Response::success($summary, 'Dead stock status updated');
    }
    
    public static function get_aging_report($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT sku, product_name, category, quantity_on_hand, total_value,
                    last_sale_date, days_since_last_sale, is_dead_stock,
                    CASE 
                        WHEN days_since_last_sale < 30 THEN '0-30 days'
                        WHEN days_since_last_sale < 60 THEN '31-60 days'
                        WHEN days_since_last_sale < 90 THEN '61-90 days'
                        WHEN days_since_last_sale < 180 THEN '91-180 days'
                        ELSE '180+ days'
                    END as age_bracket
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0
             ORDER BY days_since_last_sale DESC",
            $t
        ));
        
        return SF_Response::success($items);
    }
    
    // =========================================================================
    // CASH LOCKED ENDPOINTS
    // =========================================================================
    
    public static function get_cash_locked($request) {
        $analysis = SF_InvFinance::get_cash_locked();
        
        return SF_Response::success($analysis);
    }
    
    public static function get_cash_at_risk($request) {
        $analysis = SF_InvFinance::get_cash_locked();
        
        return SF_Response::success([
            'total_at_risk' => $analysis['breakdown']['at_risk_total'],
            'dead_stock' => $analysis['breakdown']['dead_stock'],
            'slow_moving' => $analysis['breakdown']['slow_moving'],
            'potential_recovery' => $analysis['recommendations']['potential_recovery'],
            'recommendations' => [
                'Liquidate dead stock through clearance sales',
                'Run promotions on slow-moving items',
                'Consider bundling slow movers with fast movers',
                'Review purchasing patterns to avoid overstocking',
            ],
        ]);
    }
    
    // =========================================================================
    // TURNOVER ENDPOINTS
    // =========================================================================
    
    public static function get_turnover($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $turnover = SF_InvFinance::calculate_turnover($year, $month);
        
        return SF_Response::success($turnover);
    }
    
    public static function calculate_turnover($request) {
        $data = $request->get_json_params();
        
        $year = intval($data['year'] ?? date('Y'));
        $month = intval($data['month'] ?? date('m'));
        
        $result = SF_InvFinance::calculate_turnover($year, $month);
        
        return SF_Response::success($result, 'Turnover calculated');
    }
    
    public static function get_turnover_analysis($request) {
        $analysis = SF_InvFinance::get_turnover_analysis();
        
        return SF_Response::success($analysis);
    }
    
    public static function get_turnover_trend($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $months = intval($request->get_param('months') ?: 6);
        
        $trend = $wpdb->get_results($wpdb->prepare(
            "SELECT period_year, period_month,
                    AVG(turnover_ratio) as avg_ratio,
                    AVG(turnover_days) as avg_days,
                    SUM(sales_cogs) as total_cogs,
                    SUM(average_inventory) as total_avg_inventory
             FROM {$wpdb->prefix}sf_inventory_turnover
             WHERE tenant_id = %d
             GROUP BY period_year, period_month
             ORDER BY period_year DESC, period_month DESC
             LIMIT %d",
            $t, $months
        ));
        
        return SF_Response::success(array_reverse($trend));
    }
    
    // =========================================================================
    // LOTS ENDPOINTS
    // =========================================================================
    
    public static function list_lots($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $active_only = $request->get_param('active') !== 'false';
        
        $where = $active_only ? "AND l.is_depleted = 0" : "";
        
        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, i.sku, i.product_name
             FROM {$wpdb->prefix}sf_inventory_lots l
             JOIN {$wpdb->prefix}sf_inventory_items i ON l.item_id = i.id
             WHERE l.tenant_id = %d $where
             ORDER BY l.receipt_date DESC",
            $t
        ));
        
        return SF_Response::success($lots);
    }
    
    public static function get_item_lots($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $item_id = intval($request->get_param('id'));
        
        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_inventory_lots
             WHERE tenant_id = %d AND item_id = %d
             ORDER BY receipt_date",
            $t, $item_id
        ));
        
        return SF_Response::success($lots);
    }
    
    // =========================================================================
    // DASHBOARD & REPORTS
    // =========================================================================
    
    public static function get_dashboard($request) {
        $dashboard = SF_InvFinance::get_dashboard();
        
        return SF_Response::success($dashboard);
    }
    
    public static function create_snapshot($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $valuation = SF_InvFinance::get_valuation();
        $dead_stock = SF_InvFinance::get_dead_stock_summary();
        $by_category = SF_InvFinance::get_valuation_by_category();
        
        // Calculate average turnover
        $turnover = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(turnover_days) FROM {$wpdb->prefix}sf_inventory_turnover
             WHERE tenant_id = %d AND period_year = YEAR(CURDATE()) AND period_month = MONTH(CURDATE())",
            $t
        ));
        
        $wpdb->insert($wpdb->prefix . 'sf_inventory_valuations', [
            'tenant_id' => $t,
            'valuation_date' => date('Y-m-d'),
            'valuation_type' => 'manual',
            'total_items' => $valuation['total_items'],
            'total_quantity' => $valuation['total_quantity'],
            'total_value_fifo' => $valuation['totals']['fifo'],
            'total_value_average' => $valuation['totals']['average'],
            'total_value_retail' => $valuation['totals']['retail'],
            'dead_stock_items' => $dead_stock['dead_stock_items'],
            'dead_stock_quantity' => $dead_stock['dead_stock_quantity'],
            'dead_stock_value' => $dead_stock['dead_stock_value'],
            'avg_turnover_days' => floatval($turnover),
            'category_breakdown' => json_encode($by_category),
            'created_at' => current_time('mysql'),
        ]);
        
        return SF_Response::created([
            'snapshot_id' => $wpdb->insert_id,
            'valuation_date' => date('Y-m-d'),
        ], 'Valuation snapshot created');
    }
    
    // =========================================================================
    // SETTINGS ENDPOINTS
    // =========================================================================
    
    public static function get_settings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value FROM {$wpdb->prefix}sf_inventory_settings WHERE tenant_id = %d",
            $t
        ));
        
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }
        
        return SF_Response::success($settings);
    }
    
    public static function update_settings($request) {
        $data = $request->get_json_params();
        
        $allowed = [
            'default_valuation_method', 'dead_stock_threshold_days', 'slow_moving_threshold_days',
            'auto_update_dead_stock', 'low_turnover_threshold', 'high_turnover_threshold',
            'inventory_account_code', 'cogs_account_code', 'inventory_adjustment_account',
            'enable_lot_tracking', 'enable_expiry_tracking',
        ];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                SF_InvFinance::set_setting($key, $value);
            }
        }
        
        return SF_Response::success(null, 'Settings updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_InvFinance_API', 'register_routes']);
