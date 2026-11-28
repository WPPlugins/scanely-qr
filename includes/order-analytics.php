<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom order-sync tables are not WP cache groups.
final class Scanely_Order_Analytics {
    public static function boot() {
        add_action( 'init', array( __CLASS__, 'install' ) );
        add_action( 'scanely_qr_commerce_sync', array( __CLASS__, 'flush' ) );
    }
    public static function tables() { global $wpdb; return array( $wpdb->prefix . 'scanely_order_sync', $wpdb->prefix . 'scanely_order_events' ); }
    public static function install() {
        if ( get_option( 'scanely_qr_commerce_schema' ) === '1' ) { return; }
        global $wpdb; list( $orders, $events ) = self::tables();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE $orders (
            order_id bigint(20) unsigned NOT NULL,
            reference varchar(64) NOT NULL,
            scope varchar(64) NOT NULL,
            state varchar(20) NOT NULL DEFAULT 'pending',
            attempts int NOT NULL DEFAULT 0,
            next_attempt datetime NOT NULL,
            last_error varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY  (order_id),
            KEY pending (scope,next_attempt)
        ) $charset;" );
        dbDelta( "CREATE TABLE $events (
            id varchar(64) NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            scope varchar(64) NOT NULL,
            surface varchar(20) NOT NULL,
            occurred_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY order_events (order_id,scope),
            KEY expiry (occurred_at)
        ) $charset;" );
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders ) ) ) === $orders && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $events ) ) ) === $events ) { update_option( 'scanely_qr_commerce_schema', '1', false ); }
    }
    public static function enabled() { return Scanely_Connection::native() && ! empty( Scanely_Order_Documents::settings()['analytics'] ); }
    public static function scope() { return hash( 'sha256', Scanely_API::scope() . ':' . untrailingslashit( site_url() ) ); }
    public static function reference( $order ) { return hash_hmac( 'sha256', 'commerce-order:' . $order->get_id(), wp_salt( 'secure_auth' ) ); }
    public static function schedule() {
        if ( ! wp_next_scheduled( 'scanely_qr_commerce_sync' ) ) { wp_schedule_single_event( time() + 60, 'scanely_qr_commerce_sync' ); }
    }
    public static function enroll( $order ) {
        if ( ! self::enabled() || ! $order || ! $order->get_id() ) { return; }
        self::install(); global $wpdb; list( $table ) = self::tables(); $scope = self::scope();
        $existing = $wpdb->get_row( $wpdb->prepare( 'SELECT scope FROM %i WHERE order_id=%d', $table, $order->get_id() ) );
        if ( ! $existing || $existing->scope !== $scope ) {
            $wpdb->replace( $table, array( 'order_id' => $order->get_id(), 'reference' => self::reference( $order ), 'scope' => $scope, 'state' => 'pending', 'next_attempt' => gmdate( 'Y-m-d H:i:s' ) ) );
        }
        self::schedule();
    }
    public static function visit( $order, $surface, $event_key ) {
        if ( ! self::enabled() || ! in_array( $surface, Scanely_Order_Documents::surfaces(), true ) || ! preg_match( '/^[a-f0-9]{64}$/', $event_key ) ) { return; }
        self::enroll( $order ); global $wpdb; list( $table, $events ) = self::tables();
        // A duplicate browser retry keeps the same id. No cookie, IP or customer data enters this queue.
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%s', $events, $event_key ) ) ) {
            $wpdb->insert( $events, array( 'id' => $event_key, 'order_id' => $order->get_id(), 'scope' => self::scope(), 'surface' => $surface, 'occurred_at' => gmdate( 'Y-m-d H:i:s' ) ) );
        }
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_attempt=%s WHERE order_id=%d AND state=%s', $table, gmdate( 'Y-m-d H:i:s' ), $order->get_id(), 'tracked' ) );
        self::schedule();
    }
    public static function flush( $force = false ) {
        if ( ! self::enabled() ) { return array( 'synced' => 0 ); }
        self::install(); global $wpdb; list( $table, $events ) = self::tables();
        $lock = 'scanely_qr_commerce_lock';
        $expires = (int) get_option( $lock );
        if ( $expires && $expires < time() ) { delete_option( $lock ); }
        if ( ! add_option( $lock, time() + 180, '', false ) ) { return array( 'synced' => 0, 'busy' => true ); }
        try {
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE occurred_at<%s', $events, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
            $scope = self::scope();
            if ( $force ) {
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT o.* FROM %i o WHERE o.scope=%s AND (o.state<>%s OR EXISTS(SELECT 1 FROM %i e WHERE e.order_id=o.order_id AND e.scope=o.scope)) ORDER BY o.next_attempt,o.order_id LIMIT 20', $table, $scope, 'tracked', $events ), ARRAY_A );
            } else {
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT o.* FROM %i o WHERE o.scope=%s AND o.next_attempt<=%s AND (o.state<>%s OR EXISTS(SELECT 1 FROM %i e WHERE e.order_id=o.order_id AND e.scope=o.scope)) ORDER BY o.next_attempt,o.order_id LIMIT 20', $table, $scope, gmdate( 'Y-m-d H:i:s' ), 'tracked', $events ), ARRAY_A );
            }
            if ( ! $rows ) { return array( 'synced' => 0 ); }
            $payload = array();
            foreach ( $rows as $row ) {
                $pending = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id=%d AND scope=%s ORDER BY occurred_at LIMIT 10', $events, $row['order_id'], $scope ), ARRAY_A );
                $payload[] = array( 'key' => $row['reference'], 'events' => array_map( function ( $event ) { return array( 'key' => $event['id'], 'surface' => $event['surface'], 'at' => str_replace( ' ', 'T', $event['occurred_at'] ) . 'Z' ); }, $pending ) );
            }
            $result = Scanely_API::request( 'POST', '/integrations/wordpress/commerce/sync', array( 'orders' => $payload ) );
            $response = array(); foreach ( $result['items'] ?? array() as $item ) { $response[$item['key']] = $item; }
            foreach ( $rows as $row ) {
                $item = $response[$row['reference']] ?? null;
                if ( ! is_array( $item ) || ! isset( $item['tracked'] ) ) { throw new RuntimeException( 'Incomplete order sync response. The queue will retry.' ); }
                $wpdb->update( $table, array( 'state' => $item['tracked'] ? 'tracked' : 'limit', 'attempts' => 0, 'last_error' => $item['tracked'] ? '' : 'Monthly order allowance reached. Order access still works.', 'next_attempt' => gmdate( 'Y-m-d H:i:s', time() + ( $item['tracked'] ? 0 : DAY_IN_SECONDS ) ) ), array( 'order_id' => $row['order_id'], 'scope' => $scope ) );
                foreach ( $item['acceptedEvents'] ?? array() as $id ) { $wpdb->delete( $events, array( 'id' => $id, 'scope' => $scope ) ); }
            }
            update_option( 'scanely_qr_commerce_usage', $result['usage'] ?? array(), false );
            update_option( 'scanely_qr_commerce_last_sync', gmdate( 'c' ), false );
            delete_option( 'scanely_qr_commerce_error' );
            return array( 'synced' => count( $rows ) );
        } catch ( Exception $e ) {
            foreach ( $rows ?? array() as $row ) {
                $attempts = min( 20, (int) $row['attempts'] + 1 );
                $wpdb->update( $table, array( 'state' => $row['state'] === 'tracked' ? 'tracked' : 'error', 'attempts' => $attempts, 'next_attempt' => gmdate( 'Y-m-d H:i:s', time() + min( 86400, 60 * pow( 2, min( $attempts, 10 ) ) ) ), 'last_error' => substr( $e->getMessage(), 0, 255 ) ), array( 'order_id' => $row['order_id'], 'scope' => $scope ) );
            }
            update_option( 'scanely_qr_commerce_error', $e->getMessage(), false );
            return array( 'synced' => 0, 'error' => $e->getMessage() );
        } finally {
            delete_option( $lock );
            if ( $wpdb->get_var( $wpdb->prepare( 'SELECT o.order_id FROM %i o WHERE o.scope=%s AND (o.state<>%s OR EXISTS(SELECT 1 FROM %i e WHERE e.order_id=o.order_id AND e.scope=o.scope)) LIMIT 1', $table, self::scope(), 'tracked', $events ) ) ) { self::schedule(); }
        }
    }
    public static function status() {
        self::install(); global $wpdb; list( $table, $events ) = self::tables();
        return array( 'states' => $wpdb->get_results( $wpdb->prepare( 'SELECT state,COUNT(*) AS total FROM %i WHERE scope=%s GROUP BY state', $table, self::scope() ), ARRAY_A ), 'pendingEvents' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE scope=%s', $events, self::scope() ) ), 'lastSync' => get_option( 'scanely_qr_commerce_last_sync', '' ), 'error' => get_option( 'scanely_qr_commerce_error', '' ), 'usage' => get_option( 'scanely_qr_commerce_usage', null ) );
    }
}
