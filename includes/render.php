<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Render {
    public static function register() {
        add_shortcode( 'scanely_qr', array( __CLASS__, 'shortcode' ) );
        wp_register_script( 'scanely-qr-renderer', SCANELY_QR_PLUGIN_URL . 'assets/vendor/qr.js', array(), SCANELY_QR_VERSION, true );
        wp_register_script( 'scanely-qr-block', SCANELY_QR_PLUGIN_URL . 'assets/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'scanely-qr-renderer' ), SCANELY_QR_VERSION, true );
        wp_localize_script( 'scanely-qr-block', 'ScanelyBlock', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'scanely_lookup' ) ) );
        register_block_type( SCANELY_QR_PLUGIN_DIR . 'blocks/qr', array( 'editor_script' => 'scanely-qr-block', 'render_callback' => array( __CLASS__, 'block' ) ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
    }
    public static function svg( $url, $fg = '#171717', $bg = '#ffffff' ) {
        // php-qrcode 5 colours every module type through moduleValues (markupDark/markupLight are gone).
        $values = array();
        foreach ( \chillerlan\QRCode\Output\QROutputInterface::DEFAULT_MODULE_VALUES as $type => $dark ) { $values[ $type ] = $dark ? $fg : $bg; }
        $options = new \chillerlan\QRCode\QROptions( array( 'outputType' => \chillerlan\QRCode\Output\QROutputInterface::MARKUP_SVG, 'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M, 'moduleValues' => $values, 'svgDefs' => '', 'addQuietzone' => true, 'quietzoneSize' => 4, 'outputBase64' => false ) );
        return ( new \chillerlan\QRCode\QRCode( $options ) )->render( $url );
    }
    public static function shortcode( $atts ) {
        $a = shortcode_atts( array( 'id' => 0, 'url' => home_url(), 'size' => get_option( 'scanely_qr_size', 256 ), 'fg' => get_option( 'scanely_qr_fg_color', '#171717' ), 'bg' => get_option( 'scanely_qr_bg_color', '#ffffff' ), 'text' => '' ), $atts, 'scanely_qr' );
        try {
            if ( $a['id'] ) {
                $record = Scanely_Library::get( absint( $a['id'] ) );
                if ( $record['mode'] === 'dynamic' && empty( $record['shortUrl'] ) ) { return ''; }
                $a = array_merge( $a, $record, array( 'url' => $record['mode'] === 'dynamic' ? $record['shortUrl'] : $record['url'] ) );
            }
            $url = Scanely_Model::url( $a['url'] ); $size = max( 64, min( 2048, absint( $a['size'] ) ) );
            $svg = self::svg( $url, Scanely_Model::color( $a['fg'], '#171717' ), Scanely_Model::color( $a['bg'], '#ffffff' ) );
            $html = '<figure class="scanely-qr-embed" style="margin:16px 0;text-align:center"><img style="max-width:100%;height:auto" width="' . $size . '" height="' . $size . '" src="data:image/svg+xml;base64,' . base64_encode( $svg ) . '" alt="' . esc_attr( $a['text'] ?: 'QR code' ) . '" />';
            if ( $a['text'] ) { $html .= '<figcaption>' . esc_html( $a['text'] ) . '</figcaption>'; }
            if ( get_option( 'scanely_qr_show_branding', '0' ) === '1' ) { $html .= '<small><a href="https://scanely.io?ref=wp-plugin" rel="noopener">Powered by Scanely</a></small>'; }
            return $html . '</figure>';
        } catch ( Exception $e ) { return current_user_can( 'edit_posts' ) ? '<p>' . esc_html( $e->getMessage() ) . '</p>' : ''; }
    }
    public static function block( $attributes, $content, $block ) {
        if ( ( $attributes['source'] ?? 'current' ) === 'current' ) {
            $id = $block->context['postId'] ?? get_the_ID();
            if ( ! $id || get_post_status( $id ) !== 'publish' || get_post_field( 'post_password', $id ) ) { return ''; }
            $attributes['url'] = get_permalink( $id );
        } elseif ( ( $attributes['source'] ?? '' ) === 'media' ) {
            $id = absint( $attributes['sourceId'] ?? 0 );
            if ( get_post_mime_type( $id ) !== 'application/pdf' ) { return ''; }
            $parent = wp_get_post_parent_id( $id );
            if ( $parent && ( get_post_status( $parent ) !== 'publish' || get_post_field( 'post_password', $parent ) ) ) { return ''; }
            $attributes['url'] = wp_get_attachment_url( $id );
        }
        return self::shortcode( $attributes );
    }
    public static function meta_boxes() {
        foreach ( array( 'post', 'page', 'product' ) as $type ) {
            if ( post_type_exists( $type ) ) { add_meta_box( 'scanely-qr-post', 'Scanely QR', array( __CLASS__, 'meta_box' ), $type, 'side' ); }
        }
    }
    public static function meta_box( $post ) {
        if ( $post->post_status !== 'publish' || $post->post_password ) { echo '<p>' . esc_html__( 'Publish this content publicly to create its QR code.', 'scanely-qr' ) . '</p>'; return; }
        echo self::shortcode( array( 'url' => get_permalink( $post ), 'size' => 160 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode returns escaped HTML including a data-URI SVG.
        echo '<p>' . esc_html__( 'Static preview. Save a code to choose print size, export SVG or connect tracking.', 'scanely-qr' ) . '</p>';
        if ( current_user_can( 'manage_options' ) ) {
            echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=scanely-qr-create&source=' . $post->post_type . '&source_id=' . $post->ID ) ) . '">' . esc_html__( 'Create and export QR', 'scanely-qr' ) . '</a>';
        }
    }
}
