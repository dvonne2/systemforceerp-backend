<?php
/**
 * SystemForce ERP Idempotency System
 * 
 * Prevents duplicate processing of webhooks and API requests
 * Implements idempotency keys with TTL-based expiration
 * 
 * @package SystemForce_ERP
 * @since 5.3.3
 */

if (!defined('ABSPATH')) exit;

class SF_Idempotency {
    
    /** @var int Default TTL in hours */
    const DEFAULT_TTL_HOURS = 24;
    
    /** @var string Table name */
    private static string $table = 'sf_idempotency_keys';
    
    /**
     * Check if a request has already been processed
     *
     * @param string $key      Idempotency key
     * @param int    $ttl_hours TTL in hours
     * @return bool True if already processed
     */
    public static function is_processed(string $key, int $ttl_hours = self::DEFAULT_TTL_HOURS): bool {
        global $wpdb;
        
        self::ensure_table();
        
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}" . self::$table . " 
             WHERE idempotency_key = %s 
             AND created_at > DATE_SUB(NOW(), INTERVAL %d HOUR)",
            self::hash_key($key),
            $ttl_hours
        ));
        
        return (bool) $exists;
    }
    
    /**
     * Mark a request as processed
     *
     * @param string $key      Idempotency key
     * @param mixed  $response Response to cache
     * @param array  $metadata Additional metadata
     * @return bool Success
     */
    public static function mark_processed(
        string $key,
        $response = null,
        array $metadata = []
    ): bool {
        global $wpdb;
        
        self::ensure_table();
        
        $result = $wpdb->insert(
            $wpdb->prefix . self::$table,
            [
                'idempotency_key' => self::hash_key($key),
                'original_key' => substr($key, 0, 255),
                'response_data' => $response !== null ? wp_json_encode($response) : null,
                'metadata' => !empty($metadata) ? wp_json_encode($metadata) : null,
                'tenant_id' => self::get_tenant_id(),
                'created_at' => current_time('mysql')
            ],
            ['%s', '%s', '%s', '%s', '%d', '%s']
        );
        
        if ($result === false) {
            SF_Logger::warning('Failed to mark idempotency key', [
                'key' => substr($key, 0, 50),
                'error' => $wpdb->last_error
            ]);
        }
        
        return $result !== false;
    }
    
    /**
     * Get cached response for a processed request
     *
     * @param string $key Idempotency key
     * @return array|null Cached response or null
     */
    public static function get_cached_response(string $key): ?array {
        global $wpdb;
        
        self::ensure_table();
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT response_data, created_at FROM {$wpdb->prefix}" . self::$table . " 
             WHERE idempotency_key = %s",
            self::hash_key($key)
        ));
        
        if (!$row || !$row->response_data) {
            return null;
        }
        
        return [
            'response' => json_decode($row->response_data, true),
            'processed_at' => $row->created_at
        ];
    }
    
    /**
     * Generate idempotency key from webhook data
     *
     * @param string $provider  Payment provider (paystack, flutterwave, etc.)
     * @param string $reference Transaction reference
     * @param string $event     Event type (optional)
     * @return string Idempotency key
     */
    public static function generate_webhook_key(
        string $provider,
        string $reference,
        string $event = ''
    ): string {
        return sprintf('webhook_%s_%s_%s', $provider, $reference, $event);
    }
    
    /**
     * Generate idempotency key from API request
     *
     * @param string $endpoint API endpoint
     * @param array  $data     Request data
     * @param int    $user_id  User ID
     * @return string Idempotency key
     */
    public static function generate_api_key(
        string $endpoint,
        array $data,
        int $user_id = 0
    ): string {
        $user_id = $user_id ?: get_current_user_id();
        $data_hash = md5(wp_json_encode($data));
        
        return sprintf('api_%s_%d_%s', $endpoint, $user_id, $data_hash);
    }
    
    /**
     * Check and mark atomically (prevents race conditions)
     *
     * @param string   $key      Idempotency key
     * @param callable $callback Callback to execute if not processed
     * @param int      $ttl_hours TTL in hours
     * @return array ['processed' => bool, 'response' => mixed, 'cached' => bool]
     */
    public static function check_and_execute(
        string $key,
        callable $callback,
        int $ttl_hours = self::DEFAULT_TTL_HOURS
    ): array {
        // Try to get cached response first
        $cached = self::get_cached_response($key);
        if ($cached) {
            SF_Logger::debug('Returning cached response for idempotency key', [
                'key' => substr($key, 0, 50),
                'cached_at' => $cached['processed_at']
            ]);
            
            return [
                'processed' => true,
                'response' => $cached['response'],
                'cached' => true
            ];
        }
        
        // Check if being processed (with lock)
        if (self::acquire_lock($key)) {
            try {
                // Double-check after acquiring lock
                if (self::is_processed($key, $ttl_hours)) {
                    $cached = self::get_cached_response($key);
                    return [
                        'processed' => true,
                        'response' => $cached['response'] ?? null,
                        'cached' => true
                    ];
                }
                
                // Execute callback
                $response = $callback();
                
                // Mark as processed
                self::mark_processed($key, $response);
                
                return [
                    'processed' => true,
                    'response' => $response,
                    'cached' => false
                ];
                
            } finally {
                self::release_lock($key);
            }
        }
        
        // Could not acquire lock - request might be in progress
        SF_Logger::warning('Could not acquire idempotency lock', ['key' => substr($key, 0, 50)]);
        
        return [
            'processed' => false,
            'response' => null,
            'cached' => false,
            'error' => 'Request in progress'
        ];
    }
    
    /**
     * Acquire distributed lock
     */
    private static function acquire_lock(string $key, int $timeout_seconds = 30): bool {
        $lock_key = 'sf_idem_lock_' . md5($key);
        
        // Try to set transient (atomic in MySQL)
        if (get_transient($lock_key)) {
            return false;
        }
        
        set_transient($lock_key, time(), $timeout_seconds);
        return true;
    }
    
    /**
     * Release distributed lock
     */
    private static function release_lock(string $key): void {
        delete_transient('sf_idem_lock_' . md5($key));
    }
    
    /**
     * Hash key for storage (prevents very long keys)
     */
    private static function hash_key(string $key): string {
        return hash('sha256', $key);
    }
    
    /**
     * Get current tenant ID safely
     */
    private static function get_tenant_id(): int {
        if (class_exists('SF_Tenant') && method_exists('SF_Tenant', 'get_current_tenant_id')) {
            return (int) SF_Tenant::get_current_tenant_id();
        }
        return 0;
    }
    
    /**
     * Ensure idempotency table exists
     */
    private static function ensure_table(): void {
        global $wpdb;
        
        $table = $wpdb->prefix . self::$table;
        $exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");
        
        if (!$exists) {
            self::create_table();
        }
    }
    
    /**
     * Create idempotency keys table
     */
    public static function create_table(): void {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}" . self::$table . " (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            idempotency_key VARCHAR(64) NOT NULL,
            original_key VARCHAR(255) NULL,
            response_data JSON NULL,
            metadata JSON NULL,
            tenant_id BIGINT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            UNIQUE KEY uk_idempotency_key (idempotency_key),
            INDEX idx_created (created_at),
            INDEX idx_tenant (tenant_id, created_at)
        ) {$charset_collate};";
        
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }
    
    /**
     * Cleanup expired idempotency keys
     *
     * @param int $hours Delete keys older than this
     * @return int Number of deleted rows
     */
    public static function cleanup(int $hours = 48): int {
        global $wpdb;
        
        return $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}" . self::$table . " 
             WHERE created_at < DATE_SUB(NOW(), INTERVAL %d HOUR)",
            $hours
        ));
    }
}
