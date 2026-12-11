<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
    return;
}

$related_base_url = 'https://plugins.at-shift.net/' . ( 0 === strpos( get_user_locale(), 'ja' ) ? '' : 'en/' );
$related_plugins = [
    [ 'user-profile-fields', 'User Profile Fields', __( 'Add and organize user profile fields.', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
    [ 'freeform-login', 'Freeform Login', __( 'Customize the WordPress login screen.', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
    [ 'feed-builder', 'Feed Builder', __( 'Create feeds for your site content.', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
    [ 'members', 'Members', __( 'Manage site members and access to content.', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
];
?>
<section id="atshift-cfs-related" class="atshift-cfs-related" aria-labelledby="atshift-cfs-related-heading" hidden>
    <h2 id="atshift-cfs-related-heading"><?php esc_html_e( 'Related atshift plugins', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></h2>
    <dl>
        <?php foreach ( $related_plugins as $related_plugin ) : ?>
        <div>
            <dt><a href="<?php echo esc_url( $related_base_url . $related_plugin[0] . '/' ); ?>"><?php echo esc_html( $related_plugin[1] ); ?></a></dt>
            <dd><?php echo esc_html( $related_plugin[2] ); ?></dd>
        </div>
        <?php endforeach; ?>
    </dl>
</section>
