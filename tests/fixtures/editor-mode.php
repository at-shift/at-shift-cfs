<?php
// Install only as an mu-plugin in the disposable local test environment.
add_filter( 'use_block_editor_for_post', function( $use, $post ) {
    if ( 'local' !== wp_get_environment_type() ) {
        return $use;
    }
    return 'post' === $post->post_type && 'block' === get_option( 'loop_test_editor', 'classic' );
}, 100, 2 );
