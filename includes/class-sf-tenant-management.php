<?php
/**
 * SystemForce ERP - Tenant Management Admin Page
 * 
 * Allows CEO/Admin to:
 * - View all tenants
 * - Reset tenant passwords
 * - Update tenant email
 * - View/regenerate webhook codes
 * - Enable/Disable tenants
 */

if (!defined('ABSPATH')) exit;

class SF_Tenant_Management {
    
    /**
     * Initialize admin page
     */
    public static function init() {
        // Menu is now registered in SF_Admin::add_menus()
        add_action('admin_init', array(__CLASS__, 'handle_actions'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_styles'));
    }
    
    /**
     * Add submenu under SystemForce - DEPRECATED, now in SF_Admin
     */
    public static function add_admin_menu() {
        // Moved to SF_Admin::add_menus()
    }
    
    /**
     * Enqueue admin styles
     */
    public static function enqueue_styles($hook) {
        if ($hook !== 'systemforce_page_systemforce-tenant-management') return;
        
        wp_add_inline_style('wp-admin', '
            .sf-tenant-card {
                background: #fff;
                border: 1px solid #ddd;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 20px;
            }
            .sf-tenant-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 15px;
                padding-bottom: 15px;
                border-bottom: 1px solid #eee;
            }
            .sf-tenant-name {
                font-size: 18px;
                font-weight: 600;
                color: #1d2327;
            }
            .sf-tenant-status {
                padding: 4px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 500;
            }
            .sf-status-active {
                background: #d1fae5;
                color: #065f46;
            }
            .sf-status-trial {
                background: #fef3c7;
                color: #92400e;
            }
            .sf-status-inactive {
                background: #fee2e2;
                color: #991b1b;
            }
            .sf-tenant-details {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 15px;
                margin-bottom: 15px;
            }
            .sf-detail-item label {
                display: block;
                font-size: 11px;
                text-transform: uppercase;
                color: #6b7280;
                margin-bottom: 4px;
            }
            .sf-detail-item span {
                font-size: 14px;
                color: #1f2937;
            }
            .sf-webhook-code {
                font-family: monospace;
                background: #1f2937;
                color: #10b981;
                padding: 8px 12px;
                border-radius: 4px;
                display: inline-block;
            }
            .sf-tenant-actions {
                display: flex;
                gap: 10px;
                flex-wrap: wrap;
                padding-top: 15px;
                border-top: 1px solid #eee;
            }
            .sf-btn {
                padding: 8px 16px;
                border-radius: 6px;
                font-size: 13px;
                cursor: pointer;
                text-decoration: none;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                border: none;
            }
            .sf-btn-primary {
                background: #f97316;
                color: #fff;
            }
            .sf-btn-primary:hover {
                background: #ea580c;
                color: #fff;
            }
            .sf-btn-secondary {
                background: #f3f4f6;
                color: #374151;
            }
            .sf-btn-secondary:hover {
                background: #e5e7eb;
                color: #374151;
            }
            .sf-btn-danger {
                background: #fee2e2;
                color: #991b1b;
            }
            .sf-btn-danger:hover {
                background: #fecaca;
            }
            .sf-modal {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0,0,0,0.5);
                z-index: 99999;
                align-items: center;
                justify-content: center;
            }
            .sf-modal.active {
                display: flex;
            }
            .sf-modal-content {
                background: #fff;
                border-radius: 12px;
                padding: 30px;
                max-width: 500px;
                width: 100%;
                max-height: 90vh;
                overflow-y: auto;
            }
            .sf-modal-title {
                font-size: 20px;
                font-weight: 600;
                margin-bottom: 20px;
            }
            .sf-form-group {
                margin-bottom: 20px;
            }
            .sf-form-group label {
                display: block;
                font-weight: 500;
                margin-bottom: 6px;
            }
            .sf-form-group input {
                width: 100%;
                padding: 10px 12px;
                border: 1px solid #d1d5db;
                border-radius: 6px;
                font-size: 14px;
            }
            .sf-stats-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 20px;
                margin-bottom: 30px;
            }
            .sf-stat-card {
                background: #fff;
                border: 1px solid #ddd;
                border-radius: 8px;
                padding: 20px;
                text-align: center;
            }
            .sf-stat-value {
                font-size: 32px;
                font-weight: 700;
                color: #1f2937;
            }
            .sf-stat-label {
                font-size: 13px;
                color: #6b7280;
                margin-top: 5px;
            }
            .sf-notice {
                padding: 12px 20px;
                border-radius: 6px;
                margin-bottom: 20px;
            }
            .sf-notice-success {
                background: #d1fae5;
                color: #065f46;
                border: 1px solid #a7f3d0;
            }
            .sf-notice-error {
                background: #fee2e2;
                color: #991b1b;
                border: 1px solid #fecaca;
            }
            .sf-search-bar {
                margin-bottom: 20px;
                display: flex;
                gap: 10px;
            }
            .sf-search-bar input {
                flex: 1;
                padding: 10px 15px;
                border: 1px solid #ddd;
                border-radius: 6px;
                font-size: 14px;
            }
        ');
    }
    
    /**
     * Handle admin actions (password reset, etc.)
     */
    public static function handle_actions() {
        if (!current_user_can('manage_options')) return;
        if (!isset($_GET['page']) || $_GET['page'] !== 'systemforce-tenant-management') return;
        
        // Verify nonce for all actions
        if (isset($_POST['sf_action']) && !wp_verify_nonce($_POST['sf_nonce'], 'sf_tenant_action')) {
            wp_die('Security check failed');
        }
        
        // Reset Password
        if (isset($_POST['sf_action']) && $_POST['sf_action'] === 'reset_password') {
            $user_id = intval($_POST['user_id']);
            $new_password = sanitize_text_field($_POST['new_password']);
            
            if ($user_id && $new_password) {
                wp_set_password($new_password, $user_id);
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=password_reset'));
                exit;
            }
        }
        
        // Update Email
        if (isset($_POST['sf_action']) && $_POST['sf_action'] === 'update_email') {
            $user_id = intval($_POST['user_id']);
            $new_email = sanitize_email($_POST['new_email']);
            
            if ($user_id && is_email($new_email)) {
                wp_update_user(array('ID' => $user_id, 'user_email' => $new_email));
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=email_updated'));
                exit;
            }
        }
        
        // Regenerate Webhook Code
        if (isset($_GET['action']) && $_GET['action'] === 'regenerate_webhook') {
            $tenant_id = intval($_GET['tenant_id']);
            if ($tenant_id && wp_verify_nonce($_GET['_wpnonce'], 'regenerate_webhook_' . $tenant_id)) {
                global $wpdb;
                $new_code = 'WH-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 12));
                $wpdb->update(
                    $wpdb->prefix . 'sf_tenants',
                    array('webhook_code' => $new_code),
                    array('id' => $tenant_id)
                );
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=webhook_regenerated'));
                exit;
            }
        }
        
        // Toggle Status
        if (isset($_GET['action']) && $_GET['action'] === 'toggle_status') {
            $tenant_id = intval($_GET['tenant_id']);
            if ($tenant_id && wp_verify_nonce($_GET['_wpnonce'], 'toggle_status_' . $tenant_id)) {
                global $wpdb;
                $tenant = $wpdb->get_row($wpdb->prepare(
                    "SELECT status FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
                    $tenant_id
                ));
                $new_status = in_array($tenant->status, ['active', 'trial']) ? 'inactive' : 'active';
                $wpdb->update(
                    $wpdb->prefix . 'sf_tenants',
                    array('status' => $new_status),
                    array('id' => $tenant_id)
                );
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=status_updated'));
                exit;
            }
        }
        
        // Activate Paid (convert trial to active)
        if (isset($_GET['action']) && $_GET['action'] === 'activate_paid') {
            $tenant_id = intval($_GET['tenant_id']);
            if ($tenant_id && wp_verify_nonce($_GET['_wpnonce'], 'activate_paid_' . $tenant_id)) {
                global $wpdb;
                $wpdb->update(
                    $wpdb->prefix . 'sf_tenants',
                    array('status' => 'active', 'plan' => 'paid'),
                    array('id' => $tenant_id)
                );
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=activated_paid'));
                exit;
            }
        }
        
        // Assign Owner
        if (isset($_POST['sf_action']) && $_POST['sf_action'] === 'assign_owner') {
            $tenant_id = intval($_POST['tenant_id']);
            $user_email = sanitize_email($_POST['owner_email']);
            $user_password = sanitize_text_field($_POST['owner_password']);
            $user_login = sanitize_user($_POST['owner_username']);
            
            if ($tenant_id && is_email($user_email)) {
                global $wpdb;
                
                // Check if user exists
                $existing_user = get_user_by('email', $user_email);
                
                if ($existing_user) {
                    $user_id = $existing_user->ID;
                } else {
                    // Create new user
                    if (empty($user_login)) {
                        $user_login = strstr($user_email, '@', true);
                    }
                    if (empty($user_password)) {
                        $user_password = wp_generate_password(12);
                    }
                    
                    $user_id = wp_create_user($user_login, $user_password, $user_email);
                    
                    if (is_wp_error($user_id)) {
                        wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=owner_error'));
                        exit;
                    }
                    
                    // Assign tenant role
                    $user = new WP_User($user_id);
                    $user->set_role('sf_admin');
                }
                
                // Update tenant with owner
                $wpdb->update(
                    $wpdb->prefix . 'sf_tenants',
                    array('owner_id' => $user_id),
                    array('id' => $tenant_id)
                );
                
                // Link user to tenant in user meta
                update_user_meta($user_id, 'sf_tenant_id', $tenant_id);
                
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=owner_assigned'));
                exit;
            }
        }
        
        // Delete Tenant
        if (isset($_GET['action']) && $_GET['action'] === 'delete_tenant') {
            $tenant_id = intval($_GET['tenant_id']);
            if ($tenant_id && wp_verify_nonce($_GET['_wpnonce'], 'delete_tenant_' . $tenant_id)) {
                global $wpdb;
                
                // Get tenant info first
                $tenant = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
                    $tenant_id
                ));
                
                if ($tenant) {
                    // Delete related data (orders, products, etc.)
                    $wpdb->delete($wpdb->prefix . 'sf_orders', array('tenant_id' => $tenant_id));
                    $wpdb->delete($wpdb->prefix . 'sf_products', array('tenant_id' => $tenant_id));
                    $wpdb->delete($wpdb->prefix . 'sf_customers', array('tenant_id' => $tenant_id));
                    $wpdb->delete($wpdb->prefix . 'sf_partial_leads', array('tenant_id' => $tenant_id));
                    $wpdb->delete($wpdb->prefix . 'sf_inventory', array('tenant_id' => $tenant_id));
                    $wpdb->delete($wpdb->prefix . 'sf_webhooks', array('tenant_id' => $tenant_id));
                    $wpdb->delete($wpdb->prefix . 'sf_audit_log', array('tenant_id' => $tenant_id));
                    
                    // Delete the tenant
                    $wpdb->delete($wpdb->prefix . 'sf_tenants', array('id' => $tenant_id));
                    
                    // Log it
                    error_log('[SystemForce] Deleted tenant: ' . $tenant->name . ' (ID: ' . $tenant_id . ')');
                }
                
                wp_redirect(admin_url('admin.php?page=systemforce-tenant-management&message=tenant_deleted'));
                exit;
            }
        }
    }
    
    /**
     * Render the admin page
     */
    public static function render_page() {
        global $wpdb;
        
        // Get tenants using the same method as Tenants page (this works!)
        $tenants = SF_Tenant::get_all();
        
        // Calculate stats
        $total_tenants = count($tenants);
        $active_tenants = 0;
        $total_orders = 0;
        $total_leads = 0;
        
        // Enrich tenant data with user info
        foreach ($tenants as &$tenant) {
            // Count as active if status is 'active' or 'trial'
            if (in_array($tenant->status, array('active', 'trial'))) {
                $active_tenants++;
            }
            
            // Get user info
            if (!empty($tenant->owner_id)) {
                $user = get_user_by('ID', $tenant->owner_id);
                if ($user) {
                    $tenant->user_login = $user->user_login;
                    $tenant->user_email = $user->user_email;
                    $tenant->display_name = $user->display_name;
                }
            }
            
            // Get order count
            $tenant->order_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d",
                $tenant->id
            )) ?: 0;
            $total_orders += $tenant->order_count;
            
            // Get lead count
            $tenant->lead_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads WHERE tenant_id = %d",
                $tenant->id
            )) ?: 0;
            $total_leads += $tenant->lead_count;
        }
        unset($tenant); // Break reference
        
        // Messages
        $messages = array(
            'password_reset' => array('type' => 'success', 'text' => 'Password has been reset successfully!'),
            'email_updated' => array('type' => 'success', 'text' => 'Email has been updated successfully!'),
            'webhook_regenerated' => array('type' => 'success', 'text' => 'Webhook code has been regenerated!'),
            'status_updated' => array('type' => 'success', 'text' => 'Tenant status has been updated!'),
            'activated_paid' => array('type' => 'success', 'text' => 'Tenant has been marked as paid and activated!'),
            'owner_assigned' => array('type' => 'success', 'text' => 'Owner has been assigned to tenant successfully!'),
            'owner_error' => array('type' => 'error', 'text' => 'Failed to create user. Username may already exist.'),
            'tenant_deleted' => array('type' => 'success', 'text' => 'Tenant and all related data have been deleted!'),
        );
        
        ?>
        <div class="wrap">
            <h1 style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px;">
                <span style="font-size: 28px;">👥</span>
                Tenant Management
            </h1>
            
            <?php if (isset($_GET['message']) && isset($messages[$_GET['message']])): ?>
                <div class="sf-notice sf-notice-<?php echo $messages[$_GET['message']]['type']; ?>">
                    <?php echo $messages[$_GET['message']]['text']; ?>
                </div>
            <?php endif; ?>
            
            <!-- Stats -->
            <div class="sf-stats-grid">
                <div class="sf-stat-card">
                    <div class="sf-stat-value"><?php echo $total_tenants; ?></div>
                    <div class="sf-stat-label">Total Tenants</div>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-value" style="color: #10b981;"><?php echo $active_tenants; ?></div>
                    <div class="sf-stat-label">Active Tenants</div>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-value"><?php echo number_format($total_orders); ?></div>
                    <div class="sf-stat-label">Total Orders</div>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-value"><?php echo number_format($total_leads); ?></div>
                    <div class="sf-stat-label">Total Leads</div>
                </div>
            </div>
            
            <!-- Search -->
            <div class="sf-search-bar">
                <input type="text" id="tenant-search" placeholder="Search tenants by name or email..." onkeyup="filterTenants()">
            </div>
            
            <!-- Tenant Cards -->
            <div id="tenant-list">
                <?php foreach ($tenants as $tenant): ?>
                    <div class="sf-tenant-card" data-search="<?php echo esc_attr(strtolower($tenant->name . ' ' . $tenant->user_email)); ?>">
                        <div class="sf-tenant-header">
                            <div>
                                <div class="sf-tenant-name"><?php echo esc_html($tenant->name); ?></div>
                                <div style="color: #6b7280; font-size: 13px;">
                                    <?php echo esc_html($tenant->slug); ?> • Created <?php echo date('M j, Y', strtotime($tenant->created_at)); ?>
                                </div>
                            </div>
                            <span class="sf-tenant-status sf-status-<?php echo $tenant->status; ?>">
                                <?php echo ucfirst($tenant->status); ?>
                            </span>
                        </div>
                        
                        <div class="sf-tenant-details">
                            <div class="sf-detail-item">
                                <label>Username</label>
                                <span><?php echo esc_html($tenant->user_login ?: ''); ?><?php if (empty($tenant->owner_id)): ?><em style="color: #9ca3af;">No owner assigned</em><?php endif; ?></span>
                            </div>
                            <div class="sf-detail-item">
                                <label>Email</label>
                                <span><?php echo esc_html($tenant->user_email ?: ''); ?><?php if (empty($tenant->owner_id)): ?><em style="color: #9ca3af;">—</em><?php endif; ?></span>
                            </div>
                            <div class="sf-detail-item">
                                <label>Plan</label>
                                <span><?php echo ucfirst($tenant->plan ?: 'Starter'); ?></span>
                            </div>
                            <div class="sf-detail-item">
                                <label>Orders / Leads</label>
                                <span><?php echo $tenant->order_count; ?> / <?php echo $tenant->lead_count; ?></span>
                            </div>
                        </div>
                        
                        <div class="sf-detail-item" style="margin-bottom: 15px;">
                            <label>Webhook Code</label>
                            <span class="sf-webhook-code"><?php echo esc_html($tenant->webhook_code ?: 'Not set'); ?></span>
                        </div>
                        
                        <?php 
                        // Calculate trial days remaining
                        $trial_info = '';
                        if ($tenant->status === 'trial') {
                            $created = strtotime($tenant->created_at);
                            $trial_end = $created + (14 * 24 * 60 * 60); // 14 days
                            $days_left = max(0, ceil(($trial_end - time()) / (24 * 60 * 60)));
                            $trial_info = $days_left > 0 ? "({$days_left} days left)" : "(Expired)";
                        }
                        ?>
                        
                        <?php if ($tenant->status === 'trial' && $trial_info): ?>
                        <div style="background: #fef3c7; color: #92400e; padding: 8px 12px; border-radius: 6px; margin-bottom: 15px; font-size: 13px;">
                            ⏱️ Trial <?php echo $trial_info; ?> - 
                            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=systemforce-tenant-management&action=activate_paid&tenant_id=' . $tenant->id), 'activate_paid_' . $tenant->id); ?>" style="color: #92400e; font-weight: 600;">Mark as Paid</a>
                        </div>
                        <?php endif; ?>
                        
                        <div class="sf-tenant-actions">
                            <?php if (!empty($tenant->owner_id)): ?>
                            <button class="sf-btn sf-btn-primary" onclick="openResetPasswordModal(<?php echo $tenant->owner_id; ?>, '<?php echo esc_js($tenant->name); ?>')">
                                🔐 Reset Password
                            </button>
                            <button class="sf-btn sf-btn-secondary" onclick="openUpdateEmailModal(<?php echo $tenant->owner_id; ?>, '<?php echo esc_js($tenant->user_email); ?>', '<?php echo esc_js($tenant->name); ?>')">
                                ✉️ Update Email
                            </button>
                            <?php else: ?>
                            <button class="sf-btn sf-btn-secondary" onclick="openAssignOwnerModal(<?php echo $tenant->id; ?>, '<?php echo esc_js($tenant->name); ?>')">
                                👤 Assign Owner
                            </button>
                            <?php endif; ?>
                            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=systemforce-tenant-management&action=regenerate_webhook&tenant_id=' . $tenant->id), 'regenerate_webhook_' . $tenant->id); ?>" class="sf-btn sf-btn-secondary" onclick="return confirm('Regenerate webhook code? The old code will stop working.')">
                                🔄 New Webhook Code
                            </a>
                            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=systemforce-tenant-management&action=toggle_status&tenant_id=' . $tenant->id), 'toggle_status_' . $tenant->id); ?>" class="sf-btn <?php echo in_array($tenant->status, ['active', 'trial']) ? 'sf-btn-danger' : 'sf-btn-primary'; ?>">
                                <?php echo in_array($tenant->status, ['active', 'trial']) ? '⏸️ Disable' : '▶️ Enable'; ?>
                            </a>
                            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=systemforce-tenant-management&action=delete_tenant&tenant_id=' . $tenant->id), 'delete_tenant_' . $tenant->id); ?>" class="sf-btn sf-btn-danger" onclick="return confirm('⚠️ DELETE TENANT: <?php echo esc_js($tenant->name); ?>?\n\nThis will permanently delete:\n• The tenant\n• All orders\n• All products\n• All customers\n• All leads\n• All inventory\n\nThis cannot be undone!')">
                                🗑️ Delete
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (empty($tenants)): ?>
                <div class="sf-tenant-card" style="text-align: center; padding: 40px;">
                    <h3>No tenants yet</h3>
                    <p style="color: #6b7280;">Tenants will appear here after they register on your platform.</p>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Reset Password Modal -->
        <div class="sf-modal" id="reset-password-modal">
            <div class="sf-modal-content">
                <h3 class="sf-modal-title">🔐 Reset Password</h3>
                <p style="color: #6b7280; margin-bottom: 20px;">
                    Resetting password for: <strong id="reset-tenant-name"></strong>
                </p>
                <form method="POST">
                    <input type="hidden" name="sf_action" value="reset_password">
                    <input type="hidden" name="user_id" id="reset-user-id">
                    <?php wp_nonce_field('sf_tenant_action', 'sf_nonce'); ?>
                    
                    <div class="sf-form-group">
                        <label>New Password</label>
                        <input type="text" name="new_password" required placeholder="Enter new password">
                        <p style="font-size: 12px; color: #6b7280; margin-top: 5px;">
                            The tenant will need to use this password to log in.
                        </p>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="sf-btn sf-btn-primary">Reset Password</button>
                        <button type="button" class="sf-btn sf-btn-secondary" onclick="closeModal('reset-password-modal')">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Update Email Modal -->
        <div class="sf-modal" id="update-email-modal">
            <div class="sf-modal-content">
                <h3 class="sf-modal-title">✉️ Update Email</h3>
                <p style="color: #6b7280; margin-bottom: 20px;">
                    Updating email for: <strong id="email-tenant-name"></strong>
                </p>
                <form method="POST">
                    <input type="hidden" name="sf_action" value="update_email">
                    <input type="hidden" name="user_id" id="email-user-id">
                    <?php wp_nonce_field('sf_tenant_action', 'sf_nonce'); ?>
                    
                    <div class="sf-form-group">
                        <label>New Email</label>
                        <input type="email" name="new_email" id="email-input" required placeholder="newemail@example.com">
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="sf-btn sf-btn-primary">Update Email</button>
                        <button type="button" class="sf-btn sf-btn-secondary" onclick="closeModal('update-email-modal')">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Assign Owner Modal -->
        <div class="sf-modal" id="assign-owner-modal">
            <div class="sf-modal-content">
                <h3 class="sf-modal-title">👤 Assign Owner</h3>
                <p style="color: #6b7280; margin-bottom: 20px;">
                    Assign an owner to: <strong id="assign-tenant-name"></strong>
                </p>
                <form method="POST">
                    <input type="hidden" name="sf_action" value="assign_owner">
                    <input type="hidden" name="tenant_id" id="assign-tenant-id">
                    <?php wp_nonce_field('sf_tenant_action', 'sf_nonce'); ?>
                    
                    <div class="sf-form-group">
                        <label>Email Address *</label>
                        <input type="email" name="owner_email" required placeholder="owner@example.com">
                        <p style="font-size: 12px; color: #6b7280; margin-top: 5px;">
                            If user exists, they'll be linked. Otherwise, a new account will be created.
                        </p>
                    </div>
                    
                    <div class="sf-form-group">
                        <label>Username (for new users)</label>
                        <input type="text" name="owner_username" placeholder="Leave blank to auto-generate">
                    </div>
                    
                    <div class="sf-form-group">
                        <label>Password (for new users)</label>
                        <input type="text" name="owner_password" placeholder="Leave blank to auto-generate">
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="sf-btn sf-btn-primary">Assign Owner</button>
                        <button type="button" class="sf-btn sf-btn-secondary" onclick="closeModal('assign-owner-modal')">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
        
        <script>
        function openResetPasswordModal(userId, tenantName) {
            document.getElementById('reset-user-id').value = userId;
            document.getElementById('reset-tenant-name').textContent = tenantName;
            document.getElementById('reset-password-modal').classList.add('active');
        }
        
        function openUpdateEmailModal(userId, currentEmail, tenantName) {
            document.getElementById('email-user-id').value = userId;
            document.getElementById('email-tenant-name').textContent = tenantName;
            document.getElementById('email-input').value = currentEmail;
            document.getElementById('update-email-modal').classList.add('active');
        }
        
        function openAssignOwnerModal(tenantId, tenantName) {
            document.getElementById('assign-tenant-id').value = tenantId;
            document.getElementById('assign-tenant-name').textContent = tenantName;
            document.getElementById('assign-owner-modal').classList.add('active');
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }
        
        function filterTenants() {
            const search = document.getElementById('tenant-search').value.toLowerCase();
            document.querySelectorAll('.sf-tenant-card').forEach(card => {
                const text = card.getAttribute('data-search');
                card.style.display = text.includes(search) ? 'block' : 'none';
            });
        }
        
        // Close modals when clicking outside
        document.querySelectorAll('.sf-modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });
        </script>
        <?php
    }
}

// Initialize
SF_Tenant_Management::init();
