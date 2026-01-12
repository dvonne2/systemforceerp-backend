<?php
/**
 * SystemForce ERP - Replenishment Engine REST API
 * 
 * Cash-linked auto-replenishment API endpoints
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Replenishment_API {
    
    private static $namespace = 'erp/v1';
    
    public static function register_routes() {
        
        // =====================================================
        // CREDIT STATUS ENDPOINTS
        // =====================================================
        
        // GET /credit/da/{daId} - Get DA credit status
        register_rest_route(self::$namespace, '/credit/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_credit_status'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /credit/summary - Get all DAs credit summary
        register_rest_route(self::$namespace, '/credit/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_credit_summary'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /credit/refresh - Refresh all credit statuses
        register_rest_route(self::$namespace, '/credit/refresh', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'refresh_credit_statuses'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // REPLENISHMENT REQUEST ENDPOINTS
        // =====================================================
        
        // POST /replenish/request - Request replenishment (checks rules)
        register_rest_route(self::$namespace, '/replenish/request', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'request_replenishment'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // POST /replenish/override - Manual override (admin only)
        register_rest_route(self::$namespace, '/replenish/override', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'override_block'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // GET /replenish/decisions - Get decision history
        register_rest_route(self::$namespace, '/replenish/decisions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_decisions'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // RULE MANAGEMENT ENDPOINTS
        // =====================================================
        
        // GET /replenish/rules/da/{daId} - Get DA rules
        register_rest_route(self::$namespace, '/replenish/rules/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_rules'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /replenish/rules/da/{daId} - Set DA rule
        register_rest_route(self::$namespace, '/replenish/rules/da/(?P<da_id>\d+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'set_rule'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // DELETE /replenish/rules/{ruleId} - Deactivate rule
        register_rest_route(self::$namespace, '/replenish/rules/(?P<rule_id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [__CLASS__, 'delete_rule'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // TRIGGER MANAGEMENT ENDPOINTS
        // =====================================================
        
        // GET /replenish/triggers - Get all triggers
        register_rest_route(self::$namespace, '/replenish/triggers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_triggers'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /replenish/triggers - Create trigger
        register_rest_route(self::$namespace, '/replenish/triggers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_trigger'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // POST /replenish/triggers/process - Process scheduled triggers
        register_rest_route(self::$namespace, '/replenish/triggers/process', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'process_triggers'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // COLLECTION PERFORMANCE ENDPOINTS
        // =====================================================
        
        // GET /collection/da/{daId} - Get DA collection stats
        register_rest_route(self::$namespace, '/collection/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_collection_stats'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /collection/rankings - Collection rate rankings
        register_rest_route(self::$namespace, '/collection/rankings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_collection_rankings'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // DASHBOARD / SUMMARY ENDPOINTS
        // =====================================================
        
        // GET /replenish/dashboard - Replenishment dashboard
        register_rest_route(self::$namespace, '/replenish/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /replenish/blocked - Get all blocked DAs
        register_rest_route(self::$namespace, '/replenish/blocked', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_blocked_das'],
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
        return SF_Permissions::user_has_permission($user_id, 'manage_inventory', $tenant_id) ||
               SF_Permissions::user_has_permission($user_id, 'admin', $tenant_id);
    }
    
    // =========================================================================
    // CREDIT STATUS HANDLERS
    // =========================================================================
    
    public static function get_credit_status($request) {
        $da_id = $request->get_param('da_id');
        $status = SF_Replenishment_Engine::calculate_credit_status($da_id);
        
        return SF_Response::success($status);
    }
    
    public static function get_credit_summary($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $statuses = $wpdb->get_results($wpdb->prepare(
            "SELECT cs.*, da.name as da_name, da.hub_code
             FROM {$wpdb->prefix}sf_da_credit_status cs
             JOIN {$wpdb->prefix}sf_delivery_agents da ON cs.da_id = da.id
             WHERE cs.tenant_id = %d
             ORDER BY cs.exposure_percent DESC",
            $tenant_id
        ));
        
        // Summary stats
        $total_exposure = array_sum(array_column($statuses, 'current_cash_exposure'));
        $total_limit = array_sum(array_column($statuses, 'max_cash_exposure'));
        $blocked_count = count(array_filter($statuses, fn($s) => $s->replenishment_status === 'BLOCKED'));
        $throttled_count = count(array_filter($statuses, fn($s) => $s->replenishment_status === 'THROTTLED'));
        
        return SF_Response::success([
            'das' => $statuses,
            'summary' => [
                'total_das' => count($statuses),
                'total_cash_exposure' => $total_exposure,
                'total_cash_limit' => $total_limit,
                'overall_exposure_percent' => $total_limit > 0 ? round(($total_exposure / $total_limit) * 100, 2) : 0,
                'blocked_count' => $blocked_count,
                'throttled_count' => $throttled_count,
                'healthy_count' => count($statuses) - $blocked_count - $throttled_count,
            ],
        ]);
    }
    
    public static function refresh_credit_statuses($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $das = $wpdb->get_col($wpdb->prepare(
            "SELECT da.id FROM {$wpdb->prefix}sf_delivery_agents da
             JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
             WHERE da.tenant_id = %d AND da.status = 'active'",
            $tenant_id
        ));
        
        foreach ($das as $da_id) {
            SF_Replenishment_Engine::calculate_credit_status($da_id, $tenant_id);
        }
        
        return SF_Response::success([
            'refreshed' => count($das),
            'timestamp' => current_time('mysql'),
        ]);
    }
    
    // =========================================================================
    // REPLENISHMENT REQUEST HANDLERS
    // =========================================================================
    
    public static function request_replenishment($request) {
        $data = $request->get_json_params();
        
        if (empty($data['da_id']) || empty($data['value'])) {
            return SF_Response::error('da_id and value required', 400);
        }
        
        $result = SF_Replenishment_Engine::request_replenishment(
            $data['da_id'],
            $data['value'],
            $data['sku_breakdown'] ?? []
        );
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), 403, $result->get_error_data());
        }
        
        return SF_Response::success($result);
    }
    
    public static function override_block($request) {
        $data = $request->get_json_params();
        
        if (empty($data['da_id']) || empty($data['value']) || empty($data['reason'])) {
            return SF_Response::error('da_id, value, and reason required', 400);
        }
        
        $result = SF_Replenishment_Engine::override_block(
            $data['da_id'],
            $data['value'],
            $data['reason']
        );
        
        return SF_Response::success($result);
    }
    
    public static function get_decisions($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $da_id = $request->get_param('da_id');
        $days = $request->get_param('days') ?? 7;
        
        $sql = "SELECT rd.*, da.name as da_name
                FROM {$wpdb->prefix}sf_replenishment_decisions rd
                JOIN {$wpdb->prefix}sf_delivery_agents da ON rd.da_id = da.id
                WHERE rd.tenant_id = %d
                AND rd.created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)";
        $params = [$tenant_id, $days];
        
        if ($da_id) {
            $sql .= " AND rd.da_id = %d";
            $params[] = $da_id;
        }
        
        $sql .= " ORDER BY rd.created_at DESC LIMIT 100";
        
        $decisions = $wpdb->get_results($wpdb->prepare($sql, $params));
        
        // Decode JSON fields
        foreach ($decisions as &$d) {
            $d->credit_snapshot = json_decode($d->credit_snapshot);
            $d->rule_evaluations = json_decode($d->rule_evaluations);
        }
        
        return SF_Response::success([
            'decisions' => $decisions,
            'total' => count($decisions),
        ]);
    }
    
    // =========================================================================
    // RULE MANAGEMENT HANDLERS
    // =========================================================================
    
    public static function get_rules($request) {
        $da_id = $request->get_param('da_id');
        $rules = SF_Replenishment_Engine::get_rules($da_id);
        
        return SF_Response::success([
            'da_id' => $da_id,
            'rules' => $rules,
            'defaults' => [
                'cash_limit_percent' => SF_Replenishment_Engine::DEFAULT_CASH_LIMIT_PERCENT,
                'throttle_percent' => SF_Replenishment_Engine::DEFAULT_THROTTLE_PERCENT,
                'max_aging_days' => SF_Replenishment_Engine::DEFAULT_MAX_AGING_DAYS,
                'min_collection_rate' => SF_Replenishment_Engine::DEFAULT_MIN_COLLECTION_RATE,
            ],
        ]);
    }
    
    public static function set_rule($request) {
        $da_id = $request->get_param('da_id');
        $data = $request->get_json_params();
        
        if (empty($data['rule_type']) || !isset($data['threshold'])) {
            return SF_Response::error('rule_type and threshold required', 400);
        }
        
        SF_Replenishment_Engine::set_rule(
            $da_id,
            $data['rule_type'],
            $data['threshold'],
            $data['action'] ?? 'BLOCK',
            $data['throttle_percent'] ?? 50
        );
        
        return SF_Response::success([
            'rule_set' => true,
            'da_id' => $da_id,
            'rule_type' => $data['rule_type'],
        ]);
    }
    
    public static function delete_rule($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $rule_id = $request->get_param('rule_id');
        
        $wpdb->update(
            $wpdb->prefix . 'sf_replenishment_rules',
            ['is_active' => 0],
            ['id' => $rule_id, 'tenant_id' => $tenant_id]
        );
        
        return SF_Response::success(['deactivated' => true]);
    }
    
    // =========================================================================
    // TRIGGER HANDLERS
    // =========================================================================
    
    public static function get_triggers($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $triggers = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, da.name as da_name
             FROM {$wpdb->prefix}sf_replenishment_triggers t
             LEFT JOIN {$wpdb->prefix}sf_delivery_agents da ON t.da_id = da.id
             WHERE t.tenant_id = %d AND t.is_active = 1
             ORDER BY t.trigger_type, t.da_id",
            $tenant_id
        ));
        
        foreach ($triggers as &$t) {
            $t->trigger_condition = json_decode($t->trigger_condition);
        }
        
        return SF_Response::success(['triggers' => $triggers]);
    }
    
    public static function create_trigger($request) {
        $data = $request->get_json_params();
        
        if (empty($data['trigger_type'])) {
            return SF_Response::error('trigger_type required', 400);
        }
        
        $id = SF_Replenishment_Engine::setup_trigger(
            $data['trigger_type'],
            $data['da_id'] ?? null,
            $data['conditions'] ?? []
        );
        
        return SF_Response::success([
            'trigger_id' => $id,
            'trigger_type' => $data['trigger_type'],
        ]);
    }
    
    public static function process_triggers($request) {
        $trigger_type = $request->get_param('type');
        
        $results = [];
        
        if (!$trigger_type || $trigger_type === 'scheduled') {
            $results['scheduled'] = SF_Replenishment_Engine::process_scheduled_triggers();
        }
        
        if (!$trigger_type || $trigger_type === 'reorder') {
            $results['reorder'] = SF_Replenishment_Engine::process_reorder_triggers();
        }
        
        return SF_Response::success([
            'processed' => true,
            'results' => $results,
            'timestamp' => current_time('mysql'),
        ]);
    }
    
    // =========================================================================
    // COLLECTION PERFORMANCE HANDLERS
    // =========================================================================
    
    public static function get_collection_stats($request) {
        $da_id = $request->get_param('da_id');
        $days = $request->get_param('days') ?? 30;
        
        $stats_30d = SF_Replenishment_Engine::calculate_collection_rate($da_id, 30);
        $stats_7d = SF_Replenishment_Engine::calculate_collection_rate($da_id, 7);
        $stats_90d = SF_Replenishment_Engine::calculate_collection_rate($da_id, 90);
        
        return SF_Response::success([
            'da_id' => $da_id,
            'collection_rates' => [
                '7_days' => $stats_7d,
                '30_days' => $stats_30d,
                '90_days' => $stats_90d,
            ],
            'trend' => $stats_7d['rate'] > $stats_30d['rate'] ? 'improving' : ($stats_7d['rate'] < $stats_30d['rate'] ? 'declining' : 'stable'),
        ]);
    }
    
    public static function get_collection_rankings($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT da.id, da.name, da.hub_code
             FROM {$wpdb->prefix}sf_delivery_agents da
             JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
             WHERE da.tenant_id = %d AND da.status = 'active'",
            $tenant_id
        ));
        
        $rankings = [];
        foreach ($das as $da) {
            $stats = SF_Replenishment_Engine::calculate_collection_rate($da->id, 30, $tenant_id);
            $rankings[] = [
                'da_id' => $da->id,
                'da_name' => $da->name,
                'hub_code' => $da->hub_code,
                'collection_rate' => $stats['rate'],
                'avg_days_to_collect' => $stats['avg_days'],
                'delivered' => $stats['delivered'],
                'collected' => $stats['collected'],
            ];
        }
        
        // Sort by collection rate descending
        usort($rankings, fn($a, $b) => $b['collection_rate'] <=> $a['collection_rate']);
        
        // Add rank
        foreach ($rankings as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        
        return SF_Response::success([
            'rankings' => $rankings,
            'period' => '30_days',
        ]);
    }
    
    // =========================================================================
    // DASHBOARD HANDLERS
    // =========================================================================
    
    public static function get_dashboard($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        // Get credit summary
        $credit_summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_das,
                SUM(current_cash_exposure) as total_exposure,
                SUM(max_cash_exposure) as total_limit,
                SUM(available_credit) as total_available,
                SUM(CASE WHEN replenishment_status = 'BLOCKED' THEN 1 ELSE 0 END) as blocked,
                SUM(CASE WHEN replenishment_status = 'THROTTLED' THEN 1 ELSE 0 END) as throttled,
                SUM(CASE WHEN replenishment_status = 'APPROVED' THEN 1 ELSE 0 END) as healthy,
                AVG(collection_rate_30d) as avg_collection_rate,
                MAX(oldest_pending_days) as max_aging_days
             FROM {$wpdb->prefix}sf_da_credit_status
             WHERE tenant_id = %d",
            $tenant_id
        ));
        
        // Get recent decisions
        $recent_decisions = $wpdb->get_results($wpdb->prepare(
            "SELECT decision_type, COUNT(*) as count, SUM(approved_value) as total_approved
             FROM {$wpdb->prefix}sf_replenishment_decisions
             WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY decision_type",
            $tenant_id
        ));
        
        // Get pending suggestions
        $pending_suggestions = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_replenishment_suggestions
             WHERE tenant_id = %d AND status = 'PENDING'",
            $tenant_id
        ));
        
        // Get critical stockouts
        $critical_stockouts = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT CONCAT(da_id, '-', sku_id))
             FROM {$wpdb->prefix}sf_da_stock_forecasts
             WHERE tenant_id = %d AND stockout_risk = 'CRITICAL' AND forecast_date = CURDATE()",
            $tenant_id
        ));
        
        return SF_Response::success([
            'credit_summary' => $credit_summary,
            'recent_decisions' => $recent_decisions,
            'pending_suggestions' => $pending_suggestions,
            'critical_stockouts' => $critical_stockouts,
            'health_score' => self::calculate_health_score($credit_summary),
        ]);
    }
    
    private static function calculate_health_score($summary) {
        if (!$summary || !$summary->total_das) {
            return 100;
        }
        
        $score = 100;
        
        // Deduct for blocked DAs
        $score -= ($summary->blocked / $summary->total_das) * 30;
        
        // Deduct for throttled DAs
        $score -= ($summary->throttled / $summary->total_das) * 15;
        
        // Deduct for high exposure
        $exposure_pct = $summary->total_limit > 0 ? ($summary->total_exposure / $summary->total_limit) * 100 : 0;
        if ($exposure_pct > 80) $score -= 20;
        elseif ($exposure_pct > 60) $score -= 10;
        
        // Deduct for aging
        if ($summary->max_aging_days > 14) $score -= 15;
        elseif ($summary->max_aging_days > 7) $score -= 5;
        
        // Deduct for low collection rate
        if ($summary->avg_collection_rate < 0.80) $score -= 20;
        elseif ($summary->avg_collection_rate < 0.90) $score -= 10;
        
        return max(0, round($score));
    }
    
    public static function get_blocked_das($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $blocked = $wpdb->get_results($wpdb->prepare(
            "SELECT cs.*, da.name as da_name, da.phone, da.hub_code
             FROM {$wpdb->prefix}sf_da_credit_status cs
             JOIN {$wpdb->prefix}sf_delivery_agents da ON cs.da_id = da.id
             WHERE cs.tenant_id = %d AND cs.replenishment_status = 'BLOCKED'
             ORDER BY cs.exposure_percent DESC",
            $tenant_id
        ));
        
        return SF_Response::success([
            'blocked_das' => $blocked,
            'count' => count($blocked),
            'requires_attention' => count($blocked) > 0,
        ]);
    }
}
