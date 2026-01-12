<?php
/**
 * SystemForce ERP - COGS & Product Costing API
 * 
 * REST API endpoints for product costing and margin tracking.
 */

if (!defined('ABSPATH')) exit;

class SF_COGS_API {
    
    private static $namespace = 'erp/v1';
    
    /**
     * Register all COGS routes
     */
    public static function register_routes() {
        
        // =========================================================================
        // PRODUCT COSTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/product-costs', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_product_costs'],
            'permission_callback' => SF_Permissions::require_permission('products.read'),
        ]);
        
        register_rest_route(self::$namespace, '/products/(?P<product_id>\d+)/cost', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_product_cost'],
            'permission_callback' => SF_Permissions::require_permission('products.read'),
        ]);
        
        register_rest_route(self::$namespace, '/products/(?P<product_id>\d+)/cost', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'set_product_cost'],
            'permission_callback' => SF_Permissions::require_permission('products.write'),
        ]);
        
        register_rest_route(self::$namespace, '/products/(?P<product_id>\d+)/cost/history', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_cost_history'],
            'permission_callback' => SF_Permissions::require_permission('products.read'),
        ]);
        
        register_rest_route(self::$namespace, '/products/(?P<product_id>\d+)/selling-price', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_selling_price'],
            'permission_callback' => SF_Permissions::require_permission('products.write'),
        ]);
        
        register_rest_route(self::$namespace, '/product-costs/bulk', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'bulk_update_costs'],
            'permission_callback' => SF_Permissions::require_permission('products.write'),
        ]);
        
        // =========================================================================
        // COGS TRANSACTIONS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cogs/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_cogs_transactions'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/book/(?P<order_id>\d+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'book_order_cogs'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/return/(?P<order_id>\d+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'book_return_cogs'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // MARGINS & REPORTS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cogs/margins/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_margin_summary'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/margins/products', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_product_margins'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/margins/channels', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_channel_margins'],
            'permission_callback' => SF_Permissions::require_permission('finance.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/channels/(?P<channel>[a-z_]+)/ad-spend', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'update_channel_ad_spend'],
            'permission_callback' => SF_Permissions::require_permission('finance.write'),
        ]);
        
        // =========================================================================
        // INVENTORY VALUATION
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cogs/inventory-valuation', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_inventory_valuation'],
            'permission_callback' => SF_Permissions::require_permission('inventory.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/inventory-valuation/calculate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'calculate_inventory_valuation'],
            'permission_callback' => SF_Permissions::require_permission('inventory.write'),
        ]);
        
        // =========================================================================
        // SUPPLIERS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/suppliers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_suppliers'],
            'permission_callback' => SF_Permissions::require_permission('products.read'),
        ]);
        
        register_rest_route(self::$namespace, '/suppliers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_supplier'],
            'permission_callback' => SF_Permissions::require_permission('products.write'),
        ]);
        
        register_rest_route(self::$namespace, '/suppliers/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_supplier'],
            'permission_callback' => SF_Permissions::require_permission('products.read'),
        ]);
        
        register_rest_route(self::$namespace, '/suppliers/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_supplier'],
            'permission_callback' => SF_Permissions::require_permission('products.write'),
        ]);
        
        // =========================================================================
        // SETTINGS
        // =========================================================================
        
        register_rest_route(self::$namespace, '/cogs/settings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.read'),
        ]);
        
        register_rest_route(self::$namespace, '/cogs/settings', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_settings'],
            'permission_callback' => SF_Permissions::require_permission('settings.write'),
        ]);
    }
    
    // =========================================================================
    // PRODUCT COST ENDPOINTS
    // =========================================================================
    
    public static function list_product_costs($request) {
        $filters = [
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'supplier_id' => $request->get_param('supplier_id'),
            'search' => $request->get_param('search'),
            'min_margin' => $request->get_param('min_margin'),
            'max_margin' => $request->get_param('max_margin'),
            'order_by' => $request->get_param('order_by'),
            'order_dir' => $request->get_param('order_dir'),
        ];
        
        $result = SF_COGS::list_product_costs($filters);
        
        return SF_Response::paginated(
            $result['costs'],
            $result['page'],
            $result['per_page'],
            $result['total']
        );
    }
    
    public static function get_product_cost($request) {
        $product_id = intval($request->get_param('product_id'));
        $variant_id = $request->get_param('variant_id') ? intval($request->get_param('variant_id')) : null;
        
        $cost = SF_COGS::get_product_cost($product_id, $variant_id);
        
        if (!$cost) {
            return SF_Response::success([
                'product_id' => $product_id,
                'has_cost_structure' => false,
                'message' => 'No cost structure defined for this product',
            ]);
        }
        
        return SF_Response::success($cost);
    }
    
    public static function set_product_cost($request) {
        $product_id = intval($request->get_param('product_id'));
        $data = $request->get_json_params();
        $variant_id = isset($data['variant_id']) ? intval($data['variant_id']) : null;
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $result = SF_COGS::set_product_cost($product_id, $data, $variant_id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'Product cost updated');
    }
    
    public static function get_cost_history($request) {
        $product_id = intval($request->get_param('product_id'));
        $variant_id = $request->get_param('variant_id') ? intval($request->get_param('variant_id')) : null;
        
        $history = SF_COGS::get_cost_history($product_id, $variant_id);
        
        return SF_Response::success($history);
    }
    
    public static function update_selling_price($request) {
        $product_id = intval($request->get_param('product_id'));
        $data = $request->get_json_params();
        $variant_id = isset($data['variant_id']) ? intval($data['variant_id']) : null;
        
        if (!isset($data['selling_price'])) {
            return SF_Response::validation_error([
                ['field' => 'selling_price', 'code' => 'REQUIRED', 'message' => 'Selling price is required']
            ]);
        }
        
        $result = SF_COGS::update_selling_price($product_id, floatval($data['selling_price']), $variant_id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'Selling price updated');
    }
    
    public static function bulk_update_costs($request) {
        $data = $request->get_json_params();
        
        if (!isset($data['products']) || !is_array($data['products'])) {
            return SF_Response::validation_error([
                ['field' => 'products', 'code' => 'REQUIRED', 'message' => 'Products array is required']
            ]);
        }
        
        $results = [];
        $errors = [];
        
        foreach ($data['products'] as $product) {
            if (!isset($product['product_id'])) {
                $errors[] = 'Missing product_id';
                continue;
            }
            
            $result = SF_COGS::set_product_cost(
                intval($product['product_id']),
                $product,
                isset($product['variant_id']) ? intval($product['variant_id']) : null
            );
            
            if (is_wp_error($result)) {
                $errors[] = "Product {$product['product_id']}: " . $result->get_error_message();
            } else {
                $results[] = $result;
            }
        }
        
        return SF_Response::success([
            'updated' => count($results),
            'errors' => $errors,
        ], count($results) . ' products updated');
    }
    
    // =========================================================================
    // COGS TRANSACTION ENDPOINTS
    // =========================================================================
    
    public static function list_cogs_transactions($request) {
        $filters = [
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'date_from' => $request->get_param('date_from'),
            'date_to' => $request->get_param('date_to'),
            'product_id' => $request->get_param('product_id'),
            'sales_channel' => $request->get_param('sales_channel'),
            'transaction_type' => $request->get_param('transaction_type'),
        ];
        
        $result = SF_COGS::list_cogs_transactions($filters);
        
        return SF_Response::paginated(
            $result['transactions'],
            $result['page'],
            $result['per_page'],
            $result['total']
        );
    }
    
    public static function book_order_cogs($request) {
        $order_id = intval($request->get_param('order_id'));
        
        $result = SF_COGS::book_sale_cogs($order_id);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'COGS booked for order');
    }
    
    public static function book_return_cogs($request) {
        $order_id = intval($request->get_param('order_id'));
        $data = $request->get_json_params();
        
        $items = $data['items'] ?? null;
        
        $result = SF_COGS::book_return_cogs($order_id, $items);
        
        if (is_wp_error($result)) {
            return SF_Response::error($result->get_error_code(), $result->get_error_message(), 400);
        }
        
        return SF_Response::success($result, 'Return COGS booked');
    }
    
    // =========================================================================
    // MARGIN REPORT ENDPOINTS
    // =========================================================================
    
    public static function get_margin_summary($request) {
        $period = $request->get_param('period') ?: 'month';
        
        $result = SF_COGS::get_margin_summary($period);
        
        return SF_Response::success($result);
    }
    
    public static function get_product_margins($request) {
        $filters = [
            'date_from' => $request->get_param('date_from'),
            'date_to' => $request->get_param('date_to'),
        ];
        
        $result = SF_COGS::get_product_margins($filters);
        
        return SF_Response::success($result);
    }
    
    public static function get_channel_margins($request) {
        $period = $request->get_param('period') ?: 'month';
        
        $result = SF_COGS::get_channel_margins($period);
        
        return SF_Response::success($result);
    }
    
    public static function update_channel_ad_spend($request) {
        $channel = $request->get_param('channel');
        $data = $request->get_json_params();
        
        if (!isset($data['amount'])) {
            return SF_Response::validation_error([
                ['field' => 'amount', 'code' => 'REQUIRED', 'message' => 'Ad spend amount is required']
            ]);
        }
        
        $date = $data['date'] ?? date('Y-m-d');
        
        SF_COGS::update_channel_ad_spend($channel, floatval($data['amount']), $date);
        
        return SF_Response::success(null, 'Ad spend updated for ' . $channel);
    }
    
    // =========================================================================
    // INVENTORY VALUATION ENDPOINTS
    // =========================================================================
    
    public static function get_inventory_valuation($request) {
        $date = $request->get_param('date');
        
        $result = SF_COGS::get_inventory_valuation($date);
        
        return SF_Response::success($result);
    }
    
    public static function calculate_inventory_valuation($request) {
        $result = SF_COGS::calculate_inventory_valuation();
        
        return SF_Response::success($result, 'Inventory valuation calculated');
    }
    
    // =========================================================================
    // SUPPLIER ENDPOINTS
    // =========================================================================
    
    public static function list_suppliers($request) {
        $filters = [
            'search' => $request->get_param('search'),
            'include_inactive' => $request->get_param('include_inactive') === 'true',
        ];
        
        $suppliers = SF_COGS::list_suppliers($filters);
        
        return SF_Response::success($suppliers);
    }
    
    public static function create_supplier($request) {
        $data = $request->get_json_params();
        
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'supplier_name' => 'required|string|max:255',
            'email' => 'nullable|email',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $id = SF_COGS::create_supplier($data);
        
        return SF_Response::created(['supplier_id' => $id], 'Supplier created');
    }
    
    public static function get_supplier($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        
        $supplier = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_suppliers WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$supplier) {
            return SF_Response::not_found('Supplier');
        }
        
        // Get products from this supplier
        $supplier->products = $wpdb->get_results($wpdb->prepare(
            "SELECT pc.*, p.name as product_name
             FROM {$wpdb->prefix}sf_product_costs pc
             LEFT JOIN {$wpdb->prefix}sf_products p ON pc.product_id = p.id
             WHERE pc.supplier_id = %d AND pc.is_current = 1",
            $id
        ));
        
        return SF_Response::success($supplier);
    }
    
    public static function update_supplier($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = SF_API::get_tenant_id();
        $data = $request->get_json_params();
        
        $supplier = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_suppliers WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$supplier) {
            return SF_Response::not_found('Supplier');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = [
            'supplier_name', 'contact_person', 'email', 'phone', 'address',
            'city', 'country', 'payment_terms', 'currency', 'tax_id',
            'lead_time_days', 'minimum_order', 'is_active', 'notes'
        ];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                if ($field === 'is_active') {
                    $update[$field] = $data[$field] ? 1 : 0;
                } elseif (in_array($field, ['lead_time_days', 'minimum_order'])) {
                    $update[$field] = floatval($data[$field]);
                } else {
                    $update[$field] = sanitize_text_field($data[$field]);
                }
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_suppliers', $update, ['id' => $id]);
        
        return SF_Response::success(null, 'Supplier updated');
    }
    
    // =========================================================================
    // SETTINGS ENDPOINTS
    // =========================================================================
    
    public static function get_settings($request) {
        $settings = SF_COGS::get_all_settings();
        
        return SF_Response::success($settings);
    }
    
    public static function update_settings($request) {
        $data = $request->get_json_params();
        
        $allowed = [
            'default_costing_method', 'auto_book_cogs', 'cogs_account_id',
            'inventory_account_id', 'default_packaging_cost', 'default_handling_cost',
            'track_channel_margins', 'sales_channels'
        ];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                SF_COGS::set_setting($key, $value);
            }
        }
        
        return SF_Response::success(null, 'Settings updated');
    }
}

// Register routes
add_action('rest_api_init', ['SF_COGS_API', 'register_routes']);
