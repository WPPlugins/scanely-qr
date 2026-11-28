<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Commerce {
    public static function boot() {
        add_action( 'admin_post_scanely_order_qr', array( __CLASS__, 'image' ) );
        add_action( 'admin_post_nopriv_scanely_order_qr', array( __CLASS__, 'image' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'wp_ajax_scanely_qr_consent', array( __CLASS__, 'consent' ) );
        add_action( 'wp_ajax_nopriv_scanely_qr_consent', array( __CLASS__, 'consent' ) );
        add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'attach' ), 20 );
        add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'attach' ), 20 );
        add_action( 'woocommerce_payment_complete', array( __CLASS__, 'purchase' ), 20 );
        add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'purchase' ), 20 );
        add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'purchase' ), 20 );
        add_action( 'scanely_qr_retry_purchase', array( __CLASS__, 'purchase' ) );
    }
    private static function token( $order ) { return hash_hmac( 'sha256', 'order-qr:' . $order->get_id() . ':' . $order->get_customer_id(), wp_salt( 'auth' ) ); }
    public static function email( $order, $admin, $plain, $email ) {
        if ( $admin || ! $order || ! $order->get_customer_id() || get_option( 'scanely_qr_wc_email_qr', '0' ) !== '1' ) { return; }
        $url = $order->get_view_order_url();
        if ( ! $plain && ! extension_loaded( 'gd' ) ) { return; }
        if ( $plain ) { echo "\n" . esc_url_raw( $url ) . "\n"; return; }
        $image = add_query_arg( array( 'action' => 'scanely_order_qr', 'order' => $order->get_id(), 'token' => rawurlencode( self::token( $order ) ) ), admin_url( 'admin-post.php' ) );
        echo '<div style="text-align:center;padding:24px;border:1px solid #e4e4e7;margin:24px 0"><img src="' . esc_url( $image ) . '" alt="QR code to view your order" width="180" height="180"><p><a href="' . esc_url( $url ) . '">View your order</a></p><p style="font-size:12px;color:#71717a">Sign in to your customer account to view this order.</p></div>';
    }
    public static function details( $order ) {
        if ( ! $order || ! $order->get_customer_id() || get_option( 'scanely_qr_wc_order_page_qr', '0' ) !== '1' ) { return; }
        echo '<section><h2>' . esc_html__( 'Open your order on another device', 'scanely-qr' ) . '</h2>';
        echo Scanely_Render::shortcode( array( 'url' => $order->get_view_order_url(), 'size' => 180, 'text' => 'Sign in to your customer account to view this order.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode returns escaped HTML including a data-URI SVG.
        echo '</section>';
    }
    public static function image() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- HMAC token authenticates the email QR image.
        $order = wc_get_order( absint( wp_unslash( $_GET['order'] ?? 0 ) ) );
        $token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );
        if ( ! $order || ! $order->get_customer_id() || ! hash_equals( self::token( $order ), $token ) ) { status_header( 404 ); exit; }
        if ( ! extension_loaded( 'gd' ) ) { status_header( 503 ); exit; }
        try {
            $png = Scanely_Order_Documents::png( $order->get_view_order_url() );
            if ( ! $png ) { status_header( 503 ); exit; }
            header( 'Content-Type: image/png' ); header( 'X-Content-Type-Options: nosniff' ); header( 'Cache-Control: private, max-age=86400' );
            echo $png; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PNG image bytes.
        } catch ( Exception $e ) { status_header( 500 ); }
        exit;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
    public static function assets() {
        if ( get_option( 'scanely_qr_tracking', '0' ) !== '1' || ! get_option( 'scanely_qr_conversion_project' ) ) { return; }
        wp_enqueue_script( 'scanely-consent', SCANELY_QR_PLUGIN_URL . 'assets/consent.js', array(), SCANELY_QR_VERSION, true );
        $consent = function_exists( 'wp_has_consent' ) ? wp_has_consent( 'statistics' ) : false;
        wp_localize_script( 'scanely-consent', 'ScanelyConsentConfig', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'scanely_consent' ), 'granted' => (bool) apply_filters( 'scanely_qr_tracking_consent', $consent ), 'consentApi' => function_exists( 'wp_has_consent' ), 'privacyUrl' => get_privacy_policy_url() ) );
    }
    private static function cookie( $value, $expires ) {
        setcookie( 'scanely_attribution', $value, array( 'expires' => $expires, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
    }
    public static function consent() {
        check_ajax_referer( 'scanely_consent', 'nonce' );
        nocache_headers();
        $choice = sanitize_key( wp_unslash( $_POST['choice'] ?? '' ) );
        if ( $choice === 'deny' ) { self::revoke_attribution( sanitize_text_field( wp_unslash( $_COOKIE['scanely_attribution'] ?? '' ) ) ); self::cookie( '', time() - HOUR_IN_SECONDS ); wp_send_json_success(); }
        if ( get_option( 'scanely_qr_tracking', '0' ) !== '1' ) { wp_send_json_error( array( 'message' => 'Tracking is disabled.' ), 403 ); }
        $ref = sanitize_text_field( wp_unslash( $_POST['ref'] ?? '' ) );
        if ( $choice !== 'grant' || ! preg_match( '/^[a-f0-9]{64}$/', $ref ) ) { wp_send_json_error( array( 'message' => 'Invalid attribution reference.' ), 400 ); }
        delete_transient( 'scanely_qr_revoked_' . hash( 'sha256', $ref ) );
        $expires = time() + 30 * DAY_IN_SECONDS;
        $payload = base64_encode( wp_json_encode( array( 'ref' => $ref, 'project' => get_option( 'scanely_qr_conversion_project' ), 'expires' => $expires ) ) );
        self::cookie( $payload . '.' . hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) ), $expires );
        wp_send_json_success();
    }
    public static function attribution( $cookie ) {
        if ( ! is_string( $cookie ) || strlen( $cookie ) > 1024 ) { return null; }
        $parts = explode( '.', $cookie );
        if ( count( $parts ) !== 2 || ! hash_equals( hash_hmac( 'sha256', $parts[0], wp_salt( 'auth' ) ), $parts[1] ) ) { return null; }
        $data = json_decode( base64_decode( $parts[0], true ), true );
        if ( ! is_array( $data ) || ( $data['expires'] ?? 0 ) < time() || ( $data['project'] ?? '' ) !== get_option( 'scanely_qr_conversion_project' ) || ! preg_match( '/^[a-f0-9]{64}$/', $data['ref'] ?? '' ) ) { return null; }
        return $data;
    }
    public static function revoke_attribution( $cookie ) {
        $data = self::attribution( $cookie );
        if ( $data ) { set_transient( 'scanely_qr_revoked_' . hash( 'sha256', $data['ref'] ), 1, max( 1, $data['expires'] - time() ) ); }
    }
    public static function attach( $order ) {
        if ( get_option( 'scanely_qr_tracking', '0' ) !== '1' ) { return; }
        $allowed = function_exists( 'wp_has_consent' ) ? wp_has_consent( 'statistics' ) : ( sanitize_key( wp_unslash( $_COOKIE['scanely_consent'] ?? '' ) ) !== 'denied' );
        if ( ! apply_filters( 'scanely_qr_tracking_consent', $allowed ) ) { return; }
        $attribution = self::attribution( sanitize_text_field( wp_unslash( $_COOKIE['scanely_attribution'] ?? '' ) ) );
        if ( ! $attribution ) { return; }
        $order->update_meta_data( '_scanely_attribution', $attribution );
        // Classic checkout saves after this hook; Store API orders already have an ID.
        if ( $order->get_id() ) { $order->save_meta_data(); }
    }
    public static function minor_units( $total, $currency ) {
        $zero = array( 'BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF' );
        $three = array( 'BHD','IQD','JOD','KWD','LYD','OMR','TND' );
        $digits = in_array( $currency, $zero, true ) ? 0 : ( in_array( $currency, $three, true ) ? 3 : 2 );
        return (int) round( (float) $total * pow( 10, $digits ) );
    }
    public static function purchase( $order_id ) {
        if ( get_option( 'scanely_qr_tracking', '0' ) !== '1' ) { return; }
        $order = wc_get_order( $order_id );
        if ( ! $order || ! $order->is_paid() || $order->get_meta( '_scanely_sent' ) ) { return; }
        $a = $order->get_meta( '_scanely_attribution' );
        if ( ! is_array( $a ) || ( $a['expires'] ?? 0 ) < time() || ( $a['project'] ?? '' ) !== get_option( 'scanely_qr_conversion_project' ) ) { return; }
        if ( get_transient( 'scanely_qr_revoked_' . hash( 'sha256', $a['ref'] ) ) ) { return; }
        $attempts = (int) $order->get_meta( '_scanely_attempts' );
        if ( $attempts >= 5 ) { return; }
        $parts = wp_parse_url( home_url() );
        $origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
        // Stable across retries and payment/status hooks. No customer identifiers leave WordPress.
        $event_id = hash( 'sha256', get_option( 'scanely_qr_site_id' ) . ':' . $order->get_id() . ':' . $a['project'] );
        $body = array( 'ref' => $a['ref'], 'event' => 'purchase', 'eventId' => $event_id, 'valueMinor' => self::minor_units( $order->get_total(), $order->get_currency() ), 'currency' => $order->get_currency() );
        $result = wp_remote_post( SCANELY_QR_API_URL . '/conversions/event?project=' . rawurlencode( $a['project'] ), array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Origin' => $origin, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
        $code = is_wp_error( $result ) ? 0 : wp_remote_retrieve_response_code( $result );
        $accepted = ! is_wp_error( $result ) ? json_decode( wp_remote_retrieve_body( $result ), true ) : null;
        $order->update_meta_data( '_scanely_attempts', $attempts + 1 );
        if ( $code >= 200 && $code < 300 && ! empty( $accepted['accepted'] ) ) {
            $order->update_meta_data( '_scanely_sent', gmdate( 'c' ) ); $order->delete_meta_data( '_scanely_error' );
            wp_clear_scheduled_hook( 'scanely_qr_retry_purchase', array( (int) $order_id ) );
        } else {
            $order->update_meta_data( '_scanely_error', $code ? 'Scanely returned HTTP ' . $code : 'Scanely connection failed' );
            if ( ( ! $code || $code >= 500 || $code === 429 ) && $attempts < 4 && ! wp_next_scheduled( 'scanely_qr_retry_purchase', array( (int) $order_id ) ) ) {
                wp_schedule_single_event( time() + 60 * pow( 2, $attempts ), 'scanely_qr_retry_purchase', array( (int) $order_id ) );
            }
        }
        $order->save_meta_data();
    }
}
