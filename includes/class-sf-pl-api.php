<?php
/**
 * SystemForce ERP - P&L Statement API
 * 
 * REST API endpoints for P&L generation and reporting.
 */

if (!defined('ABSPATH')) exit;

class SF_PL_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all P&L routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // GENERATE P&L
        // =========================================================================
        
        register_rest_route(self::$namespace, '/pl/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_pl'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/monthly', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_monthly_pl'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/quarterly', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_quarterly_pl'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/yearly', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_yearly_pl'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // DIMENSIONAL P&L
        // =========================================================================
        
        register_rest_route(self::$namespace, '/pl/by-product', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pl_by_product'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/by-channel', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pl_by_channel'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/by-da', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pl_by_da'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/by-campaign', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pl_by_campaign'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // COMPARATIVE P&L
        // =========================================================================
        
        register_rest_route(self::$namespace, '/pl/compare', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_comparative_pl'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/yoy', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_yoy_comparison'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/mom', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_mom_comparison'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SNAPSHOTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/pl/snapshots', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_snapshots'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/snapshots', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/snapshots/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/snapshots/(?P<id>\d+)/lock', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'lock_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // SUMMARY & DASHBOARD
        // =========================================================================
        
        register_rest_route(self::$namespace, '/pl/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pl_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/trend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pl_trend'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // ACCOUNT MAPPINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/pl/account-mappings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account_mappings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/pl/account-mappings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_account_mappings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // GENERATE P&L ENDPOINTS
    // =========================================================================
    
    public static function generate_pl($request) {
        $data = $request->get_json_params();
        
        $period_start = $data['period_start'] ?? date('Y-m-01');
        $period_end = $data['period_end'] ?? date('Y-m-d');
        
        $options = [
            'period_type' => $data['period_type'] ?? 'custom',
        ];
        
        $pl = SF_PL::generate_pl($period_start, $period_end, $options);
        
        // Save snapshot if requested
        if (!empty($data['save_snapshot'])) {
            $snapshot_id = SF_PL::save_snapshot($pl, $data['snapshot_name'] ?? null);
            $pl['snapshot_id'] = $snapshot_id;
        }
        
        return SF_Response::success($pl);
    }
    
    public static function get_monthly_pl($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $pl = SF_PL::generate_monthly_pl($year, $month);
        
        return SF_Response::success($pl);
    }
    
    public static function get_quarterly_pl($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $quarter = intval($request->get_param('quarter') ?: ceil(date('m') / 3));
        
        $pl = SF_PL::generate_quarterly_pl($year, $quarter);
        
        return SF_Response::success($pl);
    }
    
    public static function get_yearly_pl($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        
        $pl = SF_PL::generate_yearly_pl($year);
        
        return SF_Response::success($pl);
    }
    
    // =========================================================================
    // DIMENSIONAL P&L ENDPOINTS
    // =========================================================================
    
    public static function get_pl_by_product($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $result = SF_PL::generate_pl_by_product($period_start, $period_end);
        
        return SF_Response::success($result);
    }
    
    public static function get_pl_by_channel($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $result = SF_PL::generate_pl_by_channel($period_start, $period_end);
        
        return SF_Response::success($result);
    }
    
    public static function get_pl_by_da($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $result = SF_PL::generate_pl_by_da($period_start, $period_end);
        
        return SF_Response::success($result);
    }
    
    public static function get_pl_by_campaign($request) {
        $period_start = $request->get_param('period_start') ?: date('Y-m-01');
        $period_end = $request->get_param('period_end') ?: date('Y-m-d');
        
        $result = SF_PL::generate_pl_by_campaign($period_start, $period_end);
        
        return SF_Response::success($result);
    }
    
    // =========================================================================
    // COMPARATIVE P&L ENDPOINTS
    // =========================================================================
    
    public static function get_comparative_pl($request) {
        $current_start = $request->get_param('current_start');
        $current_end = $request->get_param('current_end');
        $prior_start = $request->get_param('prior_start');
        $prior_end = $request->get_param('prior_end');
        
        if (!$current_start || !$current_end || !$prior_start || !$prior_end) {
            return SF_Response::validation_error([
                ['field' => 'dates', 'code' => 'REQUIRED', 'message' => 'All four date parameters are required']
            ]);
        }
        
        $result = SF_PL::generate_comparative_pl($current_start, $current_end, $prior_start, $prior_end);
        
        return SF_Response::success($result);
    }
    
    public static function get_yoy_comparison($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = $request->get_param('month') ? intval($request->get_param('month')) : null;
        
        $result = SF_PL::generate_yoy_comparison($year, $month);
        
        return SF_Response::success($result);
    }
    
    public static function get_mom_comparison($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $result = SF_PL::generate_mom_comparison($year, $month);
        
        return SF_Response::success($result);
    }
    
    // =========================================================================
    // SNAPSHOT ENDPOINTS
    // =========================================================================
    
    public static function list_snapshots($request) {
        $filters = [
            'fiscal_year' => $request->get_param('year'),
            'period_type' => $request->get_param('period_type'),
        ];
        
        $snapshots = SF_PL::get_snapshots($filters);
        
        return SF_Response::success($snapshots);
    }
    
    public static function create_snapshot($request) {
        $data = $request->get_json_params();
        
        $period_start = $data['period_start'] ?? date('Y-m-01');
        $period_end = $data['period_end'] ?? date('Y-m-d');
        
        $options = [
            'period_type' => $data['period_type'] ?? 'custom',
        ];
        
        $pl = SF_PL::generate_pl($period_start, $period_end, $options);
        $snapshot_id = SF_PL::save_snapshot($pl, $data['name'] ?? null);
        
        return SF_Response::created([
            'snapshot_id' => $snapshot_id,
            'snapshot_name' => $data['name'] ?? null,
        ], 'P&L snapshot created');
    }
    
    public static function get_snapshot($request) {
        $id = intval($request->get_param('id'));
        
        $snapshot = SF_PL::get_snapshot($id);
        
        if (!$snapshot) {
            return SF_Response::not_found('Snapshot');
        }
        
        return SF_Response::success($snapshot);
    }
    
    public static function lock_snapshot($request) {
        $id = intval($request->get_param('id'));
        
        SF_PL::lock_snapshot($id);
        
        return SF_Response::success(['locked' => true], 'Snapshot locked');
    }
    
    // =========================================================================
    // SUMMARY & DASHBOARD ENDPOINTS
    // =========================================================================
    
    public static function get_pl_summary($request) {
        $period = $request->get_param('period') ?: 'month';
        
        // Determine date range
        switch ($period) {
            case 'day':
                $start = date('Y-m-d');
                $end = date('Y-m-d');
                break;
            case 'week':
                $start = date('Y-m-d', strtotime('monday this week'));
                $end = date('Y-m-d');
                break;
            case 'month':
                $start = date('Y-m-01');
                $end = date('Y-m-d');
                break;
            case 'quarter':
                $quarter = ceil(date('m') / 3);
                $start = date('Y-' . str_pad((($quarter - 1) * 3) + 1, 2, '0', STR_PAD_LEFT) . '-01');
                $end = date('Y-m-d');
                break;
            case 'year':
                $start = date('Y-01-01');
                $end = date('Y-m-d');
                break;
            default:
                $start = date('Y-m-01');
                $end = date('Y-m-d');
        }
        
        $pl = SF_PL::generate_pl($start, $end);
        
        // Extract key metrics for summary
        $summary = [
            'period' => $period,
            'period_start' => $start,
            'period_end' => $end,
            'net_revenue' => $pl['net_revenue'],
            'gross_profit' => $pl['gross_profit'],
            'gross_margin_pct' => $pl['gross_margin_pct'],
            'operating_income' => $pl['operating_income'],
            'operating_margin_pct' => $pl['operating_margin_pct'],
            'net_income' => $pl['net_income'],
            'net_margin_pct' => $pl['net_margin_pct'],
            'orders_count' => $pl['orders_count'],
            'avg_order_value' => $pl['avg_order_value'],
        ];
        
        return SF_Response::success($summary);
    }
    
    public static function get_pl_trend($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $months = intval($request->get_param('months') ?: 12);
        $trend = [];
        
        for ($i = $months - 1; $i >= 0; $i--) {
            $date = strtotime("-$i months");
            $year = intval(date('Y', $date));
            $month = intval(date('m', $date));
            
            $period_start = sprintf('%04d-%02d-01', $year, $month);
            $period_end = date('Y-m-t', strtotime($period_start));
            
            // Check for saved snapshot first
            $snapshot = $wpdb->get_row($wpdb->prepare(
                "SELECT net_revenue, gross_profit, gross_margin_pct, operating_income, net_income, net_margin_pct, orders_count
                 FROM {$wpdb->prefix}sf_pl_snapshots
                 WHERE tenant_id = %d AND period_type = 'monthly' 
                 AND fiscal_year = %d AND fiscal_month = %d",
                $t, $year, $month
            ));
            
            if ($snapshot) {
                $trend[] = [
                    'period' => date('M Y', $date),
                    'year' => $year,
                    'month' => $month,
                    'net_revenue' => floatval($snapshot->net_revenue),
                    'gross_profit' => floatval($snapshot->gross_profit),
                    'gross_margin_pct' => floatval($snapshot->gross_margin_pct),
                    'operating_income' => floatval($snapshot->operating_income),
                    'net_income' => floatval($snapshot->net_income),
                    'net_margin_pct' => floatval($snapshot->net_margin_pct),
                    'orders_count' => intval($snapshot->orders_count),
                    'source' => 'snapshot',
                ];
            } else {
                // Generate on the fly (simplified for performance)
                $revenue = $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders
                     WHERE tenant_id = %d AND status IN ('delivered', 'completed')
                     AND DATE(updated_at) BETWEEN %s AND %s",
                    $t, $period_start, $period_end
                ));
                
                $cogs = $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_cost), 0) FROM {$wpdb->prefix}sf_cogs_transactions
                     WHERE tenant_id = %d AND transaction_type = 'sale'
                     AND transaction_date BETWEEN %s AND %s",
                    $t, $period_start, $period_end
                ));
                
                $orders = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders
                     WHERE tenant_id = %d AND status IN ('delivered', 'completed')
                     AND DATE(updated_at) BETWEEN %s AND %s",
                    $t, $period_start, $period_end
                ));
                
                $gross_profit = floatval($revenue) - floatval($cogs);
                $gross_margin = $revenue > 0 ? round(($gross_profit / $revenue) * 100, 2) : 0;
                
                $trend[] = [
                    'period' => date('M Y', $date),
                    'year' => $year,
                    'month' => $month,
                    'net_revenue' => floatval($revenue),
                    'gross_profit' => $gross_profit,
                    'gross_margin_pct' => $gross_margin,
                    'operating_income' => null, // Would need full calc
                    'net_income' => null,
                    'net_margin_pct' => null,
                    'orders_count' => intval($orders),
                    'source' => 'calculated',
                ];
            }
        }
        
        return SF_Response::success([
            'months' => $months,
            'trend' => $trend,
        ]);
    }
    
    // =========================================================================
    // ACCOUNT MAPPING ENDPOINTS
    // =========================================================================
    
    public static function get_account_mappings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $mappings = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pl_account_mappings 
             WHERE tenant_id = %d ORDER BY display_order, pl_category, pl_subcategory",
            $t
        ));
        
        // Group by category
        $grouped = [];
        foreach ($mappings as $m) {
            if (!isset($grouped[$m->pl_category])) {
                $grouped[$m->pl_category] = [];
            }
            if (!isset($grouped[$m->pl_category][$m->pl_subcategory])) {
                $grouped[$m->pl_category][$m->pl_subcategory] = [];
            }
            $grouped[$m->pl_category][$m->pl_subcategory][] = $m;
        }
        
        return SF_Response::success([
            'mappings' => $mappings,
            'grouped' => $grouped,
        ]);
    }
    
    public static function update_account_mappings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        if (!isset($data['mappings']) || !is_array($data['mappings'])) {
            return SF_Response::validation_error([
                ['field' => 'mappings', 'code' => 'REQUIRED', 'message' => 'Mappings array is required']
            ]);
        }
        
        foreach ($data['mappings'] as $mapping) {
            if (isset($mapping['id'])) {
                // Update existing
                $wpdb->update($wpdb->prefix . 'sf_pl_account_mappings', [
                    'pl_category' => $mapping['pl_category'],
                    'pl_subcategory' => $mapping['pl_subcategory'],
                    'pl_line_item' => $mapping['pl_line_item'],
                    'display_order' => intval($mapping['display_order'] ?? 0),
                    'is_active' => ($mapping['is_active'] ?? true) ? 1 : 0,
                    'updated_at' => current_time('mysql'),
                ], ['id' => $mapping['id'], 'tenant_id' => $t]);
            } else {
                // Create new
                $wpdb->insert($wpdb->prefix . 'sf_pl_account_mappings', [
                    'tenant_id' => $t,
                    'account_id' => intval($mapping['account_id']),
                    'account_code' => $mapping['account_code'],
                    'account_name' => $mapping['account_name'],
                    'pl_category' => $mapping['pl_category'],
                    'pl_subcategory' => $mapping['pl_subcategory'],
                    'pl_line_item' => $mapping['pl_line_item'],
                    'display_order' => intval($mapping['display_order'] ?? 0),
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
        
        return SF_Response::success(null, 'Account mappings updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_PL_API', 'register_routes']);
