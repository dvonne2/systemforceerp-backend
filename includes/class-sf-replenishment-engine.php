<?php
/**
 * SystemForce ERP - Cash-Linked Replenishment Engine
 * 
 * Phase 3 Intelligence Layer: Auto-replenishment with cash exposure controls
 * 
 * Core Principle: Replenishment decisions are BLOCKED or THROTTLED based on:
 * 1. DA cash exposure (delivered but unpaid)
 * 2. Aging of pending remittances
 * 3. Collection performance history
 * 4. Available credit headroom
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Replenishment_Engine {
    
    // Replenishment statuses
    const STATUS_APPROVED = 'APPROVED';
    const STATUS_BLOCKED = 'BLOCKED';
    const STATUS_THROTTLED = 'THROTTLED';
    const STATUS_PENDING_REVIEW = 'PENDING_REVIEW';
    
    // Block reasons
    const BLOCK_CASH_EXPOSURE = 'CASH_EXPOSURE_EXCEEDED';
    const BLOCK_AGING_VIOLATION = 'AGING_LIMIT_EXCEEDED';
    const BLOCK_COLLECTION_POOR = 'POOR_COLLECTION_RATE';
    const BLOCK_MANUAL_HOLD = 'MANUAL_HOLD';
    const BLOCK_STOCK_LIMIT = 'STOCK_LIMIT_EXCEEDED';
    
    // Throttle reasons
    const THROTTLE_NEAR_LIMIT = 'APPROACHING_CASH_LIMIT';
    const THROTTLE_AGING_WARNING = 'AGING_WARNING';
    const THROTTLE_PERFORMANCE = 'BELOW_TARGET_PERFORMANCE';
    
    // Default thresholds
    const DEFAULT_CASH_LIMIT_PERCENT = 80;      // Block at 80% of max exposure
    const DEFAULT_THROTTLE_PERCENT = 60;         // Throttle at 60% of max exposure
    const DEFAULT_MAX_AGING_DAYS = 7;            // Block if any pending > 7 days
    const DEFAULT_MIN_COLLECTION_RATE = 0.85;    // Block if collection rate < 85%
    const DEFAULT_LOOKBACK_DAYS = 30;            // Performance calculation window
    
    /**
     * Create replenishment engine tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        // Replenishment rules per DA (overrides defaults)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_replenishment_rules (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            rule_type ENUM('CASH_LIMIT', 'AGING_LIMIT', 'COLLECTION_RATE', 'STOCK_LIMIT', 'CUSTOM') NOT NULL,
            threshold_value DECIMAL(14,4) NOT NULL,
            threshold_unit ENUM('PERCENT', 'AMOUNT', 'DAYS', 'COUNT') DEFAULT 'PERCENT',
            action_on_breach ENUM('BLOCK', 'THROTTLE', 'ALERT', 'LOG') DEFAULT 'BLOCK',
            throttle_percent INT DEFAULT 50,
            is_active TINYINT(1) DEFAULT 1,
            priority INT DEFAULT 100,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY idx_da_rule (tenant_id, da_id, rule_type),
            KEY idx_active (tenant_id, is_active)
        ) $charset;";
        $wpdb->query($sql);
        
        // DA credit status (real-time cache)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_credit_status (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            max_cash_exposure DECIMAL(14,2) DEFAULT 200000,
            current_cash_exposure DECIMAL(14,2) DEFAULT 0,
            exposure_percent DECIMAL(5,2) DEFAULT 0,
            available_credit DECIMAL(14,2) DEFAULT 0,
            max_stock_value DECIMAL(14,2) DEFAULT 500000,
            current_stock_value DECIMAL(14,2) DEFAULT 0,
            stock_percent DECIMAL(5,2) DEFAULT 0,
            oldest_pending_days INT DEFAULT 0,
            collection_rate_30d DECIMAL(5,4) DEFAULT 1.0,
            avg_days_to_collect DECIMAL(6,2) DEFAULT 0,
            replenishment_status ENUM('APPROVED', 'BLOCKED', 'THROTTLED', 'PENDING_REVIEW') DEFAULT 'APPROVED',
            block_reason VARCHAR(100) DEFAULT NULL,
            throttle_percent INT DEFAULT 100,
            last_calculated TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_da (tenant_id, da_id),
            KEY idx_status (tenant_id, replenishment_status)
        ) $charset;";
        $wpdb->query($sql);
        
        // Replenishment decisions log
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_replenishment_decisions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            decision_type ENUM('AUTO_APPROVED', 'AUTO_BLOCKED', 'AUTO_THROTTLED', 'MANUAL_OVERRIDE', 'SCHEDULED') NOT NULL,
            requested_value DECIMAL(14,2) NOT NULL,
            approved_value DECIMAL(14,2) DEFAULT 0,
            block_reason VARCHAR(100) DEFAULT NULL,
            throttle_reason VARCHAR(100) DEFAULT NULL,
            credit_snapshot JSON DEFAULT NULL,
            rule_evaluations JSON DEFAULT NULL,
            requested_by BIGINT UNSIGNED DEFAULT NULL,
            decided_by VARCHAR(50) DEFAULT 'SYSTEM',
            override_reason TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_da_date (tenant_id, da_id, created_at),
            KEY idx_decision (tenant_id, decision_type)
        ) $charset;";
        $wpdb->query($sql);
        
        // Auto-replenishment triggers
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_replenishment_triggers (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED DEFAULT NULL,
            trigger_type ENUM('STOCK_BELOW_REORDER', 'SCHEDULED_DAILY', 'SCHEDULED_WEEKLY', 'BANK_CONFIRMED', 'MANUAL') NOT NULL,
            trigger_condition JSON DEFAULT NULL,
            is_active TINYINT(1) DEFAULT 1,
            last_triggered TIMESTAMP NULL,
            next_trigger TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_tenant_active (tenant_id, is_active),
            KEY idx_next_trigger (next_trigger)
        ) $charset;";
        $wpdb->query($sql);
        
        // Collection performance history
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_collection_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            period_date DATE NOT NULL,
            period_type ENUM('DAILY', 'WEEKLY', 'MONTHLY') DEFAULT 'DAILY',
            delivered_value DECIMAL(14,2) DEFAULT 0,
            collected_value DECIMAL(14,2) DEFAULT 0,
            collection_rate DECIMAL(5,4) DEFAULT 0,
            avg_collection_days DECIMAL(6,2) DEFAULT 0,
            pending_value DECIMAL(14,2) DEFAULT 0,
            overdue_value DECIMAL(14,2) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_da_period (tenant_id, da_id, period_date, period_type),
            KEY idx_date (tenant_id, period_date)
        ) $charset;";
        $wpdb->query($sql);
    }
    
    // =========================================================================
    // CREDIT STATUS CALCULATION
    // =========================================================================
    
    /**
     * Calculate and cache DA credit status
     */
    public static function calculate_credit_status($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get DA limits
        $limits = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_limits WHERE tenant_id = %d AND da_id = %d",
            $tenant_id, $da_id
        ));
        
        if (!$limits) {
            // Use defaults
            $limits = (object)[
                'max_stock_qty' => 100,
                'max_stock_value' => 500000,
                'max_cash_exposure' => 200000,
                'max_pending_days' => 7,
            ];
        }
        
        // Get current exposure from inventory core
        $exposure = SF_Inventory_Core::get_da_exposure($da_id, $tenant_id);
        
        // Calculate collection rate (last 30 days)
        $collection_stats = self::calculate_collection_rate($da_id, 30, $tenant_id);
        
        // Get oldest pending item
        $oldest_pending = $wpdb->get_var($wpdb->prepare(
            "SELECT DATEDIFF(NOW(), created_at) as days_pending
             FROM {$wpdb->prefix}sf_cod_receivables
             WHERE tenant_id = %d AND da_id = %d AND status = 'PENDING'
             ORDER BY created_at ASC LIMIT 1",
            $tenant_id, $da_id
        ));
        
        // Calculate percentages
        $exposure_percent = $limits->max_cash_exposure > 0 
            ? ($exposure['cash_exposure'] / $limits->max_cash_exposure) * 100 
            : 0;
        
        $stock_percent = $limits->max_stock_value > 0 
            ? ($exposure['stock_value'] / $limits->max_stock_value) * 100 
            : 0;
        
        $available_credit = max(0, $limits->max_cash_exposure - $exposure['cash_exposure']);
        
        // Determine replenishment status
        $status = self::evaluate_replenishment_status($da_id, [
            'exposure_percent' => $exposure_percent,
            'stock_percent' => $stock_percent,
            'oldest_pending_days' => $oldest_pending ?: 0,
            'collection_rate' => $collection_stats['rate'],
            'limits' => $limits,
        ], $tenant_id);
        
        // Update cache
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_da_credit_status 
             (tenant_id, da_id, max_cash_exposure, current_cash_exposure, exposure_percent,
              available_credit, max_stock_value, current_stock_value, stock_percent,
              oldest_pending_days, collection_rate_30d, avg_days_to_collect,
              replenishment_status, block_reason, throttle_percent, last_calculated)
             VALUES (%d, %d, %f, %f, %f, %f, %f, %f, %f, %d, %f, %f, %s, %s, %d, NOW())
             ON DUPLICATE KEY UPDATE
             max_cash_exposure = VALUES(max_cash_exposure),
             current_cash_exposure = VALUES(current_cash_exposure),
             exposure_percent = VALUES(exposure_percent),
             available_credit = VALUES(available_credit),
             max_stock_value = VALUES(max_stock_value),
             current_stock_value = VALUES(current_stock_value),
             stock_percent = VALUES(stock_percent),
             oldest_pending_days = VALUES(oldest_pending_days),
             collection_rate_30d = VALUES(collection_rate_30d),
             avg_days_to_collect = VALUES(avg_days_to_collect),
             replenishment_status = VALUES(replenishment_status),
             block_reason = VALUES(block_reason),
             throttle_percent = VALUES(throttle_percent),
             last_calculated = NOW()",
            $tenant_id, $da_id,
            $limits->max_cash_exposure, $exposure['cash_exposure'], $exposure_percent,
            $available_credit, $limits->max_stock_value, $exposure['stock_value'], $stock_percent,
            $oldest_pending ?: 0, $collection_stats['rate'], $collection_stats['avg_days'],
            $status['status'], $status['block_reason'], $status['throttle_percent']
        ));
        
        return [
            'da_id' => $da_id,
            'max_cash_exposure' => $limits->max_cash_exposure,
            'current_cash_exposure' => $exposure['cash_exposure'],
            'exposure_percent' => round($exposure_percent, 2),
            'available_credit' => $available_credit,
            'stock_value' => $exposure['stock_value'],
            'stock_percent' => round($stock_percent, 2),
            'oldest_pending_days' => $oldest_pending ?: 0,
            'collection_rate' => $collection_stats['rate'],
            'avg_collection_days' => $collection_stats['avg_days'],
            'replenishment_status' => $status['status'],
            'block_reason' => $status['block_reason'],
            'throttle_percent' => $status['throttle_percent'],
        ];
    }
    
    /**
     * Calculate collection rate for DA
     */
    public static function calculate_collection_rate($da_id, $days = 30, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get delivered and collected totals
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(expected_amount), 0) as total_delivered,
                COALESCE(SUM(CASE WHEN status = 'COLLECTED' THEN collected_amount ELSE 0 END), 0) as total_collected,
                AVG(CASE WHEN status = 'COLLECTED' THEN DATEDIFF(collected_at, created_at) ELSE NULL END) as avg_days
             FROM {$wpdb->prefix}sf_cod_receivables
             WHERE tenant_id = %d AND da_id = %d
             AND created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)",
            $tenant_id, $da_id, $days
        ));
        
        $rate = $stats->total_delivered > 0 
            ? $stats->total_collected / $stats->total_delivered 
            : 1.0;
        
        return [
            'rate' => round($rate, 4),
            'delivered' => $stats->total_delivered,
            'collected' => $stats->total_collected,
            'avg_days' => round($stats->avg_days ?: 0, 2),
        ];
    }
    
    /**
     * Evaluate replenishment status based on rules
     */
    private static function evaluate_replenishment_status($da_id, $metrics, $tenant_id) {
        global $wpdb;
        
        // Get DA-specific rules
        $rules = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_replenishment_rules
             WHERE tenant_id = %d AND da_id = %d AND is_active = 1
             ORDER BY priority ASC",
            $tenant_id, $da_id
        ));
        
        $status = self::STATUS_APPROVED;
        $block_reason = null;
        $throttle_percent = 100;
        $throttle_reason = null;
        
        // Evaluate each rule
        foreach ($rules as $rule) {
            $breach = self::check_rule_breach($rule, $metrics);
            if ($breach) {
                if ($rule->action_on_breach === 'BLOCK') {
                    $status = self::STATUS_BLOCKED;
                    $block_reason = $rule->rule_type;
                    break; // Stop on first block
                } elseif ($rule->action_on_breach === 'THROTTLE') {
                    if ($status !== self::STATUS_BLOCKED) {
                        $status = self::STATUS_THROTTLED;
                        $throttle_percent = min($throttle_percent, $rule->throttle_percent);
                        $throttle_reason = $rule->rule_type;
                    }
                }
            }
        }
        
        // Apply default rules if no DA-specific rules
        if (empty($rules)) {
            // Cash exposure check
            if ($metrics['exposure_percent'] >= self::DEFAULT_CASH_LIMIT_PERCENT) {
                $status = self::STATUS_BLOCKED;
                $block_reason = self::BLOCK_CASH_EXPOSURE;
            } elseif ($metrics['exposure_percent'] >= self::DEFAULT_THROTTLE_PERCENT) {
                $status = self::STATUS_THROTTLED;
                $throttle_percent = 50;
                $throttle_reason = self::THROTTLE_NEAR_LIMIT;
            }
            
            // Aging check
            if ($metrics['oldest_pending_days'] > self::DEFAULT_MAX_AGING_DAYS) {
                $status = self::STATUS_BLOCKED;
                $block_reason = self::BLOCK_AGING_VIOLATION;
            }
            
            // Collection rate check
            if ($metrics['collection_rate'] < self::DEFAULT_MIN_COLLECTION_RATE) {
                if ($status !== self::STATUS_BLOCKED) {
                    $status = self::STATUS_THROTTLED;
                    $throttle_percent = min($throttle_percent, 30);
                    $throttle_reason = self::THROTTLE_PERFORMANCE;
                }
            }
        }
        
        return [
            'status' => $status,
            'block_reason' => $block_reason,
            'throttle_percent' => $throttle_percent,
            'throttle_reason' => $throttle_reason,
        ];
    }
    
    /**
     * Check if a rule is breached
     */
    private static function check_rule_breach($rule, $metrics) {
        switch ($rule->rule_type) {
            case 'CASH_LIMIT':
                return $metrics['exposure_percent'] >= $rule->threshold_value;
            
            case 'AGING_LIMIT':
                return $metrics['oldest_pending_days'] > $rule->threshold_value;
            
            case 'COLLECTION_RATE':
                return $metrics['collection_rate'] < ($rule->threshold_value / 100);
            
            case 'STOCK_LIMIT':
                return $metrics['stock_percent'] >= $rule->threshold_value;
            
            default:
                return false;
        }
    }
    
    // =========================================================================
    // REPLENISHMENT DECISION ENGINE
    // =========================================================================
    
    /**
     * Request replenishment - main entry point
     * Returns approved amount (may be 0 if blocked, or reduced if throttled)
     */
    public static function request_replenishment($da_id, $requested_value, $sku_breakdown = [], $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Calculate fresh credit status
        $credit = self::calculate_credit_status($da_id, $tenant_id);
        
        $decision = [
            'da_id' => $da_id,
            'requested_value' => $requested_value,
            'approved_value' => 0,
            'decision_type' => 'AUTO_APPROVED',
            'block_reason' => null,
            'throttle_reason' => null,
            'credit_snapshot' => $credit,
        ];
        
        // Check if blocked
        if ($credit['replenishment_status'] === self::STATUS_BLOCKED) {
            $decision['decision_type'] = 'AUTO_BLOCKED';
            $decision['approved_value'] = 0;
            $decision['block_reason'] = $credit['block_reason'];
            
            self::log_decision($decision, $tenant_id);
            
            return new WP_Error(
                'replenishment_blocked',
                sprintf(
                    'Replenishment BLOCKED for DA %d. Reason: %s. Current exposure: ₦%s (%.1f%% of limit)',
                    $da_id,
                    self::get_block_reason_message($credit['block_reason']),
                    number_format($credit['current_cash_exposure'], 2),
                    $credit['exposure_percent']
                ),
                $decision
            );
        }
        
        // Check available credit
        $max_allowed = $credit['available_credit'];
        
        // Apply throttle if applicable
        if ($credit['replenishment_status'] === self::STATUS_THROTTLED) {
            $throttle_factor = $credit['throttle_percent'] / 100;
            $max_allowed = min($max_allowed, $requested_value * $throttle_factor);
            $decision['throttle_reason'] = self::get_throttle_reason_message($credit['replenishment_status']);
        }
        
        // Calculate approved amount
        $approved = min($requested_value, $max_allowed);
        
        if ($approved < $requested_value) {
            $decision['decision_type'] = 'AUTO_THROTTLED';
            $decision['throttle_reason'] = sprintf(
                'Requested ₦%s but only ₦%s approved (%.0f%% of request). Available credit: ₦%s',
                number_format($requested_value, 2),
                number_format($approved, 2),
                ($approved / $requested_value) * 100,
                number_format($credit['available_credit'], 2)
            );
        }
        
        $decision['approved_value'] = $approved;
        
        // Log decision
        self::log_decision($decision, $tenant_id);
        
        return [
            'approved' => true,
            'requested_value' => $requested_value,
            'approved_value' => $approved,
            'reduction_percent' => $requested_value > 0 ? round((1 - $approved / $requested_value) * 100, 1) : 0,
            'available_credit_after' => $credit['available_credit'] - $approved,
            'decision_type' => $decision['decision_type'],
            'throttle_reason' => $decision['throttle_reason'],
            'credit_status' => $credit,
        ];
    }
    
    /**
     * Log replenishment decision
     */
    private static function log_decision($decision, $tenant_id) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_replenishment_decisions', [
            'tenant_id' => $tenant_id,
            'da_id' => $decision['da_id'],
            'decision_type' => $decision['decision_type'],
            'requested_value' => $decision['requested_value'],
            'approved_value' => $decision['approved_value'],
            'block_reason' => $decision['block_reason'],
            'throttle_reason' => $decision['throttle_reason'],
            'credit_snapshot' => json_encode($decision['credit_snapshot']),
            'rule_evaluations' => json_encode($decision['rule_evaluations'] ?? []),
            'requested_by' => get_current_user_id() ?: null,
            'decided_by' => 'SYSTEM',
        ]);
    }
    
    // =========================================================================
    // AUTO-REPLENISHMENT TRIGGERS
    // =========================================================================
    
    /**
     * Process auto-replenishment based on stock levels
     * Called after bank confirmation to "unlock" new stock
     */
    public static function process_bank_confirmed_trigger($da_id, $confirmed_amount, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Check if trigger is active for this DA
        $trigger = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_replenishment_triggers
             WHERE tenant_id = %d AND (da_id = %d OR da_id IS NULL)
             AND trigger_type = 'BANK_CONFIRMED' AND is_active = 1
             LIMIT 1",
            $tenant_id, $da_id
        ));
        
        if (!$trigger) {
            return null; // No trigger configured
        }
        
        // Recalculate credit status (should have improved after bank confirmation)
        $credit = self::calculate_credit_status($da_id, $tenant_id);
        
        // Get replenishment suggestions for this DA
        $suggestions = SF_Stock_Forecast::generate_replenishment_suggestions($da_id, $tenant_id);
        
        if (empty($suggestions)) {
            return ['triggered' => false, 'reason' => 'No replenishment needed'];
        }
        
        // Calculate total suggested value
        $suggested_value = 0;
        foreach ($suggestions as $s) {
            $sku = SF_Inventory_Core::get_sku($s['sku_id'], $tenant_id);
            $suggested_value += $s['suggested_qty'] * ($sku->cost_price ?? 0);
        }
        
        // Request replenishment
        $result = self::request_replenishment($da_id, $suggested_value, $suggestions, $tenant_id);
        
        if (is_wp_error($result)) {
            return [
                'triggered' => true,
                'approved' => false,
                'reason' => $result->get_error_message(),
            ];
        }
        
        // Update trigger timestamp
        $wpdb->update(
            $wpdb->prefix . 'sf_replenishment_triggers',
            ['last_triggered' => current_time('mysql')],
            ['id' => $trigger->id]
        );
        
        return [
            'triggered' => true,
            'approved' => true,
            'requested_value' => $suggested_value,
            'approved_value' => $result['approved_value'],
            'suggestions' => $suggestions,
            'credit_status' => $result['credit_status'],
        ];
    }
    
    /**
     * Process scheduled replenishment (daily/weekly)
     */
    public static function process_scheduled_triggers($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get due triggers
        $triggers = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_replenishment_triggers
             WHERE tenant_id = %d AND is_active = 1
             AND trigger_type IN ('SCHEDULED_DAILY', 'SCHEDULED_WEEKLY')
             AND (next_trigger IS NULL OR next_trigger <= NOW())",
            $tenant_id
        ));
        
        $results = [];
        
        foreach ($triggers as $trigger) {
            // Get all DAs or specific DA
            if ($trigger->da_id) {
                $da_ids = [$trigger->da_id];
            } else {
                $da_ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT da.id FROM {$wpdb->prefix}sf_delivery_agents da
                     JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
                     WHERE da.tenant_id = %d AND da.status = 'active'",
                    $tenant_id
                ));
            }
            
            foreach ($da_ids as $da_id) {
                // Generate suggestions and request replenishment
                $suggestions = SF_Stock_Forecast::generate_replenishment_suggestions($da_id, $tenant_id);
                
                if (empty($suggestions)) {
                    continue;
                }
                
                // Filter to urgent items only for scheduled runs
                $urgent = array_filter($suggestions, function($s) {
                    return in_array($s['urgency'], ['IMMEDIATE', 'SOON']);
                });
                
                if (empty($urgent)) {
                    continue;
                }
                
                $value = 0;
                foreach ($urgent as $s) {
                    $sku = SF_Inventory_Core::get_sku($s['sku_id'], $tenant_id);
                    $value += $s['suggested_qty'] * ($sku->cost_price ?? 0);
                }
                
                $result = self::request_replenishment($da_id, $value, $urgent, $tenant_id);
                
                $results[] = [
                    'da_id' => $da_id,
                    'trigger_id' => $trigger->id,
                    'requested' => $value,
                    'approved' => is_wp_error($result) ? 0 : $result['approved_value'],
                    'status' => is_wp_error($result) ? 'blocked' : 'approved',
                ];
            }
            
            // Update next trigger time
            $next = $trigger->trigger_type === 'SCHEDULED_DAILY' 
                ? strtotime('+1 day 06:00')
                : strtotime('+1 week Monday 06:00');
            
            $wpdb->update(
                $wpdb->prefix . 'sf_replenishment_triggers',
                [
                    'last_triggered' => current_time('mysql'),
                    'next_trigger' => date('Y-m-d H:i:s', $next),
                ],
                ['id' => $trigger->id]
            );
        }
        
        return $results;
    }
    
    /**
     * Process stock-below-reorder triggers
     */
    public static function process_reorder_triggers($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get DAs with critical/high stockout risk
        $at_risk = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT da_id FROM {$wpdb->prefix}sf_da_stock_forecasts
             WHERE tenant_id = %d AND stockout_risk IN ('CRITICAL', 'HIGH')
             AND forecast_date = CURDATE()",
            $tenant_id
        ));
        
        $results = [];
        
        foreach ($at_risk as $row) {
            $suggestions = SF_Stock_Forecast::get_pending_suggestions($row->da_id, null, $tenant_id);
            
            // Filter to IMMEDIATE urgency only
            $immediate = array_filter($suggestions, function($s) {
                return $s->urgency === 'IMMEDIATE';
            });
            
            if (empty($immediate)) {
                continue;
            }
            
            $value = 0;
            foreach ($immediate as $s) {
                $sku = SF_Inventory_Core::get_sku($s->sku_id, $tenant_id);
                $value += $s->suggested_qty * ($sku->cost_price ?? 0);
            }
            
            $result = self::request_replenishment($row->da_id, $value, $immediate, $tenant_id);
            
            $results[] = [
                'da_id' => $row->da_id,
                'items_at_risk' => count($immediate),
                'requested' => $value,
                'approved' => is_wp_error($result) ? 0 : $result['approved_value'],
                'status' => is_wp_error($result) ? 'blocked' : 'approved',
            ];
        }
        
        return $results;
    }
    
    // =========================================================================
    // RULE MANAGEMENT
    // =========================================================================
    
    /**
     * Set replenishment rule for DA
     */
    public static function set_rule($da_id, $rule_type, $threshold, $action = 'BLOCK', $throttle_percent = 50, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $unit = 'PERCENT';
        if ($rule_type === 'AGING_LIMIT') $unit = 'DAYS';
        if (in_array($rule_type, ['CASH_LIMIT', 'STOCK_LIMIT']) && $threshold > 100) $unit = 'AMOUNT';
        
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_replenishment_rules
             (tenant_id, da_id, rule_type, threshold_value, threshold_unit, action_on_breach, throttle_percent)
             VALUES (%d, %d, %s, %f, %s, %s, %d)
             ON DUPLICATE KEY UPDATE
             threshold_value = VALUES(threshold_value),
             threshold_unit = VALUES(threshold_unit),
             action_on_breach = VALUES(action_on_breach),
             throttle_percent = VALUES(throttle_percent)",
            $tenant_id, $da_id, $rule_type, $threshold, $unit, $action, $throttle_percent
        ));
        
        return true;
    }
    
    /**
     * Get rules for DA
     */
    public static function get_rules($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_replenishment_rules
             WHERE tenant_id = %d AND da_id = %d AND is_active = 1
             ORDER BY priority",
            $tenant_id, $da_id
        ));
    }
    
    /**
     * Setup auto-replenishment trigger
     */
    public static function setup_trigger($trigger_type, $da_id = null, $conditions = [], $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Calculate next trigger time
        $next = null;
        if ($trigger_type === 'SCHEDULED_DAILY') {
            $next = date('Y-m-d 06:00:00', strtotime('+1 day'));
        } elseif ($trigger_type === 'SCHEDULED_WEEKLY') {
            $next = date('Y-m-d 06:00:00', strtotime('next Monday'));
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_replenishment_triggers', [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'trigger_type' => $trigger_type,
            'trigger_condition' => json_encode($conditions),
            'is_active' => 1,
            'next_trigger' => $next,
        ]);
        
        return $wpdb->insert_id;
    }
    
    // =========================================================================
    // MANUAL OVERRIDE
    // =========================================================================
    
    /**
     * Override block for specific replenishment (requires admin)
     */
    public static function override_block($da_id, $value, $reason, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $credit = self::calculate_credit_status($da_id, $tenant_id);
        
        // Log override decision
        $wpdb->insert($wpdb->prefix . 'sf_replenishment_decisions', [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'decision_type' => 'MANUAL_OVERRIDE',
            'requested_value' => $value,
            'approved_value' => $value,
            'credit_snapshot' => json_encode($credit),
            'requested_by' => get_current_user_id(),
            'decided_by' => 'ADMIN_OVERRIDE',
            'override_reason' => $reason,
        ]);
        
        // Log audit trail
        if (class_exists('SF_Audit')) {
            SF_Audit::log('replenishment_override', [
                'da_id' => $da_id,
                'value' => $value,
                'reason' => $reason,
                'credit_status_at_override' => $credit,
            ], null, $tenant_id);
        }
        
        return [
            'override_approved' => true,
            'value' => $value,
            'warning' => sprintf(
                'Manual override granted. DA exposure will increase to ₦%s (%.1f%% of limit)',
                number_format($credit['current_cash_exposure'] + $value, 2),
                (($credit['current_cash_exposure'] + $value) / $credit['max_cash_exposure']) * 100
            ),
        ];
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private static function get_block_reason_message($reason) {
        $messages = [
            self::BLOCK_CASH_EXPOSURE => 'Cash exposure limit exceeded',
            self::BLOCK_AGING_VIOLATION => 'Pending remittance aging exceeds limit',
            self::BLOCK_COLLECTION_POOR => 'Collection rate below threshold',
            self::BLOCK_MANUAL_HOLD => 'Account on manual hold',
            self::BLOCK_STOCK_LIMIT => 'Stock value limit exceeded',
        ];
        return $messages[$reason] ?? $reason;
    }
    
    private static function get_throttle_reason_message($reason) {
        $messages = [
            self::THROTTLE_NEAR_LIMIT => 'Approaching cash exposure limit',
            self::THROTTLE_AGING_WARNING => 'Some remittances aging',
            self::THROTTLE_PERFORMANCE => 'Collection rate below target',
        ];
        return $messages[$reason] ?? $reason;
    }
    
    /**
     * Get cached credit status
     */
    public static function get_credit_status($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $status = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_credit_status
             WHERE tenant_id = %d AND da_id = %d",
            $tenant_id, $da_id
        ));
        
        // Recalculate if stale (> 5 minutes)
        if (!$status || strtotime($status->last_calculated) < strtotime('-5 minutes')) {
            return self::calculate_credit_status($da_id, $tenant_id);
        }
        
        return (array)$status;
    }
}
