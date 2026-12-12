<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Native post properties are accessible only through an applicable Fields definition. */
class Atshift_CFS_AI_Native {
    const TYPES = [ 'post_title', 'post_content', 'wp_category', 'wp_tag', 'featured_image' ];

    public static function key( $field ) {
        if ( 'wp_category' === $field['type'] ) {
            return 'terms:' . atshift_fields_maintenance_for_custom_field_suite()->fields['wp_category']->get_taxonomy_name( (object) $field );
        }
        return 'wp_tag' === $field['type'] ? 'terms:post_tag' : $field['type'];
    }

    public static function can_write( $field ) {
        if ( ! empty( $field['parent_loop_id'] ) || ! current_user_can( 'edit_post', $field['post_id'] ) ) { return false; }
        $type = $field['type'];
        if ( 'post_title' === $type ) {
            return atshift_fields_maintenance_for_custom_field_suite()->fields['post_title']->current_user_can_edit_title( $field['post_id'], (object) $field );
        }
        if ( 'featured_image' === $type ) { return current_user_can( 'upload_files' ); }
        if ( in_array( $type, [ 'wp_category', 'wp_tag' ], true ) ) {
            $taxonomy = get_taxonomy( substr( self::key( $field ), 6 ) );
            return $taxonomy && is_object_in_taxonomy( get_post_type( $field['post_id'] ), $taxonomy->name ) && current_user_can( $taxonomy->cap->assign_terms );
        }
        return 'post_content' === $type;
    }

    public static function value( $field, $snapshot ) {
        $key = self::key( $field );
        if ( 0 === strpos( $key, 'terms:' ) ) {
            return array_map( 'intval', array_column( array_filter( $snapshot['terms'], static function( $term ) use ( $key ) {
                return $term['taxonomy'] === substr( $key, 6 );
            } ), 'term_id' ) );
        }
        if ( 'featured_image' === $key ) { return (int) ( $snapshot['thumbnail'][0]['meta_value'] ?? 0 ); }
        return $snapshot['post'][ $key ];
    }

    public static function overlay( &$tree, $fields, $snapshot ) {
        foreach ( $fields as $id => $field ) {
            if ( in_array( $field['type'], self::TYPES, true ) && ! $field['parent_loop_id'] ) {
                $tree[ $id ] = [ '_native' => self::value( $field, $snapshot ) ];
            }
        }
    }

    public static function normalize( $field, $value ) {
        if ( ! self::can_write( $field ) ) { throw new RuntimeException( 'atshift_cfs_native_denied' ); }
        $type = $field['type'];
        if ( 'featured_image' === $type ) {
            return Atshift_CFS_AI_Values::attachment( $value, true );
        }
        if ( in_array( $type, [ 'wp_category', 'wp_tag' ], true ) ) {
            $ids = Atshift_CFS_AI_Values::ids( $value );
            $taxonomy = substr( self::key( $field ), 6 );
            foreach ( $ids as $id ) {
                $term = get_term( $id, $taxonomy );
                if ( ! $term || is_wp_error( $term ) ) { throw new RuntimeException( 'atshift_cfs_invalid_reference' ); }
            }
            if ( 'wp_category' === $type ) {
                $ids = atshift_fields_maintenance_for_custom_field_suite()->fields['wp_category']->normalize_selection( $ids, (object) $field );
            }
            sort( $ids, SORT_NUMERIC );
            return $ids;
        }
        if ( ! is_string( $value ) || strlen( $value ) > ( 'post_content' === $type ? 262144 : 4096 ) ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
        if ( 'post_title' === $type ) { return sanitize_text_field( $value ); }
        $value = wp_kses_post( $value );
        return wp_kses_post( atshift_fields_maintenance_for_custom_field_suite()->fields['post_content']->normalize_content( $value ) );
    }

    /** Verify aliases before any write, then use native APIs rather than duplicate CFS meta. */
    public static function plan( $tree, $fields, $touched ) {
        $plan = [];
        foreach ( $touched as $id => $unused ) {
            if ( ! isset( $tree[ $id ]['_native'] ) ) { continue; }
            $key = self::key( $fields[ $id ] );
            $value = $tree[ $id ]['_native'];
            if ( isset( $plan[ $key ] ) && $plan[ $key ]['value'] !== $value ) { throw new RuntimeException( 'atshift_cfs_native_alias_conflict' ); }
            $plan[ $key ] = [ 'field' => $fields[ $id ], 'value' => $value ];
        }
        return $plan;
    }

    public static function persist( $plan, $snapshot ) {
        global $wpdb;
        $post_id = (int) $snapshot['post']['ID'];
        $post_data = [ 'ID' => $post_id ];
        foreach ( $plan as $key => $entry ) {
            if ( ! self::can_write( $entry['field'] ) ) { throw new RuntimeException( 'atshift_cfs_native_denied' ); }
            if ( self::value( $entry['field'], $snapshot ) === $entry['value'] ) { continue; }
            if ( in_array( $key, [ 'post_title', 'post_content' ], true ) ) { $post_data[ $key ] = $entry['value']; }
        }
        if ( count( $post_data ) > 1 ) {
            $result = wp_update_post( wp_slash( $post_data ), true );
            if ( is_wp_error( $result ) || ! $result || $wpdb->last_error ) { throw new RuntimeException( 'atshift_cfs_native_save_failed' ); }
        }
        foreach ( $plan as $key => $entry ) {
            if ( self::value( $entry['field'], $snapshot ) === $entry['value'] ) { continue; }
            if ( 0 === strpos( $key, 'terms:' ) ) {
                $result = wp_set_post_terms( $post_id, $entry['value'], substr( $key, 6 ), false );
                if ( is_wp_error( $result ) || false === $result || $wpdb->last_error ) { throw new RuntimeException( 'atshift_cfs_native_save_failed' ); }
            }
            elseif ( 'featured_image' === $key ) {
                $result = $entry['value'] ? set_post_thumbnail( $post_id, $entry['value'] ) : delete_post_thumbnail( $post_id );
                if ( ! $result || $wpdb->last_error ) { throw new RuntimeException( 'atshift_cfs_native_save_failed' ); }
            }
        }
    }

    public static function verify( $plan, $before, $after ) {
        foreach ( $plan as $entry ) {
            if ( self::value( $entry['field'], $after ) !== $entry['value'] ) { throw new RuntimeException( 'atshift_cfs_verification_failed' ); }
        }
        foreach ( $before['post'] as $key => $value ) {
            // Core refreshes undated draft timestamps when its title/body is saved.
            if ( 'draft' === $before['post']['post_status'] && in_array( $key, [ 'post_date', 'post_date_gmt' ], true ) ) { continue; }
            if ( 'post_modified_gmt' !== $key && ! isset( $plan[ $key ] ) && $after['post'][ $key ] !== $value ) {
                throw new RuntimeException( 'atshift_cfs_native_scope_changed' );
            }
        }
        if ( ! isset( $plan['featured_image'] ) && $before['thumbnail'] !== $after['thumbnail'] ) { throw new RuntimeException( 'atshift_cfs_native_scope_changed' ); }
        $untouched = static function( $term ) use ( $plan ) { return ! isset( $plan[ 'terms:' . $term['taxonomy'] ] ); };
        if ( array_values( array_filter( $before['terms'], $untouched ) ) !== array_values( array_filter( $after['terms'], $untouched ) ) ) {
            throw new RuntimeException( 'atshift_cfs_native_scope_changed' );
        }
    }
}
