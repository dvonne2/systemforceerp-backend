<?php
/**
 * SystemForce ERP - Financial Controls Engine
 * 
 * Handles:
 * - No backdating transactions (with approval workflow)
 * - Bank-verified payment matching
 * - Variance alerts (expected vs actual)
 * - Locked historical periods
 */

if (!defined('ABSPATH')) exit;

class SF_FinControls {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    // =========================================================================
    // DATE CONTROLS (No Backdating)
    // =========================================================================
    
    /**
     * Validate transaction date against controls
     */
    public static function validate_transaction_date($date, $type, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $controls = self::get_date_controls($t);
        if (!$controls) {
            return ['valid' => true]; // No controls = allow all
        }
        
        // Check if type is controlled
        $type_field = "applies_to_{$type}";
        if (!isset($controls->$type_field) || !$controls->$type_field) {
            return ['valid' => true];
        }
        
        $transaction_date = strtotime($date);
        $today = strtotime(date('Y-m-d'));
        $days_diff = ($transaction_date - $today) / 86400;
        
        // Check backdating
        if ($days_diff < 0 && $controls->prevent_backdating) {
            $allowed_days = intval($controls->max_backdate_days);
            
            if (abs($days_diff) > $allowed_days) {
                // Check if period is locked
                $period_check = self::is_date_in_locked_period($date, $t);
                if ($period_check['locked']) {
                    self::log_violation('locked_period_attempt', $type, $date, $t);
                    return [
                        'valid' => false,
                        'error' => 'backdate_locked_period',
                        'message' => "Cannot post to locked period: {$period_check['period']}",
                        'can_request_approval' => false,
                    ];
                }
                
                // Can request approval?
                if ($controls->allow_backdate_with_approval) {
                    self::log_violation('backdate_attempt', $type, $date, $t);
                    return [
                        'valid' => false,
                        'error' => 'backdate_requires_approval',
                        'message' => "Backdating by " . abs(intval($days_diff)) . " days requires approval",
                        'can_request_approval' => true,
                        'days_back' => abs(intval($days_diff)),
                    ];
                }
                
                self::log_violation('backdate_attempt', $type, $date, $t);
                return [
                    'valid' => false,
                    'error' => 'backdate_not_allowed',
                    'message' => "Backdating transactions is not allowed. Maximum allowed: {$allowed_days} days",
                    'can_request_approval' => false,
                ];
            }
        }
        
        // Check future dating
        if ($days_diff > 0 && $controls->prevent_future_dating) {
            $allowed_days = intval($controls->max_future_days);
            
            if ($days_diff > $allowed_days) {
                self::log_violation('future_date_attempt', $type, $date, $t);
                return [
                    'valid' => false,
                    'error' => 'future_date_not_allowed',
                    'message' => "Future-dating beyond {$allowed_days} days is not allowed",
                ];
            }
        }
        
        return ['valid' => true];
    }
    
    /**
     * Get date controls for tenant
     */
    public static function get_date_controls($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_date_controls WHERE tenant_id = %d",
            $t
        ));
    }
    
    /**
     * Update date controls
     */
    public static function update_date_controls($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->replace($wpdb->prefix . 'sf_date_controls', [
            'tenant_id' => $t,
            'prevent_backdating' => $data['prevent_backdating'] ?? 1,
            'max_backdate_days' => intval($data['max_backdate_days'] ?? 0),
            'prevent_future_dating' => $data['prevent_future_dating'] ?? 1,
            'max_future_days' => intval($data['max_future_days'] ?? 0),
            'allow_backdate_with_approval' => $data['allow_backdate_with_approval'] ?? 1,
            'backdate_approvers' => $data['backdate_approvers'] ?? null,
            'applies_to_journals' => $data['applies_to_journals'] ?? 1,
            'applies_to_invoices' => $data['applies_to_invoices'] ?? 1,
            'applies_to_payments' => $data['applies_to_payments'] ?? 1,
            'applies_to_inventory' => $data['applies_to_inventory'] ?? 1,
            'applies_to_orders' => $data['applies_to_orders'] ?? 0,
            'log_violations' => $data['log_violations'] ?? 1,
            'notify_on_violation' => $data['notify_on_violation'] ?? 0,
            'updated_at' => current_time('mysql'),
        ]);
        
        return ['updated' => true];
    }
    
    /**
     * Request backdate approval
     */
    public static function request_backdate_approval($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $requested_date = $data['requested_date'];
        $current_date = date('Y-m-d');
        $days_back = abs((strtotime($current_date) - strtotime($requested_date)) / 86400);
        
        $wpdb->insert($wpdb->prefix . 'sf_backdate_requests', [
            'tenant_id' => $t,
            'transaction_type' => $data['transaction_type'],
            'requested_date' => $requested_date,
            'current_date' => $current_date,
            'days_back' => intval($days_back),
            'reason' => sanitize_textarea_field($data['reason']),
            'transaction_data' => json_encode($data['transaction_data'] ?? []),
            'status' => 'pending',
            'requested_by' => get_current_user_id(),
            'requested_at' => current_time('mysql'),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
        ]);
        
        return [
            'request_id' => $wpdb->insert_id,
            'status' => 'pending',
            'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
        ];
    }
    
    /**
     * Review backdate request
     */
    public static function review_backdate_request($request_id, $action, $notes = '', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_backdate_requests 
             WHERE id = %d AND tenant_id = %d AND status = 'pending'",
            $request_id, $t
        ));
        
        if (!$request) {
            return new WP_Error('not_found', __('Request not found or already processed', 'systemforce-erp'));
        }
        
        $wpdb->update($wpdb->prefix . 'sf_backdate_requests', [
            'status' => $action, // 'approved' or 'rejected'
            'reviewed_by' => get_current_user_id(),
            'reviewed_at' => current_time('mysql'),
            'review_notes' => sanitize_textarea_field($notes),
        ], ['id' => $request_id]);
        
        return [
            'request_id' => $request_id,
            'status' => $action,
            'transaction_data' => json_decode($request->transaction_data, true),
        ];
    }
    
    // =========================================================================
    // LOCKED PERIODS
    // =========================================================================
    
    /**
     * Lock a period
     */
    public static function lock_period($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_type = $data['period_type'] ?? 'month';
        $year = intval($data['year']);
        $month = $data['month'] ?? null;
        $quarter = $data['quarter'] ?? null;
        
        // Calculate start/end dates
        switch ($period_type) {
            case 'month':
                $start_date = sprintf('%04d-%02d-01', $year, $month);
                $end_date = date('Y-m-t', strtotime($start_date));
                break;
            case 'quarter':
                $start_month = (($quarter - 1) * 3) + 1;
                $start_date = sprintf('%04d-%02d-01', $year, $start_month);
                $end_date = date('Y-m-t', strtotime("+2 months", strtotime($start_date)));
                break;
            case 'year':
                $start_date = sprintf('%04d-01-01', $year);
                $end_date = sprintf('%04d-12-31', $year);
                break;
            case 'custom':
                $start_date = $data['start_date'];
                $end_date = $data['end_date'];
                break;
        }
        
        $wpdb->replace($wpdb->prefix . 'sf_locked_periods', [
            'tenant_id' => $t,
            'period_type' => $period_type,
            'period_year' => $year,
            'period_month' => $month,
            'period_quarter' => $quarter,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'locked_at' => current_time('mysql'),
            'locked_by' => get_current_user_id(),
            'lock_reason' => sanitize_text_field($data['reason'] ?? ''),
            'is_locked' => 1,
        ]);
        
        return [
            'period_id' => $wpdb->insert_id,
            'period' => $period_type === 'month' ? sprintf('%04d-%02d', $year, $month) : "$period_type $year",
            'start_date' => $start_date,
            'end_date' => $end_date,
            'status' => 'locked',
        ];
    }
    
    /**
     * Unlock a period
     */
    public static function unlock_period($period_id, $reason = '', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_locked_periods WHERE id = %d AND tenant_id = %d",
            $period_id, $t
        ));
        
        if (!$period) {
            return new WP_Error('not_found', __('Period not found', 'systemforce-erp'));
        }
        
        // Log this as it's a significant action
        self::log_violation('unauthorized_unlock', 'period', $period->start_date, $t, [
            'period_id' => $period_id,
            'reason' => $reason,
        ]);
        
        $wpdb->update($wpdb->prefix . 'sf_locked_periods', [
            'is_locked' => 0,
            'unlocked_at' => current_time('mysql'),
            'unlocked_by' => get_current_user_id(),
            'unlock_reason' => sanitize_text_field($reason),
        ], ['id' => $period_id]);
        
        return ['period_id' => $period_id, 'status' => 'unlocked'];
    }
    
    /**
     * Check if date is in locked period
     */
    public static function is_date_in_locked_period($date, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $locked = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_locked_periods 
             WHERE tenant_id = %d AND is_locked = 1 
             AND %s BETWEEN start_date AND end_date",
            $t, $date
        ));
        
        if ($locked) {
            $period_name = $locked->period_type === 'month' 
                ? sprintf('%04d-%02d', $locked->period_year, $locked->period_month)
                : "{$locked->period_type} {$locked->period_year}";
                
            return [
                'locked' => true,
                'period' => $period_name,
                'locked_at' => $locked->locked_at,
                'reason' => $locked->lock_reason,
            ];
        }
        
        return ['locked' => false];
    }
    
    /**
     * Get locked periods
     */
    public static function get_locked_periods($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT lp.*, 
                    u1.display_name as locked_by_name,
                    u2.display_name as unlocked_by_name
             FROM {$wpdb->prefix}sf_locked_periods lp
             LEFT JOIN {$wpdb->users} u1 ON lp.locked_by = u1.ID
             LEFT JOIN {$wpdb->users} u2 ON lp.unlocked_by = u2.ID
             WHERE lp.tenant_id = %d
             ORDER BY lp.start_date DESC",
            $t
        ));
    }
    
    // =========================================================================
    // BANK RECONCILIATION
    // =========================================================================
    
    /**
     * Import bank statement
     */
    public static function import_statement($data, $transactions, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_bank_statements', [
            'tenant_id' => $t,
            'bank_account_id' => $data['bank_account_id'] ?? null,
            'bank_name' => sanitize_text_field($data['bank_name'] ?? ''),
            'account_number' => $data['account_number'] ?? null,
            'statement_date' => $data['statement_date'],
            'period_start' => $data['period_start'] ?? null,
            'period_end' => $data['period_end'] ?? null,
            'opening_balance' => floatval($data['opening_balance'] ?? 0),
            'closing_balance' => floatval($data['closing_balance'] ?? 0),
            'import_source' => $data['import_source'] ?? 'manual',
            'file_name' => $data['file_name'] ?? null,
            'status' => 'pending',
            'transaction_count' => count($transactions),
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $statement_id = $wpdb->insert_id;
        
        // Import transactions
        foreach ($transactions as $txn) {
            $wpdb->insert($wpdb->prefix . 'sf_bank_transactions', [
                'tenant_id' => $t,
                'statement_id' => $statement_id,
                'transaction_date' => $txn['date'],
                'value_date' => $txn['value_date'] ?? $txn['date'],
                'reference' => $txn['reference'] ?? null,
                'description' => sanitize_text_field($txn['description'] ?? ''),
                'debit' => floatval($txn['debit'] ?? 0),
                'credit' => floatval($txn['credit'] ?? 0),
                'balance' => $txn['balance'] ?? null,
                'match_status' => 'unmatched',
                'created_at' => current_time('mysql'),
            ]);
        }
        
        return [
            'statement_id' => $statement_id,
            'transaction_count' => count($transactions),
        ];
    }
    
    /**
     * Auto-match bank transactions
     */
    public static function auto_match_transactions($statement_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_transactions 
             WHERE statement_id = %d AND match_status = 'unmatched'",
            $statement_id
        ));
        
        $matched = 0;
        
        foreach ($transactions as $txn) {
            $amount = $txn->credit > 0 ? $txn->credit : $txn->debit;
            $is_credit = $txn->credit > 0;
            
            // Try to match by reference first
            if ($txn->reference) {
                // Match against payments
                $payment = $wpdb->get_row($wpdb->prepare(
                    "SELECT id, order_id FROM {$wpdb->prefix}sf_payments 
                     WHERE tenant_id = %d AND (reference = %s OR transaction_id = %s)
                     AND amount = %f",
                    $t, $txn->reference, $txn->reference, $amount
                ));
                
                if ($payment) {
                    self::mark_transaction_matched($txn->id, 'payment', $payment->id, $txn->reference, 100, $t);
                    $matched++;
                    continue;
                }
            }
            
            // Try to match by amount and date (within 3 days)
            if ($is_credit) {
                $payments = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, order_id, reference FROM {$wpdb->prefix}sf_payments 
                     WHERE tenant_id = %d AND amount = %f 
                     AND payment_date BETWEEN DATE_SUB(%s, INTERVAL 3 DAY) AND DATE_ADD(%s, INTERVAL 3 DAY)
                     AND id NOT IN (SELECT payment_id FROM {$wpdb->prefix}sf_bank_transactions WHERE payment_id IS NOT NULL)",
                    $t, $amount, $txn->transaction_date, $txn->transaction_date
                ));
                
                if (count($payments) == 1) {
                    self::mark_transaction_matched($txn->id, 'payment', $payments[0]->id, $payments[0]->reference, 85, $t);
                    $matched++;
                }
            }
        }
        
        // Update statement counts
        self::update_statement_counts($statement_id, $t);
        
        return [
            'statement_id' => $statement_id,
            'processed' => count($transactions),
            'matched' => $matched,
        ];
    }
    
    /**
     * Mark transaction as matched
     */
    private static function mark_transaction_matched($txn_id, $type, $matched_id, $ref, $confidence, $tenant_id) {
        global $wpdb;
        
        $wpdb->update($wpdb->prefix . 'sf_bank_transactions', [
            'match_status' => 'matched',
            'matched_type' => $type,
            'matched_id' => $matched_id,
            'matched_ref' => $ref,
            'match_confidence' => $confidence,
            'payment_id' => $type === 'payment' ? $matched_id : null,
            'matched_at' => current_time('mysql'),
        ], ['id' => $txn_id]);
    }
    
    /**
     * Manually match transaction
     */
    public static function manual_match($txn_id, $match_type, $match_id, $notes = '', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->update($wpdb->prefix . 'sf_bank_transactions', [
            'match_status' => 'manual',
            'matched_type' => $match_type,
            'matched_id' => $match_id,
            'manually_matched' => 1,
            'matched_by' => get_current_user_id(),
            'matched_at' => current_time('mysql'),
            'match_notes' => sanitize_text_field($notes),
        ], ['id' => $txn_id, 'tenant_id' => $t]);
        
        // Update statement counts
        $stmt_id = $wpdb->get_var($wpdb->prepare(
            "SELECT statement_id FROM {$wpdb->prefix}sf_bank_transactions WHERE id = %d",
            $txn_id
        ));
        self::update_statement_counts($stmt_id, $t);
        
        return ['transaction_id' => $txn_id, 'status' => 'matched'];
    }
    
    /**
     * Exclude transaction from reconciliation
     */
    public static function exclude_transaction($txn_id, $reason, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->update($wpdb->prefix . 'sf_bank_transactions', [
            'match_status' => 'excluded',
            'is_excluded' => 1,
            'exclusion_reason' => sanitize_text_field($reason),
        ], ['id' => $txn_id, 'tenant_id' => $t]);
        
        return ['transaction_id' => $txn_id, 'status' => 'excluded'];
    }
    
    /**
     * Update statement match counts
     */
    private static function update_statement_counts($statement_id, $tenant_id) {
        global $wpdb;
        
        $counts = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN match_status IN ('matched', 'manual') THEN 1 ELSE 0 END) as matched,
                SUM(CASE WHEN match_status = 'unmatched' THEN 1 ELSE 0 END) as unmatched
             FROM {$wpdb->prefix}sf_bank_transactions WHERE statement_id = %d",
            $statement_id
        ));
        
        $status = 'pending';
        if ($counts->unmatched == 0) {
            $status = 'reconciled';
        } elseif ($counts->matched > 0) {
            $status = 'in_progress';
        }
        
        $wpdb->update($wpdb->prefix . 'sf_bank_statements', [
            'matched_count' => $counts->matched,
            'unmatched_count' => $counts->unmatched,
            'status' => $status,
            'updated_at' => current_time('mysql'),
        ], ['id' => $statement_id]);
    }
    
    /**
     * Get reconciliation summary
     */
    public static function get_reconciliation_summary($statement_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $statement = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_statements WHERE id = %d AND tenant_id = %d",
            $statement_id, $t
        ));
        
        if (!$statement) {
            return new WP_Error('not_found', __('Statement not found', 'systemforce-erp'));
        }
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_transactions WHERE statement_id = %d ORDER BY transaction_date",
            $statement_id
        ));
        
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(debit) as total_debits,
                SUM(credit) as total_credits
             FROM {$wpdb->prefix}sf_bank_transactions WHERE statement_id = %d AND is_excluded = 0",
            $statement_id
        ));
        
        return [
            'statement' => $statement,
            'transactions' => $transactions,
            'totals' => [
                'debits' => floatval($totals->total_debits),
                'credits' => floatval($totals->total_credits),
                'net_movement' => floatval($totals->total_credits) - floatval($totals->total_debits),
            ],
            'match_summary' => [
                'total' => $statement->transaction_count,
                'matched' => $statement->matched_count,
                'unmatched' => $statement->unmatched_count,
                'match_rate' => $statement->transaction_count > 0 
                    ? round(($statement->matched_count / $statement->transaction_count) * 100, 2) 
                    : 0,
            ],
        ];
    }
    
    // =========================================================================
    // VARIANCE ALERTS
    // =========================================================================
    
    /**
     * Create variance rule
     */
    public static function create_variance_rule($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_variance_rules', [
            'tenant_id' => $t,
            'rule_name' => sanitize_text_field($data['rule_name']),
            'metric_type' => $data['metric_type'],
            'custom_metric' => $data['custom_metric'] ?? null,
            'comparison_type' => $data['comparison_type'] ?? 'budget',
            'comparison_value' => $data['comparison_value'] ?? null,
            'variance_type' => $data['variance_type'] ?? 'percentage',
            'warning_threshold' => floatval($data['warning_threshold'] ?? 10),
            'critical_threshold' => floatval($data['critical_threshold'] ?? 25),
            'alert_on' => $data['alert_on'] ?? 'both',
            'check_frequency' => $data['check_frequency'] ?? 'daily',
            'notify_email' => $data['notify_email'] ?? 1,
            'notify_dashboard' => $data['notify_dashboard'] ?? 1,
            'notification_emails' => $data['notification_emails'] ?? null,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
        
        return ['rule_id' => $wpdb->insert_id];
    }
    
    /**
     * Check all variance rules
     */
    public static function check_variance_rules($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $rules = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_variance_rules WHERE tenant_id = %d AND is_active = 1",
            $t
        ));
        
        $alerts_created = 0;
        
        foreach ($rules as $rule) {
            $result = self::check_single_rule($rule, $t);
            
            if ($result && $result['has_variance']) {
                self::create_variance_alert($rule, $result, $t);
                $alerts_created++;
            }
            
            // Update last checked
            $wpdb->update($wpdb->prefix . 'sf_variance_rules', [
                'last_checked' => current_time('mysql'),
            ], ['id' => $rule->id]);
        }
        
        return ['rules_checked' => count($rules), 'alerts_created' => $alerts_created];
    }
    
    /**
     * Check a single variance rule
     */
    private static function check_single_rule($rule, $tenant_id) {
        $actual = self::get_metric_value($rule->metric_type, $tenant_id);
        
        if ($actual === null) {
            return null;
        }
        
        // Get expected value
        $expected = self::get_expected_value($rule, $tenant_id);
        
        if ($expected === null || $expected == 0) {
            return null;
        }
        
        // Calculate variance
        $variance_amount = $actual - $expected;
        $variance_pct = ($variance_amount / abs($expected)) * 100;
        
        // Determine if alert is needed
        $abs_variance = $rule->variance_type === 'percentage' ? abs($variance_pct) : abs($variance_amount);
        $threshold_value = $rule->variance_type === 'percentage' ? abs($variance_pct) : abs($variance_amount);
        
        // Check direction
        $alert_needed = false;
        if ($rule->alert_on === 'both') {
            $alert_needed = $threshold_value >= $rule->warning_threshold;
        } elseif ($rule->alert_on === 'over' && $variance_amount > 0) {
            $alert_needed = $threshold_value >= $rule->warning_threshold;
        } elseif ($rule->alert_on === 'under' && $variance_amount < 0) {
            $alert_needed = $threshold_value >= $rule->warning_threshold;
        }
        
        if (!$alert_needed) {
            return ['has_variance' => false];
        }
        
        // Determine level
        $level = 'warning';
        if ($threshold_value >= $rule->critical_threshold) {
            $level = 'critical';
        }
        
        return [
            'has_variance' => true,
            'expected' => $expected,
            'actual' => $actual,
            'variance_amount' => $variance_amount,
            'variance_pct' => $variance_pct,
            'level' => $level,
        ];
    }
    
    /**
     * Get current metric value
     */
    private static function get_metric_value($metric_type, $tenant_id) {
        global $wpdb;
        
        $year = intval(date('Y'));
        $month = intval(date('m'));
        
        switch ($metric_type) {
            case 'revenue':
                return floatval($wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_invoices 
                     WHERE tenant_id = %d AND YEAR(invoice_date) = %d AND MONTH(invoice_date) = %d",
                    $tenant_id, $year, $month
                )));
                
            case 'cash_balance':
                // Get from ledger or bank accounts
                return floatval($wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END), 0) 
                     FROM {$wpdb->prefix}sf_ledger_entries le
                     JOIN {$wpdb->prefix}sf_ledger_accounts la ON le.account_id = la.id
                     WHERE la.tenant_id = %d AND la.account_code LIKE '1___'",
                    $tenant_id
                )));
                
            case 'inventory_value':
                return floatval($wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_value), 0) FROM {$wpdb->prefix}sf_inventory_items 
                     WHERE tenant_id = %d AND is_active = 1",
                    $tenant_id
                )));
                
            case 'return_rate':
                $orders = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
                     WHERE tenant_id = %d AND YEAR(created_at) = %d AND MONTH(created_at) = %d",
                    $tenant_id, $year, $month
                ));
                $returns = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
                     WHERE tenant_id = %d AND status = 'returned' 
                     AND YEAR(created_at) = %d AND MONTH(created_at) = %d",
                    $tenant_id, $year, $month
                ));
                return $orders > 0 ? ($returns / $orders) * 100 : 0;
                
            default:
                return null;
        }
    }
    
    /**
     * Get expected value for comparison
     */
    private static function get_expected_value($rule, $tenant_id) {
        if ($rule->comparison_type === 'threshold' || $rule->comparison_type === 'target') {
            return floatval($rule->comparison_value);
        }
        
        if ($rule->comparison_type === 'budget') {
            // Would integrate with budget module
            return floatval($rule->comparison_value);
        }
        
        // For previous period or same period last year, would need historical data
        return floatval($rule->comparison_value);
    }
    
    /**
     * Create variance alert
     */
    private static function create_variance_alert($rule, $result, $tenant_id) {
        global $wpdb;
        
        $message = sprintf(
            "%s variance detected: Expected %s, Actual %s (%.2f%% %s)",
            $rule->rule_name,
            number_format($result['expected'], 2),
            number_format($result['actual'], 2),
            abs($result['variance_pct']),
            $result['variance_amount'] > 0 ? 'over' : 'under'
        );
        
        $wpdb->insert($wpdb->prefix . 'sf_variance_alerts', [
            'tenant_id' => $tenant_id,
            'rule_id' => $rule->id,
            'alert_date' => date('Y-m-d'),
            'alert_level' => $result['level'],
            'expected_value' => $result['expected'],
            'actual_value' => $result['actual'],
            'variance_amount' => $result['variance_amount'],
            'variance_percentage' => $result['variance_pct'],
            'metric_type' => $rule->metric_type,
            'period_description' => date('F Y'),
            'alert_message' => $message,
            'status' => 'new',
            'created_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id;
    }
    
    /**
     * Get active alerts
     */
    public static function get_alerts($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE a.tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['status'])) {
            $where .= " AND a.status = %s";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['level'])) {
            $where .= " AND a.alert_level = %s";
            $params[] = $filters['level'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, r.rule_name 
             FROM {$wpdb->prefix}sf_variance_alerts a
             JOIN {$wpdb->prefix}sf_variance_rules r ON a.rule_id = r.id
             $where ORDER BY a.created_at DESC",
            $params
        ));
    }
    
    /**
     * Acknowledge alert
     */
    public static function acknowledge_alert($alert_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->update($wpdb->prefix . 'sf_variance_alerts', [
            'status' => 'acknowledged',
            'acknowledged_by' => get_current_user_id(),
            'acknowledged_at' => current_time('mysql'),
        ], ['id' => $alert_id, 'tenant_id' => $t]);
        
        return ['alert_id' => $alert_id, 'status' => 'acknowledged'];
    }
    
    /**
     * Resolve alert
     */
    public static function resolve_alert($alert_id, $notes, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->update($wpdb->prefix . 'sf_variance_alerts', [
            'status' => 'resolved',
            'resolution_notes' => sanitize_textarea_field($notes),
        ], ['id' => $alert_id, 'tenant_id' => $t]);
        
        return ['alert_id' => $alert_id, 'status' => 'resolved'];
    }
    
    // =========================================================================
    // VIOLATION LOGGING
    // =========================================================================
    
    /**
     * Log control violation
     */
    private static function log_violation($type, $txn_type, $date, $tenant_id, $details = []) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_control_violations', [
            'tenant_id' => $tenant_id,
            'violation_type' => $type,
            'violation_date' => current_time('mysql'),
            'attempted_action' => "Create {$txn_type}",
            'transaction_type' => $txn_type,
            'attempted_date' => $date,
            'details' => json_encode($details),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'user_id' => get_current_user_id(),
            'was_blocked' => 1,
            'created_at' => current_time('mysql'),
        ]);
    }
    
    /**
     * Get violations
     */
    public static function get_violations($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['type'])) {
            $where .= " AND violation_type = %s";
            $params[] = $filters['type'];
        }
        
        if (!empty($filters['from_date'])) {
            $where .= " AND DATE(violation_date) >= %s";
            $params[] = $filters['from_date'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT v.*, u.display_name as user_name
             FROM {$wpdb->prefix}sf_control_violations v
             LEFT JOIN {$wpdb->users} u ON v.user_id = u.ID
             $where ORDER BY v.violation_date DESC LIMIT 500",
            $params
        ));
    }
    
    // =========================================================================
    // DASHBOARD
    // =========================================================================
    
    /**
     * Get financial controls dashboard
     */
    public static function get_dashboard($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Date controls
        $controls = self::get_date_controls($t);
        
        // Locked periods count
        $locked_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_locked_periods WHERE tenant_id = %d AND is_locked = 1",
            $t
        ));
        
        // Pending backdate requests
        $pending_requests = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_backdate_requests 
             WHERE tenant_id = %d AND status = 'pending'",
            $t
        ));
        
        // Active alerts
        $alerts = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) as new_alerts,
                SUM(CASE WHEN alert_level = 'critical' AND status = 'new' THEN 1 ELSE 0 END) as critical
             FROM {$wpdb->prefix}sf_variance_alerts WHERE tenant_id = %d",
            $t
        ));
        
        // Recent violations
        $violations_7d = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_control_violations 
             WHERE tenant_id = %d AND violation_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $t
        ));
        
        // Pending reconciliations
        $unreconciled = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_bank_statements 
             WHERE tenant_id = %d AND status IN ('pending', 'in_progress')",
            $t
        ));
        
        return [
            'date_controls' => [
                'backdating_blocked' => $controls ? (bool)$controls->prevent_backdating : false,
                'future_dating_blocked' => $controls ? (bool)$controls->prevent_future_dating : false,
                'approval_workflow' => $controls ? (bool)$controls->allow_backdate_with_approval : false,
            ],
            'locked_periods' => $locked_count,
            'pending_backdate_requests' => $pending_requests,
            'alerts' => [
                'total' => intval($alerts->total),
                'new' => intval($alerts->new_alerts),
                'critical' => intval($alerts->critical),
            ],
            'violations_last_7_days' => intval($violations_7d),
            'unreconciled_statements' => intval($unreconciled),
        ];
    }
}
