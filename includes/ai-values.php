<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Typed input contract; storage continues to use the existing field handlers. */
class Atshift_CFS_AI_Values {
    const TYPES = [ 'text', 'textarea', 'number', 'email', 'url', 'phone', 'radio', 'conditional',
        'wysiwyg', 'select', 'checkbox', 'true_false', 'date', 'time', 'color', 'hyperlink',
        'file', 'gallery', 'relationship', 'term', 'user', 'code_view', 'embed_code', 'shortcode' ];
    const LISTS = [ 'select', 'checkbox', 'gallery', 'relationship', 'term', 'user' ];

    public static function schema( $type ) {
        if ( 'code_view' === $type ) {
            return [ 'type' => 'object', 'required' => [ 'code', 'language' ], 'additionalProperties' => false,
                'properties' => [ 'code' => [ 'type' => 'string', 'maxLength' => 65536 ],
                    'language' => [ 'type' => 'string', 'enum' => [ 'plain_text', 'html', 'css', 'javascript', 'php', 'bash', 'json' ] ] ] ];
        }
        if ( in_array( $type, [ 'gallery', 'relationship', 'term', 'user', 'wp_category', 'wp_tag' ], true ) ) {
            return [ 'type' => 'array', 'items' => [ 'type' => 'integer', 'minimum' => 1 ], 'uniqueItems' => true, 'maxItems' => 100 ];
        }
        if ( in_array( $type, [ 'select', 'checkbox' ], true ) ) {
            return [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'uniqueItems' => true, 'maxItems' => 100 ];
        }
        if ( in_array( $type, [ 'file', 'featured_image' ], true ) ) {
            return [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Existing attachment ID; 0 clears the field.' ];
        }
        if ( 'true_false' === $type ) {
            return [ 'type' => 'boolean' ];
        }
        if ( 'hyperlink' === $type ) {
            return [ 'type' => 'object', 'required' => [ 'url', 'text', 'target' ], 'additionalProperties' => false,
                'properties' => [ 'url' => [ 'type' => 'string' ], 'text' => [ 'type' => 'string' ],
                    'target' => [ 'type' => 'string', 'enum' => [ '', '_self', '_blank' ] ] ] ];
        }
        return [ 'type' => 'number' === $type ? [ 'string', 'number' ] : 'string' ];
    }

    public static function default_value( $field ) {
        $type = $field['type'];
        $default = $field['options']['default_value'] ?? '';
        if ( in_array( $type, self::LISTS, true ) ) {
            return '' === $default ? [] : (array) $default;
        }
        if ( 'true_false' === $type ) { return (bool) $default; }
        if ( 'file' === $type ) { return (int) $default; }
        if ( 'hyperlink' === $type ) { return [ 'url' => '', 'text' => '', 'target' => '' ]; }
        if ( 'code_view' === $type ) { return [ 'code' => (string) $default, 'language' => 'plain_text' ]; }
        if ( 'conditional' === $type && 'select' !== ( $field['options']['display_type'] ?? 'radio' ) && '' === $default ) {
            return (string) key( $field['options']['choices'] ?? [] );
        }
        return (string) $default;
    }

    public static function ids( $value ) {
        if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) || count( $value ) > 100 ) {
            throw new RuntimeException( 'atshift_cfs_invalid_type' );
        }
        foreach ( $value as $id ) {
            if ( ! is_int( $id ) || $id < 1 ) { throw new RuntimeException( 'atshift_cfs_invalid_reference' ); }
        }
        if ( count( array_unique( $value ) ) !== count( $value ) ) { throw new RuntimeException( 'atshift_cfs_duplicate_reference' ); }
        return $value;
    }

    public static function attachment( $id, $image ) {
        if ( ! is_int( $id ) || $id < 0 ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
        if ( $id && ( ! current_user_can( 'upload_files' ) || 'attachment' !== get_post_type( $id )
            || 'trash' === get_post_status( $id ) || ! current_user_can( 'read_post', $id ) || ( $image && ! wp_attachment_is_image( $id ) ) ) ) {
            throw new RuntimeException( 'atshift_cfs_invalid_reference' );
        }
        return $id;
    }

    public static function normalize( $field, $value ) {
        $type = $field['type'];
        $options = $field['options'];
        if ( ! in_array( $type, self::TYPES, true ) ) { throw new RuntimeException( 'atshift_cfs_read_only_field' ); }
        if ( 'code_view' === $type ) {
            $value = is_object( $value ) ? (array) $value : $value;
            if ( ! is_array( $value ) || count( $value ) !== 2 || ! isset( $value['code'], $value['language'] )
                || ! is_string( $value['code'] ) || strlen( $value['code'] ) > 65536
                || ! in_array( $value['language'], self::schema( $type )['properties']['language']['enum'], true ) ) {
                throw new RuntimeException( 'atshift_cfs_invalid_type' );
            }
            return $value;
        }
        if ( in_array( $type, [ 'gallery', 'relationship', 'term', 'user' ], true ) ) {
            $value = self::ids( $value );
            if ( 'user' === $type && ! current_user_can( 'list_users' ) ) { throw new RuntimeException( 'atshift_cfs_reference_denied' ); }
            foreach ( $value as $id ) {
                if ( 'gallery' === $type ) { self::attachment( $id, true ); }
                elseif ( 'user' === $type ) {
                    if ( ! get_userdata( $id ) || ( is_multisite() && ! is_user_member_of_blog( $id ) ) ) {
                        throw new RuntimeException( 'atshift_cfs_invalid_reference' );
                    }
                }
                elseif ( 'relationship' === $type ) {
                    $post = get_post( $id );
                    $types = $options['post_types'] ?? [];
                    if ( ! $post || ! in_array( $post->post_status, [ 'publish', 'private' ], true ) || ! current_user_can( 'read_post', $id )
                        || ( $types && ! in_array( $post->post_type, $types, true ) )
                        || in_array( $post->post_type, [ 'attachment', 'revision', ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE ], true ) ) {
                        throw new RuntimeException( 'atshift_cfs_invalid_reference' );
                    }
                }
                else {
                    $term = get_term( $id );
                    $taxonomies = ! empty( $options['taxonomies'] ) ? $options['taxonomies'] : get_taxonomies( [ 'public' => true ] );
                    if ( ! $term || is_wp_error( $term ) || ! in_array( $term->taxonomy, $taxonomies, true )
                        || ! current_user_can( get_taxonomy( $term->taxonomy )->cap->assign_terms ) ) {
                        throw new RuntimeException( 'atshift_cfs_invalid_reference' );
                    }
                }
            }
            return $value;
        }
        if ( in_array( $type, [ 'select', 'checkbox' ], true ) ) {
            if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) || count( $value ) > 100 ) {
                throw new RuntimeException( 'atshift_cfs_invalid_type' );
            }
            foreach ( $value as $choice ) {
                if ( ! is_string( $choice ) || ! array_key_exists( $choice, $options['choices'] ?? [] ) ) {
                    throw new RuntimeException( 'atshift_cfs_invalid_choice' );
                }
            }
            if ( count( array_unique( $value ) ) !== count( $value ) || ( 'select' === $type && empty( $options['multiple'] ) && count( $value ) > 1 ) ) {
                throw new RuntimeException( 'atshift_cfs_invalid_choice' );
            }
            return $value;
        }
        if ( 'true_false' === $type ) {
            if ( ! is_bool( $value ) ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
            return $value ? '1' : '0';
        }
        if ( 'file' === $type ) {
            return (string) self::attachment( $value, 'image' === ( $options['file_type'] ?? 'file' ) );
        }
        if ( 'hyperlink' === $type ) {
            $value = is_object( $value ) ? (array) $value : $value;
            if ( ! is_array( $value ) || count( $value ) !== 3 || array_diff( [ 'url', 'text', 'target' ], array_keys( $value ) )
                || count( array_filter( $value, 'is_string' ) ) !== 3 || ! in_array( $value['target'], [ '', '_self', '_blank' ], true )
                || strlen( serialize( $value ) ) > 8192 ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
            $url = esc_url_raw( $value['url'], [ 'http', 'https', 'mailto', 'tel' ] );
            if ( $url !== $value['url'] ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
            return [ 'url' => $url, 'text' => sanitize_text_field( $value['text'] ), 'target' => $value['target'] ];
        }
        if ( ! is_string( $value ) && ! ( 'number' === $type && ( is_int( $value ) || is_float( $value ) ) ) ) {
            throw new RuntimeException( 'atshift_cfs_invalid_type' );
        }
        $value = (string) $value;
        if ( strlen( $value ) > ( in_array( $type, [ 'textarea', 'wysiwyg' ], true ) ? 65536 : 4096 ) ) { throw new RuntimeException( 'atshift_cfs_size_limit' ); }
        $plugin = atshift_fields_maintenance_for_custom_field_suite();
        $submitted = $value;
        $value = $plugin->fields[ $type ]->sanitize_submitted_value( $value, (object) $field );
        if ( 'embed_code' === $type && '' !== trim( $submitted ) && '' === $value ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
        if ( ! $plugin->form->validate_scalar_field_value( (object) $field, $value, false ) ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
        if ( in_array( $type, [ 'radio', 'conditional' ], true ) && '' !== $value && ! array_key_exists( $value, $options['choices'] ?? [] ) ) {
            throw new RuntimeException( 'atshift_cfs_invalid_choice' );
        }
        if ( '' !== $value ) {
            if ( 'date' === $type && ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
            if ( 'color' === $type && ! preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $value ) ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
            if ( 'time' === $type ) {
                $interval = (int) ( $options['minute_interval'] ?? 1 );
                $interval = in_array( $interval, [ 1, 5, 10, 15, 30 ], true ) ? $interval : 1;
                if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/D', $value, $parts ) || (int) $parts[2] % $interval ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
            }
        }
        return $value;
    }

    public static function encode( $field, $value ) {
        $value = self::normalize( $field, $value );
        $saved = atshift_fields_maintenance_for_custom_field_suite()->fields[ $field['type'] ]->pre_save( $value, (object) $field );
        if ( 'wysiwyg' === $field['type'] ) { $saved = wp_kses_post( $saved ); }
        if ( is_scalar( $value ) && '' !== (string) $value && '' === (string) $saved ) { throw new RuntimeException( 'atshift_cfs_invalid_value' ); }
        return array_map( 'strval', is_array( $saved ) ? $saved : [ $saved ] );
    }

    public static function decode( $field, $cell ) {
        $values = array_column( $cell['_records'] ?? [], 'meta_value' );
        $type = $field['type'];
        if ( in_array( $type, self::LISTS, true ) ) {
            if ( in_array( $type, [ 'gallery', 'relationship', 'term', 'user' ], true ) ) {
                return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', implode( ',', $values ) ) ) ) ) );
            }
            return $values;
        }
        if ( 'true_false' === $type ) { return ! empty( $values[0] ); }
        if ( 'file' === $type ) { return (int) ( $values[0] ?? 0 ); }
        if ( in_array( $type, [ 'hyperlink', 'code_view' ], true ) ) {
            return (object) atshift_fields_maintenance_for_custom_field_suite()->fields[ $type ]->prepare_value( $values ?: [ '' ], (object) $field );
        }
        return count( $values ) > 1 ? $values : ( $values[0] ?? null );
    }
}
