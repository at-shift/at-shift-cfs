<?php
// A second PHP process used only by the disposable local concurrency suite.
require $argv[1];
if ( 'local' !== wp_get_environment_type() || ! defined( 'ATSHIFT_CFS_DIR' ) ) {
    exit( 2 );
}
wp_set_current_user( (int) $argv[3] );
echo "READY\n";
flush();
$result = CFS()->save( [ 'mcp_caption' => 'Competing stale form' ], [ 'ID' => (int) $argv[2] ], [ 'expected_field_revision' => $argv[4] ] );
echo is_wp_error( $result ) ? $result->get_error_code() : 'saved', "\n";
