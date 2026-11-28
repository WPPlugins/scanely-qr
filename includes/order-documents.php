<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Order_Documents {
    public static function boot() {
        add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email' ), 20, 4 );
        add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'details' ) );
        add_action( 'wpo_wcpdf_after_order_details', array( __CLASS__, 'pdf' ), 20, 2 );
        add_action( 'admin_post_scanely_document_qr', array( __CLASS__, 'image' ) );
        add_action( 'admin_post_nopriv_scanely_document_qr', array( __CLASS__, 'image' ) );
        add_action( 'admin_post_scanely_document_preview', array( __CLASS__, 'preview' ) );
    }
    public static function surfaces() { return array( 'invoice', 'packing-slip', 'email', 'order-page', 'order-confirmation', 'package-insert' ); }
    public static function settings() {
        $stored = get_option( 'scanely_qr_commerce_settings', array() );
        return wp_parse_args( $stored, array( 'thankYou' => ( $stored['orderPage'] ?? ( get_option( 'scanely_qr_wc_order_page_qr' ) === '1' ) ), 'buyAgain' => true, 'reviews' => true, 'productHelp' => true, 'helpUrl' => '', 'invoice' => false, 'packingSlip' => false, 'email' => get_option( 'scanely_qr_wc_email_qr' ) === '1', 'orderPage' => get_option( 'scanely_qr_wc_order_page_qr' ) === '1', 'analytics' => false, 'caption' => 'Scan to view your order', 'sizeMm' => 32, 'emailTypes' => array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' ) ) );
    }
    public static function save( $data, $validate_fields = null ) {
        // Guided setup preserves optional integrations it does not configure.
        $check = function ( $key ) use ( $validate_fields ) { return $validate_fields === null || in_array( $key, $validate_fields, true ); };
        $allowed_emails = array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_on_hold_order' );
        if ( $check( 'analytics' ) && ! empty( $data['analytics'] ) && ! Scanely_Connection::native() ) { throw new RuntimeException( 'Connect Scanely with the account button to enable order analytics on Free or any paid plan.' ); }
        if ( ( ( $check( 'invoice' ) && ! empty( $data['invoice'] ) ) || ( $check( 'packingSlip' ) && ! empty( $data['packingSlip'] ) ) || ( $check( 'email' ) && ! empty( $data['email'] ) ) ) && ! extension_loaded( 'gd' ) ) { throw new RuntimeException( 'PHP GD is required for QR images in emails and PDFs. Ask your host to enable it.' ); }
        if ( ( ( $check( 'invoice' ) && ! empty( $data['invoice'] ) ) || ( $check( 'packingSlip' ) && ! empty( $data['packingSlip'] ) ) ) && ! function_exists( 'wcpdf_get_document' ) ) { throw new RuntimeException( 'Activate PDF Invoices & Packing Slips for WooCommerce by WP Overnight first.' ); }
        $settings = array( 'helpUrl' => Scanely_Order_Actions::help_url( $data['helpUrl'] ?? '' ), 'caption' => mb_substr( sanitize_text_field( $data['caption'] ?? '' ), 0, 100 ) ?: 'Scan to view your order', 'sizeMm' => in_array( (int) ( $data['sizeMm'] ?? 0 ), array( 25, 32, 40 ), true ) ? (int) $data['sizeMm'] : 32, 'emailTypes' => array_values( array_intersect( $allowed_emails, (array) ( $data['emailTypes'] ?? array() ) ) ) );
        foreach ( array( 'invoice', 'packingSlip', 'email', 'orderPage', 'thankYou', 'analytics', 'buyAgain', 'reviews', 'productHelp' ) as $key ) { $settings[$key] = ! empty( $data[$key] ); }
        update_option( 'scanely_qr_commerce_settings', $settings, false );
        if ( ! $settings['analytics'] ) { wp_unschedule_hook( 'scanely_qr_commerce_sync' ); }
        else { Scanely_Order_Analytics::schedule(); }
        return $settings;
    }
    public static function png( $url ) {
        if ( ! extension_loaded( 'gd' ) ) { return ''; }
        $options = new \chillerlan\QRCode\QROptions( array( 'outputType' => \chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG, 'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M, 'scale' => 6, 'outputBase64' => false, 'addQuietzone' => true, 'quietzoneSize' => 4 ) );
        return ( new \chillerlan\QRCode\QRCode( $options ) )->render( $url );
    }
    public static function block( $order, $surface, $inline = true ) {
        $settings = self::settings(); $url = Scanely_Order_Access::url( $order, $surface );
        $image = '';
        try {
            if ( $inline ) { $png = self::png( $url ); $image = $png ? 'data:image/png;base64,' . base64_encode( $png ) : ''; }
            elseif ( extension_loaded( 'gd' ) ) { $image = add_query_arg( array( 'action' => 'scanely_document_qr', 'order' => $order->get_id(), 'surface' => rawurlencode( $surface ), 'token' => rawurlencode( Scanely_Order_Access::token( $order, $surface ) ) ), admin_url( 'admin-post.php' ) ); }
        } catch ( Exception $e ) { $image = ''; }
        $size = (int) $settings['sizeMm'];
        return '<div class="scanely-order-qr" style="margin:18px 0;padding:12px 0;text-align:center;page-break-inside:avoid;break-inside:avoid">' . ( $image ? '<img src="' . esc_attr( $image ) . '" alt="QR code to view your order" width="160" height="160" style="width:' . $size . 'mm;height:' . $size . 'mm;display:inline-block;margin:0;padding:0;vertical-align:middle" />' : '' ) . '<p style="margin:6px 0;font-size:11px">' . esc_html( $settings['caption'] ) . '</p><a href="' . esc_url( $url ) . '" style="font-size:10px">View your order</a></div>';
    }
    public static function email( $order, $admin, $plain, $email ) {
        $s = self::settings();
        if ( $admin || ! $order || ! $s['email'] || ! in_array( $email->id ?? '', $s['emailTypes'], true ) ) { return; }
        if ( empty( $GLOBALS['scanely_document_preview'] ) ) { Scanely_Order_Analytics::enroll( $order ); }
        if ( $plain ) { echo "\nView your order: " . esc_url_raw( Scanely_Order_Access::url( $order, 'email' ) ) . "\n"; return; }
        echo self::block( $order, 'email', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in block.
    }
    public static function details( $order ) {
        $surface = $GLOBALS['scanely_preview_surface'] ?? ( is_order_received_page() ? 'order-confirmation' : 'order-page' );
        if ( ! $order || ! self::settings()[ $surface === 'order-confirmation' ? 'thankYou' : 'orderPage' ] ) { return; }
        if ( empty( $GLOBALS['scanely_document_preview'] ) ) { Scanely_Order_Analytics::enroll( $order ); }
        echo self::block( $order, $surface ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    public static function pdf( $type, $order ) {
        $s = self::settings();
        if ( ! $order || ! ( ( $type === 'invoice' && $s['invoice'] ) || ( $type === 'packing-slip' && $s['packingSlip'] ) ) ) { return; }
        // Preview is explicit and does not enroll an order or call a remote service.
        if ( empty( $GLOBALS['scanely_document_preview'] ) ) { Scanely_Order_Analytics::enroll( $order ); }
        echo self::block( $order, $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    public static function image() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- HMAC token authenticates the document QR image.
        $surface = sanitize_key( wp_unslash( $_GET['surface'] ?? '' ) ); $order = wc_get_order( absint( wp_unslash( $_GET['order'] ?? 0 ) ) );
        if ( ! $order || ! Scanely_Order_Access::valid( $order, $surface, sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) ) ) ) { status_header( 404 ); exit; }
        nocache_headers(); header( 'Content-Type: image/png' ); header( 'X-Content-Type-Options: nosniff' ); header( 'Referrer-Policy: no-referrer' );
        try {
            $png = self::png( Scanely_Order_Access::url( $order, $surface ) );
            if ( ! $png ) { status_header( 503 ); }
            else { echo $png; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PNG image bytes.
        } catch ( Exception $e ) { status_header( 503 ); }
        exit;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
    public static function preview_url( $id, $type ) { return add_query_arg( array( 'action' => 'scanely_document_preview', 'order' => absint( $id ), 'type' => rawurlencode( $type ), '_wpnonce' => wp_create_nonce( 'scanely_preview_' . absint( $id ) ) ), admin_url( 'admin-post.php' ) ); }
    public static function preview() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Not allowed.', '', array( 'response' => 403 ) ); }
        $id = absint( $_GET['order'] ?? 0 ); check_admin_referer( 'scanely_preview_' . $id );
        $order = wc_get_order( $id ); $type = sanitize_key( $_GET['type'] ?? '' );
        if ( $order && in_array( $type, array( 'email', 'order-page', 'order-confirmation' ), true ) ) { self::native_preview( $order, $type ); exit; }
        if ( ! $order || ! in_array( $type, array( 'invoice', 'packing-slip' ), true ) || ! function_exists( 'wcpdf_get_document' ) ) { wp_die( 'Choose an existing order and activate WP Overnight.' ); }
        $GLOBALS['scanely_document_preview'] = true;
        // Do not initialize a real invoice number or write document metadata in preview.
        $document = wcpdf_get_document( $type, $order, false );
        if ( ! $document ) { wp_die( 'This document is unavailable. Enable it in WP Overnight settings and check its allowed order statuses.' ); }
        nocache_headers(); header( 'Referrer-Policy: no-referrer' );
        header( 'Content-Type: application/pdf' ); header( 'Content-Disposition: inline; filename="scanely-preview.pdf"' );
        echo $document->preview_pdf(); exit; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    public static function native_preview( $order, $type ) {
        $GLOBALS['scanely_document_preview'] = true;
        $GLOBALS['scanely_preview_surface'] = $type;
        if ( ! headers_sent() ) { nocache_headers(); header( 'Cache-Control: private, no-store, max-age=0' ); header( 'Referrer-Policy: no-referrer' ); header( 'X-Robots-Tag: noindex, nofollow' ); header( 'X-Frame-Options: DENY' ); }
        if ( $type === 'email' ) {
            $id = sanitize_key( wp_unslash( $_GET['email_type'] ?? 'customer_processing_order' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preview() already verified the admin nonce.
            $allowed = array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_on_hold_order' );
            foreach ( WC()->mailer()->get_emails() as $email ) {
                if ( in_array( $id, $allowed, true ) && $email->id === $id ) {
                    $email->object = $order; $email->recipient = $order->get_billing_email();
                    $email->placeholders['{order_number}'] = $order->get_order_number();
                    $email->placeholders['{order_date}'] = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
                    echo $email->style_inline( $email->get_content_html() ); return; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce template.
                }
            }
            wp_die( 'Select a supported order email.' );
        }
        $html = '<p class="eyebrow">Administrator preview</p><h1>' . ( $type === 'order-confirmation' ? 'Order confirmation' : 'My account · Order details' ) . '</h1><p>Saved QR placement, rendered with the WooCommerce order template. Your theme controls the live page.</p>';
        $html .= wc_get_template_html( 'order/order-details.php', array( 'order_id' => $order->get_id() ) );
        Scanely_Order_Access::shell( $html );
    }
    public static function admin_data() {
        return array( 'ordersUrl' => admin_url( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order' ), 'settings' => self::settings(), 'integration' => function_exists( 'wcpdf_get_document' ), 'gd' => extension_loaded( 'gd' ), 'queue' => Scanely_Order_Analytics::status() );
    }
}
