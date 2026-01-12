<?php
/**
 * SystemForce ERP - Profit First Integration Hooks
 * 
 * Integrates Profit First allocation with order payments and other revenue events.
 * This is the automation layer that makes Profit First work seamlessly.
 */

if (!defined('ABSPATH')) exit;

class SF_ProfitFirst_Hooks {
    
    /**
     * Initialize hooks
     */
    public static function init() {
        // Hook into order payment confirmation
        add_action('sf_order_payment_confirmed', [__CLASS__, 'on_payment_confirmed'], 10, 3);
        
        // Hook into bank match confirmation (Phase 3 - primary trigger)
        add_action('sf_profit_first_allocated', [__CLASS__, 'on_bank_allocation'], 10, 4);
        
        // Hook into order status change
        add_action('sf_order_status_changed', [__CLASS__, 'on_status_changed'], 10, 4);
        
        // Hook into refund processing
        add_action('sf_order_refunded', [__CLASS__, 'on_refund'], 10, 3);
        
        // Daily cron for snapshots
        add_action('sf_daily_cron', [__CLASS__, 'daily_maintenance']);
        
        // Weekly summary cron
        add_action('sf_weekly_cron', [__CLASS__, 'weekly_maintenance']);
        
        // Reset spend limits on period change
        add_action('sf_daily_cron', [__CLASS__, 'reset_spend_limits']);
        
        // Schedule cron events
        if (!wp_next_scheduled('sf_daily_cron')) {
            wp_schedule_event(time(), 'daily', 'sf_daily_cron');
        }
        
        if (!wp_next_scheduled('sf_weekly_cron')) {
            wp_schedule_event(time(), 'weekly', 'sf_weekly_cron');
        }
    }
    
    /**
     * Handle payment confirmation - trigger auto-allocation
     */
    public static function on_payment_confirmed($order_id, $amount, $tenant_id) {
        // Check if auto-allocation is enabled
        $auto_allocate = SF_ProfitFirst::get_setting('auto_allocate_on_payment', $tenant_id);
        
        if (!$auto_allocate) {
            return;
        }
        
        global $wpdb;
        
        // Get order details
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return;
        }
        
        // Allocate the revenue
        $result = SF_ProfitFirst::allocate_revenue(
            $amount,
            'order',
            $order_id,
            $order->order_number,
            $tenant_id
        );
        
        if (is_wp_error($result)) {
            // Log error
            error_log("Profit First allocation failed for order {$order_id}: " . $result->get_error_message());
        } else {
            // Update order with allocation batch reference
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                ['pf_allocation_batch_id' => $result['batch_id']],
                ['id' => $order_id]
            );
        }
    }
    
    /**
     * Handle bank match allocation (Phase 3 - triggered from SF_Bank_Settlement)
     * 
     * This is fired after Profit First allocation completes on bank confirmation
     */
    public static function on_bank_allocation($batch_id, $match_id, $amount, $tenant_id) {
        global $wpdb;
        
        // Log the allocation event
        SF_ProfitFirst::audit_log('bank_allocation_completed', 'batch', $batch_id, null, [
            'bank_match_id' => $match_id,
            'amount' => $amount,
            'trigger' => 'bank_settlement',
        ]);
        
        // Get allocation details for notification
        $batch = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_allocation_batches
             WHERE id = %d AND tenant_id = %d",
            $batch_id, $tenant_id
        ));
        
        if (!$batch) {
            return;
        }
        
        // Check if any account is approaching target
        $accounts = SF_ProfitFirst::get_accounts($tenant_id);
        foreach ($accounts as $account) {
            if ($account->target_balance > 0) {
                $progress = ($account->current_balance / $account->target_balance) * 100;
                
                // Fire notification if account reaches 100% of target
                if ($progress >= 100 && $progress < 110) {
                    do_action('sf_pf_target_reached', $account->id, $account->account_code, $tenant_id);
                }
            }
        }
        
        // Update snapshot if end of day
        $today_allocated = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(gross_amount) FROM {$wpdb->prefix}sf_pf_allocation_batches
             WHERE tenant_id = %d AND DATE(created_at) = CURDATE() AND status = 'processed'",
            $tenant_id
        ));
        
        // Fire daily summary if significant volume
        if ($today_allocated > 0) {
            do_action('sf_pf_daily_activity', $today_allocated, $tenant_id);
        }
    }
    
    /**
     * Handle order status change - auto-allocate on delivery
     */
    public static function on_status_changed($order_id, $old_status, $new_status, $tenant_id) {
        // Check allocation trigger setting
        $trigger = SF_ProfitFirst::get_setting('allocation_trigger', $tenant_id);
        
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return;
        }
        
        // Check if already allocated
        if ($order->pf_allocation_batch_id) {
            return;
        }
        
        $should_allocate = false;
        $amount = 0;
        
        switch ($trigger) {
            case 'on_delivery':
                // Allocate when order is delivered (COD typical)
                if ($new_status === 'delivered') {
                    $should_allocate = true;
                    $amount = $order->total_amount;
                }
                break;
                
            case 'payment_confirmed':
                // Allocate when payment is confirmed
                if ($order->payment_status === 'paid' && !$order->pf_allocation_batch_id) {
                    $should_allocate = true;
                    $amount = $order->total_amount;
                }
                break;
                
            case 'on_confirmation':
                // Allocate when order is confirmed (aggressive)
                if ($new_status === 'confirmed') {
                    $should_allocate = true;
                    $amount = $order->total_amount;
                }
                break;
                
            case 'bank_settlement':
                // Allocation handled by SF_Bank_Settlement::trigger_profit_first_allocation()
                // Do NOT allocate here - this prevents double allocation
                $should_allocate = false;
                break;
        }
        
        if ($should_allocate && $amount > 0) {
            $result = SF_ProfitFirst::allocate_revenue(
                $amount,
                'order',
                $order_id,
                $order->order_number,
                $tenant_id
            );
            
            if (!is_wp_error($result)) {
                $wpdb->update(
                    $wpdb->prefix . 'sf_orders',
                    ['pf_allocation_batch_id' => $result['batch_id']],
                    ['id' => $order_id]
                );
            }
        }
    }
    
    /**
     * Handle refund - reverse allocation
     */
    public static function on_refund($order_id, $refund_amount, $tenant_id) {
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order || !$order->pf_allocation_batch_id) {
            return;
        }
        
        // Check if full or partial refund
        if ($refund_amount >= $order->total_amount) {
            // Full refund - reverse entire allocation
            SF_ProfitFirst::reverse_allocation(
                $order->pf_allocation_batch_id,
                "Full refund for order #{$order->order_number}",
                $tenant_id
            );
        } else {
            // Partial refund - create negative allocation
            SF_ProfitFirst::allocate_revenue(
                -$refund_amount,
                'refund',
                $order_id,
                $order->order_number,
                $tenant_id
            );
        }
    }
    
    /**
     * Daily maintenance tasks
     */
    public static function daily_maintenance() {
        // Create daily snapshots
        SF_ProfitFirst::create_daily_snapshots();
        
        // Clean up old audit logs (keep 90 days)
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->prefix}sf_pf_audit_log 
             WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
        
        // Send low balance alerts
        self::check_low_balances();
    }
    
    /**
     * Weekly maintenance tasks
     */
    public static function weekly_maintenance() {
        global $wpdb;
        
        // Create weekly summaries for all active tenants
        $tenants = $wpdb->get_col(
            "SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'"
        );
        
        $week_start = date('Y-m-d', strtotime('monday last week'));
        $week_end = date('Y-m-d', strtotime('sunday last week'));
        $year_week = date('Y-W', strtotime($week_start));
        
        foreach ($tenants as $tenant_id) {
            $summary = SF_ProfitFirst::get_weekly_summary($week_start, $tenant_id);
            
            $wpdb->replace($wpdb->prefix . 'sf_pf_weekly_summaries', [
                'tenant_id' => $tenant_id,
                'week_start' => $week_start,
                'week_end' => $week_end,
                'year_week' => $year_week,
                'total_revenue' => $summary['total_revenue'],
                'total_allocated' => $summary['total_revenue'],
                'total_spent' => $summary['total_spent'],
                'account_balances' => json_encode($summary['current_balances']),
                'allocation_breakdown' => json_encode($summary['allocation_breakdown']),
                'spend_breakdown' => json_encode($summary['spending_by_account']),
                'created_at' => current_time('mysql'),
            ]);
            
            // Send weekly summary email if enabled
            $send_summary = SF_ProfitFirst::get_setting('send_weekly_summary', $tenant_id);
            if ($send_summary) {
                self::send_weekly_summary_email($tenant_id, $summary);
            }
        }
    }
    
    /**
     * Reset spend limits tracking
     */
    public static function reset_spend_limits() {
        global $wpdb;
        
        $today = date('Y-m-d');
        $day_of_week = date('N'); // 1 = Monday, 7 = Sunday
        $day_of_month = date('j');
        
        // Reset daily limits
        $wpdb->query(
            "UPDATE {$wpdb->prefix}sf_pf_spend_limits 
             SET current_spent = 0 
             WHERE limit_type = 'daily' AND is_active = 1"
        );
        
        // Reset weekly limits on Monday
        if ($day_of_week == 1) {
            $wpdb->query(
                "UPDATE {$wpdb->prefix}sf_pf_spend_limits 
                 SET current_spent = 0 
                 WHERE limit_type = 'weekly' AND is_active = 1"
            );
        }
        
        // Reset monthly limits on 1st
        if ($day_of_month == 1) {
            $wpdb->query(
                "UPDATE {$wpdb->prefix}sf_pf_spend_limits 
                 SET current_spent = 0 
                 WHERE limit_type = 'monthly' AND is_active = 1"
            );
        }
    }
    
    /**
     * Check for low balances and send alerts
     */
    private static function check_low_balances() {
        global $wpdb;
        
        $tenants = $wpdb->get_col(
            "SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'"
        );
        
        foreach ($tenants as $tenant_id) {
            $send_alerts = SF_ProfitFirst::get_setting('send_daily_alerts', $tenant_id);
            if (!$send_alerts) continue;
            
            $threshold = SF_ProfitFirst::get_setting('low_balance_threshold', $tenant_id) ?: 10000;
            
            $low_accounts = $wpdb->get_results($wpdb->prepare(
                "SELECT account_name, current_balance 
                 FROM {$wpdb->prefix}sf_pf_accounts 
                 WHERE tenant_id = %d 
                 AND is_active = 1 
                 AND account_type NOT IN ('income', 'profit', 'tax')
                 AND current_balance < %f",
                $tenant_id, $threshold
            ));
            
            if (!empty($low_accounts)) {
                self::send_low_balance_alert($tenant_id, $low_accounts);
            }
        }
    }
    
    /**
     * Send low balance alert email
     */
    private static function send_low_balance_alert($tenant_id, $low_accounts) {
        global $wpdb;
        
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        if (!$tenant || !$tenant->email) return;
        
        $subject = "[{$tenant->name}] Low Balance Alert - Profit First";
        
        $message = "The following accounts have low balances:\n\n";
        foreach ($low_accounts as $acc) {
            $message .= "- {$acc->account_name}: ₦" . number_format($acc->current_balance, 2) . "\n";
        }
        
        $message .= "\nLog in to your dashboard to review your financial allocations.";
        
        wp_mail($tenant->email, $subject, $message);
    }
    
    /**
     * Send weekly summary email
     */
    private static function send_weekly_summary_email($tenant_id, $summary) {
        global $wpdb;
        
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        if (!$tenant || !$tenant->email) return;
        
        $subject = "[{$tenant->name}] Weekly Financial Summary - Profit First";
        
        $message = "=== WEEKLY PROFIT FIRST SUMMARY ===\n";
        $message .= "Week: {$summary['week_start']} to {$summary['week_end']}\n\n";
        
        $message .= "OVERVIEW\n";
        $message .= "--------\n";
        $message .= "Total Revenue: ₦" . number_format($summary['total_revenue'], 2) . "\n";
        $message .= "Total Spent: ₦" . number_format($summary['total_spent'], 2) . "\n";
        $message .= "Net Change: ₦" . number_format($summary['net_change'], 2) . "\n\n";
        
        $message .= "CURRENT BALANCES\n";
        $message .= "----------------\n";
        $message .= "Total: ₦" . number_format($summary['summary']['total_balance'], 2) . "\n";
        $message .= "Spendable: ₦" . number_format($summary['summary']['spendable_balance'], 2) . "\n";
        $message .= "Locked (Profit + Tax): ₦" . number_format($summary['summary']['locked_balance'], 2) . "\n\n";
        
        if (!empty($summary['current_balances'])) {
            $message .= "BY ACCOUNT\n";
            $message .= "----------\n";
            foreach ($summary['current_balances'] as $acc) {
                $message .= "- {$acc->account_name}: ₦" . number_format($acc->current_balance, 2) . "\n";
            }
        }
        
        $message .= "\nLog in to your dashboard for detailed analytics.";
        
        wp_mail($tenant->email, $subject, $message);
    }
}

// Initialize hooks
add_action('init', ['SF_ProfitFirst_Hooks', 'init']);

/**
 * Helper function to trigger payment confirmation
 * Call this when payment is confirmed for an order
 */
function sf_confirm_order_payment($order_id, $amount = null, $tenant_id = null) {
    global $wpdb;
    
    if (!$tenant_id) {
        $tenant_id = SF_Database::get_current_tenant_id();
    }
    
    if (!$amount) {
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT total_amount FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $order_id
        ));
        $amount = $order ? $order->total_amount : 0;
    }
    
    do_action('sf_order_payment_confirmed', $order_id, $amount, $tenant_id);
}

/**
 * Helper function to trigger order status change
 * Call this when order status changes
 */
function sf_order_status_changed($order_id, $old_status, $new_status, $tenant_id = null) {
    if (!$tenant_id) {
        $tenant_id = SF_Database::get_current_tenant_id();
    }
    
    do_action('sf_order_status_changed', $order_id, $old_status, $new_status, $tenant_id);
}

/**
 * Helper function to trigger refund
 * Call this when order is refunded
 */
function sf_order_refunded($order_id, $refund_amount, $tenant_id = null) {
    if (!$tenant_id) {
        $tenant_id = SF_Database::get_current_tenant_id();
    }
    
    do_action('sf_order_refunded', $order_id, $refund_amount, $tenant_id);
}
