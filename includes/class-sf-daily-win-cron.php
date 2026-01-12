<?php
/**
 * Daily Win Cron Job Handler
 * 
 * Schedules and executes daily win message sends
 * 
 * @package SystemForce_ERP
 * @since 5.4.1
 */

if (!defined('ABSPATH')) exit;

class SF_Daily_Win_Cron {
    
    const HOOK_NAME = 'sf_send_daily_wins';
    const STREAK_RESET_HOOK = 'sf_reset_daily_win_streaks';
    
    private static $instance = null;
    
    public static function get_instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Register custom cron schedule
        add_filter('cron_schedules', [$this, 'add_cron_schedules']);
        
        // Hook the daily win functions
        add_action(self::HOOK_NAME, [$this, 'execute_daily_wins']);
        add_action(self::STREAK_RESET_HOOK, [$this, 'reset_missed_streaks']);
        
        // Schedule on init
        add_action('init', [$this, 'schedule_cron_jobs']);
    }
    
    /**
     * Add custom cron schedule (every hour for flexibility)
     */
    public function add_cron_schedules(array $schedules): array {
        $schedules['sf_hourly'] = [
            'interval' => 3600, // 1 hour
            'display' => __('Every Hour (SystemForce)', 'systemforce-erp')
        ];
        
        return $schedules;
    }
    
    /**
     * Schedule the daily win cron jobs
     */
    public function schedule_cron_jobs(): void {
        // Schedule hourly check for daily wins
        if (!wp_next_scheduled(self::HOOK_NAME)) {
            // Start at the next hour
            $next_hour = strtotime('next hour', current_time('timestamp'));
            wp_schedule_event($next_hour, 'sf_hourly', self::HOOK_NAME);
            
            SF_Logger::info('Daily Win cron scheduled', [
                'next_run' => date('Y-m-d H:i:s', $next_hour)
            ]);
        }
        
        // Schedule daily streak reset check (runs at midnight)
        if (!wp_next_scheduled(self::STREAK_RESET_HOOK)) {
            $midnight = strtotime('tomorrow midnight', current_time('timestamp'));
            wp_schedule_event($midnight, 'daily', self::STREAK_RESET_HOOK);
        }
    }
    
    /**
     * Execute daily wins
     * Called hourly, checks preferred times for each tenant
     */
    public function execute_daily_wins(): void {
        // Check if Daily Win is globally enabled
        if (!get_option('sf_daily_win_enabled', true)) {
            return;
        }
        
        // Check if WhatsApp is configured
        $whatsapp = SF_WhatsApp_Service::get_instance();
        if (!$whatsapp->is_configured()) {
            SF_Logger::warning('Daily Win skipped - WhatsApp not configured');
            return;
        }
        
        $service = SF_Daily_Win_Service::get_instance();
        $results = $service->send_all_daily_wins();
        
        // Log results
        if (defined('WP_DEBUG') && WP_DEBUG) {
            SF_Logger::debug('Daily Win cron completed', $results);
        }
        
        // Send admin notification if there were failures
        if ($results['failed'] > 0 && $results['failed'] > ($results['total'] * 0.1)) {
            $this->notify_admin_failures($results);
        }
    }
    
    /**
     * Reset streaks for tenants who missed their daily win
     * Called at midnight
     */
    public function reset_missed_streaks(): void {
        global $wpdb;
        
        // Reset streaks for tenants who:
        // - Have a streak > 0
        // - Didn't receive a message yesterday
        // - Are enabled for daily wins
        
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        
        $affected = $wpdb->query($wpdb->prepare("
            UPDATE {$wpdb->prefix}sf_daily_win_preferences dwp
            SET streak_count = 0
            WHERE dwp.enabled = 1
            AND dwp.streak_count > 0
            AND (
                dwp.last_sent_at IS NULL 
                OR DATE(dwp.last_sent_at) < %s
            )
        ", $yesterday));
        
        if ($affected > 0) {
            SF_Logger::info('Daily Win streaks reset', ['count' => $affected]);
        }
    }
    
    /**
     * Notify admin of failures
     */
    private function notify_admin_failures(array $results): void {
        $admin_email = get_option('admin_email');
        
        $subject = sprintf(
            __('[SystemForce] Daily Win: %d/%d messages failed', 'systemforce-erp'),
            $results['failed'],
            $results['total']
        );
        
        $message = sprintf(
            __("Daily Win Summary:\n\nTotal: %d\nSent: %d\nFailed: %d\n\nErrors:\n%s", 'systemforce-erp'),
            $results['total'],
            $results['sent'],
            $results['failed'],
            json_encode($results['errors'], JSON_PRETTY_PRINT)
        );
        
        wp_mail($admin_email, $subject, $message);
    }
    
    /**
     * Unschedule cron jobs (for plugin deactivation)
     */
    public static function unschedule(): void {
        $timestamp = wp_next_scheduled(self::HOOK_NAME);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::HOOK_NAME);
        }
        
        $timestamp = wp_next_scheduled(self::STREAK_RESET_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::STREAK_RESET_HOOK);
        }
    }
    
    /**
     * Get next scheduled run time
     */
    public static function get_next_run(): ?string {
        $timestamp = wp_next_scheduled(self::HOOK_NAME);
        return $timestamp ? date('Y-m-d H:i:s', $timestamp) : null;
    }
    
    /**
     * Force run now (for testing)
     */
    public static function run_now(): array {
        $instance = self::get_instance();
        $service = SF_Daily_Win_Service::get_instance();
        return $service->send_all_daily_wins();
    }
}

// Initialize
add_action('init', function() {
    SF_Daily_Win_Cron::get_instance();
});
