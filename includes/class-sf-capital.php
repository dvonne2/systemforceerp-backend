<?php
/**
 * SystemForce ERP - Capital & Loans Engine
 * 
 * Handles:
 * - Capital injection tracking
 * - Loan engine (received & given)
 * - Repayment schedules (amortization)
 * - Principal vs interest split
 */

if (!defined('ABSPATH')) exit;

class SF_Capital {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'CAP') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // CAPITAL ACCOUNTS
    // =========================================================================
    
    /**
     * Create capital account for owner/investor
     */
    public static function create_account($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $ref = self::generate_ref('OWNER');
        
        $wpdb->insert($wpdb->prefix . 'sf_capital_accounts', [
            'tenant_id' => $t,
            'account_ref' => $ref,
            'owner_type' => $data['owner_type'] ?? 'individual',
            'owner_name' => sanitize_text_field($data['owner_name']),
            'owner_email' => sanitize_email($data['owner_email'] ?? ''),
            'owner_phone' => sanitize_text_field($data['owner_phone'] ?? ''),
            'owner_address' => sanitize_textarea_field($data['owner_address'] ?? ''),
            'ownership_percentage' => floatval($data['ownership_percentage'] ?? 0),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'created_at' => current_time('mysql'),
        ]);
        
        return [
            'account_id' => $wpdb->insert_id,
            'account_ref' => $ref,
        ];
    }
    
    /**
     * Get capital accounts
     */
    public static function get_accounts($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_capital_accounts 
             WHERE tenant_id = %d AND is_active = 1
             ORDER BY owner_name",
            $t
        ));
    }
    
    /**
     * Get account by ID
     */
    public static function get_account($id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_capital_accounts 
             WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
    }
    
    // =========================================================================
    // CAPITAL INJECTIONS & WITHDRAWALS
    // =========================================================================
    
    /**
     * Record capital injection
     */
    public static function inject_capital($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $account_id = intval($data['capital_account_id']);
        $amount = floatval($data['amount']);
        
        // Get current balance
        $account = self::get_account($account_id, $t);
        if (!$account) {
            return new WP_Error('invalid_account', __('Capital account not found', 'systemforce-erp'));
        }
        
        $balance_before = floatval($account->current_balance);
        $balance_after = $balance_before + $amount;
        
        $ref = self::generate_ref('INJ');
        
        $wpdb->insert($wpdb->prefix . 'sf_capital_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $data['transaction_date'] ?? date('Y-m-d'),
            'capital_account_id' => $account_id,
            'transaction_type' => 'injection',
            'amount' => $amount,
            'description' => sanitize_text_field($data['description'] ?? 'Capital injection'),
            'payment_method' => $data['payment_method'] ?? null,
            'bank_reference' => $data['bank_reference'] ?? null,
            'injection_type' => $data['injection_type'] ?? 'cash',
            'asset_description' => $data['asset_description'] ?? null,
            'balance_before' => $balance_before,
            'balance_after' => $balance_after,
            'status' => 'confirmed',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $transaction_id = $wpdb->insert_id;
        
        // Update account balance
        $wpdb->update($wpdb->prefix . 'sf_capital_accounts', [
            'total_contributed' => $account->total_contributed + $amount,
            'current_balance' => $balance_after,
            'updated_at' => current_time('mysql'),
        ], ['id' => $account_id]);
        
        // Create journal entry if ledger exists
        if (class_exists('SF_Ledger')) {
            $journal_id = SF_Ledger::create_journal_entry([
                'entry_date' => $data['transaction_date'] ?? date('Y-m-d'),
                'description' => "Capital injection from {$account->owner_name}",
                'reference' => $ref,
                'lines' => [
                    ['account_code' => '1110', 'debit' => $amount, 'credit' => 0], // Cash
                    ['account_code' => '3100', 'debit' => 0, 'credit' => $amount], // Owner's Capital
                ],
            ], $t);
            
            if (!is_wp_error($journal_id)) {
                $wpdb->update($wpdb->prefix . 'sf_capital_transactions', 
                    ['journal_entry_id' => $journal_id], 
                    ['id' => $transaction_id]
                );
            }
        }
        
        return [
            'transaction_id' => $transaction_id,
            'transaction_ref' => $ref,
            'amount' => $amount,
            'balance_after' => $balance_after,
        ];
    }
    
    /**
     * Record capital withdrawal (drawings)
     */
    public static function withdraw_capital($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $account_id = intval($data['capital_account_id']);
        $amount = floatval($data['amount']);
        
        $account = self::get_account($account_id, $t);
        if (!$account) {
            return new WP_Error('invalid_account', __('Capital account not found', 'systemforce-erp'));
        }
        
        $balance_before = floatval($account->current_balance);
        $balance_after = $balance_before - $amount;
        
        $ref = self::generate_ref('WDR');
        
        $wpdb->insert($wpdb->prefix . 'sf_capital_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $data['transaction_date'] ?? date('Y-m-d'),
            'capital_account_id' => $account_id,
            'transaction_type' => 'withdrawal',
            'amount' => -$amount,
            'description' => sanitize_text_field($data['description'] ?? 'Capital withdrawal'),
            'payment_method' => $data['payment_method'] ?? null,
            'bank_reference' => $data['bank_reference'] ?? null,
            'balance_before' => $balance_before,
            'balance_after' => $balance_after,
            'status' => 'confirmed',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $transaction_id = $wpdb->insert_id;
        
        // Update account balance
        $wpdb->update($wpdb->prefix . 'sf_capital_accounts', [
            'total_withdrawn' => $account->total_withdrawn + $amount,
            'current_balance' => $balance_after,
            'updated_at' => current_time('mysql'),
        ], ['id' => $account_id]);
        
        // Create journal entry
        if (class_exists('SF_Ledger')) {
            SF_Ledger::create_journal_entry([
                'entry_date' => $data['transaction_date'] ?? date('Y-m-d'),
                'description' => "Capital withdrawal by {$account->owner_name}",
                'reference' => $ref,
                'lines' => [
                    ['account_code' => '3400', 'debit' => $amount, 'credit' => 0], // Drawings
                    ['account_code' => '1110', 'debit' => 0, 'credit' => $amount], // Cash
                ],
            ], $t);
        }
        
        return [
            'transaction_id' => $transaction_id,
            'transaction_ref' => $ref,
            'amount' => $amount,
            'balance_after' => $balance_after,
        ];
    }
    
    /**
     * Get capital transactions
     */
    public static function get_capital_transactions($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE ct.tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['account_id'])) {
            $where .= " AND ct.capital_account_id = %d";
            $params[] = intval($filters['account_id']);
        }
        
        if (!empty($filters['type'])) {
            $where .= " AND ct.transaction_type = %s";
            $params[] = $filters['type'];
        }
        
        if (!empty($filters['from_date'])) {
            $where .= " AND ct.transaction_date >= %s";
            $params[] = $filters['from_date'];
        }
        
        if (!empty($filters['to_date'])) {
            $where .= " AND ct.transaction_date <= %s";
            $params[] = $filters['to_date'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ct.*, ca.owner_name 
             FROM {$wpdb->prefix}sf_capital_transactions ct
             JOIN {$wpdb->prefix}sf_capital_accounts ca ON ct.capital_account_id = ca.id
             $where ORDER BY ct.transaction_date DESC, ct.id DESC",
            $params
        ));
    }
    
    /**
     * Get capital summary
     */
    public static function get_capital_summary($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(total_contributed), 0) as total_contributed,
                COALESCE(SUM(total_withdrawn), 0) as total_withdrawn,
                COALESCE(SUM(current_balance), 0) as total_capital,
                COUNT(*) as account_count
             FROM {$wpdb->prefix}sf_capital_accounts
             WHERE tenant_id = %d AND is_active = 1",
            $t
        ));
        
        // YTD injections
        $ytd = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN transaction_type = 'injection' THEN amount ELSE 0 END), 0) as ytd_injections,
                COALESCE(SUM(CASE WHEN transaction_type = 'withdrawal' THEN ABS(amount) ELSE 0 END), 0) as ytd_withdrawals
             FROM {$wpdb->prefix}sf_capital_transactions
             WHERE tenant_id = %d AND YEAR(transaction_date) = YEAR(CURDATE())
             AND status = 'confirmed'",
            $t
        ));
        
        return [
            'total_contributed' => floatval($totals->total_contributed),
            'total_withdrawn' => floatval($totals->total_withdrawn),
            'total_capital' => floatval($totals->total_capital),
            'account_count' => intval($totals->account_count),
            'ytd_injections' => floatval($ytd->ytd_injections),
            'ytd_withdrawals' => floatval($ytd->ytd_withdrawals),
        ];
    }
    
    // =========================================================================
    // LOAN ENGINE
    // =========================================================================
    
    /**
     * Create a new loan
     */
    public static function create_loan($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $ref = self::generate_ref('LOAN');
        
        $principal = floatval($data['principal_amount']);
        $rate = floatval($data['annual_interest_rate'] ?? 0);
        $term = intval($data['term_months']);
        $start_date = $data['start_date'];
        $interest_calc = $data['interest_calculation'] ?? 'reducing_balance';
        $frequency = $data['payment_frequency'] ?? 'monthly';
        
        // Calculate end date
        $end_date = date('Y-m-d', strtotime($start_date . " +$term months"));
        
        // Calculate total interest and payments
        $calc = self::calculate_loan($principal, $rate, $term, $interest_calc, $frequency);
        
        $wpdb->insert($wpdb->prefix . 'sf_loans', [
            'tenant_id' => $t,
            'loan_ref' => $ref,
            'loan_direction' => $data['loan_direction'] ?? 'received',
            'counterparty_type' => $data['counterparty_type'],
            'counterparty_name' => sanitize_text_field($data['counterparty_name']),
            'counterparty_contact' => sanitize_text_field($data['counterparty_contact'] ?? ''),
            'loan_type' => $data['loan_type'] ?? 'term',
            'loan_purpose' => sanitize_text_field($data['loan_purpose'] ?? ''),
            'principal_amount' => $principal,
            'currency' => $data['currency'] ?? 'NGN',
            'interest_type' => $data['interest_type'] ?? 'fixed',
            'annual_interest_rate' => $rate,
            'interest_calculation' => $interest_calc,
            'compounding_frequency' => $data['compounding_frequency'] ?? 'monthly',
            'term_months' => $term,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'first_payment_date' => $data['first_payment_date'] ?? date('Y-m-d', strtotime($start_date . ' +1 month')),
            'payment_frequency' => $frequency,
            'payment_day' => $data['payment_day'] ?? intval(date('d', strtotime($start_date))),
            'total_interest' => $calc['total_interest'],
            'total_payable' => $calc['total_payable'],
            'monthly_payment' => $calc['monthly_payment'],
            'principal_outstanding' => $principal,
            'origination_fee' => floatval($data['origination_fee'] ?? 0),
            'other_fees' => floatval($data['other_fees'] ?? 0),
            'is_secured' => ($data['is_secured'] ?? false) ? 1 : 0,
            'collateral_description' => $data['collateral_description'] ?? null,
            'collateral_value' => $data['collateral_value'] ?? null,
            'status' => 'pending',
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $loan_id = $wpdb->insert_id;
        
        // Auto-create amortization schedule
        if (self::get_setting('auto_create_schedule', $t)) {
            self::generate_schedule($loan_id, $t);
        }
        
        return [
            'loan_id' => $loan_id,
            'loan_ref' => $ref,
            'principal' => $principal,
            'total_interest' => $calc['total_interest'],
            'total_payable' => $calc['total_payable'],
            'monthly_payment' => $calc['monthly_payment'],
        ];
    }
    
    /**
     * Calculate loan details
     */
    public static function calculate_loan($principal, $annual_rate, $term_months, $method = 'reducing_balance', $frequency = 'monthly') {
        $monthly_rate = $annual_rate / 100 / 12;
        $payments_per_year = self::get_payments_per_year($frequency);
        $total_payments = $term_months * $payments_per_year / 12;
        $period_rate = $annual_rate / 100 / $payments_per_year;
        
        if ($annual_rate == 0) {
            // Zero interest loan
            $payment = $principal / $total_payments;
            return [
                'monthly_payment' => round($payment, 2),
                'total_interest' => 0,
                'total_payable' => $principal,
                'method' => $method,
            ];
        }
        
        switch ($method) {
            case 'flat':
                // Flat rate: interest calculated on full principal
                $total_interest = $principal * ($annual_rate / 100) * ($term_months / 12);
                $total_payable = $principal + $total_interest;
                $payment = $total_payable / $total_payments;
                break;
                
            case 'simple':
                // Simple interest
                $total_interest = $principal * ($annual_rate / 100) * ($term_months / 12);
                $total_payable = $principal + $total_interest;
                $payment = $total_payable / $total_payments;
                break;
                
            case 'reducing_balance':
            default:
                // Reducing balance (standard amortization)
                if ($period_rate > 0) {
                    $payment = $principal * ($period_rate * pow(1 + $period_rate, $total_payments)) 
                              / (pow(1 + $period_rate, $total_payments) - 1);
                } else {
                    $payment = $principal / $total_payments;
                }
                $total_payable = $payment * $total_payments;
                $total_interest = $total_payable - $principal;
                break;
        }
        
        return [
            'monthly_payment' => round($payment, 2),
            'total_interest' => round($total_interest, 2),
            'total_payable' => round($total_payable, 2),
            'method' => $method,
        ];
    }
    
    /**
     * Get payments per year based on frequency
     */
    private static function get_payments_per_year($frequency) {
        $map = [
            'weekly' => 52,
            'bi_weekly' => 26,
            'monthly' => 12,
            'quarterly' => 4,
            'annually' => 1,
            'bullet' => 1,
        ];
        return $map[$frequency] ?? 12;
    }
    
    /**
     * Generate amortization schedule
     */
    public static function generate_schedule($loan_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $loan = self::get_loan($loan_id, $t);
        if (!$loan) {
            return new WP_Error('invalid_loan', __('Loan not found', 'systemforce-erp'));
        }
        
        // Clear existing schedule
        $wpdb->delete($wpdb->prefix . 'sf_loan_schedule', [
            'loan_id' => $loan_id,
            'tenant_id' => $t,
        ]);
        
        $principal = floatval($loan->principal_amount);
        $rate = floatval($loan->annual_interest_rate);
        $term = intval($loan->term_months);
        $method = $loan->interest_calculation;
        $frequency = $loan->payment_frequency;
        $start_date = $loan->first_payment_date ?: $loan->start_date;
        
        $payments_per_year = self::get_payments_per_year($frequency);
        $period_rate = $rate / 100 / $payments_per_year;
        $total_payments = $term * $payments_per_year / 12;
        
        // Calculate payment amount
        $calc = self::calculate_loan($principal, $rate, $term, $method, $frequency);
        $payment = $calc['monthly_payment'];
        
        $balance = $principal;
        $schedule = [];
        
        // Determine date increment
        $date_increment = self::get_date_increment($frequency);
        $current_date = $start_date;
        
        for ($i = 1; $i <= $total_payments; $i++) {
            if ($method === 'flat' || $method === 'simple') {
                // Equal principal portions
                $principal_portion = $principal / $total_payments;
                $interest_portion = $calc['total_interest'] / $total_payments;
            } else {
                // Reducing balance - interest on remaining balance
                $interest_portion = $balance * $period_rate;
                $principal_portion = $payment - $interest_portion;
                
                // Last payment adjustment
                if ($i == $total_payments) {
                    $principal_portion = $balance;
                    $payment = $principal_portion + $interest_portion;
                }
            }
            
            $opening = $balance;
            $balance = max(0, $balance - $principal_portion);
            
            $wpdb->insert($wpdb->prefix . 'sf_loan_schedule', [
                'tenant_id' => $t,
                'loan_id' => $loan_id,
                'payment_number' => $i,
                'due_date' => $current_date,
                'scheduled_payment' => round($payment, 2),
                'principal_portion' => round($principal_portion, 2),
                'interest_portion' => round($interest_portion, 2),
                'opening_balance' => round($opening, 2),
                'closing_balance' => round($balance, 2),
                'status' => 'scheduled',
                'created_at' => current_time('mysql'),
            ]);
            
            $schedule[] = [
                'payment_number' => $i,
                'due_date' => $current_date,
                'payment' => round($payment, 2),
                'principal' => round($principal_portion, 2),
                'interest' => round($interest_portion, 2),
                'balance' => round($balance, 2),
            ];
            
            // Next payment date
            $current_date = date('Y-m-d', strtotime($current_date . " $date_increment"));
        }
        
        return $schedule;
    }
    
    /**
     * Get date increment string
     */
    private static function get_date_increment($frequency) {
        $map = [
            'weekly' => '+1 week',
            'bi_weekly' => '+2 weeks',
            'monthly' => '+1 month',
            'quarterly' => '+3 months',
            'annually' => '+1 year',
            'bullet' => '+0 days',
        ];
        return $map[$frequency] ?? '+1 month';
    }
    
    /**
     * Get loan by ID
     */
    public static function get_loan($id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_loans WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
    }
    
    /**
     * Get loans list
     */
    public static function get_loans($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['direction'])) {
            $where .= " AND loan_direction = %s";
            $params[] = $filters['direction'];
        }
        
        if (!empty($filters['status'])) {
            $where .= " AND status = %s";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['counterparty'])) {
            $where .= " AND counterparty_name LIKE %s";
            $params[] = '%' . $wpdb->esc_like($filters['counterparty']) . '%';
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_loans $where ORDER BY start_date DESC",
            $params
        ));
    }
    
    /**
     * Activate loan (disburse)
     */
    public static function activate_loan($loan_id, $disbursement_date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $loan = self::get_loan($loan_id, $t);
        if (!$loan) {
            return new WP_Error('invalid_loan', __('Loan not found', 'systemforce-erp'));
        }
        
        $wpdb->update($wpdb->prefix . 'sf_loans', [
            'status' => 'active',
            'disbursement_date' => $disbursement_date ?: date('Y-m-d'),
            'updated_at' => current_time('mysql'),
        ], ['id' => $loan_id, 'tenant_id' => $t]);
        
        // Create journal entry for loan received
        if ($loan->loan_direction === 'received' && class_exists('SF_Ledger')) {
            SF_Ledger::create_journal_entry([
                'entry_date' => $disbursement_date ?: date('Y-m-d'),
                'description' => "Loan disbursement from {$loan->counterparty_name}",
                'reference' => $loan->loan_ref,
                'lines' => [
                    ['account_code' => '1110', 'debit' => $loan->principal_amount, 'credit' => 0], // Cash
                    ['account_code' => '2700', 'debit' => 0, 'credit' => $loan->principal_amount], // Loan Payable
                ],
            ], $t);
        }
        
        return ['status' => 'active', 'disbursement_date' => $disbursement_date ?: date('Y-m-d')];
    }
    
    /**
     * Get loan schedule
     */
    public static function get_schedule($loan_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_loan_schedule 
             WHERE loan_id = %d AND tenant_id = %d
             ORDER BY payment_number",
            $loan_id, $t
        ));
    }
    
    // =========================================================================
    // LOAN PAYMENTS
    // =========================================================================
    
    /**
     * Record loan payment
     */
    public static function record_payment($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $loan_id = intval($data['loan_id']);
        $loan = self::get_loan($loan_id, $t);
        
        if (!$loan) {
            return new WP_Error('invalid_loan', __('Loan not found', 'systemforce-erp'));
        }
        
        $total_amount = floatval($data['amount']);
        $payment_date = $data['payment_date'] ?? date('Y-m-d');
        
        // Allocate payment to principal and interest
        $allocation = self::allocate_payment($loan_id, $total_amount, $payment_date, $t);
        
        $ref = self::generate_ref('LPAY');
        
        $wpdb->insert($wpdb->prefix . 'sf_loan_payments', [
            'tenant_id' => $t,
            'payment_ref' => $ref,
            'loan_id' => $loan_id,
            'payment_date' => $payment_date,
            'total_amount' => $total_amount,
            'principal_amount' => $allocation['principal'],
            'interest_amount' => $allocation['interest'],
            'late_fee_amount' => $allocation['late_fee'],
            'payment_method' => $data['payment_method'] ?? null,
            'bank_reference' => $data['bank_reference'] ?? null,
            'schedule_ids' => implode(',', $allocation['schedule_ids']),
            'principal_remaining' => $allocation['principal_remaining'],
            'status' => 'confirmed',
            'notes' => $data['notes'] ?? null,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $payment_id = $wpdb->insert_id;
        
        // Update loan totals
        $wpdb->update($wpdb->prefix . 'sf_loans', [
            'principal_paid' => $loan->principal_paid + $allocation['principal'],
            'interest_paid' => $loan->interest_paid + $allocation['interest'],
            'total_paid' => $loan->total_paid + $total_amount,
            'principal_outstanding' => $allocation['principal_remaining'],
            'status' => $allocation['principal_remaining'] <= 0 ? 'paid_off' : 'active',
            'payoff_date' => $allocation['principal_remaining'] <= 0 ? $payment_date : null,
            'updated_at' => current_time('mysql'),
        ], ['id' => $loan_id]);
        
        // Update schedule entries
        foreach ($allocation['schedule_updates'] as $update) {
            $wpdb->update($wpdb->prefix . 'sf_loan_schedule', [
                'actual_payment' => $update['actual_payment'],
                'actual_principal' => $update['actual_principal'],
                'actual_interest' => $update['actual_interest'],
                'payment_date' => $payment_date,
                'status' => $update['status'],
                'payment_id' => $payment_id,
                'payment_ref' => $ref,
                'updated_at' => current_time('mysql'),
            ], ['id' => $update['schedule_id']]);
        }
        
        // Create journal entry
        if ($loan->loan_direction === 'received' && class_exists('SF_Ledger')) {
            SF_Ledger::create_journal_entry([
                'entry_date' => $payment_date,
                'description' => "Loan payment to {$loan->counterparty_name}",
                'reference' => $ref,
                'lines' => [
                    ['account_code' => '2700', 'debit' => $allocation['principal'], 'credit' => 0], // Loan Payable
                    ['account_code' => '5500', 'debit' => $allocation['interest'], 'credit' => 0], // Interest Expense
                    ['account_code' => '1110', 'debit' => 0, 'credit' => $total_amount], // Cash
                ],
            ], $t);
        }
        
        return [
            'payment_id' => $payment_id,
            'payment_ref' => $ref,
            'total_amount' => $total_amount,
            'principal_paid' => $allocation['principal'],
            'interest_paid' => $allocation['interest'],
            'principal_remaining' => $allocation['principal_remaining'],
            'loan_status' => $allocation['principal_remaining'] <= 0 ? 'paid_off' : 'active',
        ];
    }
    
    /**
     * Allocate payment to principal and interest
     */
    private static function allocate_payment($loan_id, $amount, $payment_date, $tenant_id) {
        global $wpdb;
        
        // Get unpaid schedule entries
        $unpaid = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_loan_schedule
             WHERE loan_id = %d AND tenant_id = %d AND status IN ('scheduled', 'partial', 'overdue')
             ORDER BY due_date, payment_number",
            $loan_id, $tenant_id
        ));
        
        $remaining = $amount;
        $total_principal = 0;
        $total_interest = 0;
        $total_late_fee = 0;
        $schedule_ids = [];
        $schedule_updates = [];
        
        foreach ($unpaid as $entry) {
            if ($remaining <= 0) break;
            
            $entry_remaining = floatval($entry->scheduled_payment) - floatval($entry->actual_payment);
            $interest_remaining = floatval($entry->interest_portion) - floatval($entry->actual_interest);
            $principal_remaining = floatval($entry->principal_portion) - floatval($entry->actual_principal);
            
            // Calculate late fee if overdue
            $late_fee = 0;
            if (strtotime($payment_date) > strtotime($entry->due_date)) {
                $days_late = floor((strtotime($payment_date) - strtotime($entry->due_date)) / 86400);
                // Could add late fee calculation here
            }
            
            // Allocate: Interest first, then principal
            $interest_payment = min($remaining, $interest_remaining);
            $remaining -= $interest_payment;
            $total_interest += $interest_payment;
            
            $principal_payment = min($remaining, $principal_remaining);
            $remaining -= $principal_payment;
            $total_principal += $principal_payment;
            
            $payment_for_entry = $interest_payment + $principal_payment;
            
            $new_status = 'partial';
            if ($payment_for_entry >= $entry_remaining - 0.01) {
                $new_status = 'paid';
            }
            
            $schedule_ids[] = $entry->id;
            $schedule_updates[] = [
                'schedule_id' => $entry->id,
                'actual_payment' => floatval($entry->actual_payment) + $payment_for_entry,
                'actual_principal' => floatval($entry->actual_principal) + $principal_payment,
                'actual_interest' => floatval($entry->actual_interest) + $interest_payment,
                'status' => $new_status,
            ];
        }
        
        // Calculate remaining principal
        $loan = self::get_loan($loan_id, $tenant_id);
        $principal_remaining = floatval($loan->principal_outstanding) - $total_principal;
        
        return [
            'principal' => round($total_principal, 2),
            'interest' => round($total_interest, 2),
            'late_fee' => round($total_late_fee, 2),
            'schedule_ids' => $schedule_ids,
            'schedule_updates' => $schedule_updates,
            'principal_remaining' => round($principal_remaining, 2),
        ];
    }
    
    /**
     * Get loan payments
     */
    public static function get_payments($loan_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_loan_payments
             WHERE loan_id = %d AND tenant_id = %d
             ORDER BY payment_date DESC",
            $loan_id, $t
        ));
    }
    
    // =========================================================================
    // LOAN SUMMARY & DASHBOARD
    // =========================================================================
    
    /**
     * Get loan summary
     */
    public static function get_loan_summary($loan_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $loan = self::get_loan($loan_id, $t);
        if (!$loan) return null;
        
        // Get schedule summary
        $schedule_summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_payments,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as payments_made,
                SUM(CASE WHEN status IN ('scheduled', 'partial') AND due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_count,
                MIN(CASE WHEN status IN ('scheduled', 'partial') THEN due_date END) as next_due_date,
                SUM(CASE WHEN status IN ('scheduled', 'partial') AND due_date < CURDATE() THEN 
                    (scheduled_payment - actual_payment) ELSE 0 END) as overdue_amount
             FROM {$wpdb->prefix}sf_loan_schedule
             WHERE loan_id = %d AND tenant_id = %d",
            $loan_id, $t
        ));
        
        // Next payment details
        $next_payment = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_loan_schedule
             WHERE loan_id = %d AND tenant_id = %d AND status IN ('scheduled', 'partial')
             ORDER BY due_date LIMIT 1",
            $loan_id, $t
        ));
        
        return [
            'loan' => $loan,
            'principal_amount' => floatval($loan->principal_amount),
            'total_interest' => floatval($loan->total_interest),
            'total_payable' => floatval($loan->total_payable),
            'principal_paid' => floatval($loan->principal_paid),
            'interest_paid' => floatval($loan->interest_paid),
            'total_paid' => floatval($loan->total_paid),
            'principal_outstanding' => floatval($loan->principal_outstanding),
            'total_payments' => intval($schedule_summary->total_payments),
            'payments_made' => intval($schedule_summary->payments_made),
            'payments_remaining' => intval($schedule_summary->total_payments) - intval($schedule_summary->payments_made),
            'overdue_count' => intval($schedule_summary->overdue_count),
            'overdue_amount' => floatval($schedule_summary->overdue_amount),
            'next_due_date' => $schedule_summary->next_due_date,
            'next_payment' => $next_payment ? [
                'due_date' => $next_payment->due_date,
                'amount' => floatval($next_payment->scheduled_payment) - floatval($next_payment->actual_payment),
                'principal' => floatval($next_payment->principal_portion) - floatval($next_payment->actual_principal),
                'interest' => floatval($next_payment->interest_portion) - floatval($next_payment->actual_interest),
            ] : null,
            'completion_percentage' => $loan->principal_amount > 0 
                ? round(($loan->principal_paid / $loan->principal_amount) * 100, 2) 
                : 0,
        ];
    }
    
    /**
     * Get loans dashboard
     */
    public static function get_dashboard($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Loans received (liabilities)
        $received = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as count,
                COALESCE(SUM(principal_amount), 0) as total_principal,
                COALESCE(SUM(principal_outstanding), 0) as total_outstanding,
                COALESCE(SUM(principal_paid), 0) as total_paid
             FROM {$wpdb->prefix}sf_loans
             WHERE tenant_id = %d AND loan_direction = 'received' AND status = 'active'",
            $t
        ));
        
        // Loans given (assets)
        $given = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as count,
                COALESCE(SUM(principal_amount), 0) as total_principal,
                COALESCE(SUM(principal_outstanding), 0) as total_outstanding,
                COALESCE(SUM(principal_paid), 0) as total_paid
             FROM {$wpdb->prefix}sf_loans
             WHERE tenant_id = %d AND loan_direction = 'given' AND status = 'active'",
            $t
        ));
        
        // Upcoming payments (next 30 days)
        $upcoming = $wpdb->get_results($wpdb->prepare(
            "SELECT ls.*, l.loan_ref, l.counterparty_name, l.loan_direction
             FROM {$wpdb->prefix}sf_loan_schedule ls
             JOIN {$wpdb->prefix}sf_loans l ON ls.loan_id = l.id
             WHERE ls.tenant_id = %d AND ls.status IN ('scheduled', 'partial')
             AND ls.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
             ORDER BY ls.due_date
             LIMIT 10",
            $t
        ));
        
        // Overdue payments
        $overdue = $wpdb->get_results($wpdb->prepare(
            "SELECT ls.*, l.loan_ref, l.counterparty_name, l.loan_direction
             FROM {$wpdb->prefix}sf_loan_schedule ls
             JOIN {$wpdb->prefix}sf_loans l ON ls.loan_id = l.id
             WHERE ls.tenant_id = %d AND ls.status IN ('scheduled', 'partial', 'overdue')
             AND ls.due_date < CURDATE()
             ORDER BY ls.due_date
             LIMIT 10",
            $t
        ));
        
        // Capital summary
        $capital = self::get_capital_summary($t);
        
        return [
            'capital' => $capital,
            'loans_received' => [
                'count' => intval($received->count),
                'total_principal' => floatval($received->total_principal),
                'total_outstanding' => floatval($received->total_outstanding),
                'total_paid' => floatval($received->total_paid),
            ],
            'loans_given' => [
                'count' => intval($given->count),
                'total_principal' => floatval($given->total_principal),
                'total_outstanding' => floatval($given->total_outstanding),
                'total_paid' => floatval($given->total_paid),
            ],
            'net_debt' => floatval($received->total_outstanding) - floatval($given->total_outstanding),
            'upcoming_payments' => $upcoming,
            'overdue_payments' => $overdue,
            'overdue_count' => count($overdue),
        ];
    }
    
    // =========================================================================
    // SETTINGS
    // =========================================================================
    
    public static function get_setting($key, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$wpdb->prefix}sf_loan_settings 
             WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
    }
    
    public static function set_setting($key, $value, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->replace($wpdb->prefix . 'sf_loan_settings', [
            'tenant_id' => $t,
            'setting_key' => $key,
            'setting_value' => is_array($value) ? json_encode($value) : $value,
            'updated_at' => current_time('mysql'),
        ]);
    }
}
