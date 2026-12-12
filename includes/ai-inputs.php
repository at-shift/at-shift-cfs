<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Reference helpers are bound to an editable post and one applicable field. */
class Atshift_CFS_AI_Inputs {
    const MEDIA = [ 'file', 'gallery', 'featured_image' ];
    const TERMS = [ 'term', 'wp_category', 'wp_tag' ];

    public function search_field_options( $input ) { return $this->run( $input, 'search' ); }
    public function upload_field_file( $input ) { return $this->run( $input, 'upload' ); }
    public function create_field_term( $input ) { return $this->run( $input, 'terms' ); }

    private function run( $input, $mode ) {
        $service = new Atshift_CFS_AI_Service();
        if ( ! $service->can_access( $input ) ) { return new WP_Error( 'atshift_cfs_access_denied', 'The post cannot be edited.' ); }
        $lock = Atshift_CFS_Write_Guard::acquire( (int) $input['post_id'] );
        if ( is_wp_error( $lock ) ) { return $lock; }
        try {
            $field = $service->get_input_field( $input );
            if ( is_wp_error( $field ) ) { return $field; }
            if ( in_array( $field['type'], Atshift_CFS_AI_Native::TYPES, true ) && ! Atshift_CFS_AI_Native::can_write( $field ) ) {
                throw new RuntimeException( 'atshift_cfs_native_denied' );
            }
            if ( 'search' === $mode ) { return $this->search( $field, $input ); }
            $ability = 'upload' === $mode ? 'upload-field-file' : 'create-field-term';
            if ( ! Atshift_CFS_AI_Settings::exposed( 'atshift-fields/' . $ability ) ) { throw new RuntimeException( 'atshift_cfs_operation_disabled' ); }
            $snapshot = Atshift_CFS_Write_Guard::snapshot( $field['post_id'] );
            if ( 'draft' !== $snapshot['post']['post_status'] && ! Atshift_CFS_AI_Service::can_update_live( $field['post_id'] ) ) { throw new RuntimeException( 'atshift_cfs_not_draft' ); }
            if ( ! isset( $input['expected_revision'] ) || ! is_string( $input['expected_revision'] ) || ! hash_equals( $snapshot['revision'], $input['expected_revision'] ) ) {
                return Atshift_CFS_Write_Guard::conflict();
            }
            return 'upload' === $mode ? $this->upload( $field, $input ) : $this->create_term( $field, $input );
        }
        catch ( RuntimeException $error ) {
            $code = 0 === strpos( $error->getMessage(), 'atshift_cfs_' ) ? $error->getMessage() : 'atshift_cfs_operation_failed';
            return new WP_Error( $code, 'The field resource operation could not be completed. Check the field scope, permissions and input.' );
        }
        finally { Atshift_CFS_Write_Guard::release( $lock ); }
    }

    private function taxonomies( $field ) {
        if ( ! in_array( $field['type'], self::TERMS, true ) ) { throw new RuntimeException( 'atshift_cfs_wrong_field_type' ); }
        $names = 'term' === $field['type']
            ? ( ! empty( $field['options']['taxonomies'] ) ? $field['options']['taxonomies'] : get_taxonomies( [ 'public' => true ] ) )
            : [ substr( Atshift_CFS_AI_Native::key( $field ), 6 ) ];
        return array_values( array_filter( $names, static function( $name ) {
            $taxonomy = get_taxonomy( $name );
            return $taxonomy && current_user_can( $taxonomy->cap->assign_terms );
        } ) );
    }

    private function search( $field, $input ) {
        $term = isset( $input['search'] ) ? $input['search'] : '';
        $page = isset( $input['page'] ) ? $input['page'] : 1;
        if ( ! is_string( $term ) || strlen( $term ) > 200 || ! is_int( $page ) || $page < 1 || $page > 500 ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
        $term = sanitize_text_field( $term );
        $offset = ( $page - 1 ) * 20;
        $type = $field['type'];
        $items = [];
        $count = 0;
        if ( in_array( $type, self::MEDIA, true ) || 'relationship' === $type ) {
            $media = in_array( $type, self::MEDIA, true );
            if ( $media && ! current_user_can( 'upload_files' ) ) { throw new RuntimeException( 'atshift_cfs_reference_denied' ); }
            $types = $media ? [ 'attachment' ] : ( $field['options']['post_types'] ?? [] );
            if ( ! $types ) { $types = array_values( get_post_types( [ 'public' => true ] ) ); }
            if ( ! $media ) { $types = array_values( array_diff( $types, [ 'attachment', 'revision', ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE ] ) ); }
            if ( ! $types ) { return [ 'items' => [], 'next_page' => null ]; }
            $query = [ 'post_type' => $types, 'post_status' => $media ? 'inherit' : [ 'publish', 'private' ], 's' => $term,
                'posts_per_page' => 20, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true ];
            if ( $media && ( 'file' !== $type || 'image' === ( $field['options']['file_type'] ?? '' ) ) ) { $query['post_mime_type'] = 'image'; }
            $posts = ( new WP_Query( $query ) )->posts;
            $count = count( $posts );
            foreach ( $posts as $post ) {
                try {
                    if ( $media ) { Atshift_CFS_AI_Values::attachment( (int) $post->ID, 'file' !== $type || 'image' === ( $field['options']['file_type'] ?? '' ) ); }
                    else { Atshift_CFS_AI_Values::normalize( $field, [ (int) $post->ID ] ); }
                    $items[] = [ 'id' => (int) $post->ID, 'label' => $post->post_title, 'type' => $post->post_type ];
                }
                catch ( RuntimeException $error ) { continue; }
            }
        }
        elseif ( in_array( $type, self::TERMS, true ) ) {
            $taxonomies = $this->taxonomies( $field );
            if ( ! $taxonomies ) { throw new RuntimeException( 'atshift_cfs_reference_denied' ); }
            $terms = get_terms( [ 'taxonomy' => $taxonomies, 'hide_empty' => false, 'search' => $term,
                'number' => 20, 'offset' => $offset, 'orderby' => 'term_id', 'order' => 'ASC' ] );
            if ( is_wp_error( $terms ) ) { return $terms; }
            $count = count( $terms );
            foreach ( $terms as $item ) { $items[] = [ 'id' => (int) $item->term_id, 'label' => $item->name, 'taxonomy' => $item->taxonomy, 'parent' => (int) $item->parent ]; }
        }
        elseif ( 'user' === $type ) {
            if ( ! current_user_can( 'list_users' ) ) { throw new RuntimeException( 'atshift_cfs_reference_denied' ); }
            $users = get_users( [ 'blog_id' => get_current_blog_id(), 'search' => '' === $term ? '' : '*' . $term . '*',
                'search_columns' => [ 'display_name' ], 'number' => 20, 'offset' => $offset,
                'orderby' => 'ID', 'order' => 'ASC', 'fields' => [ 'ID', 'display_name' ] ] );
            $count = count( $users );
            foreach ( $users as $user ) { $items[] = [ 'id' => (int) $user->ID, 'label' => $user->display_name ]; }
        }
        else { throw new RuntimeException( 'atshift_cfs_wrong_field_type' ); }
        // Pagination advances through candidates, even when capability checks remove every item.
        return [ 'field_id' => $field['id'], 'items' => $items, 'next_page' => 20 === $count && $page < 500 ? $page + 1 : null ];
    }

    private function create_term( $field, $input ) {
        $taxonomies = $this->taxonomies( $field );
        $name = $input['name'] ?? null;
        $taxonomy = $input['taxonomy'] ?? '';
        $parent = $input['parent'] ?? 0;
        if ( ! is_string( $taxonomy ) || ! in_array( $taxonomy, $taxonomies, true ) || ! current_user_can( get_taxonomy( $taxonomy )->cap->manage_terms ) ) {
            throw new RuntimeException( 'atshift_cfs_reference_denied' );
        }
        if ( ! is_string( $name ) || strlen( $name ) > 200 || '' === trim( sanitize_text_field( $name ) ) || ! is_int( $parent ) || $parent < 0
            || ( $parent && ( ! is_taxonomy_hierarchical( $taxonomy ) || ! term_exists( $parent, $taxonomy ) ) ) ) {
            throw new RuntimeException( 'atshift_cfs_invalid_type' );
        }
        $name = sanitize_text_field( $name );
        $existing = term_exists( $name, $taxonomy, $parent );
        $result = $existing ?: wp_insert_term( $name, $taxonomy, [ 'parent' => $parent ] );
        if ( is_wp_error( $result ) ) {
            if ( 'term_exists' !== $result->get_error_code() ) { return $result; }
            $result = [ 'term_id' => $result->get_error_data() ];
            $existing = true;
        }
        return [ 'term_id' => (int) $result['term_id'], 'taxonomy' => $taxonomy, 'created' => ! $existing, 'assigned' => false ];
    }

    private function upload( $field, $input ) {
        if ( ! in_array( $field['type'], self::MEDIA, true ) || ! current_user_can( 'upload_files' ) ) { throw new RuntimeException( 'atshift_cfs_reference_denied' ); }
        $name = $input['filename'] ?? null;
        $base64 = $input['content_base64'] ?? null;
        if ( ! is_string( $name ) || strlen( $name ) > 200 || sanitize_file_name( $name ) !== $name || wp_basename( $name ) !== $name
            || ! is_string( $base64 ) || strlen( $base64 ) > 1398104 ) { throw new RuntimeException( 'atshift_cfs_invalid_type' ); }
        $bytes = base64_decode( $base64, true );
        if ( false === $bytes || '' === $bytes || strlen( $bytes ) > min( 1048576, wp_max_upload_size() ) || base64_encode( $bytes ) !== $base64 ) { throw new RuntimeException( 'atshift_cfs_invalid_file' ); }
        $mimes = array_intersect( get_allowed_mime_types(), [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf', 'text/plain' ] );
        if ( 'file' !== $field['type'] || 'image' === ( $field['options']['file_type'] ?? '' ) ) {
            $mimes = array_filter( $mimes, static function( $mime ) { return 0 === strpos( $mime, 'image/' ); } );
        }
        $filetype = wp_check_filetype( $name, $mimes );
        if ( ! $filetype['type'] ) { throw new RuntimeException( 'atshift_cfs_invalid_file' ); }
        if ( is_multisite() && ( ! is_upload_space_available() || strlen( $bytes ) > get_upload_space_available() ) ) { throw new RuntimeException( 'atshift_cfs_upload_quota' ); }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        $filesystem = new WP_Filesystem_Direct( null );
        $temp = wp_tempnam( $name );
        if ( ! $temp ) { throw new RuntimeException( 'atshift_cfs_upload_failed' ); }
        try {
            if ( ! $filesystem->put_contents( $temp, $bytes, 0600 ) ) { throw new RuntimeException( 'atshift_cfs_upload_failed' ); }
            $checked = wp_check_filetype_and_ext( $temp, $name, $mimes );
            if ( $checked['type'] !== $filetype['type'] || ! $checked['ext'] ) { throw new RuntimeException( 'atshift_cfs_invalid_file' ); }
            if ( 0 === strpos( $filetype['type'], 'image/' ) ) {
                if ( ! function_exists( 'wp_getimagesize' ) ) { throw new RuntimeException( 'atshift_cfs_upload_unavailable' ); }
                $size = wp_getimagesize( $temp );
                if ( ! $size || $size[0] * $size[1] > 16000000 ) { throw new RuntimeException( 'atshift_cfs_invalid_file' ); }
            }
            // Repeated delivery of the same bytes by this account reuses its own attachment.
            $hash = hash( 'sha256', get_current_user_id() . ':' . $field['post_id'] . ':' . $field['id'] . ':' . $name . ':' . $bytes );
            $existing = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'author' => get_current_user_id(),
                'post_parent' => $field['post_id'], 'meta_key' => '_atshift_cfs_mcp_upload', 'meta_value' => $hash, 'numberposts' => 1 ] );
            if ( $existing && is_readable( get_attached_file( $existing[0]->ID ) ) ) { return [ 'attachment_id' => (int) $existing[0]->ID, 'created' => false, 'assigned' => false ]; }
            $id = media_handle_sideload( [ 'name' => $name, 'tmp_name' => $temp, 'error' => 0, 'size' => strlen( $bytes ) ], $field['post_id'] );
            if ( is_wp_error( $id ) ) { return $id; }
            update_post_meta( $id, '_atshift_cfs_mcp_upload', $hash );
            return [ 'attachment_id' => (int) $id, 'created' => true, 'assigned' => false ];
        }
        finally { if ( $filesystem->exists( $temp ) ) { $filesystem->delete( $temp ); } }
    }
}
