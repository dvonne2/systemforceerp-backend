<?php
/**
 * SystemForce ERP - P&L Statement Engine
 * 
 * Generates Profit & Loss statements with:
 * - Revenue - COGS = Gross Profit
 * - P&L by product/channel/DA/campaign
 * - Monthly/Quarterly/Yearly reports
 * - Comparative P&L (YoY, MoM)
 */

if (!defined('ABSPATH')) exit;

class SF_PL {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    // =========================================================================
    // GENERATE P&L STATEMENT
    // =========================================================================
    
    /**
     * Generate P&L for a period
     */
    public static function generate_pl($period_start, $period_end, $options = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_type = $options['period_type'] ?? 'custom';
        
        // Initialize P&L structure
        $pl = [
            'period_start' => $period_start,
            'period_end' => $period_end,
            'period_type' => $period_type,
            'generated_at' => current_time('mysql'),
            
            // Revenue Section
            'revenue' => [],
            'gross_revenue' => 0,
            'returns_refunds' => 0,
            'discounts' => 0,
            'net_revenue' => 0,
            
            // COGS Section
            'cogs' => [],
            'total_cogs' => 0,
            
            // Gross Profit
            'gross_profit' => 0,
            'gross_margin_pct' => 0,
            
            // Operating Expenses
            'operating_expenses' => [],
            'total_operating_expense' => 0,
            
            // Operating Income
            'operating_income' => 0,
            'operating_margin_pct' => 0,
            
            // Other Income/Expense
            'other_income' => 0,
            'interest_expense' => 0,
            
            // Net Income
            'income_before_tax' => 0,
            'tax_expense' => 0,
            'net_income' => 0,
            'net_margin_pct' => 0,
            
            // Metrics
            'orders_count' => 0,
            'units_sold' => 0,
            'avg_order_value' => 0,
        ];
        
        // =====================================================
        // REVENUE (From Orders/Invoices)
        // =====================================================
        
        // Sales Revenue from delivered orders
        $sales_data = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as order_count,
                COALESCE(SUM(total_amount), 0) as gross_revenue,
                COALESCE(SUM(discount_amount), 0) as discounts,
                COALESCE(SUM(CASE WHEN oi.quantity IS NOT NULL THEN oi.quantity ELSE 0 END), 0) as units
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_order_items oi ON o.id = oi.order_id
             WHERE o.tenant_id = %d 
             AND o.status IN ('delivered', 'completed')
             AND DATE(o.updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Returns/Refunds
        $returns = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'returned'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Delivery fees collected
        $delivery_fees = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(delivery_fee), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status IN ('delivered', 'completed')
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        $pl['revenue'] = [
            ['name' => 'Product Sales', 'amount' => floatval($sales_data->gross_revenue) - floatval($delivery_fees)],
            ['name' => 'Delivery Fees', 'amount' => floatval($delivery_fees)],
            ['name' => 'Sales Returns', 'amount' => -floatval($returns)],
            ['name' => 'Discounts', 'amount' => -floatval($sales_data->discounts)],
        ];
        
        $pl['gross_revenue'] = floatval($sales_data->gross_revenue);
        $pl['returns_refunds'] = floatval($returns);
        $pl['discounts'] = floatval($sales_data->discounts);
        $pl['net_revenue'] = $pl['gross_revenue'] - $pl['returns_refunds'] - $pl['discounts'];
        $pl['orders_count'] = intval($sales_data->order_count);
        $pl['units_sold'] = intval($sales_data->units);
        $pl['avg_order_value'] = $pl['orders_count'] > 0 ? $pl['net_revenue'] / $pl['orders_count'] : 0;
        
        // =====================================================
        // COST OF GOODS SOLD
        // =====================================================
        
        // From COGS transactions
        $cogs_data = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN transaction_type = 'sale' THEN total_cost ELSE 0 END), 0) as product_cogs,
                COALESCE(SUM(CASE WHEN transaction_type = 'return' THEN total_cost ELSE 0 END), 0) as return_cogs
             FROM {$wpdb->prefix}sf_cogs_transactions
             WHERE tenant_id = %d 
             AND transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        $product_cogs = floatval($cogs_data->product_cogs) + floatval($cogs_data->return_cogs);
        
        // Shipping costs from COGS
        $shipping_cogs = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(pc.shipping_cost + pc.freight_cost), 0)
             FROM {$wpdb->prefix}sf_cogs_transactions ct
             JOIN {$wpdb->prefix}sf_product_costs pc ON ct.product_id = pc.product_id AND pc.is_current = 1
             WHERE ct.tenant_id = %d AND ct.transaction_type = 'sale'
             AND ct.transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        // Packaging costs
        $packaging_cogs = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(pc.packaging_cost + pc.box_cost + pc.label_cost), 0)
             FROM {$wpdb->prefix}sf_cogs_transactions ct
             JOIN {$wpdb->prefix}sf_product_costs pc ON ct.product_id = pc.product_id AND pc.is_current = 1
             WHERE ct.tenant_id = %d AND ct.transaction_type = 'sale'
             AND ct.transaction_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $pl['cogs'] = [
            ['name' => 'Product Costs', 'amount' => $product_cogs],
            ['name' => 'Shipping/Freight', 'amount' => floatval($shipping_cogs)],
            ['name' => 'Packaging Materials', 'amount' => floatval($packaging_cogs)],
        ];
        
        $pl['total_cogs'] = $product_cogs + floatval($shipping_cogs) + floatval($packaging_cogs);
        
        // =====================================================
        // GROSS PROFIT
        // =====================================================
        
        $pl['gross_profit'] = $pl['net_revenue'] - $pl['total_cogs'];
        $pl['gross_margin_pct'] = $pl['net_revenue'] > 0 
            ? round(($pl['gross_profit'] / $pl['net_revenue']) * 100, 2) 
            : 0;
        
        // =====================================================
        // OPERATING EXPENSES
        // =====================================================
        
        // DA Fees
        $da_fees = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(da_fee), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status = 'delivered'
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Telesales Commission
        $telesales_commission = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(telesales_commission), 0) FROM {$wpdb->prefix}sf_orders
             WHERE tenant_id = %d AND status IN ('delivered', 'completed')
             AND DATE(updated_at) BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Ad Spend from channel margins
        $ad_spend = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(ad_spend), 0) FROM {$wpdb->prefix}sf_channel_margins
             WHERE tenant_id = %d AND period_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        ));
        
        // Get expenses from ledger if available
        $ledger_expenses = [];
        if (class_exists('SF_Ledger')) {
            $ledger_expenses = self::get_expenses_from_ledger($period_start, $period_end, $t);
        }
        
        $pl['operating_expenses'] = [
            'delivery' => [
                ['name' => 'DA Fees', 'amount' => floatval($da_fees)],
                ['name' => 'DA Bonuses', 'amount' => $ledger_expenses['da_bonuses'] ?? 0],
            ],
            'marketing' => [
                ['name' => 'Ad Spend (All Channels)', 'amount' => floatval($ad_spend)],
                ['name' => 'Telesales Commission', 'amount' => floatval($telesales_commission)],
                ['name' => 'Other Marketing', 'amount' => $ledger_expenses['other_marketing'] ?? 0],
            ],
            'payroll' => [
                ['name' => 'Salaries & Wages', 'amount' => $ledger_expenses['salaries'] ?? 0],
                ['name' => 'Benefits & PAYE', 'amount' => $ledger_expenses['benefits'] ?? 0],
            ],
            'facilities' => [
                ['name' => 'Rent', 'amount' => $ledger_expenses['rent'] ?? 0],
                ['name' => 'Utilities', 'amount' => $ledger_expenses['utilities'] ?? 0],
            ],
            'admin' => [
                ['name' => 'Office & Admin', 'amount' => $ledger_expenses['admin'] ?? 0],
                ['name' => 'Software & Tools', 'amount' => $ledger_expenses['software'] ?? 0],
                ['name' => 'Bank Charges', 'amount' => $ledger_expenses['bank_charges'] ?? 0],
            ],
        ];
        
        // Calculate totals
        $pl['da_fees'] = floatval($da_fees);
        $pl['telesales_commission'] = floatval($telesales_commission);
        $pl['ad_spend'] = floatval($ad_spend);
        $pl['marketing_expense'] = floatval($ad_spend) + floatval($telesales_commission) + ($ledger_expenses['other_marketing'] ?? 0);
        $pl['payroll_expense'] = ($ledger_expenses['salaries'] ?? 0) + ($ledger_expenses['benefits'] ?? 0);
        $pl['rent_expense'] = $ledger_expenses['rent'] ?? 0;
        $pl['utilities_expense'] = $ledger_expenses['utilities'] ?? 0;
        $pl['admin_expense'] = ($ledger_expenses['admin'] ?? 0) + ($ledger_expenses['software'] ?? 0) + ($ledger_expenses['bank_charges'] ?? 0);
        
        $pl['total_operating_expense'] = $pl['da_fees'] + $pl['marketing_expense'] + 
            $pl['payroll_expense'] + $pl['rent_expense'] + $pl['utilities_expense'] + $pl['admin_expense'];
        
        // =====================================================
        // OPERATING INCOME
        // =====================================================
        
        $pl['operating_income'] = $pl['gross_profit'] - $pl['total_operating_expense'];
        $pl['operating_margin_pct'] = $pl['net_revenue'] > 0 
            ? round(($pl['operating_income'] / $pl['net_revenue']) * 100, 2) 
            : 0;
        
        // =====================================================
        // OTHER INCOME/EXPENSE
        // =====================================================
        
        $pl['other_income'] = $ledger_expenses['other_income'] ?? 0;
        $pl['interest_expense'] = $ledger_expenses['interest'] ?? 0;
        $pl['interest_income'] = $ledger_expenses['interest_income'] ?? 0;
        
        // =====================================================
        // NET INCOME
        // =====================================================
        
        $pl['income_before_tax'] = $pl['operating_income'] + $pl['other_income'] - 
            $pl['interest_expense'] + $pl['interest_income'];
        
        // Tax calculation (simplified - 30% CIT for profitable businesses)
        $pl['tax_expense'] = $pl['income_before_tax'] > 0 
            ? $pl['income_before_tax'] * 0.30 
            : 0;
        
        // VAT collected
        $pl['vat_collected'] = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(vat_amount), 0) FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d AND status NOT IN ('draft', 'cancelled')
             AND invoice_date BETWEEN %s AND %s",
            $t, $period_start, $period_end
        )) ?: 0;
        
        $pl['net_income'] = $pl['income_before_tax'] - $pl['tax_expense'];
        $pl['net_margin_pct'] = $pl['net_revenue'] > 0 
            ? round(($pl['net_income'] / $pl['net_revenue']) * 100, 2) 
            : 0;
        
        return $pl;
    }
    
    /**
     * Get expenses from ledger accounts
     */
    private static function get_expenses_from_ledger($period_start, $period_end, $tenant_id) {
        global $wpdb;
        
        $expenses = [
            'da_bonuses' => 0,
            'other_marketing' => 0,
            'salaries' => 0,
            'benefits' => 0,
            'rent' => 0,
            'utilities' => 0,
            'admin' => 0,
            'software' => 0,
            'bank_charges' => 0,
            'other_income' => 0,
            'interest' => 0,
            'interest_income' => 0,
        ];
        
        // Get account mappings
        $mappings = $wpdb->get_results($wpdb->prepare(
            "SELECT account_id, pl_subcategory, pl_line_item 
             FROM {$wpdb->prefix}sf_pl_account_mappings 
             WHERE tenant_id = %d AND is_active = 1",
            $tenant_id
        ));
        
        if (empty($mappings)) {
            return $expenses;
        }
        
        // Build account to category map
        $account_map = [];
        foreach ($mappings as $m) {
            $account_map[$m->account_id] = $m->pl_subcategory . '/' . $m->pl_line_item;
        }
        
        // Get journal entry totals by account
        $entries = $wpdb->get_results($wpdb->prepare(
            "SELECT jl.account_id, 
                    SUM(jl.debit_amount) as total_debit,
                    SUM(jl.credit_amount) as total_credit
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_journal_entries je ON jl.entry_id = je.id
             WHERE je.tenant_id = %d AND je.status = 'posted'
             AND je.entry_date BETWEEN %s AND %s
             GROUP BY jl.account_id",
            $tenant_id, $period_start, $period_end
        ));
        
        foreach ($entries as $entry) {
            $category = $account_map[$entry->account_id] ?? null;
            if (!$category) continue;
            
            // For expenses, debit increases (positive)
            $amount = floatval($entry->total_debit) - floatval($entry->total_credit);
            
            // Map to expense categories
            if (strpos($category, 'delivery/DA Bonuses') !== false) {
                $expenses['da_bonuses'] += $amount;
            } elseif (strpos($category, 'marketing/Other') !== false) {
                $expenses['other_marketing'] += $amount;
            } elseif (strpos($category, 'payroll/Salaries') !== false) {
                $expenses['salaries'] += $amount;
            } elseif (strpos($category, 'payroll/') !== false) {
                $expenses['benefits'] += $amount;
            } elseif (strpos($category, 'facilities/Rent') !== false || strpos($category, 'facilities/Office') !== false || strpos($category, 'facilities/Warehouse') !== false) {
                $expenses['rent'] += $amount;
            } elseif (strpos($category, 'facilities/Utilities') !== false) {
                $expenses['utilities'] += $amount;
            } elseif (strpos($category, 'admin/Software') !== false) {
                $expenses['software'] += $amount;
            } elseif (strpos($category, 'admin/Bank') !== false) {
                $expenses['bank_charges'] += $amount;
            } elseif (strpos($category, 'admin/') !== false) {
                $expenses['admin'] += $amount;
            } elseif (strpos($category, 'other_income/') !== false) {
                $expenses['other_income'] += abs($amount); // Income is credit
            }
        }
        
        return $expenses;
    }
    
    // =========================================================================
    // P&L BY DIMENSION
    // =========================================================================
    
    /**
     * Generate P&L by Product
     */
    public static function generate_pl_by_product($period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                ct.product_id,
                ct.sku,
                ct.product_name,
                p.category,
                SUM(ct.quantity) as units_sold,
                SUM(ct.total_revenue) as gross_revenue,
                SUM(ct.total_cost) as cogs,
                SUM(ct.gross_margin) as gross_profit,
                COUNT(DISTINCT ct.source_id) as order_count
             FROM {$wpdb->prefix}sf_cogs_transactions ct
             LEFT JOIN {$wpdb->prefix}sf_products p ON ct.product_id = p.id
             WHERE ct.tenant_id = %d 
             AND ct.transaction_type = 'sale'
             AND ct.transaction_date BETWEEN %s AND %s
             GROUP BY ct.product_id, ct.sku
             ORDER BY gross_profit DESC",
            $t, $period_start, $period_end
        ));
        
        $result = [];
        foreach ($products as $p) {
            $margin_pct = $p->gross_revenue > 0 
                ? round(($p->gross_profit / $p->gross_revenue) * 100, 2) 
                : 0;
            
            $result[] = [
                'dimension_type' => 'product',
                'dimension_id' => $p->product_id,
                'dimension_name' => $p->product_name,
                'sku' => $p->sku,
                'category' => $p->category,
                'units_sold' => intval($p->units_sold),
                'orders_count' => intval($p->order_count),
                'gross_revenue' => floatval($p->gross_revenue),
                'cogs' => floatval($p->cogs),
                'gross_profit' => floatval($p->gross_profit),
                'gross_margin_pct' => $margin_pct,
            ];
        }
        
        return [
            'period_start' => $period_start,
            'period_end' => $period_end,
            'dimension' => 'product',
            'data' => $result,
            'totals' => self::calculate_dimension_totals($result),
        ];
    }
    
    /**
     * Generate P&L by Channel
     */
    public static function generate_pl_by_channel($period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $channels = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                cm.sales_channel,
                SUM(cm.orders_count) as order_count,
                SUM(cm.units_sold) as units_sold,
                SUM(cm.gross_revenue) as gross_revenue,
                SUM(cm.cogs) as cogs,
                SUM(cm.gross_margin) as gross_profit,
                SUM(cm.ad_spend) as ad_spend,
                SUM(cm.shipping_cost) as shipping_cost
             FROM {$wpdb->prefix}sf_channel_margins cm
             WHERE cm.tenant_id = %d 
             AND cm.period_date BETWEEN %s AND %s
             GROUP BY cm.sales_channel
             ORDER BY gross_profit DESC",
            $t, $period_start, $period_end
        ));
        
        $result = [];
        foreach ($channels as $ch) {
            $gross_margin_pct = $ch->gross_revenue > 0 
                ? round(($ch->gross_profit / $ch->gross_revenue) * 100, 2) 
                : 0;
            
            $contribution = floatval($ch->gross_profit) - floatval($ch->ad_spend);
            $contribution_pct = $ch->gross_revenue > 0 
                ? round(($contribution / $ch->gross_revenue) * 100, 2) 
                : 0;
            
            $roas = $ch->ad_spend > 0 ? round($ch->gross_revenue / $ch->ad_spend, 2) : 0;
            $cpa = $ch->order_count > 0 ? round($ch->ad_spend / $ch->order_count, 2) : 0;
            
            $result[] = [
                'dimension_type' => 'channel',
                'dimension_id' => null,
                'dimension_name' => ucfirst($ch->sales_channel),
                'channel_code' => $ch->sales_channel,
                'orders_count' => intval($ch->order_count),
                'units_sold' => intval($ch->units_sold),
                'gross_revenue' => floatval($ch->gross_revenue),
                'cogs' => floatval($ch->cogs),
                'gross_profit' => floatval($ch->gross_profit),
                'gross_margin_pct' => $gross_margin_pct,
                'ad_spend' => floatval($ch->ad_spend),
                'contribution_margin' => $contribution,
                'contribution_margin_pct' => $contribution_pct,
                'roas' => $roas,
                'cpa' => $cpa,
            ];
        }
        
        return [
            'period_start' => $period_start,
            'period_end' => $period_end,
            'dimension' => 'channel',
            'data' => $result,
            'totals' => self::calculate_dimension_totals($result),
        ];
    }
    
    /**
     * Generate P&L by DA (Delivery Agent)
     */
    public static function generate_pl_by_da($period_start, $period_end, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                o.da_id,
                da.name as da_name,
                da.phone as da_phone,
                COUNT(*) as order_count,
                SUM(o.total_amount) as gross_revenue,
                SUM(o.da_fee) as da_fees,
                SUM(CASE WHEN o.status = 'returned' THEN o.total_amount ELSE 0 END) as returns
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_delivery_agents da ON o.da_id = da.id
             WHERE o.tenant_id = %d 
             AND o.da_id IS NOT NULL
             AND o.status IN ('delivered', 'completed', 'returned')
             AND DATE(o.updated_at) BETWEEN %s AND %s
             GROUP BY o.da_id
             ORDER BY gross_revenue DESC",
            $t, $period_start, $period_end
        ));
        
        // Get COGS for orders by DA
        $da_cogs = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                o.da_id,
                SUM(ct.total_cost) as cogs
             FROM {$wpdb->prefix}sf_cogs_transactions ct
             JOIN {$wpdb->prefix}sf_orders o ON ct.source_type = 'order' AND ct.source_id = o.id
             WHERE ct.tenant_id = %d 
             AND ct.transaction_date BETWEEN %s AND %s
             GROUP BY o.da_id",
            $t, $period_start, $period_end
        ));
        
        $cogs_map = [];
        foreach ($da_cogs as $dc) {
            $cogs_map[$dc->da_id] = floatval($dc->cogs);
        }
        
        $result = [];
        foreach ($das as $da) {
            $cogs = $cogs_map[$da->da_id] ?? 0;
            $net_revenue = floatval($da->gross_revenue) - floatval($da->returns);
            $gross_profit = $net_revenue - $cogs;
            $contribution = $gross_profit - floatval($da->da_fees);
            
            $gross_margin_pct = $net_revenue > 0 
                ? round(($gross_profit / $net_revenue) * 100, 2) 
                : 0;
            
            $contribution_pct = $net_revenue > 0 
                ? round(($contribution / $net_revenue) * 100, 2) 
                : 0;
            
            $delivery_rate = $da->order_count > 0 
                ? round((($da->order_count - ($da->returns / ($da->gross_revenue / $da->order_count))) / $da->order_count) * 100, 2)
                : 0;
            
            $result[] = [
                'dimension_type' => 'da',
                'dimension_id' => $da->da_id,
                'dimension_name' => $da->da_name ?: "DA #{$da->da_id}",
                'da_phone' => $da->da_phone,
                'orders_count' => intval($da->order_count),
                'gross_revenue' => floatval($da->gross_revenue),
                'returns' => floatval($da->returns),
                'net_revenue' => $net_revenue,
                'cogs' => $cogs,
                'gross_profit' => $gross_profit,
                'gross_margin_pct' => $gross_margin_pct,
                'da_fees' => floatval($da->da_fees),
                'contribution_margin' => $contribution,
                'contribution_margin_pct' => $contribution_pct,
                'delivery_success_rate' => $delivery_rate,
            ];
        }
        
        return [
            'period_start' => $period_start,
            'period_end' => $period_end,
            'dimension' => 'da',
            'data' => $result,
            'totals' => self::calculate_dimension_totals($result),
        ];
    }
    
    /**
     * Generate P&L by Campaign (combines ad spend tracking)
     */
    public static function generate_pl_by_campaign($period_start, $period_end, $tenant_id = null) {
        // For now, use channel as campaign proxy
        // In future, this can be expanded with UTM tracking
        return self::generate_pl_by_channel($period_start, $period_end, $tenant_id);
    }
    
    /**
     * Calculate totals for dimensional data
     */
    private static function calculate_dimension_totals($data) {
        $totals = [
            'orders_count' => 0,
            'units_sold' => 0,
            'gross_revenue' => 0,
            'cogs' => 0,
            'gross_profit' => 0,
            'ad_spend' => 0,
            'contribution_margin' => 0,
        ];
        
        foreach ($data as $row) {
            $totals['orders_count'] += $row['orders_count'] ?? 0;
            $totals['units_sold'] += $row['units_sold'] ?? 0;
            $totals['gross_revenue'] += $row['gross_revenue'] ?? 0;
            $totals['cogs'] += $row['cogs'] ?? 0;
            $totals['gross_profit'] += $row['gross_profit'] ?? 0;
            $totals['ad_spend'] += $row['ad_spend'] ?? 0;
            $totals['contribution_margin'] += $row['contribution_margin'] ?? 0;
        }
        
        $totals['gross_margin_pct'] = $totals['gross_revenue'] > 0 
            ? round(($totals['gross_profit'] / $totals['gross_revenue']) * 100, 2) 
            : 0;
        
        return $totals;
    }
    
    // =========================================================================
    // PERIOD-BASED P&L
    // =========================================================================
    
    /**
     * Generate Monthly P&L
     */
    public static function generate_monthly_pl($year, $month, $tenant_id = null) {
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        return self::generate_pl($period_start, $period_end, [
            'period_type' => 'monthly',
            'fiscal_year' => $year,
            'fiscal_month' => $month,
        ], $tenant_id);
    }
    
    /**
     * Generate Quarterly P&L
     */
    public static function generate_quarterly_pl($year, $quarter, $tenant_id = null) {
        $start_month = (($quarter - 1) * 3) + 1;
        $end_month = $start_month + 2;
        
        $period_start = sprintf('%04d-%02d-01', $year, $start_month);
        $period_end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $end_month)));
        
        return self::generate_pl($period_start, $period_end, [
            'period_type' => 'quarterly',
            'fiscal_year' => $year,
            'fiscal_quarter' => $quarter,
        ], $tenant_id);
    }
    
    /**
     * Generate Yearly P&L
     */
    public static function generate_yearly_pl($year, $tenant_id = null) {
        $period_start = sprintf('%04d-01-01', $year);
        $period_end = sprintf('%04d-12-31', $year);
        
        return self::generate_pl($period_start, $period_end, [
            'period_type' => 'yearly',
            'fiscal_year' => $year,
        ], $tenant_id);
    }
    
    // =========================================================================
    // COMPARATIVE P&L
    // =========================================================================
    
    /**
     * Generate comparative P&L (YoY or custom periods)
     */
    public static function generate_comparative_pl($current_start, $current_end, $prior_start, $prior_end, $tenant_id = null) {
        $t = $tenant_id ?: self::tenant_id();
        
        $current = self::generate_pl($current_start, $current_end, [], $t);
        $prior = self::generate_pl($prior_start, $prior_end, [], $t);
        
        // Calculate variances
        $comparison = [
            'current_period' => [
                'start' => $current_start,
                'end' => $current_end,
                'data' => $current,
            ],
            'prior_period' => [
                'start' => $prior_start,
                'end' => $prior_end,
                'data' => $prior,
            ],
            'variance' => [],
        ];
        
        // Calculate key variances
        $metrics = [
            'net_revenue', 'total_cogs', 'gross_profit', 'total_operating_expense',
            'operating_income', 'net_income', 'orders_count', 'units_sold'
        ];
        
        foreach ($metrics as $metric) {
            $curr_val = $current[$metric] ?? 0;
            $prior_val = $prior[$metric] ?? 0;
            $change = $curr_val - $prior_val;
            $change_pct = $prior_val != 0 ? round(($change / abs($prior_val)) * 100, 2) : ($curr_val > 0 ? 100 : 0);
            
            $comparison['variance'][$metric] = [
                'current' => $curr_val,
                'prior' => $prior_val,
                'change' => $change,
                'change_pct' => $change_pct,
                'trend' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat'),
            ];
        }
        
        // Margin comparisons
        $comparison['variance']['gross_margin_pct'] = [
            'current' => $current['gross_margin_pct'],
            'prior' => $prior['gross_margin_pct'],
            'change' => $current['gross_margin_pct'] - $prior['gross_margin_pct'],
        ];
        
        $comparison['variance']['net_margin_pct'] = [
            'current' => $current['net_margin_pct'],
            'prior' => $prior['net_margin_pct'],
            'change' => $current['net_margin_pct'] - $prior['net_margin_pct'],
        ];
        
        return $comparison;
    }
    
    /**
     * Generate YoY comparison
     */
    public static function generate_yoy_comparison($year, $month = null, $tenant_id = null) {
        if ($month) {
            // Monthly YoY
            $current_start = sprintf('%04d-%02d-01', $year, $month);
            $current_end = date('Y-m-t', strtotime($current_start));
            $prior_start = sprintf('%04d-%02d-01', $year - 1, $month);
            $prior_end = date('Y-m-t', strtotime($prior_start));
        } else {
            // Full year YoY
            $current_start = sprintf('%04d-01-01', $year);
            $current_end = sprintf('%04d-12-31', $year);
            $prior_start = sprintf('%04d-01-01', $year - 1);
            $prior_end = sprintf('%04d-12-31', $year - 1);
        }
        
        return self::generate_comparative_pl($current_start, $current_end, $prior_start, $prior_end, $tenant_id);
    }
    
    /**
     * Generate MoM comparison
     */
    public static function generate_mom_comparison($year, $month, $tenant_id = null) {
        $current_start = sprintf('%04d-%02d-01', $year, $month);
        $current_end = date('Y-m-t', strtotime($current_start));
        
        // Previous month
        $prior_date = strtotime("$current_start -1 month");
        $prior_start = date('Y-m-01', $prior_date);
        $prior_end = date('Y-m-t', $prior_date);
        
        return self::generate_comparative_pl($current_start, $current_end, $prior_start, $prior_end, $tenant_id);
    }
    
    // =========================================================================
    // SNAPSHOT MANAGEMENT
    // =========================================================================
    
    /**
     * Save P&L snapshot
     */
    public static function save_snapshot($pl_data, $name = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_type = $pl_data['period_type'] ?? 'custom';
        $period_start = $pl_data['period_start'];
        $period_end = $pl_data['period_end'];
        
        $name = $name ?: self::generate_snapshot_name($period_type, $period_start, $period_end);
        
        // Check for existing
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_pl_snapshots 
             WHERE tenant_id = %d AND period_type = %s AND period_start = %s AND period_end = %s",
            $t, $period_type, $period_start, $period_end
        ));
        
        $data = [
            'tenant_id' => $t,
            'snapshot_name' => $name,
            'period_type' => $period_type,
            'period_start' => $period_start,
            'period_end' => $period_end,
            'fiscal_year' => intval(date('Y', strtotime($period_start))),
            'fiscal_quarter' => ceil(intval(date('m', strtotime($period_start))) / 3),
            'fiscal_month' => intval(date('m', strtotime($period_start))),
            
            'gross_revenue' => $pl_data['gross_revenue'],
            'returns_refunds' => $pl_data['returns_refunds'],
            'discounts' => $pl_data['discounts'],
            'net_revenue' => $pl_data['net_revenue'],
            
            'cogs' => $pl_data['total_cogs'],
            
            'gross_profit' => $pl_data['gross_profit'],
            'gross_margin_pct' => $pl_data['gross_margin_pct'],
            
            'marketing_expense' => $pl_data['marketing_expense'],
            'ad_spend' => $pl_data['ad_spend'],
            'da_fees' => $pl_data['da_fees'],
            'telesales_commission' => $pl_data['telesales_commission'],
            'payroll_expense' => $pl_data['payroll_expense'],
            'rent_expense' => $pl_data['rent_expense'],
            'utilities_expense' => $pl_data['utilities_expense'],
            'admin_expense' => $pl_data['admin_expense'],
            'total_operating_expense' => $pl_data['total_operating_expense'],
            
            'operating_income' => $pl_data['operating_income'],
            'operating_margin_pct' => $pl_data['operating_margin_pct'],
            
            'other_income' => $pl_data['other_income'],
            'interest_expense' => $pl_data['interest_expense'],
            
            'income_before_tax' => $pl_data['income_before_tax'],
            'tax_expense' => $pl_data['tax_expense'],
            'vat_collected' => $pl_data['vat_collected'] ?? 0,
            'net_income' => $pl_data['net_income'],
            'net_margin_pct' => $pl_data['net_margin_pct'],
            
            'orders_count' => $pl_data['orders_count'],
            'units_sold' => $pl_data['units_sold'],
            'avg_order_value' => $pl_data['avg_order_value'],
            
            'status' => 'draft',
            'created_by' => get_current_user_id(),
            'updated_at' => current_time('mysql'),
        ];
        
        if ($existing) {
            $wpdb->update($wpdb->prefix . 'sf_pl_snapshots', $data, ['id' => $existing]);
            return $existing;
        } else {
            $data['created_at'] = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'sf_pl_snapshots', $data);
            return $wpdb->insert_id;
        }
    }
    
    /**
     * Generate snapshot name
     */
    private static function generate_snapshot_name($period_type, $start, $end) {
        switch ($period_type) {
            case 'monthly':
                return 'P&L ' . date('F Y', strtotime($start));
            case 'quarterly':
                $q = ceil(intval(date('m', strtotime($start))) / 3);
                return 'P&L Q' . $q . ' ' . date('Y', strtotime($start));
            case 'yearly':
                return 'P&L FY' . date('Y', strtotime($start));
            default:
                return 'P&L ' . date('M j', strtotime($start)) . ' - ' . date('M j, Y', strtotime($end));
        }
    }
    
    /**
     * Get saved snapshots
     */
    public static function get_snapshots($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['fiscal_year'])) {
            $where .= " AND fiscal_year = %d";
            $params[] = intval($filters['fiscal_year']);
        }
        
        if (!empty($filters['period_type'])) {
            $where .= " AND period_type = %s";
            $params[] = $filters['period_type'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pl_snapshots 
             $where ORDER BY period_start DESC",
            $params
        ));
    }
    
    /**
     * Get snapshot by ID
     */
    public static function get_snapshot($snapshot_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pl_snapshots WHERE id = %d AND tenant_id = %d",
            $snapshot_id, $t
        ));
    }
    
    /**
     * Lock/Finalize snapshot
     */
    public static function lock_snapshot($snapshot_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->update($wpdb->prefix . 'sf_pl_snapshots', [
            'status' => 'final',
            'is_locked' => 1,
            'locked_at' => current_time('mysql'),
            'locked_by' => get_current_user_id(),
        ], ['id' => $snapshot_id, 'tenant_id' => $t]);
        
        return true;
    }
}
