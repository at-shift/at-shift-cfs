<?php
// Run only on a disposable local WordPress installation.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
$original_user = get_current_user_id();
$original_screen = get_current_screen();
$check = function( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
    echo 'PASS: ', $message, "\n";
};
$render = function() {
    ob_start();
    try {
        CFS()->init->show_credits();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
try {
    wp_set_current_user( 1 );
    set_current_screen( 'edit-' . ATSHIFT_CFS_FIELD_GROUP_POST_TYPE );
    $html = $render();
    foreach ( [ 'guide', 'output', 'ai' ] as $slug ) {
        $check( false !== strpos( $html, '/fields/' . $slug . '/' ), 'Fields documentation link: ' . $slug );
    }
    $check( strpos( $html, 'atshift-cfs-guide-links' ) < strpos( $html, '<h2 id="atshift-cfs-related-heading"' ), 'Documentation precedes related plugins' );
    $check( 4 === substr_count( $html, '<dt><a href=' ), 'Field Groups list contains four product links' );
    $check( 3 === substr_count( $html, 'class="atshift-cfs-related-pro"' ), 'Three Pro editions listed' );
    foreach ( [ 'user-profile-fields/pro/', 'freeform-login/#pricing', 'members/pro/' ] as $path ) {
        $check( false !== strpos( $html, $path ), 'Pro detail link: ' . $path );
    }
    $check( 3 === substr_count( $html, 'MCP' ), 'MCP descriptions for Feed Builder, User Profile Fields Pro and Members Pro' );
    foreach ( [ 'user-profile-fields', 'freeform-login', 'feed-builder', 'members' ] as $slug ) {
        $check( false !== strpos( $html, $slug . '/' ), 'Product detail link: ' . $slug );
    }
    $check( ! preg_match( '/<(?:script|img|iframe|form)\b/i', $html ), 'Related links do not load remote content or install plugins' );
    wp_set_current_user( 0 );
    $check( '' === $render(), 'Hidden without administrator capability' );
    wp_set_current_user( 1 );
    foreach ( [ ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post', 'edit-post', 'dashboard', 'plugins' ] as $screen ) {
        set_current_screen( $screen );
        $check( '' === $render(), 'Absent from screen: ' . $screen );
    }
    $GLOBALS['current_screen'] = null;
    $check( '' === $render(), 'No output when no screen is available' );
} finally {
    wp_set_current_user( $original_user );
    $GLOBALS['current_screen'] = $original_screen;
}
