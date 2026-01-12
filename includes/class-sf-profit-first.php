<?php
/**
 * SystemForce ERP - Profit First Engine
 * 
 * Core business logic for the Profit First financial management system.
 * Handles allocations, spending, transfers, and financial controls.
 */

if (!defined('ABSPATH')) exit;

class SF_ProfitFirst {
    
    /**
     * Get tenant ID from current context
     */
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    /**
     * Generate unique reference
     */
    private static function generate_ref($prefix = 'PF') {
        return $prefix . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 12));
    }
    
    // =========================================================================
    // ACCOUNT MANAGEMENT
    // =========================================================================
    
    /**
     * Get all accounts for tenant
     */
    public static function get_accounts($tenant_id = null, $include_inactive = false) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!$include_inactive) {
            $where .= " AND is_active = 1";
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_accounts $where ORDER BY display_order ASC",
            $params
        ));
    }
    
    /**
     * Get single account by ID or code
     */
    public static function get_account($identifier, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        if (is_numeric($identifier)) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_pf_accounts WHERE id = %d AND tenant_id = %d",
                $identifier, $t
            ));
        } else {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_pf_accounts WHERE account_code = %s AND tenant_id = %d",
                $identifier, $t
            ));
        }
    }
    
    /**
     * Get account balances summary
     */
    public static function get_account_balances($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                id, account_code, account_name, account_type, 
                current_balance, total_allocated, total_spent,
                is_locked, lock_reason, color, icon
             FROM {$wpdb->prefix}sf_pf_accounts 
             WHERE tenant_id = %d AND is_active = 1 
             ORDER BY display_order ASC",
            $t
        ));
        
        $total_balance = 0;
        $spendable_balance = 0;
        $locked_balance = 0;
        
        foreach ($accounts as $acc) {
            $acc->current_balance = (float) $acc->current_balance;
            $total_balance += $acc->current_balance;
            
            if ($acc->is_locked || in_array($acc->account_type, ['profit', 'tax'])) {
                $locked_balance += $acc->current_balance;
                $acc->is_spendable = false;
            } else {
                $spendable_balance += $acc->current_balance;
                $acc->is_spendable = true;
            }
        }
        
        return [
            'accounts' => $accounts,
            'summary' => [
                'total_balance' => $total_balance,
                'spendable_balance' => $spendable_balance,
                'locked_balance' => $locked_balance,
                'account_count' => count($accounts),
            ],
        ];
    }
    
    /**
     * Create custom account
     */
    public static function create_account($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Validate code uniqueness
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_pf_accounts WHERE tenant_id = %d AND account_code = %s",
            $t, sanitize_text_field($data['account_code'])
        ));
        
        if ($existing) {
            return new WP_Error('duplicate_code', __('Account code already exists', 'systemforce-erp'));
        }
        
        $max_order = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(display_order) FROM {$wpdb->prefix}sf_pf_accounts WHERE tenant_id = %d",
            $t
        ));
        
        $result = $wpdb->insert($wpdb->prefix . 'sf_pf_accounts', [
            'tenant_id' => $t,
            'account_code' => strtoupper(sanitize_text_field($data['account_code'])),
            'account_name' => sanitize_text_field($data['account_name']),
            'account_type' => $data['account_type'] ?? 'custom',
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'color' => sanitize_hex_color($data['color'] ?? '#6366f1'),
            'icon' => sanitize_text_field($data['icon'] ?? 'wallet'),
            'display_order' => ($max_order ?? 0) + 1,
            'is_system' => 0,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
        
        if ($result) {
            self::audit_log('account_created', 'account', $wpdb->insert_id, null, $data);
            return $wpdb->insert_id;
        }
        
        return new WP_Error('create_failed', __('Failed to create account', 'systemforce-erp'));
    }
    
    // =========================================================================
    // ALLOCATION RULES
    // =========================================================================
    
    /**
     * Get current allocation rule
     */
    public static function get_active_allocation_rule($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_allocation_rules 
             WHERE tenant_id = %d AND is_active = 1 AND is_default = 1",
            $t
        ));
        
        if (!$rule) {
            return null;
        }
        
        // Get percentages
        $rule->percentages = $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, a.account_code, a.account_name, a.account_type, a.color
             FROM {$wpdb->prefix}sf_pf_allocation_percentages p
             JOIN {$wpdb->prefix}sf_pf_accounts a ON p.account_id = a.id
             WHERE p.rule_id = %d
             ORDER BY p.priority ASC, a.display_order ASC",
            $rule->id
        ));
        
        return $rule;
    }
    
    /**
     * Update allocation percentages
     */
    public static function update_allocation_percentages($percentages, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get active rule
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_pf_allocation_rules 
             WHERE tenant_id = %d AND is_active = 1 AND is_default = 1",
            $t
        ));
        
        if (!$rule) {
            return new WP_Error('no_rule', __('No active allocation rule found', 'systemforce-erp'));
        }
        
        // Validate total = 100%
        $total = array_sum(array_column($percentages, 'percentage'));
        if (abs($total - 100) > 0.01) {
            return new WP_Error('invalid_total', 'Percentages must sum to 100%. Current total: ' . $total . '%');
        }
        
        $old_values = [];
        $new_values = [];
        
        foreach ($percentages as $item) {
            $account_id = intval($item['account_id']);
            $new_pct = floatval($item['percentage']);
            
            // Get current value and check if locked
            $current = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_pf_allocation_percentages 
                 WHERE rule_id = %d AND account_id = %d",
                $rule->id, $account_id
            ));
            
            if ($current) {
                // Check if locked
                if ($current->is_locked && $current->percentage != $new_pct) {
                    $account = self::get_account($account_id, $t);
                    return new WP_Error('locked', "Cannot modify locked allocation for: " . $account->account_name);
                }
                
                // Check min/max
                if ($current->min_percentage !== null && $new_pct < $current->min_percentage) {
                    $account = self::get_account($account_id, $t);
                    return new WP_Error('below_min', "{$account->account_name} cannot be below {$current->min_percentage}%");
                }
                
                if ($current->max_percentage !== null && $new_pct > $current->max_percentage) {
                    $account = self::get_account($account_id, $t);
                    return new WP_Error('above_max', "{$account->account_name} cannot exceed {$current->max_percentage}%");
                }
                
                $old_values[$account_id] = $current->percentage;
                $new_values[$account_id] = $new_pct;
                
                $wpdb->update(
                    $wpdb->prefix . 'sf_pf_allocation_percentages',
                    ['percentage' => $new_pct, 'updated_at' => current_time('mysql')],
                    ['rule_id' => $rule->id, 'account_id' => $account_id]
                );
            }
        }
        
        self::audit_log('allocation_updated', 'rule', $rule->id, $old_values, $new_values);
        
        return true;
    }
    
    // =========================================================================
    // ALLOCATION ENGINE (Core Profit First Logic)
    // =========================================================================
    
    /**
     * Process allocation on confirmed payment
     * This is the heart of Profit First
     */
    public static function allocate_revenue($amount, $source_type, $source_id, $source_ref = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        if ($amount <= 0) {
            return new WP_Error('invalid_amount', __('Amount must be positive', 'systemforce-erp'));
        }
        
        // Get active allocation rule
        $rule = self::get_active_allocation_rule($t);
        if (!$rule) {
            return new WP_Error('no_rule', __('No active allocation rule configured', 'systemforce-erp'));
        }
        
        // Create allocation batch
        $batch_ref = self::generate_ref('ALB');
        $wpdb->insert($wpdb->prefix . 'sf_pf_allocation_batches', [
            'tenant_id' => $t,
            'batch_ref' => $batch_ref,
            'source_type' => $source_type,
            'source_id' => $source_id,
            'source_ref' => $source_ref,
            'gross_amount' => $amount,
            'net_amount' => $amount,
            'rule_id' => $rule->id,
            'status' => 'pending',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        $batch_id = $wpdb->insert_id;
        
        // Start transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            $allocations = [];
            $remaining = $amount;
            
            // Sort by priority (Tax first, then Profit, then others)
            $sorted_percentages = $rule->percentages;
            usort($sorted_percentages, function($a, $b) {
                return $a->priority - $b->priority;
            });
            
            foreach ($sorted_percentages as $alloc) {
                if ($alloc->percentage <= 0) continue;
                
                $allocation_amount = round($amount * ($alloc->percentage / 100), 2);
                
                // Last allocation gets the remainder to avoid rounding issues
                if ($alloc === end($sorted_percentages)) {
                    $allocation_amount = $remaining;
                }
                
                if ($allocation_amount <= 0) continue;
                
                // Get account
                $account = self::get_account($alloc->account_id, $t);
                if (!$account) continue;
                
                // Record transaction
                $tx_ref = self::generate_ref('TXN');
                $balance_before = $account->current_balance;
                $balance_after = $balance_before + $allocation_amount;
                
                $wpdb->insert($wpdb->prefix . 'sf_pf_transactions', [
                    'tenant_id' => $t,
                    'transaction_ref' => $tx_ref,
                    'transaction_type' => 'allocation',
                    'account_id' => $account->id,
                    'amount' => $allocation_amount,
                    'direction' => 'credit',
                    'balance_before' => $balance_before,
                    'balance_after' => $balance_after,
                    'source_type' => $source_type,
                    'source_id' => $source_id,
                    'source_ref' => $source_ref,
                    'description' => "Allocation from {$source_type} #{$source_ref}",
                    'metadata' => json_encode([
                        'batch_id' => $batch_id,
                        'batch_ref' => $batch_ref,
                        'percentage' => $alloc->percentage,
                        'rule_id' => $rule->id,
                    ]),
                    'created_by' => get_current_user_id(),
                    'created_at' => current_time('mysql'),
                ]);
                
                // Update account balance
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->prefix}sf_pf_accounts 
                     SET current_balance = current_balance + %f,
                         total_allocated = total_allocated + %f,
                         updated_at = NOW()
                     WHERE id = %d",
                    $allocation_amount, $allocation_amount, $account->id
                ));
                
                $allocations[] = [
                    'account_id' => $account->id,
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'percentage' => $alloc->percentage,
                    'amount' => $allocation_amount,
                    'transaction_ref' => $tx_ref,
                ];
                
                $remaining -= $allocation_amount;
            }
            
            // Update batch status
            $wpdb->update(
                $wpdb->prefix . 'sf_pf_allocation_batches',
                [
                    'status' => 'processed',
                    'processed_at' => current_time('mysql'),
                    'metadata' => json_encode(['allocations' => $allocations]),
                ],
                ['id' => $batch_id]
            );
            
            $wpdb->query('COMMIT');
            
            self::audit_log('allocation_processed', 'batch', $batch_id, null, [
                'amount' => $amount,
                'source' => "{$source_type}:{$source_id}",
                'allocations' => count($allocations),
            ]);
            
            return [
                'batch_id' => $batch_id,
                'batch_ref' => $batch_ref,
                'gross_amount' => $amount,
                'allocations' => $allocations,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            
            $wpdb->update(
                $wpdb->prefix . 'sf_pf_allocation_batches',
                ['status' => 'failed', 'error_message' => $e->getMessage()],
                ['id' => $batch_id]
            );
            
            return new WP_Error('allocation_failed', $e->getMessage());
        }
    }
    
    /**
     * Reverse an allocation (for refunds)
     */
    public static function reverse_allocation($batch_id, $reason = '', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $batch = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_allocation_batches 
             WHERE id = %d AND tenant_id = %d AND status = 'processed'",
            $batch_id, $t
        ));
        
        if (!$batch) {
            return new WP_Error('not_found', __('Allocation batch not found or already reversed', 'systemforce-erp'));
        }
        
        // Get original transactions
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_transactions 
             WHERE tenant_id = %d AND transaction_type = 'allocation' 
             AND JSON_EXTRACT(metadata, '$.batch_id') = %d",
            $t, $batch_id
        ));
        
        $wpdb->query('START TRANSACTION');
        
        try {
            foreach ($transactions as $tx) {
                $account = self::get_account($tx->account_id, $t);
                
                // Create reversal transaction
                $rev_ref = self::generate_ref('REV');
                $balance_before = $account->current_balance;
                $balance_after = $balance_before - $tx->amount;
                
                $wpdb->insert($wpdb->prefix . 'sf_pf_transactions', [
                    'tenant_id' => $t,
                    'transaction_ref' => $rev_ref,
                    'transaction_type' => 'reversal',
                    'account_id' => $tx->account_id,
                    'amount' => $tx->amount,
                    'direction' => 'debit',
                    'balance_before' => $balance_before,
                    'balance_after' => $balance_after,
                    'source_type' => 'reversal',
                    'source_id' => $tx->id,
                    'source_ref' => $tx->transaction_ref,
                    'description' => "Reversal: $reason",
                    'metadata' => json_encode([
                        'original_batch_id' => $batch_id,
                        'original_tx_ref' => $tx->transaction_ref,
                        'reason' => $reason,
                    ]),
                    'created_by' => get_current_user_id(),
                    'created_at' => current_time('mysql'),
                ]);
                
                // Update account balance
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->prefix}sf_pf_accounts 
                     SET current_balance = current_balance - %f,
                         total_allocated = total_allocated - %f,
                         updated_at = NOW()
                     WHERE id = %d",
                    $tx->amount, $tx->amount, $tx->account_id
                ));
            }
            
            // Update batch status
            $wpdb->update(
                $wpdb->prefix . 'sf_pf_allocation_batches',
                ['status' => 'reversed'],
                ['id' => $batch_id]
            );
            
            $wpdb->query('COMMIT');
            
            self::audit_log('allocation_reversed', 'batch', $batch_id, null, ['reason' => $reason]);
            
            return true;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('reversal_failed', $e->getMessage());
        }
    }
    
    // =========================================================================
    // SPEND MANAGEMENT (Bucket-Gated Spending)
    // =========================================================================
    
    /**
     * Create spend request
     */
    public static function create_spend_request($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $account = self::get_account($data['account_id'], $t);
        if (!$account) {
            return new WP_Error('invalid_account', __('Account not found', 'systemforce-erp'));
        }
        
        // Check if account is locked
        if ($account->is_locked) {
            return new WP_Error('account_locked', "Cannot spend from locked account: {$account->account_name}. Reason: {$account->lock_reason}");
        }
        
        // Check if account type allows spending
        if (in_array($account->account_type, ['income', 'profit', 'tax'])) {
            return new WP_Error('spending_not_allowed', "Spending not allowed from {$account->account_type} accounts");
        }
        
        $amount = floatval($data['amount']);
        
        // Check balance
        if ($amount > $account->current_balance) {
            return new WP_Error('insufficient_balance', 
                "Insufficient balance in {$account->account_name}. Available: ₦" . number_format($account->current_balance, 2)
            );
        }
        
        // Check spend limits
        $limit_check = self::check_spend_limits($account->id, $amount, $data['category'] ?? null, $t);
        if (is_wp_error($limit_check)) {
            return $limit_check;
        }
        
        // Determine if approval required
        $requires_approval = self::requires_approval($account->id, $amount, $t);
        $status = $requires_approval ? 'pending' : 'approved';
        
        $request_ref = self::generate_ref('SPR');
        
        $wpdb->insert($wpdb->prefix . 'sf_pf_spend_requests', [
            'tenant_id' => $t,
            'request_ref' => $request_ref,
            'account_id' => $account->id,
            'amount' => $amount,
            'category' => sanitize_text_field($data['category'] ?? ''),
            'vendor' => sanitize_text_field($data['vendor'] ?? ''),
            'description' => sanitize_textarea_field($data['description']),
            'urgency' => $data['urgency'] ?? 'medium',
            'status' => $status,
            'requested_by' => get_current_user_id(),
            'requested_at' => current_time('mysql'),
            'metadata' => json_encode([
                'account_code' => $account->account_code,
                'balance_at_request' => $account->current_balance,
                'auto_approved' => !$requires_approval,
            ]),
            'created_at' => current_time('mysql'),
        ]);
        
        $request_id = $wpdb->insert_id;
        
        // If auto-approved, process immediately
        if (!$requires_approval) {
            self::process_spend_request($request_id, $t);
        }
        
        self::audit_log('spend_request_created', 'spend_request', $request_id, null, [
            'amount' => $amount,
            'account' => $account->account_code,
            'status' => $status,
        ]);
        
        return [
            'request_id' => $request_id,
            'request_ref' => $request_ref,
            'status' => $status,
            'requires_approval' => $requires_approval,
            'message' => $requires_approval 
                ? 'Spend request submitted for approval' 
                : 'Spend request approved and processed',
        ];
    }
    
    /**
     * Check spend limits
     */
    private static function check_spend_limits($account_id, $amount, $category = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Check if limits are enabled
        $limits_enabled = self::get_setting('enable_spend_limits', $t);
        if (!$limits_enabled) {
            return true;
        }
        
        $today = date('Y-m-d');
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $month_start = date('Y-m-01');
        
        // Per-transaction limit
        $tx_limit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_limits 
             WHERE tenant_id = %d AND account_id = %d AND limit_type = 'per_transaction' AND is_active = 1",
            $t, $account_id
        ));
        
        if ($tx_limit && $amount > $tx_limit->max_amount) {
            return new WP_Error('exceeds_tx_limit', 
                "Amount exceeds per-transaction limit of ₦" . number_format($tx_limit->max_amount, 2)
            );
        }
        
        // Daily limit
        $daily_spent = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_pf_spend_requests 
             WHERE tenant_id = %d AND account_id = %d AND status = 'paid' AND DATE(paid_at) = %s",
            $t, $account_id, $today
        ));
        
        $daily_limit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_limits 
             WHERE tenant_id = %d AND account_id = %d AND limit_type = 'daily' AND is_active = 1",
            $t, $account_id
        ));
        
        if ($daily_limit && ($daily_spent + $amount) > $daily_limit->max_amount) {
            return new WP_Error('exceeds_daily_limit', 
                "Would exceed daily limit of ₦" . number_format($daily_limit->max_amount, 2) . 
                ". Already spent today: ₦" . number_format($daily_spent, 2)
            );
        }
        
        // Weekly limit
        $weekly_spent = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_pf_spend_requests 
             WHERE tenant_id = %d AND account_id = %d AND status = 'paid' AND DATE(paid_at) >= %s",
            $t, $account_id, $week_start
        ));
        
        $weekly_limit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_limits 
             WHERE tenant_id = %d AND account_id = %d AND limit_type = 'weekly' AND is_active = 1",
            $t, $account_id
        ));
        
        if ($weekly_limit && ($weekly_spent + $amount) > $weekly_limit->max_amount) {
            return new WP_Error('exceeds_weekly_limit', 
                "Would exceed weekly limit of ₦" . number_format($weekly_limit->max_amount, 2) . 
                ". Already spent this week: ₦" . number_format($weekly_spent, 2)
            );
        }
        
        // Monthly limit
        $monthly_spent = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_pf_spend_requests 
             WHERE tenant_id = %d AND account_id = %d AND status = 'paid' AND DATE(paid_at) >= %s",
            $t, $account_id, $month_start
        ));
        
        $monthly_limit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_limits 
             WHERE tenant_id = %d AND account_id = %d AND limit_type = 'monthly' AND is_active = 1",
            $t, $account_id
        ));
        
        if ($monthly_limit && ($monthly_spent + $amount) > $monthly_limit->max_amount) {
            return new WP_Error('exceeds_monthly_limit', 
                "Would exceed monthly limit of ₦" . number_format($monthly_limit->max_amount, 2) . 
                ". Already spent this month: ₦" . number_format($monthly_spent, 2)
            );
        }
        
        return true;
    }
    
    /**
     * Check if approval is required
     */
    private static function requires_approval($account_id, $amount, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Check global threshold
        $threshold = self::get_setting('require_approval_above', $t);
        if ($threshold && $amount > floatval($threshold)) {
            return true;
        }
        
        // Check account-specific limit
        $limit = $wpdb->get_row($wpdb->prepare(
            "SELECT requires_approval_above FROM {$wpdb->prefix}sf_pf_spend_limits 
             WHERE tenant_id = %d AND account_id = %d AND is_active = 1 
             AND requires_approval_above IS NOT NULL
             ORDER BY requires_approval_above ASC LIMIT 1",
            $t, $account_id
        ));
        
        if ($limit && $amount > floatval($limit->requires_approval_above)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Approve spend request
     */
    public static function approve_spend_request($request_id, $notes = '', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_requests 
             WHERE id = %d AND tenant_id = %d AND status = 'pending'",
            $request_id, $t
        ));
        
        if (!$request) {
            return new WP_Error('not_found', __('Spend request not found or already processed', 'systemforce-erp'));
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_pf_spend_requests',
            [
                'status' => 'approved',
                'reviewed_by' => get_current_user_id(),
                'reviewed_at' => current_time('mysql'),
                'review_notes' => sanitize_textarea_field($notes),
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $request_id]
        );
        
        self::audit_log('spend_request_approved', 'spend_request', $request_id, 
            ['status' => 'pending'], 
            ['status' => 'approved', 'notes' => $notes]
        );
        
        return true;
    }
    
    /**
     * Reject spend request
     */
    public static function reject_spend_request($request_id, $reason, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_requests 
             WHERE id = %d AND tenant_id = %d AND status = 'pending'",
            $request_id, $t
        ));
        
        if (!$request) {
            return new WP_Error('not_found', __('Spend request not found or already processed', 'systemforce-erp'));
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_pf_spend_requests',
            [
                'status' => 'rejected',
                'reviewed_by' => get_current_user_id(),
                'reviewed_at' => current_time('mysql'),
                'review_notes' => sanitize_textarea_field($reason),
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $request_id]
        );
        
        self::audit_log('spend_request_rejected', 'spend_request', $request_id, 
            ['status' => 'pending'], 
            ['status' => 'rejected', 'reason' => $reason]
        );
        
        return true;
    }
    
    /**
     * Process approved spend request (mark as paid)
     */
    public static function process_spend_request($request_id, $tenant_id = null, $payment_data = []) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_spend_requests 
             WHERE id = %d AND tenant_id = %d AND status IN ('approved', 'pending')",
            $request_id, $t
        ));
        
        if (!$request) {
            return new WP_Error('not_found', __('Spend request not found or not approved', 'systemforce-erp'));
        }
        
        $account = self::get_account($request->account_id, $t);
        
        // Double-check balance
        if ($request->amount > $account->current_balance) {
            return new WP_Error('insufficient_balance', __('Insufficient balance to process spend', 'systemforce-erp'));
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Create spend transaction
            $tx_ref = self::generate_ref('SPD');
            $balance_before = $account->current_balance;
            $balance_after = $balance_before - $request->amount;
            
            $wpdb->insert($wpdb->prefix . 'sf_pf_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $tx_ref,
                'transaction_type' => 'spend',
                'account_id' => $account->id,
                'amount' => $request->amount,
                'direction' => 'debit',
                'balance_before' => $balance_before,
                'balance_after' => $balance_after,
                'source_type' => 'spend_request',
                'source_id' => $request_id,
                'source_ref' => $request->request_ref,
                'description' => $request->description,
                'metadata' => json_encode([
                    'category' => $request->category,
                    'vendor' => $request->vendor,
                    'payment_method' => $payment_data['payment_method'] ?? null,
                    'payment_reference' => $payment_data['payment_reference'] ?? null,
                ]),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            $transaction_id = $wpdb->insert_id;
            
            // Update account balance
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_pf_accounts 
                 SET current_balance = current_balance - %f,
                     total_spent = total_spent + %f,
                     updated_at = NOW()
                 WHERE id = %d",
                $request->amount, $request->amount, $account->id
            ));
            
            // Update spend request
            $wpdb->update(
                $wpdb->prefix . 'sf_pf_spend_requests',
                [
                    'status' => 'paid',
                    'paid_by' => get_current_user_id(),
                    'paid_at' => current_time('mysql'),
                    'payment_method' => sanitize_text_field($payment_data['payment_method'] ?? ''),
                    'payment_reference' => sanitize_text_field($payment_data['payment_reference'] ?? ''),
                    'receipt_url' => esc_url_raw($payment_data['receipt_url'] ?? ''),
                    'transaction_id' => $transaction_id,
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $request_id]
            );
            
            // Update spend limits tracking
            self::update_spend_limit_tracking($account->id, $request->amount, $request->category, $t);
            
            $wpdb->query('COMMIT');
            
            self::audit_log('spend_processed', 'spend_request', $request_id, null, [
                'amount' => $request->amount,
                'account' => $account->account_code,
                'transaction_ref' => $tx_ref,
            ]);
            
            return [
                'success' => true,
                'transaction_id' => $transaction_id,
                'transaction_ref' => $tx_ref,
                'new_balance' => $balance_after,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('process_failed', $e->getMessage());
        }
    }
    
    /**
     * Update spend limit tracking
     */
    private static function update_spend_limit_tracking($account_id, $amount, $category, $tenant_id) {
        global $wpdb;
        
        // Update all relevant limits
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_pf_spend_limits 
             SET current_spent = current_spent + %f, updated_at = NOW()
             WHERE tenant_id = %d AND account_id = %d AND is_active = 1",
            $amount, $tenant_id, $account_id
        ));
    }
    
    // =========================================================================
    // TRANSFERS (Between Buckets)
    // =========================================================================
    
    /**
     * Transfer between accounts
     */
    public static function transfer($from_account_id, $to_account_id, $amount, $reason, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $from_account = self::get_account($from_account_id, $t);
        $to_account = self::get_account($to_account_id, $t);
        
        if (!$from_account || !$to_account) {
            return new WP_Error('invalid_accounts', __('One or both accounts not found', 'systemforce-erp'));
        }
        
        // Check transfer rules
        $transfer_check = self::check_transfer_allowed($from_account_id, $to_account_id, $amount, $t);
        if (is_wp_error($transfer_check)) {
            return $transfer_check;
        }
        
        // Check balance
        if ($amount > $from_account->current_balance) {
            return new WP_Error('insufficient_balance', 
                "Insufficient balance in {$from_account->account_name}. Available: ₦" . number_format($from_account->current_balance, 2)
            );
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            $transfer_ref = self::generate_ref('TRF');
            
            // Debit from source
            $from_balance_before = $from_account->current_balance;
            $from_balance_after = $from_balance_before - $amount;
            
            $wpdb->insert($wpdb->prefix . 'sf_pf_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $transfer_ref . '-D',
                'transaction_type' => 'transfer',
                'account_id' => $from_account_id,
                'amount' => $amount,
                'direction' => 'debit',
                'balance_before' => $from_balance_before,
                'balance_after' => $from_balance_after,
                'destination_account_id' => $to_account_id,
                'description' => "Transfer to {$to_account->account_name}: $reason",
                'metadata' => json_encode(['transfer_ref' => $transfer_ref, 'reason' => $reason]),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            // Credit to destination
            $to_balance_before = $to_account->current_balance;
            $to_balance_after = $to_balance_before + $amount;
            
            $wpdb->insert($wpdb->prefix . 'sf_pf_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $transfer_ref . '-C',
                'transaction_type' => 'transfer',
                'account_id' => $to_account_id,
                'amount' => $amount,
                'direction' => 'credit',
                'balance_before' => $to_balance_before,
                'balance_after' => $to_balance_after,
                'source_type' => 'transfer',
                'source_id' => $from_account_id,
                'description' => "Transfer from {$from_account->account_name}: $reason",
                'metadata' => json_encode(['transfer_ref' => $transfer_ref, 'reason' => $reason]),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            // Update balances
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_pf_accounts SET current_balance = current_balance - %f WHERE id = %d",
                $amount, $from_account_id
            ));
            
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_pf_accounts SET current_balance = current_balance + %f WHERE id = %d",
                $amount, $to_account_id
            ));
            
            $wpdb->query('COMMIT');
            
            self::audit_log('transfer_completed', 'transfer', null, null, [
                'from' => $from_account->account_code,
                'to' => $to_account->account_code,
                'amount' => $amount,
                'reason' => $reason,
            ]);
            
            return [
                'transfer_ref' => $transfer_ref,
                'from_account' => $from_account->account_code,
                'to_account' => $to_account->account_code,
                'amount' => $amount,
                'from_new_balance' => $from_balance_after,
                'to_new_balance' => $to_balance_after,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('transfer_failed', $e->getMessage());
        }
    }
    
    /**
     * Check if transfer is allowed (Zero-Temptation Controls)
     */
    private static function check_transfer_allowed($from_id, $to_id, $amount, $tenant_id) {
        global $wpdb;
        
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_transfer_rules 
             WHERE tenant_id = %d AND from_account_id = %d AND to_account_id = %d",
            $tenant_id, $from_id, $to_id
        ));
        
        if ($rule) {
            if (!$rule->is_allowed) {
                $from = self::get_account($from_id, $tenant_id);
                $to = self::get_account($to_id, $tenant_id);
                return new WP_Error('transfer_blocked', 
                    "Transfers from {$from->account_name} to {$to->account_name} are not allowed (Zero-Temptation Control)"
                );
            }
            
            if ($rule->requires_approval) {
                // For now, just warn. In future, create approval workflow
                return new WP_Error('requires_approval', 
                    "This transfer requires CEO/Admin approval"
                );
            }
            
            if ($rule->max_transfer_amount && $amount > $rule->max_transfer_amount) {
                return new WP_Error('exceeds_max', 
                    "Transfer amount exceeds maximum allowed: ₦" . number_format($rule->max_transfer_amount, 2)
                );
            }
        }
        
        return true;
    }
    
    // =========================================================================
    // REPORTING & VISIBILITY
    // =========================================================================
    
    /**
     * Get daily money snapshot
     */
    public static function get_daily_snapshot($date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $date = $date ?: date('Y-m-d');
        
        // Get balances
        $balances = self::get_account_balances($t);
        
        // Get today's transactions
        $today_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) as total_in,
                SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END) as total_out,
                COUNT(*) as transaction_count
             FROM {$wpdb->prefix}sf_pf_transactions 
             WHERE tenant_id = %d AND DATE(created_at) = %s",
            $t, $date
        ));
        
        // Get allocations today
        $allocations_today = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.color,
                SUM(t.amount) as allocated
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.tenant_id = %d AND DATE(t.created_at) = %s AND t.transaction_type = 'allocation'
             GROUP BY a.id",
            $t, $date
        ));
        
        // Get spending today
        $spending_today = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.color,
                SUM(t.amount) as spent
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.tenant_id = %d AND DATE(t.created_at) = %s AND t.transaction_type = 'spend'
             GROUP BY a.id",
            $t, $date
        ));
        
        return [
            'date' => $date,
            'accounts' => $balances['accounts'],
            'summary' => $balances['summary'],
            'today' => [
                'revenue_in' => (float) ($today_stats->total_in ?? 0),
                'spent_out' => (float) ($today_stats->total_out ?? 0),
                'net_change' => (float) (($today_stats->total_in ?? 0) - ($today_stats->total_out ?? 0)),
                'transaction_count' => (int) ($today_stats->transaction_count ?? 0),
            ],
            'allocations_today' => $allocations_today,
            'spending_today' => $spending_today,
        ];
    }
    
    /**
     * Get weekly summary
     */
    public static function get_weekly_summary($week_start = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $week_start = $week_start ?: date('Y-m-d', strtotime('monday this week'));
        $week_end = date('Y-m-d', strtotime($week_start . ' +6 days'));
        
        // Revenue this week
        $revenue = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_pf_transactions 
             WHERE tenant_id = %d AND transaction_type = 'allocation' 
             AND DATE(created_at) BETWEEN %s AND %s",
            $t, $week_start, $week_end
        ));
        
        // Spending this week by account
        $spending_by_account = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.color,
                SUM(t.amount) as spent
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.tenant_id = %d AND t.transaction_type = 'spend' 
             AND DATE(t.created_at) BETWEEN %s AND %s
             GROUP BY a.id
             ORDER BY spent DESC",
            $t, $week_start, $week_end
        ));
        
        // Allocation breakdown
        $allocation_breakdown = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.color,
                SUM(t.amount) as allocated
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.tenant_id = %d AND t.transaction_type = 'allocation' 
             AND DATE(t.created_at) BETWEEN %s AND %s
             GROUP BY a.id
             ORDER BY allocated DESC",
            $t, $week_start, $week_end
        ));
        
        // Daily trend
        $daily_trend = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DATE(created_at) as date,
                SUM(CASE WHEN transaction_type = 'allocation' THEN amount ELSE 0 END) as revenue,
                SUM(CASE WHEN transaction_type = 'spend' THEN amount ELSE 0 END) as spending
             FROM {$wpdb->prefix}sf_pf_transactions 
             WHERE tenant_id = %d AND DATE(created_at) BETWEEN %s AND %s
             GROUP BY DATE(created_at)
             ORDER BY date ASC",
            $t, $week_start, $week_end
        ));
        
        // Get current balances
        $balances = self::get_account_balances($t);
        
        $total_spent = array_sum(array_column($spending_by_account, 'spent'));
        
        return [
            'week_start' => $week_start,
            'week_end' => $week_end,
            'total_revenue' => (float) $revenue,
            'total_spent' => (float) $total_spent,
            'net_change' => (float) ($revenue - $total_spent),
            'current_balances' => $balances['accounts'],
            'summary' => $balances['summary'],
            'allocation_breakdown' => $allocation_breakdown,
            'spending_by_account' => $spending_by_account,
            'daily_trend' => $daily_trend,
        ];
    }
    
    /**
     * Get allocation flow (Revenue → Allocation → Spend)
     */
    public static function get_allocation_flow($period = 'month', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        switch ($period) {
            case 'day':
                $date_filter = "DATE(created_at) = CURDATE()";
                break;
            case 'week':
                $date_filter = "created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $date_filter = "created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'quarter':
                $date_filter = "created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
                break;
            case 'year':
                $date_filter = "created_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)";
                break;
            default:
                $date_filter = "created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        // Total revenue in
        $total_revenue = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(gross_amount), 0) FROM {$wpdb->prefix}sf_pf_allocation_batches 
             WHERE tenant_id = %d AND status = 'processed' AND $date_filter",
            $t
        ));
        
        // Allocation per bucket
        $allocations = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.account_type, a.color, a.icon,
                SUM(t.amount) as allocated,
                (SUM(t.amount) / %f * 100) as percentage
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.tenant_id = %d AND t.transaction_type = 'allocation' AND $date_filter
             GROUP BY a.id
             ORDER BY allocated DESC",
            max($total_revenue, 1), $t
        ));
        
        // Spend per bucket
        $spending = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.account_type, a.color,
                SUM(t.amount) as spent,
                a.current_balance as remaining
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.tenant_id = %d AND t.transaction_type = 'spend' AND $date_filter
             GROUP BY a.id
             ORDER BY spent DESC",
            $t
        ));
        
        // Build flow data for visualization
        $flow = [
            'period' => $period,
            'total_revenue' => (float) $total_revenue,
            'stages' => [
                [
                    'name' => 'Revenue',
                    'amount' => (float) $total_revenue,
                    'color' => '#22c55e',
                ],
                [
                    'name' => 'Allocated',
                    'amount' => array_sum(array_column($allocations, 'allocated')),
                    'breakdown' => $allocations,
                ],
                [
                    'name' => 'Spent',
                    'amount' => array_sum(array_column($spending, 'spent')),
                    'breakdown' => $spending,
                ],
                [
                    'name' => 'Remaining',
                    'amount' => self::get_account_balances($t)['summary']['total_balance'],
                ],
            ],
        ];
        
        return $flow;
    }
    
    /**
     * Get spend breakdown by category
     */
    public static function get_spend_breakdown($period = 'month', $account_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        switch ($period) {
            case 'week':
                $date_filter = "AND sr.paid_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $date_filter = "AND sr.paid_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'quarter':
                $date_filter = "AND sr.paid_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
                break;
            default:
                $date_filter = "AND sr.paid_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        $account_filter = $account_id ? "AND sr.account_id = " . intval($account_id) : "";
        
        // By category
        $by_category = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                COALESCE(sr.category, 'Uncategorized') as category,
                COUNT(*) as count,
                SUM(sr.amount) as total,
                AVG(sr.amount) as average
             FROM {$wpdb->prefix}sf_pf_spend_requests sr
             WHERE sr.tenant_id = %d AND sr.status = 'paid' $date_filter $account_filter
             GROUP BY sr.category
             ORDER BY total DESC",
            $t
        ));
        
        // By vendor
        $by_vendor = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                COALESCE(sr.vendor, 'Unknown') as vendor,
                COUNT(*) as count,
                SUM(sr.amount) as total
             FROM {$wpdb->prefix}sf_pf_spend_requests sr
             WHERE sr.tenant_id = %d AND sr.status = 'paid' $date_filter $account_filter
             GROUP BY sr.vendor
             ORDER BY total DESC
             LIMIT 20",
            $t
        ));
        
        // By account
        $by_account = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                a.account_code, a.account_name, a.color,
                COUNT(*) as count,
                SUM(sr.amount) as total
             FROM {$wpdb->prefix}sf_pf_spend_requests sr
             JOIN {$wpdb->prefix}sf_pf_accounts a ON sr.account_id = a.id
             WHERE sr.tenant_id = %d AND sr.status = 'paid' $date_filter
             GROUP BY sr.account_id
             ORDER BY total DESC",
            $t
        ));
        
        return [
            'period' => $period,
            'by_category' => $by_category,
            'by_vendor' => $by_vendor,
            'by_account' => $by_account,
            'total_spent' => array_sum(array_column($by_category, 'total')),
        ];
    }
    
    // =========================================================================
    // SETTINGS & UTILITIES
    // =========================================================================
    
    /**
     * Get setting value
     */
    public static function get_setting($key, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $setting = $wpdb->get_row($wpdb->prepare(
            "SELECT setting_value, setting_type FROM {$wpdb->prefix}sf_pf_settings 
             WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
        
        if (!$setting) return null;
        
        switch ($setting->setting_type) {
            case 'boolean':
                return $setting->setting_value === '1';
            case 'number':
                return floatval($setting->setting_value);
            case 'json':
                return json_decode($setting->setting_value, true);
            default:
                return $setting->setting_value;
        }
    }
    
    /**
     * Update setting
     */
    public static function update_setting($key, $value, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $setting = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_settings WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
        
        if (!$setting) {
            return new WP_Error('not_found', __('Setting not found', 'systemforce-erp'));
        }
        
        if ($setting->is_locked) {
            return new WP_Error('locked', __('This setting is locked', 'systemforce-erp'));
        }
        
        $old_value = $setting->setting_value;
        
        // Convert value based on type
        switch ($setting->setting_type) {
            case 'boolean':
                $stored_value = $value ? '1' : '0';
                break;
            case 'json':
                $stored_value = json_encode($value);
                break;
            default:
                $stored_value = strval($value);
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_pf_settings',
            ['setting_value' => $stored_value, 'updated_at' => current_time('mysql')],
            ['tenant_id' => $t, 'setting_key' => $key]
        );
        
        self::audit_log('setting_updated', 'setting', null, [$key => $old_value], [$key => $stored_value]);
        
        return true;
    }
    
    /**
     * Get all settings
     */
    public static function get_all_settings($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $settings = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value, setting_type, is_locked 
             FROM {$wpdb->prefix}sf_pf_settings WHERE tenant_id = %d",
            $t
        ));
        
        $result = [];
        foreach ($settings as $s) {
            switch ($s->setting_type) {
                case 'boolean':
                    $parsed_value = $s->setting_value === '1';
                    break;
                case 'number':
                    $parsed_value = floatval($s->setting_value);
                    break;
                case 'json':
                    $parsed_value = json_decode($s->setting_value, true);
                    break;
                default:
                    $parsed_value = $s->setting_value;
            }
            
            $result[$s->setting_key] = [
                'value' => $parsed_value,
                'is_locked' => (bool) $s->is_locked,
            ];
        }
        
        return $result;
    }
    
    /**
     * Audit log
     */
    private static function audit_log($action, $entity_type, $entity_id, $old_values, $new_values, $reason = null) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_pf_audit_log', [
            'tenant_id' => self::tenant_id(),
            'action' => $action,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'old_values' => $old_values ? json_encode($old_values) : null,
            'new_values' => $new_values ? json_encode($new_values) : null,
            'reason' => $reason,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'user_id' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
    }
    
    /**
     * Create daily snapshot (called by cron)
     */
    public static function create_daily_snapshots() {
        global $wpdb;
        
        $tenants = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        $today = date('Y-m-d');
        
        foreach ($tenants as $tenant_id) {
            $accounts = self::get_accounts($tenant_id);
            
            foreach ($accounts as $account) {
                // Get day's transactions
                $day_stats = $wpdb->get_row($wpdb->prepare(
                    "SELECT 
                        SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) as credits,
                        SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END) as debits,
                        COUNT(*) as tx_count
                     FROM {$wpdb->prefix}sf_pf_transactions 
                     WHERE tenant_id = %d AND account_id = %d AND DATE(created_at) = %s",
                    $tenant_id, $account->id, $today
                ));
                
                $opening = $account->current_balance - ($day_stats->credits ?? 0) + ($day_stats->debits ?? 0);
                
                $wpdb->replace($wpdb->prefix . 'sf_pf_daily_snapshots', [
                    'tenant_id' => $tenant_id,
                    'snapshot_date' => $today,
                    'account_id' => $account->id,
                    'opening_balance' => $opening,
                    'total_credits' => $day_stats->credits ?? 0,
                    'total_debits' => $day_stats->debits ?? 0,
                    'closing_balance' => $account->current_balance,
                    'transaction_count' => $day_stats->tx_count ?? 0,
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
    }
}
