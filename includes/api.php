<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class Atshift_CFS_api
{
    public $cache;
    public $saved_fields;


    /*
    ================================================================
        Abstraction for get_field / get_fields
    ================================================================
    */
    public function get( $field_name, $post_id, $options ) {
        if ( false !== $field_name ) {
            return $this->get_field( $field_name, $post_id, $options );
        }

        return $this->get_fields( $post_id, $options );
    }


    /*
    ================================================================
        Get a field value
    ================================================================
    */
    public function get_field( $field_name, $post_id, $options ) {
        global $post;

        $defaults = [ 'format' => 'api' ]; // "api", "input", or "raw"
        $options = array_merge( $defaults, $options );

        if ( empty( $post_id ) && empty( $post ) ) {
            return null;
        }

        $post_id = empty( $post_id ) ? $post->ID : (int) $post_id;

        // Trigger get_fields if not in cache
        if ( ! isset( $this->cache[ $post_id ][ $options['format'] ][ $field_name ] ) ) {
            $fields = $this->get_fields( $post_id, $options );

            return isset( $fields[ $field_name ] ) ? $fields[ $field_name ] : null;
        }

        return $this->cache[ $post_id ][ $options['format'] ][ $field_name ];
    }


    /*
    ================================================================
        Get all field values for a specific post
    ================================================================
    */
    public function get_fields( $post_id, $options ) {
        global $post, $wpdb;

        $defaults = [ 'format' => 'api' ]; // "api", "input", or "raw"
        $options = array_merge( $defaults, $options );
        $post_id = empty( $post_id ) ? $post->ID : (int) $post_id;

        // Return cached results
        if ( isset( $this->cache[ $post_id ][ $options['format'] ] ) ) {
            return $this->cache[ $post_id ][ $options['format'] ];
        }

        $fields = [];
        $field_data = [];

        // Get all field groups for this post
        $group_ids = $this->get_matching_groups( $post_id, true );

        if ( ! empty( $group_ids ) ) {
            $results = $this->find_input_fields( [ 'group_id' => array_keys( $group_ids ) ] );
            foreach ( $results as $result ) {
                $result = (object) $result;
                $fields[ $result->id ] = $result;
            }

            if ( ! empty( $fields ) ) {
                // Make sure we're using active field groups
                    $field_ids = array_values( array_filter( array_map( 'absint', array_keys( $fields ) ) ) );
                    $post_id = absint( $post_id );
                    $field_id_placeholders = implode( ',', array_fill( 0, count( $field_ids ), '%d' ) );

                // Get all the field data
                $sql = $wpdb->prepare(
                    "
                SELECT m.meta_value, v.field_id, v.hierarchy, v.weight
                FROM {$wpdb->prefix}cfs_values v
                INNER JOIN {$wpdb->postmeta} m ON m.meta_id = v.meta_id
                WHERE v.field_id IN ($field_id_placeholders) AND v.post_id = %d
                ORDER BY v.depth, FIELD(v.field_id, $field_id_placeholders), v.weight, v.sub_weight",
                    array_merge( $field_ids, [ $post_id ], $field_ids )
                );

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with sanitized field and post IDs.
                $results = $wpdb->get_results( $sql );
                $num_rows = $wpdb->num_rows;

                $prev_hierarchy = '';
                $prev_field_id = '';
                $prev_item = '';

                foreach ( $results as $row_count => $result ) {
                    $field = $fields[$result->field_id];
                    $current_item = "{$result->hierarchy}.{$result->weight}.{$result->field_id}";

                    if ( ! empty( $result->hierarchy ) ) {

                        // Format for API (field names)
                        if ( 'api' == $options['format'] || 'raw' == $options['format'] ) {
                            $tmp = explode( ':', $result->hierarchy );
                            foreach ( $tmp as $key => $val ) {
                                if ( 0 == ( $key % 2 ) ) {
                                    $tmp[ $key ] = $fields[ $val ]->name;
                                }
                            }
                            $hierarchy = implode( ':', $tmp );
                        }
                        // Format for input (field IDs)
                        else {
                            $hierarchy = $result->hierarchy;
                        }

                        $this->assemble_value_array( $field_data, $hierarchy, $field, $result->meta_value );
                    }
                    else {
                        // Get the field name for "api" or "raw" formats
                        if ( 'api' == $options['format'] || 'raw' == $options['format'] ) {
                            $hierarchy = $field->name;
                        }
                        else {
                            $hierarchy = $field->id;
                        }

                        if ( isset( $field_data[ $hierarchy ] ) && is_array( $field_data[ $hierarchy ] ) ) {
                            $field_data[ $hierarchy ][] = $result->meta_value;
                        }
                        else {
                            $field_data[ $hierarchy ] = [ $result->meta_value ];
                        }
                    }

                    // Assemble the values
                    if ( $current_item != $prev_item && '' != $prev_item ) { // call assemble_value_array on previous field
                        $this->assemble_value_array( $field_data, $prev_hierarchy, $fields[ $prev_field_id ], false, $options );
                    }

                    if ( $num_rows == ( $row_count + 1 ) ) { // last row
                        $this->assemble_value_array( $field_data, $hierarchy, $field, false, $options );
                    }

                    $prev_hierarchy = $hierarchy;
                    $prev_field_id = $field->id;
                    $prev_item = $current_item;
                }
            }
        }

        $this->cache[ $post_id ][ $options['format'] ] = $field_data;
        return $field_data;
    }


    /*
    ================================================================
        Get properties for one or more fields
    ================================================================
    */
    public function get_field_info( $field_name = false, $post_id = false ) {
        global $post, $wpdb;

        $post_id = empty( $post_id ) ? $post->ID : (int) $post_id;

        // Get all field groups for this post
        $group_ids = $this->get_matching_groups( $post_id, true );
        $group_ids = array_keys( $group_ids );

        $output = [];

        if ( ! empty( $group_ids ) ) {
            $results = $this->find_input_fields( [ 'group_id' => $group_ids ] );
            foreach ( $results as $result ) {
                if ( $result['name'] == $field_name ) {
                    $output = (array) $result;
                }
                elseif ( empty( $field_name ) ) {
                    $output[ $result['name'] ] = (array) $result;
                }
            }
        }

        return $output;
    }


    /*
    ================================================================
        Get referenced field values (using relationship fields)
    ================================================================
    */
    public function get_reverse_related( $post_id, $options = [] ) {
        global $wpdb;

        $where = [ $wpdb->prepare( 'm.meta_value = %s', (string) absint( $post_id ) ) ];

        if ( isset( $options['field_name'] ) ) {
            $field_name = $this->sanitize_sql_values( $options['field_name'] );
            if ( ! empty( $field_name ) ) {
                $where[] = $this->prepare_in_clause( 'm.meta_key', $field_name, '%s' );
            }
        }
        if ( isset( $options['field_type'] ) ) {
            $field_type = $this->sanitize_sql_values( $options['field_type'] );
        }
        if ( isset( $options['post_type'] ) ) {
            $post_type = $this->sanitize_sql_values( $options['post_type'] );
            if ( ! empty( $post_type ) ) {
                $where[] = $this->prepare_in_clause( 'p.post_type', $post_type, '%s' );
            }
        }
        if ( isset( $options['post_status'] ) ) {
            $post_status = $this->sanitize_sql_values( $options['post_status'] );
            if ( ! empty( $post_status ) ) {
                $where[] = $this->prepare_in_clause( 'p.post_status', $post_status, '%s' );
            }
        }

        // Limit to specific field types
        $field_type = empty( $field_type ) ? 'relationship' : $field_type;
        $results = $this->find_input_fields( [ 'field_type' => $field_type ] );

        if ( ! empty( $results ) ) {
            $field_ids = [];
            foreach ( $results as $result ) {
                $field_ids[] = absint( $result['id'] );
            }
            $field_ids = array_values( array_filter( $field_ids ) );
            if ( ! empty( $field_ids ) ) {
                $where[] = $this->prepare_in_clause( 'v.field_id', $field_ids, '%d' );
            }
        }

        $sql = "
        SELECT DISTINCT p.ID
        FROM {$wpdb->prefix}cfs_values v
        INNER JOIN $wpdb->posts p ON p.ID = v.post_id
        INNER JOIN $wpdb->postmeta m ON m.meta_id = v.meta_id
        WHERE " . implode( ' AND ', $where );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE fragments are prepared by prepare_in_clause().
        $results = $wpdb->get_results( $sql );
        $output = [];

        foreach ( $results as $result ) {
            $output[] = $result->ID;
        }
        return $output;
    }


    private function sanitize_sql_values( $values ) {
        $values = array_map( 'sanitize_key', (array) $values );
        return array_values( array_filter( array_unique( $values ) ) );
    }


    private function flatten_scalar_values( $values ) {
        $output = [];

        foreach ( (array) $values as $value ) {
            if ( is_array( $value ) ) {
                $output = array_merge( $output, $this->flatten_scalar_values( $value ) );
                continue;
            }

            if ( is_scalar( $value ) ) {
                $output[] = (string) $value;
            }
        }

        return $output;
    }


    private function prepare_in_clause( $column, $values, $placeholder ) {
        global $wpdb;

        $placeholders = implode( ',', array_fill( 0, count( $values ), $placeholder ) );
        return $wpdb->prepare( "$column IN ($placeholders)", $values );
    }


    /*
    ================================================================
        Save field value
    ================================================================
    */
    public function save_fields( $field_data = [], $post_data = [], $options = [] ) {
        $post_id = isset( $post_data['ID'] ) ? (int) $post_data['ID'] : 0;
        if ( $post_id < 1 ) {
            return $this->save_fields_unlocked( $field_data, $post_data, $options );
        }
        $lock = Atshift_CFS_Write_Guard::acquire( $post_id );
        if ( is_wp_error( $lock ) ) {
            return $lock;
        }
        try {
            if ( isset( $options['expected_revision'] ) || isset( $options['expected_field_revision'] ) || isset( $options['expected_native_revision'] ) ) {
                $snapshot = Atshift_CFS_Write_Guard::snapshot( $post_id );
                foreach ( [ 'revision', 'field_revision', 'native_revision' ] as $key ) {
                    if ( isset( $options[ 'expected_' . $key ] ) && ( ! is_string( $options[ 'expected_' . $key ] ) || ! hash_equals( $snapshot[ $key ], $options[ 'expected_' . $key ] ) ) ) {
                        return Atshift_CFS_Write_Guard::conflict();
                    }
                }
            }
            return $this->save_fields_unlocked( $field_data, $post_data, $options );
        }
        finally {
            Atshift_CFS_Write_Guard::release( $lock );
        }
    }


    private function save_fields_unlocked( $field_data, $post_data, $options ) {
        global $wpdb;

        $defaults = [
            'format'            => 'api', // "api" or "input"
            'field_groups'      => [],
            'preserve_field_types' => [],
        ];
        $options = array_merge( $defaults, $options );

        // Log saved fields
        $this->saved_fields = [];
        $fields = [];
        $field_id_lookup = [];
        $parent_fields = [];

        // create post if the ID is missing
        if ( empty( $post_data['ID'] ) ) {
            $post_defaults = [
                'post_title'                => 'My CFS post',
                'post_content'              => '',
                'post_content_filtered'     => '',
                'post_excerpt'              => '',
                'to_ping'                   => '',
                'pinged'                    => '',
            ];
            $post_data = array_merge( $post_defaults, $post_data );
            $post_id = wp_insert_post( $post_data );
        }
        else {
            $post_id = (int) $post_data['ID'];

            if ( 1 < count( $post_data ) ) {
                $wpdb->update( $wpdb->posts, $post_data, [ 'ID' => $post_id ] );
                clean_post_cache( $post_id );
            }
        }

        // For input forms, get the group IDs from the HTTP POST
        // Otherwise, the field group might not match anymore (e.g. the taxonomy changed)
        if ( 'input' == $options['format'] ) {
            $group_ids = $options['field_groups'];
        }
        elseif ( 'api' == $options['format'] ) {

            // For revisions, get the parent post's field groups
            if ( wp_is_post_revision( $post_id ) ) {
                $revision_id = wp_is_post_revision( $post_id );
                $group_ids = $this->get_matching_groups( $revision_id, true );
            }
            else {
                $group_ids = $this->get_matching_groups( $post_id, true );
            }

            $group_ids = array_keys( $group_ids );
        }

        if ( ! empty( $group_ids ) ) {
            $results = $this->find_input_fields( [ 'group_id' => $group_ids ] );
            foreach ( $results as $result ) {

                // Store all the field objects for the current field group(s)
                $fields[ $result['id'] ] = (object) $result;
            }

            foreach ( $fields as $field ) {
                $api_parent_id = $this->get_api_parent_field_id( $field, $fields );

                // Layout containers are transparent to the public API. Only Loop
                // fields introduce another level in the saved value structure.
                $lookup_key = $api_parent_id . ':' . $field->name;

                // Prefer a direct child without changing the existing order among layout fields.
                if ( isset( $field_id_lookup[ $lookup_key ] ) ) {
                    $existing_field = $fields[ $field_id_lookup[ $lookup_key ] ];
                    if ( (int) $existing_field->parent_id === $api_parent_id && (int) $field->parent_id !== $api_parent_id ) {
                        continue;
                    }
                }

                $field_id_lookup[ $lookup_key ] = $field->id;

                if ( 0 === $api_parent_id ) {
                    $parent_fields[ $field->name ] = $field->id;
                }
            }
        }

        // If this is an API call, flatten the data!
        $preserved_input_field_ids = [];

        if ( 'api' == $options['format'] ) {
            $field_ids = [];

            foreach ( $field_data as $field_name => $junk ) {
                if ( isset( $parent_fields[ $field_name ] ) ) {
                    $field_ids[] = (int) $parent_fields[ $field_name ];
                }
            }

            $field_ids = array_values( array_filter( array_map( 'absint', $field_ids ) ) );

            if ( ! empty( $field_ids ) ) {
                $field_id_placeholders = implode( ',', array_fill( 0, count( $field_ids ), '%d' ) );

                $sql = $wpdb->prepare(
                    "
            DELETE v, m
            FROM {$wpdb->prefix}cfs_values v
            LEFT JOIN {$wpdb->postmeta} m ON m.meta_id = v.meta_id
            WHERE v.post_id = %d AND (v.field_id IN ($field_id_placeholders) OR v.base_field_id IN ($field_id_placeholders))",
                    array_merge( [ absint( $post_id ) ], $field_ids, $field_ids )
                );
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with sanitized field and post IDs.
                $wpdb->query( $sql );
            }
        }
        elseif ( 'input' == $options['format'] ) {

            // If saving raw input, delete existing postdata
            $results = $this->find_input_fields( [ 'group_id' => $group_ids ] );
            $preserved_input_field_ids = $this->get_preserved_input_field_ids( $post_id, $fields, $options['preserve_field_types'] );
            if ( ! empty( $results ) ) {
                $field_ids = [];
                foreach ( $results as $result ) {
                    $field_ids[] = $result['id'];
                }
                $field_ids = array_values( array_filter( array_map( 'absint', $field_ids ) ) );
                $field_ids = array_values( array_diff( $field_ids, $preserved_input_field_ids ) );

                if ( ! empty( $field_ids ) ) {
                    $field_id_placeholders = implode( ',', array_fill( 0, count( $field_ids ), '%d' ) );

                    $sql = $wpdb->prepare(
                        "
                DELETE v, m
                FROM {$wpdb->prefix}cfs_values v
                LEFT JOIN {$wpdb->postmeta} m ON m.meta_id = v.meta_id
                WHERE v.post_id = %d AND v.field_id IN ($field_id_placeholders)",
                        array_merge( [ absint( $post_id ) ], $field_ids )
                    );
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with sanitized field and post IDs.
                    $wpdb->query( $sql );
                }
            }
        }

        // Save recursively
        $field_data = stripslashes_deep( $field_data );

        foreach ( $field_data as $field_id => $field_array ) {
            $this->save_fields_recursive(
                [
                    'field_id'              => $field_id,
                    'field_array'           => $field_array,
                    'post_id'               => $post_id,
                    'parent_id'             => 0,
                    'all_fields'            => $fields,
                    'hierarchy'             => [],
                    'format'                => $options['format'],
                    'field_id_lookup'       => $field_id_lookup,
                    'weight'                => 0,
                    'depth'                 => 0,
                    'preserve_field_types'  => $options['preserve_field_types'],
                ]
            );
        }

        // Clear the cache
        $this->cache[ $post_id ] = null;

		/**
		 * Fires after atshift Fields values are updated through any save path.
		 *
		 * @param int   $post_id Saved post ID.
		 * @param array $field_data Submitted field data.
		 */
		do_action( 'atshift_cfs_values_updated', $post_id, $field_data );

        return $post_id;
    }


    /*
    ================================================================
        Extend save_fields to support loop fields
    ================================================================
    */
    private function save_fields_recursive( $params ) {
        global $wpdb;

        $field_type = 'loop';
        $field_id = $params['field_id'];
        $field_array = (array) $params['field_array'];

        if ( 0 == $params['depth'] % 2 ) {

            // If not raw input, then field_id is actually the field name, and
            // we need to lookup the ID from the "field_id_lookup" array
            if ( 'input' != $params['format'] ) {
                $field_name = $field_id;
                $lookup_key = $params['parent_id'] . ':' . $field_name;

                if ( ! isset( $params['field_id_lookup'][ $lookup_key ] ) ) {
                    return;
                }

                $field_id = (int) $params['field_id_lookup'][ $lookup_key ];
            }

            // Exit if the field is missing
            if ( ! isset( $params['all_fields'][ $field_id ] ) ) {
                return;
            }

            $field_type = $params['all_fields'][ $field_id ]->type;
        }

        // We've found the values
        if ( isset( $field_array['value'] ) || 'loop' != $field_type ) {
            $values = isset( $field_array['value'] ) ? $field_array['value'] : $field_array;

            // Scalar fields inside loops arrive as one-item arrays. Normalize those
            // values here and reject malformed nested arrays before field handlers run.
            if ( $this->is_scalar_field_type( $field_type ) ) {
                $values = $this->first_scalar_value( $values );
            }

            // Trigger the pre_save hook
            $field = $params['all_fields'][ $field_id ];
            $field->post_id = $params['post_id'];

            if ( 'input' === $params['format'] && $this->should_preserve_existing_field_on_save( $field, $params['post_id'], $params['preserve_field_types'] ) ) {
                return;
            }

            $values = atshift_fields_maintenance_for_custom_field_suite()->fields[ $field_type ]->pre_save( $values, $field );

            $sub_weight = 0;

            foreach ( (array) $values as $value ) {
                // Insert into postmeta
                $data = [
                    'post_id'       => $params['post_id'],
                    'meta_key'      => $params['all_fields'][ $field_id ]->name,
                    'meta_value'    => $value,
                ];

                $wpdb->insert( $wpdb->postmeta, $data );
                $meta_id = $wpdb->insert_id;

                // Get the top-level field ID from the hierarchy array
                $base_field_id = empty( $params['hierarchy'] ) ? 0 : $params['hierarchy'][0];

                // Insert into cfs_values
                $data = [
                    'field_id'          => $field_id,
                    'meta_id'           => $meta_id,
                    'post_id'           => $params['post_id'],
                    'base_field_id'     => $base_field_id,
                    'hierarchy'         => implode( ':', $params['hierarchy'] ),
                    'depth'             => floor( count( $params['hierarchy'] ) / 2 ),
                    'weight'            => $params['weight'],
                    'sub_weight'        => $sub_weight,
                ];

                $wpdb->insert( $wpdb->prefix . 'cfs_values', $data );
                $sub_weight++;

                // Update log
                $this->saved_fields[ $field_id ] = true;
            }
        }
        // Keep recursing
        else {
            foreach ( $field_array as $sub_field_id => $sub_field_array ) {
                $new_params = $params;
                $new_params['field_array'] = $sub_field_array;
                $new_params['field_id'] = $sub_field_id;
                $new_params['weight'] = $field_id;
                $new_params['depth']++;

                // If not raw input, then sub_field_id is actually the field name
                if ( 'input' != $params['format'] ) {
                    if ( 0 == $new_params['depth'] % 2 ) {
                        $lookup_key = $new_params['parent_id'] . ':' . $sub_field_id;

                        if ( ! isset( $params['field_id_lookup'][ $lookup_key ] ) ) {
                            continue;
                        }

                        $sub_field_id = $params['field_id_lookup'][ $lookup_key ];
                    }
                    else {
                        $new_params['parent_id'] = $field_id;
                    }
                }

                if ( empty( $new_params['hierarchy'] ) ) {
                    $new_params['hierarchy'][] = $field_id;
                }

                $new_params['hierarchy'][] = $sub_field_id;
                $this->save_fields_recursive( $new_params );
            }
        }
    }


    private function is_scalar_field_type( $field_type ) {
        return in_array( $field_type, [
            'text', 'textarea', 'wysiwyg', 'phone', 'email', 'url', 'number',
            'radio', 'date', 'file', 'color', 'true_false', 'wp_tag',
            'post_title', 'post_content', 'featured_image', 'conditional', 'shortcode', 'embed_code',
        ], true );
    }


    private function get_api_parent_field_id( $field, $fields ) {
        $parent_id = isset( $field->parent_id ) ? (int) $field->parent_id : 0;
        $visited = [];

        while ( 0 < $parent_id && isset( $fields[ $parent_id ] ) && empty( $visited[ $parent_id ] ) ) {
            $visited[ $parent_id ] = true;
            $parent = $fields[ $parent_id ];

            if ( 'loop' === $parent->type ) {
                return $parent_id;
            }

            $parent_id = isset( $parent->parent_id ) ? (int) $parent->parent_id : 0;
        }

        return 0;
    }


    private function should_preserve_existing_field_on_save( $field, $post_id, $preserve_field_types = [] ) {
        if ( ! is_object( $field ) || empty( $field->type ) ) {
            return false;
        }

        if ( in_array( $field->type, (array) $preserve_field_types, true ) ) {
            return true;
        }

        if ( ! isset( atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ] ) ) {
            return false;
        }

        $field_type = atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ];

        if ( ! method_exists( $field_type, 'should_preserve_existing_value_on_save' ) ) {
            return false;
        }

        return (bool) $field_type->should_preserve_existing_value_on_save( $field, $post_id );
    }


    private function get_preserved_input_field_ids( $post_id, $fields, $preserve_field_types = [] ) {
        $preserved_field_ids = [];

        foreach ( $fields as $field_id => $field ) {
            if ( $this->should_preserve_existing_field_on_save( $field, $post_id, $preserve_field_types ) ) {
                $preserved_field_ids[] = absint( $field_id );
            }
        }

        return array_values( array_unique( array_filter( $preserved_field_ids ) ) );
    }


    private function first_scalar_value( $value ) {
        if ( is_scalar( $value ) || null === $value ) {
            return null === $value ? '' : $value;
        }

        foreach ( (array) $value as $item ) {
            if ( is_scalar( $item ) || null === $item ) {
                return null === $item ? '' : $item;
            }
        }

        return '';
    }


    /*
    ================================================================
        Find input fields
    ================================================================
    */
    public function find_input_fields( $params = [] ) {
        global $wpdb;

        $defaults = [
            'post_id'       => false, // a single post ID
            'group_id'      => [],
            'field_id'      => [],
            'field_type'    => [],
            'field_name'    => [],
            'parent_id'     => [],
        ];

        $params = array_merge( $defaults, $params );

        $field_groups = atshift_fields_maintenance_for_custom_field_suite()->field_group->load_field_groups();

        $output = [];

        foreach ( $field_groups as $group_id => $group ) {

            // Exclude by group ID
            if ( ! empty( $params['group_id'] ) && ! in_array( $group_id, (array) $params['group_id'] ) ) {
                continue;
            }

            // Exclude by group ID (groups attached to a specific post)
            if ( ! empty( $params['post_id'] ) ) {
                $post_id = (int) $params['post_id'];
                $matching_group_ids = array_keys( $this->get_matching_groups( $post_id, true ) );
                if ( ! in_array( $group_id, $matching_group_ids ) ) {
                    continue;
                }
            }

            foreach ( $group['fields'] as $field ) {

                // Other exclusions
                if ( ! empty( $params['field_id'] ) && ! in_array( $field['id'], (array) $params['field_id'] ) ) {
                    continue;
                }
                if ( ! empty( $params['parent_id'] ) && ! in_array( $field['parent_id'], (array) $params['parent_id'] ) ) {
                    continue;
                }
                if ( ! empty( $params['field_type'] ) && ! in_array( $field['type'], (array) $params['field_type'] ) ) {
                    continue;
                }
                if ( ! empty( $params['field_name'] ) && ! in_array( $field['name'], (array) $params['field_name'] ) ) {
                    continue;
                }

                // Attach the group ID
                $field['group_id'] = $group_id;

                $output[] = $field;
            }
        }

        return $output;
    }


    /*
    ================================================================
        Get input fields / values for a specific post ID
    ================================================================
    */
    public function get_input_fields( $params = [] ) {
        global $post, $wpdb;

        $fields = $this->find_input_fields( $params );

        $values = $this->get_fields( $post->ID, [ 'format' => 'input' ] );

        $output = [];

        foreach ( $fields as $field ) {
            $field = (object) $field;

            // If no field value exists, set it to NULL
            $field->value = isset( $values[ $field->id ] ) ? $values[ $field->id ] : null;

            if ( ! isset( $field->value ) && isset( $field->options['default_value'] ) ) {
                $field->value = $field->options['default_value'];
            }

            $output[ $field->id ] = $field;
        }

        return atshift_cfs_apply_filters_compat( 'cfs_get_input_fields', 'atshift_cfs_get_input_fields', $output, $params );
    }


    /*
    ================================================================
        Determine which field groups to use for the current post
    ================================================================
    */
    public function get_matching_groups( $params, $skip_roles = false ) {
        global $wpdb, $current_user;

        $ignored_rule_types = [];
        $post_id = 0;

        // Set post ID
        if ( ! is_array( $params ) ) {
            $post_id = (int) $params;

            if ( wp_is_post_revision( $post_id ) ) {
                $post_id = wp_is_post_revision( $post_id );
            }

            $rule_types = [
                'post_ids' => $post_id
            ];
        }
        else {
            $rule_types = $params;
            if ( isset( $rule_types['_ignore_rule_types'] ) ) {
                $ignored_rule_types = array_map( 'sanitize_key', (array) $rule_types['_ignore_rule_types'] );
                unset( $rule_types['_ignore_rule_types'] );
            }
        }

        // Detect post_types / page_templates if they weren't sent
        if ( ! empty( $rule_types[ 'post_ids' ] ) ) {
            $rule_types['post_ids'] = array_map( 'absint', (array) $rule_types['post_ids'] );
            $post_id = reset( $rule_types['post_ids'] );

            if ( ! isset( $rule_types['post_types'] ) ) {
                $rule_types['post_types'] = [];

                foreach ( $rule_types['post_ids'] as $pid ) {
                    $post_type = get_post_type( $pid );

                    if ( ! in_array( $post_type, $rule_types['post_types'] ) ) {
                        $rule_types['post_types'][] = $post_type;
                    }
                }
            }

            if ( ! isset( $rule_types['post_formats'] ) ) {
                $rule_types['post_formats'] = [];

                foreach ( $rule_types['post_ids'] as $pid ) {
                    $post_format = get_post_format( $pid );

                    // Prevent post_format = false
                    $post_format = ( false === $post_format ) ? 'standard' : $post_format;

                    if ( ! in_array( $post_format, $rule_types['post_formats'] ) ) {
                        $rule_types['post_formats'][] = $post_format;
                    }
                }
            }

            if ( ! isset( $rule_types['page_templates'] ) ) {
                $rule_types['page_templates'] = [];

                foreach ( $rule_types['post_ids'] as $pid ) {
                    $page_template = get_post_meta( $pid, '_wp_page_template', true );

                    if ( ! empty( $page_template ) && ! in_array( $page_template, $rule_types['page_templates'] ) ) {
                        $rule_types['page_templates'][] = $page_template;
                    }
                }
            }
        }

        // Set defaults
        $rule_types = array_merge(
            [
                'post_types'        => [],
                'post_formats'      => [],
                'user_roles'        => $current_user->roles,
                'term_ids'          => [],
                'post_ids'          => [],
                'page_templates'    => []
            ], $rule_types
        );

        // Get all field groups
        $field_groups = atshift_fields_maintenance_for_custom_field_suite()->field_group->load_field_groups();

        // Ignore user_roles if used within get_fields
        if ( false !== $skip_roles ) {
            unset( $rule_types['user_roles'] );
        }

        foreach ( $field_groups as $group_id => $result ) {
            $fail = false;

            $rules = $result['rules'];
            $extras = $result['extras'];

            foreach ( $rule_types as $rule_type => $value ) {
                if ( in_array( $rule_type, $ignored_rule_types, true ) ) {
                    continue;
                }

                if ( ! empty( $rules[ $rule_type ] ) ) {

                    // Only lookup a post's term IDs if the rule exists
                    if ( 'term_ids' == $rule_type && empty( $value ) && 0 < $post_id ) {
                        $sql = "
                        SELECT tt.term_id
                        FROM $wpdb->term_taxonomy tt
                        INNER JOIN $wpdb->term_relationships tr ON tr.term_taxonomy_id = tt.term_taxonomy_id AND tr.object_id = %d";
                        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared on this line with a sanitized post ID.
                        $value = $wpdb->get_col( $wpdb->prepare( $sql, $post_id ) );
                    }

                    $operator = isset( $rules[ $rule_type ]['operator'] ) ? (array) $rules[ $rule_type ]['operator'] : [ '==' ];
                    $rule_values = isset( $rules[ $rule_type ]['values'] ) ? $this->flatten_scalar_values( $rules[ $rule_type ]['values'] ) : [];
                    $current_values = $this->flatten_scalar_values( $value );
                    $in_array = ( 0 < count( array_intersect( $current_values, $rule_values ) ) );

                    if ( ( $in_array && '!=' == $operator[0] ) || ( ! $in_array && '==' == $operator[0] ) ) {
                        $fail = true;
                    }
                }
            }

            if ( ! $fail ) {
                $temp[] = [
                    'post_id' => $group_id,
                    'post_title' => $result['title'],
                    'order' => empty( $extras['order'] ) ? 0 : (int) $extras['order']
                ];
            }
        }

        $matches = [];

        // Sort the field groups
        if ( ! empty( $temp ) ) {
            $temp = $this->array_orderby( $temp, 'order' );
            foreach ( $temp as $values ) {
                $matches[ $values['post_id'] ] = $values['post_title'];
            }
        }

        // Allow for overrides
        return atshift_cfs_apply_filters_compat( 'cfs_matching_groups', 'atshift_cfs_matching_groups', $matches, $params, $rule_types );
    }


    /*
    ================================================================
        Replace a value within a multidimensional array
    ================================================================
    */
    private function assemble_value_array( &$field_data, $hierarchy, $field, $field_value = false, $options = false ) {
        $value = &$field_data;

        foreach ( explode( ':', $hierarchy ) as $i ) {
            $value = &$value[ $i ];
        }

        if ( false !== $field_value ) {
            $value = (array) $value;
            $value[] = $field_value;
        }
        else {
            if ( ! isset( atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ] ) ) {
                return;
            }

            $value = atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ]->prepare_value( $value, $field );

            if ( 'api' == $options['format'] ) {
                $value = atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ]->format_value_for_api( $value, $field );
            }
            elseif ( 'input' == $options['format'] ) {
                $value = atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ]->format_value_for_input( $value, $field );
            }
        }
    }


    /*
    ================================================================
        MySQL "ORDER BY" for PHP associative arrays
        @link https://gist.github.com/mgibbs189/4634604
    ================================================================
    */
    private function array_orderby() {
        $args = func_get_args();
        $data = array_shift( $args );

        if ( ! is_array( $data ) ) {
            return [];
        }

        $multisort_params = [];
        foreach ( $args as $n => $field ) {
            if ( is_string( $field ) ) {
                $tmp = [];
                foreach ( $data as $row ) {
                    $tmp[] = $row[ $field ];
                }
                $args[ $n ] = $tmp;
            }
            $multisort_params[] = &$args[ $n ];
        }

        $multisort_params[] = &$data;
        call_user_func_array( 'array_multisort', $multisort_params );
        return end( $multisort_params );
    }
}

atshift_fields_maintenance_for_custom_field_suite()->api = new Atshift_CFS_api();
