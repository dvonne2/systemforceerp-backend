<?php
/**
 * SystemForce ERP - Balance Sheet API
 * 
 * REST API endpoints for balance sheet generation and reporting.
 */

if (!defined('ABSPATH')) exit;

class SF_BalanceSheet_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all Balance Sheet routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // BALANCE SHEET GENERATION
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_balance_sheet'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_balance_sheet'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/compare', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_comparative'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SECTION DETAILS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet/assets', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_assets'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/liabilities', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_liabilities'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/equity', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_equity'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // SNAPSHOTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet/snapshots', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_snapshots'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/snapshots', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/snapshots/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/snapshots/(?P<id>\d+)/lock', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'lock_snapshot'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // RETAINED EARNINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet/retained-earnings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_retained_earnings'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/close-year', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'close_fiscal_year'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // FINANCIAL RATIOS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet/ratios', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_ratios'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/ratios/trend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_ratios_trend'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // ACCOUNT MAPPINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet/mappings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_account_mappings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/balance-sheet/mappings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_account_mappings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        // =========================================================================
        // SUMMARY & DASHBOARD
        // =========================================================================
        
        register_rest_route(self::$namespace, '/balance-sheet/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
    }
    
    // =========================================================================
    // BALANCE SHEET GENERATION ENDPOINTS
    // =========================================================================
    
    public static function get_balance_sheet($request) {
        $as_of_date = $request->get_param('date') ?: date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        return SF_Response::success($bs);
    }
    
    public static function generate_balance_sheet($request) {
        $data = $request->get_json_params();
        
        $as_of_date = $data['as_of_date'] ?? date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        // Save snapshot if requested
        if (!empty($data['save_snapshot'])) {
            $snapshot_id = SF_BalanceSheet::save_snapshot($bs, $data['snapshot_name'] ?? null);
            $bs['snapshot_id'] = $snapshot_id;
        }
        
        return SF_Response::success($bs);
    }
    
    public static function get_comparative($request) {
        $current_date = $request->get_param('current_date') ?: date('Y-m-d');
        $prior_date = $request->get_param('prior_date');
        
        if (!$prior_date) {
            // Default to 1 year ago
            $prior_date = date('Y-m-d', strtotime($current_date . ' -1 year'));
        }
        
        $comparison = SF_BalanceSheet::generate_comparative($current_date, $prior_date);
        
        return SF_Response::success($comparison);
    }
    
    // =========================================================================
    // SECTION DETAIL ENDPOINTS
    // =========================================================================
    
    public static function get_assets($request) {
        $as_of_date = $request->get_param('date') ?: date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        return SF_Response::success([
            'as_of_date' => $as_of_date,
            'current_assets' => $bs['assets']['current'],
            'non_current_assets' => $bs['assets']['non_current'],
            'total_current' => $bs['assets']['total_current'],
            'total_non_current' => $bs['assets']['total_non_current'],
            'total_assets' => $bs['assets']['total'],
        ]);
    }
    
    public static function get_liabilities($request) {
        $as_of_date = $request->get_param('date') ?: date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        return SF_Response::success([
            'as_of_date' => $as_of_date,
            'current_liabilities' => $bs['liabilities']['current'],
            'non_current_liabilities' => $bs['liabilities']['non_current'],
            'total_current' => $bs['liabilities']['total_current'],
            'total_non_current' => $bs['liabilities']['total_non_current'],
            'total_liabilities' => $bs['liabilities']['total'],
        ]);
    }
    
    public static function get_equity($request) {
        $as_of_date = $request->get_param('date') ?: date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        return SF_Response::success([
            'as_of_date' => $as_of_date,
            'equity_items' => $bs['equity']['items'],
            'total_equity' => $bs['equity']['total'],
        ]);
    }
    
    // =========================================================================
    // SNAPSHOT ENDPOINTS
    // =========================================================================
    
    public static function list_snapshots($request) {
        $filters = [
            'year' => $request->get_param('year'),
        ];
        
        $snapshots = SF_BalanceSheet::get_snapshots($filters);
        
        return SF_Response::success($snapshots);
    }
    
    public static function create_snapshot($request) {
        $data = $request->get_json_params();
        
        $as_of_date = $data['as_of_date'] ?? date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        $snapshot_id = SF_BalanceSheet::save_snapshot($bs, $data['name'] ?? null);
        
        return SF_Response::created([
            'snapshot_id' => $snapshot_id,
            'is_balanced' => $bs['is_balanced'],
        ], 'Balance sheet snapshot created');
    }
    
    public static function get_snapshot($request) {
        $id = intval($request->get_param('id'));
        
        $snapshot = SF_BalanceSheet::get_snapshot($id);
        
        if (!$snapshot) {
            return SF_Response::not_found('Snapshot');
        }
        
        return SF_Response::success($snapshot);
    }
    
    public static function lock_snapshot($request) {
        $id = intval($request->get_param('id'));
        
        SF_BalanceSheet::lock_snapshot($id);
        
        return SF_Response::success(['locked' => true], 'Snapshot locked');
    }
    
    // =========================================================================
    // RETAINED EARNINGS ENDPOINTS
    // =========================================================================
    
    public static function get_retained_earnings($request) {
        $history = SF_BalanceSheet::get_retained_earnings_history();
        
        return SF_Response::success($history);
    }
    
    public static function close_fiscal_year($request) {
        $data = $request->get_json_params();
        
        $fiscal_year = intval($data['fiscal_year'] ?? (date('Y') - 1));
        
        $result = SF_BalanceSheet::close_fiscal_year($fiscal_year);
        
        return SF_Response::success($result, "Fiscal year $fiscal_year closed");
    }
    
    // =========================================================================
    // RATIO ENDPOINTS
    // =========================================================================
    
    public static function get_ratios($request) {
        $as_of_date = $request->get_param('date') ?: date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        $ratios = $bs['ratios'];
        
        // Add interpretations
        $ratios['interpretations'] = [
            'current_ratio' => self::interpret_current_ratio($ratios['current_ratio']),
            'quick_ratio' => self::interpret_quick_ratio($ratios['quick_ratio']),
            'debt_to_equity' => self::interpret_debt_to_equity($ratios['debt_to_equity']),
            'working_capital' => self::interpret_working_capital($ratios['working_capital']),
        ];
        
        return SF_Response::success([
            'as_of_date' => $as_of_date,
            'ratios' => $ratios,
        ]);
    }
    
    public static function get_ratios_trend($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $months = intval($request->get_param('months') ?: 12);
        
        $trend = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                snapshot_date,
                snapshot_name,
                current_ratio,
                quick_ratio,
                debt_to_equity,
                working_capital,
                total_assets,
                total_liabilities,
                total_equity
             FROM {$wpdb->prefix}sf_balance_sheet_snapshots
             WHERE tenant_id = %d
             ORDER BY snapshot_date DESC
             LIMIT %d",
            $t, $months
        ));
        
        return SF_Response::success([
            'months' => $months,
            'trend' => array_reverse($trend),
        ]);
    }
    
    /**
     * Interpret current ratio
     */
    private static function interpret_current_ratio($ratio) {
        if ($ratio === null) return 'Insufficient data';
        if ($ratio >= 2) return 'Strong liquidity position';
        if ($ratio >= 1.5) return 'Good liquidity position';
        if ($ratio >= 1) return 'Adequate liquidity';
        return 'Potential liquidity concerns';
    }
    
    /**
     * Interpret quick ratio
     */
    private static function interpret_quick_ratio($ratio) {
        if ($ratio === null) return 'Insufficient data';
        if ($ratio >= 1) return 'Strong ability to meet short-term obligations';
        if ($ratio >= 0.5) return 'Adequate quick liquidity';
        return 'May struggle with immediate obligations';
    }
    
    /**
     * Interpret debt to equity
     */
    private static function interpret_debt_to_equity($ratio) {
        if ($ratio === null) return 'Insufficient data';
        if ($ratio < 0.5) return 'Conservative leverage, low risk';
        if ($ratio < 1) return 'Moderate leverage';
        if ($ratio < 2) return 'Significant leverage';
        return 'High leverage, increased financial risk';
    }
    
    /**
     * Interpret working capital
     */
    private static function interpret_working_capital($wc) {
        if ($wc === null) return 'Insufficient data';
        if ($wc > 0) return 'Positive working capital - can meet short-term obligations';
        if ($wc == 0) return 'Working capital at break-even';
        return 'Negative working capital - may face liquidity issues';
    }
    
    // =========================================================================
    // ACCOUNT MAPPING ENDPOINTS
    // =========================================================================
    
    public static function get_account_mappings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $mappings = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bs_account_mappings 
             WHERE tenant_id = %d ORDER BY display_order, bs_section, bs_subsection",
            $t
        ));
        
        // Group by section
        $grouped = [
            'assets' => ['current' => [], 'non_current' => []],
            'liabilities' => ['current' => [], 'non_current' => []],
            'equity' => [],
        ];
        
        foreach ($mappings as $m) {
            if ($m->bs_section === 'equity') {
                $grouped['equity'][] = $m;
            } else {
                $subsection = $m->is_current ? 'current' : 'non_current';
                $grouped[$m->bs_section][$subsection][] = $m;
            }
        }
        
        return SF_Response::success([
            'mappings' => $mappings,
            'grouped' => $grouped,
        ]);
    }
    
    public static function update_account_mappings($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        if (!isset($data['mappings']) || !is_array($data['mappings'])) {
            return SF_Response::validation_error([
                ['field' => 'mappings', 'code' => 'REQUIRED', 'message' => 'Mappings array is required']
            ]);
        }
        
        foreach ($data['mappings'] as $mapping) {
            if (isset($mapping['id'])) {
                $wpdb->update($wpdb->prefix . 'sf_bs_account_mappings', [
                    'bs_section' => $mapping['bs_section'],
                    'bs_subsection' => $mapping['bs_subsection'],
                    'bs_line_item' => $mapping['bs_line_item'],
                    'is_current' => ($mapping['is_current'] ?? true) ? 1 : 0,
                    'display_order' => intval($mapping['display_order'] ?? 0),
                    'is_active' => ($mapping['is_active'] ?? true) ? 1 : 0,
                    'updated_at' => current_time('mysql'),
                ], ['id' => $mapping['id'], 'tenant_id' => $t]);
            }
        }
        
        return SF_Response::success(null, 'Account mappings updated');
    }
    
    // =========================================================================
    // SUMMARY ENDPOINT
    // =========================================================================
    
    public static function get_summary($request) {
        $as_of_date = $request->get_param('date') ?: date('Y-m-d');
        
        $bs = SF_BalanceSheet::generate($as_of_date);
        
        // Extract key amounts
        $cash = 0;
        foreach ($bs['assets']['current'] as $item) {
            if ($item['name'] === 'Cash and Cash Equivalents') {
                $cash = $item['amount'];
                break;
            }
        }
        
        $summary = [
            'as_of_date' => $as_of_date,
            
            // Key figures
            'total_assets' => $bs['assets']['total'],
            'total_liabilities' => $bs['liabilities']['total'],
            'total_equity' => $bs['equity']['total'],
            
            // Is balanced
            'is_balanced' => $bs['is_balanced'],
            
            // Key components
            'cash' => $cash,
            'current_assets' => $bs['assets']['total_current'],
            'current_liabilities' => $bs['liabilities']['total_current'],
            
            // Key ratios
            'current_ratio' => $bs['ratios']['current_ratio'],
            'quick_ratio' => $bs['ratios']['quick_ratio'],
            'working_capital' => $bs['ratios']['working_capital'],
            'debt_to_equity' => $bs['ratios']['debt_to_equity'],
            
            // Health indicators
            'liquidity_status' => $bs['ratios']['current_ratio'] >= 1.5 ? 'healthy' : ($bs['ratios']['current_ratio'] >= 1 ? 'adequate' : 'at_risk'),
            'leverage_status' => $bs['ratios']['debt_to_equity'] < 1 ? 'low' : ($bs['ratios']['debt_to_equity'] < 2 ? 'moderate' : 'high'),
        ];
        
        return SF_Response::success($summary);
    }
}

// Register routes
add_action('rest_api_init', ['SF_BalanceSheet_API', 'register_routes']);
