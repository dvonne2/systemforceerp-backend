<?php
/**
 * SystemForce ERP Health Check & Monitoring
 * 
 * Provides health check endpoints for production monitoring
 * Compatible with Kubernetes, AWS ALB, and other health check systems
 * 
 * @package SystemForce_ERP
 * @since 5.3.3
 */

if (!defined('ABSPATH')) exit;

class SF_Health {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    /**
     * Register health check REST routes
     */
    public function register_routes(): void {
        // Basic health check (public)
        register_rest_route('systemforce/v1', '/health', [
            'methods' => 'GET',
            'callback' => [$this, 'basic_health'],
            'permission_callback' => '__return_true'
        ]);
        
        // Detailed health check (authenticated)
        register_rest_route('systemforce/v1', '/health/detailed', [
            'methods' => 'GET',
            'callback' => [$this, 'detailed_health'],
            'permission_callback' => [$this, 'can_view_detailed_health']
        ]);
        
        // Readiness probe (for Kubernetes)
        register_rest_route('systemforce/v1', '/health/ready', [
            'methods' => 'GET',
            'callback' => [$this, 'readiness_check'],
            'permission_callback' => '__return_true'
        ]);
        
        // Liveness probe (for Kubernetes)
        register_rest_route('systemforce/v1', '/health/live', [
            'methods' => 'GET',
            'callback' => [$this, 'liveness_check'],
            'permission_callback' => '__return_true'
        ]);
    }
    
    /**
     * Check if user can view detailed health
     */
    public function can_view_detailed_health(): bool {
        return current_user_can('manage_options') || 
               $this->validate_health_token();
    }
    
    /**
     * Validate health check token from header
     */
    private function validate_health_token(): bool {
        $token = $_SERVER['HTTP_X_HEALTH_TOKEN'] ?? '';
        $expected = get_option('sf_health_token', '');
        
        return !empty($expected) && hash_equals($expected, $token);
    }
    
    /**
     * Basic health check - returns simple status
     */
    public function basic_health(): WP_REST_Response {
        $db_healthy = $this->check_database();
        
        return new WP_REST_Response([
            'status' => $db_healthy['healthy'] ? 'healthy' : 'unhealthy',
            'version' => SF_VERSION,
            'timestamp' => current_time('c')
        ], $db_healthy['healthy'] ? 200 : 503);
    }
    
    /**
     * Liveness check - is the application running?
     */
    public function liveness_check(): WP_REST_Response {
        return new WP_REST_Response([
            'status' => 'alive',
            'timestamp' => current_time('c')
        ], 200);
    }
    
    /**
     * Readiness check - is the application ready to serve traffic?
     */
    public function readiness_check(): WP_REST_Response {
        $checks = [
            'database' => $this->check_database(),
            'tables' => $this->check_required_tables()
        ];
        
        $all_ready = !in_array(false, array_column($checks, 'healthy'));
        
        return new WP_REST_Response([
            'status' => $all_ready ? 'ready' : 'not_ready',
            'checks' => $checks,
            'timestamp' => current_time('c')
        ], $all_ready ? 200 : 503);
    }
    
    /**
     * Detailed health check - full system status
     */
    public function detailed_health(): WP_REST_Response {
        $checks = [
            'database' => $this->check_database(),
            'tables' => $this->check_required_tables(),
            'queue' => $this->check_queue_health(),
            'cash_tracking' => $this->check_cash_tracking(),
            'webhooks' => $this->check_webhook_health(),
            'cron' => $this->check_cron_health(),
            'disk' => $this->check_disk_space(),
            'memory' => $this->check_memory()
        ];
        
        $all_healthy = !in_array(false, array_column($checks, 'healthy'));
        $degraded = array_filter($checks, fn($c) => !$c['healthy']);
        
        $status = 'healthy';
        if (!empty($degraded)) {
            $status = count($degraded) > 2 ? 'unhealthy' : 'degraded';
        }
        
        return new WP_REST_Response([
            'status' => $status,
            'version' => SF_VERSION,
            'php_version' => PHP_VERSION,
            'wordpress_version' => get_bloginfo('version'),
            'timestamp' => current_time('c'),
            'uptime' => $this->get_uptime(),
            'checks' => $checks,
            'metrics' => $this->get_metrics()
        ], $all_healthy ? 200 : ($status === 'degraded' ? 200 : 503));
    }
    
    /**
     * Check database connectivity and latency
     */
    private function check_database(): array {
        global $wpdb;
        
        $start = microtime(true);
        $result = $wpdb->get_var("SELECT 1");
        $latency = (microtime(true) - $start) * 1000;
        
        return [
            'healthy' => $result === '1' && $latency < 1000,
            'latency_ms' => round($latency, 2),
            'message' => $result === '1' ? 'Connected' : 'Connection failed'
        ];
    }
    
    /**
     * Check if required tables exist
     */
    private function check_required_tables(): array {
        global $wpdb;
        
        $required = [
            'sf_tenants',
            'sf_orders',
            'sf_commissions',
            'sf_delivery_agents',
            'sf_telesales_queue',
            'sf_cash_tracking'
        ];
        
        $missing = [];
        foreach ($required as $table) {
            $exists = $wpdb->get_var($wpdb->prepare(
                "SHOW TABLES LIKE %s",
                $wpdb->prefix . $table
            ));
            if (!$exists) {
                $missing[] = $table;
            }
        }
        
        return [
            'healthy' => empty($missing),
            'missing_tables' => $missing,
            'message' => empty($missing) ? 'All tables present' : 'Missing: ' . implode(', ', $missing)
        ];
    }
    
    /**
     * Check telesales queue health
     */
    private function check_queue_health(): array {
        global $wpdb;
        
        $stats = $wpdb->get_row(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as stale,
                SUM(CASE WHEN status = 'in_call' AND last_attempt_at < DATE_SUB(NOW(), INTERVAL 1 HOUR) THEN 1 ELSE 0 END) as stuck
             FROM {$wpdb->prefix}sf_telesales_queue"
        );
        
        $healthy = ($stats->stale ?? 0) < 100 && ($stats->stuck ?? 0) < 10;
        
        return [
            'healthy' => $healthy,
            'total_leads' => (int) ($stats->total ?? 0),
            'stale_leads_24h' => (int) ($stats->stale ?? 0),
            'stuck_calls' => (int) ($stats->stuck ?? 0),
            'message' => $healthy ? 'Queue healthy' : 'Queue has stale/stuck items'
        ];
    }
    
    /**
     * Check cash tracking and overdue remittances
     */
    private function check_cash_tracking(): array {
        global $wpdb;
        
        $stats = $wpdb->get_row(
            "SELECT 
                SUM(CASE WHEN is_overdue = 1 THEN 1 ELSE 0 END) as overdue_count,
                SUM(CASE WHEN is_overdue = 1 THEN amount ELSE 0 END) as overdue_amount,
                SUM(CASE WHEN status = 'pending_remit' THEN amount ELSE 0 END) as pending_amount
             FROM {$wpdb->prefix}sf_cash_tracking"
        );
        
        $overdue_count = (int) ($stats->overdue_count ?? 0);
        $healthy = $overdue_count < 50;
        
        return [
            'healthy' => $healthy,
            'overdue_count' => $overdue_count,
            'overdue_amount' => (float) ($stats->overdue_amount ?? 0),
            'pending_remittance_amount' => (float) ($stats->pending_amount ?? 0),
            'message' => $healthy ? 'Cash tracking healthy' : "Warning: {$overdue_count} overdue remittances"
        ];
    }
    
    /**
     * Check webhook processing health
     */
    private function check_webhook_health(): array {
        global $wpdb;
        
        // Check for failed webhooks in last hour
        $failed = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_audit_log 
             WHERE action LIKE 'webhook_%failed%' 
             AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        ) ?? 0;
        
        // Check last successful webhook
        $last_success = $wpdb->get_var(
            "SELECT MAX(created_at) FROM {$wpdb->prefix}sf_audit_log 
             WHERE action LIKE 'webhook_%success%'"
        );
        
        $healthy = (int) $failed < 10;
        
        return [
            'healthy' => $healthy,
            'failed_last_hour' => (int) $failed,
            'last_success' => $last_success,
            'message' => $healthy ? 'Webhooks healthy' : "Warning: {$failed} failed webhooks"
        ];
    }
    
    /**
     * Check WordPress cron health
     */
    private function check_cron_health(): array {
        $cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        
        // Check if our cron jobs are scheduled
        $scheduled = [
            'sf_check_overdue_cash' => wp_next_scheduled('sf_check_overdue_cash'),
            'sf_check_reconciliation' => wp_next_scheduled('sf_check_reconciliation_deadlines')
        ];
        
        $missing = array_filter($scheduled, fn($time) => !$time);
        
        return [
            'healthy' => empty($missing),
            'cron_disabled' => $cron_disabled,
            'scheduled_jobs' => array_map(fn($t) => $t ? date('Y-m-d H:i:s', $t) : null, $scheduled),
            'message' => empty($missing) ? 'Cron healthy' : 'Missing scheduled jobs: ' . implode(', ', array_keys($missing))
        ];
    }
    
    /**
     * Check available disk space
     */
    private function check_disk_space(): array {
        $upload_dir = wp_upload_dir();
        $free = disk_free_space($upload_dir['basedir']);
        $total = disk_total_space($upload_dir['basedir']);
        
        $free_percent = $total > 0 ? ($free / $total) * 100 : 0;
        $healthy = $free_percent > 10; // At least 10% free
        
        return [
            'healthy' => $healthy,
            'free_bytes' => $free,
            'total_bytes' => $total,
            'free_percent' => round($free_percent, 1),
            'message' => $healthy ? 'Disk space OK' : 'Warning: Low disk space'
        ];
    }
    
    /**
     * Check PHP memory usage
     */
    private function check_memory(): array {
        $limit = ini_get('memory_limit');
        $limit_bytes = wp_convert_hr_to_bytes($limit);
        $used = memory_get_usage(true);
        $used_percent = $limit_bytes > 0 ? ($used / $limit_bytes) * 100 : 0;
        
        $healthy = $used_percent < 80;
        
        return [
            'healthy' => $healthy,
            'limit' => $limit,
            'used_bytes' => $used,
            'used_percent' => round($used_percent, 1),
            'peak_bytes' => memory_get_peak_usage(true),
            'message' => $healthy ? 'Memory OK' : 'Warning: High memory usage'
        ];
    }
    
    /**
     * Get application uptime
     */
    private function get_uptime(): ?string {
        $start_time = get_option('sf_plugin_activated_at');
        if (!$start_time) {
            return null;
        }
        
        $diff = time() - strtotime($start_time);
        $days = floor($diff / 86400);
        $hours = floor(($diff % 86400) / 3600);
        
        return "{$days}d {$hours}h";
    }
    
    /**
     * Get key metrics
     */
    private function get_metrics(): array {
        global $wpdb;
        
        return [
            'active_tenants' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants WHERE status IN ('active', 'trial')"
            ),
            'orders_today' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE DATE(created_at) = CURDATE()"
            ),
            'pending_leads' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_telesales_queue WHERE status = 'pending'"
            ),
            'active_das' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_delivery_agents WHERE status = 'active'"
            )
        ];
    }
}

// Initialize
SF_Health::get_instance();
