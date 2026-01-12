<?php
/**
 * SystemForce ERP Admin - Multi-Tenant
 */
if (!defined('ABSPATH')) exit;

class SF_Admin {
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_menus'));
        add_action('admin_init', array($this, 'admin_init'));
    }
    
    public function admin_init() {
        // Register settings if needed
    }
    
    public function add_menus() {
        add_menu_page(
            'SystemForce ERP',
            'SystemForce',
            'manage_options',
            'systemforce',
            array($this, 'dashboard_page'),
            'dashicons-building',
            30
        );
        
        add_submenu_page('systemforce', 'Dashboard', 'Dashboard', 'manage_options', 'systemforce', array($this, 'dashboard_page'));
        add_submenu_page('systemforce', 'Tenants', 'Tenants', 'manage_options', 'systemforce-tenants', array($this, 'tenants_page'));
        
        // Analytics & Insights menus
        add_submenu_page('systemforce', 'Insights', '📊 Insights', 'manage_options', 'systemforce-insights', array($this, 'render_insights_page'));
        add_submenu_page('systemforce', 'Analytics', '📊 Analytics', 'manage_options', 'systemforce-analytics', array($this, 'render_analytics_page'));
        add_submenu_page('systemforce', 'Metrics & KPIs', '🎯 Metrics & KPIs', 'manage_options', 'systemforce-metrics', array($this, 'render_metrics_page'));
        add_submenu_page('systemforce', 'Manage Tenants', '👥 Manage Tenants', 'manage_options', 'systemforce-tenant-management', array($this, 'render_tenant_management_page'));
        
        add_submenu_page('systemforce', 'Orders', 'Orders', 'manage_options', 'systemforce-orders', array($this, 'orders_page'));
        add_submenu_page('systemforce', 'Products', 'Products', 'manage_options', 'systemforce-products', array($this, 'products_page'));
        add_submenu_page('systemforce', 'Delivery Agents', 'Delivery Agents', 'manage_options', 'systemforce-das', array($this, 'das_page'));
        add_submenu_page('systemforce', 'Settings', 'Settings', 'manage_options', 'systemforce-settings', array($this, 'settings_page'));
    }
    
    /**
     * Render Insights page
     */
    public function render_insights_page() {
        if (class_exists('SF_Insights_Admin')) {
            SF_Insights_Admin::render_page();
        }
    }
    
    /**
     * Render Analytics page
     */
    public function render_analytics_page() {
        if (class_exists('SF_Analytics_Dashboard')) {
            SF_Analytics_Dashboard::render_page();
        }
    }
    
    /**
     * Render Metrics page
     */
    public function render_metrics_page() {
        if (class_exists('SF_Community_Metrics')) {
            SF_Community_Metrics::render_page();
        }
    }
    
    /**
     * Render Tenant Management page
     */
    public function render_tenant_management_page() {
        if (class_exists('SF_Tenant_Management')) {
            SF_Tenant_Management::render_page();
        }
    }
    
    public function dashboard_page() {
        global $wpdb;
        
        // Get AGGREGATE stats across ALL tenants (SaaS-wide view)
        $total_tenants = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants");
        $active_tenants = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants WHERE status IN ('active', 'trial')");
        $trial_tenants = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants WHERE status = 'trial'");
        $paid_tenants = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        // Orders this month across all tenants
        $orders_month = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
        
        // Revenue this month across all tenants
        $revenue_month = $wpdb->get_var("SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders WHERE status = 'delivered' AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
        
        // Total users across all tenants
        $total_users = $wpdb->get_var("SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}sf_tenant_users");
        
        // Total delivery agents across all tenants
        $total_das = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_delivery_agents WHERE status = 'active'");
        
        // Total products
        $total_products = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_products WHERE status = 'active'");
        
        // Recent tenant registrations
        $recent_tenants = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}sf_tenants ORDER BY created_at DESC LIMIT 5");
        
        ?>
        <div class="wrap sf-admin">
            <h1>🏢 SystemForce ERP - SaaS Dashboard</h1>
            <p style="color: #666; margin-bottom: 20px;">Aggregate metrics across all tenants</p>
            
            <!-- SaaS Overview Stats -->
            <div class="sf-stats-grid">
                <div class="sf-stat-card" style="border-left: 4px solid #f97316;">
                    <div class="sf-stat-icon">🏪</div>
                    <div class="sf-stat-value"><?php echo number_format($total_tenants); ?></div>
                    <div class="sf-stat-label">Total Tenants</div>
                </div>
                <div class="sf-stat-card" style="border-left: 4px solid #10b981;">
                    <div class="sf-stat-icon">✅</div>
                    <div class="sf-stat-value"><?php echo number_format($active_tenants); ?></div>
                    <div class="sf-stat-label">Active Tenants</div>
                </div>
                <div class="sf-stat-card" style="border-left: 4px solid #8b5cf6;">
                    <div class="sf-stat-icon">⏳</div>
                    <div class="sf-stat-value"><?php echo number_format($trial_tenants); ?></div>
                    <div class="sf-stat-label">On Trial</div>
                </div>
                <div class="sf-stat-card" style="border-left: 4px solid #3b82f6;">
                    <div class="sf-stat-icon">💳</div>
                    <div class="sf-stat-value"><?php echo number_format($paid_tenants); ?></div>
                    <div class="sf-stat-label">Paid Tenants</div>
                </div>
            </div>
            
            <!-- Performance Stats -->
            <h2 style="margin-top: 30px;">📊 Platform Performance (This Month)</h2>
            <div class="sf-stats-grid">
                <div class="sf-stat-card">
                    <div class="sf-stat-icon">📦</div>
                    <div class="sf-stat-value"><?php echo number_format($orders_month); ?></div>
                    <div class="sf-stat-label">Total Orders</div>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon">💰</div>
                    <div class="sf-stat-value">₦<?php echo number_format($revenue_month); ?></div>
                    <div class="sf-stat-label">Total Revenue</div>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon">👥</div>
                    <div class="sf-stat-value"><?php echo number_format($total_users); ?></div>
                    <div class="sf-stat-label">Total Users</div>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon">🚚</div>
                    <div class="sf-stat-value"><?php echo number_format($total_das); ?></div>
                    <div class="sf-stat-label">Delivery Agents</div>
                </div>
            </div>
            
            <div class="sf-grid-2" style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 24px;">
                <!-- API Info -->
                <div class="sf-info-box">
                    <h3>🌐 API Endpoint</h3>
                    <code><?php echo home_url('/wp-json/systemforce/v1/'); ?></code>
                    <p>Your React frontend at <strong>app.systemforce.ng</strong> connects to this API.</p>
                </div>
                
                <!-- Quick Links -->
                <div class="sf-info-box">
                    <h3>🔗 Quick Links</h3>
                    <p>
                        <a href="<?php echo admin_url('admin.php?page=systemforce-tenant-management'); ?>" class="button">👥 Manage Tenants</a>
                        <a href="<?php echo admin_url('admin.php?page=systemforce-analytics'); ?>" class="button">📊 Analytics</a>
                        <a href="<?php echo admin_url('admin.php?page=systemforce-metrics'); ?>" class="button">🎯 Metrics</a>
                    </p>
                </div>
            </div>
            
            <!-- Recent Tenants -->
            <div class="sf-info-box" style="margin-top: 24px;">
                <h3>🆕 Recent Tenant Registrations</h3>
                <?php if ($recent_tenants): ?>
                <table class="wp-list-table widefat fixed striped" style="margin-top: 12px;">
                    <thead>
                        <tr>
                            <th>Tenant Name</th>
                            <th>Subdomain</th>
                            <th>Plan</th>
                            <th>Status</th>
                            <th>Registered</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_tenants as $tenant): ?>
                        <tr>
                            <td><strong><?php echo esc_html($tenant->name); ?></strong></td>
                            <td><code><?php echo esc_html($tenant->slug); ?>.systemforce.ng</code></td>
                            <td><?php echo ucfirst($tenant->plan ?: 'starter'); ?></td>
                            <td>
                                <span class="sf-status sf-status-<?php echo $tenant->status; ?>">
                                    <?php echo ucfirst($tenant->status); ?>
                                </span>
                            </td>
                            <td><?php echo human_time_diff(strtotime($tenant->created_at)); ?> ago</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p>No tenants registered yet.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    public function tenants_page() {
        // Super admin only
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to access this page.');
        }
        
        global $wpdb;
        
        // Handle create tenant
        if (isset($_POST['create_tenant']) && wp_verify_nonce($_POST['_wpnonce'], 'sf_create_tenant')) {
            // Validate input
            $tenant_name = sanitize_text_field($_POST['tenant_name'] ?? '');
            $tenant_email = sanitize_email($_POST['tenant_email'] ?? '');
            $tenant_plan = sanitize_text_field($_POST['tenant_plan'] ?? 'starter');
            
            if (empty($tenant_name) || strlen($tenant_name) < 3) {
                echo '<div class="notice notice-error"><p>Tenant name must be at least 3 characters.</p></div>';
            } elseif (!is_email($tenant_email)) {
                echo '<div class="notice notice-error"><p>Invalid email address.</p></div>';
            } else {
                $tenant_id = SF_Tenant::create(array(
                    'name' => $tenant_name,
                    'email' => $tenant_email,
                    'plan' => $tenant_plan,
                ));
                
                if ($tenant_id) {
                    echo '<div class="notice notice-success"><p>Tenant created successfully!</p></div>';
                } else {
                    echo '<div class="notice notice-error"><p>Failed to create tenant.</p></div>';
                }
            }
        }
        
        $tenants = SF_Tenant::get_all();
        ?>
        <div class="wrap sf-admin">
            <h1>Tenants (Businesses)</h1>
            
            <div class="sf-card">
                <h3>Create New Tenant</h3>
                <form method="post">
                    <?php wp_nonce_field('sf_create_tenant'); ?>
                    <table class="form-table">
                        <tr>
                            <th>Business Name</th>
                            <td><input type="text" name="tenant_name" class="regular-text" required></td>
                        </tr>
                        <tr>
                            <th>Email</th>
                            <td><input type="email" name="tenant_email" class="regular-text" required></td>
                        </tr>
                        <tr>
                            <th>Plan</th>
                            <td>
                                <select name="tenant_plan">
                                    <option value="starter">Starter</option>
                                    <option value="growth">Growth</option>
                                    <option value="enterprise">Enterprise</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                    <p><button type="submit" name="create_tenant" class="button button-primary">Create Tenant</button></p>
                </form>
            </div>
            
            <h2>All Tenants</h2>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Slug</th>
                        <th>Plan</th>
                        <th>Status</th>
                        <th>Users</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tenants as $tenant): 
                        $user_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenant_users WHERE tenant_id = %d", $tenant->id));
                    ?>
                    <tr>
                        <td><?php echo $tenant->id; ?></td>
                        <td><strong><?php echo esc_html($tenant->name); ?></strong></td>
                        <td><code><?php echo esc_html($tenant->slug); ?></code></td>
                        <td><?php echo ucfirst($tenant->plan); ?></td>
                        <td><span class="sf-status sf-status-<?php echo $tenant->status; ?>"><?php echo ucfirst($tenant->status); ?></span></td>
                        <td><?php echo $user_count; ?></td>
                        <td><?php echo date('M j, Y', strtotime($tenant->created_at)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    public function orders_page() {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d ORDER BY created_at DESC LIMIT 100",
            $tenant_id
        ));
        ?>
        <div class="wrap sf-admin">
            <h1>Orders</h1>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                    <tr><td colspan="6">No orders found.</td></tr>
                    <?php else: foreach ($orders as $order): ?>
                    <tr>
                        <td><strong><?php echo esc_html($order->order_number); ?></strong></td>
                        <td><?php echo esc_html($order->customer_name); ?><br><small><?php echo esc_html($order->customer_phone); ?></small></td>
                        <td>₦<?php echo number_format($order->total_amount); ?></td>
                        <td><span class="sf-status sf-status-<?php echo $order->status; ?>"><?php echo ucfirst($order->status); ?></span></td>
                        <td><?php echo ucfirst($order->payment_status); ?></td>
                        <td><?php echo date('M j, Y g:ia', strtotime($order->created_at)); ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    public function products_page() {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        
        // Handle create product
        if (isset($_POST['create_product']) && wp_verify_nonce($_POST['_wpnonce'], 'sf_create_product')) {
            $wpdb->insert($wpdb->prefix . 'sf_products', array(
                'tenant_id' => $tenant_id,
                'name' => sanitize_text_field($_POST['product_name']),
                'selling_price' => floatval($_POST['product_price']),
                'status' => 'active',
                'created_at' => current_time('mysql'),
            ));
            echo '<div class="notice notice-success"><p>Product created!</p></div>';
        }
        
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_products WHERE tenant_id = %d ORDER BY name",
            $tenant_id
        ));
        ?>
        <div class="wrap sf-admin">
            <h1>Products</h1>
            
            <div class="sf-card">
                <h3>Add Product</h3>
                <form method="post" style="display:flex;gap:10px;align-items:end;">
                    <?php wp_nonce_field('sf_create_product'); ?>
                    <div>
                        <label>Name</label><br>
                        <input type="text" name="product_name" required>
                    </div>
                    <div>
                        <label>Price (₦)</label><br>
                        <input type="number" name="product_price" step="0.01" required>
                    </div>
                    <button type="submit" name="create_product" class="button button-primary">Add Product</button>
                </form>
            </div>
            
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr><th>ID</th><th>Name</th><th>Price</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $p): ?>
                    <tr>
                        <td><?php echo $p->id; ?></td>
                        <td><?php echo esc_html($p->name); ?></td>
                        <td>₦<?php echo number_format($p->selling_price); ?></td>
                        <td><?php echo ucfirst($p->status); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    public function das_page() {
        global $wpdb;
        $tenant_id = SF_Database::get_current_tenant_id();
        $das = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_delivery_agents WHERE tenant_id = %d ORDER BY name",
            $tenant_id
        ));
        ?>
        <div class="wrap sf-admin">
            <h1>Delivery Agents</h1>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr><th>Hub Code</th><th>Name</th><th>Phone</th><th>State</th><th>Status</th><th>DSR</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($das)): ?>
                    <tr><td colspan="6">No delivery agents found.</td></tr>
                    <?php else: foreach ($das as $da): ?>
                    <tr>
                        <td><strong><?php echo esc_html($da->hub_code); ?></strong></td>
                        <td><?php echo esc_html($da->name); ?></td>
                        <td><?php echo esc_html($da->phone); ?></td>
                        <td><?php echo esc_html($da->state); ?></td>
                        <td><span class="sf-status sf-status-<?php echo $da->status; ?>"><?php echo ucfirst($da->status); ?></span></td>
                        <td><?php echo $da->current_dsr; ?>%</td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    public function settings_page() {
        $tenant_id = SF_Database::get_current_tenant_id();
        $tenant = SF_Tenant::get($tenant_id);
        
        if (isset($_POST['save_settings']) && wp_verify_nonce($_POST['_wpnonce'], 'sf_settings')) {
            SF_Tenant::update($tenant_id, array(
                'name' => sanitize_text_field($_POST['business_name']),
                'primary_color' => sanitize_hex_color($_POST['primary_color']),
                'logo_url' => esc_url_raw($_POST['logo_url']),
            ));
            $tenant = SF_Tenant::get($tenant_id);
            echo '<div class="notice notice-success"><p>Settings saved!</p></div>';
        }
        ?>
        <div class="wrap sf-admin">
            <h1>Settings</h1>
            <form method="post">
                <?php wp_nonce_field('sf_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th>Business Name</th>
                        <td><input type="text" name="business_name" value="<?php echo esc_attr($tenant->name ?? ''); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th>Logo URL</th>
                        <td><input type="url" name="logo_url" value="<?php echo esc_attr($tenant->logo_url ?? ''); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th>Primary Color</th>
                        <td><input type="color" name="primary_color" value="<?php echo esc_attr($tenant->primary_color ?? '#f97316'); ?>"></td>
                    </tr>
                    <tr>
                        <th>API Base URL</th>
                        <td><code><?php echo home_url('/wp-json/systemforce/v1/'); ?></code></td>
                    </tr>
                    <tr>
                        <th>JWT Secret</th>
                        <td><code>Define SF_JWT_SECRET in wp-config.php for custom secret</code></td>
                    </tr>
                </table>
                <p><button type="submit" name="save_settings" class="button button-primary">Save Settings</button></p>
            </form>
        </div>
        <?php
    }
}

new SF_Admin();
