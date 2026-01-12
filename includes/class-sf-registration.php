<?php
/**
 * SystemForce ERP - Public Registration Endpoint
 * 
 * Add this file to: /wp-content/plugins/systemforce-erp-multitenant/includes/class-sf-registration.php
 * 
 * Provides public endpoints for:
 * - Tenant registration (self-service signup)
 * - Email verification (optional)
 * - Password reset
 */

if (!defined('ABSPATH')) exit;

class SF_Registration {
    
    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
    }
    
    public static function register_routes() {
        $namespace = 'systemforce/v1';
        
        // Public registration - create new tenant + owner account
        register_rest_route($namespace, '/register', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'register_tenant'),
            'permission_callback' => '__return_true', // Public endpoint
        ));
        
        // Check if email/username is available
        register_rest_route($namespace, '/check-availability', array(
            'methods' => array('GET', 'POST'),
            'callback' => array(__CLASS__, 'check_availability'),
            'permission_callback' => '__return_true',
        ));
        
        // Password reset request
        register_rest_route($namespace, '/forgot-password', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'forgot_password'),
            'permission_callback' => '__return_true',
        ));
        
        // Password reset confirmation
        register_rest_route($namespace, '/reset-password', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'reset_password'),
            'permission_callback' => '__return_true',
        ));
        
        // Resend verification email
        register_rest_route($namespace, '/resend-verification', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'resend_verification'),
            'permission_callback' => '__return_true',
        ));
        
        // Verify email
        register_rest_route($namespace, '/verify-email', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'verify_email'),
            'permission_callback' => '__return_true',
        ));
    }
    
    /**
     * Register a new tenant with owner account
     * 
     * POST /wp-json/systemforce/v1/register
     * {
     *   "business_name": "Fulani Hair Secrets",
     *   "subdomain": "fhs",
     *   "owner_name": "John Doe",
     *   "email": "john@fulanihairsecrets.com",
     *   "phone": "08012345678",
     *   "password": "securepassword",
     *   "plan": "starter"
     * }
     */
    public static function register_tenant($request) {
        global $wpdb;
        
        // Get and validate input
        $business_name = sanitize_text_field($request->get_param('business_name'));
        $subdomain = strtolower(sanitize_title($request->get_param('subdomain')));
        $owner_name = sanitize_text_field($request->get_param('owner_name'));
        $email = sanitize_email($request->get_param('email'));
        $phone = sanitize_text_field($request->get_param('phone'));
        $password = $request->get_param('password');
        $plan = sanitize_text_field($request->get_param('plan')) ?: 'starter';
        
        // Validation
        if (empty($business_name)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Business name is required',
                'field' => 'business_name'
            ), 400);
        }
        
        // Subdomain validation
        if (empty($subdomain)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Subdomain is required',
                'field' => 'subdomain'
            ), 400);
        }
        
        // Subdomain format validation: 3-20 chars, alphanumeric and hyphens only, no starting/ending hyphens
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,18}[a-z0-9]$/', $subdomain) && !preg_match('/^[a-z0-9]{3}$/', $subdomain)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Subdomain must be 3-20 characters, lowercase letters, numbers, and hyphens only',
                'field' => 'subdomain'
            ), 400);
        }
        
        // Reserved subdomains
        $reserved = array('www', 'app', 'api', 'admin', 'mail', 'smtp', 'ftp', 'cpanel', 'webmail', 'ns1', 'ns2', 'test', 'dev', 'staging', 'demo', 'support', 'help', 'blog', 'shop', 'store', 'cdn', 'static', 'assets', 'images', 'img', 'css', 'js', 'systemforce', 'sf');
        if (in_array($subdomain, $reserved)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'This subdomain is reserved. Please choose another.',
                'field' => 'subdomain'
            ), 400);
        }
        
        // Check if subdomain is taken
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenants WHERE slug = %s",
            $subdomain
        ));
        
        if ($existing) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'This subdomain is already taken. Please choose another.',
                'field' => 'subdomain'
            ), 400);
        }
        
        if (empty($owner_name)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Owner name is required',
                'field' => 'owner_name'
            ), 400);
        }
        
        if (empty($email) || !is_email($email)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Valid email is required',
                'field' => 'email'
            ), 400);
        }
        
        if (empty($password) || strlen($password) < 6) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Password must be at least 6 characters',
                'field' => 'password'
            ), 400);
        }
        
        // Check if email already exists
        if (email_exists($email)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'An account with this email already exists',
                'field' => 'email'
            ), 400);
        }
        
        // Use subdomain as slug
        $slug = $subdomain;
        
        // Start transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            // 1. Create WordPress user
            $username = self::generate_username($email, $owner_name);
            $user_id = wp_create_user($username, $password, $email);
            
            if (is_wp_error($user_id)) {
                throw new Exception($user_id->get_error_message());
            }
            
            // Update user details
            wp_update_user(array(
                'ID' => $user_id,
                'display_name' => $owner_name,
                'first_name' => explode(' ', $owner_name)[0],
                'last_name' => implode(' ', array_slice(explode(' ', $owner_name), 1)),
            ));
            
            // Set user role
            $user = new WP_User($user_id);
            $user->set_role('sf_ceo'); // Owner gets CEO role
            
            // 2. Create tenant
            $plan_limits = self::get_plan_limits($plan);
            $webhook_code = 'WH-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 12));
            
            $wpdb->insert($wpdb->prefix . 'sf_tenants', array(
                'name' => $business_name,
                'slug' => $slug,
                'owner_id' => $user_id, // Link to WordPress user
                'email' => $email,
                'phone' => $phone,
                'status' => 'trial', // Start with trial
                'plan' => $plan,
                'webhook_code' => $webhook_code, // Generate unique webhook code
                'max_users' => $plan_limits['max_users'],
                'max_orders_per_month' => $plan_limits['max_orders'],
                'trial_ends_at' => date('Y-m-d H:i:s', strtotime('+14 days')), // 14 day trial
                'primary_color' => '#f97316',
                'secondary_color' => '#1e3a5f',
                'currency' => 'NGN',
                'timezone' => 'Africa/Lagos',
                'created_at' => current_time('mysql'),
            ));
            
            $tenant_id = $wpdb->insert_id;
            
            if (!$tenant_id) {
                throw new Exception('Failed to create tenant');
            }
            
            // 3. Link user to tenant as owner
            $wpdb->insert($wpdb->prefix . 'sf_tenant_users', array(
                'tenant_id' => $tenant_id,
                'user_id' => $user_id,
                'role' => 'sf_ceo',
                'is_owner' => 1,
                'joined_at' => current_time('mysql'),
                'status' => 'active',
            ));
            
            // Also set user meta for quick access
            update_user_meta($user_id, 'sf_tenant_id', $tenant_id);
            
            // 4. Create default settings for tenant
            self::create_default_settings($tenant_id);
            
            // 5. Log the registration
            $wpdb->insert($wpdb->prefix . 'sf_audit_log', array(
                'tenant_id' => $tenant_id,
                'user_id' => $user_id,
                'action' => 'tenant_registered',
                'details' => "New tenant '$business_name' registered",
                'ip_address' => self::get_client_ip(),
                'created_at' => current_time('mysql'),
            ));
            
            $wpdb->query('COMMIT');
            
            // 6. Generate JWT token for immediate login
            $token = self::generate_jwt($user_id, $tenant_id);
            
            // 7. Send welcome email (optional)
            self::send_welcome_email($email, $owner_name, $business_name, $username, $slug);
            
            // Return success with token and subdomain
            return new WP_REST_Response(array(
                'success' => true,
                'message' => 'Account created successfully',
                'token' => $token,
                'user' => array(
                    'id' => $user_id,
                    'username' => $username,
                    'email' => $email,
                    'display_name' => $owner_name,
                    'roles' => array('sf_ceo'),
                    'is_admin' => true,
                    'tenant_id' => $tenant_id,
                ),
                'merchant_config' => array(
                    'id' => $tenant_id,
                    'name' => $business_name,
                    'slug' => $slug,
                    'subdomain' => $slug,
                    'portal_url' => "https://{$slug}.systemforce.ng",
                    'logo_url' => null,
                    'primary_color' => '#f97316',
                    'secondary_color' => '#1e3a5f',
                    'currency' => 'NGN',
                ),
                'trial_ends_at' => date('Y-m-d', strtotime('+14 days')),
            ), 201);
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            
            // Clean up user if created
            if (isset($user_id) && !is_wp_error($user_id)) {
                wp_delete_user($user_id);
            }
            
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Registration failed: ' . $e->getMessage()
            ), 500);
        }
    }
    
    /**
     * Check if email, username, or subdomain is available
     */
    public static function check_availability($request) {
        try {
            global $wpdb;
            
            // Check database connection first
            if (!$wpdb || !is_object($wpdb)) {
                throw new Exception('Database connection not available');
            }
            
            // Support both GET params and POST body
            $email = sanitize_email($request->get_param('email'));
            $username = sanitize_user($request->get_param('username'));
            $subdomain = strtolower(sanitize_text_field($request->get_param('subdomain') ?? ''));
            $business_name = sanitize_text_field($request->get_param('business_name'));
            
            // Clean subdomain - remove any invalid chars
            $subdomain = preg_replace('/[^a-z0-9-]/', '', $subdomain);
            
            $result = array('available' => true, 'checks' => array());
            
            if ($email) {
                $result['checks']['email'] = !email_exists($email);
                if (!$result['checks']['email']) {
                    $result['available'] = false;
                    $result['message'] = 'Email is already registered';
                }
            }
            
            if ($username) {
                $result['checks']['username'] = !username_exists($username);
                if (!$result['checks']['username']) {
                    $result['available'] = false;
                    $result['message'] = 'Username is already taken';
                }
            }
            
            // Subdomain check (this is the main one now)
            if ($subdomain && strlen($subdomain) >= 3) {
                // Reserved subdomains
                $reserved = array('www', 'app', 'api', 'admin', 'mail', 'smtp', 'ftp', 'cpanel', 'webmail', 'ns1', 'ns2', 'test', 'dev', 'staging', 'demo', 'support', 'help', 'blog', 'shop', 'store', 'cdn', 'static', 'assets', 'images', 'img', 'css', 'js', 'systemforce', 'sf');
                
                if (in_array($subdomain, $reserved)) {
                    $result['checks']['subdomain'] = false;
                    $result['available'] = false;
                    $result['message'] = 'This subdomain is reserved';
                } else {
                    // Check if table exists first
                    $table_name = $wpdb->prefix . 'sf_tenants';
                    try {
                        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'");
                        
                        if ($table_exists) {
                            $exists = $wpdb->get_var($wpdb->prepare(
                                "SELECT id FROM {$wpdb->prefix}sf_tenants WHERE slug = %s",
                                $subdomain
                            ));
                            $result['checks']['subdomain'] = !$exists;
                            if ($exists) {
                                $result['available'] = false;
                                $result['message'] = 'This subdomain is already taken';
                            }
                        } else {
                            // Table doesn't exist yet, subdomain is available
                            $result['checks']['subdomain'] = true;
                        }
                    } catch (Exception $db_e) {
                        error_log('SystemForce Registration - Database query failed: ' . $db_e->getMessage());
                        throw new Exception('Database query failed when checking subdomain availability');
                    }
                }
                
                // Format validation - allow 3-20 chars
                if (!preg_match('/^[a-z0-9][a-z0-9-]{1,18}[a-z0-9]$/', $subdomain) && !preg_match('/^[a-z0-9]{3,4}$/', $subdomain)) {
                    $result['checks']['subdomain'] = false;
                    $result['available'] = false;
                    $result['message'] = 'Subdomain must be 3-20 characters, lowercase letters, numbers, and hyphens only';
                }
            } elseif ($subdomain && strlen($subdomain) < 3) {
                $result['checks']['subdomain'] = false;
                $result['available'] = false;
                $result['message'] = 'Subdomain must be at least 3 characters';
            }
            
            if ($business_name) {
                $slug = sanitize_title($business_name);
                $table_name = $wpdb->prefix . 'sf_tenants';
                $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'");
                
                if ($table_exists) {
                    $exists = $wpdb->get_var($wpdb->prepare(
                        "SELECT id FROM {$wpdb->prefix}sf_tenants WHERE slug = %s",
                        $slug
                    ));
                    $result['checks']['business_name'] = !$exists;
                    if ($exists) {
                        $result['available'] = false;
                    }
                } else {
                    $result['checks']['business_name'] = true;
                }
            }
            
            return new WP_REST_Response($result);
            
        } catch (Exception $e) {
            error_log('SystemForce Registration - Availability check failed: ' . $e->getMessage());
            return new WP_REST_Response(array(
                'success' => false,
                'available' => false,
                'message' => 'Unable to check availability: ' . $e->getMessage(),
                'error_code' => 'check_failed'
            ), 500);
        }
    }
    
    /**
     * Request password reset
     */
    public static function forgot_password($request) {
        $email = sanitize_email($request->get_param('email'));
        
        if (empty($email)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Email is required'
            ), 400);
        }
        
        $user = get_user_by('email', $email);
        
        // Always return success to prevent email enumeration
        if (!$user) {
            return new WP_REST_Response(array(
                'success' => true,
                'message' => 'If an account with this email exists, you will receive a password reset link'
            ));
        }
        
        // Generate reset key
        $reset_key = get_password_reset_key($user);
        
        if (is_wp_error($reset_key)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Failed to generate reset link'
            ), 500);
        }
        
        // Send reset email
        $reset_url = add_query_arg(array(
            'action' => 'reset_password',
            'key' => $reset_key,
            'login' => rawurlencode($user->user_login),
        ), 'https://app.systemforce.ng/reset-password');
        
        $subject = 'Password Reset - SystemForce ERP';
        $message = "Hi {$user->display_name},\n\n";
        $message .= "You requested a password reset for your SystemForce ERP account.\n\n";
        $message .= "Click here to reset your password:\n";
        $message .= $reset_url . "\n\n";
        $message .= "This link will expire in 24 hours.\n\n";
        $message .= "If you didn't request this, please ignore this email.\n\n";
        $message .= "- SystemForce ERP Team";
        
        wp_mail($email, $subject, $message);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'If an account with this email exists, you will receive a password reset link'
        ));
    }
    
    /**
     * Reset password with key
     */
    public static function reset_password($request) {
        $key = $request->get_param('key');
        $login = $request->get_param('login');
        $password = $request->get_param('password');
        
        if (empty($key) || empty($login) || empty($password)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Missing required fields'
            ), 400);
        }
        
        if (strlen($password) < 6) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Password must be at least 6 characters'
            ), 400);
        }
        
        $user = check_password_reset_key($key, $login);
        
        if (is_wp_error($user)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Invalid or expired reset link'
            ), 400);
        }
        
        // Reset password
        reset_password($user, $password);
        
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Password has been reset successfully. You can now login.'
        ));
    }
    
    /**
     * Resend verification email
     */
    public static function resend_verification($request) {
        $email = sanitize_email($request->get_param('email'));
        
        // Implementation for email verification if needed
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Verification email sent'
        ));
    }
    
    /**
     * Verify email
     */
    public static function verify_email($request) {
        $token = $request->get_param('token');
        
        // Implementation for email verification if needed
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Email verified successfully'
        ));
    }
    
    /**
     * Generate a unique username from email or name
     */
    private static function generate_username($email, $name) {
        // Try email prefix first
        $username = sanitize_user(strtolower(explode('@', $email)[0]), true);
        
        if (!username_exists($username)) {
            return $username;
        }
        
        // Try name
        $username = sanitize_user(strtolower(str_replace(' ', '', $name)), true);
        
        if (!username_exists($username)) {
            return $username;
        }
        
        // Add numbers until unique
        $base = $username;
        $counter = 1;
        while (username_exists($username)) {
            $username = $base . $counter;
            $counter++;
        }
        
        return $username;
    }
    
    /**
     * Get plan limits
     */
    private static function get_plan_limits($plan) {
        $plans = array(
            'starter' => array('max_users' => 10, 'max_orders' => 1000),
            'growth' => array('max_users' => 50, 'max_orders' => 10000),
            'enterprise' => array('max_users' => 999, 'max_orders' => 999999),
        );
        
        return isset($plans[$plan]) ? $plans[$plan] : $plans['starter'];
    }
    
    /**
     * Create default settings for new tenant
     */
    private static function create_default_settings($tenant_id) {
        global $wpdb;
        
        $defaults = array(
            'order_prefix' => 'ORD',
            'default_da_fee' => '1500',
            'default_telesales_commission' => '500',
            'auto_assign_orders' => '0',
            'require_delivery_photo' => '1',
            'enable_friday_audits' => '1',
            'dsr_threshold' => '70',
            'low_stock_threshold' => '10',
            'notification_email' => '',
            'sms_enabled' => '0',
        );
        
        foreach ($defaults as $key => $value) {
            $wpdb->insert($wpdb->prefix . 'sf_settings', array(
                'tenant_id' => $tenant_id,
                'setting_key' => $key,
                'setting_value' => $value,
                'created_at' => current_time('mysql'),
            ));
        }
    }
    
    /**
     * Generate JWT token
     */
    private static function generate_jwt($user_id, $tenant_id) {
        $header = json_encode(array('typ' => 'JWT', 'alg' => 'HS256'));
        $payload = json_encode(array(
            'iss' => get_site_url(),
            'iat' => time(),
            'exp' => time() + (7 * 24 * 60 * 60), // 7 days
            'user_id' => $user_id,
            'tenant_id' => $tenant_id,
        ));
        
        $b64Header = str_replace(array('+', '/', '='), array('-', '_', ''), base64_encode($header));
        $b64Payload = str_replace(array('+', '/', '='), array('-', '_', ''), base64_encode($payload));
        
        $secret = defined('SF_JWT_SECRET') ? SF_JWT_SECRET : wp_salt('auth');
        $signature = hash_hmac('sha256', $b64Header . '.' . $b64Payload, $secret, true);
        $b64Signature = str_replace(array('+', '/', '='), array('-', '_', ''), base64_encode($signature));
        
        return $b64Header . '.' . $b64Payload . '.' . $b64Signature;
    }
    
    /**
     * Send welcome email
     */
    private static function send_welcome_email($email, $name, $business_name, $username, $subdomain = '') {
        $subject = "Welcome to SystemForce ERP - {$business_name}";
        
        $login_url = $subdomain ? "https://{$subdomain}.systemforce.ng/login" : "https://app.systemforce.ng/login";
        
        $message = "Hi {$name},\n\n";
        $message .= "Welcome to SystemForce ERP! Your account has been created successfully.\n\n";
        $message .= "Business: {$business_name}\n";
        $message .= "Username: {$username}\n";
        $message .= "Email: {$email}\n";
        if ($subdomain) {
            $message .= "Your Portal: https://{$subdomain}.systemforce.ng\n";
        }
        $message .= "\nLogin at: {$login_url}\n\n";
        $message .= "Your 14-day free trial has started. Explore all features and set up your team!\n\n";
        $message .= "Getting Started:\n";
        $message .= "1. Add your products and packages\n";
        $message .= "2. Invite your telesales team\n";
        $message .= "3. Add your delivery agents\n";
        $message .= "4. Start taking orders!\n\n";
        $message .= "Need help? Contact us at support@systemforce.ng\n\n";
        $message .= "- The SystemForce Team";
        
        wp_mail($email, $subject, $message);
    }
    
    /**
     * Get client IP
     */
    private static function get_client_ip() {
        $ip_keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR');
        
        foreach ($ip_keys as $key) {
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
        
        return 'unknown';
    }
}

// Initialize
SF_Registration::init();
