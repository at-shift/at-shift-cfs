<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap">
    <h1><?php esc_html_e( 'AI connection', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></h1>
    <p><?php esc_html_e( 'Use WordPress 6.9 or later and activate the official MCP Adapter before connecting your AI. All access is off by default and respects the connected account and applicable Fields groups.', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></p>
    <p><a href="https://wordpress.org/plugins/mcp-adapter/" target="_blank" rel="noopener noreferrer">MCP Adapter</a></p>
    <?php if ( ! function_exists( 'wp_register_ability' ) || ! class_exists( '\WP\MCP\Core\McpAdapter' ) ) : ?>
        <div class="notice notice-warning inline"><p><?php esc_html_e( 'The Abilities API or MCP Adapter is unavailable. Ordinary Fields editing is unaffected.', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="atshift_cfs_mcp_settings" />
        <?php wp_nonce_field( 'atshift_cfs_mcp_settings' ); ?>
        <?php $labels = [
            'read' => __( 'Enable field reading and validation', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'write' => __( 'Allow saving draft fields and Loop rows', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'upload' => __( 'Allow file uploads for configured media fields', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'terms' => __( 'Allow term creation for configured taxonomy fields', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'publish' => __( 'Allow explicit publication through a configured Save / Publish field', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'live' => __( 'Allow confirmed updates to published, private and scheduled articles', 'atshift-fields-maintenance-for-custom-field-suite' ),
        ]; ?>
        <fieldset>
        <?php foreach ( $labels as $key => $label ) : ?>
            <p><label><input type="checkbox" name="atshift_cfs_mcp_<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $options[ $key ] ) ); ?> /> <?php echo esc_html( $label ); ?></label></p>
        <?php endforeach; ?>
        </fieldset>
        <?php submit_button(); ?>
    </form>
    <h2><?php esc_html_e( 'Connect your AI', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></h2>
    <p><label for="atshift-cfs-mcp-endpoint">MCP endpoint</label><br /><input id="atshift-cfs-mcp-endpoint" class="large-text code" type="url" readonly value="<?php echo esc_url( $endpoint ); ?>" /></p>
    <p><?php esc_html_e( 'Use HTTPS and a dedicated WordPress account with only the permissions needed. Create an application password in that account profile and enter it only in the AI client connection settings, never in a chat. The default Adapter uses HTTP Basic authentication, not a Bearer key or OAuth.', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></p>
    <p><a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'Profile and application passwords', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></a></p>
    <p><a class="button button-secondary" href="<?php echo esc_url( $guide ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Download AI guide', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></a></p>
</div>
