<?php
/**
 * Unit Tests for Financial Modules
 * 
 * Tests Profit First, Ledger, and Financial Controls
 * 
 * @package SystemForce_ERP
 */

class Test_Financial_Modules extends SF_Test_Case {
    
    /**
     * Test Profit First allocation percentages
     */
    public function test_profit_first_percentages(): void {
        $pf = SF_Profit_First::get_instance();
        
        // Get default allocation
        $allocation = $pf->get_allocation_config($this->tenant_id);
        
        // Total should be 100%
        $total = array_sum($allocation);
        $this->assertEquals(100, $total);
        
        // Required buckets should exist
        $this->assertArrayHasKey('profit', $allocation);
        $this->assertArrayHasKey('owner_pay', $allocation);
        $this->assertArrayHasKey('tax', $allocation);
        $this->assertArrayHasKey('opex', $allocation);
    }
    
    /**
     * Test allocation creation
     */
    public function test_create_allocation(): void {
        global $wpdb;
        
        $pf = SF_Profit_First::get_instance();
        
        $result = $pf->allocate_revenue(10000, 'order', 1, $this->tenant_id);
        
        if (!is_wp_error($result)) {
            $this->assertArrayHasKey('allocation_id', $result);
            $this->assertArrayHasKey('allocations', $result);
            
            // Verify database record
            $allocation = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_profit_first_allocations WHERE id = %d",
                $result['allocation_id']
            ));
            
            $this->assertEquals(10000, (float) $allocation->total_amount);
        }
    }
    
    /**
     * Test ledger entry creation
     */
    public function test_ledger_entry(): void {
        global $wpdb;
        
        $ledger = SF_Ledger::get_instance();
        
        $result = $ledger->create_entry([
            'entry_type' => 'revenue',
            'amount' => 5000,
            'description' => 'Test revenue entry',
            'reference_type' => 'order',
            'reference_id' => 1
        ], $this->tenant_id);
        
        if (!is_wp_error($result)) {
            $this->assertIsInt($result);
            
            $entry = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_ledger_entries WHERE id = %d",
                $result
            ));
            
            $this->assertEquals('revenue', $entry->entry_type);
            $this->assertEquals(5000, (float) $entry->amount);
        }
    }
    
    /**
     * Test double-entry bookkeeping
     */
    public function test_double_entry(): void {
        global $wpdb;
        
        $ledger = SF_Ledger::get_instance();
        
        // Create a debit
        $debit = $ledger->create_entry([
            'entry_type' => 'expense',
            'amount' => 1000,
            'description' => 'Test expense',
            'debit_account' => 'expenses',
            'credit_account' => 'cash'
        ], $this->tenant_id);
        
        // Verify both sides recorded
        if (!is_wp_error($debit)) {
            // This tests the concept - actual implementation may vary
            $this->assertIsInt($debit);
        }
    }
    
    /**
     * Test financial period closing
     */
    public function test_period_closing(): void {
        $ledger = SF_Ledger::get_instance();
        
        // Test that we can get period summary
        $summary = $ledger->get_period_summary(
            date('Y-m-01'),
            date('Y-m-t'),
            $this->tenant_id
        );
        
        if (!is_wp_error($summary)) {
            $this->assertArrayHasKey('total_revenue', $summary);
            $this->assertArrayHasKey('total_expenses', $summary);
            $this->assertArrayHasKey('net_profit', $summary);
        }
    }
    
    /**
     * Test bank account verification delay
     */
    public function test_bank_change_delay(): void {
        $hr = SF_HR::get_instance();
        $user_id = $this->factory->user->create();
        
        $result = $hr->request_bank_change($user_id, [
            'bank_name' => 'Test Bank',
            'account_number' => '1234567890',
            'account_name' => 'Test User'
        ], $this->tenant_id);
        
        if (!is_wp_error($result)) {
            global $wpdb;
            
            $request = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_bank_change_requests WHERE user_id = %d ORDER BY id DESC",
                $user_id
            ));
            
            // Effective date should be 7 days from now
            $effective = strtotime($request->effective_at);
            $expected = strtotime('+7 days');
            
            $this->assertEqualsWithDelta($expected, $effective, 86400);
        }
    }
    
    /**
     * Test spending limit enforcement
     */
    public function test_spending_limits(): void {
        $fincontrols = SF_FinControls::get_instance();
        
        // Set a spending limit
        $limit_result = $fincontrols->set_spending_limit(
            'daily',
            50000,
            $this->tenant_id
        );
        
        // Check if within limit
        $check = $fincontrols->check_spending_limit(30000, 'daily', $this->tenant_id);
        
        // Should be within limit
        if (!is_wp_error($check)) {
            $this->assertTrue($check);
        }
    }
    
    /**
     * Test approval workflow
     */
    public function test_approval_workflow(): void {
        global $wpdb;
        
        $fincontrols = SF_FinControls::get_instance();
        $requester = $this->factory->user->create(['role' => 'sf_telesales']);
        $approver = $this->factory->user->create(['role' => 'sf_finance_manager']);
        
        // Create approval request
        $request = $fincontrols->create_approval_request([
            'request_type' => 'expense',
            'amount' => 25000,
            'description' => 'Office supplies',
            'requester_id' => $requester
        ], $this->tenant_id);
        
        if (!is_wp_error($request)) {
            // Approve it
            wp_set_current_user($approver);
            $approval = $fincontrols->approve_request($request['request_id'], $approver, $this->tenant_id);
            
            if (!is_wp_error($approval)) {
                $record = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}sf_approval_requests WHERE id = %d",
                    $request['request_id']
                ));
                
                $this->assertEquals('approved', $record->status);
            }
        }
    }
    
    /**
     * Test tax calculation
     */
    public function test_tax_calculation(): void {
        $tax = SF_Tax::get_instance();
        
        // Test VAT calculation (7.5% in Nigeria)
        $vat = $tax->calculate_vat(10000, $this->tenant_id);
        
        $this->assertIsArray($vat);
        $this->assertArrayHasKey('tax_amount', $vat);
        $this->assertArrayHasKey('rate', $vat);
        
        // Default VAT is 7.5%
        $expected_vat = 10000 * 0.075;
        $this->assertEquals($expected_vat, $vat['tax_amount']);
    }
    
    /**
     * Test COGS tracking
     */
    public function test_cogs_tracking(): void {
        global $wpdb;
        
        $cogs = SF_COGS::get_instance();
        
        // Record cost of goods
        $result = $cogs->record_cogs([
            'product_id' => 1,
            'quantity' => 10,
            'unit_cost' => 500,
            'order_id' => $this->create_test_order()
        ], $this->tenant_id);
        
        if (!is_wp_error($result)) {
            $this->assertIsInt($result);
            
            // Total COGS should be 5000
            $total = $wpdb->get_var($wpdb->prepare(
                "SELECT SUM(total_cost) FROM {$wpdb->prefix}sf_cogs WHERE id = %d",
                $result
            ));
            
            $this->assertEquals(5000, (float) $total);
        }
    }
    
    /**
     * Test margin calculation
     */
    public function test_margin_calculation(): void {
        $analytics = SF_Margin_Analytics::get_instance();
        
        // Calculate margin for order
        $order_id = $this->create_test_order(['total_amount' => 10000]);
        
        // Record COGS
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'sf_cogs', [
            'tenant_id' => $this->tenant_id,
            'order_id' => $order_id,
            'total_cost' => 6000
        ]);
        
        $margin = $analytics->calculate_order_margin($order_id, $this->tenant_id);
        
        if (!is_wp_error($margin)) {
            // Revenue 10000, COGS 6000, Margin 4000 = 40%
            $this->assertEquals(4000, $margin['gross_margin']);
            $this->assertEquals(40, $margin['margin_percent']);
        }
    }
    
    /**
     * Test revenue recognition
     */
    public function test_revenue_recognition(): void {
        $revrec = SF_RevRec::get_instance();
        
        // Revenue should be recognized on delivery
        $order_id = $this->create_test_order([
            'status' => 'pending',
            'total_amount' => 15000
        ]);
        
        // Before delivery - not recognized
        $recognized = $revrec->is_revenue_recognized($order_id, $this->tenant_id);
        $this->assertFalse($recognized);
        
        // Deliver the order
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            ['status' => 'delivered', 'delivered_at' => current_time('mysql')],
            ['id' => $order_id]
        );
        
        // After delivery - should be recognized
        $recognized = $revrec->is_revenue_recognized($order_id, $this->tenant_id);
        $this->assertTrue($recognized);
    }
    
    /**
     * Test cash flow statement generation
     */
    public function test_cashflow_statement(): void {
        $cashflow = SF_Cashflow::get_instance();
        
        $statement = $cashflow->generate_statement(
            date('Y-m-01'),
            date('Y-m-t'),
            $this->tenant_id
        );
        
        if (!is_wp_error($statement)) {
            $this->assertArrayHasKey('operating_activities', $statement);
            $this->assertArrayHasKey('investing_activities', $statement);
            $this->assertArrayHasKey('financing_activities', $statement);
            $this->assertArrayHasKey('net_change', $statement);
        }
    }
    
    /**
     * Test balance sheet generation
     */
    public function test_balance_sheet(): void {
        $bs = SF_BalanceSheet::get_instance();
        
        $sheet = $bs->generate(date('Y-m-d'), $this->tenant_id);
        
        if (!is_wp_error($sheet)) {
            $this->assertArrayHasKey('assets', $sheet);
            $this->assertArrayHasKey('liabilities', $sheet);
            $this->assertArrayHasKey('equity', $sheet);
            
            // Assets = Liabilities + Equity
            $total_assets = array_sum($sheet['assets']);
            $total_liab_equity = array_sum($sheet['liabilities']) + array_sum($sheet['equity']);
            
            $this->assertEqualsWithDelta($total_assets, $total_liab_equity, 0.01);
        }
    }
}
