<?php
/**
 * SystemForce ERP - Margin Analytics Engine
 * 
 * Phase 3 Intelligence Layer: Margin analytics by DA and Region
 * 
 * Calculates:
 * - Gross margin per DA
 * - Margin by SKU per DA
 * - Regional margin aggregations
 * - Margin trends over time
 * - DA margin rankings
 * - Contribution margin analysis
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Margin_Analytics {
    
    // Margin calculation methods
    const METHOD_FIFO = 'FIFO';
    const METHOD_WEIGHTED_AVG = 'WEIGHTED_AVERAGE';
    const METHOD_STANDARD = 'STANDARD_COST';
    
    // Period types
    const PERIOD_DAILY = 'DAILY';
    const PERIOD_WEEKLY = 'WEEKLY';
    const PERIOD_MONTHLY = 'MONTHLY';
    const PERIOD_QUARTERLY = 'QUARTERLY';
    
    // Default cost method
    const DEFAULT_COST_METHOD = 'WEIGHTED_AVERAGE';
    
    /**
     * Create margin analytics tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        // DA margin snapshots (daily/weekly/monthly aggregations)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_margin_snapshots (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            period_type ENUM('DAILY', 'WEEKLY', 'MONTHLY', 'QUARTERLY') DEFAULT 'DAILY',
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            
            -- Revenue metrics
            gross_revenue DECIMAL(14,2) DEFAULT 0,
            net_revenue DECIMAL(14,2) DEFAULT 0,
            discounts_given DECIMAL(14,2) DEFAULT 0,
            returns_value DECIMAL(14,2) DEFAULT 0,
            
            -- Cost metrics
            cost_of_goods_sold DECIMAL(14,2) DEFAULT 0,
            cost_method VARCHAR(20) DEFAULT 'WEIGHTED_AVERAGE',
            
            -- Margin metrics
            gross_profit DECIMAL(14,2) DEFAULT 0,
            gross_margin_percent DECIMAL(6,4) DEFAULT 0,
            
            -- Operating costs (allocated to DA)
            delivery_cost DECIMAL(14,2) DEFAULT 0,
            commission_cost DECIMAL(14,2) DEFAULT 0,
            other_costs DECIMAL(14,2) DEFAULT 0,
            
            -- Contribution margin
            contribution_margin DECIMAL(14,2) DEFAULT 0,
            contribution_margin_percent DECIMAL(6,4) DEFAULT 0,
            
            -- Volume metrics
            orders_count INT DEFAULT 0,
            units_sold INT DEFAULT 0,
            avg_order_value DECIMAL(12,2) DEFAULT 0,
            avg_unit_margin DECIMAL(12,2) DEFAULT 0,
            
            -- Comparison
            margin_vs_avg DECIMAL(6,4) DEFAULT 0,
            margin_rank INT DEFAULT 0,
            
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            UNIQUE KEY idx_da_period (tenant_id, da_id, period_type, period_start),
            KEY idx_period (tenant_id, period_type, period_start),
            KEY idx_margin_rank (tenant_id, period_type, margin_rank)
        ) $charset;";
        $wpdb->query($sql);
        
        // SKU margin by DA (which SKUs are most profitable for each DA)
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_da_sku_margins (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            da_id BIGINT UNSIGNED NOT NULL,
            sku_id BIGINT UNSIGNED NOT NULL,
            period_type ENUM('DAILY', 'WEEKLY', 'MONTHLY') DEFAULT 'MONTHLY',
            period_start DATE NOT NULL,
            
            -- Revenue
            revenue DECIMAL(14,2) DEFAULT 0,
            units_sold INT DEFAULT 0,
            avg_selling_price DECIMAL(12,2) DEFAULT 0,
            
            -- Cost
            total_cost DECIMAL(14,2) DEFAULT 0,
            avg_unit_cost DECIMAL(12,2) DEFAULT 0,
            
            -- Margin
            gross_profit DECIMAL(14,2) DEFAULT 0,
            margin_percent DECIMAL(6,4) DEFAULT 0,
            margin_per_unit DECIMAL(12,2) DEFAULT 0,
            
            -- Ranking
            revenue_rank INT DEFAULT 0,
            margin_rank INT DEFAULT 0,
            volume_rank INT DEFAULT 0,
            
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY idx_da_sku_period (tenant_id, da_id, sku_id, period_type, period_start),
            KEY idx_sku_margin (tenant_id, sku_id, margin_percent)
        ) $charset;";
        $wpdb->query($sql);
        
        // Regional margin aggregations
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_regional_margins (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            region_code VARCHAR(50) NOT NULL,
            region_name VARCHAR(100) DEFAULT NULL,
            period_type ENUM('DAILY', 'WEEKLY', 'MONTHLY', 'QUARTERLY') DEFAULT 'MONTHLY',
            period_start DATE NOT NULL,
            
            -- Aggregated metrics
            das_count INT DEFAULT 0,
            gross_revenue DECIMAL(14,2) DEFAULT 0,
            cost_of_goods_sold DECIMAL(14,2) DEFAULT 0,
            gross_profit DECIMAL(14,2) DEFAULT 0,
            gross_margin_percent DECIMAL(6,4) DEFAULT 0,
            
            -- Contribution
            total_operating_costs DECIMAL(14,2) DEFAULT 0,
            contribution_margin DECIMAL(14,2) DEFAULT 0,
            contribution_margin_percent DECIMAL(6,4) DEFAULT 0,
            
            -- Volume
            orders_count INT DEFAULT 0,
            units_sold INT DEFAULT 0,
            
            -- Performance
            avg_da_margin DECIMAL(6,4) DEFAULT 0,
            best_da_id BIGINT UNSIGNED DEFAULT NULL,
            worst_da_id BIGINT UNSIGNED DEFAULT NULL,
            margin_variance DECIMAL(6,4) DEFAULT 0,
            
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY idx_region_period (tenant_id, region_code, period_type, period_start),
            KEY idx_period (tenant_id, period_type, period_start)
        ) $charset;";
        $wpdb->query($sql);
        
        // Margin alerts and anomalies
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_margin_alerts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            alert_type ENUM('LOW_MARGIN', 'NEGATIVE_MARGIN', 'MARGIN_DROP', 'MARGIN_ANOMALY', 'BELOW_THRESHOLD') NOT NULL,
            entity_type ENUM('DA', 'SKU', 'REGION', 'ORDER') NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            entity_name VARCHAR(200) DEFAULT NULL,
            
            -- Alert details
            current_margin DECIMAL(6,4) DEFAULT 0,
            threshold_margin DECIMAL(6,4) DEFAULT 0,
            previous_margin DECIMAL(6,4) DEFAULT NULL,
            margin_change DECIMAL(6,4) DEFAULT NULL,
            
            -- Context
            period_start DATE DEFAULT NULL,
            period_end DATE DEFAULT NULL,
            revenue_amount DECIMAL(14,2) DEFAULT 0,
            
            -- Status
            severity ENUM('INFO', 'WARNING', 'CRITICAL') DEFAULT 'WARNING',
            status ENUM('NEW', 'ACKNOWLEDGED', 'RESOLVED', 'IGNORED') DEFAULT 'NEW',
            acknowledged_by BIGINT UNSIGNED DEFAULT NULL,
            acknowledged_at TIMESTAMP NULL,
            notes TEXT DEFAULT NULL,
            
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            KEY idx_tenant_status (tenant_id, status, severity),
            KEY idx_entity (tenant_id, entity_type, entity_id)
        ) $charset;";
        $wpdb->query($sql);
        
        // Margin thresholds configuration
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_margin_thresholds (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            entity_type ENUM('GLOBAL', 'DA', 'SKU', 'REGION', 'CATEGORY') NOT NULL,
            entity_id BIGINT UNSIGNED DEFAULT NULL,
            
            min_gross_margin DECIMAL(6,4) DEFAULT 0.15,
            target_gross_margin DECIMAL(6,4) DEFAULT 0.30,
            min_contribution_margin DECIMAL(6,4) DEFAULT 0.10,
            
            alert_on_below_min TINYINT(1) DEFAULT 1,
            alert_on_negative TINYINT(1) DEFAULT 1,
            alert_on_drop_percent DECIMAL(6,4) DEFAULT 0.10,
            
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY idx_entity (tenant_id, entity_type, entity_id)
        ) $charset;";
        $wpdb->query($sql);
    }
    
    // =========================================================================
    // MARGIN CALCULATION CORE
    // =========================================================================
    
    /**
     * Calculate margin for a single order
     */
    public static function calculate_order_margin($order_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get order with SKU lines
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT o.*, da.id as da_id, da.hub_code as region_code
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_delivery_agents da ON o.delivery_agent_id = da.id
             WHERE o.id = %d AND o.tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return null;
        }
        
        // Get SKU lines with costs
        $sku_lines = $wpdb->get_results($wpdb->prepare(
            "SELECT osl.*, s.cost_price, s.selling_price, s.name as sku_name
             FROM {$wpdb->prefix}sf_order_sku_lines osl
             JOIN {$wpdb->prefix}sf_skus s ON osl.sku_id = s.id
             WHERE osl.order_id = %d AND osl.tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        $total_revenue = 0;
        $total_cost = 0;
        $total_qty = 0;
        $line_margins = [];
        
        foreach ($sku_lines as $line) {
            $line_revenue = $line->unit_price * $line->qty;
            $line_cost = ($line->unit_cost ?: $line->cost_price) * $line->qty;
            $line_profit = $line_revenue - $line_cost;
            $line_margin = $line_revenue > 0 ? $line_profit / $line_revenue : 0;
            
            $total_revenue += $line_revenue;
            $total_cost += $line_cost;
            $total_qty += $line->qty;
            
            $line_margins[] = [
                'sku_id' => $line->sku_id,
                'sku_name' => $line->sku_name,
                'qty' => $line->qty,
                'revenue' => $line_revenue,
                'cost' => $line_cost,
                'profit' => $line_profit,
                'margin_percent' => round($line_margin * 100, 2),
            ];
        }
        
        $gross_profit = $total_revenue - $total_cost;
        $gross_margin = $total_revenue > 0 ? $gross_profit / $total_revenue : 0;
        
        return [
            'order_id' => $order_id,
            'da_id' => $order->da_id,
            'region_code' => $order->region_code,
            'gross_revenue' => $total_revenue,
            'cost_of_goods_sold' => $total_cost,
            'gross_profit' => $gross_profit,
            'gross_margin_percent' => round($gross_margin * 100, 2),
            'units_sold' => $total_qty,
            'avg_unit_margin' => $total_qty > 0 ? $gross_profit / $total_qty : 0,
            'line_margins' => $line_margins,
        ];
    }
    
    /**
     * Calculate DA margin for a period
     */
    public static function calculate_da_margin($da_id, $start_date, $end_date, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get all confirmed orders for this DA in the period
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id, o.total_amount, o.discount_amount, o.created_at
             FROM {$wpdb->prefix}sf_orders o
             WHERE o.tenant_id = %d 
             AND o.delivery_agent_id = %d
             AND o.payment_status = 'paid'
             AND o.inventory_state = 'DEDUCTED'
             AND DATE(o.created_at) BETWEEN %s AND %s",
            $tenant_id, $da_id, $start_date, $end_date
        ));
        
        $total_revenue = 0;
        $total_cost = 0;
        $total_discounts = 0;
        $total_units = 0;
        $orders_count = count($orders);
        
        foreach ($orders as $order) {
            $margin = self::calculate_order_margin($order->id, $tenant_id);
            if ($margin) {
                $total_revenue += $margin['gross_revenue'];
                $total_cost += $margin['cost_of_goods_sold'];
                $total_units += $margin['units_sold'];
            }
            $total_discounts += $order->discount_amount ?? 0;
        }
        
        // Get returns value
        $returns = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(iml.qty * s.selling_price), 0)
             FROM {$wpdb->prefix}sf_inventory_movements im
             JOIN {$wpdb->prefix}sf_inventory_movement_lines iml ON im.id = iml.movement_id
             JOIN {$wpdb->prefix}sf_warehouses w ON im.from_warehouse_id = w.id
             JOIN {$wpdb->prefix}sf_skus s ON iml.sku_id = s.id
             WHERE im.tenant_id = %d
             AND w.da_id = %d
             AND im.movement_type = 'DA_TO_CENTRAL_RETURN'
             AND DATE(im.created_at) BETWEEN %s AND %s",
            $tenant_id, $da_id, $start_date, $end_date
        ));
        
        // Get delivery costs (if tracked)
        $delivery_costs = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(delivery_fee), 0)
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND delivery_agent_id = %d
             AND DATE(created_at) BETWEEN %s AND %s",
            $tenant_id, $da_id, $start_date, $end_date
        )) ?: 0;
        
        // Get commission (if applicable)
        $commission = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(commission_amount), 0)
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND delivery_agent_id = %d
             AND DATE(created_at) BETWEEN %s AND %s",
            $tenant_id, $da_id, $start_date, $end_date
        )) ?: 0;
        
        $net_revenue = $total_revenue - $total_discounts - ($returns ?: 0);
        $gross_profit = $net_revenue - $total_cost;
        $gross_margin = $net_revenue > 0 ? $gross_profit / $net_revenue : 0;
        
        $operating_costs = $delivery_costs + $commission;
        $contribution_margin = $gross_profit - $operating_costs;
        $contribution_margin_pct = $net_revenue > 0 ? $contribution_margin / $net_revenue : 0;
        
        return [
            'da_id' => $da_id,
            'period_start' => $start_date,
            'period_end' => $end_date,
            'gross_revenue' => $total_revenue,
            'discounts_given' => $total_discounts,
            'returns_value' => $returns ?: 0,
            'net_revenue' => $net_revenue,
            'cost_of_goods_sold' => $total_cost,
            'gross_profit' => $gross_profit,
            'gross_margin_percent' => round($gross_margin * 100, 2),
            'delivery_cost' => $delivery_costs,
            'commission_cost' => $commission,
            'other_costs' => 0,
            'contribution_margin' => $contribution_margin,
            'contribution_margin_percent' => round($contribution_margin_pct * 100, 2),
            'orders_count' => $orders_count,
            'units_sold' => $total_units,
            'avg_order_value' => $orders_count > 0 ? $net_revenue / $orders_count : 0,
            'avg_unit_margin' => $total_units > 0 ? $gross_profit / $total_units : 0,
        ];
    }
    
    /**
     * Calculate SKU margins by DA
     */
    public static function calculate_da_sku_margins($da_id, $start_date, $end_date, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Aggregate by SKU
        $sku_data = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                osl.sku_id,
                s.code as sku_code,
                s.name as sku_name,
                SUM(osl.qty) as units_sold,
                SUM(osl.unit_price * osl.qty) as revenue,
                AVG(osl.unit_price) as avg_selling_price,
                SUM(COALESCE(osl.unit_cost, s.cost_price) * osl.qty) as total_cost,
                AVG(COALESCE(osl.unit_cost, s.cost_price)) as avg_unit_cost
             FROM {$wpdb->prefix}sf_order_sku_lines osl
             JOIN {$wpdb->prefix}sf_orders o ON osl.order_id = o.id
             JOIN {$wpdb->prefix}sf_skus s ON osl.sku_id = s.id
             WHERE osl.tenant_id = %d
             AND o.delivery_agent_id = %d
             AND o.payment_status = 'paid'
             AND DATE(o.created_at) BETWEEN %s AND %s
             GROUP BY osl.sku_id, s.code, s.name
             ORDER BY revenue DESC",
            $tenant_id, $da_id, $start_date, $end_date
        ));
        
        $results = [];
        foreach ($sku_data as $sku) {
            $gross_profit = $sku->revenue - $sku->total_cost;
            $margin_percent = $sku->revenue > 0 ? $gross_profit / $sku->revenue : 0;
            $margin_per_unit = $sku->units_sold > 0 ? $gross_profit / $sku->units_sold : 0;
            
            $results[] = [
                'sku_id' => $sku->sku_id,
                'sku_code' => $sku->sku_code,
                'sku_name' => $sku->sku_name,
                'units_sold' => (int)$sku->units_sold,
                'revenue' => (float)$sku->revenue,
                'avg_selling_price' => (float)$sku->avg_selling_price,
                'total_cost' => (float)$sku->total_cost,
                'avg_unit_cost' => (float)$sku->avg_unit_cost,
                'gross_profit' => $gross_profit,
                'margin_percent' => round($margin_percent * 100, 2),
                'margin_per_unit' => round($margin_per_unit, 2),
            ];
        }
        
        // Add rankings
        $by_revenue = $results;
        $by_margin = $results;
        $by_volume = $results;
        
        usort($by_revenue, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        usort($by_margin, fn($a, $b) => $b['margin_percent'] <=> $a['margin_percent']);
        usort($by_volume, fn($a, $b) => $b['units_sold'] <=> $a['units_sold']);
        
        foreach ($results as &$r) {
            $r['revenue_rank'] = array_search($r['sku_id'], array_column($by_revenue, 'sku_id')) + 1;
            $r['margin_rank'] = array_search($r['sku_id'], array_column($by_margin, 'sku_id')) + 1;
            $r['volume_rank'] = array_search($r['sku_id'], array_column($by_volume, 'sku_id')) + 1;
        }
        
        return $results;
    }
    
    /**
     * Calculate regional margin
     */
    public static function calculate_regional_margin($region_code, $start_date, $end_date, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get all DAs in this region
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT id, name FROM {$wpdb->prefix}sf_delivery_agents
             WHERE tenant_id = %d AND hub_code = %s AND status = 'active'",
            $tenant_id, $region_code
        ));
        
        $total_revenue = 0;
        $total_cost = 0;
        $total_operating = 0;
        $total_orders = 0;
        $total_units = 0;
        $da_margins = [];
        $best_margin = -999;
        $worst_margin = 999;
        $best_da_id = null;
        $worst_da_id = null;
        
        foreach ($das as $da) {
            $margin = self::calculate_da_margin($da->id, $start_date, $end_date, $tenant_id);
            
            $total_revenue += $margin['net_revenue'];
            $total_cost += $margin['cost_of_goods_sold'];
            $total_operating += $margin['delivery_cost'] + $margin['commission_cost'];
            $total_orders += $margin['orders_count'];
            $total_units += $margin['units_sold'];
            
            $da_margins[] = $margin['gross_margin_percent'];
            
            if ($margin['gross_margin_percent'] > $best_margin) {
                $best_margin = $margin['gross_margin_percent'];
                $best_da_id = $da->id;
            }
            if ($margin['gross_margin_percent'] < $worst_margin) {
                $worst_margin = $margin['gross_margin_percent'];
                $worst_da_id = $da->id;
            }
        }
        
        $gross_profit = $total_revenue - $total_cost;
        $gross_margin = $total_revenue > 0 ? $gross_profit / $total_revenue : 0;
        $contribution_margin = $gross_profit - $total_operating;
        $contribution_margin_pct = $total_revenue > 0 ? $contribution_margin / $total_revenue : 0;
        
        $avg_da_margin = count($da_margins) > 0 ? array_sum($da_margins) / count($da_margins) : 0;
        $margin_variance = count($da_margins) > 1 ? self::calculate_variance($da_margins) : 0;
        
        return [
            'region_code' => $region_code,
            'period_start' => $start_date,
            'period_end' => $end_date,
            'das_count' => count($das),
            'gross_revenue' => $total_revenue,
            'cost_of_goods_sold' => $total_cost,
            'gross_profit' => $gross_profit,
            'gross_margin_percent' => round($gross_margin * 100, 2),
            'total_operating_costs' => $total_operating,
            'contribution_margin' => $contribution_margin,
            'contribution_margin_percent' => round($contribution_margin_pct * 100, 2),
            'orders_count' => $total_orders,
            'units_sold' => $total_units,
            'avg_da_margin' => round($avg_da_margin, 2),
            'best_da_id' => $best_da_id,
            'worst_da_id' => $worst_da_id,
            'margin_variance' => round($margin_variance, 4),
        ];
    }
    
    // =========================================================================
    // SNAPSHOT GENERATION
    // =========================================================================
    
    /**
     * Generate and store DA margin snapshots
     */
    public static function generate_da_snapshots($period_type = self::PERIOD_DAILY, $date = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $date = $date ?: date('Y-m-d');
        
        // Calculate period boundaries
        list($start_date, $end_date) = self::get_period_boundaries($period_type, $date);
        
        // Get all active DAs
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT da.id, da.name, da.hub_code
             FROM {$wpdb->prefix}sf_delivery_agents da
             JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
             WHERE da.tenant_id = %d AND da.status = 'active'",
            $tenant_id
        ));
        
        $snapshots = [];
        $all_margins = [];
        
        foreach ($das as $da) {
            $margin = self::calculate_da_margin($da->id, $start_date, $end_date, $tenant_id);
            $all_margins[$da->id] = $margin['gross_margin_percent'];
            
            // Store snapshot
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->prefix}sf_da_margin_snapshots
                 (tenant_id, da_id, period_type, period_start, period_end,
                  gross_revenue, net_revenue, discounts_given, returns_value,
                  cost_of_goods_sold, cost_method, gross_profit, gross_margin_percent,
                  delivery_cost, commission_cost, other_costs,
                  contribution_margin, contribution_margin_percent,
                  orders_count, units_sold, avg_order_value, avg_unit_margin)
                 VALUES (%d, %d, %s, %s, %s, %f, %f, %f, %f, %f, %s, %f, %f, %f, %f, %f, %f, %f, %d, %d, %f, %f)
                 ON DUPLICATE KEY UPDATE
                 gross_revenue = VALUES(gross_revenue),
                 net_revenue = VALUES(net_revenue),
                 discounts_given = VALUES(discounts_given),
                 returns_value = VALUES(returns_value),
                 cost_of_goods_sold = VALUES(cost_of_goods_sold),
                 gross_profit = VALUES(gross_profit),
                 gross_margin_percent = VALUES(gross_margin_percent),
                 delivery_cost = VALUES(delivery_cost),
                 commission_cost = VALUES(commission_cost),
                 contribution_margin = VALUES(contribution_margin),
                 contribution_margin_percent = VALUES(contribution_margin_percent),
                 orders_count = VALUES(orders_count),
                 units_sold = VALUES(units_sold),
                 avg_order_value = VALUES(avg_order_value),
                 avg_unit_margin = VALUES(avg_unit_margin),
                 updated_at = NOW()",
                $tenant_id, $da->id, $period_type, $start_date, $end_date,
                $margin['gross_revenue'], $margin['net_revenue'], $margin['discounts_given'], $margin['returns_value'],
                $margin['cost_of_goods_sold'], self::DEFAULT_COST_METHOD, $margin['gross_profit'], $margin['gross_margin_percent'] / 100,
                $margin['delivery_cost'], $margin['commission_cost'], 0,
                $margin['contribution_margin'], $margin['contribution_margin_percent'] / 100,
                $margin['orders_count'], $margin['units_sold'], $margin['avg_order_value'], $margin['avg_unit_margin']
            ));
            
            $snapshots[] = $margin;
        }
        
        // Calculate and update rankings
        arsort($all_margins);
        $rank = 1;
        $avg_margin = count($all_margins) > 0 ? array_sum($all_margins) / count($all_margins) : 0;
        
        foreach ($all_margins as $da_id => $margin) {
            $margin_vs_avg = $avg_margin > 0 ? ($margin - $avg_margin) / $avg_margin : 0;
            
            $wpdb->update(
                $wpdb->prefix . 'sf_da_margin_snapshots',
                [
                    'margin_rank' => $rank,
                    'margin_vs_avg' => $margin_vs_avg,
                ],
                [
                    'tenant_id' => $tenant_id,
                    'da_id' => $da_id,
                    'period_type' => $period_type,
                    'period_start' => $start_date,
                ]
            );
            $rank++;
        }
        
        // Check for alerts
        self::check_margin_alerts($snapshots, $tenant_id);
        
        return [
            'period_type' => $period_type,
            'period_start' => $start_date,
            'period_end' => $end_date,
            'das_processed' => count($das),
            'avg_margin' => round($avg_margin, 2),
        ];
    }
    
    /**
     * Generate regional margin snapshots
     */
    public static function generate_regional_snapshots($period_type = self::PERIOD_MONTHLY, $date = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $date = $date ?: date('Y-m-d');
        
        list($start_date, $end_date) = self::get_period_boundaries($period_type, $date);
        
        // Get distinct regions
        $regions = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT hub_code FROM {$wpdb->prefix}sf_delivery_agents
             WHERE tenant_id = %d AND hub_code IS NOT NULL AND status = 'active'",
            $tenant_id
        ));
        
        foreach ($regions as $region_code) {
            $margin = self::calculate_regional_margin($region_code, $start_date, $end_date, $tenant_id);
            
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->prefix}sf_regional_margins
                 (tenant_id, region_code, period_type, period_start,
                  das_count, gross_revenue, cost_of_goods_sold, gross_profit, gross_margin_percent,
                  total_operating_costs, contribution_margin, contribution_margin_percent,
                  orders_count, units_sold, avg_da_margin, best_da_id, worst_da_id, margin_variance)
                 VALUES (%d, %s, %s, %s, %d, %f, %f, %f, %f, %f, %f, %f, %d, %d, %f, %d, %d, %f)
                 ON DUPLICATE KEY UPDATE
                 das_count = VALUES(das_count),
                 gross_revenue = VALUES(gross_revenue),
                 cost_of_goods_sold = VALUES(cost_of_goods_sold),
                 gross_profit = VALUES(gross_profit),
                 gross_margin_percent = VALUES(gross_margin_percent),
                 total_operating_costs = VALUES(total_operating_costs),
                 contribution_margin = VALUES(contribution_margin),
                 contribution_margin_percent = VALUES(contribution_margin_percent),
                 orders_count = VALUES(orders_count),
                 units_sold = VALUES(units_sold),
                 avg_da_margin = VALUES(avg_da_margin),
                 best_da_id = VALUES(best_da_id),
                 worst_da_id = VALUES(worst_da_id),
                 margin_variance = VALUES(margin_variance)",
                $tenant_id, $region_code, $period_type, $start_date,
                $margin['das_count'], $margin['gross_revenue'], $margin['cost_of_goods_sold'],
                $margin['gross_profit'], $margin['gross_margin_percent'] / 100,
                $margin['total_operating_costs'], $margin['contribution_margin'], $margin['contribution_margin_percent'] / 100,
                $margin['orders_count'], $margin['units_sold'], $margin['avg_da_margin'] / 100,
                $margin['best_da_id'], $margin['worst_da_id'], $margin['margin_variance']
            ));
        }
        
        return [
            'regions_processed' => count($regions),
            'period_type' => $period_type,
            'period_start' => $start_date,
        ];
    }
    
    // =========================================================================
    // RANKINGS & COMPARISONS
    // =========================================================================
    
    /**
     * Get DA margin rankings
     */
    public static function get_da_rankings($period_type = self::PERIOD_MONTHLY, $date = null, $limit = 50, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $date = $date ?: date('Y-m-d');
        
        list($start_date, $end_date) = self::get_period_boundaries($period_type, $date);
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ms.*, da.name as da_name, da.hub_code as region_code
             FROM {$wpdb->prefix}sf_da_margin_snapshots ms
             JOIN {$wpdb->prefix}sf_delivery_agents da ON ms.da_id = da.id
             WHERE ms.tenant_id = %d AND ms.period_type = %s AND ms.period_start = %s
             ORDER BY ms.margin_rank ASC
             LIMIT %d",
            $tenant_id, $period_type, $start_date, $limit
        ));
    }
    
    /**
     * Get margin trend for a DA
     */
    public static function get_da_margin_trend($da_id, $periods = 12, $period_type = self::PERIOD_MONTHLY, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT period_start, period_end, gross_margin_percent, contribution_margin_percent,
                    gross_profit, net_revenue, orders_count, margin_rank
             FROM {$wpdb->prefix}sf_da_margin_snapshots
             WHERE tenant_id = %d AND da_id = %d AND period_type = %s
             ORDER BY period_start DESC
             LIMIT %d",
            $tenant_id, $da_id, $period_type, $periods
        ));
    }
    
    /**
     * Compare DA margins
     */
    public static function compare_da_margins($da_ids, $start_date, $end_date, $tenant_id = null) {
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $comparisons = [];
        foreach ($da_ids as $da_id) {
            $comparisons[$da_id] = self::calculate_da_margin($da_id, $start_date, $end_date, $tenant_id);
        }
        
        // Sort by margin
        uasort($comparisons, fn($a, $b) => $b['gross_margin_percent'] <=> $a['gross_margin_percent']);
        
        return $comparisons;
    }
    
    // =========================================================================
    // ALERTS
    // =========================================================================
    
    /**
     * Check and create margin alerts
     */
    public static function check_margin_alerts($snapshots, $tenant_id) {
        global $wpdb;
        
        // Get global thresholds
        $thresholds = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_margin_thresholds
             WHERE tenant_id = %d AND entity_type = 'GLOBAL' AND is_active = 1",
            $tenant_id
        ));
        
        if (!$thresholds) {
            $thresholds = (object)[
                'min_gross_margin' => 0.15,
                'target_gross_margin' => 0.30,
                'alert_on_below_min' => 1,
                'alert_on_negative' => 1,
                'alert_on_drop_percent' => 0.10,
            ];
        }
        
        foreach ($snapshots as $snapshot) {
            $margin = $snapshot['gross_margin_percent'] / 100;
            
            // Negative margin alert
            if ($thresholds->alert_on_negative && $margin < 0) {
                self::create_alert(
                    'NEGATIVE_MARGIN', 'DA', $snapshot['da_id'],
                    $margin, 0, null, 'CRITICAL',
                    $snapshot['period_start'] ?? null, $snapshot['period_end'] ?? null,
                    $snapshot['net_revenue'], $tenant_id
                );
            }
            // Below minimum alert
            elseif ($thresholds->alert_on_below_min && $margin < $thresholds->min_gross_margin) {
                self::create_alert(
                    'BELOW_THRESHOLD', 'DA', $snapshot['da_id'],
                    $margin, $thresholds->min_gross_margin, null, 'WARNING',
                    $snapshot['period_start'] ?? null, $snapshot['period_end'] ?? null,
                    $snapshot['net_revenue'], $tenant_id
                );
            }
        }
    }
    
    /**
     * Create margin alert
     */
    private static function create_alert($type, $entity_type, $entity_id, $current, $threshold, $previous, $severity, $start, $end, $revenue, $tenant_id) {
        global $wpdb;
        
        // Check if similar alert already exists (not resolved)
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_margin_alerts
             WHERE tenant_id = %d AND alert_type = %s AND entity_type = %s AND entity_id = %d
             AND status IN ('NEW', 'ACKNOWLEDGED')
             AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $tenant_id, $type, $entity_type, $entity_id
        ));
        
        if ($existing) {
            return; // Don't create duplicate
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_margin_alerts', [
            'tenant_id' => $tenant_id,
            'alert_type' => $type,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'current_margin' => $current,
            'threshold_margin' => $threshold,
            'previous_margin' => $previous,
            'margin_change' => $previous ? $current - $previous : null,
            'period_start' => $start,
            'period_end' => $end,
            'revenue_amount' => $revenue,
            'severity' => $severity,
            'status' => 'NEW',
        ]);
    }
    
    /**
     * Get active alerts
     */
    public static function get_active_alerts($entity_type = null, $severity = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $sql = "SELECT * FROM {$wpdb->prefix}sf_margin_alerts
                WHERE tenant_id = %d AND status IN ('NEW', 'ACKNOWLEDGED')";
        $params = [$tenant_id];
        
        if ($entity_type) {
            $sql .= " AND entity_type = %s";
            $params[] = $entity_type;
        }
        
        if ($severity) {
            $sql .= " AND severity = %s";
            $params[] = $severity;
        }
        
        $sql .= " ORDER BY FIELD(severity, 'CRITICAL', 'WARNING', 'INFO'), created_at DESC";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private static function get_period_boundaries($period_type, $date) {
        $timestamp = strtotime($date);
        
        switch ($period_type) {
            case self::PERIOD_DAILY:
                return [date('Y-m-d', $timestamp), date('Y-m-d', $timestamp)];
            
            case self::PERIOD_WEEKLY:
                $start = date('Y-m-d', strtotime('monday this week', $timestamp));
                $end = date('Y-m-d', strtotime('sunday this week', $timestamp));
                return [$start, $end];
            
            case self::PERIOD_MONTHLY:
                $start = date('Y-m-01', $timestamp);
                $end = date('Y-m-t', $timestamp);
                return [$start, $end];
            
            case self::PERIOD_QUARTERLY:
                $quarter = ceil(date('n', $timestamp) / 3);
                $start = date('Y-m-d', mktime(0, 0, 0, ($quarter - 1) * 3 + 1, 1, date('Y', $timestamp)));
                $end = date('Y-m-t', mktime(0, 0, 0, $quarter * 3, 1, date('Y', $timestamp)));
                return [$start, $end];
            
            default:
                return [$date, $date];
        }
    }
    
    private static function calculate_variance($values) {
        $count = count($values);
        if ($count < 2) return 0;
        
        $mean = array_sum($values) / $count;
        $sum_squared_diff = 0;
        
        foreach ($values as $v) {
            $sum_squared_diff += pow($v - $mean, 2);
        }
        
        return $sum_squared_diff / $count;
    }
}
