<?php
/**
 * SystemForce ERP Input Validator
 * 
 * Handles request validation with field-level error reporting
 * Supports Laravel-style validation rules
 * 
 * @package SystemForce_ERP
 * @since 4.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Validator {
    
    /** @var array Validation errors */
    private array $errors = [];
    
    /** @var array Data being validated */
    private array $data = [];
    
    /**
     * Validate data against rules
     * 
     * @param array $data Data to validate
     * @param array $rules Validation rules
     * @return bool True if valid
     */
    public function validate(array $data, array $rules): bool {
        $this->errors = [];
        $this->data = $data;
        
        foreach ($rules as $field => $rule_string) {
            $rules_array = is_array($rule_string) ? $rule_string : explode('|', $rule_string);
            $value = $this->get_nested_value($data, $field);
            
            foreach ($rules_array as $rule) {
                $this->apply_rule($field, $value, $rule);
            }
        }
        
        return empty($this->errors);
    }
    
    /**
     * Get validation errors
     * 
     * @return array Errors by field
     */
    public function get_errors(): array {
        return $this->errors;
    }
    
    /**
     * Get formatted field errors for API response
     * 
     * @return array Array of error objects
     */
    public function get_field_errors(): array {
        $field_errors = [];
        
        foreach ($this->errors as $field => $messages) {
            foreach ($messages as $error) {
                $field_errors[] = [
                    'field' => $field,
                    'code' => $error['code'],
                    'message' => $error['message'],
                ];
                if (!empty($error['params'])) {
                    $field_errors[count($field_errors) - 1]['params'] = $error['params'];
                }
            }
        }
        
        return $field_errors;
    }
    
    /**
     * Apply a validation rule
     */
    private function apply_rule(string $field, $value, string $rule): void {
        $parts = explode(':', $rule, 2);
        $rule_name = $parts[0];
        $params = isset($parts[1]) ? explode(',', $parts[1]) : [];
        
        // Skip validation for nullable empty values (except required)
        if ($rule_name !== 'required' && ($value === null || $value === '')) {
            return;
        }
        
        $method = 'rule_' . $rule_name;
        
        if (method_exists($this, $method)) {
            $this->$method($field, $value, $params);
        }
    }
    
    /**
     * Add validation error
     */
    private function add_error(string $field, string $code, string $message, array $params = []): void {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = [];
        }
        
        $this->errors[$field][] = [
            'code' => $code,
            'message' => $message,
            'params' => $params,
        ];
    }
    
    /**
     * Get nested value using dot notation
     */
    private function get_nested_value(array $data, string $key) {
        $keys = explode('.', $key);
        $value = $data;
        
        foreach ($keys as $k) {
            if (is_numeric($k)) {
                $k = (int) $k;
            }
            
            if (!is_array($value) || !array_key_exists($k, $value)) {
                return null;
            }
            
            $value = $value[$k];
        }
        
        return $value;
    }
    
    /**
     * Humanize field name
     */
    private function humanize(string $field): string {
        $field = preg_replace('/\.\d+\./', ' ', $field);
        $field = str_replace(['.', '_'], ' ', $field);
        return ucfirst(trim($field));
    }
    
    // ==================== VALIDATION RULES ====================
    
    private function rule_required(string $field, $value, array $params): void {
        if ($value === null || $value === '' || (is_array($value) && empty($value))) {
            $this->add_error($field, 'REQUIRED', "{$this->humanize($field)} is required");
        }
    }
    
    private function rule_required_if(string $field, $value, array $params): void {
        if (count($params) < 2) return;
        
        $other_field = $params[0];
        $other_value = $params[1];
        $actual = $this->get_nested_value($this->data, $other_field);
        
        if ($actual == $other_value && ($value === null || $value === '')) {
            $this->add_error($field, 'REQUIRED_IF', "{$this->humanize($field)} is required when {$this->humanize($other_field)} is {$other_value}");
        }
    }
    
    private function rule_string(string $field, $value, array $params): void {
        if (!is_string($value)) {
            $this->add_error($field, 'INVALID_TYPE', "{$this->humanize($field)} must be a string");
        }
    }
    
    private function rule_integer(string $field, $value, array $params): void {
        if (!is_numeric($value) || (int) $value != $value) {
            $this->add_error($field, 'INVALID_TYPE', "{$this->humanize($field)} must be an integer");
        }
    }
    
    private function rule_numeric(string $field, $value, array $params): void {
        if (!is_numeric($value)) {
            $this->add_error($field, 'INVALID_TYPE', "{$this->humanize($field)} must be a number");
        }
    }
    
    private function rule_boolean(string $field, $value, array $params): void {
        $valid = [true, false, 0, 1, '0', '1', 'true', 'false'];
        if (!in_array($value, $valid, true)) {
            $this->add_error($field, 'INVALID_TYPE', "{$this->humanize($field)} must be a boolean");
        }
    }
    
    private function rule_array(string $field, $value, array $params): void {
        if (!is_array($value)) {
            $this->add_error($field, 'INVALID_TYPE', "{$this->humanize($field)} must be an array");
        }
    }
    
    private function rule_email(string $field, $value, array $params): void {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->add_error($field, 'INVALID_FORMAT', "{$this->humanize($field)} must be a valid email address");
        }
    }
    
    private function rule_url(string $field, $value, array $params): void {
        if (!filter_var($value, FILTER_VALIDATE_URL)) {
            $this->add_error($field, 'INVALID_FORMAT', "{$this->humanize($field)} must be a valid URL");
        }
    }
    
    private function rule_date(string $field, $value, array $params): void {
        $format = $params[0] ?? 'Y-m-d';
        $date = DateTime::createFromFormat($format, $value);
        
        if (!$date || $date->format($format) !== $value) {
            $this->add_error($field, 'INVALID_FORMAT', "{$this->humanize($field)} must be a valid date");
        }
    }
    
    private function rule_regex(string $field, $value, array $params): void {
        $pattern = $params[0] ?? '';
        
        if (!preg_match($pattern, $value)) {
            $this->add_error($field, 'INVALID_FORMAT', "{$this->humanize($field)} format is invalid");
        }
    }
    
    private function rule_min(string $field, $value, array $params): void {
        $min = (float) ($params[0] ?? 0);
        
        if (is_string($value) && strlen($value) < $min) {
            $this->add_error($field, 'MIN_LENGTH', "{$this->humanize($field)} must be at least {$min} characters", ['min' => $min]);
        } elseif (is_numeric($value) && (float) $value < $min) {
            $this->add_error($field, 'MIN_VALUE', "{$this->humanize($field)} must be at least {$min}", ['min' => $min]);
        } elseif (is_array($value) && count($value) < $min) {
            $this->add_error($field, 'MIN_ITEMS', "{$this->humanize($field)} must have at least {$min} items", ['min' => $min]);
        }
    }
    
    private function rule_max(string $field, $value, array $params): void {
        $max = (float) ($params[0] ?? 0);
        
        if (is_string($value) && strlen($value) > $max) {
            $this->add_error($field, 'MAX_LENGTH', "{$this->humanize($field)} must not exceed {$max} characters", ['max' => $max]);
        } elseif (is_numeric($value) && (float) $value > $max) {
            $this->add_error($field, 'MAX_VALUE', "{$this->humanize($field)} must not exceed {$max}", ['max' => $max]);
        } elseif (is_array($value) && count($value) > $max) {
            $this->add_error($field, 'MAX_ITEMS', "{$this->humanize($field)} must not have more than {$max} items", ['max' => $max]);
        }
    }
    
    private function rule_between(string $field, $value, array $params): void {
        $min = (float) ($params[0] ?? 0);
        $max = (float) ($params[1] ?? 0);
        
        $this->rule_min($field, $value, [$min]);
        $this->rule_max($field, $value, [$max]);
    }
    
    private function rule_in(string $field, $value, array $params): void {
        if (!in_array($value, $params, true) && !in_array((string) $value, $params, true)) {
            $this->add_error($field, 'INVALID_OPTION', "{$this->humanize($field)} must be one of: " . implode(', ', $params), ['allowed' => $params]);
        }
    }
    
    private function rule_not_in(string $field, $value, array $params): void {
        if (in_array($value, $params, true)) {
            $this->add_error($field, 'INVALID_OPTION', "{$this->humanize($field)} is not allowed");
        }
    }
    
    private function rule_exists(string $field, $value, array $params): void {
        global $wpdb;
        
        $table = $params[0] ?? null;
        $column = $params[1] ?? 'id';
        
        if (!$table) return;
        
        $full_table = strpos($table, $wpdb->prefix) === 0 ? $table : $wpdb->prefix . $table;
        
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$full_table} WHERE {$column} = %s",
            $value
        ));
        
        if (!$exists) {
            $this->add_error($field, 'NOT_EXISTS', "The selected {$this->humanize($field)} does not exist");
        }
    }
    
    private function rule_unique(string $field, $value, array $params): void {
        global $wpdb;
        
        $table = $params[0] ?? null;
        $column = $params[1] ?? $field;
        $except_id = $params[2] ?? null;
        
        if (!$table) return;
        
        $full_table = strpos($table, $wpdb->prefix) === 0 ? $table : $wpdb->prefix . $table;
        
        $query = "SELECT COUNT(*) FROM {$full_table} WHERE {$column} = %s";
        $query_params = [$value];
        
        if ($except_id) {
            $query .= " AND id != %d";
            $query_params[] = $except_id;
        }
        
        $exists = $wpdb->get_var($wpdb->prepare($query, ...$query_params));
        
        if ($exists) {
            $this->add_error($field, 'NOT_UNIQUE', "{$this->humanize($field)} already exists");
        }
    }
    
    private function rule_phone(string $field, $value, array $params): void {
        // Nigerian phone format: +234..., 0..., 234...
        $cleaned = preg_replace('/[\s\-\(\)]/', '', $value);
        $pattern = '/^(\+?234|0)?[789]\d{9}$/';
        
        if (!preg_match($pattern, $cleaned)) {
            $this->add_error($field, 'INVALID_FORMAT', "{$this->humanize($field)} must be a valid Nigerian phone number");
        }
    }
    
    private function rule_nullable(string $field, $value, array $params): void {
        // This rule allows null/empty values - handled in apply_rule
    }
    
    // ==================== SANITIZATION METHODS ====================
    
    /**
     * Sanitize string input
     */
    public static function sanitize_string($value): string {
        return sanitize_text_field($value ?? '');
    }
    
    /**
     * Sanitize email input
     */
    public static function sanitize_email($value): string {
        return sanitize_email($value ?? '');
    }
    
    /**
     * Sanitize textarea input
     */
    public static function sanitize_textarea($value): string {
        return sanitize_textarea_field($value ?? '');
    }
    
    /**
     * Sanitize integer input
     */
    public static function sanitize_int($value): int {
        return (int) $value;
    }
    
    /**
     * Sanitize float input
     */
    public static function sanitize_float($value): float {
        return (float) $value;
    }
    
    /**
     * Sanitize boolean input
     */
    public static function sanitize_bool($value): bool {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
    
    /**
     * Sanitize phone number (Nigerian format)
     */
    public static function sanitize_phone($value): string {
        $phone = preg_replace('/[\s\-\(\)]/', '', $value ?? '');
        
        // Normalize to +234 format
        if (preg_match('/^0([789]\d{9})$/', $phone, $matches)) {
            return '+234' . $matches[1];
        }
        if (preg_match('/^234([789]\d{9})$/', $phone, $matches)) {
            return '+234' . $matches[1];
        }
        if (preg_match('/^\+234([789]\d{9})$/', $phone)) {
            return $phone;
        }
        
        return $phone;
    }
    
    /**
     * Sanitize array of items
     */
    public static function sanitize_array(array $value, string $type = 'string'): array {
        return array_map(function($item) use ($type) {
            return match ($type) {
                'int' => self::sanitize_int($item),
                'float' => self::sanitize_float($item),
                'email' => self::sanitize_email($item),
                'phone' => self::sanitize_phone($item),
                default => self::sanitize_string($item),
            };
        }, $value);
    }
    
    /**
     * Safely decode JSON with error handling
     * 
     * @param string $json JSON string to decode
     * @param mixed $default Default value if decode fails
     * @param bool $assoc Return associative array
     * @return mixed Decoded value or default
     */
    public static function safe_json_decode($json, $default = null, bool $assoc = true) {
        if (!is_string($json) || empty($json)) {
            return $default;
        }
        
        $decoded = json_decode($json, $assoc);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('SF_Validator: JSON decode error: ' . json_last_error_msg() . ' for: ' . substr($json, 0, 100));
            }
            return $default;
        }
        
        return $decoded;
    }
    
    /**
     * Validate JSON string
     * 
     * @param string $json JSON string to validate
     * @return bool True if valid JSON
     */
    public static function is_valid_json($json): bool {
        if (!is_string($json) || empty($json)) {
            return false;
        }
        
        json_decode($json);
        return json_last_error() === JSON_ERROR_NONE;
    }
    
    /**
     * Sanitize and validate POST JSON input
     * 
     * @param string $key POST key containing JSON
     * @param mixed $default Default value if invalid
     * @return mixed Decoded JSON or default
     */
    public static function sanitize_json_input(string $key, $default = []) {
        if (!isset($_POST[$key])) {
            return $default;
        }
        
        $json = stripslashes($_POST[$key]);
        return self::safe_json_decode($json, $default);
    }
}
