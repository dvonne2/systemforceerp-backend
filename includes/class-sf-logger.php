<?php
/**
 * SystemForce ERP Structured Logger
 * 
 * Provides structured logging with context for debugging and monitoring
 * Supports multiple log levels and integrates with external services
 * 
 * @package SystemForce_ERP
 * @since 5.3.3
 */

if (!defined('ABSPATH')) exit;

class SF_Logger {
    
    // Log levels (RFC 5424)
    const LEVEL_DEBUG = 'debug';
    const LEVEL_INFO = 'info';
    const LEVEL_NOTICE = 'notice';
    const LEVEL_WARNING = 'warning';
    const LEVEL_ERROR = 'error';
    const LEVEL_CRITICAL = 'critical';
    const LEVEL_ALERT = 'alert';
    const LEVEL_EMERGENCY = 'emergency';
    
    /** @var array Log level priorities */
    private static array $priorities = [
        self::LEVEL_DEBUG => 100,
        self::LEVEL_INFO => 200,
        self::LEVEL_NOTICE => 250,
        self::LEVEL_WARNING => 300,
        self::LEVEL_ERROR => 400,
        self::LEVEL_CRITICAL => 500,
        self::LEVEL_ALERT => 550,
        self::LEVEL_EMERGENCY => 600
    ];
    
    /** @var string Minimum log level to record */
    private static string $min_level = self::LEVEL_INFO;
    
    /**
     * Initialize logger
     */
    public static function init(): void {
        self::$min_level = defined('WP_DEBUG') && WP_DEBUG 
            ? self::LEVEL_DEBUG 
            : self::LEVEL_INFO;
        
        // Allow override via constant
        if (defined('SF_LOG_LEVEL')) {
            self::$min_level = SF_LOG_LEVEL;
        }
    }
    
    /**
     * Log a message with context
     *
     * @param string   $level     Log level
     * @param string   $message   Log message
     * @param array    $context   Additional context data
     * @param int|null $tenant_id Tenant ID (auto-detected if null)
     */
    public static function log(
        string $level,
        string $message,
        array $context = [],
        ?int $tenant_id = null
    ): void {
        // Check if level should be logged
        if (!self::should_log($level)) {
            return;
        }
        
        global $wpdb;
        
        $tenant_id = $tenant_id ?: self::get_current_tenant_id();
        $user_id = get_current_user_id();
        
        // Build log entry
        $entry = [
            'tenant_id' => $tenant_id,
            'level' => $level,
            'message' => self::interpolate($message, $context),
            'context' => wp_json_encode(self::sanitize_context($context)),
            'user_id' => $user_id,
            'ip_address' => self::get_client_ip(),
            'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            'request_uri' => substr($_SERVER['REQUEST_URI'] ?? '', 0, 500),
            'request_method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'request_id' => self::get_request_id(),
            'created_at' => current_time('mysql')
        ];
        
        // Write to database (async if possible)
        self::write_to_database($entry);
        
        // Write critical+ to error_log
        if (self::$priorities[$level] >= self::$priorities[self::LEVEL_ERROR]) {
            self::write_to_error_log($entry);
        }
        
        // Fire action for external integrations
        do_action('sf_log_entry', $level, $message, $context, $tenant_id);
        
        // Send alerts for critical issues
        if (self::$priorities[$level] >= self::$priorities[self::LEVEL_CRITICAL]) {
            do_action('sf_critical_log', $level, $message, $context, $tenant_id);
        }
    }
    
    /**
     * Check if level should be logged
     */
    private static function should_log(string $level): bool {
        return isset(self::$priorities[$level]) && 
               self::$priorities[$level] >= self::$priorities[self::$min_level];
    }
    
    /**
     * Interpolate context values into message
     */
    private static function interpolate(string $message, array $context): string {
        $replace = [];
        foreach ($context as $key => $val) {
            if (is_string($val) || is_numeric($val)) {
                $replace['{' . $key . '}'] = $val;
            }
        }
        return strtr($message, $replace);
    }
    
    /**
     * Sanitize context for storage
     */
    private static function sanitize_context(array $context): array {
        $sanitized = [];
        
        foreach ($context as $key => $value) {
            // Skip sensitive keys
            if (in_array(strtolower($key), ['password', 'secret', 'token', 'api_key', 'credit_card'])) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }
            
            // Handle different types
            if (is_scalar($value)) {
                $sanitized[$key] = $value;
            } elseif (is_array($value)) {
                $sanitized[$key] = self::sanitize_context($value);
            } elseif (is_object($value)) {
                if ($value instanceof WP_Error) {
                    $sanitized[$key] = [
                        'code' => $value->get_error_code(),
                        'message' => $value->get_error_message()
                    ];
                } elseif ($value instanceof Exception) {
                    $sanitized[$key] = [
                        'class' => get_class($value),
                        'message' => $value->getMessage(),
                        'code' => $value->getCode(),
                        'file' => $value->getFile(),
                        'line' => $value->getLine()
                    ];
                } else {
                    $sanitized[$key] = '[object:' . get_class($value) . ']';
                }
            } elseif (is_null($value)) {
                $sanitized[$key] = null;
            } else {
                $sanitized[$key] = '[' . gettype($value) . ']';
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Write log entry to database
     */
    private static function write_to_database(array $entry): void {
        global $wpdb;
        
        // Check if log table exists
        $table = $wpdb->prefix . 'sf_logs';
        $exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");
        
        if (!$exists) {
            self::create_log_table();
        }
        
        $wpdb->insert($table, $entry);
    }
    
    /**
     * Write to PHP error log
     */
    private static function write_to_error_log(array $entry): void {
        $log_line = sprintf(
            '[SystemForce %s] [%s] [T:%d] [U:%d] [R:%s] %s | Context: %s',
            strtoupper($entry['level']),
            $entry['created_at'],
            $entry['tenant_id'] ?? 0,
            $entry['user_id'] ?? 0,
            $entry['request_id'],
            $entry['message'],
            $entry['context']
        );
        
        error_log($log_line);
    }
    
    /**
     * Create log table
     */
    private static function create_log_table(): void {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sf_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NULL,
            level VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            context JSON NULL,
            user_id BIGINT UNSIGNED NULL,
            ip_address VARCHAR(45) NULL,
            user_agent VARCHAR(255) NULL,
            request_uri VARCHAR(500) NULL,
            request_method VARCHAR(10) NULL,
            request_id VARCHAR(36) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            INDEX idx_tenant_level (tenant_id, level),
            INDEX idx_created (created_at),
            INDEX idx_request_id (request_id)
        ) {$charset_collate};";
        
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }
    
    /**
     * Get unique request ID
     */
    private static function get_request_id(): string {
        static $request_id = null;
        
        if ($request_id === null) {
            $request_id = $_SERVER['HTTP_X_REQUEST_ID'] ?? wp_generate_uuid4();
        }
        
        return $request_id;
    }
    
    /**
     * Get client IP address
     */
    private static function get_client_ip(): string {
        $headers = [
            'HTTP_CF_CONNECTING_IP',     // Cloudflare
            'HTTP_X_FORWARDED_FOR',      // Proxy
            'HTTP_X_REAL_IP',            // Nginx
            'REMOTE_ADDR'                // Default
        ];
        
        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];
                // Handle comma-separated list
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return 'unknown';
    }
    
    /**
     * Get current tenant ID safely
     */
    private static function get_current_tenant_id(): int {
        if (class_exists('SF_Tenant') && method_exists('SF_Tenant', 'get_current_tenant_id')) {
            return (int) SF_Tenant::get_current_tenant_id();
        }
        return 0;
    }
    
    // =========================================================================
    // CONVENIENCE METHODS
    // =========================================================================
    
    public static function debug(string $message, array $context = []): void {
        self::log(self::LEVEL_DEBUG, $message, $context);
    }
    
    public static function info(string $message, array $context = []): void {
        self::log(self::LEVEL_INFO, $message, $context);
    }
    
    public static function notice(string $message, array $context = []): void {
        self::log(self::LEVEL_NOTICE, $message, $context);
    }
    
    public static function warning(string $message, array $context = []): void {
        self::log(self::LEVEL_WARNING, $message, $context);
    }
    
    public static function error(string $message, array $context = []): void {
        self::log(self::LEVEL_ERROR, $message, $context);
    }
    
    public static function critical(string $message, array $context = []): void {
        self::log(self::LEVEL_CRITICAL, $message, $context);
    }
    
    public static function alert(string $message, array $context = []): void {
        self::log(self::LEVEL_ALERT, $message, $context);
    }
    
    public static function emergency(string $message, array $context = []): void {
        self::log(self::LEVEL_EMERGENCY, $message, $context);
    }
    
    // =========================================================================
    // QUERY & MAINTENANCE
    // =========================================================================
    
    /**
     * Get recent logs
     *
     * @param array $filters Filter options
     * @param int   $limit   Max results
     * @param int   $offset  Offset for pagination
     * @return array
     */
    public static function get_logs(array $filters = [], int $limit = 100, int $offset = 0): array {
        global $wpdb;
        
        $where = ['1=1'];
        $params = [];
        
        if (!empty($filters['tenant_id'])) {
            $where[] = 'tenant_id = %d';
            $params[] = $filters['tenant_id'];
        }
        
        if (!empty($filters['level'])) {
            $where[] = 'level = %s';
            $params[] = $filters['level'];
        }
        
        if (!empty($filters['min_level'])) {
            $levels = array_filter(
                array_keys(self::$priorities),
                fn($l) => self::$priorities[$l] >= self::$priorities[$filters['min_level']]
            );
            $placeholders = implode(',', array_fill(0, count($levels), '%s'));
            $where[] = "level IN ({$placeholders})";
            $params = array_merge($params, $levels);
        }
        
        if (!empty($filters['since'])) {
            $where[] = 'created_at >= %s';
            $params[] = $filters['since'];
        }
        
        if (!empty($filters['request_id'])) {
            $where[] = 'request_id = %s';
            $params[] = $filters['request_id'];
        }
        
        if (!empty($filters['search'])) {
            $where[] = 'message LIKE %s';
            $params[] = '%' . $wpdb->esc_like($filters['search']) . '%';
        }
        
        $where_clause = implode(' AND ', $where);
        $params[] = $limit;
        $params[] = $offset;
        
        $sql = "SELECT * FROM {$wpdb->prefix}sf_logs 
                WHERE {$where_clause} 
                ORDER BY created_at DESC 
                LIMIT %d OFFSET %d";
        
        return $wpdb->get_results($wpdb->prepare($sql, ...$params));
    }
    
    /**
     * Cleanup old logs
     *
     * @param int $days Keep logs for this many days
     * @return int Number of deleted rows
     */
    public static function cleanup(int $days = 30): int {
        global $wpdb;
        
        return $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sf_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days
        ));
    }
}

// Initialize
SF_Logger::init();
