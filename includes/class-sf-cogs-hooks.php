<?php
/**
 * SystemForce ERP - COGS Hooks
 * 
 * Automatically book COGS when orders are delivered/completed.
 * Also handles returns and inventory adjustments.
 */

if (!defined('ABSPATH')) exit;

class SF_COGS_Hooks {
    
    /**
     * Initialize hooks
     */
    public static function init() {
        // Auto-book COGS on order delivery
        add_action('sf_order_delivered', [__CLASS__, 'on_order_delivered'], 10, 2);
        add_action('sf_order_status_changed', [__CLASS__, 'on_status_changed'], 10, 4);
        
        // Handle returns
        add_action('sf_order_returned', [__CLASS__, 'on_order_returned'], 10, 2);
        add_action('sf_order_refunded', [__CLASS__, 'on_order_refunded'], 10, 3);
        
        // Daily margin aggregation
        add_action('sf_daily_cron', [__CLASS__, 'daily_margin_aggregation']);
        
        // Weekly inventory valuation
        add_action('sf_weekly_cron', [__CLASS__, 'weekly_inventory_valuation']);
    }
    
    /**
     * Book COGS when order is delivered
     */
    public static function on_order_delivered($order_id, $tenant_id) {
        $auto_book = SF_COGS::get_setting('auto_book_cogs', $tenant_id);
        
        if ($auto_book !== '1') {
            return;
        }
        
        $result = SF_COGS::book_sale_cogs($order_id, $tenant_id);
        
        if (!is_wp_error($result)) {
            do_action('sf_cogs_booked', $order_id, $result, $tenant_id);
        }
    }
    
    /**
     * Handle order status changes
     */
    public static function on_status_changed($order_id, $old_status, $new_status, $tenant_id) {
        // Book COGS when status becomes 'delivered' or 'completed'
        if (in_array($new_status, ['delivered', 'completed']) && !in_array($old_status, ['delivered', 'completed'])) {
            self::on_order_delivered($order_id, $tenant_id);
        }
        
        // Reverse COGS when status becomes 'returned' or 'refunded'
        if (in_array($new_status, ['returned', 'refunded']) && in_array($old_status, ['delivered', 'completed'])) {
            SF_COGS::book_return_cogs($order_id, null, $tenant_id);
        }
    }
    
    /**
     * Handle order returns
     */
    public static function on_order_returned($order_id, $tenant_id) {
        SF_COGS::book_return_cogs($order_id, null, $tenant_id);
    }
    
    /**
     * Handle order refunds
     */
    public static function on_order_refunded($order_id, $refund_amount, $tenant_id) {
        // Check if full or partial refund
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT total_amount FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $order_id
        ));
        
        if ($order && $refund_amount >= $order->total_amount) {
            // Full refund - reverse all COGS
            SF_COGS::book_return_cogs($order_id, null, $tenant_id);
        }
        // Partial refunds would need item-level detail to properly reverse COGS
    }
    
    /**
     * Daily margin aggregation (cron)
     */
    public static function daily_margin_aggregation() {
        global $wpdb;
        
        $tenants = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        
        foreach ($tenants as $tenant_id) {
            // Aggregate channel margins from daily to weekly
            self::aggregate_channel_margins($tenant_id, $yesterday, 'weekly');
            
            // Monthly aggregation on first of month
            if (date('d') === '01') {
                $last_month = date('Y-m-01', strtotime('-1 month'));
                self::aggregate_channel_margins($tenant_id, $last_month, 'monthly');
            }
        }
    }
    
    /**
     * Aggregate channel margins
     */
    private static function aggregate_channel_margins($tenant_id, $date, $period_type) {
        global $wpdb;
        
        if ($period_type === 'weekly') {
            // Aggregate last 7 days
            $start_date = date('Y-m-d', strtotime($date . ' -6 days'));
            $period_date = $start_date; // Week start
        } else {
            // Aggregate last month
            $start_date = date('Y-m-01', strtotime($date));
            $end_date = date('Y-m-t', strtotime($date));
            $period_date = $start_date;
        }
        
        $channels = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                sales_channel,
                SUM(orders_count) as total_orders,
                SUM(units_sold) as total_units,
                SUM(gross_revenue) as total_revenue,
                SUM(cogs) as total_cogs,
                SUM(gross_margin) as total_margin,
                SUM(ad_spend) as total_ad_spend
             FROM {$wpdb->prefix}sf_channel_margins
             WHERE tenant_id = %d 
             AND period_type = 'daily'
             AND period_date >= %s AND period_date <= %s
             GROUP BY sales_channel",
            $tenant_id, $start_date, $date
        ));
        
        foreach ($channels as $ch) {
            $margin_pct = $ch->total_revenue > 0 ? ($ch->total_margin / $ch->total_revenue) * 100 : 0;
            $contribution = $ch->total_margin - ($ch->total_ad_spend ?? 0);
            $contribution_pct = $ch->total_revenue > 0 ? ($contribution / $ch->total_revenue) * 100 : 0;
            $roas = $ch->total_ad_spend > 0 ? $ch->total_revenue / $ch->total_ad_spend : 0;
            
            $wpdb->replace($wpdb->prefix . 'sf_channel_margins', [
                'tenant_id' => $tenant_id,
                'period_date' => $period_date,
                'period_type' => $period_type,
                'sales_channel' => $ch->sales_channel,
                'orders_count' => $ch->total_orders,
                'units_sold' => $ch->total_units,
                'gross_revenue' => $ch->total_revenue,
                'net_revenue' => $ch->total_revenue,
                'cogs' => $ch->total_cogs,
                'ad_spend' => $ch->total_ad_spend,
                'gross_margin' => $ch->total_margin,
                'gross_margin_pct' => $margin_pct,
                'contribution_margin' => $contribution,
                'contribution_margin_pct' => $contribution_pct,
                'roas' => $roas,
                'avg_order_value' => $ch->total_orders > 0 ? $ch->total_revenue / $ch->total_orders : 0,
                'updated_at' => current_time('mysql'),
            ]);
        }
    }
    
    /**
     * Weekly inventory valuation (cron)
     */
    public static function weekly_inventory_valuation() {
        global $wpdb;
        
        $tenants = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        foreach ($tenants as $tenant_id) {
            SF_COGS::calculate_inventory_valuation($tenant_id);
        }
    }
}

// Initialize hooks
SF_COGS_Hooks::init();
