<?php
/**
 * SystemForce ERP - Taxation Module API
 * 
 * REST API endpoints for tax management and Nigerian tax compliance.
 */

if (!defined('ABSPATH')) exit;

class SF_Tax_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Tax routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // VAT ENDPOINTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/vat', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_vat_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/vat', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_vat'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/vat/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_vat_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // PAYE ENDPOINTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/paye/calculate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'calculate_paye'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/paye', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_paye_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/paye', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_paye'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/paye/bulk', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_paye_bulk'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // WHT ENDPOINTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/wht', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_wht_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/wht', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_wht'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/wht/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_wht_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/wht/(?P<id>\d+)/credit-note', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'issue_wht_credit_note'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/wht/rates', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_wht_rates'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // CIT ENDPOINTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/cit/estimate', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cit_estimate'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/cit/estimate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'calculate_cit'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // TAX RESERVES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/reserves', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_reserves'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/reserves', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'reserve_tax'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/reserves/release', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'release_reserve'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/reserves/history', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_reserve_history'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // TAX PAYMENTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/payments', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_payments'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/payments', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_payment'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // TAX PERIODS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/periods', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_periods'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/periods/(?P<id>\d+)/file', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'mark_filed'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // DASHBOARD & SUMMARY
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/deadlines', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_deadlines'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SETTINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/tax/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/tax/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // VAT ENDPOINTS
    // =========================================================================
    
    public static function get_vat_summary($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $summary = SF_Tax::get_vat_summary($year, $month);
        
        return SF_Response::success($summary);
    }
    
    public static function record_vat($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'vat_type' => 'required|in:output,input',
            'taxable_amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Tax::record_vat($data);
        
        return SF_Response::created($result, 'VAT transaction recorded');
    }
    
    public static function list_vat_transactions($request) {
        $filters = [
            'vat_type' => $request->get_param('vat_type'),
            'year' => $request->get_param('year'),
            'month' => $request->get_param('month'),
        ];
        
        $transactions = SF_Tax::get_vat_transactions($filters);
        
        return SF_Response::success($transactions);
    }
    
    // =========================================================================
    // PAYE ENDPOINTS
    // =========================================================================
    
    public static function calculate_paye($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'gross_salary' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $calculation = SF_Tax::calculate_paye($data);
        
        return SF_Response::success($calculation);
    }
    
    public static function get_paye_summary($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $summary = SF_Tax::get_paye_summary($year, $month);
        
        return SF_Response::success($summary);
    }
    
    public static function record_paye($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'employee_name' => 'required|string|max:255',
            'gross_salary' => 'required|numeric|min:0.01',
            'year' => 'required|integer|min:2020',
            'month' => 'required|integer|min:1|max:12',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Tax::record_paye($data, $data['year'], $data['month']);
        
        return SF_Response::created($result, 'PAYE recorded for ' . $data['employee_name']);
    }
    
    public static function record_paye_bulk($request) {
        $data = $request->get_json_params();
        
        if (empty($data['employees']) || !is_array($data['employees'])) {
            return SF_Response::validation_error([
                ['field' => 'employees', 'code' => 'REQUIRED', 'message' => 'Employees array required']
            ]);
        }
        
        $year = intval($data['year'] ?? date('Y'));
        $month = intval($data['month'] ?? date('m'));
        
        $results = [];
        foreach ($data['employees'] as $emp) {
            $results[] = SF_Tax::record_paye($emp, $year, $month);
        }
        
        $summary = SF_Tax::get_paye_summary($year, $month);
        
        return SF_Response::created([
            'employees_processed' => count($results),
            'summary' => $summary,
        ], 'PAYE recorded for ' . count($results) . ' employees');
    }
    
    // =========================================================================
    // WHT ENDPOINTS
    // =========================================================================
    
    public static function get_wht_summary($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        $month = intval($request->get_param('month') ?: date('m'));
        
        $summary = SF_Tax::get_wht_summary($year, $month);
        
        return SF_Response::success($summary);
    }
    
    public static function record_wht($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'payee_name' => 'required|string|max:255',
            'wht_category' => 'required|in:dividend,interest,royalty,rent,commission,consultancy,management_fee,technical_fee,contract,director_fee,other',
            'gross_amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Tax::record_wht($data);
        
        return SF_Response::created($result, 'WHT recorded');
    }
    
    public static function list_wht_transactions($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $year = $request->get_param('year');
        $month = $request->get_param('month');
        
        $where = "WHERE tenant_id = %d AND status != 'cancelled'";
        $params = [$t];
        
        if ($year) {
            $where .= " AND period_year = %d";
            $params[] = intval($year);
        }
        
        if ($month) {
            $where .= " AND period_month = %d";
            $params[] = intval($month);
        }
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_wht_transactions 
             $where ORDER BY transaction_date DESC",
            $params
        ));
        
        return SF_Response::success($transactions);
    }
    
    public static function issue_wht_credit_note($request) {
        $id = intval($request->get_param('id'));
        
        $credit_note = SF_Tax::issue_wht_credit_note($id);
        
        return SF_Response::success([
            'credit_note_number' => $credit_note,
        ], 'WHT credit note issued');
    }
    
    public static function get_wht_rates($request) {
        $categories = [
            'dividend', 'interest', 'royalty', 'rent', 'commission',
            'consultancy', 'management_fee', 'technical_fee', 'contract',
            'director_fee', 'other'
        ];
        
        $rates = [];
        foreach ($categories as $cat) {
            $rates[$cat] = [
                'company' => SF_Tax::get_wht_rate($cat, 'company'),
                'individual' => SF_Tax::get_wht_rate($cat, 'individual'),
            ];
        }
        
        return SF_Response::success($rates);
    }
    
    // =========================================================================
    // CIT ENDPOINTS
    // =========================================================================
    
    public static function get_cit_estimate($request) {
        $fiscal_year = intval($request->get_param('year') ?: date('Y'));
        
        $estimate = SF_Tax::get_cit_estimate($fiscal_year);
        
        if (!$estimate) {
            // Generate estimate
            $estimate = SF_Tax::estimate_cit($fiscal_year);
        }
        
        return SF_Response::success($estimate);
    }
    
    public static function calculate_cit($request) {
        $data = $request->get_json_params();
        
        $fiscal_year = intval($data['fiscal_year'] ?? date('Y'));
        
        $estimate = SF_Tax::estimate_cit($fiscal_year);
        
        return SF_Response::success($estimate);
    }
    
    // =========================================================================
    // TAX RESERVES ENDPOINTS
    // =========================================================================
    
    public static function get_reserves($request) {
        $reserves = SF_Tax::get_all_reserves();
        
        return SF_Response::success($reserves);
    }
    
    public static function reserve_tax($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'tax_type' => 'required|in:vat,paye,wht,cit,general',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Tax::reserve_tax($data['tax_type'], $data['amount'], $data['description'] ?? null);
        
        return SF_Response::created($result, 'Tax reserved');
    }
    
    public static function release_reserve($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'tax_type' => 'required|in:vat,paye,wht,cit,general',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        // Check if locked
        if (SF_Tax::is_tax_locked($data['tax_type'])) {
            return SF_Response::error('Tax reserve is locked', 'TAX_LOCKED', 403);
        }
        
        $result = SF_Tax::release_reserve($data['tax_type'], $data['amount'], $data['description'] ?? null);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_message(), $result->get_error_code(), 400);
        }
        
        return SF_Response::success($result, 'Tax reserve released');
    }
    
    public static function get_reserve_history($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $tax_type = $request->get_param('tax_type');
        $limit = intval($request->get_param('limit') ?: 50);
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($tax_type) {
            $where .= " AND tax_type = %s";
            $params[] = $tax_type;
        }
        
        $params[] = $limit;
        
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_reserves 
             $where ORDER BY created_at DESC LIMIT %d",
            $params
        ));
        
        return SF_Response::success($history);
    }
    
    // =========================================================================
    // TAX PAYMENTS ENDPOINTS
    // =========================================================================
    
    public static function list_payments($request) {
        $filters = [
            'tax_type' => $request->get_param('tax_type'),
            'year' => $request->get_param('year'),
        ];
        
        $payments = SF_Tax::get_payments($filters);
        
        return SF_Response::success($payments);
    }
    
    public static function record_payment($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'tax_type' => 'required|in:vat,paye,wht,cit,tet,pension,nhf,itf',
            'period_year' => 'required|integer|min:2020',
            'amount' => 'required|numeric|min:0.01',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Tax::record_payment($data);
        
        return SF_Response::created($result, 'Tax payment recorded');
    }
    
    // =========================================================================
    // TAX PERIODS ENDPOINTS
    // =========================================================================
    
    public static function list_periods($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $year = intval($request->get_param('year') ?: date('Y'));
        $tax_type = $request->get_param('tax_type');
        
        $where = "WHERE tenant_id = %d AND period_year = %d";
        $params = [$t, $year];
        
        if ($tax_type) {
            $where .= " AND tax_type = %s";
            $params[] = $tax_type;
        }
        
        $periods = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods 
             $where ORDER BY tax_type, period_month",
            $params
        ));
        
        return SF_Response::success($periods);
    }
    
    public static function mark_filed($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_tax_periods', [
            'status' => 'filed',
            'filed_date' => $data['filed_date'] ?? date('Y-m-d'),
            'filing_reference' => $data['filing_reference'] ?? null,
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return SF_Response::success(['filed' => true], 'Tax period marked as filed');
    }
    
    // =========================================================================
    // DASHBOARD & SUMMARY ENDPOINTS
    // =========================================================================
    
    public static function get_dashboard($request) {
        $dashboard = SF_Tax::get_dashboard();
        
        return SF_Response::success($dashboard);
    }
    
    public static function get_summary($request) {
        $year = intval($request->get_param('year') ?: date('Y'));
        
        // Get annual totals
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        // VAT totals
        $vat = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN vat_type = 'output' THEN vat_amount ELSE 0 END), 0) as output_vat,
                COALESCE(SUM(CASE WHEN vat_type = 'input' THEN vat_amount ELSE 0 END), 0) as input_vat
             FROM {$wpdb->prefix}sf_vat_transactions
             WHERE tenant_id = %d AND period_year = %d AND status = 'confirmed'",
            $t, $year
        ));
        
        // PAYE totals
        $paye = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(paye_amount), 0) FROM {$wpdb->prefix}sf_paye_records
             WHERE tenant_id = %d AND period_year = %d",
            $t, $year
        ));
        
        // WHT totals
        $wht = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(wht_amount), 0) FROM {$wpdb->prefix}sf_wht_transactions
             WHERE tenant_id = %d AND period_year = %d AND status != 'cancelled'",
            $t, $year
        ));
        
        // Payments
        $payments = $wpdb->get_results($wpdb->prepare(
            "SELECT tax_type, COALESCE(SUM(total_paid), 0) as total_paid
             FROM {$wpdb->prefix}sf_tax_payments
             WHERE tenant_id = %d AND period_year = %d AND status = 'confirmed'
             GROUP BY tax_type",
            $t, $year
        ));
        
        $payments_by_type = [];
        foreach ($payments as $p) {
            $payments_by_type[$p->tax_type] = floatval($p->total_paid);
        }
        
        // CIT
        $cit = SF_Tax::get_cit_estimate($year);
        
        $net_vat = floatval($vat->output_vat) - floatval($vat->input_vat);
        
        return SF_Response::success([
            'year' => $year,
            'vat' => [
                'output' => floatval($vat->output_vat),
                'input' => floatval($vat->input_vat),
                'net_payable' => max(0, $net_vat),
                'paid' => $payments_by_type['vat'] ?? 0,
                'due' => max(0, $net_vat - ($payments_by_type['vat'] ?? 0)),
            ],
            'paye' => [
                'calculated' => floatval($paye),
                'paid' => $payments_by_type['paye'] ?? 0,
                'due' => max(0, floatval($paye) - ($payments_by_type['paye'] ?? 0)),
            ],
            'wht' => [
                'deducted' => floatval($wht),
                'remitted' => $payments_by_type['wht'] ?? 0,
                'due' => max(0, floatval($wht) - ($payments_by_type['wht'] ?? 0)),
            ],
            'cit' => $cit ? [
                'estimated' => floatval($cit->total_tax ?? 0),
                'paid' => floatval($cit->amount_paid ?? 0),
                'due' => floatval($cit->amount_due ?? 0),
            ] : null,
            'total_tax_liability' => max(0, $net_vat) + floatval($paye) + floatval($wht) + floatval($cit->total_tax ?? 0),
            'total_paid' => array_sum($payments_by_type),
        ]);
    }
    
    public static function get_deadlines($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $days = intval($request->get_param('days') ?: 30);
        
        $deadline = date('Y-m-d', strtotime("+$days days"));
        
        $upcoming = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods
             WHERE tenant_id = %d AND status NOT IN ('paid')
             AND filing_deadline BETWEEN CURDATE() AND %s
             ORDER BY filing_deadline ASC",
            $t, $deadline
        ));
        
        $overdue = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods
             WHERE tenant_id = %d AND status NOT IN ('paid')
             AND filing_deadline < CURDATE()
             ORDER BY filing_deadline ASC",
            $t
        ));
        
        return SF_Response::success([
            'upcoming' => $upcoming,
            'overdue' => $overdue,
            'overdue_count' => count($overdue),
        ]);
    }
    
    // =========================================================================
    // SETTINGS ENDPOINTS
    // =========================================================================
    
    public static function get_settings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value FROM {$wpdb->prefix}sf_tax_settings WHERE tenant_id = %d",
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
            'company_tin', 'company_size', 'tax_office', 'state_irs',
            'vat_rate', 'vat_filing_frequency', 'vat_filing_deadline_day', 'is_vat_registered',
            'paye_filing_frequency', 'paye_filing_deadline_day', 'use_consolidated_relief',
            'pension_rate', 'nhf_rate',
            'wht_rate_dividend', 'wht_rate_interest', 'wht_rate_royalty', 'wht_rate_rent',
            'wht_rate_commission', 'wht_rate_consultancy', 'wht_rate_management_fee',
            'wht_rate_technical_fee', 'wht_rate_contract', 'wht_rate_director_fee',
            'cit_rate_small', 'cit_rate_medium', 'cit_rate_large',
            'small_company_threshold', 'medium_company_threshold', 'tet_rate',
            'fiscal_year_end_month',
            'auto_reserve_vat', 'auto_reserve_paye', 'auto_reserve_wht',
            'tax_reserve_buffer_pct', 'tax_lock_enabled', 'tax_lock_release_days_before',
        ];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                SF_Tax::set_setting($key, $value);
            }
        }
        
        return SF_Response::success(null, 'Tax settings updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_Tax_API', 'register_routes']);
