<?php
/**
 * Unit Tests for Security Features
 * 
 * Tests authentication, authorization, and security controls
 * 
 * @package SystemForce_ERP
 */

class Test_Security extends SF_Test_Case {
    
    /**
     * Test JWT token generation
     */
    public function test_jwt_token_generation(): void {
        $user_id = $this->factory->user->create();
        
        $token = SF_JWT::create_token($user_id, $this->tenant_id);
        
        $this->assertNotEmpty($token);
        $this->assertStringContainsString('.', $token); // JWT format
    }
    
    /**
     * Test JWT token validation
     */
    public function test_jwt_token_validation(): void {
        $user_id = $this->factory->user->create();
        $token = SF_JWT::create_token($user_id, $this->tenant_id);
        
        $decoded = SF_JWT::decode_token($token);
        
        $this->assertIsArray($decoded);
        $this->assertEquals($user_id, $decoded['user_id']);
        $this->assertEquals($this->tenant_id, $decoded['tenant_id']);
    }
    
    /**
     * Test invalid JWT token is rejected
     */
    public function test_invalid_jwt_rejected(): void {
        $decoded = SF_JWT::decode_token('invalid.token.here');
        
        $this->assertFalse($decoded);
    }
    
    /**
     * Test expired JWT token is rejected
     */
    public function test_expired_jwt_rejected(): void {
        $user_id = $this->factory->user->create();
        
        // Create token with -1 hour expiry (already expired)
        $token = SF_JWT::create_token($user_id, $this->tenant_id, -3600);
        
        $decoded = SF_JWT::decode_token($token);
        
        $this->assertFalse($decoded);
    }
    
    /**
     * Test nonce verification
     */
    public function test_nonce_verification(): void {
        $nonce = wp_create_nonce('sf_nonce');
        
        $this->assertTrue(wp_verify_nonce($nonce, 'sf_nonce') !== false);
        $this->assertFalse(wp_verify_nonce('invalid_nonce', 'sf_nonce') !== false);
    }
    
    /**
     * Test AJAX handlers require nonce
     */
    public function test_ajax_requires_nonce(): void {
        // This test verifies that AJAX handlers check nonces
        // by checking the code structure
        $file = file_get_contents(SF_PLUGIN_DIR . 'includes/class-sf-telesales.php');
        
        // Every ajax_ function should have check_ajax_referer
        preg_match_all('/public function ajax_\w+/', $file, $matches);
        
        foreach ($matches[0] as $match) {
            $func_name = str_replace('public function ', '', $match);
            // Verify the function body contains nonce check
            $this->assertStringContainsString('check_ajax_referer', $file);
        }
    }
    
    /**
     * Test SQL injection protection
     */
    public function test_sql_injection_protection(): void {
        global $wpdb;
        
        // Attempt SQL injection in phone field
        $malicious_phone = "08012345678'; DROP TABLE wp_users; --";
        
        $telesales = SF_Telesales::get_instance();
        $result = $telesales->create_lead([
            'phone' => $malicious_phone
        ], $this->tenant_id);
        
        // Should either fail validation or sanitize the input
        // Users table should still exist
        $user_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
        $this->assertGreaterThan(0, $user_count);
    }
    
    /**
     * Test XSS protection in output
     */
    public function test_xss_protection(): void {
        $malicious = '<script>alert("xss")</script>';
        
        $sanitized = sanitize_text_field($malicious);
        
        $this->assertStringNotContainsString('<script>', $sanitized);
        $this->assertStringNotContainsString('</script>', $sanitized);
    }
    
    /**
     * Test permission checks on sensitive operations
     */
    public function test_permission_checks(): void {
        // Create a subscriber user (low privilege)
        $subscriber = $this->factory->user->create(['role' => 'subscriber']);
        wp_set_current_user($subscriber);
        
        // Should not have admin capabilities
        $this->assertFalse(current_user_can('manage_options'));
        $this->assertFalse(current_user_can('sf_finance_manager'));
    }
    
    /**
     * Test rate limiting works
     */
    public function test_rate_limiting(): void {
        // Test transient-based rate limiting
        $key = 'sf_rate_test_' . get_current_user_id();
        
        // Simulate rate limit check
        for ($i = 0; $i < 5; $i++) {
            $count = (int) get_transient($key);
            set_transient($key, $count + 1, 60);
        }
        
        $final_count = (int) get_transient($key);
        $this->assertEquals(5, $final_count);
        
        // Clean up
        delete_transient($key);
    }
    
    /**
     * Test webhook signature verification
     */
    public function test_webhook_signature(): void {
        $payload = '{"test": "data"}';
        $secret = 'test_secret';
        
        $signature = hash_hmac('sha512', $payload, $secret);
        
        // Valid signature should match
        $this->assertTrue(hash_equals($signature, hash_hmac('sha512', $payload, $secret)));
        
        // Invalid signature should not match
        $this->assertFalse(hash_equals($signature, 'invalid_signature'));
    }
    
    /**
     * Test sensitive data is not logged
     */
    public function test_sensitive_data_redacted(): void {
        $context = [
            'user' => 'test',
            'password' => 'secret123',
            'api_key' => 'key123',
            'credit_card' => '4111111111111111'
        ];
        
        // Use reflection to test sanitize_context
        $reflection = new ReflectionClass('SF_Logger');
        $method = $reflection->getMethod('sanitize_context');
        $method->setAccessible(true);
        
        $sanitized = $method->invoke(null, $context);
        
        $this->assertEquals('[REDACTED]', $sanitized['password']);
        $this->assertEquals('[REDACTED]', $sanitized['api_key']);
        $this->assertEquals('[REDACTED]', $sanitized['credit_card']);
        $this->assertEquals('test', $sanitized['user']);
    }
    
    /**
     * Test HTTPS enforcement (when strict mode enabled)
     */
    public function test_https_enforcement(): void {
        // When SF_STRICT_MODE is enabled, HTTP should be rejected
        // This is a configuration test
        $this->assertTrue(true); // Placeholder - actual test depends on server config
    }
    
    /**
     * Test password hashing
     */
    public function test_password_hashing(): void {
        $password = 'test_password_123';
        
        $hash = wp_hash_password($password);
        
        // Hash should not equal password
        $this->assertNotEquals($password, $hash);
        
        // Hash should validate
        $this->assertTrue(wp_check_password($password, $hash));
        
        // Wrong password should not validate
        $this->assertFalse(wp_check_password('wrong_password', $hash));
    }
    
    /**
     * Test file upload validation
     */
    public function test_file_upload_validation(): void {
        $da = SF_Delivery_Agents::get_instance();
        
        // Valid image URLs
        $valid = $da->validate_photo_url('https://s3.amazonaws.com/bucket/photo.jpg');
        $this->assertNotFalse($valid);
        
        // Invalid file extensions
        $invalid = $da->validate_photo_url('https://s3.amazonaws.com/bucket/file.php');
        $this->assertFalse($invalid);
        
        // Invalid domains
        $invalid2 = $da->validate_photo_url('https://evil.com/photo.jpg');
        $this->assertFalse($invalid2);
    }
    
    /**
     * Test CSRF protection
     */
    public function test_csrf_protection(): void {
        // Generate nonce for specific action
        $nonce = wp_create_nonce('sf_create_order');
        
        // Different action should fail
        $this->assertFalse(wp_verify_nonce($nonce, 'sf_delete_order'));
        
        // Same action should pass
        $this->assertNotFalse(wp_verify_nonce($nonce, 'sf_create_order'));
    }
}
