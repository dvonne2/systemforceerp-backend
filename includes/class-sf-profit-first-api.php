<?php
/**
 * SystemForce ERP - Profit First API Endpoints
 * 
 * REST API endpoints for the Profit First financial management system.
 */

if (!defined('ABSPATH')) exit;

class SF_ProfitFirst_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Profit First routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // ACCOUNTS
        // =========================================================================
        
        // Get all accounts with balances
        register_rest_route(self::$namespace, '/profit-first/accounts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_accounts'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Get single account details
        register_rest_route(self::$namespace, '/profit-first/accounts/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Create custom account
        register_rest_route(self::$namespace, '/profit-first/accounts', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // Update account
        register_rest_route(self::$namespace, '/profit-first/accounts/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // ALLOCATION RULES
        // =========================================================================
        
        // Get current allocation rule
        register_rest_route(self::$namespace, '/profit-first/allocation-rules', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_allocation_rules'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Update allocation percentages
        register_rest_route(self::$namespace, '/profit-first/allocation-rules/percentages', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_allocation_percentages'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // MANUAL ALLOCATION
        // =========================================================================
        
        // Manually allocate revenue
        register_rest_route(self::$namespace, '/profit-first/allocate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'allocate_revenue'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // Reverse allocation
        register_rest_route(self::$namespace, '/profit-first/allocate/(?P<batch_id>\d+)/reverse', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reverse_allocation'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // SPEND REQUESTS
        // =========================================================================
        
        // List spend requests
        register_rest_route(self::$namespace, '/profit-first/spend-requests', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_spend_requests'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Create spend request
        register_rest_route(self::$namespace, '/profit-first/spend-requests', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_spend_request'],
            'permission_callback' => SF_Permissions::authenticated(),
        ]);
        
        // Get single spend request
        register_rest_route(self::$namespace, '/profit-first/spend-requests/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_spend_request'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Approve spend request
        register_rest_route(self::$namespace, '/profit-first/spend-requests/(?P<id>\d+)/approve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'approve_spend_request'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // Reject spend request
        register_rest_route(self::$namespace, '/profit-first/spend-requests/(?P<id>\d+)/reject', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reject_spend_request'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // Process (mark as paid) spend request
        register_rest_route(self::$namespace, '/profit-first/spend-requests/(?P<id>\d+)/process', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'process_spend_request'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // TRANSFERS
        // =========================================================================
        
        // Transfer between accounts
        register_rest_route(self::$namespace, '/profit-first/transfers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_transfer'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // List transfers
        register_rest_route(self::$namespace, '/profit-first/transfers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transfers'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // TRANSACTIONS (Ledger)
        // =========================================================================
        
        // List transactions
        register_rest_route(self::$namespace, '/profit-first/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Get transaction details
        register_rest_route(self::$namespace, '/profit-first/transactions/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_transaction'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // DASHBOARDS & REPORTS
        // =========================================================================
        
        // Daily snapshot
        register_rest_route(self::$namespace, '/profit-first/dashboard/daily', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_daily_dashboard'],
            'permission_callback' => SF_Permissions::authenticated(),
        ]);
        
        // Weekly summary
        register_rest_route(self::$namespace, '/profit-first/dashboard/weekly', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_weekly_dashboard'],
            'permission_callback' => SF_Permissions::authenticated(),
        ]);
        
        // Allocation flow (Sankey-style data)
        register_rest_route(self::$namespace, '/profit-first/reports/allocation-flow', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_allocation_flow'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Spend breakdown
        register_rest_route(self::$namespace, '/profit-first/reports/spend-breakdown', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_spend_breakdown'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Account history/trend
        register_rest_route(self::$namespace, '/profit-first/reports/account-trend/(?P<account_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account_trend'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SPEND LIMITS
        // =========================================================================
        
        // Get spend limits
        register_rest_route(self::$namespace, '/profit-first/spend-limits', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_spend_limits'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Create/Update spend limit
        register_rest_route(self::$namespace, '/profit-first/spend-limits', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_spend_limit'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // Delete spend limit
        register_rest_route(self::$namespace, '/profit-first/spend-limits/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [__CLASS__, 'delete_spend_limit'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // SETTINGS
        // =========================================================================
        
        // Get all settings
        register_rest_route(self::$namespace, '/profit-first/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        // Update settings
        register_rest_route(self::$namespace, '/profit-first/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        // =========================================================================
        // TRANSFER RULES
        // =========================================================================
        
        // Get transfer rules
        register_rest_route(self::$namespace, '/profit-first/transfer-rules', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_transfer_rules'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // Update transfer rule
        register_rest_route(self::$namespace, '/profit-first/transfer-rules', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_transfer_rule'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
    }
    
    // =========================================================================
    // ACCOUNT ENDPOINTS
    // =========================================================================
    
    public static function get_accounts($request) {
        $result = SF_ProfitFirst::get_account_balances();
        return SF_Response::success($result);
    }
    
    public static function get_account($request) {
        $id = intval($request->get_param('id'));
        $account = SF_ProfitFirst::get_account($id);
        
        if (!$account) {
            return SF_Response::not_found('Account');
        }
        
        // Get recent transactions
        global $wpdb;
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pf_transactions 
             WHERE account_id = %d 
             ORDER BY created_at DESC LIMIT 50",
            $id
        ));
        
        $account->recent_transactions = $transactions;
        
        return SF_Response::success($account);
    }
    
    public static function create_account($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'account_code' => 'required|string|max:50',
            'account_name' => 'required|string|max:100',
            'account_type' => 'nullable|in:opex,marketing,growth,inventory,custom',
            'color' => 'nullable|string|max:20',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_ProfitFirst::create_account($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created(['account_id' => $result], 'Account created successfully');
    }
    
    public static function update_account($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $account = SF_ProfitFirst::get_account($id);
        if (!$account) {
            return SF_Response::not_found('Account');
        }
        
        // Cannot modify system accounts
        if ($account->is_system) {
            return SF_Response::error('system_account', 'Cannot modify system accounts', 403);
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = ['account_name', 'description', 'color', 'icon', 'is_active'];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $update[$field] = sanitize_text_field($data[$field]);
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_pf_accounts', $update, ['id' => $id]);
        
        return SF_Response::success(SF_ProfitFirst::get_account($id), 'Account updated');
    }
    
    // =========================================================================
    // ALLOCATION ENDPOINTS
    // =========================================================================
    
    public static function get_allocation_rules($request) {
        $rule = SF_ProfitFirst::get_active_allocation_rule();
        
        if (!$rule) {
            return SF_Response::error('no_rule', 'No active allocation rule found', 404);
        }
        
        return SF_Response::success($rule);
    }
    
    public static function update_allocation_percentages($request) {
        $data = $request->get_json_params();
        
        if (!isset($data['percentages']) || !is_array($data['percentages'])) {
            return SF_Response::validation_error([
                ['field' => 'percentages', 'code' => 'REQUIRED', 'message' => 'Percentages array is required']
            ]);
        }
        
        $result = SF_ProfitFirst::update_allocation_percentages($data['percentages']);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(
            SF_ProfitFirst::get_active_allocation_rule(), 
            'Allocation percentages updated'
        );
    }
    
    public static function allocate_revenue($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'amount' => 'required|numeric|min:1',
            'source_type' => 'required|in:order,refund,manual,import',
            'source_id' => 'nullable|integer',
            'source_ref' => 'nullable|string|max:100',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_ProfitFirst::allocate_revenue(
            floatval($data['amount']),
            $data['source_type'],
            $data['source_id'] ?? null,
            $data['source_ref'] ?? null
        );
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Revenue allocated successfully');
    }
    
    public static function reverse_allocation($request) {
        $batch_id = intval($request->get_param('batch_id'));
        $data = $request->get_json_params();
        
        $result = SF_ProfitFirst::reverse_allocation($batch_id, $data['reason'] ?? '');
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['reversed' => true], 'Allocation reversed successfully');
    }
    
    // =========================================================================
    // SPEND REQUEST ENDPOINTS
    // =========================================================================
    
    public static function list_spend_requests($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE sr.tenant_id = %d";
        $params = [$t];
        
        if ($status = $request->get_param('status')) {
            $where .= " AND sr.status = %s";
            $params[] = sanitize_text_field($status);
        }
        
        if ($account_id = $request->get_param('account_id')) {
            $where .= " AND sr.account_id = %d";
            $params[] = intval($account_id);
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_pf_spend_requests sr $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $requests = $wpdb->get_results($wpdb->prepare(
            "SELECT sr.*, a.account_code, a.account_name, a.color,
                    u1.display_name as requested_by_name,
                    u2.display_name as reviewed_by_name
             FROM {$wpdb->prefix}sf_pf_spend_requests sr
             JOIN {$wpdb->prefix}sf_pf_accounts a ON sr.account_id = a.id
             LEFT JOIN {$wpdb->users} u1 ON sr.requested_by = u1.ID
             LEFT JOIN {$wpdb->users} u2 ON sr.reviewed_by = u2.ID
             $where
             ORDER BY sr.created_at DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return SF_Response::paginated($requests, $page, $per_page, (int) $total);
    }
    
    public static function create_spend_request($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'account_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:1000',
            'category' => 'nullable|string|max:100',
            'vendor' => 'nullable|string|max:255',
            'urgency' => 'nullable|in:low,medium,high,critical',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_ProfitFirst::create_spend_request($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        $status_code = $result['requires_approval'] ? 201 : 200;
        return SF_Response::success($result, $result['message']);
    }
    
    public static function get_spend_request($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        
        $spend_request = $wpdb->get_row($wpdb->prepare(
            "SELECT sr.*, a.account_code, a.account_name, a.color,
                    u1.display_name as requested_by_name,
                    u2.display_name as reviewed_by_name,
                    u3.display_name as paid_by_name
             FROM {$wpdb->prefix}sf_pf_spend_requests sr
             JOIN {$wpdb->prefix}sf_pf_accounts a ON sr.account_id = a.id
             LEFT JOIN {$wpdb->users} u1 ON sr.requested_by = u1.ID
             LEFT JOIN {$wpdb->users} u2 ON sr.reviewed_by = u2.ID
             LEFT JOIN {$wpdb->users} u3 ON sr.paid_by = u3.ID
             WHERE sr.id = %d AND sr.tenant_id = %d",
            $id, $t
        ));
        
        if (!$spend_request) {
            return SF_Response::not_found('Spend request');
        }
        
        return SF_Response::success($spend_request);
    }
    
    public static function approve_spend_request($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_ProfitFirst::approve_spend_request($id, $data['notes'] ?? '');
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['approved' => true], 'Spend request approved');
    }
    
    public static function reject_spend_request($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        if (empty($data['reason'])) {
            return SF_Response::validation_error([
                ['field' => 'reason', 'code' => 'REQUIRED', 'message' => 'Rejection reason is required']
            ]);
        }
        
        $result = SF_ProfitFirst::reject_spend_request($id, $data['reason']);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['rejected' => true], 'Spend request rejected');
    }
    
    public static function process_spend_request($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_ProfitFirst::process_spend_request($id, null, [
            'payment_method' => $data['payment_method'] ?? null,
            'payment_reference' => $data['payment_reference'] ?? null,
            'receipt_url' => $data['receipt_url'] ?? null,
        ]);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'Spend request processed');
    }
    
    // =========================================================================
    // TRANSFER ENDPOINTS
    // =========================================================================
    
    public static function create_transfer($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'from_account_id' => 'required|integer',
            'to_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'reason' => 'required|string|max:500',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_ProfitFirst::transfer(
            intval($data['from_account_id']),
            intval($data['to_account_id']),
            floatval($data['amount']),
            $data['reason']
        );
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'Transfer completed');
    }
    
    public static function list_transfers($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 20)));
        $offset = ($page - 1) * $per_page;
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_pf_transactions 
             WHERE tenant_id = %d AND transaction_type = 'transfer' AND direction = 'debit'",
            $t
        ));
        
        $transfers = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, 
                    fa.account_code as from_account_code, fa.account_name as from_account_name,
                    ta.account_code as to_account_code, ta.account_name as to_account_name
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts fa ON t.account_id = fa.id
             JOIN {$wpdb->prefix}sf_pf_accounts ta ON t.destination_account_id = ta.id
             WHERE t.tenant_id = %d AND t.transaction_type = 'transfer' AND t.direction = 'debit'
             ORDER BY t.created_at DESC
             LIMIT %d OFFSET %d",
            $t, $per_page, $offset
        ));
        
        return SF_Response::paginated($transfers, $page, $per_page, (int) $total);
    }
    
    // =========================================================================
    // TRANSACTION ENDPOINTS
    // =========================================================================
    
    public static function list_transactions($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 50)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE t.tenant_id = %d";
        $params = [$t];
        
        if ($account_id = $request->get_param('account_id')) {
            $where .= " AND t.account_id = %d";
            $params[] = intval($account_id);
        }
        
        if ($type = $request->get_param('type')) {
            $where .= " AND t.transaction_type = %s";
            $params[] = sanitize_text_field($type);
        }
        
        if ($date_from = $request->get_param('date_from')) {
            $where .= " AND DATE(t.created_at) >= %s";
            $params[] = sanitize_text_field($date_from);
        }
        
        if ($date_to = $request->get_param('date_to')) {
            $where .= " AND DATE(t.created_at) <= %s";
            $params[] = sanitize_text_field($date_to);
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_pf_transactions t $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, a.account_code, a.account_name, a.color
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             $where
             ORDER BY t.created_at DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return SF_Response::paginated($transactions, $page, $per_page, (int) $total);
    }
    
    public static function get_transaction($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        
        $transaction = $wpdb->get_row($wpdb->prepare(
            "SELECT t.*, a.account_code, a.account_name, a.color
             FROM {$wpdb->prefix}sf_pf_transactions t
             JOIN {$wpdb->prefix}sf_pf_accounts a ON t.account_id = a.id
             WHERE t.id = %d AND t.tenant_id = %d",
            $id, $t
        ));
        
        if (!$transaction) {
            return SF_Response::not_found('Transaction');
        }
        
        return SF_Response::success($transaction);
    }
    
    // =========================================================================
    // DASHBOARD ENDPOINTS
    // =========================================================================
    
    public static function get_daily_dashboard($request) {
        $date = $request->get_param('date') ?: date('Y-m-d');
        $result = SF_ProfitFirst::get_daily_snapshot($date);
        return SF_Response::success($result);
    }
    
    public static function get_weekly_dashboard($request) {
        $week_start = $request->get_param('week_start');
        $result = SF_ProfitFirst::get_weekly_summary($week_start);
        return SF_Response::success($result);
    }
    
    public static function get_allocation_flow($request) {
        $period = $request->get_param('period') ?: 'month';
        $result = SF_ProfitFirst::get_allocation_flow($period);
        return SF_Response::success($result);
    }
    
    public static function get_spend_breakdown($request) {
        $period = $request->get_param('period') ?: 'month';
        $account_id = $request->get_param('account_id');
        $result = SF_ProfitFirst::get_spend_breakdown($period, $account_id);
        return SF_Response::success($result);
    }
    
    public static function get_account_trend($request) {
        global $wpdb;
        $account_id = intval($request->get_param('account_id'));
        $t = SF_API::get_tenant_id();
        $days = intval($request->get_param('days') ?: 30);
        
        $trend = $wpdb->get_results($wpdb->prepare(
            "SELECT snapshot_date, opening_balance, closing_balance, total_credits, total_debits
             FROM {$wpdb->prefix}sf_pf_daily_snapshots
             WHERE tenant_id = %d AND account_id = %d
             AND snapshot_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             ORDER BY snapshot_date ASC",
            $t, $account_id, $days
        ));
        
        $account = SF_ProfitFirst::get_account($account_id);
        
        return SF_Response::success([
            'account' => $account,
            'trend' => $trend,
            'days' => $days,
        ]);
    }
    
    // =========================================================================
    // SPEND LIMITS ENDPOINTS
    // =========================================================================
    
    public static function get_spend_limits($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $limits = $wpdb->get_results($wpdb->prepare(
            "SELECT sl.*, a.account_code, a.account_name
             FROM {$wpdb->prefix}sf_pf_spend_limits sl
             JOIN {$wpdb->prefix}sf_pf_accounts a ON sl.account_id = a.id
             WHERE sl.tenant_id = %d
             ORDER BY a.display_order, sl.limit_type",
            $t
        ));
        
        return SF_Response::success($limits);
    }
    
    public static function create_spend_limit($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'account_id' => 'required|integer',
            'limit_type' => 'required|in:daily,weekly,monthly,per_transaction,category',
            'max_amount' => 'required|numeric|min:1',
            'category' => 'nullable|string|max:100',
            'requires_approval_above' => 'nullable|numeric',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_pf_spend_limits', [
            'tenant_id' => $t,
            'account_id' => intval($data['account_id']),
            'limit_type' => $data['limit_type'],
            'max_amount' => floatval($data['max_amount']),
            'category' => sanitize_text_field($data['category'] ?? ''),
            'requires_approval_above' => isset($data['requires_approval_above']) ? floatval($data['requires_approval_above']) : null,
            'is_active' => 1,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        return SF_Response::created(['limit_id' => $wpdb->insert_id], 'Spend limit created');
    }
    
    public static function delete_spend_limit($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        
        $result = $wpdb->delete($wpdb->prefix . 'sf_pf_spend_limits', [
            'id' => $id,
            'tenant_id' => $t,
        ]);
        
        if (!$result) {
            return SF_Response::not_found('Spend limit');
        }
        
        return SF_Response::success(['deleted' => true], 'Spend limit deleted');
    }
    
    // =========================================================================
    // SETTINGS ENDPOINTS
    // =========================================================================
    
    public static function get_settings($request) {
        $settings = SF_ProfitFirst::get_all_settings();
        return SF_Response::success($settings);
    }
    
    public static function update_settings($request) {
        $data = $request->get_json_params();
        $results = [];
        
        foreach ($data as $key => $value) {
            $result = SF_ProfitFirst::update_setting($key, $value);
            $results[$key] = is_wp_error($result) ? $result->get_error_message() : 'updated';
        }
        
        return SF_Response::success($results, 'Settings updated');
    }
    
    // =========================================================================
    // TRANSFER RULES ENDPOINTS
    // =========================================================================
    
    public static function get_transfer_rules($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $rules = $wpdb->get_results($wpdb->prepare(
            "SELECT tr.*, 
                    fa.account_code as from_code, fa.account_name as from_name,
                    ta.account_code as to_code, ta.account_name as to_name
             FROM {$wpdb->prefix}sf_pf_transfer_rules tr
             JOIN {$wpdb->prefix}sf_pf_accounts fa ON tr.from_account_id = fa.id
             JOIN {$wpdb->prefix}sf_pf_accounts ta ON tr.to_account_id = ta.id
             WHERE tr.tenant_id = %d",
            $t
        ));
        
        return SF_Response::success($rules);
    }
    
    public static function update_transfer_rule($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'from_account_id' => 'required|integer',
            'to_account_id' => 'required|integer',
            'is_allowed' => 'required|boolean',
            'requires_approval' => 'nullable|boolean',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $wpdb->replace($wpdb->prefix . 'sf_pf_transfer_rules', [
            'tenant_id' => $t,
            'from_account_id' => intval($data['from_account_id']),
            'to_account_id' => intval($data['to_account_id']),
            'is_allowed' => $data['is_allowed'] ? 1 : 0,
            'requires_approval' => ($data['requires_approval'] ?? false) ? 1 : 0,
            'reason_required' => ($data['reason_required'] ?? false) ? 1 : 0,
            'updated_at' => current_time('mysql'),
        ]);
        
        return SF_Response::success(['updated' => true], 'Transfer rule updated');
    }
}

// Register routes on rest_api_init
add_action('rest_api_init', ['SF_ProfitFirst_API', 'register_routes']);
