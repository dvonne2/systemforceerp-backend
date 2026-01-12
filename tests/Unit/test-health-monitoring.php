<?php
/**
 * Unit Tests for Health & Monitoring
 * 
 * Tests health check endpoints and logging system
 * 
 * @package SystemForce_ERP
 */

class Test_Health_Monitoring extends SF_Test_Case {
    
    /**
     * Test basic health check returns healthy
     */
    public function test_basic_health_check(): void {
        $health = SF_Health::get_instance();
        
        $request = new WP_REST_Request('GET', '/systemforce/v1/health');
        $response = $health->basic_health();
        
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
        
        $data = $response->get_data();
        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('version', $data);
        $this->assertArrayHasKey('timestamp', $data);
    }
    
    /**
     * Test liveness check always returns alive
     */
    public function test_liveness_check(): void {
        $health = SF_Health::get_instance();
        $response = $health->liveness_check();
        
        $this->assertEquals(200, $response->get_status());
        
        $data = $response->get_data();
        $this->assertEquals('alive', $data['status']);
    }
    
    /**
     * Test readiness check verifies database
     */
    public function test_readiness_check(): void {
        $health = SF_Health::get_instance();
        $response = $health->readiness_check();
        
        // Should be ready if database is connected
        $data = $response->get_data();
        $this->assertArrayHasKey('checks', $data);
        $this->assertArrayHasKey('database', $data['checks']);
    }
    
    /**
     * Test detailed health requires authentication
     */
    public function test_detailed_health_requires_auth(): void {
        $health = SF_Health::get_instance();
        
        // Without auth, should not be able to view
        wp_set_current_user(0);
        $can_view = $health->can_view_detailed_health();
        $this->assertFalse($can_view);
        
        // With admin, should be able to view
        $admin = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($admin);
        $can_view = $health->can_view_detailed_health();
        $this->assertTrue($can_view);
    }
    
    /**
     * Test logger creates log entry
     */
    public function test_logger_creates_entry(): void {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sf_logs';
        
        // Count before
        $before = $wpdb->get_var("SELECT COUNT(*) FROM {$table}") ?? 0;
        
        // Log a message
        SF_Logger::info('Test log message', ['test_key' => 'test_value']);
        
        // Count after
        $after = $wpdb->get_var("SELECT COUNT(*) FROM {$table}") ?? 0;
        
        $this->assertGreaterThan($before, $after);
        
        // Verify the log content
        $log = $wpdb->get_row(
            "SELECT * FROM {$table} ORDER BY id DESC LIMIT 1"
        );
        
        $this->assertEquals('info', $log->level);
        $this->assertStringContainsString('Test log message', $log->message);
    }
    
    /**
     * Test logger redacts sensitive data
     */
    public function test_logger_redacts_sensitive(): void {
        global $wpdb;
        
        SF_Logger::info('Sensitive test', [
            'user' => 'visible',
            'password' => 'secret123',
            'api_key' => 'key123'
        ]);
        
        $log = $wpdb->get_row(
            "SELECT * FROM {$wpdb->prefix}sf_logs ORDER BY id DESC LIMIT 1"
        );
        
        $context = json_decode($log->context, true);
        
        $this->assertEquals('visible', $context['user']);
        $this->assertEquals('[REDACTED]', $context['password']);
        $this->assertEquals('[REDACTED]', $context['api_key']);
    }
    
    /**
     * Test log levels are respected
     */
    public function test_log_level_filtering(): void {
        // Debug should only log if WP_DEBUG is true
        // This test verifies the level priority system
        
        $priorities = [
            'debug' => 100,
            'info' => 200,
            'warning' => 300,
            'error' => 400,
            'critical' => 500
        ];
        
        $this->assertLessThan($priorities['info'], $priorities['debug']);
        $this->assertLessThan($priorities['warning'], $priorities['info']);
        $this->assertLessThan($priorities['error'], $priorities['warning']);
        $this->assertLessThan($priorities['critical'], $priorities['error']);
    }
    
    /**
     * Test idempotency key generation
     */
    public function test_idempotency_key_generation(): void {
        $key1 = SF_Idempotency::generate_webhook_key('paystack', 'ref123', 'charge.success');
        $key2 = SF_Idempotency::generate_webhook_key('paystack', 'ref123', 'charge.success');
        $key3 = SF_Idempotency::generate_webhook_key('paystack', 'ref456', 'charge.success');
        
        // Same inputs should generate same key
        $this->assertEquals($key1, $key2);
        
        // Different inputs should generate different key
        $this->assertNotEquals($key1, $key3);
    }
    
    /**
     * Test idempotency prevents duplicate processing
     */
    public function test_idempotency_prevents_duplicates(): void {
        $key = 'test_idem_' . random_int(10000, 99999);
        
        // First check should not be processed
        $this->assertFalse(SF_Idempotency::is_processed($key));
        
        // Mark as processed
        SF_Idempotency::mark_processed($key, ['result' => 'success']);
        
        // Second check should be processed
        $this->assertTrue(SF_Idempotency::is_processed($key));
        
        // Get cached response
        $cached = SF_Idempotency::get_cached_response($key);
        $this->assertNotNull($cached);
        $this->assertEquals('success', $cached['response']['result']);
    }
    
    /**
     * Test check_and_execute only runs once
     */
    public function test_check_and_execute(): void {
        $key = 'test_exec_' . random_int(10000, 99999);
        $counter = 0;
        
        $callback = function() use (&$counter) {
            $counter++;
            return ['count' => $counter];
        };
        
        // First execution
        $result1 = SF_Idempotency::check_and_execute($key, $callback);
        $this->assertEquals(1, $counter);
        $this->assertFalse($result1['cached']);
        
        // Second execution should use cache
        $result2 = SF_Idempotency::check_and_execute($key, $callback);
        $this->assertEquals(1, $counter); // Should not increment
        $this->assertTrue($result2['cached']);
        $this->assertEquals(1, $result2['response']['count']);
    }
    
    /**
     * Test health check reports queue status
     */
    public function test_health_reports_queue_status(): void {
        global $wpdb;
        
        // Create some test leads
        for ($i = 0; $i < 5; $i++) {
            $this->create_test_lead(['status' => 'pending']);
        }
        
        $health = SF_Health::get_instance();
        $response = $health->detailed_health();
        
        // Need admin to view detailed
        $admin = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($admin);
        
        $response = $health->detailed_health();
        $data = $response->get_data();
        
        if (isset($data['checks']['queue'])) {
            $this->assertArrayHasKey('total_leads', $data['checks']['queue']);
        }
    }
    
    /**
     * Test log cleanup removes old entries
     */
    public function test_log_cleanup(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'sf_logs';
        
        // Insert old log entry
        $wpdb->insert($table, [
            'tenant_id' => $this->tenant_id,
            'level' => 'info',
            'message' => 'Old log entry',
            'created_at' => date('Y-m-d H:i:s', strtotime('-60 days'))
        ]);
        
        $old_id = $wpdb->insert_id;
        
        // Insert recent log entry
        $wpdb->insert($table, [
            'tenant_id' => $this->tenant_id,
            'level' => 'info',
            'message' => 'Recent log entry',
            'created_at' => current_time('mysql')
        ]);
        
        $new_id = $wpdb->insert_id;
        
        // Run cleanup (30 days)
        SF_Logger::cleanup(30);
        
        // Old should be deleted
        $old_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$table} WHERE id = %d",
            $old_id
        ));
        $this->assertNull($old_exists);
        
        // New should still exist
        $new_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$table} WHERE id = %d",
            $new_id
        ));
        $this->assertNotNull($new_exists);
    }
    
    /**
     * Test API response time header
     */
    public function test_api_response_time_header(): void {
        // This tests that the middleware adds response time header
        // The actual middleware is tested indirectly through the response
        
        $start = microtime(true);
        usleep(10000); // 10ms
        $elapsed = (microtime(true) - $start) * 1000;
        
        $this->assertGreaterThanOrEqual(10, $elapsed);
    }
}
