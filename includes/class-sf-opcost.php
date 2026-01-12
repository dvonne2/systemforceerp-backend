<?php
/**
 * SystemForce ERP - Operating Cost Tracking Engine
 * 
 * Handles:
 * - Fixed costs (rent, utilities, subscriptions)
 * - Variable costs (ads, packaging, returns)
 * - Department costing
 * - Cost per order by department
 */

if (!defined('ABSPATH')) exit;

class SF_OpCost {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'COST') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // DEPARTMENTS
    // =========================================================================
    
    /**
     * Create department
     */
    public static function create_department($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_departments', [
            'tenant_id' => $t,
            'department_code' => strtoupper(sanitize_text_field($data['department_code'])),
            'department_name' => sanitize_text_field($data['department_name']),
            'parent_id' => $data['parent_id'] ?? null,
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'cost_center_code' => $data['cost_center_code'] ?? null,
            'manager_name' => sanitize_text_field($data['manager_name'] ?? ''),
            'monthly_budget' => floatval($data['monthly_budget'] ?? 0),
            'annual_budget' => floatval($data['annual_budget'] ?? 0),
            'created_at' => current_time('mysql'),
        ]);
        
        return [
            'department_id' => $wpdb->insert_id,
            'department_code' => strtoupper($data['department_code']),
        ];
    }
    
    /**
     * Get departments
     */
    public static function get_departments($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT d.*, p.department_name as parent_name
             FROM {$wpdb->prefix}sf_departments d
             LEFT JOIN {$wpdb->prefix}sf_departments p ON d.parent_id = p.id
             WHERE d.tenant_id = %d AND d.is_active = 1
             ORDER BY d.department_name",
            $t
        ));
    }
    
    /**
     * Get department by ID
     */
    public static function get_department($id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_departments 
             WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
    }
    
    // =========================================================================
    // COST CATEGORIES
    // =========================================================================
    
    /**
     * Create cost category
     */
    public static function create_category($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_cost_categories', [
            'tenant_id' => $t,
            'category_code' => strtoupper(sanitize_text_field($data['category_code'])),
            'category_name' => sanitize_text_field($data['category_name']),
            'cost_type' => $data['cost_type'] ?? 'fixed',
            'classification' => $data['classification'] ?? 'other',
            'parent_id' => $data['parent_id'] ?? null,
            'ledger_account_code' => $data['ledger_account_code'] ?? null,
            'cost_driver' => $data['cost_driver'] ?? 'none',
            'default_rate' => floatval($data['default_rate'] ?? 0),
            'monthly_budget' => floatval($data['monthly_budget'] ?? 0),
            'created_at' => current_time('mysql'),
        ]);
        
        return [
            'category_id' => $wpdb->insert_id,
            'category_code' => strtoupper($data['category_code']),
        ];
    }
    
    /**
     * Get cost categories
     */
    public static function get_categories($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d AND is_active = 1";
        $params = [$t];
        
        if (!empty($filters['cost_type'])) {
            $where .= " AND cost_type = %s";
            $params[] = $filters['cost_type'];
        }
        
        if (!empty($filters['classification'])) {
            $where .= " AND classification = %s";
            $params[] = $filters['classification'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cost_categories 
             $where ORDER BY cost_type, category_name",
            $params
        ));
    }
    
    /**
     * Get category by ID
     */
    public static function get_category($id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cost_categories 
             WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
    }
    
    // =========================================================================
    // COST ENTRIES
    // =========================================================================
    
    /**
     * Record cost entry
     */
    public static function record_cost($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $category = self::get_category($data['category_id'], $t);
        if (!$category) {
            return new WP_Error('invalid_category', __('Cost category not found', 'systemforce-erp'));
        }
        
        $amount = floatval($data['amount']);
        $quantity = floatval($data['quantity'] ?? 1);
        $unit_cost = $quantity > 0 ? $amount / $quantity : $amount;
        
        $ref = self::generate_ref('COST');
        
        $wpdb->insert($wpdb->prefix . 'sf_cost_entries', [
            'tenant_id' => $t,
            'entry_ref' => $ref,
            'entry_date' => $data['entry_date'] ?? date('Y-m-d'),
            'category_id' => $data['category_id'],
            'department_id' => $data['department_id'] ?? null,
            'cost_type' => $category->cost_type,
            'amount' => $amount,
            'quantity' => $quantity,
            'unit_cost' => $unit_cost,
            'description' => sanitize_text_field($data['description'] ?? ''),
            'vendor_name' => sanitize_text_field($data['vendor_name'] ?? ''),
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'invoice_number' => $data['invoice_number'] ?? null,
            'period_start' => $data['period_start'] ?? null,
            'period_end' => $data['period_end'] ?? null,
            'order_count' => $data['order_count'] ?? null,
            'unit_count' => $data['unit_count'] ?? null,
            'is_recurring' => ($data['is_recurring'] ?? false) ? 1 : 0,
            'recurrence_id' => $data['recurrence_id'] ?? null,
            'status' => 'posted',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $entry_id = $wpdb->insert_id;
        
        // Create journal entry if ledger exists
        if (class_exists('SF_Ledger') && $category->ledger_account_code) {
            $journal_id = SF_Ledger::create_journal_entry([
                'entry_date' => $data['entry_date'] ?? date('Y-m-d'),
                'description' => $category->category_name . ': ' . ($data['description'] ?? ''),
                'reference' => $ref,
                'lines' => [
                    ['account_code' => $category->ledger_account_code, 'debit' => $amount, 'credit' => 0],
                    ['account_code' => '2100', 'debit' => 0, 'credit' => $amount], // Accounts Payable or Cash
                ],
            ], $t);
            
            if (!is_wp_error($journal_id)) {
                $wpdb->update($wpdb->prefix . 'sf_cost_entries', 
                    ['journal_entry_id' => $journal_id], 
                    ['id' => $entry_id]
                );
            }
        }
        
        return [
            'entry_id' => $entry_id,
            'entry_ref' => $ref,
            'amount' => $amount,
            'cost_type' => $category->cost_type,
        ];
    }
    
    /**
     * Get cost entries
     */
    public static function get_entries($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE ce.tenant_id = %d AND ce.status = 'posted'";
        $params = [$t];
        
        if (!empty($filters['category_id'])) {
            $where .= " AND ce.category_id = %d";
            $params[] = intval($filters['category_id']);
        }
        
        if (!empty($filters['department_id'])) {
            $where .= " AND ce.department_id = %d";
            $params[] = intval($filters['department_id']);
        }
        
        if (!empty($filters['cost_type'])) {
            $where .= " AND ce.cost_type = %s";
            $params[] = $filters['cost_type'];
        }
        
        if (!empty($filters['from_date'])) {
            $where .= " AND ce.entry_date >= %s";
            $params[] = $filters['from_date'];
        }
        
        if (!empty($filters['to_date'])) {
            $where .= " AND ce.entry_date <= %s";
            $params[] = $filters['to_date'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ce.*, cc.category_name, cc.cost_type as category_cost_type,
                    cc.classification, d.department_name
             FROM {$wpdb->prefix}sf_cost_entries ce
             JOIN {$wpdb->prefix}sf_cost_categories cc ON ce.category_id = cc.id
             LEFT JOIN {$wpdb->prefix}sf_departments d ON ce.department_id = d.id
             $where ORDER BY ce.entry_date DESC, ce.id DESC",
            $params
        ));
    }
    
    // =========================================================================
    // RECURRING COSTS
    // =========================================================================
    
    /**
     * Create recurring cost
     */
    public static function create_recurring($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $start_date = $data['start_date'];
        $frequency = $data['frequency'] ?? 'monthly';
        
        // Calculate next due date
        $next_due = self::calculate_next_due($start_date, $frequency, $data['day_of_month'] ?? null);
        
        $wpdb->insert($wpdb->prefix . 'sf_recurring_costs', [
            'tenant_id' => $t,
            'recurrence_name' => sanitize_text_field($data['recurrence_name']),
            'category_id' => intval($data['category_id']),
            'department_id' => $data['department_id'] ?? null,
            'amount' => floatval($data['amount']),
            'frequency' => $frequency,
            'day_of_month' => $data['day_of_month'] ?? null,
            'day_of_week' => $data['day_of_week'] ?? null,
            'start_date' => $start_date,
            'end_date' => $data['end_date'] ?? null,
            'next_due_date' => $next_due,
            'vendor_name' => sanitize_text_field($data['vendor_name'] ?? ''),
            'description' => sanitize_text_field($data['description'] ?? ''),
            'auto_post' => ($data['auto_post'] ?? true) ? 1 : 0,
            'created_at' => current_time('mysql'),
        ]);
        
        return [
            'recurrence_id' => $wpdb->insert_id,
            'next_due_date' => $next_due,
        ];
    }
    
    /**
     * Calculate next due date
     */
    private static function calculate_next_due($start_date, $frequency, $day_of_month = null) {
        $start = strtotime($start_date);
        $today = strtotime(date('Y-m-d'));
        
        if ($start > $today) {
            return $start_date;
        }
        
        $increments = [
            'daily' => '+1 day',
            'weekly' => '+1 week',
            'bi_weekly' => '+2 weeks',
            'monthly' => '+1 month',
            'quarterly' => '+3 months',
            'annually' => '+1 year',
        ];
        
        $increment = $increments[$frequency] ?? '+1 month';
        $next = $start;
        
        while ($next <= $today) {
            $next = strtotime($increment, $next);
        }
        
        // Adjust for day of month if specified
        if ($day_of_month && in_array($frequency, ['monthly', 'quarterly', 'annually'])) {
            $next = strtotime(date('Y-m-', $next) . sprintf('%02d', min($day_of_month, date('t', $next))));
            if ($next <= $today) {
                $next = strtotime($increment, $next);
            }
        }
        
        return date('Y-m-d', $next);
    }
    
    /**
     * Get recurring costs
     */
    public static function get_recurring_costs($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT rc.*, cc.category_name, cc.cost_type, d.department_name
             FROM {$wpdb->prefix}sf_recurring_costs rc
             JOIN {$wpdb->prefix}sf_cost_categories cc ON rc.category_id = cc.id
             LEFT JOIN {$wpdb->prefix}sf_departments d ON rc.department_id = d.id
             WHERE rc.tenant_id = %d AND rc.is_active = 1
             ORDER BY rc.next_due_date",
            $t
        ));
    }
    
    /**
     * Process due recurring costs
     */
    public static function process_recurring($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $due = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_recurring_costs
             WHERE tenant_id = %d AND is_active = 1 AND auto_post = 1
             AND next_due_date <= CURDATE()
             AND (end_date IS NULL OR end_date >= CURDATE())",
            $t
        ));
        
        $posted = [];
        
        foreach ($due as $rec) {
            // Create cost entry
            $result = self::record_cost([
                'category_id' => $rec->category_id,
                'department_id' => $rec->department_id,
                'amount' => $rec->amount,
                'entry_date' => $rec->next_due_date,
                'description' => $rec->recurrence_name . ' - ' . $rec->description,
                'vendor_name' => $rec->vendor_name,
                'is_recurring' => true,
                'recurrence_id' => $rec->id,
            ], $t);
            
            if (!is_wp_error($result)) {
                // Update recurring record
                $next_due = self::calculate_next_due($rec->next_due_date, $rec->frequency, $rec->day_of_month);
                
                $wpdb->update($wpdb->prefix . 'sf_recurring_costs', [
                    'last_posted_date' => $rec->next_due_date,
                    'next_due_date' => $next_due,
                    'total_posted' => $rec->total_posted + $rec->amount,
                    'post_count' => $rec->post_count + 1,
                    'updated_at' => current_time('mysql'),
                ], ['id' => $rec->id]);
                
                $posted[] = $result;
            }
        }
        
        return [
            'processed' => count($posted),
            'entries' => $posted,
        ];
    }
    
    // =========================================================================
    // COST SUMMARIES
    // =========================================================================
    
    /**
     * Get cost summary for period
     */
    public static function get_period_summary($year, $month, $department_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        $dept_filter = "";
        $params = [$t, $period_start, $period_end];
        
        if ($department_id) {
            $dept_filter = " AND ce.department_id = %d";
            $params[] = $department_id;
        }
        
        // Get totals by classification
        $by_class = $wpdb->get_results($wpdb->prepare(
            "SELECT cc.classification, cc.cost_type,
                    COALESCE(SUM(ce.amount), 0) as total
             FROM {$wpdb->prefix}sf_cost_entries ce
             JOIN {$wpdb->prefix}sf_cost_categories cc ON ce.category_id = cc.id
             WHERE ce.tenant_id = %d AND ce.status = 'posted'
             AND ce.entry_date BETWEEN %s AND %s
             $dept_filter
             GROUP BY cc.classification, cc.cost_type",
            $params
        ));
        
        // Build summary
        $fixed = ['rent' => 0, 'utilities' => 0, 'subscriptions' => 0, 'salaries' => 0, 
                  'insurance' => 0, 'maintenance' => 0, 'other' => 0];
        $variable = ['advertising' => 0, 'packaging' => 0, 'shipping' => 0, 
                     'returns' => 0, 'commissions' => 0, 'other' => 0];
        $total_fixed = 0;
        $total_variable = 0;
        
        foreach ($by_class as $row) {
            $amount = floatval($row->total);
            
            if ($row->cost_type === 'fixed') {
                $total_fixed += $amount;
                if (isset($fixed[$row->classification])) {
                    $fixed[$row->classification] = $amount;
                } else {
                    $fixed['other'] += $amount;
                }
            } else {
                $total_variable += $amount;
                if (isset($variable[$row->classification])) {
                    $variable[$row->classification] = $amount;
                } else {
                    $variable['other'] += $amount;
                }
            }
        }
        
        $total_costs = $total_fixed + $total_variable;
        
        // Get order count for per-order calculations
        $order_count = self::get_order_count($year, $month, $department_id, $t);
        
        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'department_id' => $department_id,
            
            'fixed_costs' => [
                'rent' => $fixed['rent'],
                'utilities' => $fixed['utilities'],
                'subscriptions' => $fixed['subscriptions'],
                'salaries' => $fixed['salaries'],
                'insurance' => $fixed['insurance'],
                'maintenance' => $fixed['maintenance'],
                'other' => $fixed['other'],
                'total' => $total_fixed,
            ],
            
            'variable_costs' => [
                'advertising' => $variable['advertising'],
                'packaging' => $variable['packaging'],
                'shipping' => $variable['shipping'],
                'returns' => $variable['returns'],
                'commissions' => $variable['commissions'],
                'other' => $variable['other'],
                'total' => $total_variable,
            ],
            
            'total_costs' => $total_costs,
            
            'order_metrics' => [
                'order_count' => $order_count,
                'cost_per_order' => $order_count > 0 ? round($total_costs / $order_count, 4) : 0,
                'fixed_per_order' => $order_count > 0 ? round($total_fixed / $order_count, 4) : 0,
                'variable_per_order' => $order_count > 0 ? round($total_variable / $order_count, 4) : 0,
            ],
        ];
    }
    
    /**
     * Get order count for period
     */
    private static function get_order_count($year, $month, $department_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        // Try to get from order costs table first
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_order_costs
             WHERE tenant_id = %d AND order_date BETWEEN %s AND %s"
             . ($department_id ? " AND department_id = %d" : ""),
            $department_id 
                ? [$t, $period_start, $period_end, $department_id]
                : [$t, $period_start, $period_end]
        ));
        
        if ($count > 0) return intval($count);
        
        // Fall back to orders table
        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}sf_orders'")) {
            return intval($wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders
                 WHERE tenant_id = %d AND created_at BETWEEN %s AND %s",
                $t, $period_start . ' 00:00:00', $period_end . ' 23:59:59'
            )));
        }
        
        return 0;
    }
    
    // =========================================================================
    // DEPARTMENT COSTING
    // =========================================================================
    
    /**
     * Get costs by department
     */
    public static function get_costs_by_department($year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT d.id, d.department_code, d.department_name, d.monthly_budget,
                    COALESCE(SUM(CASE WHEN cc.cost_type = 'fixed' THEN ce.amount ELSE 0 END), 0) as fixed_costs,
                    COALESCE(SUM(CASE WHEN cc.cost_type = 'variable' THEN ce.amount ELSE 0 END), 0) as variable_costs,
                    COALESCE(SUM(ce.amount), 0) as total_costs
             FROM {$wpdb->prefix}sf_departments d
             LEFT JOIN {$wpdb->prefix}sf_cost_entries ce ON d.id = ce.department_id 
                 AND ce.entry_date BETWEEN %s AND %s AND ce.status = 'posted'
             LEFT JOIN {$wpdb->prefix}sf_cost_categories cc ON ce.category_id = cc.id
             WHERE d.tenant_id = %d AND d.is_active = 1
             GROUP BY d.id, d.department_code, d.department_name, d.monthly_budget
             ORDER BY d.department_name",
            $period_start, $period_end, $t
        ));
        
        // Add order counts and per-order metrics
        foreach ($results as &$dept) {
            $order_count = self::get_order_count($year, $month, $dept->id, $t);
            $total = floatval($dept->total_costs);
            
            $dept->order_count = $order_count;
            $dept->cost_per_order = $order_count > 0 ? round($total / $order_count, 4) : 0;
            $dept->budget_variance = floatval($dept->monthly_budget) - $total;
            $dept->budget_utilization = $dept->monthly_budget > 0 
                ? round(($total / $dept->monthly_budget) * 100, 2) 
                : 0;
        }
        
        return $results;
    }
    
    /**
     * Allocate costs to departments
     */
    public static function allocate_costs($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_cost_allocations', [
            'tenant_id' => $t,
            'allocation_date' => $data['allocation_date'] ?? date('Y-m-d'),
            'cost_entry_id' => $data['cost_entry_id'] ?? null,
            'source_department_id' => $data['source_department_id'] ?? null,
            'target_department_id' => intval($data['target_department_id']),
            'allocation_method' => $data['allocation_method'] ?? 'percentage',
            'allocation_percentage' => $data['allocation_percentage'] ?? null,
            'allocated_amount' => floatval($data['allocated_amount']),
            'period_year' => intval($data['period_year'] ?? date('Y')),
            'period_month' => intval($data['period_month'] ?? date('m')),
            'description' => sanitize_text_field($data['description'] ?? ''),
            'created_at' => current_time('mysql'),
        ]);
        
        return ['allocation_id' => $wpdb->insert_id];
    }
    
    // =========================================================================
    // ORDER COST TRACKING
    // =========================================================================
    
    /**
     * Record order costs
     */
    public static function record_order_costs($order_id, $costs, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $product_cost = floatval($costs['product_cost'] ?? 0);
        $packaging_cost = floatval($costs['packaging_cost'] ?? 0);
        $shipping_cost = floatval($costs['shipping_cost'] ?? 0);
        $da_fee = floatval($costs['da_fee'] ?? 0);
        $payment_processing = floatval($costs['payment_processing'] ?? 0);
        $allocated_fixed = floatval($costs['allocated_fixed'] ?? 0);
        $allocated_variable = floatval($costs['allocated_variable'] ?? 0);
        
        $total_direct = $product_cost + $packaging_cost + $shipping_cost + $da_fee + $payment_processing;
        $total_overhead = $allocated_fixed + $allocated_variable;
        $total_cost = $total_direct + $total_overhead;
        
        $order_value = floatval($costs['order_value'] ?? 0);
        $gross_margin = $order_value - $total_cost;
        $margin_pct = $order_value > 0 ? round(($gross_margin / $order_value) * 100, 2) : 0;
        
        $wpdb->replace($wpdb->prefix . 'sf_order_costs', [
            'tenant_id' => $t,
            'order_id' => $order_id,
            'order_date' => $costs['order_date'] ?? date('Y-m-d'),
            'department_id' => $costs['department_id'] ?? null,
            'product_cost' => $product_cost,
            'packaging_cost' => $packaging_cost,
            'shipping_cost' => $shipping_cost,
            'da_fee' => $da_fee,
            'payment_processing' => $payment_processing,
            'allocated_fixed' => $allocated_fixed,
            'allocated_variable' => $allocated_variable,
            'total_direct_cost' => $total_direct,
            'total_overhead' => $total_overhead,
            'total_cost' => $total_cost,
            'order_value' => $order_value,
            'gross_margin' => $gross_margin,
            'margin_percentage' => $margin_pct,
            'order_status' => $costs['order_status'] ?? null,
            'updated_at' => current_time('mysql'),
        ]);
        
        return [
            'order_id' => $order_id,
            'total_cost' => $total_cost,
            'gross_margin' => $gross_margin,
            'margin_percentage' => $margin_pct,
        ];
    }
    
    /**
     * Get cost per order analysis
     */
    public static function get_cost_per_order_analysis($year, $month, $department_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        
        $dept_filter = $department_id ? " AND department_id = %d" : "";
        $params = $department_id 
            ? [$t, $period_start, $period_end, $department_id]
            : [$t, $period_start, $period_end];
        
        $analysis = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as order_count,
                COALESCE(SUM(order_value), 0) as total_revenue,
                COALESCE(SUM(total_cost), 0) as total_costs,
                COALESCE(SUM(gross_margin), 0) as total_margin,
                COALESCE(AVG(total_cost), 0) as avg_cost_per_order,
                COALESCE(AVG(margin_percentage), 0) as avg_margin_pct,
                
                -- Cost breakdown
                COALESCE(SUM(product_cost), 0) as total_product_cost,
                COALESCE(SUM(packaging_cost), 0) as total_packaging_cost,
                COALESCE(SUM(shipping_cost), 0) as total_shipping_cost,
                COALESCE(SUM(da_fee), 0) as total_da_fees,
                COALESCE(SUM(payment_processing), 0) as total_processing,
                COALESCE(SUM(allocated_fixed), 0) as total_allocated_fixed,
                COALESCE(SUM(allocated_variable), 0) as total_allocated_variable,
                COALESCE(SUM(total_direct_cost), 0) as total_direct,
                COALESCE(SUM(total_overhead), 0) as total_overhead
             FROM {$wpdb->prefix}sf_order_costs
             WHERE tenant_id = %d AND order_date BETWEEN %s AND %s $dept_filter",
            $params
        ));
        
        $order_count = intval($analysis->order_count);
        
        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'department_id' => $department_id,
            'order_count' => $order_count,
            
            'totals' => [
                'revenue' => floatval($analysis->total_revenue),
                'costs' => floatval($analysis->total_costs),
                'margin' => floatval($analysis->total_margin),
            ],
            
            'per_order' => [
                'average_revenue' => $order_count > 0 ? round($analysis->total_revenue / $order_count, 2) : 0,
                'average_cost' => round(floatval($analysis->avg_cost_per_order), 2),
                'average_margin' => round(floatval($analysis->avg_margin_pct), 2),
            ],
            
            'cost_breakdown' => [
                'product_cost' => floatval($analysis->total_product_cost),
                'packaging' => floatval($analysis->total_packaging_cost),
                'shipping' => floatval($analysis->total_shipping_cost),
                'da_fees' => floatval($analysis->total_da_fees),
                'payment_processing' => floatval($analysis->total_processing),
                'direct_total' => floatval($analysis->total_direct),
                'allocated_fixed' => floatval($analysis->total_allocated_fixed),
                'allocated_variable' => floatval($analysis->total_allocated_variable),
                'overhead_total' => floatval($analysis->total_overhead),
            ],
            
            'per_order_breakdown' => $order_count > 0 ? [
                'product' => round($analysis->total_product_cost / $order_count, 2),
                'packaging' => round($analysis->total_packaging_cost / $order_count, 2),
                'shipping' => round($analysis->total_shipping_cost / $order_count, 2),
                'da_fee' => round($analysis->total_da_fees / $order_count, 2),
                'processing' => round($analysis->total_processing / $order_count, 2),
                'direct' => round($analysis->total_direct / $order_count, 2),
                'overhead' => round($analysis->total_overhead / $order_count, 2),
            ] : null,
        ];
    }
    
    // =========================================================================
    // DASHBOARD
    // =========================================================================
    
    /**
     * Get operating cost dashboard
     */
    public static function get_dashboard($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $current_year = intval(date('Y'));
        $current_month = intval(date('m'));
        
        // Current month summary
        $current = self::get_period_summary($current_year, $current_month, null, $t);
        
        // Previous month for comparison
        $prev_month = $current_month - 1;
        $prev_year = $current_year;
        if ($prev_month < 1) {
            $prev_month = 12;
            $prev_year--;
        }
        $previous = self::get_period_summary($prev_year, $prev_month, null, $t);
        
        // Calculate changes
        $total_change = $current['total_costs'] - $previous['total_costs'];
        $total_change_pct = $previous['total_costs'] > 0 
            ? round(($total_change / $previous['total_costs']) * 100, 2) 
            : 0;
        
        // YTD totals
        $ytd = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN cc.cost_type = 'fixed' THEN ce.amount ELSE 0 END), 0) as fixed,
                COALESCE(SUM(CASE WHEN cc.cost_type = 'variable' THEN ce.amount ELSE 0 END), 0) as variable,
                COALESCE(SUM(ce.amount), 0) as total
             FROM {$wpdb->prefix}sf_cost_entries ce
             JOIN {$wpdb->prefix}sf_cost_categories cc ON ce.category_id = cc.id
             WHERE ce.tenant_id = %d AND ce.status = 'posted'
             AND YEAR(ce.entry_date) = %d",
            $t, $current_year
        ));
        
        // Top cost categories this month
        $top_categories = $wpdb->get_results($wpdb->prepare(
            "SELECT cc.category_name, cc.cost_type, COALESCE(SUM(ce.amount), 0) as total
             FROM {$wpdb->prefix}sf_cost_entries ce
             JOIN {$wpdb->prefix}sf_cost_categories cc ON ce.category_id = cc.id
             WHERE ce.tenant_id = %d AND ce.status = 'posted'
             AND YEAR(ce.entry_date) = %d AND MONTH(ce.entry_date) = %d
             GROUP BY cc.id, cc.category_name, cc.cost_type
             ORDER BY total DESC LIMIT 5",
            $t, $current_year, $current_month
        ));
        
        // Upcoming recurring costs
        $upcoming = $wpdb->get_results($wpdb->prepare(
            "SELECT rc.*, cc.category_name
             FROM {$wpdb->prefix}sf_recurring_costs rc
             JOIN {$wpdb->prefix}sf_cost_categories cc ON rc.category_id = cc.id
             WHERE rc.tenant_id = %d AND rc.is_active = 1
             AND rc.next_due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
             ORDER BY rc.next_due_date LIMIT 5",
            $t
        ));
        
        return [
            'current_month' => $current,
            
            'comparison' => [
                'previous_month' => sprintf('%04d-%02d', $prev_year, $prev_month),
                'previous_total' => $previous['total_costs'],
                'change_amount' => $total_change,
                'change_percentage' => $total_change_pct,
            ],
            
            'ytd' => [
                'fixed' => floatval($ytd->fixed),
                'variable' => floatval($ytd->variable),
                'total' => floatval($ytd->total),
            ],
            
            'top_categories' => $top_categories,
            'upcoming_recurring' => $upcoming,
        ];
    }
}
