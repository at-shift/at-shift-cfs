<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
    return;
}

$atshift_cfs_related_base_url = 'https://plugins.at-shift.net/' . ( 0 === strpos( get_user_locale(), 'ja' ) ? '' : 'en/' );
$atshift_cfs_guides = [
    [ 'guide', __( 'Field group setup guide', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
    [ 'output', __( 'Field value output reference', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
    [ 'ai', __( 'AI connection and input guide', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
];
$atshift_cfs_related_plugins = [
    'feed-builder' => [
        'name' => 'atshift Feed Builder',
        'description' => __( 'Create feeds for your site content. Include values from atshift Fields.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        'mcp' => __( 'With Feed Builder 1.1.0 or later, use MCP to configure and preview feeds and save new drafts. Publish them in WordPress.', 'atshift-fields-maintenance-for-custom-field-suite' ),
    ],
    'user-profile-fields' => [
        'name' => 'atshift User Profile Fields',
        'description' => __( 'Add and organize user profile fields in an attractive layout.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        'pro' => [
            'name' => 'User Profile Fields Pro',
            'path' => 'user-profile-fields/pro/',
            'description' => __( 'Add user classifications, profile directories, and CSV tools.', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'mcp' => __( 'With Pro 1.4.0 or later, use MCP to search and count users by selected fields created in the free version and propose profile changes for administrator approval.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        ],
    ],
    'freeform-login' => [
        'name' => 'atshift Freeform Login',
        'description' => __( 'Customize the WordPress login screen and enable passkey sign-in.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        'pro' => [
            'name' => 'Freeform Login Pro',
            'path' => 'freeform-login/#pricing',
            'description' => __( 'Add video backgrounds, custom logos, and more layout controls.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        ],
    ],
    'members' => [
        'name' => 'atshift Members',
        'description' => __( 'Build a membership site with registration, member accounts, and protected content.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        'pro' => [
            'name' => 'Members Pro',
            'path' => 'members/pro/',
            'description' => __( 'Add approval workflows and scheduled announcements.', 'atshift-fields-maintenance-for-custom-field-suite' ),
            'mcp' => __( 'Use MCP to check membership status and request changes for human approval.', 'atshift-fields-maintenance-for-custom-field-suite' ),
        ],
    ],
];
?>
<div id="atshift-cfs-related" class="atshift-cfs-related" hidden>
    <nav aria-label="atshift Fields">
        <ul class="atshift-cfs-guide-links">
            <?php foreach ( $atshift_cfs_guides as $atshift_cfs_guide ) : ?>
            <li><a href="<?php echo esc_url( $atshift_cfs_related_base_url . 'fields/' . $atshift_cfs_guide[0] . '/' ); ?>"><?php echo esc_html( $atshift_cfs_guide[1] ); ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <section aria-labelledby="atshift-cfs-related-heading">
        <h2 id="atshift-cfs-related-heading"><?php esc_html_e( 'Related atshift plugins', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></h2>
        <dl>
            <?php foreach ( $atshift_cfs_related_plugins as $atshift_cfs_slug => $atshift_cfs_related_plugin ) : ?>
            <div>
                <dt><a href="<?php echo esc_url( $atshift_cfs_related_base_url . $atshift_cfs_slug . '/' ); ?>"><?php echo esc_html( $atshift_cfs_related_plugin['name'] ); ?></a></dt>
                <dd>
                    <?php echo esc_html( $atshift_cfs_related_plugin['description'] ); ?>
                    <?php if ( isset( $atshift_cfs_related_plugin['mcp'] ) ) : ?>
                        <br><?php echo esc_html( $atshift_cfs_related_plugin['mcp'] ); ?>
                    <?php endif; ?>
                    <?php if ( isset( $atshift_cfs_related_plugin['pro'] ) ) : ?>
                        <?php $atshift_cfs_pro = $atshift_cfs_related_plugin['pro']; ?>
                        <span class="atshift-cfs-related-pro">
                            <a href="<?php echo esc_url( $atshift_cfs_related_base_url . $atshift_cfs_pro['path'] ); ?>"><?php echo esc_html( $atshift_cfs_pro['name'] ); ?></a>
                            <?php echo esc_html( $atshift_cfs_pro['description'] ); ?>
                            <?php if ( isset( $atshift_cfs_pro['mcp'] ) ) : ?>
                                <?php echo esc_html( $atshift_cfs_pro['mcp'] ); ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                </dd>
            </div>
            <?php endforeach; ?>
        </dl>
    </section>
</div>
