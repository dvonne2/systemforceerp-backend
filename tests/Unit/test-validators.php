<?php
/**
 * Unit Tests for Input Validators
 * 
 * Tests the SF_Validator class
 * 
 * @package SystemForce_ERP
 */

class Test_Validators extends SF_Test_Case {
    
    /**
     * Test required field validation
     */
    public function test_required_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(['name' => 'John'], ['name' => 'required']);
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(['name' => ''], ['name' => 'required']);
        $this->assertFalse($invalid);
        
        $invalid2 = $validator->validate([], ['name' => 'required']);
        $this->assertFalse($invalid2);
    }
    
    /**
     * Test email validation
     */
    public function test_email_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(['email' => 'test@example.com'], ['email' => 'email']);
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(['email' => 'not-an-email'], ['email' => 'email']);
        $this->assertFalse($invalid);
    }
    
    /**
     * Test numeric validation
     */
    public function test_numeric_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(['amount' => 100], ['amount' => 'numeric']);
        $this->assertTrue($valid);
        
        $valid2 = $validator->validate(['amount' => '100.50'], ['amount' => 'numeric']);
        $this->assertTrue($valid2);
        
        $invalid = $validator->validate(['amount' => 'abc'], ['amount' => 'numeric']);
        $this->assertFalse($invalid);
    }
    
    /**
     * Test min/max validation
     */
    public function test_min_max_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(['age' => 25], ['age' => 'min:18|max:100']);
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(['age' => 15], ['age' => 'min:18']);
        $this->assertFalse($invalid);
        
        $invalid2 = $validator->validate(['age' => 150], ['age' => 'max:100']);
        $this->assertFalse($invalid2);
    }
    
    /**
     * Test string length validation
     */
    public function test_string_length_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(
            ['code' => 'ABC123'],
            ['code' => 'min_length:3|max_length:10']
        );
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(
            ['code' => 'AB'],
            ['code' => 'min_length:3']
        );
        $this->assertFalse($invalid);
    }
    
    /**
     * Test phone number validation
     */
    public function test_phone_validation(): void {
        $validator = new SF_Validator();
        
        $valid_phones = [
            '08012345678',
            '+2348012345678',
            '2348012345678'
        ];
        
        foreach ($valid_phones as $phone) {
            $valid = $validator->validate(['phone' => $phone], ['phone' => 'phone']);
            $this->assertTrue($valid, "Phone {$phone} should be valid");
        }
        
        $invalid_phones = [
            '123456',
            'abcdefghijk',
            ''
        ];
        
        foreach ($invalid_phones as $phone) {
            $invalid = $validator->validate(['phone' => $phone], ['phone' => 'phone']);
            $this->assertFalse($invalid, "Phone {$phone} should be invalid");
        }
    }
    
    /**
     * Test date validation
     */
    public function test_date_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(['date' => '2024-01-15'], ['date' => 'date']);
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(['date' => '15-01-2024'], ['date' => 'date:Y-m-d']);
        $this->assertFalse($invalid);
    }
    
    /**
     * Test enum/in validation
     */
    public function test_enum_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(
            ['status' => 'pending'],
            ['status' => 'in:pending,confirmed,delivered']
        );
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(
            ['status' => 'unknown'],
            ['status' => 'in:pending,confirmed,delivered']
        );
        $this->assertFalse($invalid);
    }
    
    /**
     * Test array validation
     */
    public function test_array_validation(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(
            ['items' => [1, 2, 3]],
            ['items' => 'array']
        );
        $this->assertTrue($valid);
        
        $invalid = $validator->validate(
            ['items' => 'not-array'],
            ['items' => 'array']
        );
        $this->assertFalse($invalid);
    }
    
    /**
     * Test multiple rules
     */
    public function test_multiple_rules(): void {
        $validator = new SF_Validator();
        
        $valid = $validator->validate(
            [
                'email' => 'test@example.com',
                'amount' => 500,
                'status' => 'pending'
            ],
            [
                'email' => 'required|email',
                'amount' => 'required|numeric|min:100',
                'status' => 'required|in:pending,confirmed'
            ]
        );
        $this->assertTrue($valid);
    }
    
    /**
     * Test error messages
     */
    public function test_error_messages(): void {
        $validator = new SF_Validator();
        
        $validator->validate(
            ['email' => 'invalid', 'age' => 15],
            ['email' => 'email', 'age' => 'min:18', 'name' => 'required']
        );
        
        $errors = $validator->get_errors();
        
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('age', $errors);
        $this->assertArrayHasKey('name', $errors);
    }
    
    /**
     * Test safe JSON decode
     */
    public function test_safe_json_decode(): void {
        // Valid JSON
        $result = SF_Validator::safe_json_decode('{"name":"test"}', []);
        $this->assertEquals(['name' => 'test'], $result);
        
        // Invalid JSON returns default
        $result = SF_Validator::safe_json_decode('invalid json', ['default' => true]);
        $this->assertEquals(['default' => true], $result);
        
        // Empty string returns default
        $result = SF_Validator::safe_json_decode('', []);
        $this->assertEquals([], $result);
        
        // Null returns default
        $result = SF_Validator::safe_json_decode(null, ['empty' => true]);
        $this->assertEquals(['empty' => true], $result);
    }
    
    /**
     * Test is_valid_json
     */
    public function test_is_valid_json(): void {
        $this->assertTrue(SF_Validator::is_valid_json('{"key":"value"}'));
        $this->assertTrue(SF_Validator::is_valid_json('[1,2,3]'));
        $this->assertTrue(SF_Validator::is_valid_json('"string"'));
        
        $this->assertFalse(SF_Validator::is_valid_json('not json'));
        $this->assertFalse(SF_Validator::is_valid_json(''));
        $this->assertFalse(SF_Validator::is_valid_json(null));
    }
    
    /**
     * Test sanitize string
     */
    public function test_sanitize_string(): void {
        $result = SF_Validator::sanitize_string('<script>alert(1)</script>Test');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('Test', $result);
    }
    
    /**
     * Test sanitize int
     */
    public function test_sanitize_int(): void {
        $this->assertEquals(123, SF_Validator::sanitize_int('123'));
        $this->assertEquals(0, SF_Validator::sanitize_int('abc'));
        $this->assertEquals(-5, SF_Validator::sanitize_int(-5.9));
    }
    
    /**
     * Test sanitize float
     */
    public function test_sanitize_float(): void {
        $this->assertEquals(123.45, SF_Validator::sanitize_float('123.45'));
        $this->assertEquals(0.0, SF_Validator::sanitize_float('abc'));
    }
    
    /**
     * Test sanitize array
     */
    public function test_sanitize_array(): void {
        $input = ['<b>test</b>', '123', 'clean'];
        $result = SF_Validator::sanitize_array($input);
        
        $this->assertStringNotContainsString('<b>', $result[0]);
        $this->assertEquals('123', $result[1]);
        $this->assertEquals('clean', $result[2]);
    }
    
    /**
     * Test phone normalization
     */
    public function test_phone_normalization(): void {
        $this->assertEquals('+2348012345678', SF_Validator::normalize_phone('08012345678'));
        $this->assertEquals('+2348012345678', SF_Validator::normalize_phone('+2348012345678'));
        $this->assertEquals('+2348012345678', SF_Validator::normalize_phone('2348012345678'));
    }
}
