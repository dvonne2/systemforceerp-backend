<?php
/**
 * SystemForce ERP Tenant Onboarding
 * 
 * Backend support for guided tenant onboarding experience
 * 
 * @package SystemForce_ERP
 * @since 5.4.1
 */

if (!defined('ABSPATH')) exit;

class SF_Tenant_Onboarding {
    
    private static $instance = null;
    
    // Onboarding steps
    const STEPS = [
        'company_profile' => [
            'title' => 'Company Profile',
            'description' => 'Set up your company information',
            'required' => true,
            'fields' => ['company_name', 'phone', 'email', 'address', 'state', 'logo']
        ],
        'team_setup' => [
            'title' => 'Add Team Members',
            'description' => 'Invite your team to the platform',
            'required' => false,
            'fields' => ['users']
        ],
        'settings_config' => [
            'title' => 'Configure Settings',
            'description' => 'Set up delivery fees, payment methods, etc.',
            'required' => false,
            'fields' => ['delivery_fees', 'payment_methods', 'working_hours']
        ],
        'first_product' => [
            'title' => 'Add Your First Product',
            'description' => 'Add at least one product to sell',
            'required' => true,
            'fields' => ['product']
        ],
        'first_order' => [
            'title' => 'Create Test Order',
            'description' => 'Practice creating your first order',
            'required' => false,
            'fields' => ['order']
        ]
    ];
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    /**
     * Register REST API routes
     */
    public function register_routes(): void {
        register_rest_route('systemforce/v1', '/onboarding/status', [
            'methods' => 'GET',
            'callback' => [$this, 'get_onboarding_status'],
            'permission_callback' => function() {
                return current_user_can('sf_manage_tenant');
            }
        ]);
        
        register_rest_route('systemforce/v1', '/onboarding/step/(?P<step>[a-z_]+)', [
            'methods' => 'POST',
            'callback' => [$this, 'complete_step'],
            'permission_callback' => function() {
                return current_user_can('sf_manage_tenant');
            },
            'args' => [
                'step' => [
                    'required' => true,
                    'validate_callback' => function($param) {
                        return array_key_exists($param, self::STEPS);
                    }
                ]
            ]
        ]);
        
        register_rest_route('systemforce/v1', '/onboarding/skip', [
            'methods' => 'POST',
            'callback' => [$this, 'skip_onboarding'],
            'permission_callback' => function() {
                return current_user_can('sf_manage_tenant');
            }
        ]);
        
        register_rest_route('systemforce/v1', '/onboarding/checklist', [
            'methods' => 'GET',
            'callback' => [$this, 'get_checklist'],
            'permission_callback' => function() {
                return current_user_can('read');
            }
        ]);
    }
    
    /**
     * Get onboarding status for tenant
     */
    public function get_onboarding_status($request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        $completed_steps = get_option("sf_onboarding_completed_{$tenant_id}", []);
        $skipped = get_option("sf_onboarding_skipped_{$tenant_id}", false);
        
        $steps = [];
        $current_step = null;
        $progress = 0;
        $total_required = 0;
        $completed_required = 0;
        
        foreach (self::STEPS as $key => $step) {
            $is_completed = in_array($key, $completed_steps);
            $steps[$key] = [
                'key' => $key,
                'title' => $step['title'],
                'description' => $step['description'],
                'required' => $step['required'],
                'completed' => $is_completed
            ];
            
            if ($step['required']) {
                $total_required++;
                if ($is_completed) {
                    $completed_required++;
                }
            }
            
            if (!$is_completed && $current_step === null) {
                $current_step = $key;
            }
        }
        
        $progress = $total_required > 0 ? round(($completed_required / $total_required) * 100) : 100;
        $is_complete = $completed_required >= $total_required;
        
        return new WP_REST_Response([
            'tenant_id' => $tenant_id,
            'steps' => array_values($steps),
            'current_step' => $current_step,
            'progress' => $progress,
            'is_complete' => $is_complete,
            'skipped' => $skipped,
            'completed_count' => count($completed_steps),
            'total_steps' => count(self::STEPS)
        ]);
    }
    
    /**
     * Complete an onboarding step
     */
    public function complete_step($request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        $step = $request->get_param('step');
        $data = $request->get_json_params();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        // Process step-specific data
        $result = $this->process_step($step, $data, $tenant_id);
        
        if (is_wp_error($result)) {
            return new WP_REST_Response([
                'error' => $result->get_error_message()
            ], 400);
        }
        
        // Mark step as completed
        $completed_steps = get_option("sf_onboarding_completed_{$tenant_id}", []);
        if (!in_array($step, $completed_steps)) {
            $completed_steps[] = $step;
            update_option("sf_onboarding_completed_{$tenant_id}", $completed_steps);
        }
        
        // Log the completion
        SF_Logger::info('Onboarding step completed', [
            'tenant_id' => $tenant_id,
            'step' => $step,
            'user_id' => get_current_user_id()
        ]);
        
        // Check if all required steps are complete
        $all_complete = $this->check_all_required_complete($tenant_id);
        
        if ($all_complete) {
            // Trigger onboarding complete action
            do_action('sf_tenant_onboarding_complete', $tenant_id);
            
            // Send welcome email
            $this->send_welcome_email($tenant_id);
        }
        
        return new WP_REST_Response([
            'success' => true,
            'step' => $step,
            'all_complete' => $all_complete,
            'result' => $result
        ]);
    }
    
    /**
     * Process step-specific data
     */
    private function process_step(string $step, array $data, int $tenant_id) {
        switch ($step) {
            case 'company_profile':
                return $this->process_company_profile($data, $tenant_id);
                
            case 'team_setup':
                return $this->process_team_setup($data, $tenant_id);
                
            case 'settings_config':
                return $this->process_settings($data, $tenant_id);
                
            case 'first_product':
                return $this->process_first_product($data, $tenant_id);
                
            case 'first_order':
                return $this->process_first_order($data, $tenant_id);
                
            default:
                return ['processed' => true];
        }
    }
    
    /**
     * Process company profile step
     */
    private function process_company_profile(array $data, int $tenant_id) {
        global $wpdb;
        
        $update_data = [];
        
        if (!empty($data['company_name'])) {
            $update_data['name'] = sanitize_text_field($data['company_name']);
        }
        
        if (!empty($data['phone'])) {
            $update_data['phone'] = sanitize_text_field($data['phone']);
        }
        
        if (!empty($data['email'])) {
            $update_data['email'] = sanitize_email($data['email']);
        }
        
        if (!empty($data['address'])) {
            $update_data['address'] = sanitize_textarea_field($data['address']);
        }
        
        if (!empty($data['state'])) {
            $update_data['state'] = sanitize_text_field($data['state']);
        }
        
        if (!empty($update_data)) {
            $wpdb->update(
                $wpdb->prefix . 'sf_tenants',
                $update_data,
                ['id' => $tenant_id]
            );
        }
        
        // Handle logo upload separately if provided
        if (!empty($data['logo_url'])) {
            update_option("sf_tenant_logo_{$tenant_id}", esc_url_raw($data['logo_url']));
        }
        
        return ['profile_updated' => true];
    }
    
    /**
     * Process team setup step
     */
    private function process_team_setup(array $data, int $tenant_id) {
        $invited = [];
        
        if (!empty($data['invites']) && is_array($data['invites'])) {
            foreach ($data['invites'] as $invite) {
                $email = sanitize_email($invite['email'] ?? '');
                $role = sanitize_text_field($invite['role'] ?? 'sf_telesales');
                
                if (is_email($email)) {
                    // Create invitation
                    $result = SF_Registration::invite_user($email, $role, $tenant_id);
                    if (!is_wp_error($result)) {
                        $invited[] = $email;
                    }
                }
            }
        }
        
        return ['invited' => $invited, 'count' => count($invited)];
    }
    
    /**
     * Process settings configuration step
     */
    private function process_settings(array $data, int $tenant_id) {
        $settings = SF_Settings::get_instance();
        
        // Delivery fees
        if (isset($data['delivery_fees'])) {
            $settings->update_setting('delivery_fees', $data['delivery_fees'], $tenant_id);
        }
        
        // Payment methods
        if (isset($data['payment_methods'])) {
            $settings->update_setting('payment_methods', $data['payment_methods'], $tenant_id);
        }
        
        // Working hours
        if (isset($data['working_hours'])) {
            $settings->update_setting('working_hours', $data['working_hours'], $tenant_id);
        }
        
        return ['settings_updated' => true];
    }
    
    /**
     * Process first product step
     */
    private function process_first_product(array $data, int $tenant_id) {
        global $wpdb;
        
        // Check if tenant already has products
        $has_products = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}sf_products WHERE tenant_id = %d LIMIT 1",
            $tenant_id
        ));
        
        if ($has_products) {
            return ['has_products' => true];
        }
        
        // Create sample product if none exist
        if (!empty($data['product'])) {
            $product_id = SF_Products::create([
                'name' => sanitize_text_field($data['product']['name'] ?? 'Sample Product'),
                'sku' => sanitize_text_field($data['product']['sku'] ?? 'SAMPLE-001'),
                'price' => (float) ($data['product']['price'] ?? 5000),
                'cost' => (float) ($data['product']['cost'] ?? 3000),
                'stock' => (int) ($data['product']['stock'] ?? 100)
            ], $tenant_id);
            
            return ['product_id' => $product_id];
        }
        
        return ['skipped' => true];
    }
    
    /**
     * Process first order step
     */
    private function process_first_order(array $data, int $tenant_id) {
        // This step is just a tutorial - mark as complete
        update_option("sf_first_order_tutorial_{$tenant_id}", true);
        return ['tutorial_complete' => true];
    }
    
    /**
     * Skip onboarding
     */
    public function skip_onboarding($request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        update_option("sf_onboarding_skipped_{$tenant_id}", true);
        
        SF_Logger::info('Onboarding skipped', [
            'tenant_id' => $tenant_id,
            'user_id' => get_current_user_id()
        ]);
        
        return new WP_REST_Response(['success' => true, 'skipped' => true]);
    }
    
    /**
     * Get tenant checklist (for dashboard widget)
     */
    public function get_checklist($request): WP_REST_Response {
        $tenant_id = SF_Tenant::get_current_tenant_id();
        
        if (!$tenant_id) {
            return new WP_REST_Response(['error' => 'No tenant context'], 400);
        }
        
        global $wpdb;
        
        $checklist = [
            [
                'id' => 'profile',
                'title' => __('Complete company profile', 'systemforce-erp'),
                'completed' => $this->has_complete_profile($tenant_id),
                'link' => '/settings/company'
            ],
            [
                'id' => 'team',
                'title' => __('Add team members', 'systemforce-erp'),
                'completed' => $this->has_team_members($tenant_id),
                'link' => '/settings/team'
            ],
            [
                'id' => 'products',
                'title' => __('Add your products', 'systemforce-erp'),
                'completed' => $this->has_products($tenant_id),
                'link' => '/products'
            ],
            [
                'id' => 'delivery_agents',
                'title' => __('Set up delivery agents', 'systemforce-erp'),
                'completed' => $this->has_delivery_agents($tenant_id),
                'link' => '/delivery-agents'
            ],
            [
                'id' => 'first_order',
                'title' => __('Create your first order', 'systemforce-erp'),
                'completed' => $this->has_orders($tenant_id),
                'link' => '/orders/create'
            ],
            [
                'id' => 'payment_settings',
                'title' => __('Configure payment settings', 'systemforce-erp'),
                'completed' => $this->has_payment_settings($tenant_id),
                'link' => '/settings/payments'
            ]
        ];
        
        $completed = count(array_filter($checklist, fn($item) => $item['completed']));
        
        return new WP_REST_Response([
            'items' => $checklist,
            'completed' => $completed,
            'total' => count($checklist),
            'progress' => round(($completed / count($checklist)) * 100)
        ]);
    }
    
    /**
     * Check if all required steps are complete
     */
    private function check_all_required_complete(int $tenant_id): bool {
        $completed_steps = get_option("sf_onboarding_completed_{$tenant_id}", []);
        
        foreach (self::STEPS as $key => $step) {
            if ($step['required'] && !in_array($key, $completed_steps)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Send welcome email after onboarding complete
     */
    private function send_welcome_email(int $tenant_id): void {
        global $wpdb;
        
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        
        if (!$tenant || empty($tenant->email)) {
            return;
        }
        
        $subject = __('Welcome to SystemForce ERP - Setup Complete! 🎉', 'systemforce-erp');
        
        $message = sprintf(
            __("Hi %s,\n\nCongratulations! Your SystemForce ERP account is now fully set up.\n\nYou can now:\n✅ Create and manage orders\n✅ Track deliveries\n✅ Monitor your business performance\n\nNeed help? Reply to this email or visit our help center.\n\nBest regards,\nSystemForce Team", 'systemforce-erp'),
            $tenant->name
        );
        
        wp_mail($tenant->email, $subject, $message);
    }
    
    // Helper methods for checklist
    private function has_complete_profile(int $tenant_id): bool {
        global $wpdb;
        $tenant = $wpdb->get_row($wpdb->prepare(
            "SELECT name, phone, email, address FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $tenant_id
        ));
        return $tenant && !empty($tenant->name) && !empty($tenant->phone);
    }
    
    private function has_team_members(int $tenant_id): bool {
        global $wpdb;
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenant_users WHERE tenant_id = %d",
            $tenant_id
        ));
        return $count > 1; // More than just the owner
    }
    
    private function has_products(int $tenant_id): bool {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}sf_products WHERE tenant_id = %d LIMIT 1",
            $tenant_id
        ));
    }
    
    private function has_delivery_agents(int $tenant_id): bool {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d LIMIT 1",
            $tenant_id
        ));
    }
    
    private function has_orders(int $tenant_id): bool {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d LIMIT 1",
            $tenant_id
        ));
    }
    
    private function has_payment_settings(int $tenant_id): bool {
        $settings = get_option("sf_payment_settings_{$tenant_id}", []);
        return !empty($settings);
    }
}

// Initialize
SF_Tenant_Onboarding::get_instance();
