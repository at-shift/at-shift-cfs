<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'ATSHIFT_CFS_DISPOSABLE' )
    || ! preg_match( '/^fields_mcp_\d{14}$/D', DB_NAME ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
if ( function_exists( 'wp_register_ability' ) || class_exists( '\WP\MCP\Core\McpAdapter' ) ) { throw new RuntimeException( 'This test requires WordPress without Abilities and Adapter.' ); }
wp_set_current_user( get_user_by( 'login', 'mcp_test_admin' )->ID );
$settings = new Atshift_CFS_AI_Settings();
ob_start();
$settings->page();
$html = ob_get_clean();
if ( false === strpos( $html, 'The Abilities API or MCP Adapter is unavailable.' ) || false === strpos( $html, 'atshift_cfs_mcp_guide' ) ) {
    throw new RuntimeException( 'Settings must explain missing AI prerequisites without a fatal error.' );
}
echo "PASS: Ordinary Fields and its settings load without Abilities API or MCP Adapter; prerequisites are explained.\n";
