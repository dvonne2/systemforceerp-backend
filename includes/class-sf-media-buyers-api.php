<?php
/**
 * SystemForce ERP - Media Buyers REST API
 * 
 * @package SystemForce_ERP
 * @subpackage Media_Buyers
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Media_Buyers_API {

    const NAMESPACE = 'erp/v1';

    /**
     * Register REST routes
     */
    public static function register_routes() {
        
        // =====================================================================
        // MEDIA BUYER CRUD
        // =====================================================================
        
        // List all media buyers
        register_rest_route(self::NAMESPACE, '/media-buyers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_media_buyers'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Create media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_media_buyer'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get single media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_media_buyer'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Update media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_media_buyer'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Activate media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/activate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'activate_media_buyer'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Suspend media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/suspend', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'suspend_media_buyer'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Terminate media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/terminate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'terminate_media_buyer'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // MEDIA BUYER DASHBOARD (Self-service)
        // =====================================================================
        
        // Get my dashboard (for logged-in media buyer)
        register_rest_route(self::NAMESPACE, '/media-buyers/me/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_my_dashboard'],
            'permission_callback' => [__CLASS__, 'check_media_buyer_permission']
        ]);
        
        // Get specific media buyer's dashboard
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/dashboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_dashboard'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // =====================================================================
        // DAILY STATS
        // =====================================================================
        
        // Get daily stats for media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/daily-stats', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_daily_stats'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Recalculate daily stats
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/daily-stats/recalculate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'recalculate_daily_stats'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // ORDER ATTRIBUTION
        // =====================================================================
        
        // Attribute order to media buyer (called when order is created)
        register_rest_route(self::NAMESPACE, '/media-buyers/orders/attribute', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'attribute_order'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get media buyer's orders
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/orders', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_attributed_orders'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Lookup media buyer by UTM
        register_rest_route(self::NAMESPACE, '/media-buyers/lookup', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'lookup_by_utm'],
            'permission_callback' => '__return_true' // Public for order tracking
        ]);

        // =====================================================================
        // AD SPEND
        // =====================================================================
        
        // Record ad spend
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/ad-spend', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_ad_spend'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get ad spend history
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/ad-spend', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_ad_spend'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Bulk import ad spend (CSV)
        register_rest_route(self::NAMESPACE, '/media-buyers/ad-spend/import', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'import_ad_spend'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // BUDGET MANAGEMENT
        // =====================================================================
        
        // Update ad budget
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/budget', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update_budget'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get budget history
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/budget/history', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_budget_history'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // =====================================================================
        // PAYROLL
        // =====================================================================
        
        // Generate payroll for media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/payroll/generate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_payroll'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Generate payroll for all media buyers
        register_rest_route(self::NAMESPACE, '/media-buyers/payroll/generate-all', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'generate_all_payroll'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get payroll history
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/payroll', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_payroll'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get specific payroll record
        register_rest_route(self::NAMESPACE, '/media-buyers/payroll/(?P<payroll_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_payroll_detail'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Approve payroll
        register_rest_route(self::NAMESPACE, '/media-buyers/payroll/(?P<payroll_id>\d+)/approve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'approve_payroll'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Mark payroll as paid
        register_rest_route(self::NAMESPACE, '/media-buyers/payroll/(?P<payroll_id>\d+)/paid', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'mark_payroll_paid'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get all pending payroll
        register_rest_route(self::NAMESPACE, '/media-buyers/payroll/pending', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pending_payroll'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // BONUSES
        // =====================================================================
        
        // Get media buyer bonuses
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/bonuses', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_bonuses'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Create bonus
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/bonuses', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_bonus'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Approve bonus
        register_rest_route(self::NAMESPACE, '/media-buyers/bonuses/(?P<bonus_id>\d+)/approve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'approve_bonus'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // DAILY REPORTS
        // =====================================================================
        
        // Submit daily report
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/daily-report', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'submit_daily_report'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get daily reports
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/daily-reports', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_daily_reports'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get all today's reports (admin view)
        register_rest_route(self::NAMESPACE, '/media-buyers/daily-reports/today', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_all_today_reports'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);

        // =====================================================================
        // MEETINGS & ATTENDANCE
        // =====================================================================
        
        // Create meeting
        register_rest_route(self::NAMESPACE, '/media-buyers/meetings', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_meeting'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // List meetings
        register_rest_route(self::NAMESPACE, '/media-buyers/meetings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_meetings'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Record attendance
        register_rest_route(self::NAMESPACE, '/media-buyers/meetings/(?P<meeting_id>\d+)/attendance', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'record_attendance'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get media buyer attendance rate
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/attendance', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_attendance'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // =====================================================================
        // LEADERBOARD & ANALYTICS
        // =====================================================================
        
        // Get leaderboard
        register_rest_route(self::NAMESPACE, '/media-buyers/leaderboard', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_leaderboard'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Get overall analytics
        register_rest_route(self::NAMESPACE, '/media-buyers/analytics', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_analytics'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Get compensation calculator (simulation)
        register_rest_route(self::NAMESPACE, '/media-buyers/calculator', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'compensation_calculator'],
            'permission_callback' => '__return_true'
        ]);

        // =====================================================================
        // CLAWBACKS & REFUNDS
        // =====================================================================
        
        // Get pending clawbacks for media buyer
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/clawbacks', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_clawbacks'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
        
        // Process refund clawback (admin only)
        register_rest_route(self::NAMESPACE, '/media-buyers/clawbacks/process', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'process_clawback'],
            'permission_callback' => [__CLASS__, 'check_admin_permission']
        ]);
        
        // Waive clawback (owner only)
        register_rest_route(self::NAMESPACE, '/media-buyers/clawbacks/(?P<clawback_id>\d+)/waive', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'waive_clawback'],
            'permission_callback' => [__CLASS__, 'check_owner_permission']
        ]);

        // =====================================================================
        // CARRYOVER ORDERS
        // =====================================================================
        
        // Get carryover orders
        register_rest_route(self::NAMESPACE, '/media-buyers/(?P<id>\d+)/carryover-orders', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_carryover_orders'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // =====================================================================
        // SELF-SERVICE (MEDIA BUYER READ-ONLY DASHBOARD)
        // =====================================================================
        
        // Get my orders (anonymized - no customer data)
        register_rest_route(self::NAMESPACE, '/media-buyers/me/orders', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_my_orders'],
            'permission_callback' => [__CLASS__, 'check_media_buyer_permission']
        ]);
        
        // Get my earnings ledger
        register_rest_route(self::NAMESPACE, '/media-buyers/me/earnings', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_my_earnings'],
            'permission_callback' => [__CLASS__, 'check_media_buyer_permission']
        ]);
        
        // Get my clawbacks
        register_rest_route(self::NAMESPACE, '/media-buyers/me/clawbacks', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_my_clawbacks'],
            'permission_callback' => [__CLASS__, 'check_media_buyer_permission']
        ]);
        
        // Get my carryover orders
        register_rest_route(self::NAMESPACE, '/media-buyers/me/carryover-orders', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_my_carryover_orders'],
            'permission_callback' => [__CLASS__, 'check_media_buyer_permission']
        ]);
        
        // Get my campaigns (ad spend visible)
        register_rest_route(self::NAMESPACE, '/media-buyers/me/campaigns', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_my_campaigns'],
            'permission_callback' => [__CLASS__, 'check_media_buyer_permission']
        ]);
    }

    // =========================================================================
    // PERMISSION CALLBACKS
    // =========================================================================

    public static function check_permission($request) {
        return is_user_logged_in();
    }

    public static function check_admin_permission($request) {
        return current_user_can('manage_options') || current_user_can('sf_manage_media_buyers');
    }

    public static function check_owner_permission($request) {
        return current_user_can('manage_options');
    }

    public static function check_media_buyer_permission($request) {
        // Check if user is a media buyer
        $user_id = get_current_user_id();
        if (!$user_id) return false;
        
        global $wpdb;
        $is_buyer = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyers WHERE user_id = %d AND status = 'ACTIVE'",
            $user_id
        ));
        
        return !empty($is_buyer);
    }

    // =========================================================================
    // API HANDLERS - CRUD
    // =========================================================================

    public static function list_media_buyers($request) {
        $args = [
            'status' => $request->get_param('status'),
            'page' => $request->get_param('page') ?: 1,
            'per_page' => $request->get_param('per_page') ?: 20
        ];
        
        $result = SF_Media_Buyers::list_media_buyers($args);
        return rest_ensure_response($result);
    }

    public static function create_media_buyer($request) {
        $data = $request->get_json_params();
        $result = SF_Media_Buyers::create_media_buyer($data);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response([
            'success' => true,
            'id' => $result,
            'message' => 'Media buyer created successfully'
        ]);
    }

    public static function get_media_buyer($request) {
        $id = $request->get_param('id');
        $buyer = SF_Media_Buyers::get_media_buyer($id);
        
        if (!$buyer) {
            return new WP_REST_Response(['error' => 'Media buyer not found'], 404);
        }
        
        return rest_ensure_response($buyer);
    }

    public static function update_media_buyer($request) {
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        
        $result = SF_Media_Buyers::update_media_buyer($id, $data);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response(['success' => true, 'message' => 'Updated successfully']);
    }

    public static function activate_media_buyer($request) {
        $id = $request->get_param('id');
        $result = SF_Media_Buyers::activate_media_buyer($id);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response(['success' => true, 'message' => 'Media buyer activated']);
    }

    public static function suspend_media_buyer($request) {
        $id = $request->get_param('id');
        $reason = $request->get_param('reason') ?: '';
        
        $result = SF_Media_Buyers::suspend_media_buyer($id, $reason);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response(['success' => true, 'message' => 'Media buyer suspended']);
    }

    public static function terminate_media_buyer($request) {
        $id = $request->get_param('id');
        $reason = $request->get_param('reason') ?: '';
        
        $result = SF_Media_Buyers::terminate_media_buyer($id, $reason);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response(['success' => true, 'message' => 'Media buyer terminated']);
    }

    // =========================================================================
    // API HANDLERS - DASHBOARD
    // =========================================================================

    public static function get_my_dashboard($request) {
        $user_id = get_current_user_id();
        
        global $wpdb;
        $buyer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyers WHERE user_id = %d AND status = 'ACTIVE'",
            $user_id
        ), ARRAY_A);
        
        if (!$buyer) {
            return new WP_REST_Response(['error' => 'Media buyer profile not found'], 404);
        }
        
        $dashboard = SF_Media_Buyers::get_dashboard($buyer['id']);
        return rest_ensure_response($dashboard);
    }

    public static function get_dashboard($request) {
        $id = $request->get_param('id');
        $dashboard = SF_Media_Buyers::get_dashboard($id);
        
        if (is_wp_error($dashboard)) {
            return new WP_REST_Response(['error' => $dashboard->get_error_message()], 400);
        }
        
        return rest_ensure_response($dashboard);
    }

    // =========================================================================
    // API HANDLERS - DAILY STATS
    // =========================================================================

    public static function get_daily_stats($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $start_date = $request->get_param('start_date') ?: date('Y-m-01');
        $end_date = $request->get_param('end_date') ?: date('Y-m-d');
        
        $stats = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_daily_stats 
             WHERE media_buyer_id = %d 
             AND stat_date BETWEEN %s AND %s
             ORDER BY stat_date DESC",
            $id, $start_date, $end_date
        ), ARRAY_A);
        
        return rest_ensure_response($stats);
    }

    public static function recalculate_daily_stats($request) {
        $id = $request->get_param('id');
        $date = $request->get_param('date') ?: current_time('Y-m-d');
        
        $result = SF_Media_Buyers::update_daily_stats($id, $date);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    // =========================================================================
    // API HANDLERS - ORDER ATTRIBUTION
    // =========================================================================

    public static function attribute_order($request) {
        $order_id = $request->get_param('order_id');
        $attribution_data = $request->get_json_params();
        
        $result = SF_Media_Buyers::attribute_order($order_id, $attribution_data);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function get_attributed_orders($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $page = $request->get_param('page') ?: 1;
        $per_page = $request->get_param('per_page') ?: 50;
        
        $where = "media_buyer_id = %d";
        $params = [$id];
        
        if ($start_date) {
            $where .= " AND order_date >= %s";
            $params[] = $start_date;
        }
        if ($end_date) {
            $where .= " AND order_date <= %s";
            $params[] = $end_date;
        }
        
        $offset = ($page - 1) * $per_page;
        $params[] = $per_page;
        $params[] = $offset;
        
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_orders 
             WHERE {$where}
             ORDER BY created_at DESC
             LIMIT %d OFFSET %d",
            $params
        ), ARRAY_A);
        
        return rest_ensure_response($orders);
    }

    public static function lookup_by_utm($request) {
        $utm_code = $request->get_param('utm');
        
        if (!$utm_code) {
            return new WP_REST_Response(['error' => 'UTM code required'], 400);
        }
        
        $buyer = SF_Media_Buyers::get_by_utm_code($utm_code);
        
        if (!$buyer) {
            return new WP_REST_Response(['found' => false]);
        }
        
        return rest_ensure_response([
            'found' => true,
            'media_buyer_id' => $buyer['id'],
            'name' => $buyer['full_name']
        ]);
    }

    // =========================================================================
    // API HANDLERS - AD SPEND
    // =========================================================================

    public static function record_ad_spend($request) {
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        
        $result = SF_Media_Buyers::record_ad_spend($id, $data);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response(['success' => true, 'id' => $result]);
    }

    public static function get_ad_spend($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        
        $where = "media_buyer_id = %d";
        $params = [$id];
        
        if ($start_date) {
            $where .= " AND spend_date >= %s";
            $params[] = $start_date;
        }
        if ($end_date) {
            $where .= " AND spend_date <= %s";
            $params[] = $end_date;
        }
        
        $spend = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_ad_spend 
             WHERE {$where}
             ORDER BY spend_date DESC",
            $params
        ), ARRAY_A);
        
        return rest_ensure_response($spend);
    }

    public static function import_ad_spend($request) {
        // TODO: Implement CSV import
        return rest_ensure_response(['message' => 'Not implemented yet']);
    }

    // =========================================================================
    // API HANDLERS - BUDGET
    // =========================================================================

    public static function update_budget($request) {
        $id = $request->get_param('id');
        $new_budget = $request->get_param('budget');
        $reason = $request->get_param('reason') ?: '';
        
        $result = SF_Media_Buyers::update_ad_budget($id, $new_budget, $reason);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response(['success' => true, 'message' => 'Budget updated']);
    }

    public static function get_budget_history($request) {
        global $wpdb;
        $id = $request->get_param('id');
        
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_budget_history 
             WHERE media_buyer_id = %d
             ORDER BY effective_date DESC",
            $id
        ), ARRAY_A);
        
        return rest_ensure_response($history);
    }

    // =========================================================================
    // API HANDLERS - PAYROLL
    // =========================================================================

    public static function generate_payroll($request) {
        $id = $request->get_param('id');
        $period_type = $request->get_param('period_type') ?: 'FIRST_HALF';
        $month = $request->get_param('month') ?: date('n');
        $year = $request->get_param('year') ?: date('Y');
        
        $result = SF_Media_Buyers::generate_payroll($id, $period_type, $month, $year);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function generate_all_payroll($request) {
        global $wpdb;
        $period_type = $request->get_param('period_type') ?: 'FIRST_HALF';
        $month = $request->get_param('month') ?: date('n');
        $year = $request->get_param('year') ?: date('Y');
        
        // Get all active media buyers
        $buyers = $wpdb->get_col(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyers WHERE status = 'ACTIVE'"
        );
        
        $results = [];
        foreach ($buyers as $buyer_id) {
            $results[$buyer_id] = SF_Media_Buyers::generate_payroll($buyer_id, $period_type, $month, $year);
        }
        
        return rest_ensure_response([
            'generated' => count($results),
            'results' => $results
        ]);
    }

    public static function get_payroll($request) {
        global $wpdb;
        $id = $request->get_param('id');
        
        $payroll = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_payroll 
             WHERE media_buyer_id = %d
             ORDER BY pay_year DESC, pay_month DESC, period_type DESC",
            $id
        ), ARRAY_A);
        
        return rest_ensure_response($payroll);
    }

    public static function get_payroll_detail($request) {
        global $wpdb;
        $payroll_id = $request->get_param('payroll_id');
        
        $payroll = $wpdb->get_row($wpdb->prepare(
            "SELECT p.*, m.full_name, m.email 
             FROM {$wpdb->prefix}sf_media_buyer_payroll p
             JOIN {$wpdb->prefix}sf_media_buyers m ON p.media_buyer_id = m.id
             WHERE p.id = %d",
            $payroll_id
        ), ARRAY_A);
        
        if (!$payroll) {
            return new WP_REST_Response(['error' => 'Payroll not found'], 404);
        }
        
        return rest_ensure_response($payroll);
    }

    public static function approve_payroll($request) {
        $payroll_id = $request->get_param('payroll_id');
        $result = SF_Media_Buyers::approve_payroll($payroll_id);
        
        return rest_ensure_response(['success' => $result !== false, 'message' => 'Payroll approved']);
    }

    public static function mark_payroll_paid($request) {
        $payroll_id = $request->get_param('payroll_id');
        $reference = $request->get_param('payment_reference') ?: '';
        
        $result = SF_Media_Buyers::mark_payroll_paid($payroll_id, $reference);
        
        return rest_ensure_response(['success' => $result !== false, 'message' => 'Payroll marked as paid']);
    }

    public static function get_pending_payroll($request) {
        global $wpdb;
        
        $pending = $wpdb->get_results(
            "SELECT p.*, m.full_name, m.email 
             FROM {$wpdb->prefix}sf_media_buyer_payroll p
             JOIN {$wpdb->prefix}sf_media_buyers m ON p.media_buyer_id = m.id
             WHERE p.status IN ('DRAFT', 'PENDING_APPROVAL', 'APPROVED')
             ORDER BY p.pay_year DESC, p.pay_month DESC",
            ARRAY_A
        );
        
        return rest_ensure_response($pending);
    }

    // =========================================================================
    // API HANDLERS - BONUSES
    // =========================================================================

    public static function get_bonuses($request) {
        global $wpdb;
        $id = $request->get_param('id');
        
        $bonuses = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_bonuses 
             WHERE media_buyer_id = %d
             ORDER BY earned_date DESC",
            $id
        ), ARRAY_A);
        
        return rest_ensure_response($bonuses);
    }

    public static function create_bonus($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        
        $insert = [
            'tenant_id' => get_current_tenant_id(),
            'media_buyer_id' => $id,
            'bonus_type' => $data['bonus_type'],
            'amount' => floatval($data['amount']),
            'description' => $data['description'] ?? '',
            'conditions_met' => $data['conditions_met'] ?? '',
            'earned_date' => $data['earned_date'] ?? current_time('Y-m-d'),
            'status' => 'PENDING',
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert($wpdb->prefix . 'sf_media_buyer_bonuses', $insert);
        
        return rest_ensure_response(['success' => true, 'id' => $wpdb->insert_id]);
    }

    public static function approve_bonus($request) {
        global $wpdb;
        $bonus_id = $request->get_param('bonus_id');
        
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_bonuses',
            [
                'status' => 'APPROVED',
                'approved_by' => get_current_user_id()
            ],
            ['id' => $bonus_id]
        );
        
        return rest_ensure_response(['success' => true]);
    }

    // =========================================================================
    // API HANDLERS - DAILY REPORTS
    // =========================================================================

    public static function submit_daily_report($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $data = $request->get_json_params();
        $report_date = $data['report_date'] ?? current_time('Y-m-d');
        
        // Check if on time (before 5 PM)
        $on_time = (int)current_time('H') < 17;
        
        $insert = [
            'tenant_id' => get_current_tenant_id(),
            'media_buyer_id' => $id,
            'report_date' => $report_date,
            'orders_today' => intval($data['orders_today'] ?? 0),
            'ad_spend_today' => floatval($data['ad_spend_today'] ?? 0),
            'top_performing_ad' => $data['top_performing_ad'] ?? '',
            'challenges' => $data['challenges'] ?? '',
            'plans_tomorrow' => $data['plans_tomorrow'] ?? '',
            'notes' => $data['notes'] ?? '',
            'submitted_at' => current_time('mysql'),
            'submitted_on_time' => $on_time ? 1 : 0
        ];
        
        // Upsert
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyer_daily_reports 
             WHERE media_buyer_id = %d AND report_date = %s",
            $id, $report_date
        ));
        
        if ($existing) {
            unset($insert['tenant_id'], $insert['media_buyer_id'], $insert['report_date']);
            $wpdb->update(
                $wpdb->prefix . 'sf_media_buyer_daily_reports',
                $insert,
                ['id' => $existing]
            );
            $report_id = $existing;
        } else {
            $wpdb->insert($wpdb->prefix . 'sf_media_buyer_daily_reports', $insert);
            $report_id = $wpdb->insert_id;
        }
        
        // Update daily stats flag
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_daily_stats',
            [
                'daily_report_submitted' => 1,
                'daily_report_submitted_at' => current_time('mysql')
            ],
            ['media_buyer_id' => $id, 'stat_date' => $report_date]
        );
        
        return rest_ensure_response([
            'success' => true,
            'id' => $report_id,
            'on_time' => $on_time
        ]);
    }

    public static function get_daily_reports($request) {
        global $wpdb;
        $id = $request->get_param('id');
        
        $reports = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_daily_reports 
             WHERE media_buyer_id = %d
             ORDER BY report_date DESC
             LIMIT 30",
            $id
        ), ARRAY_A);
        
        return rest_ensure_response($reports);
    }

    public static function get_all_today_reports($request) {
        global $wpdb;
        $today = current_time('Y-m-d');
        
        $reports = $wpdb->get_results($wpdb->prepare(
            "SELECT r.*, m.full_name 
             FROM {$wpdb->prefix}sf_media_buyer_daily_reports r
             JOIN {$wpdb->prefix}sf_media_buyers m ON r.media_buyer_id = m.id
             WHERE r.report_date = %s
             ORDER BY r.submitted_at DESC",
            $today
        ), ARRAY_A);
        
        // Also get who hasn't submitted
        $not_submitted = $wpdb->get_results($wpdb->prepare(
            "SELECT m.id, m.full_name 
             FROM {$wpdb->prefix}sf_media_buyers m
             WHERE m.status = 'ACTIVE'
             AND m.id NOT IN (
                 SELECT media_buyer_id FROM {$wpdb->prefix}sf_media_buyer_daily_reports 
                 WHERE report_date = %s
             )",
            $today
        ), ARRAY_A);
        
        return rest_ensure_response([
            'submitted' => $reports,
            'not_submitted' => $not_submitted
        ]);
    }

    // =========================================================================
    // API HANDLERS - MEETINGS
    // =========================================================================

    public static function create_meeting($request) {
        global $wpdb;
        $data = $request->get_json_params();
        
        $wpdb->insert($wpdb->prefix . 'sf_media_buyer_meetings', [
            'tenant_id' => get_current_tenant_id(),
            'meeting_date' => $data['meeting_date'],
            'meeting_type' => $data['meeting_type'] ?? 'WEEKLY_STRATEGY',
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            'duration_minutes' => $data['duration_minutes'] ?? 60,
            'created_at' => current_time('mysql'),
            'created_by' => get_current_user_id()
        ]);
        
        return rest_ensure_response(['success' => true, 'id' => $wpdb->insert_id]);
    }

    public static function list_meetings($request) {
        global $wpdb;
        
        $meetings = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}sf_media_buyer_meetings 
             ORDER BY meeting_date DESC
             LIMIT 50",
            ARRAY_A
        );
        
        return rest_ensure_response($meetings);
    }

    public static function record_attendance($request) {
        global $wpdb;
        $meeting_id = $request->get_param('meeting_id');
        $attendees = $request->get_param('attendees'); // Array of {media_buyer_id, status}
        
        foreach ($attendees as $attendee) {
            $wpdb->replace($wpdb->prefix . 'sf_media_buyer_meeting_attendance', [
                'tenant_id' => get_current_tenant_id(),
                'meeting_id' => $meeting_id,
                'media_buyer_id' => $attendee['media_buyer_id'],
                'status' => $attendee['status'],
                'joined_at' => $attendee['joined_at'] ?? null,
                'notes' => $attendee['notes'] ?? ''
            ]);
        }
        
        return rest_ensure_response(['success' => true]);
    }

    public static function get_attendance($request) {
        global $wpdb;
        $id = $request->get_param('id');
        
        $attendance = $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, m.meeting_date, m.meeting_type, m.title 
             FROM {$wpdb->prefix}sf_media_buyer_meeting_attendance a
             JOIN {$wpdb->prefix}sf_media_buyer_meetings m ON a.meeting_id = m.id
             WHERE a.media_buyer_id = %d
             ORDER BY m.meeting_date DESC",
            $id
        ), ARRAY_A);
        
        // Calculate attendance rate
        $total = count($attendance);
        $present = count(array_filter($attendance, fn($a) => $a['status'] === 'PRESENT'));
        $rate = $total > 0 ? round(($present / $total) * 100, 2) : 100;
        
        return rest_ensure_response([
            'attendance_rate' => $rate,
            'total_meetings' => $total,
            'attended' => $present,
            'records' => $attendance
        ]);
    }

    // =========================================================================
    // API HANDLERS - LEADERBOARD & ANALYTICS
    // =========================================================================

    public static function get_leaderboard($request) {
        $period = $request->get_param('period') ?: 'month';
        $leaderboard = SF_Media_Buyers::get_leaderboard($period);
        return rest_ensure_response($leaderboard);
    }

    public static function get_analytics($request) {
        global $wpdb;
        $start_date = $request->get_param('start_date') ?: date('Y-m-01');
        $end_date = $request->get_param('end_date') ?: date('Y-m-d');
        
        // Overall stats
        $overall = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(DISTINCT media_buyer_id) as active_buyers,
                SUM(orders_count) as total_orders,
                SUM(ad_spend) as total_ad_spend,
                SUM(gross_revenue) as total_revenue,
                SUM(total_earned) as total_payroll,
                AVG(cost_per_conversion) as avg_cpc
             FROM {$wpdb->prefix}sf_media_buyer_daily_stats
             WHERE stat_date BETWEEN %s AND %s",
            $start_date, $end_date
        ), ARRAY_A);
        
        // Calculate ROAS
        $overall['roas'] = $overall['total_ad_spend'] > 0 
            ? round($overall['total_revenue'] / $overall['total_ad_spend'], 2) 
            : 0;
        
        // Profit after payroll
        $overall['profit'] = $overall['total_revenue'] - $overall['total_ad_spend'] - $overall['total_payroll'];
        
        return rest_ensure_response($overall);
    }

    public static function compensation_calculator($request) {
        $orders = intval($request->get_param('orders'));
        $ad_spend = floatval($request->get_param('ad_spend'));
        
        $earnings = SF_Media_Buyers::calculate_daily_earnings($orders, $ad_spend);
        
        return rest_ensure_response($earnings);
    }

    // =========================================================================
    // API HANDLERS - CLAWBACKS
    // =========================================================================

    public static function get_clawbacks($request) {
        global $wpdb;
        $id = $request->get_param('id');
        $status = $request->get_param('status'); // PENDING, APPLIED, WAIVED
        
        $where = "media_buyer_id = %d";
        $params = [$id];
        
        if ($status) {
            $where .= " AND clawback_status = %s";
            $params[] = $status;
        }
        
        $clawbacks = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                id,
                order_id,
                CONCAT('VV-ORD-', order_id) as order_reference,
                original_order_date,
                original_order_amount,
                original_commission_paid,
                refund_date,
                refund_amount,
                refund_reason,
                clawback_amount,
                clawback_status,
                clawback_applied_date,
                notes
             FROM {$wpdb->prefix}sf_media_buyer_clawbacks 
             WHERE {$where}
             ORDER BY refund_date DESC",
            $params
        ), ARRAY_A);
        
        return rest_ensure_response($clawbacks);
    }

    public static function process_clawback($request) {
        $order_id = $request->get_param('order_id');
        $refund_amount = floatval($request->get_param('refund_amount'));
        $reason = $request->get_param('reason') ?: 'CUSTOMER_RETURN';
        
        $result = SF_Media_Buyers::process_refund_clawback($order_id, $refund_amount, $reason);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response(['error' => $result->get_error_message()], 400);
        }
        
        return rest_ensure_response($result);
    }

    public static function waive_clawback($request) {
        global $wpdb;
        $clawback_id = $request->get_param('clawback_id');
        $reason = $request->get_param('reason') ?: 'Owner waived';
        
        $wpdb->update(
            $wpdb->prefix . 'sf_media_buyer_clawbacks',
            [
                'clawback_status' => 'WAIVED',
                'notes' => $reason
            ],
            ['id' => $clawback_id]
        );
        
        return rest_ensure_response(['success' => true, 'message' => 'Clawback waived']);
    }

    // =========================================================================
    // API HANDLERS - CARRYOVER
    // =========================================================================

    public static function get_carryover_orders($request) {
        $id = $request->get_param('id');
        $month = $request->get_param('month');
        $year = $request->get_param('year');
        
        $orders = SF_Media_Buyers::get_carryover_orders($id, $month, $year);
        
        return rest_ensure_response($orders);
    }

    // =========================================================================
    // API HANDLERS - SELF-SERVICE (MEDIA BUYER READ-ONLY)
    // =========================================================================

    private static function get_current_media_buyer_id() {
        global $wpdb;
        $user_id = get_current_user_id();
        
        return $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_media_buyers WHERE user_id = %d AND status = 'ACTIVE'",
            $user_id
        ));
    }

    public static function get_my_orders($request) {
        $buyer_id = self::get_current_media_buyer_id();
        
        if (!$buyer_id) {
            return new WP_REST_Response(['error' => 'Media buyer profile not found'], 404);
        }
        
        $args = [
            'start_date' => $request->get_param('start_date'),
            'end_date' => $request->get_param('end_date'),
            'status' => $request->get_param('status'),
            'page' => $request->get_param('page') ?: 1,
            'per_page' => $request->get_param('per_page') ?: 50
        ];
        
        $orders = SF_Media_Buyers::get_my_orders($buyer_id, $args);
        
        return rest_ensure_response($orders);
    }

    public static function get_my_earnings($request) {
        $buyer_id = self::get_current_media_buyer_id();
        
        if (!$buyer_id) {
            return new WP_REST_Response(['error' => 'Media buyer profile not found'], 404);
        }
        
        $month = $request->get_param('month');
        $year = $request->get_param('year');
        
        $earnings = SF_Media_Buyers::get_my_earnings_ledger($buyer_id, $month, $year);
        
        return rest_ensure_response($earnings);
    }

    public static function get_my_clawbacks($request) {
        $buyer_id = self::get_current_media_buyer_id();
        
        if (!$buyer_id) {
            return new WP_REST_Response(['error' => 'Media buyer profile not found'], 404);
        }
        
        // Show all clawbacks (pending, applied, waived) with anonymized order data
        global $wpdb;
        
        $clawbacks = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                id,
                CONCAT('VV-ORD-', order_id) as order_reference,
                original_order_date,
                original_order_amount as order_revenue,
                refund_date,
                refund_amount,
                refund_reason,
                clawback_amount,
                clawback_status,
                clawback_applied_date
             FROM {$wpdb->prefix}sf_media_buyer_clawbacks 
             WHERE media_buyer_id = %d
             ORDER BY refund_date DESC",
            $buyer_id
        ), ARRAY_A);
        
        // Summary
        $pending = array_filter($clawbacks, fn($c) => $c['clawback_status'] === 'PENDING');
        $applied = array_filter($clawbacks, fn($c) => $c['clawback_status'] === 'APPLIED');
        
        return rest_ensure_response([
            'clawbacks' => $clawbacks,
            'summary' => [
                'pending_count' => count($pending),
                'pending_amount' => array_sum(array_column($pending, 'clawback_amount')),
                'applied_count' => count($applied),
                'applied_amount' => array_sum(array_column($applied, 'clawback_amount'))
            ]
        ]);
    }

    public static function get_my_carryover_orders($request) {
        $buyer_id = self::get_current_media_buyer_id();
        
        if (!$buyer_id) {
            return new WP_REST_Response(['error' => 'Media buyer profile not found'], 404);
        }
        
        $month = $request->get_param('month');
        $year = $request->get_param('year');
        
        $orders = SF_Media_Buyers::get_carryover_orders($buyer_id, $month, $year);
        
        // Format with source period info
        foreach ($orders as &$order) {
            $order['source_period'] = sprintf('%s %d', date('F', mktime(0, 0, 0, $order['source_month'], 1)), $order['source_year']);
            $order['closed_period'] = sprintf('%s %d', date('F', mktime(0, 0, 0, $order['close_month'], 1)), $order['close_year']);
            $order['order_reference'] = 'VV-ORD-' . $order['order_id'];
        }
        
        return rest_ensure_response($orders);
    }

    public static function get_my_campaigns($request) {
        $buyer_id = self::get_current_media_buyer_id();
        
        if (!$buyer_id) {
            return new WP_REST_Response(['error' => 'Media buyer profile not found'], 404);
        }
        
        global $wpdb;
        $start_date = $request->get_param('start_date') ?: date('Y-m-01');
        $end_date = $request->get_param('end_date') ?: date('Y-m-d');
        
        // Aggregate by campaign
        $campaigns = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                campaign_name,
                campaign_id,
                platform,
                MIN(spend_date) as first_spend_date,
                MAX(spend_date) as last_spend_date,
                SUM(amount_spent) as total_spend,
                SUM(impressions) as total_impressions,
                SUM(clicks) as total_clicks,
                SUM(conversions) as total_conversions,
                AVG(cpm) as avg_cpm,
                AVG(cpc) as avg_cpc,
                AVG(cost_per_conversion) as avg_cost_per_conversion,
                AVG(ctr) as avg_ctr
             FROM {$wpdb->prefix}sf_media_buyer_ad_spend
             WHERE media_buyer_id = %d 
             AND spend_date BETWEEN %s AND %s
             GROUP BY campaign_id, campaign_name, platform
             ORDER BY total_spend DESC",
            $buyer_id, $start_date, $end_date
        ), ARRAY_A);
        
        // Get orders per campaign
        foreach ($campaigns as &$campaign) {
            $campaign['orders'] = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_media_buyer_orders 
                 WHERE media_buyer_id = %d 
                 AND utm_campaign = %s
                 AND order_date BETWEEN %s AND %s",
                $buyer_id, $campaign['campaign_name'], $start_date, $end_date
            ));
            
            $campaign['revenue'] = $wpdb->get_var($wpdb->prepare(
                "SELECT SUM(order_amount) FROM {$wpdb->prefix}sf_media_buyer_orders 
                 WHERE media_buyer_id = %d 
                 AND utm_campaign = %s
                 AND order_date BETWEEN %s AND %s",
                $buyer_id, $campaign['campaign_name'], $start_date, $end_date
            )) ?: 0;
            
            // ROAS
            $campaign['roas'] = $campaign['total_spend'] > 0 
                ? round($campaign['revenue'] / $campaign['total_spend'], 2) 
                : 0;
        }
        
        // Get buyer's budget info
        $buyer = SF_Media_Buyers::get_media_buyer($buyer_id);
        
        return rest_ensure_response([
            'campaigns' => $campaigns,
            'budget' => [
                'daily_allocated' => $buyer['current_ad_budget'],
                'period_total_spent' => array_sum(array_column($campaigns, 'total_spend'))
            ]
        ]);
    }
}

// Register routes on REST API init
add_action('rest_api_init', ['SF_Media_Buyers_API', 'register_routes']);
