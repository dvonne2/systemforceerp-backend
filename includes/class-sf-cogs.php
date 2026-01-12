<?php
/**
 * SystemForce ERP - COGS & Product Costing Engine
 * 
 * Handles:
 * - Product cost structure (purchase, packaging, handling)
 * - Per-SKU cost tracking
 * - Gross margin per product
 * - Margin per channel
 * - Inventory-to-COGS auto-booking
 */

if (!defined('ABSPATH')) exit;

class SF_COGS {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'COGS') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // PRODUCT COSTS
    // =========================================================================
    
    /**
     * Set or update product cost structure
     */
    public static function set_product_cost($product_id, $costs, $variant_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get current cost for history tracking
        $current = self::get_product_cost($product_id, $variant_id, $t);
        $old_landed = $current ? $current->landed_cost : null;
        
        // Deactivate any existing current cost
        if ($current) {
            $wpdb->update($wpdb->prefix . 'sf_product_costs', [
                'is_current' => 0,
                'effective_to' => date('Y-m-d'),
            ], ['id' => $current->id]);
        }
        
        // Get product details
        $product = $wpdb->get_row($wpdb->prepare(
            "SELECT sku, name FROM {$wpdb->prefix}sf_products WHERE id = %d AND tenant_id = %d",
            $product_id, $t
        ));
        
        $sku = $costs['sku'] ?? ($product ? $product->sku : null);
        
        // Insert new cost record
        $wpdb->insert($wpdb->prefix . 'sf_product_costs', [
            'tenant_id' => $t,
            'product_id' => $product_id,
            'variant_id' => $variant_id,
            'sku' => $sku,
            
            // Purchase costs
            'purchase_price' => floatval($costs['purchase_price'] ?? 0),
            'supplier_id' => $costs['supplier_id'] ?? null,
            'supplier_name' => sanitize_text_field($costs['supplier_name'] ?? ''),
            'currency' => $costs['currency'] ?? 'NGN',
            'exchange_rate' => floatval($costs['exchange_rate'] ?? 1),
            
            // Import/Shipping
            'shipping_cost' => floatval($costs['shipping_cost'] ?? 0),
            'customs_duty' => floatval($costs['customs_duty'] ?? 0),
            'import_tax' => floatval($costs['import_tax'] ?? 0),
            'clearing_cost' => floatval($costs['clearing_cost'] ?? 0),
            'freight_cost' => floatval($costs['freight_cost'] ?? 0),
            
            // Packaging
            'packaging_cost' => floatval($costs['packaging_cost'] ?? 0),
            'label_cost' => floatval($costs['label_cost'] ?? 0),
            'box_cost' => floatval($costs['box_cost'] ?? 0),
            'insert_cost' => floatval($costs['insert_cost'] ?? 0),
            
            // Handling
            'handling_cost' => floatval($costs['handling_cost'] ?? 0),
            'storage_cost' => floatval($costs['storage_cost'] ?? 0),
            'quality_check_cost' => floatval($costs['quality_check_cost'] ?? 0),
            
            // Pricing
            'selling_price' => floatval($costs['selling_price'] ?? 0),
            'wholesale_price' => floatval($costs['wholesale_price'] ?? 0),
            
            // Settings
            'costing_method' => $costs['costing_method'] ?? 'weighted_avg',
            'effective_from' => $costs['effective_from'] ?? date('Y-m-d'),
            'is_current' => 1,
            
            'notes' => sanitize_textarea_field($costs['notes'] ?? ''),
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $cost_id = $wpdb->insert_id;
        
        // Get new landed cost
        $new_cost = self::get_product_cost($product_id, $variant_id, $t);
        
        // Log cost history
        if ($old_landed !== null && abs($old_landed - $new_cost->landed_cost) > 0.01) {
            $wpdb->insert($wpdb->prefix . 'sf_cost_history', [
                'tenant_id' => $t,
                'product_id' => $product_id,
                'variant_id' => $variant_id,
                'sku' => $sku,
                'change_date' => date('Y-m-d'),
                'change_type' => 'other',
                'old_value' => $old_landed,
                'new_value' => $new_cost->landed_cost,
                'old_landed_cost' => $old_landed,
                'new_landed_cost' => $new_cost->landed_cost,
                'reason' => $costs['change_reason'] ?? 'Cost structure updated',
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        return [
            'cost_id' => $cost_id,
            'landed_cost' => $new_cost->landed_cost,
            'gross_margin' => $new_cost->gross_margin,
            'gross_margin_pct' => $new_cost->gross_margin_pct,
        ];
    }
    
    /**
     * Get current product cost
     */
    public static function get_product_cost($product_id, $variant_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "tenant_id = %d AND product_id = %d AND is_current = 1";
        $params = [$t, $product_id];
        
        if ($variant_id) {
            $where .= " AND variant_id = %d";
            $params[] = $variant_id;
        } else {
            $where .= " AND variant_id IS NULL";
        }
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_product_costs WHERE $where",
            $params
        ));
    }
    
    /**
     * Get product cost by SKU
     */
    public static function get_cost_by_sku($sku, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_product_costs 
             WHERE tenant_id = %d AND sku = %s AND is_current = 1",
            $t, $sku
        ));
    }
    
    /**
     * Get all product costs
     */
    public static function list_product_costs($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $page = max(1, intval($filters['page'] ?? 1));
        $per_page = min(100, max(1, intval($filters['per_page'] ?? 50)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE pc.tenant_id = %d AND pc.is_current = 1";
        $params = [$t];
        
        if (!empty($filters['supplier_id'])) {
            $where .= " AND pc.supplier_id = %d";
            $params[] = intval($filters['supplier_id']);
        }
        
        if (!empty($filters['search'])) {
            $where .= " AND (pc.sku LIKE %s OR p.name LIKE %s)";
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        if (isset($filters['min_margin'])) {
            $where .= " AND pc.gross_margin_pct >= %f";
            $params[] = floatval($filters['min_margin']);
        }
        
        if (isset($filters['max_margin'])) {
            $where .= " AND pc.gross_margin_pct <= %f";
            $params[] = floatval($filters['max_margin']);
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_product_costs pc
             LEFT JOIN {$wpdb->prefix}sf_products p ON pc.product_id = p.id
             $where",
            $params
        ));
        
        $order_by = $filters['order_by'] ?? 'pc.sku';
        $order_dir = strtoupper($filters['order_dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $costs = $wpdb->get_results($wpdb->prepare(
            "SELECT pc.*, p.name as product_name, p.image_url
             FROM {$wpdb->prefix}sf_product_costs pc
             LEFT JOIN {$wpdb->prefix}sf_products p ON pc.product_id = p.id
             $where
             ORDER BY $order_by $order_dir
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return [
            'costs' => $costs,
            'total' => (int) $total,
            'page' => $page,
            'per_page' => $per_page,
        ];
    }
    
    /**
     * Get cost history for a product
     */
    public static function get_cost_history($product_id, $variant_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "tenant_id = %d AND product_id = %d";
        $params = [$t, $product_id];
        
        if ($variant_id) {
            $where .= " AND variant_id = %d";
            $params[] = $variant_id;
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cost_history 
             WHERE $where ORDER BY change_date DESC, id DESC",
            $params
        ));
    }
    
    /**
     * Update selling price only
     */
    public static function update_selling_price($product_id, $selling_price, $variant_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $cost = self::get_product_cost($product_id, $variant_id, $t);
        
        if (!$cost) {
            return new WP_Error('no_cost', __('No cost record found for this product', 'systemforce-erp'));
        }
        
        $wpdb->update($wpdb->prefix . 'sf_product_costs', [
            'selling_price' => floatval($selling_price),
            'updated_at' => current_time('mysql'),
        ], ['id' => $cost->id]);
        
        return self::get_product_cost($product_id, $variant_id, $t);
    }
    
    // =========================================================================
    // COGS TRANSACTIONS (Auto-booking)
    // =========================================================================
    
    /**
     * Book COGS for a sale
     */
    public static function book_sale_cogs($order_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get order with items
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $t
        ));
        
        if (!$order) {
            return new WP_Error('not_found', __('Order not found', 'systemforce-erp'));
        }
        
        // Check if already booked
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_cogs_transactions 
             WHERE source_type = 'order' AND source_id = %d AND transaction_type = 'sale'",
            $order_id
        ));
        
        if ($exists) {
            return new WP_Error('already_booked', __('COGS already booked for this order', 'systemforce-erp'));
        }
        
        // Get order items
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT oi.*, p.name as product_name, p.sku
             FROM {$wpdb->prefix}sf_order_items oi
             LEFT JOIN {$wpdb->prefix}sf_products p ON oi.product_id = p.id
             WHERE oi.order_id = %d",
            $order_id
        ));
        
        $total_cogs = 0;
        $total_revenue = 0;
        $cogs_transactions = [];
        
        foreach ($items as $item) {
            // Get product cost
            $cost = self::get_product_cost($item->product_id, $item->variant_id, $t);
            
            $unit_cost = $cost ? $cost->landed_cost : ($item->unit_cost ?? 0);
            $unit_price = $item->unit_price;
            $quantity = $item->quantity;
            
            $item_cogs = $unit_cost * $quantity;
            $item_revenue = $unit_price * $quantity;
            $item_margin = $item_revenue - $item_cogs;
            
            $total_cogs += $item_cogs;
            $total_revenue += $item_revenue;
            
            $ref = self::generate_ref('COGS');
            
            $wpdb->insert($wpdb->prefix . 'sf_cogs_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $ref,
                'transaction_date' => date('Y-m-d'),
                'transaction_type' => 'sale',
                'source_type' => 'order',
                'source_id' => $order_id,
                'source_ref' => $order->order_number,
                'product_id' => $item->product_id,
                'variant_id' => $item->variant_id,
                'sku' => $item->sku ?? $cost->sku ?? null,
                'product_name' => $item->product_name,
                'quantity' => $quantity,
                'unit_cost' => $unit_cost,
                'total_cost' => $item_cogs,
                'unit_price' => $unit_price,
                'total_revenue' => $item_revenue,
                'gross_margin' => $item_margin,
                'sales_channel' => $order->source ?? 'direct',
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            $cogs_transactions[] = [
                'product_id' => $item->product_id,
                'sku' => $item->sku,
                'quantity' => $quantity,
                'unit_cost' => $unit_cost,
                'total_cost' => $item_cogs,
                'margin' => $item_margin,
            ];
        }
        
        // Auto-post to ledger if enabled
        $auto_book = self::get_setting('auto_book_cogs', $t);
        if ($auto_book === '1' && class_exists('SF_Ledger')) {
            self::post_cogs_to_ledger($order_id, $total_cogs, $t);
        }
        
        // Update channel margins
        self::update_channel_margin($order->source ?? 'direct', $total_revenue, $total_cogs, 1, $t);
        
        return [
            'order_id' => $order_id,
            'total_cogs' => $total_cogs,
            'total_revenue' => $total_revenue,
            'gross_margin' => $total_revenue - $total_cogs,
            'margin_pct' => $total_revenue > 0 ? round((($total_revenue - $total_cogs) / $total_revenue) * 100, 2) : 0,
            'items' => $cogs_transactions,
        ];
    }
    
    /**
     * Book COGS reversal for a return
     */
    public static function book_return_cogs($order_id, $items_returned = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $t
        ));
        
        if (!$order) {
            return new WP_Error('not_found', __('Order not found', 'systemforce-erp'));
        }
        
        // If no specific items, reverse all items
        if ($items_returned === null) {
            $items_returned = $wpdb->get_results($wpdb->prepare(
                "SELECT product_id, variant_id, quantity FROM {$wpdb->prefix}sf_order_items WHERE order_id = %d",
                $order_id
            ));
        }
        
        $total_reversed = 0;
        
        foreach ($items_returned as $item) {
            // Get original COGS transaction
            $original = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_cogs_transactions 
                 WHERE source_type = 'order' AND source_id = %d AND product_id = %d 
                 AND transaction_type = 'sale'",
                $order_id, $item->product_id
            ));
            
            if (!$original) continue;
            
            $return_qty = $item->quantity ?? $original->quantity;
            $unit_cost = $original->unit_cost;
            $return_cost = $unit_cost * $return_qty;
            
            $ref = self::generate_ref('RET');
            
            $wpdb->insert($wpdb->prefix . 'sf_cogs_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $ref,
                'transaction_date' => date('Y-m-d'),
                'transaction_type' => 'return',
                'source_type' => 'order_return',
                'source_id' => $order_id,
                'source_ref' => $order->order_number,
                'product_id' => $item->product_id,
                'variant_id' => $item->variant_id ?? null,
                'sku' => $original->sku,
                'product_name' => $original->product_name,
                'quantity' => -$return_qty, // Negative for return
                'unit_cost' => $unit_cost,
                'total_cost' => -$return_cost, // Negative
                'sales_channel' => $order->source ?? 'direct',
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            $total_reversed += $return_cost;
        }
        
        return [
            'order_id' => $order_id,
            'total_reversed' => $total_reversed,
        ];
    }
    
    /**
     * Post COGS to general ledger
     */
    private static function post_cogs_to_ledger($order_id, $amount, $tenant_id) {
        $cogs_account = self::get_setting('cogs_account_id', $tenant_id);
        $inventory_account = self::get_setting('inventory_account_id', $tenant_id);
        
        if (!$cogs_account || !$inventory_account) {
            return; // Ledger accounts not configured
        }
        
        $order = SF_Orders::get($order_id, $tenant_id);
        
        $result = SF_Ledger::create_journal_entry([
            'description' => "COGS for Order #{$order->order_number}",
            'source_type' => 'cogs_booking',
            'source_id' => $order_id,
            'source_ref' => $order->order_number,
            'auto_post' => true,
        ], [
            // Debit COGS (increase expense)
            ['account_id' => intval($cogs_account), 'debit_amount' => $amount, 'credit_amount' => 0],
            // Credit Inventory (decrease asset)
            ['account_id' => intval($inventory_account), 'debit_amount' => 0, 'credit_amount' => $amount],
        ], $tenant_id);
        
        if (!is_wp_error($result)) {
            global $wpdb;
            $wpdb->update($wpdb->prefix . 'sf_cogs_transactions', [
                'journal_entry_id' => $result['entry_id'],
                'is_posted' => 1,
                'posted_at' => current_time('mysql'),
            ], [
                'source_type' => 'order',
                'source_id' => $order_id,
                'tenant_id' => $tenant_id,
            ]);
        }
    }
    
    /**
     * Get COGS transactions
     */
    public static function list_cogs_transactions($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $page = max(1, intval($filters['page'] ?? 1));
        $per_page = min(100, max(1, intval($filters['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['date_from'])) {
            $where .= " AND transaction_date >= %s";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where .= " AND transaction_date <= %s";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['product_id'])) {
            $where .= " AND product_id = %d";
            $params[] = intval($filters['product_id']);
        }
        
        if (!empty($filters['sales_channel'])) {
            $where .= " AND sales_channel = %s";
            $params[] = $filters['sales_channel'];
        }
        
        if (!empty($filters['transaction_type'])) {
            $where .= " AND transaction_type = %s";
            $params[] = $filters['transaction_type'];
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_cogs_transactions $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cogs_transactions 
             $where ORDER BY transaction_date DESC, id DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return [
            'transactions' => $transactions,
            'total' => (int) $total,
            'page' => $page,
            'per_page' => $per_page,
        ];
    }
    
    // =========================================================================
    // CHANNEL MARGINS
    // =========================================================================
    
    /**
     * Update channel margin stats
     */
    private static function update_channel_margin($channel, $revenue, $cogs, $orders = 1, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $today = date('Y-m-d');
        
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_channel_margins 
             WHERE tenant_id = %d AND sales_channel = %s AND period_date = %s AND period_type = 'daily'",
            $t, $channel, $today
        ));
        
        if ($existing) {
            $new_revenue = $existing->gross_revenue + $revenue;
            $new_cogs = $existing->cogs + $cogs;
            $new_orders = $existing->orders_count + $orders;
            $new_margin = $new_revenue - $new_cogs;
            $new_margin_pct = $new_revenue > 0 ? ($new_margin / $new_revenue) * 100 : 0;
            
            $wpdb->update($wpdb->prefix . 'sf_channel_margins', [
                'gross_revenue' => $new_revenue,
                'net_revenue' => $new_revenue,
                'cogs' => $new_cogs,
                'orders_count' => $new_orders,
                'gross_margin' => $new_margin,
                'gross_margin_pct' => $new_margin_pct,
                'avg_order_value' => $new_revenue / $new_orders,
                'updated_at' => current_time('mysql'),
            ], ['id' => $existing->id]);
        } else {
            $margin = $revenue - $cogs;
            $margin_pct = $revenue > 0 ? ($margin / $revenue) * 100 : 0;
            
            $wpdb->insert($wpdb->prefix . 'sf_channel_margins', [
                'tenant_id' => $t,
                'period_date' => $today,
                'period_type' => 'daily',
                'sales_channel' => $channel,
                'orders_count' => $orders,
                'gross_revenue' => $revenue,
                'net_revenue' => $revenue,
                'cogs' => $cogs,
                'gross_margin' => $margin,
                'gross_margin_pct' => $margin_pct,
                'avg_order_value' => $revenue / $orders,
                'created_at' => current_time('mysql'),
            ]);
        }
    }
    
    /**
     * Get channel margin report
     */
    public static function get_channel_margins($period = 'month', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        switch ($period) {
            case 'day':
                $date_filter = "period_date = CURDATE()";
                break;
            case 'week':
                $date_filter = "period_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $date_filter = "period_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'quarter':
                $date_filter = "period_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
                break;
            case 'year':
                $date_filter = "period_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)";
                break;
            default:
                $date_filter = "period_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                sales_channel,
                SUM(orders_count) as total_orders,
                SUM(units_sold) as total_units,
                SUM(gross_revenue) as total_revenue,
                SUM(cogs) as total_cogs,
                SUM(gross_margin) as total_margin,
                SUM(ad_spend) as total_ad_spend,
                AVG(gross_margin_pct) as avg_margin_pct
             FROM {$wpdb->prefix}sf_channel_margins
             WHERE tenant_id = %d AND $date_filter
             GROUP BY sales_channel
             ORDER BY total_revenue DESC",
            $t
        ));
        
        // Calculate additional metrics
        foreach ($results as $row) {
            $row->contribution_margin = $row->total_margin - ($row->total_ad_spend ?? 0);
            $row->contribution_margin_pct = $row->total_revenue > 0 
                ? round(($row->contribution_margin / $row->total_revenue) * 100, 2) 
                : 0;
            $row->roas = $row->total_ad_spend > 0 
                ? round($row->total_revenue / $row->total_ad_spend, 2) 
                : 0;
            $row->cpa = $row->total_orders > 0 
                ? round($row->total_ad_spend / $row->total_orders, 2) 
                : 0;
        }
        
        // Overall totals
        $totals = [
            'total_orders' => array_sum(array_column($results, 'total_orders')),
            'total_revenue' => array_sum(array_column($results, 'total_revenue')),
            'total_cogs' => array_sum(array_column($results, 'total_cogs')),
            'total_margin' => array_sum(array_column($results, 'total_margin')),
        ];
        $totals['margin_pct'] = $totals['total_revenue'] > 0 
            ? round(($totals['total_margin'] / $totals['total_revenue']) * 100, 2) 
            : 0;
        
        return [
            'period' => $period,
            'channels' => $results,
            'totals' => $totals,
        ];
    }
    
    /**
     * Update ad spend for channel
     */
    public static function update_channel_ad_spend($channel, $amount, $date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $date = $date ?: date('Y-m-d');
        
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_channel_margins 
             WHERE tenant_id = %d AND sales_channel = %s AND period_date = %s AND period_type = 'daily'",
            $t, $channel, $date
        ));
        
        if ($existing) {
            $new_ad_spend = floatval($amount);
            $contribution = $existing->gross_margin - $new_ad_spend;
            $contribution_pct = $existing->gross_revenue > 0 
                ? ($contribution / $existing->gross_revenue) * 100 
                : 0;
            $roas = $new_ad_spend > 0 ? $existing->gross_revenue / $new_ad_spend : 0;
            
            $wpdb->update($wpdb->prefix . 'sf_channel_margins', [
                'ad_spend' => $new_ad_spend,
                'contribution_margin' => $contribution,
                'contribution_margin_pct' => $contribution_pct,
                'roas' => $roas,
                'updated_at' => current_time('mysql'),
            ], ['id' => $existing->id]);
        } else {
            $wpdb->insert($wpdb->prefix . 'sf_channel_margins', [
                'tenant_id' => $t,
                'period_date' => $date,
                'period_type' => 'daily',
                'sales_channel' => $channel,
                'ad_spend' => floatval($amount),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        return true;
    }
    
    // =========================================================================
    // PRODUCT MARGIN REPORTS
    // =========================================================================
    
    /**
     * Get product margin report
     */
    public static function get_product_margins($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $date_from = $filters['date_from'] ?? date('Y-m-01');
        $date_to = $filters['date_to'] ?? date('Y-m-d');
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                ct.product_id,
                ct.sku,
                ct.product_name,
                pc.selling_price,
                pc.landed_cost,
                pc.gross_margin_pct as expected_margin_pct,
                SUM(ct.quantity) as units_sold,
                SUM(ct.total_revenue) as total_revenue,
                SUM(ct.total_cost) as total_cogs,
                SUM(ct.gross_margin) as actual_margin,
                AVG(ct.unit_cost) as avg_unit_cost,
                AVG(ct.unit_price) as avg_unit_price
             FROM {$wpdb->prefix}sf_cogs_transactions ct
             LEFT JOIN {$wpdb->prefix}sf_product_costs pc ON ct.product_id = pc.product_id AND pc.is_current = 1
             WHERE ct.tenant_id = %d 
             AND ct.transaction_type = 'sale'
             AND ct.transaction_date BETWEEN %s AND %s
             GROUP BY ct.product_id, ct.sku
             ORDER BY actual_margin DESC",
            $t, $date_from, $date_to
        ));
        
        foreach ($results as $row) {
            $row->actual_margin_pct = $row->total_revenue > 0 
                ? round(($row->actual_margin / $row->total_revenue) * 100, 2) 
                : 0;
            $row->margin_variance = $row->actual_margin_pct - ($row->expected_margin_pct ?? 0);
        }
        
        return [
            'date_from' => $date_from,
            'date_to' => $date_to,
            'products' => $results,
        ];
    }
    
    /**
     * Get margin summary
     */
    public static function get_margin_summary($period = 'month', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        switch ($period) {
            case 'day':
                $date_filter = "transaction_date = CURDATE()";
                break;
            case 'week':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'quarter':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
                break;
            case 'year':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)";
                break;
            default:
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(DISTINCT source_id) as total_orders,
                SUM(quantity) as total_units,
                SUM(total_revenue) as total_revenue,
                SUM(total_cost) as total_cogs,
                SUM(gross_margin) as total_margin
             FROM {$wpdb->prefix}sf_cogs_transactions
             WHERE tenant_id = %d AND transaction_type = 'sale' AND $date_filter",
            $t
        ));
        
        $summary->gross_margin_pct = $summary->total_revenue > 0 
            ? round(($summary->total_margin / $summary->total_revenue) * 100, 2) 
            : 0;
        
        // Daily trend
        $trend = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                transaction_date as date,
                SUM(total_revenue) as revenue,
                SUM(total_cost) as cogs,
                SUM(gross_margin) as margin
             FROM {$wpdb->prefix}sf_cogs_transactions
             WHERE tenant_id = %d AND transaction_type = 'sale' AND $date_filter
             GROUP BY transaction_date
             ORDER BY transaction_date",
            $t
        ));
        
        return [
            'period' => $period,
            'summary' => $summary,
            'trend' => $trend,
        ];
    }
    
    // =========================================================================
    // INVENTORY VALUATION
    // =========================================================================
    
    /**
     * Calculate inventory valuation
     */
    public static function calculate_inventory_valuation($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $today = date('Y-m-d');
        
        // Get all products with current stock
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT p.id, p.sku, p.name, 
                    COALESCE(i.quantity, 0) as quantity_on_hand,
                    COALESCE(i.reserved, 0) as quantity_reserved
             FROM {$wpdb->prefix}sf_products p
             LEFT JOIN {$wpdb->prefix}sf_inventory i ON p.id = i.product_id
             WHERE p.tenant_id = %d AND p.status = 'active'",
            $t
        ));
        
        $total_value = 0;
        $total_potential_revenue = 0;
        
        foreach ($products as $product) {
            $cost = self::get_product_cost($product->id, null, $t);
            
            $unit_cost = $cost ? $cost->landed_cost : 0;
            $selling_price = $cost ? $cost->selling_price : 0;
            $qty = $product->quantity_on_hand;
            
            $value = $unit_cost * $qty;
            $potential = $selling_price * $qty;
            
            $total_value += $value;
            $total_potential_revenue += $potential;
            
            // Save snapshot
            $wpdb->replace($wpdb->prefix . 'sf_inventory_valuation', [
                'tenant_id' => $t,
                'valuation_date' => $today,
                'product_id' => $product->id,
                'variant_id' => null,
                'sku' => $product->sku,
                'quantity_on_hand' => $qty,
                'quantity_reserved' => $product->quantity_reserved,
                'unit_cost' => $unit_cost,
                'total_value' => $value,
                'costing_method' => $cost ? $cost->costing_method : 'weighted_avg',
                'selling_price' => $selling_price,
                'potential_revenue' => $potential,
                'potential_margin' => $potential - $value,
                'created_at' => current_time('mysql'),
            ]);
        }
        
        return [
            'valuation_date' => $today,
            'total_products' => count($products),
            'total_inventory_value' => $total_value,
            'total_potential_revenue' => $total_potential_revenue,
            'potential_margin' => $total_potential_revenue - $total_value,
        ];
    }
    
    /**
     * Get inventory valuation report
     */
    public static function get_inventory_valuation($date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $date = $date ?: date('Y-m-d');
        
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT iv.*, p.name as product_name, p.image_url
             FROM {$wpdb->prefix}sf_inventory_valuation iv
             LEFT JOIN {$wpdb->prefix}sf_products p ON iv.product_id = p.id
             WHERE iv.tenant_id = %d AND iv.valuation_date = %s
             ORDER BY iv.total_value DESC",
            $t, $date
        ));
        
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(quantity_on_hand) as total_units,
                SUM(total_value) as total_value,
                SUM(potential_revenue) as potential_revenue,
                SUM(potential_margin) as potential_margin
             FROM {$wpdb->prefix}sf_inventory_valuation
             WHERE tenant_id = %d AND valuation_date = %s",
            $t, $date
        ));
        
        return [
            'valuation_date' => $date,
            'items' => $items,
            'totals' => $totals,
        ];
    }
    
    // =========================================================================
    // SUPPLIERS
    // =========================================================================
    
    /**
     * Create supplier
     */
    public static function create_supplier($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Generate supplier code
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_suppliers WHERE tenant_id = %d",
            $t
        ));
        $code = 'SUP-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
        
        $wpdb->insert($wpdb->prefix . 'sf_suppliers', [
            'tenant_id' => $t,
            'supplier_code' => $code,
            'supplier_name' => sanitize_text_field($data['supplier_name']),
            'contact_person' => sanitize_text_field($data['contact_person'] ?? ''),
            'email' => sanitize_email($data['email'] ?? ''),
            'phone' => sanitize_text_field($data['phone'] ?? ''),
            'address' => sanitize_textarea_field($data['address'] ?? ''),
            'city' => sanitize_text_field($data['city'] ?? ''),
            'country' => $data['country'] ?? 'Nigeria',
            'payment_terms' => sanitize_text_field($data['payment_terms'] ?? ''),
            'currency' => $data['currency'] ?? 'NGN',
            'tax_id' => sanitize_text_field($data['tax_id'] ?? ''),
            'lead_time_days' => intval($data['lead_time_days'] ?? 0),
            'minimum_order' => floatval($data['minimum_order'] ?? 0),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'created_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id;
    }
    
    /**
     * List suppliers
     */
    public static function list_suppliers($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!($filters['include_inactive'] ?? false)) {
            $where .= " AND is_active = 1";
        }
        
        if (!empty($filters['search'])) {
            $where .= " AND (supplier_name LIKE %s OR supplier_code LIKE %s)";
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_suppliers $where ORDER BY supplier_name",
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
            "SELECT setting_value FROM {$wpdb->prefix}sf_cogs_settings 
             WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
    }
    
    public static function set_setting($key, $value, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->replace($wpdb->prefix . 'sf_cogs_settings', [
            'tenant_id' => $t,
            'setting_key' => $key,
            'setting_value' => is_array($value) ? json_encode($value) : $value,
            'updated_at' => current_time('mysql'),
        ]);
    }
    
    public static function get_all_settings($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key, setting_value FROM {$wpdb->prefix}sf_cogs_settings WHERE tenant_id = %d",
            $t
        ));
        
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }
        
        return $settings;
    }
    
    // =========================================================================
    // COGS BOOKING (Phase 3 - Bank Settlement Integration)
    // =========================================================================
    
    /**
     * Book COGS for an order when bank settlement is confirmed
     * 
     * @param array $data Booking data including order_id, amount, reference
     * @param int $tenant_id Tenant ID
     * @return array|WP_Error Result
     */
    public static function book_cogs($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $order_id = intval($data['order_id']);
        
        // Check if already booked
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_cogs_transactions
             WHERE tenant_id = %d AND source_type = 'ORDER' AND source_id = %d",
            $t, $order_id
        ));
        
        if ($existing) {
            return ['already_booked' => true, 'transaction_id' => $existing];
        }
        
        // Get order details
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT id, order_number, total_amount, channel FROM {$wpdb->prefix}sf_orders
             WHERE id = %d AND tenant_id = %d",
            $order_id, $t
        ));
        
        if (!$order) {
            return new WP_Error('order_not_found', __('Order not found', 'systemforce-erp'));
        }
        
        $ref = self::generate_ref('COGS');
        $amount = floatval($data['amount']);
        $booking_date = $data['booking_date'] ?? date('Y-m-d');
        
        // Insert COGS transaction
        $wpdb->insert($wpdb->prefix . 'sf_cogs_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $booking_date,
            'transaction_type' => 'sale',
            'source_type' => $data['reference_type'] ?? 'ORDER',
            'source_id' => $order_id,
            'source_ref' => $order->order_number,
            'product_id' => 0, // Aggregated at order level
            'sku' => 'ORDER-' . $order->order_number,
            'product_name' => 'Order COGS',
            'quantity' => 1,
            'unit_cost' => $amount,
            'total_cost' => $amount,
            'total_revenue' => $order->total_amount,
            'gross_margin' => $order->total_amount - $amount,
            'sales_channel' => $order->channel ?? 'COD',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $transaction_id = $wpdb->insert_id;
        
        // Update inventory valuation if tracking
        $period = date('Y-m', strtotime($booking_date));
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_inventory_valuation
             (tenant_id, valuation_date, valuation_period, total_cogs, total_margin, orders_count)
             VALUES (%d, %s, %s, %f, %f, 1)
             ON DUPLICATE KEY UPDATE
             total_cogs = total_cogs + VALUES(total_cogs),
             total_margin = total_margin + VALUES(total_margin),
             orders_count = orders_count + 1",
            $t, $booking_date, $period, $amount, $order->total_amount - $amount
        ));
        
        return [
            'success' => true,
            'transaction_id' => $transaction_id,
            'transaction_ref' => $ref,
            'cogs_amount' => $amount,
            'gross_margin' => $order->total_amount - $amount,
        ];
    }
    
    /**
     * Book COGS at SKU line level (auto-triggered on inventory deduction)
     * 
     * This is the granular COGS booking that happens when inventory is consumed.
     * Called automatically from SF_Bank_Settlement during deduction.
     * 
     * @param array $data Line data including sku_id, qty, costs
     * @param int $tenant_id Tenant ID
     * @return array|WP_Error Result
     */
    public static function book_line_cogs($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Check if already booked for this movement line
        if (!empty($data['movement_line_id'])) {
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sf_cogs_transactions
                 WHERE tenant_id = %d AND source_type = 'MOVEMENT_LINE' AND source_id = %d",
                $t, $data['movement_line_id']
            ));
            
            if ($existing) {
                return ['already_booked' => true, 'transaction_id' => $existing];
            }
        }
        
        $ref = self::generate_ref('COGS');
        $booking_date = date('Y-m-d');
        
        // Insert COGS transaction at line level
        $wpdb->insert($wpdb->prefix . 'sf_cogs_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => $booking_date,
            'transaction_type' => 'sale',
            'source_type' => !empty($data['movement_line_id']) ? 'MOVEMENT_LINE' : 'ORDER_LINE',
            'source_id' => $data['movement_line_id'] ?? $data['order_id'],
            'source_ref' => $data['reference_type'] ?? 'INVENTORY_DEDUCTION',
            'product_id' => $data['sku_id'],
            'sku' => $data['sku_code'],
            'product_name' => $data['sku_name'],
            'quantity' => $data['qty'],
            'unit_cost' => $data['unit_cost'],
            'total_cost' => $data['total_cost'],
            'unit_price' => $data['unit_price'] ?? null,
            'total_revenue' => $data['total_revenue'] ?? null,
            'gross_margin' => $data['gross_margin'] ?? null,
            'sales_channel' => 'COD',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $transaction_id = $wpdb->insert_id;
        
        // Update daily COGS aggregation
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_inventory_valuation
             (tenant_id, valuation_date, valuation_period, total_cogs, total_margin, orders_count)
             VALUES (%d, %s, %s, %f, %f, 0)
             ON DUPLICATE KEY UPDATE
             total_cogs = total_cogs + VALUES(total_cogs),
             total_margin = total_margin + VALUES(total_margin)",
            $t, $booking_date, date('Y-m'), 
            $data['total_cost'], 
            $data['gross_margin'] ?? 0
        ));
        
        // Update SKU-level COGS tracking if table exists
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}sf_channel_margins
             (tenant_id, period_date, period_type, channel, sku, total_cogs, total_revenue, units_sold)
             VALUES (%d, %s, 'daily', 'COD', %s, %f, %f, %d)
             ON DUPLICATE KEY UPDATE
             total_cogs = total_cogs + VALUES(total_cogs),
             total_revenue = total_revenue + VALUES(total_revenue),
             units_sold = units_sold + VALUES(units_sold)",
            $t, $booking_date, $data['sku_code'] ?? 'UNKNOWN',
            $data['total_cost'],
            $data['total_revenue'] ?? 0,
            $data['qty']
        ));
        
        // Fire action hook for other modules to react
        do_action('sf_cogs_line_booked', $transaction_id, $data, $t);
        
        return [
            'success' => true,
            'transaction_id' => $transaction_id,
            'transaction_ref' => $ref,
            'sku_id' => $data['sku_id'],
            'cogs_amount' => $data['total_cost'],
        ];
    }
}
