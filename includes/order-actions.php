<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Customer actions use WooCommerce products, review forms and cart validation. */
final class Scanely_Order_Actions {
    public static function boot() {
        add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_field' ) );
        add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
    }
    public static function product_field() {
        woocommerce_wp_text_input( array( 'id' => '_scanely_help_url', 'label' => 'Scanely product help URL', 'type' => 'url', 'desc_tip' => true, 'description' => 'Optional public instructions or support page shown to buyers opening their order QR. Variations inherit this link.' ) );
    }
    public static function save_product( $product ) {
        if ( ! isset( $_POST['_scanely_help_url'] ) || ! current_user_can( 'edit_post', $product->get_id() ) ) { return; }
        check_admin_referer( 'woocommerce_save_data', 'woocommerce_meta_nonce' );
        try { $url = self::help_url( sanitize_text_field( wp_unslash( $_POST['_scanely_help_url'] ) ) ); }
        catch ( Exception $e ) { WC_Admin_Meta_Boxes::add_error( $e->getMessage() ); return; }
        $product->update_meta_data( '_scanely_help_url', $url );
    }
    public static function help_url( $value ) {
        if ( ! is_string( $value ) ) { throw new InvalidArgumentException( 'Use a public HTTP or HTTPS help URL.' ); }
        $value = trim( $value ); if ( $value === '' ) { return ''; }
        if ( strlen( $value ) > 2048 || ! filter_var( $value, FILTER_VALIDATE_URL ) || ! in_array( strtolower( wp_parse_url( $value, PHP_URL_SCHEME ) ?? '' ), array( 'https', 'http' ), true ) || wp_parse_url( $value, PHP_URL_USER ) || wp_parse_url( $value, PHP_URL_PASS ) ) { throw new InvalidArgumentException( 'Use a public HTTP or HTTPS help URL without credentials.' ); }
        return esc_url_raw( $value );
    }
    public static function reorder_allowed( $order ) {
        return $order && ! empty( Scanely_Order_Documents::settings()['buyAgain'] ) && $order->has_status( apply_filters( 'woocommerce_valid_order_statuses_for_order_again', array( 'completed' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
    }
    public static function products( $order ) {
        $products = array();
        foreach ( $order->get_items() as $item ) {
            $product = wc_get_product( $item->get_product_id() );
            if ( ! $product || $product->get_status() !== 'publish' || ! $product->is_visible() ) { continue; }
            $products[$product->get_id()] = $product;
        }
        return array_values( $products );
    }
    public static function render( $order, $surface, $preview = false ) {
        $s = Scanely_Order_Documents::settings(); $products = self::products( $order ); $html = '';
        if ( self::reorder_allowed( $order ) && $products ) {
            $ticket = bin2hex( random_bytes( 16 ) );
            $html .= '<section class="order-actions"><h2>Buy again</h2><p>Add available items to your cart at today’s prices. Items already in your cart stay there. Review everything before checkout.</p>';
            if ( $preview || current_user_can( 'manage_woocommerce' ) ) { $html .= '<button class="button" disabled>Buy again · customer preview</button>'; }
            else { $html .= '<form method="post" action="' . esc_url( Scanely_Order_Access::url( $order, $surface ) ) . '"><input type="hidden" name="scanely_action" value="buy_again"><input type="hidden" name="ticket" value="' . esc_attr( $ticket ) . '">' . wp_nonce_field( 'scanely_reorder_' . Scanely_Order_Access::token( $order, $surface ) . '_' . $ticket, '_wpnonce', false, false ) . '<button class="button" type="submit">Buy again</button></form>'; }
            $html .= '</section>';
        }
        foreach ( $products as $product ) {
            $links = array(); $url = get_permalink( $product->get_id() );
            if ( $s['reviews'] && $order->has_status( 'completed' ) && wc_reviews_enabled() && $product->get_reviews_allowed() && comments_open( $product->get_id() ) ) { $links[] = '<a href="' . esc_url( $url . '#reviews' ) . '">Review product</a>'; }
            if ( $s['productHelp'] ) {
                $help = $product->get_meta( '_scanely_help_url' ) ?: ( $s['helpUrl'] ?: $url . '#tab-description' );
                try { $help = self::help_url( $help ); } catch ( Exception $e ) { $help = $url; }
                $links[] = '<a href="' . esc_url( $help ) . '">' . ( $product->get_meta( '_scanely_help_url' ) || $s['helpUrl'] ? 'Product help' : 'Product details' ) . '</a>';
            }
            if ( $links ) { $html .= '<section class="product-actions"><h3>' . esc_html( $product->get_name() ) . '</h3><div>' . implode( '', $links ) . '</div></section>'; }
        }
        return $html;
    }
    public static function add_again( $order, $ticket ) {
        if ( ! Scanely_Order_Access::verified( $order ) || current_user_can( 'manage_woocommerce' ) || ! self::reorder_allowed( $order ) ) { throw new RuntimeException( 'This order cannot be added to the cart. Sign in or verify your order again.' ); }
        if ( ! is_string( $ticket ) || ! preg_match( '/^[a-f0-9]{32}$/', $ticket ) ) { throw new InvalidArgumentException( 'Invalid reorder request.' ); }
        if ( ! WC()->cart || ! WC()->session ) { wc_load_cart(); }
        $done = WC()->session->get( 'scanely_reorders', array() ); $id = $order->get_id() . ':' . $ticket;
        if ( isset( $done[$id] ) ) { return $done[$id]; }
        $result = array( 'added' => 0, 'skipped' => 0 );
        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();
            $quantity = max( 0, $item->get_quantity() + $order->get_qty_refunded_for_item( $item->get_id() ) );
            if ( ! $product || ! $product->is_type( array( 'simple', 'variation' ) ) || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $quantity ) { $result['skipped']++; continue; }
            $product_id = $item->get_product_id(); $variation_id = $item->get_variation_id(); $variations = array();
            foreach ( $item->get_meta_data() as $meta ) {
                if ( taxonomy_is_product_attribute( $meta->key ) || meta_is_product_attribute( $meta->key, $meta->value, $product_id ) ) { $variations['attribute_' . sanitize_title( $meta->key )] = taxonomy_is_product_attribute( $meta->key ) ? sanitize_title( $meta->value ) : html_entity_decode( wc_clean( $meta->value ), ENT_QUOTES, get_bloginfo( 'charset' ) ); }
            }
            $cart_data = apply_filters( 'woocommerce_order_again_cart_item_data', array(), $item, $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
            if ( $product->is_sold_individually() ) { $quantity = 1; }
            try {
                if ( ! apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variations, $cart_data ) || ! WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variations, $cart_data ) ) { $result['skipped']++; continue; } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
                $result['added']++;
            } catch ( Exception $e ) { $result['skipped']++; }
        }
        WC()->cart->calculate_totals();
        $done[$id] = $result; WC()->session->set( 'scanely_reorders', array_slice( $done, -20, null, true ) );
        return $result;
    }
    public static function handle( $order, $surface, $token ) {
        $ticket = sanitize_text_field( wp_unslash( $_POST['ticket'] ?? '' ) ); $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! is_string( $ticket ) || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'scanely_reorder_' . $token . '_' . $ticket ) ) { throw new RuntimeException( 'This request expired. Reload the order and try again.' ); }
        $result = self::add_again( $order, $ticket );
        if ( $result['added'] ) { wc_add_notice( 'Available items were added to your cart. Review quantities and current prices before checkout.', 'success' ); }
        if ( $result['skipped'] ) { wc_add_notice( 'Some items could not be added. They may be unavailable, refunded, or require options on the product page.', 'notice' ); }
        if ( ! $result['added'] ) { throw new RuntimeException( 'No items could be added. Check current product availability or contact the store.' ); }
        wp_safe_redirect( wc_get_cart_url() ); exit;
    }
}
