<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Revision-bound field operations. Layout containers never change the saved data shape. */
class Atshift_CFS_AI_Service {
    private $layouts = [ 'tab', 'group', 'box', 'accordion' ];

    public function can_access( $input ) {
        $id = is_array( $input ) && isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
        clean_post_cache( $id );
        $post = $id ? get_post( $id ) : null;
        return is_user_logged_in() && $post instanceof WP_Post && ! wp_is_post_revision( $id )
            && ! in_array( $post->post_status, [ 'trash', 'auto-draft' ], true )
            && ! in_array( $post->post_type, [ ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE ], true )
            && current_user_can( 'edit_post', $id );
    }

    public function get_field_schema( $input ) { return $this->run( $input, 'schema' ); }
    public function get_current_values( $input ) { return $this->run( $input, 'read' ); }
    public function validate_field_values( $input ) { return $this->run( $input, 'validate' ); }
    public function save_draft( $input ) { return $this->run( $input, 'save' ); }
    public function update_published_fields( $input ) { return $this->run( $input, 'update' ); }
    public static function can_update_live( $post_id ) {
        $type = get_post_type_object( get_post_type( $post_id ) );
        return in_array( get_post_status( $post_id ), [ 'publish', 'private', 'future' ], true )
            && $type && current_user_can( 'edit_post', $post_id ) && current_user_can( $type->cap->publish_posts )
            && Atshift_CFS_AI_Settings::exposed( 'atshift-fields/update-published-fields' );
    }
    /** Internal helper: never registered as an ability or a generic schema editor. */
    public function get_input_field( $input ) { return $this->run( $input, 'field' ); }
    public function validate_publication( $input ) { return $this->run( $input, 'publication-validation' ); }

    private function run( $input, $mode ) {
        global $wpdb;
        if ( ! $this->can_access( $input ) ) {
            return new WP_Error( 'atshift_cfs_access_denied', 'The post is unavailable or cannot be edited.' );
        }
        $post_id = (int) $input['post_id'];
        $lock = Atshift_CFS_Write_Guard::acquire( $post_id );
        if ( is_wp_error( $lock ) ) {
            return $lock;
        }
        $transaction = false;
        $native_plan = [];
        try {
            if ( in_array( $mode, [ 'save', 'update' ], true ) ) {
                Atshift_CFS_Write_Guard::begin();
                $transaction = true;
            }
            $snapshot = Atshift_CFS_Write_Guard::snapshot( $post_id, $transaction );
            if ( ! $this->can_access( $input ) ) {
                return new WP_Error( 'atshift_cfs_access_denied', 'The post is unavailable or cannot be edited.' );
            }
            if ( in_array( $mode, [ 'validate', 'save', 'update', 'publication-validation' ], true ) ) {
                $live = in_array( $mode, [ 'validate', 'update' ], true ) && self::can_update_live( $post_id );
                if ( 'update' === $mode && ( ! $live || ( $input['confirmed'] ?? null ) !== true ) ) {
                    return new WP_Error( 'atshift_cfs_live_update_denied', 'Live updates need explicit site permission, publication capability and confirmation.' );
                }
                if ( 'draft' !== $snapshot['post']['post_status'] && ! $live ) {
                    return new WP_Error( 'atshift_cfs_not_draft', 'Only an existing draft can be updated.' );
                }
                if ( empty( $input['expected_revision'] ) || ! is_string( $input['expected_revision'] ) || ! hash_equals( $snapshot['revision'], $input['expected_revision'] ) ) {
                    return Atshift_CFS_Write_Guard::conflict();
                }
            }
            Atshift_CFS_Write_Guard::clear_cache( $post_id );
            $plugin = atshift_fields_maintenance_for_custom_field_suite();
            $matching = $plugin->api->get_matching_groups( $post_id );
            $group_id = isset( $input['group_id'] ) ? absint( $input['group_id'] ) : 0;
            if ( $group_id && ! isset( $matching[ $group_id ] ) ) {
                return new WP_Error( 'atshift_cfs_group_unavailable', 'The field group is unavailable for this post.' );
            }
            $groups = $group_id ? [ $group_id ] : array_keys( $matching );
            foreach ( $groups as $id ) {
                wp_cache_delete( $id, 'post_meta' );
            }
            $plugin->field_group->cache = [];
            $fields = $groups ? array_column( $plugin->api->find_input_fields( [ 'group_id' => $groups ] ), null, 'id' ) : [];
            foreach ( $fields as $id => &$field ) {
                $field['id'] = (int) $id;
                $field['parent_id'] = (int) $field['parent_id'];
                $field['parent_loop_id'] = $this->parent_loop( $id, $fields );
                $field['post_id'] = $post_id;
            }
            unset( $field );
            if ( 'field' === $mode ) {
                $id = isset( $input['field_id'] ) ? (int) $input['field_id'] : 0;
                return isset( $fields[ $id ] ) ? $fields[ $id ] : new WP_Error( 'atshift_cfs_field_unavailable', 'The field is unavailable for this post.' );
            }
            $tree = Atshift_CFS_AI_Store::tree( $snapshot['records'] );
            Atshift_CFS_AI_Native::overlay( $tree, $fields, $snapshot );
            $this->attach_refs( $tree, $fields, $snapshot['revision'], $post_id );
            if ( 'schema' === $mode ) {
                return $this->schema( $post_id, $fields );
            }
            if ( 'read' === $mode ) {
                return $this->view( $snapshot, $tree, $fields );
            }
            if ( 'publication-validation' === $mode ) {
                $errors = $plugin->form->validate_ai_fields( $this->form_values( $tree, $fields ), array_map( static function( $field ) { return (object) $field; }, $fields ) );
                return [ 'valid' => ! $errors, 'errors' => array_values( array_unique( $errors ) ) ];
            }
            $operations = $input['operations'] ?? null;
            if ( ! is_array( $operations ) || ! $operations || array_keys( $operations ) !== range( 0, count( $operations ) - 1 ) || count( $operations ) > 100 || strlen( serialize( $operations ) ) > 1048576 ) {
                return new WP_Error( 'atshift_cfs_invalid_operations', 'Provide an ordered list of 1 to 100 field operations (maximum 1 MiB).' );
            }
            $touched = [];
            foreach ( $operations as $index => $operation ) {
                $this->apply( $tree, $fields, $operation, $index, $touched );
            }
            $native_plan = Atshift_CFS_AI_Native::plan( $tree, $fields, $touched );
            foreach ( $fields as $id => $field ) {
                $key = Atshift_CFS_AI_Native::key( $field );
                if ( isset( $native_plan[ $key ] ) && ! $field['parent_loop_id'] ) {
                    $tree[ $id ] = [ '_native' => $native_plan[ $key ]['value'] ];
                    $touched[ $id ] = true;
                }
            }
            $definitions = [];
            foreach ( $fields as $id => $field ) {
                $root = $id;
                while ( $fields[ $root ]['parent_loop_id'] ) {
                    $root = $fields[ $root ]['parent_loop_id'];
                }
                if ( isset( $touched[ $root ] ) ) {
                    $cursor = $id;
                    do {
                        $definitions[ $cursor ] = (object) $fields[ $cursor ];
                        $cursor = $fields[ $cursor ]['parent_id'];
                    } while ( $cursor && isset( $fields[ $cursor ] ) );
                }
            }
            $errors = $plugin->form->validate_ai_fields( $this->form_values( $tree, $fields ), $definitions );
            if ( $errors ) {
                return [ 'valid' => false, 'saved' => false, 'errors' => array_values( array_unique( $errors ) ) ];
            }
            $custom_touched = array_filter( $touched, static function( $id ) use ( $tree ) { return ! isset( $tree[ $id ]['_native'] ); }, ARRAY_FILTER_USE_KEY );
            $records = array_values( array_filter( $snapshot['records'], static function( $record ) use ( $custom_touched ) {
                $root = (int) $record['base_field_id'] ?: (int) $record['field_id'];
                return ! isset( $custom_touched[ $root ] );
            } ) );
            $records = array_merge( $records, Atshift_CFS_AI_Store::flatten( array_intersect_key( $tree, $custom_touched ), $post_id ) );
            if ( count( $records ) > 10000 ) {
                throw new RuntimeException( 'atshift_cfs_size_limit' );
            }
            if ( 'validate' === $mode ) {
                return [ 'valid' => true, 'saved' => false, 'preview' => $this->view( $snapshot, $tree, $fields ) ];
            }
            Atshift_CFS_AI_Store::persist( $snapshot['records'], $records, $post_id );
            Atshift_CFS_AI_Native::persist( $native_plan, $snapshot );
            $verified = Atshift_CFS_Write_Guard::snapshot( $post_id, true );
            Atshift_CFS_AI_Native::verify( $native_plan, $snapshot, $verified );
            if ( Atshift_CFS_AI_Store::comparable( $records ) !== Atshift_CFS_AI_Store::comparable( $verified['records'] ) ) {
                throw new RuntimeException( 'atshift_cfs_verification_failed' );
            }
            $tree = Atshift_CFS_AI_Store::tree( $verified['records'] );
            // A taxonomy update can change which field groups apply to this post.
            Atshift_CFS_Write_Guard::clear_cache( $post_id );
            $visible_groups = $plugin->api->get_matching_groups( $post_id );
            $fields = array_filter( $fields, static function( $field ) use ( $visible_groups ) { return isset( $visible_groups[ $field['group_id'] ] ); } );
            Atshift_CFS_AI_Native::overlay( $tree, $fields, $verified );
            $this->attach_refs( $tree, $fields, $verified['revision'], $post_id );
            $result = $this->view( $verified, $tree, $fields );
            Atshift_CFS_Write_Guard::checked( $wpdb->query( 'COMMIT' ) );
            $transaction = false;
            Atshift_CFS_Write_Guard::clear_cache( $post_id );
            try {
                do_action( 'atshift_cfs_values_updated', $post_id, [] );
            }
            catch ( Throwable $error ) {
                // A third-party notification failure cannot undo the committed content.
                $result['notification_failed'] = true;
            }
            return [ 'saved' => true, 'valid' => true ] + $result;
        }
        catch ( RuntimeException $error ) {
            $code = $error->getMessage();
            if ( 0 !== strpos( $code, 'atshift_cfs_' ) ) {
                $code = 'atshift_cfs_operation_failed';
            }
            return new WP_Error( $code, 'The field operation was not saved. Refresh the schema and values, then check the operation and field rules.' );
        }
        finally {
            if ( $transaction ) {
                $wpdb->query( 'ROLLBACK' );
                wp_cache_delete( 'cron', 'options' );
                wp_cache_delete( 'alloptions', 'options' );
            }
            Atshift_CFS_Write_Guard::clear_cache( $post_id );
            foreach ( $native_plan as $key => $entry ) {
                if ( 0 === strpos( $key, 'terms:' ) ) {
                    $ids = array_merge( $entry['value'], Atshift_CFS_AI_Native::value( $entry['field'], $snapshot ) );
                    clean_term_cache( array_unique( $ids ), substr( $key, 6 ) );
                }
            }
            Atshift_CFS_Write_Guard::release( $lock );
        }
    }

    private function parent_loop( $id, $fields ) {
        $visited = [ $id => true ];
        $parent = (int) $fields[ $id ]['parent_id'];
        while ( $parent ) {
            if ( isset( $visited[ $parent ] ) || ! isset( $fields[ $parent ] ) ) {
                throw new RuntimeException( 'atshift_cfs_invalid_structure' );
            }
            $visited[ $parent ] = true;
            if ( 'loop' === $fields[ $parent ]['type'] ) {
                return $parent;
            }
            $parent = (int) $fields[ $parent ]['parent_id'];
        }
        return 0;
    }

    private function attach_refs( &$tree, $fields, $revision, $post_id, $path = [] ) {
        foreach ( $tree as $id => &$node ) {
            if ( isset( $fields[ $id ] ) && 'loop' === $fields[ $id ]['type'] ) {
                $node = array_values( $node );
                foreach ( $node as $index => &$row ) {
                    $row_path = array_merge( $path, [ $id, $index ] );
                    $row['_ref'] = hash_hmac( 'sha256', $post_id . ':' . $revision . ':' . implode( ':', $row_path ), wp_salt( 'auth' ) );
                    $this->attach_refs( $row, $fields, $revision, $post_id, $row_path );
                }
                unset( $row );
            }
        }
        unset( $node );
    }

    private function schema( $post_id, $fields ) {
        $descriptors = [];
        foreach ( $fields as $field ) {
            $type = $field['type'];
            $options = $field['options'];
            $supported = $this->writable( $field ) || 'loop' === $type;
            $descriptors[] = [
                'id' => $field['id'], 'group_id' => (int) $field['group_id'], 'name' => $field['name'],
                'label' => $field['label'], 'description' => $field['notes'] ?? '',
                'type' => $type, 'parent_id' => $field['parent_id'], 'parent_loop_id' => $field['parent_loop_id'],
                'required' => ! empty( $options['required'] ), 'writable' => $supported,
                'layout_only' => in_array( $type, $this->layouts, true ),
                'value_schema' => $supported && 'loop' !== $type ? Atshift_CFS_AI_Values::schema( $type ) : null,
                'storage' => in_array( $type, Atshift_CFS_AI_Native::TYPES, true ) ? 'wordpress' : 'fields',
                'read_only_reason' => $supported ? null : ( in_array( $type, $this->layouts, true ) ? 'layout_only' : 'unsupported_type_or_permission' ),
                'choices' => in_array( $type, [ 'radio', 'conditional', 'select', 'checkbox' ], true ) ? (object) ( $options['choices'] ?? [] ) : (object) [],
                'constraints' => (object) array_intersect_key( $options, array_flip( [ 'min', 'max', 'step', 'limit_min', 'limit_max', 'multiple', 'minute_interval', 'post_types', 'taxonomies', 'taxonomy', 'file_type', 'allowed_providers', 'allow_status', 'allow_visibility', 'allow_date' ] ) ),
                'condition' => isset( $options['conditional_value'] ) ? [ 'parent_id' => $field['parent_id'], 'value' => (string) $options['conditional_value'] ] : null,
                'operations' => 'loop' === $type ? [ 'add-row', 'delete-row', 'move-row' ] : ( $supported ? [ 'set-value' ] : [] ),
                'actions' => 'post_publish' === $type && Atshift_CFS_AI_Publication::can_publish( $field ) ? [ 'set-publication' ] : [],
            ];
        }
        return [ 'post_id' => $post_id, 'schema_version' => 1, 'fields' => $descriptors,
            'save_scope' => self::can_update_live( $post_id ) ? 'confirmed_live_fields_only' : 'existing_draft_only',
            'save_ability' => self::can_update_live( $post_id ) ? 'atshift-fields/update-published-fields' : 'atshift-fields/save-draft' ];
    }

    private function view( $snapshot, $tree, $fields ) {
        return [ 'post_id' => (int) $snapshot['post']['ID'], 'status' => $snapshot['post']['post_status'],
            'revision' => $snapshot['revision'], 'values' => $this->view_values( $tree, $fields, 0 ) ];
    }

    private function view_values( $tree, $fields, $parent_loop ) {
        $values = [];
        foreach ( $fields as $id => $field ) {
            if ( $parent_loop !== $field['parent_loop_id'] || in_array( $field['type'], $this->layouts, true ) ) {
                continue;
            }
            if ( 'loop' === $field['type'] ) {
                $values[ (string) $id ] = [];
                foreach ( $tree[ $id ] ?? [] as $row ) {
                    $values[ (string) $id ][] = [ 'row_ref' => $row['_ref'], 'values' => $this->view_values( $row, $fields, $id ) ];
                }
            }
            else {
                $values[ (string) $id ] = isset( $tree[ $id ]['_native'] ) ? $tree[ $id ]['_native'] : Atshift_CFS_AI_Values::decode( $field, $tree[ $id ] ?? [] );
            }
        }
        return (object) $values;
    }

    private function row_path( $tree, $ref, $path = [] ) {
        foreach ( $tree as $id => $node ) {
            if ( '_ref' === $id || isset( $node['_records'] ) || isset( $node['_native'] ) ) {
                continue;
            }
            foreach ( $node as $index => $row ) {
                $next = array_merge( $path, [ $id, $index ] );
                if ( isset( $row['_ref'] ) && hash_equals( $row['_ref'], $ref ) ) {
                    return $next;
                }
                $found = $this->row_path( $row, $ref, $next );
                if ( null !== $found ) {
                    return $found;
                }
            }
        }
        return null;
    }

    private function &node_at( &$tree, $path ) {
        $node = &$tree;
        foreach ( $path as $key ) {
            $node = &$node[ $key ];
        }
        return $node;
    }

    private function apply( &$tree, $fields, $operation, $index, &$touched ) {
        if ( ! is_array( $operation ) || array_diff( array_keys( $operation ), [ 'op', 'field_id', 'row_ref', 'before_row_ref', 'value', 'values' ] ) ) {
            throw new RuntimeException( 'atshift_cfs_invalid_operation' );
        }
        $op = $operation['op'] ?? '';
        $ref = $operation['row_ref'] ?? '';
        if ( ! is_string( $ref ) ) {
            throw new RuntimeException( 'atshift_cfs_invalid_row' );
        }
        $path = '' === $ref ? [] : $this->row_path( $tree, $ref );
        if ( null === $path ) {
            throw new RuntimeException( 'atshift_cfs_invalid_row' );
        }
        if ( in_array( $op, [ 'delete-row', 'move-row' ], true ) ) {
            if ( ! $path || array_diff( array_keys( $operation ), [ 'op', 'row_ref', 'before_row_ref' ] ) || ( 'delete-row' === $op && isset( $operation['before_row_ref'] ) ) ) {
                throw new RuntimeException( 'atshift_cfs_invalid_operation' );
            }
            $row_index = array_pop( $path );
            $loop_id = end( $path );
            $touched[ $path[0] ] = true;
            $rows = &$this->node_at( $tree, $path );
            $row = $rows[ $row_index ];
            if ( 'delete-row' === $op ) {
                array_splice( $rows, $row_index, 1 );
            }
            else {
                $target = $this->before_index( $rows, $operation['before_row_ref'] ?? '' );
                array_splice( $rows, $row_index, 1 );
                $target -= $target > $row_index ? 1 : 0;
                array_splice( $rows, $target, 0, [ $row ] );
            }
            unset( $rows );
            return;
        }
        $id = $operation['field_id'] ?? 0;
        if ( ! is_int( $id ) || ! isset( $fields[ $id ] ) ) {
            throw new RuntimeException( 'atshift_cfs_unknown_field' );
        }
        $field = $fields[ $id ];
        $parent = $path ? (int) $path[ count( $path ) - 2 ] : 0;
        if ( $field['parent_loop_id'] !== $parent ) {
            throw new RuntimeException( 'atshift_cfs_wrong_parent' );
        }
        $node = &$this->node_at( $tree, $path );
        $touched[ $path ? $path[0] : $id ] = true;
        if ( 'set-value' === $op && array_key_exists( 'value', $operation ) && ! array_key_exists( 'values', $operation ) && ! isset( $operation['before_row_ref'] ) ) {
            $this->set_value( $node, $field, $operation['value'] );
        }
        elseif ( 'add-row' === $op && 'loop' === $field['type'] && ! array_key_exists( 'value', $operation ) ) {
            $values = $operation['values'] ?? [];
            if ( is_object( $values ) ) {
                $values = (array) $values;
            }
            $row = $this->new_row( $id, $values, $fields, 0 );
            $row['_ref'] = 'new:' . $index;
            if ( ! isset( $node[ $id ] ) ) {
                $node[ $id ] = [];
            }
            $position = $this->before_index( $node[ $id ], $operation['before_row_ref'] ?? '' );
            array_splice( $node[ $id ], $position, 0, [ $row ] );
        }
        else {
            throw new RuntimeException( 'atshift_cfs_invalid_operation' );
        }
        unset( $node );
    }

    private function before_index( $rows, $ref ) {
        if ( '' === $ref ) {
            return count( $rows );
        }
        if ( is_string( $ref ) ) {
            foreach ( $rows as $index => $row ) {
                if ( isset( $row['_ref'] ) && hash_equals( $row['_ref'], $ref ) ) {
                    return $index;
                }
            }
        }
        throw new RuntimeException( 'atshift_cfs_wrong_parent' );
    }

    private function new_row( $loop_id, $values, $fields, $depth ) {
        if ( ! is_array( $values ) || $depth > 16 ) {
            throw new RuntimeException( 'atshift_cfs_invalid_row' );
        }
        $row = [];
        foreach ( $fields as $id => $field ) {
            if ( $loop_id === $field['parent_loop_id'] && $this->writable( $field ) && ! array_key_exists( $id, $values ) ) {
                $this->set_value( $row, $field, Atshift_CFS_AI_Values::default_value( $field ) );
            }
        }
        foreach ( $values as $id => $value ) {
            if ( ! ctype_digit( (string) $id ) || ! isset( $fields[ $id ] ) || $loop_id !== $fields[ $id ]['parent_loop_id'] ) {
                throw new RuntimeException( 'atshift_cfs_unknown_field' );
            }
            if ( 'loop' === $fields[ $id ]['type'] ) {
                if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
                    throw new RuntimeException( 'atshift_cfs_invalid_row' );
                }
                $row[ $id ] = [];
                foreach ( $value as $child ) {
                    $child_row = $this->new_row( (int) $id, is_object( $child ) ? (array) $child : $child, $fields, $depth + 1 );
                    $child_row['_ref'] = 'new:' . wp_generate_uuid4();
                    $row[ $id ][] = $child_row;
                }
            }
            else {
                $this->set_value( $row, $fields[ $id ], $value );
            }
        }
        return $row;
    }

    private function writable( $field ) {
        if ( in_array( $field['type'], Atshift_CFS_AI_Native::TYPES, true ) ) { return Atshift_CFS_AI_Native::can_write( $field ); }
        if ( in_array( $field['type'], [ 'embed_code', 'shortcode' ], true ) ) {
            return ! atshift_fields_maintenance_for_custom_field_suite()->fields[ $field['type'] ]->should_preserve_existing_value_on_save( (object) $field, $field['post_id'] );
        }
        return in_array( $field['type'], Atshift_CFS_AI_Values::TYPES, true ) && ( 'user' !== $field['type'] || current_user_can( 'list_users' ) );
    }

    private function set_value( &$node, $field, $value ) {
        if ( ! $this->writable( $field ) ) {
            throw new RuntimeException( 'atshift_cfs_read_only_field' );
        }
        if ( in_array( $field['type'], Atshift_CFS_AI_Native::TYPES, true ) ) {
            $node[ $field['id'] ] = [ '_native' => Atshift_CFS_AI_Native::normalize( $field, $value ) ];
            return;
        }
        $saved = Atshift_CFS_AI_Values::encode( $field, $value );
        if ( $saved === array_column( $node[ $field['id'] ]['_records'] ?? [], 'meta_value' ) ) { return; }
        $node[ $field['id'] ] = [ '_records' => array_map( static function( $value ) use ( $field ) { return [ 'meta_key' => $field['name'], 'meta_value' => $value ]; }, $saved ) ];
    }

    private function form_values( $tree, $fields ) {
        $data = [];
        foreach ( $tree as $id => $node ) {
            if ( '_ref' === $id ) {
                continue;
            }
            if ( isset( $node['_native'] ) ) {
                $data[ $id ] = [ 'value' => 0 === $node['_native'] ? '' : $node['_native'] ];
            }
            elseif ( isset( $node['_records'] ) ) {
                $value = Atshift_CFS_AI_Store::value( $node );
                if ( isset( $fields[ $id ] ) && 'hyperlink' === $fields[ $id ]['type'] ) {
                    $link = (array) Atshift_CFS_AI_Values::decode( $fields[ $id ], $node );
                    $value = $link['url'] ?? '';
                }
                elseif ( isset( $fields[ $id ] ) && 'file' === $fields[ $id ]['type'] && '0' === $value ) { $value = ''; }
                $data[ $id ] = [ 'value' => $value ];
            }
            else {
                $data[ $id ] = [];
                foreach ( $node as $row ) {
                    $data[ $id ][] = $this->form_values( $row, $fields );
                }
            }
        }
        return $data;
    }
}
