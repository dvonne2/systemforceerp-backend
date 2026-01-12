<?php
/**
 * SystemForce ERP - Financial Controls API
 * 
 * REST API endpoints for date controls, period locking, bank reconciliation, and variance alerts.
 */

if (!defined('ABSPATH')) exit;

class SF_FinControls_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Financial Controls routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // DATE CONTROLS (No Backdating)
        // =========================================================================
        
        register_rest_route(self::$namespace, '/controls/date', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_date_controls'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/date', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_date_controls'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/validate-date', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'validate_date'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // BACKDATE REQUESTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/controls/backdate-requests', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_backdate_requests'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/backdate-requests', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_backdate_request'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/backdate-requests/(?P<id>\d+)/review', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'review_backdate_request'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // LOCKED PERIODS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/controls/periods', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_locked_periods'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/periods/lock', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'lock_period'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/periods/(?P<id>\d+)/unlock', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'unlock_period'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/periods/check', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'check_period_lock'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // BANK RECONCILIATION
        // =========================================================================
        
        register_rest_route(self::$namespace, '/bank/statements', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_statements'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/statements', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'import_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/statements/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/statements/(?P<id>\d+)/auto-match', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'auto_match'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/statements/(?P<id>\d+)/reconcile', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reconcile_statement'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/transactions/(?P<id>\d+)/match', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'manual_match'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/transactions/(?P<id>\d+)/exclude', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'exclude_transaction'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/bank/unmatched', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_unmatched'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // VARIANCE RULES & ALERTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/controls/variance-rules', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_variance_rules'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/variance-rules', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_variance_rule'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/variance-rules/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_variance_rule'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/variance-rules/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [__CLASS__, 'delete_variance_rule'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/variance-rules/check', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'check_variance_rules'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/alerts', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_alerts'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/alerts/(?P<id>\d+)/acknowledge', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'acknowledge_alert'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/controls/alerts/(?P<id>\d+)/resolve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'resolve_alert'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // VIOLATIONS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/controls/violations', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_violations'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // DASHBOARD
        // =========================================================================
        
        register_rest_route(self::$namespace, '/controls/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
    }
    
    // =========================================================================
    // DATE CONTROL ENDPOINTS
    // =========================================================================
    
    public static function get_date_controls($request) {
        $controls = SF_FinControls::get_date_controls();
        
        return SF_Response::success($controls ?: [
            'prevent_backdating' => true,
            'max_backdate_days' => 0,
            'prevent_future_dating' => true,
            'max_future_days' => 0,
        ]);
    }
    
    public static function update_date_controls($request) {
        $data = $request->get_json_params();
        
        $result = SF_FinControls::update_date_controls($data);
        
        return SF_Response::success($result, 'Date controls updated');
    }
    
    public static function validate_date($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'date' => 'required|date',
            'type' => 'required|string',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_FinControls::validate_transaction_date($data['date'], $data['type']);
        
        return SF_Response::success($result);
    }
    
    // =========================================================================
    // BACKDATE REQUEST ENDPOINTS
    // =========================================================================
    
    public static function list_backdate_requests($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $status = $request->get_param('status');
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($status) {
            $where .= " AND status = %s";
            $params[] = $status;
        }
        
        $requests = $wpdb->get_results($wpdb->prepare(
            "SELECT br.*, 
                    u1.display_name as requested_by_name,
                    u2.display_name as reviewed_by_name
             FROM {$wpdb->prefix}sf_backdate_requests br
             LEFT JOIN {$wpdb->users} u1 ON br.requested_by = u1.ID
             LEFT JOIN {$wpdb->users} u2 ON br.reviewed_by = u2.ID
             $where ORDER BY br.requested_at DESC",
            $params
        ));
        
        return SF_Response::success($requests);
    }
    
    public static function create_backdate_request($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'transaction_type' => 'required|string',
            'requested_date' => 'required|date',
            'reason' => 'required|string|min:10',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_FinControls::request_backdate_approval($data);
        
        return SF_Response::created($result, 'Backdate request submitted for approval');
    }
    
    public static function review_backdate_request($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $action = $data['action'] ?? ''; // 'approved' or 'rejected'
        if (!in_array($action, ['approved', 'rejected'])) {
            return SF_Response::error('Invalid action', 'invalid_action', 400);
        }
        
        $result = SF_FinControls::review_backdate_request($id, $action, $data['notes'] ?? '');
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::success($result, "Request {$action}");
    }
    
    // =========================================================================
    // LOCKED PERIOD ENDPOINTS
    // =========================================================================
    
    public static function list_locked_periods($request) {
        $periods = SF_FinControls::get_locked_periods();
        return SF_Response::success($periods);
    }
    
    public static function lock_period($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'period_type' => 'required|in:month,quarter,year,custom',
            'year' => 'required|integer|min:2020|max:2099',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_FinControls::lock_period($data);
        
        return SF_Response::created($result, 'Period locked');
    }
    
    public static function unlock_period($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_FinControls::unlock_period($id, $data['reason'] ?? '');
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::success($result, 'Period unlocked');
    }
    
    public static function check_period_lock($request) {
        $data = $request->get_json_params();
        
        $result = SF_FinControls::is_date_in_locked_period($data['date']);
        
        return SF_Response::success($result);
    }
    
    // =========================================================================
    // BANK RECONCILIATION ENDPOINTS
    // =========================================================================
    
    public static function list_statements($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $statements = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_statements 
             WHERE tenant_id = %d ORDER BY statement_date DESC",
            $t
        ));
        
        return SF_Response::success($statements);
    }
    
    public static function import_statement($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'statement_date' => 'required|date',
            'transactions' => 'required|array',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_FinControls::import_statement($data, $data['transactions']);
        
        return SF_Response::created($result, 'Statement imported');
    }
    
    public static function get_statement($request) {
        $id = intval($request->get_param('id'));
        
        $summary = SF_FinControls::get_reconciliation_summary($id);
        
        if (is_wp_error($summary)) {
            return SF_Response::error($summary->get_error_message(), $summary->get_error_code(), 404);
        }
        
        return SF_Response::success($summary);
    }
    
    public static function auto_match($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_FinControls::auto_match_transactions($id);
        
        return SF_Response::success($result, "Matched {$result['matched']} transactions");
    }
    
    public static function reconcile_statement($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        
        // Check if all matched
        $unmatched = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_bank_transactions 
             WHERE statement_id = %d AND match_status = 'unmatched'",
            $id
        ));
        
        if ($unmatched > 0) {
            return SF_Response::error("Cannot reconcile: {$unmatched} unmatched transactions remain", 'unmatched_remain', 400);
        }
        
        $wpdb->update($wpdb->prefix . 'sf_bank_statements', [
            'status' => 'reconciled',
            'reconciled_at' => current_time('mysql'),
            'reconciled_by' => get_current_user_id(),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(['statement_id' => $id, 'status' => 'reconciled'], 'Statement reconciled');
    }
    
    public static function manual_match($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_FinControls::manual_match(
            $id,
            $data['match_type'],
            $data['match_id'],
            $data['notes'] ?? ''
        );
        
        return SF_Response::success($result, 'Transaction matched');
    }
    
    public static function exclude_transaction($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_FinControls::exclude_transaction($id, $data['reason'] ?? '');
        
        return SF_Response::success($result, 'Transaction excluded');
    }
    
    public static function get_unmatched($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT bt.*, bs.bank_name, bs.statement_date
             FROM {$wpdb->prefix}sf_bank_transactions bt
             JOIN {$wpdb->prefix}sf_bank_statements bs ON bt.statement_id = bs.id
             WHERE bt.tenant_id = %d AND bt.match_status = 'unmatched'
             ORDER BY bt.transaction_date DESC",
            $t
        ));
        
        return SF_Response::success($transactions);
    }
    
    // =========================================================================
    // VARIANCE RULE ENDPOINTS
    // =========================================================================
    
    public static function list_variance_rules($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $rules = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_variance_rules WHERE tenant_id = %d ORDER BY rule_name",
            $t
        ));
        
        return SF_Response::success($rules);
    }
    
    public static function create_variance_rule($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'rule_name' => 'required|string|max:100',
            'metric_type' => 'required|string',
            'warning_threshold' => 'required|numeric|min:0',
            'critical_threshold' => 'required|numeric|min:0',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_FinControls::create_variance_rule($data);
        
        return SF_Response::created($result, 'Variance rule created');
    }
    
    public static function update_variance_rule($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_variance_rules', [
            'rule_name' => sanitize_text_field($data['rule_name']),
            'comparison_type' => $data['comparison_type'],
            'comparison_value' => $data['comparison_value'] ?? null,
            'variance_type' => $data['variance_type'],
            'warning_threshold' => floatval($data['warning_threshold']),
            'critical_threshold' => floatval($data['critical_threshold']),
            'alert_on' => $data['alert_on'],
            'check_frequency' => $data['check_frequency'],
            'is_active' => $data['is_active'] ?? 1,
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Variance rule updated');
    }
    
    public static function delete_variance_rule($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        
        $wpdb->delete($wpdb->prefix . 'sf_variance_rules', ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(null, 'Variance rule deleted');
    }
    
    public static function check_variance_rules($request) {
        $result = SF_FinControls::check_variance_rules();
        
        return SF_Response::success($result, "Checked {$result['rules_checked']} rules, created {$result['alerts_created']} alerts");
    }
    
    // =========================================================================
    // ALERT ENDPOINTS
    // =========================================================================
    
    public static function list_alerts($request) {
        $filters = [
            'status' => $request->get_param('status'),
            'level' => $request->get_param('level'),
        ];
        
        $alerts = SF_FinControls::get_alerts($filters);
        
        return SF_Response::success($alerts);
    }
    
    public static function acknowledge_alert($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_FinControls::acknowledge_alert($id);
        
        return SF_Response::success($result, 'Alert acknowledged');
    }
    
    public static function resolve_alert($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_FinControls::resolve_alert($id, $data['notes'] ?? '');
        
        return SF_Response::success($result, 'Alert resolved');
    }
    
    // =========================================================================
    // VIOLATION ENDPOINTS
    // =========================================================================
    
    public static function list_violations($request) {
        $filters = [
            'type' => $request->get_param('type'),
            'from_date' => $request->get_param('from_date'),
        ];
        
        $violations = SF_FinControls::get_violations($filters);
        
        return SF_Response::success($violations);
    }
    
    // =========================================================================
    // DASHBOARD ENDPOINT
    // =========================================================================
    
    public static function get_dashboard($request) {
        $dashboard = SF_FinControls::get_dashboard();
        
        return SF_Response::success($dashboard);
    }
}

// Register routes
add_action('rest_api_init', ['SF_FinControls_API', 'register_routes']);
