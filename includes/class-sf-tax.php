<?php
/**
 * SystemForce ERP - Taxation Module Engine
 * 
 * Handles:
 * - VAT tracking (output vs input)
 * - PAYE calculation (Nigeria graduated rates)
 * - Withholding tax
 * - Corporate tax estimation
 * - Tax reserved/paid/due tracking
 * - Tax lock (Profit First integration)
 */

if (!defined('ABSPATH')) exit;

class SF_Tax {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'TX') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // SETTINGS
    // =========================================================================
    
    public static function get_setting($key, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$wpdb->prefix}sf_tax_settings 
             WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
    }
    
    public static function set_setting($key, $value, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->replace($wpdb->prefix . 'sf_tax_settings', [
            'tenant_id' => $t,
            'setting_key' => $key,
            'setting_value' => is_array($value) ? json_encode($value) : $value,
            'updated_at' => current_time('mysql'),
        ]);
    }
    
    // =========================================================================
    // VAT TRACKING
    // =========================================================================
    
    /**
     * Record VAT transaction
     */
    public static function record_vat($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $vat_rate = floatval($data['vat_rate'] ?? self::get_setting('vat_rate', $t) ?? 7.5);
        $taxable_amount = floatval($data['taxable_amount']);
        $vat_amount = isset($data['vat_amount']) ? floatval($data['vat_amount']) : round($taxable_amount * $vat_rate / 100, 2);
        
        $ref = self::generate_ref('VAT');
        $date = $data['transaction_date'] ?? date('Y-m-d');
        
        $wpdb->insert($wpdb->prefix . 'sf_vat_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $date,
            'vat_type' => $data['vat_type'], // 'output' or 'input'
            'source_type' => $data['source_type'] ?? null,
            'source_id' => $data['source_id'] ?? null,
            'source_ref' => $data['source_ref'] ?? null,
            'party_name' => sanitize_text_field($data['party_name'] ?? ''),
            'party_tin' => sanitize_text_field($data['party_tin'] ?? ''),
            'taxable_amount' => $taxable_amount,
            'vat_rate' => $vat_rate,
            'vat_amount' => $vat_amount,
            'total_amount' => $taxable_amount + $vat_amount,
            'category' => $data['category'] ?? 'standard',
            'is_exempt' => ($data['is_exempt'] ?? false) ? 1 : 0,
            'is_zero_rated' => ($data['is_zero_rated'] ?? false) ? 1 : 0,
            'period_year' => intval(date('Y', strtotime($date))),
            'period_month' => intval(date('m', strtotime($date))),
            'status' => 'confirmed',
            'created_at' => current_time('mysql'),
        ]);
        
        $id = $wpdb->insert_id;
        
        // Auto-reserve if enabled and output VAT
        if ($data['vat_type'] === 'output' && self::get_setting('auto_reserve_vat', $t)) {
            self::reserve_tax('vat', $vat_amount, "VAT on $ref", $t);
        }
        
        return [
            'transaction_id' => $id,
            'transaction_ref' => $ref,
            'vat_amount' => $vat_amount,
        ];
    }
    
    /**
     * Get VAT summary for period
     */
    public static function get_vat_summary($year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Output VAT (collected from customers)
        $output = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(vat_amount), 0) as total,
                    COALESCE(SUM(taxable_amount), 0) as taxable
             FROM {$wpdb->prefix}sf_vat_transactions
             WHERE tenant_id = %d AND vat_type = 'output' AND status = 'confirmed'
             AND period_year = %d AND period_month = %d",
            $t, $year, $month
        ));
        
        // Input VAT (paid to suppliers)
        $input = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(vat_amount), 0) as total,
                    COALESCE(SUM(taxable_amount), 0) as taxable
             FROM {$wpdb->prefix}sf_vat_transactions
             WHERE tenant_id = %d AND vat_type = 'input' AND status = 'confirmed'
             AND period_year = %d AND period_month = %d",
            $t, $year, $month
        ));
        
        $net_vat = floatval($output->total) - floatval($input->total);
        
        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'output_vat' => [
                'transactions' => intval($output->count),
                'taxable_amount' => floatval($output->taxable),
                'vat_amount' => floatval($output->total),
            ],
            'input_vat' => [
                'transactions' => intval($input->count),
                'taxable_amount' => floatval($input->taxable),
                'vat_amount' => floatval($input->total),
            ],
            'net_vat_payable' => max(0, $net_vat),
            'net_vat_refundable' => max(0, -$net_vat),
            'filing_deadline' => self::get_filing_deadline('vat', $year, $month, $t),
        ];
    }
    
    /**
     * Get VAT transactions list
     */
    public static function get_vat_transactions($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['vat_type'])) {
            $where .= " AND vat_type = %s";
            $params[] = $filters['vat_type'];
        }
        
        if (!empty($filters['year'])) {
            $where .= " AND period_year = %d";
            $params[] = intval($filters['year']);
        }
        
        if (!empty($filters['month'])) {
            $where .= " AND period_month = %d";
            $params[] = intval($filters['month']);
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_vat_transactions 
             $where ORDER BY transaction_date DESC",
            $params
        ));
    }
    
    // =========================================================================
    // PAYE CALCULATION (Nigeria)
    // =========================================================================
    
    /**
     * Nigeria PAYE Tax Bands (Annual)
     * First ₦300,000: 7%
     * Next ₦300,000: 11%
     * Next ₦500,000: 15%
     * Next ₦500,000: 19%
     * Next ₦1,600,000: 21%
     * Above ₦3,200,000: 24%
     */
    private static $paye_bands = [
        ['limit' => 300000, 'rate' => 7],
        ['limit' => 300000, 'rate' => 11],
        ['limit' => 500000, 'rate' => 15],
        ['limit' => 500000, 'rate' => 19],
        ['limit' => 1600000, 'rate' => 21],
        ['limit' => PHP_INT_MAX, 'rate' => 24],
    ];
    
    /**
     * Calculate PAYE for an employee
     */
    public static function calculate_paye($employee_data, $tenant_id = null) {
        $t = $tenant_id ?: self::tenant_id();
        
        // Monthly to Annual
        $gross_monthly = floatval($employee_data['gross_salary']);
        $gross_annual = $gross_monthly * 12;
        
        // Calculate Reliefs
        $pension_rate = floatval(self::get_setting('pension_rate', $t) ?? 8) / 100;
        $nhf_rate = floatval(self::get_setting('nhf_rate', $t) ?? 2.5) / 100;
        
        // Pension (8% of basic + housing + transport)
        $basic = floatval($employee_data['basic_salary'] ?? ($gross_monthly * 0.5));
        $housing = floatval($employee_data['housing_allowance'] ?? ($basic * 0.5));
        $transport = floatval($employee_data['transport_allowance'] ?? ($basic * 0.25));
        
        $pension_base = ($basic + $housing + $transport) * 12;
        $pension = $pension_base * $pension_rate;
        
        // NHF (2.5% of basic)
        $nhf = $basic * 12 * $nhf_rate;
        
        // Life Insurance (if provided)
        $life_insurance = floatval($employee_data['life_insurance'] ?? 0);
        
        // Consolidated Relief Allowance (CRA)
        // Higher of: ₦200,000 OR 1% of gross income
        // Plus 20% of gross income
        $cra_fixed = max(200000, $gross_annual * 0.01);
        $cra_percentage = $gross_annual * 0.20;
        $consolidated_relief = $cra_fixed + $cra_percentage;
        
        // Total Reliefs
        $total_reliefs = $consolidated_relief + $pension + $nhf + $life_insurance;
        
        // Taxable Income
        $taxable_income = max(0, $gross_annual - $total_reliefs);
        
        // Calculate Tax using graduated rates
        $remaining = $taxable_income;
        $tax = 0;
        $band_breakdown = [];
        
        foreach (self::$paye_bands as $i => $band) {
            if ($remaining <= 0) break;
            
            $taxable_in_band = min($remaining, $band['limit']);
            $tax_in_band = $taxable_in_band * $band['rate'] / 100;
            
            $band_breakdown[$i + 1] = [
                'taxable' => $taxable_in_band,
                'rate' => $band['rate'],
                'tax' => round($tax_in_band, 2),
            ];
            
            $tax += $tax_in_band;
            $remaining -= $taxable_in_band;
        }
        
        // Monthly PAYE
        $monthly_paye = round($tax / 12, 2);
        
        return [
            'gross_monthly' => $gross_monthly,
            'gross_annual' => $gross_annual,
            
            'reliefs' => [
                'consolidated_relief' => round($consolidated_relief, 2),
                'pension' => round($pension, 2),
                'nhf' => round($nhf, 2),
                'life_insurance' => round($life_insurance, 2),
                'total' => round($total_reliefs, 2),
            ],
            
            'taxable_income_annual' => round($taxable_income, 2),
            
            'tax_bands' => $band_breakdown,
            
            'annual_tax' => round($tax, 2),
            'monthly_paye' => $monthly_paye,
            
            // Monthly breakdown
            'monthly' => [
                'pension_contribution' => round($pension / 12, 2),
                'nhf_contribution' => round($nhf / 12, 2),
                'paye' => $monthly_paye,
                'total_deductions' => round(($pension + $nhf) / 12 + $monthly_paye, 2),
                'net_pay' => round($gross_monthly - (($pension + $nhf) / 12 + $monthly_paye), 2),
            ],
        ];
    }
    
    /**
     * Record PAYE for employee in a period
     */
    public static function record_paye($employee_data, $year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $calc = self::calculate_paye($employee_data, $t);
        
        $wpdb->replace($wpdb->prefix . 'sf_paye_records', [
            'tenant_id' => $t,
            'period_year' => $year,
            'period_month' => $month,
            'employee_id' => $employee_data['employee_id'] ?? null,
            'employee_name' => sanitize_text_field($employee_data['employee_name']),
            'employee_tin' => sanitize_text_field($employee_data['employee_tin'] ?? ''),
            'gross_salary' => $calc['gross_monthly'],
            'basic_salary' => floatval($employee_data['basic_salary'] ?? 0),
            'housing_allowance' => floatval($employee_data['housing_allowance'] ?? 0),
            'transport_allowance' => floatval($employee_data['transport_allowance'] ?? 0),
            'other_allowances' => floatval($employee_data['other_allowances'] ?? 0),
            'consolidated_relief' => $calc['reliefs']['consolidated_relief'] / 12,
            'pension_contribution' => $calc['monthly']['pension_contribution'],
            'nhf_contribution' => $calc['monthly']['nhf_contribution'],
            'life_insurance' => floatval($employee_data['life_insurance'] ?? 0) / 12,
            'total_reliefs' => $calc['reliefs']['total'] / 12,
            'taxable_income' => $calc['taxable_income_annual'] / 12,
            'tax_band_1' => ($calc['tax_bands'][1]['tax'] ?? 0) / 12,
            'tax_band_2' => ($calc['tax_bands'][2]['tax'] ?? 0) / 12,
            'tax_band_3' => ($calc['tax_bands'][3]['tax'] ?? 0) / 12,
            'tax_band_4' => ($calc['tax_bands'][4]['tax'] ?? 0) / 12,
            'tax_band_5' => ($calc['tax_bands'][5]['tax'] ?? 0) / 12,
            'tax_band_6' => ($calc['tax_bands'][6]['tax'] ?? 0) / 12,
            'paye_amount' => $calc['monthly_paye'],
            'annual_gross' => $calc['gross_annual'],
            'annual_tax' => $calc['annual_tax'],
            'status' => 'calculated',
            'updated_at' => current_time('mysql'),
        ]);
        
        // Auto-reserve PAYE
        if (self::get_setting('auto_reserve_paye', $t)) {
            self::reserve_tax('paye', $calc['monthly_paye'], 
                "PAYE for {$employee_data['employee_name']} - " . date('M Y', strtotime("$year-$month-01")), $t);
        }
        
        return [
            'employee_id' => $employee_data['employee_id'] ?? null,
            'employee_name' => $employee_data['employee_name'],
            'period' => sprintf('%04d-%02d', $year, $month),
            'paye_amount' => $calc['monthly_paye'],
            'calculation' => $calc,
        ];
    }
    
    /**
     * Get PAYE summary for period
     */
    public static function get_paye_summary($year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $records = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_paye_records
             WHERE tenant_id = %d AND period_year = %d AND period_month = %d",
            $t, $year, $month
        ));
        
        $total_paye = 0;
        $total_pension = 0;
        $total_nhf = 0;
        $employees = [];
        
        foreach ($records as $r) {
            $total_paye += floatval($r->paye_amount);
            $total_pension += floatval($r->pension_contribution);
            $total_nhf += floatval($r->nhf_contribution);
            
            $employees[] = [
                'employee_id' => $r->employee_id,
                'employee_name' => $r->employee_name,
                'gross_salary' => floatval($r->gross_salary),
                'paye_amount' => floatval($r->paye_amount),
                'pension' => floatval($r->pension_contribution),
                'nhf' => floatval($r->nhf_contribution),
                'status' => $r->status,
            ];
        }
        
        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'employee_count' => count($records),
            'total_paye' => round($total_paye, 2),
            'total_pension' => round($total_pension, 2),
            'total_nhf' => round($total_nhf, 2),
            'employees' => $employees,
            'filing_deadline' => self::get_filing_deadline('paye', $year, $month, $t),
        ];
    }
    
    // =========================================================================
    // WITHHOLDING TAX
    // =========================================================================
    
    /**
     * Get WHT rate for category
     */
    public static function get_wht_rate($category, $payee_type = 'company', $tenant_id = null) {
        $t = $tenant_id ?: self::tenant_id();
        
        $rate = self::get_setting("wht_rate_$category", $t);
        
        if ($rate === null) {
            // Default rates
            $defaults = [
                'dividend' => 10,
                'interest' => 10,
                'royalty' => 10,
                'rent' => 10,
                'commission' => 10,
                'consultancy' => 10,
                'management_fee' => 10,
                'technical_fee' => 10,
                'contract' => 5,
                'director_fee' => 10,
                'other' => 10,
            ];
            $rate = $defaults[$category] ?? 10;
        }
        
        // Individuals get 5% less on some categories (contract is 5% for all)
        if ($payee_type === 'individual' && $category !== 'contract') {
            $rate = max(5, floatval($rate) - 5);
        }
        
        return floatval($rate);
    }
    
    /**
     * Calculate and record WHT
     */
    public static function record_wht($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $category = $data['wht_category'];
        $payee_type = $data['payee_type'] ?? 'company';
        $gross_amount = floatval($data['gross_amount']);
        
        $wht_rate = isset($data['wht_rate']) 
            ? floatval($data['wht_rate']) 
            : self::get_wht_rate($category, $payee_type, $t);
        
        $wht_amount = round($gross_amount * $wht_rate / 100, 2);
        $net_amount = $gross_amount - $wht_amount;
        
        $ref = self::generate_ref('WHT');
        $date = $data['transaction_date'] ?? date('Y-m-d');
        
        $wpdb->insert($wpdb->prefix . 'sf_wht_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $date,
            'payee_type' => $payee_type,
            'payee_name' => sanitize_text_field($data['payee_name']),
            'payee_tin' => sanitize_text_field($data['payee_tin'] ?? ''),
            'payee_address' => sanitize_textarea_field($data['payee_address'] ?? ''),
            'wht_category' => $category,
            'gross_amount' => $gross_amount,
            'wht_rate' => $wht_rate,
            'wht_amount' => $wht_amount,
            'net_amount' => $net_amount,
            'source_type' => $data['source_type'] ?? null,
            'source_id' => $data['source_id'] ?? null,
            'source_ref' => $data['source_ref'] ?? null,
            'invoice_number' => $data['invoice_number'] ?? null,
            'period_year' => intval(date('Y', strtotime($date))),
            'period_month' => intval(date('m', strtotime($date))),
            'status' => 'deducted',
            'created_at' => current_time('mysql'),
        ]);
        
        $id = $wpdb->insert_id;
        
        // Auto-reserve WHT
        if (self::get_setting('auto_reserve_wht', $t)) {
            self::reserve_tax('wht', $wht_amount, "WHT on payment to {$data['payee_name']}", $t);
        }
        
        return [
            'transaction_id' => $id,
            'transaction_ref' => $ref,
            'gross_amount' => $gross_amount,
            'wht_rate' => $wht_rate,
            'wht_amount' => $wht_amount,
            'net_amount' => $net_amount,
        ];
    }
    
    /**
     * Get WHT summary for period
     */
    public static function get_wht_summary($year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $by_category = $wpdb->get_results($wpdb->prepare(
            "SELECT wht_category, 
                    COUNT(*) as count,
                    COALESCE(SUM(gross_amount), 0) as gross,
                    COALESCE(SUM(wht_amount), 0) as wht
             FROM {$wpdb->prefix}sf_wht_transactions
             WHERE tenant_id = %d AND period_year = %d AND period_month = %d
             AND status != 'cancelled'
             GROUP BY wht_category",
            $t, $year, $month
        ));
        
        $total = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as count,
                    COALESCE(SUM(gross_amount), 0) as gross,
                    COALESCE(SUM(wht_amount), 0) as wht
             FROM {$wpdb->prefix}sf_wht_transactions
             WHERE tenant_id = %d AND period_year = %d AND period_month = %d
             AND status != 'cancelled'",
            $t, $year, $month
        ));
        
        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'by_category' => $by_category,
            'totals' => [
                'transactions' => intval($total->count),
                'gross_amount' => floatval($total->gross),
                'wht_amount' => floatval($total->wht),
            ],
            'filing_deadline' => self::get_filing_deadline('wht', $year, $month, $t),
        ];
    }
    
    /**
     * Issue WHT credit note
     */
    public static function issue_wht_credit_note($transaction_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $credit_note_number = 'WHTCN-' . date('Ymd') . '-' . str_pad($transaction_id, 6, '0', STR_PAD_LEFT);
        
        $wpdb->update($wpdb->prefix . 'sf_wht_transactions', [
            'credit_note_number' => $credit_note_number,
            'credit_note_date' => date('Y-m-d'),
            'credit_note_issued' => 1,
        ], ['id' => $transaction_id, 'tenant_id' => $t]);
        
        return $credit_note_number;
    }
    
    // =========================================================================
    // CORPORATE INCOME TAX (CIT)
    // =========================================================================
    
    /**
     * Estimate CIT for fiscal year
     */
    public static function estimate_cit($fiscal_year, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $year_start = "$fiscal_year-01-01";
        $year_end = "$fiscal_year-12-31";
        
        // Get P&L data if available
        $gross_revenue = 0;
        $cost_of_sales = 0;
        $operating_expenses = 0;
        $profit_before_tax = 0;
        
        if (class_exists('SF_PL')) {
            $pl = SF_PL::generate_yearly_pl($fiscal_year, $t);
            $gross_revenue = $pl['net_revenue'] ?? 0;
            $cost_of_sales = $pl['total_cogs'] ?? 0;
            $operating_expenses = $pl['operating_expenses']['total'] ?? 0;
            $profit_before_tax = $pl['income_before_tax'] ?? 0;
        }
        
        $gross_profit = $gross_revenue - $cost_of_sales;
        
        // Determine company size
        $small_threshold = floatval(self::get_setting('small_company_threshold', $t) ?? 25000000);
        $medium_threshold = floatval(self::get_setting('medium_company_threshold', $t) ?? 100000000);
        
        if ($gross_revenue <= $small_threshold) {
            $company_size = 'small';
            $cit_rate = floatval(self::get_setting('cit_rate_small', $t) ?? 0);
        } elseif ($gross_revenue <= $medium_threshold) {
            $company_size = 'medium';
            $cit_rate = floatval(self::get_setting('cit_rate_medium', $t) ?? 20);
        } else {
            $company_size = 'large';
            $cit_rate = floatval(self::get_setting('cit_rate_large', $t) ?? 30);
        }
        
        // Taxable profit (simplified - actual requires adjustments)
        $taxable_profit = max(0, $profit_before_tax);
        
        // Calculate CIT
        $cit_amount = round($taxable_profit * $cit_rate / 100, 2);
        
        // Tertiary Education Tax (TET) - 2.5% of assessable profit
        $tet_rate = floatval(self::get_setting('tet_rate', $t) ?? 2.5);
        $tet_amount = round($taxable_profit * $tet_rate / 100, 2);
        
        $total_tax = $cit_amount + $tet_amount;
        
        // Quarterly installments (CIT paid quarterly)
        $quarterly = round($total_tax / 4, 2);
        
        // Get existing estimate to preserve payment data
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT amount_paid FROM {$wpdb->prefix}sf_cit_estimates
             WHERE tenant_id = %d AND fiscal_year = %d AND is_final = 0",
            $t, $fiscal_year
        ));
        
        $amount_paid = $existing ? floatval($existing->amount_paid) : 0;
        
        $wpdb->replace($wpdb->prefix . 'sf_cit_estimates', [
            'tenant_id' => $t,
            'fiscal_year' => $fiscal_year,
            'estimate_date' => date('Y-m-d'),
            'gross_revenue' => $gross_revenue,
            'cost_of_sales' => $cost_of_sales,
            'gross_profit' => $gross_profit,
            'operating_expenses' => $operating_expenses,
            'profit_before_tax' => $profit_before_tax,
            'taxable_profit' => $taxable_profit,
            'company_size' => $company_size,
            'cit_rate' => $cit_rate,
            'cit_amount' => $cit_amount,
            'tet_rate' => $tet_rate,
            'tet_amount' => $tet_amount,
            'total_tax' => $total_tax,
            'q1_installment' => $quarterly,
            'q2_installment' => $quarterly,
            'q3_installment' => $quarterly,
            'q4_installment' => $total_tax - ($quarterly * 3), // Remainder in Q4
            'amount_paid' => $amount_paid,
            'amount_due' => max(0, $total_tax - $amount_paid),
            'status' => 'estimated',
            'is_final' => 0,
            'updated_at' => current_time('mysql'),
        ]);
        
        return [
            'fiscal_year' => $fiscal_year,
            'company_size' => $company_size,
            'gross_revenue' => $gross_revenue,
            'profit_before_tax' => $profit_before_tax,
            'taxable_profit' => $taxable_profit,
            'cit_rate' => $cit_rate,
            'cit_amount' => $cit_amount,
            'tet_rate' => $tet_rate,
            'tet_amount' => $tet_amount,
            'total_tax' => $total_tax,
            'quarterly_installments' => [
                'q1' => $quarterly,
                'q2' => $quarterly,
                'q3' => $quarterly,
                'q4' => $total_tax - ($quarterly * 3),
            ],
            'amount_paid' => $amount_paid,
            'amount_due' => max(0, $total_tax - $amount_paid),
        ];
    }
    
    /**
     * Get CIT estimate
     */
    public static function get_cit_estimate($fiscal_year, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cit_estimates
             WHERE tenant_id = %d AND fiscal_year = %d
             ORDER BY is_final DESC, estimate_date DESC LIMIT 1",
            $t, $fiscal_year
        ));
    }
    
    // =========================================================================
    // TAX RESERVES (Profit First Integration)
    // =========================================================================
    
    /**
     * Reserve tax amount
     */
    public static function reserve_tax($tax_type, $amount, $description = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get current balance
        $current_balance = self::get_reserve_balance($tax_type, $t);
        $new_balance = $current_balance + floatval($amount);
        
        $wpdb->insert($wpdb->prefix . 'sf_tax_reserves', [
            'tenant_id' => $t,
            'reserve_date' => date('Y-m-d'),
            'tax_type' => $tax_type,
            'movement_type' => 'reserve',
            'amount' => floatval($amount),
            'balance_before' => $current_balance,
            'balance_after' => $new_balance,
            'description' => $description,
            'is_locked' => self::get_setting('tax_lock_enabled', $t) ? 1 : 0,
            'created_at' => current_time('mysql'),
        ]);
        
        return [
            'reserve_id' => $wpdb->insert_id,
            'amount_reserved' => floatval($amount),
            'new_balance' => $new_balance,
        ];
    }
    
    /**
     * Release tax reserve (for payment)
     */
    public static function release_reserve($tax_type, $amount, $description = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $current_balance = self::get_reserve_balance($tax_type, $t);
        
        if ($amount > $current_balance) {
            return new WP_Error('insufficient_reserve', __('Insufficient tax reserve balance', 'systemforce-erp'));
        }
        
        $new_balance = $current_balance - floatval($amount);
        
        $wpdb->insert($wpdb->prefix . 'sf_tax_reserves', [
            'tenant_id' => $t,
            'reserve_date' => date('Y-m-d'),
            'tax_type' => $tax_type,
            'movement_type' => 'release',
            'amount' => -floatval($amount),
            'balance_before' => $current_balance,
            'balance_after' => $new_balance,
            'description' => $description,
            'created_at' => current_time('mysql'),
        ]);
        
        return [
            'reserve_id' => $wpdb->insert_id,
            'amount_released' => floatval($amount),
            'new_balance' => $new_balance,
        ];
    }
    
    /**
     * Get reserve balance
     */
    public static function get_reserve_balance($tax_type, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT balance_after FROM {$wpdb->prefix}sf_tax_reserves
             WHERE tenant_id = %d AND tax_type = %s
             ORDER BY created_at DESC, id DESC LIMIT 1",
            $t, $tax_type
        ));
        
        return floatval($balance);
    }
    
    /**
     * Get all reserve balances
     */
    public static function get_all_reserves($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $types = ['vat', 'paye', 'wht', 'cit', 'general'];
        $reserves = [];
        $total = 0;
        
        foreach ($types as $type) {
            $balance = self::get_reserve_balance($type, $t);
            $reserves[$type] = $balance;
            $total += $balance;
        }
        
        $reserves['total'] = $total;
        
        return $reserves;
    }
    
    /**
     * Check if tax is locked
     */
    public static function is_tax_locked($tax_type, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        if (!self::get_setting('tax_lock_enabled', $t)) {
            return false;
        }
        
        $locked = $wpdb->get_var($wpdb->prepare(
            "SELECT is_locked FROM {$wpdb->prefix}sf_tax_reserves
             WHERE tenant_id = %d AND tax_type = %s
             ORDER BY created_at DESC, id DESC LIMIT 1",
            $t, $tax_type
        ));
        
        return (bool) $locked;
    }
    
    // =========================================================================
    // TAX PAYMENTS
    // =========================================================================
    
    /**
     * Record tax payment
     */
    public static function record_payment($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $ref = self::generate_ref('TXPAY');
        $amount = floatval($data['amount']);
        $penalty = floatval($data['penalty'] ?? 0);
        $interest = floatval($data['interest'] ?? 0);
        $total_paid = $amount + $penalty + $interest;
        
        $wpdb->insert($wpdb->prefix . 'sf_tax_payments', [
            'tenant_id' => $t,
            'payment_ref' => $ref,
            'payment_date' => $data['payment_date'] ?? date('Y-m-d'),
            'tax_type' => $data['tax_type'],
            'period_id' => $data['period_id'] ?? null,
            'period_year' => intval($data['period_year']),
            'period_month' => $data['period_month'] ?? null,
            'period_quarter' => $data['period_quarter'] ?? null,
            'amount' => $amount,
            'penalty' => $penalty,
            'interest' => $interest,
            'total_paid' => $total_paid,
            'payment_method' => $data['payment_method'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'bank_reference' => $data['bank_reference'] ?? null,
            'tax_office' => $data['tax_office'] ?? null,
            'receipt_number' => $data['receipt_number'] ?? null,
            'profit_first_bucket' => 'tax',
            'status' => 'confirmed',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $id = $wpdb->insert_id;
        
        // Release from reserve
        self::release_reserve($data['tax_type'], $amount, "Payment $ref", $t);
        
        // Update tax period status
        if (!empty($data['period_id'])) {
            $wpdb->update($wpdb->prefix . 'sf_tax_periods', [
                'amount_paid' => $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_paid), 0) FROM {$wpdb->prefix}sf_tax_payments
                     WHERE period_id = %d AND status = 'confirmed'",
                    $data['period_id']
                )),
                'payment_date' => $data['payment_date'] ?? date('Y-m-d'),
                'payment_reference' => $ref,
                'status' => 'paid',
                'updated_at' => current_time('mysql'),
            ], ['id' => $data['period_id']]);
        }
        
        return [
            'payment_id' => $id,
            'payment_ref' => $ref,
            'amount' => $amount,
            'total_paid' => $total_paid,
        ];
    }
    
    /**
     * Get tax payments
     */
    public static function get_payments($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['tax_type'])) {
            $where .= " AND tax_type = %s";
            $params[] = $filters['tax_type'];
        }
        
        if (!empty($filters['year'])) {
            $where .= " AND period_year = %d";
            $params[] = intval($filters['year']);
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_payments 
             $where ORDER BY payment_date DESC",
            $params
        ));
    }
    
    // =========================================================================
    // TAX PERIODS
    // =========================================================================
    
    /**
     * Get or create tax period
     */
    public static function get_or_create_period($tax_type, $year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods
             WHERE tenant_id = %d AND tax_type = %s AND period_year = %d AND period_month = %d",
            $t, $tax_type, $year, $month
        ));
        
        if ($existing) return $existing;
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        $filing_deadline = self::get_filing_deadline($tax_type, $year, $month, $t);
        
        $wpdb->insert($wpdb->prefix . 'sf_tax_periods', [
            'tenant_id' => $t,
            'tax_type' => $tax_type,
            'period_year' => $year,
            'period_month' => $month,
            'period_start' => $period_start,
            'period_end' => $period_end,
            'filing_deadline' => $filing_deadline,
            'status' => 'open',
            'created_at' => current_time('mysql'),
        ]);
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods WHERE id = %d",
            $wpdb->insert_id
        ));
    }
    
    /**
     * Get filing deadline
     */
    public static function get_filing_deadline($tax_type, $year, $month, $tenant_id = null) {
        $t = $tenant_id ?: self::tenant_id();
        
        // Next month
        $next_month = $month + 1;
        $next_year = $year;
        if ($next_month > 12) {
            $next_month = 1;
            $next_year++;
        }
        
        switch ($tax_type) {
            case 'vat':
                $day = intval(self::get_setting('vat_filing_deadline_day', $t) ?? 21);
                break;
            case 'paye':
                $day = intval(self::get_setting('paye_filing_deadline_day', $t) ?? 10);
                break;
            case 'wht':
                $day = 21; // Same as VAT
                break;
            default:
                $day = 21;
        }
        
        return sprintf('%04d-%02d-%02d', $next_year, $next_month, $day);
    }
    
    // =========================================================================
    // TAX DASHBOARD / SUMMARY
    // =========================================================================
    
    /**
     * Get tax dashboard summary
     */
    public static function get_dashboard($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $current_year = intval(date('Y'));
        $current_month = intval(date('m'));
        
        // VAT for current month
        $vat = self::get_vat_summary($current_year, $current_month, $t);
        
        // PAYE for current month
        $paye = self::get_paye_summary($current_year, $current_month, $t);
        
        // WHT for current month
        $wht = self::get_wht_summary($current_year, $current_month, $t);
        
        // CIT estimate
        $cit = self::get_cit_estimate($current_year, $t);
        
        // Reserves
        $reserves = self::get_all_reserves($t);
        
        // Upcoming deadlines
        $deadlines = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods
             WHERE tenant_id = %d AND status NOT IN ('paid')
             AND filing_deadline >= CURDATE()
             ORDER BY filing_deadline ASC LIMIT 5",
            $t
        ));
        
        // Overdue
        $overdue = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tax_periods
             WHERE tenant_id = %d AND status NOT IN ('paid')
             AND filing_deadline < CURDATE()
             ORDER BY filing_deadline ASC",
            $t
        ));
        
        return [
            'period' => sprintf('%04d-%02d', $current_year, $current_month),
            
            'current_month' => [
                'vat_payable' => $vat['net_vat_payable'],
                'paye_payable' => $paye['total_paye'],
                'wht_payable' => $wht['totals']['wht_amount'],
            ],
            
            'cit' => $cit ? [
                'fiscal_year' => $cit->fiscal_year,
                'estimated_tax' => floatval($cit->total_tax),
                'amount_paid' => floatval($cit->amount_paid),
                'amount_due' => floatval($cit->amount_due),
            ] : null,
            
            'reserves' => $reserves,
            
            'upcoming_deadlines' => $deadlines,
            'overdue_count' => count($overdue),
            'overdue' => $overdue,
        ];
    }
}
