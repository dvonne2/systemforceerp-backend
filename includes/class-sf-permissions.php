<?php
/**
 * SystemForce ERP Permissions Handler
 * 
 * Implements Role-Based Access Control (RBAC) for API endpoints
 * Provides permission callbacks for REST routes
 * 
 * @package SystemForce_ERP
 * @since 4.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_Permissions {
    
    /**
     * All available permissions with descriptions
     */
    const PERMISSIONS = [
        // Orders
        'orders.read' => 'View orders',
        'orders.create' => 'Create orders',
        'orders.update' => 'Update orders',
        'orders.delete' => 'Delete orders',
        'orders.export' => 'Export orders',
        'orders.assign' => 'Assign orders to agents',
        'orders.bulk_update' => 'Bulk update orders',
        
        // Customers
        'customers.read' => 'View customers',
        'customers.create' => 'Create customers',
        'customers.update' => 'Update customers',
        'customers.delete' => 'Delete customers',
        'customers.export' => 'Export customers',
        
        // Products
        'products.read' => 'View products',
        'products.create' => 'Create products',
        'products.update' => 'Update products',
        'products.delete' => 'Delete products',
        
        // Inventory
        'inventory.read' => 'View inventory',
        'inventory.create' => 'Add inventory',
        'inventory.update' => 'Update inventory',
        'inventory.transfer' => 'Transfer inventory',
        'inventory.adjust' => 'Adjust inventory',
        
        // Finance
        'finance.read' => 'View financial data',
        'finance.write' => 'Create financial entries',
        'finance.approve' => 'Approve transactions',
        
        // Reports
        'reports.view' => 'View reports',
        'reports.export' => 'Export reports',
        
        // Users
        'users.read' => 'View users',
        'users.create' => 'Create users',
        'users.update' => 'Update users',
        'users.delete' => 'Delete users',
        
        // Settings
        'settings.read' => 'View settings',
        'settings.write' => 'Modify settings',
        
        // Audit
        'audit.read' => 'View audit logs',
        
        // Deliveries (DA-specific)
        'deliveries.view_own' => 'View own deliveries',
        'deliveries.update_status' => 'Update delivery status',
    ];
    
    /**
     * Role to permissions mapping
     */
    const ROLE_PERMISSIONS = [
        'administrator' => '*', // All permissions
        
        'sf_admin' => [
            'orders.*', 'customers.*', 'products.*', 'inventory.*',
            'finance.*', 'reports.*', 'users.*', 'settings.*', 'audit.read',
        ],
        
        'sf_ceo' => [
            'orders.read', 'orders.export', 'orders.assign',
            'customers.read', 'customers.export',
            'products.read',
            'inventory.read',
            'finance.*',
            'reports.*',
            'users.read', 'users.create', 'users.update',
            'settings.read',
            'audit.read',
        ],
        
        'sf_general_manager' => [
            'orders.read', 'orders.create', 'orders.update', 'orders.export', 'orders.assign',
            'customers.read', 'customers.create', 'customers.update',
            'products.read',
            'inventory.read', 'inventory.transfer',
            'finance.read',
            'reports.*',
            'users.read',
            'settings.read',
        ],
        
        'sf_accountant' => [
            'orders.read', 'orders.export',
            'customers.read',
            'products.read',
            'inventory.read',
            'finance.*',
            'reports.*',
        ],
        
        'sf_logistics_officer' => [
            'orders.read', 'orders.update', 'orders.assign',
            'customers.read',
            'inventory.read', 'inventory.transfer',
            'reports.view',
            'deliveries.*',
        ],
        
        'sf_inventory_manager' => [
            'orders.read',
            'products.read', 'products.create', 'products.update',
            'inventory.*',
            'reports.view',
        ],
        
        'sf_telesales_lead' => [
            'orders.read', 'orders.create', 'orders.update', 'orders.export', 'orders.assign',
            'customers.*',
            'products.read',
            'inventory.read',
            'reports.view',
        ],
        
        'sf_telesales' => [
            'orders.read', 'orders.create', 'orders.update',
            'customers.read', 'customers.create', 'customers.update',
            'products.read',
            'inventory.read',
        ],
        
        'sf_delivery_agent' => [
            'deliveries.view_own', 'deliveries.update_status',
            'customers.read',
            'inventory.read',
        ],
        
        'sf_inventory' => [
            'products.read',
            'inventory.read', 'inventory.update',
        ],
        
        'sf_auditor' => [
            'orders.read', 'orders.export',
            'customers.read',
            'products.read',
            'inventory.read',
            'finance.read',
            'reports.*',
            'audit.read',
        ],
        
        'sf_marketing_manager' => [
            'orders.read',
            'customers.read', 'customers.export',
            'products.read',
            'reports.*',
        ],
        
        'sf_hr_manager' => [
            'users.read', 'users.create', 'users.update',
            'reports.view',
        ],
    ];
    
    /**
     * Get all permissions for a user based on their roles
     * 
     * @param int $user_id WordPress user ID
     * @param int|null $tenant_id Tenant ID for tenant-specific permissions
     * @return array List of permission strings
     */
    public static function get_user_permissions(int $user_id, ?int $tenant_id = null): array {
        $user = get_user_by('ID', $user_id);
        
        if (!$user) {
            return [];
        }
        
        $permissions = [];
        
        // Get permissions from WordPress roles
        foreach ($user->roles as $role) {
            $role_perms = self::ROLE_PERMISSIONS[$role] ?? [];
            
            if ($role_perms === '*') {
                // Administrator gets all permissions
                return array_keys(self::PERMISSIONS);
            }
            
            foreach ($role_perms as $perm) {
                if (strpos($perm, '.*') !== false) {
                    // Wildcard permission (e.g., orders.*)
                    $prefix = str_replace('.*', '.', $perm);
                    foreach (array_keys(self::PERMISSIONS) as $p) {
                        if (strpos($p, $prefix) === 0) {
                            $permissions[] = $p;
                        }
                    }
                } else {
                    $permissions[] = $perm;
                }
            }
        }
        
        // Get tenant-specific custom permissions
        if ($tenant_id) {
            global $wpdb;
            $custom = $wpdb->get_var($wpdb->prepare(
                "SELECT permissions FROM {$wpdb->prefix}sf_tenant_users 
                 WHERE tenant_id = %d AND user_id = %d AND status = 'active'",
                $tenant_id,
                $user_id
            ));
            
            if ($custom) {
                $custom_perms = json_decode($custom, true);
                if (is_array($custom_perms)) {
                    $permissions = array_merge($permissions, $custom_perms);
                }
            }
        }
        
        return array_unique($permissions);
    }
    
    /**
     * Check if user has a specific permission
     * 
     * @param int $user_id User ID
     * @param string $permission Permission to check
     * @param int|null $tenant_id Tenant ID
     * @return bool
     */
    public static function user_has_permission(int $user_id, string $permission, ?int $tenant_id = null): bool {
        $permissions = self::get_user_permissions($user_id, $tenant_id);
        return in_array($permission, $permissions, true);
    }
    
    /**
     * Create permission callback for REST routes
     * 
     * @param string|array $required_permissions Permission(s) required
     * @param string $check_type 'any' or 'all'
     * @return callable
     */
    public static function require_permission($required_permissions, string $check_type = 'any'): callable {
        return function(WP_REST_Request $request) use ($required_permissions, $check_type) {
            // Extract JWT token
            $token = SF_JWT::extract_from_header($request);
            
            if (!$token) {
                return new WP_Error(
                    'missing_token',
                    'Authorization header with Bearer token required',
                    ['status' => 401]
                );
            }
            
            // Validate token
            $payload = SF_JWT::validate($token);
            
            if (is_wp_error($payload)) {
                return $payload;
            }
            
            // Validate tenant context
            $tenant_header = $request->get_header('X-Tenant-ID');
            if ($tenant_header && (int) $payload['tenant_id'] !== (int) $tenant_header) {
                return new WP_Error(
                    'tenant_mismatch',
                    'Token tenant does not match request tenant',
                    ['status' => 403]
                );
            }
            
            // Check permissions
            $user_permissions = $payload['permissions'] ?? [];
            $required = (array) $required_permissions;
            
            $has_permission = false;
            
            if ($check_type === 'all') {
                // User must have ALL required permissions
                $has_permission = empty(array_diff($required, $user_permissions));
            } else {
                // User must have ANY of the required permissions
                $has_permission = !empty(array_intersect($required, $user_permissions));
            }
            
            if (!$has_permission) {
                return new WP_Error(
                    'insufficient_permissions',
                    'You do not have permission to perform this action',
                    ['status' => 403, 'required' => $required]
                );
            }
            
            // Set WordPress current user
            wp_set_current_user($payload['user_id']);
            
            // Attach auth context to request
            $request->set_param('_auth', [
                'user_id' => (int) $payload['user_id'],
                'tenant_id' => (int) $payload['tenant_id'],
                'roles' => $payload['roles'] ?? [],
                'permissions' => $user_permissions,
                'session_id' => $payload['session_id'] ?? null,
            ]);
            
            // Store tenant ID globally for other functions
            $GLOBALS['sf_current_tenant_id'] = (int) $payload['tenant_id'];
            
            return true;
        };
    }
    
    /**
     * Authentication-only callback (no specific permission required)
     * 
     * @return callable
     */
    public static function authenticated(): callable {
        return function(WP_REST_Request $request) {
            $token = SF_JWT::extract_from_header($request);
            
            if (!$token) {
                return new WP_Error(
                    'missing_token',
                    'Authorization header with Bearer token required',
                    ['status' => 401]
                );
            }
            
            $payload = SF_JWT::validate($token);
            
            if (is_wp_error($payload)) {
                return $payload;
            }
            
            wp_set_current_user($payload['user_id']);
            
            $request->set_param('_auth', [
                'user_id' => (int) $payload['user_id'],
                'tenant_id' => (int) $payload['tenant_id'],
                'roles' => $payload['roles'] ?? [],
                'permissions' => $payload['permissions'] ?? [],
                'session_id' => $payload['session_id'] ?? null,
            ]);
            
            $GLOBALS['sf_current_tenant_id'] = (int) $payload['tenant_id'];
            
            return true;
        };
    }
    
    /**
     * Legacy auth check (backward compatibility)
     * 
     * @param WP_REST_Request $request
     * @return bool
     */
    public static function check_auth_legacy(WP_REST_Request $request): bool {
        $auth = $request->get_header('Authorization');
        
        if (!$auth || strpos($auth, 'Bearer ') !== 0) {
            return false;
        }
        
        $token = substr($auth, 7);
        $payload = SF_JWT::validate($token);
        
        if (is_wp_error($payload)) {
            return false;
        }
        
        wp_set_current_user($payload['user_id']);
        $GLOBALS['sf_current_tenant_id'] = $payload['tenant_id'] ?? 1;
        
        return true;
    }
}
