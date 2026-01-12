<?php
/**
 * Unit Tests for Delivery Agent Reconciliation
 * 
 * Tests DA cash tracking, remittance, and reconciliation
 * 
 * @package SystemForce_ERP
 */

class Test_DA_Reconciliation extends SF_Test_Case {
    
    /**
     * Test DA creation with unique code
     */
    public function test_da_creation(): void {
        $user_id = $this->factory->user->create(['role' => 'sf_delivery_agent']);
        
        $da_id = SF_Delivery_Agents::create([
            'user_id' => $user_id,
            'full_name' => 'Test Agent',
            'phone' => '08012345678',
            'state' => 'Lagos',
            'lgas' => ['Ikeja', 'Victoria Island']
        ], $this->tenant_id);
        
        $this->assertGreaterThan(0, $da_id);
        
        // Verify unique code was generated
        global $wpdb;
        $code = $wpdb->get_var($wpdb->prepare(
            "SELECT agent_code FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d",
            $da_id
        ));
        
        $this->assertStringStartsWith('DA', $code);
    }
    
    /**
     * Test DA code uniqueness
     */
    public function test_da_code_uniqueness(): void {
        global $wpdb;
        
        // Create multiple DAs
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $user_id = $this->factory->user->create(['role' => 'sf_delivery_agent']);
            $da_id = SF_Delivery_Agents::create([
                'user_id' => $user_id,
                'full_name' => "Agent {$i}",
                'phone' => '0801234567' . $i,
                'state' => 'Lagos'
            ], $this->tenant_id);
            
            $code = $wpdb->get_var($wpdb->prepare(
                "SELECT agent_code FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d",
                $da_id
            ));
            $codes[] = $code;
        }
        
        // All codes should be unique
        $unique_codes = array_unique($codes);
        $this->assertCount(10, $unique_codes, 'All DA codes should be unique');
    }
    
    /**
     * Test cash balance tracking
     */
    public function test_cash_balance_tracking(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da(['cash_balance' => 0]);
        
        // Simulate delivery with cash collection
        $order_id = $this->create_test_order([
            'status' => 'delivered',
            'payment_method' => 'cod',
            'total_amount' => 15000,
            'da_id' => $da_id
        ]);
        
        // Create cash tracking record
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 15000,
            'status' => 'collected',
            'collected_at' => current_time('mysql'),
            'remittance_deadline' => date('Y-m-d H:i:s', strtotime('+48 hours'))
        ]);
        
        // Update DA cash balance
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET cash_balance = cash_balance + %f 
             WHERE id = %d",
            15000, $da_id
        ));
        
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT cash_balance FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d",
            $da_id
        ));
        
        $this->assertEquals(15000, (float) $balance);
    }
    
    /**
     * Test cash liability limit enforcement
     */
    public function test_cash_liability_limit(): void {
        $da_id = $this->create_test_da([
            'cash_balance' => 95000,
            'cash_liability_limit' => 100000
        ]);
        
        $logistics = SF_Logistics::get_instance();
        
        // DA with 95k balance and 100k limit should have 5k available
        $available = $logistics->get_available_cash_limit($da_id, $this->tenant_id);
        $this->assertEquals(5000, $available);
        
        // Should not be able to assign 10k order
        $order_id = $this->create_test_order(['total_amount' => 10000, 'payment_method' => 'cod']);
        $result = SF_Logistics::assign_da($order_id, $da_id);
        $this->assertWPError($result);
        $this->assertStringContainsString('limit', $result->get_error_message());
    }
    
    /**
     * Test remittance submission
     */
    public function test_remittance_submission(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        
        // Create orders with cash tracking
        $order_ids = [];
        for ($i = 0; $i < 3; $i++) {
            $order_id = $this->create_test_order([
                'status' => 'delivered',
                'payment_method' => 'cod',
                'total_amount' => 5000,
                'da_id' => $da_id
            ]);
            $order_ids[] = $order_id;
            
            $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
                'tenant_id' => $this->tenant_id,
                'order_id' => $order_id,
                'da_id' => $da_id,
                'amount' => 5000,
                'status' => 'pending_remit'
            ]);
        }
        
        $da = SF_Delivery_Agents::get_instance();
        $result = $da->submit_remittance($da_id, [
            'order_ids' => $order_ids,
            'actual_amount' => 15000,
            'payment_method' => 'transfer',
            'reference' => 'TRF123456'
        ], $this->tenant_id);
        
        $this->assertNotWPError($result);
        $this->assertArrayHasKey('remittance_id', $result);
        $this->assertEquals(15000, $result['expected']);
        $this->assertEquals(0, $result['discrepancy']);
    }
    
    /**
     * Test discrepancy detection
     */
    public function test_discrepancy_detection(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order([
            'status' => 'delivered',
            'total_amount' => 10000,
            'da_id' => $da_id
        ]);
        
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 10000,
            'status' => 'pending_remit'
        ]);
        
        $da = SF_Delivery_Agents::get_instance();
        $result = $da->submit_remittance($da_id, [
            'order_ids' => [$order_id],
            'actual_amount' => 9500, // Short by 500
            'payment_method' => 'cash'
        ], $this->tenant_id);
        
        $this->assertEquals(-500, $result['discrepancy']);
    }
    
    /**
     * Test overdue cash tracking
     */
    public function test_overdue_cash_tracking(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order(['da_id' => $da_id]);
        
        // Create overdue cash record
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 10000,
            'status' => 'pending_remit',
            'remittance_deadline' => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'is_overdue' => 0
        ]);
        
        // Run overdue check
        $lifecycle = SF_Order_Lifecycle::get_instance();
        $lifecycle->check_overdue_cash();
        
        // Verify marked as overdue
        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT is_overdue FROM {$wpdb->prefix}sf_cash_tracking WHERE order_id = %d",
            $order_id
        ));
        
        $this->assertEquals(1, $record->is_overdue);
        
        // Verify deduction created
        $deduction = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_deductions 
             WHERE da_id = %d AND deduction_type = 'late_remittance'",
            $da_id
        ));
        
        $this->assertNotNull($deduction);
    }
    
    /**
     * Test photo URL validation
     */
    public function test_photo_url_validation(): void {
        $da = SF_Delivery_Agents::get_instance();
        
        // Valid URLs
        $valid = $da->validate_photo_url('https://s3.amazonaws.com/bucket/photo.jpg');
        $this->assertNotFalse($valid);
        
        // Invalid URLs
        $invalid = $da->validate_photo_url('https://evil.com/photo.jpg');
        $this->assertFalse($invalid);
        
        $invalid2 = $da->validate_photo_url('javascript:alert(1)');
        $this->assertFalse($invalid2);
    }
    
    /**
     * Test GPS coordinate validation
     */
    public function test_gps_validation(): void {
        $da = SF_Delivery_Agents::get_instance();
        
        // Valid coordinates
        $lat = $da->validate_gps_coordinate(6.5244, 'latitude');
        $lng = $da->validate_gps_coordinate(3.3792, 'longitude');
        $this->assertNotFalse($lat);
        $this->assertNotFalse($lng);
        
        // Invalid coordinates
        $invalid_lat = $da->validate_gps_coordinate(100, 'latitude'); // > 90
        $invalid_lng = $da->validate_gps_coordinate(200, 'longitude'); // > 180
        $this->assertFalse($invalid_lat);
        $this->assertFalse($invalid_lng);
    }
}
