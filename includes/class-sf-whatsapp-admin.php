<?php
/**
 * WhatsApp Settings Admin Page
 * 
 * Configure WhatsApp providers (eBulkSMS, Meta Cloud)
 * 
 * @package SystemForce_ERP
 * @since 5.4.1
 */

if (!defined('ABSPATH')) exit;

class SF_WhatsApp_Admin {
    
    private static ?self $instance = null;
    
    public static function get_instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_ajax_sf_test_whatsapp', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_sf_send_test_whatsapp', [$this, 'ajax_send_test_message']);
    }
    
    public function add_menu(): void {
        add_submenu_page(
            'systemforce',
            __('WhatsApp Settings', 'systemforce-erp'),
            __('WhatsApp', 'systemforce-erp'),
            'manage_options',
            'sf-whatsapp',
            [$this, 'render_page']
        );
    }
    
    public function register_settings(): void {
        // Provider selection
        register_setting('sf_whatsapp_settings', 'sf_whatsapp_provider');
        
        // eBulkSMS settings
        register_setting('sf_whatsapp_settings', 'sf_ebulksms_username');
        register_setting('sf_whatsapp_settings', 'sf_ebulksms_api_key');
        register_setting('sf_whatsapp_settings', 'sf_ebulksms_sender_id');
        
        // Meta Cloud settings
        register_setting('sf_whatsapp_settings', 'sf_whatsapp_access_token');
        register_setting('sf_whatsapp_settings', 'sf_whatsapp_phone_number_id');
        register_setting('sf_whatsapp_settings', 'sf_whatsapp_app_secret');
    }
    
    public function render_page(): void {
        $current_provider = get_option('sf_whatsapp_provider', 'ebulksms');
        $whatsapp = SF_WhatsApp_Service::get_instance();
        $is_configured = $whatsapp->is_configured();
        
        ?>
        <div class="wrap">
            <h1><?php _e('WhatsApp Settings', 'systemforce-erp'); ?></h1>
            
            <?php if (isset($_GET['settings-updated'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php _e('Settings saved successfully!', 'systemforce-erp'); ?></p>
                </div>
            <?php endif; ?>
            
            <!-- Status Banner -->
            <div class="sf-status-banner" style="background: <?php echo $is_configured ? '#d4edda' : '#f8d7da'; ?>; 
                        border: 1px solid <?php echo $is_configured ? '#c3e6cb' : '#f5c6cb'; ?>; 
                        padding: 15px 20px; border-radius: 8px; margin: 20px 0;">
                <span style="font-size: 20px; margin-right: 10px;">
                    <?php echo $is_configured ? '✅' : '⚠️'; ?>
                </span>
                <span style="font-size: 16px;">
                    <?php if ($is_configured): ?>
                        <?php printf(__('WhatsApp is configured using <strong>%s</strong>', 'systemforce-erp'), 
                            $current_provider === 'ebulksms' ? 'eBulkSMS' : 'Meta Cloud API'); ?>
                    <?php else: ?>
                        <?php _e('WhatsApp is not configured. Please enter your credentials below.', 'systemforce-erp'); ?>
                    <?php endif; ?>
                </span>
                
                <?php if ($is_configured): ?>
                    <button type="button" id="test-connection" class="button" style="margin-left: 20px;">
                        <?php _e('Test Connection', 'systemforce-erp'); ?>
                    </button>
                    <span id="test-result" style="margin-left: 10px;"></span>
                <?php endif; ?>
            </div>
            
            <form method="post" action="options.php">
                <?php settings_fields('sf_whatsapp_settings'); ?>
                
                <!-- Provider Selection -->
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php _e('WhatsApp Provider', 'systemforce-erp'); ?></th>
                        <td>
                            <fieldset>
                                <label style="display: block; margin-bottom: 15px; padding: 15px; 
                                             border: 2px solid <?php echo $current_provider === 'ebulksms' ? '#2271b1' : '#ddd'; ?>; 
                                             border-radius: 8px; cursor: pointer;">
                                    <input type="radio" name="sf_whatsapp_provider" value="ebulksms" 
                                           <?php checked($current_provider, 'ebulksms'); ?> 
                                           onchange="toggleProviderFields()">
                                    <strong style="font-size: 16px;">eBulkSMS</strong>
                                    <span style="display: block; color: #666; margin-top: 5px;">
                                        🇳🇬 Nigerian WhatsApp gateway - Quick setup, no Meta verification needed.
                                        <br><a href="https://ebulksms.com" target="_blank">Get API credentials →</a>
                                    </span>
                                </label>
                                
                                <label style="display: block; padding: 15px; 
                                             border: 2px solid <?php echo $current_provider === 'meta' ? '#2271b1' : '#ddd'; ?>; 
                                             border-radius: 8px; cursor: pointer;">
                                    <input type="radio" name="sf_whatsapp_provider" value="meta" 
                                           <?php checked($current_provider, 'meta'); ?> 
                                           onchange="toggleProviderFields()">
                                    <strong style="font-size: 16px;">Meta Cloud API</strong>
                                    <span style="display: block; color: #666; margin-top: 5px;">
                                        Official WhatsApp Business API - Requires Meta Business verification.
                                        <br><a href="https://developers.facebook.com/docs/whatsapp/cloud-api/get-started" target="_blank">Setup guide →</a>
                                    </span>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                </table>
                
                <!-- eBulkSMS Settings -->
                <div id="ebulksms-settings" style="<?php echo $current_provider !== 'ebulksms' ? 'display:none;' : ''; ?>">
                    <h2 style="margin-top: 30px;">
                        <span style="font-size: 24px;">🟢</span> 
                        <?php _e('eBulkSMS Configuration', 'systemforce-erp'); ?>
                    </h2>
                    
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">
                                <label for="sf_ebulksms_username"><?php _e('Username', 'systemforce-erp'); ?></label>
                            </th>
                            <td>
                                <input type="text" name="sf_ebulksms_username" id="sf_ebulksms_username"
                                       value="<?php echo esc_attr(get_option('sf_ebulksms_username')); ?>" 
                                       class="regular-text" placeholder="your_username">
                                <p class="description"><?php _e('Your eBulkSMS account username', 'systemforce-erp'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="sf_ebulksms_api_key"><?php _e('API Key', 'systemforce-erp'); ?></label>
                            </th>
                            <td>
                                <input type="password" name="sf_ebulksms_api_key" id="sf_ebulksms_api_key"
                                       value="<?php echo esc_attr(get_option('sf_ebulksms_api_key')); ?>" 
                                       class="regular-text" placeholder="xxxxxxxxxxxxxxxx">
                                <button type="button" onclick="togglePassword('sf_ebulksms_api_key')" class="button">
                                    <?php _e('Show', 'systemforce-erp'); ?>
                                </button>
                                <p class="description">
                                    <?php _e('Get your API key from', 'systemforce-erp'); ?> 
                                    <a href="https://ebulksms.com" target="_blank">eBulkSMS Dashboard</a>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="sf_ebulksms_sender_id"><?php _e('Sender ID', 'systemforce-erp'); ?></label>
                            </th>
                            <td>
                                <input type="text" name="sf_ebulksms_sender_id" id="sf_ebulksms_sender_id"
                                       value="<?php echo esc_attr(get_option('sf_ebulksms_sender_id', 'SystemForce')); ?>" 
                                       class="regular-text" placeholder="SystemForce">
                                <p class="description"><?php _e('Business name shown as sender (optional)', 'systemforce-erp'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Meta Cloud Settings -->
                <div id="meta-settings" style="<?php echo $current_provider !== 'meta' ? 'display:none;' : ''; ?>">
                    <h2 style="margin-top: 30px;">
                        <span style="font-size: 24px;">📘</span> 
                        <?php _e('Meta Cloud API Configuration', 'systemforce-erp'); ?>
                    </h2>
                    
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">
                                <label for="sf_whatsapp_phone_number_id"><?php _e('Phone Number ID', 'systemforce-erp'); ?></label>
                            </th>
                            <td>
                                <input type="text" name="sf_whatsapp_phone_number_id" id="sf_whatsapp_phone_number_id"
                                       value="<?php echo esc_attr(get_option('sf_whatsapp_phone_number_id')); ?>" 
                                       class="regular-text" placeholder="1234567890123456">
                                <p class="description"><?php _e('From WhatsApp Business Manager', 'systemforce-erp'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="sf_whatsapp_access_token"><?php _e('Access Token', 'systemforce-erp'); ?></label>
                            </th>
                            <td>
                                <input type="password" name="sf_whatsapp_access_token" id="sf_whatsapp_access_token"
                                       value="<?php echo esc_attr(get_option('sf_whatsapp_access_token')); ?>" 
                                       class="large-text" placeholder="EAAxxxxxxx...">
                                <button type="button" onclick="togglePassword('sf_whatsapp_access_token')" class="button">
                                    <?php _e('Show', 'systemforce-erp'); ?>
                                </button>
                                <p class="description"><?php _e('Permanent access token from Meta Business', 'systemforce-erp'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="sf_whatsapp_app_secret"><?php _e('App Secret', 'systemforce-erp'); ?></label>
                            </th>
                            <td>
                                <input type="password" name="sf_whatsapp_app_secret" id="sf_whatsapp_app_secret"
                                       value="<?php echo esc_attr(get_option('sf_whatsapp_app_secret')); ?>" 
                                       class="regular-text" placeholder="xxxxxxxxxxxxxxxx">
                                <button type="button" onclick="togglePassword('sf_whatsapp_app_secret')" class="button">
                                    <?php _e('Show', 'systemforce-erp'); ?>
                                </button>
                                <p class="description"><?php _e('For webhook signature verification (optional)', 'systemforce-erp'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <?php submit_button(__('Save Settings', 'systemforce-erp')); ?>
            </form>
            
            <!-- Test Message Section -->
            <?php if ($is_configured): ?>
            <hr style="margin: 40px 0;">
            
            <h2><?php _e('Send Test Message', 'systemforce-erp'); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="test_phone"><?php _e('Phone Number', 'systemforce-erp'); ?></label>
                    </th>
                    <td>
                        <input type="tel" id="test_phone" class="regular-text" placeholder="08012345678">
                        <button type="button" id="send-test-message" class="button button-secondary">
                            <?php _e('Send Test Message', 'systemforce-erp'); ?>
                        </button>
                        <span id="send-result" style="margin-left: 10px;"></span>
                    </td>
                </tr>
            </table>
            <?php endif; ?>
            
            <!-- Daily Win Stats -->
            <hr style="margin: 40px 0;">
            
            <h2><?php _e('Daily Win Statistics', 'systemforce-erp'); ?></h2>
            <table class="widefat" style="max-width: 600px;">
                <tbody>
                    <tr>
                        <td><?php _e('Messages sent today', 'systemforce-erp'); ?></td>
                        <td><strong><?php echo $this->get_today_count(); ?></strong></td>
                    </tr>
                    <tr>
                        <td><?php _e('Active Daily Win subscribers', 'systemforce-erp'); ?></td>
                        <td><strong><?php echo $this->get_subscriber_count(); ?></strong></td>
                    </tr>
                    <tr>
                        <td><?php _e('Total messages this month', 'systemforce-erp'); ?></td>
                        <td><strong><?php echo $this->get_month_count(); ?></strong></td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <script>
        function toggleProviderFields() {
            var provider = document.querySelector('input[name="sf_whatsapp_provider"]:checked').value;
            document.getElementById('ebulksms-settings').style.display = provider === 'ebulksms' ? 'block' : 'none';
            document.getElementById('meta-settings').style.display = provider === 'meta' ? 'block' : 'none';
        }
        
        function togglePassword(id) {
            var input = document.getElementById(id);
            input.type = input.type === 'password' ? 'text' : 'password';
        }
        
        jQuery(document).ready(function($) {
            // Test connection
            $('#test-connection').on('click', function() {
                var $btn = $(this);
                var $result = $('#test-result');
                
                $btn.prop('disabled', true).text('Testing...');
                $result.html('');
                
                $.post(ajaxurl, {
                    action: 'sf_test_whatsapp',
                    nonce: '<?php echo wp_create_nonce('sf_whatsapp_test'); ?>'
                }, function(response) {
                    $btn.prop('disabled', false).text('Test Connection');
                    
                    if (response.success) {
                        $result.html('<span style="color: green;">✅ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: red;">❌ ' + response.data.message + '</span>');
                    }
                });
            });
            
            // Send test message
            $('#send-test-message').on('click', function() {
                var $btn = $(this);
                var $result = $('#send-result');
                var phone = $('#test_phone').val();
                
                if (!phone) {
                    $result.html('<span style="color: red;">Please enter a phone number</span>');
                    return;
                }
                
                $btn.prop('disabled', true).text('Sending...');
                $result.html('');
                
                $.post(ajaxurl, {
                    action: 'sf_send_test_whatsapp',
                    phone: phone,
                    nonce: '<?php echo wp_create_nonce('sf_whatsapp_test'); ?>'
                }, function(response) {
                    $btn.prop('disabled', false).text('Send Test Message');
                    
                    if (response.success) {
                        $result.html('<span style="color: green;">✅ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: red;">❌ ' + response.data.message + '</span>');
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    public function ajax_test_connection(): void {
        check_ajax_referer('sf_whatsapp_test', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }
        
        $whatsapp = SF_WhatsApp_Service::get_instance();
        $result = $whatsapp->test_connection();
        
        if ($result['success']) {
            $message = sprintf(
                __('Connected to %s successfully!', 'systemforce-erp'),
                $result['provider'] === 'ebulksms' ? 'eBulkSMS' : 'Meta Cloud'
            );
            
            if (isset($result['balance'])) {
                $message .= ' Balance: ' . $result['balance'];
            }
            
            wp_send_json_success(['message' => $message, 'data' => $result]);
        } else {
            wp_send_json_error(['message' => $result['error'] ?? 'Connection failed']);
        }
    }
    
    public function ajax_send_test_message(): void {
        check_ajax_referer('sf_whatsapp_test', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }
        
        $phone = sanitize_text_field($_POST['phone'] ?? '');
        
        if (empty($phone)) {
            wp_send_json_error(['message' => 'Phone number required']);
        }
        
        $whatsapp = SF_WhatsApp_Service::get_instance();
        
        $message = "🧪 *Test Message from SystemForce ERP*\n\n";
        $message .= "✅ WhatsApp integration is working!\n";
        $message .= "📅 " . date('Y-m-d H:i:s') . "\n";
        $message .= "🔧 Provider: " . ucfirst($whatsapp->get_provider()) . "\n\n";
        $message .= "You're all set to receive Daily Win updates! 🚀";
        
        $result = $whatsapp->send_message($phone, $message);
        
        if ($result['success']) {
            wp_send_json_success([
                'message' => __('Test message sent! Check your WhatsApp.', 'systemforce-erp'),
                'message_id' => $result['message_id'] ?? null
            ]);
        } else {
            wp_send_json_error([
                'message' => $result['error'] ?? __('Failed to send message', 'systemforce-erp')
            ]);
        }
    }
    
    private function get_today_count(): int {
        global $wpdb;
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_daily_win_log 
             WHERE DATE(sent_at) = CURDATE() AND status = 'sent'"
        ) ?: 0;
    }
    
    private function get_subscriber_count(): int {
        global $wpdb;
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_daily_win_preferences 
             WHERE enabled = 1 AND whatsapp_enabled = 1"
        ) ?: 0;
    }
    
    private function get_month_count(): int {
        global $wpdb;
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_daily_win_log 
             WHERE MONTH(sent_at) = MONTH(CURDATE()) 
             AND YEAR(sent_at) = YEAR(CURDATE()) 
             AND status = 'sent'"
        ) ?: 0;
    }
}

// Initialize
add_action('init', function() {
    if (is_admin()) {
        SF_WhatsApp_Admin::get_instance();
    }
});
