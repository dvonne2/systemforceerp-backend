<?php
/**
 * Unit Tests for Telesales Queue
 * 
 * Tests the 7-tier priority queue system
 * 
 * @package SystemForce_ERP
 */

class Test_Telesales_Queue extends SF_Test_Case {
    
    /**
     * Test lead creation
     */
    public function test_create_lead(): void {
        $telesales = SF_Telesales::get_instance();
        
        $data = [
            'phone' => '08012345678',
            'name' => 'Test Customer',
            'source' => 'website'
        ];
        
        $result = $telesales->create_lead($data, $this->tenant_id);
        
        $this->assertIsInt($result);
        $this->assertGreaterThan(0, $result);
    }
    
    /**
     * Test duplicate lead rejection
     */
    public function test_duplicate_lead_rejected(): void {
        $telesales = SF_Telesales::get_instance();
        
        $data = [
            'phone' => '08098765432',
            'name' => 'Duplicate Test'
        ];
        
        // First lead should succeed
        $result1 = $telesales->create_lead($data, $this->tenant_id);
        $this->assertIsInt($result1);
        
        // Duplicate should fail
        $result2 = $telesales->create_lead($data, $this->tenant_id);
        $this->assertWPError($result2);
        $this->assertEquals('duplicate_lead', $result2->get_error_code());
    }
    
    /**
     * Test phone number normalization
     */
    public function test_phone_normalization(): void {
        $telesales = SF_Telesales::get_instance();
        
        // Different formats should normalize to same number
        $phones = [
            '08012345678',
            '+2348012345678',
            '2348012345678',
            '0812345678' // Invalid - wrong length
        ];
        
        $normalized = [];
        foreach ($phones as $phone) {
            $normalized[] = $telesales->normalize_phone($phone);
        }
        
        // First 3 should be same
        $this->assertEquals($normalized[0], $normalized[1]);
        $this->assertEquals($normalized[1], $normalized[2]);
    }
    
    /**
     * Test priority tier assignment
     */
    public function test_priority_tier_assignment(): void {
        global $wpdb;
        
        // Callback scheduled - Tier 1
        $lead1 = $this->create_test_lead([
            'callback_scheduled_at' => date('Y-m-d H:i:s', strtotime('+1 hour'))
        ]);
        
        // Regular lead - Tier 5
        $lead2 = $this->create_test_lead();
        
        $tier1 = $wpdb->get_var($wpdb->prepare(
            "SELECT priority_tier FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d",
            $lead1
        ));
        
        $tier2 = $wpdb->get_var($wpdb->prepare(
            "SELECT priority_tier FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d",
            $lead2
        ));
        
        $this->assertLessThan($tier2, $tier1, 'Callback leads should have higher priority');
    }
    
    /**
     * Test rate limiting
     */
    public function test_rate_limiting(): void {
        $telesales = SF_Telesales::get_instance();
        
        // Set a very low rate limit for testing
        add_filter('sf_rate_limit_leads_per_hour', function() {
            return 3;
        });
        
        // Create leads up to limit
        for ($i = 0; $i < 3; $i++) {
            $result = $telesales->create_lead([
                'phone' => '080' . str_pad($i, 8, '0', STR_PAD_LEFT)
            ], $this->tenant_id);
            $this->assertIsInt($result);
        }
        
        // Next should be rate limited
        $result = $telesales->create_lead([
            'phone' => '08099999999'
        ], $this->tenant_id);
        
        $this->assertWPError($result);
        $this->assertEquals('rate_limited', $result->get_error_code());
        
        // Clean up
        remove_all_filters('sf_rate_limit_leads_per_hour');
    }
    
    /**
     * Test lead assignment
     */
    public function test_lead_assignment(): void {
        global $wpdb;
        
        $lead_id = $this->create_test_lead(['status' => 'pending']);
        $user_id = $this->factory->user->create(['role' => 'sf_telesales']);
        
        $telesales = SF_Telesales::get_instance();
        $result = $telesales->assign_lead($lead_id, $user_id, $this->tenant_id);
        
        $this->assertNotWPError($result);
        
        $assigned = $wpdb->get_row($wpdb->prepare(
            "SELECT assigned_to, status FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d",
            $lead_id
        ));
        
        $this->assertEquals($user_id, $assigned->assigned_to);
        $this->assertEquals('assigned', $assigned->status);
    }
    
    /**
     * Test get next lead respects priority
     */
    public function test_get_next_lead_priority(): void {
        // Create leads with different priorities
        $low_priority = $this->create_test_lead(['priority_tier' => 7]);
        $high_priority = $this->create_test_lead(['priority_tier' => 2]);
        $medium_priority = $this->create_test_lead(['priority_tier' => 5]);
        
        $user_id = $this->factory->user->create(['role' => 'sf_telesales']);
        $telesales = SF_Telesales::get_instance();
        
        $next = $telesales->get_next_lead($user_id, $this->tenant_id);
        
        $this->assertNotNull($next);
        $this->assertEquals($high_priority, $next->id, 'Should return highest priority lead first');
    }
    
    /**
     * Test conversion to order
     */
    public function test_convert_to_order(): void {
        $lead_id = $this->create_test_lead([
            'status' => 'in_call',
            'customer_phone' => '08012345678',
            'customer_name' => 'Test Customer'
        ]);
        
        $user_id = $this->factory->user->create(['role' => 'sf_telesales']);
        $telesales = SF_Telesales::get_instance();
        
        $order_data = [
            'items' => [
                ['product_id' => 1, 'product_name' => 'Test Product', 'quantity' => 1, 'unit_price' => 5000]
            ],
            'payment_method' => 'cod',
            'address' => '123 Test Street',
            'state' => 'Lagos',
            'lga' => 'Ikeja'
        ];
        
        $result = $telesales->convert_to_order($lead_id, $order_data, $user_id, $this->tenant_id);
        
        $this->assertNotWPError($result);
        $this->assertArrayHasKey('order_id', $result);
        $this->assertGreaterThan(0, $result['order_id']);
    }
    
    /**
     * Test callback scheduling
     */
    public function test_callback_scheduling(): void {
        global $wpdb;
        
        $lead_id = $this->create_test_lead(['status' => 'pending']);
        $callback_time = date('Y-m-d H:i:s', strtotime('+2 hours'));
        
        $telesales = SF_Telesales::get_instance();
        $result = $telesales->schedule_callback($lead_id, $callback_time, $this->tenant_id);
        
        $this->assertNotWPError($result);
        
        $lead = $wpdb->get_row($wpdb->prepare(
            "SELECT callback_scheduled_at, priority_tier FROM {$wpdb->prefix}sf_telesales_queue WHERE id = %d",
            $lead_id
        ));
        
        $this->assertNotNull($lead->callback_scheduled_at);
        $this->assertEquals(1, $lead->priority_tier, 'Callback should be tier 1');
    }
    
    /**
     * Test callback in past is rejected
     */
    public function test_past_callback_rejected(): void {
        $lead_id = $this->create_test_lead();
        $past_time = date('Y-m-d H:i:s', strtotime('-1 hour'));
        
        $telesales = SF_Telesales::get_instance();
        $result = $telesales->schedule_callback($lead_id, $past_time, $this->tenant_id);
        
        $this->assertWPError($result);
    }
}
