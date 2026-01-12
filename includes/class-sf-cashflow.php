<?php
/**
 * SystemForce ERP - Cash Flow Statement Engine
 * 
 * Handles:
 * - Operating/Investing/Financing cash flow
 * - Cash runway tracker
 * - Cash gap analysis (COD-specific)
 * - Burn rate calculation
 */

if (!defined('ABSPATH')) exit;

class SF_CashFlow {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'CF') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // CASH FLOW STATEMENT GENERATION
    // =========================================================================
    
    /**
     * Generate Cash Flow Statement for a period
     */
    public static function generate_statement($period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Initialize statement structure
        $cf = [
            'period_start' => $period_start,
            'period_end' => $period_end,
            'generated_at' => current_time('mysql'),
            
            // Opening/Closing Cash
            'opening_cash' => 0,
            'closing_cash' => 0,
            
            // Operating Activities
            'operating' => [
                'inflows' => [],
                'outflows' => [],
                'total_inflows' => 0,
                'total_outflows' => 0,
                'net' => 0,
            ],
            
            // Investing Activities
            'investing' => [
                'inflows' => [],
                'outflows' => [],
                'total_inflows' => 0,
                'total_outflows' => 0,
                'net' => 0,
            ],
            
            // Financing Activities
            'financing' => [
                'inflows' => [],
                'outflows' => [],
                'total_inflows' => 0,
                'total_outflows' => 0,
                'net' => 0,
            ],
            
            // Net Change
            'net_change' => 0,
            
            // COD Metrics
            'cod_metrics' => [],
            
            // Runway & Burn Rate
            'runway' => [],
            
            // Cash Gap
            'cash_gap' => [],
        ];
        
        // =====================================================
        // GET OPENING CASH BALANCE
        // =====================================================
        $cf['opening_cash'] = self::get_cash_balance(date('Y-m-d', strtotime($period_start . ' -1 day')), $t);
        
        // =====================================================
        // OPERATING ACTIVITIES - INFLOWS
        // =====================================================
        
        // COD Collections from delivered orders
        $cod_collections = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Bank transfers/deposits received
        $bank_deposits = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'operating' AND direction = 'inflow'
             AND category = 'bank_deposit' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Invoice payments received
        $invoice_payments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(ip.amount), 0) FROM {$wpdb->prefix}sf_invoice_payments ip
             JOIN {$wpdb->prefix}sf_invoices i ON ip.invoice_id = i.id
             WHERE i.tenant_id = %d AND ip.status = 'confirmed'
             AND ip.payment_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Other operating inflows from ledger
        $other_op_inflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'operating' AND direction = 'inflow'
             AND category NOT IN ('cod_collection', 'bank_deposit', 'invoice_payment')
             AND status = 'confirmed' AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $cf['operating']['inflows'] = [
            ['name' => 'COD Collections', 'amount' => floatval($cod_collections)],
            ['name' => 'Invoice Payments', 'amount' => floatval($invoice_payments)],
            ['name' => 'Bank Deposits', 'amount' => floatval($bank_deposits)],
            ['name' => 'Other Operating Income', 'amount' => floatval($other_op_inflows)],
        ];
        
        $cf['operating']['total_inflows'] = floatval($cod_collections) + floatval($invoice_payments) + 
            floatval($bank_deposits) + floatval($other_op_inflows);
        
        // =====================================================
        // OPERATING ACTIVITIES - OUTFLOWS
        // =====================================================
        
        // DA Fees paid
        $da_payments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(da_fee), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Telesales commissions
        $telesales_payments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(telesales_commission), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status IN ('delivered', 'completed')
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Ad spend from channel margins
        $marketing_payments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(ad_spend), 0) FROM {$wpdb->prefix}sf_channel_margins
             WHERE tenant_id = %d AND period_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Get other operating outflows from transactions table
        $supplier_payments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'operating' AND direction = 'outflow'
             AND category = 'supplier_payment' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $staff_payments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'operating' AND direction = 'outflow'
             AND category IN ('payroll', 'staff_payment') AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $rent_utilities = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'operating' AND direction = 'outflow'
             AND category IN ('rent', 'utilities') AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $other_op_outflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'operating' AND direction = 'outflow'
             AND category NOT IN ('da_payment', 'telesales', 'marketing', 'supplier_payment', 
                                  'payroll', 'staff_payment', 'rent', 'utilities')
             AND status = 'confirmed' AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $cf['operating']['outflows'] = [
            ['name' => 'Supplier Payments', 'amount' => floatval($supplier_payments)],
            ['name' => 'DA Fees', 'amount' => floatval($da_payments)],
            ['name' => 'Telesales Commissions', 'amount' => floatval($telesales_payments)],
            ['name' => 'Marketing/Advertising', 'amount' => floatval($marketing_payments)],
            ['name' => 'Staff Payments', 'amount' => floatval($staff_payments)],
            ['name' => 'Rent & Utilities', 'amount' => floatval($rent_utilities)],
            ['name' => 'Other Operating Expenses', 'amount' => floatval($other_op_outflows)],
        ];
        
        $cf['operating']['total_outflows'] = floatval($supplier_payments) + floatval($da_payments) + 
            floatval($telesales_payments) + floatval($marketing_payments) + floatval($staff_payments) + 
            floatval($rent_utilities) + floatval($other_op_outflows);
        
        $cf['operating']['net'] = $cf['operating']['total_inflows'] - $cf['operating']['total_outflows'];
        
        // =====================================================
        // INVESTING ACTIVITIES
        // =====================================================
        
        // Equipment purchases
        $equipment_purchases = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'investing' AND direction = 'outflow'
             AND category = 'equipment' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Inventory purchases (from POs)
        $inventory_purchases = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_amount_ngn), 0) FROM {$wpdb->prefix}sf_purchase_orders
             WHERE tenant_id = %d AND status = 'received' AND payment_status = 'paid'
             AND received_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Equipment sales
        $equipment_sales = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'investing' AND direction = 'inflow'
             AND status = 'confirmed' AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $cf['investing']['inflows'] = [
            ['name' => 'Sale of Equipment', 'amount' => floatval($equipment_sales)],
        ];
        
        $cf['investing']['outflows'] = [
            ['name' => 'Purchase of Equipment', 'amount' => floatval($equipment_purchases)],
            ['name' => 'Purchase of Inventory', 'amount' => floatval($inventory_purchases)],
        ];
        
        $cf['investing']['total_inflows'] = floatval($equipment_sales);
        $cf['investing']['total_outflows'] = floatval($equipment_purchases) + floatval($inventory_purchases);
        $cf['investing']['net'] = $cf['investing']['total_inflows'] - $cf['investing']['total_outflows'];
        
        // =====================================================
        // FINANCING ACTIVITIES
        // =====================================================
        
        // Owner contributions
        $owner_contributions = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'financing' AND direction = 'inflow'
             AND category = 'owner_contribution' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Loan proceeds
        $loan_proceeds = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'financing' AND direction = 'inflow'
             AND category = 'loan' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Owner withdrawals
        $owner_withdrawals = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'financing' AND direction = 'outflow'
             AND category = 'owner_withdrawal' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Loan repayments
        $loan_repayments = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND flow_type = 'financing' AND direction = 'outflow'
             AND category = 'loan_repayment' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $cf['financing']['inflows'] = [
            ['name' => 'Owner Contributions', 'amount' => floatval($owner_contributions)],
            ['name' => 'Loan Proceeds', 'amount' => floatval($loan_proceeds)],
        ];
        
        $cf['financing']['outflows'] = [
            ['name' => 'Owner Withdrawals', 'amount' => floatval($owner_withdrawals)],
            ['name' => 'Loan Repayments', 'amount' => floatval($loan_repayments)],
        ];
        
        $cf['financing']['total_inflows'] = floatval($owner_contributions) + floatval($loan_proceeds);
        $cf['financing']['total_outflows'] = floatval($owner_withdrawals) + floatval($loan_repayments);
        $cf['financing']['net'] = $cf['financing']['total_inflows'] - $cf['financing']['total_outflows'];
        
        // =====================================================
        // NET CHANGE & CLOSING CASH
        // =====================================================
        
        $cf['net_change'] = $cf['operating']['net'] + $cf['investing']['net'] + $cf['financing']['net'];
        $cf['closing_cash'] = $cf['opening_cash'] + $cf['net_change'];
        
        // =====================================================
        // COD METRICS
        // =====================================================
        $cf['cod_metrics'] = self::calculate_cod_metrics($period_start, $period_end, $t);
        
        // =====================================================
        // RUNWAY & BURN RATE
        // =====================================================
        $cf['runway'] = self::calculate_runway($cf['closing_cash'], $period_start, $period_end, $t);
        
        // =====================================================
        // CASH GAP ANALYSIS
        // =====================================================
        $cf['cash_gap'] = self::calculate_cash_gap($period_start, $period_end, $t);
        
        return $cf;
    }
    
    /**
     * Get cash balance as of a date
     */
    public static function get_cash_balance($date, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Try to get from daily cash position
        $position = $wpdb->get_var($wpdb->prepare(
            "SELECT closing_balance FROM {$wpdb->prefix}sf_cash_position
             WHERE tenant_id = %d AND position_date <= %s
             ORDER BY position_date DESC LIMIT 1",
            $t, $date
        ));
        
        if ($position !== null) {
            return floatval($position);
        }
        
        // Calculate from bank accounts in ledger
        $cash_accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_ledger_accounts
             WHERE tenant_id = %d AND account_type = 'asset' 
             AND (account_code LIKE '11%' OR account_name LIKE '%Cash%' OR account_name LIKE '%Bank%')",
            $t
        ));
        
        if (empty($cash_accounts)) {
            return 0;
        }
        
        $account_ids = array_column($cash_accounts, 'id');
        $placeholders = implode(',', array_fill(0, count($account_ids), '%d'));
        
        $params = array_merge([$t], $account_ids, [$date]);
        
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(jl.debit_amount) - SUM(jl.credit_amount), 0)
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_journal_entries je ON jl.entry_id = je.id
             WHERE je.tenant_id = %d AND jl.account_id IN ($placeholders)
             AND je.status = 'posted' AND je.entry_date <= %s",
            $params
        ));
        
        return floatval($balance);
    }
    
    // =========================================================================
    // COD-SPECIFIC METRICS
    // =========================================================================
    
    /**
     * Calculate COD collection metrics
     */
    public static function calculate_cod_metrics($period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Orders delivered
        $delivered = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as value
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Orders collected (paid)
        $collected = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as value
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Orders returned
        $returned = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as value
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'returned'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // DA cash held (unremitted)
        $da_cash_held = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_amount - COALESCE(da_fee, 0)), 0)
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND da_remittance_status != 'remitted'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Average collection days
        $avg_collection_days = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(DATEDIFF(updated_at, created_at))
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Collection rate
        $collection_rate = $delivered->value > 0 
            ? round(($collected->value / $delivered->value) * 100, 2) 
            : 0;
        
        // Pending collections
        $pending = floatval($delivered->value) - floatval($collected->value);
        
        return [
            'orders_delivered' => intval($delivered->count),
            'cod_value_delivered' => floatval($delivered->value),
            'orders_collected' => intval($collected->count),
            'cod_value_collected' => floatval($collected->value),
            'orders_returned' => intval($returned->count),
            'returns_value' => floatval($returned->value),
            'cod_pending' => $pending,
            'da_cash_held' => floatval($da_cash_held),
            'collection_rate' => $collection_rate,
            'avg_collection_days' => round(floatval($avg_collection_days), 1),
            'delivery_success_rate' => $delivered->count > 0 
                ? round((($delivered->count - $returned->count) / $delivered->count) * 100, 2) 
                : 0,
        ];
    }
    
    /**
     * Get DA cash position (unremitted amounts)
     */
    public static function get_da_cash_position($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                o.da_id,
                da.name as da_name,
                da.phone as da_phone,
                COUNT(*) as orders_pending,
                SUM(o.total_amount) as total_collected,
                SUM(o.da_fee) as total_da_fee,
                SUM(o.total_amount - COALESCE(o.da_fee, 0)) as amount_to_remit,
                MIN(o.updated_at) as oldest_collection
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_delivery_agents da ON o.da_id = da.id
             WHERE o.tenant_id = %d 
             AND o.status = 'delivered' 
             AND o.payment_status = 'paid'
             AND (o.da_remittance_status IS NULL OR o.da_remittance_status != 'remitted')
             GROUP BY o.da_id
             ORDER BY amount_to_remit DESC",
            $t
        ));
    }
    
    // =========================================================================
    // BURN RATE & RUNWAY
    // =========================================================================
    
    /**
     * Calculate burn rate and runway
     */
    public static function calculate_runway($current_cash, $period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Calculate period length in days
        $period_days = max(1, (strtotime($period_end) - strtotime($period_start)) / 86400);
        
        // Get total outflows in period
        $total_outflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND direction = 'outflow' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Add order-based expenses
        $order_expenses = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(da_fee + COALESCE(telesales_commission, 0)), 0)
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $gross_burn = floatval($total_outflows) + floatval($order_expenses);
        
        // Get total inflows
        $total_inflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND direction = 'inflow' AND status = 'confirmed'
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Add COD collections
        $cod_inflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $total_inflows = floatval($total_inflows) + floatval($cod_inflows);
        
        // Net burn
        $net_burn = $gross_burn - $total_inflows;
        
        // Daily rates
        $daily_gross_burn = $gross_burn / $period_days;
        $daily_net_burn = $net_burn / $period_days;
        
        // Weekly/Monthly rates
        $weekly_gross_burn = $daily_gross_burn * 7;
        $monthly_gross_burn = $daily_gross_burn * 30;
        $weekly_net_burn = $daily_net_burn * 7;
        $monthly_net_burn = $daily_net_burn * 30;
        
        // Runway calculations
        $runway_days_gross = $daily_gross_burn > 0 ? floor($current_cash / $daily_gross_burn) : 999;
        $runway_days_net = $daily_net_burn > 0 ? floor($current_cash / $daily_net_burn) : 999;
        
        // If net burn is negative (profitable), runway is infinite
        if ($daily_net_burn <= 0) {
            $runway_days_net = 999;
        }
        
        return [
            'current_cash' => $current_cash,
            
            // Burn rates
            'gross_burn' => [
                'period' => $gross_burn,
                'daily' => round($daily_gross_burn, 2),
                'weekly' => round($weekly_gross_burn, 2),
                'monthly' => round($monthly_gross_burn, 2),
            ],
            'net_burn' => [
                'period' => $net_burn,
                'daily' => round($daily_net_burn, 2),
                'weekly' => round($weekly_net_burn, 2),
                'monthly' => round($monthly_net_burn, 2),
            ],
            
            // Revenue
            'revenue_collected' => $total_inflows,
            
            // Runway at gross burn (worst case)
            'runway_gross' => [
                'days' => min(999, $runway_days_gross),
                'weeks' => min(999, floor($runway_days_gross / 7)),
                'months' => min(99, round($runway_days_gross / 30, 1)),
            ],
            
            // Runway at net burn (realistic)
            'runway_net' => [
                'days' => min(999, $runway_days_net),
                'weeks' => min(999, floor($runway_days_net / 7)),
                'months' => min(99, round($runway_days_net / 30, 1)),
            ],
            
            // Profitability indicator
            'is_profitable' => $net_burn <= 0,
            'profit_loss' => -$net_burn, // Positive = profit
        ];
    }
    
    /**
     * Get burn rate trend
     */
    public static function get_burn_rate_trend($months = 6, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $trend = [];
        
        for ($i = $months - 1; $i >= 0; $i--) {
            $date = strtotime("-$i months");
            $month_start = date('Y-m-01', $date);
            $month_end = date('Y-m-t', $date);
            
            // Get cash at end of month
            $closing_cash = self::get_cash_balance($month_end, $t);
            
            // Calculate burn for that month
            $runway = self::calculate_runway($closing_cash, $month_start, $month_end, $t);
            
            $trend[] = [
                'month' => date('M Y', $date),
                'year' => intval(date('Y', $date)),
                'month_num' => intval(date('m', $date)),
                'closing_cash' => $closing_cash,
                'gross_burn' => $runway['gross_burn']['period'],
                'net_burn' => $runway['net_burn']['period'],
                'monthly_burn_rate' => $runway['net_burn']['monthly'],
                'runway_months' => $runway['runway_net']['months'],
                'is_profitable' => $runway['is_profitable'],
            ];
        }
        
        return $trend;
    }
    
    // =========================================================================
    // CASH GAP ANALYSIS (COD-Specific)
    // =========================================================================
    
    /**
     * Calculate cash gap metrics
     */
    public static function calculate_cash_gap($period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Order to Cash Days (Order created → Cash collected)
        $order_to_cash = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(DATEDIFF(updated_at, created_at))
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Inventory Days (Purchase → Sale)
        $inventory_days = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(DATEDIFF(o.created_at, po.received_date))
             FROM {$wpdb->prefix}sf_orders o
             JOIN {$wpdb->prefix}sf_order_items oi ON o.id = oi.order_id
             JOIN {$wpdb->prefix}sf_purchase_order_items poi ON oi.product_id = poi.product_id
             JOIN {$wpdb->prefix}sf_purchase_orders po ON poi.po_id = po.id
             WHERE o.tenant_id = %d AND o.status = 'delivered'
             AND DATE(o.updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 30; // Default 30 days
        
        // Payable Days (How long we take to pay suppliers)
        $payable_days = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(DATEDIFF(payment_date, po_date))
             FROM {$wpdb->prefix}sf_purchase_orders
             WHERE tenant_id = %d AND payment_status = 'paid'
             AND received_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 14; // Default 14 days
        
        // Cash Conversion Cycle = Inventory Days + Receivable Days - Payable Days
        // For COD, Receivable Days = Order to Cash Days
        $cash_conversion_cycle = floatval($inventory_days) + floatval($order_to_cash) - floatval($payable_days);
        
        // Daily operating expense
        $period_days = max(1, (strtotime($period_end) - strtotime($period_start)) / 86400);
        
        $daily_opex = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(da_fee + COALESCE(telesales_commission, 0)), 0) / %d
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $period_days, $t, $period_start, $period_end
        )) ?: 0;
        
        // Add marketing
        $daily_marketing = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(ad_spend), 0) / %d
             FROM {$wpdb->prefix}sf_channel_margins
             WHERE tenant_id = %d AND period_date BETWEEN %s AND %s",
            $period_days, $t, $period_start, $period_end
        )) ?: 0;
        
        $daily_expenses = floatval($daily_opex) + floatval($daily_marketing);
        
        // Cash Gap Amount = Days × Daily Expenses
        $cash_gap_amount = $cash_conversion_cycle * $daily_expenses;
        
        // Working Capital needed
        $working_capital_needed = max(0, $cash_gap_amount);
        
        // Cash in transit (delivered but not deposited)
        $cash_in_transit = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_amount), 0)
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'paid'
             AND (da_remittance_status IS NULL OR da_remittance_status != 'deposited')",
            $t
        )) ?: 0;
        
        return [
            // Cycle Times
            'order_to_cash_days' => round(floatval($order_to_cash), 1),
            'inventory_days' => round(floatval($inventory_days), 1),
            'payable_days' => round(floatval($payable_days), 1),
            'cash_conversion_cycle' => round($cash_conversion_cycle, 1),
            
            // Gap Amounts
            'daily_expenses' => round($daily_expenses, 2),
            'cash_gap_amount' => round($cash_gap_amount, 2),
            'working_capital_needed' => round($working_capital_needed, 2),
            
            // Cash Status
            'cash_in_transit' => floatval($cash_in_transit),
            
            // Analysis
            'gap_status' => $cash_conversion_cycle < 0 ? 'positive' : ($cash_conversion_cycle < 7 ? 'healthy' : 'needs_attention'),
            'recommendation' => self::get_cash_gap_recommendation($cash_conversion_cycle, $working_capital_needed),
        ];
    }
    
    /**
     * Get recommendation based on cash gap
     */
    private static function get_cash_gap_recommendation($cycle_days, $working_capital) {
        if ($cycle_days < 0) {
            return 'Excellent! You collect cash before you need to pay suppliers.';
        } elseif ($cycle_days < 3) {
            return 'Healthy cash cycle. COD collections are keeping pace with expenses.';
        } elseif ($cycle_days < 7) {
            return 'Consider reducing delivery times or negotiating longer supplier terms.';
        } else {
            $formatted = number_format($working_capital);
            return "Cash gap of {$cycle_days} days requires ₦{$formatted} working capital. Focus on faster collections.";
        }
    }
    
    // =========================================================================
    // CASH TRANSACTIONS
    // =========================================================================
    
    /**
     * Record a cash transaction
     */
    public static function record_transaction($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $ref = self::generate_ref('CT');
        
        $wpdb->insert($wpdb->prefix . 'sf_cash_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $data['date'] ?? date('Y-m-d'),
            'transaction_time' => $data['time'] ?? current_time('mysql'),
            'flow_type' => $data['flow_type'],
            'category' => $data['category'],
            'subcategory' => $data['subcategory'] ?? null,
            'direction' => $data['direction'],
            'amount' => floatval($data['amount']),
            'source_type' => $data['source_type'] ?? null,
            'source_id' => $data['source_id'] ?? null,
            'source_ref' => $data['source_ref'] ?? null,
            'bank_account_id' => $data['bank_account_id'] ?? null,
            'payment_method' => $data['payment_method'] ?? null,
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'journal_entry_id' => $data['journal_entry_id'] ?? null,
            'status' => $data['status'] ?? 'confirmed',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $id = $wpdb->insert_id;
        
        // Update daily cash position
        self::update_daily_position($data['date'] ?? date('Y-m-d'), $t);
        
        return [
            'transaction_id' => $id,
            'transaction_ref' => $ref,
        ];
    }
    
    /**
     * Update daily cash position
     */
    public static function update_daily_position($date, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get previous day's closing balance
        $prev_closing = $wpdb->get_var($wpdb->prepare(
            "SELECT closing_balance FROM {$wpdb->prefix}sf_cash_position
             WHERE tenant_id = %d AND position_date < %s
             ORDER BY position_date DESC LIMIT 1",
            $t, $date
        )) ?: 0;
        
        // Calculate today's flows from transactions
        $inflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND direction = 'inflow' AND status = 'confirmed'
             AND transaction_date = %s",
            $t, $date
        )) ?: 0;
        
        $outflows = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND direction = 'outflow' AND status = 'confirmed'
             AND transaction_date = %s",
            $t, $date
        )) ?: 0;
        
        // Add COD flows
        $cod = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered,
                COUNT(CASE WHEN status = 'returned' THEN 1 END) as returned,
                COALESCE(SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END), 0) as delivered_value,
                COALESCE(SUM(CASE WHEN status = 'delivered' AND payment_status = 'paid' THEN total_amount ELSE 0 END), 0) as collected_value
             FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND DATE(updated_at) = %s",
            $t, $date
        ));
        
        $total_inflows = floatval($inflows) + floatval($cod->collected_value);
        $net_change = $total_inflows - floatval($outflows);
        $closing = floatval($prev_closing) + $net_change;
        
        $collection_rate = $cod->delivered_value > 0 
            ? round(($cod->collected_value / $cod->delivered_value) * 100, 2) 
            : 0;
        
        $wpdb->replace($wpdb->prefix . 'sf_cash_position', [
            'tenant_id' => $t,
            'position_date' => $date,
            'opening_balance' => floatval($prev_closing),
            'closing_balance' => $closing,
            'cod_collections' => floatval($cod->collected_value),
            'bank_deposits' => floatval($inflows),
            'total_inflows' => $total_inflows,
            'total_outflows' => floatval($outflows),
            'net_change' => $net_change,
            'orders_delivered' => intval($cod->delivered),
            'orders_returned' => intval($cod->returned),
            'cod_value_delivered' => floatval($cod->delivered_value),
            'cod_value_collected' => floatval($cod->collected_value),
            'collection_rate' => $collection_rate,
            'updated_at' => current_time('mysql'),
        ]);
        
        return $closing;
    }
    
    // =========================================================================
    // FORECASTING
    // =========================================================================
    
    /**
     * Create cash forecast
     */
    public static function create_forecast($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $forecast_days = (strtotime($data['forecast_end']) - strtotime($data['forecast_start'])) / 86400;
        
        // Get current runway metrics to base projections on
        $current = self::calculate_runway(
            $data['starting_cash'],
            date('Y-m-d', strtotime('-30 days')),
            date('Y-m-d'),
            $t
        );
        
        // Default projections based on current rates
        $daily_rate = $current['gross_burn']['daily'];
        $daily_revenue = $current['revenue_collected'] / 30;
        
        $projected_outflows = $forecast_days * $daily_rate;
        $projected_inflows = $forecast_days * $daily_revenue;
        $projected_ending = $data['starting_cash'] + $projected_inflows - $projected_outflows;
        
        $wpdb->insert($wpdb->prefix . 'sf_cash_forecasts', [
            'tenant_id' => $t,
            'forecast_name' => sanitize_text_field($data['name'] ?? 'Cash Forecast'),
            'created_date' => date('Y-m-d'),
            'forecast_start' => $data['forecast_start'],
            'forecast_end' => $data['forecast_end'],
            'forecast_days' => $forecast_days,
            'starting_cash' => floatval($data['starting_cash']),
            'projected_revenue' => $data['projected_revenue'] ?? $projected_inflows,
            'projected_collections' => $data['projected_collections'] ?? ($projected_inflows * 0.95),
            'projected_cogs' => $data['projected_cogs'] ?? ($projected_outflows * 0.4),
            'projected_da_fees' => $data['projected_da_fees'] ?? ($projected_outflows * 0.15),
            'projected_marketing' => $data['projected_marketing'] ?? ($projected_outflows * 0.2),
            'projected_payroll' => $data['projected_payroll'] ?? ($projected_outflows * 0.15),
            'projected_rent' => $data['projected_rent'] ?? ($projected_outflows * 0.05),
            'projected_other' => $data['projected_other'] ?? ($projected_outflows * 0.05),
            'projected_ending_cash' => $data['projected_ending_cash'] ?? $projected_ending,
            'projected_minimum_cash' => $data['projected_minimum_cash'] ?? ($projected_ending * 0.5),
            'projected_shortfall' => max(0, 0 - $projected_ending),
            'assumptions' => json_encode($data['assumptions'] ?? [
                'based_on_last_30_days' => true,
                'collection_rate' => 95,
                'growth_rate' => 0,
            ]),
            'status' => 'draft',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id;
    }
    
    /**
     * Get forecasts
     */
    public static function get_forecasts($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['status'])) {
            $where .= " AND status = %s";
            $params[] = $filters['status'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_forecasts 
             $where ORDER BY created_date DESC",
            $params
        ));
    }
    
    // =========================================================================
    // SNAPSHOTS
    // =========================================================================
    
    /**
     * Save cash flow snapshot
     */
    public static function save_snapshot($cf_data, $name = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $name = $name ?: 'Cash Flow ' . date('M Y', strtotime($cf_data['period_start']));
        
        $wpdb->replace($wpdb->prefix . 'sf_cashflow_snapshots', [
            'tenant_id' => $t,
            'snapshot_name' => $name,
            'period_type' => $cf_data['period_type'] ?? 'custom',
            'period_start' => $cf_data['period_start'],
            'period_end' => $cf_data['period_end'],
            'opening_cash' => $cf_data['opening_cash'],
            'closing_cash' => $cf_data['closing_cash'],
            'net_change' => $cf_data['net_change'],
            
            'cash_from_sales' => $cf_data['operating']['total_inflows'],
            'net_operating_cashflow' => $cf_data['operating']['net'],
            'net_investing_cashflow' => $cf_data['investing']['net'],
            'net_financing_cashflow' => $cf_data['financing']['net'],
            
            'cod_collected' => $cf_data['cod_metrics']['cod_value_collected'] ?? 0,
            'cod_pending' => $cf_data['cod_metrics']['cod_pending'] ?? 0,
            'da_cash_held' => $cf_data['cod_metrics']['da_cash_held'] ?? 0,
            'collection_rate' => $cf_data['cod_metrics']['collection_rate'] ?? 0,
            'avg_collection_days' => $cf_data['cod_metrics']['avg_collection_days'] ?? 0,
            
            'monthly_burn_rate' => $cf_data['runway']['net_burn']['monthly'] ?? 0,
            'weekly_burn_rate' => $cf_data['runway']['net_burn']['weekly'] ?? 0,
            'daily_burn_rate' => $cf_data['runway']['net_burn']['daily'] ?? 0,
            'runway_days' => $cf_data['runway']['runway_net']['days'] ?? 0,
            'runway_months' => $cf_data['runway']['runway_net']['months'] ?? 0,
            
            'order_to_cash_days' => $cf_data['cash_gap']['order_to_cash_days'] ?? 0,
            'cash_gap_amount' => $cf_data['cash_gap']['cash_gap_amount'] ?? 0,
            'working_capital' => $cf_data['cash_gap']['working_capital_needed'] ?? 0,
            
            'status' => 'draft',
            'created_by' => get_current_user_id(),
            'updated_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id ?: $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_cashflow_snapshots 
             WHERE tenant_id = %d AND period_start = %s AND period_end = %s",
            $t, $cf_data['period_start'], $cf_data['period_end']
        ));
    }
    
    /**
     * Get snapshots
     */
    public static function get_snapshots($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['year'])) {
            $where .= " AND YEAR(period_start) = %d";
            $params[] = intval($filters['year']);
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cashflow_snapshots 
             $where ORDER BY period_start DESC",
            $params
        ));
    }
    
    // =========================================================================
    // SETTINGS
    // =========================================================================
    
    public static function get_setting($key, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$wpdb->prefix}sf_cashflow_settings 
             WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
    }
    
    public static function set_setting($key, $value, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->replace($wpdb->prefix . 'sf_cashflow_settings', [
            'tenant_id' => $t,
            'setting_key' => $key,
            'setting_value' => is_array($value) ? json_encode($value) : $value,
            'updated_at' => current_time('mysql'),
        ]);
    }
}
