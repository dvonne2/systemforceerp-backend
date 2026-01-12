<?php
/**
 * SystemForce ERP - Cash Ledger API Endpoints
 * 
 * REST API endpoints for the double-entry accounting ledger system.
 */

if (!defined('ABSPATH')) exit;

class SF_Ledger_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all ledger routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // CHART OF ACCOUNTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/accounts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_chart_of_accounts'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/accounts', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/accounts/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/accounts/(?P<id>\d+)/balance', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account_balance'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/accounts/(?P<id>\d+)/statement', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // JOURNAL ENTRIES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/journal-entries', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_journal_entries'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/journal-entries', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_journal_entry'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/journal-entries/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_journal_entry'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/journal-entries/(?P<id>\d+)/post', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'post_journal_entry'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/journal-entries/(?P<id>\d+)/void', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'void_journal_entry'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // CASH TRANSACTIONS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/cash-transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_cash_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/cash-transactions', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_cash_transaction'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/cash-transactions/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cash_transaction'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // INTERNAL TRANSFERS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/transfers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_internal_transfer'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // BANK ACCOUNTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/bank-accounts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_bank_accounts'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/bank-accounts', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_bank_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/bank-accounts/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_bank_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/bank-accounts/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_bank_account'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // REPORTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/reports/trial-balance', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_trial_balance'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/reports/cash-flow', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cash_flow'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/reports/account-balances', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_all_account_balances'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // FISCAL PERIODS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/ledger/fiscal-periods', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_fiscal_periods'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/ledger/fiscal-periods/(?P<id>\d+)/close', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'close_fiscal_period'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
    }
    
    // =========================================================================
    // CHART OF ACCOUNTS ENDPOINTS
    // =========================================================================
    
    public static function get_chart_of_accounts($request) {
        $include_inactive = $request->get_param('include_inactive') === 'true';
        $type = $request->get_param('type');
        
        if ($type) {
            $accounts = SF_Ledger::get_accounts_by_type($type);
        } else {
            $accounts = SF_Ledger::get_chart_of_accounts(null, $include_inactive);
        }
        
        // Build hierarchy
        $hierarchy = self::build_account_hierarchy($accounts);
        
        return SF_Response::success([
            'accounts' => $accounts,
            'hierarchy' => $hierarchy,
            'total' => count($accounts),
        ]);
    }
    
    private static function build_account_hierarchy($accounts) {
        $map = [];
        $roots = [];
        
        foreach ($accounts as $acc) {
            $acc->children = [];
            $map[$acc->id] = $acc;
        }
        
        foreach ($accounts as $acc) {
            if ($acc->parent_id && isset($map[$acc->parent_id])) {
                $map[$acc->parent_id]->children[] = $acc;
            } else {
                $roots[] = $acc;
            }
        }
        
        return $roots;
    }
    
    public static function create_account($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'account_code' => 'required|string|max:20',
            'account_name' => 'required|string|max:100',
            'account_type' => 'required|in:asset,liability,equity,revenue,expense',
            'account_subtype' => 'nullable|string|max:50',
            'parent_id' => 'nullable|integer',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Ledger::create_account($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created(['account_id' => $result], 'Account created');
    }
    
    public static function get_account($request) {
        $id = intval($request->get_param('id'));
        $account = SF_Ledger::get_account($id);
        
        if (!$account) {
            return SF_Response::not_found('Account');
        }
        
        return SF_Response::success($account);
    }
    
    public static function get_account_balance($request) {
        $id = intval($request->get_param('id'));
        $as_of = $request->get_param('as_of_date');
        
        $result = SF_Ledger::get_account_balance($id, $as_of);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 404);
        }
        
        return SF_Response::success($result);
    }
    
    public static function get_account_statement($request) {
        $id = intval($request->get_param('id'));
        $date_from = $request->get_param('date_from') ?: date('Y-m-01');
        $date_to = $request->get_param('date_to') ?: date('Y-m-d');
        
        $result = SF_Ledger::get_account_statement($id, $date_from, $date_to);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 404);
        }
        
        return SF_Response::success($result);
    }
    
    // =========================================================================
    // JOURNAL ENTRY ENDPOINTS
    // =========================================================================
    
    public static function list_journal_entries($request) {
        $filters = [
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'status' => $request->get_param('status'),
            'date_from' => $request->get_param('date_from'),
            'date_to' => $request->get_param('date_to'),
            'source_type' => $request->get_param('source_type'),
            'search' => $request->get_param('search'),
        ];
        
        $result = SF_Ledger::list_journal_entries($filters);
        
        return SF_Response::paginated(
            $result['entries'],
            $result['page'],
            $result['per_page'],
            $result['total']
        );
    }
    
    public static function create_journal_entry($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'description' => 'required|string|max:1000',
            'entry_date' => 'nullable|date',
            'lines' => 'required',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        if (!is_array($data['lines']) || count($data['lines']) < 2) {
            return SF_Response::validation_error([
                ['field' => 'lines', 'code' => 'MIN_LINES', 'message' => 'At least 2 lines required']
            ]);
        }
        
        $header = [
            'description' => $data['description'],
            'entry_date' => $data['entry_date'] ?? date('Y-m-d'),
            'entry_type' => $data['entry_type'] ?? 'standard',
            'source_type' => $data['source_type'] ?? null,
            'source_id' => $data['source_id'] ?? null,
            'source_ref' => $data['source_ref'] ?? null,
            'auto_post' => $data['auto_post'] ?? false,
            'tags' => $data['tags'] ?? null,
        ];
        
        $result = SF_Ledger::create_journal_entry($header, $data['lines']);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Journal entry created');
    }
    
    public static function get_journal_entry($request) {
        $id = intval($request->get_param('id'));
        $entry = SF_Ledger::get_journal_entry($id);
        
        if (!$entry) {
            return SF_Response::not_found('Journal entry');
        }
        
        return SF_Response::success($entry);
    }
    
    public static function post_journal_entry($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_Ledger::post_journal_entry($id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['posted' => true], 'Journal entry posted');
    }
    
    public static function void_journal_entry($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        if (empty($data['reason'])) {
            return SF_Response::validation_error([
                ['field' => 'reason', 'code' => 'REQUIRED', 'message' => 'Void reason is required']
            ]);
        }
        
        $result = SF_Ledger::void_journal_entry($id, $data['reason']);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['voided' => true], 'Journal entry voided');
    }
    
    // =========================================================================
    // CASH TRANSACTION ENDPOINTS
    // =========================================================================
    
    public static function list_cash_transactions($request) {
        $filters = [
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'bank_account_id' => $request->get_param('bank_account_id'),
            'transaction_type' => $request->get_param('transaction_type'),
            'direction' => $request->get_param('direction'),
            'date_from' => $request->get_param('date_from'),
            'date_to' => $request->get_param('date_to'),
        ];
        
        $result = SF_Ledger::list_cash_transactions($filters);
        
        return SF_Response::paginated(
            $result['transactions'],
            $result['page'],
            $result['per_page'],
            $result['total']
        );
    }
    
    public static function create_cash_transaction($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'bank_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'transaction_type' => 'required|in:receipt,payment,transfer,adjustment',
            'purpose' => 'required|string|max:1000',
            'payment_method' => 'nullable|in:cash,transfer,card,pos,cheque,mobile_money,other',
            'offset_account_id' => 'nullable|integer',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Ledger::record_cash_transaction($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Cash transaction recorded');
    }
    
    public static function get_cash_transaction($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        
        $transaction = $wpdb->get_row($wpdb->prepare(
            "SELECT ct.*, ba.account_name as bank_name, ba.bank_name as bank_institution,
                    je.entry_number as journal_entry_number
             FROM {$wpdb->prefix}sf_cash_transactions ct
             LEFT JOIN {$wpdb->prefix}sf_bank_accounts ba ON ct.bank_account_id = ba.id
             LEFT JOIN {$wpdb->prefix}sf_journal_entries je ON ct.journal_entry_id = je.id
             WHERE ct.id = %d AND ct.tenant_id = %d",
            $id, $t
        ));
        
        if (!$transaction) {
            return SF_Response::not_found('Cash transaction');
        }
        
        return SF_Response::success($transaction);
    }
    
    // =========================================================================
    // TRANSFER ENDPOINTS
    // =========================================================================
    
    public static function create_internal_transfer($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'from_bank_account_id' => 'required|integer',
            'to_bank_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:500',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        if ($data['from_bank_account_id'] === $data['to_bank_account_id']) {
            return SF_Response::error('same_account', 'Cannot transfer to the same account', 400);
        }
        
        $result = SF_Ledger::internal_transfer(
            intval($data['from_bank_account_id']),
            intval($data['to_bank_account_id']),
            floatval($data['amount']),
            $data['description']
        );
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'Transfer completed');
    }
    
    // =========================================================================
    // BANK ACCOUNT ENDPOINTS
    // =========================================================================
    
    public static function list_bank_accounts($request) {
        $accounts = SF_Ledger::get_bank_accounts();
        
        $total_balance = array_sum(array_column($accounts, 'current_balance'));
        
        return SF_Response::success([
            'accounts' => $accounts,
            'total_balance' => $total_balance,
            'count' => count($accounts),
        ]);
    }
    
    public static function create_bank_account($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'account_name' => 'required|string|max:100',
            'bank_name' => 'required|string|max:100',
            'account_number' => 'required|string|max:50',
            'account_type' => 'nullable|in:current,savings,domiciliary,mobile_money,cash',
            'opening_balance' => 'nullable|numeric|min:0',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Ledger::create_bank_account($data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created(['bank_account_id' => $result], 'Bank account created');
    }
    
    public static function get_bank_account($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        
        $account = $wpdb->get_row($wpdb->prepare(
            "SELECT ba.*, la.account_code as ledger_code, la.account_name as ledger_name
             FROM {$wpdb->prefix}sf_bank_accounts ba
             LEFT JOIN {$wpdb->prefix}sf_ledger_accounts la ON ba.ledger_account_id = la.id
             WHERE ba.id = %d AND ba.tenant_id = %d",
            $id, $t
        ));
        
        if (!$account) {
            return SF_Response::not_found('Bank account');
        }
        
        // Get recent transactions
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_transactions 
             WHERE bank_account_id = %d 
             ORDER BY transaction_date DESC LIMIT 20",
            $id
        ));
        
        $account->recent_transactions = $transactions;
        
        return SF_Response::success($account);
    }
    
    public static function update_bank_account($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $account = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_accounts WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$account) {
            return SF_Response::not_found('Bank account');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = ['account_name', 'bank_name', 'account_number', 'is_primary', 'is_active'];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $update[$field] = is_bool($data[$field]) ? ($data[$field] ? 1 : 0) : sanitize_text_field($data[$field]);
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_bank_accounts', $update, ['id' => $id]);
        
        return SF_Response::success(null, 'Bank account updated');
    }
    
    // =========================================================================
    // REPORT ENDPOINTS
    // =========================================================================
    
    public static function get_trial_balance($request) {
        $as_of = $request->get_param('as_of_date');
        
        $result = SF_Ledger::get_trial_balance($as_of);
        
        return SF_Response::success($result);
    }
    
    public static function get_cash_flow($request) {
        $period = $request->get_param('period') ?: 'month';
        
        $result = SF_Ledger::get_cash_flow_summary($period);
        
        return SF_Response::success($result);
    }
    
    public static function get_all_account_balances($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $type = $request->get_param('type');
        
        $where = "WHERE la.tenant_id = %d AND la.is_active = 1 AND la.account_subtype != 'header'";
        $params = [$t];
        
        if ($type) {
            $where .= " AND la.account_type = %s";
            $params[] = $type;
        }
        
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT la.id, la.account_code, la.account_name, la.account_type, 
                    la.account_subtype, la.normal_balance, la.current_balance
             FROM {$wpdb->prefix}sf_ledger_accounts la
             $where
             ORDER BY la.account_code",
            $params
        ));
        
        // Group by type
        $by_type = [];
        $totals = ['asset' => 0, 'liability' => 0, 'equity' => 0, 'revenue' => 0, 'expense' => 0];
        
        foreach ($accounts as $acc) {
            if (!isset($by_type[$acc->account_type])) {
                $by_type[$acc->account_type] = [];
            }
            $by_type[$acc->account_type][] = $acc;
            $totals[$acc->account_type] += $acc->current_balance;
        }
        
        return SF_Response::success([
            'accounts' => $accounts,
            'by_type' => $by_type,
            'totals' => $totals,
            'accounting_equation' => [
                'assets' => $totals['asset'],
                'liabilities_plus_equity' => $totals['liability'] + $totals['equity'] + ($totals['revenue'] - $totals['expense']),
                'is_balanced' => abs($totals['asset'] - ($totals['liability'] + $totals['equity'] + $totals['revenue'] - $totals['expense'])) < 0.01,
            ],
        ]);
    }
    
    // =========================================================================
    // FISCAL PERIOD ENDPOINTS
    // =========================================================================
    
    public static function list_fiscal_periods($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $year = $request->get_param('year') ?: date('Y');
        
        $periods = $wpdb->get_results($wpdb->prepare(
            "SELECT fp.*, 
                    u.display_name as closed_by_name,
                    (SELECT COUNT(*) FROM {$wpdb->prefix}sf_journal_entries je 
                     WHERE je.tenant_id = fp.tenant_id 
                     AND je.entry_date BETWEEN fp.start_date AND fp.end_date
                     AND je.status = 'posted') as posted_entries,
                    (SELECT COUNT(*) FROM {$wpdb->prefix}sf_journal_entries je 
                     WHERE je.tenant_id = fp.tenant_id 
                     AND je.entry_date BETWEEN fp.start_date AND fp.end_date
                     AND je.status = 'draft') as draft_entries
             FROM {$wpdb->prefix}sf_fiscal_periods fp
             LEFT JOIN {$wpdb->users} u ON fp.closed_by = u.ID
             WHERE fp.tenant_id = %d AND fp.fiscal_year = %d
             ORDER BY fp.period_number",
            $t, $year
        ));
        
        return SF_Response::success([
            'year' => $year,
            'periods' => $periods,
        ]);
    }
    
    public static function close_fiscal_period($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_Ledger::close_fiscal_period($id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['closed' => true], 'Fiscal period closed');
    }
}

// Register routes
add_action('rest_api_init', ['SF_Ledger_API', 'register_routes']);
