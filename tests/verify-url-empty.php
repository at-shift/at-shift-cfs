<?php
// Run with wp eval-file on a disposable local WordPress installation.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
wp_set_current_user( 1 );
$check = function( $condition, $label ) {
    if ( ! $condition ) {
        throw new RuntimeException( $label );
    }
    echo 'PASS: ', $label, "\n";
};
$render = function( $value ) {
    ob_start();
    try {
        CFS()->create_field( [ 'type' => 'url', 'input_name' => 'test_url', 'input_class' => 'url', 'value' => $value ] );
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
$group_id = 0;
$post_id = 0;
$post_before = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
set_error_handler( function( $severity, $message, $file, $line ) {
    if ( E_DEPRECATED === $severity || E_WARNING === $severity || E_NOTICE === $severity ) {
        throw new ErrorException( $message, 0, $severity, $file, $line );
    }
    return false;
} );
try {
    foreach ( [ null, '' ] as $value ) {
        $check( false !== strpos( $render( $value ), 'value=""' ), 'Render an empty URL without warnings: ' . gettype( $value ) );
        $check( '' === CFS()->fields['url']->pre_save( $value ), 'Save an empty URL without warnings: ' . gettype( $value ) );
    }
    $url = 'https://example.test/path?a=1&b=2';
    $check( false !== strpos( $render( $url ), 'value="' . esc_url( $url ) . '"' ), 'Valid URLs retain their escaped input value' );
    foreach ( [ 'https://example.test/path', 'http://example.test/', 'mailto:reader@example.test', 'tel:+81123456789' ] as $value ) {
        $check( $value === CFS()->fields['url']->pre_save( $value ), 'Preserve allowed URL: ' . $value );
    }
    foreach ( [ 'javascript:alert(1)', 'data:text/html,test', 'ftp://example.test/file' ] as $value ) {
        $check( '' === CFS()->fields['url']->pre_save( $value ), 'Reject unsupported URL scheme' );
    }
    $check( false !== strpos( $render( 'javascript:alert(1)' ), 'value=""' ), 'Rendering still removes unsafe URL schemes' );

    // Always create a fresh post: a prior smoke test used to leave a populated URL.
    $group_id = wp_insert_post( [ 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Empty URL regression' ] );
    $post_id = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Empty URL regression', 'post_author' => 1 ] );
    CFS()->field_group->save( [
        'post_id' => $group_id,
        'fields' => [ [ 'key' => 'empty_url', 'name' => 'empty_url', 'type' => 'url', 'label' => 'URL' ] ],
        'rules' => [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $post_id ] ] ],
    ] );
    $GLOBALS['post'] = get_post( $post_id );
    CFS()->field_group->cache = [];
    CFS()->api->cache = [];
    $fields = CFS()->api->get_input_fields( [ 'group_id' => $group_id ] );
    $definition = reset( $fields );
    $check( null === $definition->value, 'A never-saved URL really starts as null' );
    ob_start();
    try {
        CFS()->form->render( [ 'post_id' => $post_id, 'field_groups' => [ $group_id ] ] );
        $form = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $check( false !== strpos( $form, 'type="url"' ) && false !== strpos( $form, 'value=""' ), 'Render a fresh post form without a Box and without warnings' );
    CFS()->save( [ 'empty_url' => 'https://example.test/saved' ], [ 'ID' => $post_id ] );
    $check( 'https://example.test/saved' === CFS()->get( 'empty_url', $post_id ), 'URL API save/readback remains unchanged' );
    CFS()->save( [ 'empty_url' => null ], [ 'ID' => $post_id ] );
    $check( '' === CFS()->get( 'empty_url', $post_id ), 'Explicit null clears a URL through the API without warnings' );
} finally {
    restore_error_handler();
    if ( $post_id ) {
        wp_delete_post( $post_id, true );
    }
    if ( $group_id ) {
        wp_delete_post( $group_id, true );
    }
    $GLOBALS['post'] = $post_before;
}
echo "Empty URL checks completed.\n";
