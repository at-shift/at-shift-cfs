<?php
// Install only in the disposable local site's mu-plugins directory.
add_filter( 'atshift_cfs_mcp_expose_ability', static function( $expose, $name ) {
    if ( 'local' !== wp_get_environment_type() ) { return false; }
    if ( 'settings' === getenv( 'ATSHIFT_CFS_TEST_MCP' ) ) { return $expose; }
    return '1' === getenv( 'ATSHIFT_CFS_TEST_MCP' ) && 0 === strpos( $name, 'atshift-fields/' );
}, 10, 2 );
