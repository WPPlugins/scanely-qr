<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native order printing. PDFs are built locally by the bundled browser tools. */
final class Scanely_Order_Native {
    public static function boot() {
        add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
        foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
            add_filter( 'bulk_actions-' . $screen, array( __CLASS__, 'bulk_actions' ) );
            add_filter( 'handle_bulk_actions-' . $screen, array( __CLASS__, 'bulk' ), 10, 3 );
        }
        add_action( 'admin_post_scanely_order_print', array( __CLASS__, 'page' ) );
        add_action( 'admin_post_nopriv_scanely_order_print', array( __CLASS__, 'page' ) );
        add_action( 'wp_ajax_scanely_order_print_prepared', array( __CLASS__, 'prepared' ) );
    }
    public static function boxes() {
        foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
            add_meta_box( 'scanely-order-print', 'Scanely QR', array( __CLASS__, 'box' ), $screen, 'side', 'default' );
        }
    }
    public static function box( $post_or_order ) {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
        if ( ! $order || ! current_user_can( 'manage_woocommerce' ) ) { return; }
        echo '<p>Give customers a direct, private link to this order. Works with WooCommerce alone.</p><p><a class="button" target="_blank" rel="noopener" href="' . esc_url( self::url( array( $order->get_id() ) ) ) . '">Print QR / package insert</a></p><p class="description">Labels, PDF download and package inserts. Reprints keep the same QR.</p>';
    }
    public static function bulk_actions( $actions ) {
        $actions['scanely_print_orders'] = 'Print Scanely QR / package inserts'; return $actions;
    }
    public static function bulk( $redirect, $action, $ids ) {
        if ( $action !== 'scanely_print_orders' ) { return $redirect; }
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Not allowed.', '', array( 'response' => 403 ) ); }
        try { self::orders( $ids ); } catch ( Exception $e ) { wp_die( esc_html( $e->getMessage() ) ); }
        return self::url( $ids );
    }
    public static function search( $input ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { throw new RuntimeException( 'Not allowed.' ); }
        $statuses = wc_get_order_statuses();
        $status = sanitize_key( $input['status'] ?? '' );
        if ( $status && ! isset( $statuses[$status] ) ) { throw new InvalidArgumentException( 'Choose a valid order status.' ); }
        $dates = array(); $bounds = array();
        foreach ( array( 'from', 'to' ) as $key ) {
            $value = $input[$key] ?? '';
            if ( ! is_string( $value ) ) { throw new InvalidArgumentException( 'Choose valid dates.' ); }
            if ( $value !== '' ) {
                if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value ) ) { throw new InvalidArgumentException( 'Choose valid dates.' ); }
                $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
                if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) { throw new InvalidArgumentException( 'Choose valid dates.' ); }
                // Explicit UTC bounds include the whole local day, even on DST transitions.
                $bounds[$key] = $key === 'to' ? $date->modify( '+1 day' )->getTimestamp() - 1 : $date->getTimestamp();
            }
            $dates[$key] = $value;
        }
        if ( $dates['from'] && $dates['to'] && $dates['from'] > $dates['to'] ) { throw new InvalidArgumentException( 'End date must be on or after start date.' ); }
        $args = array( 'type' => 'shop_order', 'status' => $status ? array( $status ) : array_keys( $statuses ), 'limit' => 25, 'page' => max( 1, absint( $input['page'] ?? 1 ) ), 'paginate' => true, 'orderby' => 'ID', 'order' => 'DESC' );
        if ( $dates['from'] && $dates['to'] ) { $args['date_created'] = $bounds['from'] . '...' . $bounds['to']; }
        elseif ( $dates['from'] ) { $args['date_created'] = '>=' . $bounds['from']; }
        elseif ( $dates['to'] ) { $args['date_created'] = '<=' . $bounds['to']; }
        $id = $input['orderId'] ?? '';
        if ( $id !== '' ) {
            if ( ! is_scalar( $id ) || ! preg_match( '/^[1-9][0-9]*$/', (string) $id ) ) { throw new InvalidArgumentException( 'Enter the numeric order ID.' ); }
            $args['post__in'] = array( absint( $id ) );
        }
        $result = wc_get_orders( $args );
        return array(
            'items' => array_map( function ( $order ) {
                $date = $order->get_date_created();
                return array( 'id' => $order->get_id(), 'number' => $order->get_order_number(), 'status' => wc_get_order_status_name( $order->get_status() ), 'date' => $date ? wp_date( get_option( 'date_format' ), $date->getTimestamp(), wp_timezone() ) : '' );
            }, $result->orders ),
            'total' => (int) $result->total, 'pages' => (int) $result->max_num_pages,
            'statuses' => $statuses, 'timezone' => wp_timezone_string(),
        );
    }
    public static function bulk_preview( $ids ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { throw new RuntimeException( 'Not allowed.' ); }
        self::orders( $ids );
        return array( 'url' => self::url( $ids ) );
    }
    public static function ids( $ids ) {
        if ( is_string( $ids ) ) { $ids = explode( ',', $ids ); }
        if ( ! is_array( $ids ) || count( $ids ) > 100 ) { throw new InvalidArgumentException( 'Select between 1 and 100 orders per print batch.' ); }
        $ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ); sort( $ids, SORT_NUMERIC );
        if ( ! $ids ) { throw new InvalidArgumentException( 'Choose at least one order.' ); }
        return $ids;
    }
    public static function orders( $ids ) {
        $orders = array();
        foreach ( self::ids( $ids ) as $id ) {
            $o = wc_get_order( $id );
            if ( ! $o || $o->get_type() !== 'shop_order' || $o->get_status() === 'trash' ) { throw new InvalidArgumentException( 'An order in this batch is no longer available. Return to the order list and select it again.' ); }
            $orders[] = $o;
        }
        return $orders;
    }
    public static function nonce_action( $ids ) { return 'scanely_order_print_' . hash( 'sha256', implode( ',', self::ids( $ids ) ) ); }
    public static function url( $ids ) {
        $ids = self::ids( $ids );
        return add_query_arg( array( 'action' => 'scanely_order_print', 'orders' => rawurlencode( implode( ',', $ids ) ), '_wpnonce' => wp_create_nonce( self::nonce_action( $ids ) ) ), admin_url( 'admin-post.php' ) );
    }
    // Reads the two request fields the print endpoints use, sanitized; everything else in the request is ignored.
    private static function input( $source ) {
        $input = array();
        foreach ( array( 'orders', '_wpnonce' ) as $key ) { $input[ $key ] = isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? sanitize_text_field( wp_unslash( $source[ $key ] ) ) : ''; }
        return $input;
    }
    private static function authorized( $input ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { throw new RuntimeException( 'Not allowed.' ); }
        $ids = self::ids( $input['orders'] );
        if ( $input['_wpnonce'] === '' || ! wp_verify_nonce( $input['_wpnonce'], self::nonce_action( $ids ) ) ) { throw new RuntimeException( 'This print session expired. Open it again from the order list.' ); }
        return self::orders( $ids );
    }
    public static function prepared() {
        try {
            $orders = self::authorized( self::input( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorized() verifies the print nonce.
            foreach ( $orders as $order ) { Scanely_Order_Analytics::enroll( $order ); }
            wp_send_json_success( array( 'prepared' => count( $orders ) ) );
        } catch ( Exception $e ) { wp_send_json_error( array( 'message' => $e->getMessage() ), 403 ); }
    }
    public static function page() {
        try { $orders = self::authorized( self::input( $_GET ) ); } catch ( Exception $e ) { wp_die( esc_html( $e->getMessage() ), '', array( 'response' => 403 ) ); } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authorized() verifies the print nonce.
        nocache_headers(); header( 'Cache-Control: private, no-store, max-age=0' ); header( 'Referrer-Policy: no-referrer' ); header( 'X-Robots-Tag: noindex, nofollow' ); header( 'X-Frame-Options: DENY' );
        self::document( $orders );
        exit;
    }
    private static function enqueue_print() {
        $base = SCANELY_QR_PLUGIN_URL . 'assets/';
        wp_register_style( 'scanely-order-print', $base . 'order-print.css', array(), SCANELY_QR_VERSION );
        wp_register_script( 'scanely-print-qr', $base . 'vendor/qr.js', array(), SCANELY_QR_VERSION, true );
        wp_register_script( 'scanely-print-jspdf', $base . 'vendor/jspdf.umd.min.js', array(), SCANELY_QR_VERSION, true );
        wp_register_script( 'scanely-print-tools', $base . 'tools.js', array( 'scanely-print-qr', 'scanely-print-jspdf' ), SCANELY_QR_VERSION, true );
        wp_register_script( 'scanely-order-print', $base . 'order-print.js', array( 'scanely-print-tools' ), SCANELY_QR_VERSION, true );
        wp_enqueue_style( 'scanely-order-print' );
        wp_enqueue_script( 'scanely-order-print' );
    }
    public static function document( $orders ) {
        self::enqueue_print();
        $ids = array_map( function ( $o ) { return $o->get_id(); }, $orders );
        $items = array_map( function ( $o ) { return array( 'id' => $o->get_id(), 'name' => 'Order #' . $o->get_order_number(), 'url' => Scanely_Order_Access::url( $o, 'package-insert' ), 'mode' => 'static' ); }, $orders );
        $settings = Scanely_Order_Documents::settings();
        echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Print order QR — Scanely</title>';
        wp_print_styles( array( 'scanely-order-print' ) );
        echo '</head><body><header><a class="brand" href="' . esc_url( admin_url( 'admin.php?page=scanely-qr-commerce' ) ) . '">scanely <span>Order print studio</span></a><h1>Ready for the package.</h1><p>' . count( $orders ) . ' selected orders. No invoice plugin required.</p><div class="controls"><label>Format<select id="sc-print-format"><option value="insert">Package insert · 4 × 6 in</option><option value="letter">QR labels · US Letter · 10/page</option><option value="a4">QR labels · A4 · 10/page</option></select></label><button id="sc-print-pdf">Download PDF</button><button id="sc-print-browser" class="secondary">Print</button></div><p id="sc-print-status" role="status">Print at 100% / actual size. Preview does not use the tracked-order allowance.</p><p class="note">QR opens the customer’s order after verification. Only the order number is printed; customer details stay off the insert.</p></header><main id="sc-print-pages" class="insert">';
        foreach ( $orders as $order ) {
            echo '<article class="print-card"><div class="store">' . esc_html( get_bloginfo( 'name' ) ) . '</div><div class="copy"><span class="eyebrow">Thank you for your order</span><h2>Order #' . esc_html( $order->get_order_number() ) . '</h2></div><div class="qr">' . Scanely_Render::svg( Scanely_Order_Access::url( $order, 'package-insert' ), '#000000', '#ffffff' ) . '</div><p class="caption">' . esc_html( $settings['caption'] ) . '</p><p class="helper">Open your camera and point it at the code.</p></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- local generated SVG only.
        }
        $config = array( 'items' => $items, 'caption' => $settings['caption'], 'store' => get_bloginfo( 'name' ), 'ajax' => admin_url( 'admin-ajax.php' ), 'orders' => implode( ',', $ids ), 'nonce' => wp_create_nonce( self::nonce_action( $ids ) ), 'assets' => SCANELY_QR_PLUGIN_URL . 'assets/' );
        echo '</main><script type="application/json" id="scanely-print-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
        wp_print_scripts( array( 'scanely-order-print' ) );
        echo '</body></html>';
    }
}
