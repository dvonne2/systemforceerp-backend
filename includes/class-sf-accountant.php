<?php
/**
 * SystemForce ERP - Accountant Module
 * 
 * Bank reconciliation, POS matching (Moniepoint), and cash inflow management
 * 
 * @package SystemForce_ERP
 * @version 5.3.0
 */

if (!defined('ABSPATH')) exit;

class SF_Accountant {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('wp_ajax_sf_get_pending_deposits', [$this, 'ajax_get_pending_deposits']);
        add_action('wp_ajax_sf_confirm_deposit', [$this, 'ajax_confirm_deposit']);
        add_action('wp_ajax_sf_import_pos_transactions', [$this, 'ajax_import_pos_transactions']);
        add_action('wp_ajax_sf_match_pos_transaction', [$this, 'ajax_match_pos_transaction']);
        add_action('wp_ajax_sf_get_pending_remittances', [$this, 'ajax_get_pending_remittances']);
        add_action('wp_ajax_sf_accountant_dashboard', [$this, 'ajax_get_dashboard']);
        add_action('wp_ajax_nopriv_sf_moniepoint_webhook', [$this, 'handle_moniepoint_webhook']);
    }
    
    // Legacy method (kept for compatibility)
    public static function get_pending_remittances($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT r.*, da.full_name as da_name 
             FROM {$wpdb->prefix}sf_remittances r
             INNER JOIN {$wpdb->prefix}sf_delivery_agents da ON r.da_id = da.id
             WHERE r.tenant_id = %d AND r.status = 'pending'", 
            $tenant_id
        ));
    }
    
    // Legacy method (kept for compatibility)
    public static function process_remittance($order_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $wpdb->update(
            $wpdb->prefix . 'sf_orders', 
            ['cash_status' => 'remitted', 'cash_remitted_at' => current_time('mysql')], 
            ['id' => $order_id, 'tenant_id' => $tenant_id],
            ['%s', '%s'], ['%d', '%d']
        );
        SF_Audit::log('remittance_processed', "Order #$order_id payment processed", $order_id, $tenant_id);
    }
    
    /**
     * Confirm bank deposit
     */
    public static function confirm_deposit($deposit_id, $actual_amount = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $deposit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_expected_deposits WHERE id = %d AND tenant_id = %d",
            $deposit_id, $tenant_id
        ));
        
        if (!$deposit) return false;
        
        $actual = $actual_amount ?? $deposit->amount;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_bank_expected_deposits',
            [
                'status' => 'confirmed',
                'actual_amount' => $actual,
                'discrepancy' => $actual - $deposit->amount,
                'confirmed_by' => get_current_user_id(),
                'confirmed_at' => current_time('mysql')
            ],
            ['id' => $deposit_id],
            ['%s', '%f', '%f', '%d', '%s'],
            ['%d']
        );
        
        // Record cash inflow
        $wpdb->insert(
            $wpdb->prefix . 'sf_cash_inflows',
            [
                'tenant_id' => $tenant_id,
                'source_type' => 'bank_deposit',
                'source_id' => $deposit_id,
                'amount' => $actual,
                'payment_method' => 'transfer',
                'reference' => $deposit->reference ?? '',
                'recorded_by' => get_current_user_id()
            ],
            ['%d', '%s', '%d', '%f', '%s', '%s', '%d']
        );
        
        do_action('sf_deposit_confirmed', $deposit_id, $tenant_id);
        do_action('sf_cash_inflow', $actual, $tenant_id);
        
        return true;
    }
    
    /**
     * Import POS transactions
     */
    public function import_pos_transactions($transactions, $tenant_id) {
        global $wpdb;
        $imported = 0;
        
        foreach ($transactions as $tx) {
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sf_pos_transactions WHERE tenant_id = %d AND transaction_reference = %s",
                $tenant_id, $tx['reference']
            ));
            
            if ($exists) continue;
            
            $wpdb->insert(
                $wpdb->prefix . 'sf_pos_transactions',
                [
                    'tenant_id' => $tenant_id,
                    'terminal_id' => $tx['terminal_id'] ?? '',
                    'transaction_reference' => $tx['reference'],
                    'amount' => (float) $tx['amount'],
                    'fee' => (float) ($tx['fee'] ?? 0),
                    'net_amount' => (float) $tx['amount'] - (float) ($tx['fee'] ?? 0),
                    'transaction_type' => $tx['type'] ?? 'payment',
                    'status' => $tx['status'] ?? 'success',
                    'provider' => 'moniepoint',
                    'provider_data' => json_encode($tx),
                    'transaction_date' => $tx['date'],
                    'match_status' => 'pending'
                ],
                ['%d', '%s', '%s', '%f', '%f', '%f', '%s', '%s', '%s', '%s', '%s', '%s']
            );
            $imported++;
        }
        
        return ['imported' => $imported];
    }
    
    /**
     * Match POS transaction to order
     */
    public function match_pos_transaction($transaction_id, $order_id, $tenant_id) {
        global $wpdb;
        
        $wpdb->update(
            $wpdb->prefix . 'sf_pos_transactions',
            ['order_id' => $order_id, 'match_status' => 'matched', 'matched_at' => current_time('mysql')],
            ['id' => $transaction_id, 'tenant_id' => $tenant_id],
            ['%d', '%s', '%s'], ['%d', '%d']
        );
        
        do_action('sf_pos_transaction_matched', $transaction_id, $tenant_id);
        return true;
    }
    
    /**
     * Get dashboard data
     */
    public function get_dashboard($tenant_id) {
        global $wpdb;
        
        $pending_remittances = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(expected_amount), 0) as total
             FROM {$wpdb->prefix}sf_remittances WHERE tenant_id = %d AND status = 'pending'",
            $tenant_id
        ));
        
        $pending_deposits = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total
             FROM {$wpdb->prefix}sf_bank_expected_deposits WHERE tenant_id = %d AND status = 'pending'",
            $tenant_id
        ));
        
        $unmatched_pos = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total
             FROM {$wpdb->prefix}sf_pos_transactions WHERE tenant_id = %d AND match_status = 'pending'",
            $tenant_id
        ));
        
        $overdue = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total
             FROM {$wpdb->prefix}sf_cash_tracking WHERE tenant_id = %d AND status = 'pending_remit' AND is_overdue = 1",
            $tenant_id
        ));
        
        $today = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_inflows WHERE tenant_id = %d AND DATE(created_at) = CURDATE()",
            $tenant_id
        ));
        
        return [
            'remittances' => ['count' => (int)$pending_remittances->count, 'total' => (float)$pending_remittances->total],
            'deposits' => ['count' => (int)$pending_deposits->count, 'total' => (float)$pending_deposits->total],
            'pos' => ['count' => (int)$unmatched_pos->count, 'total' => (float)$unmatched_pos->total],
            'overdue' => ['count' => (int)$overdue->count, 'total' => (float)$overdue->total],
            'today_inflows' => (float)$today
        ];
    }
    
    public function handle_moniepoint_webhook() {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data) wp_send_json_error(__('Invalid payload', 'systemforce-erp'));
        
        global $wpdb;
        $terminal = $wpdb->get_row($wpdb->prepare(
            "SELECT tenant_id FROM {$wpdb->prefix}sf_pos_terminals WHERE terminal_id = %s",
            $data['terminal_id'] ?? ''
        ));
        
        if ($terminal) {
            $this->import_pos_transactions([$data], $terminal->tenant_id);
        }
        
        wp_send_json_success();
    }
    
    // AJAX Handlers
    public function ajax_get_pending_deposits() {
        check_ajax_referer('sf_nonce', 'nonce');
        global $wpdb;
        $deposits = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_expected_deposits WHERE tenant_id = %d AND status = 'pending'",
            SF_Tenant::get_current_tenant_id()
        ));
        wp_send_json_success($deposits);
    }
    
    public function ajax_confirm_deposit() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_accountant') && !current_user_can('sf_finance_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $deposit_id = (int) $_POST['deposit_id'];
        $actual_amount = abs((float) $_POST['actual_amount']);
        
        if ($deposit_id <= 0) {
            wp_send_json_error(__('Invalid deposit ID', 'systemforce-erp'));
        }
        
        $result = self::confirm_deposit($deposit_id, $actual_amount);
        $result ? wp_send_json_success() : wp_send_json_error(__('Failed to confirm deposit', 'systemforce-erp'));
    }
    
    public function ajax_import_pos_transactions() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_accountant') && !current_user_can('sf_finance_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $txs = SF_Validator::safe_json_decode(stripslashes($_POST['transactions'] ?? ''), []);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error(__('Invalid JSON format for transactions', 'systemforce-erp'));
        }
        
        if (!is_array($txs)) {
            wp_send_json_error(__('Transactions must be an array', 'systemforce-erp'));
        }
        
        $result = $this->import_pos_transactions($txs, SF_Tenant::get_current_tenant_id());
        wp_send_json_success($result);
    }
    
    public function ajax_match_pos_transaction() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_accountant') && !current_user_can('sf_finance_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        $transaction_id = (int) $_POST['transaction_id'];
        $order_id = (int) $_POST['order_id'];
        
        if ($transaction_id <= 0 || $order_id <= 0) {
            wp_send_json_error(__('Invalid transaction or order ID', 'systemforce-erp'));
        }
        
        $this->match_pos_transaction($transaction_id, $order_id, SF_Tenant::get_current_tenant_id());
        wp_send_json_success();
    }
    
    public function ajax_get_pending_remittances() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_accountant') && !current_user_can('sf_finance_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        wp_send_json_success(self::get_pending_remittances());
    }
    
    public function ajax_get_dashboard() {
        check_ajax_referer('sf_nonce', 'nonce');
        
        if (!current_user_can('sf_accountant') && !current_user_can('sf_finance_manager')) {
            wp_send_json_error(__('Permission denied', 'systemforce-erp'));
        }
        
        wp_send_json_success($this->get_dashboard(SF_Tenant::get_current_tenant_id()));
    }
}

SF_Accountant::get_instance();
