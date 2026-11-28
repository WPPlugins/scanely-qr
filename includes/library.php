<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Library {
    public static function register() {
        register_post_type( 'scanely_qr', array( 'label' => 'Scanely QR codes', 'public' => false, 'show_ui' => false, 'rewrite' => false, 'supports' => array( 'title' ) ) );
        add_option( 'scanely_qr_site_id', wp_generate_uuid4(), '', false );
    }
    public static function get( $id ) {
        if ( get_post_type( $id ) !== 'scanely_qr' ) { throw new InvalidArgumentException( 'QR code not found.' ); }
        $data = get_post_meta( $id, '_scanely_data', true );
        if ( ! is_array( $data ) ) { throw new RuntimeException( 'QR data is unavailable.' ); }
        return array_merge( $data, array( 'id' => (int) $id ) );
    }
    public static function items( $page = 1, $search = '' ) {
        $query = new WP_Query( array( 'post_type' => 'scanely_qr', 'post_status' => 'publish', 'posts_per_page' => 30, 'paged' => max( 1, $page ), 's' => $search, 'orderby' => 'ID', 'order' => 'DESC' ) );
        return array( 'items' => array_map( function ( $post ) { return self::get( $post->ID ); }, $query->posts ), 'pages' => $query->max_num_pages, 'total' => $query->found_posts );
    }
    private static function fingerprint( $remote ) {
        return hash( 'sha256', wp_json_encode( array( $remote['destination_url'] ?? '', $remote['redirect_schedule'] ?? null, (bool) ( $remote['is_active'] ?? true ) ) ) );
    }
    public static function attach( $remote_id ) {
        if ( ! preg_match( '/^[a-f0-9-]{36}$/', $remote_id ) ) { throw new InvalidArgumentException( 'Choose an existing Scanely QR code.' ); }
        $remote = Scanely_API::request( 'GET', '/qr/' . rawurlencode( $remote_id ) );
        // Reuse an existing local association; importing never creates another SaaS QR.
        $page = 1;
        do {
            $list = self::items( $page++ );
            foreach ( $list['items'] as $item ) { if ( ( $item['remoteId'] ?? '' ) === $remote_id && ( $item['scope'] ?? '' ) === Scanely_API::scope() ) { return $item; } }
        } while ( $page <= $list['pages'] );
        $schedule = ! empty( $remote['redirect_schedule'] ) ? json_decode( $remote['redirect_schedule'], true ) : null;
        if ( ( $remote['type'] ?? 'url' ) !== 'url' || ! empty( $remote['schedule_url'] ) || ( $schedule && ( ( $schedule['mode'] ?? '' ) !== 'daily' || Scanely_Model::schedule_weekday_limited( $schedule ) ) ) || ! empty( $remote['routing_rules'] ) || ! empty( $remote['ab_testing_enabled'] ) ) {
            throw new RuntimeException( 'This code uses advanced routing, a weekday schedule or another content type. Manage it in Scanely. WordPress currently edits link codes and daily schedules.' );
        }
        $data = Scanely_Model::clean( array( 'name' => $remote['name'] ?: 'Scanely QR', 'source' => 'url', 'url' => $remote['destination_url'], 'mode' => 'dynamic', 'fg' => $remote['fg_color'] ?? '#171717', 'bg' => $remote['bg_color'] ?? '#ffffff', 'schedule' => $schedule, 'isActive' => ! empty( $remote['is_active'] ) ) );
        $id = wp_insert_post( array( 'post_type' => 'scanely_qr', 'post_status' => 'publish', 'post_title' => $data['name'] ), true );
        if ( is_wp_error( $id ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP_Error text is escaped when shown, not when thrown.
            throw new RuntimeException( $id->get_error_message() );
        }
        $data = array_merge( $data, array( 'id' => $id, 'remoteId' => $remote_id, 'shortUrl' => Scanely_Connection::app_url() . '/r/' . rawurlencode( $remote['slug'] ), 'apiTag' => $remote['campaign_tag'] ?? null, 'scope' => Scanely_API::scope(), 'remoteFingerprint' => self::fingerprint( $remote ), 'scanCount' => (int) ( $remote['scanCount'] ?? 0 ), 'checkedAt' => gmdate( 'c' ), 'pending' => false, 'error' => '' ) );
        update_post_meta( $id, '_scanely_data', $data );
        return $data;
    }
    public static function pull( $id ) {
        $data = self::get( $id );
        if ( empty( $data['remoteId'] ) || ( $data['scope'] ?? '' ) !== Scanely_API::scope() ) { throw new RuntimeException( 'Select the account and workspace that owns this code.' ); }
        $remote = Scanely_API::request( 'GET', '/qr/' . rawurlencode( $data['remoteId'] ) );
        if ( ! empty( $remote['type'] ) && $remote['type'] !== 'url' ) { throw new RuntimeException( 'This remote code now uses another type. Manage it in Scanely.' ); }
        $schedule = ! empty( $remote['redirect_schedule'] ) ? json_decode( $remote['redirect_schedule'], true ) : null;
        if ( $schedule && ( $schedule['mode'] ?? '' ) !== 'daily' ) { throw new RuntimeException( 'This code uses a one-time schedule. Manage it in Scanely before editing it here.' ); }
        if ( Scanely_Model::schedule_weekday_limited( $schedule ) ) { throw new RuntimeException( 'This schedule limits days of the week. Manage it in Scanely before editing it here.' ); }
        if ( $data['url'] !== $remote['destination_url'] ) { $data['source'] = 'url'; $data['sourceId'] = 0; }
        $data['url'] = $remote['destination_url']; $data['schedule'] = $schedule; $data['isActive'] = ! empty( $remote['is_active'] );
        $data['remoteFingerprint'] = self::fingerprint( $remote ); $data['pending'] = false; $data['error'] = '';
        update_post_meta( $id, '_scanely_data', $data );
        return $data;
    }
    public static function save( $input ) {
        $data = Scanely_Model::clean( $input ); $id = absint( $input['id'] ?? 0 );
        $old = $id ? self::get( $id ) : array();
        if ( ! empty( $old['remoteId'] ) && $data['mode'] !== 'dynamic' ) { throw new RuntimeException( 'A connected code stays dynamic. Create a separate static code instead.' ); }
        if ( ( ! empty( $old['remoteId'] ) || ! empty( $old['pending'] ) ) && ( $old['scope'] ?? '' ) !== Scanely_API::scope() ) { throw new RuntimeException( 'Switch back to the account and workspace that owns this QR before editing it.' ); }
        if ( $data['mode'] === 'dynamic' && ! Scanely_API::key() ) { throw new RuntimeException( 'Connect your Scanely account in Settings first.' ); }
        if ( ! $id ) {
            $id = wp_insert_post( array( 'post_type' => 'scanely_qr', 'post_status' => 'publish', 'post_title' => $data['name'] ), true );
            if ( is_wp_error( $id ) ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP_Error text is escaped when shown, not when thrown.
                throw new RuntimeException( $id->get_error_message() );
            }
        }
        $lock = 'scanely_qr_lock_' . $id;
        $previous_lock = get_option( $lock );
        if ( $previous_lock && (int) $previous_lock < time() - 180 ) {
            global $wpdb;
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $previous_lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-delete save lock.
            wp_cache_delete( $lock, 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            wp_cache_delete( 'notoptions', 'options' );
        }
        $lock_value = time() . ':' . wp_generate_uuid4();
        if ( ! add_option( $lock, $lock_value, '', false ) ) { throw new RuntimeException( 'This code is being saved. Wait a moment before refreshing.' ); }
        try {
            $data = array_merge( $old, $data, array( 'id' => $id, 'updatedAt' => gmdate( 'c' ) ) );
            $data['scope'] = ( $old['mode'] ?? '' ) === 'dynamic' ? ( $old['scope'] ?? Scanely_API::scope() ) : Scanely_API::scope();
            $data['apiTag'] = array_key_exists( 'apiTag', $old ) ? $old['apiTag'] : 'wp-' . get_option( 'scanely_qr_site_id' ) . '-' . $id;
            if ( $data['mode'] === 'dynamic' ) {
                $data['pending'] = true;
                update_post_meta( $id, '_scanely_data', $data );
                try {
                    $payload = array( 'type' => 'url', 'name' => $data['name'], 'destinationUrl' => $data['url'], 'campaignTag' => $data['apiTag'], 'fgColor' => $data['fg'], 'bgColor' => $data['bg'], 'redirectSchedule' => $data['schedule'] );
                    if ( empty( $data['remoteId'] ) ) {
                        // Recover a successful POST whose response was lost before attempting another create.
                        $matches = Scanely_API::request( 'GET', '/qr?tag=' . rawurlencode( $data['apiTag'] ) );
                        if ( count( $matches ) > 1 ) { throw new RuntimeException( 'More than one remote code matches this draft. Resolve it in Scanely before continuing.' ); }
                        if ( count( $matches ) === 1 ) {
                            $remote = $matches[0]; $data['remoteId'] = $remote['id']; $data['shortUrl'] = Scanely_Connection::app_url() . '/r/' . rawurlencode( $remote['slug'] );
                        } else {
                            if ( ! empty( $data['createAttemptAt'] ) && $data['createAttemptAt'] > time() - 90 ) { throw new RuntimeException( 'The previous create request is still uncertain. Wait 90 seconds, then save this same draft to recover it.' ); }
                            $data['createAttemptAt'] = time();
                            update_post_meta( $id, '_scanely_data', $data );
                            $remote = Scanely_API::request( 'POST', '/qr', $payload );
                            if ( empty( $remote['id'] ) || empty( $remote['slug'] ) ) { throw new RuntimeException( 'The create response was incomplete. Refresh this draft to recover the code.' ); }
                            $data['remoteId'] = $remote['id']; $data['shortUrl'] = Scanely_Connection::app_url() . '/r/' . rawurlencode( $remote['slug'] );
                            // Persist the identifier before subsequent updates can fail.
                            update_post_meta( $id, '_scanely_data', $data );
                        }
                    }
                    if ( ! empty( $old['remoteFingerprint'] ) ) {
                        $latest = Scanely_API::request( 'GET', '/qr/' . rawurlencode( $data['remoteId'] ) );
                        if ( self::fingerprint( $latest ) !== $old['remoteFingerprint'] ) { throw new RuntimeException( 'The destination or schedule changed in Scanely. Load remote changes before saving to avoid overwriting them.' ); }
                    }
                    Scanely_API::request( 'PUT', '/qr/' . rawurlencode( $data['remoteId'] ), array_merge( $payload, array( 'isActive' => $data['isActive'] ) ) );
                    $snapshot = Scanely_API::request( 'GET', '/qr/' . rawurlencode( $data['remoteId'] ) );
                    $data['remoteFingerprint'] = self::fingerprint( $snapshot );
                    $data['pending'] = false; $data['error'] = ''; $data['scope'] = Scanely_API::scope();
                    unset( $data['createAttemptAt'] );
                } catch ( Exception $e ) {
                    if ( $e->getCode() >= 400 && $e->getCode() < 500 && $e->getCode() !== 429 ) { unset( $data['createAttemptAt'] ); }
                    $data['error'] = $e->getMessage();
                    update_post_meta( $id, '_scanely_data', $data );
                    return array( 'saved' => false, 'record' => $data, 'message' => $e->getMessage() );
                }
            } else { $data['pending'] = false; $data['error'] = ''; }
            wp_update_post( array( 'ID' => $id, 'post_title' => $data['name'] ) );
            update_post_meta( $id, '_scanely_data', $data );
            return array( 'saved' => true, 'record' => $data );
        } finally {
            global $wpdb;
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $lock_value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-delete save lock.
            wp_cache_delete( $lock, 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            wp_cache_delete( 'notoptions', 'options' );
        }
    }
    public static function refresh( $id ) {
        $data = self::get( $id );
        if ( empty( $data['remoteId'] ) ) { return $data; }
        if ( ( $data['scope'] ?? '' ) !== Scanely_API::scope() ) { throw new RuntimeException( 'Select the original account and workspace in Settings.' ); }
        $remote = Scanely_API::request( 'GET', '/qr/' . rawurlencode( $data['remoteId'] ) );
        $data['scanCount'] = (int) ( $remote['scanCount'] ?? 0 );
        $data['checkedAt'] = gmdate( 'c' ); $data['remoteActive'] = ! empty( $remote['is_active'] );
        $data['remoteDestination'] = $remote['destination_url'] ?? ''; $data['remoteHealth'] = $remote['health'] ?? '';
        update_post_meta( $id, '_scanely_data', $data );
        return $data;
    }
    // Pages sort by title, posts and products newest first. Pickers ask for six rows; Bulk export keeps the default 50.
    public static function content( $type, $search, $page, $category = 0, $limit = 50 ) {
        if ( ! in_array( $type, array( 'post', 'page', 'product' ), true ) ) { throw new InvalidArgumentException( 'Choose posts, pages or products.' ); }
        $order = $type === 'page' ? array( 'title' => 'ASC', 'ID' => 'ASC' ) : array( 'date' => 'DESC', 'ID' => 'DESC' );
        $args = array( 'post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => min( 50, max( 1, absint( $limit ) ) ), 'paged' => max( 1, $page ), 's' => $search, 'orderby' => $order );
        if ( $category && $type !== 'page' ) { $args['tax_query'] = array( array( 'taxonomy' => $type === 'product' ? 'product_cat' : 'category', 'field' => 'term_id', 'terms' => $category ) ); } // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- content picker filters a single term.
        $query = new WP_Query( $args );
        return array( 'items' => array_map( function ( $post ) { return array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'url' => get_permalink( $post ), 'slug' => $post->post_name ); }, $query->posts ), 'pages' => $query->max_num_pages, 'total' => $query->found_posts );
    }
}
