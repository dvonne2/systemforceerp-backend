<?php
/**
 * SystemForce ERP - Order Lifecycle Core
 * 
 * Complete 24-step order lifecycle from Lead to Cash
 * Implements fraud-proof controls and state machines
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Order_Lifecycle {
    
    private static $instance = null;
    
    // =========================================================================
    // CONFIGURABLE CONSTANTS
    // =========================================================================
    
    /** Cash remittance deadline in hours */
    const CASH_REMITTANCE_DEADLINE_HOURS = 48;
    
    /** Late remittance penalty in Naira */
    const LATE_REMITTANCE_PENALTY = 500;
    
    /** Reconciliation failure penalty in Naira */
    const RECONCILIATION_FAIL_PENALTY = 1000;
    
    /** Discrepancy threshold in Naira (below this is auto-approved) */
    const DISCREPANCY_THRESHOLD = 100;
    
    /** Default commission rates */
    const DEFAULT_COMMISSION_RATES = [
        'telesales' => 0.02,     // 2%
        'media_buyer' => 0.01,  // 1%
        'da_delivery' => 500    // Flat ₦500
    ];
    
    /** Default delivery fee */
    const DEFAULT_DELIVERY_FEE = 500;
    
    /** Premium state multiplier */
    const PREMIUM_STATE_MULTIPLIER = 1.2;
    
    /** Premium states list */
    const PREMIUM_STATES = ['Lagos', 'Abuja', 'Rivers'];
    
    // =========================================================================
    // STATE MACHINES
    // =========================================================================
    
    /**
     * Order Status Flow
     */
    const ORDER_STATUSES = [
        'pending' => ['next' => ['confirmed', 'cancelled']],
        'confirmed' => ['next' => ['assigned', 'cancelled']],
        'assigned' => ['next' => ['in_transit', 'cancelled']],
        'in_transit' => ['next' => ['delivered', 'partial_delivery', 'returned', 'failed']],
        'delivered' => ['next' => [], 'final' => true],
        'partial_delivery' => ['next' => [], 'final' => true],
        'returned' => ['next' => [], 'final' => true],
        'cancelled' => ['next' => [], 'final' => true],
        'failed' => ['next' => ['assigned'], 'retriable' => true]
    ];
    
    /**
     * Commission Status Flow (Fraud-Proof)
     */
    const COMMISSION_STATUSES = [
        'draft' => ['next' => ['pending']],
        'pending' => ['next' => ['eligible', 'cancelled']],
        'eligible' => ['next' => ['batched']],
        'batched' => ['next' => ['paid']], // IMMUTABLE after this
        'paid' => ['next' => [], 'final' => true],
        'cancelled' => ['next' => [], 'final' => true]
    ];
    
    /**
     * DA Fee Status Flow (Fraud-Proof)
     */
    const DA_FEE_STATUSES = [
        'pending' => ['next' => ['eligible', 'cancelled']],
        'eligible' => ['next' => ['batched']],
        'batched' => ['next' => ['paid']], // IMMUTABLE after this
        'paid' => ['next' => [], 'final' => true],
        'cancelled' => ['next' => [], 'final' => true]
    ];
    
    /**
     * 7 Priority Tiers for Telesales Queue
     */
    const PRIORITY_TIERS = [
        1 => 'callback_scheduled',    // Highest - scheduled callback
        2 => 'hot_lead',              // High quality score
        3 => 'abandoned_cart',        // Left items in cart
        4 => 'repeat_customer',       // Previous buyer
        5 => 'new_lead',              // Standard new lead
        6 => 're_attempt',            // Failed previous call
        7 => 'low_priority'           // Bulk/low score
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
    
    /**
     * Initialize all lifecycle hooks
     */
    private function init_hooks() {
        // =====================================================
        // STEP 1: Lead Created
        // =====================================================
        add_action('sf_lead_created', [$this, 'handle_lead_created'], 10, 2);
        
        // =====================================================
        // STEP 2: Order Confirmed
        // =====================================================
        add_action('sf_order_confirmed', [$this, 'handle_order_confirmed'], 10, 2);
        
        // =====================================================
        // STEP 3-4: Stock Reserved & Logistics Queue (triggered by order_confirmed)
        // =====================================================
        add_action('sf_order_confirmed', [$this, 'reserve_stock'], 20, 2);
        add_action('sf_order_confirmed', [$this, 'add_to_logistics_queue'], 30, 2);
        add_action('sf_order_confirmed', [$this, 'record_pending_commission'], 40, 2);
        
        // =====================================================
        // STEP 5: DA Assigned
        // =====================================================
        add_action('sf_order_assigned', [$this, 'handle_order_assigned'], 10, 3);
        
        // =====================================================
        // STEP 6: Stock Transferred to DA (triggered by order_assigned)
        // =====================================================
        add_action('sf_order_assigned', [$this, 'transfer_stock_to_da'], 20, 3);
        
        // =====================================================
        // STEP 7: DA Picks Up Order
        // =====================================================
        add_action('sf_order_picked_up', [$this, 'handle_order_picked_up'], 10, 2);
        
        // =====================================================
        // STEP 8: Order Delivered
        // =====================================================
        add_action('sf_order_delivered', [$this, 'handle_order_delivered'], 10, 3);
        
        // =====================================================
        // STEP 9-10: Cash Tracked & Inventory Finalized (triggered by order_delivered)
        // =====================================================
        add_action('sf_order_delivered', [$this, 'track_cash_collection'], 20, 3);
        add_action('sf_order_delivered', [$this, 'finalize_inventory'], 30, 3);
        add_action('sf_order_delivered', [$this, 'record_da_delivery_fee'], 40, 3);
        
        // =====================================================
        // STEP 11: DA Remits Cash
        // =====================================================
        add_action('sf_remittance_confirmed', [$this, 'handle_remittance_confirmed'], 10, 3);
        
        // =====================================================
        // STEP 12: Commissions Become Eligible (triggered by remittance)
        // =====================================================
        add_action('sf_remittance_confirmed', [$this, 'make_commissions_eligible'], 20, 3);
        add_action('sf_remittance_confirmed', [$this, 'make_da_fees_eligible'], 30, 3);
        
        // =====================================================
        // STEP 13: Bank/POS Reconciliation
        // =====================================================
        add_action('sf_deposit_confirmed', [$this, 'handle_deposit_confirmed'], 10, 2);
        add_action('sf_pos_transaction_matched', [$this, 'handle_pos_matched'], 10, 2);
        
        // =====================================================
        // STEP 14: Profit First Allocation
        // =====================================================
        add_action('sf_cash_inflow', [$this, 'trigger_profit_first_allocation'], 10, 2);
        
        // =====================================================
        // CRON: Overdue cash monitoring
        // =====================================================
        add_action('sf_cron_check_overdue_cash', [$this, 'check_overdue_cash']);
        add_action('sf_cron_check_reconciliation_deadline', [$this, 'check_reconciliation_deadlines']);
    }
    
    // =========================================================================
    // STEP 1: LEAD ENTERS QUEUE
    // =========================================================================
    
    /**
     * Handle new lead creation
     */
    public function handle_lead_created($lead_data, $tenant_id) {
        global $wpdb;
        
        // Calculate quality score
        $quality_score = $this->calculate_lead_quality_score($lead_data, $tenant_id);
        
        // Determine priority tier
        $priority_tier = $this->determine_priority_tier($lead_data, $quality_score);
        
        // Insert into queue
        $queue_id = $wpdb->insert(
            $wpdb->prefix . 'sf_telesales_queue',
            [
                'tenant_id' => $tenant_id,
                'customer_phone' => sanitize_text_field($lead_data['phone']),
                'customer_name' => sanitize_text_field($lead_data['name'] ?? ''),
                'customer_email' => sanitize_email($lead_data['email'] ?? ''),
                'priority_tier' => $priority_tier,
                'quality_score' => $quality_score,
                'source' => sanitize_text_field($lead_data['source'] ?? ''),
                'utm_source' => sanitize_text_field($lead_data['utm_source'] ?? ''),
                'utm_medium' => sanitize_text_field($lead_data['utm_medium'] ?? ''),
                'utm_campaign' => sanitize_text_field($lead_data['utm_campaign'] ?? ''),
                'status' => 'pending'
            ],
            ['%d', '%s', '%s', '%s', '%d', '%f', '%s', '%s', '%s', '%s', '%s']
        );
        
        if ($queue_id) {
            $inserted_id = $wpdb->insert_id;
            
            // Store detailed quality score
            $this->store_quality_score_breakdown($inserted_id, $lead_data, $tenant_id);
            
            // Auto-assign if telesales available
            $this->auto_assign_lead($inserted_id, $tenant_id);
            
            do_action('sf_lead_queued', $inserted_id, $tenant_id);
        }
        
        return $wpdb->insert_id;
    }
    
    /**
     * Calculate lead quality score (0-10)
     */
    private function calculate_lead_quality_score($lead_data, $tenant_id) {
        $score = 0;
        
        // Source score (0-2)
        $high_value_sources = ['google_ads', 'facebook_ads', 'referral'];
        if (in_array($lead_data['utm_source'] ?? '', $high_value_sources)) {
            $score += 2;
        } elseif (!empty($lead_data['utm_source'])) {
            $score += 1;
        }
        
        // Engagement score (0-2)
        if (!empty($lead_data['products_viewed']) && $lead_data['products_viewed'] > 3) {
            $score += 2;
        } elseif (!empty($lead_data['products_viewed'])) {
            $score += 1;
        }
        
        // Timing score (0-2) - business hours
        $hour = (int) date('G');
        if ($hour >= 9 && $hour <= 18) {
            $score += 2;
        } elseif ($hour >= 7 && $hour <= 21) {
            $score += 1;
        }
        
        // Location score (0-2)
        $high_value_states = ['Lagos', 'Abuja', 'Rivers', 'Oyo'];
        if (in_array($lead_data['state'] ?? '', $high_value_states)) {
            $score += 2;
        } elseif (!empty($lead_data['state'])) {
            $score += 1;
        }
        
        // History score (0-2) - repeat customer
        if ($this->is_repeat_customer($lead_data['phone'] ?? '', $tenant_id)) {
            $score += 2;
        }
        
        return min(10, $score);
    }
    
    /**
     * Determine priority tier based on lead data
     */
    private function determine_priority_tier($lead_data, $quality_score) {
        // Tier 1: Scheduled callback
        if (!empty($lead_data['callback_requested'])) {
            return 1;
        }
        
        // Tier 2: Hot lead (score >= 7)
        if ($quality_score >= 7) {
            return 2;
        }
        
        // Tier 3: Abandoned cart
        if (!empty($lead_data['abandoned_cart'])) {
            return 3;
        }
        
        // Tier 4: Repeat customer
        if (!empty($lead_data['is_repeat'])) {
            return 4;
        }
        
        // Tier 6: Re-attempt
        if (!empty($lead_data['is_reattempt'])) {
            return 6;
        }
        
        // Tier 7: Low priority (score < 3)
        if ($quality_score < 3) {
            return 7;
        }
        
        // Tier 5: Default new lead
        return 5;
    }
    
    // =========================================================================
    // STEP 2: ORDER CONFIRMED
    // =========================================================================
    
    /**
     * Handle order confirmation
     */
    public function handle_order_confirmed($order_id, $tenant_id) {
        global $wpdb;
        
        // Update order status
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            [
                'status' => 'confirmed',
                'confirmed_at' => current_time('mysql')
            ],
            ['id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        
        // Log status change
        $this->log_order_status_change($order_id, $tenant_id, 'pending', 'confirmed', 'system');
        
        // Send confirmation SMS
        do_action('sf_send_order_confirmation_sms', $order_id, $tenant_id);
    }
    
    /**
     * Reserve stock for confirmed order (STEP 3)
     */
    public function reserve_stock($order_id, $tenant_id) {
        global $wpdb;
        
        // Get order items
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_order_items 
             WHERE order_id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        foreach ($items as $item) {
            // Check available stock
            $available = $this->get_available_stock($item->product_id, $tenant_id, 'warehouse');
            
            if ($available >= $item->quantity) {
                // Create reservation
                $wpdb->insert(
                    $wpdb->prefix . 'sf_inventory_reservations',
                    [
                        'tenant_id' => $tenant_id,
                        'order_id' => $order_id,
                        'order_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'quantity' => $item->quantity,
                        'location_type' => 'warehouse',
                        'location_id' => $this->get_default_warehouse($tenant_id),
                        'status' => 'reserved'
                    ],
                    ['%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s']
                );
                
                // Update item status
                $wpdb->update(
                    $wpdb->prefix . 'sf_order_items',
                    [
                        'inventory_status' => 'reserved',
                        'reservation_id' => $wpdb->insert_id
                    ],
                    ['id' => $item->id],
                    ['%s', '%d'],
                    ['%d']
                );
                
                // Update inventory reserved count
                $this->increment_reserved_stock($item->product_id, $tenant_id, 'warehouse', $item->quantity);
            } else {
                // Mark as backorder or handle shortage
                do_action('sf_stock_shortage', $order_id, $item->product_id, $item->quantity, $available, $tenant_id);
            }
        }
        
        do_action('sf_stock_reserved', $order_id, $tenant_id);
    }
    
    /**
     * Add order to logistics queue (STEP 4)
     */
    public function add_to_logistics_queue($order_id, $tenant_id) {
        global $wpdb;
        
        // Get order details
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) return;
        
        // Determine priority
        $priority = $this->determine_logistics_priority($order);
        
        // Add to queue
        $wpdb->insert(
            $wpdb->prefix . 'sf_logistics_queue',
            [
                'tenant_id' => $tenant_id,
                'order_id' => $order_id,
                'priority' => $priority,
                'state' => $order->customer_state,
                'lga' => $order->customer_lga,
                'status' => 'pending'
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s']
        );
        
        // Try auto-assignment
        $this->auto_assign_order($order_id, $tenant_id);
    }
    
    /**
     * Record pending commission (triggered by order_confirmed)
     */
    public function record_pending_commission($order_id, $tenant_id) {
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order || !$order->telesales_id) return;
        
        // Get commission rate
        $rate = $this->get_commission_rate('telesales', $tenant_id);
        $amount = $order->total_amount * $rate;
        
        // Record commission as PENDING (not eligible yet!)
        $wpdb->insert(
            $wpdb->prefix . 'sf_commissions',
            [
                'tenant_id' => $tenant_id,
                'commission_type' => 'telesales',
                'user_id' => $order->telesales_id,
                'order_id' => $order_id,
                'amount' => $amount,
                'rate' => $rate,
                'base_amount' => $order->total_amount,
                'status' => 'pending' // NOT eligible - waiting for cash
            ],
            ['%d', '%s', '%d', '%d', '%f', '%f', '%f', '%s']
        );
        
        // Also record media buyer commission if applicable
        if ($order->media_buyer_id) {
            $mb_rate = $this->get_commission_rate('media_buyer', $tenant_id);
            $mb_amount = $order->total_amount * $mb_rate;
            
            $wpdb->insert(
                $wpdb->prefix . 'sf_commissions',
                [
                    'tenant_id' => $tenant_id,
                    'commission_type' => 'media_buyer',
                    'user_id' => $order->media_buyer_id,
                    'order_id' => $order_id,
                    'amount' => $mb_amount,
                    'rate' => $mb_rate,
                    'base_amount' => $order->total_amount,
                    'status' => 'pending'
                ],
                ['%d', '%s', '%d', '%d', '%f', '%f', '%f', '%s']
            );
        }
    }
    
    // =========================================================================
    // STEP 5: DA ASSIGNED
    // =========================================================================
    
    /**
     * Handle DA assignment
     */
    public function handle_order_assigned($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Update order
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            [
                'status' => 'assigned',
                'da_id' => $da_id,
                'assigned_at' => current_time('mysql')
            ],
            ['id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s', '%d', '%s'],
            ['%d', '%d']
        );
        
        // Update logistics queue
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_queue',
            [
                'status' => 'assigned',
                'assigned_da_id' => $da_id,
                'assigned_at' => current_time('mysql')
            ],
            ['order_id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s', '%d', '%s'],
            ['%d', '%d']
        );
        
        // Update DA current assigned count
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET current_assigned = current_assigned + 1 
             WHERE id = %d AND tenant_id = %d",
            $da_id, $tenant_id
        ));
        
        // Log status change
        $this->log_order_status_change($order_id, $tenant_id, 'confirmed', 'assigned', 'system', "Assigned to DA #$da_id");
        
        // Send SMS to customer and DA
        do_action('sf_send_assignment_sms', $order_id, $da_id, $tenant_id);
    }
    
    /**
     * Transfer stock to DA custody (STEP 6)
     */
    public function transfer_stock_to_da($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Get reservations
        $reservations = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_inventory_reservations 
             WHERE order_id = %d AND tenant_id = %d AND status = 'reserved'",
            $order_id, $tenant_id
        ));
        
        foreach ($reservations as $res) {
            // Deduct from warehouse
            $this->adjust_stock($res->product_id, $tenant_id, 'warehouse', $res->location_id, -$res->quantity, 'transfer_out', $order_id);
            
            // Add to DA custody
            $this->adjust_da_custody($da_id, $res->product_id, $tenant_id, $res->quantity);
            
            // Update reservation
            $wpdb->update(
                $wpdb->prefix . 'sf_inventory_reservations',
                [
                    'status' => 'transferred',
                    'location_type' => 'da',
                    'location_id' => $da_id,
                    'transferred_at' => current_time('mysql')
                ],
                ['id' => $res->id],
                ['%s', '%s', '%d', '%s'],
                ['%d']
            );
            
            // Update order item
            $wpdb->update(
                $wpdb->prefix . 'sf_order_items',
                ['inventory_status' => 'transferred'],
                ['id' => $res->order_item_id],
                ['%s'],
                ['%d']
            );
        }
        
        do_action('sf_stock_transferred_to_da', $order_id, $da_id, $tenant_id);
    }
    
    // =========================================================================
    // STEP 7: DA PICKS UP ORDER
    // =========================================================================
    
    /**
     * Handle order pickup by DA
     */
    public function handle_order_picked_up($order_id, $tenant_id) {
        global $wpdb;
        
        // Update order
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            [
                'status' => 'in_transit',
                'picked_up_at' => current_time('mysql')
            ],
            ['id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        
        // Log status change
        $this->log_order_status_change($order_id, $tenant_id, 'assigned', 'in_transit', 'system');
        
        // Update or create trip
        $this->update_da_trip($order_id, $tenant_id, 'pickup');
        
        // Send tracking SMS to customer
        do_action('sf_send_tracking_sms', $order_id, $tenant_id);
    }
    
    // =========================================================================
    // STEP 8: ORDER DELIVERED
    // =========================================================================
    
    /**
     * Handle order delivery
     */
    public function handle_order_delivered($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Update order
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            [
                'status' => 'delivered',
                'delivered_at' => current_time('mysql')
            ],
            ['id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        
        // Log status change
        $this->log_order_status_change($order_id, $tenant_id, 'in_transit', 'delivered', 'system');
        
        // Update logistics queue
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_queue',
            ['status' => 'completed'],
            ['order_id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s'],
            ['%d', '%d']
        );
        
        // Update DA stats
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET current_assigned = GREATEST(0, current_assigned - 1),
                 total_deliveries = total_deliveries + 1
             WHERE id = %d AND tenant_id = %d",
            $da_id, $tenant_id
        ));
        
        // Update trip
        $this->update_da_trip($order_id, $tenant_id, 'delivery');
        
        // Send confirmation SMS
        do_action('sf_send_delivery_confirmation_sms', $order_id, $tenant_id);
    }
    
    // =========================================================================
    // STEP 9: CASH TRACKED (COD)
    // =========================================================================
    
    /**
     * Track cash collection for COD orders
     */
    public function track_cash_collection($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order || $order->payment_method !== 'cod') {
            return; // Not COD, skip cash tracking
        }
        
        // Calculate remittance deadline (48 hours)
        $deadline = date('Y-m-d H:i:s', strtotime('+48 hours'));
        
        // Create cash tracking record
        $wpdb->insert(
            $wpdb->prefix . 'sf_cash_tracking',
            [
                'tenant_id' => $tenant_id,
                'order_id' => $order_id,
                'da_id' => $da_id,
                'amount' => $order->total_amount,
                'status' => 'pending_remit',
                'collected_at' => current_time('mysql'),
                'remittance_deadline' => $deadline
            ],
            ['%d', '%d', '%d', '%f', '%s', '%s', '%s']
        );
        
        // Update DA cash balance (liability)
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET cash_balance = cash_balance + %f 
             WHERE id = %d AND tenant_id = %d",
            $order->total_amount, $da_id, $tenant_id
        ));
        
        // Update order cash status
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            [
                'cash_status' => 'pending_remit',
                'cash_collected_at' => current_time('mysql')
            ],
            ['id' => $order_id],
            ['%s', '%s'],
            ['%d']
        );
        
        do_action('sf_cash_tracked', $order_id, $da_id, $order->total_amount, $tenant_id);
    }
    
    // =========================================================================
    // STEP 10: INVENTORY FINALIZED
    // =========================================================================
    
    /**
     * Finalize inventory after delivery
     */
    public function finalize_inventory($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Get order items
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT oi.*, ir.quantity as reserved_qty
             FROM {$wpdb->prefix}sf_order_items oi
             LEFT JOIN {$wpdb->prefix}sf_inventory_reservations ir ON oi.reservation_id = ir.id
             WHERE oi.order_id = %d AND oi.tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        foreach ($items as $item) {
            // Deduct from DA custody
            $this->adjust_da_custody($da_id, $item->product_id, $tenant_id, -$item->quantity);
            
            // Update reservation status
            if ($item->reservation_id) {
                $wpdb->update(
                    $wpdb->prefix . 'sf_inventory_reservations',
                    [
                        'status' => 'released',
                        'released_at' => current_time('mysql')
                    ],
                    ['id' => $item->reservation_id],
                    ['%s', '%s'],
                    ['%d']
                );
            }
            
            // Update item status
            $wpdb->update(
                $wpdb->prefix . 'sf_order_items',
                ['inventory_status' => 'delivered'],
                ['id' => $item->id],
                ['%s'],
                ['%d']
            );
            
            // Update product total_sold
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_products 
                 SET total_sold = total_sold + %d 
                 WHERE id = %d AND tenant_id = %d",
                $item->quantity, $item->product_id, $tenant_id
            ));
            
            // Check for low stock alert
            do_action('sf_check_stock_level', $item->product_id, $tenant_id);
        }
        
        do_action('sf_inventory_finalized', $order_id, $tenant_id);
    }
    
    /**
     * Record DA delivery fee (pending - not yet eligible)
     */
    public function record_da_delivery_fee($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) return;
        
        // Get delivery fee rate
        $fee_amount = $this->calculate_delivery_fee($order, $tenant_id);
        
        // Record fee as PENDING (not eligible until reconciled)
        $wpdb->insert(
            $wpdb->prefix . 'sf_da_delivery_fees',
            [
                'tenant_id' => $tenant_id,
                'da_id' => $da_id,
                'order_id' => $order_id,
                'fee_amount' => $fee_amount,
                'fee_type' => 'standard',
                'status' => 'pending',
                'order_delivered' => 1,
                'payment_confirmed' => ($order->payment_method !== 'cod') ? 1 : 0,
                'cash_remitted' => ($order->payment_method !== 'cod') ? 1 : 0,
                'reconciliation_passed' => 0
            ],
            ['%d', '%d', '%d', '%f', '%s', '%s', '%d', '%d', '%d', '%d']
        );
    }
    
    // =========================================================================
    // STEP 11: DA REMITS CASH
    // =========================================================================
    
    /**
     * Handle remittance confirmation
     */
    public function handle_remittance_confirmed($remittance_id, $da_id, $tenant_id) {
        global $wpdb;
        
        $remittance = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_remittances WHERE id = %d AND tenant_id = %d",
            $remittance_id, $tenant_id
        ));
        
        if (!$remittance) return;
        
        // Get orders in this remittance
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT order_id, amount FROM {$wpdb->prefix}sf_remittance_orders 
             WHERE remittance_id = %d AND tenant_id = %d",
            $remittance_id, $tenant_id
        ));
        
        foreach ($orders as $order) {
            // Update cash tracking
            $wpdb->update(
                $wpdb->prefix . 'sf_cash_tracking',
                [
                    'status' => 'remitted',
                    'remitted_at' => current_time('mysql'),
                    'remittance_id' => $remittance_id
                ],
                ['order_id' => $order->order_id, 'tenant_id' => $tenant_id],
                ['%s', '%s', '%d'],
                ['%d', '%d']
            );
            
            // Update order cash status
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'cash_status' => 'remitted',
                    'cash_remitted_at' => current_time('mysql')
                ],
                ['id' => $order->order_id, 'tenant_id' => $tenant_id],
                ['%s', '%s'],
                ['%d', '%d']
            );
            
            // Update DA fee eligibility
            $wpdb->update(
                $wpdb->prefix . 'sf_da_delivery_fees',
                ['cash_remitted' => 1],
                ['order_id' => $order->order_id, 'da_id' => $da_id, 'tenant_id' => $tenant_id],
                ['%d'],
                ['%d', '%d', '%d']
            );
        }
        
        // Reduce DA cash balance
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET cash_balance = cash_balance - %f 
             WHERE id = %d AND tenant_id = %d",
            $remittance->actual_amount, $da_id, $tenant_id
        ));
        
        // Check for discrepancy
        if (abs($remittance->discrepancy_amount) >= 100) {
            $this->create_discrepancy(
                'remittance',
                $remittance_id,
                $da_id,
                $remittance->expected_amount,
                $remittance->actual_amount,
                $tenant_id
            );
        }
        
        // Trigger cash inflow
        do_action('sf_cash_inflow', $remittance->actual_amount, $tenant_id);
    }
    
    // =========================================================================
    // STEP 12: COMMISSIONS BECOME ELIGIBLE
    // =========================================================================
    
    /**
     * Make commissions eligible after remittance (CRITICAL)
     */
    public function make_commissions_eligible($remittance_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Get orders in this remittance
        $order_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT order_id FROM {$wpdb->prefix}sf_remittance_orders 
             WHERE remittance_id = %d AND tenant_id = %d",
            $remittance_id, $tenant_id
        ));
        
        if (empty($order_ids)) return;
        
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        $params = array_merge([$tenant_id], $order_ids);
        
        // Update commissions to ELIGIBLE (now they can be paid)
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_commissions 
             SET status = 'eligible' 
             WHERE tenant_id = %d 
             AND order_id IN ($placeholders) 
             AND status = 'pending'",
            ...$params
        ));
        
        do_action('sf_commissions_eligible', $order_ids, $tenant_id);
    }
    
    /**
     * Make DA fees eligible after remittance and reconciliation
     */
    public function make_da_fees_eligible($remittance_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Check if DA has passed weekly reconciliation
        $reconciliation_passed = $this->check_da_reconciliation_status($da_id, $tenant_id);
        
        if (!$reconciliation_passed) {
            // Fees remain pending until reconciliation
            return;
        }
        
        // Get orders in this remittance
        $order_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT order_id FROM {$wpdb->prefix}sf_remittance_orders 
             WHERE remittance_id = %d AND tenant_id = %d",
            $remittance_id, $tenant_id
        ));
        
        if (empty($order_ids)) return;
        
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        $params = array_merge([$tenant_id, $da_id], $order_ids);
        
        // Update DA fees to ELIGIBLE
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_da_delivery_fees 
             SET status = 'eligible', reconciliation_passed = 1 
             WHERE tenant_id = %d 
             AND da_id = %d
             AND order_id IN ($placeholders) 
             AND status = 'pending'
             AND order_delivered = 1
             AND cash_remitted = 1",
            ...$params
        ));
    }
    
    // =========================================================================
    // STEP 13: BANK/POS RECONCILIATION
    // =========================================================================
    
    /**
     * Handle bank deposit confirmation
     */
    public function handle_deposit_confirmed($deposit_id, $tenant_id) {
        // Update expected deposit as matched
        global $wpdb;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_bank_expected_deposits',
            [
                'status' => 'confirmed',
                'confirmed_at' => current_time('mysql')
            ],
            ['id' => $deposit_id, 'tenant_id' => $tenant_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        
        // Get deposit amount and trigger cash inflow
        $deposit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_expected_deposits WHERE id = %d",
            $deposit_id
        ));
        
        if ($deposit) {
            do_action('sf_cash_inflow', $deposit->amount, $tenant_id);
        }
    }
    
    /**
     * Handle POS transaction matching
     */
    public function handle_pos_matched($transaction_id, $tenant_id) {
        global $wpdb;
        
        $transaction = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pos_transactions WHERE id = %d AND tenant_id = %d",
            $transaction_id, $tenant_id
        ));
        
        if (!$transaction || !$transaction->order_id) return;
        
        // Update order payment confirmation
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            ['cash_status' => 'remitted'], // POS = immediate confirmation
            ['id' => $transaction->order_id, 'tenant_id' => $tenant_id],
            ['%s'],
            ['%d', '%d']
        );
        
        // Update DA fee eligibility for POS orders
        $wpdb->update(
            $wpdb->prefix . 'sf_da_delivery_fees',
            ['payment_confirmed' => 1, 'cash_remitted' => 1],
            ['order_id' => $transaction->order_id, 'tenant_id' => $tenant_id],
            ['%d', '%d'],
            ['%d', '%d']
        );
        
        // Make commissions eligible immediately for POS
        $wpdb->update(
            $wpdb->prefix . 'sf_commissions',
            ['status' => 'eligible'],
            ['order_id' => $transaction->order_id, 'tenant_id' => $tenant_id, 'status' => 'pending'],
            ['%s'],
            ['%d', '%d', '%s']
        );
        
        do_action('sf_cash_inflow', $transaction->net_amount, $tenant_id);
    }
    
    // =========================================================================
    // STEP 14: PROFIT FIRST ALLOCATION
    // =========================================================================
    
    /**
     * Trigger Profit First allocation on cash inflow
     */
    public function trigger_profit_first_allocation($amount, $tenant_id) {
        // This hooks into the existing SF_Profit_First module
        do_action('sf_profit_first_allocate', $amount, $tenant_id);
    }
    
    // =========================================================================
    // AUTO-ASSIGNMENT ALGORITHMS
    // =========================================================================
    
    /**
     * Auto-assign lead to telesales
     */
    private function auto_assign_lead($queue_id, $tenant_id) {
        global $wpdb;
        
        // Find available telesales with lowest current workload
        $telesales = $wpdb->get_row($wpdb->prepare(
            "SELECT u.ID, COUNT(q.id) as current_load
             FROM {$wpdb->users} u
             INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
             LEFT JOIN {$wpdb->prefix}sf_telesales_queue q 
                 ON u.ID = q.assigned_to 
                 AND q.status IN ('assigned', 'in_call')
                 AND q.tenant_id = %d
             WHERE um.meta_key = '{$wpdb->prefix}sf_tenant_id' 
             AND um.meta_value = %d
             AND EXISTS (
                 SELECT 1 FROM {$wpdb->usermeta} um2 
                 WHERE um2.user_id = u.ID 
                 AND um2.meta_key = '{$wpdb->prefix}capabilities' 
                 AND um2.meta_value LIKE %s
             )
             GROUP BY u.ID
             ORDER BY current_load ASC
             LIMIT 1",
            $tenant_id, $tenant_id, '%sf_telesales%'
        ));
        
        if ($telesales) {
            $wpdb->update(
                $wpdb->prefix . 'sf_telesales_queue',
                [
                    'assigned_to' => $telesales->ID,
                    'assigned_at' => current_time('mysql'),
                    'status' => 'assigned'
                ],
                ['id' => $queue_id],
                ['%d', '%s', '%s'],
                ['%d']
            );
        }
    }
    
    /**
     * Auto-assign order to DA
     */
    private function auto_assign_order($order_id, $tenant_id) {
        global $wpdb;
        
        // Get order details
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) return;
        
        // Find best DA: same state, active, has capacity, best DSR
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT id, 
                    (max_daily_orders - current_assigned) as capacity,
                    delivery_success_rate as dsr
             FROM {$wpdb->prefix}sf_delivery_agents
             WHERE tenant_id = %d
             AND state = %s
             AND status = 'active'
             AND current_assigned < max_daily_orders
             AND cash_balance < cash_liability_limit
             AND (reconciliation_status != 'failed' OR reconciliation_status IS NULL)
             ORDER BY 
                 delivery_success_rate DESC,
                 current_assigned ASC
             LIMIT 1",
            $tenant_id, $order->customer_state
        ));
        
        if ($da) {
            // Trigger assignment
            do_action('sf_order_assigned', $order_id, $da->id, $tenant_id);
        }
    }
    
    // =========================================================================
    // HELPER METHODS
    // =========================================================================
    
    private function is_repeat_customer($phone, $tenant_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
             WHERE customer_phone = %s AND tenant_id = %d AND status = 'delivered'",
            $phone, $tenant_id
        ));
    }
    
    private function store_quality_score_breakdown($queue_id, $lead_data, $tenant_id) {
        // Implementation for detailed scoring storage
    }
    
    private function determine_logistics_priority($order) {
        // VIP customers or high-value orders
        if ($order->total_amount > 100000) return 'high';
        return 'normal';
    }
    
    private function get_available_stock($product_id, $tenant_id, $location_type) {
        global $wpdb;
        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT quantity, reserved FROM {$wpdb->prefix}sf_inventory 
             WHERE product_id = %d AND tenant_id = %d AND location_type = %s",
            $product_id, $tenant_id, $location_type
        ));
        return $result ? ($result->quantity - $result->reserved) : 0;
    }
    
    private function get_default_warehouse($tenant_id) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_warehouses WHERE tenant_id = %d AND is_default = 1",
            $tenant_id
        )) ?: 1;
    }
    
    private function increment_reserved_stock($product_id, $tenant_id, $location_type, $quantity) {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_inventory 
             SET reserved = reserved + %d 
             WHERE product_id = %d AND tenant_id = %d AND location_type = %s",
            $quantity, $product_id, $tenant_id, $location_type
        ));
    }
    
    private function adjust_stock($product_id, $tenant_id, $location_type, $location_id, $quantity, $reason, $reference_id) {
        global $wpdb;
        
        // Update stock
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_inventory 
             SET quantity = quantity + %d,
                 reserved = GREATEST(0, reserved + %d)
             WHERE product_id = %d AND tenant_id = %d AND location_type = %s AND location_id = %d",
            $quantity, ($quantity < 0 ? $quantity : 0), $product_id, $tenant_id, $location_type, $location_id
        ));
        
        // Log movement
        $wpdb->insert(
            $wpdb->prefix . 'sf_inventory_movements',
            [
                'tenant_id' => $tenant_id,
                'product_id' => $product_id,
                'quantity' => $quantity,
                'movement_type' => $reason,
                'reference_type' => 'order',
                'reference_id' => $reference_id,
                'location_type' => $location_type,
                'location_id' => $location_id
            ],
            ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%d']
        );
    }
    
    private function adjust_da_custody($da_id, $product_id, $tenant_id, $quantity) {
        global $wpdb;
        
        // Upsert DA custody
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_da_custody (tenant_id, da_id, product_id, quantity)
             VALUES (%d, %d, %d, %d)
             ON DUPLICATE KEY UPDATE quantity = quantity + %d",
            $tenant_id, $da_id, $product_id, max(0, $quantity), $quantity
        ));
    }
    
    private function update_da_trip($order_id, $tenant_id, $action) {
        global $wpdb;
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT da_id FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order || !$order->da_id) return;
        
        $today = date('Y-m-d');
        
        // Upsert trip
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_da_trips (tenant_id, da_id, trip_date, total_orders)
             VALUES (%d, %d, %s, 1)
             ON DUPLICATE KEY UPDATE total_orders = total_orders + 1",
            $tenant_id, $order->da_id, $today
        ));
        
        if ($action === 'pickup') {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_da_trips 
                 SET status = 'in_progress', started_at = COALESCE(started_at, NOW())
                 WHERE tenant_id = %d AND da_id = %d AND trip_date = %s",
                $tenant_id, $order->da_id, $today
            ));
        } elseif ($action === 'delivery') {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_da_trips 
                 SET delivered_orders = delivered_orders + 1
                 WHERE tenant_id = %d AND da_id = %d AND trip_date = %s",
                $tenant_id, $order->da_id, $today
            ));
        }
    }
    
    private function log_order_status_change($order_id, $tenant_id, $old_status, $new_status, $changed_by_type, $notes = '') {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'sf_order_status_history',
            [
                'tenant_id' => $tenant_id,
                'order_id' => $order_id,
                'old_status' => $old_status,
                'new_status' => $new_status,
                'changed_by_type' => $changed_by_type,
                'notes' => $notes
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s']
        );
    }
    
    /**
     * Get commission rate (configurable via filters and database)
     * 
     * @param string $type Commission type (telesales, media_buyer, da_delivery)
     * @param int $tenant_id Tenant ID
     * @return float Commission rate (percentage or flat amount)
     */
    private function get_commission_rate($type, $tenant_id) {
        // Try to get from tenant settings first
        $tenant_rates = SF_Settings::get($tenant_id, 'commission_rates', null);
        
        if ($tenant_rates && isset($tenant_rates[$type])) {
            $rate = (float) $tenant_rates[$type];
        } else {
            // Fall back to defaults
            $rate = self::DEFAULT_COMMISSION_RATES[$type] ?? 0;
        }
        
        // Allow filter overrides
        return apply_filters("sf_commission_rate_{$type}", $rate, $tenant_id);
    }
    
    /**
     * Calculate delivery fee based on location
     * 
     * @param object $order Order object
     * @param int $tenant_id Tenant ID
     * @return float Delivery fee amount
     */
    private function calculate_delivery_fee($order, $tenant_id) {
        // Get base fee from settings or use default
        $base_fee = (float) SF_Settings::get($tenant_id, 'base_delivery_fee', self::DEFAULT_DELIVERY_FEE);
        $location_multiplier = 1.0;
        
        // Get premium states from settings or use defaults
        $premium_states = SF_Settings::get($tenant_id, 'premium_states', self::PREMIUM_STATES);
        $premium_multiplier = (float) SF_Settings::get($tenant_id, 'premium_state_multiplier', self::PREMIUM_STATE_MULTIPLIER);
        
        // Apply premium state multiplier
        if (in_array($order->customer_state, $premium_states)) {
            $location_multiplier = $premium_multiplier;
        }
        
        $fee = $base_fee * $location_multiplier;
        
        return apply_filters('sf_delivery_fee', $fee, $order, $tenant_id);
    }
    
    private function create_discrepancy($type, $entity_id, $da_id, $expected, $actual, $tenant_id) {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'sf_discrepancies',
            [
                'tenant_id' => $tenant_id,
                'entity_type' => $type,
                'entity_id' => $entity_id,
                'da_id' => $da_id,
                'expected_amount' => $expected,
                'actual_amount' => $actual,
                'discrepancy_amount' => $actual - $expected,
                'status' => 'open'
            ],
            ['%d', '%s', '%d', '%d', '%f', '%f', '%f', '%s']
        );
    }
    
    private function check_da_reconciliation_status($da_id, $tenant_id) {
        global $wpdb;
        $status = $wpdb->get_var($wpdb->prepare(
            "SELECT reconciliation_status FROM {$wpdb->prefix}sf_delivery_agents 
             WHERE id = %d AND tenant_id = %d",
            $da_id, $tenant_id
        ));
        return $status === 'passed';
    }
    
    // =========================================================================
    // CRON JOBS
    // =========================================================================
    
    /**
     * Check for overdue cash remittances
     */
    public function check_overdue_cash() {
        global $wpdb;
        
        // Find overdue cash tracking records
        $overdue = $wpdb->get_results(
            "SELECT ct.*, da.full_name as da_name, o.order_number
             FROM {$wpdb->prefix}sf_cash_tracking ct
             INNER JOIN {$wpdb->prefix}sf_delivery_agents da ON ct.da_id = da.id
             INNER JOIN {$wpdb->prefix}sf_orders o ON ct.order_id = o.id
             WHERE ct.status = 'pending_remit'
             AND ct.remittance_deadline < NOW()
             AND ct.is_overdue = 0"
        );
        
        $processed_count = 0;
        
        foreach ($overdue as $record) {
            // Mark as overdue
            $wpdb->update(
                $wpdb->prefix . 'sf_cash_tracking',
                [
                    'is_overdue' => 1,
                    'overdue_hours' => ceil((time() - strtotime($record->remittance_deadline)) / 3600)
                ],
                ['id' => $record->id],
                ['%d', '%d'],
                ['%d']
            );
            
            // Get penalty amount (configurable per tenant)
            $penalty = (float) SF_Settings::get(
                $record->tenant_id, 
                'late_remittance_penalty', 
                self::LATE_REMITTANCE_PENALTY
            );
            
            // Create deduction record
            $wpdb->insert(
                $wpdb->prefix . 'sf_da_deductions',
                [
                    'tenant_id' => $record->tenant_id,
                    'da_id' => $record->da_id,
                    'deduction_type' => 'late_remittance',
                    'amount' => $penalty,
                    'description' => sprintf(
                        'Late remittance for order #%s (₦%s penalty)',
                        $record->order_number,
                        number_format($penalty)
                    ),
                    'source_entity_type' => 'cash_tracking',
                    'source_entity_id' => $record->id,
                    'status' => 'pending'
                ],
                ['%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s']
            );
            
            // Log the penalty
            SF_Audit::log(
                'late_remittance_penalty',
                "Late remittance penalty of ₦{$penalty} applied for order #{$record->order_number}",
                $record->da_id,
                $record->tenant_id
            );
            
            $processed_count++;
            
            // Send alert
            do_action('sf_overdue_cash_alert', $record);
        }
        
        if ($processed_count > 0) {
            error_log("SF_Order_Lifecycle: Processed {$processed_count} overdue remittances");
        }
    }
    
    /**
     * Check for missed reconciliation deadlines (Friday 12 noon)
     */
    public function check_reconciliation_deadlines() {
        global $wpdb;
        
        // Find missed reconciliations
        $missed = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}sf_da_reconciliations
             WHERE status = 'pending'
             AND deadline < NOW()"
        );
        
        $processed_count = 0;
        
        foreach ($missed as $rec) {
            // Mark as failed
            $wpdb->update(
                $wpdb->prefix . 'sf_da_reconciliations',
                ['status' => 'failed'],
                ['id' => $rec->id],
                ['%s'],
                ['%d']
            );
            
            // Update DA reconciliation status
            $wpdb->update(
                $wpdb->prefix . 'sf_delivery_agents',
                ['reconciliation_status' => 'failed'],
                ['id' => $rec->da_id, 'tenant_id' => $rec->tenant_id],
                ['%s'],
                ['%d', '%d']
            );
            
            // Get penalty amount (configurable per tenant)
            $penalty = (float) SF_Settings::get(
                $rec->tenant_id,
                'reconciliation_fail_penalty',
                self::RECONCILIATION_FAIL_PENALTY
            );
            
            // Create deduction
            $wpdb->insert(
                $wpdb->prefix . 'sf_da_deductions',
                [
                    'tenant_id' => $rec->tenant_id,
                    'da_id' => $rec->da_id,
                    'deduction_type' => 'reconciliation_fail',
                    'amount' => $penalty,
                    'description' => sprintf(
                        'Missed weekly reconciliation deadline (₦%s penalty)',
                        number_format($penalty)
                    ),
                    'source_entity_type' => 'reconciliation',
                    'source_entity_id' => $rec->id,
                    'status' => 'pending'
                ],
                ['%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s']
            );
            
            // FREEZE DA FEES until resolved
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_da_delivery_fees 
                 SET reconciliation_passed = 0 
                 WHERE da_id = %d AND tenant_id = %d AND status = 'pending'",
                $rec->da_id, $rec->tenant_id
            ));
            
            // Log the penalty
            SF_Audit::log(
                'reconciliation_failed',
                "Reconciliation failed penalty of ₦{$penalty} applied",
                $rec->da_id,
                $rec->tenant_id
            );
            
            $processed_count++;
            
            do_action('sf_reconciliation_failed', $rec);
        }
        
        if ($processed_count > 0) {
            error_log("SF_Order_Lifecycle: Processed {$processed_count} missed reconciliation deadlines");
        }
    }
}

// Initialize
SF_Order_Lifecycle::get_instance();
