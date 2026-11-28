<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Guided setup reuses the library and Commerce settings contracts. */
final class Scanely_Onboarding {
    public static function state() {
        return wp_parse_args( get_option( 'scanely_qr_onboarding', array() ), array(
            'step' => 1, 'goal' => 'content', 'dismissed' => false, 'completed' => false,
            'qrId' => 0, 'orderConfigured' => false,
        ) );
    }
    private static function store( $state ) {
        update_option( 'scanely_qr_onboarding', $state, false );
        return $state;
    }
    private static function authorize( $commerce = false ) {
        if ( ! current_user_can( 'manage_options' ) || ( $commerce && ! current_user_can( 'manage_woocommerce' ) ) ) {
            throw new RuntimeException( 'You do not have permission to configure Scanely.' );
        }
        if ( $commerce && ! class_exists( 'WooCommerce' ) ) { throw new RuntimeException( 'Activate WooCommerce first.' ); }
    }
    public static function progress( $data ) {
        self::authorize(); $state = self::state();
        if ( isset( $data['goal'] ) ) {
            if ( ! in_array( $data['goal'], array( 'content', 'orders' ), true ) ) { throw new InvalidArgumentException( 'Choose a setup path.' ); }
            if ( $data['goal'] === 'orders' ) { self::authorize( true ); }
            if ( $state['goal'] !== $data['goal'] ) { $state['completed'] = false; }
            $state['goal'] = $data['goal'];
        }
        if ( isset( $data['step'] ) ) { $state['step'] = min( 3, max( 1, absint( $data['step'] ) ) ); }
        if ( isset( $data['dismissed'] ) ) { $state['dismissed'] = $data['dismissed'] === true; }
        return self::store( $state );
    }
    public static function qr( $data ) {
        self::authorize(); $state = self::state();
        $id = get_post_type( $state['qrId'] ) === 'scanely_qr' ? $state['qrId'] : 0;
        // Keep the same local draft when a remote create response is lost. The content source goes through the model:
        // for a page, post, product or PDF the destination is resolved by WordPress, never taken from the request.
        $result = Scanely_Library::save( array_merge( $data, array( 'id' => $id ) ) );
        $state['qrId'] = $result['record']['id']; $state['goal'] = 'content';
        if ( $result['saved'] ) { $state['step'] = 3; }
        $result['onboarding'] = self::store( $state );
        return $result;
    }
    public static function orders( $data ) {
        self::authorize( true );
        $settings = Scanely_Order_Documents::settings(); $changed = array();
        // Do not overwrite invoice, appearance, customer-action or email-type settings.
        foreach ( array( 'email', 'thankYou', 'orderPage', 'analytics' ) as $key ) {
            if ( array_key_exists( $key, $data ) ) { $settings[$key] = $data[$key] === true; $changed[] = $key; }
        }
        if ( $settings['email'] && empty( $settings['emailTypes'] ) ) {
            throw new InvalidArgumentException( 'Choose at least one customer email type in WooCommerce settings first.' );
        }
        Scanely_Order_Documents::save( $settings, $changed );
        $state = self::state(); $state['goal'] = 'orders'; $state['orderConfigured'] = true; $state['step'] = 3;
        return self::store( $state );
    }
    public static function complete() {
        self::authorize(); $state = self::state();
        if ( $state['goal'] === 'orders' ) {
            self::authorize( true );
            if ( ! $state['orderConfigured'] ) { throw new RuntimeException( 'Save your WooCommerce setup first.' ); }
        } else {
            $qr = Scanely_Library::get( absint( $state['qrId'] ) );
            if ( ! empty( $qr['pending'] ) || ! empty( $qr['error'] ) ) { throw new RuntimeException( 'Finish saving your QR before completing setup.' ); }
        }
        $state['completed'] = true; $state['dismissed'] = false; $state['step'] = 3;
        return self::store( $state );
    }
}
