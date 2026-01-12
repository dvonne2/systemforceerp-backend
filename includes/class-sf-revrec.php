<?php
/**
 * SystemForce ERP - Revenue Recognition Engine
 * 
 * Handles:
 * - Payment confirmation (bank-verified)
 * - Revenue recognition (distinct from paid)
 * - Deferred revenue tracking
 * - Revenue lifecycle management
 */

if (!defined('ABSPATH')) exit;

class SF_RevRec {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'RR') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // ORDER REVENUE STATUS
    // =========================================================================
    
    /**
     * Initialize or get order revenue status
     */
    public static function get_order_status($order_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $status = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_order_revenue_status 
             WHERE tenant_id = %d AND order_id = %d",
            $t, $order_id
        ));
        
        return $status;
    }
    
    /**
     * Initialize order revenue tracking
     */
    public static function initialize_order($order_id, $order_total, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Check if already exists
        $existing = self::get_order_status($order_id, $t);
        if ($existing) {
            return $existing;
        }
        
        // Get applicable rule for return window
        $rule = self::get_applicable_rule($order_id, $t);
        $return_window_days = $rule ? intval($rule->return_window_days) : 7;
        
        $wpdb->insert($wpdb->prefix . 'sf_order_revenue_status', [
            'tenant_id' => $t,
            'order_id' => $order_id,
            'order_total' => floatval($order_total),
            'current_stage' => 'order_placed',
            'created_at' => current_time('mysql'),
        ]);
        
        return self::get_order_status($order_id, $t);
    }
    
    /**
     * Update order stage
     */
    public static function update_order_stage($order_id, $stage, $data = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $update = ['current_stage' => $stage, 'updated_at' => current_time('mysql')];
        
        switch ($stage) {
            case 'order_delivered':
                $update['is_delivered'] = 1;
                $update['delivered_at'] = $data['delivered_at'] ?? current_time('mysql');
                
                // Set return window expiry
                $rule = self::get_applicable_rule($order_id, $t);
                $return_days = $rule ? intval($rule->return_window_days) : 7;
                $update['return_window_expires_at'] = date('Y-m-d H:i:s', strtotime("+{$return_days} days"));
                break;
                
            case 'payment_received':
                $update['is_paid'] = 1;
                $update['paid_at'] = $data['paid_at'] ?? current_time('mysql');
                $update['payment_amount'] = floatval($data['payment_amount'] ?? 0);
                break;
                
            case 'payment_confirmed':
                $update['is_payment_confirmed'] = 1;
                $update['payment_confirmed_at'] = current_time('mysql');
                $update['confirmation_id'] = $data['confirmation_id'] ?? null;
                $update['confirmed_amount'] = floatval($data['confirmed_amount'] ?? 0);
                break;
                
            case 'revenue_recognized':
                $update['is_revenue_recognized'] = 1;
                $update['revenue_recognized_at'] = current_time('mysql');
                $update['recognition_id'] = $data['recognition_id'] ?? null;
                $update['recognized_amount'] = floatval($data['recognized_amount'] ?? 0);
                break;
                
            case 'returned':
                $update['has_return'] = 1;
                break;
                
            case 'disputed':
                $update['has_dispute'] = 1;
                break;
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_order_revenue_status',
            $update,
            ['tenant_id' => $t, 'order_id' => $order_id]
        );
        
        // Check if should auto-recognize
        if (in_array($stage, ['payment_received', 'payment_confirmed', 'order_delivered'])) {
            self::check_auto_recognition($order_id, $t);
        }
        
        return self::get_order_status($order_id, $t);
    }
    
    // =========================================================================
    // PAYMENT CONFIRMATION (Bank-Verified)
    // =========================================================================
    
    /**
     * Confirm payment (bank-verified)
     */
    public static function confirm_payment($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $payment_id = intval($data['payment_id']);
        $order_id = $data['order_id'] ?? null;
        
        // Get payment details if order_id not provided
        if (!$order_id) {
            $payment = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_payments WHERE id = %d AND tenant_id = %d",
                $payment_id, $t
            ));
            if ($payment) {
                $order_id = $payment->order_id;
            }
        }
        
        $payment_amount = floatval($data['payment_amount']);
        $confirmed_amount = floatval($data['confirmed_amount'] ?? $payment_amount);
        $variance = $confirmed_amount - $payment_amount;
        
        $is_partial = $confirmed_amount < $payment_amount;
        
        $ref = self::generate_ref('PC');
        
        $wpdb->insert($wpdb->prefix . 'sf_payment_confirmations', [
            'tenant_id' => $t,
            'confirmation_ref' => $ref,
            'payment_id' => $payment_id,
            'order_id' => $order_id,
            'confirmation_date' => $data['confirmation_date'] ?? date('Y-m-d'),
            'confirmation_method' => $data['confirmation_method'] ?? 'manual',
            'bank_transaction_id' => $data['bank_transaction_id'] ?? null,
            'bank_statement_id' => $data['bank_statement_id'] ?? null,
            'bank_reference' => $data['bank_reference'] ?? null,
            'payment_amount' => $payment_amount,
            'confirmed_amount' => $confirmed_amount,
            'variance' => $variance,
            'is_partial' => $is_partial ? 1 : 0,
            'remaining_unconfirmed' => $is_partial ? ($payment_amount - $confirmed_amount) : 0,
            'status' => $is_partial ? 'partial' : 'confirmed',
            'evidence_type' => $data['evidence_type'] ?? null,
            'evidence_reference' => $data['evidence_reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'confirmed_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $confirmation_id = $wpdb->insert_id;
        
        // Update order revenue status
        if ($order_id) {
            self::update_order_stage($order_id, 'payment_confirmed', [
                'confirmation_id' => $confirmation_id,
                'confirmed_amount' => $confirmed_amount,
            ], $t);
        }
        
        return [
            'confirmation_id' => $confirmation_id,
            'confirmation_ref' => $ref,
            'payment_id' => $payment_id,
            'order_id' => $order_id,
            'confirmed_amount' => $confirmed_amount,
            'variance' => $variance,
            'is_partial' => $is_partial,
            'status' => $is_partial ? 'partial' : 'confirmed',
        ];
    }
    
    /**
     * Bulk confirm from bank reconciliation
     */
    public static function bulk_confirm_from_bank($statement_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get matched bank transactions that have payment links
        $matched = $wpdb->get_results($wpdb->prepare(
            "SELECT bt.*, bt.payment_id
             FROM {$wpdb->prefix}sf_bank_transactions bt
             WHERE bt.statement_id = %d 
             AND bt.match_status IN ('matched', 'manual')
             AND bt.payment_id IS NOT NULL
             AND bt.payment_id NOT IN (
                 SELECT payment_id FROM {$wpdb->prefix}sf_payment_confirmations 
                 WHERE tenant_id = %d
             )",
            $statement_id, $t
        ));
        
        $confirmed = 0;
        
        foreach ($matched as $txn) {
            self::confirm_payment([
                'payment_id' => $txn->payment_id,
                'payment_amount' => $txn->credit > 0 ? $txn->credit : $txn->debit,
                'confirmed_amount' => $txn->credit > 0 ? $txn->credit : $txn->debit,
                'confirmation_date' => $txn->transaction_date,
                'confirmation_method' => 'bank_match',
                'bank_transaction_id' => $txn->id,
                'bank_statement_id' => $statement_id,
                'bank_reference' => $txn->reference,
            ], $t);
            $confirmed++;
        }
        
        return ['confirmed_count' => $confirmed];
    }
    
    /**
     * Get unconfirmed payments
     */
    public static function get_unconfirmed_payments($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ors.*, o.order_number
             FROM {$wpdb->prefix}sf_order_revenue_status ors
             LEFT JOIN {$wpdb->prefix}sf_orders o ON ors.order_id = o.id
             WHERE ors.tenant_id = %d 
             AND ors.is_paid = 1 
             AND ors.is_payment_confirmed = 0
             ORDER BY ors.paid_at DESC",
            $t
        ));
    }
    
    // =========================================================================
    // REVENUE RECOGNITION
    // =========================================================================
    
    /**
     * Recognize revenue for an order
     */
    public static function recognize_revenue($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $order_id = intval($data['order_id']);
        
        // Get order status
        $status = self::get_order_status($order_id, $t);
        if (!$status) {
            return new WP_Error('not_found', __('Order revenue status not found', 'systemforce-erp'));
        }
        
        if ($status->is_revenue_recognized) {
            return new WP_Error('already_recognized', __('Revenue already recognized for this order', 'systemforce-erp'));
        }
        
        $recognition_date = $data['recognition_date'] ?? date('Y-m-d');
        $year = intval(date('Y', strtotime($recognition_date)));
        $month = intval(date('m', strtotime($recognition_date)));
        
        $gross_amount = floatval($data['gross_amount'] ?? $status->order_total);
        $discount = floatval($data['discount_amount'] ?? 0);
        $return_reserve = floatval($data['return_reserve'] ?? 0);
        $net_revenue = $gross_amount - $discount - $return_reserve;
        
        $ref = self::generate_ref('RR');
        
        $wpdb->insert($wpdb->prefix . 'sf_revenue_recognition', [
            'tenant_id' => $t,
            'recognition_ref' => $ref,
            'order_id' => $order_id,
            'invoice_id' => $data['invoice_id'] ?? null,
            'payment_id' => $data['payment_id'] ?? null,
            'confirmation_id' => $status->confirmation_id,
            'recognition_date' => $recognition_date,
            'recognition_period_year' => $year,
            'recognition_period_month' => $month,
            'recognition_trigger' => $data['trigger'] ?? 'payment_confirmed',
            'gross_amount' => $gross_amount,
            'discount_amount' => $discount,
            'return_reserve' => $return_reserve,
            'net_revenue' => $net_revenue,
            'cogs_amount' => floatval($data['cogs_amount'] ?? 0),
            'gross_profit' => $net_revenue - floatval($data['cogs_amount'] ?? 0),
            'vat_amount' => floatval($data['vat_amount'] ?? 0),
            'wht_amount' => floatval($data['wht_amount'] ?? 0),
            'channel' => $data['channel'] ?? null,
            'product_id' => $data['product_id'] ?? null,
            'product_sku' => $data['product_sku'] ?? null,
            'status' => 'recognized',
            'recognized_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $recognition_id = $wpdb->insert_id;
        
        // Update order status
        self::update_order_stage($order_id, 'revenue_recognized', [
            'recognition_id' => $recognition_id,
            'recognized_amount' => $net_revenue,
        ], $t);
        
        // Resolve any deferred revenue
        $wpdb->update($wpdb->prefix . 'sf_deferred_revenue', [
            'status' => 'fully_recognized',
            'recognized_amount' => $gross_amount,
            'remaining_amount' => 0,
            'resolved_date' => $recognition_date,
            'resolution_type' => 'recognized',
            'updated_at' => current_time('mysql'),
        ], ['tenant_id' => $t, 'order_id' => $order_id, 'status' => 'active']);
        
        // Update monthly summary
        self::update_revenue_summary($year, $month, $data['trigger'] ?? 'payment_confirmed', $net_revenue, $t);
        
        return [
            'recognition_id' => $recognition_id,
            'recognition_ref' => $ref,
            'order_id' => $order_id,
            'recognition_date' => $recognition_date,
            'gross_amount' => $gross_amount,
            'net_revenue' => $net_revenue,
            'trigger' => $data['trigger'] ?? 'payment_confirmed',
        ];
    }
    
    /**
     * Reverse revenue recognition
     */
    public static function reverse_recognition($recognition_id, $reason, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $original = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_revenue_recognition 
             WHERE id = %d AND tenant_id = %d AND status = 'recognized'",
            $recognition_id, $t
        ));
        
        if (!$original) {
            return new WP_Error('not_found', __('Recognition not found or already reversed', 'systemforce-erp'));
        }
        
        // Create reversal entry
        $ref = self::generate_ref('RV');
        
        $wpdb->insert($wpdb->prefix . 'sf_revenue_recognition', [
            'tenant_id' => $t,
            'recognition_ref' => $ref,
            'order_id' => $original->order_id,
            'invoice_id' => $original->invoice_id,
            'payment_id' => $original->payment_id,
            'recognition_date' => date('Y-m-d'),
            'recognition_period_year' => intval(date('Y')),
            'recognition_period_month' => intval(date('m')),
            'recognition_trigger' => 'manual',
            'gross_amount' => -$original->gross_amount,
            'discount_amount' => -$original->discount_amount,
            'return_reserve' => -$original->return_reserve,
            'net_revenue' => -$original->net_revenue,
            'cogs_amount' => -$original->cogs_amount,
            'gross_profit' => -$original->gross_profit,
            'status' => 'reversed',
            'original_recognition_id' => $recognition_id,
            'reversal_reason' => $reason,
            'recognized_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        // Update original
        $wpdb->update($wpdb->prefix . 'sf_revenue_recognition', [
            'status' => 'reversed',
        ], ['id' => $recognition_id]);
        
        // Update order status
        $wpdb->update($wpdb->prefix . 'sf_order_revenue_status', [
            'is_revenue_recognized' => 0,
            'revenue_recognized_at' => null,
            'recognition_id' => null,
            'recognized_amount' => 0,
            'current_stage' => 'payment_confirmed',
            'updated_at' => current_time('mysql'),
        ], ['tenant_id' => $t, 'order_id' => $original->order_id]);
        
        return [
            'reversal_id' => $wpdb->insert_id,
            'original_id' => $recognition_id,
            'amount_reversed' => $original->net_revenue,
            'reason' => $reason,
        ];
    }
    
    /**
     * Check if order should auto-recognize
     */
    private static function check_auto_recognition($order_id, $tenant_id) {
        global $wpdb;
        
        $status = self::get_order_status($order_id, $tenant_id);
        if (!$status || $status->is_revenue_recognized) {
            return;
        }
        
        $rule = self::get_applicable_rule($order_id, $tenant_id);
        if (!$rule || !$rule->auto_recognize) {
            return;
        }
        
        $should_recognize = false;
        $trigger = null;
        
        switch ($rule->recognize_on) {
            case 'order_delivered':
                if ($status->is_delivered) {
                    $should_recognize = true;
                    $trigger = 'delivery_confirmed';
                }
                break;
                
            case 'payment_received':
                if ($status->is_paid) {
                    if (!$rule->require_delivery_confirmation || $status->is_delivered) {
                        $should_recognize = true;
                        $trigger = 'payment_received';
                    }
                }
                break;
                
            case 'payment_confirmed':
                if ($status->is_payment_confirmed) {
                    if (!$rule->require_delivery_confirmation || $status->is_delivered) {
                        $should_recognize = true;
                        $trigger = 'payment_confirmed';
                    }
                }
                break;
                
            case 'return_window_expired':
                if ($status->is_payment_confirmed && $status->is_return_window_expired) {
                    $should_recognize = true;
                    $trigger = 'return_window_expired';
                }
                break;
        }
        
        if ($should_recognize && $trigger) {
            self::recognize_revenue([
                'order_id' => $order_id,
                'gross_amount' => $status->confirmed_amount ?: $status->payment_amount ?: $status->order_total,
                'trigger' => $trigger,
            ], $tenant_id);
        }
    }
    
    /**
     * Get applicable rule for order
     */
    private static function get_applicable_rule($order_id, $tenant_id) {
        global $wpdb;
        
        // For now, get the default active rule
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_revenue_rules 
             WHERE tenant_id = %d AND is_active = 1 
             ORDER BY priority ASC LIMIT 1",
            $tenant_id
        ));
    }
    
    // =========================================================================
    // DEFERRED REVENUE
    // =========================================================================
    
    /**
     * Create deferred revenue entry
     */
    public static function defer_revenue($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_deferred_revenue', [
            'tenant_id' => $t,
            'order_id' => $data['order_id'],
            'payment_id' => $data['payment_id'] ?? null,
            'deferral_date' => $data['deferral_date'] ?? date('Y-m-d'),
            'deferral_reason' => $data['deferral_reason'] ?? 'pending_confirmation',
            'deferred_amount' => floatval($data['amount']),
            'remaining_amount' => floatval($data['amount']),
            'recognition_start_date' => $data['recognition_start_date'] ?? null,
            'recognition_end_date' => $data['recognition_end_date'] ?? null,
            'recognition_frequency' => $data['recognition_frequency'] ?? 'immediate',
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ]);
        
        return ['deferred_id' => $wpdb->insert_id];
    }
    
    /**
     * Get deferred revenue
     */
    public static function get_deferred_revenue($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT dr.*, o.order_number
             FROM {$wpdb->prefix}sf_deferred_revenue dr
             LEFT JOIN {$wpdb->prefix}sf_orders o ON dr.order_id = o.id
             WHERE dr.tenant_id = %d AND dr.status IN ('active', 'partially_recognized')
             ORDER BY dr.deferral_date DESC",
            $t
        ));
    }
    
    /**
     * Get deferred revenue summary
     */
    public static function get_deferred_summary($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_orders,
                SUM(deferred_amount) as total_deferred,
                SUM(recognized_amount) as total_recognized,
                SUM(remaining_amount) as total_remaining
             FROM {$wpdb->prefix}sf_deferred_revenue
             WHERE tenant_id = %d AND status IN ('active', 'partially_recognized')",
            $t
        ));
    }
    
    // =========================================================================
    // REVENUE RULES
    // =========================================================================
    
    /**
     * Get revenue rules
     */
    public static function get_rules($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_revenue_rules WHERE tenant_id = %d ORDER BY priority",
            $t
        ));
    }
    
    /**
     * Create revenue rule
     */
    public static function create_rule($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_revenue_rules', [
            'tenant_id' => $t,
            'rule_name' => sanitize_text_field($data['rule_name']),
            'applies_to' => $data['applies_to'] ?? 'all',
            'applies_to_value' => $data['applies_to_value'] ?? null,
            'recognize_on' => $data['recognize_on'] ?? 'payment_confirmed',
            'return_window_days' => intval($data['return_window_days'] ?? 7),
            'reserve_for_returns' => $data['reserve_for_returns'] ?? 0,
            'return_reserve_percentage' => floatval($data['return_reserve_percentage'] ?? 0),
            'require_payment_confirmation' => $data['require_payment_confirmation'] ?? 1,
            'require_delivery_confirmation' => $data['require_delivery_confirmation'] ?? 1,
            'auto_recognize' => $data['auto_recognize'] ?? 1,
            'priority' => intval($data['priority'] ?? 100),
            'is_active' => $data['is_active'] ?? 1,
            'created_at' => current_time('mysql'),
        ]);
        
        return ['rule_id' => $wpdb->insert_id];
    }
    
    // =========================================================================
    // SUMMARY & REPORTS
    // =========================================================================
    
    /**
     * Update revenue summary
     */
    private static function update_revenue_summary($year, $month, $trigger, $amount, $tenant_id) {
        global $wpdb;
        
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_revenue_summary 
             WHERE tenant_id = %d AND period_year = %d AND period_month = %d",
            $tenant_id, $year, $month
        ));
        
        $trigger_field = "recognized_on_" . str_replace('_confirmed', '', str_replace('_expired', '_expiry', $trigger));
        
        if ($existing) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_revenue_summary 
                 SET net_revenue = net_revenue + %f,
                     orders_recognized = orders_recognized + 1,
                     {$trigger_field} = {$trigger_field} + %f,
                     updated_at = NOW()
                 WHERE id = %d",
                $amount, $amount, $existing->id
            ));
        } else {
            $wpdb->insert($wpdb->prefix . 'sf_revenue_summary', [
                'tenant_id' => $tenant_id,
                'period_year' => $year,
                'period_month' => $month,
                'net_revenue' => $amount,
                'orders_recognized' => 1,
                $trigger_field => $amount,
                'created_at' => current_time('mysql'),
            ]);
        }
    }
    
    /**
     * Get revenue recognition report
     */
    public static function get_recognition_report($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE rr.tenant_id = %d AND rr.status = 'recognized'";
        $params = [$t];
        
        if (!empty($filters['year'])) {
            $where .= " AND rr.recognition_period_year = %d";
            $params[] = intval($filters['year']);
        }
        
        if (!empty($filters['month'])) {
            $where .= " AND rr.recognition_period_month = %d";
            $params[] = intval($filters['month']);
        }
        
        if (!empty($filters['from_date'])) {
            $where .= " AND rr.recognition_date >= %s";
            $params[] = $filters['from_date'];
        }
        
        if (!empty($filters['to_date'])) {
            $where .= " AND rr.recognition_date <= %s";
            $params[] = $filters['to_date'];
        }
        
        $recognitions = $wpdb->get_results($wpdb->prepare(
            "SELECT rr.*, o.order_number
             FROM {$wpdb->prefix}sf_revenue_recognition rr
             LEFT JOIN {$wpdb->prefix}sf_orders o ON rr.order_id = o.id
             $where ORDER BY rr.recognition_date DESC",
            $params
        ));
        
        // Totals
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as count,
                SUM(gross_amount) as gross_revenue,
                SUM(discount_amount) as discounts,
                SUM(return_reserve) as return_reserves,
                SUM(net_revenue) as net_revenue,
                SUM(cogs_amount) as cogs,
                SUM(gross_profit) as gross_profit
             FROM {$wpdb->prefix}sf_revenue_recognition rr
             $where",
            $params
        ));
        
        return [
            'records' => $recognitions,
            'totals' => $totals,
        ];
    }
    
    /**
     * Get revenue lifecycle summary
     */
    public static function get_lifecycle_summary($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_orders,
                SUM(CASE WHEN current_stage = 'order_placed' THEN 1 ELSE 0 END) as orders_placed,
                SUM(CASE WHEN current_stage = 'order_confirmed' THEN 1 ELSE 0 END) as orders_confirmed,
                SUM(CASE WHEN current_stage = 'order_shipped' THEN 1 ELSE 0 END) as orders_shipped,
                SUM(CASE WHEN current_stage = 'order_delivered' THEN 1 ELSE 0 END) as orders_delivered,
                SUM(CASE WHEN current_stage = 'payment_received' THEN 1 ELSE 0 END) as payments_received,
                SUM(CASE WHEN current_stage = 'payment_confirmed' THEN 1 ELSE 0 END) as payments_confirmed,
                SUM(CASE WHEN current_stage = 'revenue_recognized' THEN 1 ELSE 0 END) as revenue_recognized,
                
                SUM(CASE WHEN is_paid = 1 AND is_payment_confirmed = 0 THEN order_total ELSE 0 END) as unconfirmed_value,
                SUM(CASE WHEN is_payment_confirmed = 1 AND is_revenue_recognized = 0 THEN order_total ELSE 0 END) as confirmed_unrecognized_value,
                SUM(CASE WHEN is_revenue_recognized = 1 THEN recognized_amount ELSE 0 END) as recognized_value
             FROM {$wpdb->prefix}sf_order_revenue_status
             WHERE tenant_id = %d",
            $t
        ));
        
        return $summary;
    }
    
    // =========================================================================
    // PROCESS EXPIRED RETURN WINDOWS
    // =========================================================================
    
    /**
     * Process orders with expired return windows
     */
    public static function process_expired_return_windows($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Find orders with expired return windows not yet recognized
        $expired = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_order_revenue_status
             WHERE tenant_id = %d 
             AND is_payment_confirmed = 1
             AND is_revenue_recognized = 0
             AND return_window_expires_at IS NOT NULL
             AND return_window_expires_at <= NOW()
             AND is_return_window_expired = 0",
            $t
        ));
        
        $processed = 0;
        
        foreach ($expired as $order) {
            // Mark return window as expired
            $wpdb->update($wpdb->prefix . 'sf_order_revenue_status', [
                'is_return_window_expired' => 1,
                'updated_at' => current_time('mysql'),
            ], ['id' => $order->id]);
            
            // Check if should auto-recognize
            self::check_auto_recognition($order->order_id, $t);
            $processed++;
        }
        
        return ['processed' => $processed];
    }
    
    // =========================================================================
    // DASHBOARD
    // =========================================================================
    
    /**
     * Get revenue recognition dashboard
     */
    public static function get_dashboard($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Lifecycle summary
        $lifecycle = self::get_lifecycle_summary($t);
        
        // Deferred revenue
        $deferred = self::get_deferred_summary($t);
        
        // Current month recognition
        $year = intval(date('Y'));
        $month = intval(date('m'));
        
        $monthly = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_revenue_summary
             WHERE tenant_id = %d AND period_year = %d AND period_month = %d",
            $t, $year, $month
        ));
        
        // Pending actions
        $pending = [
            'unconfirmed_payments' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_order_revenue_status
                 WHERE tenant_id = %d AND is_paid = 1 AND is_payment_confirmed = 0",
                $t
            )),
            'confirmed_unrecognized' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_order_revenue_status
                 WHERE tenant_id = %d AND is_payment_confirmed = 1 AND is_revenue_recognized = 0",
                $t
            )),
            'expiring_return_windows' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_order_revenue_status
                 WHERE tenant_id = %d AND is_payment_confirmed = 1 AND is_revenue_recognized = 0
                 AND return_window_expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 3 DAY)",
                $t
            )),
        ];
        
        return [
            'lifecycle' => $lifecycle,
            'deferred_revenue' => $deferred,
            'current_month' => $monthly,
            'pending_actions' => $pending,
        ];
    }
}
