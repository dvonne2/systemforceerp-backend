<?php
/**
 * SystemForce ERP - Invoice Engine
 * 
 * Complete invoicing system with:
 * - Invoice generation from orders
 * - Sequential numbering with immutability
 * - Credit notes / refund notes
 * - Payment tracking with bank trail
 * - Nigerian VAT compliance
 */

if (!defined('ABSPATH')) exit;

class SF_Invoice {
    
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    // =========================================================================
    // INVOICE NUMBERING
    // =========================================================================
    
    /**
     * Generate next invoice number
     */
    public static function generate_invoice_number($type = 'invoice', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Lock the sequence row for update
        $wpdb->query('START TRANSACTION');
        
        $sequence = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_sequences 
             WHERE tenant_id = %d AND sequence_type = %s FOR UPDATE",
            $t, $type
        ));
        
        if (!$sequence) {
            $wpdb->query('ROLLBACK');
            // Create sequence if missing
            SF_Invoice_Schema::initialize_tenant_invoice_settings($t);
            return self::generate_invoice_number($type, $t);
        }
        
        // Check if reset needed
        $current_year = intval(date('Y'));
        if ($sequence->reset_period !== 'never') {
            $should_reset = false;
            
            if ($sequence->reset_period === 'yearly' && $sequence->fiscal_year != $current_year) {
                $should_reset = true;
            } elseif ($sequence->reset_period === 'monthly') {
                $last_reset = $sequence->last_reset_at ? date('Ym', strtotime($sequence->last_reset_at)) : '000000';
                if ($last_reset != date('Ym')) {
                    $should_reset = true;
                }
            }
            
            if ($should_reset) {
                $wpdb->update($wpdb->prefix . 'sf_invoice_sequences', [
                    'current_number' => 0,
                    'fiscal_year' => $current_year,
                    'last_reset_at' => current_time('mysql'),
                ], ['id' => $sequence->id]);
                $sequence->current_number = 0;
            }
        }
        
        // Increment
        $next_number = $sequence->current_number + 1;
        
        $wpdb->update($wpdb->prefix . 'sf_invoice_sequences', [
            'current_number' => $next_number,
            'updated_at' => current_time('mysql'),
        ], ['id' => $sequence->id]);
        
        $wpdb->query('COMMIT');
        
        // Format the number
        $formatted = $sequence->number_format;
        $formatted = str_replace('{PREFIX}', $sequence->prefix, $formatted);
        $formatted = str_replace('{YEAR}', date('Y'), $formatted);
        $formatted = str_replace('{MONTH}', date('m'), $formatted);
        $formatted = str_replace('{DAY}', date('d'), $formatted);
        $formatted = str_replace('{NUMBER}', str_pad($next_number, $sequence->number_padding, '0', STR_PAD_LEFT), $formatted);
        
        return $formatted;
    }
    
    // =========================================================================
    // INVOICE CREATION
    // =========================================================================
    
    /**
     * Create invoice from order
     */
    public static function create_from_order($order_id, $options = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get order with items
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT o.*, c.name as customer_name, c.email as customer_email, 
                    c.phone as customer_phone, c.address as customer_address
             FROM {$wpdb->prefix}sf_orders o
             LEFT JOIN {$wpdb->prefix}sf_customers c ON o.customer_id = c.id
             WHERE o.id = %d AND o.tenant_id = %d",
            $order_id, $t
        ));
        
        if (!$order) {
            return new WP_Error('not_found', __('Order not found', 'systemforce-erp'));
        }
        
        // Check if invoice already exists for this order
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_invoices WHERE order_id = %d AND tenant_id = %d AND status != 'cancelled'",
            $order_id, $t
        ));
        
        if ($existing && !($options['allow_duplicate'] ?? false)) {
            return new WP_Error('duplicate', 'Invoice already exists for this order', ['invoice_id' => $existing]);
        }
        
        // Get order items
        $order_items = $wpdb->get_results($wpdb->prepare(
            "SELECT oi.*, p.name as product_name, p.sku
             FROM {$wpdb->prefix}sf_order_items oi
             LEFT JOIN {$wpdb->prefix}sf_products p ON oi.product_id = p.id
             WHERE oi.order_id = %d",
            $order_id
        ));
        
        // Calculate amounts
        $subtotal = 0;
        foreach ($order_items as $item) {
            $subtotal += $item->quantity * $item->unit_price;
        }
        
        $discount = floatval($order->discount_amount ?? 0);
        $shipping = floatval($order->delivery_fee ?? 0);
        
        // VAT calculation (Nigerian standard 7.5%)
        $vat_rate = $options['vat_rate'] ?? 7.50;
        $vat_inclusive = $options['vat_inclusive'] ?? false;
        $tax_exempt = $options['tax_exempt'] ?? false;
        
        $taxable_amount = $subtotal - $discount;
        $vat_amount = 0;
        
        if (!$tax_exempt) {
            if ($vat_inclusive) {
                // VAT is already included in prices
                $vat_amount = $taxable_amount - ($taxable_amount / (1 + $vat_rate / 100));
            } else {
                $vat_amount = $taxable_amount * ($vat_rate / 100);
            }
        }
        
        $total = $subtotal - $discount + $shipping + ($vat_inclusive ? 0 : $vat_amount);
        
        // Generate invoice number
        $invoice_number = self::generate_invoice_number('invoice', $t);
        
        // Create invoice
        $wpdb->insert($wpdb->prefix . 'sf_invoices', [
            'tenant_id' => $t,
            'invoice_number' => $invoice_number,
            'invoice_type' => $options['type'] ?? 'sales',
            'invoice_date' => $options['invoice_date'] ?? date('Y-m-d'),
            'due_date' => $options['due_date'] ?? date('Y-m-d'),
            
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name ?: $order->recipient_name,
            'customer_email' => $order->customer_email,
            'customer_phone' => $order->customer_phone ?: $order->recipient_phone,
            'customer_address' => $order->customer_address,
            
            'shipping_address' => $order->delivery_address,
            'shipping_city' => $order->delivery_city,
            'shipping_state' => $order->delivery_state,
            
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'shipping_amount' => $shipping,
            'vat_amount' => $vat_amount,
            'vat_rate' => $vat_rate,
            'vat_inclusive' => $vat_inclusive ? 1 : 0,
            'tax_exempt' => $tax_exempt ? 1 : 0,
            'total_amount' => $total,
            'balance_due' => $total,
            
            'source_type' => 'order',
            'source_id' => $order_id,
            'order_id' => $order_id,
            'order_number' => $order->order_number,
            
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'payment_terms' => $options['payment_terms'] ?? 'Due on Receipt',
            'notes' => $options['notes'] ?? '',
            
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $invoice_id = $wpdb->insert_id;
        
        // Create invoice items
        $line = 1;
        foreach ($order_items as $item) {
            $line_total = $item->quantity * $item->unit_price;
            
            $wpdb->insert($wpdb->prefix . 'sf_invoice_items', [
                'tenant_id' => $t,
                'invoice_id' => $invoice_id,
                'line_number' => $line,
                'product_id' => $item->product_id,
                'variant_id' => $item->variant_id,
                'sku' => $item->sku,
                'item_type' => 'product',
                'description' => $item->product_name ?: $item->product_snapshot,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $line_total,
                'unit_cost' => $item->unit_cost,
                'total_cost' => $item->quantity * ($item->unit_cost ?? 0),
                'created_at' => current_time('mysql'),
            ]);
            $line++;
        }
        
        // Add shipping as line item if present
        if ($shipping > 0) {
            $wpdb->insert($wpdb->prefix . 'sf_invoice_items', [
                'tenant_id' => $t,
                'invoice_id' => $invoice_id,
                'line_number' => $line,
                'item_type' => 'shipping',
                'description' => 'Delivery / Shipping Fee',
                'quantity' => 1,
                'unit_price' => $shipping,
                'line_total' => $shipping,
                'created_at' => current_time('mysql'),
            ]);
        }
        
        self::log_activity($invoice_id, 'created', 'Invoice created from order #' . $order->order_number);
        
        return [
            'invoice_id' => $invoice_id,
            'invoice_number' => $invoice_number,
            'total_amount' => $total,
            'status' => 'draft',
        ];
    }
    
    /**
     * Create manual invoice
     */
    public static function create_invoice($data, $items, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Validate items
        if (empty($items)) {
            return new WP_Error('no_items', __('Invoice must have at least one item', 'systemforce-erp'));
        }
        
        // Calculate totals
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += floatval($item['quantity']) * floatval($item['unit_price']);
        }
        
        $discount = floatval($data['discount_amount'] ?? 0);
        $shipping = floatval($data['shipping_amount'] ?? 0);
        
        $vat_rate = floatval($data['vat_rate'] ?? 7.50);
        $vat_inclusive = $data['vat_inclusive'] ?? false;
        $tax_exempt = $data['tax_exempt'] ?? false;
        
        $taxable = $subtotal - $discount;
        $vat_amount = 0;
        
        if (!$tax_exempt && $taxable > 0) {
            if ($vat_inclusive) {
                $vat_amount = $taxable - ($taxable / (1 + $vat_rate / 100));
            } else {
                $vat_amount = $taxable * ($vat_rate / 100);
            }
        }
        
        $total = $subtotal - $discount + $shipping + ($vat_inclusive ? 0 : $vat_amount);
        
        $invoice_number = self::generate_invoice_number($data['invoice_type'] ?? 'invoice', $t);
        
        $wpdb->insert($wpdb->prefix . 'sf_invoices', [
            'tenant_id' => $t,
            'invoice_number' => $invoice_number,
            'invoice_type' => $data['invoice_type'] ?? 'sales',
            'invoice_date' => $data['invoice_date'] ?? date('Y-m-d'),
            'due_date' => $data['due_date'] ?? date('Y-m-d', strtotime('+30 days')),
            
            'customer_id' => $data['customer_id'] ?? null,
            'customer_name' => sanitize_text_field($data['customer_name']),
            'customer_email' => sanitize_email($data['customer_email'] ?? ''),
            'customer_phone' => sanitize_text_field($data['customer_phone'] ?? ''),
            'customer_address' => sanitize_textarea_field($data['customer_address'] ?? ''),
            'customer_tax_id' => sanitize_text_field($data['customer_tax_id'] ?? ''),
            
            'billing_address' => sanitize_textarea_field($data['billing_address'] ?? ''),
            'billing_city' => sanitize_text_field($data['billing_city'] ?? ''),
            'billing_state' => sanitize_text_field($data['billing_state'] ?? ''),
            
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'discount_type' => $data['discount_type'] ?? 'fixed',
            'shipping_amount' => $shipping,
            'vat_amount' => $vat_amount,
            'vat_rate' => $vat_rate,
            'vat_inclusive' => $vat_inclusive ? 1 : 0,
            'tax_exempt' => $tax_exempt ? 1 : 0,
            'total_amount' => $total,
            'balance_due' => $total,
            
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'payment_terms' => $data['payment_terms'] ?? 'Due on Receipt',
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'internal_notes' => sanitize_textarea_field($data['internal_notes'] ?? ''),
            
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $invoice_id = $wpdb->insert_id;
        
        // Add items
        $line = 1;
        foreach ($items as $item) {
            $line_total = floatval($item['quantity']) * floatval($item['unit_price']) - floatval($item['discount_amount'] ?? 0);
            
            $wpdb->insert($wpdb->prefix . 'sf_invoice_items', [
                'tenant_id' => $t,
                'invoice_id' => $invoice_id,
                'line_number' => $line,
                'product_id' => $item['product_id'] ?? null,
                'sku' => $item['sku'] ?? null,
                'item_type' => $item['item_type'] ?? 'product',
                'description' => sanitize_text_field($item['description']),
                'unit' => $item['unit'] ?? 'pcs',
                'quantity' => floatval($item['quantity']),
                'unit_price' => floatval($item['unit_price']),
                'discount_amount' => floatval($item['discount_amount'] ?? 0),
                'tax_rate' => floatval($item['tax_rate'] ?? 0),
                'tax_amount' => floatval($item['tax_amount'] ?? 0),
                'line_total' => $line_total,
                'created_at' => current_time('mysql'),
            ]);
            $line++;
        }
        
        self::log_activity($invoice_id, 'created', 'Manual invoice created');
        
        return [
            'invoice_id' => $invoice_id,
            'invoice_number' => $invoice_number,
            'total_amount' => $total,
        ];
    }
    
    // =========================================================================
    // INVOICE RETRIEVAL
    // =========================================================================
    
    /**
     * Get invoice with all details
     */
    public static function get_invoice($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = $wpdb->get_row($wpdb->prepare(
            "SELECT i.*, 
                    c.name as customer_full_name, c.email as customer_stored_email,
                    u.display_name as created_by_name
             FROM {$wpdb->prefix}sf_invoices i
             LEFT JOIN {$wpdb->prefix}sf_customers c ON i.customer_id = c.id
             LEFT JOIN {$wpdb->users} u ON i.created_by = u.ID
             WHERE i.id = %d AND i.tenant_id = %d",
            $invoice_id, $t
        ));
        
        if (!$invoice) {
            return null;
        }
        
        // Get items
        $invoice->items = $wpdb->get_results($wpdb->prepare(
            "SELECT ii.*, p.name as product_name
             FROM {$wpdb->prefix}sf_invoice_items ii
             LEFT JOIN {$wpdb->prefix}sf_products p ON ii.product_id = p.id
             WHERE ii.invoice_id = %d
             ORDER BY ii.line_number",
            $invoice_id
        ));
        
        // Get payments
        $invoice->payments = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_payments 
             WHERE invoice_id = %d AND status != 'failed'
             ORDER BY payment_date DESC",
            $invoice_id
        ));
        
        // Get credit notes applied
        $invoice->credit_notes = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_credit_notes 
             WHERE invoice_id = %d
             ORDER BY credit_note_date DESC",
            $invoice_id
        ));
        
        return $invoice;
    }
    
    /**
     * List invoices with filters
     */
    public static function list_invoices($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $page = max(1, intval($filters['page'] ?? 1));
        $per_page = min(100, max(1, intval($filters['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE i.tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['status'])) {
            $where .= " AND i.status = %s";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['payment_status'])) {
            $where .= " AND i.payment_status = %s";
            $params[] = $filters['payment_status'];
        }
        
        if (!empty($filters['customer_id'])) {
            $where .= " AND i.customer_id = %d";
            $params[] = intval($filters['customer_id']);
        }
        
        if (!empty($filters['date_from'])) {
            $where .= " AND i.invoice_date >= %s";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where .= " AND i.invoice_date <= %s";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['search'])) {
            $where .= " AND (i.invoice_number LIKE %s OR i.customer_name LIKE %s)";
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        if (!empty($filters['overdue'])) {
            $where .= " AND i.due_date < CURDATE() AND i.payment_status != 'paid'";
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_invoices i $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $invoices = $wpdb->get_results($wpdb->prepare(
            "SELECT i.*, 
                    DATEDIFF(CURDATE(), i.due_date) as days_overdue
             FROM {$wpdb->prefix}sf_invoices i
             $where
             ORDER BY i.invoice_date DESC, i.id DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return [
            'invoices' => $invoices,
            'total' => (int) $total,
            'page' => $page,
            'per_page' => $per_page,
        ];
    }
    
    // =========================================================================
    // INVOICE FINALIZATION (Immutability)
    // =========================================================================
    
    /**
     * Finalize invoice (make immutable)
     */
    public static function finalize_invoice($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = self::get_invoice($invoice_id, $t);
        
        if (!$invoice) {
            return new WP_Error('not_found', __('Invoice not found', 'systemforce-erp'));
        }
        
        if ($invoice->is_finalized) {
            return new WP_Error('already_finalized', __('Invoice is already finalized', 'systemforce-erp'));
        }
        
        if ($invoice->status === 'cancelled') {
            return new WP_Error('cancelled', __('Cannot finalize a cancelled invoice', 'systemforce-erp'));
        }
        
        // Generate hash signature for immutability verification
        $hash_data = json_encode([
            'invoice_number' => $invoice->invoice_number,
            'customer_name' => $invoice->customer_name,
            'total_amount' => $invoice->total_amount,
            'items' => array_map(function($item) {
                return [
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                ];
            }, $invoice->items),
            'finalized_at' => current_time('mysql'),
        ]);
        
        $hash = hash('sha256', $hash_data);
        
        $wpdb->update($wpdb->prefix . 'sf_invoices', [
            'is_finalized' => 1,
            'finalized_at' => current_time('mysql'),
            'finalized_by' => get_current_user_id(),
            'hash_signature' => $hash,
            'status' => 'sent',
            'updated_at' => current_time('mysql'),
        ], ['id' => $invoice_id]);
        
        self::log_activity($invoice_id, 'finalized', 'Invoice finalized and locked');
        
        return true;
    }
    
    /**
     * Verify invoice integrity
     */
    public static function verify_integrity($invoice_id, $tenant_id = null) {
        $invoice = self::get_invoice($invoice_id, $tenant_id);
        
        if (!$invoice || !$invoice->is_finalized) {
            return ['verified' => false, 'reason' => 'Not finalized'];
        }
        
        $hash_data = json_encode([
            'invoice_number' => $invoice->invoice_number,
            'customer_name' => $invoice->customer_name,
            'total_amount' => $invoice->total_amount,
            'items' => array_map(function($item) {
                return [
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                ];
            }, $invoice->items),
            'finalized_at' => $invoice->finalized_at,
        ]);
        
        $current_hash = hash('sha256', $hash_data);
        
        return [
            'verified' => $current_hash === $invoice->hash_signature,
            'stored_hash' => $invoice->hash_signature,
            'current_hash' => $current_hash,
        ];
    }
    
    // =========================================================================
    // CREDIT NOTES
    // =========================================================================
    
    /**
     * Create credit note
     */
    public static function create_credit_note($invoice_id, $data, $items = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = self::get_invoice($invoice_id, $t);
        
        if (!$invoice) {
            return new WP_Error('not_found', __('Invoice not found', 'systemforce-erp'));
        }
        
        if ($invoice->status === 'cancelled') {
            return new WP_Error('invalid', __('Cannot create credit note for cancelled invoice', 'systemforce-erp'));
        }
        
        // Calculate totals
        $subtotal = 0;
        $vat_amount = 0;
        
        if (!empty($items)) {
            foreach ($items as $item) {
                $subtotal += floatval($item['quantity']) * floatval($item['unit_price']);
            }
            if (!$invoice->tax_exempt) {
                $vat_amount = $subtotal * ($invoice->vat_rate / 100);
            }
        } else {
            // Full credit note
            $subtotal = $invoice->subtotal;
            $vat_amount = $invoice->vat_amount;
        }
        
        $total = $subtotal + $vat_amount;
        
        // Validate amount doesn't exceed invoice
        if ($total > $invoice->total_amount) {
            return new WP_Error('exceeds_invoice', __('Credit note amount exceeds invoice total', 'systemforce-erp'));
        }
        
        $cn_number = self::generate_invoice_number('credit_note', $t);
        
        $wpdb->insert($wpdb->prefix . 'sf_credit_notes', [
            'tenant_id' => $t,
            'credit_note_number' => $cn_number,
            'credit_note_type' => $data['type'] ?? 'refund',
            'credit_note_date' => $data['date'] ?? date('Y-m-d'),
            'invoice_id' => $invoice_id,
            'invoice_number' => $invoice->invoice_number,
            'customer_id' => $invoice->customer_id,
            'customer_name' => $invoice->customer_name,
            'subtotal' => $subtotal,
            'vat_amount' => $vat_amount,
            'total_amount' => $total,
            'reason' => sanitize_textarea_field($data['reason']),
            'internal_notes' => sanitize_textarea_field($data['internal_notes'] ?? ''),
            'status' => 'draft',
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $cn_id = $wpdb->insert_id;
        
        // Add items
        if (!empty($items)) {
            $line = 1;
            foreach ($items as $item) {
                $wpdb->insert($wpdb->prefix . 'sf_credit_note_items', [
                    'tenant_id' => $t,
                    'credit_note_id' => $cn_id,
                    'line_number' => $line,
                    'invoice_item_id' => $item['invoice_item_id'] ?? null,
                    'description' => sanitize_text_field($item['description']),
                    'quantity' => floatval($item['quantity']),
                    'unit_price' => floatval($item['unit_price']),
                    'line_total' => floatval($item['quantity']) * floatval($item['unit_price']),
                    'created_at' => current_time('mysql'),
                ]);
                $line++;
            }
        } else {
            // Copy all items from invoice
            foreach ($invoice->items as $item) {
                $wpdb->insert($wpdb->prefix . 'sf_credit_note_items', [
                    'tenant_id' => $t,
                    'credit_note_id' => $cn_id,
                    'line_number' => $item->line_number,
                    'invoice_item_id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
        
        self::log_activity($invoice_id, 'credit_note_created', "Credit note $cn_number created");
        
        return [
            'credit_note_id' => $cn_id,
            'credit_note_number' => $cn_number,
            'total_amount' => $total,
        ];
    }
    
    /**
     * Issue (finalize) credit note
     */
    public static function issue_credit_note($credit_note_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $cn = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_credit_notes WHERE id = %d AND tenant_id = %d",
            $credit_note_id, $t
        ));
        
        if (!$cn) {
            return new WP_Error('not_found', __('Credit note not found', 'systemforce-erp'));
        }
        
        if ($cn->status !== 'draft') {
            return new WP_Error('invalid_status', __('Credit note is already issued', 'systemforce-erp'));
        }
        
        $hash_data = json_encode([
            'cn_number' => $cn->credit_note_number,
            'invoice_number' => $cn->invoice_number,
            'total_amount' => $cn->total_amount,
            'issued_at' => current_time('mysql'),
        ]);
        
        $wpdb->update($wpdb->prefix . 'sf_credit_notes', [
            'status' => 'issued',
            'is_finalized' => 1,
            'finalized_at' => current_time('mysql'),
            'hash_signature' => hash('sha256', $hash_data),
        ], ['id' => $credit_note_id]);
        
        return true;
    }
    
    /**
     * Apply credit note to invoice
     */
    public static function apply_credit_note($credit_note_id, $target_invoice_id = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $cn = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_credit_notes WHERE id = %d AND tenant_id = %d",
            $credit_note_id, $t
        ));
        
        if (!$cn) {
            return new WP_Error('not_found', __('Credit note not found', 'systemforce-erp'));
        }
        
        if ($cn->status !== 'issued') {
            return new WP_Error('not_issued', __('Credit note must be issued first', 'systemforce-erp'));
        }
        
        if ($cn->status === 'applied') {
            return new WP_Error('already_applied', __('Credit note already applied', 'systemforce-erp'));
        }
        
        // Apply to original invoice or specified invoice
        $invoice_id = $target_invoice_id ?: $cn->invoice_id;
        $invoice = self::get_invoice($invoice_id, $t);
        
        if (!$invoice) {
            return new WP_Error('invoice_not_found', __('Target invoice not found', 'systemforce-erp'));
        }
        
        // Record as payment
        $payment_ref = 'CN-' . $cn->credit_note_number;
        
        $wpdb->insert($wpdb->prefix . 'sf_invoice_payments', [
            'tenant_id' => $t,
            'payment_reference' => $payment_ref,
            'invoice_id' => $invoice_id,
            'invoice_number' => $invoice->invoice_number,
            'payment_date' => date('Y-m-d'),
            'amount' => $cn->total_amount,
            'payment_method' => 'credit_note',
            'credit_note_id' => $credit_note_id,
            'is_verified' => 1,
            'verified_at' => current_time('mysql'),
            'status' => 'confirmed',
            'notes' => "Applied credit note {$cn->credit_note_number}",
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        // Update credit note
        $wpdb->update($wpdb->prefix . 'sf_credit_notes', [
            'status' => 'applied',
            'applied_to_invoice_id' => $invoice_id,
            'applied_at' => current_time('mysql'),
        ], ['id' => $credit_note_id]);
        
        // Update invoice balance
        self::recalculate_invoice_balance($invoice_id, $t);
        
        self::log_activity($invoice_id, 'credit_note_applied', 
            "Credit note {$cn->credit_note_number} applied (₦" . number_format($cn->total_amount, 2) . ")"
        );
        
        return true;
    }
    
    /**
     * Get credit note
     */
    public static function get_credit_note($credit_note_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $cn = $wpdb->get_row($wpdb->prepare(
            "SELECT cn.*, i.total_amount as invoice_total
             FROM {$wpdb->prefix}sf_credit_notes cn
             LEFT JOIN {$wpdb->prefix}sf_invoices i ON cn.invoice_id = i.id
             WHERE cn.id = %d AND cn.tenant_id = %d",
            $credit_note_id, $t
        ));
        
        if (!$cn) return null;
        
        $cn->items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_credit_note_items WHERE credit_note_id = %d ORDER BY line_number",
            $credit_note_id
        ));
        
        return $cn;
    }
    
    // =========================================================================
    // PAYMENT RECORDING (Bank Trail)
    // =========================================================================
    
    /**
     * Record payment against invoice
     */
    public static function record_payment($invoice_id, $data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = self::get_invoice($invoice_id, $t);
        
        if (!$invoice) {
            return new WP_Error('not_found', __('Invoice not found', 'systemforce-erp'));
        }
        
        if ($invoice->status === 'cancelled') {
            return new WP_Error('cancelled', __('Cannot record payment on cancelled invoice', 'systemforce-erp'));
        }
        
        $amount = floatval($data['amount']);
        
        if ($amount <= 0) {
            return new WP_Error('invalid_amount', __('Payment amount must be positive', 'systemforce-erp'));
        }
        
        if ($amount > $invoice->balance_due + 0.01) {
            return new WP_Error('exceeds_balance', 
                "Payment amount exceeds balance due (₦" . number_format($invoice->balance_due, 2) . ")"
            );
        }
        
        $payment_ref = self::generate_invoice_number('receipt', $t);
        
        $wpdb->insert($wpdb->prefix . 'sf_invoice_payments', [
            'tenant_id' => $t,
            'payment_reference' => $payment_ref,
            'invoice_id' => $invoice_id,
            'invoice_number' => $invoice->invoice_number,
            'payment_date' => $data['payment_date'] ?? date('Y-m-d'),
            'amount' => $amount,
            'payment_method' => $data['payment_method'] ?? 'transfer',
            'payment_channel' => sanitize_text_field($data['payment_channel'] ?? ''),
            'bank_name' => sanitize_text_field($data['bank_name'] ?? ''),
            'bank_account' => sanitize_text_field($data['bank_account'] ?? ''),
            'transaction_reference' => sanitize_text_field($data['transaction_reference'] ?? ''),
            'confirmation_code' => sanitize_text_field($data['confirmation_code'] ?? ''),
            'bank_account_id' => $data['bank_account_id'] ?? null,
            'status' => 'pending',
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        $payment_id = $wpdb->insert_id;
        
        self::log_activity($invoice_id, 'payment_recorded', 
            "Payment recorded: ₦" . number_format($amount, 2) . " via " . $data['payment_method']
        );
        
        return [
            'payment_id' => $payment_id,
            'payment_reference' => $payment_ref,
            'amount' => $amount,
            'status' => 'pending',
        ];
    }
    
    /**
     * Confirm payment
     */
    public static function confirm_payment($payment_id, $verification_data = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $payment = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_payments WHERE id = %d AND tenant_id = %d",
            $payment_id, $t
        ));
        
        if (!$payment) {
            return new WP_Error('not_found', __('Payment not found', 'systemforce-erp'));
        }
        
        if ($payment->status !== 'pending') {
            return new WP_Error('invalid_status', __('Payment is not pending', 'systemforce-erp'));
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoice_payments', [
            'status' => 'confirmed',
            'is_verified' => 1,
            'verified_by' => get_current_user_id(),
            'verified_at' => current_time('mysql'),
            'verification_notes' => sanitize_textarea_field($verification_data['notes'] ?? ''),
            'cash_transaction_id' => $verification_data['cash_transaction_id'] ?? null,
            'journal_entry_id' => $verification_data['journal_entry_id'] ?? null,
            'updated_at' => current_time('mysql'),
        ], ['id' => $payment_id]);
        
        // Update invoice balance
        self::recalculate_invoice_balance($payment->invoice_id, $t);
        
        self::log_activity($payment->invoice_id, 'payment_confirmed', 
            "Payment confirmed: ₦" . number_format($payment->amount, 2)
        );
        
        // Create ledger entries if integration enabled
        if (class_exists('SF_Ledger') && !empty($verification_data['create_journal_entry'])) {
            self::create_payment_journal_entry($payment, $verification_data, $t);
        }
        
        return true;
    }
    
    /**
     * Create journal entry for payment
     */
    private static function create_payment_journal_entry($payment, $data, $tenant_id) {
        $bank_account_id = $data['ledger_bank_account_id'] ?? null;
        $revenue_account_id = $data['ledger_revenue_account_id'] ?? null;
        
        if (!$bank_account_id || !$revenue_account_id) {
            return;
        }
        
        $invoice = self::get_invoice($payment->invoice_id, $tenant_id);
        
        SF_Ledger::create_journal_entry([
            'description' => "Payment received for Invoice #{$invoice->invoice_number}",
            'source_type' => 'invoice_payment',
            'source_id' => $payment->id,
            'source_ref' => $payment->payment_reference,
            'auto_post' => true,
        ], [
            ['account_id' => $bank_account_id, 'debit_amount' => $payment->amount, 'credit_amount' => 0],
            ['account_id' => $revenue_account_id, 'debit_amount' => 0, 'credit_amount' => $payment->amount],
        ], $tenant_id);
    }
    
    /**
     * Recalculate invoice balance
     */
    public static function recalculate_invoice_balance($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoices WHERE id = %d AND tenant_id = %d",
            $invoice_id, $t
        ));
        
        if (!$invoice) return;
        
        // Sum confirmed payments
        $total_paid = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}sf_invoice_payments 
             WHERE invoice_id = %d AND status = 'confirmed'",
            $invoice_id
        ));
        
        $balance_due = $invoice->total_amount - $total_paid;
        
        // Determine payment status
        $payment_status = 'unpaid';
        if ($total_paid >= $invoice->total_amount) {
            $payment_status = 'paid';
        } elseif ($total_paid > 0) {
            $payment_status = 'partial';
        }
        
        // Determine invoice status
        $status = $invoice->status;
        if ($payment_status === 'paid' && !in_array($status, ['cancelled', 'refunded'])) {
            $status = 'paid';
        } elseif ($payment_status === 'partial' && $status === 'sent') {
            $status = 'partial';
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoices', [
            'amount_paid' => $total_paid,
            'balance_due' => max(0, $balance_due),
            'payment_status' => $payment_status,
            'status' => $status,
            'paid_at' => $payment_status === 'paid' ? current_time('mysql') : $invoice->paid_at,
            'updated_at' => current_time('mysql'),
        ], ['id' => $invoice_id]);
    }
    
    /**
     * Get payment history for invoice
     */
    public static function get_payment_history($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ip.*, u.display_name as verified_by_name,
                    ct.transaction_ref as cash_tx_ref,
                    je.entry_number as journal_entry_number
             FROM {$wpdb->prefix}sf_invoice_payments ip
             LEFT JOIN {$wpdb->users} u ON ip.verified_by = u.ID
             LEFT JOIN {$wpdb->prefix}sf_cash_transactions ct ON ip.cash_transaction_id = ct.id
             LEFT JOIN {$wpdb->prefix}sf_journal_entries je ON ip.journal_entry_id = je.id
             WHERE ip.invoice_id = %d AND ip.tenant_id = %d
             ORDER BY ip.payment_date DESC",
            $invoice_id, $t
        ));
    }
    
    // =========================================================================
    // INVOICE STATUS MANAGEMENT
    // =========================================================================
    
    /**
     * Send invoice (mark as sent)
     */
    public static function send_invoice($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = self::get_invoice($invoice_id, $t);
        
        if (!$invoice) {
            return new WP_Error('not_found', __('Invoice not found', 'systemforce-erp'));
        }
        
        if ($invoice->status === 'cancelled') {
            return new WP_Error('cancelled', __('Cannot send cancelled invoice', 'systemforce-erp'));
        }
        
        // Finalize if not already
        if (!$invoice->is_finalized) {
            self::finalize_invoice($invoice_id, $t);
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoices', [
            'status' => 'sent',
            'sent_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ], ['id' => $invoice_id]);
        
        self::log_activity($invoice_id, 'sent', 'Invoice sent to customer');
        
        return true;
    }
    
    /**
     * Cancel invoice
     */
    public static function cancel_invoice($invoice_id, $reason, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = self::get_invoice($invoice_id, $t);
        
        if (!$invoice) {
            return new WP_Error('not_found', __('Invoice not found', 'systemforce-erp'));
        }
        
        if ($invoice->payment_status === 'paid') {
            return new WP_Error('paid', __('Cannot cancel a paid invoice. Create a credit note instead.', 'systemforce-erp'));
        }
        
        if ($invoice->amount_paid > 0) {
            return new WP_Error('has_payments', __('Cannot cancel invoice with payments. Reverse payments first.', 'systemforce-erp'));
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoices', [
            'status' => 'cancelled',
            'cancelled_at' => current_time('mysql'),
            'cancellation_reason' => sanitize_textarea_field($reason),
            'updated_at' => current_time('mysql'),
        ], ['id' => $invoice_id]);
        
        self::log_activity($invoice_id, 'cancelled', "Invoice cancelled: $reason");
        
        return true;
    }
    
    /**
     * Mark invoice as viewed
     */
    public static function mark_viewed($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $invoice = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoices WHERE id = %d AND tenant_id = %d",
            $invoice_id, $t
        ));
        
        if ($invoice && !$invoice->viewed_at && $invoice->status === 'sent') {
            $wpdb->update($wpdb->prefix . 'sf_invoices', [
                'status' => 'viewed',
                'viewed_at' => current_time('mysql'),
            ], ['id' => $invoice_id]);
            
            self::log_activity($invoice_id, 'viewed', 'Invoice viewed by customer');
        }
    }
    
    // =========================================================================
    // REPORTING
    // =========================================================================
    
    /**
     * Get invoice summary statistics
     */
    public static function get_summary_stats($period = 'month', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        switch ($period) {
            case 'day':
                $date_filter = "invoice_date = CURDATE()";
                break;
            case 'week':
                $date_filter = "invoice_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $date_filter = "invoice_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'quarter':
                $date_filter = "invoice_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
                break;
            case 'year':
                $date_filter = "invoice_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)";
                break;
            default:
                $date_filter = "invoice_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_invoices,
                COALESCE(SUM(total_amount), 0) as total_invoiced,
                COALESCE(SUM(amount_paid), 0) as total_collected,
                COALESCE(SUM(balance_due), 0) as total_outstanding,
                COUNT(CASE WHEN payment_status = 'paid' THEN 1 END) as paid_count,
                COUNT(CASE WHEN payment_status = 'partial' THEN 1 END) as partial_count,
                COUNT(CASE WHEN payment_status = 'unpaid' THEN 1 END) as unpaid_count,
                COUNT(CASE WHEN due_date < CURDATE() AND payment_status != 'paid' THEN 1 END) as overdue_count
             FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d AND status != 'cancelled' AND $date_filter",
            $t
        ));
        
        // Overdue amount
        $overdue_amount = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(balance_due), 0) FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d AND status != 'cancelled' 
             AND due_date < CURDATE() AND payment_status != 'paid'",
            $t
        ));
        
        return [
            'period' => $period,
            'total_invoices' => (int) $stats->total_invoices,
            'total_invoiced' => (float) $stats->total_invoiced,
            'total_collected' => (float) $stats->total_collected,
            'total_outstanding' => (float) $stats->total_outstanding,
            'total_overdue' => (float) $overdue_amount,
            'collection_rate' => $stats->total_invoiced > 0 
                ? round(($stats->total_collected / $stats->total_invoiced) * 100, 2) 
                : 0,
            'paid_count' => (int) $stats->paid_count,
            'partial_count' => (int) $stats->partial_count,
            'unpaid_count' => (int) $stats->unpaid_count,
            'overdue_count' => (int) $stats->overdue_count,
        ];
    }
    
    /**
     * Get aging report
     */
    public static function get_aging_report($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $aging = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) <= 0 THEN balance_due ELSE 0 END) as current_amount,
                SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END) as days_1_30,
                SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END) as days_31_60,
                SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END) as days_61_90,
                SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) > 90 THEN balance_due ELSE 0 END) as over_90
             FROM {$wpdb->prefix}sf_invoices
             WHERE tenant_id = %d AND status != 'cancelled' AND payment_status != 'paid'",
            $t
        ));
        
        return [
            'current' => (float) ($aging->current_amount ?? 0),
            '1_30_days' => (float) ($aging->days_1_30 ?? 0),
            '31_60_days' => (float) ($aging->days_31_60 ?? 0),
            '61_90_days' => (float) ($aging->days_61_90 ?? 0),
            'over_90_days' => (float) ($aging->over_90 ?? 0),
            'total_outstanding' => (float) (
                ($aging->current_amount ?? 0) + 
                ($aging->days_1_30 ?? 0) + 
                ($aging->days_31_60 ?? 0) + 
                ($aging->days_61_90 ?? 0) + 
                ($aging->over_90 ?? 0)
            ),
        ];
    }
    
    // =========================================================================
    // UTILITIES
    // =========================================================================
    
    /**
     * Log invoice activity
     */
    private static function log_activity($invoice_id, $type, $description, $old = null, $new = null) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_invoice_activity', [
            'tenant_id' => self::tenant_id(),
            'invoice_id' => $invoice_id,
            'activity_type' => $type,
            'description' => $description,
            'old_value' => $old,
            'new_value' => $new,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'user_id' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
    }
    
    /**
     * Get invoice activity log
     */
    public static function get_activity_log($invoice_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, u.display_name as user_name
             FROM {$wpdb->prefix}sf_invoice_activity a
             LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
             WHERE a.invoice_id = %d AND a.tenant_id = %d
             ORDER BY a.created_at DESC",
            $invoice_id, $t
        ));
    }
}
