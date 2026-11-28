<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Connection {
    public static function native() { return strpos( Scanely_API::key(), 'swp_' ) === 0; }
    public static function app_url() { return preg_replace( '~/api/?$~', '', SCANELY_QR_API_URL ); }
    public static function callback_url() { return admin_url( 'admin.php?page=scanely-qr-connect' ); }
    private static function pending_key() { return 'scanely_qr_connect_' . get_current_user_id(); }
    public static function start( $data, $upgrade = false ) {
        if ( ! function_exists( 'openssl_encrypt' ) ) { throw new RuntimeException( 'Your hosting needs PHP OpenSSL to connect Scanely.' ); }
        $state = bin2hex( random_bytes( 32 ) ); $verifier = bin2hex( random_bytes( 32 ) );
        $page = in_array( $data['page'] ?? '', array( 'scanely-qr', 'scanely-qr-create', 'scanely-qr-print', 'scanely-qr-settings', 'scanely-qr-commerce', 'scanely-qr-start' ), true ) ? $data['page'] : 'scanely-qr-settings';
        if ( $upgrade ) {
            $result = Scanely_API::request( 'POST', '/integrations/wordpress/upgrade', array( 'state' => $state ) );
            $url = $result['url'] ?? '';
        } else {
            $result = Scanely_API::request( 'POST', '/integrations/wordpress/requests', array(
                'siteUrl' => untrailingslashit( site_url() ), 'siteName' => get_bloginfo( 'name' ), 'redirectUri' => self::callback_url(),
                'state' => $state, 'challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
            ), '' );
            $url = $result['authorizeUrl'] ?? '';
        }
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $result['id'] ?? '' ) || strpos( $url, self::app_url() . '/' ) !== 0 ) { throw new RuntimeException( 'Scanely did not return a valid connection link.' ); }
        set_transient( self::pending_key(), array( 'id' => $result['id'], 'state' => $state, 'verifier' => $verifier, 'upgrade' => $upgrade, 'page' => $page, 'recordId' => absint( $data['id'] ?? 0 ) ), $upgrade ? 2 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
        return array( 'url' => $url );
    }
    public static function accept( $query ) {
        $pending = get_transient( self::pending_key() );
        $upgrade = isset( $query['wp_upgrade'] );
        $id = $query[$upgrade ? 'wp_upgrade' : 'wp_connect'] ?? '';
        if ( ! is_array( $pending ) || ! is_string( $id ) || ! is_string( $query['state'] ?? null ) || $pending['upgrade'] !== $upgrade || ! hash_equals( $pending['state'], $query['state'] ) || ! hash_equals( $pending['id'], $id ) ) {
            throw new RuntimeException( 'This connection request expired or belongs to another administrator. Your draft is still saved. Start again in Settings.' );
        }
        if ( empty( $query['canceled'] ) ) {
            if ( $upgrade ) { self::refresh(); }
            else {
                $result = Scanely_API::request( 'POST', '/integrations/wordpress/exchange', array( 'id' => $id, 'verifier' => $pending['verifier'], 'redirectUri' => self::callback_url() ), '' );
                if ( ! preg_match( '/^swp_[a-f0-9]{64}$/', $result['token'] ?? '' ) || empty( $result['account']['email'] ) ) { throw new RuntimeException( 'Connection incomplete. Start again in WordPress.' ); }
                $old_key = Scanely_API::key(); $old_account = Scanely_API::account();
                Scanely_API::store_key( $result['token'] );
                $account = $result['account'];
                if ( strtolower( $account['email'] ) !== strtolower( $old_account['email'] ?? '' ) || ( $account['workspaceId'] ?? '' ) !== get_option( 'scanely_qr_workspace', '' ) ) {
                    self::pause_commerce();
                    delete_option( 'scanely_qr_conversion_project' ); update_option( 'scanely_qr_tracking', '0', false );
                }
                update_option( 'scanely_qr_workspace', $account['workspaceId'] ?? '', false );
                update_option( 'scanely_qr_account_info', $account, false );
                // The old connection may belong to another account/workspace. Revoke it
                // only after the new token was safely stored. No public API key is deleted.
                if ( strpos( $old_key, 'swp_' ) === 0 && $old_key !== $result['token'] ) {
                    try { Scanely_API::request( 'POST', '/integrations/wordpress/disconnect', array(), $old_key ); } catch ( Exception $e ) { /* It can still be revoked from Scanely Settings. */ }
                }
            }
        }
        delete_transient( self::pending_key() );
        $params = array( 'page' => rawurlencode( (string) $pending['page'] ), 'sc_return' => empty( $query['canceled'] ) ? 'connected' : 'canceled' );
        if ( $pending['recordId'] ) { $params['id'] = absint( $pending['recordId'] ); }
        return add_query_arg( $params, admin_url( 'admin.php' ) );
    }
    public static function callback() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth return is bound by PKCE state in accept().
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
        if ( $page !== 'scanely-qr-connect' || ( ! isset( $_GET['wp_connect'] ) && ! isset( $_GET['wp_upgrade'] ) ) ) { return; }
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        nocache_headers(); header( 'Referrer-Policy: no-referrer' );
        $query = array();
        foreach ( array( 'wp_connect', 'wp_upgrade', 'state', 'canceled' ) as $key ) { if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) { $query[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); } }
        try { $url = self::accept( $query ); wp_safe_redirect( $url ); exit; }
        catch ( Exception $e ) {
            set_transient( 'scanely_qr_connection_error_' . get_current_user_id(), $e->getMessage(), 120 );
            wp_safe_redirect( admin_url( 'admin.php?page=scanely-qr-settings&sc_return=error' ) ); exit;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
    public static function refresh() {
        $account = Scanely_API::request( 'GET', '/integrations/wordpress/account' );
        update_option( 'scanely_qr_account_info', $account, false );
        return $account;
    }
    public static function disconnect() {
        if ( self::native() ) {
            try { Scanely_API::request( 'POST', '/integrations/wordpress/disconnect', array() ); }
            catch ( Exception $e ) { if ( ! in_array( $e->getCode(), array( 401, 410 ), true ) ) { throw $e; } }
        }
        self::pause_commerce();
        foreach ( array( 'scanely_qr_api_key', 'scanely_qr_account_info', 'scanely_qr_workspace', 'scanely_qr_conversion_project' ) as $option ) { delete_option( $option ); }
        update_option( 'scanely_qr_tracking', '0', false );
    }
    public static function pause_commerce() {
        $settings = get_option( 'scanely_qr_commerce_settings', array() ); $settings['analytics'] = false;
        update_option( 'scanely_qr_commerce_settings', $settings, false );
        foreach ( array( 'scanely_qr_commerce_usage', 'scanely_qr_commerce_error', 'scanely_qr_commerce_last_sync' ) as $option ) { delete_option( $option ); }
        wp_unschedule_hook( 'scanely_qr_commerce_sync' );
    }
}
