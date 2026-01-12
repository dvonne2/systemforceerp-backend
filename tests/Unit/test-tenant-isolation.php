<?php
/**
 * Unit Tests for Tenant Isolation
 * 
 * Ensures complete data isolation between tenants
 * 
 * @package SystemForce_ERP
 */

class Test_Tenant_Isolation extends SF_Test_Case {
    
    /** @var int Second tenant for testing */
    protected int $tenant2_id = 2;
    
    /**
     * Set up test fixtures
     */
    public function setUp(): void {
        parent::setUp();
        
        // Ensure second tenant exists
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_tenants WHERE id = %d",
            $this->tenant2_id
        ));
        
        if (!$exists) {
            $wpdb->insert($wpdb->prefix . 'sf_tenants', [
                'id' => $this->tenant2_id,
                'name' => 'Test Tenant 2',
                'slug' => 'tenant2',
                'status' => 'active'
            ]);
        }
    }
    
    /**
     * Test orders are isolated by tenant
     */
    public function test_order_isolation(): void {
        global $wpdb;
        
        // Create order for tenant 1
        $order1 = $this->create_test_order(['tenant_id' => $this->tenant_id]);
        
        // Create order for tenant 2
        $wpdb->insert($wpdb->prefix . 'sf_orders', [
            'tenant_id' => $this->tenant2_id,
            'order_number' => 'T2-' . random_int(10000, 99999),
            'status' => 'pending',
            'total_amount' => 5000
        ]);
        $order2 = $wpdb->insert_id;
        
        // Query from tenant 1 context
        $orders = SF_Orders::get_all($this->tenant_id);
        $order_ids = array_column($orders, 'id');
        
        $this->assertContains($order1, $order_ids);
        $this->assertNotContains($order2, $order_ids);
    }
    
    /**
     * Test commissions are isolated by tenant
     */
    public function test_commission_isolation(): void {
        global $wpdb;
        
        // Create commission for tenant 1
        $comm1 = $this->create_test_commission(['tenant_id' => $this->tenant_id]);
        
        // Create commission for tenant 2
        $wpdb->insert($wpdb->prefix . 'sf_commissions', [
            'tenant_id' => $this->tenant2_id,
            'user_id' => $this->factory->user->create(),
            'commission_type' => 'telesales',
            'amount' => 500,
            'status' => 'pending'
        ]);
        $comm2 = $wpdb->insert_id;
        
        // Get commission from tenant 1 context
        $result = SF_HR::get_commission($comm2, $this->tenant_id);
        $this->assertNull($result, 'Should not access other tenant commission');
        
        $result = SF_HR::get_commission($comm1, $this->tenant_id);
        $this->assertNotNull($result, 'Should access own tenant commission');
    }
    
    /**
     * Test delivery agents are isolated by tenant
     */
    public function test_da_isolation(): void {
        // Create DA for tenant 1
        $da1 = $this->create_test_da(['tenant_id' => $this->tenant_id]);
        
        // Create DA for tenant 2
        global $wpdb;
        $user_id = $this->factory->user->create();
        $wpdb->insert($wpdb->prefix . 'sf_delivery_agents', [
            'tenant_id' => $this->tenant2_id,
            'user_id' => $user_id,
            'agent_code' => 'DA' . random_int(1000, 9999),
            'full_name' => 'Tenant 2 Agent',
            'phone' => '08099999999',
            'status' => 'active'
        ]);
        $da2 = $wpdb->insert_id;
        
        // Get DA from tenant 1 context
        $da = SF_Delivery_Agents::get($da2, $this->tenant_id);
        $this->assertNull($da, 'Should not access other tenant DA');
        
        $da = SF_Delivery_Agents::get($da1, $this->tenant_id);
        $this->assertNotNull($da, 'Should access own tenant DA');
    }
    
    /**
     * Test telesales queue is isolated by tenant
     */
    public function test_telesales_queue_isolation(): void {
        global $wpdb;
        
        // Create lead for tenant 1
        $lead1 = $this->create_test_lead(['tenant_id' => $this->tenant_id]);
        
        // Create lead for tenant 2
        $wpdb->insert($wpdb->prefix . 'sf_telesales_queue', [
            'tenant_id' => $this->tenant2_id,
            'customer_phone' => '08077777777',
            'status' => 'pending',
            'priority_tier' => 5
        ]);
        $lead2 = $wpdb->insert_id;
        
        // Get next lead from tenant 1
        $user_id = $this->factory->user->create(['role' => 'sf_telesales']);
        $telesales = SF_Telesales::get_instance();
        
        $next = $telesales->get_next_lead($user_id, $this->tenant_id);
        
        if ($next) {
            $this->assertEquals($this->tenant_id, $next->tenant_id);
            $this->assertNotEquals($this->tenant2_id, $next->tenant_id);
        }
    }
    
    /**
     * Test call logs are isolated by tenant
     */
    public function test_call_log_isolation(): void {
        global $wpdb;
        
        // Create call log for tenant 1
        $wpdb->insert($wpdb->prefix . 'sf_call_logs', [
            'tenant_id' => $this->tenant_id,
            'queue_id' => 1,
            'telesales_id' => get_current_user_id(),
            'customer_phone' => '08011111111',
            'call_type' => 'outbound',
            'started_at' => current_time('mysql')
        ]);
        $call1 = $wpdb->insert_id;
        
        // Create call log for tenant 2
        $wpdb->insert($wpdb->prefix . 'sf_call_logs', [
            'tenant_id' => $this->tenant2_id,
            'queue_id' => 1,
            'telesales_id' => get_current_user_id(),
            'customer_phone' => '08022222222',
            'call_type' => 'outbound',
            'started_at' => current_time('mysql')
        ]);
        $call2 = $wpdb->insert_id;
        
        // Query with tenant 1 context
        $call = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_call_logs WHERE id = %d AND tenant_id = %d",
            $call2, $this->tenant_id
        ));
        
        $this->assertNull($call, 'Should not access other tenant call log');
    }
    
    /**
     * Test cash tracking is isolated by tenant
     */
    public function test_cash_tracking_isolation(): void {
        global $wpdb;
        
        $da1 = $this->create_test_da(['tenant_id' => $this->tenant_id]);
        
        // Create cash tracking for tenant 1
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => 1,
            'da_id' => $da1,
            'amount' => 10000,
            'status' => 'pending_remit'
        ]);
        
        // Create cash tracking for tenant 2
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant2_id,
            'order_id' => 2,
            'da_id' => 1,
            'amount' => 20000,
            'status' => 'pending_remit'
        ]);
        
        // Get pending cash for tenant 1
        $pending = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(amount) FROM {$wpdb->prefix}sf_cash_tracking 
             WHERE tenant_id = %d AND status = 'pending_remit'",
            $this->tenant_id
        ));
        
        $this->assertEquals(10000, (float) $pending, 'Should only sum tenant 1 cash');
    }
    
    /**
     * Test remittances are isolated by tenant
     */
    public function test_remittance_isolation(): void {
        global $wpdb;
        
        // Create remittance for tenant 1
        $wpdb->insert($wpdb->prefix . 'sf_remittances', [
            'tenant_id' => $this->tenant_id,
            'da_id' => 1,
            'remittance_number' => 'REM-T1-001',
            'expected_amount' => 10000,
            'actual_amount' => 10000,
            'payment_method' => 'transfer',
            'status' => 'pending'
        ]);
        $rem1 = $wpdb->insert_id;
        
        // Create remittance for tenant 2
        $wpdb->insert($wpdb->prefix . 'sf_remittances', [
            'tenant_id' => $this->tenant2_id,
            'da_id' => 1,
            'remittance_number' => 'REM-T2-001',
            'expected_amount' => 20000,
            'actual_amount' => 20000,
            'payment_method' => 'transfer',
            'status' => 'pending'
        ]);
        $rem2 = $wpdb->insert_id;
        
        // Accountant from tenant 1 should not see tenant 2 remittances
        $remittances = SF_Accountant::get_pending_remittances($this->tenant_id);
        $remittance_ids = array_column($remittances, 'id');
        
        $this->assertContains($rem1, $remittance_ids);
        $this->assertNotContains($rem2, $remittance_ids);
    }
    
    /**
     * Test webhook data is isolated by tenant
     */
    public function test_webhook_isolation(): void {
        global $wpdb;
        
        // Each tenant should have unique webhook codes
        $webhook1 = SF_Webhooks::get_or_create_webhook($this->tenant_id);
        $webhook2 = SF_Webhooks::get_or_create_webhook($this->tenant2_id);
        
        $this->assertNotEquals($webhook1->webhook_code, $webhook2->webhook_code);
        $this->assertEquals($this->tenant_id, $webhook1->tenant_id);
        $this->assertEquals($this->tenant2_id, $webhook2->tenant_id);
    }
    
    /**
     * Test API token cannot access other tenant
     */
    public function test_api_token_tenant_isolation(): void {
        // Create users for different tenants
        $user1 = $this->factory->user->create();
        $user2 = $this->factory->user->create();
        
        global $wpdb;
        
        // Associate user1 with tenant1
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user1,
            'status' => 'active'
        ]);
        
        // Associate user2 with tenant2
        $wpdb->insert($wpdb->prefix . 'sf_tenant_users', [
            'tenant_id' => $this->tenant2_id,
            'user_id' => $user2,
            'status' => 'active'
        ]);
        
        // Generate tokens
        $token1 = SF_JWT::create_token($user1, $this->tenant_id);
        $token2 = SF_JWT::create_token($user2, $this->tenant2_id);
        
        // Decode and verify tenant IDs are in tokens
        $decoded1 = SF_JWT::decode_token($token1);
        $decoded2 = SF_JWT::decode_token($token2);
        
        $this->assertEquals($this->tenant_id, $decoded1['tenant_id']);
        $this->assertEquals($this->tenant2_id, $decoded2['tenant_id']);
        $this->assertNotEquals($decoded1['tenant_id'], $decoded2['tenant_id']);
    }
}
