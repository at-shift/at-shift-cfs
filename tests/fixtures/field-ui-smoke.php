<?php
// Disposable local fixture; never run against an existing site.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
wp_set_current_user( 1 );
$key = 'atshift_field_ui_fixture';
$fixture = get_option( $key );
$action = isset( $args[0] ) ? $args[0] : 'reset';
if ( 'read' === $action ) {
    echo wp_json_encode( [
        'values' => CFS()->get( false, $fixture['post'] ),
        'fields' => get_post_meta( $fixture['group'], 'cfs_fields', true ),
        'content' => get_post_field( 'post_content', $fixture['post'] ),
    ] ), "\n";
    return;
}
// A reset must include never-saved inputs, not values left by the previous run.
if ( 'reset' === $action && $fixture ) {
    foreach ( $fixture['images'] as $image_id ) {
        wp_delete_attachment( $image_id, true );
    }
    wp_delete_post( $fixture['post'], true );
    wp_delete_post( $fixture['group'], true );
    delete_option( $key );
    $fixture = null;
}
if ( ! $fixture ) {
    $fixture = [
        'group' => wp_insert_post( [ 'post_title' => 'Field UI smoke', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] ),
        'post' => wp_insert_post( [ 'post_title' => 'Field UI smoke', 'post_type' => 'post', 'post_status' => 'draft', 'post_author' => 1, 'post_content' => '<p>Native body untouched.</p>' ] ),
    ];
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $fixture['images'] = [];
    foreach ( [ 'smoke-a.png', 'smoke-b.png' ] as $name ) {
        $temp = wp_tempnam( $name );
        copy( ABSPATH . 'wp-admin/images/wordpress-logo.png', $temp );
        $id = media_handle_sideload( [ 'name' => $name, 'tmp_name' => $temp ], $fixture['post'] );
        if ( is_wp_error( $id ) ) {
            WP_CLI::error( $id->get_error_message() );
        }
        $fixture['images'][] = $id;
    }
    update_option( $key, $fixture );
}
$specs = [
    [ 100, 'smoke_text', 'text', 0 ], [ 101, 'smoke_area', 'textarea', 0 ],
    [ 102, 'smoke_number', 'number', 0 ], [ 103, 'smoke_email', 'email', 0 ],
    [ 104, 'smoke_url', 'url', 0 ], [ 105, 'smoke_date', 'date', 0 ],
    [ 106, 'smoke_check', 'true_false', 0 ],
    [ 107, 'smoke_radio', 'radio', 0, [ 'choices' => [ 'a' => 'Choice A', 'b' => 'Choice B' ] ] ],
    [ 108, 'smoke_select', 'select', 0, [ 'choices' => [ 'a' => 'Choice A', 'b' => 'Choice B' ] ] ],
    [ 109, 'smoke_rich', 'wysiwyg', 0, [ 'formatting' => 'none' ] ],
    [ 110, 'smoke_group', 'group', 0 ], [ 111, 'smoke_left', 'text', 110 ], [ 112, 'smoke_right', 'text', 110 ],
    [ 113, 'smoke_accordion', 'accordion', 0 ], [ 114, 'smoke_inside', 'text', 113 ],
    [ 115, 'smoke_condition', 'conditional', 0, [ 'choices' => [ 'a' => 'Branch A', 'b' => 'Branch B' ] ] ],
    [ 116, 'smoke_branch_a', 'text', 115, [ 'conditional_value' => 'a' ] ],
    [ 117, 'smoke_branch_b', 'text', 115, [ 'conditional_value' => 'b' ] ],
    [ 118, 'smoke_gallery', 'gallery', 0, [ 'return_value' => 'ids' ] ],
    [ 119, 'smoke_file', 'file', 0, [ 'return_value' => 'id' ] ],
];
if ( 'with-loop' === $action ) {
    $specs[] = [ 120, 'smoke_loop', 'loop', 0 ];
    $specs[] = [ 121, 'smoke_loop_text', 'text', 120 ];
}
$fields = [];
foreach ( $specs as $weight => $spec ) {
    $fields[] = [ 'id' => $spec[0], 'name' => $spec[1], 'label' => $spec[1], 'type' => $spec[2], 'parent_id' => $spec[3], 'weight' => $weight, 'notes' => '', 'options' => isset( $spec[4] ) ? $spec[4] : [] ];
}
update_option( ATSHIFT_CFS_NEXT_FIELD_ID_OPTION, max( 122, (int) get_option( ATSHIFT_CFS_NEXT_FIELD_ID_OPTION ) ) );
update_post_meta( $fixture['group'], 'cfs_fields', $fields );
update_post_meta( $fixture['group'], 'cfs_rules', [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $fixture['post'] ] ] ] );
update_post_meta( $fixture['group'], 'cfs_extras', [ 'order' => 0, 'context' => 'normal', 'hide_editor' => 0 ] );
CFS()->field_group->cache = [];
CFS()->api->cache = [];
CFS()->save( [ 'smoke_rich' => '<p>Rich original.</p>', 'smoke_condition' => 'a', 'smoke_gallery' => $fixture['images'], 'smoke_file' => $fixture['images'][0], 'smoke_loop' => [ [ 'smoke_loop_text' => 'Loop control' ] ] ], [ 'ID' => $fixture['post'] ] );
echo wp_json_encode( $fixture ), "\n";
