<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_API {
    public static function key() {
        $stored = get_option( 'scanely_qr_api_key', '' );
        if ( strpos( $stored, 'enc:' ) !== 0 ) { return $stored; } // Legacy keys migrate on reconnection.
        $raw = base64_decode( substr( $stored, 4 ), true );
        if ( ! $raw || strlen( $raw ) < 29 || ! function_exists( 'openssl_decrypt' ) ) { return ''; }
        return openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) ) ?: '';
    }
    public static function store_key( $key ) {
        if ( ! function_exists( 'openssl_encrypt' ) ) { throw new RuntimeException( 'OpenSSL is required to store a Scanely connection.' ); }
        $iv = random_bytes( 12 ); $tag = '';
        $encrypted = openssl_encrypt( $key, 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv, $tag );
        if ( $encrypted === false ) { throw new RuntimeException( 'Could not protect the connection key.' ); }
        update_option( 'scanely_qr_api_key', 'enc:' . base64_encode( $iv . $tag . $encrypted ), false );
    }
    public static function account() { return get_option( 'scanely_qr_account_info', array() ); }
    public static function scope() { return strtolower( self::account()['email'] ?? '' ) . ':' . get_option( 'scanely_qr_workspace', '' ); }
    public static function request( $method, $path, $body = null, $key = null, $workspace = null ) {
        $key = $key === null ? self::key() : $key;
        if ( ! $key && ! in_array( $path, array( '/integrations/wordpress/requests', '/integrations/wordpress/exchange' ), true ) ) { throw new RuntimeException( 'Connect your free Scanely account to track scans and edit destinations after printing.' ); }
        $headers = array( 'Accept' => 'application/json', 'Content-Type' => 'application/json' );
        if ( $key ) { $headers['Authorization'] = 'Bearer ' . $key; }
        $workspace = $workspace === null ? get_option( 'scanely_qr_workspace', '' ) : $workspace;
        if ( $workspace ) { $headers['X-Scanely-Workspace'] = $workspace; }
        $args = array( 'method' => $method, 'timeout' => 20, 'redirection' => 0, 'headers' => $headers, 'limit_response_size' => 2 * MB_IN_BYTES );
        if ( $body !== null ) { $args['body'] = wp_json_encode( $body ); }
        $response = wp_remote_request( SCANELY_QR_API_URL . $path, $args );
        if ( is_wp_error( $response ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP_Error text is escaped when shown, not when thrown.
            throw new RuntimeException( 'Could not reach Scanely. ' . $response->get_error_message() );
        }
        $code = wp_remote_retrieve_response_code( $response ); $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( $code < 200 || $code >= 300 ) {
            $message = $data['message'] ?? $data['statusMessage'] ?? 'Scanely could not complete the request.';
            if ( $code === 401 ) { $message = 'Connection expired or key revoked. Reconnect in Settings.'; }
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- HTTP status is Exception::$code for reconnect/quota handling; message is escaped when shown.
            throw new RuntimeException( sanitize_text_field( $message ), (int) $code );
        }
        if ( ! is_array( $data ) ) { throw new RuntimeException( 'Unexpected Scanely response. Refresh and try again.' ); }
        return $data;
    }
    public static function connect( $key ) {
        if ( ! preg_match( '/^sk_live_[A-Za-z0-9_-]+$/', $key ) ) { throw new InvalidArgumentException( 'Paste a valid sk_live_ API key.' ); }
        $account = self::request( 'GET', '/user/me', null, $key, '' );
        if ( empty( $account['email'] ) ) { throw new RuntimeException( 'The connection did not return an account.' ); }
        if ( ! in_array( $account['plan'] ?? '', array( 'business', 'ltd_tier3' ), true ) ) { throw new RuntimeException( 'API connections require Business or Lifetime Business. Static tools stay available without an account.' ); }
        if ( strtolower( $account['email'] ) !== strtolower( self::account()['email'] ?? '' ) ) {
            delete_option( 'scanely_qr_workspace' ); delete_option( 'scanely_qr_conversion_project' ); update_option( 'scanely_qr_tracking', '0', false );
        }
        Scanely_Connection::pause_commerce();
        self::store_key( $key );
        update_option( 'scanely_qr_account_info', array( 'email' => sanitize_email( $account['email'] ), 'plan' => sanitize_key( $account['plan'] ), 'connected_at' => current_time( 'mysql' ) ), false );
        return self::account();
    }
}
