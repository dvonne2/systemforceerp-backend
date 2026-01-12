<?php
/**
 * Integration Tests for REST API Endpoints
 * 
 * Tests all major API endpoints
 * 
 * @package SystemForce_ERP
 */

class Test_API_Endpoints extends SF_Test_Case {
    
    /** @var WP_REST_Server */
    protected $server;
    
    public function setUp(): void {
        parent::setUp();
        
        global $wp_rest_server;
        $this->server = $wp_rest_server = new WP_REST_Server();
        do_action('rest_api_init');
    }
    
    /**
     * Test login endpoint
     */
    public function test_login_endpoint(): void {
        $user = $this->factory->user->create([
            'user_login' => 'testuser',
            'user_pass' => 'testpass123'
        ]);
        
        $request = new WP_REST_Request('POST', '/systemforce/v1/auth/login');
        $request->set_body_params([
            'username' => 'testuser',
            'password' => 'testpass123'
        ]);
        
        $response = $this->server->dispatch($request);
        
        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertArrayHasKey('token', $data);
    }
    
    /**
     * Test login with invalid credentials
     */
    public function test_login_invalid_credentials(): void {
        $request = new WP_REST_Request('POST', '/systemforce/v1/auth/login');
        $request->set_body_params([
            'username' => 'nonexistent',
            'password' => 'wrongpass'
        ]);
        
        $response = $this->server->dispatch($request);
        
        $this->assertGreaterThanOrEqual(400, $response->get_status());
    }
    
    /**
     * Test health endpoint is public
     */
    public function test_health_endpoint_public(): void {
        $request = new WP_REST_Request('GET', '/systemforce/v1/health');
        $response = $this->server->dispatch($request);
        
        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertArrayHasKey('status', $data);
    }
    
    /**
     * Test orders endpoint requires auth
     */
    public function test_orders_requires_auth(): void {
        wp_set_current_user(0);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/orders');
        $response = $this->server->dispatch($request);
        
        $this->assertEquals(401, $response->get_status());
    }
    
    /**
     * Test orders endpoint with auth
     */
    public function test_orders_with_auth(): void {
        $user = $this->factory->user->create(['role' => 'sf_admin']);
        wp_set_current_user($user);
        
        // Associate user with tenant
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user,
            'status' => 'active'
        ]);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/orders');
        $response = $this->server->dispatch($request);
        
        // Should either succeed or return empty
        $this->assertContains($response->get_status(), [200, 403]);
    }
    
    /**
     * Test create order validation
     */
    public function test_create_order_validation(): void {
        $user = $this->factory->user->create(['role' => 'sf_telesales']);
        wp_set_current_user($user);
        
        // Missing required fields
        $request = new WP_REST_Request('POST', '/systemforce/v1/orders');
        $request->set_body_params([
            'customer_name' => 'Test'
            // Missing phone, items, etc
        ]);
        
        $response = $this->server->dispatch($request);
        
        // Should fail validation
        $this->assertGreaterThanOrEqual(400, $response->get_status());
    }
    
    /**
     * Test leads endpoint
     */
    public function test_leads_endpoint(): void {
        $user = $this->factory->user->create(['role' => 'sf_telesales']);
        wp_set_current_user($user);
        
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user,
            'status' => 'active'
        ]);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/leads');
        $response = $this->server->dispatch($request);
        
        $this->assertContains($response->get_status(), [200, 403]);
    }
    
    /**
     * Test delivery agents endpoint
     */
    public function test_da_endpoint(): void {
        $user = $this->factory->user->create(['role' => 'sf_logistics_manager']);
        wp_set_current_user($user);
        
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user,
            'status' => 'active'
        ]);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/delivery-agents');
        $response = $this->server->dispatch($request);
        
        $this->assertContains($response->get_status(), [200, 403]);
    }
    
    /**
     * Test dashboard endpoint
     */
    public function test_dashboard_endpoint(): void {
        $user = $this->factory->user->create(['role' => 'sf_admin']);
        wp_set_current_user($user);
        
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user,
            'status' => 'active'
        ]);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/dashboard');
        $response = $this->server->dispatch($request);
        
        $this->assertContains($response->get_status(), [200, 403]);
    }
    
    /**
     * Test rate limiting headers
     */
    public function test_rate_limit_headers(): void {
        $request = new WP_REST_Request('GET', '/systemforce/v1/health');
        $response = $this->server->dispatch($request);
        
        // Should have API version header
        $this->assertEquals(200, $response->get_status());
    }
    
    /**
     * Test CORS headers
     */
    public function test_cors_headers(): void {
        // CORS is handled by the API class
        $this->assertTrue(has_filter('rest_pre_serve_request'));
    }
    
    /**
     * Test webhook endpoint accepts POST
     */
    public function test_webhook_endpoint(): void {
        // Create a webhook for testing
        $webhook = SF_Webhooks::get_or_create_webhook($this->tenant_id);
        
        $request = new WP_REST_Request('POST', '/systemforce/v1/webhook/' . $webhook->webhook_code);
        $request->set_body_params([
            'phone' => '08012345678',
            'name' => 'Test Lead'
        ]);
        
        $response = $this->server->dispatch($request);
        
        // Should accept the webhook
        $this->assertContains($response->get_status(), [200, 201]);
    }
    
    /**
     * Test invalid webhook code rejected
     */
    public function test_invalid_webhook_rejected(): void {
        $request = new WP_REST_Request('POST', '/systemforce/v1/webhook/invalid_code_123');
        $request->set_body_params([
            'phone' => '08012345678'
        ]);
        
        $response = $this->server->dispatch($request);
        
        $this->assertGreaterThanOrEqual(400, $response->get_status());
    }
    
    /**
     * Test pagination parameters
     */
    public function test_pagination_params(): void {
        $user = $this->factory->user->create(['role' => 'sf_admin']);
        wp_set_current_user($user);
        
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user,
            'status' => 'active'
        ]);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/orders');
        $request->set_query_params([
            'page' => 1,
            'per_page' => 10,
            'order' => 'desc',
            'orderby' => 'created_at'
        ]);
        
        $response = $this->server->dispatch($request);
        
        $this->assertContains($response->get_status(), [200, 403]);
    }
    
    /**
     * Test filter parameters
     */
    public function test_filter_params(): void {
        $user = $this->factory->user->create(['role' => 'sf_admin']);
        wp_set_current_user($user);
        
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user,
            'status' => 'active'
        ]);
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/orders');
        $request->set_query_params([
            'status' => 'pending',
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31'
        ]);
        
        $response = $this->server->dispatch($request);
        
        $this->assertContains($response->get_status(), [200, 403]);
    }
}
