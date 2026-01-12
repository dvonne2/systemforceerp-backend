<?php
/**
 * SystemForce ERP - Risk Scoring REST API
 * 
 * Phase 3 Intelligence Layer: Risk scoring API endpoints
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Risk_Scoring_API {
    
    private static $namespace = 'erp/v1';
    
    public static function register_routes() {
        
        // =====================================================
        // RISK SCORE ENDPOINTS
        // =====================================================
        
        // GET /risk/da/{daId} - Get DA risk score
        register_rest_route(self::$namespace, '/risk/da/(?P<da_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_risk_score'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /risk/da/{daId}/history - Get DA risk score history
        register_rest_route(self::$namespace, '/risk/da/(?P<da_id>\d+)/history', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_da_history'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /risk/da/{daId}/calculate - Force recalculate DA risk
        register_rest_route(self::$namespace, '/risk/da/(?P<da_id>\d+)/calculate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'calculate_da_risk'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // RANKINGS & TIERS
        // =====================================================
        
        // GET /risk/rankings - Get risk rankings
        register_rest_route(self::$namespace, '/risk/rankings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_rankings'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /risk/tiers - Get tier distribution
        register_rest_route(self::$namespace, '/risk/tiers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_tier_distribution'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /risk/tier/{tier} - Get DAs in specific tier
        register_rest_route(self::$namespace, '/risk/tier/(?P<tier>[A-F])', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_das_by_tier'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // =====================================================
        // BATCH OPERATIONS
        // =====================================================
        
        // POST /risk/generate - Generate all risk scores
        register_rest_route(self::$namespace, '/risk/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_all_scores'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // ALERTS
        // =====================================================
        
        // GET /risk/alerts - Get risk alerts
        register_rest_route(self::$namespace, '/risk/alerts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_alerts'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /risk/alerts/{id}/acknowledge - Acknowledge alert
        register_rest_route(self::$namespace, '/risk/alerts/(?P<id>\d+)/acknowledge', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'acknowledge_alert'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // POST /risk/alerts/{id}/resolve - Resolve alert
        register_rest_route(self::$namespace, '/risk/alerts/(?P<id>\d+)/resolve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'resolve_alert'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // POLICIES
        // =====================================================
        
        // GET /risk/policies - Get tier policies
        register_rest_route(self::$namespace, '/risk/policies', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_policies'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // POST /risk/policies/{tier} - Set tier policy
        register_rest_route(self::$namespace, '/risk/policies/(?P<tier>[A-F])', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'set_policy'],
            'permission_callback' => [__CLASS__, 'check_admin_permission'],
        ]);
        
        // =====================================================
        // DASHBOARD
        // =====================================================
        
        // GET /risk/dashboard - Get risk dashboard
        register_rest_route(self::$namespace, '/risk/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => [__CLASS__, 'check_permission'],
        ]);
        
        // GET /risk/summary - Get risk summary
        register_rest_route(self::$namespace, '/risk/summary', [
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
    // RISK SCORE HANDLERS
    // =========================================================================
    
    public static function get_da_risk_score($request) {
        $da_id = $request->get_param('da_id');
        
        $score = SF_Risk_Scoring::calculate_risk_score($da_id);
        
        if (is_wp_error($score)) {
            return SF_Response::error($score->get_error_message(), 404);
        }
        
        return SF_Response::success($score);
    }
    
    public static function get_da_history($request) {
        $da_id = $request->get_param('da_id');
        $days = $request->get_param('days') ?? 30;
        
        $history = SF_Risk_Scoring::get_score_history($da_id, $days);
        
        // Calculate trend statistics
        $scores = array_column($history, 'risk_score');
        $avg_score = count($scores) > 0 ? array_sum($scores) / count($scores) : 0;
        $min_score = count($scores) > 0 ? min($scores) : 0;
        $max_score = count($scores) > 0 ? max($scores) : 0;
        
        // Volatility (standard deviation)
        $volatility = 0;
        if (count($scores) > 1) {
            $variance = 0;
            foreach ($scores as $s) {
                $variance += pow($s - $avg_score, 2);
            }
            $volatility = sqrt($variance / count($scores));
        }
        
        return SF_Response::success([
            'da_id' => $da_id,
            'days' => $days,
            'history' => $history,
            'statistics' => [
                'data_points' => count($history),
                'avg_score' => round($avg_score, 2),
                'min_score' => round($min_score, 2),
                'max_score' => round($max_score, 2),
                'volatility' => round($volatility, 2),
                'score_range' => round($max_score - $min_score, 2),
            ],
        ]);
    }
    
    public static function calculate_da_risk($request) {
        $da_id = $request->get_param('da_id');
        
        $score = SF_Risk_Scoring::store_risk_score($da_id);
        
        if (is_wp_error($score)) {
            return SF_Response::error($score->get_error_message(), 400);
        }
        
        return SF_Response::success([
            'calculated' => true,
            'score' => $score,
        ]);
    }
    
    // =========================================================================
    // RANKINGS & TIERS HANDLERS
    // =========================================================================
    
    public static function get_rankings($request) {
        $limit = $request->get_param('limit') ?? 50;
        $sort = $request->get_param('sort') ?? 'risk_desc';
        
        $rankings = SF_Risk_Scoring::get_risk_rankings($limit);
        
        // Sort options
        if ($sort === 'risk_asc') {
            usort($rankings, fn($a, $b) => $a->risk_score <=> $b->risk_score);
        }
        
        // Add rank numbers
        foreach ($rankings as $i => &$r) {
            $r->rank = $i + 1;
        }
        
        return SF_Response::success([
            'rankings' => $rankings,
            'total' => count($rankings),
            'sort' => $sort,
        ]);
    }
    
    public static function get_tier_distribution($request) {
        $distribution = SF_Risk_Scoring::get_tier_distribution();
        
        $total = array_sum(array_column($distribution, 'count'));
        
        // Add percentages
        foreach ($distribution as &$d) {
            $d->percent = $total > 0 ? round(($d->count / $total) * 100, 1) : 0;
            $d->label = self::get_tier_label($d->risk_tier);
        }
        
        return SF_Response::success([
            'distribution' => $distribution,
            'total_das' => $total,
            'health_score' => self::calculate_portfolio_health($distribution, $total),
        ]);
    }
    
    public static function get_das_by_tier($request) {
        $tier = strtoupper($request->get_param('tier'));
        
        if (!in_array($tier, ['A', 'B', 'C', 'D', 'F'])) {
            return SF_Response::error('Invalid tier. Use A, B, C, D, or F', 400);
        }
        
        $das = SF_Risk_Scoring::get_das_by_tier($tier);
        
        return SF_Response::success([
            'tier' => $tier,
            'tier_label' => self::get_tier_label($tier),
            'das' => $das,
            'count' => count($das),
        ]);
    }
    
    // =========================================================================
    // BATCH HANDLERS
    // =========================================================================
    
    public static function generate_all_scores($request) {
        $result = SF_Risk_Scoring::generate_all_scores();
        
        return SF_Response::success($result);
    }
    
    // =========================================================================
    // ALERT HANDLERS
    // =========================================================================
    
    public static function get_alerts($request) {
        $severity = $request->get_param('severity');
        $status = $request->get_param('status');
        
        $alerts = SF_Risk_Scoring::get_active_alerts($severity);
        
        // Filter by status if provided
        if ($status) {
            $alerts = array_filter($alerts, fn($a) => $a->status === strtoupper($status));
        }
        
        // Group by severity
        $by_severity = [
            'emergency' => count(array_filter($alerts, fn($a) => $a->severity === 'EMERGENCY')),
            'critical' => count(array_filter($alerts, fn($a) => $a->severity === 'CRITICAL')),
            'warning' => count(array_filter($alerts, fn($a) => $a->severity === 'WARNING')),
            'info' => count(array_filter($alerts, fn($a) => $a->severity === 'INFO')),
        ];
        
        return SF_Response::success([
            'alerts' => array_values($alerts),
            'total' => count($alerts),
            'by_severity' => $by_severity,
        ]);
    }
    
    public static function acknowledge_alert($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $id = $request->get_param('id');
        
        $wpdb->update(
            $wpdb->prefix . 'sf_risk_alerts',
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
            $wpdb->prefix . 'sf_risk_alerts',
            [
                'status' => 'RESOLVED',
                'resolved_by' => get_current_user_id(),
                'resolved_at' => current_time('mysql'),
                'notes' => $data['notes'] ?? null,
            ],
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        return SF_Response::success(['resolved' => true]);
    }
    
    // =========================================================================
    // POLICY HANDLERS
    // =========================================================================
    
    public static function get_policies($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $policies = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_risk_tier_policies
             WHERE tenant_id = %d AND is_active = 1
             ORDER BY FIELD(risk_tier, 'A', 'B', 'C', 'D', 'F')",
            $tenant_id
        ));
        
        // Add defaults for missing tiers
        $existing_tiers = array_column($policies, 'risk_tier');
        foreach (['A', 'B', 'C', 'D', 'F'] as $tier) {
            if (!in_array($tier, $existing_tiers)) {
                $policies[] = (object)[
                    'risk_tier' => $tier,
                    'is_default' => true,
                    'max_exposure_multiplier' => 1.0,
                    'replenishment_allowed' => $tier !== 'F' ? 1 : 0,
                    'replenishment_throttle_percent' => self::get_default_throttle($tier),
                    'require_prepayment' => $tier === 'F' ? 1 : 0,
                    'daily_review_required' => in_array($tier, ['D', 'F']) ? 1 : 0,
                    'manager_approval_required' => $tier === 'F' ? 1 : 0,
                    'auto_escalate' => $tier === 'F' ? 1 : 0,
                ];
            }
        }
        
        // Sort by tier
        usort($policies, fn($a, $b) => 
            array_search($a->risk_tier, ['A','B','C','D','F']) <=> 
            array_search($b->risk_tier, ['A','B','C','D','F'])
        );
        
        return SF_Response::success(['policies' => $policies]);
    }
    
    public static function set_policy($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $tier = strtoupper($request->get_param('tier'));
        $data = $request->get_json_params();
        
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_risk_tier_policies
             (tenant_id, risk_tier, max_exposure_multiplier, replenishment_allowed,
              replenishment_throttle_percent, require_prepayment, max_stock_multiplier,
              priority_fulfillment, daily_review_required, manager_approval_required,
              auto_escalate, commission_multiplier, bonus_eligible)
             VALUES (%d, %s, %f, %d, %d, %d, %f, %d, %d, %d, %d, %f, %d)
             ON DUPLICATE KEY UPDATE
             max_exposure_multiplier = VALUES(max_exposure_multiplier),
             replenishment_allowed = VALUES(replenishment_allowed),
             replenishment_throttle_percent = VALUES(replenishment_throttle_percent),
             require_prepayment = VALUES(require_prepayment),
             max_stock_multiplier = VALUES(max_stock_multiplier),
             priority_fulfillment = VALUES(priority_fulfillment),
             daily_review_required = VALUES(daily_review_required),
             manager_approval_required = VALUES(manager_approval_required),
             auto_escalate = VALUES(auto_escalate),
             commission_multiplier = VALUES(commission_multiplier),
             bonus_eligible = VALUES(bonus_eligible)",
            $tenant_id, $tier,
            $data['max_exposure_multiplier'] ?? 1.0,
            $data['replenishment_allowed'] ?? 1,
            $data['replenishment_throttle_percent'] ?? 100,
            $data['require_prepayment'] ?? 0,
            $data['max_stock_multiplier'] ?? 1.0,
            $data['priority_fulfillment'] ?? 0,
            $data['daily_review_required'] ?? 0,
            $data['manager_approval_required'] ?? 0,
            $data['auto_escalate'] ?? 0,
            $data['commission_multiplier'] ?? 1.0,
            $data['bonus_eligible'] ?? 1
        ));
        
        return SF_Response::success(['saved' => true, 'tier' => $tier]);
    }
    
    // =========================================================================
    // DASHBOARD HANDLERS
    // =========================================================================
    
    public static function get_dashboard($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        // Get distribution
        $distribution = SF_Risk_Scoring::get_tier_distribution();
        $total_das = array_sum(array_column($distribution, 'count'));
        
        // Get average scores by dimension
        $dimension_avgs = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(cash_exposure_score) as avg_cash,
                AVG(collection_score) as avg_collection,
                AVG(inventory_score) as avg_inventory,
                AVG(margin_score) as avg_margin,
                AVG(operational_score) as avg_operational,
                AVG(risk_score) as avg_overall
             FROM {$wpdb->prefix}sf_da_risk_scores
             WHERE tenant_id = %d AND score_date = CURDATE()",
            $tenant_id
        ));
        
        // Get trend data (last 7 days)
        $trend = $wpdb->get_results($wpdb->prepare(
            "SELECT score_date, AVG(risk_score) as avg_score, 
                    SUM(CASE WHEN risk_tier = 'F' THEN 1 ELSE 0 END) as critical_count
             FROM {$wpdb->prefix}sf_da_risk_scores
             WHERE tenant_id = %d AND score_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             GROUP BY score_date
             ORDER BY score_date ASC",
            $tenant_id
        ));
        
        // Get active alerts count
        $alerts = SF_Risk_Scoring::get_active_alerts(null, $tenant_id);
        $emergency_count = count(array_filter($alerts, fn($a) => $a->severity === 'EMERGENCY'));
        $critical_count = count(array_filter($alerts, fn($a) => $a->severity === 'CRITICAL'));
        
        // Get worst performers
        $worst = $wpdb->get_results($wpdb->prepare(
            "SELECT rs.da_id, da.name, rs.risk_score, rs.risk_tier, rs.trend
             FROM {$wpdb->prefix}sf_da_risk_scores rs
             JOIN {$wpdb->prefix}sf_delivery_agents da ON rs.da_id = da.id
             WHERE rs.tenant_id = %d AND rs.score_date = CURDATE()
             ORDER BY rs.risk_score DESC
             LIMIT 5",
            $tenant_id
        ));
        
        // Get most improved
        $improved = $wpdb->get_results($wpdb->prepare(
            "SELECT rs.da_id, da.name, rs.risk_score, rs.score_change, rs.risk_tier
             FROM {$wpdb->prefix}sf_da_risk_scores rs
             JOIN {$wpdb->prefix}sf_delivery_agents da ON rs.da_id = da.id
             WHERE rs.tenant_id = %d AND rs.score_date = CURDATE() AND rs.score_change < 0
             ORDER BY rs.score_change ASC
             LIMIT 5",
            $tenant_id
        ));
        
        return SF_Response::success([
            'summary' => [
                'total_das' => $total_das,
                'avg_risk_score' => round($dimension_avgs->avg_overall ?? 0, 2),
                'portfolio_health' => self::calculate_portfolio_health($distribution, $total_das),
            ],
            'tier_distribution' => $distribution,
            'dimension_averages' => [
                'cash_exposure' => round($dimension_avgs->avg_cash ?? 0, 2),
                'collection' => round($dimension_avgs->avg_collection ?? 0, 2),
                'inventory' => round($dimension_avgs->avg_inventory ?? 0, 2),
                'margin' => round($dimension_avgs->avg_margin ?? 0, 2),
                'operational' => round($dimension_avgs->avg_operational ?? 0, 2),
            ],
            'trend' => $trend,
            'alerts' => [
                'total' => count($alerts),
                'emergency' => $emergency_count,
                'critical' => $critical_count,
            ],
            'worst_performers' => $worst,
            'most_improved' => $improved,
        ]);
    }
    
    public static function get_summary($request) {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_das,
                AVG(risk_score) as avg_score,
                MIN(risk_score) as best_score,
                MAX(risk_score) as worst_score,
                SUM(CASE WHEN risk_tier IN ('A', 'B') THEN 1 ELSE 0 END) as healthy_count,
                SUM(CASE WHEN risk_tier = 'C' THEN 1 ELSE 0 END) as moderate_count,
                SUM(CASE WHEN risk_tier IN ('D', 'F') THEN 1 ELSE 0 END) as at_risk_count,
                SUM(CASE WHEN trend = 'IMPROVING' THEN 1 ELSE 0 END) as improving_count,
                SUM(CASE WHEN trend = 'DECLINING' THEN 1 ELSE 0 END) as declining_count
             FROM {$wpdb->prefix}sf_da_risk_scores
             WHERE tenant_id = %d AND score_date = CURDATE()",
            $tenant_id
        ));
        
        return SF_Response::success([
            'date' => date('Y-m-d'),
            'total_das' => (int)$summary->total_das,
            'avg_risk_score' => round($summary->avg_score ?? 0, 2),
            'best_score' => round($summary->best_score ?? 0, 2),
            'worst_score' => round($summary->worst_score ?? 0, 2),
            'healthy_count' => (int)$summary->healthy_count,
            'moderate_count' => (int)$summary->moderate_count,
            'at_risk_count' => (int)$summary->at_risk_count,
            'improving_count' => (int)$summary->improving_count,
            'declining_count' => (int)$summary->declining_count,
        ]);
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private static function get_tier_label($tier) {
        $labels = ['A' => 'Excellent', 'B' => 'Good', 'C' => 'Moderate', 'D' => 'High Risk', 'F' => 'Critical'];
        return $labels[$tier] ?? 'Unknown';
    }
    
    private static function get_default_throttle($tier) {
        $throttles = ['A' => 100, 'B' => 100, 'C' => 80, 'D' => 50, 'F' => 0];
        return $throttles[$tier] ?? 100;
    }
    
    private static function calculate_portfolio_health($distribution, $total) {
        if ($total == 0) return 100;
        
        $weights = ['A' => 100, 'B' => 80, 'C' => 60, 'D' => 30, 'F' => 0];
        $weighted_sum = 0;
        
        foreach ($distribution as $d) {
            $weighted_sum += ($d->count * ($weights[$d->risk_tier] ?? 50));
        }
        
        return round($weighted_sum / $total, 0);
    }
}
