<?php
/**
 * SystemForce ERP - Inventory Financial Layer
 * 
 * Handles:
 * - Inventory valuation (FIFO/Average)
 * - Dead stock identification
 * - Cash locked in inventory
 * - Inventory turnover days
 */

if (!defined('ABSPATH')) exit;

class SF_InvFinance {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    private static function generate_ref($prefix = 'INV') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // INVENTORY ITEMS
    // =========================================================================
    
    /**
     * Create or update inventory item
     */
    public static function upsert_item($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $sku = sanitize_text_field($data['sku']);
        
        // Check if exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_inventory_items WHERE tenant_id = %d AND sku = %s",
            $t, $sku
        ));
        
        $item_data = [
            'tenant_id' => $t,
            'sku' => $sku,
            'product_name' => sanitize_text_field($data['product_name']),
            'category' => sanitize_text_field($data['category'] ?? ''),
            'subcategory' => sanitize_text_field($data['subcategory'] ?? ''),
            'valuation_method' => $data['valuation_method'] ?? self::get_setting('default_valuation_method', $t) ?: 'average',
            'reorder_point' => intval($data['reorder_point'] ?? 0),
            'reorder_quantity' => intval($data['reorder_quantity'] ?? 0),
            'selling_price' => floatval($data['selling_price'] ?? 0),
            'dead_stock_threshold_days' => intval($data['dead_stock_threshold_days'] ?? self::get_setting('dead_stock_threshold_days', $t) ?: 90),
            'updated_at' => current_time('mysql'),
        ];
        
        if ($existing) {
            $wpdb->update($wpdb->prefix . 'sf_inventory_items', $item_data, ['id' => $existing->id]);
            return ['item_id' => $existing->id, 'sku' => $sku, 'action' => 'updated'];
        } else {
            $item_data['created_at'] = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'sf_inventory_items', $item_data);
            return ['item_id' => $wpdb->insert_id, 'sku' => $sku, 'action' => 'created'];
        }
    }
    
    /**
     * Get inventory item
     */
    public static function get_item($id_or_sku, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        if (is_numeric($id_or_sku)) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_inventory_items WHERE id = %d AND tenant_id = %d",
                $id_or_sku, $t
            ));
        } else {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_inventory_items WHERE sku = %s AND tenant_id = %d",
                $id_or_sku, $t
            ));
        }
    }
    
    /**
     * Get all inventory items
     */
    public static function get_items($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d AND is_active = 1";
        $params = [$t];
        
        if (!empty($filters['category'])) {
            $where .= " AND category = %s";
            $params[] = $filters['category'];
        }
        
        if (isset($filters['dead_stock']) && $filters['dead_stock']) {
            $where .= " AND is_dead_stock = 1";
        }
        
        if (!empty($filters['low_stock'])) {
            $where .= " AND quantity_available <= reorder_point AND reorder_point > 0";
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_inventory_items $where ORDER BY product_name",
            $params
        ));
    }
    
    // =========================================================================
    // INVENTORY RECEIPTS (Purchases)
    // =========================================================================
    
    /**
     * Receive inventory (purchase)
     */
    public static function receive_inventory($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $item = self::get_item($data['item_id'] ?? $data['sku'], $t);
        if (!$item) {
            return new WP_Error('invalid_item', __('Inventory item not found', 'systemforce-erp'));
        }
        
        $quantity = intval($data['quantity']);
        $unit_cost = floatval($data['unit_cost']);
        $total_cost = $quantity * $unit_cost;
        
        // Create lot for FIFO tracking
        $lot_number = $data['lot_number'] ?? self::generate_ref('LOT');
        
        $wpdb->insert($wpdb->prefix . 'sf_inventory_lots', [
            'tenant_id' => $t,
            'item_id' => $item->id,
            'lot_number' => $lot_number,
            'receipt_date' => $data['receipt_date'] ?? date('Y-m-d'),
            'supplier_name' => sanitize_text_field($data['supplier_name'] ?? ''),
            'purchase_order' => $data['purchase_order'] ?? null,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'unit_cost' => $unit_cost,
            'total_cost' => $total_cost,
            'remaining_value' => $total_cost,
            'expiry_date' => $data['expiry_date'] ?? null,
            'created_at' => current_time('mysql'),
        ]);
        
        $lot_id = $wpdb->insert_id;
        
        // Update item quantities and valuation
        $new_quantity = $item->quantity_on_hand + $quantity;
        $new_value = floatval($item->total_value) + $total_cost;
        $new_unit_cost = $new_quantity > 0 ? $new_value / $new_quantity : $unit_cost;
        
        // Update FIFO layers
        $fifo_layers = SF_Validator::safe_json_decode($item->fifo_layers, []);
        $fifo_layers[] = [
            'lot_id' => $lot_id,
            'quantity' => $quantity,
            'unit_cost' => $unit_cost,
            'date' => $data['receipt_date'] ?? date('Y-m-d'),
        ];
        
        $wpdb->update($wpdb->prefix . 'sf_inventory_items', [
            'quantity_on_hand' => $new_quantity,
            'quantity_available' => $new_quantity - $item->quantity_reserved,
            'unit_cost' => round($new_unit_cost, 4),
            'total_value' => round($new_value, 2),
            'fifo_layers' => json_encode($fifo_layers),
            'last_purchase_date' => $data['receipt_date'] ?? date('Y-m-d'),
            'last_movement_date' => date('Y-m-d'),
            'updated_at' => current_time('mysql'),
        ], ['id' => $item->id]);
        
        // Record transaction
        $ref = self::generate_ref('RCV');
        self::record_transaction([
            'item_id' => $item->id,
            'lot_id' => $lot_id,
            'transaction_type' => 'purchase',
            'quantity' => $quantity,
            'quantity_before' => $item->quantity_on_hand,
            'quantity_after' => $new_quantity,
            'unit_cost' => $unit_cost,
            'total_cost' => $total_cost,
            'reference_type' => $data['reference_type'] ?? 'purchase_order',
            'reference_id' => $data['reference_id'] ?? null,
            'reference_number' => $data['purchase_order'] ?? null,
            'description' => $data['description'] ?? "Received from {$data['supplier_name']}",
        ], $t);
        
        return [
            'item_id' => $item->id,
            'lot_id' => $lot_id,
            'lot_number' => $lot_number,
            'quantity' => $quantity,
            'unit_cost' => $unit_cost,
            'total_cost' => $total_cost,
            'new_quantity_on_hand' => $new_quantity,
            'new_average_cost' => round($new_unit_cost, 4),
        ];
    }
    
    // =========================================================================
    // INVENTORY SALES (FIFO/Average COGS)
    // =========================================================================
    
    /**
     * Sell inventory with COGS calculation
     */
    public static function sell_inventory($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $item = self::get_item($data['item_id'] ?? $data['sku'], $t);
        if (!$item) {
            return new WP_Error('invalid_item', __('Inventory item not found', 'systemforce-erp'));
        }
        
        $quantity = intval($data['quantity']);
        
        if ($quantity > $item->quantity_available) {
            return new WP_Error('insufficient_stock', __('Insufficient stock available', 'systemforce-erp'));
        }
        
        // Calculate COGS based on valuation method
        $cogs_result = self::calculate_cogs($item, $quantity, $t);
        
        if (is_wp_error($cogs_result)) {
            return $cogs_result;
        }
        
        // Update item
        $new_quantity = $item->quantity_on_hand - $quantity;
        $new_value = floatval($item->total_value) - $cogs_result['total_cogs'];
        $new_unit_cost = $new_quantity > 0 ? $new_value / $new_quantity : 0;
        
        $wpdb->update($wpdb->prefix . 'sf_inventory_items', [
            'quantity_on_hand' => $new_quantity,
            'quantity_available' => $new_quantity - $item->quantity_reserved,
            'unit_cost' => round($new_unit_cost, 4),
            'total_value' => round($new_value, 2),
            'fifo_layers' => json_encode($cogs_result['remaining_layers']),
            'last_sale_date' => date('Y-m-d'),
            'last_movement_date' => date('Y-m-d'),
            'days_since_last_sale' => 0,
            'is_dead_stock' => 0,
            'updated_at' => current_time('mysql'),
        ], ['id' => $item->id]);
        
        // Record transaction
        self::record_transaction([
            'item_id' => $item->id,
            'transaction_type' => 'sale',
            'quantity' => -$quantity,
            'quantity_before' => $item->quantity_on_hand,
            'quantity_after' => $new_quantity,
            'unit_cost' => $cogs_result['unit_cogs'],
            'total_cost' => $cogs_result['total_cogs'],
            'cogs_amount' => $cogs_result['total_cogs'],
            'reference_type' => $data['reference_type'] ?? 'order',
            'reference_id' => $data['reference_id'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'description' => $data['description'] ?? 'Inventory sale',
        ], $t);
        
        return [
            'item_id' => $item->id,
            'quantity_sold' => $quantity,
            'cogs' => $cogs_result['total_cogs'],
            'unit_cogs' => $cogs_result['unit_cogs'],
            'valuation_method' => $item->valuation_method,
            'lots_consumed' => $cogs_result['lots_consumed'] ?? null,
            'new_quantity_on_hand' => $new_quantity,
            'new_total_value' => round($new_value, 2),
        ];
    }
    
    /**
     * Calculate COGS based on valuation method
     */
    private static function calculate_cogs($item, $quantity, $tenant_id) {
        global $wpdb;
        
        $method = $item->valuation_method;
        $fifo_layers = SF_Validator::safe_json_decode($item->fifo_layers, []);
        
        switch ($method) {
            case 'fifo':
                return self::calculate_fifo_cogs($item->id, $quantity, $fifo_layers, $tenant_id);
                
            case 'lifo':
                return self::calculate_lifo_cogs($item->id, $quantity, $fifo_layers, $tenant_id);
                
            case 'average':
            default:
                $unit_cogs = floatval($item->unit_cost);
                $total_cogs = $quantity * $unit_cogs;
                
                // Still update FIFO layers for tracking
                $remaining = $quantity;
                $new_layers = [];
                foreach ($fifo_layers as $layer) {
                    if ($remaining <= 0) {
                        $new_layers[] = $layer;
                    } elseif ($layer['quantity'] <= $remaining) {
                        $remaining -= $layer['quantity'];
                        // Layer fully consumed
                    } else {
                        $layer['quantity'] -= $remaining;
                        $remaining = 0;
                        $new_layers[] = $layer;
                    }
                }
                
                return [
                    'total_cogs' => round($total_cogs, 2),
                    'unit_cogs' => round($unit_cogs, 4),
                    'remaining_layers' => $new_layers,
                ];
        }
    }
    
    /**
     * Calculate FIFO COGS
     */
    private static function calculate_fifo_cogs($item_id, $quantity, $layers, $tenant_id) {
        global $wpdb;
        
        $remaining = $quantity;
        $total_cogs = 0;
        $lots_consumed = [];
        $new_layers = [];
        
        // Sort by date (oldest first)
        usort($layers, function($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });
        
        foreach ($layers as $layer) {
            if ($remaining <= 0) {
                $new_layers[] = $layer;
                continue;
            }
            
            $take = min($remaining, $layer['quantity']);
            $cost = $take * $layer['unit_cost'];
            $total_cogs += $cost;
            $remaining -= $take;
            
            $lots_consumed[] = [
                'lot_id' => $layer['lot_id'],
                'quantity' => $take,
                'unit_cost' => $layer['unit_cost'],
                'cost' => $cost,
            ];
            
            // Update lot in database
            if (isset($layer['lot_id'])) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->prefix}sf_inventory_lots 
                     SET quantity_remaining = quantity_remaining - %d,
                         quantity_sold = quantity_sold + %d,
                         remaining_value = remaining_value - %f,
                         is_depleted = IF(quantity_remaining - %d <= 0, 1, 0),
                         depleted_date = IF(quantity_remaining - %d <= 0, CURDATE(), NULL),
                         updated_at = NOW()
                     WHERE id = %d",
                    $take, $take, $cost, $take, $take, $layer['lot_id']
                ));
            }
            
            if ($layer['quantity'] > $take) {
                $layer['quantity'] -= $take;
                $new_layers[] = $layer;
            }
        }
        
        $unit_cogs = $quantity > 0 ? $total_cogs / $quantity : 0;
        
        return [
            'total_cogs' => round($total_cogs, 2),
            'unit_cogs' => round($unit_cogs, 4),
            'lots_consumed' => $lots_consumed,
            'remaining_layers' => $new_layers,
        ];
    }
    
    /**
     * Calculate LIFO COGS
     */
    private static function calculate_lifo_cogs($item_id, $quantity, $layers, $tenant_id) {
        // Sort by date (newest first)
        usort($layers, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
        
        // Use same logic as FIFO but with reversed sort
        return self::calculate_fifo_cogs($item_id, $quantity, $layers, $tenant_id);
    }
    
    // =========================================================================
    // INVENTORY VALUATION
    // =========================================================================
    
    /**
     * Get inventory valuation
     */
    public static function get_valuation($method = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_inventory_items 
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0",
            $t
        ));
        
        $total_fifo = 0;
        $total_average = 0;
        $total_retail = 0;
        $total_quantity = 0;
        $valuation_details = [];
        
        foreach ($items as $item) {
            $fifo_value = self::calculate_fifo_value($item);
            $avg_value = floatval($item->total_value);
            $retail_value = floatval($item->quantity_on_hand) * floatval($item->selling_price);
            
            $total_fifo += $fifo_value;
            $total_average += $avg_value;
            $total_retail += $retail_value;
            $total_quantity += $item->quantity_on_hand;
            
            $valuation_details[] = [
                'item_id' => $item->id,
                'sku' => $item->sku,
                'product_name' => $item->product_name,
                'quantity' => $item->quantity_on_hand,
                'unit_cost_average' => floatval($item->unit_cost),
                'value_fifo' => $fifo_value,
                'value_average' => $avg_value,
                'value_retail' => $retail_value,
                'selling_price' => floatval($item->selling_price),
            ];
        }
        
        return [
            'valuation_date' => date('Y-m-d'),
            'total_items' => count($items),
            'total_quantity' => $total_quantity,
            'totals' => [
                'fifo' => round($total_fifo, 2),
                'average' => round($total_average, 2),
                'retail' => round($total_retail, 2),
            ],
            'potential_margin' => round($total_retail - $total_average, 2),
            'items' => $valuation_details,
        ];
    }
    
    /**
     * Calculate FIFO value for an item
     */
    private static function calculate_fifo_value($item) {
        $layers = SF_Validator::safe_json_decode($item->fifo_layers, []);
        $total = 0;
        
        foreach ($layers as $layer) {
            $total += $layer['quantity'] * $layer['unit_cost'];
        }
        
        return round($total, 2);
    }
    
    /**
     * Get valuation by category
     */
    public static function get_valuation_by_category($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                COALESCE(category, 'Uncategorized') as category,
                COUNT(*) as item_count,
                SUM(quantity_on_hand) as total_quantity,
                SUM(total_value) as total_value,
                SUM(quantity_on_hand * selling_price) as retail_value,
                SUM(CASE WHEN is_dead_stock = 1 THEN total_value ELSE 0 END) as dead_stock_value
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1
             GROUP BY category
             ORDER BY total_value DESC",
            $t
        ));
    }
    
    // =========================================================================
    // DEAD STOCK IDENTIFICATION
    // =========================================================================
    
    /**
     * Update dead stock status for all items
     */
    public static function update_dead_stock_status($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Update days since last sale
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_inventory_items 
             SET days_since_last_sale = DATEDIFF(CURDATE(), COALESCE(last_sale_date, created_at)),
                 is_dead_stock = CASE 
                     WHEN DATEDIFF(CURDATE(), COALESCE(last_sale_date, created_at)) >= dead_stock_threshold_days 
                          AND quantity_on_hand > 0 THEN 1 
                     ELSE 0 
                 END,
                 updated_at = NOW()
             WHERE tenant_id = %d AND is_active = 1",
            $t
        ));
        
        // Get summary
        return self::get_dead_stock_summary($t);
    }
    
    /**
     * Get dead stock items
     */
    public static function get_dead_stock($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT *,
                    DATEDIFF(CURDATE(), COALESCE(last_sale_date, created_at)) as days_without_sale
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND is_dead_stock = 1
             ORDER BY days_since_last_sale DESC",
            $t
        ));
    }
    
    /**
     * Get dead stock summary
     */
    public static function get_dead_stock_summary($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_items,
                COUNT(CASE WHEN is_dead_stock = 1 THEN 1 END) as dead_stock_items,
                SUM(CASE WHEN is_dead_stock = 1 THEN quantity_on_hand ELSE 0 END) as dead_stock_quantity,
                SUM(CASE WHEN is_dead_stock = 1 THEN total_value ELSE 0 END) as dead_stock_value,
                SUM(total_value) as total_inventory_value
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0",
            $t
        ));
        
        // Aging breakdown
        $aging = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                CASE 
                    WHEN days_since_last_sale < 30 THEN '0-30 days'
                    WHEN days_since_last_sale < 60 THEN '31-60 days'
                    WHEN days_since_last_sale < 90 THEN '61-90 days'
                    WHEN days_since_last_sale < 180 THEN '91-180 days'
                    ELSE '180+ days'
                END as age_bracket,
                COUNT(*) as item_count,
                SUM(quantity_on_hand) as quantity,
                SUM(total_value) as value
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0
             GROUP BY age_bracket
             ORDER BY FIELD(age_bracket, '0-30 days', '31-60 days', '61-90 days', '91-180 days', '180+ days')",
            $t
        ));
        
        return [
            'total_items' => intval($summary->total_items),
            'dead_stock_items' => intval($summary->dead_stock_items),
            'dead_stock_quantity' => intval($summary->dead_stock_quantity),
            'dead_stock_value' => floatval($summary->dead_stock_value),
            'dead_stock_percentage' => $summary->total_inventory_value > 0 
                ? round(($summary->dead_stock_value / $summary->total_inventory_value) * 100, 2) 
                : 0,
            'total_inventory_value' => floatval($summary->total_inventory_value),
            'aging_breakdown' => $aging,
        ];
    }
    
    // =========================================================================
    // CASH LOCKED IN INVENTORY
    // =========================================================================
    
    /**
     * Get cash locked in inventory analysis
     */
    public static function get_cash_locked($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Total inventory value
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(total_value) as total_inventory_value,
                SUM(CASE WHEN is_dead_stock = 1 THEN total_value ELSE 0 END) as dead_stock_value,
                SUM(CASE WHEN days_since_last_sale >= 60 AND days_since_last_sale < 90 THEN total_value ELSE 0 END) as slow_moving_value,
                SUM(CASE WHEN quantity_available <= reorder_point AND reorder_point > 0 THEN total_value ELSE 0 END) as low_stock_value,
                SUM(CASE WHEN days_since_last_sale < 30 THEN total_value ELSE 0 END) as fast_moving_value
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0",
            $t
        ));
        
        $total_value = floatval($totals->total_inventory_value);
        $dead_stock = floatval($totals->dead_stock_value);
        $slow_moving = floatval($totals->slow_moving_value);
        $fast_moving = floatval($totals->fast_moving_value);
        
        // Healthy inventory = fast moving
        $healthy = $fast_moving;
        
        // At-risk = slow moving + dead stock
        $at_risk = $slow_moving + $dead_stock;
        
        // By category
        $by_category = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                COALESCE(category, 'Uncategorized') as category,
                SUM(total_value) as value,
                SUM(CASE WHEN is_dead_stock = 1 THEN total_value ELSE 0 END) as dead_value,
                SUM(CASE WHEN days_since_last_sale < 30 THEN total_value ELSE 0 END) as fast_value
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0
             GROUP BY category
             ORDER BY value DESC",
            $t
        ));
        
        // Top items by value
        $top_items = $wpdb->get_results($wpdb->prepare(
            "SELECT sku, product_name, quantity_on_hand, total_value, days_since_last_sale, is_dead_stock
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0
             ORDER BY total_value DESC
             LIMIT 10",
            $t
        ));
        
        return [
            'total_cash_locked' => $total_value,
            'breakdown' => [
                'healthy_fast_moving' => $healthy,
                'slow_moving' => $slow_moving,
                'dead_stock' => $dead_stock,
                'at_risk_total' => $at_risk,
            ],
            'percentages' => [
                'healthy' => $total_value > 0 ? round(($healthy / $total_value) * 100, 2) : 0,
                'slow_moving' => $total_value > 0 ? round(($slow_moving / $total_value) * 100, 2) : 0,
                'dead_stock' => $total_value > 0 ? round(($dead_stock / $total_value) * 100, 2) : 0,
            ],
            'recommendations' => [
                'liquidate_dead_stock' => $dead_stock,
                'promote_slow_moving' => $slow_moving,
                'potential_recovery' => round($at_risk * 0.5, 2), // Assume 50% recovery
            ],
            'by_category' => $by_category,
            'top_items_by_value' => $top_items,
        ];
    }
    
    // =========================================================================
    // INVENTORY TURNOVER
    // =========================================================================
    
    /**
     * Calculate inventory turnover for period
     */
    public static function calculate_turnover($year, $month, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        $days_in_month = date('t', strtotime($period_start));
        
        // Get all items
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT id, sku, product_name FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1",
            $t
        ));
        
        $results = [];
        $total_avg_inventory = 0;
        $total_cogs = 0;
        
        foreach ($items as $item) {
            // Get opening balance (from previous month or transactions)
            $opening = $wpdb->get_row($wpdb->prepare(
                "SELECT closing_quantity, closing_value 
                 FROM {$wpdb->prefix}sf_inventory_turnover
                 WHERE tenant_id = %d AND item_id = %d 
                 AND (period_year < %d OR (period_year = %d AND period_month < %d))
                 ORDER BY period_year DESC, period_month DESC LIMIT 1",
                $t, $item->id, $year, $year, $month
            ));
            
            $opening_qty = $opening ? intval($opening->closing_quantity) : 0;
            $opening_val = $opening ? floatval($opening->closing_value) : 0;
            
            // Get period transactions
            $txns = $wpdb->get_row($wpdb->prepare(
                "SELECT 
                    SUM(CASE WHEN transaction_type = 'purchase' THEN quantity ELSE 0 END) as purchases_qty,
                    SUM(CASE WHEN transaction_type = 'purchase' THEN total_cost ELSE 0 END) as purchases_val,
                    SUM(CASE WHEN transaction_type = 'sale' THEN ABS(quantity) ELSE 0 END) as sales_qty,
                    SUM(CASE WHEN transaction_type = 'sale' THEN cogs_amount ELSE 0 END) as sales_cogs
                 FROM {$wpdb->prefix}sf_inventory_transactions
                 WHERE tenant_id = %d AND item_id = %d 
                 AND transaction_date BETWEEN %s AND %s",
                $t, $item->id, $period_start . ' 00:00:00', $period_end . ' 23:59:59'
            ));
            
            $purchases_qty = intval($txns->purchases_qty);
            $purchases_val = floatval($txns->purchases_val);
            $sales_qty = intval($txns->sales_qty);
            $sales_cogs = floatval($txns->sales_cogs);
            
            // Calculate closing
            $closing_qty = $opening_qty + $purchases_qty - $sales_qty;
            $closing_val = $opening_val + $purchases_val - $sales_cogs;
            
            // Average inventory
            $avg_inventory = ($opening_val + $closing_val) / 2;
            
            // Turnover ratio and days
            $turnover_ratio = $avg_inventory > 0 ? $sales_cogs / $avg_inventory : 0;
            $turnover_days = $turnover_ratio > 0 ? $days_in_month / $turnover_ratio : 0;
            
            // Save turnover record
            $wpdb->replace($wpdb->prefix . 'sf_inventory_turnover', [
                'tenant_id' => $t,
                'item_id' => $item->id,
                'period_year' => $year,
                'period_month' => $month,
                'opening_quantity' => $opening_qty,
                'opening_value' => $opening_val,
                'purchases_quantity' => $purchases_qty,
                'purchases_value' => $purchases_val,
                'sales_quantity' => $sales_qty,
                'sales_cogs' => $sales_cogs,
                'closing_quantity' => $closing_qty,
                'closing_value' => max(0, $closing_val),
                'average_inventory' => $avg_inventory,
                'turnover_ratio' => round($turnover_ratio, 4),
                'turnover_days' => round($turnover_days, 2),
                'updated_at' => current_time('mysql'),
            ]);
            
            if ($closing_qty > 0) {
                $total_avg_inventory += $avg_inventory;
                $total_cogs += $sales_cogs;
                
                $results[] = [
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'product_name' => $item->product_name,
                    'opening_qty' => $opening_qty,
                    'purchases_qty' => $purchases_qty,
                    'sales_qty' => $sales_qty,
                    'closing_qty' => $closing_qty,
                    'avg_inventory_value' => round($avg_inventory, 2),
                    'cogs' => round($sales_cogs, 2),
                    'turnover_ratio' => round($turnover_ratio, 4),
                    'turnover_days' => round($turnover_days, 2),
                ];
            }
        }
        
        // Overall turnover
        $overall_ratio = $total_avg_inventory > 0 ? $total_cogs / $total_avg_inventory : 0;
        $overall_days = $overall_ratio > 0 ? $days_in_month / $overall_ratio : 0;
        
        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'days_in_period' => $days_in_month,
            'overall' => [
                'total_avg_inventory' => round($total_avg_inventory, 2),
                'total_cogs' => round($total_cogs, 2),
                'turnover_ratio' => round($overall_ratio, 4),
                'turnover_days' => round($overall_days, 2),
            ],
            'items' => $results,
        ];
    }
    
    /**
     * Get turnover analysis
     */
    public static function get_turnover_analysis($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $current_year = intval(date('Y'));
        $current_month = intval(date('m'));
        
        // Get latest turnover data
        $turnover = $wpdb->get_results($wpdb->prepare(
            "SELECT it.*, i.sku, i.product_name, i.category, i.total_value
             FROM {$wpdb->prefix}sf_inventory_turnover it
             JOIN {$wpdb->prefix}sf_inventory_items i ON it.item_id = i.id
             WHERE it.tenant_id = %d AND it.period_year = %d AND it.period_month = %d
             ORDER BY it.turnover_days DESC",
            $t, $current_year, $current_month
        ));
        
        // Classify items
        $fast_moving = [];
        $normal = [];
        $slow_moving = [];
        
        foreach ($turnover as $item) {
            $days = floatval($item->turnover_days);
            if ($days > 0 && $days <= 15) {
                $fast_moving[] = $item;
            } elseif ($days > 15 && $days <= 45) {
                $normal[] = $item;
            } else {
                $slow_moving[] = $item;
            }
        }
        
        return [
            'period' => sprintf('%04d-%02d', $current_year, $current_month),
            'summary' => [
                'fast_moving_count' => count($fast_moving),
                'normal_count' => count($normal),
                'slow_moving_count' => count($slow_moving),
            ],
            'fast_moving' => array_slice($fast_moving, 0, 10),
            'slow_moving' => array_slice($slow_moving, 0, 10),
            'all_items' => $turnover,
        ];
    }
    
    // =========================================================================
    // TRANSACTIONS
    // =========================================================================
    
    /**
     * Record inventory transaction
     */
    private static function record_transaction($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $ref = self::generate_ref('TXN');
        
        $wpdb->insert($wpdb->prefix . 'sf_inventory_transactions', [
            'tenant_id' => $t,
            'transaction_ref' => $ref,
            'transaction_date' => current_time('mysql'),
            'item_id' => $data['item_id'],
            'lot_id' => $data['lot_id'] ?? null,
            'transaction_type' => $data['transaction_type'],
            'quantity' => $data['quantity'],
            'quantity_before' => $data['quantity_before'],
            'quantity_after' => $data['quantity_after'],
            'unit_cost' => $data['unit_cost'],
            'total_cost' => $data['total_cost'],
            'cogs_amount' => $data['cogs_amount'] ?? null,
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'description' => $data['description'] ?? null,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        return $wpdb->insert_id;
    }
    
    /**
     * Get transactions
     */
    public static function get_transactions($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE t.tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['item_id'])) {
            $where .= " AND t.item_id = %d";
            $params[] = intval($filters['item_id']);
        }
        
        if (!empty($filters['type'])) {
            $where .= " AND t.transaction_type = %s";
            $params[] = $filters['type'];
        }
        
        if (!empty($filters['from_date'])) {
            $where .= " AND DATE(t.transaction_date) >= %s";
            $params[] = $filters['from_date'];
        }
        
        if (!empty($filters['to_date'])) {
            $where .= " AND DATE(t.transaction_date) <= %s";
            $params[] = $filters['to_date'];
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, i.sku, i.product_name
             FROM {$wpdb->prefix}sf_inventory_transactions t
             JOIN {$wpdb->prefix}sf_inventory_items i ON t.item_id = i.id
             $where ORDER BY t.transaction_date DESC LIMIT 500",
            $params
        ));
    }
    
    // =========================================================================
    // DASHBOARD
    // =========================================================================
    
    /**
     * Get inventory financial dashboard
     */
    public static function get_dashboard($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Update dead stock status first
        self::update_dead_stock_status($t);
        
        // Valuation summary
        $valuation = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_items,
                SUM(quantity_on_hand) as total_quantity,
                SUM(total_value) as total_value,
                SUM(quantity_on_hand * selling_price) as retail_value,
                AVG(unit_cost) as avg_unit_cost
             FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 AND quantity_on_hand > 0",
            $t
        ));
        
        // Dead stock
        $dead_stock = self::get_dead_stock_summary($t);
        
        // Cash locked
        $cash_locked = self::get_cash_locked($t);
        
        // Current month turnover
        $year = intval(date('Y'));
        $month = intval(date('m'));
        
        $turnover = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(turnover_ratio) as avg_ratio,
                AVG(turnover_days) as avg_days,
                SUM(sales_cogs) as total_cogs
             FROM {$wpdb->prefix}sf_inventory_turnover
             WHERE tenant_id = %d AND period_year = %d AND period_month = %d",
            $t, $year, $month
        ));
        
        // Low stock alerts
        $low_stock = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_inventory_items
             WHERE tenant_id = %d AND is_active = 1 
             AND quantity_available <= reorder_point AND reorder_point > 0",
            $t
        ));
        
        return [
            'valuation' => [
                'total_items' => intval($valuation->total_items),
                'total_quantity' => intval($valuation->total_quantity),
                'total_value' => floatval($valuation->total_value),
                'retail_value' => floatval($valuation->retail_value),
                'potential_margin' => floatval($valuation->retail_value) - floatval($valuation->total_value),
            ],
            'dead_stock' => $dead_stock,
            'cash_locked' => [
                'total' => $cash_locked['total_cash_locked'],
                'at_risk' => $cash_locked['breakdown']['at_risk_total'],
                'healthy' => $cash_locked['breakdown']['healthy_fast_moving'],
            ],
            'turnover' => [
                'avg_ratio' => round(floatval($turnover->avg_ratio), 4),
                'avg_days' => round(floatval($turnover->avg_days), 2),
                'month_cogs' => floatval($turnover->total_cogs),
            ],
            'alerts' => [
                'low_stock_count' => intval($low_stock),
                'dead_stock_count' => $dead_stock['dead_stock_items'],
            ],
        ];
    }
    
    // =========================================================================
    // SETTINGS
    // =========================================================================
    
    public static function get_setting($key, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$wpdb->prefix}sf_inventory_settings 
             WHERE tenant_id = %d AND setting_key = %s",
            $t, $key
        ));
    }
    
    public static function set_setting($key, $value, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->replace($wpdb->prefix . 'sf_inventory_settings', [
            'tenant_id' => $t,
            'setting_key' => $key,
            'setting_value' => is_array($value) ? json_encode($value) : $value,
            'updated_at' => current_time('mysql'),
        ]);
    }
}
