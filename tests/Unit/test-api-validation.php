<?php
/**
 * Unit Tests for API Schema Validation
 * 
 * Tests REST API schema and validation
 * 
 * @package SystemForce_ERP
 */

class Test_API_Validation extends SF_Test_Case {
    
    /**
     * Test phone schema validation
     */
    public function test_phone_schema(): void {
        $schema = SF_API_Schema::phone(true);
        
        $this->assertTrue($schema['required']);
        $this->assertEquals('string', $schema['type']);
        $this->assertArrayHasKey('validate_callback', $schema);
        
        // Test validation
        $this->assertTrue(SF_API_Schema::validate_phone('08012345678'));
        $this->assertTrue(SF_API_Schema::validate_phone('+2348012345678'));
        $this->assertFalse(SF_API_Schema::validate_phone('123'));
        $this->assertFalse(SF_API_Schema::validate_phone(''));
    }
    
    /**
     * Test email schema validation
     */
    public function test_email_schema(): void {
        $schema = SF_API_Schema::email(false);
        
        $this->assertFalse($schema['required']);
        $this->assertEquals('string', $schema['type']);
    }
    
    /**
     * Test amount schema validation
     */
    public function test_amount_schema(): void {
        $schema = SF_API_Schema::amount(true, 100);
        
        $this->assertTrue($schema['required']);
        $this->assertEquals('number', $schema['type']);
        $this->assertEquals(100, $schema['minimum']);
    }
    
    /**
     * Test enum schema validation
     */
    public function test_enum_schema(): void {
        $allowed = ['pending', 'confirmed', 'delivered'];
        $schema = SF_API_Schema::enum($allowed, true, 'pending');
        
        $this->assertEquals($allowed, $schema['enum']);
        $this->assertEquals('pending', $schema['default']);
    }
    
    /**
     * Test date validation
     */
    public function test_date_validation(): void {
        $this->assertTrue(SF_API_Schema::validate_date('2024-01-15'));
        $this->assertTrue(SF_API_Schema::validate_date('2024-12-31'));
        $this->assertFalse(SF_API_Schema::validate_date('15-01-2024'));
        $this->assertFalse(SF_API_Schema::validate_date('not-a-date'));
        $this->assertTrue(SF_API_Schema::validate_date('')); // Empty is valid (optional)
    }
    
    /**
     * Test datetime validation
     */
    public function test_datetime_validation(): void {
        $this->assertTrue(SF_API_Schema::validate_datetime('2024-01-15 10:30:00'));
        $this->assertTrue(SF_API_Schema::validate_datetime('2024-01-15T10:30:00Z'));
        $this->assertFalse(SF_API_Schema::validate_datetime('not-a-datetime'));
    }
    
    /**
     * Test create order schema
     */
    public function test_create_order_schema(): void {
        $schema = SF_API_Schema::create_order();
        
        $this->assertArrayHasKey('customer_phone', $schema);
        $this->assertArrayHasKey('customer_name', $schema);
        $this->assertArrayHasKey('items', $schema);
        $this->assertArrayHasKey('payment_method', $schema);
        
        $this->assertTrue($schema['customer_phone']['required']);
        $this->assertTrue($schema['items']['required']);
    }
    
    /**
     * Test create lead schema
     */
    public function test_create_lead_schema(): void {
        $schema = SF_API_Schema::create_lead();
        
        $this->assertArrayHasKey('phone', $schema);
        $this->assertTrue($schema['phone']['required']);
        $this->assertFalse($schema['name']['required']);
    }
    
    /**
     * Test pagination schema
     */
    public function test_pagination_schema(): void {
        $schema = SF_API_Schema::pagination();
        
        $this->assertArrayHasKey('page', $schema);
        $this->assertArrayHasKey('per_page', $schema);
        $this->assertArrayHasKey('order', $schema);
        
        $this->assertEquals(1, $schema['page']['default']);
        $this->assertEquals(20, $schema['per_page']['default']);
        $this->assertEquals(100, $schema['per_page']['maximum']);
    }
    
    /**
     * Test order item schema
     */
    public function test_order_item_schema(): void {
        $schema = SF_API_Schema::order_item();
        
        $this->assertEquals('object', $schema['type']);
        $this->assertArrayHasKey('properties', $schema);
        $this->assertArrayHasKey('product_id', $schema['properties']);
        $this->assertArrayHasKey('quantity', $schema['properties']);
        $this->assertArrayHasKey('unit_price', $schema['properties']);
    }
    
    /**
     * Test GPS schema
     */
    public function test_gps_schema(): void {
        $schema = SF_API_Schema::gps();
        
        $this->assertArrayHasKey('latitude', $schema['properties']);
        $this->assertArrayHasKey('longitude', $schema['properties']);
        
        $lat_schema = $schema['properties']['latitude'];
        $this->assertEquals(-90, $lat_schema['minimum']);
        $this->assertEquals(90, $lat_schema['maximum']);
    }
    
    /**
     * Test middleware validates request
     */
    public function test_middleware_validation(): void {
        $schema = [
            'name' => ['required' => true, 'type' => 'string'],
            'age' => ['required' => true, 'type' => 'integer', 'minimum' => 18],
            'status' => ['type' => 'string', 'enum' => ['active', 'inactive']]
        ];
        
        // Create mock request
        $request = new WP_REST_Request('POST', '/test');
        $request->set_param('name', 'John');
        $request->set_param('age', 25);
        $request->set_param('status', 'active');
        
        $result = SF_API_Middleware::validate_request($request, $schema);
        $this->assertTrue($result);
        
        // Test invalid request
        $request2 = new WP_REST_Request('POST', '/test');
        $request2->set_param('name', ''); // Empty required
        $request2->set_param('age', 15); // Below minimum
        
        $result2 = SF_API_Middleware::validate_request($request2, $schema);
        $this->assertWPError($result2);
        
        $errors = $result2->get_error_data()['errors'];
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('age', $errors);
    }
    
    /**
     * Test middleware sanitizes request
     */
    public function test_middleware_sanitization(): void {
        $schema = [
            'name' => ['type' => 'string'],
            'amount' => ['type' => 'number'],
            'active' => ['type' => 'boolean', 'default' => false]
        ];
        
        $request = new WP_REST_Request('POST', '/test');
        $request->set_param('name', '<script>alert(1)</script>Test');
        $request->set_param('amount', '123.45');
        
        $sanitized = SF_API_Middleware::sanitize_request($request, $schema);
        
        $this->assertStringNotContainsString('<script>', $sanitized['name']);
        $this->assertEquals(123.45, $sanitized['amount']);
        $this->assertFalse($sanitized['active']); // Default applied
    }
    
    /**
     * Test URL schema with allowed hosts
     */
    public function test_url_schema(): void {
        $schema = SF_API_Schema::url(false, ['s3.amazonaws.com', 'cloudinary.com']);
        
        $validate = $schema['validate_callback'];
        
        $this->assertTrue($validate('https://s3.amazonaws.com/bucket/file.jpg'));
        $this->assertTrue($validate('https://cloudinary.com/image.png'));
        $this->assertFalse($validate('https://evil.com/file.jpg'));
        $this->assertTrue($validate('')); // Empty is valid for optional
    }
    
    /**
     * Test to_json_schema conversion
     */
    public function test_to_json_schema(): void {
        $schema = [
            'name' => ['required' => true, 'type' => 'string'],
            'age' => ['required' => false, 'type' => 'integer']
        ];
        
        $json_schema = SF_API_Schema::to_json_schema($schema);
        
        $this->assertArrayHasKey('$schema', $json_schema);
        $this->assertEquals('object', $json_schema['type']);
        $this->assertContains('name', $json_schema['required']);
        $this->assertNotContains('age', $json_schema['required']);
    }
}
