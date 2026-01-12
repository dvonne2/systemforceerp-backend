<?php
/**
 * Unit Tests for Commission State Machine
 * 
 * Tests the fraud-proof commission workflow:
 * DRAFT → PENDING → ELIGIBLE → BATCHED → PAID
 * 
 * @package SystemForce_ERP
 */

class Test_Commission_State_Machine extends SF_Test_Case {
    
    /**
     * Test valid state transitions
     */
    public function test_valid_state_transitions(): void {
        // Create a commission in draft state
        $commission_id = $this->create_test_commission(['status' => 'draft']);
        
        // Draft → Pending (valid)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'pending');
        $this->assertNotWPError($result);
        $this->assertEquals('pending', $this->get_commission_status($commission_id));
        
        // Pending → Eligible (valid)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'eligible');
        $this->assertNotWPError($result);
        $this->assertEquals('eligible', $this->get_commission_status($commission_id));
        
        // Eligible → Batched (valid)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'batched');
        $this->assertNotWPError($result);
        $this->assertEquals('batched', $this->get_commission_status($commission_id));
        
        // Batched → Paid (valid)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'paid');
        $this->assertNotWPError($result);
        $this->assertEquals('paid', $this->get_commission_status($commission_id));
    }
    
    /**
     * Test that commissions cannot skip states
     */
    public function test_cannot_skip_states(): void {
        // Create draft commission
        $commission_id = $this->create_test_commission(['status' => 'draft']);
        
        // Draft → Eligible (invalid - must go through pending)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'eligible');
        $this->assertWPError($result);
        $this->assertEquals('invalid_transition', $result->get_error_code());
        
        // Status should still be draft
        $this->assertEquals('draft', $this->get_commission_status($commission_id));
        
        // Draft → Batched (invalid)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'batched');
        $this->assertWPError($result);
        
        // Draft → Paid (invalid)
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'paid');
        $this->assertWPError($result);
    }
    
    /**
     * Test that batched commissions are immutable
     */
    public function test_batched_commission_immutable(): void {
        global $wpdb;
        
        // Create a batched commission
        $commission_id = $this->create_test_commission([
            'status' => 'batched',
            'amount' => 500
        ]);
        
        // Try to update the amount (should fail due to trigger/constraint)
        $original_amount = $this->get_commission_amount($commission_id);
        
        // Direct update attempt
        $result = $wpdb->update(
            $wpdb->prefix . 'sf_commissions',
            ['amount' => 9999],
            ['id' => $commission_id],
            ['%f'],
            ['%d']
        );
        
        // Amount should not have changed (or update should have been blocked)
        $new_amount = $this->get_commission_amount($commission_id);
        $this->assertEquals($original_amount, $new_amount, 'Batched commission amount should be immutable');
    }
    
    /**
     * Test paid commission is final state
     */
    public function test_paid_is_final_state(): void {
        // Create paid commission
        $commission_id = $this->create_test_commission(['status' => 'paid']);
        
        // Try to transition to any other state
        $states = ['draft', 'pending', 'eligible', 'batched', 'cancelled'];
        
        foreach ($states as $state) {
            $result = SF_Order_Lifecycle::transition_commission($commission_id, $state);
            $this->assertWPError($result, "Should not be able to transition from paid to {$state}");
        }
        
        // Status should still be paid
        $this->assertEquals('paid', $this->get_commission_status($commission_id));
    }
    
    /**
     * Test cancellation from allowed states
     */
    public function test_cancellation(): void {
        // Can cancel from pending
        $commission_id = $this->create_test_commission(['status' => 'pending']);
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'cancelled');
        $this->assertNotWPError($result);
        $this->assertEquals('cancelled', $this->get_commission_status($commission_id));
        
        // Cannot cancel from batched (already locked for payment)
        $commission_id2 = $this->create_test_commission(['status' => 'batched']);
        $result = SF_Order_Lifecycle::transition_commission($commission_id2, 'cancelled');
        $this->assertWPError($result);
        $this->assertEquals('batched', $this->get_commission_status($commission_id2));
    }
    
    /**
     * Test commission eligibility requires delivered order
     */
    public function test_eligibility_requires_delivered_order(): void {
        // Create order that's not delivered
        $order_id = $this->create_test_order(['status' => 'pending']);
        
        // Create commission linked to this order
        $commission_id = $this->create_test_commission([
            'status' => 'pending',
            'source_entity_type' => 'order',
            'source_entity_id' => $order_id
        ]);
        
        // Try to make eligible - should fail
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'eligible');
        $this->assertWPError($result);
        $this->assertStringContainsString('delivered', $result->get_error_message());
        
        // Now deliver the order
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            ['status' => 'delivered'],
            ['id' => $order_id]
        );
        
        // Now transition should succeed
        $result = SF_Order_Lifecycle::transition_commission($commission_id, 'eligible');
        $this->assertNotWPError($result);
    }
    
    /**
     * Test cross-tenant access is blocked
     */
    public function test_cross_tenant_access_blocked(): void {
        // Create commission for tenant 1
        $commission_id = $this->create_test_commission([
            'tenant_id' => 1,
            'status' => 'pending'
        ]);
        
        // Try to access from tenant 2 context
        // Simulate tenant 2 user
        $tenant2_user = $this->factory->user->create();
        wp_set_current_user($tenant2_user);
        
        // This should not return the commission
        $commission = SF_HR::get_commission($commission_id, 2);
        $this->assertNull($commission, 'Should not be able to access other tenant commission');
    }
    
    /**
     * Helper: Get commission status
     */
    private function get_commission_status(int $commission_id): string {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$wpdb->prefix}sf_commissions WHERE id = %d",
            $commission_id
        ));
    }
    
    /**
     * Helper: Get commission amount
     */
    private function get_commission_amount(int $commission_id): float {
        global $wpdb;
        return (float) $wpdb->get_var($wpdb->prepare(
            "SELECT amount FROM {$wpdb->prefix}sf_commissions WHERE id = %d",
            $commission_id
        ));
    }
}
