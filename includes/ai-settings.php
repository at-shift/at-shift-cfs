<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Site opt-in does not grant WordPress capabilities to the connecting account. */
class Atshift_CFS_AI_Settings {
    const OPTION = 'atshift_cfs_mcp_permissions';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'menu' ] );
        add_action( 'admin_post_atshift_cfs_mcp_settings', [ $this, 'save' ] );
        add_action( 'admin_post_atshift_cfs_mcp_guide', [ $this, 'download' ] );
    }

    public static function permissions() {
        return array_intersect_key( (array) get_option( self::OPTION, [] ), array_flip( [ 'read', 'write', 'upload', 'terms', 'publish', 'live' ] ) );
    }

    public static function exposed( $name ) {
        $slug = str_replace( 'atshift-fields/', '', $name );
        $category = [ 'save-draft' => 'write', 'upload-field-file' => 'upload', 'create-field-term' => 'terms', 'set-publication' => 'publish', 'update-published-fields' => 'live' ];
        $options = self::permissions();
        $enabled = ! empty( $options['read'] ) && ! empty( $options[ $category[ $slug ] ?? 'read' ] );
        if ( isset( $category[ $slug ] ) && 'write' !== $category[ $slug ] ) { $enabled = $enabled && ! empty( $options['write'] ); }
        return (bool) apply_filters( 'atshift_cfs_mcp_expose_ability', $enabled, $name );
    }

    public function menu() {
        if ( false !== atshift_cfs_apply_filters_compat( 'cfs_disable_admin', 'atshift_cfs_disable_admin', false ) ) { return; }
        add_submenu_page( 'options-general.php',
            __( 'AI connection', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'Fields: ' . __( 'AI connection', 'atshift-fields-maintenance-for-custom-field-suite' ), 'manage_options', 'atshift-cfs-ai', [ $this, 'page' ] );
    }

    public function save() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to change these settings.', 'atshift-fields-maintenance-for-custom-field-suite' ), '', [ 'response' => 403 ] ); }
        check_admin_referer( 'atshift_cfs_mcp_settings' );
        $values = [];
        foreach ( [ 'read', 'write', 'upload', 'terms', 'publish', 'live' ] as $name ) {
            $values[ $name ] = isset( $_POST[ 'atshift_cfs_mcp_' . $name ] ) && '1' === $_POST[ 'atshift_cfs_mcp_' . $name ];
        }
        if ( ! $values['read'] ) { $values = []; }
        elseif ( ! $values['write'] ) { $values = [ 'read' => true ]; }
        update_option( self::OPTION, $values, false );
        wp_safe_redirect( admin_url( 'options-general.php?page=atshift-cfs-ai&updated=1' ) );
        exit;
    }

    public function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $options = self::permissions();
        $endpoint = rest_url( 'mcp/mcp-adapter-default-server' );
        $guide = wp_nonce_url( admin_url( 'admin-post.php?action=atshift_cfs_mcp_guide' ), 'atshift_cfs_mcp_guide' );
        include ATSHIFT_CFS_DIR . '/templates/page_ai.php';
    }

    public function download() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Forbidden', '', [ 'response' => 403 ] ); }
        check_admin_referer( 'atshift_cfs_mcp_guide' );
        $guide = file_get_contents( ATSHIFT_CFS_DIR . '/templates/ai-guide.md' );
        if ( false === $guide ) { wp_die( 'Guide unavailable', '', [ 'response' => 500 ] ); }
        nocache_headers();
        header( 'Content-Type: text/markdown; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="atshift-fields-ai-guide.md"' );
        header( 'X-Content-Type-Options: nosniff' );
        // This is a plain-text attachment, not HTML. No secrets are included.
        echo str_replace( '{{MCP_ENDPOINT}}', esc_url_raw( rest_url( 'mcp/mcp-adapter-default-server' ) ), $guide ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }
}

new Atshift_CFS_AI_Settings();
