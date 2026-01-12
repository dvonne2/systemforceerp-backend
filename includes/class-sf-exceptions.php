<?php
/**
 * SystemForce ERP Exception Handler
 * 
 * Provides structured exception handling with logging
 * 
 * @package SystemForce_ERP
 * @since 5.4.0
 */

if (!defined('ABSPATH')) exit;

/**
 * Base exception for SystemForce ERP
 */
class SF_Exception extends Exception {
    
    /** @var string Error code */
    protected string $error_code;
    
    /** @var array Additional context */
    protected array $context = [];
    
    /** @var int HTTP status code */
    protected int $http_status = 500;
    
    /**
     * Constructor
     *
     * @param string     $message    Error message
     * @param string     $error_code Error code
     * @param array      $context    Additional context
     * @param int        $http_status HTTP status code
     * @param \Throwable|null $previous Previous exception
     */
    public function __construct(
        string $message,
        string $error_code = 'error',
        array $context = [],
        int $http_status = 500,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->error_code = $error_code;
        $this->context = $context;
        $this->http_status = $http_status;
    }
    
    /**
     * Get error code
     *
     * @return string
     */
    public function getErrorCode(): string {
        return $this->error_code;
    }
    
    /**
     * Get context
     *
     * @return array
     */
    public function getContext(): array {
        return $this->context;
    }
    
    /**
     * Get HTTP status
     *
     * @return int
     */
    public function getHttpStatus(): int {
        return $this->http_status;
    }
    
    /**
     * Convert to WP_Error
     *
     * @return WP_Error
     */
    public function toWPError(): WP_Error {
        return new WP_Error(
            $this->error_code,
            $this->getMessage(),
            [
                'status' => $this->http_status,
                'context' => $this->context
            ]
        );
    }
    
    /**
     * Convert to REST response
     *
     * @return WP_REST_Response
     */
    public function toRestResponse(): WP_REST_Response {
        return new WP_REST_Response([
            'code' => $this->error_code,
            'message' => $this->getMessage(),
            'data' => $this->context
        ], $this->http_status);
    }
    
    /**
     * Log the exception
     *
     * @return void
     */
    public function log(): void {
        SF_Logger::error($this->getMessage(), array_merge($this->context, [
            'code' => $this->error_code,
            'file' => $this->getFile(),
            'line' => $this->getLine(),
            'trace' => $this->getTraceAsString()
        ]));
    }
}

/**
 * Validation exception
 */
class SF_Validation_Exception extends SF_Exception {
    
    /** @var array Validation errors */
    protected array $errors = [];
    
    /**
     * Constructor
     *
     * @param array  $errors  Validation errors
     * @param string $message Custom message
     */
    public function __construct(array $errors, string $message = '') {
        $this->errors = $errors;
        $message = $message ?: __('Validation failed', 'systemforce-erp');
        
        parent::__construct($message, 'validation_error', ['errors' => $errors], 400);
    }
    
    /**
     * Get validation errors
     *
     * @return array
     */
    public function getErrors(): array {
        return $this->errors;
    }
}

/**
 * Authentication exception
 */
class SF_Auth_Exception extends SF_Exception {
    
    /**
     * Constructor
     *
     * @param string $message Custom message
     */
    public function __construct(string $message = '') {
        $message = $message ?: __('Authentication required', 'systemforce-erp');
        parent::__construct($message, 'unauthorized', [], 401);
    }
}

/**
 * Authorization exception
 */
class SF_Forbidden_Exception extends SF_Exception {
    
    /**
     * Constructor
     *
     * @param string $message Custom message
     */
    public function __construct(string $message = '') {
        $message = $message ?: __('Access denied', 'systemforce-erp');
        parent::__construct($message, 'forbidden', [], 403);
    }
}

/**
 * Not found exception
 */
class SF_Not_Found_Exception extends SF_Exception {
    
    /**
     * Constructor
     *
     * @param string $resource Resource type
     * @param mixed  $id       Resource ID
     */
    public function __construct(string $resource, $id = null) {
        $message = $id 
            ? sprintf(__('%s with ID %s not found', 'systemforce-erp'), $resource, $id)
            : sprintf(__('%s not found', 'systemforce-erp'), $resource);
        
        parent::__construct($message, 'not_found', ['resource' => $resource, 'id' => $id], 404);
    }
}

/**
 * Rate limit exception
 */
class SF_Rate_Limit_Exception extends SF_Exception {
    
    /**
     * Constructor
     *
     * @param int $retry_after Seconds until retry allowed
     */
    public function __construct(int $retry_after = 60) {
        $message = sprintf(
            __('Rate limit exceeded. Please try again in %d seconds.', 'systemforce-erp'),
            $retry_after
        );
        
        parent::__construct($message, 'rate_limited', ['retry_after' => $retry_after], 429);
    }
}

/**
 * Business logic exception
 */
class SF_Business_Exception extends SF_Exception {
    
    /**
     * Constructor
     *
     * @param string $message Error message
     * @param string $code    Error code
     * @param array  $context Context
     */
    public function __construct(string $message, string $code = 'business_error', array $context = []) {
        parent::__construct($message, $code, $context, 422);
    }
}

/**
 * Global exception handler
 */
class SF_Exception_Handler {
    
    /**
     * Handle exception
     *
     * @param \Throwable $e Exception
     * @return WP_Error
     */
    public static function handle(\Throwable $e): WP_Error {
        // Log the exception
        if ($e instanceof SF_Exception) {
            $e->log();
            return $e->toWPError();
        }
        
        // Log unexpected exceptions
        SF_Logger::critical('Unexpected exception', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return new WP_Error(
            'internal_error',
            __('An unexpected error occurred', 'systemforce-erp'),
            ['status' => 500]
        );
    }
    
    /**
     * Handle exception for REST API
     *
     * @param \Throwable $e Exception
     * @return WP_REST_Response
     */
    public static function handleRest(\Throwable $e): WP_REST_Response {
        if ($e instanceof SF_Exception) {
            $e->log();
            return $e->toRestResponse();
        }
        
        SF_Logger::critical('Unexpected REST exception', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        
        return new WP_REST_Response([
            'code' => 'internal_error',
            'message' => __('An unexpected error occurred', 'systemforce-erp')
        ], 500);
    }
    
    /**
     * Try-catch wrapper for callbacks
     *
     * @param callable $callback Callback to execute
     * @param mixed    $default  Default value on error
     * @return mixed
     */
    public static function try(callable $callback, $default = null) {
        try {
            return $callback();
        } catch (\Throwable $e) {
            self::handle($e);
            return $default;
        }
    }
}
