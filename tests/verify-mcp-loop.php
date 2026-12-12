<?php
// Run only through wp eval-file on a disposable local installation.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
    || '1' !== getenv( 'ATSHIFT_CFS_DISPOSABLE' ) || ! preg_match( '/^fields_mcp_\d{14}$/D', DB_NAME )
    || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), [ 'localhost', '127.0.0.1' ], true ) ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}

global $wpdb;
$test_admin = get_user_by( 'login', 'mcp_test_admin' );
if ( ! $test_admin || ! in_array( 'administrator', $test_admin->roles, true ) ) {
    exit( 'The dedicated mcp_test_admin account is required.' );
}
wp_set_current_user( $test_admin->ID );
$admin_id = get_current_user_id();
$created = [];
$users = [];
$checks = 0;
$check = static function( $condition, $message ) use ( &$checks ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
    $checks++;
    echo "PASS: $message\n";
};
$service = new Atshift_CFS_AI_Service();
$error_code = static function( $result ) { return is_wp_error( $result ) ? $result->get_error_code() : wp_json_encode( $result ); };

try {
    $post_id = wp_insert_post( [ 'post_title' => 'MCP Loop fixture', 'post_status' => 'draft', 'post_author' => $admin_id ] );
    $group_id = wp_insert_post( [ 'post_title' => 'MCP Loop definitions', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] );
    $created = [ $post_id, $group_id ];
    $definitions = [];
    $ids = [];
    $next = max( 980000, (int) get_option( ATSHIFT_CFS_NEXT_FIELD_ID_OPTION ) + 100 );
    foreach ( [
        [ 'caption', 'text', 0, [] ],
        [ 'rows', 'loop', 0, [ 'limit_min' => 1, 'limit_max' => 4 ] ],
        [ 'heading', 'text', 'rows', [ 'required' => 1 ] ],
        [ 'box', 'box', 'rows', [] ],
        [ 'price', 'number', 'box', [ 'min' => '0', 'max' => '100', 'step' => '0.5' ] ],
        [ 'email', 'email', 'box', [] ],
        [ 'website', 'url', 'box', [] ],
        [ 'phone', 'phone', 'box', [] ],
        [ 'notes', 'textarea', 'rows', [] ],
        [ 'choice', 'radio', 'rows', [ 'choices' => [ 'a' => 'A', 'b' => 'B' ] ] ],
        [ 'body', 'wysiwyg', 'rows', [] ],
        [ 'opaque', 'code_view', 'rows', [] ],
        [ 'images', 'gallery', 'rows', [] ],
        [ 'branch', 'conditional', 'rows', [ 'choices' => [ 'hide' => 'Hide', 'show' => 'Show' ] ] ],
        [ 'detail', 'text', 'branch', [ 'required' => 1, 'conditional_value' => 'show' ] ],
        [ 'nested', 'loop', 'rows', [ 'limit_max' => 3 ] ],
        [ 'nested_heading', 'text', 'nested', [ 'required' => 1 ] ],
        [ 'deep', 'loop', 'nested', [] ],
        [ 'deep_text', 'text', 'deep', [] ],
    ] as $spec ) {
        $ids[ $spec[0] ] = $next++;
        $definitions[] = [ 'id' => $ids[ $spec[0] ], 'name' => 'mcp_' . $spec[0], 'type' => $spec[1],
            'parent_id' => $spec[2] ? $ids[ $spec[2] ] : 0, 'weight' => count( $definitions ),
            'label' => $spec[0], 'notes' => '', 'options' => $spec[3] ];
    }
    update_post_meta( $group_id, 'cfs_fields', $definitions );
    update_post_meta( $group_id, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post_id ] ] ] );
    update_post_meta( $group_id, 'cfs_extras', [ 'order' => 0, 'context' => 'normal' ] );
    CFS()->field_group->cache = [];
    CFS()->save( wp_slash( [ 'mcp_caption' => 'Unchanged', 'mcp_rows' => [
        [ 'mcp_heading' => 'A', 'mcp_price' => '10', 'mcp_body' => '<p>Keep <a href="https://example.org">this</a></p>',
            'mcp_images' => [ '111', '222' ], 'mcp_branch' => 'hide', 'mcp_detail' => 'Hidden retained',
            'mcp_nested' => [ [ 'mcp_nested_heading' => 'A1', 'mcp_deep' => [ [ 'mcp_deep_text' => 'A11' ] ] ] ] ],
        [ 'mcp_heading' => 'B', 'mcp_price' => '20', 'mcp_branch' => 'hide', 'mcp_nested' => [ [ 'mcp_nested_heading' => 'B1' ] ] ],
    ] ] ), [ 'ID' => $post_id ] );
    $input = [ 'post_id' => $post_id, 'group_id' => $group_id ];
    $snapshot = static function() use ( $post_id ) { return Atshift_CFS_Write_Guard::snapshot( $post_id ); };
    $read = static function() use ( $service, $input, $error_code ) {
        $result = $service->get_current_values( $input );
        if ( is_wp_error( $result ) ) { throw new RuntimeException( $error_code( $result ) ); }
        return $result;
    };
    $rows = static function( $current ) use ( $ids ) { return ( (array) $current['values'] )[ $ids['rows'] ]; };
    $save = static function( $operations, $revision = null ) use ( $service, $input, $read ) {
        return $service->save_draft( $input + [ 'expected_revision' => $revision ?? $read()['revision'], 'operations' => $operations ] );
    };
    $set = static function( $id, $ref, $value ) { return [ 'op' => 'set-value', 'field_id' => $id, 'row_ref' => $ref, 'value' => $value ]; };
    $assert_saved = static function( $result, $label ) use ( $check, $error_code ) { $check( ! is_wp_error( $result ) && ! empty( $result['saved'] ), $label . ' [' . ( is_wp_error( $result ) ? $error_code( $result ) : 'saved' ) . ']' ); };

    foreach ( [ 'get-field-schema', 'get-current-values', 'validate-field-values', 'save-draft' ] as $slug ) {
        $ability = wp_get_ability( 'atshift-fields/' . $slug );
        $check( $ability && ( '1' === getenv( 'ATSHIFT_CFS_TEST_MCP' ) ) === $ability->get_meta()['mcp']['public'] && ! $ability->get_meta()['show_in_rest'], "Explicit exposure policy: $slug" );
    }
    $before = $snapshot();
    $current = $read();
    $schema = $service->get_field_schema( $input );
    $descriptors = array_column( $schema['fields'], null, 'id' );
    $check( $descriptors[ $ids['price'] ]['writable'] && $ids['rows'] === $descriptors[ $ids['price'] ]['parent_loop_id'], 'Box children are writable in the enclosing Loop' );
    $check( $descriptors[ $ids['body'] ]['writable'] && $descriptors[ $ids['opaque'] ]['writable'] && $before === $snapshot(), 'Reads do not rewrite data; rich text and typed Code View are writable' );
    $a_ref = $rows( $current )[0]['row_ref'];
    $b_ref = $rows( $current )[1]['row_ref'];
    $candidate = [ $set( $ids['price'], $a_ref, '11.5' ) ];
    $candidate_input = $input + [ 'expected_revision' => $current['revision'], 'operations' => $candidate ];
    $exposed = '1' === getenv( 'ATSHIFT_CFS_TEST_MCP' );
    if ( ! $exposed ) {
        $check( is_wp_error( wp_get_ability( 'atshift-fields/save-draft' )->execute( $candidate_input ) ), 'Disabled ability cannot be executed directly' );
    }
    $preview = $exposed ? wp_get_ability( 'atshift-fields/validate-field-values' )->execute( $candidate_input ) : $service->validate_field_values( $candidate_input );
    $check( ! is_wp_error( $preview ) && ! empty( $preview['valid'] ) && $before === $snapshot(), 'Ability validation produces a preview without writing' );
    $saved = $exposed ? wp_get_ability( 'atshift-fields/save-draft' )->execute( $candidate_input ) : $service->save_draft( $candidate_input );
    $assert_saved( $saved, 'Ability saves a single Loop child' );
    $after = $snapshot();
    $untouched = static function( $records ) use ( $ids ) { return array_values( array_filter( $records, static function( $record ) use ( $ids ) { return (int) $record['field_id'] !== $ids['price']; } ) ); };
    $check( $untouched( $before['records'] ) === $untouched( $after['records'] ), 'Unchanged cells retain exact values AND database IDs' );
    $check( '11.5' === CFS()->get( 'mcp_rows', $post_id )[0]['mcp_price'], 'Existing theme-facing CFS get reads the new value' );
    $check( 'atshift_cfs_conflict' === $error_code( $save( $candidate, $current['revision'] ) ), 'Replaying an old revision is rejected' );
    $check( 'atshift_cfs_invalid_row' === $error_code( $save( $candidate ) ), 'Old row reference cannot be used with a fresh revision' );

    $current = $read();
    $a_ref = $rows( $current )[0]['row_ref'];
    foreach ( [ [ 'price', '5.3' ], [ 'email', 'invalid' ], [ 'choice', 'c' ] ] as $bad ) {
        $result = $save( [ $set( $ids[ $bad[0] ], $a_ref, $bad[1] ) ] );
        $check( is_wp_error( $result ) && $after === $snapshot(), 'Reject invalid ' . $bad[0] . ' without writes' );
    }
    $result = $save( [ $set( $ids['opaque'], $a_ref, 'Unsupported edit' ) ] );
    $check( 'atshift_cfs_invalid_type' === $error_code( $result ) && $after === $snapshot(), 'Malformed Code View edits do not discard the rich text' );
    $assert_saved( $save( [ $set( $ids['heading'], $a_ref, "A's \\ path" ), $set( $ids['email'], $a_ref, 'a@example.org' ), $set( $ids['website'], $a_ref, 'https://example.org/a' ), $set( $ids['phone'], $a_ref, '+81-3-1234' ), $set( $ids['notes'], $a_ref, "Line 1\nLine 2" ), $set( $ids['choice'], $a_ref, 'b' ) ] ), 'Scalar types round-trip inside a Loop' );
    $check( "A's \\ path" === CFS()->get( 'mcp_rows', $post_id )[0]['mcp_heading'], 'Quotes and backslashes are not lost' );

    $current = $read();
    $a_ref = $rows( $current )[0]['row_ref'];
    $before = $snapshot();
    $result = $save( [ $set( $ids['branch'], $a_ref, 'show' ), $set( $ids['detail'], $a_ref, '' ) ] );
    $check( ! is_wp_error( $result ) && false === $result['valid'] && $before === $snapshot(), 'Active conditional required fields prevent partial saves' );
    $assert_saved( $save( [ $set( $ids['branch'], $a_ref, 'show' ), $set( $ids['detail'], $a_ref, 'Visible detail' ) ] ), 'Conditional controller and child save together' );

    $current = $read();
    $a = $rows( $current )[0];
    $a_nested = ( (array) $a['values'] )[ $ids['nested'] ][0];
    $assert_saved( $save( [ [ 'op' => 'add-row', 'field_id' => $ids['deep'], 'row_ref' => $a_nested['row_ref'], 'values' => [ (string) $ids['deep_text'] => 'A12' ] ] ] ), 'Append a third-level row' );
    $current = $read();
    $assert_saved( $save( [ [ 'op' => 'add-row', 'field_id' => $ids['rows'], 'before_row_ref' => $rows( $current )[1]['row_ref'],
        'values' => [ (string) $ids['heading'] => 'C', (string) $ids['nested'] => [ [ (string) $ids['nested_heading'] => 'C1' ] ] ] ] ] ), 'Insert a parent row with a nested row before another parent' );
    $current = $read();
    $check( [ "A's \\ path", 'C', 'B' ] === array_column( CFS()->get( 'mcp_rows', $post_id ), 'mcp_heading' ), 'Parent insertion keeps expected order' );
    $before = $snapshot();
    $assert_saved( $save( [ [ 'op' => 'move-row', 'row_ref' => $rows( $current )[2]['row_ref'], 'before_row_ref' => $rows( $current )[0]['row_ref'] ] ] ), 'Move a parent with all nested content' );
    $after = $snapshot();
    $check( array_column( $before['records'], 'meta_id' ) === array_column( $after['records'], 'meta_id' ) && array_column( $before['records'], 'meta_value' ) === array_column( $after['records'], 'meta_value' ), 'Reorder keeps all original meta IDs and values' );
    $legacy = CFS()->get( 'mcp_rows', $post_id );
    $check( 'B1' === $legacy[0]['mcp_nested'][0]['mcp_nested_heading'] && 'A12' === $legacy[1]['mcp_nested'][0]['mcp_deep'][1]['mcp_deep_text'], 'Nested children stay with their original parent' );

    $current = $read();
    $r = $rows( $current );
    $left = ( (array) $r[0]['values'] )[ $ids['nested'] ][0]['row_ref'];
    $right = ( (array) $r[1]['values'] )[ $ids['nested'] ][0]['row_ref'];
    $check( 'atshift_cfs_wrong_parent' === $error_code( $save( [ [ 'op' => 'move-row', 'row_ref' => $left, 'before_row_ref' => $right ] ] ) ), 'Cross-parent row moves are rejected' );
    $check( 'atshift_cfs_wrong_parent' === $error_code( $save( [ $set( $ids['price'], $left, '5' ) ] ) ), 'A child cannot address a row in the wrong Loop' );
    $assert_saved( $save( [ [ 'op' => 'delete-row', 'row_ref' => $r[2]['row_ref'] ] ] ), 'Explicit row deletion removes only that row' );
    $check( 2 === count( CFS()->get( 'mcp_rows', $post_id ) ), 'Other rows remain after deletion' );

    $current = $read();
    $before = $snapshot();
    $result = $save( array_map( static function( $row ) { return [ 'op' => 'delete-row', 'row_ref' => $row['row_ref'] ]; }, $rows( $current ) ) );
    $check( ! is_wp_error( $result ) && false === $result['valid'] && $before === $snapshot(), 'Minimum row count is enforced atomically' );
    $ops = [];
    for ( $i = 0; $i < 3; $i++ ) { $ops[] = [ 'op' => 'add-row', 'field_id' => $ids['rows'], 'values' => [ (string) $ids['heading'] => 'Extra' ] ]; }
    $result = $save( $ops );
    $check( ! is_wp_error( $result ) && false === $result['valid'] && $before === $snapshot(), 'Maximum row count is enforced atomically' );
    $result = $save( [ [ 'op' => 'add-row', 'field_id' => $ids['rows'], 'values' => [] ] ] );
    $check( ! is_wp_error( $result ) && false === $result['valid'] && $before === $snapshot(), 'New rows must include required values' );

    $original_definitions = $definitions;
    $definitions[2]['label'] = 'Changed definition';
    update_post_meta( $group_id, 'cfs_fields', $definitions );
    $check( 'atshift_cfs_conflict' === $error_code( $save( [ $set( $ids['caption'], '', 'Wrong' ) ], $current['revision'] ) ), 'Definition edits invalidate the revision' );
    update_post_meta( $group_id, 'cfs_fields', $original_definitions );
    CFS()->field_group->cache = [];
    $current = $read();
    CFS()->save( [ 'mcp_caption' => 'Human edit' ], [ 'ID' => $post_id ] );
    $check( 'atshift_cfs_conflict' === $error_code( $save( [ $set( $ids['caption'], '', 'Wrong' ) ], $current['revision'] ) ), 'Normal CFS API edits invalidate AI revisions' );
    $current = $read();
    $assert_saved( $save( [ $set( $ids['caption'], '', 'AI edit' ) ] ), 'AI updates the root field' );
    $result = CFS()->save( [ 'mcp_caption' => 'Stale human edit' ], [ 'ID' => $post_id ], [ 'expected_revision' => $current['revision'] ] );
    $check( 'atshift_cfs_conflict' === $error_code( $result ) && 'AI edit' === CFS()->get( 'mcp_caption', $post_id ), 'Stale form/API revision cannot overwrite the AI save' );

    $before = $snapshot();
    $inject = static function( $query ) use ( $wpdb ) {
        if ( 0 === strpos( $query, 'INSERT INTO `' . $wpdb->postmeta . '`' ) ) { return 'INSERT INTO atshift_cfs_test_missing_table VALUES (1)'; }
        return $query;
    };
    $suppressed = $wpdb->suppress_errors( true );
    add_filter( 'query', $inject );
    $failed = $save( [ $set( $ids['caption'], '', 'Must roll back' ) ] );
    remove_filter( 'query', $inject );
    $wpdb->suppress_errors( $suppressed );
    $check( 'atshift_cfs_storage_failed' === $error_code( $failed ) && $before === $snapshot(), 'Insert failure after deletion rolls back exact original records' );
    $suppressed = $wpdb->suppress_errors( true );
    $wpdb->query( 'START TRANSACTION' );
    $wpdb->update( $wpdb->posts, [ 'post_title' => 'Outer transaction marker' ], [ 'ID' => $post_id ] );
    $nested_transaction = $save( [ $set( $ids['caption'], '', 'Must not commit outer transaction' ) ] );
    $wpdb->query( 'ROLLBACK' );
    $wpdb->suppress_errors( $suppressed );
    $check( is_wp_error( $nested_transaction ) && 'MCP Loop fixture' === $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID=%d", $post_id ) ) && $before === $snapshot(), 'Existing transactions are refused without committing caller changes' );

    $wpdb->query( "ALTER TABLE {$wpdb->prefix}cfs_values ENGINE=MyISAM" );
    try {
        $unsupported_engine = $save( [ $set( $ids['caption'], '', 'No rollback support' ) ] );
        $check( 'atshift_cfs_transaction_unavailable' === $error_code( $unsupported_engine ) && $before === $snapshot(), 'Non-transactional storage fails closed without changing data' );
    }
    finally { $wpdb->query( "ALTER TABLE {$wpdb->prefix}cfs_values ENGINE=InnoDB" ); }

    $lock = Atshift_CFS_Write_Guard::acquire( $post_id );
    $worker = proc_open( [ PHP_BINARY, __DIR__ . '/fixtures/mcp-writer.php', ABSPATH . 'wp-load.php', (string) $post_id, (string) $admin_id, $before['field_revision'] ],
        [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
    try {
        $check( is_resource( $worker ) && "READY\n" === fgets( $pipes[1] ), 'Independent PHP writer reaches the shared save guard' );
        $assert_saved( $save( [ $set( $ids['caption'], '', 'Concurrent AI save' ) ] ), 'AI commits while another writer waits for the guard' );
    }
    finally {
        Atshift_CFS_Write_Guard::release( $lock );
    }
    $worker_output = trim( stream_get_contents( $pipes[1] ) );
    $worker_errors = stream_get_contents( $pipes[2] );
    foreach ( $pipes as $pipe ) { fclose( $pipe ); }
    $worker_exit = proc_close( $worker );
    $check( 0 === $worker_exit && '' === $worker_errors && 'atshift_cfs_conflict' === $worker_output
        && 'Concurrent AI save' === CFS()->get( 'mcp_caption', $post_id ), 'Concurrent stale form is rejected after the AI commit' );

    $current = $read();
    $a = $rows( $current )[1];
    $assert_saved( $save( [ [ 'op' => 'add-row', 'field_id' => $ids['nested'], 'row_ref' => $a['row_ref'], 'values' => [ (string) $ids['nested_heading'] => 'After reorder' ] ] ] ), 'Add a nested row after moving its parent' );
    $check( 'After reorder' === CFS()->get( 'mcp_rows', $post_id )[1]['mcp_nested'][1]['mcp_nested_heading'], 'Post-move addition stays in the intended parent' );
    $before = $snapshot();
    $legacy_values = CFS()->get( false, $post_id );
    $a = $rows( $read() )[1];
    $noop = $save( [ $set( $ids['heading'], $a['row_ref'], "A's \\ path" ) ] );
    $assert_saved( $noop, 'Setting the same value is a no-op' );
    $check( $before === $snapshot() && $legacy_values === CFS()->get( false, $post_id ), 'No-op save preserves database records and theme output' );

    $current = $read();
    $before = $snapshot();
    $fail_update = static function( $query ) use ( $wpdb ) {
        return 0 === strpos( $query, 'UPDATE `' . $wpdb->prefix . 'cfs_values`' ) ? 'UPDATE atshift_cfs_test_missing_table SET id=1' : $query;
    };
    $suppressed = $wpdb->suppress_errors( true );
    add_filter( 'query', $fail_update );
    $failed = $save( [ [ 'op' => 'move-row', 'row_ref' => $rows( $current )[0]['row_ref'] ] ] );
    remove_filter( 'query', $fail_update );
    $wpdb->suppress_errors( $suppressed );
    $check( 'atshift_cfs_storage_failed' === $error_code( $failed ) && $before === $snapshot(), 'Reorder storage failure restores hierarchy and order' );

    $a = $rows( $read() )[1];
    $nested = ( (array) $a['values'] )[ $ids['nested'] ][0];
    $deep = ( (array) $nested['values'] )[ $ids['deep'] ];
    $assert_saved( $save( array_map( static function( $row ) { return [ 'op' => 'delete-row', 'row_ref' => $row['row_ref'] ]; }, $deep ) ), 'An optional nested Loop can be emptied explicitly' );
    $nested = ( (array) $rows( $read() )[1]['values'] )[ $ids['nested'] ][0];
    $check( [] === ( (array) $nested['values'] )[ $ids['deep'] ], 'The emptied nested Loop reads as an empty list' );
    $assert_saved( $save( [
        [ 'op' => 'add-row', 'field_id' => $ids['deep'], 'row_ref' => $nested['row_ref'], 'values' => [ (string) $ids['deep_text'] => 'Added' ] ],
        $set( $ids['deep_text'], 'new:0', 'Edited in same batch' ),
    ] ), 'An empty nested Loop accepts a new row and same-batch edit' );
    $check( 'Edited in same batch' === CFS()->get( 'mcp_rows', $post_id )[1]['mcp_nested'][0]['mcp_deep'][0]['mcp_deep_text'], 'Same-batch row references preserve the intended nested location' );
    $before = $snapshot();
    $failed = $save( [ $set( $ids['caption'], '', 'Must roll back'), [ 'op' => 'unsupported-operation' ] ] );
    $check( is_wp_error( $failed ) && $before === $snapshot(), 'A later invalid operation prevents every write in its batch' );

    $duplicate_group = wp_insert_post( [ 'post_title' => 'Duplicate name group', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] );
    $created[] = $duplicate_group;
    $duplicate_id = $next++;
    $duplicate_definition = [ 'id' => $duplicate_id, 'name' => 'mcp_caption', 'type' => 'text', 'parent_id' => 0, 'weight' => 0, 'label' => 'Another caption', 'notes' => '', 'options' => [] ];
    update_post_meta( $duplicate_group, 'cfs_fields', [ $duplicate_definition ] );
    update_post_meta( $duplicate_group, 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post_id ] ] ] );
    update_post_meta( $duplicate_group, 'cfs_extras', [ 'order' => 1, 'context' => 'normal' ] );
    $assert_saved( $save( [ $set( $ids['caption'], '', 'Original by ID' ) ] ), 'Duplicate names across groups do not redirect an ID-based write' );
    $fresh = $service->get_current_values( [ 'post_id' => $post_id, 'group_id' => $duplicate_group ] );
    $result = $service->save_draft( [ 'post_id' => $post_id, 'group_id' => $duplicate_group, 'expected_revision' => $fresh['revision'], 'operations' => [ $set( $duplicate_id, '', 'Other by ID' ) ] ] );
    $assert_saved( $result, 'The same-named field in the other group can be edited independently' );
    $all = $service->get_current_values( [ 'post_id' => $post_id ] );
    $all_values = (array) $all['values'];
    $check( 'Original by ID' === $all_values[ $ids['caption'] ] && 'Other by ID' === $all_values[ $duplicate_id ], 'Both same-named field values are retained' );
    $check( 'atshift_cfs_unknown_field' === $error_code( $save( [ $set( $duplicate_id, '', 'Wrong scope' ) ] ) ), 'Group-scoped writes cannot address another group' );

    if ( '1' === getenv( 'ATSHIFT_CFS_TEST_MCP' ) ) {
    $discovered = wp_get_ability( 'mcp-adapter/discover-abilities' )->execute();
    $check( ! is_wp_error( $discovered ) && in_array( 'atshift-fields/save-draft', array_column( $discovered['abilities'], 'name' ), true ), 'Official MCP Adapter discovers explicitly exposed Fields abilities' );
    $executor = wp_get_ability( 'mcp-adapter/execute-ability' );
    $current = $read();
    $via_adapter = $executor->execute( [ 'ability_name' => 'atshift-fields/save-draft', 'parameters' => $input + [ 'expected_revision' => $current['revision'], 'operations' => [ $set( $ids['price'], $rows( $current )[0]['row_ref'], '25' ) ] ] ] );
    $check( ! is_wp_error( $via_adapter ) && ! empty( $via_adapter['success'] ) && ! empty( $via_adapter['data']['saved'] ), 'Official MCP Adapter executes a nested field write' );
    }

    wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ] );
    $check( 'atshift_cfs_not_draft' === $error_code( $save( [ $set( $ids['caption'], '', 'Must not publish' ) ] ) ), 'Published content is not writable' );
    wp_update_post( [ 'ID' => $post_id, 'post_status' => 'draft' ] );
    $author = wp_insert_user( [ 'user_login' => 'fields_mcp_' . wp_generate_password( 10, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'author' ] );
    $users[] = $author;
    wp_set_current_user( $author );
    $check( 'atshift_cfs_access_denied' === $error_code( $service->get_current_values( $input ) ), 'Another author cannot read the draft' );
    wp_set_current_user( $admin_id );

    $before = $snapshot();
    $assert_saved( $save( [ $set( $ids['caption'], '', 'AI changed during form validation' ) ] ), 'Prepare a stale front-end form' );
    $original_post = $_POST;
    $form = CFS()->form;
    $original_session = $form->session;
    $session = new Atshift_CFS_session();
    $session->set( [ 'post_id' => $post_id, 'field_groups' => [ $group_id ], 'front_end' => true, 'write_revision' => $before['field_revision'], 'native_revision' => $before['native_revision'] ] );
    try {
        $_POST = [ 'cfs' => [ 'save' => wp_create_nonce( 'atshift_cfs_save_input' ), 'session_id' => $session->session_id,
            'write_revision' => $before['field_revision'], 'native_revision' => $before['native_revision'], 'input' => [] ] ];
        $form->init();
        ob_start();
        $form->render( [ 'post_id' => $post_id, 'field_groups' => [ $group_id ] ] );
        $html = ob_get_clean();
        $check( $form->has_submission_errors() && false !== strpos( $html, 'name="cfs[write_revision]" value="' . $before['field_revision'] . '"' )
            && $before['field_revision'] !== $snapshot()['field_revision'], 'Invalid front-end input retains its original revision when redisplayed' );
    }
    finally {
        $_POST = $original_post;
        $form->session = $original_session;
        remove_filter( 'atshift_cfs_get_input_fields', [ $form, 'restore_submitted_values' ], 20 );
        $wpdb->delete( $wpdb->prefix . 'cfs_sessions', [ 'id' => $session->session_id ] );
    }
    wp_update_post( [ 'ID' => $post_id, 'post_author' => $author ] );
    update_post_meta( $group_id, 'cfs_rules', [
        'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post_id ] ],
        'user_roles' => [ 'operator' => [ '==' ], 'values' => [ 'administrator' ] ],
    ] );
    wp_set_current_user( $author );
    $check( 'atshift_cfs_group_unavailable' === $error_code( $service->get_current_values( $input ) ), 'Role-hidden groups cannot be explicitly selected' );
    $visible = $service->get_current_values( [ 'post_id' => $post_id ] );
    $check( ! is_wp_error( $visible ) && ! isset( ( (array) $visible['values'] )[ $ids['rows'] ] ) && isset( ( (array) $visible['values'] )[ $duplicate_id ] ), 'Only role-visible values appear in the response' );
    $before = $snapshot();
    $visible_save = $service->save_draft( [ 'post_id' => $post_id, 'expected_revision' => $visible['revision'], 'operations' => [ $set( $duplicate_id, '', 'Own visible field' ) ] ] );
    $assert_saved( $visible_save, 'Author can edit a permitted field on their own draft' );
    $without_duplicate = static function( $records ) use ( $duplicate_id ) { return array_values( array_filter( $records, static function( $record ) use ( $duplicate_id ) { return (int) $record['field_id'] !== $duplicate_id; } ) ); };
    $check( $without_duplicate( $before['records'] ) === $without_duplicate( $snapshot()['records'] ), 'Editing a visible field leaves all hidden group records untouched' );
    wp_set_current_user( 0 );
    $check( is_wp_error( wp_get_ability( 'atshift-fields/get-current-values' )->execute( $input ) ), 'Anonymous ability execution is denied' );
    wp_set_current_user( $admin_id );
    echo "Completed $checks MCP Loop checks.\n";
}
finally {
    wp_set_current_user( $admin_id );
    foreach ( array_reverse( $created ) as $id ) { wp_delete_post( $id, true ); }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $users as $id ) { if ( ! is_wp_error( $id ) ) { wp_delete_user( $id ); } }
    CFS()->field_group->cache = [];
    CFS()->api->cache = [];
}
