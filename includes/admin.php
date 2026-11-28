<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Admin {
    public static function boot() {
        add_action( 'admin_init', array( 'Scanely_Connection', 'callback' ) );
        add_action( 'admin_init', function () {
            $stored = get_option( 'scanely_qr_api_key', '' );
            if ( current_user_can( 'manage_options' ) && strpos( $stored, 'sk_live_' ) === 0 && function_exists( 'openssl_encrypt' ) ) { Scanely_API::store_key( $stored ); }
        } );
        add_filter( 'plugin_action_links_' . plugin_basename( SCANELY_QR_PLUGIN_DIR . 'scanely-qr.php' ), function ( $links ) {
            if ( current_user_can( 'manage_options' ) ) { array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=scanely-qr-start' ) ) . '">Get started</a>' ); }
            return $links;
        } );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'wp_ajax_scanely_v2', array( __CLASS__, 'ajax' ) );
        add_action( 'wp_ajax_scanely_qr_lookup', array( __CLASS__, 'lookup' ) );
    }
    public static function menu() {
        // The top-level entry opens Get started, which WordPress therefore lists first in the submenu. The parent's own
        // page is always the first item; with the QR library as the parent, Get started sat second (November 2026).
        add_menu_page( 'Scanely', 'Scanely', 'manage_options', 'scanely-qr-start', array( __CLASS__, 'page' ), self::menu_icon(), 30 );
        foreach ( array( 'scanely-qr-start' => 'Get started', 'scanely-qr' => 'QR codes', 'scanely-qr-create' => 'Create QR', 'scanely-qr-commerce' => 'WooCommerce', 'scanely-qr-print' => 'Print templates', 'scanely-qr-bulk' => 'Bulk export', 'scanely-qr-settings' => 'Settings' ) as $slug => $title ) {
            add_submenu_page( 'scanely-qr-start', $title, $title, 'manage_options', $slug, array( __CLASS__, 'page' ) );
        }
        add_submenu_page( null, 'Connect Scanely', 'Connect', 'manage_options', 'scanely-qr-connect', array( __CLASS__, 'page' ) );
    }
    // The scanely.io favicon as a menu icon: a rounded tile with the S cut out, drawn in one colour so WordPress can
    // repaint it for the admin colour scheme (it rewrites the fill of base64 SVG icons). There is no QR Dashicon.
    public static function menu_icon() {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-20 -20 296 296"><path fill="#a7aaad" fill-rule="evenodd" d="M40 0H216A40 40 0 0 1 256 40V216A40 40 0 0 1 216 256H40A40 40 0 0 1 0 216V40A40 40 0 0 1 40 0Z M69.38 156.16L69.38 156.16L102.71 156.16Q103 165.64 109.61 170.96Q116.22 176.28 128.29 176.28Q140.36 176.28 146.97 171.68Q153.57 167.08 153.57 159.32L153.57 159.32Q153.57 147.83 137.20 144.09L137.20 144.09L111.62 138.06Q92.08 133.75 82.89 124.12Q73.69 114.49 73.69 97.54L73.69 97.54Q73.69 76.85 89.35 64.93Q105.01 53 130.01 53L130.01 53Q153.86 53 168.66 65.64Q183.46 78.29 183.75 98.98L183.75 98.98L150.41 98.98Q150.13 89.78 144.38 84.47Q138.63 79.15 128.57 79.15L128.57 79.15Q118.23 79.15 112.48 83.60Q106.74 88.06 106.74 96.10L106.74 96.10Q106.74 107.89 125.13 112.20L125.13 112.20L150.70 118.23Q169.09 122.54 177.86 131.45Q186.62 140.36 186.62 156.45L186.62 156.45Q186.62 177.71 170.24 190.36Q153.86 203 127.14 203L127.14 203Q100.70 203 85.04 190.07Q69.38 177.14 69.38 156.16Z"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }
    public static function assets( $hook ) {
        if ( strpos( $hook, 'scanely-qr' ) === false ) { return; }
        wp_enqueue_media();
        wp_enqueue_style( 'scanely-admin', SCANELY_QR_PLUGIN_URL . 'assets/admin.css', array(), SCANELY_QR_VERSION );
        wp_enqueue_script( 'scanely-qr-renderer' );
        foreach ( array( 'jszip' => 'jszip.min.js', 'jspdf' => 'jspdf.umd.min.js' ) as $name => $file ) {
            wp_enqueue_script( 'scanely-' . $name, SCANELY_QR_PLUGIN_URL . 'assets/vendor/' . $file, array(), SCANELY_QR_VERSION, true );
        }
        wp_enqueue_script( 'scanely-tools', SCANELY_QR_PLUGIN_URL . 'assets/tools.js', array( 'scanely-qr-renderer', 'scanely-jszip', 'scanely-jspdf' ), SCANELY_QR_VERSION, true );
        wp_enqueue_script( 'scanely-admin-ui', SCANELY_QR_PLUGIN_URL . 'assets/admin-ui.js', array(), SCANELY_QR_VERSION, true );
        wp_enqueue_script( 'scanely-commerce-admin', SCANELY_QR_PLUGIN_URL . 'assets/commerce-admin.js', array( 'scanely-admin-ui' ), SCANELY_QR_VERSION, true );
        wp_enqueue_script( 'scanely-order-bulk', SCANELY_QR_PLUGIN_URL . 'assets/order-bulk.js', array( 'scanely-admin-ui' ), SCANELY_QR_VERSION, true );
        wp_enqueue_script( 'scanely-onboarding', SCANELY_QR_PLUGIN_URL . 'assets/onboarding.js', array( 'scanely-admin-ui', 'scanely-tools' ), SCANELY_QR_VERSION, true );
        wp_enqueue_script( 'scanely-admin', SCANELY_QR_PLUGIN_URL . 'assets/admin.js', array( 'scanely-tools', 'media-views', 'scanely-commerce-admin', 'scanely-order-bulk', 'scanely-onboarding' ), SCANELY_QR_VERSION, true );
        wp_localize_script( 'scanely-admin', 'ScanelyConfig', array(
            'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'scanely_v2' ), 'admin' => admin_url( 'admin.php' ),
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- localizes the current admin screen; AJAX mutations use scanely_v2 nonce.
            'page' => sanitize_key( wp_unslash( $_GET['page'] ?? 'scanely-qr' ) ), 'id' => absint( wp_unslash( $_GET['id'] ?? 0 ) ),
            'source' => sanitize_key( wp_unslash( $_GET['source'] ?? 'url' ) ), 'sourceId' => absint( wp_unslash( $_GET['source_id'] ?? 0 ) ),
            'connected' => (bool) Scanely_API::key(), 'account' => Scanely_API::account(),
            'onboarding' => Scanely_Onboarding::state(), 'manageWoo' => current_user_can( 'manage_woocommerce' ),
            'native' => Scanely_Connection::native(), 'appUrl' => Scanely_Connection::app_url(), 'userId' => get_current_user_id(),
            'returned' => sanitize_key( wp_unslash( $_GET['sc_return'] ?? '' ) ),
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            'connectionError' => get_transient( 'scanely_qr_connection_error_' . get_current_user_id() ) ?: '',
            'workspace' => get_option( 'scanely_qr_workspace', '' ), 'woo' => class_exists( 'WooCommerce' ),
            'timezones' => timezone_identifiers_list(), 'settings' => self::settings(), 'assets' => SCANELY_QR_PLUGIN_URL . 'assets/',
        ) );
    }
    public static function settings() {
        return array( 'fg' => get_option( 'scanely_qr_fg_color', '#171717' ), 'bg' => get_option( 'scanely_qr_bg_color', '#ffffff' ), 'size' => (int) get_option( 'scanely_qr_size', 1024 ),
            'branding' => get_option( 'scanely_qr_show_branding', '0' ) === '1', 'emailQr' => get_option( 'scanely_qr_wc_email_qr', '0' ) === '1', 'orderQr' => get_option( 'scanely_qr_wc_order_page_qr', '0' ) === '1',
            'tracking' => get_option( 'scanely_qr_tracking', '0' ) === '1', 'project' => get_option( 'scanely_qr_conversion_project', '' ), 'site' => home_url(),
        );
    }
    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        echo '<div class="wrap scanely"><header class="sc-header"><a class="sc-logo" href="' . esc_url( admin_url( 'admin.php?page=scanely-qr-start' ) ) . '">scanely<span>WordPress</span></a><a href="https://scanely.io/docs" target="_blank" rel="noopener">Documentation</a></header><div id="sc-message" role="status" aria-live="polite"></div><main id="sc-app"><p>Loading your workspace…</p></main><noscript>This editor needs JavaScript. Existing QR shortcodes continue to work without it.</noscript></div>';
    }
    public static function lookup() {
        check_ajax_referer( 'scanely_lookup', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 ); }
        try {
            if ( ! empty( $_POST['id'] ) ) {
                $r = Scanely_Library::get( absint( $_POST['id'] ) );
                $url = $r['mode'] === 'dynamic' ? ( $r['shortUrl'] ?? '' ) : $r['url'];
                wp_send_json_success( array( 'url' => $url, 'name' => $r['name'] ) );
            }
            wp_send_json_success( Scanely_Library::content( sanitize_key( $_POST['type'] ?? 'page' ), sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) ), absint( $_POST['page'] ?? 1 ) ) );
        } catch ( Exception $e ) { wp_send_json_error( array( 'message' => $e->getMessage() ), 400 ); }
    }
    // Sanitizes the decoded JSON payload as a whole: URLs keep their encoding through esc_url_raw, every other
    // string goes through sanitize_text_field, numbers and booleans stay typed, keys are limited to plain names.
    // Each operation still validates the fields it uses.
    public static function clean( $value, $depth = 0 ) {
        if ( $depth > 8 ) { return null; }
        if ( is_array( $value ) ) {
            $out = array();
            foreach ( $value as $key => $item ) {
                if ( ! is_int( $key ) && ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) $key ) ) { continue; }
                $out[ $key ] = self::clean( $item, $depth + 1 );
            }
            return $out;
        }
        if ( is_string( $value ) ) { return preg_match( '#^https?://#i', $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : sanitize_text_field( $value ); }
        return is_int( $value ) || is_float( $value ) || is_bool( $value ) || $value === null ? $value : null;
    }
    public static function ajax() {
        check_ajax_referer( 'scanely_v2', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 ); }
        try {
            $raw = wp_unslash( $_POST['data'] ?? '{}' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; decoded and sanitized by clean() right below, then validated per operation.
            if ( ! is_string( $raw ) || strlen( $raw ) > 32768 ) { throw new InvalidArgumentException( 'Request too large.' ); }
            $d = json_decode( $raw, true );
            if ( ! is_array( $d ) ) { throw new InvalidArgumentException( 'Invalid request.' ); }
            $d = self::clean( $d );
            $op = sanitize_key( $_POST['op'] ?? '' ); $result = array();
            if ( strpos( $op, 'commerce_' ) === 0 && ! class_exists( 'WooCommerce' ) ) { throw new RuntimeException( 'Activate WooCommerce first.' ); }
            switch ( $op ) {
                case 'onboarding_progress': $result = Scanely_Onboarding::progress( $d ); break;
                case 'onboarding_qr': $result = Scanely_Onboarding::qr( $d ); break;
                case 'onboarding_orders': $result = Scanely_Onboarding::orders( $d ); break;
                case 'onboarding_complete': $result = Scanely_Onboarding::complete(); break;
                case 'commerce_data':
                    if ( ! class_exists( 'WooCommerce' ) ) { throw new RuntimeException( 'Activate WooCommerce first.' ); }
                    $result = Scanely_Order_Documents::admin_data(); break;
                case 'commerce_save': $result = Scanely_Order_Documents::save( $d ); break;
                case 'commerce_report': $result = Scanely_API::request( 'GET', '/integrations/wordpress/commerce' ); break;
                case 'commerce_sync': $result = Scanely_Order_Analytics::flush( true ); break;
                case 'commerce_bulk_orders': $result = Scanely_Order_Native::search( $d ); break;
                case 'commerce_bulk_print': $result = Scanely_Order_Native::bulk_preview( $d['ids'] ?? array() ); break;
                case 'commerce_orders':
                    $result = array_map( function ( $o ) { return array( 'id' => $o->get_id(), 'number' => $o->get_order_number(), 'status' => wc_get_order_status_name( $o->get_status() ) ); }, wc_get_orders( array( 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ) ) ); break;
                case 'commerce_preview':
                    $o = wc_get_order( absint( $d['id'] ?? 0 ) ); if ( ! $o ) { throw new RuntimeException( 'Select an existing order.' ); }
                    $email_type = in_array( $d['emailType'] ?? '', array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_on_hold_order' ), true ) ? $d['emailType'] : 'customer_processing_order';
                    $result = array( 'orderId' => $o->get_id(), 'print' => Scanely_Order_Native::url( array( $o->get_id() ) ), 'email' => add_query_arg( 'email_type', rawurlencode( $email_type ), Scanely_Order_Documents::preview_url( $o->get_id(), 'email' ) ), 'thankYou' => Scanely_Order_Documents::preview_url( $o->get_id(), 'order-confirmation' ), 'orderPage' => Scanely_Order_Documents::preview_url( $o->get_id(), 'order-page' ), 'invoice' => Scanely_Order_Documents::preview_url( $o->get_id(), 'invoice' ), 'packingSlip' => Scanely_Order_Documents::preview_url( $o->get_id(), 'packing-slip' ), 'customer' => Scanely_Order_Access::url( $o, 'package-insert' ) ); break;
                case 'commerce_revoke':
                    $o = wc_get_order( absint( $d['id'] ?? 0 ) ); if ( ! $o ) { throw new RuntimeException( 'Select an existing order.' ); }
                    Scanely_Order_Access::revoke( $o ); $result = array( 'replaced' => true ); break;
                case 'list': $result = Scanely_Library::items( absint( $d['page'] ?? 1 ), sanitize_text_field( $d['search'] ?? '' ) ); break;
                case 'get': $result = Scanely_Library::get( absint( $d['id'] ?? 0 ) ); break;
                case 'save': $result = Scanely_Library::save( $d ); break;
                case 'pull': $result = Scanely_Library::pull( absint( $d['id'] ?? 0 ) ); break;
                case 'refresh': $result = Scanely_Library::refresh( absint( $d['id'] ?? 0 ) ); break;
                case 'source': $result = Scanely_Model::source( $d ); $result['name'] = get_the_title( absint( $d['sourceId'] ?? 0 ) ); break;
                case 'content': $result = Scanely_Library::content( sanitize_key( $d['type'] ?? 'post' ), sanitize_text_field( $d['search'] ?? '' ), absint( $d['page'] ?? 1 ), absint( $d['category'] ?? 0 ), absint( $d['limit'] ?? 50 ) ); break;
                case 'categories':
                    $terms = get_terms( array( 'taxonomy' => ( $d['type'] ?? '' ) === 'product' ? 'product_cat' : 'category', 'hide_empty' => true ) );
                    $result = is_wp_error( $terms ) ? array() : array_map( function ( $term ) { return array( 'id' => $term->term_id, 'name' => $term->name ); }, $terms ); break;
                case 'connect': $result = Scanely_API::connect( sanitize_text_field( $d['key'] ?? '' ) ); break;
                case 'connect_start': $result = Scanely_Connection::start( $d ); break;
                case 'upgrade_start': $result = Scanely_Connection::start( $d, true ); break;
                case 'account': $result = Scanely_Connection::refresh(); break;
                case 'disconnect': Scanely_Connection::disconnect(); break;
                case 'remote_list': $result = Scanely_API::request( 'GET', '/dashboard/qr-list?limit=30&offset=' . ( max( 1, absint( $d['page'] ?? 1 ) ) - 1 ) * 30 . '&q=' . rawurlencode( sanitize_text_field( $d['search'] ?? '' ) ) ); break;
                case 'remote_attach': $result = Scanely_Library::attach( sanitize_text_field( $d['remoteId'] ?? '' ) ); break;
                case 'workspaces': $result = Scanely_API::request( 'GET', '/workspaces' ); break;
                case 'workspace':
                    if ( Scanely_Connection::native() ) { throw new RuntimeException( 'Use Connect Scanely to select and authorize a different workspace.' ); }
                    $id = sanitize_text_field( $d['id'] ?? '' );
                    if ( $id ) {
                        $workspaces = Scanely_API::request( 'GET', '/workspaces' );
                        $allowed = array_filter( $workspaces['items'] ?? array(), function ( $w ) use ( $id ) { return $w['id'] === $id && in_array( $w['role'], array( 'owner', 'editor' ), true ); } );
                        if ( ! $allowed ) { throw new RuntimeException( 'Choose a workspace you can edit.' ); }
                    }
                    if ( $id !== get_option( 'scanely_qr_workspace', '' ) ) { update_option( 'scanely_qr_workspace', $id, false ); delete_option( 'scanely_qr_conversion_project' ); update_option( 'scanely_qr_tracking', '0', false ); }
                    break;
                case 'settings':
                    if ( ! empty( $d['emailQr'] ) && ! extension_loaded( 'gd' ) ) { throw new RuntimeException( 'Enable the PHP GD extension before adding QR images to emails.' ); }
                    update_option( 'scanely_qr_fg_color', Scanely_Model::color( $d['fg'] ?? '', '#171717' ) );
                    update_option( 'scanely_qr_bg_color', Scanely_Model::color( $d['bg'] ?? '', '#ffffff' ) );
                    update_option( 'scanely_qr_size', in_array( (int) ( $d['size'] ?? 0 ), array( 256, 512, 1024, 2048 ), true ) ? (int) $d['size'] : 1024 );
                    foreach ( array( 'branding' => 'scanely_qr_show_branding', 'emailQr' => 'scanely_qr_wc_email_qr', 'orderQr' => 'scanely_qr_wc_order_page_qr' ) as $field => $option ) { if ( array_key_exists( $field, $d ) ) { update_option( $option, ! empty( $d[$field] ) ? '1' : '0' ); } }
                    $result = self::settings(); break;
                case 'tracking': $result = self::tracking( ! empty( $d['enabled'] ) ); break;
                case 'report': $result = Scanely_API::request( 'GET', '/conversions/stats' ); break;
                default: throw new InvalidArgumentException( 'Unknown action.' );
            }
            wp_send_json_success( $result );
        } catch ( Exception $e ) { wp_send_json_error( array( 'message' => $e->getMessage() ), 400 ); }
    }
    private static function tracking( $enable ) {
        if ( ! $enable ) { update_option( 'scanely_qr_tracking', '0', false ); return self::settings(); }
        if ( ! class_exists( 'WooCommerce' ) ) { throw new RuntimeException( 'Activate WooCommerce first.' ); }
        $parts = wp_parse_url( home_url() );
        $origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
        $current = Scanely_API::request( 'GET', '/conversions/settings' );
        if ( empty( $current['available'] ) || empty( $current['canWrite'] ) ) { throw new RuntimeException( 'This workspace does not allow purchase attribution.' ); }
        if ( ! empty( $current['project'] ) && ( $current['project']['origin'] !== $origin || $current['project']['goal'] !== 'purchase' ) ) { throw new RuntimeException( 'This workspace tracks a different website or goal. Choose a separate workspace to keep that setup intact.' ); }
        $project = Scanely_API::request( 'PUT', '/conversions/settings', array( 'origin' => $origin, 'goal' => 'purchase', 'enabled' => true ) );
        update_option( 'scanely_qr_conversion_project', $project['id'], false );
        update_option( 'scanely_qr_tracking', '1', false );
        return self::settings();
    }
}
