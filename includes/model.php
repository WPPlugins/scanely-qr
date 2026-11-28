<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Scanely_Model {
    public static function url( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 2048 ) { throw new InvalidArgumentException( 'Enter a URL of up to 2,048 characters.' ); }
        $url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
        $parts = wp_parse_url( $url );
        if ( ! $url || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            throw new InvalidArgumentException( 'Enter a complete http or https URL without embedded credentials.' );
        }
        return $url;
    }
    public static function color( $value, $default ) { return sanitize_hex_color( $value ) ?: $default; }
    // Windows limited to days of the week exist since Scanely added them in November 2026. This editor shows
    // hours only, so saving such a schedule here would silently widen it to every day. Refuse it instead.
    public static function schedule_weekday_limited( $schedule ) {
        foreach ( is_array( $schedule ) ? ( $schedule['windows'] ?? array() ) : array() as $window ) {
            if ( is_array( $window ) && ! empty( $window['days'] ) ) { return true; }
        }
        return false;
    }
    public static function schedule( $value ) {
        if ( empty( $value ) ) { return null; }
        if ( ! is_array( $value ) || ( $value['mode'] ?? '' ) !== 'daily' || ! in_array( $value['timezone'] ?? '', timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ) {
            throw new InvalidArgumentException( 'Choose a valid timezone for the daily schedule.' );
        }
        if ( self::schedule_weekday_limited( $value ) ) { throw new InvalidArgumentException( 'This schedule limits days of the week. Manage it in Scanely.' ); }
        $windows = $value['windows'] ?? array();
        if ( ! is_array( $windows ) || count( $windows ) < 1 || count( $windows ) > 12 ) { throw new InvalidArgumentException( 'Add between 1 and 12 time windows.' ); }
        $occupied = array(); $clean = array();
        foreach ( $windows as $window ) {
            if ( ! is_array( $window ) ) { throw new InvalidArgumentException( 'Invalid time window.' ); }
            $start = $window['start'] ?? ''; $end = $window['end'] ?? '';
            if ( ! is_string( $start ) || ! is_string( $end ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end ) || $start === $end ) { throw new InvalidArgumentException( 'Use different start and end times for each window.' ); }
            $a = intval( substr( $start, 0, 2 ) ) * 60 + intval( substr( $start, 3 ) );
            $b = intval( substr( $end, 0, 2 ) ) * 60 + intval( substr( $end, 3 ) );
            $segments = $a < $b ? array( array( $a, $b ) ) : array( array( $a, 1440 ), array( 0, $b ) );
            foreach ( $segments as $segment ) {
                foreach ( $occupied as $other ) {
                    if ( $segment[0] < $other[1] && $other[0] < $segment[1] ) { throw new InvalidArgumentException( 'Time windows overlap. Adjust their hours.' ); }
                }
            }
            $occupied = array_merge( $occupied, $segments );
            $clean[] = array( 'start' => $start, 'end' => $end, 'url' => self::url( $window['url'] ?? '' ) );
        }
        return array( 'mode' => 'daily', 'timezone' => $value['timezone'], 'windows' => $clean );
    }
    public static function source( $data ) {
        $source = $data['source'] ?? 'url'; $id = absint( $data['sourceId'] ?? 0 );
        if ( $source === 'media' ) {
            if ( ! current_user_can( 'upload_files' ) || get_post_type( $id ) !== 'attachment' || get_post_mime_type( $id ) !== 'application/pdf' ) { throw new InvalidArgumentException( 'Choose a PDF from your media library.' ); }
            $parent = wp_get_post_parent_id( $id );
            if ( $parent && ( get_post_status( $parent ) !== 'publish' || post_password_required( $parent ) ) ) { throw new InvalidArgumentException( 'This PDF belongs to protected or unpublished content.' ); }
            $url = wp_get_attachment_url( $id );
        } elseif ( in_array( $source, array( 'post', 'page', 'product' ), true ) ) {
            $post = get_post( $id );
            if ( ! $post || $post->post_type !== $source || $post->post_status !== 'publish' || $post->post_password ) { throw new InvalidArgumentException( 'Choose published, publicly accessible content.' ); }
            $url = get_permalink( $id );
        } elseif ( $source === 'url' ) { $url = $data['url'] ?? ''; $id = 0; }
        else { throw new InvalidArgumentException( 'Choose a content source.' ); }
        return array( 'source' => $source, 'sourceId' => $id, 'url' => self::url( $url ) );
    }
    public static function clean( $data ) {
        $source = self::source( $data );
        $name = sanitize_text_field( $data['name'] ?? '' );
        if ( ! $name || strlen( $name ) > 255 ) { throw new InvalidArgumentException( 'Add a name of up to 255 characters.' ); }
        $size = absint( $data['size'] ?? 1024 );
        if ( ! in_array( $size, array( 256, 512, 1024, 2048 ), true ) ) { $size = 1024; }
        $mode = ( $data['mode'] ?? 'static' ) === 'dynamic' ? 'dynamic' : 'static';
        $schedule = self::schedule( $data['schedule'] ?? null );
        if ( $mode === 'static' && $schedule ) { throw new InvalidArgumentException( 'Schedules need a dynamic QR code.' ); }
        return array_merge( $source, array(
            'name' => $name, 'mode' => $mode, 'size' => $size,
            'fg' => self::color( $data['fg'] ?? '', '#171717' ), 'bg' => self::color( $data['bg'] ?? '', '#ffffff' ),
            'transparent' => ! empty( $data['transparent'] ), 'text' => mb_substr( sanitize_text_field( $data['text'] ?? '' ), 0, 60 ),
            'schedule' => $schedule, 'isActive' => ! isset( $data['isActive'] ) || (bool) $data['isActive'],
        ) );
    }
}
