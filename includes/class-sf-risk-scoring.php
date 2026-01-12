<?php
/**
 * SystemForce ERP - DA Risk Scoring Engine
 * 
 * Phase 3 Intelligence Layer: Automated risk tiering
 * 
 * Combines multiple risk dimensions:
 * - Cash exposure risk
 * - Collection performance risk
 * - Inventory risk (stockouts, aging)
 * - Margin risk
 * - Operational risk (returns, damages)
 * 
 * Outputs:
 * - Composite risk score (0-100, lower = better)
 * - Risk tier (A/B/C/D/F)
 * - Risk trend (improving/stable/declining)
 * - Automated actions (throttle, block, alert)
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Risk_Scoring {
    
    // Risk tiers (A = best, F = worst)
    const TIER_A = 'A';  // 0-20 risk score - Excellent
    const TIER_B = 'B';  // 21-40 risk score - Good
    const TIER_C = 'C';  // 41-60 risk score - Moderate
    const TIER_D = 'D';  // 61-80 risk score - High Risk
    const TIER_F = 'F';  // 81-100 risk score - Critical
    
    // Risk dimensions and their weights (must sum to 100)
    const WEIGHT_CASH_EXPOSURE = 25;
    const WEIGHT_COLLECTION = 25;
    const WEIGHT_INVENTORY = 20;
    const WEIGHT_MARGIN = 15;
    const WEIGHT_OPERATIONAL = 15;
    
    // Thresholds for each dimension (configurable)
    const DEFAULT_THRESHOLDS = [
        'cash_exposure_critical' => 90,   // % of limit
        'cash_exposure_high' => 70,
        'cash_exposure_moderate' => 50,
        
        'collection_rate_critical' => 0.70,
        'collection_rate_high' => 0.80,
        'collection_rate_moderate' => 0.90,
        
        'aging_days_critical' => 14,
        'aging_days_high' => 7,
        'aging_days_moderate' => 3,
        
        'stockout_risk_weight' => 30,     // Points for CRITICAL stockout
        
        'margin_critical' => 0,           // Negative margin
        'margin_high' => 0.10,            // <10%
        'margin_moderate' => 0.20,        // <20%
        
        'return_rate_critical' => 0.20,   // >20% returns
        'return_rate_high' => 0.10,
        'return_rate_moderate' => 0.05,
    ];
    
    /**
     * Create risk scoring tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        // DA risk scores (current and historical)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_risk_scores (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            score_date DATE NOT NULL,
            
            -- Composite score
            risk_score DECIMAL(5,2) DEFAULT 0,
            risk_tier ENUM('A', 'B', 'C', 'D', 'F') DEFAULT 'C',
            
            -- Dimension scores (0-100 each, higher = more risk)
            cash_exposure_score DECIMAL(5,2) DEFAULT 0,
            collection_score DECIMAL(5,2) DEFAULT 0,
            inventory_score DECIMAL(5,2) DEFAULT 0,
            margin_score DECIMAL(5,2) DEFAULT 0,
            operational_score DECIMAL(5,2) DEFAULT 0,
            
            -- Raw metrics used in calculation
            cash_exposure_percent DECIMAL(5,2) DEFAULT 0,
            collection_rate DECIMAL(5,4) DEFAULT 1.0,
            avg_collection_days DECIMAL(6,2) DEFAULT 0,
            oldest_pending_days INT DEFAULT 0,
            stockout_count INT DEFAULT 0,
            gross_margin_percent DECIMAL(6,4) DEFAULT 0,
            return_rate DECIMAL(5,4) DEFAULT 0,
            damage_rate DECIMAL(5,4) DEFAULT 0,
            
            -- Trend
            previous_score DECIMAL(5,2) DEFAULT NULL,
            score_change DECIMAL(5,2) DEFAULT 0,
            trend ENUM('IMPROVING', 'STABLE', 'DECLINING') DEFAULT 'STABLE',
            consecutive_decline_days INT DEFAULT 0,
            
            -- Actions triggered
            actions_triggered JSON DEFAULT NULL,
            
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY idx_da_date (tenant_id, da_id, score_date),
            KEY idx_tier (tenant_id, risk_tier),
            KEY idx_score (tenant_id, risk_score)
        ) $charset;";
        $wpdb->query($sql);
        
        // Risk-based rules/policies per tier
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_risk_tier_policies (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            risk_tier ENUM('A', 'B', 'C', 'D', 'F') NOT NULL,
            
            -- Credit policies
            max_exposure_multiplier DECIMAL(4,2) DEFAULT 1.0,
            replenishment_allowed TINYINT(1) DEFAULT 1,
            replenishment_throttle_percent INT DEFAULT 100,
            require_prepayment TINYINT(1) DEFAULT 0,
            
            -- Stock policies
            max_stock_multiplier DECIMAL(4,2) DEFAULT 1.0,
            priority_fulfillment TINYINT(1) DEFAULT 0,
            
            -- Alert policies
            daily_review_required TINYINT(1) DEFAULT 0,
            manager_approval_required TINYINT(1) DEFAULT 0,
            auto_escalate TINYINT(1) DEFAULT 0,
            
            -- Commission/incentives
            commission_multiplier DECIMAL(4,2) DEFAULT 1.0,
            bonus_eligible TINYINT(1) DEFAULT 1,
            
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY idx_tier (tenant_id, risk_tier)
        ) $charset;";
        $wpdb->query($sql);
        
        // Risk alerts
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_risk_alerts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            alert_type ENUM('TIER_DOWNGRADE', 'SCORE_SPIKE', 'CONSECUTIVE_DECLINE', 'THRESHOLD_BREACH', 'POLICY_TRIGGER') NOT NULL,
            
            -- Alert details
            current_tier ENUM('A', 'B', 'C', 'D', 'F') DEFAULT NULL,
            previous_tier ENUM('A', 'B', 'C', 'D', 'F') DEFAULT NULL,
            current_score DECIMAL(5,2) DEFAULT 0,
            previous_score DECIMAL(5,2) DEFAULT NULL,
            
            -- Context
            triggered_dimension VARCHAR(50) DEFAULT NULL,
            dimension_value DECIMAL(10,4) DEFAULT NULL,
            threshold_breached DECIMAL(10,4) DEFAULT NULL,
            
            -- Action taken
            auto_action_taken VARCHAR(100) DEFAULT NULL,
            
            -- Status
            severity ENUM('INFO', 'WARNING', 'CRITICAL', 'EMERGENCY') DEFAULT 'WARNING',
            status ENUM('NEW', 'ACKNOWLEDGED', 'RESOLVED', 'ESCALATED') DEFAULT 'NEW',
            acknowledged_by BIGINT UNSIGNED DEFAULT NULL,
            acknowledged_at TIMESTAMP NULL,
            resolved_by BIGINT UNSIGNED DEFAULT NULL,
            resolved_at TIMESTAMP NULL,
            notes TEXT DEFAULT NULL,
            
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            KEY idx_da (tenant_id, da_id, status),
            KEY idx_severity (tenant_id, severity, status)
        ) $charset;";
        $wpdb->query($sql);
        
        // Risk score history (for trend analysis)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_risk_score_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            risk_score DECIMAL(5,2) DEFAULT 0,
            risk_tier ENUM('A', 'B', 'C', 'D', 'F') DEFAULT 'C',
            KEY idx_da_time (tenant_id, da_id, recorded_at)
        ) $charset;";
        $wpdb->query($sql);
    }
    
    // =========================================================================
    // RISK SCORE CALCULATION
    // =========================================================================
    
    /**
     * Calculate comprehensive risk score for a DA
     */
    public static function calculate_risk_score($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get DA info
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d AND tenant_id = %d",
            $da_id, $tenant_id
        ));
        
        if (!$da) {
            return new WP_Error('da_not_found', __('Delivery agent not found', 'systemforce-erp'));
        }
        
        // Calculate each dimension score
        $cash_score = self::calculate_cash_exposure_score($da_id, $tenant_id);
        $collection_score = self::calculate_collection_score($da_id, $tenant_id);
        $inventory_score = self::calculate_inventory_score($da_id, $tenant_id);
        $margin_score = self::calculate_margin_score($da_id, $tenant_id);
        $operational_score = self::calculate_operational_score($da_id, $tenant_id);
        
        // Calculate weighted composite score
        $composite_score = 
            ($cash_score['score'] * self::WEIGHT_CASH_EXPOSURE / 100) +
            ($collection_score['score'] * self::WEIGHT_COLLECTION / 100) +
            ($inventory_score['score'] * self::WEIGHT_INVENTORY / 100) +
            ($margin_score['score'] * self::WEIGHT_MARGIN / 100) +
            ($operational_score['score'] * self::WEIGHT_OPERATIONAL / 100);
        
        // Determine tier
        $tier = self::score_to_tier($composite_score);
        
        // Get previous score for trend
        $previous = $wpdb->get_row($wpdb->prepare(
            "SELECT risk_score, risk_tier FROM {$wpdb->prefix}sf_da_risk_scores
             WHERE tenant_id = %d AND da_id = %d AND score_date < CURDATE()
             ORDER BY score_date DESC LIMIT 1",
            $tenant_id, $da_id
        ));
        
        $score_change = $previous ? ($composite_score - $previous->risk_score) : 0;
        $trend = 'STABLE';
        if ($score_change > 5) $trend = 'DECLINING';      // Score went up = more risk = declining
        elseif ($score_change < -5) $trend = 'IMPROVING'; // Score went down = less risk = improving
        
        // Check consecutive declines
        $consecutive_declines = 0;
        if ($trend === 'DECLINING') {
            $consecutive_declines = $wpdb->get_var($wpdb->prepare(
                "SELECT consecutive_decline_days FROM {$wpdb->prefix}sf_da_risk_scores
                 WHERE tenant_id = %d AND da_id = %d AND score_date < CURDATE()
                 ORDER BY score_date DESC LIMIT 1",
                $tenant_id, $da_id
            )) + 1;
        }
        
        $result = [
            'da_id' => $da_id,
            'da_name' => $da->name,
            'score_date' => date('Y-m-d'),
            'risk_score' => round($composite_score, 2),
            'risk_tier' => $tier,
            'tier_label' => self::get_tier_label($tier),
            
            'dimensions' => [
                'cash_exposure' => $cash_score,
                'collection' => $collection_score,
                'inventory' => $inventory_score,
                'margin' => $margin_score,
                'operational' => $operational_score,
            ],
            
            'weights' => [
                'cash_exposure' => self::WEIGHT_CASH_EXPOSURE,
                'collection' => self::WEIGHT_COLLECTION,
                'inventory' => self::WEIGHT_INVENTORY,
                'margin' => self::WEIGHT_MARGIN,
                'operational' => self::WEIGHT_OPERATIONAL,
            ],
            
            'trend' => [
                'direction' => $trend,
                'previous_score' => $previous ? $previous->risk_score : null,
                'previous_tier' => $previous ? $previous->risk_tier : null,
                'score_change' => round($score_change, 2),
                'consecutive_decline_days' => $consecutive_declines,
            ],
        ];
        
        return $result;
    }
    
    /**
     * Calculate cash exposure risk score (0-100)
     */
    private static function calculate_cash_exposure_score($da_id, $tenant_id) {
        // Get credit status
        if (class_exists('SF_Replenishment_Engine')) {
            $credit = SF_Replenishment_Engine::calculate_credit_status($da_id, $tenant_id);
        } else {
            $credit = SF_Inventory_Core::get_da_exposure($da_id, $tenant_id);
        }
        
        $exposure_pct = $credit['exposure_percent'] ?? 0;
        $oldest_days = $credit['oldest_pending_days'] ?? 0;
        
        // Score based on exposure percentage
        $score = 0;
        if ($exposure_pct >= 90) $score = 100;
        elseif ($exposure_pct >= 70) $score = 70 + (($exposure_pct - 70) / 20) * 30;
        elseif ($exposure_pct >= 50) $score = 40 + (($exposure_pct - 50) / 20) * 30;
        elseif ($exposure_pct >= 30) $score = 20 + (($exposure_pct - 30) / 20) * 20;
        else $score = ($exposure_pct / 30) * 20;
        
        // Add penalty for aging
        if ($oldest_days >= 14) $score = min(100, $score + 30);
        elseif ($oldest_days >= 7) $score = min(100, $score + 15);
        elseif ($oldest_days >= 3) $score = min(100, $score + 5);
        
        return [
            'score' => round($score, 2),
            'exposure_percent' => $exposure_pct,
            'oldest_pending_days' => $oldest_days,
            'current_exposure' => $credit['current_cash_exposure'] ?? 0,
            'max_exposure' => $credit['max_cash_exposure'] ?? 0,
        ];
    }
    
    /**
     * Calculate collection performance risk score (0-100)
     */
    private static function calculate_collection_score($da_id, $tenant_id) {
        if (class_exists('SF_Replenishment_Engine')) {
            $stats = SF_Replenishment_Engine::calculate_collection_rate($da_id, 30, $tenant_id);
        } else {
            $stats = ['rate' => 1.0, 'avg_days' => 0];
        }
        
        $rate = $stats['rate'] ?? 1.0;
        $avg_days = $stats['avg_days'] ?? 0;
        
        // Score based on collection rate (inverted - lower rate = higher risk)
        $score = 0;
        if ($rate < 0.70) $score = 100;
        elseif ($rate < 0.80) $score = 70 + ((0.80 - $rate) / 0.10) * 30;
        elseif ($rate < 0.90) $score = 40 + ((0.90 - $rate) / 0.10) * 30;
        elseif ($rate < 0.95) $score = 20 + ((0.95 - $rate) / 0.05) * 20;
        else $score = ((1.0 - $rate) / 0.05) * 20;
        
        // Add penalty for slow collection
        if ($avg_days > 7) $score = min(100, $score + 20);
        elseif ($avg_days > 3) $score = min(100, $score + 10);
        
        return [
            'score' => round($score, 2),
            'collection_rate' => $rate,
            'avg_collection_days' => $avg_days,
        ];
    }
    
    /**
     * Calculate inventory risk score (0-100)
     */
    private static function calculate_inventory_score($da_id, $tenant_id) {
        global $wpdb;
        
        // Get stockout risks
        $stockouts = $wpdb->get_results($wpdb->prepare(
            "SELECT stockout_risk, COUNT(*) as count
             FROM {$wpdb->prefix}sf_da_stock_forecasts
             WHERE tenant_id = %d AND da_id = %d AND forecast_date = CURDATE()
             GROUP BY stockout_risk",
            $tenant_id, $da_id
        ));
        
        $critical_count = 0;
        $high_count = 0;
        $medium_count = 0;
        
        foreach ($stockouts as $s) {
            switch ($s->stockout_risk) {
                case 'CRITICAL': $critical_count = $s->count; break;
                case 'HIGH': $high_count = $s->count; break;
                case 'MEDIUM': $medium_count = $s->count; break;
            }
        }
        
        // Score based on stockouts
        $score = 0;
        $score += min(50, $critical_count * 15);  // Max 50 points from critical
        $score += min(30, $high_count * 5);       // Max 30 points from high
        $score += min(20, $medium_count * 2);     // Max 20 points from medium
        
        return [
            'score' => min(100, round($score, 2)),
            'critical_stockouts' => $critical_count,
            'high_stockouts' => $high_count,
            'medium_stockouts' => $medium_count,
        ];
    }
    
    /**
     * Calculate margin risk score (0-100)
     */
    private static function calculate_margin_score($da_id, $tenant_id) {
        global $wpdb;
        
        // Get recent margin
        $margin = $wpdb->get_row($wpdb->prepare(
            "SELECT gross_margin_percent FROM {$wpdb->prefix}sf_da_margin_snapshots
             WHERE tenant_id = %d AND da_id = %d
             ORDER BY period_start DESC LIMIT 1",
            $tenant_id, $da_id
        ));
        
        $margin_pct = $margin ? $margin->gross_margin_percent : 0.25; // Default 25%
        
        // Score based on margin (inverted - lower margin = higher risk)
        $score = 0;
        if ($margin_pct < 0) $score = 100;           // Negative margin = max risk
        elseif ($margin_pct < 0.10) $score = 80 + ((0.10 - $margin_pct) / 0.10) * 20;
        elseif ($margin_pct < 0.20) $score = 50 + ((0.20 - $margin_pct) / 0.10) * 30;
        elseif ($margin_pct < 0.30) $score = 20 + ((0.30 - $margin_pct) / 0.10) * 30;
        else $score = max(0, ((0.40 - $margin_pct) / 0.10) * 20);
        
        return [
            'score' => max(0, round($score, 2)),
            'gross_margin_percent' => $margin_pct,
        ];
    }
    
    /**
     * Calculate operational risk score (0-100)
     */
    private static function calculate_operational_score($da_id, $tenant_id) {
        global $wpdb;
        
        // Get return and damage rates (last 30 days)
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN im.movement_type = 'DA_TO_CENTRAL_RETURN' THEN iml.qty ELSE 0 END), 0) as returns,
                COALESCE(SUM(CASE WHEN im.movement_type = 'DAMAGE_WRITEOFF' THEN iml.qty ELSE 0 END), 0) as damages,
                COALESCE(SUM(CASE WHEN im.movement_type = 'BANK_CONFIRMED_DEDUCTION' THEN iml.qty ELSE 0 END), 1) as sales
             FROM {$wpdb->prefix}sf_inventory_movements im
             JOIN {$wpdb->prefix}sf_inventory_movement_lines iml ON im.id = iml.movement_id
             JOIN {$wpdb->prefix}sf_warehouses w ON im.from_warehouse_id = w.id
             WHERE im.tenant_id = %d AND w.da_id = %d
             AND im.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            $tenant_id, $da_id
        ));
        
        $total_handled = ($stats->sales ?? 1) + ($stats->returns ?? 0) + ($stats->damages ?? 0);
        $return_rate = $total_handled > 0 ? ($stats->returns ?? 0) / $total_handled : 0;
        $damage_rate = $total_handled > 0 ? ($stats->damages ?? 0) / $total_handled : 0;
        
        // Score based on return rate
        $score = 0;
        if ($return_rate > 0.20) $score += 60;
        elseif ($return_rate > 0.10) $score += 40;
        elseif ($return_rate > 0.05) $score += 20;
        else $score += $return_rate * 200; // Linear up to 5%
        
        // Add damage penalty
        if ($damage_rate > 0.05) $score += 40;
        elseif ($damage_rate > 0.02) $score += 20;
        elseif ($damage_rate > 0) $score += 10;
        
        return [
            'score' => min(100, round($score, 2)),
            'return_rate' => round($return_rate, 4),
            'damage_rate' => round($damage_rate, 4),
            'returns_count' => $stats->returns ?? 0,
            'damages_count' => $stats->damages ?? 0,
        ];
    }
    
    // =========================================================================
    // SCORE STORAGE & TRACKING
    // =========================================================================
    
    /**
     * Store risk score for a DA
     */
    public static function store_risk_score($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $score_data = self::calculate_risk_score($da_id, $tenant_id);
        
        if (is_wp_error($score_data)) {
            return $score_data;
        }
        
        // Determine actions to trigger
        $actions = self::determine_actions($score_data, $tenant_id);
        
        // Store main score
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_da_risk_scores
             (tenant_id, da_id, score_date, risk_score, risk_tier,
              cash_exposure_score, collection_score, inventory_score, margin_score, operational_score,
              cash_exposure_percent, collection_rate, avg_collection_days, oldest_pending_days,
              stockout_count, gross_margin_percent, return_rate, damage_rate,
              previous_score, score_change, trend, consecutive_decline_days, actions_triggered)
             VALUES (%d, %d, CURDATE(), %f, %s, %f, %f, %f, %f, %f, %f, %f, %f, %d, %d, %f, %f, %f, %f, %f, %s, %d, %s)
             ON DUPLICATE KEY UPDATE
             risk_score = VALUES(risk_score),
             risk_tier = VALUES(risk_tier),
             cash_exposure_score = VALUES(cash_exposure_score),
             collection_score = VALUES(collection_score),
             inventory_score = VALUES(inventory_score),
             margin_score = VALUES(margin_score),
             operational_score = VALUES(operational_score),
             cash_exposure_percent = VALUES(cash_exposure_percent),
             collection_rate = VALUES(collection_rate),
             avg_collection_days = VALUES(avg_collection_days),
             oldest_pending_days = VALUES(oldest_pending_days),
             stockout_count = VALUES(stockout_count),
             gross_margin_percent = VALUES(gross_margin_percent),
             return_rate = VALUES(return_rate),
             damage_rate = VALUES(damage_rate),
             previous_score = VALUES(previous_score),
             score_change = VALUES(score_change),
             trend = VALUES(trend),
             consecutive_decline_days = VALUES(consecutive_decline_days),
             actions_triggered = VALUES(actions_triggered)",
            $tenant_id, $da_id, $score_data['risk_score'], $score_data['risk_tier'],
            $score_data['dimensions']['cash_exposure']['score'],
            $score_data['dimensions']['collection']['score'],
            $score_data['dimensions']['inventory']['score'],
            $score_data['dimensions']['margin']['score'],
            $score_data['dimensions']['operational']['score'],
            $score_data['dimensions']['cash_exposure']['exposure_percent'],
            $score_data['dimensions']['collection']['collection_rate'],
            $score_data['dimensions']['collection']['avg_collection_days'],
            $score_data['dimensions']['cash_exposure']['oldest_pending_days'],
            $score_data['dimensions']['inventory']['critical_stockouts'] + $score_data['dimensions']['inventory']['high_stockouts'],
            $score_data['dimensions']['margin']['gross_margin_percent'],
            $score_data['dimensions']['operational']['return_rate'],
            $score_data['dimensions']['operational']['damage_rate'],
            $score_data['trend']['previous_score'],
            $score_data['trend']['score_change'],
            $score_data['trend']['direction'],
            $score_data['trend']['consecutive_decline_days'],
            json_encode($actions)
        ));
        
        // Store in history
        $wpdb->insert($wpdb->prefix . 'sf_risk_score_history', [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'risk_score' => $score_data['risk_score'],
            'risk_tier' => $score_data['risk_tier'],
        ]);
        
        // Check for alerts
        self::check_and_create_alerts($score_data, $tenant_id);
        
        // Execute automated actions
        self::execute_actions($actions, $da_id, $score_data, $tenant_id);
        
        return $score_data;
    }
    
    /**
     * Generate scores for all DAs
     */
    public static function generate_all_scores($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $das = $wpdb->get_col($wpdb->prepare(
            "SELECT da.id FROM {$wpdb->prefix}sf_delivery_agents da
             JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
             WHERE da.tenant_id = %d AND da.status = 'active'",
            $tenant_id
        ));
        
        $results = [];
        foreach ($das as $da_id) {
            $results[$da_id] = self::store_risk_score($da_id, $tenant_id);
        }
        
        return [
            'das_scored' => count($das),
            'timestamp' => current_time('mysql'),
        ];
    }
    
    // =========================================================================
    // ACTIONS & ALERTS
    // =========================================================================
    
    /**
     * Determine automated actions based on risk score
     */
    private static function determine_actions($score_data, $tenant_id) {
        global $wpdb;
        
        $tier = $score_data['risk_tier'];
        
        // Get tier policy
        $policy = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_risk_tier_policies
             WHERE tenant_id = %d AND risk_tier = %s AND is_active = 1",
            $tenant_id, $tier
        ));
        
        // Default policies if none set
        if (!$policy) {
            $policy = self::get_default_policy($tier);
        }
        
        $actions = [];
        
        // Replenishment actions
        if (!$policy->replenishment_allowed) {
            $actions[] = ['type' => 'BLOCK_REPLENISHMENT', 'reason' => "Risk tier {$tier} policy"];
        } elseif ($policy->replenishment_throttle_percent < 100) {
            $actions[] = ['type' => 'THROTTLE_REPLENISHMENT', 'percent' => $policy->replenishment_throttle_percent];
        }
        
        // Review requirements
        if ($policy->daily_review_required) {
            $actions[] = ['type' => 'REQUIRE_DAILY_REVIEW'];
        }
        if ($policy->manager_approval_required) {
            $actions[] = ['type' => 'REQUIRE_MANAGER_APPROVAL'];
        }
        
        // Escalation
        if ($policy->auto_escalate) {
            $actions[] = ['type' => 'AUTO_ESCALATE'];
        }
        
        // Consecutive decline actions
        if ($score_data['trend']['consecutive_decline_days'] >= 5) {
            $actions[] = ['type' => 'CONSECUTIVE_DECLINE_ALERT', 'days' => $score_data['trend']['consecutive_decline_days']];
        }
        
        return $actions;
    }
    
    /**
     * Get default policy for tier
     */
    private static function get_default_policy($tier) {
        $defaults = [
            'A' => ['replenishment_allowed' => 1, 'replenishment_throttle_percent' => 100, 'daily_review_required' => 0, 'manager_approval_required' => 0, 'auto_escalate' => 0],
            'B' => ['replenishment_allowed' => 1, 'replenishment_throttle_percent' => 100, 'daily_review_required' => 0, 'manager_approval_required' => 0, 'auto_escalate' => 0],
            'C' => ['replenishment_allowed' => 1, 'replenishment_throttle_percent' => 80, 'daily_review_required' => 0, 'manager_approval_required' => 0, 'auto_escalate' => 0],
            'D' => ['replenishment_allowed' => 1, 'replenishment_throttle_percent' => 50, 'daily_review_required' => 1, 'manager_approval_required' => 0, 'auto_escalate' => 0],
            'F' => ['replenishment_allowed' => 0, 'replenishment_throttle_percent' => 0, 'daily_review_required' => 1, 'manager_approval_required' => 1, 'auto_escalate' => 1],
        ];
        
        return (object)($defaults[$tier] ?? $defaults['C']);
    }
    
    /**
     * Execute automated actions
     */
    private static function execute_actions($actions, $da_id, $score_data, $tenant_id) {
        foreach ($actions as $action) {
            switch ($action['type']) {
                case 'BLOCK_REPLENISHMENT':
                    // Update replenishment rules
                    if (class_exists('SF_Replenishment_Engine')) {
                        SF_Replenishment_Engine::set_rule($da_id, 'CUSTOM', 0, 'BLOCK', 0, $tenant_id);
                    }
                    break;
                    
                case 'THROTTLE_REPLENISHMENT':
                    if (class_exists('SF_Replenishment_Engine')) {
                        SF_Replenishment_Engine::set_rule($da_id, 'CUSTOM', 100, 'THROTTLE', $action['percent'], $tenant_id);
                    }
                    break;
                    
                case 'AUTO_ESCALATE':
                    // Create escalation alert
                    self::create_alert($da_id, 'POLICY_TRIGGER', $score_data['risk_tier'], null,
                        $score_data['risk_score'], null, 'risk_tier', null, null,
                        'Auto-escalated due to F tier', 'EMERGENCY', $tenant_id);
                    break;
            }
        }
    }
    
    /**
     * Check and create alerts based on score changes
     */
    private static function check_and_create_alerts($score_data, $tenant_id) {
        $da_id = $score_data['da_id'];
        
        // Tier downgrade alert
        if ($score_data['trend']['previous_tier'] && 
            self::tier_value($score_data['risk_tier']) > self::tier_value($score_data['trend']['previous_tier'])) {
            
            $severity = 'WARNING';
            if ($score_data['risk_tier'] === 'F') $severity = 'EMERGENCY';
            elseif ($score_data['risk_tier'] === 'D') $severity = 'CRITICAL';
            
            self::create_alert($da_id, 'TIER_DOWNGRADE', 
                $score_data['risk_tier'], $score_data['trend']['previous_tier'],
                $score_data['risk_score'], $score_data['trend']['previous_score'],
                null, null, null, null, $severity, $tenant_id);
        }
        
        // Score spike alert (>15 point increase)
        if ($score_data['trend']['score_change'] > 15) {
            self::create_alert($da_id, 'SCORE_SPIKE',
                $score_data['risk_tier'], $score_data['trend']['previous_tier'],
                $score_data['risk_score'], $score_data['trend']['previous_score'],
                null, $score_data['trend']['score_change'], null, null, 'WARNING', $tenant_id);
        }
        
        // Consecutive decline alert
        if ($score_data['trend']['consecutive_decline_days'] >= 3) {
            $severity = $score_data['trend']['consecutive_decline_days'] >= 5 ? 'CRITICAL' : 'WARNING';
            self::create_alert($da_id, 'CONSECUTIVE_DECLINE',
                $score_data['risk_tier'], null,
                $score_data['risk_score'], null,
                'consecutive_days', $score_data['trend']['consecutive_decline_days'], null,
                "{$score_data['trend']['consecutive_decline_days']} consecutive days of declining score",
                $severity, $tenant_id);
        }
    }
    
    /**
     * Create risk alert
     */
    private static function create_alert($da_id, $type, $current_tier, $previous_tier, $current_score, $previous_score, 
                                         $dimension, $value, $threshold, $auto_action, $severity, $tenant_id) {
        global $wpdb;
        
        // Check for duplicate
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_risk_alerts
             WHERE tenant_id = %d AND da_id = %d AND alert_type = %s
             AND status IN ('NEW', 'ACKNOWLEDGED')
             AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            $tenant_id, $da_id, $type
        ));
        
        if ($existing) return;
        
        $wpdb->insert($wpdb->prefix . 'sf_risk_alerts', [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'alert_type' => $type,
            'current_tier' => $current_tier,
            'previous_tier' => $previous_tier,
            'current_score' => $current_score,
            'previous_score' => $previous_score,
            'triggered_dimension' => $dimension,
            'dimension_value' => $value,
            'threshold_breached' => $threshold,
            'auto_action_taken' => $auto_action,
            'severity' => $severity,
            'status' => 'NEW',
        ]);
    }
    
    // =========================================================================
    // QUERIES & RANKINGS
    // =========================================================================
    
    /**
     * Get DA risk rankings
     */
    public static function get_risk_rankings($limit = 50, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT rs.*, da.name as da_name, da.hub_code as region_code
             FROM {$wpdb->prefix}sf_da_risk_scores rs
             JOIN {$wpdb->prefix}sf_delivery_agents da ON rs.da_id = da.id
             WHERE rs.tenant_id = %d AND rs.score_date = CURDATE()
             ORDER BY rs.risk_score DESC
             LIMIT %d",
            $tenant_id, $limit
        ));
    }
    
    /**
     * Get DAs by risk tier
     */
    public static function get_das_by_tier($tier, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT rs.*, da.name as da_name, da.phone, da.hub_code
             FROM {$wpdb->prefix}sf_da_risk_scores rs
             JOIN {$wpdb->prefix}sf_delivery_agents da ON rs.da_id = da.id
             WHERE rs.tenant_id = %d AND rs.score_date = CURDATE() AND rs.risk_tier = %s
             ORDER BY rs.risk_score DESC",
            $tenant_id, $tier
        ));
    }
    
    /**
     * Get risk score history for DA
     */
    public static function get_score_history($da_id, $days = 30, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT score_date, risk_score, risk_tier, trend, score_change
             FROM {$wpdb->prefix}sf_da_risk_scores
             WHERE tenant_id = %d AND da_id = %d
             AND score_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             ORDER BY score_date ASC",
            $tenant_id, $da_id, $days
        ));
    }
    
    /**
     * Get tier distribution
     */
    public static function get_tier_distribution($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT risk_tier, COUNT(*) as count, AVG(risk_score) as avg_score
             FROM {$wpdb->prefix}sf_da_risk_scores
             WHERE tenant_id = %d AND score_date = CURDATE()
             GROUP BY risk_tier
             ORDER BY FIELD(risk_tier, 'A', 'B', 'C', 'D', 'F')",
            $tenant_id
        ));
    }
    
    /**
     * Get active alerts
     */
    public static function get_active_alerts($severity = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $sql = "SELECT a.*, da.name as da_name
                FROM {$wpdb->prefix}sf_risk_alerts a
                JOIN {$wpdb->prefix}sf_delivery_agents da ON a.da_id = da.id
                WHERE a.tenant_id = %d AND a.status IN ('NEW', 'ACKNOWLEDGED')";
        $params = [$tenant_id];
        
        if ($severity) {
            $sql .= " AND a.severity = %s";
            $params[] = $severity;
        }
        
        $sql .= " ORDER BY FIELD(a.severity, 'EMERGENCY', 'CRITICAL', 'WARNING', 'INFO'), a.created_at DESC";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private static function score_to_tier($score) {
        if ($score <= 20) return self::TIER_A;
        if ($score <= 40) return self::TIER_B;
        if ($score <= 60) return self::TIER_C;
        if ($score <= 80) return self::TIER_D;
        return self::TIER_F;
    }
    
    private static function tier_value($tier) {
        $values = ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'F' => 5];
        return $values[$tier] ?? 3;
    }
    
    private static function get_tier_label($tier) {
        $labels = [
            'A' => 'Excellent',
            'B' => 'Good',
            'C' => 'Moderate',
            'D' => 'High Risk',
            'F' => 'Critical',
        ];
        return $labels[$tier] ?? 'Unknown';
    }
}
