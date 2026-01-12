<?php
/**
 * SystemForce ERP - Media Buyers Hooks
 * Integration with Orders and other modules
 * 
 * @package SystemForce_ERP
 * @subpackage Media_Buyers
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Media_Buyers_Hooks {

    /**
     * Initialize hooks
     */
    public static function init() {
        // Order creation - auto attribute from UTM
        add_action('sf_order_created', [__CLASS__, 'on_order_created'], 10, 3);
        
        // Order status change - update attribution
        add_action('sf_order_status_changed', [__CLASS__, 'on_order_status_changed'], 10, 4);
        
        // Order refund - trigger clawback
        add_action('sf_order_refunded', [__CLASS__, 'on_order_refunded'], 10, 4);
        
        // Daily cron for stats recalculation
        add_action('sf_daily_cron', [__CLASS__, 'daily_stats_recalculation']);
        
        // Bi-weekly payroll generation reminder
        add_action('sf_daily_cron', [__CLASS__, 'check_payroll_due']);
        
        // Media buyer bonus checks
        add_action('sf_daily_cron', [__CLASS__, 'check_bonus_eligibility']);
        
        // Budget auto-scaling based on performance
        add_action('sf_weekly_cron', [__CLASS__, 'auto_scale_budgets']);
    }

    /**
     * Auto-attribute order to media buyer when order is created
     */
    public static function on_order_created($order_id, $order_data, $tenant_id) {
        // Check for UTM parameters in order meta
        $utm_data = [];
        
        // Try to get UTM from order meta
        $utm_fields = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
        foreach ($utm_fields as $field) {
            if (!empty($order_data[$field])) {
                $utm_data[$field] = $order_data[$field];
            }
        }
        
        // Also check for landing page
        if (!empty($order_data['landing_page'])) {
            $utm_data['landing_page'] = $order_data['landing_page'];
        }
        if (!empty($order_data['referrer_url'])) {
            $utm_data['referrer_url'] = $order_data['referrer_url'];
        }
        
        // If no UTM data, skip attribution
        if (empty($utm_data['utm_source']) && empty($utm_data['landing_page'])) {
            return;
        }
        
        // Attempt attribution
        $result = SF_Media_Buyers::attribute_order($order_id, $utm_data);
        
        if (!is_wp_error($result)) {
            // Update order with media buyer info
            global $wpdb;
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'media_buyer_id' => $result['media_buyer_id'],
                    'attribution_method' => $result['attribution_method']
                ],
                ['id' => $order_id]
            );
            
            // Track order lifecycle
            $attribution = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_media_buyer_orders WHERE order_id = %d",
                $order_id
            ), ARRAY_A);
            
            if ($attribution) {
                SF_Media_Buyers::track_order_lifecycle(
                    $order_id,
                    $result['media_buyer_id'],
                    $attribution['id'],
                    $attribution['order_amount']
                );
            }
            
            do_action('sf_order_attributed_to_media_buyer', $order_id, $result['media_buyer_id'], $utm_data, $tenant_id);
        }
    }

    /**
     * Update attribution when order status changes
     */
    public static function on_order_status_changed($order_id, $old_status, $new_status, $tenant_id) {
        global $wpdb;
        
        // Update the order status in media_buyer_orders table
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_orders',
            ['order_status' => $new_status],
            ['order_id' => $order_id, 'tenant_id' => $tenant_id]
        );
        
        // Update lifecycle tracking
        SF_Media_Buyers::update_order_lifecycle($order_id, $new_status);
        
        // Get the attribution record
        $attribution = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_orders WHERE order_id = %d",
            $order_id
        ), ARRAY_A);
        
        if ($attribution) {
            // Recalculate daily stats for the affected date
            SF_Media_Buyers::update_daily_stats($attribution['media_buyer_id'], $attribution['order_date']);
        }
    }

    /**
     * Handle order refund - create clawback if commission was paid
     */
    public static function on_order_refunded($order_id, $refund_amount, $reason, $tenant_id) {
        // Map reason to enum
        $reason_map = [
            'return' => 'CUSTOMER_RETURN',
            'cancel' => 'CUSTOMER_CANCEL',
            'fraud' => 'FRAUD',
            'non_delivery' => 'NON_DELIVERY'
        ];
        $refund_reason = $reason_map[$reason] ?? 'OTHER';
        
        // Process clawback
        $result = SF_Media_Buyers::process_refund_clawback($order_id, $refund_amount, $refund_reason);
        
        if (!is_wp_error($result)) {
            do_action('sf_media_buyer_clawback_triggered', $result['clawback_id'], $order_id, $refund_amount, $tenant_id);
        }
    }

    /**
     * Daily stats recalculation for all active media buyers
     */
    public static function daily_stats_recalculation() {
        global $wpdb;
        $today = current_time('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        
        // Get all active media buyers
        $buyers = $wpdb->get_col(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyers WHERE status = 'ACTIVE'"
        );
        
        foreach ($buyers as $buyer_id) {
            // Recalculate today's stats
            SF_Media_Buyers::update_daily_stats($buyer_id, $today);
            
            // Also recalculate yesterday's in case of late updates
            SF_Media_Buyers::update_daily_stats($buyer_id, $yesterday);
        }
        
        do_action('sf_media_buyer_daily_stats_recalculated', count($buyers));
    }

    /**
     * Check if payroll is due and send reminders
     */
    public static function check_payroll_due() {
        $day = date('j');
        
        // Payroll due on 15th and last day
        if ($day == 14 || $day == date('t') - 1) {
            // Tomorrow is payday, check for pending payroll
            global $wpdb;
            
            $period_type = $day == 14 ? 'FIRST_HALF' : 'SECOND_HALF';
            $month = date('n');
            $year = date('Y');
            
            // Get media buyers without generated payroll
            $missing = $wpdb->get_results($wpdb->prepare(
                "SELECT m.id, m.full_name, m.email 
                 FROM {$wpdb->prefix}sf_media_buyers m
                 WHERE m.status = 'ACTIVE'
                 AND NOT EXISTS (
                     SELECT 1 FROM {$wpdb->prefix}sf_media_buyer_payroll p
                     WHERE p.media_buyer_id = m.id 
                     AND p.pay_month = %d AND p.pay_year = %d AND p.period_type = %s
                 )",
                $month, $year, $period_type
            ), ARRAY_A);
            
            if (!empty($missing)) {
                // Fire action for notification
                do_action('sf_media_buyer_payroll_reminder', $missing, $period_type, $month, $year);
                
                // Auto-generate if configured
                if (apply_filters('sf_auto_generate_media_buyer_payroll', true)) {
                    foreach ($missing as $buyer) {
                        SF_Media_Buyers::generate_payroll($buyer['id'], $period_type, $month, $year);
                    }
                }
            }
        }
    }

    /**
     * Check for bonus eligibility
     */
    public static function check_bonus_eligibility() {
        global $wpdb;
        $tenant_id = get_current_tenant_id();
        
        // Get all active media buyers
        $buyers = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyers WHERE status = 'ACTIVE'",
            ARRAY_A
        );
        
        foreach ($buyers as $buyer) {
            self::check_joining_bonus($buyer);
            self::check_training_bonus($buyer);
            self::check_loyalty_bonus($buyer);
            self::check_13th_month_bonus($buyer);
        }
    }

    /**
     * Check joining bonus eligibility
     * Condition: Hit 300/day within first 30 days AND joined within 7 days of offer
     */
    private static function check_joining_bonus($buyer) {
        if ($buyer['joining_bonus_earned']) return;
        
        global $wpdb;
        $start_date = $buyer['start_date'];
        $thirty_days_after = date('Y-m-d', strtotime($start_date . ' +30 days'));
        
        // Check if within first 30 days
        if (current_time('Y-m-d') > $thirty_days_after) return;
        
        // Check if hit 300 orders in any day
        $hit_target = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d AND target_hit = 1
             AND stat_date BETWEEN %s AND %s",
            $buyer['id'], $start_date, $thirty_days_after
        ));
        
        if ($hit_target > 0) {
            // Award joining bonus
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_bonuses', [
                'tenant_id' => $buyer['tenant_id'],
                'media_buyer_id' => $buyer['id'],
                'bonus_type' => 'JOINING',
                'amount' => SF_Media_Buyers::JOINING_BONUS,
                'description' => 'Partnership Joining Bonus - Hit 300 orders/day within first 30 days',
                'conditions_met' => 'Hit target on ' . current_time('Y-m-d'),
                'status' => 'PENDING',
                'earned_date' => current_time('Y-m-d'),
                'created_at' => current_time('mysql')
            ]);
            
            // Mark as earned
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyers',
                ['joining_bonus_earned' => 1],
                ['id' => $buyer['id']]
            );
            
            do_action('sf_media_buyer_bonus_earned', $buyer['id'], 'JOINING', SF_Media_Buyers::JOINING_BONUS);
        }
    }

    /**
     * Check training bonus eligibility
     * Conditions: 100% meeting attendance, Meta certification, 4 case studies
     */
    private static function check_training_bonus($buyer) {
        if ($buyer['training_bonus_earned']) return;
        
        // Check all conditions
        $conditions_met = true;
        $conditions = [];
        
        // 1. Meeting attendance >= 100%
        if ($buyer['meeting_attendance_rate'] < 100) {
            $conditions_met = false;
        } else {
            $conditions[] = 'Meeting attendance: ' . $buyer['meeting_attendance_rate'] . '%';
        }
        
        // 2. Meta certification
        if (!$buyer['meta_certification']) {
            $conditions_met = false;
        } else {
            $conditions[] = 'Meta certified: ' . $buyer['meta_certification_date'];
        }
        
        // 3. Case studies >= 4
        if ($buyer['case_studies_count'] < 4) {
            $conditions_met = false;
        } else {
            $conditions[] = 'Case studies: ' . $buyer['case_studies_count'];
        }
        
        if ($conditions_met) {
            global $wpdb;
            
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_bonuses', [
                'tenant_id' => $buyer['tenant_id'],
                'media_buyer_id' => $buyer['id'],
                'bonus_type' => 'TRAINING',
                'amount' => SF_Media_Buyers::TRAINING_BONUS,
                'description' => 'Training Bonus - Completed all training requirements',
                'conditions_met' => implode(', ', $conditions),
                'status' => 'PENDING',
                'earned_date' => current_time('Y-m-d'),
                'created_at' => current_time('mysql')
            ]);
            
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyers',
                ['training_bonus_earned' => 1],
                ['id' => $buyer['id']]
            );
            
            do_action('sf_media_buyer_bonus_earned', $buyer['id'], 'TRAINING', SF_Media_Buyers::TRAINING_BONUS);
        }
    }

    /**
     * Check loyalty bonus eligibility
     * Condition: Hit target 6+ times in first 6 months
     */
    private static function check_loyalty_bonus($buyer) {
        if ($buyer['loyalty_bonus_earned']) return;
        
        global $wpdb;
        $start_date = $buyer['start_date'];
        $six_months_after = date('Y-m-d', strtotime($start_date . ' +6 months'));
        
        // Only check if 6 months have passed
        if (current_time('Y-m-d') < $six_months_after) return;
        
        // Count months with target hit (at least one day)
        $months_hit = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT DATE_FORMAT(stat_date, '%%Y-%%m')) 
             FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d AND target_hit = 1
             AND stat_date BETWEEN %s AND %s",
            $buyer['id'], $start_date, $six_months_after
        ));
        
        if ($months_hit >= 6) {
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_bonuses', [
                'tenant_id' => $buyer['tenant_id'],
                'media_buyer_id' => $buyer['id'],
                'bonus_type' => 'LOYALTY',
                'amount' => SF_Media_Buyers::LOYALTY_BONUS,
                'description' => 'Loyalty Bonus - Hit target 6+ times in first 6 months',
                'conditions_met' => 'Hit target in ' . $months_hit . ' months',
                'status' => 'PENDING',
                'earned_date' => current_time('Y-m-d'),
                'created_at' => current_time('mysql')
            ]);
            
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyers',
                ['loyalty_bonus_earned' => 1],
                ['id' => $buyer['id']]
            );
            
            do_action('sf_media_buyer_bonus_earned', $buyer['id'], 'LOYALTY', SF_Media_Buyers::LOYALTY_BONUS);
        }
    }

    /**
     * Check 13th month bonus eligibility
     * Condition: Hit target 6+ times in year
     */
    private static function check_13th_month_bonus($buyer) {
        // Only check in December
        if (date('n') != 12) return;
        
        global $wpdb;
        $year = date('Y');
        
        // Check if already earned this year
        $already_earned = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_media_buyer_bonuses 
             WHERE media_buyer_id = %d AND bonus_type = '13TH_MONTH'
             AND YEAR(earned_date) = %d",
            $buyer['id'], $year
        ));
        
        if ($already_earned > 0) return;
        
        // Count months with target hit
        $months_hit = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT DATE_FORMAT(stat_date, '%%Y-%%m')) 
             FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d AND target_hit = 1
             AND YEAR(stat_date) = %d",
            $buyer['id'], $year
        ));
        
        if ($months_hit >= 6) {
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_bonuses', [
                'tenant_id' => $buyer['tenant_id'],
                'media_buyer_id' => $buyer['id'],
                'bonus_type' => '13TH_MONTH',
                'amount' => SF_Media_Buyers::THIRTEENTH_MONTH_BONUS,
                'description' => '13th Month Bonus - Hit target 6+ times in ' . $year,
                'conditions_met' => 'Hit target in ' . $months_hit . ' months',
                'status' => 'PENDING',
                'earned_date' => current_time('Y-m-d'),
                'created_at' => current_time('mysql')
            ]);
            
            do_action('sf_media_buyer_bonus_earned', $buyer['id'], '13TH_MONTH', SF_Media_Buyers::THIRTEENTH_MONTH_BONUS);
        }
    }

    /**
     * Auto-scale ad budgets based on performance
     */
    public static function auto_scale_budgets() {
        global $wpdb;
        
        // Get buyers who have been consistently hitting targets
        $performers = $wpdb->get_results(
            "SELECT 
                mb.id,
                mb.full_name,
                mb.current_ad_budget,
                AVG(s.orders_count) as avg_orders,
                AVG(s.cost_per_conversion) as avg_cpc,
                COUNT(CASE WHEN s.target_hit = 1 THEN 1 END) as days_hit
             FROM {$wpdb->prefix}sf_media_buyers mb
             JOIN {$wpdb->prefix}sf_media_buyer_daily_stats s ON mb.id = s.media_buyer_id
             WHERE mb.status = 'ACTIVE'
             AND s.stat_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
             GROUP BY mb.id
             HAVING days_hit >= 10 AND avg_cpc <= " . SF_Media_Buyers::MAX_CPC,
            ARRAY_A
        );
        
        foreach ($performers as $performer) {
            $current_budget = $performer['current_ad_budget'];
            $max_budget = SF_Media_Buyers::STARTING_AD_BUDGET * 10; // 10x cap
            
            // Increase by 25% if consistently performing
            $new_budget = min($current_budget * 1.25, $max_budget);
            
            if ($new_budget > $current_budget) {
                SF_Media_Buyers::update_ad_budget(
                    $performer['id'],
                    $new_budget,
                    'Auto-scaled due to consistent performance: ' . $performer['days_hit'] . ' target days, avg CPC: ₦' . number_format($performer['avg_cpc'], 2),
                    'PERFORMANCE'
                );
                
                do_action('sf_media_buyer_budget_scaled', $performer['id'], $current_budget, $new_budget);
            }
        }
    }
}

// Initialize hooks
SF_Media_Buyers_Hooks::init();
