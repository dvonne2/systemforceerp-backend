<?php
/**
 * SystemForce ERP REST API Schema Validation
 * 
 * Provides reusable schema definitions and validation for REST API endpoints
 * 
 * @package SystemForce_ERP
 * @since 5.3.3
 */

if (!defined('ABSPATH')) exit;

class SF_API_Schema {
    
    // =========================================================================
    // COMMON FIELD SCHEMAS
    // =========================================================================
    
    /**
     * Phone number field schema
     */
    public static function phone(bool $required = true): array {
        return [
            'required' => $required,
            'type' => 'string',
            'pattern' => '^(\+234|234|0)?[789][01]\d{8}$',
            'sanitize_callback' => [__CLASS__, 'sanitize_phone'],
            'validate_callback' => [__CLASS__, 'validate_phone'],
            'description' => __('Nigerian phone number', 'systemforce-erp')
        ];
    }
    
    /**
     * Email field schema
     */
    public static function email(bool $required = false): array {
        return [
            'required' => $required,
            'type' => 'string',
            'format' => 'email',
            'sanitize_callback' => 'sanitize_email',
            'validate_callback' => function($value) {
                return empty($value) || is_email($value);
            },
            'description' => __('Email address', 'systemforce-erp')
        ];
    }
    
    /**
     * Positive integer field schema
     */
    public static function positive_int(bool $required = true, int $min = 1): array {
        return [
            'required' => $required,
            'type' => 'integer',
            'minimum' => $min,
            'sanitize_callback' => 'absint',
            'validate_callback' => function($value) use ($min) {
                return is_numeric($value) && (int)$value >= $min;
            },
            'description' => __('Positive integer', 'systemforce-erp')
        ];
    }
    
    /**
     * Amount/money field schema
     */
    public static function amount(bool $required = true, float $min = 0): array {
        return [
            'required' => $required,
            'type' => 'number',
            'minimum' => $min,
            'sanitize_callback' => function($value) {
                return abs((float) $value);
            },
            'validate_callback' => function($value) use ($min) {
                return is_numeric($value) && (float)$value >= $min;
            },
            'description' => __('Amount in Naira', 'systemforce-erp')
        ];
    }
    
    /**
     * Date field schema (Y-m-d format)
     */
    public static function date(bool $required = false): array {
        return [
            'required' => $required,
            'type' => 'string',
            'format' => 'date',
            'pattern' => '^\d{4}-\d{2}-\d{2}$',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => [__CLASS__, 'validate_date'],
            'description' => __('Date in Y-m-d format', 'systemforce-erp')
        ];
    }
    
    /**
     * Datetime field schema
     */
    public static function datetime(bool $required = false): array {
        return [
            'required' => $required,
            'type' => 'string',
            'format' => 'date-time',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => [__CLASS__, 'validate_datetime'],
            'description' => __('ISO 8601 datetime', 'systemforce-erp')
        ];
    }
    
    /**
     * Enum/select field schema
     */
    public static function enum(array $allowed, bool $required = true, ?string $default = null): array {
        return [
            'required' => $required,
            'type' => 'string',
            'enum' => $allowed,
            'default' => $default ?? $allowed[0],
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => function($value) use ($allowed) {
                return in_array($value, $allowed);
            },
            'description' => sprintf(__('One of: %s', 'systemforce-erp'), implode(', ', $allowed))
        ];
    }
    
    /**
     * Text field schema
     */
    public static function text(bool $required = false, int $max_length = 255): array {
        return [
            'required' => $required,
            'type' => 'string',
            'maxLength' => $max_length,
            'sanitize_callback' => 'sanitize_text_field',
            'description' => __('Text field', 'systemforce-erp')
        ];
    }
    
    /**
     * Textarea field schema
     */
    public static function textarea(bool $required = false): array {
        return [
            'required' => $required,
            'type' => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
            'description' => __('Multi-line text', 'systemforce-erp')
        ];
    }
    
    /**
     * Boolean field schema
     */
    public static function boolean(bool $default = false): array {
        return [
            'type' => 'boolean',
            'default' => $default,
            'sanitize_callback' => function($value) {
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            },
            'description' => __('Boolean value', 'systemforce-erp')
        ];
    }
    
    /**
     * Array field schema
     */
    public static function array_of(array $item_schema, bool $required = false): array {
        return [
            'required' => $required,
            'type' => 'array',
            'items' => $item_schema,
            'validate_callback' => function($value) {
                return is_array($value);
            },
            'description' => __('Array of items', 'systemforce-erp')
        ];
    }
    
    /**
     * URL field schema
     */
    public static function url(bool $required = false, array $allowed_hosts = []): array {
        return [
            'required' => $required,
            'type' => 'string',
            'format' => 'uri',
            'sanitize_callback' => 'esc_url_raw',
            'validate_callback' => function($value) use ($allowed_hosts) {
                if (empty($value)) return true;
                if (!filter_var($value, FILTER_VALIDATE_URL)) return false;
                if (!empty($allowed_hosts)) {
                    $host = parse_url($value, PHP_URL_HOST);
                    return in_array($host, $allowed_hosts);
                }
                return true;
            },
            'description' => __('Valid URL', 'systemforce-erp')
        ];
    }
    
    // =========================================================================
    // COMPLEX SCHEMAS
    // =========================================================================
    
    /**
     * Order item schema
     */
    public static function order_item(): array {
        return [
            'type' => 'object',
            'properties' => [
                'product_id' => self::positive_int(true),
                'product_name' => self::text(false, 200),
                'quantity' => self::positive_int(true, 1),
                'unit_price' => self::amount(true, 0)
            ],
            'required' => ['product_id', 'quantity', 'unit_price']
        ];
    }
    
    /**
     * Address schema
     */
    public static function address(): array {
        return [
            'type' => 'object',
            'properties' => [
                'street' => self::textarea(true),
                'city' => self::text(false),
                'state' => self::text(true),
                'lga' => self::text(false),
                'landmark' => self::text(false)
            ],
            'required' => ['street', 'state']
        ];
    }
    
    /**
     * GPS coordinates schema
     */
    public static function gps(): array {
        return [
            'type' => 'object',
            'properties' => [
                'latitude' => [
                    'type' => 'number',
                    'minimum' => -90,
                    'maximum' => 90,
                    'validate_callback' => function($v) { return $v >= -90 && $v <= 90; }
                ],
                'longitude' => [
                    'type' => 'number',
                    'minimum' => -180,
                    'maximum' => 180,
                    'validate_callback' => function($v) { return $v >= -180 && $v <= 180; }
                ]
            ]
        ];
    }
    
    /**
     * Pagination schema
     */
    public static function pagination(): array {
        return [
            'page' => [
                'type' => 'integer',
                'minimum' => 1,
                'default' => 1,
                'sanitize_callback' => 'absint'
            ],
            'per_page' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 100,
                'default' => 20,
                'sanitize_callback' => function($v) { return min(100, max(1, absint($v))); }
            ],
            'order' => self::enum(['asc', 'desc'], false, 'desc'),
            'orderby' => self::text(false)
        ];
    }
    
    /**
     * Date range filter schema
     */
    public static function date_range(): array {
        return [
            'start_date' => self::date(false),
            'end_date' => self::date(false)
        ];
    }
    
    // =========================================================================
    // COMPLETE ENDPOINT SCHEMAS
    // =========================================================================
    
    /**
     * Create order endpoint schema
     */
    public static function create_order(): array {
        return [
            'customer_phone' => self::phone(true),
            'customer_name' => self::text(true, 100),
            'customer_email' => self::email(false),
            'items' => self::array_of(self::order_item(), true),
            'shipping_address' => self::textarea(true),
            'shipping_state' => self::text(true, 50),
            'shipping_lga' => self::text(false, 100),
            'shipping_landmark' => self::text(false, 200),
            'payment_method' => self::enum(['cod', 'transfer', 'pos', 'online'], true, 'cod'),
            'shipping_fee' => self::amount(false, 0),
            'discount' => self::amount(false, 0),
            'notes' => self::textarea(false)
        ];
    }
    
    /**
     * Create lead endpoint schema
     */
    public static function create_lead(): array {
        return [
            'phone' => self::phone(true),
            'name' => self::text(false, 100),
            'email' => self::email(false),
            'source' => self::text(false, 50),
            'utm_source' => self::text(false, 100),
            'utm_medium' => self::text(false, 100),
            'utm_campaign' => self::text(false, 100)
        ];
    }
    
    /**
     * Create DA endpoint schema
     */
    public static function create_da(): array {
        return [
            'user_id' => self::positive_int(true),
            'full_name' => self::text(true, 100),
            'phone' => self::phone(true),
            'email' => self::email(false),
            'state' => self::text(true, 50),
            'lgas' => self::array_of(['type' => 'string'], false),
            'max_daily_orders' => self::positive_int(false, 1),
            'cash_liability_limit' => self::amount(false, 0)
        ];
    }
    
    /**
     * Submit remittance endpoint schema
     */
    public static function submit_remittance(): array {
        return [
            'order_ids' => self::array_of(['type' => 'integer', 'minimum' => 1], true),
            'actual_amount' => self::amount(true, 0),
            'payment_method' => self::enum(['cash', 'transfer', 'pos'], true),
            'reference' => self::text(false, 100),
            'notes' => self::textarea(false)
        ];
    }
    
    /**
     * Create payroll batch endpoint schema
     */
    public static function create_payroll_batch(): array {
        return [
            'period_start' => self::date(true),
            'period_end' => self::date(true),
            'notes' => self::textarea(false)
        ];
    }
    
    // =========================================================================
    // VALIDATION CALLBACKS
    // =========================================================================
    
    /**
     * Validate phone number
     */
    public static function validate_phone($value): bool {
        if (empty($value)) return false;
        $cleaned = preg_replace('/[^0-9]/', '', $value);
        return strlen($cleaned) >= 10 && strlen($cleaned) <= 14;
    }
    
    /**
     * Sanitize phone number
     */
    public static function sanitize_phone($value): string {
        return preg_replace('/[^0-9+]/', '', $value);
    }
    
    /**
     * Validate date
     */
    public static function validate_date($value): bool {
        if (empty($value)) return true;
        $d = DateTime::createFromFormat('Y-m-d', $value);
        return $d && $d->format('Y-m-d') === $value;
    }
    
    /**
     * Validate datetime
     */
    public static function validate_datetime($value): bool {
        if (empty($value)) return true;
        return strtotime($value) !== false;
    }
    
    /**
     * Validate future date
     */
    public static function validate_future_date($value): bool {
        if (empty($value)) return true;
        return strtotime($value) > time();
    }
    
    // =========================================================================
    // HELPER METHODS
    // =========================================================================
    
    /**
     * Apply schema to REST route registration
     */
    public static function apply_schema(array $route_args, array $schema): array {
        $route_args['args'] = array_merge($route_args['args'] ?? [], $schema);
        return $route_args;
    }
    
    /**
     * Get schema as JSON Schema format (for documentation)
     */
    public static function to_json_schema(array $schema): array {
        return [
            '$schema' => 'http://json-schema.org/draft-07/schema#',
            'type' => 'object',
            'properties' => $schema,
            'required' => array_keys(array_filter($schema, fn($s) => $s['required'] ?? false))
        ];
    }
}
