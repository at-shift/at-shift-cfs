<?php
// Only run against the isolated database created by prepare-mcp-local.cjs.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'ATSHIFT_CFS_DISPOSABLE' )
    || ! preg_match( '/^fields_mcp_\d{14}$/D', DB_NAME ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
global $wpdb;
$admin = get_user_by( 'login', 'mcp_test_admin' );
if ( ! $admin || ! in_array( 'administrator', $admin->roles, true ) ) { exit( 'The test administrator is required.' ); }
wp_set_current_user( $admin->ID );
$checks = 0;
$posts = $terms = $users = [];
$check = static function( $ok, $label ) use ( &$checks ) {
    if ( ! $ok ) { throw new RuntimeException( $label ); }
    echo 'PASS: ' . $label . "\n";
    $checks++;
};
$service = new Atshift_CFS_AI_Service();
$code = static function( $result ) { return is_wp_error( $result ) ? $result->get_error_code() : wp_json_encode( $result ); };
try {
    $post = wp_insert_post( [ 'post_title' => 'Original title', 'post_content' => '<p>Original body</p>', 'post_excerpt' => 'Outside Fields', 'post_status' => 'draft', 'post_author' => $admin->ID ] );
    $group = wp_insert_post( [ 'post_title' => 'MCP typed/native definitions', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] );
    $related = wp_insert_post( [ 'post_title' => 'Allowed reference', 'post_status' => 'publish' ] );
    $posts = [ $post, $group, $related ];
    foreach ( [ [ 'MCP parent', 'category', [] ], [ 'MCP child', 'category', [] ], [ 'MCP tag', 'post_tag', [] ] ] as $spec ) {
        if ( 'MCP child' === $spec[0] ) { $spec[2]['parent'] = $terms[0][0]; }
        $term = wp_insert_term( $spec[0], $spec[1], $spec[2] );
        if ( is_wp_error( $term ) ) { throw new RuntimeException( $term->get_error_message() ); }
        $terms[] = [ (int) $term['term_id'], $spec[1] ];
    }
    $upload = wp_upload_bits( 'mcp-typed.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=' ) );
    $image = wp_insert_attachment( [ 'post_title' => 'MCP test image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ], $upload['file'], $post );
    wp_update_attachment_metadata( $image, [ 'width' => 1, 'height' => 1, 'file' => _wp_relative_upload_path( $upload['file'] ) ] );
    $posts[] = $image;
    $definitions = $ids = [];
    $specs = [
        [ 'container', 'box', '', [] ],
        [ 'title', 'post_title', 'container', [ 'required' => 1 ] ],
        [ 'content', 'post_content', 'container', [] ],
        [ 'category', 'wp_category', 'container', [ 'taxonomy' => 'category', 'auto_select_parents' => 1 ] ],
        [ 'tags', 'wp_tag', 'container', [] ],
        [ 'image', 'featured_image', 'container', [] ],
        [ 'rows', 'loop', '', [] ],
        [ 'heading', 'text', 'rows', [ 'required' => 1 ] ],
        [ 'body', 'wysiwyg', 'rows', [] ],
        [ 'select', 'select', 'rows', [ 'choices' => [ 'red' => 'Red', 'blue' => 'Blue' ] ] ],
        [ 'multiple', 'select', 'rows', [ 'multiple' => 1, 'choices' => [ 'red' => 'Red', 'blue' => 'Blue' ] ] ],
        [ 'checks', 'checkbox', 'rows', [ 'choices' => [ 'one' => 'One', 'two' => 'Two' ] ] ],
        [ 'boolean', 'true_false', 'rows', [] ],
        [ 'date', 'date', 'rows', [] ],
        [ 'time', 'time', 'rows', [ 'minute_interval' => 15 ] ],
        [ 'color', 'color', 'rows', [] ],
        [ 'link', 'hyperlink', 'rows', [] ],
        [ 'file', 'file', 'rows', [ 'file_type' => 'image' ] ],
        [ 'gallery', 'gallery', 'rows', [ 'limit_max' => 2 ] ],
        [ 'relationship', 'relationship', 'rows', [ 'post_types' => [ 'post' ] ] ],
        [ 'terms', 'term', 'rows', [ 'taxonomies' => [ 'category' ] ] ],
        [ 'users', 'user', 'rows', [] ],
        [ 'nested', 'loop', 'rows', [] ],
        [ 'nested_body', 'wysiwyg', 'nested', [] ],
        [ 'bad_native', 'post_title', 'rows', [] ],
        [ 'branch', 'conditional', 'rows', [ 'choices' => [ 'hide' => 'Hide', 'show' => 'Show' ] ] ],
        [ 'required_link', 'hyperlink', 'branch', [ 'required' => 1, 'conditional_value' => 'show' ] ],
        [ 'required_file', 'file', 'branch', [ 'required' => 1, 'conditional_value' => 'show', 'file_type' => 'image' ] ],
        [ 'publish', 'post_publish', '', [] ],
    ];
    foreach ( $specs as $spec ) {
        $ids[ $spec[0] ] = 990001 + count( $definitions );
        $definitions[] = [ 'id' => $ids[ $spec[0] ], 'name' => 'typed_' . $spec[0], 'type' => $spec[1], 'parent_id' => $spec[2] ? $ids[ $spec[2] ] : 0,
            'weight' => count( $definitions ), 'label' => $spec[0], 'notes' => '', 'options' => $spec[3] ];
    }
    update_post_meta( $group, 'cfs_fields', $definitions );
    update_post_meta( $group, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post ] ] ] );
    update_post_meta( $group, 'cfs_extras', [ 'order' => 0, 'context' => 'normal' ] );
    Atshift_CFS_Write_Guard::clear_cache( $post );
    $input = [ 'post_id' => $post, 'group_id' => $group ];
    $read = static function() use ( $service, $input, $code ) {
        $value = $service->get_current_values( $input );
        if ( is_wp_error( $value ) ) { throw new RuntimeException( $code( $value ) ); }
        return $value;
    };
    $snapshot = static function() use ( $post ) { return Atshift_CFS_Write_Guard::snapshot( $post ); };
    $save = static function( $operations, $revision = null ) use ( $service, $input, $read ) {
        return $service->save_draft( $input + [ 'expected_revision' => $revision ?? $read()['revision'], 'operations' => $operations ] );
    };
    $set = static function( $name, $value, $ref = '' ) use ( $ids ) { return [ 'op' => 'set-value', 'field_id' => $ids[ $name ], 'row_ref' => $ref, 'value' => $value ]; };
    $saved = static function( $result, $label ) use ( $check, $code ) { $check( ! is_wp_error( $result ) && ! empty( $result['saved'] ), $label . ' [' . $code( is_wp_error( $result ) ? $result : 'saved' ) . ']' ); };
    $schema = array_column( $service->get_field_schema( $input )['fields'], null, 'id' );
    foreach ( $ids as $name => $id ) {
        if ( in_array( $name, [ 'container', 'bad_native', 'publish' ], true ) ) { $check( ! $schema[ $id ]['writable'], "$name is not a value write target" ); }
        else { $check( $schema[ $id ]['writable'], "$name has an explicit write contract" ); }
    }
    $current = $read();
    $values = (array) $current['values'];
    $check( 'Original title' === $values[ $ids['title'] ] && '<p>Original body</p>' === $values[ $ids['content'] ], 'Native values read from the post, not empty custom meta' );
    $before = $snapshot();
    $title = "A title's \\ path";
    $content = '<p>Article <a href="https://example.org">link</a> \\ path</p>';
    $ops = [ $set( 'title', $title ), $set( 'content', $content ), $set( 'category', [ $terms[1][0] ] ), $set( 'tags', [ $terms[2][0] ] ), $set( 'image', $image ) ];
    $preview = $service->validate_field_values( $input + [ 'expected_revision' => $current['revision'], 'operations' => $ops ] );
    $check( ! is_wp_error( $preview ) && ! empty( $preview['valid'] ) && $before === $snapshot(), 'Native preview does not write posts, terms, images or CFS records' );
    $saved( $save( $ops ), 'Native Fields save atomically' );
    $check( get_post( $post )->post_title === $title && get_post( $post )->post_content === $content, 'Title/content retain HTML, quotes and backslashes' );
    $check( 'draft' === get_post_status( $post ) && 'Outside Fields' === get_post( $post )->post_excerpt, 'Status and unconfigured excerpt remain untouched' );
    $check( wp_get_post_terms( $post, 'category', [ 'fields' => 'ids', 'orderby' => 'term_id' ] ) === [ $terms[0][0], $terms[1][0] ], 'Category parent-selection policy matches the manual field' );
    $check( wp_get_post_terms( $post, 'post_tag', [ 'fields' => 'ids' ] ) === [ $terms[2][0] ] && (int) get_post_thumbnail_id( $post ) === $image, 'Existing tags and featured image use native WordPress storage' );
    $check( [] === $snapshot()['records'], 'Native-only updates create no CFS shadow records' );
    $check( [] === get_post_meta( $post, 'typed_title', false ), 'No duplicate title metadata' );
    $before = $snapshot();
    $check( is_wp_error( $save( [ [ 'op' => 'set-value', 'field_id' => 777777, 'value' => 'Outside Fields' ] ] ) ) && $before === $snapshot(), 'Unconfigured native/custom field IDs cannot be written' );
    $check( is_wp_error( $save( [ $set( 'publish', 'publish' ) ] ) ) && $before === $snapshot(), 'A publish control does not enable publishing through save-draft' );

    $row = [ $ids['heading'] => 'Row A', $ids['body'] => '<p>Rich <strong>text</strong></p>', $ids['select'] => [ 'red' ],
        $ids['multiple'] => [ 'red', 'blue' ], $ids['checks'] => [ 'one', 'two' ], $ids['boolean'] => true, $ids['date'] => '2028-02-29',
        $ids['time'] => '13:30', $ids['color'] => '#12abEF', $ids['link'] => (object) [ 'url' => 'https://example.org', 'text' => 'Example', 'target' => '_blank' ],
        $ids['file'] => $image, $ids['gallery'] => [ $image ], $ids['relationship'] => [ $related ], $ids['terms'] => [ $terms[1][0] ], $ids['users'] => [ $admin->ID ],
        $ids['nested'] => [ [ $ids['nested_body'] => '<p>Nested body</p>' ] ] ];
    $saved( $save( [ [ 'op' => 'add-row', 'field_id' => $ids['rows'], 'values' => (object) $row ] ] ), 'All typed fields in a nested Loop save together' );
    $current = $read();
    $rows = ( (array) $current['values'] )[ $ids['rows'] ];
    $row_values = (array) $rows[0]['values'];
    foreach ( $row as $id => $expected ) {
        if ( $id === $ids['nested'] ) { continue; }
        $check( wp_json_encode( $expected ) === wp_json_encode( $row_values[ $id ] ), 'Typed round-trip: ' . $schema[ $id ]['type'] );
    }
    $check( '<p>Nested body</p>' === ( (array) $row_values[ $ids['nested'] ][0]['values'] )[ $ids['nested_body'] ], 'Rich text round-trips in a nested Loop' );
    $legacy_row = CFS()->get( 'typed_rows', $post )[0];
    $check( false !== strpos( $legacy_row['typed_body'], '<strong>text</strong>' ) && 'Row A' === $legacy_row['typed_heading'], 'Legacy CFS API can still read the stored Loop' );
    $ref = $rows[0]['row_ref'];
    $before = $snapshot();
    $result = $save( [ $set( 'branch', 'show', $ref ) ] );
    $check( ! is_wp_error( $result ) && false === $result['valid'] && $before === $snapshot(), 'Inactive required media/link do not block creation; activating the branch requires values' );
    foreach ( [ [ 'select', [ 'red', 'blue' ] ], [ 'multiple', [ 'missing' ] ], [ 'checks', [ 'one', 'one' ] ], [ 'boolean', 'false' ],
        [ 'date', '2027-02-29' ], [ 'time', '13:31' ], [ 'color', '#zzzzzz' ], [ 'file', $post ], [ 'gallery', [ $post ] ],
        [ 'relationship', [ $group ] ], [ 'terms', [ $terms[2][0] ] ], [ 'users', [ 99999999 ] ], [ 'bad_native', 'Wrong scope' ],
        [ 'link', [ 'url' => 'javascript:alert(1)', 'text' => 'Unsafe', 'target' => '' ] ] ] as $bad ) {
        $before = $snapshot();
        $result = $save( [ $set( $bad[0], $bad[1], $ref ) ] );
        $check( is_wp_error( $result ) && $before === $snapshot(), 'Reject invalid typed input without writes: ' . $bad[0] );
    }
    $encoded = '&lt;p&gt;Safe&lt;/p&gt;&lt;script&gt;alert(1)&lt;/script&gt;';
    $saved( $save( [ $set( 'body', $encoded, $ref ), $set( 'content', $encoded ) ] ), 'Encoded rich text is sanitized after normalization' );
    $check( false === strpos( get_post( $post )->post_content, '<script' ) && false === strpos( CFS()->get( 'typed_rows', $post )[0]['typed_body'], '<script' ), 'Encoded scripts cannot bypass sanitization' );
    $current = $read();
    $ref = ( (array) $current['values'] )[ $ids['rows'] ][0]['row_ref'];
    $saved( $save( [ $set( 'boolean', false, $ref ), $set( 'multiple', [], $ref ), $set( 'gallery', [], $ref ), $set( 'tags', [] ), $set( 'image', 0 ) ] ), 'Explicit false, empty selections and image clearing work' );
    $check( 0 === (int) get_post_thumbnail_id( $post ) && [] === wp_get_post_terms( $post, 'post_tag', [ 'fields' => 'ids' ] ), 'Cleared native values persist' );
    $current = $read();
    $ref = ( (array) $current['values'] )[ $ids['rows'] ][0]['row_ref'];
    $ability_result = wp_get_ability( 'atshift-fields/save-draft' )->execute( $input + [ 'expected_revision' => $current['revision'], 'operations' => [
        $set( 'boolean', true, $ref ), $set( 'multiple', [ 'blue' ], $ref ), $set( 'link', (object) [ 'url' => 'https://example.org', 'text' => 'Typed ability', 'target' => '' ], $ref ),
        $set( 'file', $image, $ref ), $set( 'image', $image ),
    ] ] );
    $saved( $ability_result, 'Abilities input schema preserves integer media IDs, boolean, array and object values' );
    $check( (int) get_post_thumbnail_id( $post ) === $image, 'Abilities sanitization retains the integer attachment ID' );

    $before = $snapshot();
    $saved( $save( [ $set( 'title', 'AI native edit' ) ] ), 'AI changes a native title' );
    $request = new WP_REST_Request( 'POST', rest_get_route_for_post( $post ) );
    $request->set_header( 'X-Atshift-CFS-Native-Revision', $before['native_revision'] );
    $request->set_header( 'X-Atshift-CFS-Revision', $before['field_revision'] );
    $request->set_param( 'title', 'Stale core overwrite' );
    $response = rest_do_request( $request );
    $check( 409 === $response->get_status() && 'AI native edit' === get_post( $post )->post_title, 'Stale Block Editor core REST update is rejected before native writes' );
    $fresh = $snapshot();
    $request->set_header( 'X-Atshift-CFS-Native-Revision', $fresh['native_revision'] );
    $request->set_header( 'X-Atshift-CFS-Revision', $fresh['field_revision'] );
    $response = rest_do_request( $request );
    $check( 200 === $response->get_status() && ! empty( $response->get_headers()['X-Atshift-CFS-Native-Revision'] ), 'Fresh core REST save returns the next native revision' );
    $check( is_wp_error( CFS()->save( [], [ 'ID' => $post ], [ 'expected_native_revision' => $before['native_revision'] ] ) ), 'Legacy Fields save with a stale native revision is rejected' );

    $old_definitions = $definitions;
    $definitions[1]['options']['allowed_roles'] = [ 'editor' ];
    update_post_meta( $group, 'cfs_fields', $definitions );
    $check( is_wp_error( $save( [ $set( 'title', 'Forbidden title' ) ] ) ), 'Native title respects the field allowed-roles setting, including administrators' );
    $definitions = $old_definitions;
    $definitions[] = array_merge( $definitions[1], [ 'id' => 999100, 'name' => 'title_alias' ] );
    update_post_meta( $group, 'cfs_fields', $definitions );
    $before = $snapshot();
    $check( 'atshift_cfs_native_alias_conflict' === $code( $save( [ $set( 'title', 'One' ), [ 'op' => 'set-value', 'field_id' => 999100, 'value' => 'Two' ] ] ) ) && $before === $snapshot(), 'Conflicting definitions for the same native property fail atomically' );
    update_post_meta( $group, 'cfs_fields', $old_definitions );

    $before = $snapshot();
    $fail_query = static function( $query ) use ( $wpdb ) {
        return false !== strpos( $query, "INSERT INTO `$wpdb->term_relationships`" ) ? 'INVALID MCP TEST SQL' : $query;
    };
    $was_suppressed = $wpdb->suppress_errors( true );
    add_filter( 'query', $fail_query );
    $current = $read();
    $ref = ( (array) $current['values'] )[ $ids['rows'] ][0]['row_ref'];
    try { $result = $save( [ $set( 'heading', 'Must also roll back', $ref ), $set( 'title', 'Must roll back' ), $set( 'tags', [ $terms[2][0] ] ) ] ); }
    finally { remove_filter( 'query', $fail_query ); $wpdb->suppress_errors( $was_suppressed ); }
    $check( is_wp_error( $result ) && $before === $snapshot(), 'A taxonomy storage failure rolls back both native title and Loop changes' );
    $wpdb->query( "ALTER TABLE {$wpdb->term_relationships} ENGINE=MyISAM" );
    try { $result = $save( [ $set( 'title', 'Unsafe engine' ) ] ); }
    finally { $wpdb->query( "ALTER TABLE {$wpdb->term_relationships} ENGINE=InnoDB" ); }
    $check( 'atshift_cfs_transaction_unavailable' === $code( $result ) && $before === $snapshot(), 'Nontransactional taxonomy storage fails closed' );

    update_post_meta( $group, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $related ] ] ] );
    $hidden = $service->get_current_values( [ 'post_id' => $post ] );
    $before = $snapshot();
    $result = $service->save_draft( [ 'post_id' => $post, 'expected_revision' => $hidden['revision'], 'operations' => [ $set( 'title', 'Outside matching Fields' ) ] ] );
    $check( ! isset( ( (array) $hidden['values'] )[ $ids['title'] ] ) && is_wp_error( $result ) && $before === $snapshot(), 'A nonmatching native Fields definition neither exposes nor writes the core property' );
    update_post_meta( $group, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post ] ], 'user_roles' => [ 'operator' => [ '==' ], 'values' => [ 'editor' ] ] ] );
    $hidden = $service->get_current_values( [ 'post_id' => $post ] );
    $check( ! isset( ( (array) $hidden['values'] )[ $ids['title'] ] ), 'Role-hidden native Fields do not reveal core values' );
    update_post_meta( $group, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post ] ] ] );

    $author = wp_insert_user( [ 'user_login' => 'mcp_typed_author_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => 'author' ] );
    $users[] = $author;
    wp_update_post( [ 'ID' => $post, 'post_author' => $author ] );
    wp_set_current_user( $author );
    $current = $read();
    $ref = ( (array) $current['values'] )[ $ids['rows'] ][0]['row_ref'];
    $check( is_wp_error( $save( [ $set( 'users', [ $admin->ID ], $ref ) ] ) ), 'An author cannot write user selections without list_users' );
    $saved( $save( [ $set( 'title', 'Author-owned native title' ), $set( 'tags', [ $terms[2][0] ] ) ] ), 'An author may edit assigned native Fields on their own draft' );
    wp_set_current_user( 0 );
    $check( is_wp_error( $service->get_current_values( $input ) ), 'Anonymous access cannot read Fields or native values' );
    echo "PASS: $checks typed/native MCP checks\n";
}
finally {
    wp_set_current_user( $admin->ID );
    foreach ( array_reverse( $posts ) as $id ) {
        if ( 'attachment' === get_post_type( $id ) ) { wp_delete_attachment( $id, true ); }
        else { wp_delete_post( $id, true ); }
    }
    foreach ( array_reverse( $terms ) as $term ) { wp_delete_term( $term[0], $term[1] ); }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $users as $id ) { wp_delete_user( $id ); }
}
