<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Coordinate Fields writers without adding identifiers to saved content. */
class Atshift_CFS_Write_Guard {
    private static $locks = [];

    public static function acquire( $post_id ) {
        global $wpdb;
        $key = 'atshift_cfs_' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . (int) $post_id );
        if ( isset( self::$locks[ $key ] ) ) {
            self::$locks[ $key ]++;
            return $key;
        }
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $key ) ) ) {
            return new WP_Error( 'atshift_cfs_busy', __( 'Fields are being saved in another request. Please retry.', 'atshift-fields-maintenance-for-custom-field-suite' ) );
        }
        self::$locks[ $key ] = 1;
        return $key;
    }

    public static function release( $key ) {
        global $wpdb;
        if ( isset( self::$locks[ $key ] ) && 0 === --self::$locks[ $key ] ) {
            unset( self::$locks[ $key ] );
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
        }
    }

    public static function checked( $result ) {
        if ( false === $result ) {
            throw new RuntimeException( 'atshift_cfs_storage_failed' );
        }
        return $result;
    }

    public static function snapshot( $post_id, $for_update = false ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The suffix is one of two fixed SQL literals; post ID uses a placeholder.
        $post = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_status, post_type, post_author, post_modified_gmt, post_title, post_content, post_excerpt, post_name, post_password, post_date, post_date_gmt FROM {$wpdb->posts} WHERE ID = %d" . ( $for_update ? ' FOR UPDATE' : '' ), $post_id ), ARRAY_A );
        if ( $wpdb->last_error || ! $post ) {
            throw new RuntimeException( 'atshift_cfs_storage_failed' );
        }
        // Include definitions and placement rules, even for groups hidden from the current role.
        $definitions = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only a fixed lock clause is appended; post types use placeholders.
            "SELECT p.ID, p.post_status, m.meta_id, m.meta_key, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id WHERE p.post_type IN (%s, %s) AND m.meta_key IN ('cfs_fields', 'cfs_rules', 'cfs_extras') ORDER BY m.meta_id" . ( $for_update ? ' FOR UPDATE' : '' ),
            ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE
        ), ARRAY_A );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( 'atshift_cfs_storage_failed' );
        }
        $records = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only a fixed lock clause is appended; post ID uses a placeholder.
            "SELECT v.*, m.meta_key, m.meta_value FROM {$wpdb->prefix}cfs_values v INNER JOIN {$wpdb->postmeta} m ON m.meta_id = v.meta_id AND m.post_id = v.post_id WHERE v.post_id = %d ORDER BY v.id" . ( $for_update ? ' FOR UPDATE' : '' ), $post_id
        ), ARRAY_A );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( 'atshift_cfs_storage_failed' );
        }
        $terms = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only a fixed lock clause is appended; post ID uses a placeholder.
            "SELECT t.taxonomy, t.term_id FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id = %d ORDER BY t.taxonomy, t.term_id" . ( $for_update ? ' FOR UPDATE' : '' ), $post_id
        ), ARRAY_A );
        if ( $wpdb->last_error ) { throw new RuntimeException( 'atshift_cfs_storage_failed' ); }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only a fixed lock clause is appended; post ID uses a placeholder.
        $thumbnail = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_thumbnail_id' ORDER BY meta_id" . ( $for_update ? ' FOR UPDATE' : '' ), $post_id ), ARRAY_A );
        if ( $wpdb->last_error ) { throw new RuntimeException( 'atshift_cfs_storage_failed' ); }
        $native = $post;
        unset( $native['post_modified_gmt'] );
        return [
            'post' => $post, 'records' => $records, 'terms' => $terms, 'thumbnail' => $thumbnail,
            'revision' => hash( 'sha256', serialize( [ $post, $definitions, $records, $terms, $thumbnail ] ) ),
            'field_revision' => hash( 'sha256', serialize( [ $definitions, $records ] ) ),
            'native_revision' => hash( 'sha256', serialize( [ $definitions, $native, $terms, $thumbnail ] ) ),
        ];
    }

    public static function conflict() {
        return new WP_Error( 'atshift_cfs_conflict', __( 'Fields changed since they were loaded. Reload before saving.', 'atshift-fields-maintenance-for-custom-field-suite' ) );
    }

    public static function begin() {
        global $wpdb;
        $engines = $wpdb->get_col( $wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s, %s, %s, %s, %s)',
            $wpdb->posts, $wpdb->postmeta, $wpdb->prefix . 'cfs_values', $wpdb->terms, $wpdb->term_taxonomy, $wpdb->term_relationships, $wpdb->options
        ) );
        if ( 7 !== count( $engines ) || array_filter( $engines, static function( $engine ) { return 'innodb' !== strtolower( $engine ); } ) ) {
            throw new RuntimeException( 'atshift_cfs_transaction_unavailable' );
        }
        // This fails inside an existing transaction instead of implicitly committing it.
        self::checked( $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) );
        self::checked( $wpdb->query( 'START TRANSACTION' ) );
    }

    public static function clear_cache( $post_id ) {
        atshift_fields_maintenance_for_custom_field_suite()->api->cache = [];
        atshift_fields_maintenance_for_custom_field_suite()->field_group->cache = [];
        clean_post_cache( $post_id );
        wp_cache_delete( $post_id, 'post_meta' );
    }
}
