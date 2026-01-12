<?php
/**
 * SystemForce ERP REST API Middleware
 * 
 * Provides automatic validation, error handling, and logging for all REST endpoints
 * 
 * @package SystemForce_ERP
 * @since 5.4.0
 */

if (!defined('ABSPATH')) exit;

class SF_API_Middleware {
    
    private static bool $initialized = false;
    
    /**
     * Initialize middleware
     */
    public static function init(): void {
        if (self::$initialized) {
            return;
        }
        
        // Add request logging
        add_action('rest_api_init', [__CLASS__, 'setup_request_logging'], 5);
        
        // Add response filtering
        add_filter('rest_pre_dispatch', [__CLASS__, 'pre_dispatch'], 10, 3);
        add_filter('rest_request_after_callbacks', [__CLASS__, 'after_callbacks'], 10, 3);
        add_filter('rest_post_dispatch', [__CLASS__, 'post_dispatch'], 10, 3);
        
        // Error handling
        add_filter('rest_request_parameter_order', [__CLASS__, 'parameter_order']);
        
        self::$initialized = true;
    }
    
    /**
     * Setup request logging
     */
    public static function setup_request_logging(): void {
        // Log all API requests in debug mode
        if (defined('WP_DEBUG') && WP_DEBUG) {
            add_action('rest_api_init', function() {
                SF_Logger::debug('REST API request', [
                    'method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown',
                    'uri' => $_SERVER['REQUEST_URI'] ?? '',
                    'user_id' => get_current_user_id()
                ]);
            }, 100);
        }
    }
    
    /**
     * Pre-dispatch hook - runs before route callback
     *
     * @param mixed           $result  Response to replace
     * @param WP_REST_Server  $server  Server instance
     * @param WP_REST_Request $request Request
     * @return mixed
     */
    public static function pre_dispatch($result, $server, $request) {
        // Skip if already handled
        if ($result !== null) {
            return $result;
        }
        
        // Check rate limiting for write operations
        if (in_array($request->get_method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            $rate_check = self::check_rate_limit($request);
            if (is_wp_error($rate_check)) {
                return new WP_REST_Response([
                    'code' => 'rate_limited',
                    'message' => $rate_check->get_error_message(),
                    'data' => ['status' => 429]
                ], 429);
            }
        }
        
        // Validate idempotency for critical operations
        $idempotency_key = $request->get_header('X-Idempotency-Key');
        if ($idempotency_key && in_array($request->get_method(), ['POST', 'PUT'])) {
            if (SF_Idempotency::is_processed($idempotency_key)) {
                $cached = SF_Idempotency::get_cached_response($idempotency_key);
                SF_Logger::info('Returning cached idempotent response', [
                    'key' => substr($idempotency_key, 0, 20)
                ]);
                return new WP_REST_Response($cached['response'] ?? ['status' => 'already_processed'], 200);
            }
            
            // Store key for later
            $request->set_param('_idempotency_key', $idempotency_key);
        }
        
        return $result;
    }
    
    /**
     * After callbacks hook - runs after route callback
     *
     * @param WP_REST_Response|WP_Error $response Response
     * @param array                     $handler  Handler
     * @param WP_REST_Request           $request  Request
     * @return WP_REST_Response|WP_Error
     */
    public static function after_callbacks($response, $handler, $request) {
        // Handle idempotency
        $idempotency_key = $request->get_param('_idempotency_key');
        if ($idempotency_key && !is_wp_error($response)) {
            SF_Idempotency::mark_processed($idempotency_key, $response->get_data());
        }
        
        // Log errors
        if (is_wp_error($response)) {
            SF_Logger::warning('API error response', [
                'route' => $request->get_route(),
                'error' => $response->get_error_code(),
                'message' => $response->get_error_message()
            ]);
        }
        
        return $response;
    }
    
    /**
     * Post-dispatch hook - runs before sending response
     *
     * @param WP_REST_Response $result  Response
     * @param WP_REST_Server   $server  Server
     * @param WP_REST_Request  $request Request
     * @return WP_REST_Response
     */
    public static function post_dispatch($result, $server, $request) {
        // Add standard headers
        $result->header('X-Request-Id', self::get_request_id());
        $result->header('X-API-Version', SF_VERSION);
        
        // Add timing header in debug mode
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $result->header('X-Response-Time', round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000) . 'ms');
        }
        
        // Log response
        $status = $result->get_status();
        if ($status >= 400) {
            SF_Logger::warning('API error', [
                'route' => $request->get_route(),
                'status' => $status,
                'method' => $request->get_method()
            ]);
        }
        
        return $result;
    }
    
    /**
     * Check rate limit
     *
     * @param WP_REST_Request $request Request
     * @return true|WP_Error
     */
    private static function check_rate_limit($request): bool|WP_Error {
        $user_id = get_current_user_id();
        $route = $request->get_route();
        
        // Define limits per route pattern
        $limits = apply_filters('sf_api_rate_limits', [
            '/orders' => ['limit' => 100, 'window' => 60],
            '/leads' => ['limit' => 50, 'window' => 60],
            '/auth/login' => ['limit' => 10, 'window' => 60],
            'default' => ['limit' => 200, 'window' => 60]
        ]);
        
        // Find matching limit
        $config = $limits['default'];
        foreach ($limits as $pattern => $limit) {
            if ($pattern !== 'default' && strpos($route, $pattern) !== false) {
                $config = $limit;
                break;
            }
        }
        
        $key = 'sf_rate_' . md5($route . '_' . $user_id);
        $count = (int) get_transient($key);
        
        if ($count >= $config['limit']) {
            return new WP_Error(
                'rate_limited',
                sprintf(
                    __('Rate limit exceeded. Maximum %d requests per %d seconds.', 'systemforce-erp'),
                    $config['limit'],
                    $config['window']
                )
            );
        }
        
        set_transient($key, $count + 1, $config['window']);
        return true;
    }
    
    /**
     * Get unique request ID
     */
    private static function get_request_id(): string {
        static $id = null;
        if ($id === null) {
            $id = $_SERVER['HTTP_X_REQUEST_ID'] ?? wp_generate_uuid4();
        }
        return $id;
    }
    
    /**
     * Parameter order filter
     */
    public static function parameter_order($order) {
        // Ensure URL params take precedence over body
        return ['URL', 'GET', 'POST', 'JSON', 'defaults'];
    }
    
    /**
     * Validate request against schema
     *
     * @param WP_REST_Request $request Request
     * @param array           $schema  Schema definition
     * @return true|WP_Error
     */
    public static function validate_request($request, array $schema): bool|WP_Error {
        $errors = [];
        $params = $request->get_params();
        
        foreach ($schema as $field => $rules) {
            $value = $params[$field] ?? null;
            
            // Check required
            if (!empty($rules['required']) && ($value === null || $value === '')) {
                $errors[$field] = sprintf(__('%s is required', 'systemforce-erp'), $field);
                continue;
            }
            
            // Skip validation if not provided and not required
            if ($value === null) {
                continue;
            }
            
            // Type validation
            if (isset($rules['type'])) {
                switch ($rules['type']) {
                    case 'string':
                        $valid = is_string($value);
                        break;
                    case 'integer':
                        $valid = is_numeric($value) && (int)$value == $value;
                        break;
                    case 'number':
                        $valid = is_numeric($value);
                        break;
                    case 'boolean':
                        $valid = is_bool($value) || in_array($value, ['true', 'false', '0', '1', 0, 1]);
                        break;
                    case 'array':
                        $valid = is_array($value);
                        break;
                    case 'object':
                        $valid = is_array($value) || is_object($value);
                        break;
                    default:
                        $valid = true;
                }
                
                if (!$valid) {
                    $errors[$field] = sprintf(__('%s must be a %s', 'systemforce-erp'), $field, $rules['type']);
                    continue;
                }
            }
            
            // Enum validation
            if (isset($rules['enum']) && !in_array($value, $rules['enum'])) {
                $errors[$field] = sprintf(
                    __('%s must be one of: %s', 'systemforce-erp'),
                    $field,
                    implode(', ', $rules['enum'])
                );
            }
            
            // Min/max for numbers
            if (isset($rules['minimum']) && is_numeric($value) && $value < $rules['minimum']) {
                $errors[$field] = sprintf(__('%s must be at least %s', 'systemforce-erp'), $field, $rules['minimum']);
            }
            
            if (isset($rules['maximum']) && is_numeric($value) && $value > $rules['maximum']) {
                $errors[$field] = sprintf(__('%s must be at most %s', 'systemforce-erp'), $field, $rules['maximum']);
            }
            
            // String length
            if (isset($rules['minLength']) && is_string($value) && strlen($value) < $rules['minLength']) {
                $errors[$field] = sprintf(__('%s must be at least %d characters', 'systemforce-erp'), $field, $rules['minLength']);
            }
            
            if (isset($rules['maxLength']) && is_string($value) && strlen($value) > $rules['maxLength']) {
                $errors[$field] = sprintf(__('%s must be at most %d characters', 'systemforce-erp'), $field, $rules['maxLength']);
            }
            
            // Pattern validation
            if (isset($rules['pattern']) && is_string($value) && !preg_match('/' . $rules['pattern'] . '/', $value)) {
                $errors[$field] = sprintf(__('%s format is invalid', 'systemforce-erp'), $field);
            }
            
            // Custom validation callback
            if (isset($rules['validate_callback']) && is_callable($rules['validate_callback'])) {
                $result = call_user_func($rules['validate_callback'], $value, $request, $field);
                if ($result !== true && !is_wp_error($result)) {
                    $errors[$field] = is_string($result) ? $result : sprintf(__('%s is invalid', 'systemforce-erp'), $field);
                } elseif (is_wp_error($result)) {
                    $errors[$field] = $result->get_error_message();
                }
            }
        }
        
        if (!empty($errors)) {
            return new WP_Error('validation_error', __('Validation failed', 'systemforce-erp'), [
                'status' => 400,
                'errors' => $errors
            ]);
        }
        
        return true;
    }
    
    /**
     * Sanitize request parameters
     *
     * @param WP_REST_Request $request Request
     * @param array           $schema  Schema definition
     * @return array Sanitized parameters
     */
    public static function sanitize_request($request, array $schema): array {
        $params = $request->get_params();
        $sanitized = [];
        
        foreach ($schema as $field => $rules) {
            if (!isset($params[$field])) {
                if (isset($rules['default'])) {
                    $sanitized[$field] = $rules['default'];
                }
                continue;
            }
            
            $value = $params[$field];
            
            // Apply sanitize callback
            if (isset($rules['sanitize_callback']) && is_callable($rules['sanitize_callback'])) {
                $value = call_user_func($rules['sanitize_callback'], $value);
            } else {
                // Default sanitization by type
                $type = $rules['type'] ?? 'string';
                switch ($type) {
                    case 'string':
                        $value = sanitize_text_field($value);
                        break;
                    case 'integer':
                        $value = (int) $value;
                        break;
                    case 'number':
                        $value = (float) $value;
                        break;
                    case 'boolean':
                        $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                        break;
                    case 'array':
                        $value = is_array($value) ? array_map('sanitize_text_field', $value) : [];
                        break;
                    default:
                        // Keep value as-is
                        break;
                }
            }
            
            $sanitized[$field] = $value;
        }
        
        return $sanitized;
    }
}

// Initialize middleware
add_action('rest_api_init', ['SF_API_Middleware', 'init'], 1);
