<?php
/**
 * SystemForce ERP - Margin Analytics REST API
 * 
 * Phase 3 Intelligence Layer: Margin analytics API endpoints
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Margin_Analytics_API {
    
    private static $namespace = 'erp/v1';
    
    public static function register_routes() {
        
        // =====================================================
        // DA MARGIN ENDPOINTS
        // =====================================================
        
        // GET /margins/da/{daId} - Get DA margin for period
        register_rest_route(self::$namespace, '/margins/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_margin'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /margins/da/{daId}/trend - Get DA margin trend
        register_rest_route(self::$namespace, '/margins/da/(?P<da_id>\d+)/trend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_trend'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /margins/da/{daId}/skus - Get SKU margins for DA
        register_rest_route(self::$namespace, '/margins/da/(?P<da_id>\d+)/skus', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_sku_margins'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // RANKINGS ENDPOINTS
        // =====================================================
        
        // GET /margins/rankings - Get DA margin rankings
        register_rest_route(self::$namespace, '/margins/rankings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_rankings'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /margins/compare - Compare multiple DAs
        register_rest_route(self::$namespace, '/margins/compare', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'compare_das'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // REGIONAL ENDPOINTS
        // =====================================================
        
        // GET /margins/regions - Get all regional margins
        register_rest_route(self::$namespace, '/margins/regions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_regional_margins'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /margins/region/{code} - Get specific region margin
        register_rest_route(self::$namespace, '/margins/region/(?P<region_code>[a-zA-Z0-9_-]+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_region_margin'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // ORDER MARGIN ENDPOINTS
        // =====================================================
        
        // GET /margins/order/{orderId} - Get order margin breakdown
        register_rest_route(self::$namespace, '/margins/order/(?P<order_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_order_margin'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // SNAPSHOT GENERATION ENDPOINTS
        // =====================================================
        
        // POST /margins/generate - Generate margin snapshots
        register_rest_route(self::$namespace, '/margins/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_snapshots'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // ALERTS ENDPOINTS
        // =====================================================
        
        // GET /margins/alerts - Get margin alerts
        register_rest_route(self::$namespace, '/margins/alerts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_alerts'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /margins/alerts/{id}/acknowledge - Acknowledge alert
        register_rest_route(self::$namespace, '/margins/alerts/(?P<id>\d+)/acknowledge', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'acknowledge_alert'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // POST /margins/alerts/{id}/resolve - Resolve alert
        register_rest_route(self::$namespace, '/margins/alerts/(?P<id>\d+)/resolve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'resolve_alert'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // THRESHOLDS ENDPOINTS
        // =====================================================
        
        // GET /margins/thresholds - Get margin thresholds
        register_rest_route(self::$namespace, '/margins/thresholds', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_thresholds'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /margins/thresholds - Set margin thresholds
        register_rest_route(self::$namespace, '/margins/thresholds', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'set_thresholds'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // DASHBOARD ENDPOINTS
        // =====================================================
        
        // GET /margins/dashboard - Get margin dashboard
        register_rest_route(self::$namespace, '/margins/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /margins/summary - Get margin summary
        register_rest_route(self::$namespace, '/margins/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
    }
    
    // =========================================================================
    // PERMISSION CALLBACKS
    // =========================================================================
    
    public static function check_permission($request) {
        return SF_API::check_auth($request);
    }
    
    public static function check_admin_permission($request) {
        $auth = SF_API::check_auth($request);
        if (!$auth) return false;
        $user_id = get_current_user_id();
        $tenant_id = SF_Database::get_current_tenant_id();
        return SF_Permissions::user_has_permission($user_id, 'view_reports', $tenant_id) ||
               SF_Permissions::user_has_permission($user_id, 'admin', $tenant_id);
    }
    
    // =========================================================================
    // DA MARGIN HANDLERS
    // =========================================================================
    
    public static function get_da_margin($request) {
        $da_id = $request->get_param('da_id');
        $start_date = $request->get_param('start_date') ?? date('Y-m-01');
        $end_date = $request->get_param('end_date') ?? date('Y-m-d');
        
        $margin = SF_Margin_Analytics::calculate_da_margin($da_id, $start_date, $end_date);
        
        // Get DA info
        global $wpdb;
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT name, hub_code FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d",
            $da_id
        ));
        
        return SF_Response::success([
            'da_id' => $da_id,
            'da_name' => $da->name ?? null,
            'region_code' => $da->hub_code ?? null,
            'period' => [
                'start' => $start_date,
                'end' => $end_date,
            ],
            'margin' => $margin,
        ]);
    }
    
    public static function get_da_trend($request) {
        $da_id = $request->get_param('da_id');
        $periods = $request->get_param('periods') ?? 12;
        $period_type = $request->get_param('period_type') ?? SF_Margin_Analytics::PERIOD_MONTHLY;
        
        $trend = SF_Margin_Analytics::get_da_margin_trend($da_id, $periods, $period_type);
        
        // Calculate trend direction
        $direction = 'STABLE';
        $change = 0;
        if (count($trend) >= 2) {
            $latest = $trend[0]->gross_margin_percent;
            $previous = $trend[1]->gross_margin_percent;
            $change = $previous > 0 ? (($latest - $previous) / $previous) * 100 : 0;
            if ($change > 5) $direction = 'UP';
            elseif ($change < -5) $direction = 'DOWN';
        }
        
        return SF_Response::success([
            'da_id' => $da_id,
            'period_type' => $period_type,
            'periods' => $periods,
            'trend' => $trend,
            'trend_direction' => $direction,
            'trend_change_percent' => round($change, 2),
        ]);
    }
    
    public static function get_da_sku_margins($request) {
        $da_id = $request->get_param('da_id');
        $start_date = $request->get_param('start_date') ?? date('Y-m-01');
        $end_date = $request->get_param('end_date') ?? date('Y-m-d');
        $sort_by = $request->get_param('sort_by') ?? 'revenue';
        
        $sku_margins = SF_Margin_Analytics::calculate_da_sku_margins($da_id, $start_date, $end_date);
        
        // Sort
        switch ($sort_by) {
            case 'margin':
                usort($sku_margins, fn($a, $b) => $b['margin_percent'] <=> $a['margin_percent']);
                break;
            case 'volume':
                usort($sku_margins, fn($a, $b) => $b['units_sold'] <=> $a['units_sold']);
                break;
            case 'profit':
                usort($sku_margins, fn($a, $b) => $b['gross_profit'] <=> $a['gross_profit']);
                break;
            default: // revenue
                usort($sku_margins, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        }
        
        // Summary
        $total_revenue = array_sum(array_column($sku_margins, 'revenue'));
        $total_profit = array_sum(array_column($sku_margins, 'gross_profit'));
        $total_units = array_sum(array_column($sku_margins, 'units_sold'));
        
        return SF_Response::success([
            'da_id' => $da_id,
            'period' => ['start' => $start_date, 'end' => $end_date],
            'skus' => $sku_margins,
            'summary' => [
                'total_skus' => count($sku_margins),
                'total_revenue' => $total_revenue,
                'total_profit' => $total_profit,
                'total_units' => $total_units,
                'avg_margin' => $total_revenue > 0 ? round(($total_profit / $total_revenue) * 100, 2) : 0,
            ],
        ]);
    }
    
    // =========================================================================
    // RANKINGS HANDLERS
    // =========================================================================
    
    public static function get_rankings($request) {
        $period_type = $request->get_param('period_type') ?? SF_Margin_Analytics::PERIOD_MONTHLY;
        $date = $request->get_param('date') ?? date('Y-m-d');
        $limit = $request->get_param('limit') ?? 50;
        
        $rankings = SF_Margin_Analytics::get_da_rankings($period_type, $date, $limit);
        
        // Calculate summary stats
        $margins = array_column($rankings, 'gross_margin_percent');
        $avg_margin = count($margins) > 0 ? array_sum($margins) / count($margins) : 0;
        $top_margin = count($margins) > 0 ? max($margins) : 0;
        $bottom_margin = count($margins) > 0 ? min($margins) : 0;
        
        return SF_Response::success([
            'period_type' => $period_type,
            'date' => $date,
            'rankings' => $rankings,
            'summary' => [
                'total_das' => count($rankings),
                'avg_gross_margin' => round($avg_margin * 100, 2),
                'top_margin' => round($top_margin * 100, 2),
                'bottom_margin' => round($bottom_margin * 100, 2),
                'margin_spread' => round(($top_margin - $bottom_margin) * 100, 2),
            ],
        ]);
    }
    
    public static function compare_das($request) {
        $da_ids = $request->get_param('da_ids');
        $start_date = $request->get_param('start_date') ?? date('Y-m-01');
        $end_date = $request->get_param('end_date') ?? date('Y-m-d');
        
        if (!$da_ids || !is_array($da_ids)) {
            $da_ids = explode(',', $request->get_param('da_ids') ?? '');
        }
        
        if (empty($da_ids)) {
            return SF_Response::error('da_ids required', 400);
        }
        
        $comparisons = SF_Margin_Analytics::compare_da_margins($da_ids, $start_date, $end_date);
        
        return SF_Response::success([
            'period' => ['start' => $start_date, 'end' => $end_date],
            'comparisons' => $comparisons,
        ]);
    }
    
    // =========================================================================
    // REGIONAL HANDLERS
    // =========================================================================
    
    public static function get_regional_margins($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $period_type = $request->get_param('period_type') ?? SF_Margin_Analytics::PERIOD_MONTHLY;
        $date = $request->get_param('date') ?? date('Y-m-d');
        
        list($start_date, $end_date) = self::get_period_boundaries($period_type, $date);
        
        $regions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_regional_margins
             WHERE tenant_id = %d AND period_type = %s AND period_start = %s
             ORDER BY gross_margin_percent DESC",
            $tenant_id, $period_type, $start_date
        ));
        
        // If no snapshots, calculate on-the-fly
        if (empty($regions)) {
            $region_codes = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT hub_code FROM {$wpdb->prefix}sf_delivery_agents
                 WHERE tenant_id = %d AND hub_code IS NOT NULL AND status = 'active'",
                $tenant_id
            ));
            
            $regions = [];
            foreach ($region_codes as $code) {
                $regions[] = SF_Margin_Analytics::calculate_regional_margin($code, $start_date, $end_date, $tenant_id);
            }
        }
        
        return SF_Response::success([
            'period_type' => $period_type,
            'period_start' => $start_date,
            'regions' => $regions,
        ]);
    }
    
    public static function get_region_margin($request) {
        $region_code = $request->get_param('region_code');
        $start_date = $request->get_param('start_date') ?? date('Y-m-01');
        $end_date = $request->get_param('end_date') ?? date('Y-m-d');
        
        $margin = SF_Margin_Analytics::calculate_regional_margin($region_code, $start_date, $end_date);
        
        return SF_Response::success($margin);
    }
    
    // =========================================================================
    // ORDER MARGIN HANDLERS
    // =========================================================================
    
    public static function get_order_margin($request) {
        $order_id = $request->get_param('order_id');
        
        $margin = SF_Margin_Analytics::calculate_order_margin($order_id);
        
        if (!$margin) {
            return SF_Response::error('Order not found', 404);
        }
        
        return SF_Response::success($margin);
    }
    
    // =========================================================================
    // SNAPSHOT GENERATION HANDLERS
    // =========================================================================
    
    public static function generate_snapshots($request) {
        $data = $request->get_json_params();
        $period_type = $data['period_type'] ?? SF_Margin_Analytics::PERIOD_MONTHLY;
        $date = $data['date'] ?? date('Y-m-d');
        
        // Generate DA snapshots
        $da_result = SF_Margin_Analytics::generate_da_snapshots($period_type, $date);
        
        // Generate regional snapshots
        $regional_result = SF_Margin_Analytics::generate_regional_snapshots($period_type, $date);
        
        return SF_Response::success([
            'da_snapshots' => $da_result,
            'regional_snapshots' => $regional_result,
            'timestamp' => current_time('mysql'),
        ]);
    }
    
    // =========================================================================
    // ALERTS HANDLERS
    // =========================================================================
    
    public static function get_alerts($request) {
        $entity_type = $request->get_param('entity_type');
        $severity = $request->get_param('severity');
        
        $alerts = SF_Margin_Analytics::get_active_alerts($entity_type, $severity);
        
        return SF_Response::success([
            'alerts' => $alerts,
            'count' => count($alerts),
            'by_severity' => [
                'critical' => count(array_filter($alerts, fn($a) => $a->severity === 'CRITICAL')),
                'warning' => count(array_filter($alerts, fn($a) => $a->severity === 'WARNING')),
                'info' => count(array_filter($alerts, fn($a) => $a->severity === 'INFO')),
            ],
        ]);
    }
    
    public static function acknowledge_alert($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $id = $request->get_param('id');
        
        $wpdb->update(
            $wpdb->prefix . 'sf_margin_alerts',
            [
                'status' => 'ACKNOWLEDGED',
                'acknowledged_by' => get_current_user_id(),
                'acknowledged_at' => current_time('mysql'),
            ],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        return SF_Response::success(['acknowledged' => true]);
    }
    
    public static function resolve_alert($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        
        $wpdb->update(
            $wpdb->prefix . 'sf_margin_alerts',
            [
                'status' => 'RESOLVED',
                'notes' => $data['notes'] ?? null,
            ],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        return SF_Response::success(['resolved' => true]);
    }
    
    // =========================================================================
    // THRESHOLDS HANDLERS
    // =========================================================================
    
    public static function get_thresholds($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $thresholds = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_margin_thresholds
             WHERE tenant_id = %d AND is_active = 1",
            $tenant_id
        ));
        
        return SF_Response::success(['thresholds' => $thresholds]);
    }
    
    public static function set_thresholds($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $data = $request->get_json_params();
        
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_margin_thresholds
             (tenant_id, entity_type, entity_id, min_gross_margin, target_gross_margin,
              min_contribution_margin, alert_on_below_min, alert_on_negative, alert_on_drop_percent)
             VALUES (%d, %s, %d, %f, %f, %f, %d, %d, %f)
             ON DUPLICATE KEY UPDATE
             min_gross_margin = VALUES(min_gross_margin),
             target_gross_margin = VALUES(target_gross_margin),
             min_contribution_margin = VALUES(min_contribution_margin),
             alert_on_below_min = VALUES(alert_on_below_min),
             alert_on_negative = VALUES(alert_on_negative),
             alert_on_drop_percent = VALUES(alert_on_drop_percent)",
            $tenant_id,
            $data['entity_type'] ?? 'GLOBAL',
            $data['entity_id'] ?? 0,
            $data['min_gross_margin'] ?? 0.15,
            $data['target_gross_margin'] ?? 0.30,
            $data['min_contribution_margin'] ?? 0.10,
            $data['alert_on_below_min'] ?? 1,
            $data['alert_on_negative'] ?? 1,
            $data['alert_on_drop_percent'] ?? 0.10
        ));
        
        return SF_Response::success(['saved' => true]);
    }
    
    // =========================================================================
    // DASHBOARD HANDLERS
    // =========================================================================
    
    public static function get_dashboard($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $period_type = $request->get_param('period_type') ?? SF_Margin_Analytics::PERIOD_MONTHLY;
        
        // Get current period summary
        list($start_date, $end_date) = self::get_period_boundaries($period_type, date('Y-m-d'));
        
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as das_count,
                SUM(net_revenue) as total_revenue,
                SUM(cost_of_goods_sold) as total_cogs,
                SUM(gross_profit) as total_profit,
                AVG(gross_margin_percent) as avg_margin,
                MIN(gross_margin_percent) as min_margin,
                MAX(gross_margin_percent) as max_margin,
                SUM(orders_count) as total_orders,
                SUM(units_sold) as total_units
             FROM {$wpdb->prefix}sf_da_margin_snapshots
             WHERE tenant_id = %d AND period_type = %s AND period_start = %s",
            $tenant_id, $period_type, $start_date
        ));
        
        // Get top and bottom performers
        $top_performers = $wpdb->get_results($wpdb->prepare(
            "SELECT ms.da_id, da.name as da_name, ms.gross_margin_percent, ms.net_revenue
             FROM {$wpdb->prefix}sf_da_margin_snapshots ms
             JOIN {$wpdb->prefix}sf_delivery_agents da ON ms.da_id = da.id
             WHERE ms.tenant_id = %d AND ms.period_type = %s AND ms.period_start = %s
             ORDER BY ms.gross_margin_percent DESC
             LIMIT 5",
            $tenant_id, $period_type, $start_date
        ));
        
        $bottom_performers = $wpdb->get_results($wpdb->prepare(
            "SELECT ms.da_id, da.name as da_name, ms.gross_margin_percent, ms.net_revenue
             FROM {$wpdb->prefix}sf_da_margin_snapshots ms
             JOIN {$wpdb->prefix}sf_delivery_agents da ON ms.da_id = da.id
             WHERE ms.tenant_id = %d AND ms.period_type = %s AND ms.period_start = %s
             ORDER BY ms.gross_margin_percent ASC
             LIMIT 5",
            $tenant_id, $period_type, $start_date
        ));
        
        // Get active alerts count
        $alerts_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_margin_alerts
             WHERE tenant_id = %d AND status IN ('NEW', 'ACKNOWLEDGED')",
            $tenant_id
        ));
        
        return SF_Response::success([
            'period' => [
                'type' => $period_type,
                'start' => $start_date,
                'end' => $end_date,
            ],
            'summary' => $summary,
            'top_performers' => $top_performers,
            'bottom_performers' => $bottom_performers,
            'active_alerts' => (int)$alerts_count,
            'overall_margin' => $summary && $summary->total_revenue > 0 
                ? round(($summary->total_profit / $summary->total_revenue) * 100, 2) 
                : 0,
        ]);
    }
    
    public static function get_summary($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $start_date = $request->get_param('start_date') ?? date('Y-m-01');
        $end_date = $request->get_param('end_date') ?? date('Y-m-d');
        
        // Calculate totals across all DAs
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(DISTINCT o.delivery_agent_id) as das_with_sales,
                COUNT(o.id) as total_orders,
                SUM(o.total_amount) as gross_revenue
             FROM {$wpdb->prefix}sf_orders o
             WHERE o.tenant_id = %d 
             AND o.payment_status = 'paid'
             AND DATE(o.created_at) BETWEEN %s AND %s",
            $tenant_id, $start_date, $end_date
        ));
        
        // Get COGS for the period
        $cogs = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(COALESCE(osl.unit_cost, s.cost_price) * osl.qty), 0)
             FROM {$wpdb->prefix}sf_order_sku_lines osl
             JOIN {$wpdb->prefix}sf_orders o ON osl.order_id = o.id
             JOIN {$wpdb->prefix}sf_skus s ON osl.sku_id = s.id
             WHERE o.tenant_id = %d 
             AND o.payment_status = 'paid'
             AND DATE(o.created_at) BETWEEN %s AND %s",
            $tenant_id, $start_date, $end_date
        ));
        
        $gross_profit = ($totals->gross_revenue ?? 0) - $cogs;
        $gross_margin = $totals->gross_revenue > 0 ? ($gross_profit / $totals->gross_revenue) * 100 : 0;
        
        return SF_Response::success([
            'period' => ['start' => $start_date, 'end' => $end_date],
            'gross_revenue' => (float)($totals->gross_revenue ?? 0),
            'cost_of_goods_sold' => (float)$cogs,
            'gross_profit' => $gross_profit,
            'gross_margin_percent' => round($gross_margin, 2),
            'total_orders' => (int)($totals->total_orders ?? 0),
            'das_with_sales' => (int)($totals->das_with_sales ?? 0),
        ]);
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private static function get_period_boundaries($period_type, $date) {
        $timestamp = strtotime($date);
        
        switch ($period_type) {
            case SF_Margin_Analytics::PERIOD_DAILY:
                return [date('Y-m-d', $timestamp), date('Y-m-d', $timestamp)];
            case SF_Margin_Analytics::PERIOD_WEEKLY:
                return [
                    date('Y-m-d', strtotime('monday this week', $timestamp)),
                    date('Y-m-d', strtotime('sunday this week', $timestamp))
                ];
            case SF_Margin_Analytics::PERIOD_MONTHLY:
                return [date('Y-m-01', $timestamp), date('Y-m-t', $timestamp)];
            case SF_Margin_Analytics::PERIOD_QUARTERLY:
                $quarter = ceil(date('n', $timestamp) / 3);
                return [
                    date('Y-m-d', mktime(0, 0, 0, ($quarter - 1) * 3 + 1, 1, date('Y', $timestamp))),
                    date('Y-m-t', mktime(0, 0, 0, $quarter * 3, 1, date('Y', $timestamp)))
                ];
            default:
                return [$date, $date];
        }
    }
}
