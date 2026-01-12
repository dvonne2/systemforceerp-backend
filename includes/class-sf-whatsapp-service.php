<?php
/**
 * WhatsApp Business API Integration
 * 
 * Supports multiple providers:
 * - eBulkSMS (Nigerian gateway - temporary)
 * - Meta Cloud API (official WhatsApp Business API)
 * 
 * @package SystemForce_ERP
 * @since 5.4.1
 */

if (!defined('ABSPATH')) exit;

class SF_WhatsApp_Service {
    
    // Provider constants
    const PROVIDER_EBULKSMS = 'ebulksms';
    const PROVIDER_META = 'meta';
    
    // API URLs
    private array $api_urls = [
        'ebulksms' => 'https://api.ebulksms.com/whatsapp/sendmessage',
        'meta' => 'https://graph.facebook.com/v18.0/',
    ];
    
    private string $provider;
    private array $credentials = [];
    
    private static ?SF_WhatsApp_Service $instance = null;
    
    public static function get_instance(): SF_WhatsApp_Service {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->provider = get_option('sf_whatsapp_provider', self::PROVIDER_EBULKSMS);
        $this->load_credentials();
    }
    
    /**
     * Load credentials based on provider
     */
    private function load_credentials(): void {
        switch ($this->provider) {
            case self::PROVIDER_EBULKSMS:
                $this->credentials = [
                    'api_key' => get_option('sf_ebulksms_api_key', ''),
                    'username' => get_option('sf_ebulksms_username', ''),
                    'sender_id' => get_option('sf_ebulksms_sender_id', ''),
                ];
                break;
                
            case self::PROVIDER_META:
                $this->credentials = [
                    'access_token' => get_option('sf_whatsapp_access_token', ''),
                    'phone_number_id' => get_option('sf_whatsapp_phone_number_id', ''),
                    'app_secret' => get_option('sf_whatsapp_app_secret', ''),
                ];
                break;
        }
    }
    
    /**
     * Check if WhatsApp is configured
     */
    public function is_configured(): bool {
        switch ($this->provider) {
            case self::PROVIDER_EBULKSMS:
                return !empty($this->credentials['api_key']) && !empty($this->credentials['username']);
                
            case self::PROVIDER_META:
                return !empty($this->credentials['access_token']) && !empty($this->credentials['phone_number_id']);
                
            default:
                return false;
        }
    }
    
    /**
     * Get current provider
     */
    public function get_provider(): string {
        return $this->provider;
    }
    
    /**
     * Send WhatsApp text message
     *
     * @param string $to_phone Recipient phone number
     * @param string $message Message text
     * @return array Result with success status
     */
    public function send_message(string $to_phone, string $message): array {
        if (!$this->is_configured()) {
            return [
                'success' => false,
                'error' => __('WhatsApp API not configured', 'systemforce-erp')
            ];
        }
        
        $formatted_phone = $this->format_phone_number($to_phone);
        
        if (!$formatted_phone) {
            return [
                'success' => false,
                'error' => __('Invalid phone number format', 'systemforce-erp')
            ];
        }
        
        // Route to appropriate provider
        switch ($this->provider) {
            case self::PROVIDER_EBULKSMS:
                return $this->send_via_ebulksms($formatted_phone, $message);
                
            case self::PROVIDER_META:
                return $this->send_via_meta($formatted_phone, $message);
                
            default:
                return ['success' => false, 'error' => 'Unknown provider'];
        }
    }
    
    /**
     * Send message via eBulkSMS
     */
    private function send_via_ebulksms(string $phone, string $message): array {
        $endpoint = $this->api_urls['ebulksms'];
        
        // eBulkSMS WhatsApp API payload
        $payload = [
            'username' => $this->credentials['username'],
            'apikey' => $this->credentials['api_key'],
            'sender' => $this->credentials['sender_id'] ?: 'SystemForce',
            'recipient' => $phone,
            'message' => $message,
            'messagetype' => 'text',
        ];
        
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);
        
        if (is_wp_error($response)) {
            SF_Logger::error('eBulkSMS WhatsApp failed', [
                'phone' => substr($phone, 0, 6) . '****',
                'error' => $response->get_error_message()
            ]);
            
            return [
                'success' => false,
                'error' => $response->get_error_message(),
                'provider' => 'ebulksms'
            ];
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        // eBulkSMS success responses
        // Response format: {"status": "success", "message_id": "xxx"} or similar
        $success = (
            $status_code >= 200 && $status_code < 300 &&
            (
                (isset($body['status']) && strtolower($body['status']) === 'success') ||
                (isset($body['response']) && strtolower($body['response']) === 'ok') ||
                (isset($body['message_id']))
            )
        );
        
        if ($success) {
            SF_Logger::info('eBulkSMS WhatsApp sent', [
                'phone' => substr($phone, 0, 6) . '****',
                'message_id' => $body['message_id'] ?? $body['msgid'] ?? 'sent'
            ]);
            
            return [
                'success' => true,
                'message_id' => $body['message_id'] ?? $body['msgid'] ?? null,
                'provider' => 'ebulksms',
                'response' => $body
            ];
        }
        
        SF_Logger::warning('eBulkSMS WhatsApp error', [
            'status' => $status_code,
            'response' => $body
        ]);
        
        return [
            'success' => false,
            'error' => $body['error'] ?? $body['message'] ?? __('eBulkSMS API error', 'systemforce-erp'),
            'provider' => 'ebulksms',
            'response' => $body
        ];
    }
    
    /**
     * Send message via Meta Cloud API
     */
    private function send_via_meta(string $phone, string $message): array {
        $endpoint = $this->api_urls['meta'] . $this->credentials['phone_number_id'] . '/messages';
        
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $message
            ]
        ];
        
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->credentials['access_token'],
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);
        
        if (is_wp_error($response)) {
            SF_Logger::error('Meta WhatsApp failed', [
                'phone' => substr($phone, 0, 6) . '****',
                'error' => $response->get_error_message()
            ]);
            
            return [
                'success' => false,
                'error' => $response->get_error_message(),
                'provider' => 'meta'
            ];
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($status_code >= 200 && $status_code < 300 && isset($body['messages'])) {
            SF_Logger::info('Meta WhatsApp sent', [
                'phone' => substr($phone, 0, 6) . '****',
                'message_id' => $body['messages'][0]['id'] ?? 'unknown'
            ]);
            
            return [
                'success' => true,
                'message_id' => $body['messages'][0]['id'] ?? null,
                'provider' => 'meta',
                'response' => $body
            ];
        }
        
        SF_Logger::warning('Meta WhatsApp error', [
            'status' => $status_code,
            'error' => $body['error']['message'] ?? 'Unknown error'
        ]);
        
        return [
            'success' => false,
            'error' => $body['error']['message'] ?? __('Meta API error', 'systemforce-erp'),
            'error_code' => $body['error']['code'] ?? null,
            'provider' => 'meta'
        ];
    }
    
    /**
     * Send WhatsApp template message (Meta only - falls back to text for eBulkSMS)
     */
    public function send_template_message(
        string $to_phone, 
        string $template_name, 
        array $parameters = [],
        string $language = 'en'
    ): array {
        // eBulkSMS doesn't support templates, send as text
        if ($this->provider === self::PROVIDER_EBULKSMS) {
            // Build message from parameters
            $message = implode("\n", array_filter($parameters));
            return $this->send_message($to_phone, $message ?: $template_name);
        }
        
        // Meta template message
        if (!$this->is_configured()) {
            return ['success' => false, 'error' => 'WhatsApp API not configured'];
        }
        
        $formatted_phone = $this->format_phone_number($to_phone);
        
        if (!$formatted_phone) {
            return ['success' => false, 'error' => 'Invalid phone number'];
        }
        
        $endpoint = $this->api_urls['meta'] . $this->credentials['phone_number_id'] . '/messages';
        
        $components = [];
        if (!empty($parameters)) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(function($param) {
                    return ['type' => 'text', 'text' => (string) $param];
                }, $parameters)
            ];
        }
        
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $formatted_phone,
            'type' => 'template',
            'template' => [
                'name' => $template_name,
                'language' => ['code' => $language],
                'components' => $components
            ]
        ];
        
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->credentials['access_token'],
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);
        
        if (is_wp_error($response)) {
            return ['success' => false, 'error' => $response->get_error_message()];
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        return [
            'success' => isset($body['messages']),
            'message_id' => $body['messages'][0]['id'] ?? null,
            'error' => $body['error']['message'] ?? null,
            'provider' => 'meta'
        ];
    }
    
    /**
     * Send media message (image, document)
     * eBulkSMS: Uses media URL in message
     * Meta: Proper media attachment
     */
    public function send_media_message(
        string $to_phone, 
        string $media_url, 
        string $media_type = 'image',
        ?string $caption = null
    ): array {
        // eBulkSMS: Send as text with URL
        if ($this->provider === self::PROVIDER_EBULKSMS) {
            $message = $caption ? "{$caption}\n{$media_url}" : $media_url;
            return $this->send_message($to_phone, $message);
        }
        
        // Meta: Proper media message
        if (!$this->is_configured()) {
            return ['success' => false, 'error' => 'WhatsApp API not configured'];
        }
        
        $formatted_phone = $this->format_phone_number($to_phone);
        $endpoint = $this->api_urls['meta'] . $this->credentials['phone_number_id'] . '/messages';
        
        $media_object = ['link' => $media_url];
        if ($caption && in_array($media_type, ['image', 'video', 'document'])) {
            $media_object['caption'] = $caption;
        }
        
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $formatted_phone,
            'type' => $media_type,
            $media_type => $media_object
        ];
        
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->credentials['access_token'],
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);
        
        if (is_wp_error($response)) {
            return ['success' => false, 'error' => $response->get_error_message()];
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        return [
            'success' => isset($body['messages']),
            'message_id' => $body['messages'][0]['id'] ?? null,
            'provider' => 'meta'
        ];
    }
    
    /**
     * Send order notification to customer
     */
    public function send_order_notification(string $phone, string $order_number, string $status, array $extra = []): array {
        $messages = [
            'confirmed' => "✅ Order #{$order_number} Confirmed!\n\nYour order has been confirmed and will be prepared for delivery.\n\nThank you for shopping with us! 🛍️",
            'out_for_delivery' => "🚚 Order #{$order_number} Out for Delivery!\n\nYour order is on its way. Our delivery agent will contact you shortly.\n\nPrepare your payment: ₦" . number_format($extra['amount'] ?? 0),
            'delivered' => "✅ Order #{$order_number} Delivered!\n\nThank you for your purchase! We hope you enjoy your order.\n\n⭐ Please rate your experience!",
            'rescheduled' => "📅 Order #{$order_number} Rescheduled\n\nYour delivery has been rescheduled to: " . ($extra['date'] ?? 'TBD') . "\n\nWe apologize for any inconvenience.",
            'cancelled' => "❌ Order #{$order_number} Cancelled\n\nYour order has been cancelled as requested.\n\nContact us if you have any questions.",
        ];
        
        $message = $messages[$status] ?? "Order #{$order_number} status: {$status}";
        
        return $this->send_message($phone, $message);
    }
    
    /**
     * Format Nigerian phone number for WhatsApp
     *
     * @param string $phone Raw phone number
     * @return string|false Formatted number or false if invalid
     */
    public function format_phone_number(string $phone) {
        // Remove spaces, dashes, parentheses, plus sign
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        if (empty($phone)) {
            return false;
        }
        
        // If starts with 0, replace with 234 (Nigeria)
        if (substr($phone, 0, 1) === '0') {
            $phone = '234' . substr($phone, 1);
        }
        
        // If starts with 234234 (double prefix), fix it
        if (substr($phone, 0, 6) === '234234') {
            $phone = substr($phone, 3);
        }
        
        // If doesn't start with country code, add 234
        if (substr($phone, 0, 3) !== '234') {
            // Check if it's a valid Nigerian number (10-11 digits without country code)
            if (strlen($phone) >= 10 && strlen($phone) <= 11) {
                $phone = '234' . $phone;
            }
        }
        
        // Validate length (234 + 10 digits = 13)
        if (strlen($phone) < 13 || strlen($phone) > 14) {
            return false;
        }
        
        return $phone;
    }
    
    /**
     * Test connection to WhatsApp provider
     */
    public function test_connection(): array {
        if (!$this->is_configured()) {
            return [
                'success' => false,
                'error' => 'API credentials not configured',
                'provider' => $this->provider
            ];
        }
        
        switch ($this->provider) {
            case self::PROVIDER_EBULKSMS:
                // eBulkSMS balance check endpoint
                $response = wp_remote_get('https://api.ebulksms.com/balance?username=' . 
                    urlencode($this->credentials['username']) . 
                    '&apikey=' . urlencode($this->credentials['api_key']), [
                    'timeout' => 15
                ]);
                
                if (is_wp_error($response)) {
                    return ['success' => false, 'error' => $response->get_error_message(), 'provider' => 'ebulksms'];
                }
                
                $body = json_decode(wp_remote_retrieve_body($response), true);
                
                return [
                    'success' => wp_remote_retrieve_response_code($response) === 200,
                    'provider' => 'ebulksms',
                    'balance' => $body['balance'] ?? $body['sms_balance'] ?? null,
                    'response' => $body
                ];
                
            case self::PROVIDER_META:
                // Meta phone number info
                $endpoint = $this->api_urls['meta'] . $this->credentials['phone_number_id'];
                
                $response = wp_remote_get($endpoint, [
                    'headers' => ['Authorization' => 'Bearer ' . $this->credentials['access_token']],
                    'timeout' => 15
                ]);
                
                if (is_wp_error($response)) {
                    return ['success' => false, 'error' => $response->get_error_message(), 'provider' => 'meta'];
                }
                
                $body = json_decode(wp_remote_retrieve_body($response), true);
                
                return [
                    'success' => isset($body['id']),
                    'provider' => 'meta',
                    'phone_number' => $body['display_phone_number'] ?? null,
                    'quality_rating' => $body['quality_rating'] ?? null,
                    'response' => $body
                ];
                
            default:
                return ['success' => false, 'error' => 'Unknown provider'];
        }
    }
    
    /**
     * Get available providers
     */
    public static function get_providers(): array {
        return [
            self::PROVIDER_EBULKSMS => [
                'name' => 'eBulkSMS',
                'description' => 'Nigerian WhatsApp gateway (recommended for quick setup)',
                'fields' => ['username', 'api_key', 'sender_id']
            ],
            self::PROVIDER_META => [
                'name' => 'Meta Cloud API',
                'description' => 'Official WhatsApp Business API (requires Meta Business verification)',
                'fields' => ['access_token', 'phone_number_id', 'app_secret']
            ]
        ];
    }
    
    /**
     * Verify webhook signature from Meta
     */
    public function verify_webhook_signature(string $payload, string $signature): bool {
        if ($this->provider !== self::PROVIDER_META) {
            return true; // eBulkSMS uses different verification
        }
        
        $app_secret = $this->credentials['app_secret'] ?? '';
        
        if (empty($app_secret)) {
            return false;
        }
        
        $expected_signature = 'sha256=' . hash_hmac('sha256', $payload, $app_secret);
        
        return hash_equals($expected_signature, $signature);
    }
}
