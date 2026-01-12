<?php
/**
 * SystemForce ERP - Phase 1 COD Decentralized Inventory Core Service
 * 
 * This is the SOURCE OF TRUTH for inventory operations.
 * All inventory changes MUST go through this service.
 * 
 * Hard Rules Enforced:
 * - No reservation logic
 * - Delivery moves stock to DELIVERED_PENDING_REMITTANCE (no deduction)
 * - Final deduction ONLY after bank credit matched + amount validated
 * - Returns: DA → Central ONLY (no DA→DA)
 * - Always deduct at SKU level (bundles explode to SKUs)
 * - State transitions are backend-enforced
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Inventory_Core {
    
    /**
     * Error codes for inventory operations
     */
    const ERR_WAREHOUSE_NOT_FOUND = 'WAREHOUSE_NOT_FOUND';
    const ERR_SKU_NOT_FOUND = 'SKU_NOT_FOUND';
    const ERR_INSUFFICIENT_STOCK = 'INSUFFICIENT_STOCK';
    const ERR_INVALID_STATE_TRANSITION = 'INVALID_STATE_TRANSITION';
    const ERR_ORDER_NOT_FOUND = 'ORDER_NOT_FOUND';
    const ERR_SKU_NOT_FINALIZED = 'SKU_NOT_FINALIZED';
    const ERR_BANK_MATCH_REQUIRED = 'BANK_MATCH_REQUIRED';
    const ERR_AMOUNT_MISMATCH = 'AMOUNT_MISMATCH';
    const ERR_DA_LIMIT_EXCEEDED = 'DA_LIMIT_EXCEEDED';
    const ERR_INVALID_TRANSFER = 'INVALID_TRANSFER';
    const ERR_ALREADY_DEDUCTED = 'ALREADY_DEDUCTED';
    
    // =========================================================================
    // WAREHOUSE MANAGEMENT
    // =========================================================================
    
    /**
     * Create or get central warehouse for tenant
     */
    public static function ensure_central_warehouse($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses 
             WHERE tenant_id = %d AND warehouse_type = 'CENTRAL' AND status = 'ACTIVE'",
            $tenant_id
        ));
        
        if ($existing) {
            return $existing;
        }
        
        // Create central warehouse
        $code = 'CENTRAL-' . $tenant_id;
        $wpdb->insert($wpdb->prefix . 'sf_warehouses', [
            'tenant_id' => $tenant_id,
            'code' => $code,
            'name' => 'Central Warehouse',
            'warehouse_type' => 'CENTRAL',
            'status' => 'ACTIVE',
            'created_at' => current_time('mysql'),
        ]);
        
        $warehouse_id = $wpdb->insert_id;
        
        SF_Audit::log('warehouse_created', [
            'warehouse_id' => $warehouse_id,
            'type' => 'CENTRAL',
            'code' => $code,
        ], null, $tenant_id);
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses WHERE id = %d",
            $warehouse_id
        ));
    }
    
    /**
     * Provision warehouse for DA
     * A DA CANNOT operate inventory without a warehouse
     */
    public static function provision_da_warehouse($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Check if DA already has warehouse
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses 
             WHERE tenant_id = %d AND da_id = %d",
            $tenant_id, $da_id
        ));
        
        if ($existing) {
            return $existing;
        }
        
        // Get DA details
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents 
             WHERE id = %d AND tenant_id = %d",
            $da_id, $tenant_id
        ));
        
        if (!$da) {
            return new WP_Error(self::ERR_WAREHOUSE_NOT_FOUND, 'Delivery agent not found');
        }
        
        // Create DA warehouse
        $code = 'DA-' . $da->hub_code;
        $wpdb->insert($wpdb->prefix . 'sf_warehouses', [
            'tenant_id' => $tenant_id,
            'code' => $code,
            'name' => $da->name . ' Warehouse',
            'warehouse_type' => 'DA',
            'da_id' => $da_id,
            'address' => $da->address,
            'state' => $da->state,
            'contact_name' => $da->name,
            'contact_phone' => $da->phone,
            'status' => 'ACTIVE',
            'created_at' => current_time('mysql'),
        ]);
        
        $warehouse_id = $wpdb->insert_id;
        
        // Link warehouse to DA
        $wpdb->update(
            $wpdb->prefix . 'sf_delivery_agents',
            ['warehouse_id' => $warehouse_id],
            ['id' => $da_id]
        );
        
        // Create default DA limits
        $wpdb->insert($wpdb->prefix . 'sf_da_limits', [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'max_stock_qty' => 100,
            'max_stock_value' => 500000,
            'max_cash_exposure' => 200000,
            'max_pending_days' => 7,
            'max_pending_orders' => 50,
            'auto_block_enabled' => 1,
            'alert_threshold_percent' => 80,
            'created_at' => current_time('mysql'),
        ]);
        
        SF_Audit::log('warehouse_created', [
            'warehouse_id' => $warehouse_id,
            'type' => 'DA',
            'da_id' => $da_id,
            'code' => $code,
        ], null, $tenant_id);
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses WHERE id = %d",
            $warehouse_id
        ));
    }
    
    /**
     * Get warehouse by ID
     */
    public static function get_warehouse($warehouse_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses 
             WHERE id = %d AND tenant_id = %d",
            $warehouse_id, $tenant_id
        ));
    }
    
    /**
     * Get DA's warehouse
     */
    public static function get_da_warehouse($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses 
             WHERE tenant_id = %d AND da_id = %d AND status = 'ACTIVE'",
            $tenant_id, $da_id
        ));
    }
    
    /**
     * Get central warehouse
     */
    public static function get_central_warehouse($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_warehouses 
             WHERE tenant_id = %d AND warehouse_type = 'CENTRAL' AND status = 'ACTIVE'",
            $tenant_id
        ));
    }
    
    // =========================================================================
    // SKU MANAGEMENT
    // =========================================================================
    
    /**
     * Create SKU
     */
    public static function create_sku($data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_skus', array_merge($data, [
            'tenant_id' => $tenant_id,
            'created_at' => current_time('mysql'),
        ]));
        
        $sku_id = $wpdb->insert_id;
        
        SF_Audit::log('sku_created', [
            'sku_id' => $sku_id,
            'code' => $data['code'],
            'name' => $data['name'],
        ], null, $tenant_id);
        
        return $sku_id;
    }
    
    /**
     * Get SKU by ID
     */
    public static function get_sku($sku_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_skus 
             WHERE id = %d AND tenant_id = %d",
            $sku_id, $tenant_id
        ));
    }
    
    /**
     * Get SKU by code
     */
    public static function get_sku_by_code($code, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_skus 
             WHERE code = %s AND tenant_id = %d",
            $code, $tenant_id
        ));
    }
    
    // =========================================================================
    // BUNDLE MANAGEMENT & EXPLOSION
    // =========================================================================
    
    /**
     * Create bundle with default components
     */
    public static function create_bundle($data, $components, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $wpdb->insert($wpdb->prefix . 'sf_bundles', array_merge($data, [
            'tenant_id' => $tenant_id,
            'created_at' => current_time('mysql'),
        ]));
        
        $bundle_id = $wpdb->insert_id;
        
        // Add components
        foreach ($components as $component) {
            $wpdb->insert($wpdb->prefix . 'sf_bundle_components', [
                'tenant_id' => $tenant_id,
                'bundle_id' => $bundle_id,
                'sku_id' => $component['sku_id'],
                'qty_per_bundle' => $component['qty'] ?? 1,
                'is_default' => $component['is_default'] ?? 1,
                'created_at' => current_time('mysql'),
            ]);
        }
        
        SF_Audit::log('bundle_created', [
            'bundle_id' => $bundle_id,
            'code' => $data['code'],
            'components_count' => count($components),
        ], null, $tenant_id);
        
        return $bundle_id;
    }
    
    /**
     * Get bundle's default components
     */
    public static function get_bundle_components($bundle_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT bc.*, s.code as sku_code, s.name as sku_name, s.selling_price, s.is_premium
             FROM {$wpdb->prefix}sf_bundle_components bc
             JOIN {$wpdb->prefix}sf_skus s ON bc.sku_id = s.id
             WHERE bc.bundle_id = %d AND bc.tenant_id = %d AND bc.is_default = 1",
            $bundle_id, $tenant_id
        ));
    }
    
    /**
     * Explode order to SKU lines (IMMUTABLE after finalization)
     * This is the SINGLE SOURCE OF TRUTH for what SKUs are in an order
     * 
     * @param int $order_id
     * @param array $sku_composition Array of ['sku_id' => qty] or detailed composition
     * @param int|null $pricing_plan_id
     * @param string $source_type DEFAULT_BUNDLE|SUBSTITUTION|MANUAL|SINGLE_SKU
     */
    public static function finalize_order_skus($order_id, $sku_composition, $pricing_plan_id = null, $source_type = 'MANUAL', $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return new WP_Error(self::ERR_ORDER_NOT_FOUND, 'Order not found');
        }
        
        // Check if already finalized
        if ($order->sku_finalized) {
            return new WP_Error('ALREADY_FINALIZED', __('Order SKUs already finalized', 'systemforce-erp'));
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            $line_number = 0;
            foreach ($sku_composition as $item) {
                $sku_id = is_array($item) ? $item['sku_id'] : $item;
                $qty = is_array($item) ? ($item['qty'] ?? 1) : 1;
                $source = is_array($item) ? ($item['source_type'] ?? $source_type) : $source_type;
                $source_bundle_id = is_array($item) ? ($item['source_bundle_id'] ?? null) : null;
                
                // Get SKU for pricing
                $sku = self::get_sku($sku_id, $tenant_id);
                if (!$sku) {
                    throw new Exception("SKU not found: $sku_id");
                }
                
                $line_number++;
                $wpdb->insert($wpdb->prefix . 'sf_order_sku_lines', [
                    'tenant_id' => $tenant_id,
                    'order_id' => $order_id,
                    'order_number' => $order->order_number,
                    'sku_id' => $sku_id,
                    'qty' => $qty,
                    'unit_price' => $sku->selling_price,
                    'line_total' => $sku->selling_price * $qty,
                    'source_type' => $source,
                    'source_bundle_id' => $source_bundle_id,
                    'source_line_id' => $line_number,
                    'pricing_plan_id' => $pricing_plan_id,
                    'is_finalized' => 1,
                    'finalized_at' => current_time('mysql'),
                    'finalized_by' => get_current_user_id(),
                    'created_at' => current_time('mysql'),
                ]);
            }
            
            // Mark order as SKU finalized
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'sku_finalized' => 1,
                    'sku_finalized_at' => current_time('mysql'),
                    'pricing_plan_id' => $pricing_plan_id,
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $order_id]
            );
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('order_skus_finalized', [
                'order_id' => $order_id,
                'order_number' => $order->order_number,
                'sku_count' => count($sku_composition),
                'pricing_plan_id' => $pricing_plan_id,
            ], null, $tenant_id);
            
            return true;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('FINALIZATION_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Get order's finalized SKU lines
     * ACCEPTANCE TEST: "Which SKUs were in Order #12345?"
     */
    public static function get_order_skus($order_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT osl.*, s.code as sku_code, s.name as sku_name, s.cost_price, s.is_premium
             FROM {$wpdb->prefix}sf_order_sku_lines osl
             JOIN {$wpdb->prefix}sf_skus s ON osl.sku_id = s.id
             WHERE osl.order_id = %d AND osl.tenant_id = %d
             ORDER BY osl.source_line_id",
            $order_id, $tenant_id
        ));
    }
    
    // =========================================================================
    // INVENTORY MOVEMENT LEDGER (SOURCE OF TRUTH)
    // =========================================================================
    
    /**
     * Generate movement reference
     */
    private static function generate_movement_ref($type, $tenant_id) {
        $prefix = substr($type, 0, 3);
        $timestamp = date('ymdHis');
        $random = strtoupper(substr(md5(uniqid()), 0, 4));
        return "{$prefix}-{$tenant_id}-{$timestamp}-{$random}";
    }
    
    /**
     * Create inventory movement (append-only)
     * This is the CORE function - all inventory changes go through here
     */
    private static function create_movement($data, $lines, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $movement_ref = self::generate_movement_ref($data['movement_type'], $tenant_id);
        
        $wpdb->insert($wpdb->prefix . 'sf_inventory_movements', [
            'tenant_id' => $tenant_id,
            'movement_ref' => $movement_ref,
            'movement_type' => $data['movement_type'],
            'from_warehouse_id' => $data['from_warehouse_id'] ?? null,
            'to_warehouse_id' => $data['to_warehouse_id'] ?? null,
            'from_state' => $data['from_state'] ?? null,
            'to_state' => $data['to_state'] ?? null,
            'reference_type' => $data['reference_type'],
            'reference_id' => $data['reference_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $movement_id = $wpdb->insert_id;
        
        // Insert movement lines
        foreach ($lines as $line) {
            $wpdb->insert($wpdb->prefix . 'sf_inventory_movement_lines', [
                'tenant_id' => $tenant_id,
                'movement_id' => $movement_id,
                'sku_id' => $line['sku_id'],
                'qty' => $line['qty'],
                'unit_cost' => $line['unit_cost'] ?? null,
                'unit_price' => $line['unit_price'] ?? null,
                'batch_number' => $line['batch_number'] ?? null,
                'expiry_date' => $line['expiry_date'] ?? null,
                'meta' => isset($line['meta']) ? json_encode($line['meta']) : null,
                'created_at' => current_time('mysql'),
            ]);
        }
        
        return [
            'movement_id' => $movement_id,
            'movement_ref' => $movement_ref,
        ];
    }
    
    /**
     * Update inventory balance
     * Called after every movement to maintain denormalized state
     */
    private static function update_balance($warehouse_id, $sku_id, $state, $qty_change, $movement_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get SKU for value calculation
        $sku = self::get_sku($sku_id, $tenant_id);
        $value_change = $sku ? ($sku->cost_price * $qty_change) : 0;
        
        // Try to update existing balance
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_inventory_balances 
             WHERE tenant_id = %d AND warehouse_id = %d AND sku_id = %d AND state = %s",
            $tenant_id, $warehouse_id, $sku_id, $state
        ));
        
        if ($existing) {
            $new_qty = $existing->qty + $qty_change;
            $new_value = $existing->value + $value_change;
            
            $wpdb->update(
                $wpdb->prefix . 'sf_inventory_balances',
                [
                    'qty' => max(0, $new_qty), // Prevent negative
                    'value' => max(0, $new_value),
                    'last_movement_id' => $movement_id,
                    'last_movement_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $existing->id]
            );
        } else {
            // Create new balance record
            $wpdb->insert($wpdb->prefix . 'sf_inventory_balances', [
                'tenant_id' => $tenant_id,
                'warehouse_id' => $warehouse_id,
                'sku_id' => $sku_id,
                'state' => $state,
                'qty' => max(0, $qty_change),
                'value' => max(0, $value_change),
                'last_movement_id' => $movement_id,
                'last_movement_at' => current_time('mysql'),
                'created_at' => current_time('mysql'),
            ]);
        }
    }
    
    /**
     * Get current balance for warehouse/SKU/state
     */
    public static function get_balance($warehouse_id, $sku_id, $state, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $balance = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_inventory_balances 
             WHERE tenant_id = %d AND warehouse_id = %d AND sku_id = %d AND state = %s",
            $tenant_id, $warehouse_id, $sku_id, $state
        ));
        
        return $balance ? (int)$balance->qty : 0;
    }
    
    /**
     * Get all balances for a warehouse
     * ACCEPTANCE TEST: "Show me all SKUs physically held by DA X right now"
     */
    public static function get_warehouse_balances($warehouse_id, $state = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $sql = "SELECT ib.*, s.code as sku_code, s.name as sku_name, s.cost_price, s.selling_price
                FROM {$wpdb->prefix}sf_inventory_balances ib
                JOIN {$wpdb->prefix}sf_skus s ON ib.sku_id = s.id
                WHERE ib.tenant_id = %d AND ib.warehouse_id = %d AND ib.qty > 0";
        
        $params = [$tenant_id, $warehouse_id];
        
        if ($state) {
            $sql .= " AND ib.state = %s";
            $params[] = $state;
        }
        
        $sql .= " ORDER BY s.name";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get DA's current stock (all states)
     */
    public static function get_da_stock($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $warehouse = self::get_da_warehouse($da_id, $tenant_id);
        if (!$warehouse) {
            return new WP_Error(self::ERR_WAREHOUSE_NOT_FOUND, 'DA warehouse not found');
        }
        
        return self::get_warehouse_balances($warehouse->id, null, $tenant_id);
    }
    
    // =========================================================================
    // INVENTORY OPERATIONS
    // =========================================================================
    
    /**
     * Receive stock at Central Warehouse
     */
    public static function receive_at_central($sku_lines, $notes = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $central = self::ensure_central_warehouse($tenant_id);
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Create movement
            $movement = self::create_movement([
                'movement_type' => SF_Inventory_Schema::MOVEMENT_CENTRAL_ADJUSTMENT,
                'to_warehouse_id' => $central->id,
                'to_state' => SF_Inventory_Schema::STATE_AVAILABLE,
                'reference_type' => 'ADJUSTMENT',
                'notes' => $notes ?? 'Stock received at central warehouse',
            ], $sku_lines, $tenant_id);
            
            // Update balances
            foreach ($sku_lines as $line) {
                self::update_balance(
                    $central->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_AVAILABLE,
                    $line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
            }
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('stock_received', [
                'movement_id' => $movement['movement_id'],
                'movement_ref' => $movement['movement_ref'],
                'warehouse_id' => $central->id,
                'lines_count' => count($sku_lines),
            ], null, $tenant_id);
            
            return $movement;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('RECEIVE_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Issue stock from Central to DA
     * Checks DA limits before allowing transfer
     */
    public static function issue_to_da($da_id, $sku_lines, $notes = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $central = self::get_central_warehouse($tenant_id);
        if (!$central) {
            return new WP_Error(self::ERR_WAREHOUSE_NOT_FOUND, 'Central warehouse not found');
        }
        
        $da_warehouse = self::get_da_warehouse($da_id, $tenant_id);
        if (!$da_warehouse) {
            // Auto-provision warehouse
            $da_warehouse = self::provision_da_warehouse($da_id, $tenant_id);
            if (is_wp_error($da_warehouse)) {
                return $da_warehouse;
            }
        }
        
        // Check DA limits
        $limit_check = self::check_da_limits($da_id, $sku_lines, $tenant_id);
        if (is_wp_error($limit_check)) {
            return $limit_check;
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Verify stock availability at central
            foreach ($sku_lines as $line) {
                $available = self::get_balance(
                    $central->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_AVAILABLE,
                    $tenant_id
                );
                
                if ($available < $line['qty']) {
                    $sku = self::get_sku($line['sku_id'], $tenant_id);
                    throw new Exception("Insufficient stock for SKU {$sku->code}: need {$line['qty']}, have {$available}");
                }
            }
            
            // Create movement
            $movement = self::create_movement([
                'movement_type' => SF_Inventory_Schema::MOVEMENT_CENTRAL_TO_DA,
                'from_warehouse_id' => $central->id,
                'to_warehouse_id' => $da_warehouse->id,
                'from_state' => SF_Inventory_Schema::STATE_AVAILABLE,
                'to_state' => SF_Inventory_Schema::STATE_BUFFER, // DA receives as buffer
                'reference_type' => 'TRANSFER',
                'notes' => $notes ?? "Issued to DA #{$da_id}",
            ], $sku_lines, $tenant_id);
            
            // Update balances
            foreach ($sku_lines as $line) {
                // Decrease central AVAILABLE
                self::update_balance(
                    $central->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_AVAILABLE,
                    -$line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
                
                // Increase DA BUFFER
                self::update_balance(
                    $da_warehouse->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_BUFFER,
                    $line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
            }
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('stock_issued_to_da', [
                'movement_id' => $movement['movement_id'],
                'movement_ref' => $movement['movement_ref'],
                'da_id' => $da_id,
                'from_warehouse' => $central->id,
                'to_warehouse' => $da_warehouse->id,
                'lines_count' => count($sku_lines),
            ], null, $tenant_id);
            
            return $movement;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('ISSUE_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Return stock from DA to Central
     * HARD RULE: DA → Central is the ONLY allowed return path
     */
    public static function return_to_central($da_id, $sku_lines, $return_reason, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $central = self::get_central_warehouse($tenant_id);
        $da_warehouse = self::get_da_warehouse($da_id, $tenant_id);
        
        if (!$central || !$da_warehouse) {
            return new WP_Error(self::ERR_WAREHOUSE_NOT_FOUND, 'Warehouse not found');
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Verify DA has the stock (in RETURNS state from failed delivery)
            foreach ($sku_lines as $line) {
                $available = self::get_balance(
                    $da_warehouse->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_RETURNS,
                    $tenant_id
                );
                
                if ($available < $line['qty']) {
                    $sku = self::get_sku($line['sku_id'], $tenant_id);
                    throw new Exception("Insufficient return stock for SKU {$sku->code}: need {$line['qty']}, have {$available}");
                }
            }
            
            // Create movement
            $movement = self::create_movement([
                'movement_type' => SF_Inventory_Schema::MOVEMENT_DA_TO_CENTRAL,
                'from_warehouse_id' => $da_warehouse->id,
                'to_warehouse_id' => $central->id,
                'from_state' => SF_Inventory_Schema::STATE_RETURNS,
                'to_state' => SF_Inventory_Schema::STATE_RETURNS, // Central receives as returns for inspection
                'reference_type' => 'RETURN',
                'notes' => $return_reason,
            ], $sku_lines, $tenant_id);
            
            // Update balances
            foreach ($sku_lines as $line) {
                // Decrease DA RETURNS
                self::update_balance(
                    $da_warehouse->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_RETURNS,
                    -$line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
                
                // Increase Central RETURNS (for inspection)
                self::update_balance(
                    $central->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_RETURNS,
                    $line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
            }
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('stock_returned_to_central', [
                'movement_id' => $movement['movement_id'],
                'movement_ref' => $movement['movement_ref'],
                'da_id' => $da_id,
                'reason' => $return_reason,
            ], null, $tenant_id);
            
            return $movement;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('RETURN_FAILED', $e->getMessage());
        }
    }
    
    /**
     * HARD BLOCK: DA → DA transfer is NOT allowed
     */
    public static function transfer_da_to_da($from_da_id, $to_da_id, $sku_lines, $tenant_id = null) {
        // Log attempted violation
        SF_Audit::log('blocked_da_to_da_transfer', [
            'from_da_id' => $from_da_id,
            'to_da_id' => $to_da_id,
            'attempted_by' => get_current_user_id(),
        ], null, $tenant_id ?: SF_Database::get_current_tenant_id());
        
        return new WP_Error(
            self::ERR_INVALID_TRANSFER,
            'DA to DA transfers are not allowed. Stock must return to Central first.'
        );
    }
    
    // =========================================================================
    // DELIVERY FLOW (COD CORE)
    // =========================================================================
    
    /**
     * Record delivery - moves stock to DELIVERED_PENDING_REMITTANCE
     * NO DEDUCTION happens here - that only happens on bank confirmation
     */
    public static function record_delivery($order_id, $delivery_data = [], $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return new WP_Error(self::ERR_ORDER_NOT_FOUND, 'Order not found');
        }
        
        // Verify SKUs are finalized
        if (!$order->sku_finalized) {
            return new WP_Error(self::ERR_SKU_NOT_FINALIZED, 'Order SKUs must be finalized before delivery');
        }
        
        // Get DA warehouse
        $da_warehouse = self::get_da_warehouse($order->da_id, $tenant_id);
        if (!$da_warehouse) {
            return new WP_Error(self::ERR_WAREHOUSE_NOT_FOUND, 'DA warehouse not found');
        }
        
        // Get order SKU lines
        $sku_lines = self::get_order_skus($order_id, $tenant_id);
        if (empty($sku_lines)) {
            return new WP_Error(self::ERR_SKU_NOT_FINALIZED, 'No SKU lines found for order');
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Verify DA has stock in BUFFER or AVAILABLE state
            $movement_lines = [];
            foreach ($sku_lines as $line) {
                // Try BUFFER first (normal flow)
                $buffer_qty = self::get_balance(
                    $da_warehouse->id,
                    $line->sku_id,
                    SF_Inventory_Schema::STATE_BUFFER,
                    $tenant_id
                );
                
                // Fall back to AVAILABLE
                $available_qty = self::get_balance(
                    $da_warehouse->id,
                    $line->sku_id,
                    SF_Inventory_Schema::STATE_AVAILABLE,
                    $tenant_id
                );
                
                $total_available = $buffer_qty + $available_qty;
                
                if ($total_available < $line->qty) {
                    throw new Exception("Insufficient stock for SKU {$line->sku_code}: need {$line->qty}, have {$total_available}");
                }
                
                $movement_lines[] = [
                    'sku_id' => $line->sku_id,
                    'qty' => $line->qty,
                    'unit_cost' => $line->unit_price,
                    'from_buffer' => min($buffer_qty, $line->qty),
                    'from_available' => max(0, $line->qty - $buffer_qty),
                ];
            }
            
            // Create movement
            $movement = self::create_movement([
                'movement_type' => SF_Inventory_Schema::MOVEMENT_DELIVERY,
                'from_warehouse_id' => $da_warehouse->id,
                'to_warehouse_id' => $da_warehouse->id, // Stays in DA warehouse
                'from_state' => SF_Inventory_Schema::STATE_BUFFER,
                'to_state' => SF_Inventory_Schema::STATE_DELIVERED_PENDING,
                'reference_type' => 'ORDER',
                'reference_id' => $order->order_number,
                'notes' => $delivery_data['notes'] ?? null,
            ], $movement_lines, $tenant_id);
            
            // Update balances - move from BUFFER/AVAILABLE to DELIVERED_PENDING_REMITTANCE
            foreach ($movement_lines as $line) {
                // Decrease BUFFER
                if ($line['from_buffer'] > 0) {
                    self::update_balance(
                        $da_warehouse->id,
                        $line['sku_id'],
                        SF_Inventory_Schema::STATE_BUFFER,
                        -$line['from_buffer'],
                        $movement['movement_id'],
                        $tenant_id
                    );
                }
                
                // Decrease AVAILABLE
                if ($line['from_available'] > 0) {
                    self::update_balance(
                        $da_warehouse->id,
                        $line['sku_id'],
                        SF_Inventory_Schema::STATE_AVAILABLE,
                        -$line['from_available'],
                        $movement['movement_id'],
                        $tenant_id
                    );
                }
                
                // Increase DELIVERED_PENDING_REMITTANCE
                self::update_balance(
                    $da_warehouse->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_DELIVERED_PENDING,
                    $line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
            }
            
            // Create COD receivable
            $wpdb->insert($wpdb->prefix . 'sf_cod_receivables', [
                'tenant_id' => $tenant_id,
                'order_id' => $order_id,
                'order_number' => $order->order_number,
                'da_id' => $order->da_id,
                'da_warehouse_id' => $da_warehouse->id,
                'expected_amount' => $order->total_amount,
                'status' => 'EXPECTED',
                'delivered_at' => $delivery_data['delivered_at'] ?? current_time('mysql'),
                'created_at' => current_time('mysql'),
            ]);
            
            // Update order
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'status' => 'delivered',
                    'inventory_state' => 'DELIVERED_PENDING',
                    'delivered_at' => $delivery_data['delivered_at'] ?? current_time('mysql'),
                    'delivery_proof_url' => $delivery_data['proof_url'] ?? null,
                    'delivery_notes' => $delivery_data['notes'] ?? null,
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $order_id]
            );
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('order_delivered', [
                'order_id' => $order_id,
                'order_number' => $order->order_number,
                'movement_id' => $movement['movement_id'],
                'da_id' => $order->da_id,
                'expected_amount' => $order->total_amount,
                'inventory_NOT_deducted' => true, // Explicitly note this
            ], null, $tenant_id);
            
            return [
                'success' => true,
                'movement' => $movement,
                'message' => 'Delivery recorded. Inventory moved to DELIVERED_PENDING_REMITTANCE. Awaiting bank confirmation for final deduction.',
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('DELIVERY_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Record failed delivery - moves stock to RETURNS
     */
    public static function record_failed_delivery($order_id, $reason, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return new WP_Error(self::ERR_ORDER_NOT_FOUND, 'Order not found');
        }
        
        // Check if already in DELIVERED_PENDING state
        if ($order->inventory_state !== 'DELIVERED_PENDING' && $order->inventory_state !== 'ISSUED') {
            return new WP_Error('INVALID_STATE', __('Order not in valid state for failed delivery', 'systemforce-erp'));
        }
        
        $da_warehouse = self::get_da_warehouse($order->da_id, $tenant_id);
        $sku_lines = self::get_order_skus($order_id, $tenant_id);
        
        $wpdb->query('START TRANSACTION');
        
        try {
            $movement_lines = [];
            foreach ($sku_lines as $line) {
                $movement_lines[] = [
                    'sku_id' => $line->sku_id,
                    'qty' => $line->qty,
                ];
            }
            
            // Determine from_state based on current order state
            $from_state = $order->inventory_state === 'DELIVERED_PENDING' 
                ? SF_Inventory_Schema::STATE_DELIVERED_PENDING 
                : SF_Inventory_Schema::STATE_BUFFER;
            
            // Create movement to RETURNS
            $movement = self::create_movement([
                'movement_type' => SF_Inventory_Schema::MOVEMENT_DA_TO_CENTRAL,
                'from_warehouse_id' => $da_warehouse->id,
                'to_warehouse_id' => $da_warehouse->id,
                'from_state' => $from_state,
                'to_state' => SF_Inventory_Schema::STATE_RETURNS,
                'reference_type' => 'RETURN',
                'reference_id' => $order->order_number,
                'notes' => "Failed delivery: $reason",
            ], $movement_lines, $tenant_id);
            
            // Update balances
            foreach ($movement_lines as $line) {
                // Decrease from_state
                self::update_balance(
                    $da_warehouse->id,
                    $line['sku_id'],
                    $from_state,
                    -$line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
                
                // Increase RETURNS
                self::update_balance(
                    $da_warehouse->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_RETURNS,
                    $line['qty'],
                    $movement['movement_id'],
                    $tenant_id
                );
            }
            
            // Update order
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'status' => 'returned',
                    'inventory_state' => 'RETURNED',
                    'return_reason' => $reason,
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $order_id]
            );
            
            // Update COD receivable if exists
            $wpdb->update(
                $wpdb->prefix . 'sf_cod_receivables',
                [
                    'status' => 'WRITTEN_OFF',
                    'notes' => "Failed delivery: $reason",
                    'updated_at' => current_time('mysql'),
                ],
                ['order_id' => $order_id, 'tenant_id' => $tenant_id]
            );
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('delivery_failed', [
                'order_id' => $order_id,
                'order_number' => $order->order_number,
                'reason' => $reason,
                'movement_id' => $movement['movement_id'],
            ], null, $tenant_id);
            
            return $movement;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('FAILED_DELIVERY_ERROR', $e->getMessage());
        }
    }
    
    // =========================================================================
    // DA LIMITS & CONTROLS
    // =========================================================================
    
    /**
     * Check DA limits before issuing stock
     */
    public static function check_da_limits($da_id, $sku_lines, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Get DA limits
        $limits = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_limits 
             WHERE tenant_id = %d AND da_id = %d",
            $tenant_id, $da_id
        ));
        
        if (!$limits || !$limits->auto_block_enabled) {
            return true; // No limits set or disabled
        }
        
        // Get current DA exposure
        $exposure = self::get_da_exposure($da_id, $tenant_id);
        
        // Calculate new qty and value
        $new_qty = 0;
        $new_value = 0;
        foreach ($sku_lines as $line) {
            $sku = self::get_sku($line['sku_id'], $tenant_id);
            $new_qty += $line['qty'];
            $new_value += ($sku->selling_price ?? 0) * $line['qty'];
        }
        
        // Check qty limit
        $projected_qty = $exposure['total_qty'] + $new_qty;
        if ($limits->max_stock_qty > 0 && $projected_qty > $limits->max_stock_qty) {
            self::log_limit_violation($da_id, 'MAX_STOCK_QTY', $limits->max_stock_qty, $projected_qty, 'BLOCKED', $tenant_id);
            return new WP_Error(
                self::ERR_DA_LIMIT_EXCEEDED,
                "DA stock quantity limit exceeded. Limit: {$limits->max_stock_qty}, Projected: {$projected_qty}"
            );
        }
        
        // Check value limit
        $projected_value = $exposure['total_value'] + $new_value;
        if ($limits->max_stock_value > 0 && $projected_value > $limits->max_stock_value) {
            self::log_limit_violation($da_id, 'MAX_STOCK_VALUE', $limits->max_stock_value, $projected_value, 'BLOCKED', $tenant_id);
            return new WP_Error(
                self::ERR_DA_LIMIT_EXCEEDED,
                "DA stock value limit exceeded. Limit: ₦" . number_format($limits->max_stock_value) . ", Projected: ₦" . number_format($projected_value)
            );
        }
        
        // Check cash exposure
        if ($limits->max_cash_exposure > 0 && $exposure['cash_exposure'] > $limits->max_cash_exposure) {
            self::log_limit_violation($da_id, 'MAX_CASH_EXPOSURE', $limits->max_cash_exposure, $exposure['cash_exposure'], 'BLOCKED', $tenant_id);
            return new WP_Error(
                self::ERR_DA_LIMIT_EXCEEDED,
                "DA cash exposure limit exceeded. Limit: ₦" . number_format($limits->max_cash_exposure) . ", Current: ₦" . number_format($exposure['cash_exposure'])
            );
        }
        
        // Check pending days
        if ($limits->max_pending_days > 0 && $exposure['oldest_pending_days'] > $limits->max_pending_days) {
            self::log_limit_violation($da_id, 'MAX_PENDING_DAYS', $limits->max_pending_days, $exposure['oldest_pending_days'], 'BLOCKED', $tenant_id);
            return new WP_Error(
                self::ERR_DA_LIMIT_EXCEEDED,
                "DA has overdue pending remittances. Max: {$limits->max_pending_days} days, Oldest: {$exposure['oldest_pending_days']} days"
            );
        }
        
        return true;
    }
    
    /**
     * Get DA's current exposure (stock + cash)
     * ACCEPTANCE TEST: "What is DA X holding (stock + cash exposure) right now?"
     */
    public static function get_da_exposure($da_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $warehouse = self::get_da_warehouse($da_id, $tenant_id);
        if (!$warehouse) {
            return [
                'total_qty' => 0,
                'total_value' => 0,
                'cash_exposure' => 0,
                'oldest_pending_days' => 0,
                'pending_orders_count' => 0,
            ];
        }
        
        // Get stock totals
        $stock = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(qty), 0) as total_qty,
                COALESCE(SUM(value), 0) as total_value
             FROM {$wpdb->prefix}sf_inventory_balances 
             WHERE tenant_id = %d AND warehouse_id = %d AND qty > 0",
            $tenant_id, $warehouse->id
        ));
        
        // Get cash exposure from COD receivables
        $cash = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(expected_amount - received_amount), 0) as exposure,
                COUNT(*) as pending_count,
                COALESCE(MAX(DATEDIFF(NOW(), delivered_at)), 0) as oldest_days
             FROM {$wpdb->prefix}sf_cod_receivables 
             WHERE tenant_id = %d AND da_id = %d AND status IN ('EXPECTED', 'PARTIAL')",
            $tenant_id, $da_id
        ));
        
        return [
            'da_id' => $da_id,
            'warehouse_id' => $warehouse->id,
            'total_qty' => (int)($stock->total_qty ?? 0),
            'total_value' => (float)($stock->total_value ?? 0),
            'cash_exposure' => (float)($cash->exposure ?? 0),
            'pending_orders_count' => (int)($cash->pending_count ?? 0),
            'oldest_pending_days' => (int)($cash->oldest_days ?? 0),
        ];
    }
    
    /**
     * Log limit violation
     */
    private static function log_limit_violation($da_id, $type, $limit, $current, $action, $tenant_id) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_da_limit_violations', [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'violation_type' => $type,
            'limit_value' => $limit,
            'current_value' => $current,
            'action_taken' => $action,
            'created_at' => current_time('mysql'),
        ]);
    }
    
    // =========================================================================
    // RECONCILIATION
    // =========================================================================
    
    /**
     * Generate daily reconciliation snapshot for DA
     */
    public static function generate_da_reconciliation($da_id, $date = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        $date = $date ?: date('Y-m-d');
        
        $warehouse = self::get_da_warehouse($da_id, $tenant_id);
        if (!$warehouse) {
            return new WP_Error(self::ERR_WAREHOUSE_NOT_FOUND, 'DA warehouse not found');
        }
        
        // Check if already exists for today
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_daily_reconciliation 
             WHERE tenant_id = %d AND da_id = %d AND reconciliation_date = %s",
            $tenant_id, $da_id, $date
        ));
        
        // Get previous day's closing as today's opening
        $prev_date = date('Y-m-d', strtotime($date . ' -1 day'));
        $prev = $wpdb->get_row($wpdb->prepare(
            "SELECT closing_qty, closing_value FROM {$wpdb->prefix}sf_da_daily_reconciliation 
             WHERE tenant_id = %d AND da_id = %d AND reconciliation_date = %s",
            $tenant_id, $da_id, $prev_date
        ));
        
        $opening_qty = $prev ? (int)$prev->closing_qty : 0;
        $opening_value = $prev ? (float)$prev->closing_value : 0;
        
        // Get today's movements
        $movements = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN m.movement_type = 'CENTRAL_TO_DA_ISSUE' THEN ml.qty ELSE 0 END), 0) as issued_qty,
                COALESCE(SUM(CASE WHEN m.movement_type = 'CENTRAL_TO_DA_ISSUE' THEN ml.qty * COALESCE(ml.unit_cost, 0) ELSE 0 END), 0) as issued_value,
                COALESCE(SUM(CASE WHEN m.movement_type = 'DELIVERY_TO_CUSTOMER' THEN ml.qty ELSE 0 END), 0) as delivered_pending_qty,
                COALESCE(SUM(CASE WHEN m.movement_type = 'DELIVERY_TO_CUSTOMER' THEN ml.qty * COALESCE(ml.unit_cost, 0) ELSE 0 END), 0) as delivered_pending_value,
                COALESCE(SUM(CASE WHEN m.movement_type = 'DA_TO_CENTRAL_RETURN' THEN ml.qty ELSE 0 END), 0) as returned_qty,
                COALESCE(SUM(CASE WHEN m.movement_type = 'DA_TO_CENTRAL_RETURN' THEN ml.qty * COALESCE(ml.unit_cost, 0) ELSE 0 END), 0) as returned_value,
                COALESCE(SUM(CASE WHEN m.movement_type = 'BANK_CONFIRMED_DEDUCTION' THEN ml.qty ELSE 0 END), 0) as deducted_qty,
                COALESCE(SUM(CASE WHEN m.movement_type = 'BANK_CONFIRMED_DEDUCTION' THEN ml.qty * COALESCE(ml.unit_cost, 0) ELSE 0 END), 0) as deducted_value
             FROM {$wpdb->prefix}sf_inventory_movements m
             JOIN {$wpdb->prefix}sf_inventory_movement_lines ml ON m.id = ml.movement_id
             WHERE m.tenant_id = %d 
             AND (m.from_warehouse_id = %d OR m.to_warehouse_id = %d)
             AND DATE(m.created_at) = %s
             AND m.voided_at IS NULL",
            $tenant_id, $warehouse->id, $warehouse->id, $date
        ));
        
        // Calculate closing
        $closing_qty = $opening_qty + (int)$movements->issued_qty - (int)$movements->returned_qty - (int)$movements->deducted_qty;
        $closing_value = $opening_value + (float)$movements->issued_value - (float)$movements->returned_value - (float)$movements->deducted_value;
        
        // Get cash exposure
        $cash = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(expected_amount), 0) as expected,
                COALESCE(SUM(received_amount), 0) as received,
                COUNT(*) as pending_count,
                COALESCE(MAX(DATEDIFF(%s, delivered_at)), 0) as oldest_days
             FROM {$wpdb->prefix}sf_cod_receivables 
             WHERE tenant_id = %d AND da_id = %d AND status IN ('EXPECTED', 'PARTIAL')",
            $date, $tenant_id, $da_id
        ));
        
        $data = [
            'tenant_id' => $tenant_id,
            'da_id' => $da_id,
            'warehouse_id' => $warehouse->id,
            'reconciliation_date' => $date,
            'opening_qty' => $opening_qty,
            'opening_value' => $opening_value,
            'issued_qty' => (int)$movements->issued_qty,
            'issued_value' => (float)$movements->issued_value,
            'delivered_pending_qty' => (int)$movements->delivered_pending_qty,
            'delivered_pending_value' => (float)$movements->delivered_pending_value,
            'returned_qty' => (int)$movements->returned_qty,
            'returned_value' => (float)$movements->returned_value,
            'deducted_qty' => (int)$movements->deducted_qty,
            'deducted_value' => (float)$movements->deducted_value,
            'closing_qty' => max(0, $closing_qty),
            'closing_value' => max(0, $closing_value),
            'cash_expected' => (float)$cash->expected,
            'cash_received' => (float)$cash->received,
            'cash_exposure' => (float)$cash->expected - (float)$cash->received,
            'pending_orders_count' => (int)$cash->pending_count,
            'oldest_pending_days' => (int)$cash->oldest_days,
            'variance_flag' => 0,
            'computed_at' => current_time('mysql'),
        ];
        
        if ($existing) {
            $wpdb->update(
                $wpdb->prefix . 'sf_da_daily_reconciliation',
                $data,
                ['id' => $existing->id]
            );
        } else {
            $data['created_at'] = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'sf_da_daily_reconciliation', $data);
        }
        
        return $data;
    }
}
