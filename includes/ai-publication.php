<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Publication is a separate, revision-bound action, never a set-value operation. */
class Atshift_CFS_AI_Publication {
    public static function can_publish( $field ) {
        $type = get_post_type_object( get_post_type( $field['post_id'] ) );
        return 'post_publish' === $field['type'] && empty( $field['parent_loop_id'] )
            && ! empty( $type->cap->publish_posts ) && current_user_can( $type->cap->publish_posts )
            && current_user_can( 'edit_post', $field['post_id'] )
            && ( ! isset( $field['options']['allow_status'] ) || ! empty( $field['options']['allow_status'] ) )
            && Atshift_CFS_AI_Settings::exposed( 'atshift-fields/set-publication' );
    }

    public function set_publication( $input ) {
        global $wpdb;
        $service = new Atshift_CFS_AI_Service();
        if ( ! $service->can_access( $input ) ) { return new WP_Error( 'atshift_cfs_access_denied', 'The post cannot be edited.' ); }
        $post_id = (int) $input['post_id'];
        $lock = Atshift_CFS_Write_Guard::acquire( $post_id );
        if ( is_wp_error( $lock ) ) { return $lock; }
        $transaction = false;
        try {
            Atshift_CFS_Write_Guard::begin();
            $transaction = true;
            $snapshot = Atshift_CFS_Write_Guard::snapshot( $post_id, true );
            $field = $service->get_input_field( $input );
            if ( is_wp_error( $field ) ) { return $field; }
            if ( ! self::can_publish( $field ) || ( $input['confirmed'] ?? null ) !== true ) { throw new RuntimeException( 'atshift_cfs_publication_denied' ); }
            $intent = $input['intent'] ?? '';
            if ( ! in_array( $intent, [ 'publish', 'schedule' ], true ) ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
            // Validate every applicable group; narrowing group_id must not bypass required fields.
            $ready = $service->validate_publication( [ 'post_id' => $post_id, 'expected_revision' => $input['expected_revision'] ?? '' ] );
            if ( is_wp_error( $ready ) || empty( $ready['valid'] ) ) { return $ready; }
            $data = [ 'ID' => $post_id, 'post_status' => 'publish', 'edit_date' => true ];
            if ( 'schedule' === $intent ) {
                if ( isset( $field['options']['allow_date'] ) && empty( $field['options']['allow_date'] ) ) { throw new RuntimeException( 'atshift_cfs_publication_denied' ); }
                $date = $input['publish_at'] ?? '';
                if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D', $date ) ) { throw new RuntimeException( 'atshift_cfs_invalid_date' ); }
                $when = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:sP', $date );
                $errors = DateTimeImmutable::getLastErrors();
                if ( ! $when || ( $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) || $when->format( 'Y-m-d\TH:i:sP' ) !== $date || $when->getTimestamp() < time() + 120 ) {
                    throw new RuntimeException( 'atshift_cfs_invalid_date' );
                }
                $data['post_status'] = 'future';
                $data['post_date_gmt'] = $when->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
                $data['post_date'] = get_date_from_gmt( $data['post_date_gmt'] );
            }
            elseif ( isset( $input['publish_at'] ) ) { throw new RuntimeException( 'atshift_cfs_invalid_date' ); }
            else {
                // Immediate publication must not inherit a future date from a draft.
                $data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s' );
                $data['post_date'] = get_date_from_gmt( $data['post_date_gmt'] );
            }
            $result = wp_update_post( wp_slash( $data ), true );
            if ( is_wp_error( $result ) || ! $result || $wpdb->last_error ) { throw new RuntimeException( 'atshift_cfs_publication_failed' ); }
            Atshift_CFS_Write_Guard::clear_cache( $post_id );
            $after = Atshift_CFS_Write_Guard::snapshot( $post_id, true );
            if ( $after['post']['post_status'] !== $data['post_status'] || $snapshot['records'] !== $after['records']
                || $snapshot['terms'] !== $after['terms'] || $snapshot['thumbnail'] !== $after['thumbnail'] ) { throw new RuntimeException( 'atshift_cfs_publication_failed' ); }
            foreach ( [ 'post_title', 'post_content', 'post_excerpt', 'post_password', 'post_type', 'post_author' ] as $property ) {
                if ( $snapshot['post'][ $property ] !== $after['post'][ $property ] ) { throw new RuntimeException( 'atshift_cfs_publication_failed' ); }
            }
            $post = get_post( $post_id );
            if ( $post->post_date_gmt !== $data['post_date_gmt'] ) { throw new RuntimeException( 'atshift_cfs_publication_failed' ); }
            Atshift_CFS_Write_Guard::checked( $wpdb->query( 'COMMIT' ) );
            $transaction = false;
            return [ 'post_id' => $post_id, 'status' => $post->post_status, 'publish_at_gmt' => $post->post_date_gmt,
                'revision' => $after['revision'], 'url' => get_permalink( $post_id ) ];
        }
        catch ( RuntimeException $error ) {
            $code = 0 === strpos( $error->getMessage(), 'atshift_cfs_' ) ? $error->getMessage() : 'atshift_cfs_operation_failed';
            return new WP_Error( $code, 'Publication was not completed. Read the current state before retrying.' );
        }
        finally {
            if ( $transaction ) {
                $wpdb->query( 'ROLLBACK' );
                wp_cache_delete( 'cron', 'options' );
                wp_cache_delete( 'alloptions', 'options' );
            }
            Atshift_CFS_Write_Guard::clear_cache( $post_id );
            Atshift_CFS_Write_Guard::release( $lock );
        }
    }
}
