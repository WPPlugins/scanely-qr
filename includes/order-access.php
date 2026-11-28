<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Order_Access {
    public static function boot() {
        add_action( 'template_redirect', array( __CLASS__, 'page' ), 0 );
        add_action( 'wp_ajax_scanely_order_visit', array( __CLASS__, 'visit' ) );
        add_action( 'wp_ajax_nopriv_scanely_order_visit', array( __CLASS__, 'visit' ) );
    }
    public static function token( $order, $surface ) {
        return hash_hmac( 'sha256', 'order-document:' . $order->get_id() . ':' . $surface . ':' . $order->get_meta( '_scanely_access_version' ), wp_salt( 'auth' ) );
    }
    public static function revoke( $order ) {
        $order->update_meta_data( '_scanely_access_version', wp_generate_uuid4() );
        $order->save();
    }
    public static function valid( $order, $surface, $token ) {
        return $order && in_array( $surface, Scanely_Order_Documents::surfaces(), true ) && is_string( $token ) && preg_match( '/^[a-f0-9]{64}$/', $token ) && hash_equals( self::token( $order, $surface ), $token );
    }
    public static function url( $order, $surface ) {
        return add_query_arg( array( 'scanely_order' => $order->get_id(), 'surface' => rawurlencode( $surface ), 'token' => rawurlencode( self::token( $order, $surface ) ) ), home_url( '/' ) );
    }
    public static function proof( $order, $expires ) {
        return hash_hmac( 'sha256', 'verified-order:' . $order->get_id() . ':' . strtolower( $order->get_billing_email() ) . ':' . $order->get_meta( '_scanely_access_version' ) . ':' . $expires, wp_salt( 'secure_auth' ) );
    }
    public static function verified( $order, $cookie = null ) {
        if ( current_user_can( 'manage_woocommerce' ) ) { return true; }
        if ( $order->get_customer_id() ) { return get_current_user_id() > 0 && (int) $order->get_customer_id() === get_current_user_id(); }
        $cookie = $cookie === null ? sanitize_text_field( wp_unslash( $_COOKIE[ 'scanely_order_' . $order->get_id() ] ?? '' ) ) : $cookie;
        if ( ! is_string( $cookie ) ) { return false; }
        $parts = explode( '.', $cookie );
        return count( $parts ) === 2 && ctype_digit( $parts[0] ) && (int) $parts[0] >= time() && (int) $parts[0] <= time() + 1800 && hash_equals( self::proof( $order, $parts[0] ), $parts[1] );
    }
    public static function verify_email( $order, $email ) {
        if ( $order->get_customer_id() || ! is_string( $email ) || ! $order->get_billing_email() ) { return false; }
        $bucket = 'scanely_qr_verify_' . hash_hmac( 'sha256', $order->get_id() . ':' . sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ), wp_salt( 'auth' ) );
        $failures = (int) get_transient( $bucket );
        if ( $failures >= 8 ) { return false; }
        if ( ! hash_equals( strtolower( trim( $order->get_billing_email() ) ), strtolower( trim( $email ) ) ) ) { set_transient( $bucket, $failures + 1, 15 * MINUTE_IN_SECONDS ); return false; }
        delete_transient( $bucket ); return true;
    }
    public static function page() {
        if ( ! isset( $_GET['scanely_order'] ) ) { return; }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed order links use HMAC; POST forms verify nonces below.
        nocache_headers(); header( 'Cache-Control: private, no-store, max-age=0' ); header( 'Referrer-Policy: no-referrer' ); header( 'X-Robots-Tag: noindex, nofollow' ); header( 'X-Frame-Options: DENY' );
        $order = wc_get_order( absint( wp_unslash( $_GET['scanely_order'] ) ) ); $surface = sanitize_key( wp_unslash( $_GET['surface'] ?? '' ) ); $token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );
        if ( ! self::valid( $order, $surface, $token ) || $order->get_status() === 'trash' ) {
            status_header( 404 ); self::shell( '<h1>Order link unavailable</h1><p>This link is invalid or has been replaced. Sign in to your account or contact the store for help.</p><a class="button" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">My account</a>' ); exit;
        }
        $error = '';
        $method = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) );
        if ( $method === 'POST' && sanitize_key( wp_unslash( $_POST['scanely_action'] ?? '' ) ) === 'buy_again' ) {
            try { Scanely_Order_Actions::handle( $order, $surface, $token ); } catch ( Exception $e ) { $error = $e->getMessage(); }
        }
        elseif ( $method === 'POST' && ! $order->get_customer_id() ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
            if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'scanely_verify_' . $token ) || ! self::verify_email( $order, sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) ) ) { $error = 'We could not verify those details. Check the email used at checkout, or try again later.'; }
            else {
                $expires = time() + 1800; $cookie = $expires . '.' . self::proof( $order, $expires );
                setcookie( 'scanely_order_' . $order->get_id(), $cookie, array( 'expires' => $expires, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
                wp_safe_redirect( self::url( $order, $surface ) ); exit;
            }
        }
        if ( ! self::verified( $order ) ) {
            $html = '<p class="eyebrow">Your purchase</p><h1>View your order</h1>';
            if ( $order->get_customer_id() ) { $html .= '<p>Sign in to the customer account used for this purchase.</p><a class="button" href="' . esc_url( wp_login_url( self::url( $order, $surface ) ) ) . '">Sign in</a>'; }
            else { $html .= '<p>Enter the email address used at checkout. Your order details stay private.</p>' . ( $error ? '<p role="alert">' . esc_html( $error ) . '</p>' : '' ) . '<form method="post" action="' . esc_url( self::url( $order, $surface ) ) . '">' . wp_nonce_field( 'scanely_verify_' . $token, '_wpnonce', true, false ) . '<label for="order-email">Email address</label><input id="order-email" name="email" type="email" autocomplete="email" required maxlength="254"><button class="button">View order</button></form>'; }
            self::shell( $html ); exit;
        }
        $html = '<p class="eyebrow">Your purchase</p><h1>Order #' . esc_html( $order->get_order_number() ) . '</h1><p>' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . ( $order->get_date_created() ? ' · ' . esc_html( wc_format_datetime( $order->get_date_created() ) ) : '' ) . '</p><table><caption>Order items</caption><tbody>';
        foreach ( $order->get_items() as $item ) { $html .= '<tr><td>' . esc_html( $item->get_name() ) . ' × ' . esc_html( $item->get_quantity() ) . '</td><td>' . wp_kses_post( $order->get_formatted_line_subtotal( $item ) ) . '</td></tr>'; }
        $html .= '</tbody><tfoot><tr><th>Total</th><td>' . wp_kses_post( $order->get_formatted_order_total() ) . '</td></tr></tfoot></table><p><a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">Continue shopping</a></p>';
        if ( $error ) { $html .= '<p role="alert">' . esc_html( $error ) . '</p>'; }
        $html .= Scanely_Order_Actions::render( $order, $surface );
        if ( Scanely_Order_Analytics::enabled() && ! current_user_can( 'manage_woocommerce' ) ) {
            $cmp = function_exists( 'wp_has_consent' ); $consent = sanitize_key( wp_unslash( $_COOKIE['scanely_consent'] ?? '' ) ); $allowed = $cmp ? wp_has_consent( 'statistics' ) : $consent === 'granted';
            $config = array( 'ajax' => admin_url( 'admin-ajax.php' ), 'order' => $order->get_id(), 'surface' => $surface, 'token' => $token, 'nonce' => wp_create_nonce( 'scanely_visit_' . $token ), 'consentNonce' => wp_create_nonce( 'scanely_consent' ), 'event' => bin2hex( random_bytes( 32 ) ), 'allowed' => (bool) apply_filters( 'scanely_qr_tracking_consent', $allowed ), 'cmp' => $cmp, 'denied' => ! $cmp && $consent === 'denied' );
            $html .= '<aside class="order-analytics-preferences"><button id="scanely-visit-preferences" type="button" aria-expanded="true" aria-controls="scanely-visit-consent">Analytics preferences</button><p id="scanely-visit-choice" aria-live="polite"></p><div id="scanely-visit-consent"><p>Allow this store to measure this QR visit? Your order details are not sent to Scanely.</p>' . ( $cmp ? '<p>Your website analytics preference applies. Change it on the storefront, then reload this page.</p><a href="' . esc_url( home_url( '/' ) ) . '">Manage website preferences</a>' : '<div class="order-analytics-actions"><button id="scanely-visit-allow" type="button">Allow analytics</button><button id="scanely-visit-deny" type="button">No thanks</button></div><p>You can change your choice here at any time. Turning analytics off stops future tracking; it does not remove visits already recorded.</p>' ) . '<p id="scanely-visit-status" role="status"></p></div></aside><script type="application/json" id="scanely-order-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
        }
        self::shell( $html ); exit;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
    public static function shell( $html ) {
        wp_register_style( 'scanely-order-access', SCANELY_QR_PLUGIN_URL . 'assets/order-access.css', array(), SCANELY_QR_VERSION );
        wp_enqueue_style( 'scanely-order-access' );
        $with_js = strpos( $html, 'id="scanely-order-config"' ) !== false;
        if ( $with_js ) {
            wp_register_script( 'scanely-order-access', SCANELY_QR_PLUGIN_URL . 'assets/order-access.js', array(), SCANELY_QR_VERSION, true );
            wp_enqueue_script( 'scanely-order-access' );
        }
        echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Your order — ' . esc_html( get_bloginfo( 'name' ) ) . '</title>';
        wp_print_styles( array( 'scanely-order-access' ) );
        echo '</head><body><main><a class="brand" href="' . esc_url( home_url() ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>' . $html . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- composed, escaped content.
        if ( $with_js ) { wp_print_scripts( array( 'scanely-order-access' ) ); }
        echo '</body></html>';
    }
    public static function visit() {
        $order = wc_get_order( absint( wp_unslash( $_POST['order'] ?? 0 ) ) ); $surface = sanitize_key( wp_unslash( $_POST['surface'] ?? '' ) ); $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        if ( ! self::valid( $order, $surface, $token ) || ! self::verified( $order ) ) { wp_send_json_error( array( 'message' => 'Order verification required.' ), 403 ); }
        check_ajax_referer( 'scanely_visit_' . $token, 'nonce' );
        $allowed = function_exists( 'wp_has_consent' ) ? wp_has_consent( 'statistics' ) : ( sanitize_key( wp_unslash( $_POST['consent'] ?? '' ) ) === 'allow' );
        $event = sanitize_text_field( wp_unslash( $_POST['event'] ?? '' ) );
        if ( ! $allowed || ! apply_filters( 'scanely_qr_tracking_consent', $allowed ) || ! is_string( $event ) || ! preg_match( '/^[a-f0-9]{64}$/', $event ) ) { wp_send_json_error( array( 'message' => 'Analytics permission required.' ), 400 ); }
        if ( ! current_user_can( 'manage_woocommerce' ) ) { Scanely_Order_Analytics::visit( $order, $surface, $event ); }
        wp_send_json_success( array( 'accepted' => true ) );
    }
}
