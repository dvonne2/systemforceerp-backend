<?php
/**
 * Daily Win Service
 * 
 * Generates and sends personalized daily motivation messages to merchants
 * with DSR metrics, real-time order data, and actionable tips
 * 
 * @package SystemForce_ERP
 * @since 5.4.1
 */

if (!defined('ABSPATH')) exit;

class SF_Daily_Win_Service {
    
    private SF_WhatsApp_Service $whatsapp;
    private wpdb $db;
    
    private static ?SF_Daily_Win_Service $instance = null;
    
    public static function get_instance(): SF_Daily_Win_Service {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        global $wpdb;
        $this->db = $wpdb;
        $this->whatsapp = SF_WhatsApp_Service::get_instance();
    }
    
    /**
     * Main function: Send daily win to all eligible tenants
     * Called by cron job hourly (checks preferred times)
     *
     * @return array Results summary
     */
    public function send_all_daily_wins(): array {
        if (!get_option('sf_daily_win_enabled', true)) {
            return ['skipped' => true, 'reason' => 'Daily Win disabled'];
        }
        
        $tenants = $this->get_tenants_for_daily_win();
        
        $results = [
            'total' => count($tenants),
            'sent' => 0,
            'failed' => 0,
            'errors' => []
        ];
        
        foreach ($tenants as $tenant) {
            try {
                $result = $this->send_daily_win($tenant);
                
                if ($result['success']) {
                    $results['sent']++;
                } else {
                    $results['failed']++;
                    $results['errors'][] = [
                        'tenant_id' => $tenant->id,
                        'error' => $result['error'] ?? 'Unknown error'
                    ];
                }
            } catch (Exception $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'tenant_id' => $tenant->id,
                    'error' => $e->getMessage()
                ];
                
                SF_Logger::error('Daily Win exception', [
                    'tenant_id' => $tenant->id,
                    'error' => $e->getMessage()
                ]);
            }
            
            // Rate limiting: Wait 1 second between messages
            sleep(1);
        }
        
        SF_Logger::info('Daily Win batch complete', $results);
        
        return $results;
    }
    
    /**
     * Send daily win to single tenant
     *
     * @param object $tenant Tenant data
     * @return array Result
     */
    public function send_daily_win(object $tenant): array {
        // Get comprehensive stats
        $stats = $this->get_tenant_stats($tenant->id);
        
        // Generate personalized message
        $message = $this->generate_message($tenant, $stats);
        
        // Send via WhatsApp
        $result = $this->whatsapp->send_message($tenant->phone_number, $message);
        
        // Log the send
        $this->log_daily_win($tenant->id, $message, $result);
        
        // Update streak if successful
        if ($result['success']) {
            $this->update_streak($tenant->id);
        }
        
        return $result;
    }
    
    /**
     * Get tenants who should receive daily win now
     *
     * @return array Tenant objects
     */
    private function get_tenants_for_daily_win(): array {
        $current_hour = (int) current_time('H');
        
        $sql = "
            SELECT 
                t.id,
                t.name as business_name,
                t.phone,
                dwp.phone_number,
                dwp.preferred_time,
                dwp.streak_count,
                COALESCE(
                    (SELECT meta_value FROM {$this->db->prefix}sf_tenant_meta 
                     WHERE tenant_id = t.id AND meta_key = 'owner_name' LIMIT 1),
                    t.name
                ) as owner_name
            FROM {$this->db->prefix}sf_tenants t
            JOIN {$this->db->prefix}sf_daily_win_preferences dwp ON t.id = dwp.tenant_id
            WHERE dwp.enabled = 1
            AND dwp.whatsapp_enabled = 1
            AND HOUR(dwp.preferred_time) = %d
            AND (
                dwp.last_sent_at IS NULL 
                OR DATE(dwp.last_sent_at) < CURDATE()
            )
            AND t.status = 'active'
        ";
        
        return $this->db->get_results($this->db->prepare($sql, $current_hour));
    }
    
    /**
     * Get comprehensive stats for tenant
     *
     * @param int $tenant_id Tenant ID
     * @return array Stats data
     */
    public function get_tenant_stats(int $tenant_id): array {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $today = date('Y-m-d');
        $month_start = date('Y-m-01');
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $last_week_start = date('Y-m-d', strtotime('monday last week'));
        $last_week_end = date('Y-m-d', strtotime('sunday last week'));
        
        // ============ YESTERDAY'S STATS ============
        $yesterday_stats = $this->db->get_row($this->db->prepare("
            SELECT 
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
                SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue,
                SUM(CASE WHEN status IN ('failed', 'returned', 'cancelled') THEN 1 ELSE 0 END) as failed_orders
            FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND DATE(created_at) = %s
        ", $tenant_id, $yesterday));
        
        // ============ TODAY'S LIVE STATS ============
        $today_new = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d AND DATE(created_at) = %s
        ", $tenant_id, $today));
        
        $awaiting_confirmation = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d AND status = 'pending'
        ", $tenant_id));
        
        $rescheduled = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND (status = 'rescheduled' OR (rescheduled_date = %s AND status NOT IN ('delivered', 'cancelled')))
        ", $tenant_id, $today));
        
        $ready_for_dispatch = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d AND status = 'confirmed' AND (da_id IS NULL OR da_id = 0)
        ", $tenant_id));
        
        $urgent = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND DATE(COALESCE(promised_delivery_date, created_at)) = %s
            AND status NOT IN ('delivered', 'out_for_delivery', 'cancelled')
        ", $tenant_id, $today));
        
        $out_for_delivery = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d AND status = 'out_for_delivery'
        ", $tenant_id));
        
        $delivered_today = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(*) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d AND status = 'delivered' AND DATE(delivered_at) = %s
        ", $tenant_id, $today));
        
        $revenue_today = (float) $this->db->get_var($this->db->prepare("
            SELECT COALESCE(SUM(total_amount), 0) FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d AND status = 'delivered' AND DATE(delivered_at) = %s
        ", $tenant_id, $today));
        
        // ============ DSR METRICS ============
        // This week DSR
        $this_week_dsr = $this->calculate_dsr($tenant_id, $week_start, $today);
        
        // Last week DSR
        $last_week_dsr = $this->calculate_dsr($tenant_id, $last_week_start, $last_week_end);
        
        // Month DSR
        $month_dsr = $this->calculate_dsr($tenant_id, $month_start, $today);
        
        // Yesterday DSR
        $yesterday_dsr = 0;
        if ($yesterday_stats && $yesterday_stats->total_orders > 0) {
            $attempted = $yesterday_stats->delivered_orders + $yesterday_stats->failed_orders;
            if ($attempted > 0) {
                $yesterday_dsr = round(($yesterday_stats->delivered_orders / $attempted) * 100);
            }
        }
        
        // DSR by order type
        $rescheduled_dsr = (int) $this->db->get_var($this->db->prepare("
            SELECT ROUND(
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) * 100.0 / 
                NULLIF(COUNT(*), 0)
            , 0)
            FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND was_rescheduled = 1
            AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            AND status IN ('delivered', 'failed', 'returned', 'cancelled')
        ", $tenant_id)) ?: 60;
        
        $repeat_customer_dsr = (int) $this->db->get_var($this->db->prepare("
            SELECT ROUND(
                COUNT(CASE WHEN o.status = 'delivered' THEN 1 END) * 100.0 / 
                NULLIF(COUNT(*), 0)
            , 0)
            FROM {$this->db->prefix}sf_orders o
            WHERE o.tenant_id = %d
            AND o.status IN ('delivered', 'failed', 'returned', 'cancelled')
            AND DATE(o.created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            AND EXISTS (
                SELECT 1 FROM {$this->db->prefix}sf_orders o2 
                WHERE o2.customer_phone = o.customer_phone 
                AND o2.tenant_id = o.tenant_id
                AND o2.id < o.id
            )
        ", $tenant_id)) ?: 95;
        
        // ============ DELIVERY CLUSTERING ============
        $orders_by_area = $this->db->get_results($this->db->prepare("
            SELECT 
                COALESCE(delivery_lga, delivery_city, 'Unknown') as area,
                COUNT(*) as order_count
            FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND status IN ('confirmed', 'assigned', 'rescheduled', 'pending')
            GROUP BY area
            ORDER BY order_count DESC
            LIMIT 5
        ", $tenant_id));
        
        // ============ MONTHLY PROGRESS ============
        $mtd_revenue = (float) $this->db->get_var($this->db->prepare("
            SELECT COALESCE(SUM(total_amount), 0)
            FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND status = 'delivered'
            AND DATE(created_at) >= %s
        ", $tenant_id, $month_start));
        
        $month_target = (float) ($this->db->get_var($this->db->prepare("
            SELECT meta_value FROM {$this->db->prefix}sf_tenant_meta 
            WHERE tenant_id = %d AND meta_key = 'monthly_revenue_target'
        ", $tenant_id)) ?: 5000000);
        
        $days_left = (int) date('t') - (int) date('d') + 1;
        $remaining_target = max(0, $month_target - $mtd_revenue);
        $daily_target_needed = $days_left > 0 ? ceil($remaining_target / $days_left) : 0;
        
        // ============ INACTIVE CUSTOMERS ============
        $inactive_customers = (int) $this->db->get_var($this->db->prepare("
            SELECT COUNT(DISTINCT customer_phone)
            FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
            AND DATE(created_at) < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            AND customer_phone NOT IN (
                SELECT DISTINCT customer_phone 
                FROM {$this->db->prefix}sf_orders 
                WHERE tenant_id = %d 
                AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            )
        ", $tenant_id, $tenant_id));
        
        return [
            // Yesterday
            'yesterday_orders' => (int) ($yesterday_stats->delivered_orders ?? 0),
            'yesterday_revenue' => (float) ($yesterday_stats->revenue ?? 0),
            'yesterday_dsr' => $yesterday_dsr,
            'yesterday_failed' => (int) ($yesterday_stats->failed_orders ?? 0),
            
            // Today - Live
            'today_new_orders' => $today_new,
            'awaiting_confirmation' => $awaiting_confirmation,
            'rescheduled_orders' => $rescheduled,
            'ready_for_dispatch' => $ready_for_dispatch,
            'urgent_orders' => $urgent,
            'out_for_delivery' => $out_for_delivery,
            'delivered_today' => $delivered_today,
            'revenue_today' => $revenue_today,
            
            // DSR Metrics
            'this_week_dsr' => $this_week_dsr,
            'last_week_dsr' => $last_week_dsr,
            'month_dsr' => $month_dsr,
            'dsr_change' => $this_week_dsr - $last_week_dsr,
            'rescheduled_dsr' => $rescheduled_dsr,
            'repeat_customer_dsr' => $repeat_customer_dsr,
            
            // Clustering
            'orders_by_area' => $orders_by_area,
            
            // Monthly
            'month_to_date_revenue' => $mtd_revenue,
            'month_target' => $month_target,
            'days_left' => $days_left,
            'daily_target_needed' => $daily_target_needed,
            
            // Other
            'inactive_customers' => $inactive_customers,
        ];
    }
    
    /**
     * Calculate DSR for a date range
     */
    private function calculate_dsr(int $tenant_id, string $start_date, string $end_date): int {
        $result = $this->db->get_row($this->db->prepare("
            SELECT 
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered,
                COUNT(CASE WHEN status IN ('delivered', 'failed', 'returned', 'cancelled') THEN 1 END) as attempted
            FROM {$this->db->prefix}sf_orders
            WHERE tenant_id = %d
            AND DATE(created_at) >= %s
            AND DATE(created_at) <= %s
        ", $tenant_id, $start_date, $end_date));
        
        if (!$result || $result->attempted == 0) {
            return 0;
        }
        
        return (int) round(($result->delivered / $result->attempted) * 100);
    }
    
    /**
     * Generate personalized message with DSR focus
     */
    private function generate_message(object $tenant, array $stats): string {
        $name = $tenant->owner_name ?: $tenant->business_name;
        $streak = (int) ($tenant->streak_count ?? 0);
        
        // Greeting based on time
        $hour = (int) current_time('H');
        if ($hour < 12) {
            $greeting = "Good morning";
            $emoji = "☀️";
        } elseif ($hour < 17) {
            $greeting = "Good afternoon";
            $emoji = "🌤️";
        } else {
            $greeting = "Good evening";
            $emoji = "🌙";
        }
        
        $msg = "{$greeting} {$name}! {$emoji}\n\n";
        
        // ============ YESTERDAY'S RESULTS ============
        $msg .= "━━━━━━━━━━━━━━━━━━\n";
        $msg .= "📊 *YESTERDAY'S RESULTS*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━\n";
        
        if ($stats['yesterday_orders'] > 0) {
            $msg .= "✅ {$stats['yesterday_orders']} orders delivered\n";
            $msg .= "💰 ₦" . number_format($stats['yesterday_revenue']) . " collected\n";
            $msg .= "🎯 *{$stats['yesterday_dsr']}% DSR*\n";
            
            if ($stats['yesterday_dsr'] >= 95) {
                $msg .= "🌟 *EXCELLENT DSR!*\n";
            } elseif ($stats['yesterday_dsr'] >= 85) {
                $msg .= "👏 *Good DSR!*\n";
            } elseif ($stats['yesterday_failed'] > 0) {
                $msg .= "⚠️ {$stats['yesterday_failed']} failed - let's improve!\n";
            }
        } else {
            $msg .= "No deliveries yesterday.\n";
            $msg .= "Let's make today count! 💪\n";
        }
        
        // ============ TODAY'S LIVE SITUATION ============
        $msg .= "\n━━━━━━━━━━━━━━━━━━\n";
        $msg .= "📦 *TODAY'S SITUATION*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━\n";
        
        if ($stats['today_new_orders'] > 0) {
            $msg .= "🆕 {$stats['today_new_orders']} new orders\n";
        }
        
        if ($stats['awaiting_confirmation'] > 0) {
            $msg .= "📞 {$stats['awaiting_confirmation']} awaiting confirmation\n";
        }
        
        if ($stats['rescheduled_orders'] > 0) {
            $msg .= "🔄 {$stats['rescheduled_orders']} rescheduled\n";
        }
        
        if ($stats['ready_for_dispatch'] > 0) {
            $msg .= "🚚 {$stats['ready_for_dispatch']} ready for dispatch\n";
        }
        
        if ($stats['urgent_orders'] > 0) {
            $msg .= "⏰ *{$stats['urgent_orders']} URGENT*\n";
        }
        
        if ($stats['out_for_delivery'] > 0) {
            $msg .= "🛵 {$stats['out_for_delivery']} out for delivery\n";
        }
        
        if ($stats['delivered_today'] > 0) {
            $msg .= "✅ {$stats['delivered_today']} delivered (₦" . number_format($stats['revenue_today']) . ")\n";
        }
        
        // ============ DSR IMPROVEMENT TIPS ============
        $msg .= "\n━━━━━━━━━━━━━━━━━━\n";
        $msg .= "💡 *TIPS TO IMPROVE DSR*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━\n";
        
        $tip_num = 1;
        
        if ($stats['awaiting_confirmation'] > 0) {
            $msg .= "{$tip_num}. ⏰ *Confirm {$stats['awaiting_confirmation']} orders before 11am*\n";
            $msg .= "   → Late confirm = -15% DSR\n";
            $tip_num++;
        }
        
        if ($stats['rescheduled_orders'] > 0) {
            $msg .= "{$tip_num}. 🔄 *Call {$stats['rescheduled_orders']} rescheduled FIRST*\n";
            $msg .= "   → Rescheduled DSR: {$stats['rescheduled_dsr']}%\n";
            $tip_num++;
        }
        
        if ($stats['urgent_orders'] > 0) {
            $msg .= "{$tip_num}. ⚡ *Dispatch {$stats['urgent_orders']} urgent by 10am*\n";
            $tip_num++;
        }
        
        if (!empty($stats['orders_by_area']) && count($stats['orders_by_area']) > 1) {
            $msg .= "{$tip_num}. 📍 *Cluster deliveries:*\n";
            foreach (array_slice($stats['orders_by_area'], 0, 3) as $area) {
                if ($area->order_count > 1) {
                    $msg .= "   → {$area->area}: {$area->order_count}\n";
                }
            }
            $tip_num++;
        }
        
        if ($stats['inactive_customers'] > 3) {
            $msg .= "{$tip_num}. 📲 *Re-engage {$stats['inactive_customers']} dormant customers*\n";
            $msg .= "   → Repeat DSR: {$stats['repeat_customer_dsr']}%\n";
        }
        
        // ============ DSR TREND ============
        $msg .= "\n━━━━━━━━━━━━━━━━━━\n";
        $msg .= "📈 *YOUR DSR TREND*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━\n";
        $msg .= "This week: *{$stats['this_week_dsr']}%* " . $this->get_dsr_bar($stats['this_week_dsr']) . "\n";
        $msg .= "Last week: {$stats['last_week_dsr']}% " . $this->get_dsr_bar($stats['last_week_dsr']) . "\n";
        
        if ($stats['dsr_change'] > 0) {
            $msg .= "📈 *+{$stats['dsr_change']}% improvement!*\n";
        } elseif ($stats['dsr_change'] < 0) {
            $msg .= "📉 {$stats['dsr_change']}% - use tips above\n";
        }
        
        // ============ TODAY'S TARGET ============
        $potential = $stats['awaiting_confirmation'] + $stats['ready_for_dispatch'] + $stats['rescheduled_orders'];
        if ($potential > 0) {
            $msg .= "\n━━━━━━━━━━━━━━━━━━\n";
            $msg .= "🎯 *TODAY'S TARGET*\n";
            $msg .= "━━━━━━━━━━━━━━━━━━\n";
            $msg .= "Potential: {$potential} deliveries\n";
            $msg .= "Target DSR: *95%+*\n";
        }
        
        // ============ MONTHLY PROGRESS ============
        $progress = $stats['month_target'] > 0 
            ? (int) round(($stats['month_to_date_revenue'] / $stats['month_target']) * 100) 
            : 0;
        
        $msg .= "\n━━━━━━━━━━━━━━━━━━\n";
        $msg .= "📈 *MONTHLY PROGRESS*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━\n";
        $msg .= "₦" . $this->format_currency($stats['month_to_date_revenue']) . " / ₦" . $this->format_currency($stats['month_target']) . " ({$progress}%)\n";
        $msg .= $this->get_progress_bar($progress) . "\n";
        
        if ($progress >= 100) {
            $msg .= "🎉 *TARGET ACHIEVED!*\n";
        } else {
            $msg .= "📅 {$stats['days_left']} days left\n";
            $msg .= "📊 Need ₦" . number_format($stats['daily_target_needed']) . "/day\n";
        }
        
        $msg .= "Month DSR: *{$stats['month_dsr']}%*\n";
        
        // Streak
        if ($streak > 0) {
            $msg .= "\n🔥 *{$streak}-day streak!*\n";
        }
        
        $msg .= "\nYou've got this! 💪🚀";
        
        return $msg;
    }
    
    /**
     * Generate DSR visual bar
     */
    private function get_dsr_bar(int $percent): string {
        $filled = min(10, (int) round($percent / 10));
        return str_repeat('█', $filled) . str_repeat('░', 10 - $filled);
    }
    
    /**
     * Generate progress bar
     */
    private function get_progress_bar(int $percent): string {
        $filled = min(10, (int) round($percent / 10));
        return str_repeat('█', $filled) . str_repeat('░', 10 - $filled);
    }
    
    /**
     * Format currency in short form
     */
    private function format_currency(float $amount): string {
        if ($amount >= 1000000) {
            return number_format($amount / 1000000, 1) . 'M';
        } elseif ($amount >= 1000) {
            return number_format($amount / 1000, 0) . 'K';
        }
        return number_format($amount);
    }
    
    /**
     * Log daily win send attempt
     */
    private function log_daily_win(int $tenant_id, string $message, array $result): void {
        $this->db->insert(
            $this->db->prefix . 'sf_daily_win_log',
            [
                'tenant_id' => $tenant_id,
                'sent_at' => current_time('mysql'),
                'channel' => 'whatsapp',
                'message_preview' => substr($message, 0, 500),
                'status' => $result['success'] ? 'sent' : 'failed',
                'error_message' => $result['error'] ?? null,
                'created_at' => current_time('mysql')
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        
        if ($result['success']) {
            $this->db->update(
                $this->db->prefix . 'sf_daily_win_preferences',
                ['last_sent_at' => current_time('mysql')],
                ['tenant_id' => $tenant_id]
            );
        }
    }
    
    /**
     * Update tenant's streak count
     */
    private function update_streak(int $tenant_id): void {
        $this->db->query($this->db->prepare("
            UPDATE {$this->db->prefix}sf_daily_win_preferences 
            SET streak_count = streak_count + 1,
                updated_at = NOW()
            WHERE tenant_id = %d
        ", $tenant_id));
    }
    
    /**
     * Reset streak if day was missed
     */
    public function check_and_reset_streaks(): void {
        $this->db->query("
            UPDATE {$this->db->prefix}sf_daily_win_preferences 
            SET streak_count = 0
            WHERE last_sent_at < DATE_SUB(NOW(), INTERVAL 2 DAY)
            AND streak_count > 0
        ");
    }
    
    /**
     * Get preview message for testing
     */
    public function get_preview_message(int $tenant_id): string {
        global $wpdb;
        
        $tenant = $wpdb->get_row($wpdb->prepare("
            SELECT 
                t.*,
                COALESCE(dwp.streak_count, 0) as streak_count,
                COALESCE(
                    (SELECT meta_value FROM {$wpdb->prefix}sf_tenant_meta 
                     WHERE tenant_id = t.id AND meta_key = 'owner_name' LIMIT 1),
                    t.name
                ) as owner_name
            FROM {$wpdb->prefix}sf_tenants t
            LEFT JOIN {$wpdb->prefix}sf_daily_win_preferences dwp ON t.id = dwp.tenant_id
            WHERE t.id = %d
        ", $tenant_id));
        
        if (!$tenant) {
            return "Tenant not found";
        }
        
        $stats = $this->get_tenant_stats($tenant_id);
        return $this->generate_message($tenant, $stats);
    }
}
