<?php
/**
 * SystemForce ERP JWT Handler
 * 
 * Implements access/refresh token architecture for SPA authentication
 * - Access tokens: 15 minutes, stored in memory/localStorage
 * - Refresh tokens: 7-30 days, HttpOnly secure cookie
 * 
 * @package SystemForce_ERP
 * @since 4.0.0
 */

if (!defined('ABSPATH')) exit;

class SF_JWT {
    
    /** @var int Access token expiration in seconds (15 minutes) */
    const ACCESS_TOKEN_EXPIRY = 900;
    
    /** @var int Refresh token expiration in seconds (7 days) */
    const REFRESH_TOKEN_EXPIRY = 604800;
    
    /** @var int Extended refresh token expiration for "remember me" (30 days) */
    const REFRESH_TOKEN_EXPIRY_EXTENDED = 2592000;
    
    /** @var string JWT algorithm */
    const ALGORITHM = 'HS256';
    
    /**
     * Get JWT secret key
     */
    private static function get_secret(): string {
        return defined('SF_JWT_SECRET') ? SF_JWT_SECRET : wp_salt('auth');
    }
    
    /**
     * Create an access token
     * 
     * @param int $user_id WordPress user ID
     * @param int $tenant_id Tenant ID
     * @param array $extra Additional payload data
     * @return string JWT token
     */
    public static function create_access_token(int $user_id, int $tenant_id, array $extra = []): string {
        $user = get_user_by('ID', $user_id);
        $roles = $user ? array_values(array_filter($user->roles, fn($r) => strpos($r, 'sf_') === 0 || $r === 'administrator')) : [];
        $permissions = SF_Permissions::get_user_permissions($user_id, $tenant_id);
        
        $session_id = $extra['session_id'] ?? 'sess_' . bin2hex(random_bytes(16));
        
        $payload = [
            'iss' => 'systemforce-erp',
            'iat' => time(),
            'exp' => time() + self::ACCESS_TOKEN_EXPIRY,
            'nbf' => time(),
            'jti' => 'tok_' . bin2hex(random_bytes(12)),
            'sub' => (string) $user_id,
            'user_id' => $user_id,
            'tenant_id' => $tenant_id,
            'roles' => $roles,
            'permissions' => $permissions,
            'session_id' => $session_id,
        ];
        
        return self::encode($payload);
    }
    
    /**
     * Create a refresh token
     * 
     * @param int $user_id WordPress user ID
     * @param string $session_id Session identifier
     * @param string $token_family Token family for rotation tracking
     * @param bool $remember_me Whether to use extended expiration
     * @return string JWT refresh token
     */
    public static function create_refresh_token(int $user_id, string $session_id, string $token_family, bool $remember_me = false): string {
        $expiry = $remember_me ? self::REFRESH_TOKEN_EXPIRY_EXTENDED : self::REFRESH_TOKEN_EXPIRY;
        
        $payload = [
            'iss' => 'systemforce-erp',
            'iat' => time(),
            'exp' => time() + $expiry,
            'jti' => 'rtok_' . bin2hex(random_bytes(12)),
            'sub' => (string) $user_id,
            'user_id' => $user_id,
            'session_id' => $session_id,
            'token_family' => $token_family,
            'type' => 'refresh',
        ];
        
        return self::encode($payload);
    }
    
    /**
     * Validate and decode a token
     * 
     * @param string $token JWT token
     * @return array|WP_Error Decoded payload or error
     */
    public static function validate(string $token) {
        $parts = explode('.', $token);
        
        if (count($parts) !== 3) {
            return new WP_Error('invalid_token', 'Malformed token', ['status' => 401]);
        }
        
        [$header_b64, $payload_b64, $signature_b64] = $parts;
        
        // Verify signature
        $signing_input = "{$header_b64}.{$payload_b64}";
        $expected_signature = self::base64url_encode(hash_hmac('sha256', $signing_input, self::get_secret(), true));
        
        if (!hash_equals($expected_signature, $signature_b64)) {
            return new WP_Error('invalid_signature', 'Token signature verification failed', ['status' => 401]);
        }
        
        // Decode payload
        $payload = json_decode(self::base64url_decode($payload_b64), true);
        
        if (!$payload) {
            return new WP_Error('invalid_payload', 'Token payload is invalid', ['status' => 401]);
        }
        
        // Check expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return new WP_Error('token_expired', 'Token has expired', ['status' => 401]);
        }
        
        // Check not before
        if (isset($payload['nbf']) && $payload['nbf'] > time()) {
            return new WP_Error('token_not_valid', 'Token is not yet valid', ['status' => 401]);
        }
        
        // Check issuer
        if (!isset($payload['iss']) || $payload['iss'] !== 'systemforce-erp') {
            return new WP_Error('invalid_issuer', 'Token issuer is invalid', ['status' => 401]);
        }
        
        return $payload;
    }
    
    /**
     * Extract token from Authorization header
     * 
     * @param WP_REST_Request $request
     * @return string|null Token or null
     */
    public static function extract_from_header(WP_REST_Request $request): ?string {
        $auth = $request->get_header('Authorization');
        
        if (!$auth || strpos($auth, 'Bearer ') !== 0) {
            return null;
        }
        
        return substr($auth, 7);
    }
    
    /**
     * Encode JWT token
     */
    private static function encode(array $payload): string {
        $header = json_encode(['typ' => 'JWT', 'alg' => self::ALGORITHM]);
        $payload_json = json_encode($payload);
        
        $b64_header = self::base64url_encode($header);
        $b64_payload = self::base64url_encode($payload_json);
        
        $signature = hash_hmac('sha256', "{$b64_header}.{$b64_payload}", self::get_secret(), true);
        $b64_signature = self::base64url_encode($signature);
        
        return "{$b64_header}.{$b64_payload}.{$b64_signature}";
    }
    
    /**
     * Base64 URL encode
     */
    private static function base64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    /**
     * Base64 URL decode
     */
    private static function base64url_decode(string $data): string {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }
    
    /**
     * Get expiration time for access tokens
     */
    public static function get_access_token_expiry(): int {
        return self::ACCESS_TOKEN_EXPIRY;
    }
    
    /**
     * Get expiration time for refresh tokens
     */
    public static function get_refresh_token_expiry(bool $remember_me = false): int {
        return $remember_me ? self::REFRESH_TOKEN_EXPIRY_EXTENDED : self::REFRESH_TOKEN_EXPIRY;
    }
}
