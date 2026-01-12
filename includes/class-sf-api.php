<?php
/**
 * SystemForce ERP REST API - Multi-Tenant
 * 
 * Complete REST API with 69+ endpoints for React frontend
 * 
 * Namespaces:
 * - /wp-json/systemforce/v1/ (legacy, maintained for backward compatibility)
 * - /wp-json/erp/v1/ (new standardized API per API contract)
 * 
 * All endpoints enforce tenant isolation
 * 
 * @package SystemForce_ERP
 * @version 4.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_API {
    
    private static $namespace = 'systemforce/v1';
    private static $namespace_v2 = 'erp/v1';
    
    public static function register_routes() {
        
        // Register routes on both namespaces
        self::register_auth_routes();
        self::register_core_routes();
        self::register_extended_routes();
        
        // Enable CORS
        add_filter('rest_pre_serve_request', array(__CLASS__, 'handle_cors'), 15);
    }
    
    /**
     * Register authentication routes on both namespaces
     */
    private static function register_auth_routes() {
        $namespaces = [self::$namespace, self::$namespace_v2];
        
        foreach ($namespaces as $ns) {
            // ========== AUTH ENDPOINTS ==========
            // POST /auth/login - User login with JWT
            register_rest_route($ns, '/auth/login', array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'login'),
                'permission_callback' => '__return_true',
                'args' => array(
                    'username' => array('required' => true, 'type' => 'string'),
                    'password' => array('required' => true, 'type' => 'string'),
                    'remember_me' => array('required' => false, 'type' => 'boolean', 'default' => false),
                ),
            ));
            
            // POST /auth/refresh - Refresh access token
            register_rest_route($ns, '/auth/refresh', array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'refresh_token'),
                'permission_callback' => '__return_true',
            ));
            
            // POST /auth/logout - User logout
            register_rest_route($ns, '/auth/logout', array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'logout'),
                'permission_callback' => array(__CLASS__, 'check_auth'),
            ));
            
            // GET /auth/me - Get current user profile
            register_rest_route($ns, '/auth/me', array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'get_me'),
                'permission_callback' => array(__CLASS__, 'check_auth'),
            ));
            
            // Legacy profile endpoint (backward compatibility)
            register_rest_route($ns, '/auth/profile', array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'get_profile'),
                'permission_callback' => array(__CLASS__, 'check_auth'),
            ));
        }
    }
    
    /**
     * Register core resource routes
     */
    private static function register_core_routes() {
        register_rest_route(self::$namespace, '/tenant', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'get_tenant'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/tenant/settings', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'get_tenant_settings'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'update_tenant_settings'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/tenant/stats', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'get_tenant_stats'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/tenant/switch/(?P<id>\d+)', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'switch_tenant'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== DASHBOARD (2 endpoints) ==========
        register_rest_route(self::$namespace, '/dashboard/stats', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'get_dashboard_stats'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/dashboard/activity', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'get_recent_activity'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== DA (8 endpoints) ==========
        register_rest_route(self::$namespace, '/da/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/deliveries', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_deliveries'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/deliveries/(?P<id>\d+)', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_delivery'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/deliveries/(?P<id>\d+)/status', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'da_update_status'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/trip/start', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'da_start_trip'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/trip/(?P<id>\d+)/end', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'da_end_trip'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/trips', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_trips'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/earnings', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_earnings'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== TELESALES (8 endpoints) ==========
        register_rest_route(self::$namespace, '/telesales/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/orders', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_get_orders'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'telesales_create_order'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/telesales/customers', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_get_customers'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/customers/(?P<id>\d+)', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_get_customer'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/dsr', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_get_dsr'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/calls', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'telesales_log_call'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/products', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_get_products'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== INVENTORY (6 endpoints) ==========
        register_rest_route(self::$namespace, '/inventory/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/stock', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_get_stock'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/receive', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'inventory_receive'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/dispatch', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'inventory_dispatch'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/movements', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_get_movements'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/low-stock', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_get_low_stock'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== AUDITOR (5 endpoints) ==========
        register_rest_route(self::$namespace, '/audits/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'auditor_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/audits', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'auditor_get_audits'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'auditor_create_audit'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/audits/discrepancies', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'auditor_get_discrepancies'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/audits/discrepancies/(?P<id>\d+)/resolve', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auditor_resolve'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== LOGISTICS (6 endpoints) ==========
        register_rest_route(self::$namespace, '/logistics/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'logistics_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/logistics/routes', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'logistics_get_routes'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'logistics_create_route'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/logistics/routes/(?P<id>\d+)/assign', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'logistics_assign_da'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/logistics/das', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'logistics_get_das'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/logistics/pending-orders', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'logistics_get_pending'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== ACCOUNTANT (5 endpoints) ==========
        register_rest_route(self::$namespace, '/accountant/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/payments/pending', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_get_pending'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/payments/(?P<id>\d+)/process', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'accountant_process'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/recoveries', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_get_recoveries'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/reconciliation', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_reconciliation'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== CEO (6 endpoints) ==========
        register_rest_route(self::$namespace, '/ceo/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'ceo_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/ceo/revenue', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'ceo_get_revenue'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/ceo/kpis', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'ceo_get_kpis'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/ceo/alerts', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'ceo_get_alerts'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/ceo/approvals', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'ceo_get_approvals'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/ceo/approve/(?P<type>[a-z_]+)/(?P<id>\d+)', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'ceo_approve'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== GM (4 endpoints) ==========
        register_rest_route(self::$namespace, '/gm/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'gm_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/gm/operations', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'gm_get_operations'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/gm/staff', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'gm_get_staff'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/gm/escalations', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'gm_get_escalations'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== ADMIN (7 endpoints) ==========
        register_rest_route(self::$namespace, '/admin/users', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'admin_get_users'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'admin_create_user'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/admin/users/(?P<id>\d+)', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'admin_get_user'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'admin_update_user'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'DELETE', 'callback' => array(__CLASS__, 'admin_delete_user'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/admin/settings', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'admin_get_settings'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'admin_update_settings'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        
        // ========== MARKETING (4 endpoints) ==========
        register_rest_route(self::$namespace, '/marketing/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'marketing_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/marketing/lead-sources', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'marketing_get_sources'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/marketing/campaigns', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'marketing_get_campaigns'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/marketing/roi', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'marketing_get_roi'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== HR (5 endpoints) ==========
        register_rest_route(self::$namespace, '/hr/dashboard', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'hr_dashboard'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/employees', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'hr_get_employees'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/attendance', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'hr_get_attendance'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/leave-requests', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'hr_get_leave'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/payroll', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'hr_get_payroll'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== WEBHOOKS (8 endpoints) - External Form Integration ==========
        // Public endpoint - receives data from any form builder (no auth required)
        register_rest_route(self::$namespace, '/webhook/(?P<code>[a-zA-Z0-9\-]+)', array(
            'methods' => 'POST', 
            'callback' => array(__CLASS__, 'webhook_receive'), 
            'permission_callback' => '__return_true'));
        
        // Tracker connection endpoint (from tenant's Form Tracker plugin)
        register_rest_route(self::$namespace, '/webhook/(?P<code>[a-zA-Z0-9\-]+)/connect', array(
            'methods' => 'POST', 
            'callback' => array(__CLASS__, 'webhook_tracker_connect'), 
            'permission_callback' => '__return_true'));
        
        // Tracker heartbeat endpoint
        register_rest_route(self::$namespace, '/webhook/(?P<code>[a-zA-Z0-9\-]+)/heartbeat', array(
            'methods' => 'POST', 
            'callback' => array(__CLASS__, 'webhook_tracker_heartbeat'), 
            'permission_callback' => '__return_true'));
        
        // Get connected sites (for CEO/Admin)
        register_rest_route(self::$namespace, '/webhooks/connected-sites', array(
            'methods' => 'GET', 
            'callback' => array(__CLASS__, 'webhook_get_connected_sites'), 
            'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // =====================================================
        // ADMIN DASHBOARD & MONITORING
        // =====================================================
        SF_Admin_Dashboard::register_routes(self::$namespace);
        
        // =====================================================
        // INSIGHTS & ANALYTICS
        // =====================================================
        SF_Insights::register_routes(self::$namespace);
        
        // Authenticated endpoints for managing webhooks
        register_rest_route(self::$namespace, '/webhooks/settings', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'webhook_get_settings'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'webhook_update_settings'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        
        register_rest_route(self::$namespace, '/webhooks/regenerate-key', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'webhook_regenerate_key'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        register_rest_route(self::$namespace, '/webhooks/logs', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'webhook_get_logs'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // Partial leads management
        register_rest_route(self::$namespace, '/partial-leads', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'partial_leads_list'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        register_rest_route(self::$namespace, '/partial-leads/stats', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'partial_leads_stats'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        register_rest_route(self::$namespace, '/partial-leads/(?P<id>\d+)', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'partial_lead_get'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'partial_lead_update'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'DELETE', 'callback' => array(__CLASS__, 'partial_lead_delete'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        
        register_rest_route(self::$namespace, '/partial-leads/(?P<id>\d+)/convert', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'partial_lead_convert'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== ORDERS API (15 endpoints) ==========
        register_rest_route(self::$namespace, '/orders', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'orders_list'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'orders_create'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/orders/(?P<id>\d+)', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'orders_get'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'orders_update'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'DELETE', 'callback' => array(__CLASS__, 'orders_delete'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/orders/(?P<id>\d+)/status', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'orders_update_status'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/(?P<id>\d+)/history', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'orders_get_history'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/(?P<id>\d+)/timeline', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'orders_get_timeline'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/(?P<id>\d+)/notes', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'orders_get_notes'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'orders_add_note'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/orders/bulk-assign', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'orders_bulk_assign'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/bulk-status', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'orders_bulk_status'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/bulk-cancel', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'orders_bulk_cancel'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/export', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'orders_export'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/orders/batch-print', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'orders_batch_print'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== PRODUCTS API (5 endpoints) ==========
        register_rest_route(self::$namespace, '/products', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'products_list'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'products_create'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/products/(?P<id>\d+)', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'products_get'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'products_update'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'DELETE', 'callback' => array(__CLASS__, 'products_delete'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        
        // ========== NOTIFICATIONS API (6 endpoints) ==========
        register_rest_route(self::$namespace, '/notifications', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'notifications_list'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/notifications/unread-count', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'notifications_unread_count'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/notifications/(?P<id>\d+)/read', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'notifications_mark_read'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/notifications/mark-all-read', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'notifications_mark_all_read'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/notifications/(?P<id>\d+)', array(
            'methods' => 'DELETE', 'callback' => array(__CLASS__, 'notifications_delete'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/notifications/clear', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'notifications_clear'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== EXTENDED AUTH (6 endpoints) ==========
        register_rest_route(self::$namespace, '/auth/register', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auth_register'), 'permission_callback' => '__return_true'));
        register_rest_route(self::$namespace, '/auth/check-availability', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auth_check_availability'), 'permission_callback' => '__return_true'));
        register_rest_route(self::$namespace, '/auth/forgot-password', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auth_forgot_password'), 'permission_callback' => '__return_true'));
        register_rest_route(self::$namespace, '/auth/reset-password', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auth_reset_password'), 'permission_callback' => '__return_true'));
        register_rest_route(self::$namespace, '/auth/change-password', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auth_change_password'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/auth/avatar', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'auth_upload_avatar'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== DASHBOARD EXTENDED (2 endpoints) ==========
        register_rest_route(self::$namespace, '/dashboard/command-center', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'dashboard_command_center'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/dashboard/alerts', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'dashboard_alerts'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== DA EXTENDED (17 endpoints) ==========
        register_rest_route(self::$namespace, '/da/stock', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_stock'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/inventory', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_inventory'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/inventory/history', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_inventory_history'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'da_record_movement'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/da/inventory/returns', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'da_record_returns'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/stock-photos/current', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_stock_photos_current'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/stock-photos', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'da_submit_stock_photos'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/stock-photos/history', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_stock_photos_history'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/audits', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_audits'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'da_submit_audit'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/da/bank-details', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_bank_details'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'da_save_bank_details'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/da/notifications', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_notifications'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/payouts/me', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_my_payouts'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/profile', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_profile'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/stats/summary', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_stats_summary'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/dsr/me', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'da_get_my_dsr'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/da/location', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'da_update_location'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== REPORTS API (8 endpoints) ==========
        register_rest_route(self::$namespace, '/reports/dsr', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_dsr'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/dsr/export', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_dsr_export'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/revenue', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_revenue'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/orders', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_orders'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/staff-performance', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_staff_performance'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/patterns', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_patterns'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/patterns/alerts', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_pattern_alerts'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/reports/analytics', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'reports_analytics'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== INVENTORY EXTENDED (10 endpoints) ==========
        register_rest_route(self::$namespace, '/inventory/pending-confirmations', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_pending_confirmations'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/da-accountability', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_da_accountability'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/da-accountability/(?P<id>\d+)', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_da_accountability_detail'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/accountability-alerts', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_accountability_alerts'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/transfers/sla-tracker', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_sla_tracker'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/transfers/(?P<id>\d+)/sla-detail', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_sla_detail'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/transfers/bottleneck-report', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_bottleneck_report'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/variance-investigations', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'inventory_variance_investigations'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/transfers/(?P<id>\d+)/remind', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'inventory_send_reminder'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/inventory/transfers/(?P<id>\d+)/escalate', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'inventory_escalate'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== ACCOUNTANT EXTENDED (7 endpoints) ==========
        register_rest_route(self::$namespace, '/accountant/payouts', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_get_payouts'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'accountant_create_payout'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/accountant/payouts/(?P<id>\d+)', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_get_payout'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/da-balances', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_da_balances'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/remittances', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_remittances'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/orders/unpaid', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_unpaid_orders'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/accountant/payments', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'accountant_payments'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== HR EXTENDED (5 endpoints) ==========
        register_rest_route(self::$namespace, '/hr/employees', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'hr_create_employee'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/employees/(?P<id>\d+)', array(
            'methods' => 'PUT', 'callback' => array(__CLASS__, 'hr_update_employee'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/attendance/summary', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'hr_attendance_summary'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/leave-requests/(?P<id>\d+)/approve', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'hr_approve_leave'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/hr/leave-requests/(?P<id>\d+)/reject', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'hr_reject_leave'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== ADMIN EXTENDED (5 endpoints) ==========
        register_rest_route(self::$namespace, '/admin/zones', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'admin_get_zones'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'admin_create_zone'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/admin/zones/(?P<id>\d+)', array(
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'admin_update_zone'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'DELETE', 'callback' => array(__CLASS__, 'admin_delete_zone'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/admin/activity-log', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'admin_activity_log'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/admin/activity-log/export', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'admin_activity_log_export'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== GM EXTENDED (1 endpoint) ==========
        register_rest_route(self::$namespace, '/gm/performance', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'gm_performance'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== TELESALES EXTENDED (7 endpoints) ==========
        register_rest_route(self::$namespace, '/telesales/packages', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_get_packages'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'telesales_create_package'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/telesales/follow-ups', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_follow_ups'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/check-duplicates', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'telesales_check_duplicates'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/telesales/whatsapp/send', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'telesales_send_whatsapp'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== SETTINGS API (8 endpoints) ==========
        register_rest_route(self::$namespace, '/settings/accountability', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'settings_get_accountability'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'settings_update_accountability'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/settings/pending-confirmation-rules', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'settings_get_confirmation_rules'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'settings_update_confirmation_rules'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/settings/transfer-sla', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'settings_get_transfer_sla'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'settings_update_transfer_sla'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/settings/transfer-sla/audit-log', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'settings_transfer_sla_audit'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/settings/webhooks', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'settings_get_webhooks'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== COMMISSION API (6 endpoints) ==========
        register_rest_route(self::$namespace, '/commission/me/current', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'commission_current'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/commission/me/history', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'commission_history'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/commission/reports', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'commission_reports'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/commission/summary', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'commission_summary'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/commission/settings', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'commission_get_settings'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'commission_update_settings'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        
        // ========== PRODUCTIVITY API (6 endpoints) ==========
        register_rest_route(self::$namespace, '/productivity/me/stats', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'productivity_my_stats'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/productivity/me/daily', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'productivity_my_daily'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/productivity/live-users', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'productivity_live_users'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/productivity/daily-summary', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'productivity_daily_summary'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/productivity/gaming-flags', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'productivity_gaming_flags'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/productivity/stats', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'productivity_stats'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== RETURNS API (2 endpoints) ==========
        register_rest_route(self::$namespace, '/returns', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'returns_list'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        register_rest_route(self::$namespace, '/returns/(?P<id>\d+)/process', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'returns_process'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== CUSTOMERS API (3 endpoints) ==========
        register_rest_route(self::$namespace, '/customers', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'customers_list'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'customers_create'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/customers/(?P<id>\d+)', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'customers_get'), 'permission_callback' => array(__CLASS__, 'check_auth')),
            array('methods' => 'PUT', 'callback' => array(__CLASS__, 'customers_update'), 'permission_callback' => array(__CLASS__, 'check_auth'))));
        register_rest_route(self::$namespace, '/customers/(?P<id>\d+)/calls', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'customers_get_calls'), 'permission_callback' => array(__CLASS__, 'check_auth')));
        
        // ========== HEALTH CHECK ==========
        register_rest_route(self::$namespace, '/health', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'health_check'), 'permission_callback' => '__return_true'));
        
        // Enable CORS
        add_filter('rest_pre_serve_request', array(__CLASS__, 'handle_cors'), 15);
    }
    
    // ==================== CORS & AUTH ====================
    
    /**
     * Handle CORS for all *.systemforce.ng subdomains
     * 
     * Allows:
     * - https://systemforce.ng
     * - https://*.systemforce.ng (any subdomain)
     * - http://localhost:5173 (dev)
     * - http://localhost:3000 (dev)
     */
    public static function handle_cors($value) {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        // Check if origin is allowed
        $is_allowed = false;
        
        // Allow all *.systemforce.ng subdomains (including root domain)
        if (preg_match('/^https?:\/\/([a-z0-9\-]+\.)?systemforce\.ng$/', $origin)) {
            $is_allowed = true;
        }
        
        // Allow localhost for development
        $dev_origins = apply_filters('sf_erp_cors_dev_origins', [
            'http://localhost:5173',
            'http://localhost:3000',
            'http://127.0.0.1:5173',
            'http://127.0.0.1:3000',
        ]);
        
        if (in_array($origin, $dev_origins)) {
            $is_allowed = true;
        }
        
        // Apply custom filter for additional origins
        $is_allowed = apply_filters('sf_erp_cors_is_allowed', $is_allowed, $origin);
        
        if ($is_allowed && !empty($origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, X-Tenant-ID, X-Request-ID, X-WP-Nonce, X-Idempotency-Key');
            header('Access-Control-Expose-Headers: X-Request-ID, X-RateLimit-Limit, X-RateLimit-Remaining, X-API-Version');
            header('Access-Control-Max-Age: 86400');
        }
        
        return $value;
    }
    
    /**
     * Handle preflight OPTIONS requests early
     */
    public static function handle_preflight() {
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            
            // Check if origin matches *.systemforce.ng
            if (preg_match('/^https?:\/\/([a-z0-9\-]+\.)?systemforce\.ng$/', $origin)) {
                header('Access-Control-Allow-Origin: ' . $origin);
                header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
                header('Access-Control-Allow-Credentials: true');
                header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, X-Tenant-ID, X-Request-ID, X-WP-Nonce, X-Idempotency-Key');
                header('Access-Control-Max-Age: 86400');
                http_response_code(200);
                exit;
            }
        }
    }
    
    /**
     * Generate JWT token using new JWT class
     * Backward compatible: generates single token (access token functionality)
     */
    private static function generate_jwt($user_id, $tenant_id) {
        return SF_JWT::create_access_token($user_id, $tenant_id);
    }
    
    /**
     * Generate both access and refresh tokens
     */
    private static function generate_token_pair($user_id, $tenant_id, $remember_me = false) {
        $session_id = 'sess_' . bin2hex(random_bytes(16));
        $token_family = 'fam_' . bin2hex(random_bytes(12));
        
        $access_token = SF_JWT::create_access_token($user_id, $tenant_id, ['session_id' => $session_id]);
        $refresh_token = SF_JWT::create_refresh_token($user_id, $session_id, $token_family, $remember_me);
        
        // Store session
        self::store_session($user_id, $tenant_id, $session_id, $token_family, $refresh_token, $remember_me);
        
        return [
            'access_token' => $access_token,
            'refresh_token' => $refresh_token,
            'expires_in' => SF_JWT::get_access_token_expiry(),
            'session_id' => $session_id,
        ];
    }
    
    /**
     * Store session in database
     */
    private static function store_session($user_id, $tenant_id, $session_id, $token_family, $refresh_token, $remember_me) {
        global $wpdb;
        
        $expiry = SF_JWT::get_refresh_token_expiry($remember_me);
        
        $wpdb->insert($wpdb->prefix . 'sf_sessions', [
            'session_id' => $session_id,
            'user_id' => $user_id,
            'tenant_id' => $tenant_id,
            'token_family' => $token_family,
            'refresh_token_hash' => hash('sha256', $refresh_token),
            'device_info' => json_encode([
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'ip' => self::get_client_ip(),
            ]),
            'ip_address' => self::get_client_ip(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'last_active_at' => current_time('mysql'),
            'expires_at' => date('Y-m-d H:i:s', time() + $expiry),
            'created_at' => current_time('mysql'),
        ]);
    }
    
    /**
     * Get client IP address
     */
    private static function get_client_ip() {
        $keys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }
    
    /**
     * Validate JWT token - now uses new JWT class
     */
    private static function validate_jwt($token) {
        $result = SF_JWT::validate($token);
        
        if (is_wp_error($result)) {
            return false;
        }
        
        // Convert to legacy format for backward compatibility
        return [
            'user_id' => $result['user_id'] ?? $result['sub'],
            'tenant_id' => $result['tenant_id'] ?? 1,
            'exp' => $result['exp'],
            'roles' => $result['roles'] ?? [],
            'permissions' => $result['permissions'] ?? [],
            'session_id' => $result['session_id'] ?? null,
        ];
    }
    
    /**
     * Check authentication - backward compatible
     */
    public static function check_auth($request) {
        $auth = $request->get_header('Authorization');
        if (!$auth || strpos($auth, 'Bearer ') !== 0) return false;
        
        $data = self::validate_jwt(substr($auth, 7));
        if (!$data) return false;
        
        wp_set_current_user($data['user_id']);
        
        // Store context for this request
        $GLOBALS['sf_current_tenant_id'] = $data['tenant_id'] ?? SF_Database::get_current_tenant_id();
        $GLOBALS['sf_current_user_permissions'] = $data['permissions'] ?? [];
        $GLOBALS['sf_current_session_id'] = $data['session_id'] ?? null;
        
        // Also set _auth param for new-style handlers
        $request->set_param('_auth', [
            'user_id' => (int) $data['user_id'],
            'tenant_id' => (int) $data['tenant_id'],
            'roles' => $data['roles'] ?? [],
            'permissions' => $data['permissions'] ?? [],
            'session_id' => $data['session_id'] ?? null,
        ]);
        
        return true;
    }
    
    private static function tenant_id() {
        return $GLOBALS['sf_current_tenant_id'] ?? SF_Database::get_current_tenant_id() ?? 1;
    }
    
    // ==================== AUTH ENDPOINTS ====================
    
    /**
     * Login endpoint - supports both legacy and new response formats
     */
    public static function login($request) {
        // Validate input
        $validator = new SF_Validator();
        $is_valid = $validator->validate($request->get_params(), [
            'username' => 'required|string',
            'password' => 'required|string|min:4',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $username = sanitize_text_field($request->get_param('username'));
        $password = $request->get_param('password');
        $remember_me = (bool) $request->get_param('remember_me');
        
        // Rate limiting check
        $rate_key = 'sf_login_' . md5($username);
        $attempts = get_transient($rate_key) ?: 0;
        if ($attempts >= 5) {
            return SF_Response::rate_limited(300);
        }
        
        // Authenticate
        $user = wp_authenticate($username, $password);
        
        if (is_wp_error($user)) {
            set_transient($rate_key, $attempts + 1, 300);
            return SF_Response::error(
                'INVALID_CREDENTIALS',
                'Invalid username or password',
                401
            );
        }
        
        // Clear rate limit on success
        delete_transient($rate_key);
        
        global $wpdb;
        
        // Get user's primary tenant
        $tenant_user = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenant_users WHERE user_id = %d AND status = 'active' ORDER BY is_owner DESC LIMIT 1",
            $user->ID
        ));
        
        $tenant_id = $tenant_user ? $tenant_user->tenant_id : 1;
        $tenant = SF_Tenant::get($tenant_id);
        
        // Check tenant status
        if ($tenant && $tenant->status !== 'active' && $tenant->status !== 'trial') {
            return SF_Response::error(
                'TENANT_INACTIVE',
                'Your organization account is suspended',
                403
            );
        }
        
        // Update last active
        SF_Tenant::update_user_activity($tenant_id, $user->ID);
        SF_Audit::log('user_login', "User logged in", $user->ID, $tenant_id);
        
        // Get all user's tenants
        $tenants = SF_Tenant::get_user_tenants($user->ID);
        
        // Generate tokens
        $tokens = self::generate_token_pair($user->ID, $tenant_id, $remember_me);
        
        // Get user permissions
        $permissions = SF_Permissions::get_user_permissions($user->ID, $tenant_id);
        
        // Build response data
        $response_data = [
            'access_token' => $tokens['access_token'],
            'token_type' => 'Bearer',
            'expires_in' => $tokens['expires_in'],
            // Legacy field for backward compatibility
            'token' => $tokens['access_token'],
            'user' => [
                'id' => $user->ID,
                'username' => $user->user_login,
                'email' => $user->user_email,
                'display_name' => $user->display_name,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'avatar_url' => get_avatar_url($user->ID),
                'roles' => array_values($user->roles),
                'permissions' => $permissions,
                'is_admin' => in_array('administrator', $user->roles),
                'tenant_id' => $tenant_id,
            ],
            'tenant' => $tenant ? [
                'id' => (int) $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'currency' => $tenant->currency ?: 'NGN',
                'timezone' => $tenant->timezone ?: 'Africa/Lagos',
                'plan' => $tenant->plan ?: 'starter',
            ] : null,
            // Legacy field
            'merchant_config' => $tenant ? [
                'id' => (int) $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'logo_url' => $tenant->logo_url,
                'primary_color' => $tenant->primary_color ?: '#f97316',
                'secondary_color' => $tenant->secondary_color ?: '#1e3a5f',
                'currency' => $tenant->currency ?: 'NGN',
            ] : null,
            'available_tenants' => array_map(function($t) {
                return ['id' => (int) $t->id, 'name' => $t->name, 'is_owner' => (bool) $t->is_owner];
            }, $tenants),
        ];
        
        // Set refresh token as HttpOnly cookie
        self::set_refresh_token_cookie($tokens['refresh_token'], $remember_me);
        
        return SF_Response::success($response_data, 'Login successful');
    }
    
    /**
     * Set refresh token as HttpOnly cookie
     */
    private static function set_refresh_token_cookie($token, $remember_me = false) {
        $expiry = SF_JWT::get_refresh_token_expiry($remember_me);
        
        setcookie(
            'sf_refresh_token',
            $token,
            [
                'expires' => time() + $expiry,
                'path' => '/wp-json/',
                'domain' => '',
                'secure' => is_ssl(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]
        );
    }
    
    /**
     * Clear refresh token cookie
     */
    private static function clear_refresh_token_cookie() {
        setcookie(
            'sf_refresh_token',
            '',
            [
                'expires' => time() - 3600,
                'path' => '/wp-json/',
                'domain' => '',
                'secure' => is_ssl(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]
        );
    }
    
    /**
     * Refresh token endpoint
     */
    public static function refresh_token($request) {
        // Get refresh token from cookie or request body
        $refresh_token = $_COOKIE['sf_refresh_token'] ?? $request->get_param('refresh_token');
        
        if (!$refresh_token) {
            return SF_Response::unauthorized('Refresh token not found');
        }
        
        // Validate refresh token
        $payload = SF_JWT::validate($refresh_token);
        
        if (is_wp_error($payload)) {
            self::clear_refresh_token_cookie();
            return SF_Response::error(
                'REFRESH_TOKEN_INVALID',
                'Session expired. Please log in again.',
                401
            );
        }
        
        // Check it's a refresh token
        if (($payload['type'] ?? '') !== 'refresh') {
            return SF_Response::error(
                'INVALID_TOKEN_TYPE',
                'Invalid token type',
                401
            );
        }
        
        // Verify session exists
        global $wpdb;
        $session = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_sessions 
             WHERE session_id = %s AND revoked_at IS NULL AND expires_at > %s",
            $payload['session_id'],
            current_time('mysql')
        ));
        
        if (!$session) {
            self::clear_refresh_token_cookie();
            return SF_Response::error(
                'SESSION_EXPIRED',
                'Session expired. Please log in again.',
                401
            );
        }
        
        // Verify token hash
        $token_hash = hash('sha256', $refresh_token);
        if (!hash_equals($session->refresh_token_hash, $token_hash)) {
            // Token reuse detected - revoke all sessions in family
            $wpdb->update(
                $wpdb->prefix . 'sf_sessions',
                ['revoked_at' => current_time('mysql')],
                ['token_family' => $session->token_family]
            );
            self::clear_refresh_token_cookie();
            return SF_Response::error(
                'TOKEN_REUSE_DETECTED',
                'Security violation detected. Please log in again.',
                401
            );
        }
        
        // Get user
        $user = get_user_by('ID', $session->user_id);
        if (!$user) {
            return SF_Response::error('USER_NOT_FOUND', 'User not found', 401);
        }
        
        // Generate new access token
        $access_token = SF_JWT::create_access_token($session->user_id, $session->tenant_id, [
            'session_id' => $session->session_id,
        ]);
        
        // Rotate refresh token
        $new_refresh_token = SF_JWT::create_refresh_token(
            $session->user_id,
            $session->session_id,
            $session->token_family,
            $session->expires_at > date('Y-m-d H:i:s', time() + SF_JWT::REFRESH_TOKEN_EXPIRY)
        );
        
        // Update session
        $wpdb->update(
            $wpdb->prefix . 'sf_sessions',
            [
                'refresh_token_hash' => hash('sha256', $new_refresh_token),
                'last_active_at' => current_time('mysql'),
            ],
            ['session_id' => $session->session_id]
        );
        
        // Set new cookie
        self::set_refresh_token_cookie($new_refresh_token);
        
        return SF_Response::success([
            'access_token' => $access_token,
            'token_type' => 'Bearer',
            'expires_in' => SF_JWT::get_access_token_expiry(),
        ]);
    }
    
    /**
     * Logout endpoint
     */
    public static function logout($request) {
        $auth = $request->get_param('_auth');
        $all_devices = (bool) $request->get_param('all_devices');
        
        if ($auth && isset($auth['session_id'])) {
            global $wpdb;
            
            if ($all_devices && isset($auth['user_id'])) {
                // Revoke all sessions for user
                $wpdb->update(
                    $wpdb->prefix . 'sf_sessions',
                    ['revoked_at' => current_time('mysql')],
                    ['user_id' => $auth['user_id']]
                );
            } else {
                // Revoke current session only
                $wpdb->update(
                    $wpdb->prefix . 'sf_sessions',
                    ['revoked_at' => current_time('mysql')],
                    ['session_id' => $auth['session_id']]
                );
            }
        }
        
        self::clear_refresh_token_cookie();
        SF_Audit::log('user_logout', "User logged out");
        
        return SF_Response::success(['logged_out' => true], 'Successfully logged out');
    }
    
    /**
     * Get current user profile - new format
     */
    public static function get_me($request) {
        $auth = $request->get_param('_auth');
        $user = wp_get_current_user();
        $tenant_id = $auth['tenant_id'] ?? self::tenant_id();
        
        $tenant = SF_Tenant::get($tenant_id);
        $tenants = SF_Tenant::get_user_tenants($user->ID);
        $permissions = $auth['permissions'] ?? SF_Permissions::get_user_permissions($user->ID, $tenant_id);
        
        return SF_Response::success([
            'id' => $user->ID,
            'username' => $user->user_login,
            'email' => $user->user_email,
            'display_name' => $user->display_name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'phone' => get_user_meta($user->ID, 'phone', true),
            'avatar_url' => get_avatar_url($user->ID),
            'roles' => array_values($user->roles),
            'permissions' => $permissions,
            'tenant' => $tenant ? [
                'id' => (int) $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'domain' => $tenant->domain,
                'logo_url' => $tenant->logo_url,
                'currency' => $tenant->currency ?: 'NGN',
                'timezone' => $tenant->timezone ?: 'Africa/Lagos',
                'plan' => $tenant->plan,
            ] : null,
            'available_tenants' => array_map(function($t) {
                return ['id' => (int) $t->id, 'name' => $t->name, 'is_owner' => (bool) $t->is_owner];
            }, $tenants),
            'preferences' => [
                'language' => get_user_meta($user->ID, 'sf_language', true) ?: 'en',
                'date_format' => get_user_meta($user->ID, 'sf_date_format', true) ?: 'DD/MM/YYYY',
                'notifications_enabled' => (bool) get_user_meta($user->ID, 'sf_notifications', true),
            ],
            'last_login_at' => get_user_meta($user->ID, 'sf_last_login', true),
            'created_at' => $user->user_registered,
        ]);
    }
    
    /**
     * Get profile - legacy format for backward compatibility
     */
    public static function get_profile($request) {
        $user = wp_get_current_user();
        $tenant_id = self::tenant_id();
        $tenants = SF_Tenant::get_user_tenants($user->ID);
        
        return new WP_REST_Response([
            'id' => $user->ID,
            'username' => $user->user_login,
            'email' => $user->user_email,
            'display_name' => $user->display_name,
            'roles' => $user->roles,
            'tenant_id' => $tenant_id,
            'available_tenants' => array_map(function($t) {
                return ['id' => $t->id, 'name' => $t->name, 'is_owner' => $t->is_owner];
            }, $tenants),
        ]);
    }
    
    // ==================== TENANT ENDPOINTS (V2 - New Format) ====================
    
    /**
     * Get tenant - new format
     */
    public static function get_tenant_v2($request) {
        $auth = $request->get_param('_auth');
        $tenant = SF_Tenant::get($auth['tenant_id']);
        
        if (!$tenant) {
            return SF_Response::not_found('Tenant');
        }
        
        return SF_Response::success([
            'id' => (int) $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'domain' => $tenant->domain,
            'logo_url' => $tenant->logo_url,
            'primary_color' => $tenant->primary_color,
            'secondary_color' => $tenant->secondary_color,
            'currency' => $tenant->currency,
            'timezone' => $tenant->timezone,
            'status' => $tenant->status,
            'plan' => $tenant->plan,
            'settings' => SF_Validator::safe_json_decode($tenant->settings, []),
            'created_at' => $tenant->created_at,
        ]);
    }
    
    /**
     * Get tenant settings - new format
     */
    public static function get_tenant_settings_v2($request) {
        $auth = $request->get_param('_auth');
        $settings = SF_Tenant::get_all_settings($auth['tenant_id']);
        
        return SF_Response::success($settings);
    }
    
    /**
     * Update tenant settings - new format
     */
    public static function update_tenant_settings_v2($request) {
        $auth = $request->get_param('_auth');
        $data = $request->get_json_params();
        
        foreach ($data as $key => $value) {
            SF_Tenant::update_setting($auth['tenant_id'], sanitize_text_field($key), $value);
        }
        
        SF_Audit::log('settings_updated', 'Tenant settings updated', $auth['user_id'], $auth['tenant_id']);
        
        return SF_Response::success(
            SF_Tenant::get_all_settings($auth['tenant_id']),
            'Settings updated successfully'
        );
    }
    
    // ==================== TENANT ENDPOINTS ====================
    
    public static function get_tenant($request) {
        return new WP_REST_Response(SF_Tenant::get(self::tenant_id()));
    }
    
    public static function get_tenant_settings($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $settings = SF_Tenant::get_all_settings($t);
        
        // Include order_prefix from tenant table
        $order_prefix = $wpdb->get_var($wpdb->prepare(
            "SELECT order_prefix FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $t
        ));
        $settings['order_prefix'] = $order_prefix ?: 'ORD';
        
        return new WP_REST_Response($settings);
    }
    
    public static function update_tenant_settings($request) {
        global $wpdb;
        $t = self::tenant_id();
        $params = $request->get_json_params();
        
        // Handle order_prefix specially - it updates tenant table AND sequence
        if (isset($params['order_prefix'])) {
            $result = SF_Orders::update_order_prefix($params['order_prefix'], $t);
            if (is_wp_error($result)) {
                return new WP_REST_Response(['error' => $result->get_error_message()], 400);
            }
            unset($params['order_prefix']);
        }
        
        // Handle other settings normally
        foreach ($params as $k => $v) {
            SF_Tenant::update_setting($t, $k, $v);
        }
        
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function get_tenant_stats($request) {
        return new WP_REST_Response(SF_Tenant::get_stats(self::tenant_id()));
    }
    
    public static function switch_tenant($request) {
        $new_tenant_id = $request->get_param('id');
        $user_id = get_current_user_id();
        
        if (!SF_Tenant::user_belongs_to($user_id, $new_tenant_id)) {
            return new WP_REST_Response(['error' => 'Access denied'], 403);
        }
        
        $tenant = SF_Tenant::get($new_tenant_id);
        return new WP_REST_Response([
            'success' => true,
            'token' => self::generate_jwt($user_id, $new_tenant_id),
            'tenant' => $tenant,
        ]);
    }
    
    // ==================== DASHBOARD ====================
    
    public static function get_dashboard_stats($request) {
        global $wpdb;
        $t = self::tenant_id();
        $stats = $wpdb->get_row($wpdb->prepare("
            SELECT COUNT(*) as total, SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue
            FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ", $t));
        return new WP_REST_Response($stats);
    }
    
    public static function get_recent_activity($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_audit_log WHERE tenant_id = %d ORDER BY created_at DESC LIMIT 20",
            self::tenant_id()
        )));
    }
    
    // ==================== DA ENDPOINTS ====================
    
    public static function da_dashboard($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        $da = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", $uid, $t));
        if (!$da) return new WP_REST_Response(['error' => 'Not a DA'], 403);
        $stats = $wpdb->get_row($wpdb->prepare("
            SELECT SUM(CASE WHEN status IN ('assigned','in_transit') THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'delivered' AND DATE(updated_at) = CURDATE() THEN 1 ELSE 0 END) as today,
                SUM(CASE WHEN status = 'delivered' THEN da_fee ELSE 0 END) as earnings
            FROM {$wpdb->prefix}sf_orders WHERE da_id = %d AND tenant_id = %d
        ", $da->id, $t));
        return new WP_REST_Response(['da' => $da, 'stats' => $stats]);
    }
    
    public static function da_get_deliveries($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_orders WHERE da_id = %d AND tenant_id = %d ORDER BY created_at DESC LIMIT 50", $da_id, $t)));
    }
    
    public static function da_get_delivery($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", $request->get_param('id'), self::tenant_id())));
    }
    
    public static function da_update_status($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_orders', ['status' => sanitize_text_field($request->get_param('status')), 'updated_at' => current_time('mysql')], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        SF_Audit::log('delivery_status_updated', "Order #{$request->get_param('id')} status updated to {$request->get_param('status')}");
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function da_start_trip($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        $wpdb->insert($wpdb->prefix . 'sf_trips', ['tenant_id' => $t, 'da_id' => $da_id, 'user_id' => get_current_user_id(), 'delivery_ids' => json_encode($request->get_param('delivery_ids')), 'started_at' => current_time('mysql'), 'status' => 'active']);
        return new WP_REST_Response(['success' => true, 'trip_id' => $wpdb->insert_id]);
    }
    
    public static function da_end_trip($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_trips', ['ended_at' => current_time('mysql'), 'status' => 'completed'], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function da_get_trips($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_trips WHERE user_id = %d AND tenant_id = %d ORDER BY started_at DESC LIMIT 30", get_current_user_id(), self::tenant_id())));
    }
    
    public static function da_get_earnings($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT DATE(updated_at) as date, COUNT(*) as deliveries, SUM(da_fee) as amount FROM {$wpdb->prefix}sf_orders WHERE da_id = %d AND tenant_id = %d AND status = 'delivered' GROUP BY DATE(updated_at) ORDER BY date DESC LIMIT 30", $da_id, $t)));
    }
    
    // ==================== TELESALES ====================
    
    public static function telesales_dashboard($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        $stats = $wpdb->get_row($wpdb->prepare("SELECT SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending, SUM(CASE WHEN status = 'called' THEN 1 ELSE 0 END) as called, SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered, SUM(CASE WHEN status IN ('cancelled','returned') THEN 1 ELSE 0 END) as failed FROM {$wpdb->prefix}sf_orders WHERE telesales_id = %d AND tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", $uid, $t));
        $dsr = ($stats->delivered + $stats->failed) > 0 ? round(($stats->delivered / ($stats->delivered + $stats->failed)) * 100, 1) : 0;
        return new WP_REST_Response(['stats' => $stats, 'dsr' => $dsr]);
    }
    
    public static function telesales_get_orders($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_orders WHERE telesales_id = %d AND tenant_id = %d ORDER BY created_at DESC LIMIT 50", get_current_user_id(), self::tenant_id())));
    }
    
    public static function telesales_create_order($request) {
        global $wpdb;
        $t = self::tenant_id();
        $order_number = 'ORD-' . strtoupper(uniqid());
        $wpdb->insert($wpdb->prefix . 'sf_orders', [
            'tenant_id' => $t, 'order_number' => $order_number,
            'customer_name' => sanitize_text_field($request->get_param('customer_name')),
            'customer_phone' => sanitize_text_field($request->get_param('customer_phone')),
            'customer_address' => sanitize_textarea_field($request->get_param('customer_address')),
            'customer_state' => sanitize_text_field($request->get_param('customer_state')),
            'customer_lga' => sanitize_text_field($request->get_param('customer_lga')),
            'package_id' => intval($request->get_param('package_id')),
            'total_amount' => floatval($request->get_param('total_amount')),
            'status' => 'pending', 'telesales_id' => get_current_user_id(), 'created_at' => current_time('mysql'),
        ]);
        SF_Audit::log('order_created', "Order $order_number created");
        return new WP_REST_Response(['success' => true, 'order_id' => $wpdb->insert_id, 'order_number' => $order_number], 201);
    }
    
    public static function telesales_get_customers($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT DISTINCT customer_phone, customer_name, customer_state, COUNT(*) as orders FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d GROUP BY customer_phone ORDER BY MAX(created_at) DESC LIMIT 100", self::tenant_id())));
    }
    
    public static function telesales_get_customer($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d AND tenant_id = %d", $request->get_param('id'), self::tenant_id())));
    }
    
    public static function telesales_get_dsr($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT DATE(created_at) as date, COUNT(*) as total, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered FROM {$wpdb->prefix}sf_orders WHERE telesales_id = %d AND tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY date DESC", get_current_user_id(), self::tenant_id())));
    }
    
    public static function telesales_log_call($request) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_call_logs', ['tenant_id' => self::tenant_id(), 'user_id' => get_current_user_id(), 'order_id' => intval($request->get_param('order_id')), 'phone' => sanitize_text_field($request->get_param('phone')), 'outcome' => sanitize_text_field($request->get_param('outcome')), 'notes' => sanitize_textarea_field($request->get_param('notes')), 'created_at' => current_time('mysql')]);
        return new WP_REST_Response(['success' => true], 201);
    }
    
    public static function telesales_get_products($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_packages WHERE tenant_id = %d AND status = 'active'", self::tenant_id())));
    }
    
    // ==================== INVENTORY ====================
    
    public static function inventory_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT SUM(quantity) as total, COUNT(DISTINCT product_id) as products, SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END) as low_stock FROM {$wpdb->prefix}sf_inventory WHERE tenant_id = %d", self::tenant_id())));
    }
    
    public static function inventory_get_stock($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT i.*, p.name FROM {$wpdb->prefix}sf_inventory i JOIN {$wpdb->prefix}sf_products p ON i.product_id = p.id WHERE i.tenant_id = %d", self::tenant_id())));
    }
    
    public static function inventory_receive($request) {
        global $wpdb;
        $t = self::tenant_id();
        $pid = intval($request->get_param('product_id'));
        $qty = intval($request->get_param('quantity'));
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_inventory WHERE tenant_id = %d AND product_id = %d", $t, $pid));
        if ($exists) {
            $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}sf_inventory SET quantity = quantity + %d WHERE id = %d", $qty, $exists));
        } else {
            $wpdb->insert($wpdb->prefix . 'sf_inventory', ['tenant_id' => $t, 'product_id' => $pid, 'quantity' => $qty, 'created_at' => current_time('mysql')]);
        }
        $wpdb->insert($wpdb->prefix . 'sf_stock_movements', ['tenant_id' => $t, 'product_id' => $pid, 'movement_type' => 'receive', 'quantity' => $qty, 'user_id' => get_current_user_id(), 'created_at' => current_time('mysql')]);
        SF_Audit::log('stock_received', "Received $qty units of product #$pid");
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function inventory_dispatch($request) {
        global $wpdb;
        $t = self::tenant_id();
        $pid = intval($request->get_param('product_id'));
        $qty = intval($request->get_param('quantity'));
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}sf_inventory SET quantity = quantity - %d WHERE tenant_id = %d AND product_id = %d", $qty, $t, $pid));
        $wpdb->insert($wpdb->prefix . 'sf_stock_movements', ['tenant_id' => $t, 'product_id' => $pid, 'movement_type' => 'dispatch', 'quantity' => -$qty, 'user_id' => get_current_user_id(), 'created_at' => current_time('mysql')]);
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function inventory_get_movements($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_stock_movements WHERE tenant_id = %d ORDER BY created_at DESC LIMIT 100", self::tenant_id())));
    }
    
    public static function inventory_get_low_stock($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT i.*, p.name FROM {$wpdb->prefix}sf_inventory i JOIN {$wpdb->prefix}sf_products p ON i.product_id = p.id WHERE i.tenant_id = %d AND i.quantity <= i.reorder_level", self::tenant_id())));
    }
    
    // ==================== AUDITOR ====================
    
    public static function auditor_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending, SUM(CASE WHEN has_discrepancy = 1 THEN 1 ELSE 0 END) as discrepancies FROM {$wpdb->prefix}sf_friday_audits WHERE tenant_id = %d", self::tenant_id())));
    }
    
    public static function auditor_get_audits($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT a.*, d.hub_code FROM {$wpdb->prefix}sf_friday_audits a JOIN {$wpdb->prefix}sf_delivery_agents d ON a.da_id = d.id WHERE a.tenant_id = %d ORDER BY a.created_at DESC LIMIT 50", self::tenant_id())));
    }
    
    public static function auditor_create_audit($request) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_friday_audits', ['tenant_id' => self::tenant_id(), 'da_id' => intval($request->get_param('da_id')), 'auditor_id' => get_current_user_id(), 'audit_date' => current_time('Y-m-d'), 'expected_stock' => json_encode($request->get_param('expected_stock')), 'actual_stock' => json_encode($request->get_param('actual_stock')), 'has_discrepancy' => $request->get_param('has_discrepancy') ? 1 : 0, 'status' => 'pending', 'created_at' => current_time('mysql')]);
        return new WP_REST_Response(['success' => true, 'id' => $wpdb->insert_id], 201);
    }
    
    public static function auditor_get_discrepancies($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_discrepancies WHERE tenant_id = %d ORDER BY created_at DESC", self::tenant_id())));
    }
    
    public static function auditor_resolve($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_discrepancies', ['status' => 'resolved', 'resolution' => sanitize_textarea_field($request->get_param('resolution')), 'resolved_by' => get_current_user_id(), 'resolved_at' => current_time('mysql')], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        return new WP_REST_Response(['success' => true]);
    }
    
    // ==================== LOGISTICS ====================
    
    public static function logistics_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT da_id) as active_das, SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as pending_assignment FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND DATE(created_at) = CURDATE()", self::tenant_id())));
    }
    
    public static function logistics_get_routes($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_routes WHERE tenant_id = %d ORDER BY created_at DESC", self::tenant_id())));
    }
    
    public static function logistics_create_route($request) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_routes', ['tenant_id' => self::tenant_id(), 'name' => sanitize_text_field($request->get_param('name')), 'state' => sanitize_text_field($request->get_param('state')), 'lgas' => json_encode($request->get_param('lgas')), 'created_at' => current_time('mysql')]);
        return new WP_REST_Response(['success' => true, 'id' => $wpdb->insert_id], 201);
    }
    
    public static function logistics_assign_da($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_routes', ['da_id' => intval($request->get_param('da_id'))], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function logistics_get_das($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT d.*, u.display_name as name FROM {$wpdb->prefix}sf_delivery_agents d JOIN {$wpdb->users} u ON d.user_id = u.ID WHERE d.tenant_id = %d AND d.status = 'active'", self::tenant_id())));
    }
    
    public static function logistics_get_pending($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'confirmed' AND da_id IS NULL", self::tenant_id())));
    }
    
    // ==================== ACCOUNTANT ====================
    
    public static function accountant_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as collected, SUM(CASE WHEN payment_status = 'pending' THEN total_amount ELSE 0 END) as pending FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d", self::tenant_id())));
    }
    
    public static function accountant_get_pending($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'pending'", self::tenant_id())));
    }
    
    public static function accountant_process($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_orders', ['payment_status' => 'paid', 'updated_at' => current_time('mysql')], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        SF_Audit::log('payment_processed', "Payment processed for order #{$request->get_param('id')}");
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function accountant_get_recoveries($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_recoveries WHERE tenant_id = %d ORDER BY created_at DESC", self::tenant_id())));
    }
    
    public static function accountant_reconciliation($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT SUM(total_amount) as expected, SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END) as received FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' AND DATE(updated_at) = %s", self::tenant_id(), $request->get_param('date') ?: date('Y-m-d'))));
    }
    
    // ==================== CEO ====================
    
    public static function ceo_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue, COUNT(*) as orders, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", self::tenant_id())));
    }
    
    public static function ceo_get_revenue($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT DATE(updated_at) as date, SUM(total_amount) as amount, COUNT(*) as orders FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(updated_at) ORDER BY date DESC", self::tenant_id())));
    }
    
    public static function ceo_get_kpis($request) {
        global $wpdb;
        $t = self::tenant_id();
        return new WP_REST_Response(['avg_order' => $wpdb->get_var($wpdb->prepare("SELECT AVG(total_amount) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered'", $t)), 'active_das' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d AND status = 'active'", $t))]);
    }
    
    public static function ceo_get_alerts($request) {
        global $wpdb;
        $t = self::tenant_id();
        $alerts = [];
        $low = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_inventory WHERE tenant_id = %d AND quantity <= reorder_level", $t));
        if ($low > 0) $alerts[] = ['type' => 'warning', 'message' => "$low products low on stock"];
        $pending = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' AND payment_status = 'pending'", $t));
        if ($pending > 10) $alerts[] = ['type' => 'danger', 'message' => "$pending orders pending payment"];
        return new WP_REST_Response($alerts);
    }
    
    public static function ceo_get_approvals($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_approvals WHERE tenant_id = %d AND status = 'pending'", self::tenant_id())));
    }
    
    public static function ceo_approve($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_approvals', ['status' => 'approved', 'approved_by' => get_current_user_id(), 'approved_at' => current_time('mysql')], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        return new WP_REST_Response(['success' => true]);
    }
    
    // ==================== GM ====================
    
    public static function gm_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT COUNT(*) as orders, SUM(CASE WHEN status IN ('pending','called') THEN 1 ELSE 0 END) as in_telesales, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as completed FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND DATE(created_at) = CURDATE()", self::tenant_id())));
    }
    
    public static function gm_get_operations($request) {
        global $wpdb;
        $t = self::tenant_id();
        return new WP_REST_Response(['telesales' => $wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT telesales_id) as active FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND DATE(created_at) = CURDATE()", $t)), 'delivery' => $wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT da_id) as active FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND DATE(updated_at) = CURDATE() AND status = 'delivered'", $t))]);
    }
    
    public static function gm_get_staff($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT u.ID, u.display_name, u.user_email, tu.role FROM {$wpdb->prefix}sf_tenant_users tu JOIN {$wpdb->users} u ON tu.user_id = u.ID WHERE tu.tenant_id = %d AND tu.status = 'active'", self::tenant_id())));
    }
    
    public static function gm_get_escalations($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_escalations WHERE tenant_id = %d AND status = 'open'", self::tenant_id())));
    }
    
    // ==================== ADMIN ====================
    
    public static function admin_get_users($request) {
        global $wpdb;
        $users = $wpdb->get_results($wpdb->prepare("SELECT u.ID, u.user_login, u.user_email, u.display_name, tu.role, tu.is_owner FROM {$wpdb->prefix}sf_tenant_users tu JOIN {$wpdb->users} u ON tu.user_id = u.ID WHERE tu.tenant_id = %d AND tu.status = 'active'", self::tenant_id()));
        return new WP_REST_Response($users);
    }
    
    public static function admin_create_user($request) {
        $uid = wp_create_user(sanitize_user($request->get_param('username')), $request->get_param('password'), sanitize_email($request->get_param('email')));
        if (is_wp_error($uid)) return new WP_REST_Response(['error' => $uid->get_error_message()], 400);
        wp_update_user(['ID' => $uid, 'display_name' => sanitize_text_field($request->get_param('display_name'))]);
        SF_Tenant::add_user(self::tenant_id(), $uid, $request->get_param('role') ?: 'sf_telesales');
        SF_Audit::log('user_created', "User created: " . $request->get_param('username'));
        return new WP_REST_Response(['success' => true, 'user_id' => $uid], 201);
    }
    
    public static function admin_get_user($request) {
        $u = get_userdata($request->get_param('id'));
        return $u ? new WP_REST_Response(['id' => $u->ID, 'username' => $u->user_login, 'email' => $u->user_email, 'display_name' => $u->display_name, 'roles' => $u->roles]) : new WP_REST_Response(['error' => 'Not found'], 404);
    }
    
    public static function admin_update_user($request) {
        $data = ['ID' => $request->get_param('id')];
        if ($request->get_param('display_name')) $data['display_name'] = sanitize_text_field($request->get_param('display_name'));
        if ($request->get_param('email')) $data['user_email'] = sanitize_email($request->get_param('email'));
        wp_update_user($data);
        if ($role = $request->get_param('role')) (new WP_User($request->get_param('id')))->set_role($role);
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function admin_delete_user($request) {
        SF_Tenant::remove_user(self::tenant_id(), $request->get_param('id'));
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function admin_get_settings($request) {
        return new WP_REST_Response(SF_Tenant::get_all_settings(self::tenant_id()));
    }
    
    public static function admin_update_settings($request) {
        $t = self::tenant_id();
        foreach ($request->get_json_params() as $k => $v) SF_Tenant::update_setting($t, $k, $v);
        return new WP_REST_Response(['success' => true]);
    }
    
    // ==================== MARKETING ====================
    
    public static function marketing_dashboard($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_row($wpdb->prepare("SELECT COUNT(*) as leads, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as conversions, COUNT(DISTINCT utm_source) as sources FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", self::tenant_id())));
    }
    
    public static function marketing_get_sources($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT COALESCE(utm_source, 'Direct') as source, COUNT(*) as leads, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as conversions, SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY utm_source ORDER BY leads DESC", self::tenant_id())));
    }
    
    public static function marketing_get_campaigns($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_campaigns WHERE tenant_id = %d ORDER BY created_at DESC", self::tenant_id())));
    }
    
    public static function marketing_get_roi($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT DATE(created_at) as date, COUNT(*) as leads, SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY date DESC", self::tenant_id())));
    }
    
    // ==================== HR ====================
    
    public static function hr_dashboard($request) {
        global $wpdb;
        $t = self::tenant_id();
        return new WP_REST_Response(['employees' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenant_users WHERE tenant_id = %d AND status = 'active'", $t)), 'clocked_in' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_productivity WHERE tenant_id = %d AND DATE(clock_in) = CURDATE()", $t))]);
    }
    
    public static function hr_get_employees($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT u.ID, u.display_name, u.user_email, tu.role, tu.joined_at FROM {$wpdb->prefix}sf_tenant_users tu JOIN {$wpdb->users} u ON tu.user_id = u.ID WHERE tu.tenant_id = %d AND tu.status = 'active'", self::tenant_id())));
    }
    
    public static function hr_get_attendance($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT p.*, u.display_name FROM {$wpdb->prefix}sf_productivity p JOIN {$wpdb->users} u ON p.user_id = u.ID WHERE p.tenant_id = %d AND DATE(p.clock_in) = %s", self::tenant_id(), $request->get_param('date') ?: date('Y-m-d'))));
    }
    
    public static function hr_get_leave($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT l.*, u.display_name FROM {$wpdb->prefix}sf_leave_requests l JOIN {$wpdb->users} u ON l.user_id = u.ID WHERE l.tenant_id = %d ORDER BY l.created_at DESC", self::tenant_id())));
    }
    
    public static function hr_get_payroll($request) {
        global $wpdb;
        return new WP_REST_Response($wpdb->get_results($wpdb->prepare("SELECT p.*, u.display_name FROM {$wpdb->prefix}sf_payroll p JOIN {$wpdb->users} u ON p.user_id = u.ID WHERE p.tenant_id = %d ORDER BY p.created_at DESC", self::tenant_id())));
    }
    
    // ==================== WEBHOOKS ====================
    
    /**
     * Receive webhook data from external forms
     * PUBLIC ENDPOINT - No authentication required
     */
    public static function webhook_receive($request) {
        $webhook_code = $request->get_param('code');
        
        if (empty($webhook_code)) {
            return new WP_REST_Response([
                'success' => false,
                'error' => 'Missing webhook code',
                'code' => 'MISSING_CODE'
            ], 400);
        }
        
        // Get request body - handle both JSON and form data
        $data = $request->get_json_params();
        if (empty($data)) {
            $data = $request->get_body_params();
        }
        if (empty($data)) {
            parse_str($request->get_body(), $data);
        }
        
        // Add any query parameters (for UTM tracking)
        $query_params = $request->get_query_params();
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $utm) {
            if (isset($query_params[$utm])) {
                $data[$utm] = $query_params[$utm];
            }
        }
        
        if (empty($data)) {
            return new WP_REST_Response([
                'success' => false,
                'error' => 'No data received',
                'code' => 'EMPTY_DATA'
            ], 400);
        }
        
        // Process the webhook
        $result = SF_Webhooks::process($webhook_code, $data);
        
        $status_code = $result['success'] ? 200 : 400;
        return new WP_REST_Response($result, $status_code);
    }
    
    /**
     * Get webhook settings for current tenant
     */
    public static function webhook_get_settings($request) {
        $tenant_id = self::tenant_id();
        
        // Get or create webhook for this tenant
        $webhook = SF_Webhooks::get_or_create_webhook($tenant_id);
        
        if (!$webhook) {
            return new WP_REST_Response([
                'success' => false,
                'error' => 'Failed to get webhook settings'
            ], 500);
        }
        
        return new WP_REST_Response([
            'success' => true,
            'webhook' => [
                'id' => $webhook->id,
                'webhook_code' => $webhook->webhook_code,
                'webhook_url' => rest_url("systemforce/v1/webhook/{$webhook->webhook_code}"),
                'api_key' => $webhook->api_key,
                'order_prefix' => $webhook->order_prefix ?: 'ORD',
                'field_mappings' => SF_Validator::safe_json_decode($webhook->field_mappings, []),
                'status' => $webhook->status,
                'requests_count' => $webhook->requests_count ?: 0,
                'last_request_at' => $webhook->last_request_at,
                'created_at' => $webhook->created_at,
            ]
        ]);
    }
    
    /**
     * Update webhook settings
     */
    public static function webhook_update_settings($request) {
        $tenant_id = self::tenant_id();
        
        $webhook = SF_Webhooks::get_or_create_webhook($tenant_id);
        if (!$webhook) {
            return new WP_REST_Response(['success' => false, 'error' => 'Webhook not found'], 404);
        }
        
        $data = $request->get_json_params();
        SF_Webhooks::update_settings($webhook->id, $tenant_id, $data);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Settings updated']);
    }
    
    /**
     * Regenerate webhook API key
     */
    public static function webhook_regenerate_key($request) {
        $tenant_id = self::tenant_id();
        
        $webhook = SF_Webhooks::get_or_create_webhook($tenant_id);
        if (!$webhook) {
            return new WP_REST_Response(['success' => false, 'error' => 'Webhook not found'], 404);
        }
        
        $new_key = SF_Webhooks::regenerate_api_key($webhook->id, $tenant_id);
        
        return new WP_REST_Response([
            'success' => true,
            'api_key' => $new_key,
            'message' => 'API key regenerated'
        ]);
    }
    
    /**
     * Get webhook request logs
     */
    public static function webhook_get_logs($request) {
        $tenant_id = self::tenant_id();
        $limit = min(intval($request->get_param('limit') ?: 100), 500);
        
        $logs = SF_Webhooks::get_logs($tenant_id, $limit);
        
        return new WP_REST_Response([
            'success' => true,
            'logs' => $logs
        ]);
    }
    
    /**
     * Handle tracker plugin connection
     * Called when tenant installs Form Tracker plugin and saves settings
     */
    public static function webhook_tracker_connect($request) {
        global $wpdb;
        
        $webhook_code = $request->get_param('code');
        $data = $request->get_json_params();
        
        // Validate webhook exists
        $webhook = SF_Webhooks::get_by_code($webhook_code);
        if (!$webhook) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid webhook code'], 400);
        }
        
        $site_url = sanitize_text_field($data['site_url'] ?? '');
        $site_name = sanitize_text_field($data['site_name'] ?? '');
        
        if (empty($site_url)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Missing site URL'], 400);
        }
        
        // Check if site already exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_connected_sites WHERE tenant_id = %d AND site_url = %s",
            $webhook->tenant_id,
            $site_url
        ));
        
        if ($existing) {
            // Update existing
            $wpdb->update(
                $wpdb->prefix . 'sf_connected_sites',
                array(
                    'site_name' => $site_name,
                    'plugin_version' => sanitize_text_field($data['plugin_version'] ?? '1.0.0'),
                    'wordpress_version' => sanitize_text_field($data['wordpress_version'] ?? ''),
                    'tracking_enabled' => intval($data['tracking_enabled'] ?? 1),
                    'status' => 'active',
                    'last_seen_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ),
                array('id' => $existing->id)
            );
        } else {
            // Insert new
            $wpdb->insert($wpdb->prefix . 'sf_connected_sites', array(
                'tenant_id' => $webhook->tenant_id,
                'webhook_code' => $webhook_code,
                'site_url' => $site_url,
                'site_name' => $site_name,
                'plugin_version' => sanitize_text_field($data['plugin_version'] ?? '1.0.0'),
                'wordpress_version' => sanitize_text_field($data['wordpress_version'] ?? ''),
                'tracking_enabled' => intval($data['tracking_enabled'] ?? 1),
                'status' => 'active',
                'last_seen_at' => current_time('mysql'),
                'connected_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ));
        }
        
        // Log the connection
        SF_Webhooks::log_request($webhook->tenant_id, $webhook_code, $data, 'success', 'Site connected: ' . $site_url);
        
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Site connected successfully'
        ]);
    }
    
    /**
     * Handle tracker heartbeat
     * Called daily by tenant's Form Tracker plugin
     */
    public static function webhook_tracker_heartbeat($request) {
        global $wpdb;
        
        $webhook_code = $request->get_param('code');
        $data = $request->get_json_params();
        
        $webhook = SF_Webhooks::get_by_code($webhook_code);
        if (!$webhook) {
            return new WP_REST_Response(['success' => false], 400);
        }
        
        $site_url = sanitize_text_field($data['site_url'] ?? '');
        
        // Update last seen
        $wpdb->update(
            $wpdb->prefix . 'sf_connected_sites',
            array('last_seen_at' => current_time('mysql'), 'status' => 'active'),
            array('tenant_id' => $webhook->tenant_id, 'site_url' => $site_url)
        );
        
        return new WP_REST_Response(['success' => true]);
    }
    
    /**
     * Get connected sites for current tenant
     */
    public static function webhook_get_connected_sites($request) {
        global $wpdb;
        $tenant_id = self::tenant_id();
        
        $sites = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_connected_sites 
             WHERE tenant_id = %d 
             ORDER BY last_seen_at DESC",
            $tenant_id
        ));
        
        // Mark sites as inactive if not seen in 3 days
        $three_days_ago = date('Y-m-d H:i:s', strtotime('-3 days'));
        foreach ($sites as &$site) {
            if ($site->last_seen_at < $three_days_ago) {
                $site->status = 'inactive';
            }
        }
        
        // Get stats per site
        foreach ($sites as &$site) {
            $site->leads_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads 
                 WHERE tenant_id = %d AND raw_data LIKE %s",
                $tenant_id,
                '%' . $wpdb->esc_like($site->site_url) . '%'
            ));
        }
        
        return new WP_REST_Response([
            'success' => true,
            'sites' => $sites,
            'total' => count($sites)
        ]);
    }
    
    /**
     * List partial leads
     */
    public static function partial_leads_list($request) {
        $tenant_id = self::tenant_id();
        
        $args = [
            'status' => $request->get_param('status'),
            'progress' => $request->get_param('progress'),
            'search' => $request->get_param('search'),
            'limit' => min(intval($request->get_param('limit') ?: 50), 200),
            'offset' => intval($request->get_param('offset') ?: 0),
            'orderby' => $request->get_param('orderby') ?: 'created_at',
            'order' => strtoupper($request->get_param('order')) === 'ASC' ? 'ASC' : 'DESC',
        ];
        
        $leads = SF_Webhooks::get_leads($tenant_id, $args);
        
        // Decode JSON fields
        foreach ($leads as &$lead) {
            $lead->package = SF_Validator::safe_json_decode($lead->package, []);
            $lead->raw_data = SF_Validator::safe_json_decode($lead->raw_data, []);
        }
        
        return new WP_REST_Response([
            'success' => true,
            'leads' => $leads
        ]);
    }
    
    /**
     * Get partial leads statistics
     */
    public static function partial_leads_stats($request) {
        $tenant_id = self::tenant_id();
        global $wpdb;
        
        // Get counts by progress
        $stats = SF_Webhooks::get_lead_stats($tenant_id);
        
        // Get total count
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads WHERE tenant_id = %d AND status != 'converted'",
            $tenant_id
        ));
        
        // Get today's count
        $today = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads WHERE tenant_id = %d AND DATE(created_at) = CURDATE()",
            $tenant_id
        ));
        
        // Get converted count
        $converted = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads WHERE tenant_id = %d AND status = 'converted'",
            $tenant_id
        ));
        
        return new WP_REST_Response([
            'success' => true,
            'stats' => [
                'total' => intval($total),
                'today' => intval($today),
                'converted' => intval($converted),
                'by_progress' => array_map(function($s) { return intval($s->count); }, $stats)
            ]
        ]);
    }
    
    /**
     * Get single partial lead
     */
    public static function partial_lead_get($request) {
        global $wpdb;
        $tenant_id = self::tenant_id();
        $id = intval($request->get_param('id'));
        
        $lead = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_partial_leads WHERE id = %d AND tenant_id = %d",
            $id, $tenant_id
        ));
        
        if (!$lead) {
            return new WP_REST_Response(['success' => false, 'error' => 'Lead not found'], 404);
        }
        
        $lead->package = SF_Validator::safe_json_decode($lead->package, []);
        $lead->raw_data = SF_Validator::safe_json_decode($lead->raw_data, []);
        
        return new WP_REST_Response(['success' => true, 'lead' => $lead]);
    }
    
    /**
     * Update partial lead
     */
    public static function partial_lead_update($request) {
        global $wpdb;
        $tenant_id = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $lead = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_partial_leads WHERE id = %d AND tenant_id = %d",
            $id, $tenant_id
        ));
        
        if (!$lead) {
            return new WP_REST_Response(['success' => false, 'error' => 'Lead not found'], 404);
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = ['name', 'phone', 'email', 'address', 'state', 'lga', 'landmark', 'amount', 'status', 'progress'];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $update[$field] = sanitize_text_field($data[$field]);
            }
        }
        
        if (isset($data['package'])) {
            $update['package'] = json_encode($data['package']);
        }
        
        $wpdb->update($wpdb->prefix . 'sf_partial_leads', $update, ['id' => $id]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Lead updated']);
    }
    
    /**
     * Delete partial lead
     */
    public static function partial_lead_delete($request) {
        global $wpdb;
        $tenant_id = self::tenant_id();
        $id = intval($request->get_param('id'));
        
        $deleted = $wpdb->delete(
            $wpdb->prefix . 'sf_partial_leads',
            ['id' => $id, 'tenant_id' => $tenant_id],
            ['%d', '%d']
        );
        
        if (!$deleted) {
            return new WP_REST_Response(['success' => false, 'error' => 'Lead not found'], 404);
        }
        
        return new WP_REST_Response(['success' => true, 'message' => 'Lead deleted']);
    }
    
    /**
     * Convert partial lead to full order
     */
    public static function partial_lead_convert($request) {
        $tenant_id = self::tenant_id();
        $id = intval($request->get_param('id'));
        $additional_data = $request->get_json_params() ?: [];
        
        $result = SF_Webhooks::convert_lead($id, $tenant_id, $additional_data);
        
        $status_code = $result['success'] ? 200 : 400;
        return new WP_REST_Response($result, $status_code);
    }
    
    // ==================== ORDERS API ====================
    
    public static function orders_list($request) {
        global $wpdb;
        $t = self::tenant_id();
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($status = $request->get_param('status')) {
            $where .= " AND status = %s";
            $params[] = sanitize_text_field($status);
        }
        if ($payment_status = $request->get_param('payment_status')) {
            $where .= " AND payment_status = %s";
            $params[] = sanitize_text_field($payment_status);
        }
        if ($da_id = $request->get_param('da_id')) {
            $where .= " AND da_id = %d";
            $params[] = intval($da_id);
        }
        if ($telesales_id = $request->get_param('telesales_id')) {
            $where .= " AND telesales_id = %d";
            $params[] = intval($telesales_id);
        }
        if ($customer_id = $request->get_param('customer_id')) {
            $where .= " AND customer_id = %d";
            $params[] = intval($customer_id);
        }
        if ($search = $request->get_param('search')) {
            $where .= " AND (order_number LIKE %s OR customer_name LIKE %s OR customer_phone LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        if ($date_from = $request->get_param('date_from')) {
            $where .= " AND DATE(created_at) >= %s";
            $params[] = sanitize_text_field($date_from);
        }
        if ($date_to = $request->get_param('date_to')) {
            $where .= " AND DATE(created_at) <= %s";
            $params[] = sanitize_text_field($date_to);
        }
        if ($state = $request->get_param('state')) {
            $where .= " AND customer_state = %s";
            $params[] = sanitize_text_field($state);
        }
        
        // Sorting
        $sort = $request->get_param('sort') ?: '-created_at';
        $sort_dir = strpos($sort, '-') === 0 ? 'DESC' : 'ASC';
        $sort_field = ltrim($sort, '-');
        $allowed_sort = ['created_at', 'updated_at', 'total_amount', 'order_number', 'status'];
        if (!in_array($sort_field, $allowed_sort)) {
            $sort_field = 'created_at';
        }
        
        $total = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders $where", $params));
        $params[] = $per_page;
        $params[] = $offset;
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders $where ORDER BY {$sort_field} {$sort_dir} LIMIT %d OFFSET %d", 
            $params
        ));
        
        // Get aggregates
        $count_params = array_slice($params, 0, -2);
        $aggregates = [
            'total_orders' => (int) $total,
            'total_revenue' => (float) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders $where AND status = 'delivered'",
                $count_params
            )),
            'by_status' => [],
        ];
        
        $status_counts = $wpdb->get_results($wpdb->prepare(
            "SELECT status, COUNT(*) as count FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d GROUP BY status",
            $t
        ));
        foreach ($status_counts as $sc) {
            $aggregates['by_status'][$sc->status] = (int) $sc->count;
        }
        
        // Format orders for response
        $formatted_orders = array_map(function($order) {
            return [
                'id' => (int) $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'customer' => [
                    'id' => $order->customer_id ? (int) $order->customer_id : null,
                    'name' => $order->customer_name,
                    'phone' => $order->customer_phone,
                    'state' => $order->customer_state,
                ],
                'subtotal' => (float) $order->subtotal,
                'shipping_fee' => (float) $order->shipping_fee,
                'discount' => (float) $order->discount,
                'total_amount' => (float) $order->total_amount,
                'currency' => 'NGN',
                'payment_method' => $order->payment_method,
                'source' => $order->source,
                'telesales_id' => $order->telesales_id ? (int) $order->telesales_id : null,
                'da_id' => $order->da_id ? (int) $order->da_id : null,
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
            ];
        }, $orders);
        
        return SF_Response::paginated($formatted_orders, $page, $per_page, (int) $total, $aggregates);
    }
    
    public static function orders_get($request) {
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", 
            $request->get_param('id'), 
            self::tenant_id()
        ));
        
        if (!$order) {
            return SF_Response::not_found('Order');
        }
        
        // Get order items
        $order->items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_order_items WHERE order_id = %d", 
            $order->id
        ));
        
        // Decode product details
        $order->product_details = SF_Validator::safe_json_decode($order->product_details, []);
        
        // Get history if requested
        $include = explode(',', $request->get_param('include') ?: '');
        if (in_array('history', $include)) {
            $order->history = $wpdb->get_results($wpdb->prepare(
                "SELECT h.*, u.display_name as user_name 
                 FROM {$wpdb->prefix}sf_order_history h
                 LEFT JOIN {$wpdb->users} u ON h.changed_by = u.ID
                 WHERE h.order_id = %d 
                 ORDER BY h.created_at DESC",
                $order->id
            ));
        }
        
        // Get customer if requested
        if (in_array('customer', $include) && $order->customer_id) {
            $order->customer_detail = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d",
                $order->customer_id
            ));
        }
        
        return SF_Response::success($order);
    }
    
    public static function orders_create($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        // Validate input
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|phone',
            'customer_address' => 'required|string|max:500',
            'customer_state' => 'required|string|max:100',
            'total_amount' => 'required|numeric|min:100',
            'payment_method' => 'nullable|in:cod,transfer,card,pos',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        // Generate order number with tenant prefix
        $tenant = SF_Tenant::get($t);
        $settings = json_decode($tenant->settings ?? '{}', true);
        $prefix = $settings['order_prefix'] ?? 'ORD';
        $order_number = $prefix . '-' . strtoupper(substr(md5(uniqid()), 0, 8));
        
        $insert_data = [
            'tenant_id' => $t,
            'order_number' => $order_number,
            'customer_name' => sanitize_text_field($data['customer_name'] ?? ''),
            'customer_phone' => SF_Validator::sanitize_phone($data['customer_phone'] ?? ''),
            'customer_email' => sanitize_email($data['customer_email'] ?? ''),
            'customer_address' => sanitize_textarea_field($data['customer_address'] ?? ''),
            'customer_city' => sanitize_text_field($data['customer_city'] ?? ''),
            'customer_state' => sanitize_text_field($data['customer_state'] ?? ''),
            'customer_lga' => sanitize_text_field($data['customer_lga'] ?? ''),
            'customer_landmark' => sanitize_textarea_field($data['customer_landmark'] ?? ''),
            'package_id' => intval($data['package_id'] ?? 0) ?: null,
            'product_details' => json_encode($data['products'] ?? $data['items'] ?? []),
            'quantity' => intval($data['quantity'] ?? 1),
            'subtotal' => floatval($data['subtotal'] ?? 0),
            'shipping_fee' => floatval($data['shipping_fee'] ?? 0),
            'discount' => floatval($data['discount'] ?? 0),
            'total_amount' => floatval($data['total_amount'] ?? 0),
            'payment_method' => sanitize_text_field($data['payment_method'] ?? 'cod'),
            'status' => 'pending',
            'payment_status' => 'pending',
            'telesales_id' => get_current_user_id(),
            'source' => sanitize_text_field($data['source'] ?? 'manual'),
            'utm_source' => sanitize_text_field($data['utm_source'] ?? ''),
            'utm_medium' => sanitize_text_field($data['utm_medium'] ?? ''),
            'utm_campaign' => sanitize_text_field($data['utm_campaign'] ?? ''),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'ip_address' => self::get_client_ip(),
            'created_at' => current_time('mysql'),
        ];
        
        $wpdb->insert($wpdb->prefix . 'sf_orders', $insert_data);
        $order_id = $wpdb->insert_id;
        
        if (!$order_id) {
            return SF_Response::server_error('Failed to create order');
        }
        
        // Log order history
        $wpdb->insert($wpdb->prefix . 'sf_order_history', [
            'tenant_id' => $t,
            'order_id' => $order_id,
            'status' => 'pending',
            'notes' => 'Order created',
            'changed_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        SF_Audit::log('order_created', "Order $order_number created", null, $t);
        
        // Fetch the created order
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $order_id
        ));
        
        return SF_Response::created([
            'id' => (int) $order_id,
            'order_number' => $order_number,
            'status' => 'pending',
            'payment_status' => 'pending',
            'customer' => [
                'name' => $order->customer_name,
                'phone' => $order->customer_phone,
                'email' => $order->customer_email,
                'address' => $order->customer_address,
                'state' => $order->customer_state,
            ],
            'subtotal' => (float) $order->subtotal,
            'shipping_fee' => (float) $order->shipping_fee,
            'discount' => (float) $order->discount,
            'total_amount' => (float) $order->total_amount,
            'payment_method' => $order->payment_method,
            'source' => $order->source,
            'created_at' => $order->created_at,
        ], 'Order created successfully');
    }
    
    public static function orders_update($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", 
            $id, 
            $t
        ));
        
        if (!$order) {
            return SF_Response::not_found('Order');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $changes = [];
        
        // Allowed fields for update
        $allowed = [
            'customer_name', 'customer_phone', 'customer_email', 'customer_address', 
            'customer_city', 'customer_state', 'customer_lga', 'customer_landmark', 
            'total_amount', 'shipping_fee', 'discount', 'payment_method', 'notes', 
            'quantity', 'internal_notes', 'da_id', 'telesales_id'
        ];
        
        foreach ($allowed as $field) {
            if (isset($data[$field]) && $data[$field] !== $order->$field) {
                $old_value = $order->$field;
                if ($field === 'customer_phone') {
                    $update[$field] = SF_Validator::sanitize_phone($data[$field]);
                } elseif (is_numeric($data[$field])) {
                    $update[$field] = floatval($data[$field]);
                } else {
                    $update[$field] = sanitize_text_field($data[$field]);
                }
                $changes[$field] = ['from' => $old_value, 'to' => $update[$field]];
            }
        }
        
        // Handle status update with validation
        if (isset($data['status']) && $data['status'] !== $order->status) {
            $valid_transitions = self::get_valid_status_transitions($order->status);
            
            if (!in_array($data['status'], $valid_transitions)) {
                return SF_Response::conflict(
                    "Cannot transition from '{$order->status}' to '{$data['status']}'",
                    'Invalid status transition'
                );
            }
            
            // Require reason for certain transitions
            if (in_array($data['status'], ['cancelled', 'returned']) && empty($data['reason'])) {
                return SF_Response::validation_error([
                    ['field' => 'reason', 'code' => 'REQUIRED', 'message' => 'Reason is required for this status change']
                ]);
            }
            
            $update['status'] = sanitize_text_field($data['status']);
            $changes['status'] = ['from' => $order->status, 'to' => $data['status']];
            
            // Set timestamps based on status
            switch ($data['status']) {
                case 'confirmed':
                    $update['confirmed_at'] = current_time('mysql');
                    break;
                case 'assigned':
                    $update['assigned_at'] = current_time('mysql');
                    break;
                case 'in_transit':
                    $update['picked_up_at'] = current_time('mysql');
                    break;
                case 'delivered':
                    $update['delivered_at'] = current_time('mysql');
                    $update['payment_status'] = 'paid';
                    break;
                case 'cancelled':
                    $update['cancel_reason'] = sanitize_textarea_field($data['reason'] ?? '');
                    break;
                case 'returned':
                    $update['return_reason'] = sanitize_textarea_field($data['reason'] ?? '');
                    break;
                case 'rescheduled':
                    $update['reschedule_date'] = sanitize_text_field($data['reschedule_date'] ?? '');
                    $update['reschedule_reason'] = sanitize_textarea_field($data['reason'] ?? '');
                    break;
            }
        }
        
        // Handle payment status update
        if (isset($data['payment_status']) && $data['payment_status'] !== $order->payment_status) {
            $update['payment_status'] = sanitize_text_field($data['payment_status']);
            $changes['payment_status'] = ['from' => $order->payment_status, 'to' => $data['payment_status']];
            
            if (isset($data['amount_paid'])) {
                $update['amount_paid'] = floatval($data['amount_paid']);
            }
            if (isset($data['payment_reference'])) {
                $update['payment_reference'] = sanitize_text_field($data['payment_reference']);
            }
        }
        
        if (isset($data['products'])) {
            $update['product_details'] = json_encode($data['products']);
        }
        
        // Perform update
        $wpdb->update($wpdb->prefix . 'sf_orders', $update, ['id' => $id, 'tenant_id' => $t]);
        
        // Log history for significant changes
        if (!empty($changes)) {
            $wpdb->insert($wpdb->prefix . 'sf_order_history', [
                'tenant_id' => $t,
                'order_id' => $id,
                'status' => $update['status'] ?? $order->status,
                'notes' => json_encode($changes),
                'changed_by' => get_current_user_id(),
                'metadata' => json_encode(['action' => 'updated', 'changes' => $changes]),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        SF_Audit::log('order_updated', "Order #{$order->order_number} updated", null, $t);
        
        // Fetch updated order
        $updated_order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $id
        ));
        
        return SF_Response::success($updated_order, 'Order updated successfully');
    }
    
    /**
     * Get valid status transitions
     */
    private static function get_valid_status_transitions($current_status) {
        $transitions = [
            'pending' => ['called', 'confirmed', 'cancelled'],
            'called' => ['confirmed', 'cancelled', 'rescheduled'],
            'confirmed' => ['assigned', 'cancelled', 'rescheduled'],
            'assigned' => ['in_transit', 'cancelled', 'rescheduled'],
            'in_transit' => ['delivered', 'returned', 'rescheduled'],
            'delivered' => [], // Final state
            'returned' => ['pending'], // Can retry
            'cancelled' => ['pending'], // Can reopen
            'rescheduled' => ['confirmed', 'cancelled'],
        ];
        
        return $transitions[$current_status] ?? [];
    }
    
    public static function orders_delete($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        $permanent = (bool) ($data['permanent'] ?? false);
        $reason = sanitize_textarea_field($data['reason'] ?? 'Deleted by user');
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", 
            $id, 
            $t
        ));
        
        if (!$order) {
            return SF_Response::not_found('Order');
        }
        
        // Cannot delete delivered orders
        if ($order->status === 'delivered') {
            return SF_Response::conflict(
                'Cannot delete a delivered order',
                'Use a refund or return process instead'
            );
        }
        
        if ($permanent) {
            // Hard delete - requires admin permission
            $auth = $request->get_param('_auth');
            if (!$auth || !in_array('orders.delete', $auth['permissions'] ?? [])) {
                return SF_Response::forbidden('Permanent deletion requires admin permission');
            }
            
            $wpdb->delete($wpdb->prefix . 'sf_order_history', ['order_id' => $id]);
            $wpdb->delete($wpdb->prefix . 'sf_order_items', ['order_id' => $id]);
            $wpdb->delete($wpdb->prefix . 'sf_orders', ['id' => $id, 'tenant_id' => $t]);
            
            SF_Audit::log('order_permanently_deleted', "Order #{$order->order_number} permanently deleted", null, $t);
        } else {
            // Soft delete
            $wpdb->update(
                $wpdb->prefix . 'sf_orders', 
                [
                    'status' => 'cancelled', 
                    'cancel_reason' => $reason,
                    'updated_at' => current_time('mysql')
                ], 
                ['id' => $id, 'tenant_id' => $t]
            );
            
            // Log history
            $wpdb->insert($wpdb->prefix . 'sf_order_history', [
                'tenant_id' => $t,
                'order_id' => $id,
                'status' => 'cancelled',
                'notes' => "Order deleted: $reason",
                'changed_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            SF_Audit::log('order_deleted', "Order #{$order->order_number} deleted (soft)", null, $t);
        }
        
        return SF_Response::success([
            'id' => $id,
            'deleted' => true,
            'permanent' => $permanent,
            'deleted_at' => current_time('mysql'),
        ], 'Order deleted successfully');
    }
    
    public static function orders_update_status($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        $new_status = sanitize_text_field($data['status'] ?? '');
        
        $valid_statuses = ['pending', 'called', 'confirmed', 'assigned', 'in_transit', 'delivered', 'returned', 'cancelled', 'rescheduled'];
        
        if (!in_array($new_status, $valid_statuses)) {
            return SF_Response::validation_error([
                ['field' => 'status', 'code' => 'INVALID_OPTION', 'message' => 'Invalid status value']
            ]);
        }
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", 
            $id, 
            $t
        ));
        
        if (!$order) {
            return SF_Response::not_found('Order');
        }
        
        // Validate status transition
        $valid_transitions = self::get_valid_status_transitions($order->status);
        if (!in_array($new_status, $valid_transitions)) {
            return SF_Response::conflict(
                "Cannot transition from '{$order->status}' to '{$new_status}'",
                'Invalid status transition'
            );
        }
        
        $update = ['status' => $new_status, 'updated_at' => current_time('mysql')];
        
        switch ($new_status) {
            case 'confirmed':
                $update['confirmed_at'] = current_time('mysql');
                break;
            case 'assigned':
                $update['assigned_at'] = current_time('mysql');
                if (isset($data['da_id'])) {
                    $update['da_id'] = intval($data['da_id']);
                }
                break;
            case 'in_transit':
                $update['picked_up_at'] = current_time('mysql');
                break;
            case 'delivered':
                $update['delivered_at'] = current_time('mysql');
                $update['payment_status'] = 'paid';
                if (isset($data['delivery_proof_url'])) {
                    $update['delivery_proof_url'] = esc_url_raw($data['delivery_proof_url']);
                }
                break;
            case 'cancelled':
                $update['cancel_reason'] = sanitize_textarea_field($data['reason'] ?? '');
                break;
            case 'returned':
                $update['return_reason'] = sanitize_textarea_field($data['reason'] ?? '');
                break;
            case 'rescheduled':
                if (isset($data['reschedule_date'])) {
                    $update['reschedule_date'] = sanitize_text_field($data['reschedule_date']);
                }
                $update['reschedule_reason'] = sanitize_textarea_field($data['reason'] ?? '');
                break;
        }
        
        $wpdb->update($wpdb->prefix . 'sf_orders', $update, ['id' => $id, 'tenant_id' => $t]);
        
        // Log status change
        $wpdb->insert($wpdb->prefix . 'sf_order_history', [
            'tenant_id' => $t,
            'order_id' => $id,
            'status' => $new_status,
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'changed_by' => get_current_user_id(),
            'metadata' => json_encode([
                'from_status' => $order->status,
                'to_status' => $new_status,
                'reason' => $data['reason'] ?? null,
            ]),
            'created_at' => current_time('mysql'),
        ]);
        
        SF_Audit::log('order_status_changed', "Order #{$order->order_number} status changed from {$order->status} to $new_status", null, $t);
        
        // Fetch updated order
        $updated_order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $id
        ));
        
        return SF_Response::success([
            'id' => (int) $id,
            'order_number' => $updated_order->order_number,
            'status' => $updated_order->status,
            'previous_status' => $order->status,
            'updated_at' => $updated_order->updated_at,
        ], 'Status updated successfully');
    }
    
    public static function orders_get_history($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT h.*, u.display_name as changed_by_name FROM {$wpdb->prefix}sf_order_history h 
             LEFT JOIN {$wpdb->users} u ON h.changed_by = u.ID 
             WHERE h.order_id = %d AND h.tenant_id = %d ORDER BY h.created_at DESC",
            $id, self::tenant_id()
        ));
        return SF_Response::success($history);
    }
    
    public static function orders_get_timeline($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $t = self::tenant_id();
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", 
            $id, 
            $t
        ));
        
        if (!$order) {
            return SF_Response::not_found('Order');
        }
        
        $timeline = [];
        $timeline[] = ['event' => 'Order Created', 'timestamp' => $order->created_at, 'type' => 'created'];
        
        if ($order->confirmed_at) $timeline[] = ['event' => 'Confirmed', 'timestamp' => $order->confirmed_at, 'type' => 'confirmed'];
        if ($order->assigned_at) $timeline[] = ['event' => 'Assigned to DA', 'timestamp' => $order->assigned_at, 'type' => 'assigned'];
        if ($order->picked_up_at) $timeline[] = ['event' => 'Picked up', 'timestamp' => $order->picked_up_at, 'type' => 'pickup'];
        if ($order->delivered_at) $timeline[] = ['event' => 'Delivered', 'timestamp' => $order->delivered_at, 'type' => 'delivered'];
        
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT h.*, u.display_name as user_name FROM {$wpdb->prefix}sf_order_history h 
             LEFT JOIN {$wpdb->users} u ON h.changed_by = u.ID
             WHERE h.order_id = %d AND h.tenant_id = %d ORDER BY h.created_at ASC", 
            $id, 
            $t
        ));
        
        foreach ($history as $h) {
            $timeline[] = [
                'event' => "Status: {$h->status}", 
                'timestamp' => $h->created_at, 
                'notes' => $h->notes, 
                'user' => $h->user_name,
                'type' => 'status'
            ];
        }
        
        usort($timeline, function($a, $b) { return strtotime($a['timestamp']) - strtotime($b['timestamp']); });
        
        return SF_Response::success([
            'order_id' => $id,
            'order_number' => $order->order_number,
            'current_status' => $order->status,
            'timeline' => $timeline,
        ]);
    }
    
    public static function orders_get_notes($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $notes = $wpdb->get_results($wpdb->prepare(
            "SELECT h.notes, h.created_at, u.display_name as author FROM {$wpdb->prefix}sf_order_history h 
             LEFT JOIN {$wpdb->users} u ON h.changed_by = u.ID 
             WHERE h.order_id = %d AND h.tenant_id = %d AND h.notes IS NOT NULL AND h.notes != '' ORDER BY h.created_at DESC",
            $id, self::tenant_id()
        ));
        return SF_Response::success($notes);
    }
    
    public static function orders_add_note($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", 
            $id, 
            $t
        ));
        
        if (!$order) {
            return SF_Response::not_found('Order');
        }
        
        $note = sanitize_textarea_field($data['note'] ?? '');
        if (empty($note)) {
            return SF_Response::validation_error([
                ['field' => 'note', 'code' => 'REQUIRED', 'message' => 'Note content is required']
            ]);
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_order_history', [
            'tenant_id' => $t,
            'order_id' => $id,
            'status' => $order->status,
            'notes' => $note,
            'changed_by' => get_current_user_id(),
            'metadata' => json_encode(['action' => 'note_added']),
            'created_at' => current_time('mysql'),
        ]);
        
        return SF_Response::created([
            'id' => $wpdb->insert_id,
            'order_id' => $id,
            'note' => $note,
            'created_at' => current_time('mysql'),
        ], 'Note added successfully');
    }
    
    public static function orders_bulk_assign($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        $order_ids = array_map('intval', $data['order_ids'] ?? []);
        $da_id = intval($data['da_id'] ?? 0);
        
        if (empty($order_ids)) {
            return SF_Response::validation_error([
                ['field' => 'order_ids', 'code' => 'REQUIRED', 'message' => 'Order IDs are required']
            ]);
        }
        
        if (!$da_id) {
            return SF_Response::validation_error([
                ['field' => 'da_id', 'code' => 'REQUIRED', 'message' => 'Delivery agent ID is required']
            ]);
        }
        
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_orders SET da_id = %d, status = 'assigned', assigned_at = %s, updated_at = %s WHERE tenant_id = %d AND id IN ($placeholders)",
            array_merge([$da_id, current_time('mysql'), current_time('mysql'), $t], $order_ids)
        ));
        
        $updated_count = $wpdb->rows_affected;
        
        // Log history for each order
        foreach ($order_ids as $order_id) {
            $wpdb->insert($wpdb->prefix . 'sf_order_history', [
                'tenant_id' => $t,
                'order_id' => $order_id,
                'status' => 'assigned',
                'notes' => "Bulk assigned to DA #$da_id",
                'changed_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        SF_Audit::log('orders_bulk_assigned', "$updated_count orders assigned to DA #$da_id", null, $t);
        
        return SF_Response::success([
            'updated_count' => $updated_count,
            'da_id' => $da_id,
            'order_ids' => $order_ids,
        ], "$updated_count orders assigned successfully");
    }
    
    public static function orders_bulk_status($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        $order_ids = array_map('intval', $data['order_ids'] ?? []);
        $status = sanitize_text_field($data['status'] ?? '');
        $notes = sanitize_textarea_field($data['notes'] ?? '');
        
        if (empty($order_ids)) {
            return SF_Response::validation_error([
                ['field' => 'order_ids', 'code' => 'REQUIRED', 'message' => 'Order IDs are required']
            ]);
        }
        
        $valid_statuses = ['pending', 'called', 'confirmed', 'assigned', 'in_transit', 'delivered', 'returned', 'cancelled', 'rescheduled'];
        if (!in_array($status, $valid_statuses)) {
            return SF_Response::validation_error([
                ['field' => 'status', 'code' => 'INVALID_OPTION', 'message' => 'Invalid status value']
            ]);
        }
        
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        
        $update_data = ['status' => $status, 'updated_at' => current_time('mysql')];
        
        // Set timestamps based on status
        if ($status === 'delivered') {
            $update_data['delivered_at'] = current_time('mysql');
            $update_data['payment_status'] = 'paid';
        }
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_orders SET status = %s, updated_at = %s WHERE tenant_id = %d AND id IN ($placeholders)",
            array_merge([$status, current_time('mysql'), $t], $order_ids)
        ));
        
        $updated_count = $wpdb->rows_affected;
        
        // Log history for each order
        foreach ($order_ids as $order_id) {
            $wpdb->insert($wpdb->prefix . 'sf_order_history', [
                'tenant_id' => $t,
                'order_id' => $order_id,
                'status' => $status,
                'notes' => $notes ?: "Bulk status update to: $status",
                'changed_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        SF_Audit::log('orders_bulk_status', "$updated_count orders status changed to $status", null, $t);
        
        return SF_Response::success([
            'updated_count' => $updated_count,
            'status' => $status,
            'order_ids' => $order_ids,
        ], "$updated_count orders updated successfully");
    }
    
    public static function orders_bulk_cancel($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        $order_ids = array_map('intval', $data['order_ids'] ?? []);
        $reason = sanitize_textarea_field($data['reason'] ?? 'Bulk cancelled');
        
        if (empty($order_ids)) {
            return SF_Response::validation_error([
                ['field' => 'order_ids', 'code' => 'REQUIRED', 'message' => 'Order IDs are required']
            ]);
        }
        
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_orders SET status = 'cancelled', cancel_reason = %s, updated_at = %s WHERE tenant_id = %d AND id IN ($placeholders)",
            array_merge([$reason, current_time('mysql'), $t], $order_ids)
        ));
        
        $updated_count = $wpdb->rows_affected;
        
        // Log history for each order
        foreach ($order_ids as $order_id) {
            $wpdb->insert($wpdb->prefix . 'sf_order_history', [
                'tenant_id' => $t,
                'order_id' => $order_id,
                'status' => 'cancelled',
                'notes' => $reason,
                'changed_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
        }
        
        SF_Audit::log('orders_bulk_cancelled', "$updated_count orders cancelled", null, $t);
        
        return SF_Response::success([
            'updated_count' => $updated_count,
            'reason' => $reason,
            'order_ids' => $order_ids,
        ], "$updated_count orders cancelled successfully");
    }
    
    public static function orders_export($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($status = $request->get_param('status')) {
            $where .= " AND status = %s";
            $params[] = sanitize_text_field($status);
        }
        if ($date_from = $request->get_param('date_from')) {
            $where .= " AND DATE(created_at) >= %s";
            $params[] = sanitize_text_field($date_from);
        }
        if ($date_to = $request->get_param('date_to')) {
            $where .= " AND DATE(created_at) <= %s";
            $params[] = sanitize_text_field($date_to);
        }
        
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT order_number, customer_name, customer_phone, customer_address, customer_state, customer_lga, 
                    total_amount, status, payment_status, created_at, delivered_at 
             FROM {$wpdb->prefix}sf_orders $where ORDER BY created_at DESC LIMIT 10000", $params
        ));
        
        return new WP_REST_Response(['success' => true, 'orders' => $orders, 'count' => count($orders)]);
    }
    
    public static function orders_batch_print($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        $order_ids = array_map('intval', $data['order_ids'] ?? []);
        
        if (empty($order_ids)) {
            return new WP_REST_Response(['success' => false, 'error' => 'No orders specified'], 400);
        }
        
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND id IN ($placeholders)",
            array_merge([$t], $order_ids)
        ));
        
        return new WP_REST_Response(['success' => true, 'orders' => $orders]);
    }
    
    // ==================== PRODUCTS API ====================
    
    public static function products_list($request) {
        global $wpdb;
        $t = self::tenant_id();
        $status = $request->get_param('status') ?: 'active';
        
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, COALESCE(i.quantity, 0) as stock_quantity 
             FROM {$wpdb->prefix}sf_products p 
             LEFT JOIN {$wpdb->prefix}sf_inventory i ON p.id = i.product_id AND i.location_type = 'central'
             WHERE p.tenant_id = %d AND p.status = %s ORDER BY p.name ASC",
            $t, $status
        ));
        
        return new WP_REST_Response(['success' => true, 'products' => $products]);
    }
    
    public static function products_get($request) {
        global $wpdb;
        $product = $wpdb->get_row($wpdb->prepare(
            "SELECT p.*, COALESCE(i.quantity, 0) as stock_quantity 
             FROM {$wpdb->prefix}sf_products p 
             LEFT JOIN {$wpdb->prefix}sf_inventory i ON p.id = i.product_id AND i.location_type = 'central'
             WHERE p.id = %d AND p.tenant_id = %d",
            $request->get_param('id'), self::tenant_id()
        ));
        
        if (!$product) return new WP_REST_Response(['success' => false, 'error' => 'Product not found'], 404);
        return new WP_REST_Response(['success' => true, 'product' => $product]);
    }
    
    public static function products_create($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_products', [
            'tenant_id' => $t,
            'sku' => sanitize_text_field($data['sku'] ?? ''),
            'name' => sanitize_text_field($data['name'] ?? ''),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'category' => sanitize_text_field($data['category'] ?? ''),
            'cost_price' => floatval($data['cost_price'] ?? 0),
            'selling_price' => floatval($data['selling_price'] ?? 0),
            'weight' => floatval($data['weight'] ?? 0),
            'image_url' => esc_url_raw($data['image_url'] ?? ''),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ]);
        
        $product_id = $wpdb->insert_id;
        SF_Audit::log('product_created', "Product created: " . $data['name'], null, $t);
        
        return new WP_REST_Response(['success' => true, 'product_id' => $product_id], 201);
    }
    
    public static function products_update($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $product = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_products WHERE id = %d AND tenant_id = %d", $id, $t));
        if (!$product) return new WP_REST_Response(['success' => false, 'error' => 'Product not found'], 404);
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = ['sku', 'name', 'description', 'category', 'cost_price', 'selling_price', 'weight', 'image_url', 'status'];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $update[$field] = in_array($field, ['cost_price', 'selling_price', 'weight']) ? floatval($data[$field]) : sanitize_text_field($data[$field]);
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_products', $update, ['id' => $id, 'tenant_id' => $t]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Product updated']);
    }
    
    public static function products_delete($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        
        $wpdb->update($wpdb->prefix . 'sf_products', ['status' => 'discontinued', 'updated_at' => current_time('mysql')], ['id' => $id, 'tenant_id' => $t]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Product deleted']);
    }
    
    // ==================== NOTIFICATIONS API ====================
    
    public static function notifications_list($request) {
        global $wpdb;
        $limit = min(100, intval($request->get_param('limit') ?: 50));
        return new WP_REST_Response([
            'success' => true,
            'notifications' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_notifications WHERE tenant_id = %d AND user_id = %d ORDER BY created_at DESC LIMIT %d",
                self::tenant_id(), get_current_user_id(), $limit
            ))
        ]);
    }
    
    public static function notifications_unread_count($request) {
        global $wpdb;
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_notifications WHERE tenant_id = %d AND user_id = %d AND is_read = 0",
            self::tenant_id(), get_current_user_id()
        ));
        return new WP_REST_Response(['success' => true, 'count' => intval($count)]);
    }
    
    public static function notifications_mark_read($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_notifications', 
            ['is_read' => 1, 'read_at' => current_time('mysql')], 
            ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id(), 'user_id' => get_current_user_id()]
        );
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function notifications_mark_all_read($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_notifications', 
            ['is_read' => 1, 'read_at' => current_time('mysql')], 
            ['tenant_id' => self::tenant_id(), 'user_id' => get_current_user_id(), 'is_read' => 0]
        );
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function notifications_delete($request) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'sf_notifications', 
            ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id(), 'user_id' => get_current_user_id()]
        );
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function notifications_clear($request) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'sf_notifications', 
            ['tenant_id' => self::tenant_id(), 'user_id' => get_current_user_id()]
        );
        return new WP_REST_Response(['success' => true]);
    }
    
    // ==================== EXTENDED AUTH ====================
    
    public static function auth_register($request) {
        $data = $request->get_json_params();
        
        $username = sanitize_user($data['username'] ?? '');
        $email = sanitize_email($data['email'] ?? '');
        $password = $data['password'] ?? '';
        
        if (empty($username) || empty($email) || empty($password)) {
            return new WP_REST_Response(['success' => false, 'error' => 'All fields required'], 400);
        }
        
        if (username_exists($username)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Username already exists'], 400);
        }
        if (email_exists($email)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Email already exists'], 400);
        }
        
        $user_id = wp_create_user($username, $password, $email);
        if (is_wp_error($user_id)) {
            return new WP_REST_Response(['success' => false, 'error' => $user_id->get_error_message()], 400);
        }
        
        wp_update_user(['ID' => $user_id, 'display_name' => sanitize_text_field($data['display_name'] ?? $username)]);
        
        return new WP_REST_Response(['success' => true, 'user_id' => $user_id, 'message' => 'Registration successful'], 201);
    }
    
    public static function auth_check_availability($request) {
        $data = $request->get_json_params();
        $result = ['available' => true];
        
        if ($username = $data['username'] ?? '') {
            $result['username_available'] = !username_exists(sanitize_user($username));
        }
        if ($email = $data['email'] ?? '') {
            $result['email_available'] = !email_exists(sanitize_email($email));
        }
        
        return new WP_REST_Response($result);
    }
    
    public static function auth_forgot_password($request) {
        $data = $request->get_json_params();
        $email = sanitize_email($data['email'] ?? '');
        
        if (!$email) {
            return new WP_REST_Response(['success' => false, 'error' => 'Email required'], 400);
        }
        
        $user = get_user_by('email', $email);
        if ($user) {
            $reset_key = get_password_reset_key($user);
            if (!is_wp_error($reset_key)) {
                // In production, send email with reset link
                // For now, just return success
            }
        }
        
        // Always return success to prevent email enumeration
        return new WP_REST_Response(['success' => true, 'message' => 'If that email exists, a reset link has been sent']);
    }
    
    public static function auth_reset_password($request) {
        $data = $request->get_json_params();
        $email = sanitize_email($data['email'] ?? '');
        $key = sanitize_text_field($data['key'] ?? '');
        $password = $data['password'] ?? '';
        
        if (!$email || !$key || !$password) {
            return new WP_REST_Response(['success' => false, 'error' => 'All fields required'], 400);
        }
        
        $user = get_user_by('email', $email);
        if (!$user) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid request'], 400);
        }
        
        $check = check_password_reset_key($key, $user->user_login);
        if (is_wp_error($check)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid or expired reset key'], 400);
        }
        
        wp_set_password($password, $user->ID);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Password reset successful']);
    }
    
    public static function auth_change_password($request) {
        $data = $request->get_json_params();
        $current = $data['current_password'] ?? '';
        $new = $data['new_password'] ?? '';
        
        if (!$current || !$new) {
            return new WP_REST_Response(['success' => false, 'error' => 'Both passwords required'], 400);
        }
        
        $user = wp_get_current_user();
        if (!wp_check_password($current, $user->user_pass, $user->ID)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Current password incorrect'], 400);
        }
        
        wp_set_password($new, $user->ID);
        SF_Audit::log('password_changed', 'User changed password');
        
        return new WP_REST_Response(['success' => true, 'message' => 'Password changed']);
    }
    
    public static function auth_upload_avatar($request) {
        $files = $request->get_file_params();
        if (empty($files['avatar'])) {
            return new WP_REST_Response(['success' => false, 'error' => 'No file uploaded'], 400);
        }
        
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        
        $uploaded = wp_handle_upload($files['avatar'], ['test_form' => false]);
        if (isset($uploaded['error'])) {
            return new WP_REST_Response(['success' => false, 'error' => $uploaded['error']], 400);
        }
        
        update_user_meta(get_current_user_id(), 'sf_avatar_url', $uploaded['url']);
        
        return new WP_REST_Response(['success' => true, 'avatar_url' => $uploaded['url']]);
    }
    
    // ==================== DASHBOARD EXTENDED ====================
    
    public static function dashboard_command_center($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $stats = $wpdb->get_row($wpdb->prepare("
            SELECT 
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                SUM(CASE WHEN status = 'confirmed' AND da_id IS NULL THEN 1 ELSE 0 END) as unassigned_orders,
                SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) as in_transit,
                SUM(CASE WHEN status = 'delivered' AND DATE(delivered_at) = CURDATE() THEN 1 ELSE 0 END) as delivered_today,
                SUM(CASE WHEN status = 'delivered' AND DATE(delivered_at) = CURDATE() THEN total_amount ELSE 0 END) as revenue_today
            FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d
        ", $t));
        
        $active_das = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT da_id) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'in_transit'", $t
        ));
        
        return new WP_REST_Response([
            'success' => true,
            'command_center' => [
                'pending_orders' => intval($stats->pending_orders),
                'unassigned_orders' => intval($stats->unassigned_orders),
                'in_transit' => intval($stats->in_transit),
                'delivered_today' => intval($stats->delivered_today),
                'revenue_today' => floatval($stats->revenue_today),
                'active_das' => intval($active_das),
            ]
        ]);
    }
    
    public static function dashboard_alerts($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $alerts = [];
        
        // Low stock alert
        $low_stock = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_inventory WHERE tenant_id = %d AND quantity <= reorder_level", $t
        ));
        if ($low_stock > 0) {
            $alerts[] = ['type' => 'warning', 'title' => 'Low Stock', 'message' => "$low_stock products are low on stock"];
        }
        
        // Pending orders alert
        $old_pending = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)", $t
        ));
        if ($old_pending > 0) {
            $alerts[] = ['type' => 'danger', 'title' => 'Old Pending Orders', 'message' => "$old_pending orders pending for over 24 hours"];
        }
        
        // Unresolved discrepancies
        $discrepancies = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_discrepancies WHERE tenant_id = %d AND status = 'open'", $t
        ));
        if ($discrepancies > 0) {
            $alerts[] = ['type' => 'warning', 'title' => 'Discrepancies', 'message' => "$discrepancies unresolved discrepancies"];
        }
        
        return new WP_REST_Response(['success' => true, 'alerts' => $alerts]);
    }
    
    // ==================== DA EXTENDED ====================
    
    public static function da_get_stock($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        if (!$da_id) return new WP_REST_Response(['success' => false, 'error' => 'Not a DA'], 403);
        
        return new WP_REST_Response([
            'success' => true,
            'stock' => $wpdb->get_results($wpdb->prepare(
                "SELECT i.*, p.name, p.sku FROM {$wpdb->prefix}sf_inventory i 
                 JOIN {$wpdb->prefix}sf_products p ON i.product_id = p.id 
                 WHERE i.tenant_id = %d AND i.location_type = 'da' AND i.location_id = %d", $t, $da_id
            ))
        ]);
    }
    
    public static function da_get_inventory($request) {
        return self::da_get_stock($request);
    }
    
    public static function da_get_inventory_history($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        return new WP_REST_Response([
            'success' => true,
            'history' => $wpdb->get_results($wpdb->prepare(
                "SELECT m.*, p.name FROM {$wpdb->prefix}sf_stock_movements m 
                 JOIN {$wpdb->prefix}sf_products p ON m.product_id = p.id 
                 WHERE m.tenant_id = %d AND ((m.from_location_type = 'da' AND m.from_location_id = %d) OR (m.to_location_type = 'da' AND m.to_location_id = %d))
                 ORDER BY m.created_at DESC LIMIT 100", $t, $da_id, $da_id
            ))
        ]);
    }
    
    public static function da_record_movement($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_stock_movements', [
            'tenant_id' => $t,
            'product_id' => intval($data['product_id']),
            'movement_type' => sanitize_text_field($data['movement_type']),
            'quantity' => intval($data['quantity']),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'user_id' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        return new WP_REST_Response(['success' => true], 201);
    }
    
    public static function da_record_returns($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        $wpdb->insert($wpdb->prefix . 'sf_stock_movements', [
            'tenant_id' => $t,
            'product_id' => intval($data['product_id']),
            'movement_type' => 'return',
            'quantity' => intval($data['quantity']),
            'from_location_type' => 'da',
            'from_location_id' => $da_id,
            'to_location_type' => 'central',
            'reference_type' => 'return',
            'notes' => sanitize_textarea_field($data['reason'] ?? ''),
            'user_id' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Return recorded'], 201);
    }
    
    public static function da_stock_photos_current($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        $week_start = date('Y-m-d', strtotime('monday this week'));
        
        $audit = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_friday_audits WHERE tenant_id = %d AND da_id = %d AND audit_date >= %s ORDER BY audit_date DESC LIMIT 1",
            $t, $da_id, $week_start
        ));
        
        return new WP_REST_Response([
            'success' => true,
            'submitted' => $audit ? true : false,
            'audit' => $audit,
            'week_start' => $week_start,
        ]);
    }
    
    public static function da_submit_stock_photos($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        $wpdb->insert($wpdb->prefix . 'sf_friday_audits', [
            'tenant_id' => $t,
            'da_id' => $da_id,
            'auditor_id' => get_current_user_id(),
            'audit_date' => current_time('Y-m-d'),
            'actual_stock' => json_encode($data['stock_counts'] ?? []),
            'photo_urls' => json_encode($data['photo_urls'] ?? []),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'status' => 'pending',
            'created_at' => current_time('mysql'),
        ]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Stock photos submitted'], 201);
    }
    
    public static function da_stock_photos_history($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        return new WP_REST_Response([
            'success' => true,
            'history' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_friday_audits WHERE tenant_id = %d AND da_id = %d ORDER BY audit_date DESC LIMIT 20",
                $t, $da_id
            ))
        ]);
    }
    
    public static function da_get_audits($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        return new WP_REST_Response([
            'success' => true,
            'audits' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_friday_audits WHERE tenant_id = %d AND da_id = %d ORDER BY audit_date DESC LIMIT 50",
                $t, $da_id
            ))
        ]);
    }
    
    public static function da_submit_audit($request) {
        return self::da_submit_stock_photos($request);
    }
    
    public static function da_get_bank_details($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT bank_name, account_number, account_name FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d",
            get_current_user_id(), $t
        ));
        
        return new WP_REST_Response(['success' => true, 'bank_details' => $da]);
    }
    
    public static function da_save_bank_details($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_delivery_agents', [
            'bank_name' => sanitize_text_field($data['bank_name'] ?? ''),
            'account_number' => sanitize_text_field($data['account_number'] ?? ''),
            'account_name' => sanitize_text_field($data['account_name'] ?? ''),
            'updated_at' => current_time('mysql'),
        ], ['user_id' => get_current_user_id(), 'tenant_id' => $t]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Bank details saved']);
    }
    
    public static function da_get_notifications($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'notifications' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_notifications WHERE tenant_id = %d AND user_id = %d ORDER BY created_at DESC LIMIT 50",
                self::tenant_id(), get_current_user_id()
            ))
        ]);
    }
    
    public static function da_get_my_payouts($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        return new WP_REST_Response([
            'success' => true,
            'payouts' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_da_payments WHERE tenant_id = %d AND da_id = %d ORDER BY created_at DESC LIMIT 50",
                $t, $da_id
            ))
        ]);
    }
    
    public static function da_get_profile($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da = $wpdb->get_row($wpdb->prepare(
            "SELECT d.*, u.user_email, u.display_name FROM {$wpdb->prefix}sf_delivery_agents d 
             JOIN {$wpdb->users} u ON d.user_id = u.ID 
             WHERE d.user_id = %d AND d.tenant_id = %d",
            get_current_user_id(), $t
        ));
        
        if (!$da) return new WP_REST_Response(['success' => false, 'error' => 'Not a DA'], 403);
        
        return new WP_REST_Response(['success' => true, 'profile' => $da]);
    }
    
    public static function da_get_stats_summary($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        $stats = $wpdb->get_row($wpdb->prepare("
            SELECT 
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status IN ('returned', 'cancelled') THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = 'delivered' THEN da_fee ELSE 0 END) as total_earnings,
                SUM(CASE WHEN status = 'delivered' AND MONTH(delivered_at) = MONTH(CURDATE()) THEN da_fee ELSE 0 END) as month_earnings
            FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND da_id = %d
        ", $t, $da_id));
        
        $dsr = ($stats->delivered + $stats->failed) > 0 ? round(($stats->delivered / ($stats->delivered + $stats->failed)) * 100, 1) : 0;
        
        return new WP_REST_Response([
            'success' => true,
            'stats' => [
                'total_orders' => intval($stats->total_orders),
                'delivered' => intval($stats->delivered),
                'failed' => intval($stats->failed),
                'dsr' => $dsr,
                'total_earnings' => floatval($stats->total_earnings),
                'month_earnings' => floatval($stats->month_earnings),
            ]
        ]);
    }
    
    public static function da_get_my_dsr($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}sf_delivery_agents WHERE user_id = %d AND tenant_id = %d", get_current_user_id(), $t));
        
        $dsr_data = $wpdb->get_results($wpdb->prepare("
            SELECT DATE(delivered_at) as date,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status IN ('returned', 'cancelled') THEN 1 ELSE 0 END) as failed
            FROM {$wpdb->prefix}sf_orders 
            WHERE tenant_id = %d AND da_id = %d AND delivered_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(delivered_at) ORDER BY date DESC
        ", $t, $da_id));
        
        return new WP_REST_Response(['success' => true, 'dsr' => $dsr_data]);
    }
    
    public static function da_update_location($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_delivery_agents', [
            'current_location' => json_encode([
                'lat' => floatval($data['lat']),
                'lng' => floatval($data['lng']),
                'updated_at' => current_time('mysql'),
            ]),
        ], ['user_id' => get_current_user_id(), 'tenant_id' => $t]);
        
        return new WP_REST_Response(['success' => true]);
    }
    
    // ==================== REPORTS API ====================
    
    public static function reports_dsr($request) {
        global $wpdb;
        $t = self::tenant_id();
        $date_from = $request->get_param('date_from') ?: date('Y-m-d', strtotime('-30 days'));
        $date_to = $request->get_param('date_to') ?: date('Y-m-d');
        
        $dsr = $wpdb->get_results($wpdb->prepare("
            SELECT d.id, d.name, d.hub_code,
                COUNT(o.id) as total_orders,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN o.status IN ('returned', 'cancelled') THEN 1 ELSE 0 END) as failed,
                ROUND(SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(o.id), 0), 1) as dsr
            FROM {$wpdb->prefix}sf_delivery_agents d
            LEFT JOIN {$wpdb->prefix}sf_orders o ON d.id = o.da_id AND o.tenant_id = d.tenant_id AND DATE(o.created_at) BETWEEN %s AND %s
            WHERE d.tenant_id = %d AND d.status = 'active'
            GROUP BY d.id ORDER BY dsr DESC
        ", $date_from, $date_to, $t));
        
        return new WP_REST_Response(['success' => true, 'report' => $dsr, 'date_from' => $date_from, 'date_to' => $date_to]);
    }
    
    public static function reports_dsr_export($request) {
        return self::reports_dsr($request);
    }
    
    public static function reports_revenue($request) {
        global $wpdb;
        $t = self::tenant_id();
        $date_from = $request->get_param('date_from') ?: date('Y-m-d', strtotime('-30 days'));
        $date_to = $request->get_param('date_to') ?: date('Y-m-d');
        
        $revenue = $wpdb->get_results($wpdb->prepare("
            SELECT DATE(delivered_at) as date,
                COUNT(*) as orders,
                SUM(total_amount) as revenue,
                SUM(da_fee) as da_costs,
                SUM(telesales_commission) as telesales_costs
            FROM {$wpdb->prefix}sf_orders 
            WHERE tenant_id = %d AND status = 'delivered' AND DATE(delivered_at) BETWEEN %s AND %s
            GROUP BY DATE(delivered_at) ORDER BY date DESC
        ", $t, $date_from, $date_to));
        
        return new WP_REST_Response(['success' => true, 'report' => $revenue]);
    }
    
    public static function reports_orders($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $report = $wpdb->get_row($wpdb->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned
            FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ", $t));
        
        return new WP_REST_Response(['success' => true, 'report' => $report]);
    }
    
    public static function reports_staff_performance($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $telesales = $wpdb->get_results($wpdb->prepare("
            SELECT u.ID, u.display_name,
                COUNT(*) as total_orders,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as revenue
            FROM {$wpdb->users} u
            JOIN {$wpdb->prefix}sf_orders o ON u.ID = o.telesales_id
            WHERE o.tenant_id = %d AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY u.ID ORDER BY delivered DESC
        ", $t));
        
        return new WP_REST_Response(['success' => true, 'telesales' => $telesales]);
    }
    
    public static function reports_patterns($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        // Detect patterns like high cancellation rates, suspicious timing, etc.
        $patterns = [];
        
        // High return rate DAs
        $high_return_das = $wpdb->get_results($wpdb->prepare("
            SELECT d.name, d.hub_code, 
                COUNT(*) as total,
                SUM(CASE WHEN o.status = 'returned' THEN 1 ELSE 0 END) as returns,
                ROUND(SUM(CASE WHEN o.status = 'returned' THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 1) as return_rate
            FROM {$wpdb->prefix}sf_delivery_agents d
            JOIN {$wpdb->prefix}sf_orders o ON d.id = o.da_id
            WHERE d.tenant_id = %d AND o.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY d.id HAVING return_rate > 30 ORDER BY return_rate DESC
        ", $t));
        
        foreach ($high_return_das as $da) {
            $patterns[] = ['type' => 'high_returns', 'severity' => 'warning', 'subject' => $da->name, 'detail' => "{$da->return_rate}% return rate"];
        }
        
        return new WP_REST_Response(['success' => true, 'patterns' => $patterns]);
    }
    
    public static function reports_pattern_alerts($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $alerts = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_fraud_flags WHERE tenant_id = %d AND status IN ('pending', 'investigating') ORDER BY created_at DESC",
            $t
        ));
        
        return new WP_REST_Response(['success' => true, 'alerts' => $alerts]);
    }
    
    public static function reports_analytics($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $analytics = [
            'conversion_rate' => $wpdb->get_var($wpdb->prepare(
                "SELECT ROUND(SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(*), 0), 1) 
                 FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", $t
            )),
            'avg_order_value' => $wpdb->get_var($wpdb->prepare(
                "SELECT ROUND(AVG(total_amount), 2) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", $t
            )),
            'top_states' => $wpdb->get_results($wpdb->prepare(
                "SELECT customer_state as state, COUNT(*) as orders FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY customer_state ORDER BY orders DESC LIMIT 10", $t
            )),
        ];
        
        return new WP_REST_Response(['success' => true, 'analytics' => $analytics]);
    }
    
    // ==================== INVENTORY EXTENDED ====================
    
    public static function inventory_pending_confirmations($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'pending' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_stock_movements WHERE tenant_id = %d AND movement_type = 'transfer' AND notes LIKE '%pending%' ORDER BY created_at DESC",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function inventory_da_accountability($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        return new WP_REST_Response([
            'success' => true,
            'das' => $wpdb->get_results($wpdb->prepare("
                SELECT d.id, d.name, d.hub_code, d.current_balance,
                    COALESCE(SUM(i.quantity), 0) as stock_value,
                    COUNT(DISTINCT disc.id) as open_discrepancies
                FROM {$wpdb->prefix}sf_delivery_agents d
                LEFT JOIN {$wpdb->prefix}sf_inventory i ON d.id = i.location_id AND i.location_type = 'da' AND i.tenant_id = d.tenant_id
                LEFT JOIN {$wpdb->prefix}sf_discrepancies disc ON d.id = disc.da_id AND disc.status = 'open' AND disc.tenant_id = d.tenant_id
                WHERE d.tenant_id = %d AND d.status = 'active'
                GROUP BY d.id ORDER BY d.name
            ", $t))
        ]);
    }
    
    public static function inventory_da_accountability_detail($request) {
        global $wpdb;
        $t = self::tenant_id();
        $da_id = intval($request->get_param('id'));
        
        $da = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d AND tenant_id = %d", $da_id, $t));
        if (!$da) return new WP_REST_Response(['success' => false, 'error' => 'DA not found'], 404);
        
        $stock = $wpdb->get_results($wpdb->prepare(
            "SELECT i.*, p.name FROM {$wpdb->prefix}sf_inventory i JOIN {$wpdb->prefix}sf_products p ON i.product_id = p.id WHERE i.tenant_id = %d AND i.location_type = 'da' AND i.location_id = %d", $t, $da_id
        ));
        
        $discrepancies = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_discrepancies WHERE tenant_id = %d AND da_id = %d ORDER BY created_at DESC LIMIT 20", $t, $da_id
        ));
        
        return new WP_REST_Response(['success' => true, 'da' => $da, 'stock' => $stock, 'discrepancies' => $discrepancies]);
    }
    
    public static function inventory_accountability_alerts($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $alerts = [];
        
        // DAs with high discrepancy count
        $problem_das = $wpdb->get_results($wpdb->prepare("
            SELECT d.name, COUNT(*) as discrepancy_count
            FROM {$wpdb->prefix}sf_delivery_agents d
            JOIN {$wpdb->prefix}sf_discrepancies disc ON d.id = disc.da_id
            WHERE d.tenant_id = %d AND disc.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY d.id HAVING discrepancy_count >= 3
        ", $t));
        
        foreach ($problem_das as $da) {
            $alerts[] = ['type' => 'discrepancy', 'da' => $da->name, 'count' => $da->discrepancy_count];
        }
        
        return new WP_REST_Response(['success' => true, 'alerts' => $alerts]);
    }
    
    public static function inventory_sla_tracker($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'transfers' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_stock_movements WHERE tenant_id = %d AND movement_type = 'transfer' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY created_at DESC",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function inventory_sla_detail($request) {
        global $wpdb;
        $transfer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_stock_movements WHERE id = %d AND tenant_id = %d",
            $request->get_param('id'), self::tenant_id()
        ));
        return new WP_REST_Response(['success' => true, 'transfer' => $transfer]);
    }
    
    public static function inventory_bottleneck_report($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $bottlenecks = $wpdb->get_results($wpdb->prepare("
            SELECT from_location_type, to_location_type,
                COUNT(*) as transfers,
                AVG(TIMESTAMPDIFF(HOUR, created_at, NOW())) as avg_hours
            FROM {$wpdb->prefix}sf_stock_movements 
            WHERE tenant_id = %d AND movement_type = 'transfer' AND notes LIKE '%pending%'
            GROUP BY from_location_type, to_location_type
        ", $t));
        
        return new WP_REST_Response(['success' => true, 'bottlenecks' => $bottlenecks]);
    }
    
    public static function inventory_variance_investigations($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'investigations' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_discrepancies WHERE tenant_id = %d AND status = 'investigating' ORDER BY created_at DESC",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function inventory_send_reminder($request) {
        // In production, send notification to the responsible party
        SF_Audit::log('transfer_reminder_sent', "Reminder sent for transfer #{$request->get_param('id')}");
        return new WP_REST_Response(['success' => true, 'message' => 'Reminder sent']);
    }
    
    public static function inventory_escalate($request) {
        global $wpdb;
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_escalations', [
            'tenant_id' => self::tenant_id(),
            'type' => 'da_issue',
            'priority' => 'high',
            'reference_type' => 'stock_movement',
            'reference_id' => $id,
            'subject' => 'Transfer Escalation',
            'description' => sanitize_textarea_field($data['reason'] ?? 'Transfer SLA breach'),
            'reported_by' => get_current_user_id(),
            'status' => 'open',
            'created_at' => current_time('mysql'),
        ]);
        
        SF_Audit::log('transfer_escalated', "Transfer #$id escalated");
        
        return new WP_REST_Response(['success' => true, 'message' => 'Escalated']);
    }
    
    // ==================== ACCOUNTANT EXTENDED ====================
    
    public static function accountant_get_payouts($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'payouts' => $wpdb->get_results($wpdb->prepare(
                "SELECT p.*, d.name as da_name FROM {$wpdb->prefix}sf_da_payments p 
                 JOIN {$wpdb->prefix}sf_delivery_agents d ON p.da_id = d.id 
                 WHERE p.tenant_id = %d ORDER BY p.created_at DESC LIMIT 100",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function accountant_create_payout($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_da_payments', [
            'tenant_id' => $t,
            'da_id' => intval($data['da_id']),
            'period_start' => sanitize_text_field($data['period_start']),
            'period_end' => sanitize_text_field($data['period_end']),
            'total_deliveries' => intval($data['total_deliveries'] ?? 0),
            'gross_amount' => floatval($data['gross_amount']),
            'deductions' => floatval($data['deductions'] ?? 0),
            'net_amount' => floatval($data['net_amount']),
            'status' => 'pending',
            'created_at' => current_time('mysql'),
        ]);
        
        SF_Audit::log('payout_created', "Payout created for DA #{$data['da_id']}", null, $t);
        
        return new WP_REST_Response(['success' => true, 'payout_id' => $wpdb->insert_id], 201);
    }
    
    public static function accountant_get_payout($request) {
        global $wpdb;
        $payout = $wpdb->get_row($wpdb->prepare(
            "SELECT p.*, d.name as da_name, d.bank_name, d.account_number, d.account_name 
             FROM {$wpdb->prefix}sf_da_payments p 
             JOIN {$wpdb->prefix}sf_delivery_agents d ON p.da_id = d.id 
             WHERE p.id = %d AND p.tenant_id = %d",
            $request->get_param('id'), self::tenant_id()
        ));
        
        if (!$payout) return new WP_REST_Response(['success' => false, 'error' => 'Payout not found'], 404);
        return new WP_REST_Response(['success' => true, 'payout' => $payout]);
    }
    
    public static function accountant_da_balances($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'balances' => $wpdb->get_results($wpdb->prepare(
                "SELECT id, name, hub_code, current_balance, total_earnings FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d AND status = 'active' ORDER BY current_balance DESC",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function accountant_remittances($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'remittances' => $wpdb->get_results($wpdb->prepare(
                "SELECT r.*, d.name as da_name FROM {$wpdb->prefix}sf_remittances r 
                 JOIN {$wpdb->prefix}sf_delivery_agents d ON r.da_id = d.id 
                 WHERE r.tenant_id = %d ORDER BY r.created_at DESC LIMIT 100",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function accountant_unpaid_orders($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'orders' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' AND payment_status != 'paid' ORDER BY delivered_at ASC",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function accountant_payments($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'payments' => $wpdb->get_results($wpdb->prepare(
                "SELECT order_number, customer_name, total_amount, payment_status, payment_method, delivered_at 
                 FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'delivered' ORDER BY delivered_at DESC LIMIT 200",
                self::tenant_id()
            ))
        ]);
    }
    
    // ==================== HR EXTENDED ====================
    
    public static function hr_create_employee($request) {
        $data = $request->get_json_params();
        
        $user_id = wp_create_user(
            sanitize_user($data['username']),
            $data['password'],
            sanitize_email($data['email'])
        );
        
        if (is_wp_error($user_id)) {
            return new WP_REST_Response(['success' => false, 'error' => $user_id->get_error_message()], 400);
        }
        
        wp_update_user(['ID' => $user_id, 'display_name' => sanitize_text_field($data['display_name'] ?? $data['username'])]);
        SF_Tenant::add_user(self::tenant_id(), $user_id, $data['role'] ?? 'sf_telesales');
        
        SF_Audit::log('employee_created', "Employee {$data['username']} created");
        
        return new WP_REST_Response(['success' => true, 'user_id' => $user_id], 201);
    }
    
    public static function hr_update_employee($request) {
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $update = ['ID' => $id];
        if (isset($data['display_name'])) $update['display_name'] = sanitize_text_field($data['display_name']);
        if (isset($data['email'])) $update['user_email'] = sanitize_email($data['email']);
        
        wp_update_user($update);
        
        if (isset($data['role'])) {
            (new WP_User($id))->set_role($data['role']);
        }
        
        return new WP_REST_Response(['success' => true, 'message' => 'Employee updated']);
    }
    
    public static function hr_attendance_summary($request) {
        global $wpdb;
        $t = self::tenant_id();
        $date = $request->get_param('date') ?: date('Y-m-d');
        
        return new WP_REST_Response([
            'success' => true,
            'summary' => $wpdb->get_row($wpdb->prepare("
                SELECT 
                    COUNT(*) as total_staff,
                    SUM(CASE WHEN clock_in IS NOT NULL THEN 1 ELSE 0 END) as clocked_in,
                    AVG(total_hours) as avg_hours
                FROM {$wpdb->prefix}sf_productivity WHERE tenant_id = %d AND work_date = %s
            ", $t, $date)),
            'details' => $wpdb->get_results($wpdb->prepare("
                SELECT p.*, u.display_name FROM {$wpdb->prefix}sf_productivity p 
                JOIN {$wpdb->users} u ON p.user_id = u.ID 
                WHERE p.tenant_id = %d AND p.work_date = %s
            ", $t, $date))
        ]);
    }
    
    public static function hr_approve_leave($request) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'sf_leave_requests', [
            'status' => 'approved',
            'approved_by' => get_current_user_id(),
            'approved_at' => current_time('mysql'),
        ], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Leave approved']);
    }
    
    public static function hr_reject_leave($request) {
        global $wpdb;
        $data = $request->get_json_params();
        
        $wpdb->update($wpdb->prefix . 'sf_leave_requests', [
            'status' => 'rejected',
            'approved_by' => get_current_user_id(),
            'approved_at' => current_time('mysql'),
            'rejection_reason' => sanitize_textarea_field($data['reason'] ?? ''),
        ], ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Leave rejected']);
    }
    
    // ==================== ADMIN EXTENDED ====================
    
    public static function admin_get_zones($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'zones' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_routes WHERE tenant_id = %d ORDER BY name",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function admin_create_zone($request) {
        global $wpdb;
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_routes', [
            'tenant_id' => self::tenant_id(),
            'name' => sanitize_text_field($data['name']),
            'state' => sanitize_text_field($data['state']),
            'lgas' => json_encode($data['lgas'] ?? []),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ]);
        
        return new WP_REST_Response(['success' => true, 'zone_id' => $wpdb->insert_id], 201);
    }
    
    public static function admin_update_zone($request) {
        global $wpdb;
        $data = $request->get_json_params();
        
        $update = ['updated_at' => current_time('mysql')];
        if (isset($data['name'])) $update['name'] = sanitize_text_field($data['name']);
        if (isset($data['state'])) $update['state'] = sanitize_text_field($data['state']);
        if (isset($data['lgas'])) $update['lgas'] = json_encode($data['lgas']);
        if (isset($data['status'])) $update['status'] = sanitize_text_field($data['status']);
        
        $wpdb->update($wpdb->prefix . 'sf_routes', $update, ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function admin_delete_zone($request) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'sf_routes', ['id' => $request->get_param('id'), 'tenant_id' => self::tenant_id()]);
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function admin_activity_log($request) {
        global $wpdb;
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = 50;
        $offset = ($page - 1) * $per_page;
        
        return new WP_REST_Response([
            'success' => true,
            'logs' => $wpdb->get_results($wpdb->prepare(
                "SELECT l.*, u.display_name FROM {$wpdb->prefix}sf_audit_log l 
                 LEFT JOIN {$wpdb->users} u ON l.user_id = u.ID 
                 WHERE l.tenant_id = %d ORDER BY l.created_at DESC LIMIT %d OFFSET %d",
                self::tenant_id(), $per_page, $offset
            ))
        ]);
    }
    
    public static function admin_activity_log_export($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'logs' => $wpdb->get_results($wpdb->prepare(
                "SELECT l.*, u.display_name FROM {$wpdb->prefix}sf_audit_log l 
                 LEFT JOIN {$wpdb->users} u ON l.user_id = u.ID 
                 WHERE l.tenant_id = %d ORDER BY l.created_at DESC LIMIT 10000",
                self::tenant_id()
            ))
        ]);
    }
    
    // ==================== GM EXTENDED ====================
    
    public static function gm_performance($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        $telesales = $wpdb->get_results($wpdb->prepare("
            SELECT u.display_name, tu.role,
                COUNT(o.id) as orders,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as revenue
            FROM {$wpdb->prefix}sf_tenant_users tu
            JOIN {$wpdb->users} u ON tu.user_id = u.ID
            LEFT JOIN {$wpdb->prefix}sf_orders o ON u.ID = o.telesales_id AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            WHERE tu.tenant_id = %d AND tu.role LIKE '%telesales%' AND tu.status = 'active'
            GROUP BY u.ID
        ", $t));
        
        $das = $wpdb->get_results($wpdb->prepare("
            SELECT d.name, d.hub_code,
                COUNT(o.id) as deliveries,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as successful,
                d.current_dsr as dsr
            FROM {$wpdb->prefix}sf_delivery_agents d
            LEFT JOIN {$wpdb->prefix}sf_orders o ON d.id = o.da_id AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            WHERE d.tenant_id = %d AND d.status = 'active'
            GROUP BY d.id
        ", $t));
        
        return new WP_REST_Response(['success' => true, 'telesales' => $telesales, 'delivery_agents' => $das]);
    }
    
    // ==================== TELESALES EXTENDED ====================
    
    public static function telesales_get_packages($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'packages' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_packages WHERE tenant_id = %d ORDER BY name",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function telesales_create_package($request) {
        global $wpdb;
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_packages', [
            'tenant_id' => self::tenant_id(),
            'name' => sanitize_text_field($data['name']),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'products' => json_encode($data['products'] ?? []),
            'price' => floatval($data['price']),
            'compare_price' => floatval($data['compare_price'] ?? 0),
            'shipping_fee' => floatval($data['shipping_fee'] ?? 0),
            'da_fee' => floatval($data['da_fee'] ?? 0),
            'telesales_commission' => floatval($data['telesales_commission'] ?? 0),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ]);
        
        return new WP_REST_Response(['success' => true, 'package_id' => $wpdb->insert_id], 201);
    }
    
    public static function telesales_follow_ups($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        
        return new WP_REST_Response([
            'success' => true,
            'follow_ups' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND telesales_id = %d AND status IN ('pending', 'called') AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY created_at ASC",
                $t, $uid
            ))
        ]);
    }
    
    public static function telesales_check_duplicates($request) {
        global $wpdb;
        $phone = sanitize_text_field($request->get_param('phone'));
        
        if (empty($phone)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Phone required'], 400);
        }
        
        $existing = $wpdb->get_results($wpdb->prepare(
            "SELECT order_number, status, created_at FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND customer_phone = %s ORDER BY created_at DESC LIMIT 5",
            self::tenant_id(), $phone
        ));
        
        return new WP_REST_Response([
            'success' => true,
            'is_duplicate' => count($existing) > 0,
            'existing_orders' => $existing
        ]);
    }
    
    public static function telesales_send_whatsapp($request) {
        $data = $request->get_json_params();
        
        // In production, integrate with WhatsApp Business API
        SF_Audit::log('whatsapp_sent', "WhatsApp sent to {$data['phone']}");
        
        return new WP_REST_Response(['success' => true, 'message' => 'WhatsApp message queued']);
    }
    
    // ==================== SETTINGS API ====================
    
    public static function settings_get_accountability($request) {
        return new WP_REST_Response([
            'success' => true,
            'settings' => SF_Tenant::get_setting(self::tenant_id(), 'accountability_settings') ?: []
        ]);
    }
    
    public static function settings_update_accountability($request) {
        SF_Tenant::update_setting(self::tenant_id(), 'accountability_settings', $request->get_json_params());
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function settings_get_confirmation_rules($request) {
        return new WP_REST_Response([
            'success' => true,
            'rules' => SF_Tenant::get_setting(self::tenant_id(), 'confirmation_rules') ?: []
        ]);
    }
    
    public static function settings_update_confirmation_rules($request) {
        SF_Tenant::update_setting(self::tenant_id(), 'confirmation_rules', $request->get_json_params());
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function settings_get_transfer_sla($request) {
        return new WP_REST_Response([
            'success' => true,
            'sla' => SF_Tenant::get_setting(self::tenant_id(), 'transfer_sla') ?: ['hours' => 24]
        ]);
    }
    
    public static function settings_update_transfer_sla($request) {
        SF_Tenant::update_setting(self::tenant_id(), 'transfer_sla', $request->get_json_params());
        SF_Audit::log('sla_settings_updated', 'Transfer SLA settings updated');
        return new WP_REST_Response(['success' => true]);
    }
    
    public static function settings_transfer_sla_audit($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'audit' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_audit_log WHERE tenant_id = %d AND action = 'sla_settings_updated' ORDER BY created_at DESC LIMIT 50",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function settings_get_webhooks($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'webhooks' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_webhooks WHERE tenant_id = %d",
                self::tenant_id()
            ))
        ]);
    }
    
    // ==================== COMMISSION API ====================
    
    public static function commission_current($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        
        $commission = $wpdb->get_row($wpdb->prepare("
            SELECT 
                SUM(telesales_commission) as total_commission,
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN telesales_commission ELSE 0 END) as earned
            FROM {$wpdb->prefix}sf_orders 
            WHERE tenant_id = %d AND telesales_id = %d AND MONTH(created_at) = MONTH(CURDATE())
        ", $t, $uid));
        
        return new WP_REST_Response(['success' => true, 'commission' => $commission]);
    }
    
    public static function commission_history($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        
        return new WP_REST_Response([
            'success' => true,
            'history' => $wpdb->get_results($wpdb->prepare("
                SELECT DATE_FORMAT(created_at, '%Y-%m') as month,
                    SUM(telesales_commission) as commission,
                    COUNT(*) as orders
                FROM {$wpdb->prefix}sf_orders 
                WHERE tenant_id = %d AND telesales_id = %d AND status = 'delivered'
                GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY month DESC LIMIT 12
            ", $t, $uid))
        ]);
    }
    
    public static function commission_reports($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        return new WP_REST_Response([
            'success' => true,
            'report' => $wpdb->get_results($wpdb->prepare("
                SELECT u.display_name,
                    SUM(o.telesales_commission) as total_commission,
                    COUNT(*) as orders
                FROM {$wpdb->users} u
                JOIN {$wpdb->prefix}sf_orders o ON u.ID = o.telesales_id
                WHERE o.tenant_id = %d AND o.status = 'delivered' AND MONTH(o.created_at) = MONTH(CURDATE())
                GROUP BY u.ID ORDER BY total_commission DESC
            ", $t))
        ]);
    }
    
    public static function commission_summary($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        return new WP_REST_Response([
            'success' => true,
            'summary' => $wpdb->get_row($wpdb->prepare("
                SELECT 
                    SUM(telesales_commission) as total_paid,
                    COUNT(DISTINCT telesales_id) as staff_count,
                    AVG(telesales_commission) as avg_per_order
                FROM {$wpdb->prefix}sf_orders 
                WHERE tenant_id = %d AND status = 'delivered' AND MONTH(created_at) = MONTH(CURDATE())
            ", $t))
        ]);
    }
    
    public static function commission_get_settings($request) {
        return new WP_REST_Response([
            'success' => true,
            'settings' => SF_Tenant::get_setting(self::tenant_id(), 'commission_settings') ?: ['default_rate' => 100]
        ]);
    }
    
    public static function commission_update_settings($request) {
        SF_Tenant::update_setting(self::tenant_id(), 'commission_settings', $request->get_json_params());
        return new WP_REST_Response(['success' => true]);
    }
    
    // ==================== PRODUCTIVITY API ====================
    
    public static function productivity_my_stats($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        
        return new WP_REST_Response([
            'success' => true,
            'stats' => $wpdb->get_row($wpdb->prepare("
                SELECT 
                    SUM(total_hours) as total_hours,
                    SUM(orders_processed) as orders_processed,
                    SUM(calls_made) as calls_made,
                    COUNT(*) as days_worked
                FROM {$wpdb->prefix}sf_productivity 
                WHERE tenant_id = %d AND user_id = %d AND work_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            ", $t, $uid))
        ]);
    }
    
    public static function productivity_my_daily($request) {
        global $wpdb;
        $t = self::tenant_id();
        $uid = get_current_user_id();
        
        return new WP_REST_Response([
            'success' => true,
            'daily' => $wpdb->get_results($wpdb->prepare("
                SELECT * FROM {$wpdb->prefix}sf_productivity 
                WHERE tenant_id = %d AND user_id = %d ORDER BY work_date DESC LIMIT 30
            ", $t, $uid))
        ]);
    }
    
    public static function productivity_live_users($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        return new WP_REST_Response([
            'success' => true,
            'users' => $wpdb->get_results($wpdb->prepare("
                SELECT p.*, u.display_name FROM {$wpdb->prefix}sf_productivity p 
                JOIN {$wpdb->users} u ON p.user_id = u.ID 
                WHERE p.tenant_id = %d AND p.work_date = CURDATE() AND p.clock_out IS NULL
            ", $t))
        ]);
    }
    
    public static function productivity_daily_summary($request) {
        global $wpdb;
        $t = self::tenant_id();
        $date = $request->get_param('date') ?: date('Y-m-d');
        
        return new WP_REST_Response([
            'success' => true,
            'summary' => $wpdb->get_row($wpdb->prepare("
                SELECT 
                    COUNT(*) as total_staff,
                    SUM(total_hours) as total_hours,
                    SUM(orders_processed) as total_orders,
                    SUM(calls_made) as total_calls
                FROM {$wpdb->prefix}sf_productivity WHERE tenant_id = %d AND work_date = %s
            ", $t, $date))
        ]);
    }
    
    public static function productivity_gaming_flags($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        // Detect potential gaming - e.g., very short clock-ins, suspicious patterns
        $flags = $wpdb->get_results($wpdb->prepare("
            SELECT p.*, u.display_name FROM {$wpdb->prefix}sf_productivity p 
            JOIN {$wpdb->users} u ON p.user_id = u.ID 
            WHERE p.tenant_id = %d AND p.total_hours < 1 AND p.orders_processed > 10
            ORDER BY p.work_date DESC LIMIT 50
        ", $t));
        
        return new WP_REST_Response(['success' => true, 'flags' => $flags]);
    }
    
    public static function productivity_stats($request) {
        global $wpdb;
        $t = self::tenant_id();
        
        return new WP_REST_Response([
            'success' => true,
            'stats' => $wpdb->get_results($wpdb->prepare("
                SELECT work_date,
                    COUNT(DISTINCT user_id) as active_users,
                    SUM(total_hours) as total_hours,
                    SUM(orders_processed) as orders,
                    SUM(calls_made) as calls
                FROM {$wpdb->prefix}sf_productivity 
                WHERE tenant_id = %d AND work_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                GROUP BY work_date ORDER BY work_date DESC
            ", $t))
        ]);
    }
    
    // ==================== RETURNS API ====================
    
    public static function returns_list($request) {
        global $wpdb;
        return new WP_REST_Response([
            'success' => true,
            'returns' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d AND status = 'returned' ORDER BY updated_at DESC LIMIT 100",
                self::tenant_id()
            ))
        ]);
    }
    
    public static function returns_process($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d AND tenant_id = %d", $id, $t));
        if (!$order) return new WP_REST_Response(['success' => false, 'error' => 'Order not found'], 404);
        
        // Update order with return processing info
        $wpdb->update($wpdb->prefix . 'sf_orders', [
            'return_reason' => sanitize_textarea_field($data['reason'] ?? ''),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id, 'tenant_id' => $t]);
        
        SF_Audit::log('return_processed', "Return processed for order #{$order->order_number}", null, $t);
        
        return new WP_REST_Response(['success' => true, 'message' => 'Return processed']);
    }
    
    // ==================== CUSTOMERS API ====================
    
    public static function customers_list($request) {
        global $wpdb;
        $t = self::tenant_id();
        $search = $request->get_param('search');
        $page = max(1, intval($request->get_param('page') ?: 1));
        $per_page = min(100, max(1, intval($request->get_param('per_page') ?: 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if ($search) {
            $where .= " AND (name LIKE %s OR phone LIKE %s OR email LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        if ($status = $request->get_param('status')) {
            $where .= " AND status = %s";
            $params[] = sanitize_text_field($status);
        }
        
        if ($state = $request->get_param('state')) {
            $where .= " AND state = %s";
            $params[] = sanitize_text_field($state);
        }
        
        $total = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_customers $where", $params));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $customers = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_customers $where ORDER BY last_order_at DESC LIMIT %d OFFSET %d",
            $params
        ));
        
        return SF_Response::paginated($customers, $page, $per_page, (int) $total);
    }
    
    public static function customers_create($request) {
        global $wpdb;
        $t = self::tenant_id();
        $data = $request->get_json_params();
        
        // Validate
        $validator = new SF_Validator();
        $is_valid = $validator->validate($data, [
            'phone' => 'required|phone',
            'name' => 'nullable|string|max:255',
            'email' => 'nullable|email',
        ]);
        
        if (!$is_valid) {
            return SF_Response::validation_error($validator->get_field_errors());
        }
        
        $phone = SF_Validator::sanitize_phone($data['phone']);
        
        // Check if customer exists
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_customers WHERE tenant_id = %d AND phone = %s",
            $t, $phone
        ));
        
        if ($existing) {
            return SF_Response::conflict(
                'Customer with this phone already exists',
                'Use PUT to update existing customer'
            );
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_customers', [
            'tenant_id' => $t,
            'phone' => $phone,
            'name' => sanitize_text_field($data['name'] ?? ''),
            'email' => sanitize_email($data['email'] ?? ''),
            'address' => sanitize_textarea_field($data['address'] ?? ''),
            'city' => sanitize_text_field($data['city'] ?? ''),
            'state' => sanitize_text_field($data['state'] ?? ''),
            'lga' => sanitize_text_field($data['lga'] ?? ''),
            'landmark' => sanitize_textarea_field($data['landmark'] ?? ''),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ]);
        
        $customer_id = $wpdb->insert_id;
        
        return SF_Response::created([
            'id' => $customer_id,
            'phone' => $phone,
            'name' => sanitize_text_field($data['name'] ?? ''),
            'created_at' => current_time('mysql'),
        ], 'Customer created successfully');
    }
    
    public static function customers_get($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$customer) {
            return SF_Response::not_found('Customer');
        }
        
        // Get recent orders
        $include = explode(',', $request->get_param('include') ?: '');
        
        if (in_array('orders', $include)) {
            $customer->orders = $wpdb->get_results($wpdb->prepare(
                "SELECT id, order_number, status, total_amount, created_at FROM {$wpdb->prefix}sf_orders 
                 WHERE tenant_id = %d AND customer_phone = %s ORDER BY created_at DESC LIMIT 20",
                $t, $customer->phone
            ));
        }
        
        if (in_array('calls', $include)) {
            $customer->calls = $wpdb->get_results($wpdb->prepare(
                "SELECT c.*, u.display_name as agent_name FROM {$wpdb->prefix}sf_call_logs c 
                 LEFT JOIN {$wpdb->users} u ON c.user_id = u.ID 
                 WHERE c.tenant_id = %d AND c.phone = %s ORDER BY c.created_at DESC LIMIT 20",
                $t, $customer->phone
            ));
        }
        
        return SF_Response::success($customer);
    }
    
    public static function customers_update($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        $data = $request->get_json_params();
        
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$customer) {
            return SF_Response::not_found('Customer');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        $allowed = ['name', 'email', 'address', 'city', 'state', 'lga', 'landmark', 'alt_phone', 'notes', 'status', 'tags'];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                if ($field === 'tags' && is_array($data[$field])) {
                    $update[$field] = json_encode($data[$field]);
                } else {
                    $update[$field] = sanitize_text_field($data[$field]);
                }
            }
        }
        
        $wpdb->update($wpdb->prefix . 'sf_customers', $update, ['id' => $id, 'tenant_id' => $t]);
        
        $updated_customer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_customers WHERE id = %d",
            $id
        ));
        
        return SF_Response::success($updated_customer, 'Customer updated successfully');
    }
    
    public static function customers_get_calls($request) {
        global $wpdb;
        $t = self::tenant_id();
        $id = intval($request->get_param('id'));
        
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT phone FROM {$wpdb->prefix}sf_customers WHERE id = %d AND tenant_id = %d",
            $id, $t
        ));
        
        if (!$customer) {
            return SF_Response::not_found('Customer');
        }
        
        $calls = $wpdb->get_results($wpdb->prepare(
            "SELECT c.*, u.display_name as agent_name FROM {$wpdb->prefix}sf_call_logs c 
             LEFT JOIN {$wpdb->users} u ON c.user_id = u.ID 
             WHERE c.tenant_id = %d AND c.phone = %s ORDER BY c.created_at DESC",
            $t, $customer->phone
        ));
        
        return SF_Response::success($calls);
    }
    
    // ==================== HEALTH CHECK ====================
    
    public static function health_check($request) {
        global $wpdb;
        
        $db_ok = $wpdb->get_var("SELECT 1") == 1;
        
        return SF_Response::success([
            'status' => 'healthy',
            'version' => SF_VERSION,
            'api_version' => 'v1',
            'database' => $db_ok ? 'connected' : 'error',
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }
}

add_action('rest_api_init', array('SF_API', 'register_routes'));
