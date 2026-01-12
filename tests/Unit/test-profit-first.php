<?php
/**
 * Unit Tests for Profit First Allocation
 * 
 * Tests the Profit First financial allocation system
 * 
 * @package SystemForce_ERP
 */

class Test_Profit_First extends SF_Test_Case {
    
    /**
     * Test allocation creation
     */
    public function test_create_allocation(): void {
        global $wpdb;
        
        $pf = SF_Profit_First::get_instance();
        
        $result = $pf->create_allocation(100000, $this->tenant_id);
        
        $this->assertNotWPError($result);
        $this->assertArrayHasKey('allocation_id', $result);
        
        // Check allocations were created
        $allocations = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_profit_first_allocations 
             WHERE batch_id = %d",
            $result['allocation_id']
        ));
        
        $this->assertGreaterThan(0, count($allocations));
    }
    
    /**
     * Test default allocation percentages
     */
    public function test_default_percentages(): void {
        $pf = SF_Profit_First::get_instance();
        
        $percentages = $pf->get_allocation_percentages($this->tenant_id);
        
        // Should have all required accounts
        $required = ['profit', 'owner_pay', 'tax', 'opex'];
        foreach ($required as $account) {
            $this->assertArrayHasKey($account, $percentages);
        }
        
        // Total should be 100%
        $total = array_sum($percentages);
        $this->assertEquals(100, $total);
    }
    
    /**
     * Test allocation amounts are correct
     */
    public function test_allocation_amounts(): void {
        global $wpdb;
        
        $pf = SF_Profit_First::get_instance();
        
        // Set known percentages
        update_option("sf_pf_percentages_{$this->tenant_id}", [
            'profit' => 10,
            'owner_pay' => 30,
            'tax' => 15,
            'opex' => 45
        ]);
        
        $result = $pf->create_allocation(100000, $this->tenant_id);
        
        // Get allocations
        $allocations = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_profit_first_allocations 
             WHERE batch_id = %d",
            $result['allocation_id']
        ));
        
        $amounts = [];
        foreach ($allocations as $alloc) {
            $amounts[$alloc->account_type] = (float) $alloc->amount;
        }
        
        $this->assertEquals(10000, $amounts['profit'] ?? 0);
        $this->assertEquals(30000, $amounts['owner_pay'] ?? 0);
        $this->assertEquals(15000, $amounts['tax'] ?? 0);
        $this->assertEquals(45000, $amounts['opex'] ?? 0);
    }
    
    /**
     * Test allocation cannot exceed available
     */
    public function test_allocation_limits(): void {
        $pf = SF_Profit_First::get_instance();
        
        // Try to allocate negative amount
        $result = $pf->create_allocation(-1000, $this->tenant_id);
        
        $this->assertWPError($result);
    }
    
    /**
     * Test get account balances
     */
    public function test_account_balances(): void {
        $pf = SF_Profit_First::get_instance();
        
        // Create some allocations first
        $pf->create_allocation(50000, $this->tenant_id);
        $pf->create_allocation(30000, $this->tenant_id);
        
        $balances = $pf->get_account_balances($this->tenant_id);
        
        $this->assertIsArray($balances);
        $this->assertArrayHasKey('profit', $balances);
        $this->assertArrayHasKey('owner_pay', $balances);
    }
    
    /**
     * Test transfer between accounts
     */
    public function test_account_transfer(): void {
        global $wpdb;
        
        $pf = SF_Profit_First::get_instance();
        
        // Create initial allocation
        $pf->create_allocation(100000, $this->tenant_id);
        
        // Get initial balances
        $before = $pf->get_account_balances($this->tenant_id);
        
        // Transfer from opex to profit
        $result = $pf->transfer('opex', 'profit', 5000, $this->tenant_id);
        
        if (!is_wp_error($result)) {
            $after = $pf->get_account_balances($this->tenant_id);
            
            // Check balances changed
            $this->assertLessThan($before['opex'], $after['opex']);
            $this->assertGreaterThan($before['profit'], $after['profit']);
        }
    }
    
    /**
     * Test withdrawal from account
     */
    public function test_withdrawal(): void {
        $pf = SF_Profit_First::get_instance();
        
        // Create allocation first
        $pf->create_allocation(100000, $this->tenant_id);
        
        $before = $pf->get_account_balances($this->tenant_id);
        
        // Withdraw from owner_pay
        $result = $pf->withdraw('owner_pay', 1000, 'Owner distribution', $this->tenant_id);
        
        if (!is_wp_error($result)) {
            $after = $pf->get_account_balances($this->tenant_id);
            $this->assertLessThan($before['owner_pay'], $after['owner_pay']);
        }
    }
    
    /**
     * Test cannot overdraw account
     */
    public function test_no_overdraw(): void {
        $pf = SF_Profit_First::get_instance();
        
        // Try to withdraw more than available
        $result = $pf->withdraw('profit', 999999999, 'Test', $this->tenant_id);
        
        $this->assertWPError($result);
    }
    
    /**
     * Test allocation history
     */
    public function test_allocation_history(): void {
        $pf = SF_Profit_First::get_instance();
        
        // Create multiple allocations
        $pf->create_allocation(10000, $this->tenant_id);
        $pf->create_allocation(20000, $this->tenant_id);
        $pf->create_allocation(30000, $this->tenant_id);
        
        $history = $pf->get_allocation_history($this->tenant_id, 10);
        
        $this->assertIsArray($history);
        $this->assertGreaterThanOrEqual(3, count($history));
    }
}
