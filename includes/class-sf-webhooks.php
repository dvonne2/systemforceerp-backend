<?php
/**
 * SystemForce ERP Webhooks - Multi-Tenant
 * 
 * Handles incoming webhook data from external forms (Gravity Forms, Elementor, WPForms, etc.)
 * Each tenant gets a unique webhook URL with automatic field mapping.
 * 
 * @version 1.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Webhooks {
    
    /**
     * Common field name mappings for auto-detection
     * Maps common form field names to our database fields
     */
    private static $field_mappings = array(
        'name' => array('name', 'full_name', 'customer_name', 'fullname', 'your-name', 'client_name', 'buyer_name', 'customer-name'),
        'phone' => array('phone', 'phone_number', 'tel', 'telephone', 'mobile', 'your-phone', 'cell', 'phone-number', 'mobile_number', 'whatsapp', 'whatsapp_number'),
        'email' => array('email', 'email_address', 'your-email', 'customer_email', 'mail', 'e-mail'),
        'address' => array('address', 'delivery_address', 'shipping_address', 'your-address', 'street_address', 'full_address', 'customer_address'),
        'state' => array('state', 'region', 'province', 'your-state', 'delivery_state'),
        'lga' => array('lga', 'city', 'local_government', 'area', 'your-lga', 'local_govt', 'district'),
        'landmark' => array('landmark', 'nearest_landmark', 'directions', 'your-landmark', 'bus_stop', 'busstop'),
        'package' => array('package', 'product', 'selected_package', 'plan', 'bundle', 'item', 'order_item', 'package_name'),
        'amount' => array('amount', 'price', 'total', 'order_total', 'total_amount', 'package_price'),
        'quantity' => array('quantity', 'qty', 'units', 'number_of_items'),
        'alt_phone' => array('alt_phone', 'alternative_phone', 'second_phone', 'backup_phone'),
        'notes' => array('notes', 'order_notes', 'comments', 'additional_info', 'message', 'your-message'),
    );
    
    /**
     * Generate a unique webhook code for a tenant
     */
    public static function generate_webhook_code($tenant_id, $prefix = '') {
        $prefix = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $prefix));
        $prefix = $prefix ? substr($prefix, 0, 6) : 'wh';
        $unique = substr(md5($tenant_id . time() . wp_rand()), 0, 8);
        return $prefix . '-' . $unique;
    }
    
    /**
     * Get or create webhook for a tenant
     */
    public static function get_or_create_webhook($tenant_id) {
        global $wpdb;
        
        // Check if webhook exists
        $webhook = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_webhooks WHERE tenant_id = %d AND status = 'active' LIMIT 1",
            $tenant_id
        ));
        
        if ($webhook) {
            return $webhook;
        }
        
        // Get tenant info for prefix
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT name, slug FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        $prefix = $tenant ? preg_replace('/[^a-zA-Z]/', '', $tenant->slug) : 'wh';
        $prefix = substr($prefix, 0, 3);
        
        // Create new webhook
        $webhook_code = self::generate_webhook_code($tenant_id, $prefix);
        $api_key = 'sk_live_' . wp_generate_password(32, false);
        
        $wpdb->insert($wpdb->prefix . 'sf_webhooks', array(
            'tenant_id' => $tenant_id,
            'tenant_name' => $tenant ? $tenant->name : 'Tenant ' . $tenant_id,
            'webhook_code' => $webhook_code,
            'webhook_url' => rest_url("systemforce/v1/webhook/{$webhook_code}"),
            'api_key' => $api_key,
            'field_mappings' => json_encode(array()),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ));
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_webhooks WHERE id = %d",
            $wpdb->insert_id
        ));
    }
    
    /**
     * Get webhook by code
     */
    public static function get_by_code($webhook_code) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_webhooks WHERE webhook_code = %s AND status = 'active'",
            $webhook_code
        ));
    }
    
    /**
     * Map incoming form data to our database fields
     */
    public static function map_fields($data, $custom_mappings = array()) {
        $mapped = array();
        $custom_mappings = is_string($custom_mappings) ? json_decode($custom_mappings, true) : $custom_mappings;
        $custom_mappings = is_array($custom_mappings) ? $custom_mappings : array();
        
        // Flatten nested arrays (some forms send data nested)
        $flat_data = self::flatten_array($data);
        
        foreach ($flat_data as $key => $value) {
            $key_lower = strtolower(str_replace(array('-', '_', ' '), '_', $key));
            
            // Check custom mappings first
            if (isset($custom_mappings[$key]) || isset($custom_mappings[$key_lower])) {
                $target = $custom_mappings[$key] ?? $custom_mappings[$key_lower];
                $mapped[$target] = $value;
                continue;
            }
            
            // Try auto-mapping
            foreach (self::$field_mappings as $our_field => $possible_names) {
                foreach ($possible_names as $possible_name) {
                    if ($key_lower === $possible_name || strpos($key_lower, $possible_name) !== false) {
                        $mapped[$our_field] = $value;
                        break 2;
                    }
                }
            }
            
            // If no mapping found, store in raw_data
            if (!isset($mapped[$key_lower])) {
                if (!isset($mapped['raw_data'])) {
                    $mapped['raw_data'] = array();
                }
                $mapped['raw_data'][$key] = $value;
            }
        }
        
        return $mapped;
    }
    
    /**
     * Flatten nested array
     */
    private static function flatten_array($array, $prefix = '') {
        $result = array();
        foreach ($array as $key => $value) {
            $new_key = $prefix ? $prefix . '_' . $key : $key;
            if (is_array($value) && !self::is_sequential($value)) {
                $result = array_merge($result, self::flatten_array($value, $new_key));
            } else {
                $result[$new_key] = $value;
            }
        }
        return $result;
    }
    
    /**
     * Check if array is sequential (not associative)
     */
    private static function is_sequential($array) {
        if (!is_array($array)) return false;
        return array_keys($array) === range(0, count($array) - 1);
    }
    
    /**
     * Process incoming webhook
     */
    public static function process($webhook_code, $data) {
        global $wpdb;
        
        // Get webhook config
        $webhook = self::get_by_code($webhook_code);
        if (!$webhook) {
            return array(
                'success' => false,
                'error' => 'Invalid webhook code',
                'code' => 'INVALID_WEBHOOK'
            );
        }
        
        // Update request count
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_webhooks SET requests_count = requests_count + 1, last_request_at = %s WHERE id = %d",
            current_time('mysql'),
            $webhook->id
        ));
        
        // Determine event type (partial capture vs full submit)
        $event_type = isset($data['event_type']) ? $data['event_type'] : 'submit';
        $is_partial = ($event_type === 'partial');
        
        // Map fields
        $mapped = self::map_fields($data, $webhook->field_mappings);
        
        // Validate required fields (at minimum, we need phone)
        if (empty($mapped['phone'])) {
            // Log the failed attempt
            self::log_request($webhook->tenant_id, $webhook_code, $data, 'error', 'Missing phone number');
            
            return array(
                'success' => false,
                'error' => 'Phone number is required',
                'code' => 'MISSING_PHONE'
            );
        }
        
        // Clean phone number
        $phone = preg_replace('/[^0-9]/', '', $mapped['phone']);
        if (strlen($phone) < 10) {
            self::log_request($webhook->tenant_id, $webhook_code, $data, 'error', 'Invalid phone number');
            
            return array(
                'success' => false,
                'error' => 'Invalid phone number',
                'code' => 'INVALID_PHONE'
            );
        }
        
        // Get order prefix from data or webhook config
        $order_prefix = !empty($data['order_prefix']) ? $data['order_prefix'] : ($webhook->order_prefix ?: 'ORD');
        
        // Determine progress based on what data we have
        $progress = 'phone_captured';
        if (!empty($mapped['name'])) {
            $progress = 'name_captured';
        }
        if (!empty($mapped['package']) || !empty($mapped['amount'])) {
            $progress = 'package_selected';
        }
        if (!empty($mapped['address']) && !empty($mapped['state'])) {
            $progress = 'address_captured';
        }
        
        // If this is a form submit (not partial), mark as completed
        if (!$is_partial && !empty($mapped['address'])) {
            $progress = 'completed';
        }
        
        // Extract UTM parameters
        $utm_source = $mapped['utm_source'] ?? $data['utm_source'] ?? null;
        $utm_medium = $mapped['utm_medium'] ?? $data['utm_medium'] ?? null;
        $utm_campaign = $mapped['utm_campaign'] ?? $data['utm_campaign'] ?? null;
        
        // Check if lead already exists with this phone
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, order_id, status, progress FROM {$wpdb->prefix}sf_partial_leads 
             WHERE tenant_id = %d AND phone = %s 
             ORDER BY created_at DESC LIMIT 1",
            $webhook->tenant_id,
            $phone
        ));
        
        if ($existing && $existing->status !== 'converted') {
            // Determine new progress (only upgrade, never downgrade)
            $progress_order = array('phone_captured' => 1, 'name_captured' => 2, 'package_selected' => 3, 'address_captured' => 4, 'completed' => 5);
            $current_progress_level = $progress_order[$existing->progress] ?? 1;
            $new_progress_level = $progress_order[$progress] ?? 1;
            $final_progress = ($new_progress_level > $current_progress_level) ? $progress : $existing->progress;
            
            // If this is a submit event, upgrade to completed
            if (!$is_partial && $final_progress !== 'completed') {
                $final_progress = 'completed';
            }
            
            // Update existing lead
            $update_data = array(
                'progress' => $final_progress,
                'updated_at' => current_time('mysql'),
            );
            
            // Only update fields if they have values (don't overwrite with empty)
            if (!empty($mapped['name'])) $update_data['name'] = $mapped['name'];
            if (!empty($mapped['email'])) $update_data['email'] = $mapped['email'];
            if (!empty($mapped['package'])) $update_data['package'] = json_encode($mapped['package']);
            if (!empty($mapped['address'])) $update_data['address'] = $mapped['address'];
            if (!empty($mapped['state'])) $update_data['state'] = $mapped['state'];
            if (!empty($mapped['lga'])) $update_data['lga'] = $mapped['lga'];
            if (!empty($mapped['landmark'])) $update_data['landmark'] = $mapped['landmark'];
            if (!empty($mapped['amount'])) $update_data['amount'] = $mapped['amount'];
            
            // If submit event, mark status as complete
            if (!$is_partial) {
                $update_data['status'] = 'complete';
            }
            
            // Store raw data
            $existing_raw = json_decode($existing->raw_data ?? '{}', true) ?: array();
            $new_raw = $mapped['raw_data'] ?? array();
            $update_data['raw_data'] = json_encode(array_merge($existing_raw, $new_raw));
            
            $wpdb->update(
                $wpdb->prefix . 'sf_partial_leads',
                $update_data,
                array('id' => $existing->id)
            );
            
            $action_msg = $is_partial ? 'Updated partial lead' : 'Completed lead (form submitted)';
            self::log_request($webhook->tenant_id, $webhook_code, $data, 'success', $action_msg);
            
            return array(
                'success' => true,
                'lead_id' => $existing->id,
                'order_id' => $existing->order_id,
                'action' => 'updated',
                'event_type' => $event_type,
                'progress' => $final_progress,
                'message' => $action_msg
            );
        }
        
        // Generate order ID for new lead
        $order_id = self::generate_order_id($webhook->tenant_id, $order_prefix);
        
        // Determine initial status
        $status = $is_partial ? 'partial' : 'complete';
        
        // Create new partial lead
        $wpdb->insert($wpdb->prefix . 'sf_partial_leads', array(
            'tenant_id' => $webhook->tenant_id,
            'order_id' => $order_id,
            'name' => $mapped['name'] ?? null,
            'phone' => $phone,
            'email' => $mapped['email'] ?? null,
            'package' => !empty($mapped['package']) ? json_encode($mapped['package']) : null,
            'address' => $mapped['address'] ?? null,
            'state' => $mapped['state'] ?? null,
            'lga' => $mapped['lga'] ?? null,
            'landmark' => $mapped['landmark'] ?? null,
            'amount' => $mapped['amount'] ?? null,
            'status' => $status,
            'progress' => $is_partial ? $progress : 'completed',
            'source' => $data['source'] ?? 'webhook',
            'utm_source' => $utm_source,
            'utm_medium' => $utm_medium,
            'utm_campaign' => $utm_campaign,
            'raw_data' => json_encode(array_merge(
                $mapped['raw_data'] ?? array(),
                array(
                    'page_url' => $data['page_url'] ?? null,
                    'page_title' => $data['page_title'] ?? null,
                    'referrer' => $data['referrer'] ?? null,
                    'session_id' => $data['session_id'] ?? null,
                    'site_url' => $data['site_url'] ?? null,
                    'site_name' => $data['site_name'] ?? null,
                )
            )),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ));
        
        $lead_id = $wpdb->insert_id;
        
        $action_msg = $is_partial ? 'Created partial lead' : 'Created complete lead (form submitted)';
        self::log_request($webhook->tenant_id, $webhook_code, $data, 'success', $action_msg);
        
        return array(
            'success' => true,
            'lead_id' => $lead_id,
            'order_id' => $order_id,
            'action' => 'created',
            'event_type' => $event_type,
            'progress' => $is_partial ? $progress : 'completed',
            'message' => $action_msg
        );
    }
    
    /**
     * Generate unique order ID
     */
    public static function generate_order_id($tenant_id, $prefix = 'ORD') {
        global $wpdb;
        
        $date = date('Ymd');
        
        // Get today's count for this tenant
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads 
             WHERE tenant_id = %d AND DATE(created_at) = CURDATE()",
            $tenant_id
        ));
        
        $sequence = str_pad(($count + 1), 3, '0', STR_PAD_LEFT);
        $random = strtoupper(substr(md5(uniqid()), 0, 4));
        
        return strtoupper($prefix) . '-' . $date . '-' . $sequence . $random;
    }
    
    /**
     * Log webhook request
     */
    public static function log_request($tenant_id, $webhook_code, $data, $status = 'success', $message = '') {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_webhook_logs', array(
            'tenant_id' => $tenant_id,
            'webhook_code' => $webhook_code,
            'request_data' => json_encode($data),
            'response_status' => $status,
            'response_message' => $message,
            'ip_address' => self::get_client_ip(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : null,
            'created_at' => current_time('mysql'),
        ));
    }
    
    /**
     * Get client IP address
     */
    private static function get_client_ip() {
        $ip_keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR');
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = explode(',', $_SERVER[$key]);
                return trim($ip[0]);
            }
        }
        return '0.0.0.0';
    }
    
    /**
     * Get partial leads for a tenant
     */
    public static function get_leads($tenant_id, $args = array()) {
        global $wpdb;
        
        $defaults = array(
            'status' => null,
            'progress' => null,
            'search' => null,
            'limit' => 50,
            'offset' => 0,
            'orderby' => 'created_at',
            'order' => 'DESC',
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $where = array("tenant_id = %d");
        $params = array($tenant_id);
        
        if ($args['status']) {
            $where[] = "status = %s";
            $params[] = $args['status'];
        }
        
        if ($args['progress']) {
            $where[] = "progress = %s";
            $params[] = $args['progress'];
        }
        
        if ($args['search']) {
            $where[] = "(phone LIKE %s OR name LIKE %s OR order_id LIKE %s)";
            $search = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }
        
        $where_sql = implode(' AND ', $where);
        $orderby = sanitize_sql_orderby($args['orderby'] . ' ' . $args['order']) ?: 'created_at DESC';
        
        $sql = "SELECT * FROM {$wpdb->prefix}sf_partial_leads 
                WHERE {$where_sql} 
                ORDER BY {$orderby} 
                LIMIT %d OFFSET %d";
        
        $params[] = $args['limit'];
        $params[] = $args['offset'];
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get lead count by progress for dashboard
     */
    public static function get_lead_stats($tenant_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT progress, COUNT(*) as count 
             FROM {$wpdb->prefix}sf_partial_leads 
             WHERE tenant_id = %d AND status != 'converted'
             GROUP BY progress",
            $tenant_id
        ), OBJECT_K);
    }
    
    /**
     * Convert partial lead to full order
     */
    public static function convert_lead($lead_id, $tenant_id, $additional_data = array()) {
        global $wpdb;
        
        $lead = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_partial_leads WHERE id = %d AND tenant_id = %d",
            $lead_id,
            $tenant_id
        ));
        
        if (!$lead) {
            return array('success' => false, 'error' => 'Lead not found');
        }
        
        // Create or get customer
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_customers WHERE tenant_id = %d AND phone = %s",
            $tenant_id,
            $lead->phone
        ));
        
        if (!$customer) {
            $wpdb->insert($wpdb->prefix . 'sf_customers', array(
                'tenant_id' => $tenant_id,
                'phone' => $lead->phone,
                'name' => $lead->name ?: $additional_data['name'] ?? null,
                'email' => $lead->email,
                'address' => $lead->address ?: $additional_data['address'] ?? null,
                'state' => $lead->state ?: $additional_data['state'] ?? null,
                'lga' => $lead->lga ?: $additional_data['lga'] ?? null,
                'landmark' => $lead->landmark ?: $additional_data['landmark'] ?? null,
                'status' => 'active',
                'created_at' => current_time('mysql'),
            ));
            $customer_id = $wpdb->insert_id;
        } else {
            $customer_id = $customer->id;
        }
        
        // Create order
        $package = $lead->package ? json_decode($lead->package, true) : array();
        $amount = $lead->amount ?: ($additional_data['amount'] ?? 0);
        
        $wpdb->insert($wpdb->prefix . 'sf_orders', array(
            'tenant_id' => $tenant_id,
            'order_number' => $lead->order_id,
            'customer_id' => $customer_id,
            'customer_name' => $lead->name ?: $additional_data['name'] ?? '',
            'customer_phone' => $lead->phone,
            'customer_email' => $lead->email,
            'delivery_address' => $lead->address ?: $additional_data['address'] ?? '',
            'delivery_state' => $lead->state ?: $additional_data['state'] ?? '',
            'delivery_lga' => $lead->lga ?: $additional_data['lga'] ?? '',
            'landmark' => $lead->landmark ?: $additional_data['landmark'] ?? '',
            'items' => json_encode($package),
            'subtotal' => $amount,
            'shipping_fee' => $additional_data['shipping_fee'] ?? 0,
            'total' => $amount + ($additional_data['shipping_fee'] ?? 0),
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'cod',
            'source' => 'webhook',
            'utm_source' => $lead->utm_source,
            'utm_medium' => $lead->utm_medium,
            'utm_campaign' => $lead->utm_campaign,
            'created_at' => current_time('mysql'),
        ));
        
        $order_id = $wpdb->insert_id;
        
        // Update lead status
        $wpdb->update(
            $wpdb->prefix . 'sf_partial_leads',
            array(
                'status' => 'converted',
                'converted_order_id' => $order_id,
                'converted_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ),
            array('id' => $lead_id),
            array('%s', '%d', '%s', '%s'),
            array('%d')
        );
        
        return array(
            'success' => true,
            'order_id' => $order_id,
            'order_number' => $lead->order_id,
            'customer_id' => $customer_id,
        );
    }
    
    /**
     * Update webhook settings
     */
    public static function update_settings($webhook_id, $tenant_id, $data) {
        global $wpdb;
        
        $update = array(
            'updated_at' => current_time('mysql'),
        );
        
        if (isset($data['field_mappings'])) {
            $update['field_mappings'] = json_encode($data['field_mappings']);
        }
        
        if (isset($data['order_prefix'])) {
            $update['order_prefix'] = sanitize_text_field(substr($data['order_prefix'], 0, 10));
        }
        
        if (isset($data['status'])) {
            $update['status'] = in_array($data['status'], array('active', 'inactive')) ? $data['status'] : 'active';
        }
        
        return $wpdb->update(
            $wpdb->prefix . 'sf_webhooks',
            $update,
            array('id' => $webhook_id, 'tenant_id' => $tenant_id)
        );
    }
    
    /**
     * Regenerate API key
     */
    public static function regenerate_api_key($webhook_id, $tenant_id) {
        global $wpdb;
        
        $new_key = 'sk_live_' . wp_generate_password(32, false);
        
        $wpdb->update(
            $wpdb->prefix . 'sf_webhooks',
            array('api_key' => $new_key, 'updated_at' => current_time('mysql')),
            array('id' => $webhook_id, 'tenant_id' => $tenant_id)
        );
        
        return $new_key;
    }
    
    /**
     * Get webhook logs
     */
    public static function get_logs($tenant_id, $limit = 100) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_webhook_logs 
             WHERE tenant_id = %d 
             ORDER BY created_at DESC 
             LIMIT %d",
            $tenant_id,
            $limit
        ));
    }
}
