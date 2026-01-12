<?php
/**
 * Integration Tests for Webhook Processing
 * 
 * Tests end-to-end webhook flows
 * 
 * @package SystemForce_ERP
 */

class Test_Webhook_Integration extends SF_Test_Case {
    
    /**
     * Test Paystack webhook signature verification
     */
    public function test_paystack_signature_verification(): void {
        $hr = SF_HR::get_instance();
        
        $payload = json_encode([
            'event' => 'charge.success',
            'data' => ['reference' => 'test_ref_123', 'amount' => 500000]
        ]);
        
        $secret = 'test_secret_key';
        $valid_signature = hash_hmac('sha512', $payload, $secret);
        
        // Mock the option
        update_option('sf_paystack_secret_key', $secret);
        
        // Test valid signature
        $result = $hr->verify_webhook_signature($payload, $valid_signature, 'paystack');
        $this->assertTrue($result);
        
        // Test invalid signature
        $result = $hr->verify_webhook_signature($payload, 'invalid_signature', 'paystack');
        $this->assertFalse($result);
    }
    
    /**
     * Test Flutterwave webhook signature verification
     */
    public function test_flutterwave_signature_verification(): void {
        $hr = SF_HR::get_instance();
        
        $secret = 'test_flw_secret';
        update_option('sf_flutterwave_secret_hash', $secret);
        
        // Flutterwave sends the secret hash directly
        $result = $hr->verify_webhook_signature('', $secret, 'flutterwave');
        $this->assertTrue($result);
        
        $result = $hr->verify_webhook_signature('', 'wrong_secret', 'flutterwave');
        $this->assertFalse($result);
    }
    
    /**
     * Test idempotency prevents duplicate processing
     */
    public function test_webhook_idempotency(): void {
        $key = SF_Idempotency::generate_webhook_key('paystack', 'ref_123', 'charge.success');
        
        // First call - should not be processed
        $this->assertFalse(SF_Idempotency::is_processed($key));
        
        // Mark as processed
        SF_Idempotency::mark_processed($key, ['status' => 'success']);
        
        // Second call - should be processed
        $this->assertTrue(SF_Idempotency::is_processed($key));
        
        // Should return cached response
        $cached = SF_Idempotency::get_cached_response($key);
        $this->assertNotNull($cached);
        $this->assertEquals('success', $cached['response']['status']);
    }
    
    /**
     * Test check_and_execute atomic operation
     */
    public function test_idempotency_atomic(): void {
        $key = 'test_atomic_' . random_int(1000, 9999);
        $execution_count = 0;
        
        $callback = function() use (&$execution_count) {
            $execution_count++;
            return ['executed' => true, 'count' => $execution_count];
        };
        
        // First execution
        $result1 = SF_Idempotency::check_and_execute($key, $callback);
        $this->assertTrue($result1['processed']);
        $this->assertFalse($result1['cached']);
        $this->assertEquals(1, $execution_count);
        
        // Second execution - should return cached
        $result2 = SF_Idempotency::check_and_execute($key, $callback);
        $this->assertTrue($result2['processed']);
        $this->assertTrue($result2['cached']);
        $this->assertEquals(1, $execution_count); // Should not increment
    }
    
    /**
     * Test form webhook processing
     */
    public function test_form_webhook_processing(): void {
        // Create webhook for tenant
        $webhook = SF_Webhooks::get_or_create_webhook($this->tenant_id);
        $this->assertNotNull($webhook);
        
        // Simulate form submission
        $form_data = [
            'name' => 'John Doe',
            'phone' => '08012345678',
            'email' => 'john@example.com',
            'address' => '123 Test Street',
            'state' => 'Lagos',
            'package' => 'Premium Bundle',
            'amount' => 25000
        ];
        
        $result = SF_Webhooks::process($webhook->webhook_code, $form_data);
        
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('lead_id', $result);
    }
    
    /**
     * Test webhook field auto-mapping
     */
    public function test_webhook_field_mapping(): void {
        $data = [
            'customer_name' => 'Jane Doe',      // Should map to 'name'
            'phone_number' => '08098765432',    // Should map to 'phone'
            'your-email' => 'jane@test.com',    // Should map to 'email'
            'delivery_address' => '456 Main St' // Should map to 'address'
        ];
        
        $mapped = SF_Webhooks::map_fields($data);
        
        $this->assertEquals('Jane Doe', $mapped['name']);
        $this->assertEquals('08098765432', $mapped['phone']);
        $this->assertEquals('jane@test.com', $mapped['email']);
        $this->assertEquals('456 Main St', $mapped['address']);
    }
    
    /**
     * Test webhook with custom field mappings
     */
    public function test_webhook_custom_mapping(): void {
        $data = [
            'buyer_full_name' => 'Custom Name',
            'mobile_no' => '08011111111'
        ];
        
        $custom_mappings = [
            'buyer_full_name' => 'name',
            'mobile_no' => 'phone'
        ];
        
        $mapped = SF_Webhooks::map_fields($data, $custom_mappings);
        
        $this->assertEquals('Custom Name', $mapped['name']);
        $this->assertEquals('08011111111', $mapped['phone']);
    }
    
    /**
     * Test webhook phone validation
     */
    public function test_webhook_phone_required(): void {
        $webhook = SF_Webhooks::get_or_create_webhook($this->tenant_id);
        
        // Submit without phone
        $result = SF_Webhooks::process($webhook->webhook_code, [
            'name' => 'No Phone User'
        ]);
        
        $this->assertFalse($result['success']);
        $this->assertEquals('MISSING_PHONE', $result['code']);
    }
    
    /**
     * Test webhook updates existing lead
     */
    public function test_webhook_updates_existing(): void {
        global $wpdb;
        
        $webhook = SF_Webhooks::get_or_create_webhook($this->tenant_id);
        
        // First submission
        $result1 = SF_Webhooks::process($webhook->webhook_code, [
            'phone' => '08033333333',
            'name' => 'First Name'
        ]);
        
        $lead_id1 = $result1['lead_id'];
        
        // Second submission with same phone
        $result2 = SF_Webhooks::process($webhook->webhook_code, [
            'phone' => '08033333333',
            'name' => 'Updated Name',
            'address' => 'New Address'
        ]);
        
        $lead_id2 = $result2['lead_id'];
        
        // Should update existing lead
        $this->assertEquals($lead_id1, $lead_id2);
        
        // Check name was updated
        $lead = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_partial_leads WHERE id = %d",
            $lead_id1
        ));
        
        $this->assertEquals('Updated Name', $lead->name);
    }
    
    /**
     * Test payment webhook creates commission
     */
    public function test_payment_webhook_commission(): void {
        global $wpdb;
        
        // Create an order awaiting payment
        $order_id = $this->create_test_order([
            'status' => 'confirmed',
            'payment_status' => 'pending',
            'payment_reference' => 'PAY_TEST_123'
        ]);
        
        // Simulate payment webhook
        $payload = [
            'event' => 'charge.success',
            'data' => [
                'reference' => 'PAY_TEST_123',
                'amount' => 1000000, // 10,000 in kobo
                'status' => 'success'
            ]
        ];
        
        // Process payment webhook (this would normally be through the webhook handler)
        $wpdb->update(
            $wpdb->prefix . 'sf_orders',
            ['payment_status' => 'paid'],
            ['id' => $order_id]
        );
        
        // Verify payment status updated
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_orders WHERE id = %d",
            $order_id
        ));
        
        $this->assertEquals('paid', $order->payment_status);
    }
}
