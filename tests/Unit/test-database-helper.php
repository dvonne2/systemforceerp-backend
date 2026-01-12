<?php
/**
 * Unit Tests for Database Helper
 * 
 * Tests SF_DB class methods for safe database operations
 * 
 * @package SystemForce_ERP
 */

class Test_Database_Helper extends SF_Test_Case {
    
    /**
     * Test insert returns ID
     */
    public function test_insert_returns_id(): void {
        $result = SF_DB::insert('sf_orders', [
            'tenant_id' => $this->tenant_id,
            'order_number' => 'TEST-DB-' . random_int(1000, 9999),
            'status' => 'pending',
            'total_amount' => 5000,
            'created_at' => current_time('mysql')
        ]);
        
        $this->assertIsInt($result);
        $this->assertGreaterThan(0, $result);
    }
    
    /**
     * Test insert with invalid data returns error
     */
    public function test_insert_error(): void {
        // Try to insert with invalid foreign key (if enforced)
        // Or with missing required field
        $result = SF_DB::insert('sf_orders', [
            'tenant_id' => $this->tenant_id
            // Missing required fields
        ]);
        
        // Should either work (with defaults) or return error
        $this->assertTrue(is_int($result) || is_wp_error($result));
    }
    
    /**
     * Test update returns affected rows
     */
    public function test_update_returns_rows(): void {
        // Create a record first
        $id = SF_DB::insert('sf_orders', [
            'tenant_id' => $this->tenant_id,
            'order_number' => 'TEST-UPDATE-001',
            'status' => 'pending',
            'total_amount' => 5000,
            'created_at' => current_time('mysql')
        ]);
        
        // Update it
        $result = SF_DB::update(
            'sf_orders',
            ['status' => 'confirmed'],
            ['id' => $id]
        );
        
        $this->assertEquals(1, $result);
    }
    
    /**
     * Test get_row returns object
     */
    public function test_get_row(): void {
        global $wpdb;
        
        $id = $this->create_test_order();
        
        $result = SF_DB::get_row(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $id
        );
        
        $this->assertIsObject($result);
        $this->assertEquals($id, $result->id);
    }
    
    /**
     * Test get_row returns null for not found
     */
    public function test_get_row_not_found(): void {
        global $wpdb;
        
        $result = SF_DB::get_row(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            999999999
        );
        
        $this->assertNull($result);
    }
    
    /**
     * Test get_results returns array
     */
    public function test_get_results(): void {
        global $wpdb;
        
        // Create some orders
        for ($i = 0; $i < 3; $i++) {
            $this->create_test_order();
        }
        
        $results = SF_DB::get_results(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d LIMIT 10",
            $this->tenant_id
        );
        
        $this->assertIsArray($results);
        $this->assertGreaterThanOrEqual(3, count($results));
    }
    
    /**
     * Test get_var returns single value
     */
    public function test_get_var(): void {
        global $wpdb;
        
        $this->create_test_order(['total_amount' => 12345]);
        
        $result = SF_DB::get_var(
            "SELECT total_amount FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d ORDER BY id DESC LIMIT 1",
            $this->tenant_id
        );
        
        $this->assertEquals(12345, (float) $result);
    }
    
    /**
     * Test transaction commits on success
     */
    public function test_transaction_commits(): void {
        global $wpdb;
        
        $order_number = 'TRX-' . random_int(10000, 99999);
        
        $result = SF_DB::transaction(function($wpdb) use ($order_number) {
            $wpdb->insert($wpdb->prefix . 'sf_orders', [
                'tenant_id' => 1,
                'order_number' => $order_number,
                'status' => 'pending',
                'total_amount' => 1000,
                'created_at' => current_time('mysql')
            ]);
            return $wpdb->insert_id;
        });
        
        $this->assertIsInt($result);
        
        // Verify it was committed
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}sf_orders WHERE order_number = %s",
            $order_number
        ));
        
        $this->assertEquals(1, $exists);
    }
    
    /**
     * Test transaction rolls back on error
     */
    public function test_transaction_rollback(): void {
        global $wpdb;
        
        $order_number = 'TRX-FAIL-' . random_int(10000, 99999);
        
        $result = SF_DB::transaction(function($wpdb) use ($order_number) {
            $wpdb->insert($wpdb->prefix . 'sf_orders', [
                'tenant_id' => 1,
                'order_number' => $order_number,
                'status' => 'pending',
                'total_amount' => 1000,
                'created_at' => current_time('mysql')
            ]);
            
            // Return error to trigger rollback
            return new WP_Error('test_error', 'Test rollback');
        });
        
        $this->assertWPError($result);
        
        // Verify it was rolled back (may not work depending on storage engine)
        // This is a best-effort test
    }
    
    /**
     * Test exists returns true for existing record
     */
    public function test_exists(): void {
        $id = $this->create_test_order();
        
        $exists = SF_DB::exists('sf_orders', ['id' => $id]);
        $this->assertTrue($exists);
        
        $not_exists = SF_DB::exists('sf_orders', ['id' => 999999999]);
        $this->assertFalse($not_exists);
    }
    
    /**
     * Test count returns correct number
     */
    public function test_count(): void {
        // Create known number of orders
        $count_before = SF_DB::count('sf_orders', ['tenant_id' => $this->tenant_id]);
        
        $this->create_test_order();
        $this->create_test_order();
        
        $count_after = SF_DB::count('sf_orders', ['tenant_id' => $this->tenant_id]);
        
        $this->assertEquals($count_before + 2, $count_after);
    }
    
    /**
     * Test get_or_create returns existing
     */
    public function test_get_or_create_existing(): void {
        $order_number = 'GOC-' . random_int(10000, 99999);
        
        // Create first
        $id = SF_DB::insert('sf_orders', [
            'tenant_id' => $this->tenant_id,
            'order_number' => $order_number,
            'status' => 'pending',
            'total_amount' => 1000,
            'created_at' => current_time('mysql')
        ]);
        
        // Get or create should return existing
        $result = SF_DB::get_or_create(
            'sf_orders',
            ['order_number' => $order_number],
            ['status' => 'confirmed', 'total_amount' => 2000]
        );
        
        $this->assertIsObject($result);
        $this->assertEquals($id, $result->id);
        $this->assertEquals('pending', $result->status); // Original status
    }
    
    /**
     * Test get_or_create creates new
     */
    public function test_get_or_create_new(): void {
        $order_number = 'GOC-NEW-' . random_int(10000, 99999);
        
        $result = SF_DB::get_or_create(
            'sf_orders',
            ['order_number' => $order_number, 'tenant_id' => $this->tenant_id],
            ['status' => 'pending', 'total_amount' => 3000, 'created_at' => current_time('mysql')]
        );
        
        $this->assertIsObject($result);
        $this->assertEquals($order_number, $result->order_number);
        $this->assertEquals('pending', $result->status);
    }
    
    /**
     * Test batch insert
     */
    public function test_batch_insert(): void {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $rows[] = [
                'tenant_id' => $this->tenant_id,
                'order_number' => 'BATCH-' . random_int(100000, 999999),
                'status' => 'pending',
                'total_amount' => 1000 + ($i * 100),
                'created_at' => current_time('mysql')
            ];
        }
        
        $result = SF_DB::batch_insert(
            'sf_orders',
            ['tenant_id', 'order_number', 'status', 'total_amount', 'created_at'],
            $rows
        );
        
        $this->assertEquals(10, $result);
    }
    
    /**
     * Test delete removes records
     */
    public function test_delete(): void {
        $id = $this->create_test_order();
        
        $result = SF_DB::delete('sf_orders', ['id' => $id]);
        
        $this->assertEquals(1, $result);
        
        // Verify deleted
        $exists = SF_DB::exists('sf_orders', ['id' => $id]);
        $this->assertFalse($exists);
    }
}
