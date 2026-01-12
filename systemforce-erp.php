<?php
/**
 * Plugin Name: SystemForce ERP - Multi-Tenant
 * Plugin URI: https://systemforce.ng
 * Description: Complete multi-tenant ERP system for COD e-commerce operations. Includes complete 24-step Order Lifecycle, 7-tier priority queue, fraud-proof payroll & DA payout, Moniepoint POS reconciliation, Profit First allocation, and full financial controls.
 * Version: 5.3.3
 * Author: SystemForce
 * Author URI: https://systemforce.ng
 * Text Domain: systemforce-erp
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * 
 * v5.3.3 Complete Security & Quality Patch:
 * - Health check endpoints for monitoring
 * - Structured logging system
 * - Idempotency keys for webhooks
 * - Unit test framework
 * - All security issues fixed
 * 
 * v5.3.0 Order Lifecycle System:
 * - Complete 24-step flow from Lead to Cash
 * - 7-tier priority queue for telesales
 * - Fraud-proof commission state machine
 * - DA custody tracking & reconciliation
 * - 48-hour cash remittance deadline
 * - Maker-checker approval workflows
 * - Bank account 7-day change delay
 * - Moniepoint POS auto-matching
 */

if (!defined('ABSPATH')) exit;

// Plugin constants
define('SF_VERSION', '5.4.1');
define('SF_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SF_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SF_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main SystemForce ERP Class - Multi-Tenant
 */
final class SystemForce_ERP {
    
    private static $instance = null;
    
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    private function load_dependencies() {
        // Core classes
        require_once SF_PLUGIN_DIR . 'includes/class-sf-database.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-tenant.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-roles.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-audit.php';
        
        // Monitoring & Logging (v5.3.3)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-logger.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-health.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-idempotency.php';
        
        // Database & API Helpers (v5.4.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-db.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-api-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-api-middleware.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-exceptions.php';
        
        // New API infrastructure (v4.0.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-jwt.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-response.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-validator.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-permissions.php';
        
        // Profit First System (v4.0.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-profit-first-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-profit-first.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-profit-first-api.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-profit-first-hooks.php';
        
        // Cash Ledger Engine (v4.1.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-ledger-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-ledger.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-ledger-api.php';
        
        // Invoice System (v4.2.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-invoice-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-invoice.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-invoice-api.php';
        
        // COGS & Product Costing (v4.3.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cogs-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cogs.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cogs-api.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cogs-hooks.php';
        
        // P&L Statement (v4.4.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-pl-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-pl.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-pl-api.php';
        
        // Cash Flow Statement (v4.5.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cashflow-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cashflow.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-cashflow-api.php';
        
        // Balance Sheet (v4.6.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-balancesheet-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-balancesheet.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-balancesheet-api.php';
        
        // Taxation Module (v4.7.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-tax-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-tax.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-tax-api.php';
        
        // Capital & Loans (v4.8.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-capital-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-capital.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-capital-api.php';
        
        // Operating Cost Tracking (v4.9.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-opcost-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-opcost.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-opcost-api.php';
        
        // Inventory Financial Layer (v4.10.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-invfinance-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-invfinance.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-invfinance-api.php';
        
        // Financial Controls (v4.11.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-fincontrols-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-fincontrols.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-fincontrols-api.php';
        
        // Revenue Recognition (v4.12.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-revrec-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-revrec.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-revrec-api.php';
        
        // Phase 1 COD Decentralized Inventory (v5.0.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-inventory-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-inventory-core.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-bank-settlement.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-pricing-engine.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-inventory-api.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-inventory-hooks.php';
        
        // Phase 3 Intelligence Layer - Stock Forecasting
        require_once SF_PLUGIN_DIR . 'includes/class-sf-stock-forecast.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-stock-forecast-api.php';
        
        // Phase 3 Intelligence Layer - Cash-Linked Replenishment
        require_once SF_PLUGIN_DIR . 'includes/class-sf-replenishment-engine.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-replenishment-api.php';
        
        // Phase 3 Intelligence Layer - Margin Analytics
        require_once SF_PLUGIN_DIR . 'includes/class-sf-margin-analytics.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-margin-analytics-api.php';
        
        // Phase 3 Intelligence Layer - Risk Scoring
        require_once SF_PLUGIN_DIR . 'includes/class-sf-risk-scoring.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-risk-scoring-api.php';
        
        // API classes
        require_once SF_PLUGIN_DIR . 'includes/class-sf-api.php';
        
        // Webhook system (NEW in v3.2.0)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-webhooks.php';
        
        // Tenant Onboarding (v5.4.1)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-tenant-onboarding.php';
        
require_once SF_PLUGIN_DIR . 'includes/class-sf-admin-dashboard.php';
require_once SF_PLUGIN_DIR . 'includes/class-sf-insights.php';
require_once SF_PLUGIN_DIR . 'includes/class-sf-insights-admin.php';
require_once SF_PLUGIN_DIR . 'includes/class-sf-analytics-dashboard.php';
require_once SF_PLUGIN_DIR . 'includes/class-sf-community-metrics.php';
require_once SF_PLUGIN_DIR . 'includes/class-sf-tenant-management.php';
        
        // Feature classes
        require_once SF_PLUGIN_DIR . 'includes/class-sf-orders.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-customers.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-products.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-inventory.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-delivery-agents.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-telesales.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-logistics.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-accountant.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-auditor.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-hr.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-marketing.php';
        
        // Order Lifecycle System (v5.3.0) - Complete 24-step flow
        require_once SF_PLUGIN_DIR . 'includes/class-sf-order-lifecycle-schema.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-order-lifecycle.php';
        
        // Admin
        if (is_admin()) {
            require_once SF_PLUGIN_DIR . 'includes/class-sf-admin.php';
            
            // Initialize dashboard classes for admin scripts/AJAX
            SF_Insights_Admin::init();
            SF_Analytics_Dashboard::init();
            SF_Community_Metrics::init();
            SF_Tenant_Management::init();
        }
        
        // Public Registration (always load for API)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-registration.php';
        
        // StructureAtLast Features (Agent Codes, Leaderboard, Retention, POS)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-structureatlast.php';
        
        // Settings Management (Global + Per-Tenant)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-settings.php';
        
        // Daily Win & WhatsApp Notifications (v5.4.1)
        require_once SF_PLUGIN_DIR . 'includes/class-sf-whatsapp-service.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-whatsapp-admin.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-daily-win-service.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-daily-win-api.php';
        require_once SF_PLUGIN_DIR . 'includes/class-sf-daily-win-cron.php';
    }
    
    private function init_hooks() {
        // Handle CORS preflight OPTIONS requests early (before any other processing)
        add_action('init', array('SF_API', 'handle_preflight'), 1);
        
        // Also handle CORS for non-REST requests (regular WordPress AJAX, etc.)
        add_action('init', array($this, 'handle_global_cors'), 1);
        
        register_activation_hook(__FILE__, array('SF_Database', 'activate'));
        register_deactivation_hook(__FILE__, array('SF_Database', 'deactivate'));
        register_activation_hook(__FILE__, array($this, 'schedule_trial_expiration'));
        register_deactivation_hook(__FILE__, array($this, 'unschedule_trial_expiration'));
        
        // Initialize Phase 1 Inventory System
        SF_Inventory_Hooks::init();
        
        // Initialize Phase 3 Intelligence Layer
        add_action('rest_api_init', ['SF_Stock_Forecast_API', 'register_routes']);
        add_action('rest_api_init', ['SF_Replenishment_API', 'register_routes']);
        add_action('rest_api_init', ['SF_Margin_Analytics_API', 'register_routes']);
        add_action('rest_api_init', ['SF_Risk_Scoring_API', 'register_routes']);
        add_action('sf_after_database_setup', ['SF_Stock_Forecast', 'create_tables']);
        add_action('sf_after_database_setup', ['SF_Replenishment_Engine', 'create_tables']);
        add_action('sf_after_database_setup', ['SF_Margin_Analytics', 'create_tables']);
        add_action('sf_after_database_setup', ['SF_Risk_Scoring', 'create_tables']);
        
        // Daily forecast cron
        add_action('sf_daily_forecast_generation', [__CLASS__, 'run_daily_forecasts']);
        if (!wp_next_scheduled('sf_daily_forecast_generation')) {
            wp_schedule_event(strtotime('today 01:00'), 'daily', 'sf_daily_forecast_generation');
        }
        
        // Replenishment trigger cron (runs at 6 AM daily)
        add_action('sf_process_replenishment_triggers', [__CLASS__, 'run_replenishment_triggers']);
        if (!wp_next_scheduled('sf_process_replenishment_triggers')) {
            wp_schedule_event(strtotime('today 06:00'), 'daily', 'sf_process_replenishment_triggers');
        }
        
        // Margin analytics cron (runs at 2 AM daily)
        add_action('sf_generate_margin_snapshots', [__CLASS__, 'run_margin_snapshots']);
        if (!wp_next_scheduled('sf_generate_margin_snapshots')) {
            wp_schedule_event(strtotime('today 02:00'), 'daily', 'sf_generate_margin_snapshots');
        }
        
        // Risk scoring cron (runs at 3 AM daily - after margin snapshots)
        add_action('sf_generate_risk_scores', [__CLASS__, 'run_risk_scoring']);
        if (!wp_next_scheduled('sf_generate_risk_scores')) {
            wp_schedule_event(strtotime('today 03:00'), 'daily', 'sf_generate_risk_scores');
        }
        
        add_action('init', array($this, 'init'));
        add_action('rest_api_init', array('SF_API', 'register_routes'));
        add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
        
        // Trial expiration cron
        add_action('sf_check_trial_expiration', array($this, 'check_trial_expiration'));
        
        // Schedule if not already scheduled
        if (!wp_next_scheduled('sf_check_trial_expiration')) {
            wp_schedule_event(time(), 'daily', 'sf_check_trial_expiration');
        }
        
        // StructureAtLast crons
        $this->schedule_structureatlast_crons();
        
        // Order Lifecycle System (v5.3.0)
        add_action('sf_after_database_setup', ['SF_Order_Lifecycle_Schema', 'create_tables']);
        add_action('sf_after_database_setup', ['SF_Order_Lifecycle_Schema', 'create_triggers']);
        
        // Hourly cash monitoring cron
        add_action('sf_cron_check_overdue_cash', ['SF_Order_Lifecycle', 'get_instance']);
        if (!wp_next_scheduled('sf_cron_check_overdue_cash')) {
            wp_schedule_event(time(), 'hourly', 'sf_cron_check_overdue_cash');
        }
        
        // Weekly DA reconciliation check (runs Monday)
        add_action('sf_cron_check_reconciliation_deadline', ['SF_Order_Lifecycle', 'get_instance']);
        if (!wp_next_scheduled('sf_cron_check_reconciliation_deadline')) {
            wp_schedule_event(strtotime('next Monday 08:00'), 'daily', 'sf_cron_check_reconciliation_deadline');
        }
    }
    
    public function schedule_trial_expiration() {
        if (!wp_next_scheduled('sf_check_trial_expiration')) {
            wp_schedule_event(time(), 'daily', 'sf_check_trial_expiration');
        }
    }
    
    public function unschedule_trial_expiration() {
        wp_clear_scheduled_hook('sf_check_trial_expiration');
        wp_clear_scheduled_hook('sf_daily_retention_check');
        wp_clear_scheduled_hook('sf_weekly_performance_check');
        wp_clear_scheduled_hook('sf_friday_stock_audit');
    }
    
    /**
     * Schedule StructureAtLast crons
     */
    public function schedule_structureatlast_crons() {
        // Daily retention follow-up check at 9 AM
        if (!wp_next_scheduled('sf_daily_retention_check')) {
            wp_schedule_event(strtotime('today 9:00'), 'daily', 'sf_daily_retention_check');
        }
        
        // Weekly performance review on Sundays at 8 PM
        if (!wp_next_scheduled('sf_weekly_performance_check')) {
            wp_schedule_event(strtotime('next Sunday 20:00'), 'weekly', 'sf_weekly_performance_check');
        }
        
        // Friday stock audit reminder at 10 AM
        if (!wp_next_scheduled('sf_friday_stock_audit')) {
            wp_schedule_event(strtotime('next Friday 10:00'), 'weekly', 'sf_friday_stock_audit');
        }
    }
    
    /**
     * Run daily demand recording and forecast generation
     */
    public static function run_daily_forecasts() {
        global $wpdb;
        
        // Get all active tenants
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        foreach ($tenants as $tenant) {
            // Record yesterday's demands
            SF_Stock_Forecast::record_all_demands(date('Y-m-d', strtotime('-1 day')), $tenant->id);
            
            // Generate forecasts
            SF_Stock_Forecast::generate_all_forecasts(SF_Stock_Forecast::HORIZON_DAILY, $tenant->id);
            
            // Generate replenishment suggestions for all DAs
            $das = $wpdb->get_results($wpdb->prepare(
                "SELECT da.id FROM {$wpdb->prefix}sf_delivery_agents da
                 JOIN {$wpdb->prefix}sf_warehouses w ON w.da_id = da.id
                 WHERE da.tenant_id = %d AND da.status = 'active'",
                $tenant->id
            ));
            
            foreach ($das as $da) {
                // Forecast-based suggestions
                SF_Stock_Forecast::generate_replenishment_suggestions($da->id, $tenant->id);
                
                // Update credit status for cash-linked replenishment
                SF_Replenishment_Engine::calculate_credit_status($da->id, $tenant->id);
            }
        }
    }
    
    /**
     * Run scheduled replenishment triggers
     */
    public static function run_replenishment_triggers() {
        global $wpdb;
        
        // Get all active tenants
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        foreach ($tenants as $tenant) {
            // Process scheduled triggers (daily/weekly)
            SF_Replenishment_Engine::process_scheduled_triggers($tenant->id);
            
            // Process reorder point triggers (critical stockouts)
            SF_Replenishment_Engine::process_reorder_triggers($tenant->id);
        }
    }
    
    /**
     * Run daily margin snapshot generation
     */
    public static function run_margin_snapshots() {
        global $wpdb;
        
        // Get all active tenants
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        foreach ($tenants as $tenant) {
            // Generate daily DA margin snapshots
            SF_Margin_Analytics::generate_da_snapshots(SF_Margin_Analytics::PERIOD_DAILY, null, $tenant->id);
            
            // Generate monthly snapshots on first day of month
            if (date('j') == 1) {
                SF_Margin_Analytics::generate_da_snapshots(SF_Margin_Analytics::PERIOD_MONTHLY, null, $tenant->id);
                SF_Margin_Analytics::generate_regional_snapshots(SF_Margin_Analytics::PERIOD_MONTHLY, null, $tenant->id);
            }
            
            // Generate weekly snapshots on Mondays
            if (date('N') == 1) {
                SF_Margin_Analytics::generate_da_snapshots(SF_Margin_Analytics::PERIOD_WEEKLY, null, $tenant->id);
            }
        }
    }
    
    /**
     * Run daily risk score generation
     */
    public static function run_risk_scoring() {
        global $wpdb;
        
        // Get all active tenants
        $tenants = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        foreach ($tenants as $tenant) {
            // Generate risk scores for all DAs
            SF_Risk_Scoring::generate_all_scores($tenant->id);
        }
    }
    
    /**
     * Check and expire trials older than 14 days
     */
    public function check_trial_expiration() {
        global $wpdb;
        
        // Find all trial tenants created more than 14 days ago
        $expired = $wpdb->get_results($wpdb->prepare(
            "SELECT id, name, owner_id FROM {$wpdb->prefix}sf_tenants 
             WHERE status = 'trial' 
             AND created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            14
        ));
        
        foreach ($expired as $tenant) {
            // Update status to inactive
            $wpdb->update(
                $wpdb->prefix . 'sf_tenants',
                array('status' => 'inactive'),
                array('id' => $tenant->id)
            );
            
            // Log the expiration
            SF_Audit::log('trial_expired', [
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'auto_expired' => true
            ], $tenant->owner_id ?: 0);
        }
        
        // Log how many expired
        if (count($expired) > 0) {
            error_log('[SystemForce] Expired ' . count($expired) . ' trial tenants');
        }
    }
    
    public function init() {
        SF_Roles::init();
        
        // Handle OPTIONS preflight requests for CORS
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, X-API-Key');
            header('Access-Control-Max-Age: 86400');
            exit(0);
        }
    }
    
    public function admin_assets($hook) {
        if (strpos($hook, 'systemforce') !== false) {
            wp_enqueue_style('sf-admin', SF_PLUGIN_URL . 'admin/css/admin.css', array(), SF_VERSION);
        }
    }
    
    /**
     * Handle CORS headers for all requests (not just REST API)
     * Allows all *.systemforce.ng subdomains
     */
    public function handle_global_cors() {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        // Check if origin matches *.systemforce.ng pattern
        if (preg_match('/^https?:\/\/([a-z0-9\-]+\.)?systemforce\.ng$/', $origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Request-ID, X-WP-Nonce, X-Tenant-ID, X-Idempotency-Key');
            header('Access-Control-Allow-Credentials: true');
        }
        
        // Also allow localhost for development
        $dev_origins = ['http://localhost:5173', 'http://localhost:3000', 'http://127.0.0.1:5173', 'http://127.0.0.1:3000'];
        if (in_array($origin, $dev_origins)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Request-ID, X-WP-Nonce, X-Tenant-ID, X-Idempotency-Key');
            header('Access-Control-Allow-Credentials: true');
        }
    }
}

// Initialize
function systemforce_erp() {
    return SystemForce_ERP::instance();
}
add_action('plugins_loaded', 'systemforce_erp');
