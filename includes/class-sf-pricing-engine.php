<?php
/**
 * SystemForce ERP - Pricing Engine for Bundles & Substitutions
 * 
 * Handles complex pricing rules where:
 * - 3 items from eligible set = ₦32,750 (base price)
 * - But 3 pomades (premium) = ₦42,750 (exception rule)
 * 
 * Key Principles:
 * - Pricing is SEPARATE from inventory composition
 * - Price is computed from rules, not inferred from SKUs
 * - Final price is LOCKED at order confirmation
 * - Inventory deduction uses SKU composition (not bundle label)
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Pricing_Engine {
    
    const ERR_PLAN_NOT_FOUND = 'PLAN_NOT_FOUND';
    const ERR_INVALID_COMPOSITION = 'INVALID_COMPOSITION';
    const ERR_QTY_MISMATCH = 'QTY_MISMATCH';
    const ERR_SKU_NOT_ELIGIBLE = 'SKU_NOT_ELIGIBLE';
    const ERR_OVERRIDE_NOT_ALLOWED = 'OVERRIDE_NOT_ALLOWED';
    const ERR_APPROVAL_REQUIRED = 'APPROVAL_REQUIRED';
    
    // =========================================================================
    // PRICING PLAN MANAGEMENT
    // =========================================================================
    
    /**
     * Create a pricing plan
     * 
     * @param array $data Plan data
     * @param array $eligible_skus Array of SKU IDs or ['sku_id' => x, 'is_premium' => bool]
     * @param array $rules Array of pricing rules
     */
    public static function create_plan($data, $eligible_skus, $rules = [], $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Create plan
            $wpdb->insert($wpdb->prefix . 'sf_pricing_plans', [
                'tenant_id' => $tenant_id,
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'required_qty' => $data['required_qty'],
                'base_price' => $data['base_price'],
                'compare_price' => $data['compare_price'] ?? null,
                'shipping_fee' => $data['shipping_fee'] ?? 0,
                'da_fee' => $data['da_fee'] ?? 0,
                'telesales_commission' => $data['telesales_commission'] ?? 0,
                'allow_substitution' => $data['allow_substitution'] ?? 1,
                'allow_manual_override' => $data['allow_manual_override'] ?? 0,
                'require_approval_for_override' => $data['require_approval_for_override'] ?? 1,
                'status' => 'ACTIVE',
                'created_at' => current_time('mysql'),
            ]);
            
            $plan_id = $wpdb->insert_id;
            
            // Add eligible SKUs
            foreach ($eligible_skus as $sku) {
                $sku_id = is_array($sku) ? $sku['sku_id'] : $sku;
                $is_premium = is_array($sku) ? ($sku['is_premium'] ?? 0) : 0;
                $max_qty = is_array($sku) ? ($sku['max_qty'] ?? null) : null;
                
                $wpdb->insert($wpdb->prefix . 'sf_pricing_plan_skus', [
                    'tenant_id' => $tenant_id,
                    'plan_id' => $plan_id,
                    'sku_id' => $sku_id,
                    'is_premium' => $is_premium,
                    'max_qty_per_order' => $max_qty,
                    'created_at' => current_time('mysql'),
                ]);
            }
            
            // Add rules
            $priority = 0;
            foreach ($rules as $rule) {
                $wpdb->insert($wpdb->prefix . 'sf_pricing_rules', [
                    'tenant_id' => $tenant_id,
                    'plan_id' => $plan_id,
                    'rule_name' => $rule['name'],
                    'priority' => $rule['priority'] ?? $priority++,
                    'condition_type' => $rule['condition_type'],
                    'condition_operator' => $rule['condition_operator'],
                    'condition_value' => $rule['condition_value'],
                    'condition_sku_id' => $rule['condition_sku_id'] ?? null,
                    'price_action' => $rule['price_action'],
                    'price_value' => $rule['price_value'],
                    'status' => 'ACTIVE',
                    'created_at' => current_time('mysql'),
                ]);
            }
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('pricing_plan_created', [
                'plan_id' => $plan_id,
                'code' => $data['code'],
                'name' => $data['name'],
                'eligible_skus' => count($eligible_skus),
                'rules' => count($rules),
            ], null, $tenant_id);
            
            return $plan_id;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('PLAN_CREATE_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Get pricing plan with eligible SKUs
     */
    public static function get_plan($plan_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $plan = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pricing_plans WHERE id = %d AND tenant_id = %d",
            $plan_id, $tenant_id
        ));
        
        if (!$plan) {
            return null;
        }
        
        // Get eligible SKUs
        $plan->eligible_skus = $wpdb->get_results($wpdb->prepare(
            "SELECT ps.*, s.code as sku_code, s.name as sku_name, s.selling_price, s.cost_price
             FROM {$wpdb->prefix}sf_pricing_plan_skus ps
             JOIN {$wpdb->prefix}sf_skus s ON ps.sku_id = s.id
             WHERE ps.plan_id = %d AND ps.tenant_id = %d",
            $plan_id, $tenant_id
        ));
        
        // Get rules
        $plan->rules = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pricing_rules 
             WHERE plan_id = %d AND tenant_id = %d AND status = 'ACTIVE'
             ORDER BY priority ASC",
            $plan_id, $tenant_id
        ));
        
        return $plan;
    }
    
    /**
     * Get plan by code
     */
    public static function get_plan_by_code($code, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $plan = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pricing_plans 
             WHERE code = %s AND tenant_id = %d AND status = 'ACTIVE'",
            $code, $tenant_id
        ));
        
        if ($plan) {
            return self::get_plan($plan->id, $tenant_id);
        }
        
        return null;
    }
    
    /**
     * Get all active pricing plans
     */
    public static function get_active_plans($tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_pricing_plans 
             WHERE tenant_id = %d AND status = 'ACTIVE'
             ORDER BY name ASC",
            $tenant_id
        ));
    }
    
    // =========================================================================
    // PRICE COMPUTATION (CORE ENGINE)
    // =========================================================================
    
    /**
     * Compute price for a given SKU composition
     * 
     * @param int $plan_id Pricing plan ID
     * @param array $sku_composition Array of ['sku_id' => qty, ...] or [['sku_id' => x, 'qty' => y], ...]
     * @return array ['computed_price' => x, 'rules_applied' => [...], 'valid' => bool, 'errors' => [...]]
     */
    public static function compute_price($plan_id, $sku_composition, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $plan = self::get_plan($plan_id, $tenant_id);
        if (!$plan) {
            return [
                'valid' => false,
                'errors' => ['Plan not found'],
                'computed_price' => 0,
            ];
        }
        
        // Normalize SKU composition
        $normalized = self::normalize_composition($sku_composition);
        
        // Validate composition
        $validation = self::validate_composition($plan, $normalized, $tenant_id);
        if (!$validation['valid']) {
            return [
                'valid' => false,
                'errors' => $validation['errors'],
                'computed_price' => 0,
            ];
        }
        
        // Start with base price
        $computed_price = (float)$plan->base_price;
        $rules_applied = [];
        
        // Build composition context for rule evaluation
        $context = self::build_rule_context($plan, $normalized, $tenant_id);
        
        // Evaluate rules in priority order
        foreach ($plan->rules as $rule) {
            $matches = self::evaluate_rule($rule, $context);
            
            if ($matches) {
                $price_before = $computed_price;
                $computed_price = self::apply_price_action($computed_price, $rule->price_action, $rule->price_value, $plan->base_price);
                
                $rules_applied[] = [
                    'rule_id' => $rule->id,
                    'rule_name' => $rule->rule_name,
                    'condition' => "{$rule->condition_type} {$rule->condition_operator} {$rule->condition_value}",
                    'action' => "{$rule->price_action}: {$rule->price_value}",
                    'price_before' => $price_before,
                    'price_after' => $computed_price,
                ];
            }
        }
        
        return [
            'valid' => true,
            'computed_price' => round($computed_price, 2),
            'base_price' => $plan->base_price,
            'rules_applied' => $rules_applied,
            'sku_composition' => $normalized,
            'context' => $context,
            'plan' => [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'shipping_fee' => $plan->shipping_fee,
                'da_fee' => $plan->da_fee,
                'telesales_commission' => $plan->telesales_commission,
            ],
        ];
    }
    
    /**
     * Normalize SKU composition to standard format
     */
    private static function normalize_composition($composition) {
        $normalized = [];
        
        foreach ($composition as $key => $value) {
            if (is_array($value)) {
                // Already in ['sku_id' => x, 'qty' => y] format
                $sku_id = $value['sku_id'];
                $qty = $value['qty'] ?? 1;
            } else {
                // In [sku_id => qty] format
                $sku_id = $key;
                $qty = $value;
            }
            
            if (isset($normalized[$sku_id])) {
                $normalized[$sku_id] += $qty;
            } else {
                $normalized[$sku_id] = $qty;
            }
        }
        
        return $normalized;
    }
    
    /**
     * Validate SKU composition against plan
     */
    private static function validate_composition($plan, $normalized, $tenant_id) {
        $errors = [];
        $eligible_sku_ids = array_column($plan->eligible_skus, 'sku_id');
        $premium_sku_ids = array_column(
            array_filter($plan->eligible_skus, function($s) { return $s->is_premium; }),
            'sku_id'
        );
        
        // Check total quantity
        $total_qty = array_sum($normalized);
        if ($total_qty !== (int)$plan->required_qty) {
            $errors[] = "Quantity mismatch: plan requires {$plan->required_qty} items, got {$total_qty}";
        }
        
        // Check each SKU is eligible
        foreach ($normalized as $sku_id => $qty) {
            if (!in_array($sku_id, $eligible_sku_ids)) {
                $sku = SF_Inventory_Core::get_sku($sku_id, $tenant_id);
                $sku_name = $sku ? $sku->name : "SKU #{$sku_id}";
                $errors[] = "{$sku_name} is not eligible for this plan";
            }
            
            // Check max qty per SKU if set
            foreach ($plan->eligible_skus as $eligible) {
                if ($eligible->sku_id == $sku_id && $eligible->max_qty_per_order !== null) {
                    if ($qty > $eligible->max_qty_per_order) {
                        $errors[] = "Maximum {$eligible->max_qty_per_order} of {$eligible->sku_name} allowed per order";
                    }
                }
            }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }
    
    /**
     * Build context for rule evaluation
     */
    private static function build_rule_context($plan, $normalized, $tenant_id) {
        $context = [
            'total_qty' => array_sum($normalized),
            'unique_skus' => count($normalized),
            'premium_qty' => 0,
            'regular_qty' => 0,
            'by_sku' => [],
            'total_value' => 0,
        ];
        
        $premium_sku_ids = [];
        foreach ($plan->eligible_skus as $eligible) {
            if ($eligible->is_premium) {
                $premium_sku_ids[] = $eligible->sku_id;
            }
        }
        
        foreach ($normalized as $sku_id => $qty) {
            $context['by_sku'][$sku_id] = $qty;
            
            if (in_array($sku_id, $premium_sku_ids)) {
                $context['premium_qty'] += $qty;
            } else {
                $context['regular_qty'] += $qty;
            }
            
            // Get SKU price for value calculation
            $sku = SF_Inventory_Core::get_sku($sku_id, $tenant_id);
            if ($sku) {
                $context['total_value'] += $sku->selling_price * $qty;
            }
        }
        
        return $context;
    }
    
    /**
     * Evaluate a single rule against context
     */
    private static function evaluate_rule($rule, $context) {
        $actual_value = 0;
        
        switch ($rule->condition_type) {
            case 'SKU_COUNT':
                $actual_value = $context['total_qty'];
                break;
                
            case 'PREMIUM_COUNT':
                $actual_value = $context['premium_qty'];
                break;
                
            case 'SPECIFIC_SKU_COUNT':
                $actual_value = $context['by_sku'][$rule->condition_sku_id] ?? 0;
                break;
                
            case 'TOTAL_VALUE':
                $actual_value = $context['total_value'];
                break;
                
            case 'CUSTOM':
                // For custom rules, condition_value contains a JSON expression
                // This is a placeholder for future complex rule logic
                return false;
        }
        
        // Evaluate condition
        $target_value = $rule->condition_value;
        
        // Handle BETWEEN operator (format: "min,max")
        if ($rule->condition_operator === 'BETWEEN') {
            $parts = explode(',', $target_value);
            $min = (float)trim($parts[0]);
            $max = (float)trim($parts[1]);
            return $actual_value >= $min && $actual_value <= $max;
        }
        
        $target_value = (float)$target_value;
        
        switch ($rule->condition_operator) {
            case 'EQUALS':
                return $actual_value == $target_value;
            case 'GREATER_THAN':
                return $actual_value > $target_value;
            case 'LESS_THAN':
                return $actual_value < $target_value;
            case 'GREATER_EQUAL':
                return $actual_value >= $target_value;
            case 'LESS_EQUAL':
                return $actual_value <= $target_value;
        }
        
        return false;
    }
    
    /**
     * Apply price action to current price
     */
    private static function apply_price_action($current_price, $action, $value, $base_price) {
        switch ($action) {
            case 'SET_PRICE':
                return (float)$value;
                
            case 'ADD_AMOUNT':
                return $current_price + (float)$value;
                
            case 'SUBTRACT_AMOUNT':
                return max(0, $current_price - (float)$value);
                
            case 'MULTIPLY':
                return $current_price * (float)$value;
                
            case 'PERCENT_DISCOUNT':
                return $current_price * (1 - ((float)$value / 100));
        }
        
        return $current_price;
    }
    
    // =========================================================================
    // ORDER PRICING WORKFLOW
    // =========================================================================
    
    /**
     * Lock price for an order
     * Creates an immutable record of the pricing decision
     */
    public static function lock_order_price($order_id, $plan_id, $sku_composition, $final_price = null, $override_reason = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Compute price
        $result = self::compute_price($plan_id, $sku_composition, $tenant_id);
        
        if (!$result['valid']) {
            return new WP_Error(self::ERR_INVALID_COMPOSITION, implode('; ', $result['errors']));
        }
        
        $computed_price = $result['computed_price'];
        $is_override = false;
        
        // Handle manual override
        if ($final_price !== null && $final_price != $computed_price) {
            $plan = self::get_plan($plan_id, $tenant_id);
            
            if (!$plan->allow_manual_override) {
                return new WP_Error(self::ERR_OVERRIDE_NOT_ALLOWED, 'Manual price override not allowed for this plan');
            }
            
            if ($plan->require_approval_for_override && empty($override_reason)) {
                return new WP_Error(self::ERR_APPROVAL_REQUIRED, 'Override reason required');
            }
            
            $is_override = true;
        } else {
            $final_price = $computed_price;
        }
        
        // Get order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
            $order_id, $tenant_id
        ));
        
        if (!$order) {
            return new WP_Error('ORDER_NOT_FOUND', __('Order not found', 'systemforce-erp'));
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Create fulfillment audit record
            $wpdb->insert($wpdb->prefix . 'sf_order_fulfillment_audit', [
                'tenant_id' => $tenant_id,
                'order_id' => $order_id,
                'order_number' => $order->order_number,
                'pricing_plan_id' => $plan_id,
                'computed_price' => $computed_price,
                'final_price' => $final_price,
                'price_locked' => 1,
                'price_override' => $is_override ? 1 : 0,
                'override_reason' => $override_reason,
                'override_by' => $is_override ? get_current_user_id() : null,
                'sku_composition' => json_encode($result['sku_composition']),
                'rules_applied' => json_encode($result['rules_applied']),
                'created_at' => current_time('mysql'),
            ]);
            
            // Update order with pricing
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'pricing_plan_id' => $plan_id,
                    'total_amount' => $final_price,
                    'shipping_fee' => $result['plan']['shipping_fee'],
                    'da_fee' => $result['plan']['da_fee'],
                    'telesales_commission' => $result['plan']['telesales_commission'],
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $order_id]
            );
            
            // Finalize SKU lines
            $sku_lines = [];
            foreach ($result['sku_composition'] as $sku_id => $qty) {
                $sku_lines[] = [
                    'sku_id' => $sku_id,
                    'qty' => $qty,
                    'source_type' => 'DEFAULT_BUNDLE', // or SUBSTITUTION based on context
                ];
            }
            
            $finalize_result = SF_Inventory_Core::finalize_order_skus($order_id, $sku_lines, $plan_id, 'DEFAULT_BUNDLE', $tenant_id);
            
            if (is_wp_error($finalize_result)) {
                throw new Exception($finalize_result->get_error_message());
            }
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('order_price_locked', [
                'order_id' => $order_id,
                'order_number' => $order->order_number,
                'plan_id' => $plan_id,
                'computed_price' => $computed_price,
                'final_price' => $final_price,
                'is_override' => $is_override,
                'rules_applied' => $result['rules_applied'],
            ], null, $tenant_id);
            
            return [
                'success' => true,
                'computed_price' => $computed_price,
                'final_price' => $final_price,
                'is_override' => $is_override,
                'rules_applied' => $result['rules_applied'],
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('PRICE_LOCK_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Create Self-Love bundle example (as described by user)
     * 3 items = ₦32,750
     * 3 pomades = ₦42,750
     */
    public static function create_self_love_example($shampoo_id, $conditioner_id, $pomade_id, $tenant_id = null) {
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Plan data
        $plan_data = [
            'code' => 'SELF_LOVE_3',
            'name' => 'Self-Love Bundle (3 Items)',
            'description' => 'Choose any 3 items from shampoo, conditioner, and pomade',
            'required_qty' => 3,
            'base_price' => 32750,
            'compare_price' => 45000, // Original price
            'shipping_fee' => 2500,
            'da_fee' => 1500,
            'telesales_commission' => 1000,
            'allow_substitution' => 1,
            'allow_manual_override' => 0,
        ];
        
        // Eligible SKUs (pomade is premium)
        $eligible_skus = [
            ['sku_id' => $shampoo_id, 'is_premium' => 0],
            ['sku_id' => $conditioner_id, 'is_premium' => 0],
            ['sku_id' => $pomade_id, 'is_premium' => 1], // Pomade is premium!
        ];
        
        // Pricing rules
        $rules = [
            [
                'name' => '3 Pomades Exception',
                'priority' => 1, // Higher priority = evaluated first
                'condition_type' => 'PREMIUM_COUNT',
                'condition_operator' => 'EQUALS',
                'condition_value' => '3',
                'price_action' => 'SET_PRICE',
                'price_value' => 42750, // ₦42,750 for 3 pomades
            ],
            // Base rule is implicit - if no exception matches, use base_price
        ];
        
        return self::create_plan($plan_data, $eligible_skus, $rules, $tenant_id);
    }
}
