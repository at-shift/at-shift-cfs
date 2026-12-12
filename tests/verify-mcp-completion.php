<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'ATSHIFT_CFS_DISPOSABLE' )
    || ! preg_match( '/^fields_mcp_\d{14}$/D', DB_NAME ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
$admin = get_user_by( 'login', 'mcp_test_admin' );
global $wpdb;
if ( ! $admin || ! in_array( 'administrator', $admin->roles, true ) ) { exit( 'Test administrator required.' ); }
wp_set_current_user( $admin->ID );
$posts = $users = $terms = [];
$other_groups = [];
$checks = 0;
$check = static function( $ok, $label ) use ( &$checks ) { if ( ! $ok ) { throw new RuntimeException( $label ); } echo 'PASS: ' . $label . "\n"; $checks++; };
$service = new Atshift_CFS_AI_Service();
$helper = new Atshift_CFS_AI_Inputs();
$publication = new Atshift_CFS_AI_Publication();
$previous = get_option( Atshift_CFS_AI_Settings::OPTION, [] );
$counter = 0;
add_shortcode( 'mcp_test_execution', static function() use ( &$counter ) { $counter++; return 'Executed'; } );
try {
    $other_groups = get_posts( [ 'post_type' => [ ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE ], 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ] );
    foreach ( $other_groups as $id ) { wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] ); }
    register_post_type( 'mcp_completion', [ 'public' => true, 'supports' => [ 'title', 'editor', 'thumbnail' ], 'taxonomies' => [ 'category', 'post_tag' ] ] );
    $post = wp_insert_post( [ 'post_title' => 'MCP completion draft', 'post_type' => 'mcp_completion', 'post_status' => 'draft', 'post_author' => $admin->ID ] );
    $group = wp_insert_post( [ 'post_title' => 'MCP completion definitions', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] );
    $posts = [ $post, $group ];
    $ids = $fields = [];
    foreach ( [
        [ 'title', 'post_title', [], '' ], [ 'required', 'text', [ 'required' => 1 ], '' ],
        [ 'file', 'file', [], '' ], [ 'gallery', 'gallery', [], '' ], [ 'image', 'featured_image', [], '' ],
        [ 'term', 'term', [ 'taxonomies' => [ 'category' ] ], '' ], [ 'tag', 'wp_tag', [], '' ], [ 'users', 'user', [], '' ],
        [ 'related', 'relationship', [ 'post_types' => [ 'post' ] ], '' ],
        [ 'loop', 'loop', [], '' ], [ 'code', 'code_view', [], 'loop' ], [ 'shortcode', 'shortcode', [], 'loop' ],
        [ 'embed', 'embed_code', [ 'allowed_providers' => [ 'youtube' ] ], 'loop' ],
        [ 'external', 'external_metabox', [], '' ], [ 'publish', 'post_publish', [], '' ],
    ] as $spec ) {
        $id = $ids[ $spec[0] ] = 980001 + count( $fields );
        $fields[] = [ 'id' => $id, 'name' => 'completion_' . $spec[0], 'label' => $spec[0], 'notes' => '', 'type' => $spec[1],
            'options' => $spec[2], 'parent_id' => $spec[3] ? $ids[ $spec[3] ] : 0, 'weight' => count( $fields ) ];
    }
    $install = static function() use ( $group, &$fields, $post ) {
        update_post_meta( $group, 'cfs_fields', $fields );
        update_post_meta( $group, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post ] ] ] );
        update_post_meta( $group, 'cfs_extras', [ 'order' => 0, 'context' => 'normal' ] );
        Atshift_CFS_Write_Guard::clear_cache( $post );
    };
    $install();
    $input = [ 'post_id' => $post, 'group_id' => $group ];
    $read = static function() use ( $service, $input ) { return $service->get_current_values( $input ); };
    $revision = static function() use ( $read ) { return $read()['revision']; };
    $request = static function( $field ) use ( $input, $ids, $revision ) { return $input + [ 'field_id' => $ids[ $field ], 'expected_revision' => $revision() ]; };
    $set = static function( $field, $value ) use ( $ids ) { return [ 'op' => 'set-value', 'field_id' => $ids[ $field ], 'value' => $value ]; };
    $save = static function( $ops ) use ( $service, $input, $revision ) { return $service->save_draft( $input + [ 'expected_revision' => $revision(), 'operations' => $ops ] ); };
    $ok = static function( $result ) { return ! is_wp_error( $result ) && ! empty( $result['saved'] ); };

    // Use real settings rather than the test-only exposure filter for these checks.
    $filters = $GLOBALS['wp_filter']['atshift_cfs_mcp_expose_ability'] ?? null;
    remove_all_filters( 'atshift_cfs_mcp_expose_ability' );
    update_option( Atshift_CFS_AI_Settings::OPTION, [] );
    $check( ! Atshift_CFS_AI_Settings::exposed( 'atshift-fields/get-field-schema' ), 'Reading is off by default' );
    update_option( Atshift_CFS_AI_Settings::OPTION, [ 'read' => true ] );
    $check( Atshift_CFS_AI_Settings::exposed( 'atshift-fields/search-field-options' ) && ! Atshift_CFS_AI_Settings::exposed( 'atshift-fields/save-draft' ), 'Read access does not enable draft saving' );
    update_option( Atshift_CFS_AI_Settings::OPTION, [ 'read' => true, 'upload' => true, 'publish' => true ] );
    $check( ! Atshift_CFS_AI_Settings::exposed( 'atshift-fields/upload-field-file' ) && ! Atshift_CFS_AI_Settings::exposed( 'atshift-fields/set-publication' ), 'Resource/publication flags also require draft-write opt-in' );
    $check( is_wp_error( $publication->set_publication( $request( 'publish' ) + [ 'intent' => 'publish', 'confirmed' => true ] ) ), 'Publication disabled setting is enforced at execution' );
    update_option( Atshift_CFS_AI_Settings::OPTION, array_fill_keys( [ 'read', 'write', 'upload', 'terms', 'publish' ], true ) );
    $check( Atshift_CFS_AI_Settings::exposed( 'atshift-fields/upload-field-file' ), 'Explicit upload opt-in works' );
    $cached_ability = wp_get_ability( 'atshift-fields/get-current-values' );
    $check( ! is_wp_error( $cached_ability->execute( $input ) ), 'Enabled read ability executes' );
    update_option( Atshift_CFS_AI_Settings::OPTION, [] );
    $check( is_wp_error( $cached_ability->execute( $input ) ), 'Already registered ability observes permission revocation without a process restart' );
    update_option( Atshift_CFS_AI_Settings::OPTION, array_fill_keys( [ 'read', 'write', 'upload', 'terms', 'publish' ], true ) );
    $schema = array_column( $service->get_field_schema( $input )['fields'], null, 'id' );
    $check( ! $schema[ $ids['external'] ]['writable'] && [ 'set-publication' ] === $schema[ $ids['publish'] ]['actions'], 'External metabox is read-only; publication is a separate action' );
    $check( is_wp_error( $helper->search_field_options( $input + [ 'field_id' => 9999999 ] ) ), 'Reference discovery refuses out-of-scope field IDs' );
    $check( is_wp_error( $helper->search_field_options( $request( 'title' ) ) ), 'Reference search refuses unrelated field types' );
    $check( is_wp_error( $helper->search_field_options( $request( 'file' ) + [ 'page' => 0 ] ) ), 'Reference search validates pagination' );

    $term = $helper->create_field_term( $request( 'term' ) + [ 'taxonomy' => 'category', 'name' => 'MCP completion category' ] );
    $check( ! is_wp_error( $term ) && $term['created'] && ! $term['assigned'], 'Create a permitted field term without assigning it' );
    $terms[] = [ $term['term_id'], 'category' ];
    $again = $helper->create_field_term( $request( 'term' ) + [ 'taxonomy' => 'category', 'name' => 'MCP completion category' ] );
    $check( ! is_wp_error( $again ) && ! $again['created'] && $again['term_id'] === $term['term_id'], 'Repeated term creation reuses the same term' );
    $found = $helper->search_field_options( $request( 'term' ) + [ 'search' => 'MCP completion' ] );
    $check( in_array( $term['term_id'], array_column( $found['items'], 'id' ), true ), 'Field-scoped taxonomy search finds the new term' );
    $check( is_wp_error( $helper->create_field_term( $request( 'term' ) + [ 'taxonomy' => 'post_tag', 'name' => 'Wrong taxonomy' ] ) ), 'Term creation cannot switch outside configured taxonomies' );
    $check( is_wp_error( $helper->create_field_term( $request( 'term' ) + [ 'taxonomy' => 'category', 'name' => 'Wrong parent', 'parent' => 99999999 ] ) ), 'Term creation rejects a missing parent' );

    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=';
    $image = $helper->upload_field_file( $request( 'image' ) + [ 'filename' => 'completion.png', 'content_base64' => $png ] );
    $check( ! is_wp_error( $image ) && $image['created'] && ! $image['assigned'], 'Upload an image for a configured native field without assigning it' );
    $posts[] = $image['attachment_id'];
    $again = $helper->upload_field_file( $request( 'image' ) + [ 'filename' => 'completion.png', 'content_base64' => $png ] );
    $check( ! is_wp_error( $again ) && ! $again['created'] && $again['attachment_id'] === $image['attachment_id'], 'Repeated file delivery reuses the attachment' );
    $check( 0 === (int) get_post_thumbnail_id( $post ), 'Upload does not silently set the featured image' );
    $found = $helper->search_field_options( $request( 'image' ) + [ 'search' => 'completion' ] );
    $check( in_array( $image['attachment_id'], array_column( $found['items'], 'id' ), true ), 'Media discovery returns selectable image IDs' );
    foreach ( [ [ 'file', '../x.png', $png ], [ 'file', 'x.php', base64_encode( '<?php echo 1;' ) ], [ 'image', 'x.png', base64_encode( 'not an image' ) ],
        [ 'file', 'x.svg', base64_encode( '<svg></svg>' ) ], [ 'image', 'x.txt', base64_encode( 'text' ) ], [ 'file', 'x.png', 'invalid base64' ],
        [ 'title', 'x.png', $png ], [ 'file', 'large.txt', base64_encode( str_repeat( 'x', 1048577 ) ) ] ] as $bad ) {
        $check( is_wp_error( $helper->upload_field_file( $request( $bad[0] ) + [ 'filename' => $bad[1], 'content_base64' => $bad[2] ] ) ), 'Reject invalid upload: ' . $bad[1] );
    }
    $stale = $request( 'file' );
    $check( $ok( $save( [ $set( 'title', 'Edited draft' ) ] ) ), 'Save changes before stale resource request' );
    $check( is_wp_error( $helper->upload_field_file( $stale + [ 'filename' => 'stale.png', 'content_base64' => $png ] ) ), 'Resource upload respects the post revision' );

    $code = [ 'language' => 'javascript', 'code' => '<script>alert("display only")</script>' ];
    $embed = '<iframe src="https://www.youtube.com/embed/example"></iframe>';
    $check( $ok( $save( [ [ 'op' => 'add-row', 'field_id' => $ids['loop'], 'values' => (object) [ $ids['code'] => $code, $ids['shortcode'] => '[mcp_test_execution]', $ids['embed'] => $embed ] ] ] ) ), 'Code View, Shortcode and Embed Code save inside a Loop' );
    $current = $read();
    $row = ( (array) $current['values'] )[ $ids['loop'] ][0];
    $stored_code = (array) ( (array) $row['values'] )[ $ids['code'] ];
    $check( $code['code'] === $stored_code['code'] && $code['language'] === $stored_code['language'] && 0 === $counter, 'Read/validate/save never execute code or shortcodes' );
    $before = Atshift_CFS_Write_Guard::snapshot( $post );
    $invalid_embed = $service->save_draft( $input + [ 'expected_revision' => $revision(), 'operations' => [
        [ 'op' => 'set-value', 'field_id' => $ids['embed'], 'row_ref' => $row['row_ref'], 'value' => '<iframe src="https://example.invalid/"></iframe>' ],
    ] ] );
    $check( is_wp_error( $invalid_embed ) && $before === Atshift_CFS_Write_Guard::snapshot( $post ), 'Disallowed embed provider cannot clear the existing value' );

    $author = wp_insert_user( [ 'user_login' => 'mcp_completion_author', 'user_pass' => wp_generate_password(), 'role' => 'author' ] );
    $users[] = $author;
    wp_update_post( [ 'ID' => $post, 'post_author' => $author ] );
    wp_set_current_user( $author );
    $check( is_wp_error( $helper->search_field_options( $request( 'users' ) ) ), 'An author cannot enumerate user selections without list_users' );
    $check( is_wp_error( $helper->create_field_term( $request( 'term' ) + [ 'taxonomy' => 'category', 'name' => 'Unauthorized category' ] ) ), 'assign_terms alone does not permit category creation' );
    $restricted = array_column( $service->get_field_schema( $input )['fields'], null, 'id' );
    $check( ! $restricted[ $ids['embed'] ]['writable'] && ! $restricted[ $ids['shortcode'] ]['writable'], 'Field role restrictions apply to embed and shortcode input' );
    wp_set_current_user( $admin->ID );
    $user_results = $helper->search_field_options( $request( 'users' ) );
    $check( ! is_wp_error( $user_results ) && ! array_diff( array_keys( $user_results['items'][0] ), [ 'id', 'label' ] ), 'User reference search exposes only ID and display name' );

    $publish = static function( $extra = [] ) use ( $publication, $request ) { return $publication->set_publication( array_merge( $request( 'publish' ), [ 'intent' => 'publish', 'confirmed' => true ], $extra ) ); };
    $missing = $publish();
    $check( ! is_wp_error( $missing ) && ! $missing['valid'] && 'draft' === get_post_status( $post ), 'Publication validates untouched required fields' );
    $check( $ok( $save( [ $set( 'required', 'Ready' ), $set( 'image', $image['attachment_id'] ) ] ) ), 'Complete required field and native media assignment' );
    $check( is_wp_error( $publish( [ 'confirmed' => false ] ) ) && 'draft' === get_post_status( $post ), 'Publication requires explicit confirmation flag' );
    $check( is_wp_error( $publish( [ 'field_id' => $ids['title'] ] ) ), 'A different field cannot authorize publication' );
    $check( is_wp_error( $publish( [ 'expected_revision' => str_repeat( 'a', 64 ) ] ) ), 'Publication rejects a stale revision' );
    foreach ( [ '2030-02-30T12:00:00+09:00', '2030-12-31 12:00:00', '2000-01-01T12:00:00+09:00' ] as $bad ) {
        $invalid_date = $publish( [ 'intent' => 'schedule', 'publish_at' => $bad ] );
        $check( is_wp_error( $invalid_date ), 'Invalid or ambiguous schedule is rejected: ' . wp_json_encode( $invalid_date ) );
    }
    $index = array_search( $ids['publish'], array_column( $fields, 'id' ), true );
    $fields[ $index ]['options']['allow_status'] = 0;
    $install();
    $check( is_wp_error( $publish() ), 'Disabled field status control blocks publication' );
    $fields[ $index ]['options']['allow_status'] = 1;
    $fields[ $index ]['options']['allow_date'] = 0;
    $install();
    $date = gmdate( 'Y-m-d\TH:i:s+00:00', time() + DAY_IN_SECONDS );
    $check( is_wp_error( $publish( [ 'intent' => 'schedule', 'publish_at' => $date ] ) ), 'Disabled date control blocks scheduling' );
    $fields[ $index ]['options']['allow_date'] = 1;
    $install();
    $before_failure = Atshift_CFS_Write_Guard::snapshot( $post );
    $cron_before = get_option( 'cron' );
    $break_publication = static function( $post_id ) use ( $post, $wpdb ) {
        if ( $post_id === $post ) { $wpdb->update( $wpdb->posts, [ 'post_excerpt' => 'Unexpected hook mutation' ], [ 'ID' => $post ] ); }
    };
    add_action( 'wp_after_insert_post', $break_publication );
    try { $failed_publication = $publish( [ 'intent' => 'schedule', 'publish_at' => $date ] ); }
    finally { remove_action( 'wp_after_insert_post', $break_publication ); }
    $check( is_wp_error( $failed_publication ) && $before_failure === Atshift_CFS_Write_Guard::snapshot( $post )
        && $cron_before === get_option( 'cron' ), 'Failed publication restores post, fields and cron, including cached cron state' );
    $scheduled = $publish( [ 'intent' => 'schedule', 'publish_at' => $date ] );
    $check( ! is_wp_error( $scheduled ) && 'future' === get_post_status( $post ) && wp_next_scheduled( 'publish_future_post', [ $post ] ), 'Schedule uses WordPress future status and cron: ' . wp_json_encode( $scheduled ) );
    $check( is_wp_error( $save( [ $set( 'title', 'No silent scheduled edit' ) ] ) ), 'Draft-saving cannot alter a scheduled article' );
    $live_input = $input + [ 'expected_revision' => $revision(), 'confirmed' => true, 'operations' => [ $set( 'title', 'Scheduled title update' ) ] ];
    $check( is_wp_error( $service->update_published_fields( $live_input ) ), 'Live editing remains disabled independently of publication' );
    update_option( Atshift_CFS_AI_Settings::OPTION, array_fill_keys( [ 'read', 'write', 'upload', 'terms', 'publish', 'live' ], true ) );
    $live_before = Atshift_CFS_Write_Guard::snapshot( $post );
    $check( $ok( $service->update_published_fields( $live_input ) ), 'Explicit live operation updates a scheduled article' );
    $check( 'future' === get_post_status( $post ) && $live_before['post']['post_date_gmt'] === get_post( $post )->post_date_gmt, 'Scheduled update retains its publication time and status' );
    $check( is_wp_error( $service->update_published_fields( $live_input ) ), 'Replaying a live update with the old revision fails' );
    $live_input['expected_revision'] = $revision();
    $live_input['confirmed'] = false;
    $check( is_wp_error( $service->update_published_fields( $live_input ) ), 'Live updates require confirmation even when enabled' );
    wp_update_post( [ 'ID' => $post, 'post_status' => 'draft' ] );
    $published = $publish();
    $check( ! is_wp_error( $published ) && 'publish' === get_post_status( $post ) && ! wp_next_scheduled( 'publish_future_post', [ $post ] ), 'Immediate publication overrides a future draft date and clears its cron event' );
    $check( is_wp_error( $publish() ), 'Repeated publication of the now-published post is rejected' );
    $current = $read();
    $row = ( (array) $current['values'] )[ $ids['loop'] ][0];
    $live_input = $input + [ 'expected_revision' => $current['revision'], 'confirmed' => true, 'operations' => [
        [ 'op' => 'set-value', 'field_id' => $ids['code'], 'row_ref' => $row['row_ref'], 'value' => [ 'code' => 'Updated public example', 'language' => 'plain_text' ] ],
        $set( 'title', 'Updated published article' ),
    ] ];
    $preview_input = $live_input;
    unset( $preview_input['confirmed'] );
    $preview = $service->validate_field_values( $preview_input );
    $check( ! is_wp_error( $preview ) && ! empty( $preview['valid'] ) && 'Updated published article' !== get_post( $post )->post_title, 'Live validation previews without saving' );
    $check( $ok( $service->update_published_fields( $live_input ) ) && 'publish' === get_post_status( $post ), 'Published native title and Loop child update together without status change' );
    $before_failure = Atshift_CFS_Write_Guard::snapshot( $post );
    $live_input['expected_revision'] = $revision();
    $live_input['operations'] = [ $set( 'required', 'Must roll back live custom field' ), $set( 'title', 'Must roll back live title' ) ];
    $fail_live = static function( $query ) use ( $wpdb ) { return 0 === strpos( $query, 'UPDATE `' . $wpdb->posts . '`' ) ? 'INVALID MCP TEST SQL' : $query; };
    $was_suppressed = $wpdb->suppress_errors( true );
    add_filter( 'query', $fail_live );
    try { $failed_live = $service->update_published_fields( $live_input ); }
    finally { remove_filter( 'query', $fail_live ); $wpdb->suppress_errors( $was_suppressed ); }
    $check( is_wp_error( $failed_live ) && $before_failure === Atshift_CFS_Write_Guard::snapshot( $post ), 'Live native SQL failure restores already-written custom values and public state' );
    wp_update_post( [ 'ID' => $post, 'post_author' => $admin->ID ] );
    wp_set_current_user( $author );
    $check( is_wp_error( $service->update_published_fields( $live_input ) ), 'Another author cannot edit this published article' );
    wp_set_current_user( $admin->ID );
    $check( is_wp_error( $save( [ $set( 'title', 'Wrong operation' ) ] ) ), 'save-draft still cannot edit a published post after live opt-in' );
    $live_input['expected_revision'] = $revision();
    wp_update_post( [ 'ID' => $post, 'post_date' => '2020-01-01 00:00:00', 'post_date_gmt' => '2020-01-01 00:00:00', 'edit_date' => true ] );
    $check( is_wp_error( $service->update_published_fields( $live_input ) ), 'Changing the publication date invalidates live editing revision' );
    wp_update_post( [ 'ID' => $post, 'post_status' => 'private' ] );
    $live_input['expected_revision'] = $revision();
    $live_input['operations'] = [ $set( 'title', 'Private article remains private' ) ];
    $check( $ok( $service->update_published_fields( $live_input ) ) && 'private' === get_post_status( $post ), 'A private article stays private during an authorized live update' );
    $subscriber = wp_insert_user( [ 'user_login' => 'mcp_completion_subscriber', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ] );
    $users[] = $subscriber;
    wp_set_current_user( $subscriber );
    $check( is_wp_error( $service->update_published_fields( $live_input ) ), 'Read-only account cannot update a live article' );
    wp_set_current_user( 0 );
    $check( is_wp_error( $helper->search_field_options( $input + [ 'field_id' => $ids['file'] ] ) ), 'Anonymous reference discovery is denied' );
    $check( is_wp_error( $publication->set_publication( $input ) ), 'Anonymous publication is denied' );
    echo 'PASS: ' . $checks . " MCP completion checks\n";
}
finally {
    wp_set_current_user( $admin->ID );
    remove_shortcode( 'mcp_test_execution' );
    update_option( Atshift_CFS_AI_Settings::OPTION, $previous );
    if ( isset( $filters ) ) { $GLOBALS['wp_filter']['atshift_cfs_mcp_expose_ability'] = $filters; }
    foreach ( array_reverse( $posts ) as $id ) { if ( 'attachment' === get_post_type( $id ) ) { wp_delete_attachment( $id, true ); } else { wp_delete_post( $id, true ); } }
    foreach ( $terms as $term ) { wp_delete_term( $term[0], $term[1] ); }
    foreach ( $other_groups as $id ) { wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ); }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $users as $id ) { if ( is_int( $id ) ) { wp_delete_user( $id ); } }
}
