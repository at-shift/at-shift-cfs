<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
wp_set_current_user( 1 );
$fixture = get_option( 'atshift_box_group_fixture' );
$action = $args[0] ?? '';
if ( 'native-setup' === $action ) {
    $fields = get_post_meta( $fixture['group'], 'cfs_fields', true );
    $next = max( array_column( $fields, 'id' ) ) + 1;
    foreach ( [ 'native_title' => 'post_title', 'native_content' => 'post_content' ] as $name => $type ) {
        $fixture['ids'][ $name ] = $next++;
        $fields[] = [ 'id' => $fixture['ids'][ $name ], 'name' => $name, 'label' => $name, 'type' => $type, 'parent_id' => 0,
            'weight' => count( $fields ), 'notes' => '', 'options' => [] ];
    }
    update_post_meta( $fixture['group'], 'cfs_fields', $fields );
    update_option( 'atshift_box_group_fixture', $fixture );
}
if ( 'native-read' === $action ) {
    $post = get_post( $fixture['post'] );
    echo wp_json_encode( [ 'title' => $post->post_title, 'content' => $post->post_content ] ), "\n";
    return;
}
$service = new Atshift_CFS_AI_Service();
$input = [ 'post_id' => $fixture['post'], 'group_id' => $fixture['group'] ];
$current = $service->get_current_values( $input );
if ( 'native-save' === $action ) {
    $current = $service->save_draft( $input + [ 'expected_revision' => $current['revision'], 'operations' => [
        [ 'op' => 'set-value', 'field_id' => $fixture['ids']['native_title'], 'value' => 'Changed by AI native' ],
        [ 'op' => 'set-value', 'field_id' => $fixture['ids']['native_content'], 'value' => '<p>Changed by AI body</p>' ],
    ] ] );
}
elseif ( 'save' === $action ) {
    $rows = ( (array) $current['values'] )[ $fixture['ids']['items'] ];
    $current = $service->save_draft( $input + [ 'expected_revision' => $current['revision'], 'operations' => [
        [ 'op' => 'set-value', 'field_id' => $fixture['ids']['item_title'], 'row_ref' => $rows[0]['row_ref'], 'value' => 'Changed by AI' ],
    ] ] );
}
if ( is_wp_error( $current ) ) {
    WP_CLI::error( $current->get_error_code() );
}
echo wp_json_encode( $current ), "\n";
