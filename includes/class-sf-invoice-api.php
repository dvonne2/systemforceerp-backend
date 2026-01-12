<?php
/**
 * SystemForce ERP - Invoice API Endpoints
 * 
 * REST API for invoicing, credit notes, and payment tracking.
 */

if (!defined('ABSPATH')) exit;

class SF_Invoice_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all invoice routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // INVOICES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/invoices', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_invoices'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_invoice'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/from-order/(?P<order_id>\d+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_from_order'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_invoice'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_invoice'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)/finalize', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'finalize_invoice'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)/send', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'send_invoice'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)/cancel', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'cancel_invoice'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)/verify-integrity', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'verify_integrity'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<id>\d+)/activity', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_activity'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // INVOICE PAYMENTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/invoices/(?P<invoice_id>\d+)/payments', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_payments'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<invoice_id>\d+)/payments', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_payment'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoice-payments/(?P<id>\d+)/confirm', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'confirm_payment'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // CREDIT NOTES
        // =========================================================================
        
        register_rest_route(self::$namespace, '/credit-notes', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_credit_notes'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/(?P<invoice_id>\d+)/credit-notes', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_credit_note'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/credit-notes/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_credit_note'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/credit-notes/(?P<id>\d+)/issue', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'issue_credit_note'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/credit-notes/(?P<id>\d+)/apply', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'apply_credit_note'],
            'permission_callback' => SF_Permissions::require_permission('finance.approve'),
        ]);
        
        // =========================================================================
        // REPORTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/invoices/reports/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/reports/aging', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_aging_report'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoices/reports/overdue', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_overdue_invoices'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        // =========================================================================
        // TEMPLATES & SETTINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/invoice-templates', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_templates'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoice-templates', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_template'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoice-templates/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_template'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
        
        register_rest_route(self::$namespace, '/invoice-sequences', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_sequences'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/invoice-sequences', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_sequences'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // INVOICE ENDPOINTS
    // =========================================================================
    
    public static function list_invoices($request) {
        $filters = [
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'status' => $request->get_param('status'),
            'payment_status' => $request->get_param('payment_status'),
            'customer_id' => $request->get_param('customer_id'),
            'date_from' => $request->get_param('date_from'),
            'date_to' => $request->get_param('date_to'),
            'search' => $request->get_param('search'),
            'overdue' => $request->get_param('overdue'),
        ];
        
        $result = SF_Invoice::list_invoices($filters);
        
        return SF_Response::paginated(
            $result['invoices'],
            $result['page'],
            $result['per_page'],
            $result['total']
        );
    }
    
    public static function create_invoice($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'customer_name' => 'required|string|max:255',
            'items' => 'required',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        if (!is_array($data['items']) || empty($data['items'])) {
            return SF_Response::validation_error([
                ['field' => 'items', 'code' => 'REQUIRED', 'message' => 'At least one item is required']
            ]);
        }
        
        $result = SF_Invoice::create_invoice($data, $data['items']);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Invoice created');
    }
    
    public static function create_from_order($request) {
        $order_id = intval($request->get_param('order_id'));
        $data = $request->get_json_params();
        
        $options = [
            'type' => $data['type'] ?? 'sales',
            'invoice_date' => $data['invoice_date'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'vat_rate' => $data['vat_rate'] ?? 7.50,
            'vat_inclusive' => $data['vat_inclusive'] ?? false,
            'tax_exempt' => $data['tax_exempt'] ?? false,
            'notes' => $data['notes'] ?? '',
            'payment_terms' => $data['payment_terms'] ?? null,
        ];
        
        $result = SF_Invoice::create_from_order($order_id, $options);
        
        if (is_wp_error($result)) {
            $error_data = $result->get_error_data();
            if ($error_data && isset($error_data['invoice_id'])) {
                return SF_Response::error($result->get_error_code(), $result->get_error_message(), 409, $error_data);
            }
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Invoice created from order');
    }
    
    public static function get_invoice($request) {
        $id = intval($request->get_param('id'));
        
        $invoice = SF_Invoice::get_invoice($id);
        
        if (!$invoice) {
            return SF_Response::not_found('Invoice');
        }
        
        return SF_Response::success($invoice);
    }
    
    public static function update_invoice($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $invoice = SF_Invoice::get_invoice($id, $t);
        
        if (!$invoice) {
            return SF_Response::not_found('Invoice');
        }
        
        if ($invoice->is_finalized) {
            return SF_Response::error('finalized', 'Cannot modify a finalized invoice', 403);
        }
        
        $allowed = [
            'customer_name', 'customer_email', 'customer_phone', 'customer_address',
            'billing_address', 'billing_city', 'billing_state',
            'due_date', 'payment_terms', 'notes', 'internal_notes'
        ];
        
        $update = ['updated_at' => current_time('mysql'), 'updated_by' => get_current_user_id()];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $update[$field] = sanitize_text_field($data[$field]);
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoices', $update, ['id' => $id]);
        
        return SF_Response::success(SF_Invoice::get_invoice($id), 'Invoice updated');
    }
    
    public static function finalize_invoice($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_Invoice::finalize_invoice($id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['finalized' => true], 'Invoice finalized and locked');
    }
    
    public static function send_invoice($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_Invoice::send_invoice($id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['sent' => true], 'Invoice marked as sent');
    }
    
    public static function cancel_invoice($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        if (empty($data['reason'])) {
            return SF_Response::validation_error([
                ['field' => 'reason', 'code' => 'REQUIRED', 'message' => 'Cancellation reason is required']
            ]);
        }
        
        $result = SF_Invoice::cancel_invoice($id, $data['reason']);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['cancelled' => true], 'Invoice cancelled');
    }
    
    public static function verify_integrity($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_Invoice::verify_integrity($id);
        
        return SF_Response::success($result);
    }
    
    public static function get_activity($request) {
        $id = intval($request->get_param('id'));
        
        $activity = SF_Invoice::get_activity_log($id);
        
        return SF_Response::success($activity);
    }
    
    // =========================================================================
    // PAYMENT ENDPOINTS
    // =========================================================================
    
    public static function list_payments($request) {
        $invoice_id = intval($request->get_param('invoice_id'));
        
        $payments = SF_Invoice::get_payment_history($invoice_id);
        
        return SF_Response::success($payments);
    }
    
    public static function record_payment($request) {
        $invoice_id = intval($request->get_param('invoice_id'));
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|in:cash,transfer,card,pos,cheque,mobile_money,other',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_Invoice::record_payment($invoice_id, $data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Payment recorded');
    }
    
    public static function confirm_payment($request) {
        $payment_id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $result = SF_Invoice::confirm_payment($payment_id, $data);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['confirmed' => true], 'Payment confirmed');
    }
    
    // =========================================================================
    // CREDIT NOTE ENDPOINTS
    // =========================================================================
    
    public static function list_credit_notes($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE cn.tenant_id = %d";
        $params = [$t];
        
        if ($status = $request->get_param('status')) {
            $where .= " AND cn.status = %s";
            $params[] = $status;
        }
        
        if ($invoice_id = $request->get_param('invoice_id')) {
            $where .= " AND cn.invoice_id = %d";
            $params[] = intval($invoice_id);
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_credit_notes cn $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $credit_notes = $wpdb->get_results($wpdb->prepare(
            "SELECT cn.* FROM {$wpdb->prefix}sf_credit_notes cn
             $where ORDER BY cn.credit_note_date DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return SF_Response::paginated($credit_notes, $page, $per_page, (int) $total);
    }
    
    public static function create_credit_note($request) {
        $invoice_id = intval($request->get_param('invoice_id'));
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'reason' => 'required|string|max:1000',
            'type' => 'nullable|in:refund,return,adjustment,discount,goodwill',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $items = $data['items'] ?? [];
        
        $result = SF_Invoice::create_credit_note($invoice_id, $data, $items);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::created($result, 'Credit note created');
    }
    
    public static function get_credit_note($request) {
        $id = intval($request->get_param('id'));
        
        $credit_note = SF_Invoice::get_credit_note($id);
        
        if (!$credit_note) {
            return SF_Response::not_found('Credit note');
        }
        
        return SF_Response::success($credit_note);
    }
    
    public static function issue_credit_note($request) {
        $id = intval($request->get_param('id'));
        
        $result = SF_Invoice::issue_credit_note($id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['issued' => true], 'Credit note issued');
    }
    
    public static function apply_credit_note($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $target_invoice_id = $data['target_invoice_id'] ?? null;
        
        $result = SF_Invoice::apply_credit_note($id, $target_invoice_id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success(['applied' => true], 'Credit note applied');
    }
    
    // =========================================================================
    // REPORT ENDPOINTS
    // =========================================================================
    
    public static function get_summary($request) {
        $period = $request->get_param('period') ?: 'month';
        
        $result = SF_Invoice::get_summary_stats($period);
        
        return SF_Response::success($result);
    }
    
    public static function get_aging_report($request) {
        $result = SF_Invoice::get_aging_report();
        
        return SF_Response::success($result);
    }
    
    public static function get_overdue_invoices($request) {
        $filters = [
            'overdue' => true,
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
        ];
        
        $result = SF_Invoice::list_invoices($filters);
        
        return SF_Response::paginated(
            $result['invoices'],
            $result['page'],
            $result['per_page'],
            $result['total']
        );
    }
    
    // =========================================================================
    // TEMPLATE ENDPOINTS
    // =========================================================================
    
    public static function list_templates($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $type = $request->get_param('type');
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($type) {
            $where .= " AND template_type = %s";
            $params[] = $type;
        }
        
        $templates = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_templates $where ORDER BY is_default DESC, template_name",
            $params
        ));
        
        return SF_Response::success($templates);
    }
    
    public static function create_template($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'template_name' => 'required|string|max:100',
            'template_type' => 'required|in:invoice,proforma,credit_note,delivery,receipt',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_invoice_templates', [
            'tenant_id' => $t,
            'template_name' => sanitize_text_field($data['template_name']),
            'template_type' => $data['template_type'],
            'is_default' => ($data['is_default'] ?? false) ? 1 : 0,
            'logo_url' => esc_url_raw($data['logo_url'] ?? ''),
            'primary_color' => sanitize_hex_color($data['primary_color'] ?? '#1e3a5f'),
            'accent_color' => sanitize_hex_color($data['accent_color'] ?? '#f97316'),
            'header_text' => sanitize_textarea_field($data['header_text'] ?? ''),
            'footer_text' => sanitize_textarea_field($data['footer_text'] ?? ''),
            'terms_and_conditions' => sanitize_textarea_field($data['terms_and_conditions'] ?? ''),
            'payment_instructions' => sanitize_textarea_field($data['payment_instructions'] ?? ''),
            'bank_name' => sanitize_text_field($data['bank_name'] ?? ''),
            'bank_account_name' => sanitize_text_field($data['bank_account_name'] ?? ''),
            'bank_account_number' => sanitize_text_field($data['bank_account_number'] ?? ''),
            'show_logo' => ($data['show_logo'] ?? true) ? 1 : 0,
            'show_tax_breakdown' => ($data['show_tax_breakdown'] ?? true) ? 1 : 0,
            'created_at' => current_time('mysql'),
        ]);
        
        return SF_Response::created(['template_id' => $wpdb->insert_id], 'Template created');
    }
    
    public static function update_template($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $template = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_templates WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$template) {
            return SF_Response::not_found('Template');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = [
            'template_name', 'is_default', 'logo_url', 'primary_color', 'accent_color',
            'header_text', 'footer_text', 'terms_and_conditions', 'payment_instructions',
            'bank_name', 'bank_account_name', 'bank_account_number',
            'show_logo', 'show_tax_breakdown', 'show_payment_qr', 'show_signature_line'
        ];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                if (in_array($field, ['is_default', 'show_logo', 'show_tax_breakdown', 'show_payment_qr', 'show_signature_line'])) {
                    $update[$field] = $data[$field] ? 1 : 0;
                } else {
                    $update[$field] = sanitize_text_field($data[$field]);
                }
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoice_templates', $update, ['id' => $id]);
        
        return SF_Response::success(null, 'Template updated');
    }
    
    public static function get_sequences($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        
        $sequences = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_sequences WHERE tenant_id = %d ORDER BY sequence_type",
            $t
        ));
        
        return SF_Response::success($sequences);
    }
    
    public static function update_sequences($request) {
        global $wpdb;
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        if (!isset($data['sequence_type'])) {
            return SF_Response::validation_error([
                ['field' => 'sequence_type', 'code' => 'REQUIRED', 'message' => 'Sequence type is required']
            ]);
        }
        
        $sequence = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_invoice_sequences WHERE tenant_id = %d AND sequence_type = %s",
            $t, $data['sequence_type']
        ));
        
        if (!$sequence) {
            return SF_Response::not_found('Sequence');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        
        if (isset($data['prefix'])) {
            $update['prefix'] = strtoupper(sanitize_text_field($data['prefix']));
        }
        if (isset($data['number_format'])) {
            $update['number_format'] = sanitize_text_field($data['number_format']);
        }
        if (isset($data['number_padding'])) {
            $update['number_padding'] = max(1, min(10, intval($data['number_padding'])));
        }
        if (isset($data['reset_period'])) {
            $update['reset_period'] = in_array($data['reset_period'], ['never', 'yearly', 'monthly']) 
                ? $data['reset_period'] : 'never';
        }
        
        $wpdb->update($wpdb->prefix . 'sf_invoice_sequences', $update, ['id' => $sequence->id]);
        
        return SF_Response::success(null, 'Sequence updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_Invoice_API', 'register_routes']);
