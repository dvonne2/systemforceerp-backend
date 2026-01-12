<?php
/**
 * SystemForce ERP - Balance Sheet Engine
 * 
 * Generates balance sheets with:
 * - Assets (Cash, Inventory, Receivables)
 * - Liabilities (Payables, Tax owed)
 * - Equity (Owner capital, Retained earnings)
 */

if (!defined('ABSPATH')) exit;

class SF_BalanceSheet {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    // =========================================================================
    // BALANCE SHEET GENERATION
    // =========================================================================
    
    /**
     * Generate Balance Sheet as of a date
     */
    public static function generate($as_of_date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $as_of_date = $as_of_date ?: date('Y-m-d');
        
        // Initialize structure
        $bs = [
            'as_of_date' => $as_of_date,
            'generated_at' => current_time('mysql'),
            'currency' => 'NGN',
            
            // ASSETS
            'assets' => [
                'current' => [],
                'non_current' => [],
                'total_current' => 0,
                'total_non_current' => 0,
                'total' => 0,
            ],
            
            // LIABILITIES
            'liabilities' => [
                'current' => [],
                'non_current' => [],
                'total_current' => 0,
                'total_non_current' => 0,
                'total' => 0,
            ],
            
            // EQUITY
            'equity' => [
                'items' => [],
                'total' => 0,
            ],
            
            // Totals
            'total_liabilities_equity' => 0,
            'is_balanced' => false,
            'balance_difference' => 0,
            
            // Ratios
            'ratios' => [],
        ];
        
        // =====================================================
        // ASSETS
        // =====================================================
        
        // Cash and Cash Equivalents
        $cash = self::get_cash_balance($as_of_date, $t);
        $bs['assets']['current'][] = [
            'name' => 'Cash and Cash Equivalents',
            'amount' => $cash,
            'details' => self::get_cash_breakdown($as_of_date, $t),
        ];
        
        // Accounts Receivable
        $ar = self::get_accounts_receivable($as_of_date, $t);
        $bs['assets']['current'][] = [
            'name' => 'Accounts Receivable',
            'amount' => $ar['total'],
            'details' => $ar['breakdown'],
        ];
        
        // Inventory
        $inventory = self::get_inventory_value($as_of_date, $t);
        $bs['assets']['current'][] = [
            'name' => 'Inventory',
            'amount' => $inventory['total'],
            'details' => $inventory['breakdown'],
        ];
        
        // Prepaid Expenses
        $prepaid = self::get_account_balance('14%', $as_of_date, $t);
        if ($prepaid != 0) {
            $bs['assets']['current'][] = [
                'name' => 'Prepaid Expenses',
                'amount' => $prepaid,
            ];
        }
        
        // Other Current Assets
        $other_current = self::get_account_balance('15%', $as_of_date, $t);
        if ($other_current != 0) {
            $bs['assets']['current'][] = [
                'name' => 'Other Current Assets',
                'amount' => $other_current,
            ];
        }
        
        // Calculate total current assets
        $bs['assets']['total_current'] = array_sum(array_column($bs['assets']['current'], 'amount'));
        
        // Non-Current Assets
        // Property and Equipment
        $ppe = self::get_account_balance('16%', $as_of_date, $t);
        $accum_dep = self::get_account_balance('17%', $as_of_date, $t);
        
        if ($ppe != 0 || $accum_dep != 0) {
            $bs['assets']['non_current'][] = [
                'name' => 'Property and Equipment',
                'amount' => $ppe,
            ];
            $bs['assets']['non_current'][] = [
                'name' => 'Less: Accumulated Depreciation',
                'amount' => -abs($accum_dep),
            ];
        }
        
        // Intangible Assets
        $intangibles = self::get_account_balance('18%', $as_of_date, $t);
        if ($intangibles != 0) {
            $bs['assets']['non_current'][] = [
                'name' => 'Intangible Assets',
                'amount' => $intangibles,
            ];
        }
        
        // Other Non-Current Assets
        $other_noncurrent = self::get_account_balance('19%', $as_of_date, $t);
        if ($other_noncurrent != 0) {
            $bs['assets']['non_current'][] = [
                'name' => 'Other Non-Current Assets',
                'amount' => $other_noncurrent,
            ];
        }
        
        // Calculate total non-current assets
        $bs['assets']['total_non_current'] = array_sum(array_column($bs['assets']['non_current'], 'amount'));
        
        // Total Assets
        $bs['assets']['total'] = $bs['assets']['total_current'] + $bs['assets']['total_non_current'];
        
        // =====================================================
        // LIABILITIES
        // =====================================================
        
        // Accounts Payable
        $ap = self::get_accounts_payable($as_of_date, $t);
        $bs['liabilities']['current'][] = [
            'name' => 'Accounts Payable',
            'amount' => $ap['total'],
            'details' => $ap['breakdown'],
        ];
        
        // Accrued Expenses (DA fees, commissions owed)
        $accrued = self::get_accrued_expenses($as_of_date, $t);
        if ($accrued > 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'Accrued Expenses',
                'amount' => $accrued,
            ];
        }
        
        // Taxes Payable
        $taxes = self::get_taxes_payable($as_of_date, $t);
        if ($taxes['vat'] > 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'VAT Payable',
                'amount' => $taxes['vat'],
            ];
        }
        if ($taxes['wht'] > 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'WHT Payable',
                'amount' => $taxes['wht'],
            ];
        }
        if ($taxes['paye'] > 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'PAYE Payable',
                'amount' => $taxes['paye'],
            ];
        }
        if ($taxes['cit'] > 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'Company Income Tax Payable',
                'amount' => $taxes['cit'],
            ];
        }
        
        // Short-Term Loans
        $short_loans = self::get_account_balance('24%', $as_of_date, $t);
        if ($short_loans != 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'Short-Term Loans',
                'amount' => abs($short_loans),
            ];
        }
        
        // Deferred Revenue
        $deferred = self::get_account_balance('25%', $as_of_date, $t);
        if ($deferred != 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'Deferred Revenue',
                'amount' => abs($deferred),
            ];
        }
        
        // Other Current Liabilities
        $other_cl = self::get_account_balance('26%', $as_of_date, $t);
        if ($other_cl != 0) {
            $bs['liabilities']['current'][] = [
                'name' => 'Other Current Liabilities',
                'amount' => abs($other_cl),
            ];
        }
        
        // Calculate total current liabilities
        $bs['liabilities']['total_current'] = array_sum(array_column($bs['liabilities']['current'], 'amount'));
        
        // Non-Current Liabilities
        // Long-Term Loans
        $long_loans = self::get_account_balance('27%', $as_of_date, $t);
        if ($long_loans != 0) {
            $bs['liabilities']['non_current'][] = [
                'name' => 'Long-Term Loans',
                'amount' => abs($long_loans),
            ];
        }
        
        // Other Non-Current Liabilities
        $other_ncl = self::get_account_balance('28%', $as_of_date, $t);
        if ($other_ncl != 0) {
            $bs['liabilities']['non_current'][] = [
                'name' => 'Other Non-Current Liabilities',
                'amount' => abs($other_ncl),
            ];
        }
        
        // Calculate total non-current liabilities
        $bs['liabilities']['total_non_current'] = array_sum(array_column($bs['liabilities']['non_current'], 'amount'));
        
        // Total Liabilities
        $bs['liabilities']['total'] = $bs['liabilities']['total_current'] + $bs['liabilities']['total_non_current'];
        
        // =====================================================
        // EQUITY
        // =====================================================
        
        // Owner Capital / Contributed Capital
        $owner_capital = self::get_account_balance('31%', $as_of_date, $t);
        $bs['equity']['items'][] = [
            'name' => 'Owner Capital',
            'amount' => abs($owner_capital),
        ];
        
        // Additional Paid-In Capital
        $apic = self::get_account_balance('32%', $as_of_date, $t);
        if ($apic != 0) {
            $bs['equity']['items'][] = [
                'name' => 'Additional Paid-In Capital',
                'amount' => abs($apic),
            ];
        }
        
        // Retained Earnings
        $retained = self::get_retained_earnings($as_of_date, $t);
        $bs['equity']['items'][] = [
            'name' => 'Retained Earnings (Prior Years)',
            'amount' => $retained['prior_years'],
        ];
        
        // Current Year Earnings
        $bs['equity']['items'][] = [
            'name' => 'Current Year Net Income',
            'amount' => $retained['current_year'],
        ];
        
        // Owner Drawings (contra-equity)
        $drawings = self::get_owner_drawings($as_of_date, $t);
        if ($drawings > 0) {
            $bs['equity']['items'][] = [
                'name' => 'Less: Owner Drawings',
                'amount' => -$drawings,
            ];
        }
        
        // Other Equity
        $other_equity = self::get_account_balance('35%', $as_of_date, $t);
        if ($other_equity != 0) {
            $bs['equity']['items'][] = [
                'name' => 'Other Equity',
                'amount' => abs($other_equity),
            ];
        }
        
        // Calculate total equity
        $bs['equity']['total'] = array_sum(array_column($bs['equity']['items'], 'amount'));
        
        // =====================================================
        // TOTALS & VALIDATION
        // =====================================================
        
        $bs['total_liabilities_equity'] = $bs['liabilities']['total'] + $bs['equity']['total'];
        $bs['balance_difference'] = round($bs['assets']['total'] - $bs['total_liabilities_equity'], 2);
        $bs['is_balanced'] = abs($bs['balance_difference']) < 0.01;
        
        // =====================================================
        // FINANCIAL RATIOS
        // =====================================================
        
        $bs['ratios'] = self::calculate_ratios($bs);
        
        return $bs;
    }
    
    // =========================================================================
    // ASSET CALCULATIONS
    // =========================================================================
    
    /**
     * Get cash balance from all cash accounts
     */
    private static function get_cash_balance($as_of_date, $tenant_id) {
        global $wpdb;
        
        // First try cash flow system
        if (class_exists('SF_CashFlow')) {
            return SF_CashFlow::get_cash_balance($as_of_date, $tenant_id);
        }
        
        // Fallback to ledger accounts starting with 11
        return self::get_account_balance('11%', $as_of_date, $tenant_id);
    }
    
    /**
     * Get cash breakdown by account
     */
    private static function get_cash_breakdown($as_of_date, $tenant_id) {
        global $wpdb;
        
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT la.id, la.account_code, la.account_name,
                    COALESCE(SUM(jl.debit_amount) - SUM(jl.credit_amount), 0) as balance
             FROM {$wpdb->prefix}sf_ledger_accounts la
             LEFT JOIN {$wpdb->prefix}sf_journal_lines jl ON la.id = jl.account_id
             LEFT JOIN {$wpdb->prefix}sf_journal_entries je ON jl.entry_id = je.id 
                 AND je.status = 'posted' AND je.entry_date <= %s
             WHERE la.tenant_id = %d AND la.account_code LIKE '11%'
             GROUP BY la.id
             HAVING balance != 0
             ORDER BY la.account_code",
            $as_of_date, $tenant_id
        ));
        
        return $accounts;
    }
    
    /**
     * Get accounts receivable (unpaid invoices)
     */
    private static function get_accounts_receivable($as_of_date, $tenant_id) {
        global $wpdb;
        
        // From invoices system
        $invoices = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as count,
                COALESCE(SUM(total_amount - COALESCE(amount_paid, 0)), 0) as total
             FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d 
             AND status IN ('sent', 'partial', 'overdue')
             AND invoice_date <= %s",
            $tenant_id, $as_of_date
        ));
        
        // Aging breakdown
        $aging = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                CASE 
                    WHEN DATEDIFF(%s, due_date) <= 0 THEN 'Current'
                    WHEN DATEDIFF(%s, due_date) <= 30 THEN '1-30 Days'
                    WHEN DATEDIFF(%s, due_date) <= 60 THEN '31-60 Days'
                    WHEN DATEDIFF(%s, due_date) <= 90 THEN '61-90 Days'
                    ELSE 'Over 90 Days'
                END as aging_bucket,
                COALESCE(SUM(total_amount - COALESCE(amount_paid, 0)), 0) as amount
             FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d 
             AND status IN ('sent', 'partial', 'overdue')
             AND invoice_date <= %s
             GROUP BY aging_bucket",
            $as_of_date, $as_of_date, $as_of_date, $as_of_date, $tenant_id, $as_of_date
        ));
        
        return [
            'total' => floatval($invoices->total),
            'count' => intval($invoices->count),
            'breakdown' => $aging,
        ];
    }
    
    /**
     * Get inventory value
     */
    private static function get_inventory_value($as_of_date, $tenant_id) {
        global $wpdb;
        
        // From inventory valuation if available
        $valuation = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(total_value), 0) as total,
                COALESCE(SUM(quantity_on_hand), 0) as units
             FROM {$wpdb->prefix}sf_inventory_valuation
             WHERE tenant_id = %d AND valuation_date <= %s
             AND valuation_date = (
                 SELECT MAX(valuation_date) FROM {$wpdb->prefix}sf_inventory_valuation
                 WHERE tenant_id = %d AND valuation_date <= %s
             )",
            $tenant_id, $as_of_date, $tenant_id, $as_of_date
        ));
        
        if ($valuation && $valuation->total > 0) {
            return [
                'total' => floatval($valuation->total),
                'units' => intval($valuation->units),
                'breakdown' => [],
            ];
        }
        
        // Fallback to ledger account
        $ledger_value = self::get_account_balance('13%', $as_of_date, $tenant_id);
        
        return [
            'total' => floatval($ledger_value),
            'units' => 0,
            'breakdown' => [],
        ];
    }
    
    // =========================================================================
    // LIABILITY CALCULATIONS
    // =========================================================================
    
    /**
     * Get accounts payable
     */
    private static function get_accounts_payable($as_of_date, $tenant_id) {
        global $wpdb;
        
        // From purchase orders
        $po_payable = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as count,
                COALESCE(SUM(total_amount_ngn - COALESCE(amount_paid, 0)), 0) as total
             FROM {$wpdb->prefix}sf_purchase_orders
             WHERE tenant_id = %d 
             AND status IN ('received', 'partial')
             AND payment_status IN ('unpaid', 'partial')
             AND po_date <= %s",
            $tenant_id, $as_of_date
        ));
        
        // Also check ledger account
        $ledger_ap = self::get_account_balance('21%', $as_of_date, $tenant_id);
        
        $total = max(floatval($po_payable->total), abs($ledger_ap));
        
        return [
            'total' => $total,
            'count' => intval($po_payable->count),
            'breakdown' => [
                ['name' => 'Supplier Invoices', 'amount' => floatval($po_payable->total)],
            ],
        ];
    }
    
    /**
     * Get accrued expenses (DA fees, commissions owed)
     */
    private static function get_accrued_expenses($as_of_date, $tenant_id) {
        global $wpdb;
        
        // Unpaid DA fees
        $da_owed = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(da_fee), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered'
             AND (da_payment_status IS NULL OR da_payment_status != 'paid')
             AND DATE(updated_at) <= %s",
            $tenant_id, $as_of_date
        )) ?: 0;
        
        // Unpaid commissions
        $commissions_owed = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(telesales_commission), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status IN ('delivered', 'completed')
             AND (commission_payment_status IS NULL OR commission_payment_status != 'paid')
             AND DATE(updated_at) <= %s",
            $tenant_id, $as_of_date
        )) ?: 0;
        
        // Ledger accrued expenses
        $ledger_accrued = abs(self::get_account_balance('22%', $as_of_date, $tenant_id));
        
        return max(floatval($da_owed) + floatval($commissions_owed), $ledger_accrued);
    }
    
    /**
     * Get taxes payable
     */
    private static function get_taxes_payable($as_of_date, $tenant_id) {
        global $wpdb;
        
        // VAT collected but not remitted
        $vat = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(vat_amount), 0) FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d AND status NOT IN ('draft', 'cancelled')
             AND invoice_date <= %s",
            $tenant_id, $as_of_date
        )) ?: 0;
        
        // Also check ledger
        $vat_ledger = abs(self::get_account_balance('231%', $as_of_date, $tenant_id));
        $wht_ledger = abs(self::get_account_balance('232%', $as_of_date, $tenant_id));
        $paye_ledger = abs(self::get_account_balance('233%', $as_of_date, $tenant_id));
        $cit_ledger = abs(self::get_account_balance('234%', $as_of_date, $tenant_id));
        
        return [
            'vat' => max(floatval($vat), $vat_ledger),
            'wht' => $wht_ledger,
            'paye' => $paye_ledger,
            'cit' => $cit_ledger,
            'total' => max(floatval($vat), $vat_ledger) + $wht_ledger + $paye_ledger + $cit_ledger,
        ];
    }
    
    // =========================================================================
    // EQUITY CALCULATIONS
    // =========================================================================
    
    /**
     * Get retained earnings
     */
    private static function get_retained_earnings($as_of_date, $tenant_id) {
        global $wpdb;
        
        $current_year = intval(date('Y', strtotime($as_of_date)));
        $year_start = "$current_year-01-01";
        
        // Prior years retained earnings
        $prior_re = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(closing_balance, 0) FROM {$wpdb->prefix}sf_retained_earnings
             WHERE tenant_id = %d AND fiscal_year = %d",
            $tenant_id, $current_year - 1
        )) ?: 0;
        
        // Current year net income (from P&L)
        $current_year_income = 0;
        if (class_exists('SF_PL')) {
            $pl = SF_PL::generate_pl($year_start, $as_of_date, [], $tenant_id);
            $current_year_income = $pl['net_income'] ?? 0;
        } else {
            // Fallback: Revenue - Expenses from ledger
            $revenue = abs(self::get_account_balance('4%', $as_of_date, $tenant_id, $year_start));
            $expenses = self::get_account_balance('5%', $as_of_date, $tenant_id, $year_start) +
                        self::get_account_balance('6%', $as_of_date, $tenant_id, $year_start);
            $current_year_income = $revenue - $expenses;
        }
        
        return [
            'prior_years' => floatval($prior_re),
            'current_year' => floatval($current_year_income),
            'total' => floatval($prior_re) + floatval($current_year_income),
        ];
    }
    
    /**
     * Get owner drawings
     */
    private static function get_owner_drawings($as_of_date, $tenant_id) {
        global $wpdb;
        
        $current_year = intval(date('Y', strtotime($as_of_date)));
        $year_start = "$current_year-01-01";
        
        // From cash transactions
        $drawings = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND category = 'owner_withdrawal'
             AND transaction_date BETWEEN %s AND %s",
            $tenant_id, $year_start, $as_of_date
        )) ?: 0;
        
        // Also check ledger account 34
        $ledger_drawings = self::get_account_balance('34%', $as_of_date, $tenant_id, $year_start);
        
        return max(floatval($drawings), floatval($ledger_drawings));
    }
    
    // =========================================================================
    // HELPER FUNCTIONS
    // =========================================================================
    
    /**
     * Get account balance from ledger
     */
    private static function get_account_balance($account_pattern, $as_of_date, $tenant_id, $from_date = null) {
        global $wpdb;
        
        $date_condition = $from_date 
            ? $wpdb->prepare("AND je.entry_date BETWEEN %s AND %s", $from_date, $as_of_date)
            : $wpdb->prepare("AND je.entry_date <= %s", $as_of_date);
        
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(jl.debit_amount) - SUM(jl.credit_amount), 0)
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_journal_entries je ON jl.entry_id = je.id
             JOIN {$wpdb->prefix}sf_ledger_accounts la ON jl.account_id = la.id
             WHERE je.tenant_id = %d AND je.status = 'posted'
             AND la.account_code LIKE %s
             $date_condition",
            $tenant_id, $account_pattern
        ));
        
        return floatval($balance);
    }
    
    /**
     * Calculate financial ratios
     */
    private static function calculate_ratios($bs) {
        $ratios = [];
        
        // Current Ratio = Current Assets / Current Liabilities
        $ratios['current_ratio'] = $bs['liabilities']['total_current'] > 0
            ? round($bs['assets']['total_current'] / $bs['liabilities']['total_current'], 2)
            : null;
        
        // Quick Ratio = (Current Assets - Inventory) / Current Liabilities
        $inventory = 0;
        foreach ($bs['assets']['current'] as $item) {
            if ($item['name'] === 'Inventory') {
                $inventory = $item['amount'];
                break;
            }
        }
        $ratios['quick_ratio'] = $bs['liabilities']['total_current'] > 0
            ? round(($bs['assets']['total_current'] - $inventory) / $bs['liabilities']['total_current'], 2)
            : null;
        
        // Debt to Equity = Total Liabilities / Total Equity
        $ratios['debt_to_equity'] = $bs['equity']['total'] > 0
            ? round($bs['liabilities']['total'] / $bs['equity']['total'], 2)
            : null;
        
        // Working Capital = Current Assets - Current Liabilities
        $ratios['working_capital'] = $bs['assets']['total_current'] - $bs['liabilities']['total_current'];
        
        // Asset Turnover (would need revenue data)
        $ratios['asset_turnover'] = null;
        
        // Return on Assets (would need net income)
        $ratios['return_on_assets'] = null;
        
        // Return on Equity (would need net income)
        $ratios['return_on_equity'] = null;
        
        return $ratios;
    }
    
    // =========================================================================
    // COMPARATIVE BALANCE SHEET
    // =========================================================================
    
    /**
     * Generate comparative balance sheet
     */
    public static function generate_comparative($current_date, $prior_date, $tenant_id = null) {
        $t = $tenant_id ?: self::tenant_id();
        
        $current = self::generate($current_date, $t);
        $prior = self::generate($prior_date, $t);
        
        // Calculate changes
        $comparison = [
            'current_period' => [
                'date' => $current_date,
                'data' => $current,
            ],
            'prior_period' => [
                'date' => $prior_date,
                'data' => $prior,
            ],
            'changes' => [],
        ];
        
        // Asset changes
        $comparison['changes']['assets'] = [
            'total_current' => self::calc_change($current['assets']['total_current'], $prior['assets']['total_current']),
            'total_non_current' => self::calc_change($current['assets']['total_non_current'], $prior['assets']['total_non_current']),
            'total' => self::calc_change($current['assets']['total'], $prior['assets']['total']),
        ];
        
        // Liability changes
        $comparison['changes']['liabilities'] = [
            'total_current' => self::calc_change($current['liabilities']['total_current'], $prior['liabilities']['total_current']),
            'total_non_current' => self::calc_change($current['liabilities']['total_non_current'], $prior['liabilities']['total_non_current']),
            'total' => self::calc_change($current['liabilities']['total'], $prior['liabilities']['total']),
        ];
        
        // Equity changes
        $comparison['changes']['equity'] = [
            'total' => self::calc_change($current['equity']['total'], $prior['equity']['total']),
        ];
        
        // Ratio changes
        $comparison['changes']['ratios'] = [
            'current_ratio' => self::calc_change($current['ratios']['current_ratio'], $prior['ratios']['current_ratio']),
            'quick_ratio' => self::calc_change($current['ratios']['quick_ratio'], $prior['ratios']['quick_ratio']),
            'working_capital' => self::calc_change($current['ratios']['working_capital'], $prior['ratios']['working_capital']),
        ];
        
        return $comparison;
    }
    
    /**
     * Calculate change metrics
     */
    private static function calc_change($current, $prior) {
        $change = $current - $prior;
        $pct = $prior != 0 ? round(($change / abs($prior)) * 100, 2) : ($current != 0 ? 100 : 0);
        
        return [
            'current' => $current,
            'prior' => $prior,
            'change' => $change,
            'change_pct' => $pct,
            'trend' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat'),
        ];
    }
    
    // =========================================================================
    // SNAPSHOTS
    // =========================================================================
    
    /**
     * Save balance sheet snapshot
     */
    public static function save_snapshot($bs_data, $name = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $as_of_date = $bs_data['as_of_date'];
        $name = $name ?: 'Balance Sheet ' . date('M d, Y', strtotime($as_of_date));
        
        // Extract values
        $cash = 0;
        $ar = 0;
        $inventory = 0;
        $prepaid = 0;
        $other_ca = 0;
        
        foreach ($bs_data['assets']['current'] as $item) {
            switch ($item['name']) {
                case 'Cash and Cash Equivalents': $cash = $item['amount']; break;
                case 'Accounts Receivable': $ar = $item['amount']; break;
                case 'Inventory': $inventory = $item['amount']; break;
                case 'Prepaid Expenses': $prepaid = $item['amount']; break;
                case 'Other Current Assets': $other_ca = $item['amount']; break;
            }
        }
        
        $ppe = 0;
        $accum_dep = 0;
        $intangibles = 0;
        $other_nca = 0;
        
        foreach ($bs_data['assets']['non_current'] as $item) {
            if (strpos($item['name'], 'Property') !== false) $ppe = $item['amount'];
            elseif (strpos($item['name'], 'Depreciation') !== false) $accum_dep = abs($item['amount']);
            elseif (strpos($item['name'], 'Intangible') !== false) $intangibles = $item['amount'];
            else $other_nca += $item['amount'];
        }
        
        $ap = 0;
        $accrued = 0;
        $vat = 0;
        $wht = 0;
        $paye = 0;
        $other_taxes = 0;
        $st_loans = 0;
        $deferred = 0;
        $other_cl = 0;
        
        foreach ($bs_data['liabilities']['current'] as $item) {
            switch ($item['name']) {
                case 'Accounts Payable': $ap = $item['amount']; break;
                case 'Accrued Expenses': $accrued = $item['amount']; break;
                case 'VAT Payable': $vat = $item['amount']; break;
                case 'WHT Payable': $wht = $item['amount']; break;
                case 'PAYE Payable': $paye = $item['amount']; break;
                case 'Company Income Tax Payable': $other_taxes = $item['amount']; break;
                case 'Short-Term Loans': $st_loans = $item['amount']; break;
                case 'Deferred Revenue': $deferred = $item['amount']; break;
                case 'Other Current Liabilities': $other_cl = $item['amount']; break;
            }
        }
        
        $lt_loans = 0;
        $other_ncl = 0;
        foreach ($bs_data['liabilities']['non_current'] as $item) {
            if (strpos($item['name'], 'Long-Term') !== false) $lt_loans = $item['amount'];
            else $other_ncl += $item['amount'];
        }
        
        $owner_capital = 0;
        $apic = 0;
        $retained = 0;
        $current_earnings = 0;
        $drawings = 0;
        $other_equity = 0;
        
        foreach ($bs_data['equity']['items'] as $item) {
            switch ($item['name']) {
                case 'Owner Capital': $owner_capital = $item['amount']; break;
                case 'Additional Paid-In Capital': $apic = $item['amount']; break;
                case 'Retained Earnings (Prior Years)': $retained = $item['amount']; break;
                case 'Current Year Net Income': $current_earnings = $item['amount']; break;
                case 'Less: Owner Drawings': $drawings = abs($item['amount']); break;
                case 'Other Equity': $other_equity = $item['amount']; break;
            }
        }
        
        $wpdb->replace($wpdb->prefix . 'sf_balance_sheet_snapshots', [
            'tenant_id' => $t,
            'snapshot_name' => $name,
            'snapshot_date' => $as_of_date,
            'period_type' => 'custom',
            'fiscal_year' => intval(date('Y', strtotime($as_of_date))),
            'fiscal_month' => intval(date('m', strtotime($as_of_date))),
            
            // Assets
            'cash_and_equivalents' => $cash,
            'accounts_receivable' => $ar,
            'inventory' => $inventory,
            'prepaid_expenses' => $prepaid,
            'other_current_assets' => $other_ca,
            'total_current_assets' => $bs_data['assets']['total_current'],
            
            'property_equipment' => $ppe,
            'accumulated_depreciation' => $accum_dep,
            'intangible_assets' => $intangibles,
            'other_non_current_assets' => $other_nca,
            'total_non_current_assets' => $bs_data['assets']['total_non_current'],
            
            'total_assets' => $bs_data['assets']['total'],
            
            // Liabilities
            'accounts_payable' => $ap,
            'accrued_expenses' => $accrued,
            'vat_payable' => $vat,
            'wht_payable' => $wht,
            'paye_payable' => $paye,
            'other_taxes_payable' => $other_taxes,
            'short_term_loans' => $st_loans,
            'deferred_revenue' => $deferred,
            'other_current_liabilities' => $other_cl,
            'total_current_liabilities' => $bs_data['liabilities']['total_current'],
            
            'long_term_loans' => $lt_loans,
            'other_non_current_liabilities' => $other_ncl,
            'total_non_current_liabilities' => $bs_data['liabilities']['total_non_current'],
            
            'total_liabilities' => $bs_data['liabilities']['total'],
            
            // Equity
            'owner_capital' => $owner_capital,
            'additional_paid_in_capital' => $apic,
            'retained_earnings' => $retained,
            'current_year_earnings' => $current_earnings,
            'owner_drawings' => $drawings,
            'other_equity' => $other_equity,
            'total_equity' => $bs_data['equity']['total'],
            
            // Validation
            'total_liabilities_equity' => $bs_data['total_liabilities_equity'],
            'is_balanced' => $bs_data['is_balanced'] ? 1 : 0,
            'balance_difference' => $bs_data['balance_difference'],
            
            // Ratios
            'current_ratio' => $bs_data['ratios']['current_ratio'],
            'quick_ratio' => $bs_data['ratios']['quick_ratio'],
            'debt_to_equity' => $bs_data['ratios']['debt_to_equity'],
            'working_capital' => $bs_data['ratios']['working_capital'],
            
            'status' => 'draft',
            'created_by' => get_current_user_id(),
            'updated_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id ?: $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_balance_sheet_snapshots 
             WHERE tenant_id = %d AND snapshot_date = %s",
            $t, $as_of_date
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
            $where .= " AND fiscal_year = %d";
            $params[] = intval($filters['year']);
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_balance_sheet_snapshots 
             $where ORDER BY snapshot_date DESC",
            $params
        ));
    }
    
    /**
     * Get snapshot by ID
     */
    public static function get_snapshot($id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_balance_sheet_snapshots 
             WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
    }
    
    /**
     * Lock snapshot
     */
    public static function lock_snapshot($id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->update($wpdb->prefix . 'sf_balance_sheet_snapshots', [
            'status' => 'final',
            'is_locked' => 1,
            'locked_at' => current_time('mysql'),
            'locked_by' => get_current_user_id(),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        return true;
    }
    
    // =========================================================================
    // RETAINED EARNINGS
    // =========================================================================
    
    /**
     * Close fiscal year (transfer net income to retained earnings)
     */
    public static function close_fiscal_year($fiscal_year, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get current year's net income
        $year_end = "$fiscal_year-12-31";
        $year_start = "$fiscal_year-01-01";
        
        $net_income = 0;
        if (class_exists('SF_PL')) {
            $pl = SF_PL::generate_yearly_pl($fiscal_year, $t);
            $net_income = $pl['net_income'] ?? 0;
        }
        
        // Get owner drawings
        $drawings = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_cash_transactions
             WHERE tenant_id = %d AND category = 'owner_withdrawal'
             AND YEAR(transaction_date) = %d",
            $t, $fiscal_year
        )) ?: 0;
        
        // Get or create retained earnings record
        SF_BalanceSheet_Schema::initialize_retained_earnings($t, $fiscal_year);
        
        // Update with actual values
        $opening = $wpdb->get_var($wpdb->prepare(
            "SELECT closing_balance FROM {$wpdb->prefix}sf_retained_earnings
             WHERE tenant_id = %d AND fiscal_year = %d",
            $t, $fiscal_year - 1
        )) ?: 0;
        
        $closing = floatval($opening) + floatval($net_income) - floatval($drawings);
        
        $wpdb->update($wpdb->prefix . 'sf_retained_earnings', [
            'opening_balance' => floatval($opening),
            'net_income' => floatval($net_income),
            'owner_drawings' => floatval($drawings),
            'closing_balance' => $closing,
            'is_closed' => 1,
            'closed_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ], ['tenant_id' => $t, 'fiscal_year' => $fiscal_year]);
        
        // Create next year's opening balance
        SF_BalanceSheet_Schema::initialize_retained_earnings($t, $fiscal_year + 1);
        $wpdb->update($wpdb->prefix . 'sf_retained_earnings', [
            'opening_balance' => $closing,
            'closing_balance' => $closing,
            'updated_at' => current_time('mysql'),
        ], ['tenant_id' => $t, 'fiscal_year' => $fiscal_year + 1]);
        
        return [
            'fiscal_year' => $fiscal_year,
            'opening_balance' => floatval($opening),
            'net_income' => floatval($net_income),
            'drawings' => floatval($drawings),
            'closing_balance' => $closing,
        ];
    }
    
    /**
     * Get retained earnings history
     */
    public static function get_retained_earnings_history($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_retained_earnings
             WHERE tenant_id = %d ORDER BY fiscal_year DESC",
            $t
        ));
    }
}
