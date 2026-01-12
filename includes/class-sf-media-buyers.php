<?php
/**
 * SystemForce ERP - Media Buyers Module
 * Complete media buyer management with compensation calculation
 * 
 * Based on Vitalvida Media Buyer Offer Letter
 * 
 * Compensation Structure:
 * - Base Salary: ₦520,000/month for 2,600 orders (₦200/order)
 * - Min Orders: 100/day to qualify
 * - Target Orders: 300/day for full package
 * - Performance Bonus: ₦200 per order above 100/day
 * - Daily Allowances: ₦10,000 at 300 orders (prorated 100-300)
 * - Max CPC: ₦5,000 (excess deducted from salary)
 * - Starting Ad Budget: ₦16,000/day
 * - Payment: Bi-weekly (15th and last day)
 * 
 * @package SystemForce_ERP
 * @subpackage Media_Buyers
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Media_Buyers {

    // =========================================================================
    // COMPENSATION CONSTANTS (Based on Vitalvida Offer Letter)
    // =========================================================================
    
    const BASE_SALARY_MONTHLY = 520000.00;      // ₦520,000/month
    const MONTHLY_ORDER_TARGET = 2600;          // 2,600 orders/month
    const DAILY_ORDER_MINIMUM = 100;            // 100 orders/day minimum
    const DAILY_ORDER_TARGET = 300;             // 300 orders/day target
    const WORK_DAYS_PER_MONTH = 26;             // Mon-Sat
    const RATE_PER_ORDER = 200.00;              // ₦200 per order
    const BONUS_PER_EXTRA_ORDER = 200.00;       // ₦200 per order above 100
    const DAILY_ALLOWANCES_AT_TARGET = 10000.00; // ₦10,000 at 300 orders
    const MAX_CPC = 5000.00;                    // ₦5,000 max cost per conversion
    const STARTING_AD_BUDGET = 16000.00;        // ₦16,000/day ($10)
    
    // Annual Bonuses
    const JOINING_BONUS = 50000.00;             // Hit 300/day in first 30 days
    const TRAINING_BONUS = 50000.00;            // Certifications + attendance
    const THIRTEENTH_MONTH_BONUS = 500000.00;   // Hit target 6+ times/year
    const LOYALTY_BONUS = 100000.00;            // Hit target 6+ times in first 6 months
    const REFERRAL_BONUS_BASE = 50000.00;       // Referred hire stays 6 months
    const REFERRAL_BONUS_PERFORMANCE = 20000.00; // Referred hire hits 300/day

    /**
     * Get tenant ID
     */
    private static function get_tenant_id() {
        return get_current_tenant_id();
    }

    // =========================================================================
    // MEDIA BUYER CRUD OPERATIONS
    // =========================================================================

    /**
     * Create a new media buyer
     */
    public static function create_media_buyer($data) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        // Generate unique UTM code
        $utm_code = isset($data['utm_code']) ? $data['utm_code'] : self::generate_utm_code($data['full_name']);
        
        // Check UTM uniqueness
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyers 
             WHERE tenant_id = %d AND utm_code = %s",
            $tenant_id, $utm_code
        ));
        
        if ($exists) {
            return new WP_Error('duplicate_utm', __('UTM code already exists', 'systemforce-erp'));
        }
        
        $insert_data = [
            'tenant_id' => $tenant_id,
            'user_id' => $data['user_id'] ?? null,
            'full_name' => sanitize_text_field($data['full_name']),
            'email' => sanitize_email($data['email']),
            'phone' => sanitize_text_field($data['phone'] ?? ''),
            'employee_id' => $data['employee_id'] ?? null,
            'status' => 'PENDING',
            'start_date' => $data['start_date'] ?? current_time('Y-m-d'),
            'utm_code' => $utm_code,
            'landing_page_slug' => $data['landing_page_slug'] ?? null,
            'tracking_method' => $data['tracking_method'] ?? 'UTM',
            'daily_ad_budget' => self::STARTING_AD_BUDGET,
            'current_ad_budget' => self::STARTING_AD_BUDGET,
            'base_salary_monthly' => $data['base_salary_monthly'] ?? self::BASE_SALARY_MONTHLY,
            'min_orders_daily' => $data['min_orders_daily'] ?? self::DAILY_ORDER_MINIMUM,
            'target_orders_daily' => $data['target_orders_daily'] ?? self::DAILY_ORDER_TARGET,
            'max_cpc' => $data['max_cpc'] ?? self::MAX_CPC,
            'bonus_per_extra_order' => $data['bonus_per_extra_order'] ?? self::BONUS_PER_EXTRA_ORDER,
            'bank_name' => $data['bank_name'] ?? null,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'bank_account_name' => $data['bank_account_name'] ?? null,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert($wpdb->prefix . 'sf_media_buyers', $insert_data);
        
        if ($wpdb->insert_id) {
            do_action('sf_media_buyer_created', $wpdb->insert_id, $insert_data, $tenant_id);
            return $wpdb->insert_id;
        }
        
        return new WP_Error('db_error', __('Failed to create media buyer', 'systemforce-erp'));
    }

    /**
     * Generate unique UTM code from name
     */
    private static function generate_utm_code($name) {
        $base = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name));
        $base = substr($base, 0, 10);
        return $base . '_' . substr(uniqid(), -4);
    }

    /**
     * Get media buyer by ID
     */
    public static function get_media_buyer($id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyers 
             WHERE id = %d AND tenant_id = %d",
            $id, $tenant_id
        ), ARRAY_A);
    }

    /**
     * Get media buyer by UTM code
     */
    public static function get_by_utm_code($utm_code) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyers 
             WHERE utm_code = %s AND tenant_id = %d",
            $utm_code, $tenant_id
        ), ARRAY_A);
    }

    /**
     * List all media buyers
     */
    public static function list_media_buyers($args = []) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $defaults = [
            'status' => null,
            'page' => 1,
            'per_page' => 20,
            'orderby' => 'created_at',
            'order' => 'DESC'
        ];
        $args = wp_parse_args($args, $defaults);
        
        $where = ["tenant_id = %d"];
        $params = [$tenant_id];
        
        if ($args['status']) {
            $where[] = "status = %s";
            $params[] = $args['status'];
        }
        
        $where_sql = implode(' AND ', $where);
        $offset = ($args['page'] - 1) * $args['per_page'];
        
        $sql = $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyers 
             WHERE {$where_sql}
             ORDER BY {$args['orderby']} {$args['order']}
             LIMIT %d OFFSET %d",
            array_merge($params, [$args['per_page'], $offset])
        );
        
        $results = $wpdb->get_results($sql, ARRAY_A);
        
        $count_sql = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_media_buyers WHERE {$where_sql}",
            $params
        );
        $total = $wpdb->get_var($count_sql);
        
        return [
            'data' => $results,
            'total' => (int)$total,
            'page' => $args['page'],
            'per_page' => $args['per_page'],
            'total_pages' => ceil($total / $args['per_page'])
        ];
    }

    /**
     * Update media buyer
     */
    public static function update_media_buyer($id, $data) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $allowed = [
            'full_name', 'email', 'phone', 'status', 'end_date', 'termination_reason',
            'landing_page_slug', 'tracking_method', 'ad_account_access',
            'daily_ad_budget', 'current_ad_budget', 'base_salary_monthly',
            'min_orders_daily', 'target_orders_daily', 'max_cpc', 'bonus_per_extra_order',
            'meta_certification', 'meta_certification_date', 'case_studies_count',
            'bank_name', 'bank_account_number', 'bank_account_name'
        ];
        
        $update_data = array_intersect_key($data, array_flip($allowed));
        $update_data['updated_at'] = current_time('mysql');
        
        $result = $wpdb->update(
            $wpdb->prefix . 'sf_media_buyers',
            $update_data,
            ['id' => $id, 'tenant_id' => $tenant_id]
        );
        
        if ($result !== false) {
            do_action('sf_media_buyer_updated', $id, $update_data, $tenant_id);
            return true;
        }
        
        return new WP_Error('db_error', __('Failed to update media buyer', 'systemforce-erp'));
    }

    /**
     * Activate media buyer
     */
    public static function activate_media_buyer($id) {
        return self::update_media_buyer($id, ['status' => 'ACTIVE']);
    }

    /**
     * Suspend media buyer
     */
    public static function suspend_media_buyer($id, $reason = '') {
        return self::update_media_buyer($id, [
            'status' => 'SUSPENDED',
            'termination_reason' => $reason
        ]);
    }

    /**
     * Terminate media buyer
     */
    public static function terminate_media_buyer($id, $reason = '') {
        return self::update_media_buyer($id, [
            'status' => 'TERMINATED',
            'end_date' => current_time('Y-m-d'),
            'termination_reason' => $reason
        ]);
    }

    // =========================================================================
    // ORDER ATTRIBUTION
    // =========================================================================

    /**
     * Attribute order to media buyer
     */
    public static function attribute_order($order_id, $attribution_data) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        // Find media buyer by UTM or landing page
        $media_buyer = null;
        
        if (!empty($attribution_data['utm_source'])) {
            // Extract buyer code from UTM
            $utm_source = $attribution_data['utm_source'];
            $media_buyer = self::get_by_utm_code($utm_source);
        }
        
        if (!$media_buyer && !empty($attribution_data['landing_page'])) {
            // Try landing page match
            $slug = basename(parse_url($attribution_data['landing_page'], PHP_URL_PATH));
            $media_buyer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_media_buyers 
                 WHERE landing_page_slug = %s AND tenant_id = %d AND status = 'ACTIVE'",
                $slug, $tenant_id
            ), ARRAY_A);
        }
        
        if (!$media_buyer) {
            return new WP_Error('no_attribution', __('Could not attribute order to any media buyer', 'systemforce-erp'));
        }
        
        // Get order details
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ), ARRAY_A);
        
        if (!$order) {
            return new WP_Error('order_not_found', __('Order not found', 'systemforce-erp'));
        }
        
        // Insert attribution
        $insert_data = [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $media_buyer['id'],
            'order_id' => $order_id,
            'utm_source' => $attribution_data['utm_source'] ?? null,
            'utm_medium' => $attribution_data['utm_medium'] ?? null,
            'utm_campaign' => $attribution_data['utm_campaign'] ?? null,
            'utm_content' => $attribution_data['utm_content'] ?? null,
            'utm_term' => $attribution_data['utm_term'] ?? null,
            'landing_page' => $attribution_data['landing_page'] ?? null,
            'referrer_url' => $attribution_data['referrer_url'] ?? null,
            'order_date' => $order['created_at'] ? date('Y-m-d', strtotime($order['created_at'])) : current_time('Y-m-d'),
            'order_amount' => $order['total_amount'] ?? 0,
            'order_status' => $order['status'] ?? 'PENDING',
            'attribution_method' => !empty($attribution_data['utm_source']) ? 'UTM' : 'LANDING_PAGE',
            'attribution_confidence' => 100.00,
            'created_at' => current_time('mysql')
        ];
        
        // Use INSERT IGNORE to handle duplicates
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->prefix}sf_media_buyer_orders 
             (tenant_id, media_buyer_id, order_id, utm_source, utm_medium, utm_campaign, 
              utm_content, utm_term, landing_page, referrer_url, order_date, order_amount,
              order_status, attribution_method, attribution_confidence, created_at)
             VALUES (%d, %d, %d, %s, %s, %s, %s, %s, %s, %s, %s, %f, %s, %s, %f, %s)",
            $insert_data['tenant_id'],
            $insert_data['media_buyer_id'],
            $insert_data['order_id'],
            $insert_data['utm_source'],
            $insert_data['utm_medium'],
            $insert_data['utm_campaign'],
            $insert_data['utm_content'],
            $insert_data['utm_term'],
            $insert_data['landing_page'],
            $insert_data['referrer_url'],
            $insert_data['order_date'],
            $insert_data['order_amount'],
            $insert_data['order_status'],
            $insert_data['attribution_method'],
            $insert_data['attribution_confidence'],
            $insert_data['created_at']
        ));
        
        // Update daily stats
        self::update_daily_stats($media_buyer['id'], $insert_data['order_date']);
        
        do_action('sf_order_attributed', $order_id, $media_buyer['id'], $insert_data, $tenant_id);
        
        return [
            'media_buyer_id' => $media_buyer['id'],
            'media_buyer_name' => $media_buyer['full_name'],
            'attribution_method' => $insert_data['attribution_method']
        ];
    }

    // =========================================================================
    // DAILY STATS CALCULATION
    // =========================================================================

    /**
     * Update daily stats for media buyer
     */
    public static function update_daily_stats($media_buyer_id, $date = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $date = $date ?: current_time('Y-m-d');
        
        // Get media buyer settings
        $buyer = self::get_media_buyer($media_buyer_id);
        if (!$buyer) {
            return new WP_Error('buyer_not_found', __('Media buyer not found', 'systemforce-erp'));
        }
        
        // Count orders for the day
        $orders = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_orders,
                SUM(CASE WHEN order_status IN ('DELIVERED', 'COMPLETED') THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN order_status = 'CANCELLED' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN order_status = 'RETURNED' THEN 1 ELSE 0 END) as returned,
                SUM(order_amount) as gross_revenue
             FROM {$wpdb->prefix}sf_media_buyer_orders
             WHERE media_buyer_id = %d AND order_date = %s AND tenant_id = %d",
            $media_buyer_id, $date, $tenant_id
        ), ARRAY_A);
        
        // Get ad spend for the day
        $spend = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(amount_spent) as total_spend,
                SUM(impressions) as impressions,
                SUM(clicks) as clicks,
                SUM(conversions) as conversions
             FROM {$wpdb->prefix}sf_media_buyer_ad_spend
             WHERE media_buyer_id = %d AND spend_date = %s AND tenant_id = %d",
            $media_buyer_id, $date, $tenant_id
        ), ARRAY_A);
        
        $orders_count = (int)($orders['total_orders'] ?? 0);
        $ad_spend = (float)($spend['total_spend'] ?? 0);
        $gross_revenue = (float)($orders['gross_revenue'] ?? 0);
        
        // Calculate CPC
        $cpc = $orders_count > 0 ? ($ad_spend / $orders_count) : 0;
        
        // Calculate daily earnings
        $earnings = self::calculate_daily_earnings(
            $orders_count,
            $ad_spend,
            $buyer['min_orders_daily'] ?? self::DAILY_ORDER_MINIMUM,
            $buyer['target_orders_daily'] ?? self::DAILY_ORDER_TARGET,
            $buyer['max_cpc'] ?? self::MAX_CPC,
            $buyer['bonus_per_extra_order'] ?? self::BONUS_PER_EXTRA_ORDER
        );
        
        // Calculate ROAS
        $roas = $ad_spend > 0 ? ($gross_revenue / $ad_spend) : 0;
        
        // CTR
        $impressions = (int)($spend['impressions'] ?? 0);
        $clicks = (int)($spend['clicks'] ?? 0);
        $ctr = $impressions > 0 ? ($clicks / $impressions) : 0;
        
        // Upsert daily stats
        $stats_data = [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $media_buyer_id,
            'stat_date' => $date,
            'orders_count' => $orders_count,
            'orders_delivered' => (int)($orders['delivered'] ?? 0),
            'orders_cancelled' => (int)($orders['cancelled'] ?? 0),
            'orders_returned' => (int)($orders['returned'] ?? 0),
            'gross_revenue' => $gross_revenue,
            'net_revenue' => $gross_revenue, // TODO: Calculate net after deductions
            'ad_spend' => $ad_spend,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $ctr,
            'cpc' => $clicks > 0 ? ($ad_spend / $clicks) : 0,
            'cost_per_conversion' => $cpc,
            'roas' => $roas,
            'base_salary_earned' => $earnings['base_salary'],
            'performance_bonus' => $earnings['performance_bonus'],
            'allowances_earned' => $earnings['allowances'],
            'cpc_penalty' => $earnings['cpc_penalty'],
            'total_earned' => $earnings['total'],
            'target_hit' => $orders_count >= ($buyer['target_orders_daily'] ?? self::DAILY_ORDER_TARGET) ? 1 : 0,
            'min_orders_met' => $orders_count >= ($buyer['min_orders_daily'] ?? self::DAILY_ORDER_MINIMUM) ? 1 : 0,
            'cpc_exceeded' => $cpc > ($buyer['max_cpc'] ?? self::MAX_CPC) ? 1 : 0,
            'updated_at' => current_time('mysql')
        ];
        
        // Check if exists
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d AND stat_date = %s AND tenant_id = %d",
            $media_buyer_id, $date, $tenant_id
        ));
        
        if ($existing) {
            unset($stats_data['tenant_id'], $stats_data['media_buyer_id'], $stats_data['stat_date']);
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyer_daily_stats',
                $stats_data,
                ['id' => $existing]
            );
        } else {
            $stats_data['created_at'] = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_daily_stats', $stats_data);
        }
        
        return $stats_data;
    }

    /**
     * Calculate daily earnings based on Vitalvida compensation structure
     * 
     * @param int $orders_count - Orders brought in today
     * @param float $ad_spend - Total ad spend today
     * @param int $min_orders - Minimum orders required (default 100)
     * @param int $target_orders - Target orders for full package (default 300)
     * @param float $max_cpc - Maximum cost per conversion (default ₦5,000)
     * @param float $bonus_rate - Bonus per extra order (default ₦200)
     * @return array
     */
    public static function calculate_daily_earnings(
        $orders_count,
        $ad_spend,
        $min_orders = 100,
        $target_orders = 300,
        $max_cpc = 5000.00,
        $bonus_rate = 200.00
    ) {
        // Daily base salary = Monthly / 26 work days = ₦20,000
        $daily_base = self::BASE_SALARY_MONTHLY / self::WORK_DAYS_PER_MONTH;
        
        // 1. Base Salary Calculation
        // Prorated based on orders: if orders < 100, proportionally less
        if ($orders_count >= $min_orders) {
            $base_salary = $daily_base;
        } else {
            // Prorate: (orders / min_orders) * daily_base
            $base_salary = ($orders_count / $min_orders) * $daily_base;
        }
        
        // 2. Performance Bonus
        // ₦200 for each order above minimum (100)
        $extra_orders = max(0, $orders_count - $min_orders);
        $performance_bonus = $extra_orders * $bonus_rate;
        
        // 3. Allowances
        // Prorated from 100-300 orders: ₦10,000 at 300
        // Formula: ((orders - min) / (target - min)) * max_allowance
        // Capped at 0 if below min, capped at max if above target
        if ($orders_count <= $min_orders) {
            $allowances = 0;
        } elseif ($orders_count >= $target_orders) {
            $allowances = self::DAILY_ALLOWANCES_AT_TARGET;
        } else {
            $prorate_factor = ($orders_count - $min_orders) / ($target_orders - $min_orders);
            $allowances = $prorate_factor * self::DAILY_ALLOWANCES_AT_TARGET;
        }
        
        // 4. CPC Penalty
        // If avg CPC > ₦5,000, excess amount × orders deducted
        $cpc_penalty = 0;
        if ($orders_count > 0) {
            $actual_cpc = $ad_spend / $orders_count;
            if ($actual_cpc > $max_cpc) {
                $excess_per_order = $actual_cpc - $max_cpc;
                $cpc_penalty = $excess_per_order * $orders_count;
            }
        }
        
        // 5. Total
        $total = $base_salary + $performance_bonus + $allowances - $cpc_penalty;
        $total = max(0, $total); // Never negative
        
        return [
            'orders_count' => $orders_count,
            'extra_orders' => $extra_orders,
            'base_salary' => round($base_salary, 2),
            'performance_bonus' => round($performance_bonus, 2),
            'allowances' => round($allowances, 2),
            'cpc_penalty' => round($cpc_penalty, 2),
            'total' => round($total, 2),
            'target_hit' => $orders_count >= $target_orders,
            'min_met' => $orders_count >= $min_orders,
            'breakdown' => [
                'daily_base_rate' => round($daily_base, 2),
                'bonus_per_extra' => $bonus_rate,
                'max_allowances' => self::DAILY_ALLOWANCES_AT_TARGET,
                'actual_cpc' => $orders_count > 0 ? round($ad_spend / $orders_count, 2) : 0,
                'max_cpc' => $max_cpc
            ]
        ];
    }

    // =========================================================================
    // PAYROLL GENERATION
    // =========================================================================

    /**
     * Generate bi-weekly payroll
     * 
     * @param int $media_buyer_id
     * @param string $period_type - 'FIRST_HALF' (1-15) or 'SECOND_HALF' (16-end)
     * @param int $month
     * @param int $year
     * @return array|WP_Error
     */
    public static function generate_payroll($media_buyer_id, $period_type, $month, $year) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $buyer = self::get_media_buyer($media_buyer_id);
        if (!$buyer) {
            return new WP_Error('buyer_not_found', __('Media buyer not found', 'systemforce-erp'));
        }
        
        // Determine period dates
        if ($period_type === 'FIRST_HALF') {
            $period_start = sprintf('%04d-%02d-01', $year, $month);
            $period_end = sprintf('%04d-%02d-15', $year, $month);
        } else {
            $period_start = sprintf('%04d-%02d-16', $year, $month);
            $period_end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        }
        
        // Get daily stats for period
        $stats = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d 
             AND stat_date BETWEEN %s AND %s 
             AND tenant_id = %d
             ORDER BY stat_date",
            $media_buyer_id, $period_start, $period_end, $tenant_id
        ), ARRAY_A);
        
        // Aggregate stats
        $work_days = count($stats);
        $total_orders = array_sum(array_column($stats, 'orders_count'));
        $total_ad_spend = array_sum(array_column($stats, 'ad_spend'));
        $total_base = array_sum(array_column($stats, 'base_salary_earned'));
        $total_bonus = array_sum(array_column($stats, 'performance_bonus'));
        $total_allowances = array_sum(array_column($stats, 'allowances_earned'));
        $total_revenue = array_sum(array_column($stats, 'gross_revenue'));
        
        // Calculate bi-weekly CPC (for penalty check)
        $avg_cpc = $total_orders > 0 ? ($total_ad_spend / $total_orders) : 0;
        $max_cpc = $buyer['max_cpc'] ?? self::MAX_CPC;
        $cpc_within_limit = $avg_cpc <= $max_cpc;
        
        // Calculate CPC penalty on bi-weekly average
        $cpc_penalty = 0;
        if (!$cpc_within_limit && $total_orders > 0) {
            $excess = $avg_cpc - $max_cpc;
            $cpc_penalty = $excess * $total_orders;
        }
        
        // Calculate totals
        $gross_pay = $total_base + $total_bonus + $total_allowances;
        $total_deductions = $cpc_penalty;
        $net_pay = max(0, $gross_pay - $total_deductions);
        
        // Calculate profit contribution (revenue - ad spend - salary)
        $profit_contribution = $total_revenue - $total_ad_spend - $net_pay;
        
        $payroll_data = [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $media_buyer_id,
            'period_start' => $period_start,
            'period_end' => $period_end,
            'period_type' => $period_type,
            'pay_month' => $month,
            'pay_year' => $year,
            'work_days' => $work_days,
            'total_orders' => $total_orders,
            'avg_daily_orders' => $work_days > 0 ? round($total_orders / $work_days, 2) : 0,
            'total_ad_spend' => round($total_ad_spend, 2),
            'avg_cpc' => round($avg_cpc, 2),
            'cpc_within_limit' => $cpc_within_limit ? 1 : 0,
            'base_salary' => round($total_base, 2),
            'base_salary_prorated' => round($total_base, 2),
            'performance_bonus' => round($total_bonus, 2),
            'allowances' => round($total_allowances, 2),
            'cpc_penalty' => round($cpc_penalty, 2),
            'other_deductions' => 0,
            'special_bonus' => 0,
            'gross_pay' => round($gross_pay, 2),
            'total_deductions' => round($total_deductions, 2),
            'net_pay' => round($net_pay, 2),
            'status' => 'DRAFT',
            'revenue_generated' => round($total_revenue, 2),
            'profit_contribution' => round($profit_contribution, 2),
            'created_at' => current_time('mysql')
        ];
        
        // Check if payroll exists
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyer_payroll 
             WHERE media_buyer_id = %d AND pay_year = %d AND pay_month = %d 
             AND period_type = %s AND tenant_id = %d",
            $media_buyer_id, $year, $month, $period_type, $tenant_id
        ));
        
        if ($existing) {
            unset($payroll_data['tenant_id'], $payroll_data['media_buyer_id']);
            unset($payroll_data['period_start'], $payroll_data['period_end']);
            unset($payroll_data['period_type'], $payroll_data['pay_month'], $payroll_data['pay_year']);
            unset($payroll_data['created_at']);
            $payroll_data['updated_at'] = current_time('mysql');
            
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyer_payroll',
                $payroll_data,
                ['id' => $existing]
            );
            $payroll_id = $existing;
        } else {
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_payroll', $payroll_data);
            $payroll_id = $wpdb->insert_id;
        }
        
        $payroll_data['id'] = $payroll_id;
        
        do_action('sf_media_buyer_payroll_generated', $payroll_id, $payroll_data, $tenant_id);
        
        return $payroll_data;
    }

    /**
     * Approve payroll
     */
    public static function approve_payroll($payroll_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        return $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_payroll',
            [
                'status' => 'APPROVED',
                'approved_by' => get_current_user_id(),
                'approved_at' => current_time('mysql')
            ],
            ['id' => $payroll_id, 'tenant_id' => $tenant_id]
        );
    }

    /**
     * Mark payroll as paid
     */
    public static function mark_payroll_paid($payroll_id, $payment_reference = '') {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        return $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_payroll',
            [
                'status' => 'PAID',
                'paid_at' => current_time('mysql'),
                'payment_reference' => $payment_reference
            ],
            ['id' => $payroll_id, 'tenant_id' => $tenant_id]
        );
    }

    // =========================================================================
    // AD SPEND TRACKING
    // =========================================================================

    /**
     * Record ad spend
     */
    public static function record_ad_spend($media_buyer_id, $data) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $insert_data = [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $media_buyer_id,
            'spend_date' => $data['spend_date'] ?? current_time('Y-m-d'),
            'platform' => $data['platform'] ?? 'META',
            'campaign_id' => $data['campaign_id'] ?? null,
            'campaign_name' => $data['campaign_name'] ?? null,
            'amount_spent' => floatval($data['amount_spent']),
            'currency' => $data['currency'] ?? 'NGN',
            'impressions' => intval($data['impressions'] ?? 0),
            'reach' => intval($data['reach'] ?? 0),
            'clicks' => intval($data['clicks'] ?? 0),
            'conversions' => intval($data['conversions'] ?? 0),
            'source' => $data['source'] ?? 'MANUAL',
            'external_id' => $data['external_id'] ?? null,
            'created_at' => current_time('mysql')
        ];
        
        // Calculate metrics
        if ($insert_data['impressions'] > 0) {
            $insert_data['cpm'] = ($insert_data['amount_spent'] / $insert_data['impressions']) * 1000;
            $insert_data['ctr'] = $insert_data['clicks'] / $insert_data['impressions'];
        }
        if ($insert_data['clicks'] > 0) {
            $insert_data['cpc'] = $insert_data['amount_spent'] / $insert_data['clicks'];
        }
        if ($insert_data['conversions'] > 0) {
            $insert_data['cost_per_conversion'] = $insert_data['amount_spent'] / $insert_data['conversions'];
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_media_buyer_ad_spend', $insert_data);
        
        if ($wpdb->insert_id) {
            // Update daily stats
            self::update_daily_stats($media_buyer_id, $insert_data['spend_date']);
            return $wpdb->insert_id;
        }
        
        return new WP_Error('db_error', __('Failed to record ad spend', 'systemforce-erp'));
    }

    // =========================================================================
    // BUDGET MANAGEMENT
    // =========================================================================

    /**
     * Update media buyer's ad budget
     */
    public static function update_ad_budget($media_buyer_id, $new_budget, $reason = '', $triggered_by = 'MANUAL') {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $buyer = self::get_media_buyer($media_buyer_id);
        if (!$buyer) {
            return new WP_Error('buyer_not_found', __('Media buyer not found', 'systemforce-erp'));
        }
        
        $previous_budget = $buyer['current_ad_budget'];
        
        // Log budget change
        $wpdb->insert($wpdb->prefix . 'sf_media_buyer_budget_history', [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $media_buyer_id,
            'previous_budget' => $previous_budget,
            'new_budget' => $new_budget,
            'change_reason' => $reason,
            'triggered_by' => $triggered_by,
            'effective_date' => current_time('Y-m-d'),
            'created_at' => current_time('mysql'),
            'created_by' => get_current_user_id()
        ]);
        
        // Update current budget
        return self::update_media_buyer($media_buyer_id, [
            'current_ad_budget' => $new_budget
        ]);
    }

    // =========================================================================
    // DASHBOARD & REPORTING
    // =========================================================================

    /**
     * Get media buyer dashboard data
     */
    public static function get_dashboard($media_buyer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $buyer = self::get_media_buyer($media_buyer_id);
        if (!$buyer) {
            return new WP_Error('buyer_not_found', __('Media buyer not found', 'systemforce-erp'));
        }
        
        $today = current_time('Y-m-d');
        $month_start = date('Y-m-01');
        $month_end = date('Y-m-t');
        
        // Today's stats
        $today_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d AND stat_date = %s AND tenant_id = %d",
            $media_buyer_id, $today, $tenant_id
        ), ARRAY_A);
        
        // Month-to-date stats
        $mtd_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as work_days,
                SUM(orders_count) as total_orders,
                SUM(ad_spend) as total_ad_spend,
                SUM(gross_revenue) as total_revenue,
                SUM(total_earned) as total_earned,
                SUM(CASE WHEN target_hit = 1 THEN 1 ELSE 0 END) as days_target_hit,
                AVG(cost_per_conversion) as avg_cpc
             FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d 
             AND stat_date BETWEEN %s AND %s 
             AND tenant_id = %d",
            $media_buyer_id, $month_start, $month_end, $tenant_id
        ), ARRAY_A);
        
        // Calculate projections
        $days_in_month = date('t');
        $days_elapsed = date('j');
        $projection_multiplier = $days_in_month / max(1, $days_elapsed);
        
        $projected_orders = round(($mtd_stats['total_orders'] ?? 0) * $projection_multiplier);
        $projected_earnings = round(($mtd_stats['total_earned'] ?? 0) * $projection_multiplier);
        
        return [
            'media_buyer' => $buyer,
            'today' => [
                'orders' => (int)($today_stats['orders_count'] ?? 0),
                'ad_spend' => (float)($today_stats['ad_spend'] ?? 0),
                'revenue' => (float)($today_stats['gross_revenue'] ?? 0),
                'earned' => (float)($today_stats['total_earned'] ?? 0),
                'target_hit' => (bool)($today_stats['target_hit'] ?? false),
                'cpc' => (float)($today_stats['cost_per_conversion'] ?? 0)
            ],
            'month_to_date' => [
                'work_days' => (int)($mtd_stats['work_days'] ?? 0),
                'total_orders' => (int)($mtd_stats['total_orders'] ?? 0),
                'total_ad_spend' => (float)($mtd_stats['total_ad_spend'] ?? 0),
                'total_revenue' => (float)($mtd_stats['total_revenue'] ?? 0),
                'total_earned' => (float)($mtd_stats['total_earned'] ?? 0),
                'days_target_hit' => (int)($mtd_stats['days_target_hit'] ?? 0),
                'avg_cpc' => (float)($mtd_stats['avg_cpc'] ?? 0),
                'avg_daily_orders' => ($mtd_stats['work_days'] ?? 0) > 0 
                    ? round(($mtd_stats['total_orders'] ?? 0) / $mtd_stats['work_days'], 1) 
                    : 0
            ],
            'projections' => [
                'projected_orders' => $projected_orders,
                'projected_earnings' => $projected_earnings,
                'on_track_for_base' => $projected_orders >= self::MONTHLY_ORDER_TARGET,
                'on_track_for_target' => $projected_orders >= (self::DAILY_ORDER_TARGET * self::WORK_DAYS_PER_MONTH)
            ],
            'targets' => [
                'min_daily' => $buyer['min_orders_daily'] ?? self::DAILY_ORDER_MINIMUM,
                'target_daily' => $buyer['target_orders_daily'] ?? self::DAILY_ORDER_TARGET,
                'monthly_base' => self::MONTHLY_ORDER_TARGET,
                'max_cpc' => $buyer['max_cpc'] ?? self::MAX_CPC,
                'ad_budget' => $buyer['current_ad_budget']
            ]
        ];
    }

    /**
     * Get performance leaderboard
     */
    public static function get_leaderboard($period = 'month') {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        if ($period === 'today') {
            $date_filter = "stat_date = CURDATE()";
        } elseif ($period === 'week') {
            $date_filter = "stat_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        } else {
            $date_filter = "stat_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')";
        }
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                mb.id,
                mb.full_name,
                mb.utm_code,
                SUM(s.orders_count) as total_orders,
                SUM(s.ad_spend) as total_ad_spend,
                SUM(s.gross_revenue) as total_revenue,
                SUM(s.total_earned) as total_earned,
                AVG(s.cost_per_conversion) as avg_cpc,
                SUM(CASE WHEN s.target_hit = 1 THEN 1 ELSE 0 END) as days_target_hit,
                COUNT(s.id) as work_days
             FROM {$wpdb->prefix}sf_media_buyers mb
             LEFT JOIN {$wpdb->prefix}sf_media_buyer_daily_stats s 
                ON mb.id = s.media_buyer_id AND {$date_filter}
             WHERE mb.tenant_id = %d AND mb.status = 'ACTIVE'
             GROUP BY mb.id
             ORDER BY total_orders DESC",
            $tenant_id
        ), ARRAY_A);
        
        // Add rank
        $rank = 1;
        foreach ($results as &$row) {
            $row['rank'] = $rank++;
            $row['roas'] = $row['total_ad_spend'] > 0 
                ? round($row['total_revenue'] / $row['total_ad_spend'], 2) 
                : 0;
        }
        
        return $results;
    }

    // =========================================================================
    // REFUND & CLAWBACK ENGINE
    // =========================================================================

    /**
     * Process refund and create clawback record
     * Called when an order is refunded
     * 
     * @param int $order_id
     * @param float $refund_amount
     * @param string $reason
     * @return array|WP_Error
     */
    public static function process_refund_clawback($order_id, $refund_amount, $reason = 'CUSTOMER_RETURN') {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        // Get attribution record
        $attribution = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_orders 
             WHERE order_id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ), ARRAY_A);
        
        if (!$attribution) {
            return new WP_Error('no_attribution', __('Order not attributed to any media buyer', 'systemforce-erp'));
        }
        
        // Check if commission was already paid
        $lifecycle = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_order_lifecycle 
             WHERE order_id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ), ARRAY_A);
        
        $commission_paid = $lifecycle && $lifecycle['commission_paid'];
        $original_commission = $lifecycle ? $lifecycle['commission_amount'] : 0;
        
        // Calculate clawback amount (proportional to refund)
        $refund_ratio = $attribution['order_amount'] > 0 
            ? ($refund_amount / $attribution['order_amount']) 
            : 1;
        $clawback_amount = $original_commission * $refund_ratio;
        
        // Insert clawback record
        $clawback_data = [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $attribution['media_buyer_id'],
            'order_id' => $order_id,
            'attribution_id' => $attribution['id'],
            'original_order_date' => $attribution['order_date'],
            'original_order_amount' => $attribution['order_amount'],
            'original_commission_paid' => $original_commission,
            'original_payroll_id' => $lifecycle ? $lifecycle['commission_payroll_id'] : null,
            'original_paid_date' => $lifecycle ? $lifecycle['delivered_at'] : null,
            'refund_date' => current_time('Y-m-d'),
            'refund_amount' => $refund_amount,
            'refund_reason' => $reason,
            'clawback_amount' => $clawback_amount,
            'clawback_status' => $commission_paid ? 'PENDING' : 'WAIVED',
            'created_at' => current_time('mysql'),
            'created_by' => get_current_user_id()
        ];
        
        $wpdb->insert($wpdb->prefix . 'sf_media_buyer_clawbacks', $clawback_data);
        $clawback_id = $wpdb->insert_id;
        
        // Update order lifecycle
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_order_lifecycle',
            [
                'current_status' => 'REFUNDED',
                'refunded_at' => current_time('mysql'),
                'commission_eligible' => 0
            ],
            ['order_id' => $order_id, 'tenant_id' => $tenant_id]
        );
        
        // Update attribution record
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_orders',
            ['order_status' => 'REFUNDED'],
            ['order_id' => $order_id, 'tenant_id' => $tenant_id]
        );
        
        do_action('sf_media_buyer_clawback_created', $clawback_id, $clawback_data, $tenant_id);
        
        return [
            'clawback_id' => $clawback_id,
            'media_buyer_id' => $attribution['media_buyer_id'],
            'clawback_amount' => $clawback_amount,
            'status' => $clawback_data['clawback_status']
        ];
    }

    /**
     * Get pending clawbacks for media buyer
     */
    public static function get_pending_clawbacks($media_buyer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_clawbacks 
             WHERE media_buyer_id = %d AND tenant_id = %d 
             AND clawback_status = 'PENDING'
             ORDER BY refund_date ASC",
            $media_buyer_id, $tenant_id
        ), ARRAY_A);
    }

    /**
     * Apply clawbacks to payroll
     * Called during payroll generation
     */
    public static function apply_clawbacks_to_payroll($media_buyer_id, $payroll_id, $max_deduction = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $pending = self::get_pending_clawbacks($media_buyer_id);
        
        if (empty($pending)) {
            return ['total_applied' => 0, 'clawbacks' => []];
        }
        
        $total_applied = 0;
        $applied_clawbacks = [];
        
        foreach ($pending as $clawback) {
            $amount = $clawback['clawback_amount'];
            
            // If max_deduction set, don't exceed it
            if ($max_deduction !== null && ($total_applied + $amount) > $max_deduction) {
                // Partial application
                $partial = $max_deduction - $total_applied;
                if ($partial > 0) {
                    $wpdb->update(
                        $wpdb->prefix . 'sf_media_buyer_clawbacks',
                        [
                            'clawback_status' => 'PARTIAL',
                            'clawback_payroll_id' => $payroll_id,
                            'clawback_applied_date' => current_time('Y-m-d'),
                            'notes' => 'Partial: ₦' . number_format($partial, 2) . ' applied, ₦' . number_format($amount - $partial, 2) . ' remaining'
                        ],
                        ['id' => $clawback['id']]
                    );
                    $total_applied += $partial;
                }
                break;
            }
            
            // Full application
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyer_clawbacks',
                [
                    'clawback_status' => 'APPLIED',
                    'clawback_payroll_id' => $payroll_id,
                    'clawback_applied_date' => current_time('Y-m-d')
                ],
                ['id' => $clawback['id']]
            );
            
            $total_applied += $amount;
            $applied_clawbacks[] = $clawback['id'];
        }
        
        return [
            'total_applied' => $total_applied,
            'clawbacks' => $applied_clawbacks
        ];
    }

    // =========================================================================
    // ORDER LIFECYCLE & CARRYOVER
    // =========================================================================

    /**
     * Track order lifecycle for carryover
     * Called when order is attributed
     */
    public static function track_order_lifecycle($order_id, $media_buyer_id, $attribution_id, $order_amount) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $now = current_time('mysql');
        $month = (int)date('n');
        $year = (int)date('Y');
        
        $insert_data = [
            'tenant_id' => $tenant_id,
            'media_buyer_id' => $media_buyer_id,
            'order_id' => $order_id,
            'attribution_id' => $attribution_id,
            'source_month' => $month,
            'source_year' => $year,
            'current_status' => 'CREATED',
            'is_closed' => 0,
            'is_carryover' => 0,
            'commission_eligible' => 0,
            'commission_amount' => 0,
            'commission_paid' => 0,
            'created_at' => $now
        ];
        
        $wpdb->insert($wpdb->prefix . 'sf_media_buyer_order_lifecycle', $insert_data);
        
        return $wpdb->insert_id;
    }

    /**
     * Update order lifecycle when status changes
     */
    public static function update_order_lifecycle($order_id, $new_status) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $lifecycle = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_order_lifecycle 
             WHERE order_id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ), ARRAY_A);
        
        if (!$lifecycle) {
            return false;
        }
        
        $now = current_time('mysql');
        $month = (int)date('n');
        $year = (int)date('Y');
        
        $update_data = ['current_status' => $new_status];
        
        // Track timestamps
        switch ($new_status) {
            case 'PAID':
                $update_data['paid_at'] = $now;
                break;
            case 'DELIVERED':
                $update_data['delivered_at'] = $now;
                $update_data['is_closed'] = 1;
                $update_data['close_month'] = $month;
                $update_data['close_year'] = $year;
                $update_data['closed_at'] = $now;
                $update_data['commission_eligible'] = 1;
                
                // Check if carryover (closed in different month than created)
                if ($lifecycle['source_month'] != $month || $lifecycle['source_year'] != $year) {
                    $update_data['is_carryover'] = 1;
                }
                
                // Calculate commission
                $attribution = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}sf_media_buyer_orders WHERE order_id = %d",
                    $order_id
                ), ARRAY_A);
                if ($attribution) {
                    $update_data['commission_amount'] = self::calculate_order_commission($attribution['order_amount']);
                }
                break;
            case 'CANCELLED':
                $update_data['is_closed'] = 1;
                $update_data['close_month'] = $month;
                $update_data['close_year'] = $year;
                $update_data['closed_at'] = $now;
                $update_data['commission_eligible'] = 0;
                break;
            case 'REFUNDED':
                $update_data['refunded_at'] = $now;
                $update_data['commission_eligible'] = 0;
                break;
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_order_lifecycle',
            $update_data,
            ['order_id' => $order_id, 'tenant_id' => $tenant_id]
        );
        
        return true;
    }

    /**
     * Calculate commission for a single order
     * Based on the performance bonus structure
     */
    private static function calculate_order_commission($order_amount) {
        // Commission is performance-based, not per-order
        // This is tracked via daily stats and payroll
        // Individual order commission = proportional contribution to daily bonus
        return 0; // Actual calculation happens at daily/payroll level
    }

    /**
     * Get carryover orders for media buyer
     * Orders created in previous periods but closed in current/specified period
     */
    public static function get_carryover_orders($media_buyer_id, $month = null, $year = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $month = $month ?: (int)date('n');
        $year = $year ?: (int)date('Y');
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, o.order_amount, o.utm_campaign
             FROM {$wpdb->prefix}sf_media_buyer_order_lifecycle l
             JOIN {$wpdb->prefix}sf_media_buyer_orders o ON l.order_id = o.order_id
             WHERE l.media_buyer_id = %d 
             AND l.tenant_id = %d
             AND l.is_carryover = 1
             AND l.close_month = %d 
             AND l.close_year = %d
             ORDER BY l.closed_at DESC",
            $media_buyer_id, $tenant_id, $month, $year
        ), ARRAY_A);
    }

    // =========================================================================
    // MEDIA BUYER SELF-SERVICE VIEW (ANONYMIZED, READ-ONLY)
    // =========================================================================

    /**
     * Get orders for media buyer (anonymized view)
     * NO customer data exposed
     */
    public static function get_my_orders($media_buyer_id, $args = []) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $defaults = [
            'start_date' => date('Y-m-01'),
            'end_date' => date('Y-m-d'),
            'status' => null,
            'page' => 1,
            'per_page' => 50
        ];
        $args = wp_parse_args($args, $defaults);
        
        $where = "o.media_buyer_id = %d AND o.tenant_id = %d";
        $params = [$media_buyer_id, $tenant_id];
        
        $where .= " AND o.order_date BETWEEN %s AND %s";
        $params[] = $args['start_date'];
        $params[] = $args['end_date'];
        
        if ($args['status']) {
            $where .= " AND o.order_status = %s";
            $params[] = $args['status'];
        }
        
        $offset = ($args['page'] - 1) * $args['per_page'];
        $params[] = $args['per_page'];
        $params[] = $offset;
        
        // ANONYMIZED VIEW - No customer data
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                o.id,
                o.order_id,
                CONCAT('VV-ORD-', o.order_id) as order_reference,
                o.order_date,
                o.order_amount as revenue,
                o.order_status as status,
                o.attribution_method,
                o.utm_campaign,
                o.created_at,
                l.source_month,
                l.source_year,
                l.close_month,
                l.close_year,
                l.is_carryover,
                l.commission_eligible
             FROM {$wpdb->prefix}sf_media_buyer_orders o
             LEFT JOIN {$wpdb->prefix}sf_media_buyer_order_lifecycle l 
                ON o.order_id = l.order_id AND o.tenant_id = l.tenant_id
             WHERE {$where}
             ORDER BY o.order_date DESC, o.created_at DESC
             LIMIT %d OFFSET %d",
            $params
        ), ARRAY_A);
        
        return $orders;
    }

    /**
     * Get media buyer's earnings ledger (full transparency)
     */
    public static function get_my_earnings_ledger($media_buyer_id, $month = null, $year = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $month = $month ?: (int)date('n');
        $year = $year ?: (int)date('Y');
        
        $start_date = sprintf('%04d-%02d-01', $year, $month);
        $end_date = date('Y-m-t', strtotime($start_date));
        
        // Get daily breakdown
        $daily = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                stat_date,
                orders_count,
                ad_spend,
                cost_per_conversion as cpc,
                gross_revenue as revenue,
                base_salary_earned,
                performance_bonus,
                allowances_earned,
                cpc_penalty,
                total_earned,
                target_hit,
                min_orders_met
             FROM {$wpdb->prefix}sf_media_buyer_daily_stats
             WHERE media_buyer_id = %d AND tenant_id = %d
             AND stat_date BETWEEN %s AND %s
             ORDER BY stat_date ASC",
            $media_buyer_id, $tenant_id, $start_date, $end_date
        ), ARRAY_A);
        
        // Get pending clawbacks
        $clawbacks = self::get_pending_clawbacks($media_buyer_id);
        $pending_clawback_total = array_sum(array_column($clawbacks, 'clawback_amount'));
        
        // Get carryover orders
        $carryovers = self::get_carryover_orders($media_buyer_id, $month, $year);
        
        // Totals
        $totals = [
            'orders' => array_sum(array_column($daily, 'orders_count')),
            'ad_spend' => array_sum(array_column($daily, 'ad_spend')),
            'revenue' => array_sum(array_column($daily, 'revenue')),
            'base_salary' => array_sum(array_column($daily, 'base_salary_earned')),
            'performance_bonus' => array_sum(array_column($daily, 'performance_bonus')),
            'allowances' => array_sum(array_column($daily, 'allowances_earned')),
            'cpc_penalties' => array_sum(array_column($daily, 'cpc_penalty')),
            'gross_earned' => array_sum(array_column($daily, 'total_earned')),
            'pending_clawbacks' => $pending_clawback_total,
            'carryover_orders' => count($carryovers)
        ];
        $totals['net_projected'] = $totals['gross_earned'] - $totals['pending_clawbacks'];
        
        return [
            'period' => [
                'month' => $month,
                'year' => $year,
                'start_date' => $start_date,
                'end_date' => $end_date
            ],
            'daily_breakdown' => $daily,
            'carryover_orders' => $carryovers,
            'pending_clawbacks' => $clawbacks,
            'totals' => $totals
        ];
    }
}
