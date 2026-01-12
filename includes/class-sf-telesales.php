<?php
/**
 * SystemForce ERP - Telesales Module
 * 
 * Complete telesales management with 7-tier priority queue
 * End-to-end ownership model - telesales ID stamped on every order
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Telesales {
    
    private static $instance = null;
    
    /**
     * 7 Priority Tiers
     */
    const PRIORITY_TIERS = [
        1 => ['name' => 'Callback Scheduled', 'color' => '#d32f2f', 'icon' => '📞'],
        2 => ['name' => 'Hot Lead', 'color' => '#e64a19', 'icon' => '🔥'],
        3 => ['name' => 'Abandoned Cart', 'color' => '#f57c00', 'icon' => '🛒'],
        4 => ['name' => 'Repeat Customer', 'color' => '#ffa000', 'icon' => '⭐'],
        5 => ['name' => 'New Lead', 'color' => '#1976d2', 'icon' => '🆕'],
        6 => ['name' => 'Re-attempt', 'color' => '#388e3c', 'icon' => '🔄'],
        7 => ['name' => 'Low Priority', 'color' => '#616161', 'icon' => '📋']
    ];
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('wp_ajax_sf_create_lead', [$this, 'ajax_create_lead']);
        add_action('wp_ajax_sf_get_next_lead', [$this, 'ajax_get_next_lead']);
        add_action('wp_ajax_sf_start_call', [$this, 'ajax_start_call']);
        add_action('wp_ajax_sf_end_call', [$this, 'ajax_end_call']);
        add_action('wp_ajax_sf_schedule_callback', [$this, 'ajax_schedule_callback']);
        add_action('wp_ajax_sf_convert_to_order', [$this, 'ajax_convert_to_order']);
        add_action('wp_ajax_sf_get_queue_stats', [$this, 'ajax_get_queue_stats']);
        add_action('wp_ajax_sf_get_my_queue', [$this, 'ajax_get_my_queue']);
    }
    
    /**
     * Legacy DSR method (kept for compatibility)
     */
    public static function get_dsr($user_id, $days = 30, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered, 
                SUM(CASE WHEN status IN ('cancelled','returned') THEN 1 ELSE 0 END) as failed 
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d AND telesales_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)", 
            $tenant_id, $user_id, $days
        ));
        $total = ($stats->delivered ?? 0) + ($stats->failed ?? 0);
        return $total > 0 ? round(($stats->delivered / $total) * 100, 1) : 0;
    }
    
    // =========================================================================
    // CONSTANTS
    // =========================================================================
    
    /** Maximum leads per user per hour */
    const RATE_LIMIT_LEADS_PER_HOUR = 100;
    
    /** Duplicate lead check window (hours) */
    const DUPLICATE_CHECK_HOURS = 24;
    
    /** Maximum callback scheduling days in future */
    const MAX_CALLBACK_DAYS = 30;
    
    /**
     * Create a new lead with rate limiting
     */
    public function create_lead($data, $tenant_id) {
        global $wpdb;
        
        // Rate limiting check
        $rate_limit_result = $this->check_rate_limit($tenant_id);
        if (is_wp_error($rate_limit_result)) {
            return $rate_limit_result;
        }
        
        if (empty($data['phone'])) {
            return new WP_Error('missing_phone', __('Phone number is required', 'systemforce-erp'));
        }
        
        $phone = $this->normalize_phone($data['phone']);
        
        // Check duplicate
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_telesales_queue 
             WHERE customer_phone = %s AND tenant_id = %d 
             AND created_at > DATE_SUB(NOW(), INTERVAL %d HOUR)
             AND status NOT IN ('converted', 'not_interested')",
            $phone, $tenant_id, self::DUPLICATE_CHECK_HOURS
        ));
        
        if ($existing) {
            return new WP_Error('duplicate_lead', __('Lead already exists', 'systemforce-erp'));
        }
        
        $is_repeat = $this->is_repeat_customer($phone, $tenant_id);
        $data['is_repeat'] = $is_repeat;
        
        $quality_score = $this->calculate_quality_score($data, $tenant_id);
        $priority_tier = $this->determine_priority_tier($data, $quality_score);
        
        $wpdb->insert(
            $wpdb->prefix . 'sf_telesales_queue',
            [
                'tenant_id' => $tenant_id,
                'customer_phone' => $phone,
                'customer_name' => sanitize_text_field($data['name'] ?? ''),
                'customer_email' => sanitize_email($data['email'] ?? ''),
                'priority_tier' => $priority_tier,
                'quality_score' => $quality_score,
                'source' => sanitize_text_field($data['source'] ?? 'direct'),
                'utm_source' => sanitize_text_field($data['utm_source'] ?? ''),
                'utm_medium' => sanitize_text_field($data['utm_medium'] ?? ''),
                'utm_campaign' => sanitize_text_field($data['utm_campaign'] ?? ''),
                'status' => 'pending'
            ],
            ['%d', '%s', '%s', '%s', '%d', '%f', '%s', '%s', '%s', '%s', '%s']
        );
        
        $queue_id = $wpdb->insert_id;
        
        // Log lead creation
        SF_Audit::log('lead_created', "Lead created for phone {$phone}", $queue_id, $tenant_id);
        
        do_action('sf_lead_created', ['phone' => $phone] + $data, $tenant_id);
        
        return $queue_id;
    }
    
    /**
     * Check rate limit for lead creation
     * 
     * @param int $tenant_id Tenant ID
     * @return true|WP_Error True if within limits, WP_Error if exceeded
     */
    private function check_rate_limit($tenant_id) {
        $user_id = get_current_user_id();
        $rate_key = "sf_lead_rate_{$tenant_id}_{$user_id}";
        
        $count = (int) get_transient($rate_key);
        
        $max_leads = apply_filters('sf_rate_limit_leads_per_hour', self::RATE_LIMIT_LEADS_PER_HOUR, $tenant_id);
        
        if ($count >= $max_leads) {
            return new WP_Error(
                'rate_limited', 
                sprintf('Rate limit exceeded. Maximum %d leads per hour.', $max_leads)
            );
        }
        
        set_transient($rate_key, $count + 1, HOUR_IN_SECONDS);
        
        return true;
    }
    
    /**
     * Calculate lead quality score (0-10)
     */
    private function calculate_quality_score($data, $tenant_id) {
        $score = 0;
        
        // Source (0-2)
        $source_weights = ['google_ads' => 2, 'facebook_ads' => 2, 'referral' => 2, 'organic' => 1];
        $score += $source_weights[$data['utm_source'] ?? ''] ?? 0.5;
        
        // Engagement (0-2)
        if (!empty($data['abandoned_cart'])) $score += 2;
        elseif (($data['products_viewed'] ?? 0) > 3) $score += 1.5;
        
        // Timing (0-2)
        $hour = (int) current_time('G');
        if ($hour >= 10 && $hour <= 17) $score += 2;
        elseif ($hour >= 9 && $hour <= 19) $score += 1;
        
        // Location (0-2)
        $premium = ['Lagos', 'Abuja', 'FCT', 'Rivers', 'Oyo'];
        if (in_array($data['state'] ?? '', $premium)) $score += 2;
        elseif (!empty($data['state'])) $score += 1;
        
        // History (0-2)
        if (!empty($data['is_repeat'])) $score += 2;
        
        return min(10, $score);
    }
    
    /**
     * Determine priority tier
     */
    private function determine_priority_tier($data, $quality_score) {
        if (!empty($data['callback_requested'])) return 1;
        if ($quality_score >= 7) return 2;
        if (!empty($data['abandoned_cart'])) return 3;
        if (!empty($data['is_repeat'])) return 4;
        if (!empty($data['is_reattempt'])) return 6;
        if ($quality_score < 3) return 7;
        return 5;
    }
    
    /**
     * Get next lead for telesales
     */
    public function get_next_lead($telesales_id, $tenant_id) {
        global $wpdb;
        
        // Check callbacks first
        $callback = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_telesales_queue
             WHERE tenant_id = %d AND assigned_to = %d
             AND status = 'callback_scheduled' AND callback_scheduled_at <= NOW()
             ORDER BY callback_scheduled_at ASC LIMIT 1",
            $tenant_id, $telesales_id
        ));
        
        if ($callback) return $callback;
        
        // Get highest priority
        $lead = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_telesales_queue
             WHERE tenant_id = %d AND status = 'pending'
             AND (assigned_to IS NULL OR assigned_to = %d)
             ORDER BY priority_tier ASC, quality_score DESC, created_at ASC
             LIMIT 1",
            $tenant_id, $telesales_id
        ));
        
        if ($lead) {
            $wpdb->update(
                $wpdb->prefix . 'sf_telesales_queue',
                ['assigned_to' => $telesales_id, 'assigned_at' => current_time('mysql'), 'status' => 'assigned'],
                ['id' => $lead->id],
                ['%d', '%s', '%s'],
                ['%d']
            );
            $lead->status = 'assigned';
        }
        
        return $lead;
    }
    
    /**
     * Convert lead to order
     */
    public function convert_to_order($queue_id, $order_data, $telesales_id, $tenant_id) {
        global $wpdb;
        
        $queue = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d AND tenant_id = %d",
            $queue_id, $tenant_id
        ));
        
        if (!$queue) return new WP_Error('not_found', __('Queue item not found', 'systemforce-erp'));
        
        $order_number = 'SF' . date('ymd') . str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $subtotal = 0;
        foreach ($order_data['items'] as $item) {
            $subtotal += $item['quantity'] * $item['unit_price'];
        }
        $total = $subtotal + ($order_data['shipping_fee'] ?? 0) - ($order_data['discount'] ?? 0);
        
        // CREATE ORDER - TELESALES ID STAMPED
        $wpdb->insert(
            $wpdb->prefix . 'sf_orders',
            [
                'tenant_id' => $tenant_id,
                'order_number' => $order_number,
                'customer_name' => $queue->customer_name ?: ($order_data['customer_name'] ?? ''),
                'customer_phone' => $queue->customer_phone,
                'customer_email' => $queue->customer_email,
                'customer_address' => $order_data['address'] ?? '',
                'customer_state' => $order_data['state'] ?? '',
                'customer_lga' => $order_data['lga'] ?? '',
                'telesales_id' => $telesales_id, // END-TO-END OWNERSHIP
                'utm_source' => $queue->utm_source,
                'utm_campaign' => $queue->utm_campaign,
                'subtotal' => $subtotal,
                'shipping_fee' => $order_data['shipping_fee'] ?? 0,
                'discount_amount' => $order_data['discount'] ?? 0,
                'total_amount' => $total,
                'payment_method' => $order_data['payment_method'] ?? 'cod',
                'status' => 'pending'
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s']
        );
        
        $order_id = $wpdb->insert_id;
        
        // Create order items
        foreach ($order_data['items'] as $item) {
            $wpdb->insert(
                $wpdb->prefix . 'sf_order_items',
                [
                    'tenant_id' => $tenant_id,
                    'order_id' => $order_id,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'line_total' => $item['quantity'] * $item['unit_price']
                ],
                ['%d', '%d', '%d', '%s', '%d', '%f', '%f']
            );
        }
        
        // Update queue
        $wpdb->update(
            $wpdb->prefix . 'sf_telesales_queue',
            ['status' => 'converted', 'order_id' => $order_id],
            ['id' => $queue_id],
            ['%s', '%d'],
            ['%d']
        );
        
        do_action('sf_order_confirmed', $order_id, $tenant_id);
        
        return ['order_id' => $order_id, 'order_number' => $order_number];
    }
    
    /**
     * Get queue statistics
     */
    public function get_queue_stats($tenant_id) {
        global $wpdb;
        
        $stats = ['total_pending' => 0, 'by_tier' => [], 'conversion_rate' => 0];
        
        $tier_counts = $wpdb->get_results($wpdb->prepare(
            "SELECT priority_tier, COUNT(*) as count
             FROM {$wpdb->prefix}sf_telesales_queue
             WHERE tenant_id = %d AND status IN ('pending', 'assigned')
             GROUP BY priority_tier",
            $tenant_id
        ));
        
        foreach ($tier_counts as $row) {
            $stats['by_tier'][$row->priority_tier] = [
                'count' => (int) $row->count,
                'info' => self::PRIORITY_TIERS[$row->priority_tier] ?? null
            ];
            $stats['total_pending'] += (int) $row->count;
        }
        
        $conversion = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted
             FROM {$wpdb->prefix}sf_telesales_queue
             WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $tenant_id
        ));
        
        if ($conversion && $conversion->total > 0) {
            $stats['conversion_rate'] = round(($conversion->converted / $conversion->total) * 100, 1);
        }
        
        return $stats;
    }
    
    private function normalize_phone($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($phone) === 11 && $phone[0] === '0') {
            return '+234' . substr($phone, 1);
        }
        if (strlen($phone) === 10) {
            return '+234' . $phone;
        }
        return $phone;
    }
    
    private function is_repeat_customer($phone, $tenant_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
             WHERE customer_phone = %s AND tenant_id = %d AND status = 'delivered'",
            $phone, $tenant_id
        ));
    }
    
    // AJAX Handlers
    public function ajax_create_lead() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Permission check - only telesales, marketing, or admin can create leads
        if (!current_user_can('sf_telesales') && 
            !current_user_can('sf_marketing_manager') && 
            !current_user_can('sf_admin') &&
            !current_user_can('administrator')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $result = $this->create_lead($_POST, SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success(['queue_id' => $result]);
    }
    
    public function ajax_get_next_lead() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only telesales agents can get leads
        if (!current_user_can('sf_telesales') && !current_user_can('sf_telesales_supervisor') && !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $lead = $this->get_next_lead(get_current_user_id(), SF_Tenant::get_current_tenant_id());
        $lead ? wp_send_json_success($lead) : wp_send_json_error(__('No leads available', 'systemforce-erp'));
    }
    
    public function ajax_start_call() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only telesales agents can start calls
        if (!current_user_can('sf_telesales') && !current_user_can('sf_telesales_supervisor') && !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        global $wpdb;
        $tenant_id = SF_Tenant::get_current_tenant_id();
        $queue_id = (int) $_POST['queue_id'];
        
        if ($queue_id <= 0) {
            wp_send_json_error(__('Invalid queue ID', 'systemforce-erp'));
        }
        
        $queue = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d AND tenant_id = %d",
            $queue_id, $tenant_id
        ));
        
        if (!$queue) wp_send_json_error(__('Not found', 'systemforce-erp'));
        
        $wpdb->update($wpdb->prefix . 'sf_telesales_queue', 
            ['status' => 'in_call', 'attempt_count' => $queue->attempt_count + 1, 'last_attempt_at' => current_time('mysql')],
            ['id' => $queue_id], ['%s', '%d', '%s'], ['%d']);
        
        $wpdb->insert($wpdb->prefix . 'sf_call_logs', [
            'tenant_id' => $tenant_id, 'queue_id' => $queue_id, 'telesales_id' => get_current_user_id(),
            'customer_phone' => $queue->customer_phone, 'call_type' => 'outbound', 
            'call_status' => 'answered', 'started_at' => current_time('mysql')
        ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s']);
        
        wp_send_json_success(['call_id' => $wpdb->insert_id, 'queue' => $queue]);
    }
    
    public function ajax_end_call() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only telesales agents can end calls
        if (!current_user_can('sf_telesales') && !current_user_can('sf_telesales_supervisor') && !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        global $wpdb;
        $call_id = (int) $_POST['call_id'];
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        // SECURITY FIX: Add tenant_id to prevent cross-tenant access
        $call = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_call_logs WHERE id = %d AND tenant_id = %d", 
            $call_id, 
            $tenant_id
        ));
        
        if (!$call) wp_send_json_error(__('Call not found', 'systemforce-erp'));
        
        // Verify call belongs to current user
        if ($call->telesales_id != get_current_user_id()) {
            wp_send_json_error(__('Not authorized to end this call', 'systemforce-erp'));
        }
        
        // Sanitize inputs
        $valid_outcomes = ['converted', 'callback', 'not_interested', 'no_answer', 'wrong_number', 'no_decision', 'other'];
        $outcome = sanitize_text_field($_POST['outcome'] ?? '');
        if (!empty($outcome) && !in_array($outcome, $valid_outcomes)) {
            wp_send_json_error(__('Invalid call outcome', 'systemforce-erp'));
        }
        
        $duration = max(0, time() - strtotime($call->started_at));
        
        $wpdb->update($wpdb->prefix . 'sf_call_logs', [
            'ended_at' => current_time('mysql'), 
            'duration_seconds' => $duration,
            'outcome' => $outcome ?: null, 
            'notes' => sanitize_textarea_field($_POST['notes'] ?? '')
        ], ['id' => $call_id, 'tenant_id' => $tenant_id], ['%s', '%d', '%s', '%s'], ['%d', '%d']);
        
        $status_map = ['converted' => 'converted', 'callback' => 'callback_scheduled', 
                       'not_interested' => 'not_interested', 'no_answer' => 'no_answer'];
        $queue_status = $status_map[$outcome] ?? 'completed';
        
        // Also add tenant_id to queue update
        $wpdb->update($wpdb->prefix . 'sf_telesales_queue', 
            ['status' => $queue_status], 
            ['id' => $call->queue_id, 'tenant_id' => $tenant_id], 
            ['%s'], 
            ['%d', '%d']
        );
        
        wp_send_json_success();
    }
    
    public function ajax_schedule_callback() {
        check_ajax_referer('sf_nonce', 'nonce');
        global $wpdb;
        $tenant_id = SF_Tenant::get_current_tenant_id();
        $queue_id = (int) $_POST['queue_id'];
        
        // Validate queue item exists and belongs to tenant
        $queue = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d AND tenant_id = %d",
            $queue_id, $tenant_id
        ));
        
        if (!$queue) {
            wp_send_json_error(__('Queue item not found', 'systemforce-erp'));
        }
        
        // Validate and parse callback time
        $callback_time = sanitize_text_field($_POST['callback_time'] ?? '');
        $callback_timestamp = strtotime($callback_time);
        
        if (!$callback_timestamp) {
            wp_send_json_error(__('Invalid callback time format', 'systemforce-erp'));
        }
        
        // Callback must be in the future
        if ($callback_timestamp <= time()) {
            wp_send_json_error(__('Callback time must be in the future', 'systemforce-erp'));
        }
        
        // Callback should not be more than 30 days out
        $max_future = strtotime('+30 days');
        if ($callback_timestamp > $max_future) {
            wp_send_json_error(__('Callback time cannot be more than 30 days in the future', 'systemforce-erp'));
        }
        
        $wpdb->update($wpdb->prefix . 'sf_telesales_queue', [
            'status' => 'callback_scheduled',
            'callback_scheduled_at' => date('Y-m-d H:i:s', $callback_timestamp),
            'priority_tier' => 1,
            'notes' => sanitize_textarea_field($_POST['notes'] ?? '')
        ], ['id' => $queue_id, 'tenant_id' => $tenant_id], ['%s', '%s', '%d', '%s'], ['%d', '%d']);
        
        wp_send_json_success(['callback_at' => date('Y-m-d H:i:s', $callback_timestamp)]);
    }
    
    public function ajax_convert_to_order() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Validate items JSON
        $items = SF_Validator::safe_json_decode(stripslashes($_POST['items'] ?? ''), []);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($items)) {
            wp_send_json_error(__('Invalid items format', 'systemforce-erp'));
        }
        
        // Sanitize items
        $sanitized_items = [];
        foreach ($items as $item) {
            if (empty($item['product_id']) || empty($item['quantity'])) {
                continue;
            }
            $sanitized_items[] = [
                'product_id' => (int) $item['product_id'],
                'product_name' => sanitize_text_field($item['product_name'] ?? ''),
                'quantity' => max(1, (int) $item['quantity']),
                'unit_price' => abs((float) ($item['unit_price'] ?? 0))
            ];
        }
        
        if (empty($sanitized_items)) {
            wp_send_json_error(__('At least one valid item is required', 'systemforce-erp'));
        }
        
        // Validate payment method
        $valid_methods = ['cod', 'transfer', 'pos', 'online'];
        $payment_method = sanitize_text_field($_POST['payment_method'] ?? 'cod');
        if (!in_array($payment_method, $valid_methods)) {
            $payment_method = 'cod';
        }
        
        $order_data = [
            'items' => $sanitized_items,
            'shipping_fee' => abs((float) ($_POST['shipping_fee'] ?? 0)),
            'discount' => abs((float) ($_POST['discount'] ?? 0)),
            'payment_method' => $payment_method,
            'address' => sanitize_textarea_field($_POST['address'] ?? ''),
            'state' => sanitize_text_field($_POST['state'] ?? ''),
            'lga' => sanitize_text_field($_POST['lga'] ?? '')
        ];
        
        $result = $this->convert_to_order((int)$_POST['queue_id'], $order_data, get_current_user_id(), SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_get_queue_stats() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only telesales supervisors/managers can see queue stats
        if (!current_user_can('sf_telesales') && 
            !current_user_can('sf_telesales_supervisor') && 
            !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        wp_send_json_success($this->get_queue_stats(SF_Tenant::get_current_tenant_id()));
    }
    
    public function ajax_get_my_queue() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Only telesales agents can see their queue
        if (!current_user_can('sf_telesales') && 
            !current_user_can('sf_telesales_supervisor') && 
            !current_user_can('sf_admin')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        global $wpdb;
        $queue = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_telesales_queue
             WHERE tenant_id = %d AND assigned_to = %d AND status IN ('assigned', 'callback_scheduled', 'in_call')
             ORDER BY priority_tier ASC, created_at ASC",
            SF_Tenant::get_current_tenant_id(), get_current_user_id()
        ));
        wp_send_json_success($queue);
    }
}

SF_Telesales::get_instance();
