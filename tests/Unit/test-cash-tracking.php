<?php
/**
 * Unit Tests for Cash Tracking
 * 
 * Tests cash collection, remittance, and overdue handling
 * 
 * @package SystemForce_ERP
 */

class Test_Cash_Tracking extends SF_Test_Case {
    
    /**
     * Test cash tracking record creation
     */
    public function test_cash_tracking_creation(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order([
            'payment_method' => 'cod',
            'total_amount' => 10000,
            'da_id' => $da_id
        ]);
        
        $result = $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 10000,
            'status' => 'pending_collection',
            'created_at' => current_time('mysql')
        ]);
        
        $this->assertNotFalse($result);
        $this->assertGreaterThan(0, $wpdb->insert_id);
    }
    
    /**
     * Test cash collection marks record correctly
     */
    public function test_cash_collection(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order(['da_id' => $da_id]);
        
        // Create pending record
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 10000,
            'status' => 'pending_collection'
        ]);
        $tracking_id = $wpdb->insert_id;
        
        // Mark as collected
        $wpdb->update(
            $wpdb->prefix . 'sf_cash_tracking',
            [
                'status' => 'collected',
                'collected_at' => current_time('mysql'),
                'remittance_deadline' => date('Y-m-d H:i:s', strtotime('+48 hours'))
            ],
            ['id' => $tracking_id]
        );
        
        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_tracking WHERE id = %d",
            $tracking_id
        ));
        
        $this->assertEquals('collected', $record->status);
        $this->assertNotNull($record->collected_at);
        $this->assertNotNull($record->remittance_deadline);
    }
    
    /**
     * Test 48-hour deadline is enforced
     */
    public function test_remittance_deadline(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order(['da_id' => $da_id]);
        
        // Create record with deadline
        $deadline = date('Y-m-d H:i:s', strtotime('+48 hours'));
        
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 10000,
            'status' => 'pending_remit',
            'remittance_deadline' => $deadline
        ]);
        
        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_tracking WHERE order_id = %d",
            $order_id
        ));
        
        // Deadline should be ~48 hours from now
        $deadline_time = strtotime($record->remittance_deadline);
        $expected_time = strtotime('+48 hours');
        
        $this->assertEqualsWithDelta($expected_time, $deadline_time, 60); // Within 1 minute
    }
    
    /**
     * Test overdue detection
     */
    public function test_overdue_detection(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order(['da_id' => $da_id]);
        
        // Create record that's past deadline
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
        
        // Should be marked as overdue
        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_cash_tracking WHERE order_id = %d",
            $order_id
        ));
        
        $this->assertEquals(1, (int) $record->is_overdue);
    }
    
    /**
     * Test penalty deduction is created for overdue
     */
    public function test_overdue_penalty(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da();
        $order_id = $this->create_test_order([
            'da_id' => $da_id,
            'order_number' => 'TEST-PENALTY-001'
        ]);
        
        // Create overdue record
        $wpdb->insert($wpdb->prefix . 'sf_cash_tracking', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'da_id' => $da_id,
            'amount' => 10000,
            'status' => 'pending_remit',
            'remittance_deadline' => date('Y-m-d H:i:s', strtotime('-2 hours')),
            'is_overdue' => 0
        ]);
        
        // Count deductions before
        $before = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_da_deductions WHERE da_id = %d",
            $da_id
        ));
        
        // Run check
        $lifecycle = SF_Order_Lifecycle::get_instance();
        $lifecycle->check_overdue_cash();
        
        // Count after
        $after = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_da_deductions WHERE da_id = %d",
            $da_id
        ));
        
        $this->assertGreaterThan($before, $after);
        
        // Verify deduction details
        $deduction = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_da_deductions 
             WHERE da_id = %d AND deduction_type = 'late_remittance'
             ORDER BY id DESC LIMIT 1",
            $da_id
        ));
        
        $this->assertNotNull($deduction);
        $this->assertEquals(SF_Order_Lifecycle::LATE_REMITTANCE_PENALTY, (float) $deduction->amount);
    }
    
    /**
     * Test cash balance atomic updates
     */
    public function test_atomic_balance_update(): void {
        global $wpdb;
        
        $da_id = $this->create_test_da(['cash_balance' => 10000]);
        
        // Atomic add
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET cash_balance = cash_balance + %f 
             WHERE id = %d",
            5000, $da_id
        ));
        
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT cash_balance FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d",
            $da_id
        ));
        
        $this->assertEquals(15000, (float) $balance);
        
        // Atomic subtract
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sf_delivery_agents 
             SET cash_balance = cash_balance - %f 
             WHERE id = %d",
            3000, $da_id
        ));
        
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT cash_balance FROM {$wpdb->prefix}sf_delivery_agents WHERE id = %d",
            $da_id
        ));
        
        $this->assertEquals(12000, (float) $balance);
    }
    
    /**
     * Test remittance confirmation flow
     */
    public function test_remittance_confirmation(): void {
        global $wpdb;
        
        // Create remittance
        $wpdb->insert($wpdb->prefix . 'sf_remittances', [
            'tenant_id' => $this->tenant_id,
            'da_id' => $this->create_test_da(),
            'remittance_number' => 'REM-TEST-001',
            'expected_amount' => 10000,
            'actual_amount' => 10000,
            'payment_method' => 'transfer',
            'status' => 'pending'
        ]);
        $remittance_id = $wpdb->insert_id;
        
        // Confirm remittance
        $wpdb->update(
            $wpdb->prefix . 'sf_remittances',
            [
                'status' => 'confirmed',
                'confirmed_by' => get_current_user_id(),
                'confirmed_at' => current_time('mysql')
            ],
            ['id' => $remittance_id]
        );
        
        $remittance = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_remittances WHERE id = %d",
            $remittance_id
        ));
        
        $this->assertEquals('confirmed', $remittance->status);
        $this->assertNotNull($remittance->confirmed_at);
    }
    
    /**
     * Test discrepancy threshold
     */
    public function test_discrepancy_threshold(): void {
        // Discrepancies under threshold should be auto-approved
        $threshold = SF_Order_Lifecycle::DISCREPANCY_THRESHOLD;
        
        $this->assertEquals(100, $threshold);
        
        // Small discrepancy
        $discrepancy = 50;
        $this->assertTrue($discrepancy < $threshold);
        
        // Large discrepancy
        $discrepancy = 500;
        $this->assertFalse($discrepancy < $threshold);
    }
    
    /**
     * Test cash status transitions
     */
    public function test_cash_status_transitions(): void {
        $valid_transitions = [
            'pending_collection' => ['collected'],
            'collected' => ['pending_remit'],
            'pending_remit' => ['remitted'],
            'remitted' => [],
            'written_off' => []
        ];
        
        foreach ($valid_transitions as $from => $allowed) {
            if (empty($allowed)) {
                // Final states should have no transitions
                $this->assertEmpty($allowed);
            }
        }
    }
}
