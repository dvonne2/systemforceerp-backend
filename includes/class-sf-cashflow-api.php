<?php
/**
 * SystemForce ERP - Cash Flow Statement API
 * 
 * REST API endpoints for cash flow management and reporting.
 */

if (!defined('ABSPATH')) exit;

class SF_CashFlow_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Cash Flow routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // CASH FLOW STATEMENTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/statement', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/monthly', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_monthly_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/quarterly', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_quarterly_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // BURN RATE & RUNWAY
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/runway', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_runway'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/burn-rate', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_burn_rate'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/burn-rate/trend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_burn_rate_trend'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // CASH GAP ANALYSIS (COD-Specific)
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/cash-gap', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cash_gap'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/cod-metrics', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cod_metrics'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/da-cash', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_cash_position'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // CASH POSITION & TRANSACTIONS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/balance', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cash_balance'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/daily-position', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_daily_positions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/transactions', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_transaction'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // FORECASTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/forecasts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_forecasts'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/forecasts', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_forecast'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/forecasts/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_forecast'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SNAPSHOTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/snapshots', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_snapshots'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/snapshots', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // DASHBOARD & SUMMARY
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SETTINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cashflow/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cashflow/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // CASH FLOW STATEMENT ENDPOINTS
    // =========================================================================
    
    public static function get_statement($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $statement = SF_CashFlow::generate_statement($period_start, $period_end);
        
        return SF_Response::success($statement);
    }
    
    public static function get_monthly_statement($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        $statement = SF_CashFlow::generate_statement($period_start, $period_end);
        $statement['period_type'] = 'monthly';
        
        return SF_Response::success($statement);
    }
    
    public static function get_quarterly_statement($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $quarter = intval($request->get_param('quarter') ?: ceil(date('m') / 3));
        
        $start_month = (($quarter - 1) * 3) + 1;
        $end_month = $start_month + 2;
        
        $period_start = sprintf('%04d-%02d-01', $year, $start_month);
        $period_end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $end_month)));
        
        $statement = SF_CashFlow::generate_statement($period_start, $period_end);
        $statement['period_type'] = 'quarterly';
        $statement['quarter'] = $quarter;
        
        return SF_Response::success($statement);
    }
    
    // =========================================================================
    // BURN RATE & RUNWAY ENDPOINTS
    // =========================================================================
    
    public static function get_runway($request) {
        $period_days = intval($request->get_param('days') ?: 30);
        
        $period_end = date('Y-m-d');
        $period_start = date('Y-m-d', strtotime("-{$period_days} days"));
        
        // Get current cash balance
        $current_cash = SF_CashFlow::get_cash_balance($period_end);
        
        $runway = SF_CashFlow::calculate_runway($current_cash, $period_start, $period_end);
        
        // Add target comparison
        $target_months = floatval(SF_CashFlow::get_setting('target_runway_months') ?: 3);
        $runway['target_runway_months'] = $target_months;
        $runway['runway_vs_target'] = $runway['runway_net']['months'] - $target_months;
        $runway['runway_status'] = $runway['runway_net']['months'] >= $target_months ? 'healthy' : 'at_risk';
        
        return SF_Response::success($runway);
    }
    
    public static function get_burn_rate($request) {
        $period_days = intval($request->get_param('days') ?: 30);
        
        $period_end = date('Y-m-d');
        $period_start = date('Y-m-d', strtotime("-{$period_days} days"));
        
        $current_cash = SF_CashFlow::get_cash_balance($period_end);
        $runway = SF_CashFlow::calculate_runway($current_cash, $period_start, $period_end);
        
        return SF_Response::success([
            'period_days' => $period_days,
            'gross_burn' => $runway['gross_burn'],
            'net_burn' => $runway['net_burn'],
            'revenue_collected' => $runway['revenue_collected'],
            'is_profitable' => $runway['is_profitable'],
        ]);
    }
    
    public static function get_burn_rate_trend($request) {
        $months = intval($request->get_param('months') ?: 6);
        
        $trend = SF_CashFlow::get_burn_rate_trend($months);
        
        return SF_Response::success([
            'months' => $months,
            'trend' => $trend,
        ]);
    }
    
    // =========================================================================
    // CASH GAP ENDPOINTS
    // =========================================================================
    
    public static function get_cash_gap($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $cash_gap = SF_CashFlow::calculate_cash_gap($period_start, $period_end);
        
        return SF_Response::success($cash_gap);
    }
    
    public static function get_cod_metrics($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $metrics = SF_CashFlow::calculate_cod_metrics($period_start, $period_end);
        
        // Add target comparison
        $target_rate = floatval(SF_CashFlow::get_setting('cod_collection_target_rate') ?: 95);
        $metrics['target_collection_rate'] = $target_rate;
        $metrics['collection_vs_target'] = $metrics['collection_rate'] - $target_rate;
        
        return SF_Response::success($metrics);
    }
    
    public static function get_da_cash_position($request) {
        $positions = SF_CashFlow::get_da_cash_position();
        
        // Calculate totals
        $totals = [
            'total_das' => count($positions),
            'total_orders_pending' => 0,
            'total_amount_to_remit' => 0,
        ];
        
        foreach ($positions as $p) {
            $totals['total_orders_pending'] += $p->orders_pending;
            $totals['total_amount_to_remit'] += $p->amount_to_remit;
        }
        
        // Get SLA setting
        $sla_hours = intval(SF_CashFlow::get_setting('da_remittance_sla_hours') ?: 24);
        
        // Flag overdue
        foreach ($positions as &$p) {
            $hours_since = (time() - strtotime($p->oldest_collection)) / 3600;
            $p->is_overdue = $hours_since > $sla_hours;
            $p->hours_outstanding = round($hours_since, 1);
        }
        
        return SF_Response::success([
            'positions' => $positions,
            'totals' => $totals,
            'sla_hours' => $sla_hours,
        ]);
    }
    
    // =========================================================================
    // CASH POSITION ENDPOINTS
    // =========================================================================
    
    public static function get_cash_balance($request) {
        $date = $request->get_param('date') ?: date('Y-m-d');
        
        $balance = SF_CashFlow::get_cash_balance($date);
        
        // Get minimum reserve setting
        $min_reserve = floatval(SF_CashFlow::get_setting('minimum_cash_reserve') ?: 500000);
        
        return SF_Response::success([
            'date' => $date,
            'balance' => $balance,
            'minimum_reserve' => $min_reserve,
            'above_minimum' => $balance >= $min_reserve,
            'surplus_shortfall' => $balance - $min_reserve,
        ]);
    }
    
    public static function get_daily_positions($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $days = intval($request->get_param('days') ?: 30);
        $start_date = date('Y-m-d', strtotime("-{$days} days"));
        
        $positions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_position
             WHERE tenant_id = %d AND position_date >= %s
             ORDER BY position_date ASC",
            $t, $start_date
        ));
        
        return SF_Response::success([
            'days' => $days,
            'positions' => $positions,
        ]);
    }
    
    public static function list_transactions($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 50)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($request->get_param('flow_type')) {
            $where .= " AND flow_type = %s";
            $params[] = $request->get_param('flow_type');
        }
        
        if ($request->get_param('direction')) {
            $where .= " AND direction = %s";
            $params[] = $request->get_param('direction');
        }
        
        if ($request->get_param('category')) {
            $where .= " AND category = %s";
            $params[] = $request->get_param('category');
        }
        
        if ($request->get_param('date_from')) {
            $where .= " AND transaction_date >= %s";
            $params[] = $request->get_param('date_from');
        }
        
        if ($request->get_param('date_to')) {
            $where .= " AND transaction_date <= %s";
            $params[] = $request->get_param('date_to');
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_cash_transactions $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_transactions 
             $where ORDER BY transaction_date DESC, id DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return SF_Response::paginated($transactions, $page, $per_page, $total);
    }
    
    public static function record_transaction($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'flow_type' => 'required|in:operating,investing,financing',
            'category' => 'required|string|max:50',
            'direction' => 'required|in:inflow,outflow',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_CashFlow::record_transaction($data);
        
        return SF_Response::created($result, 'Transaction recorded');
    }
    
    // =========================================================================
    // FORECAST ENDPOINTS
    // =========================================================================
    
    public static function list_forecasts($request) {
        $filters = [
            'status' => $request->get_param('status'),
        ];
        
        $forecasts = SF_CashFlow::get_forecasts($filters);
        
        return SF_Response::success($forecasts);
    }
    
    public static function create_forecast($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'forecast_start' => 'required|date',
            'forecast_end' => 'required|date',
            'starting_cash' => 'required|numeric|min:0',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $id = SF_CashFlow::create_forecast($data);
        
        return SF_Response::created(['forecast_id' => $id], 'Forecast created');
    }
    
    public static function get_forecast($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        
        $forecast = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_forecasts WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$forecast) {
            return SF_Response::not_found('Forecast');
        }
        
        $forecast->assumptions = json_decode($forecast->assumptions, true);
        
        return SF_Response::success($forecast);
    }
    
    // =========================================================================
    // SNAPSHOT ENDPOINTS
    // =========================================================================
    
    public static function list_snapshots($request) {
        $filters = [
            'year' => $request->get_param('year'),
        ];
        
        $snapshots = SF_CashFlow::get_snapshots($filters);
        
        return SF_Response::success($snapshots);
    }
    
    public static function create_snapshot($request) {
        $data = $request->get_json_params();
        
        $period_start = $data['period_start'] ?? date('Y-m-01');
        $period_end = $data['period_end'] ?? date('Y-m-d');
        
        $statement = SF_CashFlow::generate_statement($period_start, $period_end);
        $statement['period_type'] = $data['period_type'] ?? 'custom';
        
        $id = SF_CashFlow::save_snapshot($statement, $data['name'] ?? null);
        
        return SF_Response::created(['snapshot_id' => $id], 'Cash flow snapshot saved');
    }
    
    // =========================================================================
    // DASHBOARD ENDPOINTS
    // =========================================================================
    
    public static function get_summary($request) {
        $period_start = date('Y-m-01');
        $period_end = date('Y-m-d');
        
        $current_cash = SF_CashFlow::get_cash_balance($period_end);
        $runway = SF_CashFlow::calculate_runway($current_cash, $period_start, $period_end);
        $cod_metrics = SF_CashFlow::calculate_cod_metrics($period_start, $period_end);
        $cash_gap = SF_CashFlow::calculate_cash_gap($period_start, $period_end);
        
        return SF_Response::success([
            'current_cash' => $current_cash,
            'runway_months' => $runway['runway_net']['months'],
            'monthly_burn' => $runway['net_burn']['monthly'],
            'is_profitable' => $runway['is_profitable'],
            'collection_rate' => $cod_metrics['collection_rate'],
            'da_cash_held' => $cod_metrics['da_cash_held'],
            'cash_gap_days' => $cash_gap['cash_conversion_cycle'],
            'cash_gap_status' => $cash_gap['gap_status'],
        ]);
    }
    
    public static function get_dashboard($request) {
        $period_start = date('Y-m-01');
        $period_end = date('Y-m-d');
        
        // Full statement
        $statement = SF_CashFlow::generate_statement($period_start, $period_end);
        
        // Burn rate trend
        $burn_trend = SF_CashFlow::get_burn_rate_trend(6);
        
        // DA cash positions
        $da_positions = SF_CashFlow::get_da_cash_position();
        
        // Settings
        $min_reserve = floatval(SF_CashFlow::get_setting('minimum_cash_reserve') ?: 500000);
        $target_runway = floatval(SF_CashFlow::get_setting('target_runway_months') ?: 3);
        
        return SF_Response::success([
            'statement' => $statement,
            'burn_trend' => $burn_trend,
            'da_cash' => [
                'positions' => $da_positions,
                'total' => array_sum(array_column($da_positions, 'amount_to_remit')),
            ],
            'targets' => [
                'minimum_reserve' => $min_reserve,
                'target_runway_months' => $target_runway,
            ],
            'alerts' => self::generate_alerts($statement, $min_reserve, $target_runway),
        ]);
    }
    
    /**
     * Generate alerts based on cash position
     */
    private static function generate_alerts($statement, $min_reserve, $target_runway) {
        $alerts = [];
        
        // Cash below minimum
        if ($statement['closing_cash'] < $min_reserve) {
            $shortfall = $min_reserve - $statement['closing_cash'];
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Cash Below Minimum Reserve',
                'message' => 'Cash is ₦' . number_format($shortfall) . ' below minimum reserve',
            ];
        }
        
        // Runway below target
        if ($statement['runway']['runway_net']['months'] < $target_runway) {
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Runway Below Target',
                'message' => 'Current runway is ' . $statement['runway']['runway_net']['months'] . ' months (target: ' . $target_runway . ')',
            ];
        }
        
        // High DA cash outstanding
        if ($statement['cod_metrics']['da_cash_held'] > 100000) {
            $alerts[] = [
                'type' => 'info',
                'title' => 'DA Cash Outstanding',
                'message' => '₦' . number_format($statement['cod_metrics']['da_cash_held']) . ' held by DAs pending remittance',
            ];
        }
        
        // Low collection rate
        if ($statement['cod_metrics']['collection_rate'] < 90) {
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Low Collection Rate',
                'message' => 'Collection rate is ' . $statement['cod_metrics']['collection_rate'] . '% (below 90% target)',
            ];
        }
        
        // Negative operating cash flow
        if ($statement['operating']['net'] < 0) {
            $alerts[] = [
                'type' => 'danger',
                'title' => 'Negative Operating Cash Flow',
                'message' => 'Operating activities consumed ₦' . number_format(abs($statement['operating']['net'])),
            ];
        }
        
        return $alerts;
    }
    
    // =========================================================================
    // SETTINGS ENDPOINTS
    // =========================================================================
    
    public static function get_settings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value FROM {$wpdb->prefix}sf_cashflow_settings WHERE tenant_id = %d",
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
            'target_collection_days', 'minimum_cash_reserve', 'target_runway_months',
            'cod_collection_target_rate', 'da_remittance_sla_hours', 'burn_rate_calculation_period',
            'cash_account_ids', 'operating_expense_categories'
        ];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                SF_CashFlow::set_setting($key, $value);
            }
        }
        
        return SF_Response::success(null, 'Settings updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_CashFlow_API', 'register_routes']);
