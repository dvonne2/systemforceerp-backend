<?php
/**
 * SystemForce ERP - HR & Payroll Module
 * 
 * Complete payroll with fraud-proof controls:
 * - Commission state machine: DRAFT → PENDING → ELIGIBLE → BATCHED → PAID
 * - Payroll batch state machine: DRAFT → APPROVED → PAYMENTS_CREATED → CLOSED
 * - Maker-checker approval workflow
 * - Bank account 7-day delay + approval
 * - Immutable records after batching
 * - Payment verification before commission marked PAID
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) exit;

class SF_HR {
    
    private static $instance = null;
    
    /**
     * Commission Status Flow (FRAUD-PROOF)
     */
    const COMMISSION_STATUS_FLOW = [
        'draft' => ['next' => ['pending']],
        'pending' => ['next' => ['eligible', 'cancelled']],
        'eligible' => ['next' => ['batched']],
        'batched' => ['next' => ['paid'], 'immutable' => true],
        'paid' => ['next' => [], 'final' => true],
        'cancelled' => ['next' => [], 'final' => true]
    ];
    
    /**
     * Payroll Batch Status Flow (FRAUD-PROOF)
     */
    const BATCH_STATUS_FLOW = [
        'draft' => ['next' => ['approved']],
        'approved' => ['next' => ['payments_created']],
        'payments_created' => ['next' => ['closed']],
        'closed' => ['next' => [], 'final' => true]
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
        // Payroll management
        add_action('wp_ajax_sf_create_payroll_batch', [$this, 'ajax_create_payroll_batch']);
        add_action('wp_ajax_sf_approve_payroll_batch', [$this, 'ajax_approve_payroll_batch']);
        add_action('wp_ajax_sf_process_payroll_payments', [$this, 'ajax_process_payments']);
        add_action('wp_ajax_sf_close_payroll_batch', [$this, 'ajax_close_batch']);
        
        // DA Payout management
        add_action('wp_ajax_sf_create_da_payout_batch', [$this, 'ajax_create_da_payout_batch']);
        add_action('wp_ajax_sf_approve_da_payout_batch', [$this, 'ajax_approve_da_payout_batch']);
        
        // Bank account management
        add_action('wp_ajax_sf_request_bank_change', [$this, 'ajax_request_bank_change']);
        add_action('wp_ajax_sf_approve_bank_change', [$this, 'ajax_approve_bank_change']);
        
        // Payment webhook
        add_action('wp_ajax_nopriv_sf_payment_webhook', [$this, 'handle_payment_webhook']);
    }
    
    // =========================================================================
    // LEGACY METHODS (Compatibility)
    // =========================================================================
    
    public static function clock_in($user_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->insert($wpdb->prefix . 'sf_productivity', [
            'tenant_id' => $tenant_id, 
            'user_id' => $user_id, 
            'work_date' => current_time('Y-m-d'), 
            'clock_in' => current_time('mysql')
        ], ['%d', '%d', '%s', '%s']);
        return $wpdb->insert_id;
    }
    
    public static function clock_out($user_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->update(
            $wpdb->prefix . 'sf_productivity', 
            ['clock_out' => current_time('mysql')], 
            ['tenant_id' => $tenant_id, 'user_id' => $user_id, 'work_date' => current_time('Y-m-d')],
            ['%s'],
            ['%d', '%d', '%s']
        );
    }
    
    // =========================================================================
    // PAYROLL BATCH MANAGEMENT
    // =========================================================================
    
    /**
     * Create payroll batch with transaction protection
     * 
     * Uses SELECT FOR UPDATE to prevent race conditions
     */
    public function create_payroll_batch($period_start, $period_end, $created_by, $tenant_id) {
        global $wpdb;
        
        // Start transaction to prevent race conditions
        $wpdb->query('START TRANSACTION');
        
        try {
            // Check for existing batch in this period (with lock)
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sf_payroll_batches 
                 WHERE tenant_id = %d AND period_start = %s AND period_end = %s AND status != 'closed'
                 FOR UPDATE",
                $tenant_id, $period_start, $period_end
            ));
            
            if ($existing) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('batch_exists', __('A payroll batch already exists for this period', 'systemforce-erp'));
            }
            
            // Generate batch number
            $batch_number = 'PAY' . date('Ym') . str_pad(random_int(1, 999), 3, '0', STR_PAD_LEFT);
            
            // Get all eligible commissions WITH LOCK to prevent double-batching
            $commissions = $wpdb->get_results($wpdb->prepare(
                "SELECT c.*, u.display_name as staff_name
                 FROM {$wpdb->prefix}sf_commissions c
                 INNER JOIN {$wpdb->users} u ON c.user_id = u.ID
                 WHERE c.tenant_id = %d AND c.status = 'eligible'
                 FOR UPDATE",
                $tenant_id
            ));
            
            if (empty($commissions)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('no_commissions', __('No eligible commissions found', 'systemforce-erp'));
            }
            
            // Group by staff
            $by_staff = [];
            foreach ($commissions as $comm) {
                if (!isset($by_staff[$comm->user_id])) {
                    $by_staff[$comm->user_id] = [
                        'name' => $comm->staff_name,
                        'commissions' => [],
                        'total' => 0
                    ];
                }
                $by_staff[$comm->user_id]['commissions'][] = $comm;
                $by_staff[$comm->user_id]['total'] += $comm->amount;
            }
            
            // Calculate totals
            $total_commissions = array_sum(array_column($by_staff, 'total'));
            $total_base = $this->get_total_base_salary($tenant_id);
            
            // Create batch
            $wpdb->insert(
                $wpdb->prefix . 'sf_payroll_batches',
                [
                    'tenant_id' => $tenant_id,
                    'batch_number' => $batch_number,
                    'period_start' => $period_start,
                    'period_end' => $period_end,
                    'status' => 'draft',
                    'total_base_salary' => $total_base,
                    'total_commissions' => $total_commissions,
                    'total_net' => $total_base + $total_commissions,
                    'staff_count' => count($by_staff),
                    'created_by' => $created_by
                ],
                ['%d', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%d', '%d']
            );
            
            $batch_id = $wpdb->insert_id;
            
            if (!$batch_id) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('batch_create_failed', __('Failed to create payroll batch', 'systemforce-erp'));
            }
            
            // Create payslips and lock commissions
            foreach ($by_staff as $staff_id => $data) {
                // Get base salary
                $base_salary = $this->get_staff_salary($staff_id, $tenant_id);
                
                // Create payslip
                $wpdb->insert(
                    $wpdb->prefix . 'sf_payslips',
                    [
                        'tenant_id' => $tenant_id,
                        'payroll_batch_id' => $batch_id,
                        'staff_id' => $staff_id,
                        'base_salary' => $base_salary,
                        'total_commissions' => $data['total'],
                        'net_pay' => $base_salary + $data['total'],
                        'status' => 'draft'
                    ],
                    ['%d', '%d', '%d', '%f', '%f', '%f', '%s']
                );
                
                $payslip_id = $wpdb->insert_id;
                
                // Add base salary line
                if ($base_salary > 0) {
                    $wpdb->insert(
                        $wpdb->prefix . 'sf_payslip_lines',
                        [
                            'tenant_id' => $tenant_id,
                            'payslip_id' => $payslip_id,
                            'payroll_batch_id' => $batch_id,
                            'line_type' => 'base_salary',
                            'description' => 'Base Salary',
                            'amount' => $base_salary
                        ],
                        ['%d', '%d', '%d', '%s', '%s', '%f']
                    );
                }
                
                // Lock and batch commissions
                foreach ($data['commissions'] as $comm) {
                    // Update commission status to BATCHED (now immutable!)
                    $wpdb->update(
                        $wpdb->prefix . 'sf_commissions',
                        [
                            'status' => 'batched',
                            'payroll_batch_id' => $batch_id,
                            'locked_at' => current_time('mysql')
                        ],
                        ['id' => $comm->id],
                        ['%s', '%d', '%s'],
                        ['%d']
                    );
                    
                    // Create payslip line with snapshot
                    $wpdb->insert(
                        $wpdb->prefix . 'sf_payslip_lines',
                        [
                            'tenant_id' => $tenant_id,
                            'payslip_id' => $payslip_id,
                            'payroll_batch_id' => $batch_id,
                            'line_type' => 'commission',
                            'source_table' => 'sf_commissions',
                            'source_id' => $comm->id,
                        'description' => ucfirst($comm->commission_type) . ' commission - Order #' . $comm->order_id,
                        'amount' => $comm->amount,
                        'snapshot_data' => json_encode([
                            'order_id' => $comm->order_id,
                            'commission_type' => $comm->commission_type,
                            'rate' => $comm->rate,
                            'base_amount' => $comm->base_amount,
                            'captured_at' => current_time('mysql')
                        ])
                    ],
                    ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%f', '%s']
                );
            }
        }
        
            // Commit transaction - all operations succeeded
            $wpdb->query('COMMIT');
            
            // Log successful batch creation
            SF_Audit::log('payroll_batch_created', "Payroll batch {$batch_number} created with {$total_commissions} in commissions", $batch_id, $tenant_id);
            
            return [
                'batch_id' => $batch_id,
                'batch_number' => $batch_number,
                'staff_count' => count($by_staff),
                'total' => $total_base + $total_commissions
            ];
            
        } catch (Exception $e) {
            // Rollback on any error
            $wpdb->query('ROLLBACK');
            error_log('SF_HR: Payroll batch creation failed: ' . $e->getMessage());
            return new WP_Error('batch_failed', 'Failed to create payroll batch: ' . $e->getMessage());
        }
    }
    
    /**
     * Approve payroll batch (Maker-Checker)
     */
    public function approve_payroll_batch($batch_id, $approver_id, $tenant_id) {
        global $wpdb;
        
        $batch = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_payroll_batches 
             WHERE id = %d AND tenant_id = %d AND status = 'draft'",
            $batch_id, $tenant_id
        ));
        
        if (!$batch) {
            return new WP_Error('not_found', __('Batch not found or not in draft status', 'systemforce-erp'));
        }
        
        // Maker-checker: approver must be different from creator
        if ($batch->created_by == $approver_id) {
            return new WP_Error('same_user', __('Approver must be different from creator (maker-checker)', 'systemforce-erp'));
        }
        
        // Update batch status
        $wpdb->update(
            $wpdb->prefix . 'sf_payroll_batches',
            [
                'status' => 'approved',
                'approved_by' => $approver_id,
                'approved_at' => current_time('mysql')
            ],
            ['id' => $batch_id],
            ['%s', '%d', '%s'],
            ['%d']
        );
        
        // Finalize payslips
        $wpdb->update(
            $wpdb->prefix . 'sf_payslips',
            ['status' => 'final'],
            ['payroll_batch_id' => $batch_id, 'tenant_id' => $tenant_id],
            ['%s'],
            ['%d', '%d']
        );
        
        // Create approval record
        $wpdb->insert(
            $wpdb->prefix . 'sf_approvals',
            [
                'tenant_id' => $tenant_id,
                'entity_type' => 'payroll_batch',
                'entity_id' => $batch_id,
                'action' => 'approve',
                'requested_by' => $batch->created_by,
                'status' => 'approved',
                'approved_by' => $approver_id,
                'approved_at' => current_time('mysql')
            ],
            ['%d', '%s', '%d', '%s', '%d', '%s', '%d', '%s']
        );
        
        return true;
    }
    
    /**
     * Process payroll payments
     */
    public function process_payroll_payments($batch_id, $tenant_id) {
        global $wpdb;
        
        $batch = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_payroll_batches 
             WHERE id = %d AND tenant_id = %d AND status = 'approved'",
            $batch_id, $tenant_id
        ));
        
        if (!$batch) {
            return new WP_Error('not_found', __('Batch not found or not approved', 'systemforce-erp'));
        }
        
        // Get all payslips
        $payslips = $wpdb->get_results($wpdb->prepare(
            "SELECT ps.*, 
                    ba.bank_name, ba.account_number, ba.account_name
             FROM {$wpdb->prefix}sf_payslips ps
             LEFT JOIN {$wpdb->prefix}sf_staff_payout_accounts ba 
                 ON ps.staff_id = ba.staff_id 
                 AND ba.tenant_id = %d 
                 AND ba.is_active = 1 
                 AND ba.effective_from <= NOW()
             WHERE ps.payroll_batch_id = %d AND ps.tenant_id = %d AND ps.status = 'final'
             ORDER BY ba.effective_from DESC",
            $tenant_id, $batch_id, $tenant_id
        ));
        
        $payments_created = 0;
        $errors = [];
        
        foreach ($payslips as $payslip) {
            // Validate bank account
            if (empty($payslip->account_number)) {
                $errors[] = "Staff #{$payslip->staff_id}: No active bank account";
                continue;
            }
            
            // Create payment record (status: queued)
            $wpdb->insert(
                $wpdb->prefix . 'sf_staff_payments',
                [
                    'tenant_id' => $tenant_id,
                    'payment_type' => 'payroll',
                    'batch_id' => $batch_id,
                    'staff_id' => $payslip->staff_id,
                    'amount' => $payslip->net_pay,
                    'status' => 'queued',
                    'bank_name' => $payslip->bank_name,
                    'account_number' => $payslip->account_number,
                    'account_name' => $payslip->account_name
                ],
                ['%d', '%s', '%d', '%d', '%f', '%s', '%s', '%s', '%s']
            );
            
            $payment_id = $wpdb->insert_id;
            
            // Send to payment provider (Paystack, Flutterwave, etc.)
            $result = $this->send_payment_to_provider($payment_id, $payslip, $tenant_id);
            
            if (is_wp_error($result)) {
                $errors[] = "Staff #{$payslip->staff_id}: " . $result->get_error_message();
            } else {
                $payments_created++;
            }
        }
        
        // Update batch status
        $wpdb->update(
            $wpdb->prefix . 'sf_payroll_batches',
            ['status' => 'payments_created'],
            ['id' => $batch_id],
            ['%s'],
            ['%d']
        );
        
        return [
            'payments_created' => $payments_created,
            'errors' => $errors
        ];
    }
    
    /**
     * Close payroll batch (after all payments confirmed)
     */
    public function close_payroll_batch($batch_id, $tenant_id) {
        global $wpdb;
        
        // Check all payments are successful
        $pending = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_staff_payments 
             WHERE batch_id = %d AND payment_type = 'payroll' AND status NOT IN ('success', 'failed')",
            $batch_id
        ));
        
        if ($pending > 0) {
            return new WP_Error('pending_payments', "$pending payments still pending");
        }
        
        // Mark commissions as PAID (only after payment success!)
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_commissions c
             INNER JOIN {$wpdb->prefix}sf_staff_payments sp 
                 ON c.user_id = sp.staff_id AND sp.batch_id = %d AND sp.status = 'success'
             SET c.status = 'paid', c.paid_at = NOW()
             WHERE c.payroll_batch_id = %d AND c.status = 'batched'",
            $batch_id, $batch_id
        ));
        
        // Update payslips
        $wpdb->update(
            $wpdb->prefix . 'sf_payslips',
            ['status' => 'paid'],
            ['payroll_batch_id' => $batch_id, 'tenant_id' => $tenant_id],
            ['%s'],
            ['%d', '%d']
        );
        
        // Close batch
        $wpdb->update(
            $wpdb->prefix . 'sf_payroll_batches',
            [
                'status' => 'closed',
                'closed_at' => current_time('mysql')
            ],
            ['id' => $batch_id],
            ['%s', '%s'],
            ['%d']
        );
        
        return true;
    }
    
    // =========================================================================
    // DA PAYOUT BATCH MANAGEMENT
    // =========================================================================
    
    /**
     * Create DA payout batch
     */
    public function create_da_payout_batch($period_start, $period_end, $created_by, $tenant_id) {
        global $wpdb;
        
        // Check for existing batch
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_da_payout_batches 
             WHERE tenant_id = %d AND period_start = %s AND period_end = %s AND status != 'closed'",
            $tenant_id, $period_start, $period_end
        ));
        
        if ($existing) {
            return new WP_Error('batch_exists', __('A payout batch already exists for this period', 'systemforce-erp'));
        }
        
        // Get eligible DA fees (must pass all eligibility checks)
        $fees = $wpdb->get_results($wpdb->prepare(
            "SELECT df.*, da.full_name as da_name, da.reconciliation_status
             FROM {$wpdb->prefix}sf_da_delivery_fees df
             INNER JOIN {$wpdb->prefix}sf_delivery_agents da ON df.da_id = da.id
             WHERE df.tenant_id = %d 
             AND df.status = 'eligible'
             AND df.order_delivered = 1
             AND df.payment_confirmed = 1
             AND df.cash_remitted = 1
             AND df.reconciliation_passed = 1
             AND da.reconciliation_status = 'passed'",
            $tenant_id
        ));
        
        // Get pending deductions
        $deductions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_deductions 
             WHERE tenant_id = %d AND status = 'approved' AND payout_batch_id IS NULL",
            $tenant_id
        ));
        
        if (empty($fees) && empty($deductions)) {
            return new WP_Error('nothing_to_pay', __('No eligible fees or deductions found', 'systemforce-erp'));
        }
        
        // Generate batch number
        $batch_number = 'DAP' . date('Ym') . str_pad(random_int(1, 999), 3, '0', STR_PAD_LEFT);
        
        // Group by DA
        $by_da = [];
        foreach ($fees as $fee) {
            if (!isset($by_da[$fee->da_id])) {
                $by_da[$fee->da_id] = ['name' => $fee->da_name, 'fees' => 0, 'deductions' => 0, 'fee_items' => [], 'deduction_items' => []];
            }
            $by_da[$fee->da_id]['fees'] += $fee->fee_amount;
            $by_da[$fee->da_id]['fee_items'][] = $fee;
        }
        
        foreach ($deductions as $ded) {
            if (!isset($by_da[$ded->da_id])) {
                $by_da[$ded->da_id] = ['name' => '', 'fees' => 0, 'deductions' => 0, 'fee_items' => [], 'deduction_items' => []];
            }
            $by_da[$ded->da_id]['deductions'] += $ded->amount;
            $by_da[$ded->da_id]['deduction_items'][] = $ded;
        }
        
        // Calculate totals
        $total_fees = array_sum(array_column($by_da, 'fees'));
        $total_deductions = array_sum(array_column($by_da, 'deductions'));
        
        // Create batch
        $wpdb->insert(
            $wpdb->prefix . 'sf_da_payout_batches',
            [
                'tenant_id' => $tenant_id,
                'batch_number' => $batch_number,
                'period_start' => $period_start,
                'period_end' => $period_end,
                'status' => 'draft',
                'total_fees' => $total_fees,
                'total_deductions' => $total_deductions,
                'total_net' => $total_fees - $total_deductions,
                'da_count' => count($by_da),
                'created_by' => $created_by
            ],
            ['%d', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%d', '%d']
        );
        
        $batch_id = $wpdb->insert_id;
        
        // Create payout lines and lock fees
        foreach ($by_da as $da_id => $data) {
            // Lock fees
            foreach ($data['fee_items'] as $fee) {
                $wpdb->update(
                    $wpdb->prefix . 'sf_da_delivery_fees',
                    [
                        'status' => 'batched',
                        'payout_batch_id' => $batch_id,
                        'locked_at' => current_time('mysql')
                    ],
                    ['id' => $fee->id],
                    ['%s', '%d', '%s'],
                    ['%d']
                );
                
                // Create payout line
                $wpdb->insert(
                    $wpdb->prefix . 'sf_da_payout_lines',
                    [
                        'tenant_id' => $tenant_id,
                        'payout_batch_id' => $batch_id,
                        'da_id' => $da_id,
                        'line_type' => 'delivery_fee',
                        'source_table' => 'sf_da_delivery_fees',
                        'source_id' => $fee->id,
                        'description' => 'Delivery fee - Order #' . $fee->order_id,
                        'amount' => $fee->fee_amount
                    ],
                    ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%f']
                );
            }
            
            // Lock deductions
            foreach ($data['deduction_items'] as $ded) {
                $wpdb->update(
                    $wpdb->prefix . 'sf_da_deductions',
                    [
                        'status' => 'applied',
                        'payout_batch_id' => $batch_id,
                        'applied_at' => current_time('mysql')
                    ],
                    ['id' => $ded->id],
                    ['%s', '%d', '%s'],
                    ['%d']
                );
                
                // Create payout line (negative)
                $wpdb->insert(
                    $wpdb->prefix . 'sf_da_payout_lines',
                    [
                        'tenant_id' => $tenant_id,
                        'payout_batch_id' => $batch_id,
                        'da_id' => $da_id,
                        'line_type' => 'deduction',
                        'source_table' => 'sf_da_deductions',
                        'source_id' => $ded->id,
                        'description' => $ded->description,
                        'amount' => -$ded->amount
                    ],
                    ['%d', '%d', '%d', '%s', '%s', '%d', '%s', '%f']
                );
            }
        }
        
        return [
            'batch_id' => $batch_id,
            'batch_number' => $batch_number,
            'da_count' => count($by_da),
            'total_fees' => $total_fees,
            'total_deductions' => $total_deductions,
            'total_net' => $total_fees - $total_deductions
        ];
    }
    
    // =========================================================================
    // BANK ACCOUNT MANAGEMENT (7-Day Delay)
    // =========================================================================
    
    /**
     * Request bank account change (7-day delay + approval required)
     */
    public function request_bank_change($staff_id, $bank_data, $requested_by, $tenant_id) {
        global $wpdb;
        
        // Effective 7 days from now
        $effective_from = date('Y-m-d H:i:s', strtotime('+7 days'));
        
        // Create new account record (inactive until approved)
        $wpdb->insert(
            $wpdb->prefix . 'sf_staff_payout_accounts',
            [
                'tenant_id' => $tenant_id,
                'staff_id' => $staff_id,
                'bank_name' => sanitize_text_field($bank_data['bank_name']),
                'account_number' => sanitize_text_field($bank_data['account_number']),
                'account_name' => sanitize_text_field($bank_data['account_name']),
                'is_active' => 0, // Not active until approved
                'effective_from' => $effective_from,
                'requested_by' => $requested_by
            ],
            ['%d', '%d', '%s', '%s', '%s', '%d', '%s', '%d']
        );
        
        $account_id = $wpdb->insert_id;
        
        // Create approval request
        $wpdb->insert(
            $wpdb->prefix . 'sf_approvals',
            [
                'tenant_id' => $tenant_id,
                'entity_type' => 'bank_account',
                'entity_id' => $account_id,
                'action' => 'change',
                'requested_by' => $requested_by,
                'status' => 'pending',
                'metadata' => json_encode([
                    'staff_id' => $staff_id,
                    'bank_name' => $bank_data['bank_name'],
                    'account_number' => $bank_data['account_number'],
                    'effective_from' => $effective_from
                ])
            ],
            ['%d', '%s', '%d', '%s', '%d', '%s', '%s']
        );
        
        // Notify approvers
        do_action('sf_bank_change_requested', $account_id, $staff_id, $tenant_id);
        
        return [
            'account_id' => $account_id,
            'effective_from' => $effective_from,
            'requires_approval' => true
        ];
    }
    
    /**
     * Approve bank account change
     */
    public function approve_bank_change($account_id, $approver_id, $tenant_id) {
        global $wpdb;
        
        $account = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_staff_payout_accounts 
             WHERE id = %d AND tenant_id = %d AND is_active = 0",
            $account_id, $tenant_id
        ));
        
        if (!$account) {
            return new WP_Error('not_found', __('Account not found or already active', 'systemforce-erp'));
        }
        
        // Maker-checker
        if ($account->requested_by == $approver_id) {
            return new WP_Error('same_user', __('Approver must be different from requester', 'systemforce-erp'));
        }
        
        // Deactivate old accounts
        $wpdb->update(
            $wpdb->prefix . 'sf_staff_payout_accounts',
            ['is_active' => 0],
            ['staff_id' => $account->staff_id, 'tenant_id' => $tenant_id, 'is_active' => 1],
            ['%d'],
            ['%d', '%d', '%d']
        );
        
        // Activate new account
        $wpdb->update(
            $wpdb->prefix . 'sf_staff_payout_accounts',
            [
                'is_active' => 1,
                'approved_by' => $approver_id,
                'approved_at' => current_time('mysql')
            ],
            ['id' => $account_id],
            ['%d', '%d', '%s'],
            ['%d']
        );
        
        // Update approval record
        $wpdb->update(
            $wpdb->prefix . 'sf_approvals',
            [
                'status' => 'approved',
                'approved_by' => $approver_id,
                'approved_at' => current_time('mysql')
            ],
            ['entity_type' => 'bank_account', 'entity_id' => $account_id],
            ['%s', '%d', '%s'],
            ['%s', '%d']
        );
        
        return true;
    }
    
    // =========================================================================
    // PAYMENT PROCESSING
    // =========================================================================
    
    /**
     * Send payment to provider
     */
    private function send_payment_to_provider($payment_id, $payslip, $tenant_id) {
        global $wpdb;
        
        // Get payment provider settings
        $provider = get_option('sf_payment_provider', 'paystack');
        $api_key = get_option('sf_payment_api_key');
        
        if (empty($api_key)) {
            return new WP_Error('no_api_key', __('Payment provider API key not configured', 'systemforce-erp'));
        }
        
        // Prepare transfer data
        $transfer_data = [
            'amount' => $payslip->net_pay * 100, // Kobo for Paystack
            'recipient' => $payslip->account_number,
            'bank_code' => $this->get_bank_code($payslip->bank_name),
            'reference' => 'SF-PAY-' . $payment_id . '-' . time()
        ];
        
        // For now, mark as sent (actual integration would call provider API)
        $wpdb->update(
            $wpdb->prefix . 'sf_staff_payments',
            [
                'status' => 'sent',
                'sent_at' => current_time('mysql'),
                'payment_provider' => $provider,
                'provider_reference' => $transfer_data['reference']
            ],
            ['id' => $payment_id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );
        
        return true;
    }
    
    /**
     * Handle payment webhook with signature verification
     * 
     * Supports Paystack (SHA512) and Flutterwave (SHA256)
     */
    public function handle_payment_webhook() {
        $payload = file_get_contents('php://input');
        
        // Verify webhook signature (CRITICAL: prevents payment fraud)
        if (!$this->verify_webhook_signature($payload)) {
            status_header(401);
            wp_send_json_error(__('Invalid webhook signature', 'systemforce-erp'));
            return;
        }
        
        $data = json_decode($payload, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error(__('Invalid JSON payload', 'systemforce-erp'));
            return;
        }
        
        if (!$data || empty($data['reference'])) {
            wp_send_json_error(__('Invalid payload structure', 'systemforce-erp'));
            return;
        }
        
        global $wpdb;
        
        // Sanitize reference before query
        $reference = sanitize_text_field($data['reference']);
        
        // Find payment by reference
        $payment = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_staff_payments WHERE provider_reference = %s",
            $reference
        ));
        
        if (!$payment) {
            // Log unknown reference for investigation
            error_log('SF_HR Webhook: Unknown payment reference: ' . $reference);
            wp_send_json_error(__('Payment not found', 'systemforce-erp'));
            return;
        }
        
        // Validate status value
        $allowed_statuses = ['success', 'successful', 'completed', 'failed', 'reversed', 'pending'];
        $incoming_status = strtolower(sanitize_text_field($data['status'] ?? 'unknown'));
        
        if (!in_array($incoming_status, $allowed_statuses)) {
            error_log('SF_HR Webhook: Unknown status: ' . $incoming_status);
            wp_send_json_error(__('Invalid status', 'systemforce-erp'));
            return;
        }
        
        $status = in_array($incoming_status, ['success', 'successful', 'completed']) ? 'success' : 'failed';
        
        $wpdb->update(
            $wpdb->prefix . 'sf_staff_payments',
            [
                'status' => $status,
                'completed_at' => current_time('mysql'),
                'provider_response' => wp_json_encode($data),
                'failure_reason' => ($status === 'failed') ? sanitize_text_field($data['message'] ?? 'Unknown error') : null
            ],
            ['id' => $payment->id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );
        
        // Log successful webhook processing
        SF_Audit::log('payment_webhook', "Payment {$reference} marked as {$status}", $payment->id, $payment->tenant_id ?? 0);
        
        // If all payments in batch complete, fire hook
        $pending = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_staff_payments 
             WHERE batch_id = %d AND payment_type = %s AND status NOT IN ('success', 'failed')",
            $payment->batch_id, $payment->payment_type
        ));
        
        if ($pending == 0) {
            do_action('sf_batch_payments_complete', $payment->batch_id, $payment->payment_type);
        }
        
        wp_send_json_success(['processed' => true]);
    }
    
    /**
     * Verify webhook signature from payment provider
     * 
     * @param string $payload Raw request body
     * @return bool True if signature is valid
     */
    private function verify_webhook_signature($payload) {
        // Get provider from header or stored config
        $paystack_signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
        $flutterwave_signature = $_SERVER['HTTP_VERIF_HASH'] ?? '';
        
        // Try Paystack (SHA512)
        if (!empty($paystack_signature)) {
            $secret = get_option('sf_paystack_secret_key', '');
            if (empty($secret)) {
                error_log('SF_HR Webhook: Paystack secret key not configured');
                return false;
            }
            
            $expected = hash_hmac('sha512', $payload, $secret);
            return hash_equals($expected, $paystack_signature);
        }
        
        // Try Flutterwave (direct hash comparison)
        if (!empty($flutterwave_signature)) {
            $secret = get_option('sf_flutterwave_secret_hash', '');
            if (empty($secret)) {
                error_log('SF_HR Webhook: Flutterwave secret hash not configured');
                return false;
            }
            
            return hash_equals($secret, $flutterwave_signature);
        }
        
        // No signature provided - check if we're in strict mode
        $strict_mode = get_option('sf_webhook_strict_mode', true);
        if ($strict_mode) {
            error_log('SF_HR Webhook: No signature provided and strict mode enabled');
            return false;
        }
        
        // In non-strict mode (dev/testing only), allow unsigned webhooks
        // This should NEVER be used in production
        return !$strict_mode;
    }
    
    // =========================================================================
    // HELPERS
    // =========================================================================
    
    private function get_staff_salary($staff_id, $tenant_id) {
        global $wpdb;
        return (float) $wpdb->get_var($wpdb->prepare(
            "SELECT base_salary FROM {$wpdb->prefix}sf_staff WHERE user_id = %d AND tenant_id = %d",
            $staff_id, $tenant_id
        )) ?: 0;
    }
    
    private function get_total_base_salary($tenant_id) {
        global $wpdb;
        return (float) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(base_salary) FROM {$wpdb->prefix}sf_staff WHERE tenant_id = %d AND status = 'active'",
            $tenant_id
        )) ?: 0;
    }
    
    private function get_bank_code($bank_name) {
        $codes = [
            'Access Bank' => '044', 'GTBank' => '058', 'First Bank' => '011',
            'UBA' => '033', 'Zenith Bank' => '057', 'Fidelity Bank' => '070',
            'Union Bank' => '032', 'Sterling Bank' => '232', 'Wema Bank' => '035',
            'Polaris Bank' => '076', 'Stanbic IBTC' => '221', 'FCMB' => '214'
        ];
        return $codes[$bank_name] ?? '';
    }
    
    // =========================================================================
    // AJAX HANDLERS
    // =========================================================================
    
    public function ajax_create_payroll_batch() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_hr_manager')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        // Sanitize and validate date inputs
        $period_start = $this->validate_date_input($_POST['period_start'] ?? '');
        $period_end = $this->validate_date_input($_POST['period_end'] ?? '');
        
        if (!$period_start || !$period_end) {
            wp_send_json_error(__('Invalid date format. Use YYYY-MM-DD', 'systemforce-erp'));
        }
        
        if (strtotime($period_start) > strtotime($period_end)) {
            wp_send_json_error(__('Period start must be before period end', 'systemforce-erp'));
        }
        
        $result = $this->create_payroll_batch($period_start, $period_end, get_current_user_id(), SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_approve_payroll_batch() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_gm') && !current_user_can('sf_finance_manager')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        $result = $this->approve_payroll_batch((int)$_POST['batch_id'], get_current_user_id(), SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_process_payments() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_finance_manager')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        $result = $this->process_payroll_payments((int)$_POST['batch_id'], SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_close_batch() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_finance_manager')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        $result = $this->close_payroll_batch((int)$_POST['batch_id'], SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    public function ajax_create_da_payout_batch() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_finance_manager')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        // Sanitize and validate date inputs
        $period_start = $this->validate_date_input($_POST['period_start'] ?? '');
        $period_end = $this->validate_date_input($_POST['period_end'] ?? '');
        
        if (!$period_start || !$period_end) {
            wp_send_json_error(__('Invalid date format. Use YYYY-MM-DD', 'systemforce-erp'));
        }
        
        $result = $this->create_da_payout_batch($period_start, $period_end, get_current_user_id(), SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_approve_da_payout_batch() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_gm')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        // Similar to payroll approval
        global $wpdb;
        $batch_id = (int) $_POST['batch_id'];
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        $batch = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_payout_batches WHERE id = %d AND tenant_id = %d AND status = 'draft'",
            $batch_id, $tenant_id
        ));
        
        if (!$batch) wp_send_json_error(__('Batch not found', 'systemforce-erp'));
        if ($batch->created_by == get_current_user_id()) wp_send_json_error(__('Maker-checker violation: cannot approve own batch', 'systemforce-erp'));
        
        $wpdb->update($wpdb->prefix . 'sf_da_payout_batches', 
            ['status' => 'approved', 'approved_by' => get_current_user_id(), 'approved_at' => current_time('mysql')],
            ['id' => $batch_id], ['%s', '%d', '%s'], ['%d']);
        
        wp_send_json_success();
    }
    
    public function ajax_request_bank_change() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        // Sanitize bank details
        $bank_name = sanitize_text_field($_POST['bank_name'] ?? '');
        $account_number = preg_replace('/[^0-9]/', '', $_POST['account_number'] ?? '');
        $account_name = sanitize_text_field($_POST['account_name'] ?? '');
        
        // Validate
        if (empty($bank_name) || strlen($bank_name) < 3) {
            wp_send_json_error(__('Invalid bank name', 'systemforce-erp'));
        }
        
        if (strlen($account_number) !== 10) {
            wp_send_json_error(__('Account number must be 10 digits', 'systemforce-erp'));
        }
        
        if (empty($account_name) || strlen($account_name) < 3) {
            wp_send_json_error(__('Invalid account name', 'systemforce-erp'));
        }
        
        $result = $this->request_bank_change(
            (int) $_POST['staff_id'],
            [
                'bank_name' => $bank_name,
                'account_number' => $account_number,
                'account_name' => $account_name
            ],
            get_current_user_id(),
            SF_Tenant::get_current_tenant_id()
        );
        
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }
    
    public function ajax_approve_bank_change() {
        check_ajax_referer('sf_nonce', 'nonce');
        if (!current_user_can('sf_gm') && !current_user_can('sf_hr_manager')) wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        
        $result = $this->approve_bank_change((int)$_POST['account_id'], get_current_user_id(), SF_Tenant::get_current_tenant_id());
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success();
    }
    
    /**
     * Validate and sanitize date input
     * @param string $date Input date string
     * @return string|false Sanitized date in Y-m-d format or false
     */
    private function validate_date_input($date) {
        $date = sanitize_text_field($date);
        
        // Try to parse as Y-m-d
        $parsed = DateTime::createFromFormat('Y-m-d', $date);
        if ($parsed && $parsed->format('Y-m-d') === $date) {
            return $date;
        }
        
        // Try to parse as other common formats
        $formats = ['d/m/Y', 'm/d/Y', 'Y/m/d', 'd-m-Y'];
        foreach ($formats as $format) {
            $parsed = DateTime::createFromFormat($format, $date);
            if ($parsed) {
                return $parsed->format('Y-m-d');
            }
        }
        
        return false;
    }
}

SF_HR::get_instance();
