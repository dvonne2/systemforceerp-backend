<?php
/**
 * SystemForce ERP API Response Handler
 * 
 * Provides consistent response formatting for all API endpoints
 * Implements standard envelope format: success, data, meta, error
 * 
 * @package SystemForce_ERP
 * @since 4.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Response {
    
    /**
     * Generate unique request ID for tracking
     */
    private static function generate_request_id(): string {
        return 'req_' . bin2hex(random_bytes(12));
    }
    
    /**
     * Success response
     * 
     * @param mixed $data Response data
     * @param string|null $message Optional success message
     * @param int $status HTTP status code
     * @param array $meta Additional meta data
     * @return WP_REST_Response
     */
    public static function success($data = null, ?string $message = null, int $status = 200, array $meta = []): WP_REST_Response {
        $request_id = self::generate_request_id();
        
        $response_data = [
            'success' => true,
            'data' => $data,
            'meta' => array_merge([
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'request_id' => $request_id,
                'version' => SF_VERSION,
            ], $meta),
        ];
        
        if ($message !== null) {
            $response_data['message'] = $message;
        }
        
        $response = new WP_REST_Response($response_data, $status);
        $response->header('X-Request-ID', $request_id);
        
        return $response;
    }
    
    /**
     * Paginated list response
     * 
     * @param array $data List of items
     * @param int $page Current page
     * @param int $per_page Items per page
     * @param int $total Total items
     * @param array $aggregates Optional aggregate data
     * @param string|null $message Optional message
     * @return WP_REST_Response
     */
    public static function paginated(
        array $data,
        int $page,
        int $per_page,
        int $total,
        array $aggregates = [],
        ?string $message = null
    ): WP_REST_Response {
        $total_pages = $per_page > 0 ? (int) ceil($total / $per_page) : 0;
        
        $meta = [
            'pagination' => [
                'page' => $page,
                'per_page' => $per_page,
                'total' => $total,
                'total_pages' => $total_pages,
                'has_more' => $page < $total_pages,
            ],
        ];
        
        if (!empty($aggregates)) {
            $meta['aggregates'] = $aggregates;
        }
        
        return self::success($data, $message, 200, $meta);
    }
    
    /**
     * Created response (201)
     * 
     * @param mixed $data Created resource data
     * @param string $message Success message
     * @return WP_REST_Response
     */
    public static function created($data, string $message = 'Resource created successfully'): WP_REST_Response {
        return self::success($data, $message, 201);
    }
    
    /**
     * No content response (204)
     */
    public static function no_content(): WP_REST_Response {
        return new WP_REST_Response(null, 204);
    }
    
    /**
     * Error response
     * 
     * @param string $code Error code
     * @param string $message Human-readable message
     * @param int $status HTTP status code
     * @param string|null $details Additional details
     * @param array $field_errors Field-level validation errors
     * @return WP_REST_Response
     */
    public static function error(
        string $code,
        string $message,
        int $status = 400,
        ?string $details = null,
        array $field_errors = []
    ): WP_REST_Response {
        $request_id = self::generate_request_id();
        
        $error_data = [
            'code' => strtoupper($code),
            'message' => $message,
            'details' => $details,
            'field_errors' => $field_errors,
        ];
        
        // Add help URL for common errors
        $help_urls = [
            'VALIDATION_ERROR' => 'https://docs.systemforce.ng/errors/validation',
            'UNAUTHORIZED' => 'https://docs.systemforce.ng/errors/authentication',
            'FORBIDDEN' => 'https://docs.systemforce.ng/errors/permissions',
        ];
        
        if (isset($help_urls[strtoupper($code)])) {
            $error_data['help_url'] = $help_urls[strtoupper($code)];
        }
        
        $response_data = [
            'success' => false,
            'error' => $error_data,
            'meta' => [
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'request_id' => $request_id,
            ],
        ];
        
        $response = new WP_REST_Response($response_data, $status);
        $response->header('X-Request-ID', $request_id);
        
        return $response;
    }
    
    /**
     * Validation error response (422)
     * 
     * @param array $field_errors Array of field error objects
     * @param string $message Overall error message
     * @return WP_REST_Response
     */
    public static function validation_error(array $field_errors, string $message = 'The request contains invalid data'): WP_REST_Response {
        return self::error(
            'VALIDATION_ERROR',
            $message,
            422,
            'One or more fields failed validation',
            $field_errors
        );
    }
    
    /**
     * Not found error (404)
     * 
     * @param string $resource Resource type name
     * @return WP_REST_Response
     */
    public static function not_found(string $resource = 'Resource'): WP_REST_Response {
        return self::error(
            'NOT_FOUND',
            "{$resource} not found",
            404,
            "The requested {$resource} does not exist or has been deleted"
        );
    }
    
    /**
     * Unauthorized error (401)
     * 
     * @param string $message Error message
     * @return WP_REST_Response
     */
    public static function unauthorized(string $message = 'Authentication required'): WP_REST_Response {
        return self::error(
            'UNAUTHORIZED',
            $message,
            401,
            'Please provide valid authentication credentials'
        );
    }
    
    /**
     * Forbidden error (403)
     * 
     * @param string $message Error message
     * @return WP_REST_Response
     */
    public static function forbidden(string $message = 'Access denied'): WP_REST_Response {
        return self::error(
            'FORBIDDEN',
            $message,
            403,
            'You do not have permission to perform this action'
        );
    }
    
    /**
     * Conflict error (409)
     * 
     * @param string $message Error message
     * @param string|null $details Additional details
     * @return WP_REST_Response
     */
    public static function conflict(string $message, ?string $details = null): WP_REST_Response {
        return self::error('CONFLICT', $message, 409, $details);
    }
    
    /**
     * Rate limit exceeded error (429)
     * 
     * @param int $retry_after Seconds until retry allowed
     * @return WP_REST_Response
     */
    public static function rate_limited(int $retry_after = 60): WP_REST_Response {
        $response = self::error(
            'RATE_LIMIT_EXCEEDED',
            'Too many requests',
            429,
            "Please wait {$retry_after} seconds before making another request"
        );
        
        $response->header('Retry-After', (string) $retry_after);
        $response->header('X-RateLimit-Remaining', '0');
        
        return $response;
    }
    
    /**
     * Server error (500)
     * 
     * @param string $message Error message (generic for security)
     * @return WP_REST_Response
     */
    public static function server_error(string $message = 'An unexpected error occurred'): WP_REST_Response {
        return self::error(
            'INTERNAL_ERROR',
            $message,
            500,
            'Please try again later or contact support if the problem persists'
        );
    }
    
    /**
     * Convert WP_Error to standardized response
     * 
     * @param WP_Error $error WordPress error object
     * @return WP_REST_Response
     */
    public static function from_wp_error(WP_Error $error): WP_REST_Response {
        $code = $error->get_error_code();
        $message = $error->get_error_message();
        $data = $error->get_error_data();
        
        $status = 400;
        if (is_array($data) && isset($data['status'])) {
            $status = (int) $data['status'];
        }
        
        $field_errors = [];
        if (is_array($data) && isset($data['field_errors'])) {
            $field_errors = $data['field_errors'];
        }
        
        $details = null;
        if (is_array($data) && isset($data['details'])) {
            $details = $data['details'];
        }
        
        return self::error(strtoupper($code), $message, $status, $details, $field_errors);
    }
    
    /**
     * Legacy format response (for backward compatibility)
     * 
     * @param bool $success Success status
     * @param array $data Response data
     * @param int $status HTTP status
     * @return WP_REST_Response
     */
    public static function legacy(bool $success, array $data = [], int $status = 200): WP_REST_Response {
        return new WP_REST_Response(array_merge(['success' => $success], $data), $status);
    }
}
