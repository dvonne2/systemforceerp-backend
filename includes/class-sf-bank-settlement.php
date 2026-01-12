<?php
/**
 * SystemForce ERP - Bank Matching & COD Settlement Engine
 * 
 * CRITICAL: This is the ONLY path to final inventory deduction.
 * 
 * Hard Rules:
 * - No deduction without bank confirmation
 * - Amount must match expected (or be handled as variance)
 * - Underpayment blocks deduction
 * - Every deduction tied to bank_txn_id + order_number + SKU IDs
 * 
 * @package SystemForce_ERP
 * @version 5.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Bank_Settlement {
    
    const ERR_BANK_TXN_NOT_FOUND = 'BANK_TXN_NOT_FOUND';
    const ERR_MATCH_NOT_FOUND = 'MATCH_NOT_FOUND';
    const ERR_ALREADY_MATCHED = 'ALREADY_MATCHED';
    const ERR_AMOUNT_MISMATCH = 'AMOUNT_MISMATCH';
    const ERR_ORDER_NOT_DELIVERED = 'ORDER_NOT_DELIVERED';
    const ERR_ALREADY_CONFIRMED = 'ALREADY_CONFIRMED';
    const ERR_INSUFFICIENT_PENDING = 'INSUFFICIENT_PENDING';
    
    // =========================================================================
    // BANK TRANSACTION MANAGEMENT
    // =========================================================================
    
    /**
     * Import bank transaction (manual or from CSV)
     */
    public static function import_transaction($data, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Check for duplicate
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_transactions 
             WHERE tenant_id = %d AND transaction_ref = %s",
            $tenant_id, $data['transaction_ref']
        ));
        
        if ($existing) {
            return new WP_Error(self::ERR_ALREADY_MATCHED, 'Transaction already exists: ' . $data['transaction_ref']);
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_bank_transactions', [
            'tenant_id' => $tenant_id,
            'transaction_ref' => $data['transaction_ref'],
            'bank_account_id' => $data['bank_account_id'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'account_number' => $data['account_number'] ?? null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'NGN',
            'transaction_date' => $data['transaction_date'],
            'value_date' => $data['value_date'] ?? null,
            'narration' => $data['narration'] ?? null,
            'payer_name' => $data['payer_name'] ?? null,
            'payer_account' => $data['payer_account'] ?? null,
            'source' => $data['source'] ?? 'MANUAL_IMPORT',
            'raw_data' => isset($data['raw_data']) ? json_encode($data['raw_data']) : null,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $txn_id = $wpdb->insert_id;
        
        SF_Audit::log('bank_transaction_imported', [
            'txn_id' => $txn_id,
            'transaction_ref' => $data['transaction_ref'],
            'amount' => $data['amount'],
            'source' => $data['source'] ?? 'MANUAL_IMPORT',
        ], null, $tenant_id);
        
        return $txn_id;
    }
    
    /**
     * Bulk import from CSV
     */
    public static function import_csv($file_path, $mapping, $tenant_id = null) {
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        if (!file_exists($file_path)) {
            return new WP_Error('FILE_NOT_FOUND', __('CSV file not found', 'systemforce-erp'));
        }
        
        $handle = fopen($file_path, 'r');
        $header = fgetcsv($handle);
        
        $imported = 0;
        $errors = [];
        $row_num = 1;
        
        while (($row = fgetcsv($handle)) !== false) {
            $row_num++;
            $data = array_combine($header, $row);
            
            try {
                $txn_data = [
                    'transaction_ref' => $data[$mapping['transaction_ref']] ?? 'TXN-' . uniqid(),
                    'amount' => (float)str_replace([',', '₦', 'NGN'], '', $data[$mapping['amount']] ?? 0),
                    'transaction_date' => $data[$mapping['date']] ?? date('Y-m-d'),
                    'narration' => $data[$mapping['narration']] ?? '',
                    'payer_name' => $data[$mapping['payer_name']] ?? null,
                    'source' => 'CSV_IMPORT',
                    'raw_data' => $data,
                ];
                
                $result = self::import_transaction($txn_data, $tenant_id);
                
                if (!is_wp_error($result)) {
                    $imported++;
                } else {
                    $errors[] = "Row {$row_num}: " . $result->get_error_message();
                }
            } catch (Exception $e) {
                $errors[] = "Row {$row_num}: " . $e->getMessage();
            }
        }
        
        fclose($handle);
        
        return [
            'imported' => $imported,
            'errors' => $errors,
            'total_rows' => $row_num - 1,
        ];
    }
    
    /**
     * Get unmatched bank transactions
     */
    public static function get_unmatched_transactions($filters = [], $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $sql = "SELECT * FROM {$wpdb->prefix}sf_bank_transactions 
                WHERE tenant_id = %d AND is_matched = 0";
        $params = [$tenant_id];
        
        if (!empty($filters['from_date'])) {
            $sql .= " AND transaction_date >= %s";
            $params[] = $filters['from_date'];
        }
        
        if (!empty($filters['to_date'])) {
            $sql .= " AND transaction_date <= %s";
            $params[] = $filters['to_date'];
        }
        
        if (!empty($filters['min_amount'])) {
            $sql .= " AND amount >= %f";
            $params[] = $filters['min_amount'];
        }
        
        if (!empty($filters['max_amount'])) {
            $sql .= " AND amount <= %f";
            $params[] = $filters['max_amount'];
        }
        
        $sql .= " ORDER BY transaction_date DESC, amount DESC";
        
        if (!empty($filters['limit'])) {
            $sql .= " LIMIT %d";
            $params[] = $filters['limit'];
        }
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    // =========================================================================
    // ORDER MATCHING
    // =========================================================================
    
    /**
     * Find orders that might match a bank transaction
     */
    public static function suggest_matches($bank_txn_id, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $txn = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_transactions WHERE id = %d AND tenant_id = %d",
            $bank_txn_id, $tenant_id
        ));
        
        if (!$txn) {
            return new WP_Error(self::ERR_BANK_TXN_NOT_FOUND, 'Bank transaction not found');
        }
        
        $suggestions = [];
        
        // 1. Exact amount match on single order
        $exact_matches = $wpdb->get_results($wpdb->prepare(
            "SELECT cr.*, o.order_number, o.customer_name, o.customer_phone, da.name as da_name
             FROM {$wpdb->prefix}sf_cod_receivables cr
             JOIN {$wpdb->prefix}sf_orders o ON cr.order_id = o.id
             LEFT JOIN {$wpdb->prefix}sf_delivery_agents da ON cr.da_id = da.id
             WHERE cr.tenant_id = %d 
             AND cr.status IN ('EXPECTED', 'PARTIAL')
             AND cr.expected_amount = %f
             ORDER BY cr.delivered_at ASC
             LIMIT 10",
            $tenant_id, $txn->amount
        ));
        
        foreach ($exact_matches as $match) {
            $suggestions[] = [
                'match_type' => 'EXACT_SINGLE',
                'confidence' => 100,
                'orders' => [$match],
                'total_expected' => $match->expected_amount,
                'variance' => 0,
            ];
        }
        
        // 2. Try to find bulk matches (sum of multiple orders)
        $pending_orders = $wpdb->get_results($wpdb->prepare(
            "SELECT cr.*, o.order_number, o.customer_name, da.name as da_name
             FROM {$wpdb->prefix}sf_cod_receivables cr
             JOIN {$wpdb->prefix}sf_orders o ON cr.order_id = o.id
             LEFT JOIN {$wpdb->prefix}sf_delivery_agents da ON cr.da_id = da.id
             WHERE cr.tenant_id = %d 
             AND cr.status IN ('EXPECTED', 'PARTIAL')
             ORDER BY cr.da_id, cr.delivered_at ASC
             LIMIT 50",
            $tenant_id
        ));
        
        // Group by DA for bulk matching
        $by_da = [];
        foreach ($pending_orders as $order) {
            $by_da[$order->da_id][] = $order;
        }
        
        // Try to find combinations that sum to the bank amount
        foreach ($by_da as $da_id => $orders) {
            $combination = self::find_matching_combination($orders, $txn->amount);
            if ($combination) {
                $suggestions[] = [
                    'match_type' => 'BULK_DA',
                    'confidence' => $combination['confidence'],
                    'orders' => $combination['orders'],
                    'total_expected' => $combination['total'],
                    'variance' => $txn->amount - $combination['total'],
                    'da_id' => $da_id,
                ];
            }
        }
        
        // 3. Check narration for order numbers
        if (!empty($txn->narration)) {
            $order_refs = self::extract_order_refs($txn->narration, $tenant_id);
            if (!empty($order_refs)) {
                $order_ids = array_map(function($o) { return $o->id; }, $order_refs);
                $receivables = $wpdb->get_results($wpdb->prepare(
                    "SELECT cr.*, o.order_number, o.customer_name
                     FROM {$wpdb->prefix}sf_cod_receivables cr
                     JOIN {$wpdb->prefix}sf_orders o ON cr.order_id = o.id
                     WHERE cr.tenant_id = %d 
                     AND cr.order_id IN (" . implode(',', array_fill(0, count($order_ids), '%d')) . ")
                     AND cr.status IN ('EXPECTED', 'PARTIAL')",
                    array_merge([$tenant_id], $order_ids)
                ));
                
                if (!empty($receivables)) {
                    $total = array_sum(array_column($receivables, 'expected_amount'));
                    $suggestions[] = [
                        'match_type' => 'NARRATION_MATCH',
                        'confidence' => 90,
                        'orders' => $receivables,
                        'total_expected' => $total,
                        'variance' => $txn->amount - $total,
                        'extracted_refs' => array_column($order_refs, 'order_number'),
                    ];
                }
            }
        }
        
        // Sort by confidence
        usort($suggestions, function($a, $b) {
            return $b['confidence'] - $a['confidence'];
        });
        
        return [
            'bank_transaction' => $txn,
            'suggestions' => $suggestions,
        ];
    }
    
    /**
     * Find combination of orders that sum to target amount
     */
    private static function find_matching_combination($orders, $target_amount, $tolerance = 0) {
        // Simple greedy approach - try to find exact match first
        $n = count($orders);
        
        // Try single orders first
        foreach ($orders as $order) {
            if (abs($order->expected_amount - $target_amount) <= $tolerance) {
                return [
                    'orders' => [$order],
                    'total' => $order->expected_amount,
                    'confidence' => 100,
                ];
            }
        }
        
        // Try pairs
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $sum = $orders[$i]->expected_amount + $orders[$j]->expected_amount;
                if (abs($sum - $target_amount) <= $tolerance) {
                    return [
                        'orders' => [$orders[$i], $orders[$j]],
                        'total' => $sum,
                        'confidence' => 95,
                    ];
                }
            }
        }
        
        // Try triplets
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                for ($k = $j + 1; $k < $n; $k++) {
                    $sum = $orders[$i]->expected_amount + $orders[$j]->expected_amount + $orders[$k]->expected_amount;
                    if (abs($sum - $target_amount) <= $tolerance) {
                        return [
                            'orders' => [$orders[$i], $orders[$j], $orders[$k]],
                            'total' => $sum,
                            'confidence' => 90,
                        ];
                    }
                }
            }
        }
        
        // For larger combinations, use subset sum with dynamic programming
        // (simplified version - in production, use more sophisticated algorithm)
        $best_match = null;
        $best_diff = PHP_INT_MAX;
        
        // Try all subsets up to 5 orders
        $max_subset = min($n, 5);
        for ($size = 4; $size <= $max_subset; $size++) {
            $combos = self::combinations($orders, $size);
            foreach ($combos as $combo) {
                $sum = array_sum(array_column($combo, 'expected_amount'));
                $diff = abs($sum - $target_amount);
                if ($diff <= $tolerance && $diff < $best_diff) {
                    $best_diff = $diff;
                    $best_match = [
                        'orders' => $combo,
                        'total' => $sum,
                        'confidence' => 85,
                    ];
                }
            }
        }
        
        return $best_match;
    }
    
    /**
     * Generate combinations of array
     */
    private static function combinations($arr, $size) {
        $result = [];
        $n = count($arr);
        
        $indices = range(0, $size - 1);
        while (true) {
            $combo = [];
            foreach ($indices as $i) {
                $combo[] = $arr[$i];
            }
            $result[] = $combo;
            
            $i = $size - 1;
            while ($i >= 0 && $indices[$i] == $n - $size + $i) {
                $i--;
            }
            
            if ($i < 0) break;
            
            $indices[$i]++;
            for ($j = $i + 1; $j < $size; $j++) {
                $indices[$j] = $indices[$j - 1] + 1;
            }
        }
        
        return $result;
    }
    
    /**
     * Extract order numbers from narration
     */
    private static function extract_order_refs($narration, $tenant_id) {
        global $wpdb;
        
        // Match patterns like HIL-2026-0001, BWC-2025-1234, etc.
        preg_match_all('/[A-Z]{2,5}-\d{4}-\d{4,}/', $narration, $matches);
        
        if (empty($matches[0])) {
            return [];
        }
        
        $order_numbers = array_unique($matches[0]);
        $placeholders = implode(',', array_fill(0, count($order_numbers), '%s'));
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d AND order_number IN ($placeholders)",
            array_merge([$tenant_id], $order_numbers)
        ));
    }
    
    // =========================================================================
    // MATCH PROPOSAL & CONFIRMATION
    // =========================================================================
    
    /**
     * Generate match reference
     */
    private static function generate_match_ref($tenant_id) {
        return 'MTH-' . $tenant_id . '-' . date('ymdHis') . '-' . strtoupper(substr(md5(uniqid()), 0, 4));
    }
    
    /**
     * Propose a match between bank transaction and order(s)
     */
    public static function propose_match($bank_txn_id, $order_ids, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        // Validate bank transaction
        $txn = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_transactions WHERE id = %d AND tenant_id = %d",
            $bank_txn_id, $tenant_id
        ));
        
        if (!$txn) {
            return new WP_Error(self::ERR_BANK_TXN_NOT_FOUND, 'Bank transaction not found');
        }
        
        if ($txn->is_matched) {
            return new WP_Error(self::ERR_ALREADY_MATCHED, 'Bank transaction already matched');
        }
        
        // Validate orders and calculate expected amount
        $expected_total = 0;
        $orders_data = [];
        
        foreach ($order_ids as $order_id) {
            $receivable = $wpdb->get_row($wpdb->prepare(
                "SELECT cr.*, o.order_number, o.status as order_status
                 FROM {$wpdb->prefix}sf_cod_receivables cr
                 JOIN {$wpdb->prefix}sf_orders o ON cr.order_id = o.id
                 WHERE cr.tenant_id = %d AND cr.order_id = %d",
                $tenant_id, $order_id
            ));
            
            if (!$receivable) {
                return new WP_Error('ORDER_NOT_FOUND', "Order #{$order_id} not found in receivables");
            }
            
            if ($receivable->order_status !== 'delivered') {
                return new WP_Error(self::ERR_ORDER_NOT_DELIVERED, "Order {$receivable->order_number} not delivered yet");
            }
            
            if ($receivable->status === 'SETTLED') {
                return new WP_Error(self::ERR_ALREADY_CONFIRMED, "Order {$receivable->order_number} already settled");
            }
            
            $expected_total += $receivable->expected_amount;
            $orders_data[] = $receivable;
        }
        
        // Calculate variance
        $variance = $txn->amount - $expected_total;
        $match_type = count($order_ids) === 1 ? 'SINGLE_ORDER' : 'BULK_REMITTANCE';
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Create match record
            $match_ref = self::generate_match_ref($tenant_id);
            
            $wpdb->insert($wpdb->prefix . 'sf_bank_matches', [
                'tenant_id' => $tenant_id,
                'match_ref' => $match_ref,
                'bank_txn_id' => $bank_txn_id,
                'match_type' => $match_type,
                'expected_amount' => $expected_total,
                'matched_amount' => $txn->amount,
                'variance_amount' => $variance,
                'status' => 'PROPOSED',
                'proposed_by' => get_current_user_id(),
                'proposed_at' => current_time('mysql'),
                'created_at' => current_time('mysql'),
            ]);
            
            $match_id = $wpdb->insert_id;
            
            // Link orders to match
            foreach ($orders_data as $order) {
                $wpdb->insert($wpdb->prefix . 'sf_bank_match_orders', [
                    'tenant_id' => $tenant_id,
                    'bank_match_id' => $match_id,
                    'order_id' => $order->order_id,
                    'order_number' => $order->order_number,
                    'expected_amount' => $order->expected_amount,
                    'created_at' => current_time('mysql'),
                ]);
            }
            
            $wpdb->query('COMMIT');
            
            SF_Audit::log('bank_match_proposed', [
                'match_id' => $match_id,
                'match_ref' => $match_ref,
                'bank_txn_id' => $bank_txn_id,
                'order_count' => count($order_ids),
                'expected_total' => $expected_total,
                'bank_amount' => $txn->amount,
                'variance' => $variance,
            ], null, $tenant_id);
            
            return [
                'match_id' => $match_id,
                'match_ref' => $match_ref,
                'status' => 'PROPOSED',
                'expected_amount' => $expected_total,
                'matched_amount' => $txn->amount,
                'variance' => $variance,
                'requires_confirmation' => true,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('MATCH_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Confirm a proposed match - THIS TRIGGERS INVENTORY DEDUCTION
     * 
     * ACCEPTANCE TEST: Pay ₦25k for ₦32k order → inventory must NOT be deducted
     */
    public static function confirm_match($match_id, $force_variance = false, $variance_reason = null, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $match = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_matches WHERE id = %d AND tenant_id = %d",
            $match_id, $tenant_id
        ));
        
        if (!$match) {
            return new WP_Error(self::ERR_MATCH_NOT_FOUND, 'Match not found');
        }
        
        if ($match->status !== 'PROPOSED') {
            return new WP_Error(self::ERR_ALREADY_CONFIRMED, "Match already in status: {$match->status}");
        }
        
        // CRITICAL: Check for underpayment
        if ($match->variance_amount < 0 && !$force_variance) {
            return new WP_Error(
                self::ERR_AMOUNT_MISMATCH,
                sprintf(
                    'UNDERPAYMENT BLOCKED: Expected ₦%s, Received ₦%s (Short by ₦%s). Cannot confirm match.',
                    number_format($match->expected_amount, 2),
                    number_format($match->matched_amount, 2),
                    number_format(abs($match->variance_amount), 2)
                )
            );
        }
        
        // If there's a variance and force_variance is true, require reason
        if ($match->variance_amount != 0 && $force_variance && empty($variance_reason)) {
            return new WP_Error('VARIANCE_REASON_REQUIRED', __('Variance reason required when forcing variance acceptance', 'systemforce-erp'));
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Get matched orders
            $matched_orders = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_bank_match_orders WHERE bank_match_id = %d AND tenant_id = %d",
                $match_id, $tenant_id
            ));
            
            // DEDUCT INVENTORY FOR EACH ORDER
            $all_sku_lines = [];
            foreach ($matched_orders as $mo) {
                // Get order's finalized SKU lines
                $sku_lines = SF_Inventory_Core::get_order_skus($mo->order_id, $tenant_id);
                
                if (empty($sku_lines)) {
                    throw new Exception("No SKU lines found for order {$mo->order_number}");
                }
                
                foreach ($sku_lines as $line) {
                    $all_sku_lines[] = [
                        'sku_id' => $line->sku_id,
                        'qty' => $line->qty,
                        'order_id' => $mo->order_id,
                        'order_number' => $mo->order_number,
                    ];
                }
            }
            
            // Perform final deduction
            $deduction_result = self::execute_final_deduction($match, $matched_orders, $all_sku_lines, $tenant_id);
            
            if (is_wp_error($deduction_result)) {
                throw new Exception($deduction_result->get_error_message());
            }
            
            // Update match status
            $wpdb->update(
                $wpdb->prefix . 'sf_bank_matches',
                [
                    'status' => 'CONFIRMED',
                    'confirmed_by' => get_current_user_id(),
                    'confirmed_at' => current_time('mysql'),
                    'variance_reason' => $variance_reason,
                    'inventory_deducted' => 1,
                    'deduction_movement_id' => $deduction_result['movement_id'],
                    'updated_at' => current_time('mysql'),
                ],
                ['id' => $match_id]
            );
            
            // Update bank transaction
            $wpdb->update(
                $wpdb->prefix . 'sf_bank_transactions',
                [
                    'is_matched' => 1,
                    'matched_at' => current_time('mysql'),
                ],
                ['id' => $match->bank_txn_id]
            );
            
            // Update COD receivables
            foreach ($matched_orders as $mo) {
                $wpdb->update(
                    $wpdb->prefix . 'sf_cod_receivables',
                    [
                        'status' => 'SETTLED',
                        'received_amount' => $mo->expected_amount,
                        'bank_match_id' => $match_id,
                        'settled_at' => current_time('mysql'),
                        'updated_at' => current_time('mysql'),
                    ],
                    ['order_id' => $mo->order_id, 'tenant_id' => $tenant_id]
                );
                
                // Update order
                $wpdb->update(
                    $wpdb->prefix . 'sf_orders',
                    [
                        'payment_status' => 'paid',
                        'inventory_state' => 'DEDUCTED',
                        'inventory_deducted_at' => current_time('mysql'),
                        'bank_match_id' => $match_id,
                        'updated_at' => current_time('mysql'),
                    ],
                    ['id' => $mo->order_id]
                );
            }
            
            $wpdb->query('COMMIT');
            
            // PHASE 3: Trigger cash-linked replenishment
            // Payment received = cash exposure reduced = potential auto-replenishment
            if (class_exists('SF_Replenishment_Engine')) {
                // Get unique DAs from matched orders
                $da_ids = [];
                foreach ($matched_orders as $mo) {
                    if (!empty($mo->da_id)) {
                        $da_ids[$mo->da_id] = true;
                    }
                }
                
                foreach (array_keys($da_ids) as $da_id) {
                    // Trigger bank-confirmed auto-replenishment
                    SF_Replenishment_Engine::process_bank_confirmed_trigger(
                        $da_id,
                        $match->matched_amount,
                        $tenant_id
                    );
                }
            }
            
            // PHASE 3: Trigger revenue recognition and COGS booking
            // Payment confirmed = revenue can be recognized per ASC 606
            self::book_revenue_and_cogs($matched_orders, $all_sku_lines, $match, $tenant_id);
            
            // PHASE 3: Trigger Profit First allocation
            // Bank confirmed = cash received = allocate per Profit First rules
            $pf_result = self::trigger_profit_first_allocation($match, $tenant_id);
            
            SF_Audit::log('bank_match_confirmed', [
                'match_id' => $match_id,
                'match_ref' => $match->match_ref,
                'orders_count' => count($matched_orders),
                'total_deducted' => $match->expected_amount,
                'movement_id' => $deduction_result['movement_id'],
                'variance' => $match->variance_amount,
                'variance_forced' => $force_variance,
                'profit_first_batch' => $pf_result['batch_id'] ?? null,
            ], null, $tenant_id);
            
            return [
                'success' => true,
                'match_id' => $match_id,
                'status' => 'CONFIRMED',
                'orders_settled' => count($matched_orders),
                'inventory_deducted' => true,
                'movement_id' => $deduction_result['movement_id'],
                'profit_first_allocation' => $pf_result,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('CONFIRM_FAILED', $e->getMessage());
        }
    }
    
    /**
     * Execute final inventory deduction (POINT OF NO RETURN)
     * This is called ONLY when bank match is confirmed
     */
    private static function execute_final_deduction($match, $matched_orders, $sku_lines, $tenant_id) {
        global $wpdb;
        
        // Get bank transaction for reference
        $bank_txn = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_transactions WHERE id = %d",
            $match->bank_txn_id
        ));
        
        // Group SKU lines by DA warehouse (orders might be from different DAs in bulk)
        $by_warehouse = [];
        foreach ($sku_lines as $line) {
            $order = $wpdb->get_row($wpdb->prepare(
                "SELECT da_id FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d",
                $line['order_id'], $tenant_id
            ));
            
            $warehouse = SF_Inventory_Core::get_da_warehouse($order->da_id, $tenant_id);
            if (!$warehouse) {
                return new WP_Error('WAREHOUSE_NOT_FOUND', "DA warehouse not found for order {$line['order_number']}");
            }
            
            $key = $warehouse->id;
            if (!isset($by_warehouse[$key])) {
                $by_warehouse[$key] = [
                    'warehouse' => $warehouse,
                    'lines' => [],
                ];
            }
            $by_warehouse[$key]['lines'][] = $line;
        }
        
        // Create deduction movements for each warehouse
        $movement_ids = [];
        
        foreach ($by_warehouse as $wh_data) {
            $warehouse = $wh_data['warehouse'];
            $lines = $wh_data['lines'];
            
            // Verify stock in DELIVERED_PENDING_REMITTANCE state
            foreach ($lines as $line) {
                $pending_qty = SF_Inventory_Core::get_balance(
                    $warehouse->id,
                    $line['sku_id'],
                    SF_Inventory_Schema::STATE_DELIVERED_PENDING,
                    $tenant_id
                );
                
                if ($pending_qty < $line['qty']) {
                    $sku = SF_Inventory_Core::get_sku($line['sku_id'], $tenant_id);
                    return new WP_Error(
                        self::ERR_INSUFFICIENT_PENDING,
                        "Insufficient pending stock for SKU {$sku->code}: need {$line['qty']}, have {$pending_qty}"
                    );
                }
            }
            
            // Create deduction movement
            $movement_ref = 'DED-' . $tenant_id . '-' . date('ymdHis') . '-' . strtoupper(substr(md5(uniqid()), 0, 4));
            
            $wpdb->insert($wpdb->prefix . 'sf_inventory_movements', [
                'tenant_id' => $tenant_id,
                'movement_ref' => $movement_ref,
                'movement_type' => SF_Inventory_Schema::MOVEMENT_BANK_DEDUCTION,
                'from_warehouse_id' => $warehouse->id,
                'from_state' => SF_Inventory_Schema::STATE_DELIVERED_PENDING,
                'reference_type' => 'BANK_TXN',
                'reference_id' => $bank_txn->transaction_ref,
                'notes' => "Bank confirmed deduction. Match: {$match->match_ref}. Orders: " . implode(', ', array_column($lines, 'order_number')),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            $movement_id = $wpdb->insert_id;
            $movement_ids[] = $movement_id;
            
            // Insert movement lines and update balances
            foreach ($lines as $line) {
                $sku = SF_Inventory_Core::get_sku($line['sku_id'], $tenant_id);
                
                $wpdb->insert($wpdb->prefix . 'sf_inventory_movement_lines', [
                    'tenant_id' => $tenant_id,
                    'movement_id' => $movement_id,
                    'sku_id' => $line['sku_id'],
                    'qty' => $line['qty'],
                    'unit_cost' => $sku->cost_price ?? null,
                    'meta' => json_encode([
                        'order_id' => $line['order_id'],
                        'order_number' => $line['order_number'],
                        'bank_txn_ref' => $bank_txn->transaction_ref,
                        'match_ref' => $match->match_ref,
                    ]),
                    'created_at' => current_time('mysql'),
                ]);
                
                // Deduct from DELIVERED_PENDING_REMITTANCE (FINAL DEDUCTION)
                $current = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}sf_inventory_balances 
                     WHERE tenant_id = %d AND warehouse_id = %d AND sku_id = %d AND state = %s",
                    $tenant_id, $warehouse->id, $line['sku_id'], SF_Inventory_Schema::STATE_DELIVERED_PENDING
                ));
                
                if ($current) {
                    $new_qty = max(0, $current->qty - $line['qty']);
                    $new_value = max(0, $current->value - (($sku->cost_price ?? 0) * $line['qty']));
                    
                    $wpdb->update(
                        $wpdb->prefix . 'sf_inventory_balances',
                        [
                            'qty' => $new_qty,
                            'value' => $new_value,
                            'last_movement_id' => $movement_id,
                            'last_movement_at' => current_time('mysql'),
                            'updated_at' => current_time('mysql'),
                        ],
                        ['id' => $current->id]
                    );
                }
                
                // Update order_sku_lines with deduction reference
                $wpdb->update(
                    $wpdb->prefix . 'sf_order_sku_lines',
                    [
                        'deducted_at' => current_time('mysql'),
                        'deducted_movement_id' => $movement_id,
                    ],
                    [
                        'tenant_id' => $tenant_id,
                        'order_id' => $line['order_id'],
                        'sku_id' => $line['sku_id'],
                    ]
                );
                
                // AUTO-TRIGGER: Book COGS at SKU line level
                // This is the true COGS booking point - when inventory is consumed
                if (class_exists('SF_COGS')) {
                    $unit_cost = $sku->cost_price ?? 0;
                    $line_cost = $unit_cost * $line['qty'];
                    
                    // Get selling price from order line for margin calculation
                    $order_line = $wpdb->get_row($wpdb->prepare(
                        "SELECT unit_price FROM {$wpdb->prefix}sf_order_sku_lines
                         WHERE tenant_id = %d AND order_id = %d AND sku_id = %d",
                        $tenant_id, $line['order_id'], $line['sku_id']
                    ));
                    $unit_price = $order_line->unit_price ?? 0;
                    $line_revenue = $unit_price * $line['qty'];
                    
                    SF_COGS::book_line_cogs([
                        'movement_id' => $movement_id,
                        'movement_line_id' => $wpdb->insert_id,
                        'order_id' => $line['order_id'],
                        'sku_id' => $line['sku_id'],
                        'sku_code' => $sku->code ?? null,
                        'sku_name' => $sku->name ?? null,
                        'qty' => $line['qty'],
                        'unit_cost' => $unit_cost,
                        'total_cost' => $line_cost,
                        'unit_price' => $unit_price,
                        'total_revenue' => $line_revenue,
                        'gross_margin' => $line_revenue - $line_cost,
                        'booking_trigger' => 'INVENTORY_DEDUCTION',
                        'reference_type' => 'BANK_SETTLEMENT',
                        'reference_id' => $match->id,
                    ], $tenant_id);
                }
            }
        }
        
        return [
            'success' => true,
            'movement_id' => $movement_ids[0], // Primary movement ID
            'all_movement_ids' => $movement_ids,
        ];
    }
    
    /**
     * Reject a proposed match
     */
    public static function reject_match($match_id, $reason, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $match = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_matches WHERE id = %d AND tenant_id = %d",
            $match_id, $tenant_id
        ));
        
        if (!$match) {
            return new WP_Error(self::ERR_MATCH_NOT_FOUND, 'Match not found');
        }
        
        if ($match->status !== 'PROPOSED') {
            return new WP_Error('INVALID_STATUS', "Cannot reject match in status: {$match->status}");
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_bank_matches',
            [
                'status' => 'REJECTED',
                'rejected_by' => get_current_user_id(),
                'rejected_at' => current_time('mysql'),
                'rejection_reason' => $reason,
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $match_id]
        );
        
        SF_Audit::log('bank_match_rejected', [
            'match_id' => $match_id,
            'match_ref' => $match->match_ref,
            'reason' => $reason,
        ], null, $tenant_id);
        
        return ['success' => true, 'status' => 'REJECTED'];
    }
    
    /**
     * ACCEPTANCE TEST: Reverse a bank match → system must refuse inventory deletion
     * Reversed matches do NOT reverse inventory deduction
     */
    public static function reverse_match($match_id, $reason, $tenant_id = null) {
        global $wpdb;
        $tenant_id = $tenant_id ?: SF_Database::get_current_tenant_id();
        
        $match = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_matches WHERE id = %d AND tenant_id = %d",
            $match_id, $tenant_id
        ));
        
        if (!$match) {
            return new WP_Error(self::ERR_MATCH_NOT_FOUND, 'Match not found');
        }
        
        if ($match->status !== 'CONFIRMED') {
            return new WP_Error('INVALID_STATUS', __('Can only reverse confirmed matches', 'systemforce-erp'));
        }
        
        // CRITICAL: We do NOT reverse inventory deduction
        // The deduction is permanent - only adjustment entries can be made
        
        $wpdb->update(
            $wpdb->prefix . 'sf_bank_matches',
            [
                'status' => 'REVERSED',
                'reversed_by' => get_current_user_id(),
                'reversed_at' => current_time('mysql'),
                'reversal_reason' => $reason,
                // inventory_deducted stays 1 - we don't undo it
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $match_id]
        );
        
        // Update bank transaction back to unmatched (can be rematched)
        $wpdb->update(
            $wpdb->prefix . 'sf_bank_transactions',
            [
                'is_matched' => 0,
                'matched_at' => null,
            ],
            ['id' => $match->bank_txn_id]
        );
        
        SF_Audit::log('bank_match_reversed', [
            'match_id' => $match_id,
            'match_ref' => $match->match_ref,
            'reason' => $reason,
            'inventory_deduction_PRESERVED' => true, // Explicitly note this
            'note' => 'Inventory deduction was NOT reversed - deductions are permanent',
        ], null, $tenant_id);
        
        return [
            'success' => true,
            'status' => 'REVERSED',
            'warning' => 'Match reversed but inventory deduction was NOT undone. Deductions are permanent. Create an adjustment if needed.',
        ];
    }
    
    // =========================================================================
    // REVENUE RECOGNITION & COGS BOOKING (Phase 3)
    // =========================================================================
    
    /**
     * Book revenue and COGS when bank payment is confirmed
     * 
     * Per ASC 606: Revenue is recognized when payment obligation is satisfied
     * COGS is booked simultaneously to match expenses with revenue
     * 
     * @param array $matched_orders Orders being settled
     * @param array $sku_lines SKU lines from orders
     * @param object $match Bank match record
     * @param int $tenant_id Tenant ID
     */
    private static function book_revenue_and_cogs($matched_orders, $sku_lines, $match, $tenant_id) {
        global $wpdb;
        
        foreach ($matched_orders as $order) {
            // Skip if already recognized
            if (class_exists('SF_RevRec')) {
                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}sf_revenue_recognition
                     WHERE tenant_id = %d AND order_id = %d AND status = 'recognized'",
                    $tenant_id, $order->order_id
                ));
                
                if ($existing) {
                    continue; // Already recognized
                }
            }
            
            // Calculate COGS from SKU lines for this order
            $order_cogs = 0;
            $order_sku_lines = array_filter($sku_lines, function($line) use ($order) {
                return $line['order_id'] == $order->order_id;
            });
            
            foreach ($order_sku_lines as $line) {
                $sku = SF_Inventory_Core::get_sku($line['sku_id'], $tenant_id);
                $order_cogs += ($sku->cost_price ?? 0) * $line['qty'];
            }
            
            // Book Revenue Recognition
            if (class_exists('SF_RevRec')) {
                try {
                    SF_RevRec::recognize_revenue([
                        'order_id' => $order->order_id,
                        'gross_amount' => $order->expected_amount,
                        'discount_amount' => $order->discount_amount ?? 0,
                        'cogs_amount' => $order_cogs,
                        'trigger' => 'bank_settlement',
                        'payment_id' => $match->bank_txn_id,
                        'recognition_date' => date('Y-m-d'),
                        'channel' => $order->channel ?? 'COD',
                    ], $tenant_id);
                } catch (Exception $e) {
                    // Log but don't fail - RevRec is supplementary
                    error_log("[SF_Bank_Settlement] RevRec failed for order {$order->order_id}: " . $e->getMessage());
                }
            }
            
            // Book COGS
            if (class_exists('SF_COGS') && $order_cogs > 0) {
                try {
                    SF_COGS::book_cogs([
                        'order_id' => $order->order_id,
                        'amount' => $order_cogs,
                        'reference_type' => 'BANK_SETTLEMENT',
                        'reference_id' => $match->id,
                        'booking_date' => date('Y-m-d'),
                        'method' => 'WEIGHTED_AVERAGE',
                        'notes' => "Auto-booked on bank settlement. Match: {$match->match_ref}",
                    ], $tenant_id);
                } catch (Exception $e) {
                    // Log but don't fail - COGS is supplementary
                    error_log("[SF_Bank_Settlement] COGS booking failed for order {$order->order_id}: " . $e->getMessage());
                }
            }
            
            // Update order with recognition status
            $wpdb->update(
                $wpdb->prefix . 'sf_orders',
                [
                    'revenue_recognized' => 1,
                    'revenue_recognized_at' => current_time('mysql'),
                    'cogs_booked' => $order_cogs > 0 ? 1 : 0,
                    'cogs_amount' => $order_cogs,
                ],
                ['id' => $order->order_id, 'tenant_id' => $tenant_id]
            );
        }
    }
    
    // =========================================================================
    // PROFIT FIRST ALLOCATION (Phase 3)
    // =========================================================================
    
    /**
     * Trigger Profit First allocation when bank payment is confirmed
     * 
     * Per Profit First methodology: Allocate revenue immediately upon receipt
     * into designated accounts (Profit, Tax, Owner Pay, Operating Expenses)
     * 
     * @param object $match Bank match record
     * @param int $tenant_id Tenant ID
     * @return array Result
     */
    private static function trigger_profit_first_allocation($match, $tenant_id) {
        global $wpdb;
        
        // Check if Profit First module exists and is enabled
        if (!class_exists('SF_ProfitFirst')) {
            return ['skipped' => true, 'reason' => 'Module not available'];
        }
        
        // Check if already allocated for this match
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_pf_allocation_batches
             WHERE tenant_id = %d AND source_type = 'BANK_MATCH' AND source_id = %d",
            $tenant_id, $match->id
        ));
        
        if ($existing) {
            return ['skipped' => true, 'reason' => 'Already allocated', 'batch_id' => $existing];
        }
        
        // Get the confirmed amount (matched amount from bank)
        $amount = floatval($match->matched_amount);
        
        if ($amount <= 0) {
            return ['skipped' => true, 'reason' => 'Zero amount'];
        }
        
        try {
            // Allocate via Profit First
            $result = SF_ProfitFirst::allocate_revenue(
                $amount,
                'BANK_MATCH',
                $match->id,
                $match->match_ref,
                $tenant_id
            );
            
            if (is_wp_error($result)) {
                error_log("[SF_Bank_Settlement] Profit First allocation failed: " . $result->get_error_message());
                return ['skipped' => true, 'reason' => $result->get_error_message()];
            }
            
            // Update orders with allocation batch reference
            $matched_orders = $wpdb->get_col($wpdb->prepare(
                "SELECT order_id FROM {$wpdb->prefix}sf_cod_receivables
                 WHERE tenant_id = %d AND bank_match_id = %d",
                $tenant_id, $match->id
            ));
            
            if (!empty($matched_orders)) {
                $placeholders = implode(',', array_fill(0, count($matched_orders), '%d'));
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->prefix}sf_orders 
                     SET pf_allocation_batch_id = %d,
                         pf_allocated_at = NOW()
                     WHERE tenant_id = %d AND id IN ($placeholders)",
                    array_merge([$result['batch_id'], $tenant_id], $matched_orders)
                ));
            }
            
            // Fire WordPress action for other modules
            do_action('sf_profit_first_allocated', $result['batch_id'], $match->id, $amount, $tenant_id);
            
            return [
                'success' => true,
                'batch_id' => $result['batch_id'],
                'batch_ref' => $result['batch_ref'],
                'amount' => $amount,
                'allocations' => $result['allocations'],
            ];
            
        } catch (Exception $e) {
            error_log("[SF_Bank_Settlement] Profit First allocation exception: " . $e->getMessage());
            return ['skipped' => true, 'reason' => $e->getMessage()];
        }
    }
}

