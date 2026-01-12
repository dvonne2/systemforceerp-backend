<?php
/**
 * SystemForce ERP - Capital & Loans API
 * 
 * REST API endpoints for capital injections, loans, and repayments.
 */

if (!defined('ABSPATH')) exit;

class SF_Capital_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Capital & Loans routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // CAPITAL ACCOUNTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/capital/accounts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_accounts'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/accounts', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/accounts/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/accounts/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // CAPITAL TRANSACTIONS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/capital/inject', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'inject_capital'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/withdraw', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'withdraw_capital'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_capital_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // LOANS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/loans', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_loans'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_loan'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/calculate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'calculate_loan'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_loan'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_loan'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)/activate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'activate_loan'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_loan_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // LOAN SCHEDULE (AMORTIZATION)
        // =========================================================================
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)/schedule', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_schedule'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)/schedule/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_schedule'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // LOAN PAYMENTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)/payments', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_payments'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/(?P<id>\d+)/payments', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_payment'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // DASHBOARD
        // =========================================================================
        
        register_rest_route(self::$namespace, '/capital/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/upcoming', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_upcoming_payments'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/loans/overdue', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_overdue_payments'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SETTINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/capital/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/capital/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // CAPITAL ACCOUNT ENDPOINTS
    // =========================================================================
    
    public static function list_accounts($request) {
        $accounts = SF_Capital::get_accounts();
        return SF_Response::success($accounts);
    }
    
    public static function create_account($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'owner_name' => 'required|string|max:255',
            'owner_type' => 'in:individual,company,partner',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Capital::create_account($data);
        
        return SF_Response::created($result, 'Capital account created');
    }
    
    public static function get_account($request) {
        $id = intval($request->get_param('id'));
        
        $account = SF_Capital::get_account($id);
        
        if (!$account) {
            return SF_Response::not_found('Capital account');
        }
        
        // Get account transactions
        $transactions = SF_Capital::get_capital_transactions(['account_id' => $id]);
        
        return SF_Response::success([
            'account' => $account,
            'transactions' => $transactions,
        ]);
    }
    
    public static function update_account($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_capital_accounts', [
            'owner_name' => sanitize_text_field($data['owner_name']),
            'owner_email' => sanitize_email($data['owner_email'] ?? ''),
            'owner_phone' => sanitize_text_field($data['owner_phone'] ?? ''),
            'owner_address' => sanitize_textarea_field($data['owner_address'] ?? ''),
            'ownership_percentage' => floatval($data['ownership_percentage'] ?? 0),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Capital account updated');
    }
    
    // =========================================================================
    // CAPITAL TRANSACTION ENDPOINTS
    // =========================================================================
    
    public static function inject_capital($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'capital_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Capital::inject_capital($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Capital injected successfully');
    }
    
    public static function withdraw_capital($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'capital_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Capital::withdraw_capital($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Capital withdrawn successfully');
    }
    
    public static function list_transactions($request) {
        $filters = [
            'account_id' => $request->get_param('account_id'),
            'type' => $request->get_param('type'),
            'from_date' => $request->get_param('from_date'),
            'to_date' => $request->get_param('to_date'),
        ];
        
        $transactions = SF_Capital::get_capital_transactions($filters);
        
        return SF_Response::success($transactions);
    }
    
    public static function get_capital_summary($request) {
        $summary = SF_Capital::get_capital_summary();
        return SF_Response::success($summary);
    }
    
    // =========================================================================
    // LOAN ENDPOINTS
    // =========================================================================
    
    public static function list_loans($request) {
        $filters = [
            'direction' => $request->get_param('direction'),
            'status' => $request->get_param('status'),
            'counterparty' => $request->get_param('counterparty'),
        ];
        
        $loans = SF_Capital::get_loans($filters);
        
        return SF_Response::success($loans);
    }
    
    public static function create_loan($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'counterparty_type' => 'required|in:bank,individual,company,owner,employee',
            'counterparty_name' => 'required|string|max:255',
            'principal_amount' => 'required|numeric|min:1',
            'term_months' => 'required|integer|min:1',
            'start_date' => 'required|date',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Capital::create_loan($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Loan created successfully');
    }
    
    public static function calculate_loan($request) {
        $data = $request->get_json_params();
        
        $principal = floatval($data['principal_amount'] ?? 0);
        $rate = floatval($data['annual_interest_rate'] ?? 0);
        $term = intval($data['term_months'] ?? 12);
        $method = $data['interest_calculation'] ?? 'reducing_balance';
        $frequency = $data['payment_frequency'] ?? 'monthly';
        
        $calc = SF_Capital::calculate_loan($principal, $rate, $term, $method, $frequency);
        
        // Generate sample schedule
        $schedule = [];
        $balance = $principal;
        $payments_per_year = [
            'weekly' => 52, 'bi_weekly' => 26, 'monthly' => 12,
            'quarterly' => 4, 'annually' => 1
        ][$frequency] ?? 12;
        $total_payments = $term * $payments_per_year / 12;
        $period_rate = $rate / 100 / $payments_per_year;
        
        for ($i = 1; $i <= min($total_payments, 12); $i++) { // Show first 12 payments
            if ($method === 'flat' || $method === 'simple') {
                $principal_portion = $principal / $total_payments;
                $interest_portion = $calc['total_interest'] / $total_payments;
            } else {
                $interest_portion = $balance * $period_rate;
                $principal_portion = $calc['monthly_payment'] - $interest_portion;
            }
            
            $balance = max(0, $balance - $principal_portion);
            
            $schedule[] = [
                'payment_number' => $i,
                'payment' => round($calc['monthly_payment'], 2),
                'principal' => round($principal_portion, 2),
                'interest' => round($interest_portion, 2),
                'balance' => round($balance, 2),
            ];
        }
        
        return SF_Response::success([
            'principal' => $principal,
            'annual_rate' => $rate,
            'term_months' => $term,
            'method' => $method,
            'frequency' => $frequency,
            'calculation' => $calc,
            'sample_schedule' => $schedule,
        ]);
    }
    
    public static function get_loan($request) {
        $id = intval($request->get_param('id'));
        
        $loan = SF_Capital::get_loan($id);
        
        if (!$loan) {
            return SF_Response::not_found('Loan');
        }
        
        return SF_Response::success($loan);
    }
    
    public static function update_loan($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        // Only allow updates on pending loans
        $loan = SF_Capital::get_loan($id);
        if ($loan->status !== 'pending') {
            return SF_Response::error('Cannot update active loan', 'LOAN_ACTIVE', 400);
        }
        
        $wpdb->update($wpdb->prefix . 'sf_loans', [
            'counterparty_name' => sanitize_text_field($data['counterparty_name']),
            'counterparty_contact' => sanitize_text_field($data['counterparty_contact'] ?? ''),
            'loan_purpose' => sanitize_text_field($data['loan_purpose'] ?? ''),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Loan updated');
    }
    
    public static function activate_loan($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_Capital::activate_loan($id, $data['disbursement_date'] ?? null);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::success($result, 'Loan activated');
    }
    
    public static function get_loan_summary($request) {
        $id = intval($request->get_param('id'));
        
        $summary = SF_Capital::get_loan_summary($id);
        
        if (!$summary) {
            return SF_Response::not_found('Loan');
        }
        
        return SF_Response::success($summary);
    }
    
    // =========================================================================
    // SCHEDULE ENDPOINTS
    // =========================================================================
    
    public static function get_schedule($request) {
        $id = intval($request->get_param('id'));
        
        $schedule = SF_Capital::get_schedule($id);
        
        return SF_Response::success($schedule);
    }
    
    public static function generate_schedule($request) {
        $id = intval($request->get_param('id'));
        
        $schedule = SF_Capital::generate_schedule($id);
        
        if (is_wp_error($schedule)) {
            return SF_Response::error($schedule->get_error_message(), $schedule->get_error_code(), 400);
        }
        
        return SF_Response::success([
            'schedule' => $schedule,
            'payments_count' => count($schedule),
        ], 'Amortization schedule generated');
    }
    
    // =========================================================================
    // PAYMENT ENDPOINTS
    // =========================================================================
    
    public static function list_payments($request) {
        $id = intval($request->get_param('id'));
        
        $payments = SF_Capital::get_payments($id);
        
        return SF_Response::success($payments);
    }
    
    public static function record_payment($request) {
        $loan_id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        $data['loan_id'] = $loan_id;
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Capital::record_payment($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::created($result, 'Payment recorded');
    }
    
    // =========================================================================
    // DASHBOARD ENDPOINTS
    // =========================================================================
    
    public static function get_dashboard($request) {
        $dashboard = SF_Capital::get_dashboard();
        return SF_Response::success($dashboard);
    }
    
    public static function get_upcoming_payments($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $days = intval($request->get_param('days') ?: 30);
        
        $upcoming = $wpdb->get_results($wpdb->prepare(
            "SELECT ls.*, l.loan_ref, l.counterparty_name, l.loan_direction
             FROM {$wpdb->prefix}sf_loan_schedule ls
             JOIN {$wpdb->prefix}sf_loans l ON ls.loan_id = l.id
             WHERE ls.tenant_id = %d AND ls.status IN ('scheduled', 'partial')
             AND ls.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL %d DAY)
             ORDER BY ls.due_date",
            $t, $days
        ));
        
        return SF_Response::success($upcoming);
    }
    
    public static function get_overdue_payments($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $overdue = $wpdb->get_results($wpdb->prepare(
            "SELECT ls.*, l.loan_ref, l.counterparty_name, l.loan_direction,
                    DATEDIFF(CURDATE(), ls.due_date) as days_overdue
             FROM {$wpdb->prefix}sf_loan_schedule ls
             JOIN {$wpdb->prefix}sf_loans l ON ls.loan_id = l.id
             WHERE ls.tenant_id = %d AND ls.status IN ('scheduled', 'partial', 'overdue')
             AND ls.due_date < CURDATE()
             ORDER BY ls.due_date",
            $t
        ));
        
        return SF_Response::success($overdue);
    }
    
    // =========================================================================
    // SETTINGS ENDPOINTS
    // =========================================================================
    
    public static function get_settings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value FROM {$wpdb->prefix}sf_loan_settings WHERE tenant_id = %d",
            $t
        ));
        
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }
        
        return SF_Response::success($settings);
    }
    
    public static function update_settings($request) {
        $data = $request->get_json_params();
        
        $allowed = [
            'default_interest_rate', 'default_term_months', 'default_payment_frequency',
            'late_payment_grace_days', 'late_fee_type', 'late_fee_amount',
            'auto_create_schedule', 'send_payment_reminders', 'reminder_days_before',
            'capital_requires_approval', 'minimum_capital_injection',
        ];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                SF_Capital::set_setting($key, $value);
            }
        }
        
        return SF_Response::success(null, 'Settings updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_Capital_API', 'register_routes']);
