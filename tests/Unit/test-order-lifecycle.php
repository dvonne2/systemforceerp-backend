<?php
/**
 * Unit Tests for Order Lifecycle
 * 
 * Tests the 24-step order flow from Lead to Cash
 * 
 * @package SystemForce_ERP
 */

class Test_Order_Lifecycle extends SF_Test_Case {
    
    /**
     * Test valid order state transitions
     */
    public function test_valid_order_transitions(): void {
        $order_id = $this->create_test_order(['status' => 'pending']);
        
        // Pending → Confirmed
        $result = SF_Order_Lifecycle::transition_order($order_id, 'confirmed');
        $this->assertNotWPError($result);
        $this->assertEquals('confirmed', $this->get_order_status($order_id));
        
        // Confirmed → Assigned
        $da_id = $this->create_test_da();
        $result = SF_Order_Lifecycle::assign_to_da($order_id, $da_id);
        $this->assertNotWPError($result);
        $this->assertEquals('assigned', $this->get_order_status($order_id));
        
        // Assigned → In Transit
        $result = SF_Order_Lifecycle::transition_order($order_id, 'in_transit');
        $this->assertNotWPError($result);
        $this->assertEquals('in_transit', $this->get_order_status($order_id));
        
        // In Transit → Delivered
        $result = SF_Order_Lifecycle::transition_order($order_id, 'delivered');
        $this->assertNotWPError($result);
        $this->assertEquals('delivered', $this->get_order_status($order_id));
    }
    
    /**
     * Test invalid order transitions are blocked
     */
    public function test_invalid_order_transitions(): void {
        $order_id = $this->create_test_order(['status' => 'pending']);
        
        // Pending → Delivered (invalid - must go through workflow)
        $result = SF_Order_Lifecycle::transition_order($order_id, 'delivered');
        $this->assertWPError($result);
        $this->assertEquals('pending', $this->get_order_status($order_id));
        
        // Pending → In Transit (invalid)
        $result = SF_Order_Lifecycle::transition_order($order_id, 'in_transit');
        $this->assertWPError($result);
    }
    
    /**
     * Test delivered orders are final
     */
    public function test_delivered_is_final(): void {
        $order_id = $this->create_test_order(['status' => 'delivered']);
        
        // Cannot transition from delivered
        $states = ['pending', 'confirmed', 'assigned', 'in_transit', 'cancelled'];
        foreach ($states as $state) {
            $result = SF_Order_Lifecycle::transition_order($order_id, $state);
            $this->assertWPError($result);
        }
        
        $this->assertEquals('delivered', $this->get_order_status($order_id));
    }
    
    /**
     * Test order cancellation
     */
    public function test_order_cancellation(): void {
        // Can cancel from pending
        $order_id = $this->create_test_order(['status' => 'pending']);
        $result = SF_Order_Lifecycle::transition_order($order_id, 'cancelled');
        $this->assertNotWPError($result);
        $this->assertEquals('cancelled', $this->get_order_status($order_id));
        
        // Can cancel from confirmed
        $order_id2 = $this->create_test_order(['status' => 'confirmed']);
        $result = SF_Order_Lifecycle::transition_order($order_id2, 'cancelled');
        $this->assertNotWPError($result);
        
        // Cannot cancel from delivered
        $order_id3 = $this->create_test_order(['status' => 'delivered']);
        $result = SF_Order_Lifecycle::transition_order($order_id3, 'cancelled');
        $this->assertWPError($result);
    }
    
    /**
     * Test failed order can be retried
     */
    public function test_failed_order_retry(): void {
        $order_id = $this->create_test_order(['status' => 'failed']);
        
        // Failed → Assigned (retry)
        $da_id = $this->create_test_da();
        $result = SF_Order_Lifecycle::assign_to_da($order_id, $da_id);
        $this->assertNotWPError($result);
        $this->assertEquals('assigned', $this->get_order_status($order_id));
    }
    
    /**
     * Test commission is created on delivery
     */
    public function test_commission_created_on_delivery(): void {
        global $wpdb;
        
        // Create order with telesales user
        $telesales_user = $this->factory->user->create(['role' => 'sf_telesales']);
        $order_id = $this->create_test_order([
            'status' => 'in_transit',
            'telesales_id' => $telesales_user,
            'total_amount' => 10000
        ]);
        
        // Count commissions before
        $before = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_commissions WHERE source_entity_id = %d",
            $order_id
        ));
        
        // Deliver order
        SF_Order_Lifecycle::transition_order($order_id, 'delivered');
        
        // Check commission was created
        $after = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_commissions WHERE source_entity_id = %d",
            $order_id
        ));
        
        $this->assertGreaterThan($before, $after, 'Commission should be created on delivery');
    }
    
    /**
     * Test cash tracking created for COD orders
     */
    public function test_cash_tracking_for_cod(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order([
            'status' => 'assigned',
            'payment_method' => 'cod',
            'total_amount' => 15000,
            'da_id' => $da_id
        ]);
        
        // Transition to in_transit then delivered
        SF_Order_Lifecycle::transition_order($order_id, 'in_transit');
        SF_Order_Lifecycle::transition_order($order_id, 'delivered');
        
        // Check cash tracking record
        $cash_record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_tracking WHERE order_id = %d",
            $order_id
        ));
        
        $this->assertNotNull($cash_record);
        $this->assertEquals(15000, (float) $cash_record->amount);
        $this->assertEquals($da_id, $cash_record->da_id);
    }
    
    /**
     * Helper: Get order status
     */
    private function get_order_status(int $order_id): string {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $order_id
        ));
    }
}
