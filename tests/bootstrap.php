<?php
/**
 * PHPUnit Bootstrap for SystemForce ERP Tests
 * 
 * @package SystemForce_ERP
 */

// Composer autoloader
$_composer_autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (file_exists($_composer_autoload)) {
    require_once $_composer_autoload;
}

// WordPress test suite location
$_tests_dir = getenv('WP_TESTS_DIR');
if (!$_tests_dir) {
    $_tests_dir = rtrim(sys_get_temp_dir(), '/\\') . '/wordpress-tests-lib';
}

// Check if test suite exists
if (!file_exists($_tests_dir . '/includes/functions.php')) {
    echo "Could not find WordPress test suite at {$_tests_dir}\n";
    echo "Run: bash bin/install-wp-tests.sh wordpress_test root '' localhost latest\n";
    exit(1);
}

// Give access to tests_add_filter() function
require_once $_tests_dir . '/includes/functions.php';

/**
 * Manually load the plugin
 */
function _manually_load_plugin() {
    // Set up test tenant
    define('SF_TEST_MODE', true);
    define('SF_TEST_TENANT_ID', 1);
    
    require dirname(__DIR__) . '/systemforce-erp.php';
}
tests_add_filter('muplugins_loaded', '_manually_load_plugin');

// Start up the WordPress testing environment
require $_tests_dir . '/includes/bootstrap.php';

/**
 * Test case base class with helper methods
 */
abstract class SF_Test_Case extends WP_UnitTestCase {
    
    /** @var int Test tenant ID */
    protected int $tenant_id = 1;
    
    /**
     * Set up before each test
     */
    public function setUp(): void {
        parent::setUp();
        
        // Reset to test tenant
        $this->tenant_id = SF_TEST_TENANT_ID;
        
        // Clear any cached data
        wp_cache_flush();
    }
    
    /**
     * Create a test order
     */
    protected function create_test_order(array $data = []): int {
        global $wpdb;
        
        $defaults = [
            'tenant_id' => $this->tenant_id,
            'order_number' => 'TEST' . random_int(10000, 99999),
            'status' => 'pending',
            'total_amount' => 10000,
            'customer_name' => 'Test Customer',
            'customer_phone' => '08012345678',
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert(
            $wpdb->prefix . 'sf_orders',
            array_merge($defaults, $data)
        );
        
        return $wpdb->insert_id;
    }
    
    /**
     * Create a test commission
     */
    protected function create_test_commission(array $data = []): int {
        global $wpdb;
        
        $defaults = [
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->factory->user->create(),
            'commission_type' => 'telesales',
            'amount' => 200,
            'status' => 'pending',
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert(
            $wpdb->prefix . 'sf_commissions',
            array_merge($defaults, $data)
        );
        
        return $wpdb->insert_id;
    }
    
    /**
     * Create a test delivery agent
     */
    protected function create_test_da(array $data = []): int {
        global $wpdb;
        
        $user_id = $this->factory->user->create(['role' => 'sf_delivery_agent']);
        
        $defaults = [
            'tenant_id' => $this->tenant_id,
            'user_id' => $user_id,
            'agent_code' => 'DA' . random_int(1000, 9999),
            'full_name' => 'Test Agent',
            'phone' => '08012345678',
            'status' => 'active',
            'cash_balance' => 0,
            'cash_liability_limit' => 100000,
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert(
            $wpdb->prefix . 'sf_delivery_agents',
            array_merge($defaults, $data)
        );
        
        return $wpdb->insert_id;
    }
    
    /**
     * Create a test lead
     */
    protected function create_test_lead(array $data = []): int {
        global $wpdb;
        
        $defaults = [
            'tenant_id' => $this->tenant_id,
            'customer_phone' => '0801234' . random_int(1000, 9999),
            'customer_name' => 'Test Lead',
            'status' => 'pending',
            'priority_tier' => 5,
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert(
            $wpdb->prefix . 'sf_telesales_queue',
            array_merge($defaults, $data)
        );
        
        return $wpdb->insert_id;
    }
    
    /**
     * Assert WP_Error
     */
    protected function assertWPError($value, string $message = ''): void {
        $this->assertInstanceOf(WP_Error::class, $value, $message);
    }
    
    /**
     * Assert not WP_Error
     */
    protected function assertNotWPError($value, string $message = ''): void {
        $this->assertNotInstanceOf(WP_Error::class, $value, $message);
    }
}
