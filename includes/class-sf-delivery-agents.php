<?php
/**
 * SystemForce ERP - Delivery Agents Module
 * 
 * Complete DA management with fraud-proof controls:
 * - Cash tracking & 48hr remittance deadline
 * - Weekly blind photo reconciliation
 * - Custody variance tracking
 * - Fraud-proof payout system with maker-checker
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) exit;

class SF_Delivery_Agents {
    
    private static $instance = null;
    
    /**
     * DA Fee Eligibility Requirements (ALL must be true)
     */
    const FEE_ELIGIBILITY_RULES = [
        'order_delivered' => true,
        'payment_confirmed' => true,
        'cash_remitted' => true,
        'reconciliation_passed' => true,
        'no_unresolved_variance' => true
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
        // DA Operations
        add_action('wp_ajax_sf_da_confirm_pickup', [$this, 'ajax_confirm_pickup']);
        add_action('wp_ajax_sf_da_confirm_delivery', [$this, 'ajax_confirm_delivery']);
        add_action('wp_ajax_sf_da_submit_remittance', [$this, 'ajax_submit_remittance']);
        add_action('wp_ajax_sf_da_submit_reconciliation', [$this, 'ajax_submit_reconciliation']);
        add_action('wp_ajax_sf_da_get_dashboard', [$this, 'ajax_get_dashboard']);
        
        // Accountant Operations
        add_action('wp_ajax_sf_confirm_remittance', [$this, 'ajax_confirm_remittance']);
        add_action('wp_ajax_sf_approve_reconciliation', [$this, 'ajax_approve_reconciliation']);
        
        // Cron hooks
        add_action('sf_cron_hourly', [$this, 'check_overdue_remittances']);
        add_action('sf_cron_daily', [$this, 'create_weekly_reconciliation_tasks']);
    }
    
    // =========================================================================
    // BASIC CRUD (Legacy compatibility)
    // =========================================================================
    
    public static function get($id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d AND tenant_id = %d", 
            $id, $tenant_id
        ));
    }
    
    public static function get_by_user($user_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", 
            $user_id, $tenant_id
        ));
    }
    
    public static function get_active($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d AND status = 'active'", 
            $tenant_id
        ));
    }
    
    public static function create($data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Generate unique agent code with retry logic
        $code = self::generate_unique_agent_code($tenant_id);
        
        $wpdb->insert($wpdb->prefix . 'sf_delivery_agents', [
            'tenant_id' => $tenant_id,
            'user_id' => $data['user_id'],
            'agent_code' => $code,
            'full_name' => sanitize_text_field($data['full_name']),
            'phone' => sanitize_text_field($data['phone']),
            'email' => sanitize_email($data['email'] ?? ''),
            'state' => sanitize_text_field($data['state']),
            'lgas' => wp_json_encode($data['lgas'] ?? []),
            'max_daily_orders' => (int) ($data['max_daily_orders'] ?? 20),
            'cash_liability_limit' => (float) ($data['cash_liability_limit'] ?? 100000),
            'status' => 'active',
            'created_at' => current_time('mysql')
        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%f', '%s', '%s']);
        
        $da_id = $wpdb->insert_id;
        
        // Log DA creation
        SF_Audit::log('da_created', "Delivery agent {$code} created", $da_id, $tenant_id);
        
        return $da_id;
    }
    
    /**
     * Generate a unique agent code
     * 
     * @param int $tenant_id Tenant ID
     * @param int $max_attempts Maximum attempts before failing
     * @return string Unique agent code
     * @throws Exception If unable to generate unique code
     */
    private static function generate_unique_agent_code($tenant_id, $max_attempts = 10) {
        global $wpdb;
        
        for ($attempt = 0; $attempt < $max_attempts; $attempt++) {
            // Use cryptographically secure random number
            $code = 'DA' . str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);
            
            // Check uniqueness within tenant
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sf_delivery_agents 
                 WHERE agent_code = %s AND tenant_id = %d",
                $code, $tenant_id
            ));
            
            if (!$exists) {
                return $code;
            }
        }
        
        // Fallback: use timestamp-based code if random fails
        return 'DA' . substr(time(), -4) . random_int(10, 99);
    }
    
    // =========================================================================
    // ORDER PICKUP & DELIVERY
    // =========================================================================
    
    /**
     * Confirm order pickup
     */
    public function confirm_pickup($order_id, $da_id, $tenant_id) {
        global $wpdb;
        
        // Verify DA owns this order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders 
             WHERE id = %d AND tenant_id = %d AND da_id = %d AND status = 'assigned'",
            $order_id, $tenant_id, $da_id
        ));
        
        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found or not assigned to you', 'systemforce-erp'));
        }
        
        // Fire pickup hook (triggers stock transfer, status update)
        do_action('sf_order_picked_up', $order_id, $tenant_id);
        
        return true;
    }
    
    /**
     * Confirm delivery with proof
     */
    public function confirm_delivery($order_id, $da_id, $proof_data, $tenant_id) {
        global $wpdb;
        
        // Verify DA owns this order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders 
             WHERE id = %d AND tenant_id = %d AND da_id = %d AND status = 'in_transit'",
            $order_id, $tenant_id, $da_id
        ));
        
        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found or not in transit', 'systemforce-erp'));
        }
        
        // Store delivery proof
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            [
                'delivery_proof_url' => sanitize_url($proof_data['photo_url'] ?? ''),
                'delivery_gps_lat' => (float) ($proof_data['gps_lat'] ?? 0),
                'delivery_gps_lng' => (float) ($proof_data['gps_lng'] ?? 0),
                'delivery_notes' => sanitize_textarea_field($proof_data['notes'] ?? '')
            ],
            ['id' => $order_id],
            ['%s', '%f', '%f', '%s'],
            ['%d']
        );
        
        // Fire delivery hook (triggers cash tracking, inventory finalize, etc.)
        do_action('sf_order_delivered', $order_id, $da_id, $tenant_id);
        
        return true;
    }
    
    // =========================================================================
    // CASH TRACKING & REMITTANCE
    // =========================================================================
    
    /**
     * Get DA's pending cash (liability)
     */
    public function get_pending_cash($da_id, $tenant_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ct.*, o.order_number, o.customer_name,
                    TIMESTAMPDIFF(HOUR, ct.collected_at, NOW()) as hours_held,
                    CASE WHEN ct.remittance_deadline < NOW() THEN 1 ELSE 0 END as is_overdue
             FROM {$wpdb->prefix}sf_cash_tracking ct
             INNER JOIN {$wpdb->prefix}sf_orders o ON ct.order_id = o.id
             WHERE ct.da_id = %d AND ct.tenant_id = %d AND ct.status = 'pending_remit'
             ORDER BY ct.remittance_deadline ASC",
            $da_id, $tenant_id
        ));
    }
    
    /**
     * Submit remittance
     */
    public function submit_remittance($da_id, $data, $tenant_id) {
        global $wpdb;
        
        $order_ids = array_map('intval', $data['order_ids']);
        if (empty($order_ids)) {
            return new WP_Error('no_orders', __('No orders selected', 'systemforce-erp'));
        }
        
        // Calculate expected amount
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        $params = array_merge([$tenant_id, $da_id], $order_ids);
        
        $expected = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(amount) FROM {$wpdb->prefix}sf_cash_tracking 
             WHERE tenant_id = %d AND da_id = %d AND order_id IN ($placeholders) AND status = 'pending_remit'",
            ...$params
        ));
        
        if (!$expected) {
            return new WP_Error('no_pending', __('No pending cash for these orders', 'systemforce-erp'));
        }
        
        $actual = (float) $data['actual_amount'];
        
        // Generate unique remittance number using secure random
        $remittance_number = 'REM' . date('ymd') . str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Create remittance record
        $wpdb->insert(
            $wpdb->prefix . 'sf_remittances',
            [
                'tenant_id' => $tenant_id,
                'da_id' => $da_id,
                'remittance_number' => $remittance_number,
                'expected_amount' => $expected,
                'actual_amount' => $actual,
                'payment_method' => sanitize_text_field($data['payment_method']),
                'payment_reference' => sanitize_text_field($data['reference'] ?? ''),
                'status' => 'pending',
                'notes' => sanitize_textarea_field($data['notes'] ?? '')
            ],
            ['%d', '%d', '%s', '%f', '%f', '%s', '%s', '%s', '%s']
        );
        
        $remittance_id = $wpdb->insert_id;
        
        // Link orders to remittance
        foreach ($order_ids as $order_id) {
            $order_amount = $wpdb->get_var($wpdb->prepare(
                "SELECT amount FROM {$wpdb->prefix}sf_cash_tracking 
                 WHERE order_id = %d AND tenant_id = %d",
                $order_id, $tenant_id
            ));
            
            $wpdb->insert(
                $wpdb->prefix . 'sf_remittance_orders',
                [
                    'tenant_id' => $tenant_id,
                    'remittance_id' => $remittance_id,
                    'order_id' => $order_id,
                    'amount' => $order_amount
                ],
                ['%d', '%d', '%d', '%f']
            );
        }
        
        return [
            'remittance_id' => $remittance_id,
            'remittance_number' => $remittance_number,
            'expected' => $expected,
            'actual' => $actual,
            'discrepancy' => $actual - $expected
        ];
    }
    
    /**
     * Confirm remittance (Accountant)
     */
    public function confirm_remittance($remittance_id, $accountant_id, $tenant_id) {
        global $wpdb;
        
        $remittance = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_remittances WHERE id = %d AND tenant_id = %d AND status = 'pending'",
            $remittance_id, $tenant_id
        ));
        
        if (!$remittance) {
            return new WP_Error('not_found', __('Remittance not found or already processed', 'systemforce-erp'));
        }
        
        // Update remittance status
        $wpdb->update(
            $wpdb->prefix . 'sf_remittances',
            [
                'status' => 'confirmed',
                'confirmed_by' => $accountant_id,
                'confirmed_at' => current_time('mysql')
            ],
            ['id' => $remittance_id],
            ['%s', '%d', '%s'],
            ['%d']
        );
        
        // Fire remittance confirmed hook (triggers commission eligibility, etc.)
        do_action('sf_remittance_confirmed', $remittance_id, $remittance->da_id, $tenant_id);
        
        return true;
    }
    
    // =========================================================================
    // WEEKLY RECONCILIATION (Blind Photo)
    // =========================================================================
    
    /**
     * Create weekly reconciliation task for all DAs
     */
    public function create_weekly_reconciliation_tasks() {
        global $wpdb;
        
        // Only run on Monday
        if (date('N') != 1) return;
        
        $week_start = date('Y-m-d', strtotime('last monday'));
        $deadline = date('Y-m-d 12:00:00', strtotime('next friday'));
        
        // Get all active DAs with custody
        $das = $wpdb->get_results(
            "SELECT DISTINCT da.id, da.tenant_id, da.full_name
             FROM {$wpdb->prefix}sf_delivery_agents da
             INNER JOIN {$wpdb->prefix}sf_da_custody dc ON da.id = dc.da_id
             WHERE da.status = 'active' AND dc.quantity > 0"
        );
        
        foreach ($das as $da) {
            // Check if reconciliation already exists
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sf_da_reconciliations 
                 WHERE da_id = %d AND reconciliation_week = %s",
                $da->id, $week_start
            ));
            
            if ($exists) continue;
            
            // Get expected inventory
            $expected = $wpdb->get_results($wpdb->prepare(
                "SELECT dc.product_id, p.name as product_name, dc.quantity
                 FROM {$wpdb->prefix}sf_da_custody dc
                 INNER JOIN {$wpdb->prefix}sf_products p ON dc.product_id = p.id
                 WHERE dc.da_id = %d AND dc.tenant_id = %d AND dc.quantity > 0",
                $da->id, $da->tenant_id
            ));
            
            // Create reconciliation task
            $wpdb->insert(
                $wpdb->prefix . 'sf_da_reconciliations',
                [
                    'tenant_id' => $da->tenant_id,
                    'da_id' => $da->id,
                    'reconciliation_week' => $week_start,
                    'deadline' => $deadline,
                    'status' => 'pending',
                    'expected_items' => json_encode($expected)
                ],
                ['%d', '%d', '%s', '%s', '%s', '%s']
            );
            
            // Send notification
            do_action('sf_reconciliation_task_created', $da->id, $da->tenant_id);
        }
    }
    
    /**
     * Submit reconciliation (DA submits photo)
     */
    public function submit_reconciliation($reconciliation_id, $da_id, $data, $tenant_id) {
        global $wpdb;
        
        $rec = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_reconciliations 
             WHERE id = %d AND da_id = %d AND tenant_id = %d AND status = 'pending'",
            $reconciliation_id, $da_id, $tenant_id
        ));
        
        if (!$rec) {
            return new WP_Error('not_found', __('Reconciliation not found', 'systemforce-erp'));
        }
        
        // Calculate variance
        $expected = json_decode($rec->expected_items, true);
        $actual = $data['actual_items'];
        $variance = [];
        $total_variance_value = 0;
        
        foreach ($expected as $exp) {
            $actual_qty = $actual[$exp['product_id']] ?? 0;
            $diff = $actual_qty - $exp['quantity'];
            
            if ($diff != 0) {
                $product_value = $wpdb->get_var($wpdb->prepare(
                    "SELECT cost_price FROM {$wpdb->prefix}sf_products WHERE id = %d",
                    $exp['product_id']
                ));
                
                $variance[] = [
                    'product_id' => $exp['product_id'],
                    'product_name' => $exp['product_name'],
                    'expected' => $exp['quantity'],
                    'actual' => $actual_qty,
                    'difference' => $diff,
                    'value' => abs($diff) * ($product_value ?? 0)
                ];
                
                $total_variance_value += abs($diff) * ($product_value ?? 0);
            }
        }
        
        // Update reconciliation
        $wpdb->update(
            $wpdb->prefix . 'sf_da_reconciliations',
            [
                'status' => 'submitted',
                'photo_url' => sanitize_url($data['photo_url']),
                'submitted_at' => current_time('mysql'),
                'actual_items' => json_encode($actual),
                'variance_items' => json_encode($variance),
                'total_variance_value' => $total_variance_value,
                'notes' => sanitize_textarea_field($data['notes'] ?? '')
            ],
            ['id' => $reconciliation_id],
            ['%s', '%s', '%s', '%s', '%s', '%f', '%s'],
            ['%d']
        );
        
        return [
            'variance_count' => count($variance),
            'variance_value' => $total_variance_value,
            'variance_items' => $variance
        ];
    }
    
    /**
     * Approve reconciliation (Warehouse/Accountant)
     */
    public function approve_reconciliation($reconciliation_id, $approver_id, $approved, $tenant_id) {
        global $wpdb;
        
        $rec = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_reconciliations 
             WHERE id = %d AND tenant_id = %d AND status = 'submitted'",
            $reconciliation_id, $tenant_id
        ));
        
        if (!$rec) {
            return new WP_Error('not_found', __('Reconciliation not found', 'systemforce-erp'));
        }
        
        $new_status = $approved ? 'approved' : 'failed';
        
        // Update reconciliation
        $wpdb->update(
            $wpdb->prefix . 'sf_da_reconciliations',
            [
                'status' => $new_status,
                'approved_by' => $approver_id,
                'approved_at' => current_time('mysql')
            ],
            ['id' => $reconciliation_id],
            ['%s', '%d', '%s'],
            ['%d']
        );
        
        // Update DA reconciliation status
        $wpdb->update(
            $wpdb->prefix . 'sf_delivery_agents',
            [
                'reconciliation_status' => $approved ? 'passed' : 'failed',
                'last_reconciliation_at' => current_time('mysql')
            ],
            ['id' => $rec->da_id, 'tenant_id' => $tenant_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        
        if ($approved) {
            // Update actual custody quantities
            $actual = json_decode($rec->actual_items, true);
            foreach ($actual as $product_id => $qty) {
                $wpdb->update(
                    $wpdb->prefix . 'sf_da_custody',
                    [
                        'quantity' => $qty,
                        'last_reconciled_at' => current_time('mysql'),
                        'last_reconciled_qty' => $qty
                    ],
                    ['da_id' => $rec->da_id, 'product_id' => $product_id, 'tenant_id' => $tenant_id],
                    ['%d', '%s', '%d'],
                    ['%d', '%d', '%d']
                );
            }
            
            // Make pending fees eligible
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_da_delivery_fees 
                 SET reconciliation_passed = 1 
                 WHERE da_id = %d AND tenant_id = %d AND status = 'pending'",
                $rec->da_id, $tenant_id
            ));
        } else {
            // Create variance deduction if significant
            if ($rec->total_variance_value > 0) {
                $wpdb->insert(
                    $wpdb->prefix . 'sf_da_deductions',
                    [
                        'tenant_id' => $tenant_id,
                        'da_id' => $rec->da_id,
                        'deduction_type' => 'custody_variance',
                        'amount' => $rec->total_variance_value,
                        'description' => 'Custody variance from reconciliation #' . $reconciliation_id,
                        'source_entity_type' => 'reconciliation',
                        'source_entity_id' => $reconciliation_id,
                        'status' => 'pending'
                    ],
                    ['%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s']
                );
            }
            
            // FREEZE all pending fees until resolved
            do_action('sf_reconciliation_failed', $rec);
        }
        
        return true;
    }
    
    // =========================================================================
    // DA DASHBOARD
    // =========================================================================
    
    /**
     * Get DA dashboard data
     */
    public function get_dashboard($da_id, $tenant_id) {
        global $wpdb;
        
        $da = self::get($da_id, $tenant_id);
        if (!$da) {
            return new WP_Error('not_found', __('DA not found', 'systemforce-erp'));
        }
        
        // Today's orders
        $today_orders = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) as in_transit,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered
             FROM {$wpdb->prefix}sf_orders
             WHERE da_id = %d AND tenant_id = %d AND DATE(created_at) = CURDATE()",
            $da_id, $tenant_id
        ));
        
        // Pending cash
        $pending_cash = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(amount) FROM {$wpdb->prefix}sf_cash_tracking 
             WHERE da_id = %d AND tenant_id = %d AND status = 'pending_remit'",
            $da_id, $tenant_id
        ));
        
        // Overdue cash
        $overdue_cash = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(amount) FROM {$wpdb->prefix}sf_cash_tracking 
             WHERE da_id = %d AND tenant_id = %d AND status = 'pending_remit' AND remittance_deadline < NOW()",
            $da_id, $tenant_id
        ));
        
        // Pending reconciliation
        $pending_rec = $wpdb->get_row($wpdb->prepare(
            "SELECT id, deadline FROM {$wpdb->prefix}sf_da_reconciliations 
             WHERE da_id = %d AND tenant_id = %d AND status = 'pending'
             ORDER BY deadline ASC LIMIT 1",
            $da_id, $tenant_id
        ));
        
        // This month's earnings
        $earnings = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(CASE WHEN status = 'paid' THEN fee_amount ELSE 0 END) as paid,
                SUM(CASE WHEN status = 'eligible' THEN fee_amount ELSE 0 END) as pending,
                SUM(fee_amount) as total
             FROM {$wpdb->prefix}sf_da_delivery_fees
             WHERE da_id = %d AND tenant_id = %d AND MONTH(created_at) = MONTH(CURDATE())",
            $da_id, $tenant_id
        ));
        
        // Pending deductions
        $deductions = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(amount) FROM {$wpdb->prefix}sf_da_deductions 
             WHERE da_id = %d AND tenant_id = %d AND status IN ('pending', 'approved')",
            $da_id, $tenant_id
        ));
        
        return [
            'agent' => $da,
            'today' => $today_orders,
            'cash' => [
                'balance' => (float) $da->cash_balance,
                'pending' => (float) ($pending_cash ?? 0),
                'overdue' => (float) ($overdue_cash ?? 0),
                'limit' => (float) $da->cash_liability_limit
            ],
            'reconciliation' => $pending_rec ? [
                'id' => $pending_rec->id,
                'deadline' => $pending_rec->deadline,
                'status' => $da->reconciliation_status
            ] : null,
            'earnings' => [
                'paid' => (float) ($earnings->paid ?? 0),
                'pending' => (float) ($earnings->pending ?? 0),
                'deductions' => (float) ($deductions ?? 0),
                'net_pending' => (float) (($earnings->pending ?? 0) - ($deductions ?? 0))
            ]
        ];
    }
    
    // =========================================================================
    // OVERDUE MONITORING
    // =========================================================================
    
    /**
     * Check and flag overdue remittances (runs hourly)
     */
    public function check_overdue_remittances() {
        global $wpdb;
        
        // Find newly overdue
        $overdue = $wpdb->get_results(
            "SELECT ct.*, da.full_name, da.phone, o.order_number, o.tenant_id
             FROM {$wpdb->prefix}sf_cash_tracking ct
             INNER JOIN {$wpdb->prefix}sf_delivery_agents da ON ct.da_id = da.id
             INNER JOIN {$wpdb->prefix}sf_orders o ON ct.order_id = o.id
             WHERE ct.status = 'pending_remit' 
             AND ct.remittance_deadline < NOW() 
             AND ct.is_overdue = 0"
        );
        
        foreach ($overdue as $record) {
            // Flag as overdue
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
            
            // Create late penalty deduction
            $wpdb->insert(
                $wpdb->prefix . 'sf_da_deductions',
                [
                    'tenant_id' => $record->tenant_id,
                    'da_id' => $record->da_id,
                    'deduction_type' => 'late_remittance',
                    'amount' => 500, // ₦500 penalty
                    'description' => "Late remittance for order #{$record->order_number}",
                    'source_entity_type' => 'cash_tracking',
                    'source_entity_id' => $record->id,
                    'status' => 'approved' // Auto-approved
                ],
                ['%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s']
            );
            
            // Send alert
            do_action('sf_overdue_cash_alert', $record);
        }
        
        // Update overdue hours for existing overdue items
        $wpdb->query(
            "UPDATE {$wpdb->prefix}sf_cash_tracking 
             SET overdue_hours = TIMESTAMPDIFF(HOUR, remittance_deadline, NOW())
             WHERE status = 'pending_remit' AND is_overdue = 1"
        );
    }
    
    // =========================================================================
    // AJAX HANDLERS
    // =========================================================================
    
    public function ajax_confirm_pickup() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        $da = self::get_by_user(get_current_user_id());
        if (!$da) wp_send_json_error(__('Not a delivery agent', 'systemforce-erp'));
        
        $result = $this->confirm_pickup((int)$_POST['order_id'], $da->id, $da->tenant_id);
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_confirm_delivery() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        $da = self::get_by_user(get_current_user_id());
        if (!$da) wp_send_json_error(__('Not a delivery agent', 'systemforce-erp'));
        
        // Validate and sanitize photo URL
        $photo_url = $this->validate_photo_url($_POST['photo_url'] ?? '');
        if (is_wp_error($photo_url)) {
            wp_send_json_error($photo_url->get_error_message());
        }
        
        // Validate GPS coordinates
        $gps_lat = $this->validate_gps_coordinate($_POST['gps_lat'] ?? 0, 'latitude');
        $gps_lng = $this->validate_gps_coordinate($_POST['gps_lng'] ?? 0, 'longitude');
        
        if (is_wp_error($gps_lat)) wp_send_json_error($gps_lat->get_error_message());
        if (is_wp_error($gps_lng)) wp_send_json_error($gps_lng->get_error_message());
        
        $proof = [
            'photo_url' => $photo_url,
            'gps_lat' => $gps_lat,
            'gps_lng' => $gps_lng,
            'notes' => sanitize_textarea_field($_POST['notes'] ?? '')
        ];
        
        $result = $this->confirm_delivery((int)$_POST['order_id'], $da->id, $proof, $da->tenant_id);
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_submit_remittance() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        $da = self::get_by_user(get_current_user_id());
        if (!$da) wp_send_json_error(__('Not a delivery agent', 'systemforce-erp'));
        
        // Validate order IDs
        $order_ids = SF_Validator::safe_json_decode(stripslashes($_POST['order_ids'] ?? ''), []);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($order_ids)) {
            wp_send_json_error(__('Invalid order IDs format', 'systemforce-erp'));
        }
        
        // Sanitize order IDs to integers
        $order_ids = array_map('intval', array_filter($order_ids));
        if (empty($order_ids)) {
            wp_send_json_error(__('At least one order ID is required', 'systemforce-erp'));
        }
        
        // Validate payment method
        $valid_methods = ['cash', 'transfer', 'pos'];
        $payment_method = sanitize_text_field($_POST['payment_method'] ?? '');
        if (!in_array($payment_method, $valid_methods)) {
            wp_send_json_error(__('Invalid payment method', 'systemforce-erp'));
        }
        
        $data = [
            'order_ids' => $order_ids,
            'actual_amount' => abs((float) $_POST['actual_amount']),
            'payment_method' => $payment_method,
            'reference' => sanitize_text_field($_POST['reference'] ?? ''),
            'notes' => sanitize_textarea_field($_POST['notes'] ?? '')
        ];
        
        $result = $this->submit_remittance($da->id, $data, $da->tenant_id);
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_submit_reconciliation() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        $da = self::get_by_user(get_current_user_id());
        if (!$da) wp_send_json_error(__('Not a delivery agent', 'systemforce-erp'));
        
        // Validate and sanitize photo URL
        $photo_url = $this->validate_photo_url($_POST['photo_url'] ?? '');
        if (is_wp_error($photo_url)) {
            wp_send_json_error($photo_url->get_error_message());
        }
        
        // Validate actual items
        $actual_items = SF_Validator::safe_json_decode(stripslashes($_POST['actual_items'] ?? ''), []);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($actual_items)) {
            wp_send_json_error(__('Invalid items format', 'systemforce-erp'));
        }
        
        // Sanitize items array
        $sanitized_items = [];
        foreach ($actual_items as $item) {
            if (isset($item['product_id']) && isset($item['quantity'])) {
                $sanitized_items[] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                    'notes' => sanitize_text_field($item['notes'] ?? '')
                ];
            }
        }
        
        $data = [
            'photo_url' => $photo_url,
            'actual_items' => $sanitized_items,
            'notes' => sanitize_textarea_field($_POST['notes'] ?? '')
        ];
        
        $result = $this->submit_reconciliation((int)$_POST['reconciliation_id'], $da->id, $data, $da->tenant_id);
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_confirm_remittance() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_accountant')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $tenant_id = SF_Tenant::get_current_tenant_id();
        $result = $this->confirm_remittance((int)$_POST['remittance_id'], get_current_user_id(), $tenant_id);
        
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_approve_reconciliation() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_warehouse_manager') && !current_user_can('sf_accountant')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $tenant_id = SF_Tenant::get_current_tenant_id();
        $approved = filter_var($_POST['approved'] ?? false, FILTER_VALIDATE_BOOLEAN);
        
        $result = $this->approve_reconciliation((int)$_POST['reconciliation_id'], get_current_user_id(), $approved, $tenant_id);
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_get_dashboard() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        $da = self::get_by_user(get_current_user_id());
        if (!$da) wp_send_json_error(__('Not a delivery agent', 'systemforce-erp'));
        
        $dashboard = $this->get_dashboard($da->id, $da->tenant_id);
        is_wp_error($dashboard) ? wp_send_json_error($dashboard->get_error_message()) : wp_send_json_success($dashboard);
    }
    
    // =========================================================================
    // INPUT VALIDATION HELPERS
    // =========================================================================
    
    /**
     * Validate and sanitize photo URL
     * 
     * @param string $url Raw URL input
     * @return string|WP_Error Validated URL or error
     */
    private function validate_photo_url($url) {
        if (empty($url)) {
            return new WP_Error('missing_photo', __('Photo URL is required', 'systemforce-erp'));
        }
        
        // Sanitize URL
        $url = esc_url_raw($url);
        
        if (empty($url)) {
            return new WP_Error('invalid_url', __('Invalid photo URL format', 'systemforce-erp'));
        }
        
        // Validate URL format
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return new WP_Error('invalid_url', __('Invalid photo URL format', 'systemforce-erp'));
        }
        
        // Parse URL to check host
        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['host'])) {
            return new WP_Error('invalid_url', __('Could not parse photo URL', 'systemforce-erp'));
        }
        
        // Allowed domains for photo uploads (configurable)
        $allowed_domains = apply_filters('sf_allowed_photo_domains', [
            // Cloud storage
            's3.amazonaws.com',
            's3-us-west-2.amazonaws.com',
            's3.us-east-1.amazonaws.com',
            'storage.googleapis.com',
            'res.cloudinary.com',
            'cdn.cloudinary.com',
            // Local WordPress
            parse_url(home_url(), PHP_URL_HOST),
            // Common CDNs
            'cdn.jsdelivr.net',
            'images.unsplash.com',
            // Add your CDN domains here
        ]);
        
        // Check if host is allowed
        $host = strtolower($parsed['host']);
        $is_allowed = false;
        
        foreach ($allowed_domains as $domain) {
            $suffix = '.' . $domain;
            if ($host === $domain || substr($host, -strlen($suffix)) === $suffix) {
                $is_allowed = true;
                break;
            }
        }
        
        if (!$is_allowed) {
            // Log blocked URL for investigation
            error_log('SF_DA: Blocked photo URL from untrusted domain: ' . $host);
            return new WP_Error('untrusted_domain', __('Photo must be uploaded to an approved storage service', 'systemforce-erp'));
        }
        
        // Check for allowed extensions
        $path = $parsed['path'] ?? '';
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic'];
        
        if (!empty($extension) && !in_array($extension, $allowed_extensions)) {
            return new WP_Error('invalid_file_type', __('Photo must be an image file (jpg, png, gif, webp)', 'systemforce-erp'));
        }
        
        // Ensure HTTPS in production
        if (is_ssl() && $parsed['scheme'] !== 'https') {
            $url = str_replace('http://', 'https://', $url);
        }
        
        return $url;
    }
    
    /**
     * Validate GPS coordinate
     * 
     * @param mixed $value Raw coordinate value
     * @param string $type 'latitude' or 'longitude'
     * @return float|WP_Error Validated coordinate or error
     */
    private function validate_gps_coordinate($value, $type = 'latitude') {
        $coord = (float) $value;
        
        // Check if it's a valid number
        if (!is_numeric($value)) {
            return new WP_Error('invalid_gps', __('Invalid GPS coordinate', 'systemforce-erp'));
        }
        
        // Validate ranges
        if ($type === 'latitude') {
            if ($coord < -90 || $coord > 90) {
                return new WP_Error('invalid_latitude', __('Latitude must be between -90 and 90', 'systemforce-erp'));
            }
        } else {
            if ($coord < -180 || $coord > 180) {
                return new WP_Error('invalid_longitude', __('Longitude must be between -180 and 180', 'systemforce-erp'));
            }
        }
        
        // Round to 8 decimal places (sub-meter precision)
        return round($coord, 8);
    }
}

SF_Delivery_Agents::get_instance();
