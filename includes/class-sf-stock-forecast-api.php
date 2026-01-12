<?php
/**
 * SystemForce ERP - Stock Forecast REST API
 * 
 * Phase 3 Intelligence Layer API endpoints
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Stock_Forecast_API {
    
    private static $namespace = 'erp/v1';
    
    public static function register_routes() {
        
        // =====================================================
        // FORECASTING ENDPOINTS
        // =====================================================
        
        // GET /forecast/da/{daId} - Get all forecasts for a DA
        register_rest_route(self::$namespace, '/forecast/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_forecasts'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /forecast/da/{daId}/sku/{skuId} - Get specific DA/SKU forecast
        register_rest_route(self::$namespace, '/forecast/da/(?P<da_id>\d+)/sku/(?P<sku_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_sku_forecast'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /forecast/generate - Generate all forecasts
        register_rest_route(self::$namespace, '/forecast/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_forecasts'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // VELOCITY & METRICS ENDPOINTS
        // =====================================================
        
        // GET /velocity/da/{daId} - Get DA velocity metrics
        register_rest_route(self::$namespace, '/velocity/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_velocity'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /velocity/rankings - Get all DAs ranked by velocity
        register_rest_route(self::$namespace, '/velocity/rankings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_velocity_rankings'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // REPLENISHMENT ENDPOINTS
        // =====================================================
        
        // GET /replenishment/suggestions - Get all pending suggestions
        register_rest_route(self::$namespace, '/replenishment/suggestions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_suggestions'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /replenishment/da/{daId} - Get DA-specific suggestions
        register_rest_route(self::$namespace, '/replenishment/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_suggestions'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /replenishment/generate - Generate new suggestions
        register_rest_route(self::$namespace, '/replenishment/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_suggestions'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // POST /replenishment/{id}/approve - Approve a suggestion
        register_rest_route(self::$namespace, '/replenishment/(?P<id>\d+)/approve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'approve_suggestion'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // POST /replenishment/{id}/reject - Reject a suggestion
        register_rest_route(self::$namespace, '/replenishment/(?P<id>\d+)/reject', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reject_suggestion'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // STOCKOUT RISK ENDPOINTS
        // =====================================================
        
        // GET /stockout/risks - Get all SKUs at risk
        register_rest_route(self::$namespace, '/stockout/risks', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_stockout_risks'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /stockout/critical - Get critical stockouts only
        register_rest_route(self::$namespace, '/stockout/critical', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_critical_stockouts'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // DEMAND HISTORY ENDPOINTS
        // =====================================================
        
        // GET /demand/da/{daId}/history - Get demand history
        register_rest_route(self::$namespace, '/demand/da/(?P<da_id>\d+)/history', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_demand_history'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /demand/record - Record daily demands (cron endpoint)
        register_rest_route(self::$namespace, '/demand/record', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_demands'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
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
        return SF_Permissions::user_has_permission($user_id, 'manage_inventory', $tenant_id) ||
               SF_Permissions::user_has_permission($user_id, 'admin', $tenant_id);
    }
    
    // =========================================================================
    // FORECAST HANDLERS
    // =========================================================================
    
    public static function get_da_forecasts($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $da_id = $request->get_param('da_id');
        
        $forecasts = $wpdb->get_results($wpdb->prepare(
            "SELECT f.*, s.code as sku_code, s.name as sku_name
             FROM {$wpdb->prefix}sf_da_stock_forecasts f
             JOIN {$wpdb->prefix}sf_skus s ON f.sku_id = s.id
             WHERE f.tenant_id = %d AND f.da_id = %d
             AND f.forecast_date = CURDATE()
             ORDER BY FIELD(f.stockout_risk, 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW'), f.days_of_stock ASC",
            $tenant_id, $da_id
        ));
        
        return SF_Response::success([
            'da_id' => $da_id,
            'forecasts' => $forecasts,
            'generated_date' => date('Y-m-d'),
        ]);
    }
    
    public static function get_sku_forecast($request) {
        $da_id = $request->get_param('da_id');
        $sku_id = $request->get_param('sku_id');
        
        // Get comprehensive forecast
        $ma_forecast = SF_Stock_Forecast::forecast_moving_average($da_id, $sku_id);
        $wma_forecast = SF_Stock_Forecast::forecast_weighted_moving_average($da_id, $sku_id);
        $exp_forecast = SF_Stock_Forecast::forecast_exponential_smoothing($da_id, $sku_id);
        $safety = SF_Stock_Forecast::calculate_safety_stock($da_id, $sku_id);
        $velocity = SF_Stock_Forecast::calculate_velocity_metrics($da_id, $sku_id);
        $seasonality = SF_Stock_Forecast::calculate_seasonality($da_id, $sku_id);
        
        // Get current stock
        $current_stock = 0;
        $balances = SF_Inventory_Core::get_balance($da_id, $sku_id);
        foreach ($balances as $b) {
            if (in_array($b->state, ['AVAILABLE', 'BUFFER'])) {
                $current_stock += (int)$b->qty;
            }
        }
        
        $order = SF_Stock_Forecast::calculate_order_qty($da_id, $sku_id, $current_stock);
        $risk = SF_Stock_Forecast::calculate_stockout_risk($da_id, $sku_id, $current_stock);
        
        return SF_Response::success([
            'da_id' => $da_id,
            'sku_id' => $sku_id,
            'current_stock' => $current_stock,
            'forecasts' => [
                'moving_average' => $ma_forecast,
                'weighted_moving_average' => $wma_forecast,
                'exponential_smoothing' => $exp_forecast,
            ],
            'safety_stock' => $safety,
            'velocity' => $velocity,
            'seasonality_index' => $seasonality,
            'order_recommendation' => $order,
            'stockout_risk' => $risk,
        ]);
    }
    
    public static function generate_forecasts($request) {
        $horizon = $request->get_param('horizon') ?? SF_Stock_Forecast::HORIZON_DAILY;
        
        // First record all demands
        $demands_recorded = SF_Stock_Forecast::record_all_demands();
        
        // Then generate forecasts
        $result = SF_Stock_Forecast::generate_all_forecasts($horizon);
        
        return SF_Response::success([
            'demands_recorded' => $demands_recorded,
            'forecasts_generated' => $result['generated'],
            'horizon' => $result['horizon'],
            'timestamp' => $result['timestamp'],
        ]);
    }
    
    // =========================================================================
    // VELOCITY HANDLERS
    // =========================================================================
    
    public static function get_da_velocity($request) {
        $da_id = $request->get_param('da_id');
        $sku_id = $request->get_param('sku_id');
        
        $velocity = SF_Stock_Forecast::calculate_velocity_metrics($da_id, $sku_id);
        
        return SF_Response::success([
            'da_id' => $da_id,
            'sku_id' => $sku_id,
            'velocity' => $velocity,
        ]);
    }
    
    public static function get_velocity_rankings($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        // Get all DAs with their velocity metrics
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT da.id, da.name, da.hub_code
             FROM {$wpdb->prefix}sf_delivery_agents da
             WHERE da.tenant_id = %d AND da.status = 'active'",
            $tenant_id
        ));
        
        $rankings = [];
        foreach ($das as $da) {
            $velocity = SF_Stock_Forecast::calculate_velocity_metrics($da->id, null, $tenant_id);
            $rankings[] = [
                'da_id' => $da->id,
                'da_name' => $da->name,
                'hub_code' => $da->hub_code,
                'velocity_score' => $velocity['velocity_score'],
                'velocity_tier' => $velocity['velocity_tier'],
                'avg_daily_demand' => $velocity['avg_daily_demand'],
                'trend_direction' => $velocity['trend_direction'],
            ];
        }
        
        // Sort by velocity score descending
        usort($rankings, function($a, $b) {
            return $b['velocity_score'] <=> $a['velocity_score'];
        });
        
        // Add rank
        foreach ($rankings as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        
        return SF_Response::success([
            'rankings' => $rankings,
            'total_das' => count($rankings),
            'tier_distribution' => array_count_values(array_column($rankings, 'velocity_tier')),
        ]);
    }
    
    // =========================================================================
    // REPLENISHMENT HANDLERS
    // =========================================================================
    
    public static function get_suggestions($request) {
        $urgency = $request->get_param('urgency');
        $suggestions = SF_Stock_Forecast::get_pending_suggestions(null, $urgency);
        
        return SF_Response::success([
            'suggestions' => $suggestions,
            'total' => count($suggestions),
            'urgency_breakdown' => [
                'immediate' => count(array_filter($suggestions, fn($s) => $s->urgency === 'IMMEDIATE')),
                'soon' => count(array_filter($suggestions, fn($s) => $s->urgency === 'SOON')),
                'scheduled' => count(array_filter($suggestions, fn($s) => $s->urgency === 'SCHEDULED')),
                'optional' => count(array_filter($suggestions, fn($s) => $s->urgency === 'OPTIONAL')),
            ],
        ]);
    }
    
    public static function get_da_suggestions($request) {
        $da_id = $request->get_param('da_id');
        $suggestions = SF_Stock_Forecast::get_pending_suggestions($da_id);
        
        return SF_Response::success([
            'da_id' => $da_id,
            'suggestions' => $suggestions,
            'total' => count($suggestions),
        ]);
    }
    
    public static function generate_suggestions($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $da_id = $request->get_param('da_id');
        
        if ($da_id) {
            // Generate for specific DA
            $suggestions = SF_Stock_Forecast::generate_replenishment_suggestions($da_id, $tenant_id);
            return SF_Response::success([
                'da_id' => $da_id,
                'suggestions_generated' => count($suggestions),
                'suggestions' => $suggestions,
            ]);
        }
        
        // Generate for all DAs
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT da.id FROM {$wpdb->prefix}sf_delivery_agents da
             JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
             WHERE da.tenant_id = %d AND da.status = 'active'",
            $tenant_id
        ));
        
        $total_suggestions = 0;
        foreach ($das as $da) {
            $suggestions = SF_Stock_Forecast::generate_replenishment_suggestions($da->id, $tenant_id);
            $total_suggestions += count($suggestions);
        }
        
        return SF_Response::success([
            'das_processed' => count($das),
            'total_suggestions' => $total_suggestions,
        ]);
    }
    
    public static function approve_suggestion($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        
        $wpdb->update(
            $wpdb->prefix . 'sf_replenishment_suggestions',
            [
                'status' => 'APPROVED',
                'approved_by' => get_current_user_id(),
                'approved_at' => current_time('mysql'),
                'notes' => $data['notes'] ?? null,
            ],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        // Optionally auto-create stock issue
        if (!empty($data['auto_issue'])) {
            $suggestion = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_replenishment_suggestions WHERE id = %d",
                $id
            ));
            
            if ($suggestion) {
                $result = SF_Inventory_Core::issue_to_da(
                    $suggestion->da_id,
                    [['sku_id' => $suggestion->sku_id, 'qty' => $suggestion->suggested_qty]],
                    "Auto-issued from replenishment suggestion #{$id}",
                    $tenant_id
                );
                
                if (!is_wp_error($result)) {
                    $wpdb->update(
                        $wpdb->prefix . 'sf_replenishment_suggestions',
                        ['status' => 'FULFILLED'],
                        ['id' => $id]
                    );
                }
            }
        }
        
        return SF_Response::success(['approved' => true]);
    }
    
    public static function reject_suggestion($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        
        $wpdb->update(
            $wpdb->prefix . 'sf_replenishment_suggestions',
            [
                'status' => 'REJECTED',
                'notes' => $data['reason'] ?? 'Rejected',
            ],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        return SF_Response::success(['rejected' => true]);
    }
    
    // =========================================================================
    // STOCKOUT RISK HANDLERS
    // =========================================================================
    
    public static function get_stockout_risks($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $risks = $wpdb->get_results($wpdb->prepare(
            "SELECT f.*, s.code as sku_code, s.name as sku_name, da.name as da_name
             FROM {$wpdb->prefix}sf_da_stock_forecasts f
             JOIN {$wpdb->prefix}sf_skus s ON f.sku_id = s.id
             JOIN {$wpdb->prefix}sf_delivery_agents da ON f.da_id = da.id
             WHERE f.tenant_id = %d AND f.forecast_date = CURDATE()
             AND f.stockout_risk IN ('CRITICAL', 'HIGH', 'MEDIUM')
             ORDER BY FIELD(f.stockout_risk, 'CRITICAL', 'HIGH', 'MEDIUM'), f.days_of_stock ASC
             LIMIT 100",
            $tenant_id
        ));
        
        return SF_Response::success([
            'risks' => $risks,
            'total' => count($risks),
            'by_risk_level' => [
                'critical' => count(array_filter($risks, fn($r) => $r->stockout_risk === 'CRITICAL')),
                'high' => count(array_filter($risks, fn($r) => $r->stockout_risk === 'HIGH')),
                'medium' => count(array_filter($risks, fn($r) => $r->stockout_risk === 'MEDIUM')),
            ],
        ]);
    }
    
    public static function get_critical_stockouts($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $critical = $wpdb->get_results($wpdb->prepare(
            "SELECT f.*, s.code as sku_code, s.name as sku_name, da.name as da_name, da.phone as da_phone
             FROM {$wpdb->prefix}sf_da_stock_forecasts f
             JOIN {$wpdb->prefix}sf_skus s ON f.sku_id = s.id
             JOIN {$wpdb->prefix}sf_delivery_agents da ON f.da_id = da.id
             WHERE f.tenant_id = %d AND f.forecast_date = CURDATE()
             AND f.stockout_risk = 'CRITICAL'
             ORDER BY f.days_of_stock ASC",
            $tenant_id
        ));
        
        return SF_Response::success([
            'critical_stockouts' => $critical,
            'count' => count($critical),
            'requires_immediate_action' => count($critical) > 0,
        ]);
    }
    
    // =========================================================================
    // DEMAND HISTORY HANDLERS
    // =========================================================================
    
    public static function get_demand_history($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $da_id = $request->get_param('da_id');
        $days = $request->get_param('days') ?? 30;
        $sku_id = $request->get_param('sku_id');
        
        $sql = "SELECT dh.*, s.code as sku_code, s.name as sku_name
                FROM {$wpdb->prefix}sf_da_demand_history dh
                JOIN {$wpdb->prefix}sf_skus s ON dh.sku_id = s.id
                WHERE dh.tenant_id = %d AND dh.da_id = %d
                AND dh.demand_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)";
        $params = [$tenant_id, $da_id, $days];
        
        if ($sku_id) {
            $sql .= " AND dh.sku_id = %d";
            $params[] = $sku_id;
        }
        
        $sql .= " ORDER BY dh.demand_date DESC, s.name";
        
        $history = $wpdb->get_results($wpdb->prepare($sql, $params));
        
        // Aggregate totals
        $totals = [
            'total_delivered' => array_sum(array_column($history, 'qty_delivered')),
            'total_returned' => array_sum(array_column($history, 'qty_returned')),
            'total_net_demand' => array_sum(array_column($history, 'net_demand')),
            'total_revenue' => array_sum(array_column($history, 'revenue')),
        ];
        
        return SF_Response::success([
            'da_id' => $da_id,
            'days' => $days,
            'history' => $history,
            'totals' => $totals,
        ]);
    }
    
    public static function record_demands($request) {
        $date = $request->get_param('date') ?? date('Y-m-d');
        $count = SF_Stock_Forecast::record_all_demands($date);
        
        return SF_Response::success([
            'date' => $date,
            'records_updated' => $count,
        ]);
    }
}
