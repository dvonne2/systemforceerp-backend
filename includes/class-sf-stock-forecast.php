<?php
/**
 * SystemForce ERP - DA Stock Forecasting Engine
 * 
 * Phase 3 Intelligence Layer: Predictive stock needs per DA
 * 
 * Algorithms:
 * - Moving average demand forecasting
 * - Seasonality detection (day-of-week, week-of-month)
 * - DA velocity scoring
 * - Safety stock calculation
 * - Reorder point optimization
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Stock_Forecast {
    
    // Forecast horizons
    const HORIZON_DAILY = 'DAILY';
    const HORIZON_WEEKLY = 'WEEKLY';
    const HORIZON_MONTHLY = 'MONTHLY';
    
    // Forecast methods
    const METHOD_MOVING_AVG = 'MOVING_AVERAGE';
    const METHOD_WEIGHTED_AVG = 'WEIGHTED_MOVING_AVERAGE';
    const METHOD_EXPONENTIAL = 'EXPONENTIAL_SMOOTHING';
    
    // Default parameters
    const DEFAULT_LOOKBACK_DAYS = 30;
    const DEFAULT_SAFETY_FACTOR = 1.5;
    const DEFAULT_SERVICE_LEVEL = 0.95; // 95% service level
    
    /**
     * Create forecast tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        // DA demand history (aggregated daily)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_demand_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            demand_date DATE NOT NULL,
            qty_delivered INT DEFAULT 0,
            qty_returned INT DEFAULT 0,
            net_demand INT DEFAULT 0,
            revenue DECIMAL(14,2) DEFAULT 0,
            day_of_week TINYINT DEFAULT 0,
            week_of_month TINYINT DEFAULT 0,
            is_holiday TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_da_sku_date (tenant_id, da_id, sku_id, demand_date),
            KEY idx_da_date (tenant_id, da_id, demand_date),
            KEY idx_sku_date (tenant_id, sku_id, demand_date)
        ) $charset;";
        $wpdb->query($sql);
        
        // DA stock forecasts
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_stock_forecasts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            forecast_date DATE NOT NULL,
            horizon ENUM('DAILY', 'WEEKLY', 'MONTHLY') DEFAULT 'DAILY',
            method VARCHAR(50) DEFAULT 'MOVING_AVERAGE',
            predicted_demand INT NOT NULL,
            confidence_lower INT DEFAULT 0,
            confidence_upper INT DEFAULT 0,
            confidence_level DECIMAL(4,2) DEFAULT 0.95,
            safety_stock INT DEFAULT 0,
            reorder_point INT DEFAULT 0,
            suggested_order_qty INT DEFAULT 0,
            current_stock INT DEFAULT 0,
            days_of_stock DECIMAL(6,2) DEFAULT 0,
            stockout_risk ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') DEFAULT 'LOW',
            generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_forecast (tenant_id, da_id, sku_id, forecast_date, horizon),
            KEY idx_da_forecast (tenant_id, da_id, forecast_date),
            KEY idx_stockout_risk (tenant_id, stockout_risk)
        ) $charset;";
        $wpdb->query($sql);
        
        // DA velocity metrics (performance scoring)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_velocity_metrics (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED DEFAULT NULL,
            metric_date DATE NOT NULL,
            avg_daily_demand DECIMAL(10,2) DEFAULT 0,
            demand_std_dev DECIMAL(10,2) DEFAULT 0,
            demand_variance DECIMAL(10,2) DEFAULT 0,
            coefficient_of_variation DECIMAL(6,4) DEFAULT 0,
            velocity_score DECIMAL(5,2) DEFAULT 0,
            velocity_tier ENUM('A', 'B', 'C', 'D') DEFAULT 'C',
            trend_direction ENUM('UP', 'DOWN', 'STABLE') DEFAULT 'STABLE',
            trend_strength DECIMAL(5,2) DEFAULT 0,
            seasonality_index DECIMAL(6,4) DEFAULT 1.0,
            lead_time_days INT DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_da_sku_metric (tenant_id, da_id, sku_id, metric_date),
            KEY idx_velocity_tier (tenant_id, velocity_tier)
        ) $charset;";
        $wpdb->query($sql);
        
        // Replenishment suggestions
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_replenishment_suggestions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            suggestion_date DATE NOT NULL,
            current_stock INT DEFAULT 0,
            pending_deliveries INT DEFAULT 0,
            predicted_demand_7d INT DEFAULT 0,
            predicted_demand_14d INT DEFAULT 0,
            safety_stock INT DEFAULT 0,
            reorder_point INT DEFAULT 0,
            suggested_qty INT NOT NULL,
            urgency ENUM('IMMEDIATE', 'SOON', 'SCHEDULED', 'OPTIONAL') DEFAULT 'SCHEDULED',
            estimated_stockout_date DATE DEFAULT NULL,
            days_until_stockout INT DEFAULT NULL,
            auto_approved TINYINT(1) DEFAULT 0,
            status ENUM('PENDING', 'APPROVED', 'REJECTED', 'FULFILLED') DEFAULT 'PENDING',
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at TIMESTAMP NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_suggestion (tenant_id, da_id, sku_id, suggestion_date),
            KEY idx_urgency (tenant_id, urgency, status),
            KEY idx_da_status (tenant_id, da_id, status)
        ) $charset;";
        $wpdb->query($sql);
    }
    
    // =========================================================================
    // DEMAND HISTORY COLLECTION
    // =========================================================================
    
    /**
     * Record daily demand for a DA/SKU (called by cron or after delivery)
     */
    public static function record_daily_demand($da_id, $sku_id, $date = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $date = $date ?: date('Y-m-d');
        
        // Get deliveries for this DA/SKU on this date
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN im.movement_type = 'DELIVERY_TO_CUSTOMER' THEN iml.qty ELSE 0 END), 0) as delivered,
                COALESCE(SUM(CASE WHEN im.movement_type = 'DA_TO_CENTRAL_RETURN' THEN iml.qty ELSE 0 END), 0) as returned,
                COALESCE(SUM(CASE WHEN im.movement_type = 'BANK_CONFIRMED_DEDUCTION' THEN iml.qty * s.selling_price ELSE 0 END), 0) as revenue
             FROM {$wpdb->prefix}sf_inventory_movements im
             JOIN {$wpdb->prefix}sf_inventory_movement_lines iml ON im.id = iml.movement_id
             JOIN {$wpdb->prefix}sf_warehouses w ON im.from_warehouse_id = w.id
             JOIN {$wpdb->prefix}sf_skus s ON iml.sku_id = s.id
             WHERE im.tenant_id = %d 
             AND w.da_id = %d 
             AND iml.sku_id = %d
             AND DATE(im.created_at) = %s",
            $tenant_id, $da_id, $sku_id, $date
        ));
        
        $net_demand = max(0, ($stats->delivered ?? 0) - ($stats->returned ?? 0));
        $day_of_week = date('w', strtotime($date));
        $week_of_month = ceil(date('j', strtotime($date)) / 7);
        
        // Upsert demand record
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_da_demand_history 
             (tenant_id, da_id, sku_id, demand_date, qty_delivered, qty_returned, net_demand, revenue, day_of_week, week_of_month)
             VALUES (%d, %d, %d, %s, %d, %d, %d, %f, %d, %d)
             ON DUPLICATE KEY UPDATE
             qty_delivered = VALUES(qty_delivered),
             qty_returned = VALUES(qty_returned),
             net_demand = VALUES(net_demand),
             revenue = VALUES(revenue)",
            $tenant_id, $da_id, $sku_id, $date,
            $stats->delivered ?? 0, $stats->returned ?? 0, $net_demand, $stats->revenue ?? 0,
            $day_of_week, $week_of_month
        ));
        
        return $net_demand;
    }
    
    /**
     * Batch record all DA/SKU demands for a date
     */
    public static function record_all_demands($date = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $date = $date ?: date('Y-m-d');
        
        // Get all DA/SKU combinations with activity
        $combinations = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT w.da_id, iml.sku_id
             FROM {$wpdb->prefix}sf_inventory_movements im
             JOIN {$wpdb->prefix}sf_inventory_movement_lines iml ON im.id = iml.movement_id
             JOIN {$wpdb->prefix}sf_warehouses w ON (im.from_warehouse_id = w.id OR im.to_warehouse_id = w.id)
             WHERE im.tenant_id = %d AND w.da_id IS NOT NULL AND DATE(im.created_at) = %s",
            $tenant_id, $date
        ));
        
        foreach ($combinations as $combo) {
            self::record_daily_demand($combo->da_id, $combo->sku_id, $date, $tenant_id);
        }
        
        return count($combinations);
    }
    
    // =========================================================================
    // FORECASTING ALGORITHMS
    // =========================================================================
    
    /**
     * Calculate moving average forecast
     */
    public static function forecast_moving_average($da_id, $sku_id, $lookback_days = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $lookback_days = $lookback_days ?: self::DEFAULT_LOOKBACK_DAYS;
        
        // Get historical demand
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT demand_date, net_demand, day_of_week
             FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d AND sku_id = %d
             AND demand_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             ORDER BY demand_date DESC",
            $tenant_id, $da_id, $sku_id, $lookback_days
        ));
        
        if (empty($history)) {
            return [
                'predicted_demand' => 0,
                'confidence_lower' => 0,
                'confidence_upper' => 0,
                'std_dev' => 0,
                'data_points' => 0,
            ];
        }
        
        $demands = array_column($history, 'net_demand');
        $count = count($demands);
        $avg = array_sum($demands) / $count;
        
        // Calculate standard deviation
        $variance = 0;
        foreach ($demands as $d) {
            $variance += pow($d - $avg, 2);
        }
        $std_dev = sqrt($variance / $count);
        
        // Z-score for 95% confidence
        $z = 1.96;
        
        return [
            'predicted_demand' => round($avg),
            'confidence_lower' => max(0, round($avg - $z * $std_dev)),
            'confidence_upper' => round($avg + $z * $std_dev),
            'std_dev' => round($std_dev, 2),
            'data_points' => $count,
        ];
    }
    
    /**
     * Calculate weighted moving average (recent data weighted higher)
     */
    public static function forecast_weighted_moving_average($da_id, $sku_id, $lookback_days = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $lookback_days = $lookback_days ?: self::DEFAULT_LOOKBACK_DAYS;
        
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT demand_date, net_demand
             FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d AND sku_id = %d
             AND demand_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             ORDER BY demand_date DESC",
            $tenant_id, $da_id, $sku_id, $lookback_days
        ));
        
        if (empty($history)) {
            return ['predicted_demand' => 0, 'confidence_lower' => 0, 'confidence_upper' => 0];
        }
        
        // Weight: most recent = highest weight
        $weighted_sum = 0;
        $weight_total = 0;
        $weight = count($history);
        
        foreach ($history as $h) {
            $weighted_sum += $h->net_demand * $weight;
            $weight_total += $weight;
            $weight--;
        }
        
        $weighted_avg = $weighted_sum / $weight_total;
        
        // Simple confidence interval
        $demands = array_column($history, 'net_demand');
        $std_dev = self::calculate_std_dev($demands);
        $z = 1.96;
        
        return [
            'predicted_demand' => round($weighted_avg),
            'confidence_lower' => max(0, round($weighted_avg - $z * $std_dev)),
            'confidence_upper' => round($weighted_avg + $z * $std_dev),
            'std_dev' => round($std_dev, 2),
        ];
    }
    
    /**
     * Calculate exponential smoothing forecast
     */
    public static function forecast_exponential_smoothing($da_id, $sku_id, $alpha = 0.3, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT demand_date, net_demand
             FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d AND sku_id = %d
             ORDER BY demand_date ASC
             LIMIT 90",
            $tenant_id, $da_id, $sku_id
        ));
        
        if (empty($history)) {
            return ['predicted_demand' => 0, 'confidence_lower' => 0, 'confidence_upper' => 0];
        }
        
        // Initialize with first observation
        $forecast = $history[0]->net_demand;
        
        // Apply exponential smoothing
        foreach ($history as $h) {
            $forecast = $alpha * $h->net_demand + (1 - $alpha) * $forecast;
        }
        
        $demands = array_column($history, 'net_demand');
        $std_dev = self::calculate_std_dev($demands);
        $z = 1.96;
        
        return [
            'predicted_demand' => round($forecast),
            'confidence_lower' => max(0, round($forecast - $z * $std_dev)),
            'confidence_upper' => round($forecast + $z * $std_dev),
            'alpha' => $alpha,
        ];
    }
    
    /**
     * Calculate seasonality index (day-of-week adjustment)
     */
    public static function calculate_seasonality($da_id, $sku_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get average demand by day of week
        $dow_avg = $wpdb->get_results($wpdb->prepare(
            "SELECT day_of_week, AVG(net_demand) as avg_demand
             FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d AND sku_id = %d
             AND demand_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
             GROUP BY day_of_week",
            $tenant_id, $da_id, $sku_id
        ));
        
        if (empty($dow_avg)) {
            return array_fill(0, 7, 1.0); // No seasonality
        }
        
        // Calculate overall average
        $total_avg = array_sum(array_column($dow_avg, 'avg_demand')) / count($dow_avg);
        
        if ($total_avg == 0) {
            return array_fill(0, 7, 1.0);
        }
        
        // Calculate seasonality index for each day
        $seasonality = array_fill(0, 7, 1.0);
        foreach ($dow_avg as $d) {
            $seasonality[$d->day_of_week] = $d->avg_demand / $total_avg;
        }
        
        return $seasonality;
    }
    
    // =========================================================================
    // SAFETY STOCK & REORDER POINTS
    // =========================================================================
    
    /**
     * Calculate safety stock using service level approach
     */
    public static function calculate_safety_stock($da_id, $sku_id, $lead_time_days = 1, $service_level = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $service_level = $service_level ?: self::DEFAULT_SERVICE_LEVEL;
        
        // Get demand statistics
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(net_demand) as avg_demand,
                STDDEV(net_demand) as std_demand
             FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d AND sku_id = %d
             AND demand_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
            $tenant_id, $da_id, $sku_id
        ));
        
        if (!$stats || !$stats->avg_demand) {
            return ['safety_stock' => 0, 'reorder_point' => 0];
        }
        
        // Z-score for service level (95% = 1.65, 99% = 2.33)
        $z_scores = [
            0.90 => 1.28,
            0.95 => 1.65,
            0.99 => 2.33,
        ];
        $z = $z_scores[$service_level] ?? 1.65;
        
        // Safety stock = Z × σ × √L (where L = lead time)
        $safety_stock = ceil($z * ($stats->std_demand ?: 1) * sqrt($lead_time_days));
        
        // Reorder point = (Average daily demand × Lead time) + Safety stock
        $reorder_point = ceil($stats->avg_demand * $lead_time_days) + $safety_stock;
        
        return [
            'safety_stock' => $safety_stock,
            'reorder_point' => $reorder_point,
            'avg_daily_demand' => round($stats->avg_demand, 2),
            'demand_std_dev' => round($stats->std_demand ?? 0, 2),
            'lead_time_days' => $lead_time_days,
            'service_level' => $service_level,
        ];
    }
    
    /**
     * Calculate suggested order quantity (Economic Order Quantity simplified)
     */
    public static function calculate_order_qty($da_id, $sku_id, $current_stock, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $safety = self::calculate_safety_stock($da_id, $sku_id, 1, null, $tenant_id);
        
        // Target stock = 7 days demand + safety stock
        $target_days = 7;
        $target_stock = ceil($safety['avg_daily_demand'] * $target_days) + $safety['safety_stock'];
        
        // Order quantity = Target - Current (if below reorder point)
        $suggested_qty = 0;
        if ($current_stock < $safety['reorder_point']) {
            $suggested_qty = max(0, $target_stock - $current_stock);
        }
        
        return [
            'suggested_qty' => $suggested_qty,
            'target_stock' => $target_stock,
            'current_stock' => $current_stock,
            'reorder_point' => $safety['reorder_point'],
            'safety_stock' => $safety['safety_stock'],
            'below_reorder' => $current_stock < $safety['reorder_point'],
        ];
    }
    
    // =========================================================================
    // VELOCITY & RISK SCORING
    // =========================================================================
    
    /**
     * Calculate DA velocity metrics and tier
     */
    public static function calculate_velocity_metrics($da_id, $sku_id = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $where_sku = $sku_id ? $wpdb->prepare(" AND sku_id = %d", $sku_id) : "";
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(net_demand) as avg_demand,
                STDDEV(net_demand) as std_demand,
                VARIANCE(net_demand) as variance,
                SUM(net_demand) as total_demand,
                COUNT(*) as days_active
             FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d $where_sku
             AND demand_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
            $tenant_id, $da_id
        ));
        
        if (!$stats || !$stats->avg_demand) {
            return [
                'velocity_score' => 0,
                'velocity_tier' => 'D',
                'coefficient_of_variation' => 0,
            ];
        }
        
        // Coefficient of variation (lower = more predictable)
        $cv = $stats->avg_demand > 0 ? ($stats->std_demand / $stats->avg_demand) : 0;
        
        // Velocity score (0-100 based on demand volume and predictability)
        $volume_score = min(50, $stats->total_demand / 2); // Max 50 points for volume
        $predictability_score = max(0, 50 - ($cv * 50)); // Max 50 points for predictability
        $velocity_score = $volume_score + $predictability_score;
        
        // Tier assignment (A = top performers, D = lowest)
        $velocity_tier = 'D';
        if ($velocity_score >= 75) $velocity_tier = 'A';
        elseif ($velocity_score >= 50) $velocity_tier = 'B';
        elseif ($velocity_score >= 25) $velocity_tier = 'C';
        
        // Trend detection (simple linear regression)
        $trend = self::detect_trend($da_id, $sku_id, $tenant_id);
        
        return [
            'avg_daily_demand' => round($stats->avg_demand, 2),
            'demand_std_dev' => round($stats->std_demand ?? 0, 2),
            'demand_variance' => round($stats->variance ?? 0, 2),
            'coefficient_of_variation' => round($cv, 4),
            'velocity_score' => round($velocity_score, 2),
            'velocity_tier' => $velocity_tier,
            'trend_direction' => $trend['direction'],
            'trend_strength' => $trend['strength'],
            'days_active' => $stats->days_active,
        ];
    }
    
    /**
     * Detect demand trend (UP, DOWN, STABLE)
     */
    private static function detect_trend($da_id, $sku_id = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $where_sku = $sku_id ? $wpdb->prepare(" AND sku_id = %d", $sku_id) : "";
        
        // Compare last 7 days vs previous 7 days
        $recent = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(net_demand) FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d $where_sku
             AND demand_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
            $tenant_id, $da_id
        ));
        
        $previous = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(net_demand) FROM {$wpdb->prefix}sf_da_demand_history
             WHERE tenant_id = %d AND da_id = %d $where_sku
             AND demand_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
            $tenant_id, $da_id
        ));
        
        if (!$previous || $previous == 0) {
            return ['direction' => 'STABLE', 'strength' => 0];
        }
        
        $change_pct = (($recent - $previous) / $previous) * 100;
        
        $direction = 'STABLE';
        if ($change_pct > 10) $direction = 'UP';
        elseif ($change_pct < -10) $direction = 'DOWN';
        
        return [
            'direction' => $direction,
            'strength' => round(abs($change_pct), 2),
        ];
    }
    
    /**
     * Calculate stockout risk level
     */
    public static function calculate_stockout_risk($da_id, $sku_id, $current_stock, $tenant_id = null) {
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $forecast = self::forecast_moving_average($da_id, $sku_id, 7, $tenant_id);
        $safety = self::calculate_safety_stock($da_id, $sku_id, 1, null, $tenant_id);
        
        if ($forecast['predicted_demand'] == 0) {
            return ['risk' => 'LOW', 'days_of_stock' => 999, 'stockout_date' => null];
        }
        
        $days_of_stock = $current_stock / $forecast['predicted_demand'];
        
        // Risk levels based on days of stock
        $risk = 'LOW';
        if ($days_of_stock < 1) $risk = 'CRITICAL';
        elseif ($days_of_stock < 3) $risk = 'HIGH';
        elseif ($days_of_stock < 7) $risk = 'MEDIUM';
        
        // Estimated stockout date
        $stockout_date = null;
        if ($days_of_stock < 30) {
            $stockout_date = date('Y-m-d', strtotime("+{$days_of_stock} days"));
        }
        
        return [
            'risk' => $risk,
            'days_of_stock' => round($days_of_stock, 1),
            'stockout_date' => $stockout_date,
            'current_stock' => $current_stock,
            'daily_demand' => $forecast['predicted_demand'],
        ];
    }
    
    // =========================================================================
    // REPLENISHMENT SUGGESTIONS
    // =========================================================================
    
    /**
     * Generate replenishment suggestions for a DA
     */
    public static function generate_replenishment_suggestions($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get all SKUs with stock at this DA
        $da_stock = SF_Inventory_Core::get_da_stock($da_id, $tenant_id);
        
        if (is_wp_error($da_stock)) {
            return $da_stock;
        }
        
        $suggestions = [];
        
        // Group by SKU
        $sku_totals = [];
        foreach ($da_stock as $item) {
            if (!isset($sku_totals[$item->sku_id])) {
                $sku_totals[$item->sku_id] = [
                    'sku_id' => $item->sku_id,
                    'sku_code' => $item->sku_code,
                    'sku_name' => $item->sku_name,
                    'total_qty' => 0,
                ];
            }
            // Only count AVAILABLE and BUFFER as usable stock
            if (in_array($item->state, ['AVAILABLE', 'BUFFER'])) {
                $sku_totals[$item->sku_id]['total_qty'] += (int)$item->qty;
            }
        }
        
        foreach ($sku_totals as $sku_id => $sku_data) {
            $current_stock = $sku_data['total_qty'];
            
            // Calculate forecast and order qty
            $forecast_7d = self::forecast_moving_average($da_id, $sku_id, 7, $tenant_id);
            $forecast_14d = self::forecast_moving_average($da_id, $sku_id, 14, $tenant_id);
            $order_calc = self::calculate_order_qty($da_id, $sku_id, $current_stock, $tenant_id);
            $risk = self::calculate_stockout_risk($da_id, $sku_id, $current_stock, $tenant_id);
            
            // Skip if no suggestion needed
            if ($order_calc['suggested_qty'] <= 0) {
                continue;
            }
            
            // Determine urgency
            $urgency = 'SCHEDULED';
            if ($risk['risk'] === 'CRITICAL') $urgency = 'IMMEDIATE';
            elseif ($risk['risk'] === 'HIGH') $urgency = 'SOON';
            elseif ($order_calc['suggested_qty'] < 5) $urgency = 'OPTIONAL';
            
            $suggestion = [
                'da_id' => $da_id,
                'sku_id' => $sku_id,
                'sku_code' => $sku_data['sku_code'],
                'sku_name' => $sku_data['sku_name'],
                'current_stock' => $current_stock,
                'predicted_demand_7d' => $forecast_7d['predicted_demand'] * 7,
                'predicted_demand_14d' => $forecast_14d['predicted_demand'] * 14,
                'safety_stock' => $order_calc['safety_stock'],
                'reorder_point' => $order_calc['reorder_point'],
                'suggested_qty' => $order_calc['suggested_qty'],
                'urgency' => $urgency,
                'stockout_risk' => $risk['risk'],
                'days_until_stockout' => $risk['days_of_stock'],
                'estimated_stockout_date' => $risk['stockout_date'],
            ];
            
            // Save suggestion to database
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->prefix}sf_replenishment_suggestions 
                 (tenant_id, da_id, sku_id, suggestion_date, current_stock, predicted_demand_7d, predicted_demand_14d,
                  safety_stock, reorder_point, suggested_qty, urgency, estimated_stockout_date, days_until_stockout)
                 VALUES (%d, %d, %d, CURDATE(), %d, %d, %d, %d, %d, %d, %s, %s, %d)
                 ON DUPLICATE KEY UPDATE
                 current_stock = VALUES(current_stock),
                 predicted_demand_7d = VALUES(predicted_demand_7d),
                 predicted_demand_14d = VALUES(predicted_demand_14d),
                 suggested_qty = VALUES(suggested_qty),
                 urgency = VALUES(urgency),
                 days_until_stockout = VALUES(days_until_stockout)",
                $tenant_id, $da_id, $sku_id, $current_stock,
                $suggestion['predicted_demand_7d'], $suggestion['predicted_demand_14d'],
                $suggestion['safety_stock'], $suggestion['reorder_point'], $suggestion['suggested_qty'],
                $urgency, $risk['stockout_date'], round($risk['days_of_stock'])
            ));
            
            $suggestions[] = $suggestion;
        }
        
        // Sort by urgency
        usort($suggestions, function($a, $b) {
            $urgency_order = ['IMMEDIATE' => 0, 'SOON' => 1, 'SCHEDULED' => 2, 'OPTIONAL' => 3];
            return ($urgency_order[$a['urgency']] ?? 9) - ($urgency_order[$b['urgency']] ?? 9);
        });
        
        return $suggestions;
    }
    
    /**
     * Get pending replenishment suggestions
     */
    public static function get_pending_suggestions($da_id = null, $urgency = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $sql = "SELECT rs.*, s.code as sku_code, s.name as sku_name, da.name as da_name
                FROM {$wpdb->prefix}sf_replenishment_suggestions rs
                JOIN {$wpdb->prefix}sf_skus s ON rs.sku_id = s.id
                JOIN {$wpdb->prefix}sf_delivery_agents da ON rs.da_id = da.id
                WHERE rs.tenant_id = %d AND rs.status = 'PENDING'";
        $params = [$tenant_id];
        
        if ($da_id) {
            $sql .= " AND rs.da_id = %d";
            $params[] = $da_id;
        }
        
        if ($urgency) {
            $sql .= " AND rs.urgency = %s";
            $params[] = $urgency;
        }
        
        $sql .= " ORDER BY FIELD(rs.urgency, 'IMMEDIATE', 'SOON', 'SCHEDULED', 'OPTIONAL'), rs.days_until_stockout ASC";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    // =========================================================================
    // MASTER FORECAST GENERATION
    // =========================================================================
    
    /**
     * Generate forecasts for all DA/SKU combinations
     */
    public static function generate_all_forecasts($horizon = self::HORIZON_DAILY, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get all DA/SKU combinations with history
        $combinations = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT da_id, sku_id FROM {$wpdb->prefix}sf_da_demand_history WHERE tenant_id = %d",
            $tenant_id
        ));
        
        $forecasts = [];
        
        foreach ($combinations as $combo) {
            $forecast = self::generate_forecast($combo->da_id, $combo->sku_id, $horizon, $tenant_id);
            if ($forecast) {
                $forecasts[] = $forecast;
            }
        }
        
        return [
            'generated' => count($forecasts),
            'horizon' => $horizon,
            'timestamp' => current_time('mysql'),
        ];
    }
    
    /**
     * Generate and store forecast for a DA/SKU
     */
    public static function generate_forecast($da_id, $sku_id, $horizon = self::HORIZON_DAILY, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get current stock
        $current = SF_Inventory_Core::get_balance($da_id, $sku_id, null, $tenant_id);
        $current_stock = 0;
        foreach ($current as $bal) {
            if (in_array($bal->state, ['AVAILABLE', 'BUFFER'])) {
                $current_stock += (int)$bal->qty;
            }
        }
        
        // Calculate forecast
        $forecast = self::forecast_weighted_moving_average($da_id, $sku_id, 30, $tenant_id);
        $safety = self::calculate_safety_stock($da_id, $sku_id, 1, null, $tenant_id);
        $order = self::calculate_order_qty($da_id, $sku_id, $current_stock, $tenant_id);
        $risk = self::calculate_stockout_risk($da_id, $sku_id, $current_stock, $tenant_id);
        
        // Store forecast
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_da_stock_forecasts 
             (tenant_id, da_id, sku_id, forecast_date, horizon, method, predicted_demand,
              confidence_lower, confidence_upper, safety_stock, reorder_point, suggested_order_qty,
              current_stock, days_of_stock, stockout_risk)
             VALUES (%d, %d, %d, CURDATE(), %s, %s, %d, %d, %d, %d, %d, %d, %d, %f, %s)
             ON DUPLICATE KEY UPDATE
             predicted_demand = VALUES(predicted_demand),
             confidence_lower = VALUES(confidence_lower),
             confidence_upper = VALUES(confidence_upper),
             safety_stock = VALUES(safety_stock),
             reorder_point = VALUES(reorder_point),
             suggested_order_qty = VALUES(suggested_order_qty),
             current_stock = VALUES(current_stock),
             days_of_stock = VALUES(days_of_stock),
             stockout_risk = VALUES(stockout_risk),
             generated_at = NOW()",
            $tenant_id, $da_id, $sku_id, date('Y-m-d'), $horizon, self::METHOD_WEIGHTED_AVG,
            $forecast['predicted_demand'], $forecast['confidence_lower'], $forecast['confidence_upper'],
            $safety['safety_stock'], $safety['reorder_point'], $order['suggested_qty'],
            $current_stock, $risk['days_of_stock'], $risk['risk']
        ));
        
        return [
            'da_id' => $da_id,
            'sku_id' => $sku_id,
            'predicted_demand' => $forecast['predicted_demand'],
            'safety_stock' => $safety['safety_stock'],
            'reorder_point' => $safety['reorder_point'],
            'suggested_qty' => $order['suggested_qty'],
            'stockout_risk' => $risk['risk'],
            'days_of_stock' => $risk['days_of_stock'],
        ];
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private static function calculate_std_dev($values) {
        $count = count($values);
        if ($count < 2) return 0;
        
        $avg = array_sum($values) / $count;
        $variance = 0;
        foreach ($values as $v) {
            $variance += pow($v - $avg, 2);
        }
        return sqrt($variance / $count);
    }
}
