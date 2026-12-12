<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'ATSHIFT_CFS_DISPOSABLE' )
    || ! preg_match( '/^fields_mcp_\d{14}$/D', DB_NAME ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
$admin = get_user_by( 'login', 'mcp_test_admin' );
wp_set_current_user( $admin->ID );
$key = 'atshift_cfs_http_fixture';
$fixture = get_option( $key );
$action = $args[0] ?? 'reset';
if ( 'read' === $action ) {
    Atshift_CFS_Write_Guard::clear_cache( $fixture['post'] );
    echo wp_json_encode( [ 'post' => get_post( $fixture['post'] ), 'values' => CFS()->get( false, $fixture['post'], [ 'format' => 'raw' ] ),
        'thumbnail' => (int) get_post_thumbnail_id( $fixture['post'] ), 'terms' => wp_get_object_terms( $fixture['post'], 'category', [ 'fields' => 'ids' ] ) ] );
    return;
}
if ( $fixture ) {
    foreach ( get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $fixture['post'], 'numberposts' => -1 ] ) as $attachment ) { wp_delete_attachment( $attachment->ID, true ); }
    foreach ( wp_get_object_terms( $fixture['post'], 'category' ) as $term ) { if ( 0 === strpos( $term->name, 'HTTP MCP test ' ) ) { wp_delete_term( $term->term_id, 'category' ); } }
    wp_delete_post( $fixture['post'], true );
    wp_delete_post( $fixture['group'], true );
    foreach ( $fixture['other_groups'] as $id ) { wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ); }
    delete_option( $key );
}
if ( 'cleanup' === $action ) { return; }
$groups = get_posts( [ 'post_type' => [ ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE ], 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ] );
foreach ( $groups as $id ) { wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] ); }
$fixture = [ 'other_groups' => $groups,
    'post' => wp_insert_post( [ 'post_title' => 'HTTP MCP workflow', 'post_status' => 'draft', 'post_author' => $admin->ID, 'post_content' => 'Unconfigured native body remains unchanged.' ] ),
    'group' => wp_insert_post( [ 'post_title' => 'HTTP MCP fields', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] ), 'ids' => [] ];
$fields = [];
foreach ( [ 'title' => 'post_title', 'image' => 'featured_image', 'category' => 'wp_category', 'publish' => 'post_publish', 'rows' => 'loop', 'text' => 'text' ] as $name => $type ) {
    $id = $fixture['ids'][ $name ] = 990001 + count( $fields );
    $fields[] = [ 'id' => $id, 'name' => 'http_' . $name, 'label' => $name, 'type' => $type, 'notes' => '',
        'options' => 'text' === $type ? [ 'required' => 1 ] : [], 'parent_id' => 'text' === $type ? $fixture['ids']['rows'] : 0, 'weight' => count( $fields ) ];
}
update_post_meta( $fixture['group'], 'cfs_fields', $fields );
update_post_meta( $fixture['group'], 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $fixture['post'] ] ] ] );
update_post_meta( $fixture['group'], 'cfs_extras', [ 'order' => 0, 'context' => 'normal' ] );
update_option( $key, $fixture );
echo wp_json_encode( $fixture );
