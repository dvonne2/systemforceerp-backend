<?php
/**
 * Controlled Logistics Transfer Costing (CLTC) - Business Logic
 * 
 * Fraud Prevention Module for Warehouse → Delivery Agent Transfers
 * 
 * KEY RULES:
 * 1. Cost fields are LOCKED until park arrival
 * 2. All costs require manager approval
 * 3. Costs must fall within tenant-defined thresholds
 * 4. Minimum product quantity enforced
 * 5. Full audit trail on all actions
 * 
 * @package SystemForce_ERP
 * @since 5.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Logistics_Transfer {

    // Status Constants
    const STATUS_DRAFT = 'DRAFT';
    const STATUS_AWAITING_COST_ENTRY = 'AWAITING_COST_ENTRY';
    const STATUS_PENDING_APPROVAL = 'PENDING_APPROVAL';
    const STATUS_APPROVED = 'APPROVED';
    const STATUS_REJECTED = 'REJECTED';
    const STATUS_IN_TRANSIT = 'IN_TRANSIT';
    const STATUS_AWAITING_PICKUP = 'AWAITING_PICKUP_CONFIRMATION';
    const STATUS_COMPLETED = 'COMPLETED';
    const STATUS_CANCELLED = 'CANCELLED';

    // Cost Status Constants
    const COST_PENDING = 'PENDING';
    const COST_WITHIN_THRESHOLD = 'WITHIN_THRESHOLD';
    const COST_BELOW_THRESHOLD = 'BELOW_THRESHOLD';
    const COST_ABOVE_THRESHOLD = 'ABOVE_THRESHOLD';

    /**
     * Get tenant ID
     */
    private static function get_tenant_id() {
        return get_current_tenant_id();
    }

    // =========================================================================
    // SETTINGS MANAGEMENT
    // =========================================================================

    /**
     * Get tenant settings (with defaults)
     */
    public static function get_settings($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: self::get_tenant_id();
        
        $settings = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_transfer_settings WHERE tenant_id = %d",
            $tenant_id
        ), ARRAY_A);
        
        // Return defaults if no settings exist
        if (!$settings) {
            return [
                'tenant_id' => $tenant_id,
                'min_cost_per_product' => 150.00,
                'max_cost_per_product' => 200.00,
                'min_stockkeeper_fee' => 500.00,
                'max_stockkeeper_fee' => 1000.00,
                'max_pickup_fee' => 1500.00,
                'min_products_per_transfer' => 5,
                'auto_approve_threshold' => null,
                'escalation_enabled' => true,
                'escalation_after_minutes' => 30,
                'require_photo_proof' => false,
                'require_park_receipt' => false,
                'currency' => 'NGN'
            ];
        }
        
        return $settings;
    }

    /**
     * Update tenant settings
     */
    public static function update_settings($data) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        // Validate thresholds
        if ($data['min_cost_per_product'] >= $data['max_cost_per_product']) {
            return new WP_Error('invalid_threshold', __('Minimum cost must be less than maximum cost', 'systemforce-erp'));
        }
        
        if ($data['min_stockkeeper_fee'] >= $data['max_stockkeeper_fee']) {
            return new WP_Error('invalid_threshold', __('Minimum stockkeeper fee must be less than maximum', 'systemforce-erp'));
        }
        
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_logistics_transfer_settings WHERE tenant_id = %d",
            $tenant_id
        ));
        
        $data['tenant_id'] = $tenant_id;
        $data['updated_by'] = get_current_user_id();
        $data['updated_at'] = current_time('mysql');
        
        if ($existing) {
            $wpdb->update(
                $wpdb->prefix . 'sf_logistics_transfer_settings',
                $data,
                ['tenant_id' => $tenant_id]
            );
        } else {
            $wpdb->insert($wpdb->prefix . 'sf_logistics_transfer_settings', $data);
        }
        
        self::log_audit(null, 'THRESHOLD_CHANGED', null, json_encode($data));
        
        return self::get_settings();
    }

    // =========================================================================
    // PHASE 1: TRANSFER CREATION (PRE-PARK)
    // =========================================================================

    /**
     * Create new transfer (DRAFT status)
     * Cost fields are LOCKED at this stage
     */
    public static function create_transfer($data) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $settings = self::get_settings();
        
        // Validate required fields
        if (empty($data['source_warehouse_id'])) {
            return new WP_Error('missing_source', __('Source warehouse is required', 'systemforce-erp'));
        }
        
        if (empty($data['destination_agent_id'])) {
            return new WP_Error('missing_destination', __('Destination delivery agent is required', 'systemforce-erp'));
        }
        
        if (empty($data['items']) || !is_array($data['items'])) {
            return new WP_Error('missing_items', __('At least one product item is required', 'systemforce-erp'));
        }
        
        // Calculate total products
        $total_products = 0;
        foreach ($data['items'] as $item) {
            $total_products += intval($item['quantity']);
        }
        
        // FRAUD CONTROL: Enforce minimum products per transfer
        if ($total_products < $settings['min_products_per_transfer']) {
            return new WP_Error(
                'insufficient_products',
                sprintf(
                    'Minimum %d products required per transfer. You have %d. Add more products to reduce per-unit cost.',
                    $settings['min_products_per_transfer'],
                    $total_products
                )
            );
        }
        
        // Generate reference
        $reference = self::generate_reference();
        
        // Create transfer record - COST FIELDS ARE NULL (LOCKED)
        $transfer_data = [
            'tenant_id' => $tenant_id,
            'transfer_reference' => $reference,
            'status' => self::STATUS_DRAFT,
            'source_warehouse_id' => $data['source_warehouse_id'],
            'destination_agent_id' => $data['destination_agent_id'],
            'destination_park_name' => $data['destination_park_name'] ?? null,
            'destination_park_location' => $data['destination_park_location'] ?? null,
            'total_products' => $total_products,
            'total_skus' => count($data['items']),
            // COST FIELDS INTENTIONALLY NULL - Cannot be entered pre-park
            'transport_cost' => null,
            'cost_per_product' => null,
            'stockkeeper_fee' => null,
            'pickup_fee' => null,
            'cost_status' => self::COST_PENDING,
            'created_at' => current_time('mysql'),
            'created_by' => get_current_user_id()
        ];
        
        $wpdb->insert($wpdb->prefix . 'sf_logistics_transfers', $transfer_data);
        $transfer_id = $wpdb->insert_id;
        
        // Add items
        foreach ($data['items'] as $item) {
            $wpdb->insert($wpdb->prefix . 'sf_logistics_transfer_items', [
                'tenant_id' => $tenant_id,
                'transfer_id' => $transfer_id,
                'sku_id' => $item['sku_id'],
                'sku_code' => $item['sku_code'],
                'product_name' => $item['product_name'],
                'quantity' => $item['quantity'],
                'unit_cost' => $item['unit_cost'] ?? null,
                'total_value' => ($item['unit_cost'] ?? 0) * $item['quantity']
            ]);
        }
        
        // Audit log
        self::log_audit($transfer_id, 'CREATED', null, json_encode([
            'total_products' => $total_products,
            'total_skus' => count($data['items'])
        ]));
        
        do_action('sf_logistics_transfer_created', $transfer_id, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Generate transfer reference
     */
    private static function generate_reference() {
        $prefix = 'LT';
        $date = date('Ymd');
        $random = strtoupper(substr(md5(uniqid(random_int(), true)), 0, 4));
        return "{$prefix}-{$date}-{$random}";
    }

    // =========================================================================
    // PHASE 2: PARK ARRIVAL & COST ENTRY
    // =========================================================================

    /**
     * Mark arrival at park - enables cost entry
     */
    public static function mark_arrived_at_park($transfer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        if ($transfer['status'] !== self::STATUS_DRAFT) {
            return new WP_Error('invalid_status', __('Transfer must be in DRAFT status', 'systemforce-erp'));
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => self::STATUS_AWAITING_COST_ENTRY,
                'arrived_at_park_at' => current_time('mysql'),
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'ARRIVED_AT_PARK');
        
        do_action('sf_logistics_transfer_at_park', $transfer_id, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Enter transport cost (ONLY allowed after park arrival)
     * This is the key fraud prevention point
     */
    public static function enter_transport_cost($transfer_id, $transport_cost, $justification = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $settings = self::get_settings();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        // FRAUD CONTROL: Only allow cost entry after park arrival
        if ($transfer['status'] !== self::STATUS_AWAITING_COST_ENTRY) {
            return new WP_Error(
                'cost_entry_blocked',
                'Transport cost can only be entered after arriving at the park. Current status: ' . $transfer['status']
            );
        }
        
        // Calculate cost per product
        $cost_per_product = $transfer['total_products'] > 0 
            ? round($transport_cost / $transfer['total_products'], 2) 
            : 0;
        
        // Validate against thresholds
        $cost_status = self::validate_cost_threshold(
            $cost_per_product,
            $settings['min_cost_per_product'],
            $settings['max_cost_per_product']
        );
        
        // Calculate variance
        $threshold_mid = ($settings['min_cost_per_product'] + $settings['max_cost_per_product']) / 2;
        $variance = $cost_per_product - $threshold_mid;
        $variance_percent = $threshold_mid > 0 ? round(($variance / $threshold_mid) * 100, 2) : 0;
        
        // Determine if approval is required
        $approval_required = true;
        if ($settings['auto_approve_threshold'] && $cost_per_product <= $settings['auto_approve_threshold']) {
            $approval_required = false;
        }
        if ($cost_status === self::COST_ABOVE_THRESHOLD) {
            $approval_required = true; // Always require approval if above threshold
        }
        
        // Update transfer
        $new_status = $approval_required ? self::STATUS_PENDING_APPROVAL : self::STATUS_APPROVED;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'transport_cost' => $transport_cost,
                'transport_cost_entered_at' => current_time('mysql'),
                'cost_per_product' => $cost_per_product,
                'cost_status' => $cost_status,
                'threshold_variance' => $variance,
                'threshold_variance_percent' => $variance_percent,
                'approval_required' => $approval_required ? 1 : 0,
                'status' => $new_status,
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'COST_ENTERED', null, json_encode([
            'transport_cost' => $transport_cost,
            'cost_per_product' => $cost_per_product,
            'cost_status' => $cost_status,
            'variance' => $variance,
            'approval_required' => $approval_required
        ]));
        
        // If approval required, create approval request
        if ($approval_required) {
            self::create_approval_request($transfer_id, $transport_cost, $cost_per_product, $cost_status, $justification);
            do_action('sf_logistics_transfer_approval_needed', $transfer_id, $cost_per_product, $cost_status, $tenant_id);
        } else {
            // Auto-approved
            $wpdb->update(
                $wpdb->prefix . 'sf_logistics_transfers',
                [
                    'approved_by' => 0, // System auto-approval
                    'approved_at' => current_time('mysql'),
                    'approval_notes' => 'Auto-approved: cost within threshold'
                ],
                ['id' => $transfer_id]
            );
            self::log_audit($transfer_id, 'APPROVED', null, 'Auto-approved by system');
        }
        
        // Update manager stats
        self::update_manager_stats(get_current_user_id(), $transfer);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Validate cost against threshold
     */
    private static function validate_cost_threshold($cost, $min, $max) {
        if ($cost < $min) {
            return self::COST_BELOW_THRESHOLD;
        } elseif ($cost > $max) {
            return self::COST_ABOVE_THRESHOLD;
        }
        return self::COST_WITHIN_THRESHOLD;
    }

    // =========================================================================
    // PHASE 3: APPROVAL WORKFLOW
    // =========================================================================

    /**
     * Create approval request
     */
    private static function create_approval_request($transfer_id, $transport_cost, $cost_per_product, $cost_status, $justification = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $settings = self::get_settings();
        
        $wpdb->insert($wpdb->prefix . 'sf_logistics_transfer_approvals', [
            'tenant_id' => $tenant_id,
            'transfer_id' => $transfer_id,
            'requested_by' => get_current_user_id(),
            'requested_at' => current_time('mysql'),
            'transport_cost' => $transport_cost,
            'cost_per_product' => $cost_per_product,
            'cost_status' => $cost_status,
            'threshold_min' => $settings['min_cost_per_product'],
            'threshold_max' => $settings['max_cost_per_product'],
            'justification' => $justification,
            'decision' => 'PENDING'
        ]);
        
        self::log_audit($transfer_id, 'APPROVAL_REQUESTED');
        
        return $wpdb->insert_id;
    }

    /**
     * Approve transfer cost
     */
    public static function approve_transfer($transfer_id, $notes = null) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        if ($transfer['status'] !== self::STATUS_PENDING_APPROVAL) {
            return new WP_Error('invalid_status', __('Transfer is not pending approval', 'systemforce-erp'));
        }
        
        // Update transfer
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => self::STATUS_APPROVED,
                'approved_by' => get_current_user_id(),
                'approved_at' => current_time('mysql'),
                'approval_notes' => $notes,
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        // Update approval record
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfer_approvals',
            [
                'decision' => 'APPROVED',
                'decided_by' => get_current_user_id(),
                'decided_at' => current_time('mysql'),
                'decision_notes' => $notes
            ],
            ['transfer_id' => $transfer_id, 'decision' => 'PENDING']
        );
        
        self::log_audit($transfer_id, 'APPROVED', null, $notes);
        
        // Update manager stats
        self::increment_manager_approval_stat(
            $transfer['created_by'],
            'approvals_granted'
        );
        
        do_action('sf_logistics_transfer_approved', $transfer_id, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Reject transfer cost
     */
    public static function reject_transfer($transfer_id, $reason) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        if (empty($reason)) {
            return new WP_Error('missing_reason', __('Rejection reason is required', 'systemforce-erp'));
        }
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        if ($transfer['status'] !== self::STATUS_PENDING_APPROVAL) {
            return new WP_Error('invalid_status', __('Transfer is not pending approval', 'systemforce-erp'));
        }
        
        // Update transfer
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => self::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        // Update approval record
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfer_approvals',
            [
                'decision' => 'REJECTED',
                'decided_by' => get_current_user_id(),
                'decided_at' => current_time('mysql'),
                'decision_notes' => $reason
            ],
            ['transfer_id' => $transfer_id, 'decision' => 'PENDING']
        );
        
        self::log_audit($transfer_id, 'REJECTED', null, $reason);
        
        // Update manager stats
        self::increment_manager_approval_stat(
            $transfer['created_by'],
            'approvals_rejected'
        );
        
        do_action('sf_logistics_transfer_rejected', $transfer_id, $reason, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Request revision
     */
    public static function request_revision($transfer_id, $notes) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        if ($transfer['status'] !== self::STATUS_PENDING_APPROVAL) {
            return new WP_Error('invalid_status', __('Transfer is not pending approval', 'systemforce-erp'));
        }
        
        // Reset to cost entry state
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => self::STATUS_AWAITING_COST_ENTRY,
                'transport_cost' => null,
                'cost_per_product' => null,
                'cost_status' => self::COST_PENDING,
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        // Update approval record
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfer_approvals',
            [
                'decision' => 'REVISION_REQUESTED',
                'decided_by' => get_current_user_id(),
                'decided_at' => current_time('mysql'),
                'decision_notes' => $notes
            ],
            ['transfer_id' => $transfer_id, 'decision' => 'PENDING']
        );
        
        self::log_audit($transfer_id, 'REVISION_REQUESTED', null, $notes);
        
        do_action('sf_logistics_transfer_revision_requested', $transfer_id, $notes, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    // =========================================================================
    // PHASE 4: IN-TRANSIT (LOCKED)
    // =========================================================================

    /**
     * Mark transfer as departed (in-transit)
     * All costs become READ-ONLY
     */
    public static function mark_departed($transfer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        if ($transfer['status'] !== self::STATUS_APPROVED) {
            return new WP_Error('invalid_status', __('Transfer must be approved before departure', 'systemforce-erp'));
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => self::STATUS_IN_TRANSIT,
                'departed_at' => current_time('mysql'),
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'DEPARTED');
        
        do_action('sf_logistics_transfer_departed', $transfer_id, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    // =========================================================================
    // PHASE 5: DESTINATION CONFIRMATION
    // =========================================================================

    /**
     * Enter stockkeeper fee
     */
    public static function enter_stockkeeper_fee($transfer_id, $fee) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $settings = self::get_settings();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        if (!in_array($transfer['status'], [self::STATUS_IN_TRANSIT, self::STATUS_AWAITING_PICKUP])) {
            return new WP_Error('invalid_status', __('Transfer must be in-transit or awaiting pickup', 'systemforce-erp'));
        }
        
        // Validate fee
        $fee_status = self::COST_WITHIN_THRESHOLD;
        if ($fee > $settings['max_stockkeeper_fee']) {
            $fee_status = self::COST_ABOVE_THRESHOLD;
        } elseif ($fee < $settings['min_stockkeeper_fee']) {
            $fee_status = self::COST_BELOW_THRESHOLD;
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'stockkeeper_fee' => $fee,
                'stockkeeper_fee_entered_at' => current_time('mysql'),
                'stockkeeper_fee_status' => $fee_status,
                'status' => self::STATUS_AWAITING_PICKUP,
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'STOCKKEEPER_FEE_ENTERED', null, json_encode([
            'fee' => $fee,
            'status' => $fee_status
        ]));
        
        // Recalculate totals
        self::recalculate_total_cost($transfer_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Enter pickup fee (delivery agent's transport to park)
     */
    public static function enter_pickup_fee($transfer_id, $fee) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $settings = self::get_settings();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        // FRAUD CONTROL: Reject if exceeds maximum
        if ($fee > $settings['max_pickup_fee']) {
            return new WP_Error(
                'pickup_fee_exceeded',
                sprintf(
                    'Pickup fee ₦%s exceeds maximum allowed ₦%s',
                    number_format($fee, 2),
                    number_format($settings['max_pickup_fee'], 2)
                )
            );
        }
        
        $fee_status = $fee <= $settings['max_pickup_fee'] 
            ? self::COST_WITHIN_THRESHOLD 
            : self::COST_ABOVE_THRESHOLD;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'pickup_fee' => $fee,
                'pickup_fee_entered_at' => current_time('mysql'),
                'pickup_fee_status' => $fee_status,
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'PICKUP_FEE_ENTERED', null, json_encode([
            'fee' => $fee,
            'status' => $fee_status
        ]));
        
        // Recalculate totals
        self::recalculate_total_cost($transfer_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Recalculate total logistics cost
     */
    private static function recalculate_total_cost($transfer_id) {
        global $wpdb;
        
        $transfer = self::get_transfer($transfer_id);
        
        $total = floatval($transfer['transport_cost'] ?? 0) +
                 floatval($transfer['stockkeeper_fee'] ?? 0) +
                 floatval($transfer['pickup_fee'] ?? 0);
        
        $cost_per_product = $transfer['total_products'] > 0 
            ? round($total / $transfer['total_products'], 2) 
            : 0;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'total_logistics_cost' => $total,
                'total_cost_per_product' => $cost_per_product
            ],
            ['id' => $transfer_id]
        );
    }

    // =========================================================================
    // PHASE 6: COMPLETION
    // =========================================================================

    /**
     * Mark transfer as picked up
     */
    public static function mark_picked_up($transfer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'picked_up_at' => current_time('mysql'),
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'PICKED_UP');
        
        do_action('sf_logistics_transfer_picked_up', $transfer_id, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Confirm items received
     */
    public static function confirm_items_received($transfer_id, $items_received) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        foreach ($items_received as $item) {
            $wpdb->update(
                $wpdb->prefix . 'sf_logistics_transfer_items',
                [
                    'quantity_received' => $item['quantity_received'],
                    'quantity_damaged' => $item['quantity_damaged'] ?? 0,
                    'quantity_missing' => $item['quantity_missing'] ?? 0,
                    'received_at' => current_time('mysql'),
                    'received_by' => get_current_user_id(),
                    'notes' => $item['notes'] ?? null
                ],
                ['id' => $item['item_id'], 'transfer_id' => $transfer_id]
            );
        }
        
        self::log_audit($transfer_id, 'ITEMS_RECEIVED', null, json_encode($items_received));
        
        return self::get_transfer($transfer_id);
    }

    /**
     * Complete transfer
     */
    public static function complete_transfer($transfer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = self::get_transfer($transfer_id);
        
        if (!$transfer) {
            return new WP_Error('not_found', __('Transfer not found', 'systemforce-erp'));
        }
        
        // Recalculate final totals
        self::recalculate_total_cost($transfer_id);
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_transfers',
            [
                'status' => self::STATUS_COMPLETED,
                'completed_at' => current_time('mysql'),
                'last_modified_by' => get_current_user_id(),
                'last_modified_at' => current_time('mysql')
            ],
            ['id' => $transfer_id, 'tenant_id' => $tenant_id]
        );
        
        self::log_audit($transfer_id, 'COMPLETED');
        
        // Update route statistics
        self::update_route_stats($transfer);
        
        do_action('sf_logistics_transfer_completed', $transfer_id, $tenant_id);
        
        return self::get_transfer($transfer_id);
    }

    // =========================================================================
    // DATA RETRIEVAL
    // =========================================================================

    /**
     * Get single transfer
     */
    public static function get_transfer($transfer_id) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $transfer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_transfers 
             WHERE id = %d AND tenant_id = %d",
            $transfer_id, $tenant_id
        ), ARRAY_A);
        
        if ($transfer) {
            $transfer['items'] = self::get_transfer_items($transfer_id);
            $transfer['approval_history'] = self::get_approval_history($transfer_id);
        }
        
        return $transfer;
    }

    /**
     * Get transfer items
     */
    public static function get_transfer_items($transfer_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_transfer_items WHERE transfer_id = %d",
            $transfer_id
        ), ARRAY_A);
    }

    /**
     * Get approval history
     */
    public static function get_approval_history($transfer_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_transfer_approvals 
             WHERE transfer_id = %d ORDER BY requested_at DESC",
            $transfer_id
        ), ARRAY_A);
    }

    /**
     * List transfers
     */
    public static function list_transfers($args = []) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $defaults = [
            'status' => null,
            'source_warehouse_id' => null,
            'destination_agent_id' => null,
            'created_by' => null,
            'date_from' => null,
            'date_to' => null,
            'page' => 1,
            'per_page' => 20
        ];
        $args = wp_parse_args($args, $defaults);
        
        $where = "tenant_id = %d";
        $params = [$tenant_id];
        
        if ($args['status']) {
            $where .= " AND status = %s";
            $params[] = $args['status'];
        }
        
        if ($args['source_warehouse_id']) {
            $where .= " AND source_warehouse_id = %d";
            $params[] = $args['source_warehouse_id'];
        }
        
        if ($args['destination_agent_id']) {
            $where .= " AND destination_agent_id = %d";
            $params[] = $args['destination_agent_id'];
        }
        
        if ($args['created_by']) {
            $where .= " AND created_by = %d";
            $params[] = $args['created_by'];
        }
        
        if ($args['date_from']) {
            $where .= " AND created_at >= %s";
            $params[] = $args['date_from'];
        }
        
        if ($args['date_to']) {
            $where .= " AND created_at <= %s";
            $params[] = $args['date_to'] . ' 23:59:59';
        }
        
        $offset = ($args['page'] - 1) * $args['per_page'];
        $params[] = $args['per_page'];
        $params[] = $offset;
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_transfers 
             WHERE {$where}
             ORDER BY created_at DESC
             LIMIT %d OFFSET %d",
            $params
        ), ARRAY_A);
        
        // Get total count
        array_pop($params); // Remove offset
        array_pop($params); // Remove limit
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_logistics_transfers WHERE {$where}",
            $params
        ));
        
        return [
            'transfers' => $results,
            'total' => (int)$total,
            'page' => $args['page'],
            'per_page' => $args['per_page'],
            'total_pages' => ceil($total / $args['per_page'])
        ];
    }

    /**
     * Get pending approvals
     */
    public static function get_pending_approvals() {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, a.requested_by, a.requested_at, a.justification,
                    a.cost_status as approval_cost_status
             FROM {$wpdb->prefix}sf_logistics_transfers t
             JOIN {$wpdb->prefix}sf_logistics_transfer_approvals a ON t.id = a.transfer_id
             WHERE t.tenant_id = %d 
             AND t.status = 'PENDING_APPROVAL'
             AND a.decision = 'PENDING'
             ORDER BY a.requested_at ASC",
            $tenant_id
        ), ARRAY_A);
    }

    // =========================================================================
    // AUDIT LOGGING
    // =========================================================================

    /**
     * Log audit entry
     */
    private static function log_audit($transfer_id, $action, $old_value = null, $new_value = null, $notes = null) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_logistics_transfer_audit', [
            'tenant_id' => self::get_tenant_id(),
            'transfer_id' => $transfer_id,
            'action' => $action,
            'old_value' => $old_value,
            'new_value' => $new_value,
            'notes' => $notes,
            'performed_by' => get_current_user_id(),
            'performed_at' => current_time('mysql'),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    }

    /**
     * Get audit trail
     */
    public static function get_audit_trail($transfer_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_transfer_audit 
             WHERE transfer_id = %d ORDER BY performed_at DESC",
            $transfer_id
        ), ARRAY_A);
    }

    // =========================================================================
    // STATISTICS & FRAUD DETECTION
    // =========================================================================

    /**
     * Update manager stats
     */
    private static function update_manager_stats($user_id, $transfer) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $month = (int)date('n');
        $year = (int)date('Y');
        
        // Get or create stats record
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_manager_stats 
             WHERE tenant_id = %d AND user_id = %d AND period_month = %d AND period_year = %d",
            $tenant_id, $user_id, $month, $year
        ), ARRAY_A);
        
        if (!$stats) {
            $wpdb->insert($wpdb->prefix . 'sf_logistics_manager_stats', [
                'tenant_id' => $tenant_id,
                'user_id' => $user_id,
                'period_month' => $month,
                'period_year' => $year,
                'total_transfers' => 0,
                'total_products_transferred' => 0,
                'total_transport_cost' => 0
            ]);
        }
        
        // Update stats
        $cost_field = 'transfers_within_threshold';
        if ($transfer['cost_status'] === self::COST_ABOVE_THRESHOLD) {
            $cost_field = 'transfers_above_threshold';
        } elseif ($transfer['cost_status'] === self::COST_BELOW_THRESHOLD) {
            $cost_field = 'transfers_below_threshold';
        }
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_logistics_manager_stats SET
                total_transfers = total_transfers + 1,
                total_products_transferred = total_products_transferred + %d,
                total_transport_cost = total_transport_cost + %f,
                {$cost_field} = {$cost_field} + 1,
                approvals_requested = approvals_requested + 1,
                last_transfer_date = CURDATE()
             WHERE tenant_id = %d AND user_id = %d AND period_month = %d AND period_year = %d",
            $transfer['total_products'],
            $transfer['transport_cost'],
            $tenant_id, $user_id, $month, $year
        ));
        
        // Recalculate avg cost and fraud score
        self::recalculate_manager_fraud_score($user_id, $month, $year);
    }

    /**
     * Increment manager approval stat
     */
    private static function increment_manager_approval_stat($user_id, $field) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        $month = (int)date('n');
        $year = (int)date('Y');
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_logistics_manager_stats SET {$field} = {$field} + 1
             WHERE tenant_id = %d AND user_id = %d AND period_month = %d AND period_year = %d",
            $tenant_id, $user_id, $month, $year
        ));
    }

    /**
     * Recalculate manager fraud score
     */
    private static function recalculate_manager_fraud_score($user_id, $month, $year) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_manager_stats 
             WHERE tenant_id = %d AND user_id = %d AND period_month = %d AND period_year = %d",
            $tenant_id, $user_id, $month, $year
        ), ARRAY_A);
        
        if (!$stats || $stats['total_transfers'] == 0) return;
        
        // Calculate avg cost per product
        $avg_cost = $stats['total_transport_cost'] / $stats['total_products_transferred'];
        
        // Calculate fraud score (0-100)
        $score = 0;
        
        // High rejection rate increases score
        if ($stats['approvals_requested'] > 0) {
            $rejection_rate = $stats['approvals_rejected'] / $stats['approvals_requested'];
            $score += $rejection_rate * 30;
        }
        
        // High above-threshold rate increases score
        if ($stats['total_transfers'] > 0) {
            $above_rate = $stats['transfers_above_threshold'] / $stats['total_transfers'];
            $score += $above_rate * 40;
        }
        
        // Compare to tenant average
        $settings = self::get_settings();
        $max_threshold = $settings['max_cost_per_product'];
        if ($avg_cost > $max_threshold) {
            $score += min(30, (($avg_cost - $max_threshold) / $max_threshold) * 100);
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_logistics_manager_stats',
            [
                'avg_cost_per_product' => $avg_cost,
                'fraud_risk_score' => min(100, round($score))
            ],
            [
                'tenant_id' => $tenant_id,
                'user_id' => $user_id,
                'period_month' => $month,
                'period_year' => $year
            ]
        );
    }

    /**
     * Update route stats
     */
    private static function update_route_stats($transfer) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        if (empty($transfer['destination_park_name'])) return;
        
        // Get or create route
        $route = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_logistics_routes 
             WHERE tenant_id = %d AND source_warehouse_id = %d AND destination_park_name = %s",
            $tenant_id, $transfer['source_warehouse_id'], $transfer['destination_park_name']
        ), ARRAY_A);
        
        if (!$route) {
            $wpdb->insert($wpdb->prefix . 'sf_logistics_routes', [
                'tenant_id' => $tenant_id,
                'source_warehouse_id' => $transfer['source_warehouse_id'],
                'destination_park_name' => $transfer['destination_park_name'],
                'total_transfers' => 0
            ]);
            $route = ['id' => $wpdb->insert_id, 'total_transfers' => 0];
        }
        
        // Calculate new averages
        $total = $route['total_transfers'] + 1;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_logistics_routes SET
                avg_cost_per_product = (COALESCE(avg_cost_per_product, 0) * total_transfers + %f) / %d,
                min_historical_cost = LEAST(COALESCE(min_historical_cost, 999999), %f),
                max_historical_cost = GREATEST(COALESCE(max_historical_cost, 0), %f),
                avg_stockkeeper_fee = (COALESCE(avg_stockkeeper_fee, 0) * total_transfers + %f) / %d,
                total_transfers = %d,
                last_transfer_date = CURDATE()
             WHERE id = %d",
            $transfer['cost_per_product'], $total,
            $transfer['cost_per_product'],
            $transfer['cost_per_product'],
            $transfer['stockkeeper_fee'] ?? 0, $total,
            $total,
            $route['id']
        ));
    }

    /**
     * Get manager fraud report
     */
    public static function get_fraud_report($args = []) {
        global $wpdb;
        $tenant_id = self::get_tenant_id();
        
        $month = $args['month'] ?? (int)date('n');
        $year = $args['year'] ?? (int)date('Y');
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT s.*, u.display_name as manager_name
             FROM {$wpdb->prefix}sf_logistics_manager_stats s
             LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID
             WHERE s.tenant_id = %d AND s.period_month = %d AND s.period_year = %d
             ORDER BY s.fraud_risk_score DESC",
            $tenant_id, $month, $year
        ), ARRAY_A);
    }
}
