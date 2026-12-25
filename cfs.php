<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
Plugin Name: atshift Fields (Maintenance for Custom Field Suite)
Description: This plugin is a maintained and extended version of Custom Field Suite that adds more effective and flexible input fields to WordPress edit screens.
Version: 3.1.1
Author: @shift
Author URI: https://cfs.at-shift.net/
Text Domain: atshift-fields-maintenance-for-custom-field-suite
Domain Path: /languages
License: GPLv2
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
*/

if ( class_exists( 'Atshift_Fields_Maintenance_For_Custom_Field_Suite', false ) ) {
    return;
}


if ( ! function_exists( 'atshift_fields_maintenance_for_custom_field_suite_plugin_looks_like_cfs' ) ) {
function atshift_fields_maintenance_for_custom_field_suite_plugin_looks_like_cfs( $plugin ) {
    if ( ! defined( 'WP_PLUGIN_DIR' ) || ! is_string( $plugin ) || 'cfs.php' !== basename( $plugin ) ) {
        return false;
    }

    $path = rtrim( WP_PLUGIN_DIR, '/\\' ) . '/' . $plugin;

    if ( ! is_readable( $path ) ) {
        return false;
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read a small slice to detect active legacy CFS builds before loading this compatibility API.
    $contents = file_get_contents( $path, false, null, 0, 8192 );

    if ( false === $contents ) {
        return false;
    }

    return false !== strpos( $contents, 'function CFS(' ) || false !== strpos( $contents, 'class Custom_Field_Suite' );
}
}


if ( ! function_exists( 'atshift_fields_maintenance_for_custom_field_suite_conflicting_plugin_active' ) ) {
function atshift_fields_maintenance_for_custom_field_suite_conflicting_plugin_active() {
    if ( ! function_exists( 'get_option' ) || ! function_exists( 'plugin_basename' ) ) {
        return false;
    }

    $current_plugin      = plugin_basename( __FILE__ );
    $conflicting_plugins = [
        'custom-field-suite/cfs.php',
        'at-shift-cfs/cfs.php',
    ];

    $active_plugins = (array) get_option( 'active_plugins', [] );

    foreach ( $active_plugins as $active_plugin ) {
        if ( $current_plugin === $active_plugin ) {
            continue;
        }

        if ( in_array( $active_plugin, $conflicting_plugins, true ) || atshift_fields_maintenance_for_custom_field_suite_plugin_looks_like_cfs( $active_plugin ) ) {
            return true;
        }
    }

    if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
        $network_plugins = (array) get_site_option( 'active_sitewide_plugins', [] );

        foreach ( array_keys( $network_plugins ) as $active_plugin ) {
            if ( $current_plugin === $active_plugin ) {
                continue;
            }

            if ( in_array( $active_plugin, $conflicting_plugins, true ) || atshift_fields_maintenance_for_custom_field_suite_plugin_looks_like_cfs( $active_plugin ) ) {
                return true;
            }
        }
    }

    return false;
}
}


if ( ! function_exists( 'atshift_fields_maintenance_for_custom_field_suite_conflict_notice' ) ) {
function atshift_fields_maintenance_for_custom_field_suite_conflict_notice() {
    if ( ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    echo '<div class="notice notice-error"><p>';
    echo esc_html__( 'atshift Fields (Maintenance for Custom Field Suite) was not loaded because another Custom Field Suite plugin is already active. Deactivate the other Custom Field Suite plugin before activating this maintenance build.', 'atshift-fields-maintenance-for-custom-field-suite' );
    echo '</p></div>';
}
}


if ( function_exists( 'CFS' ) || class_exists( 'Custom_Field_Suite', false ) || atshift_fields_maintenance_for_custom_field_suite_conflicting_plugin_active() ) {
    add_action( 'admin_notices', 'atshift_fields_maintenance_for_custom_field_suite_conflict_notice' );
    return;
}


if ( ! class_exists( 'Atshift_Fields_Maintenance_For_Custom_Field_Suite', false ) ) {
class Atshift_Fields_Maintenance_For_Custom_Field_Suite
{

    public $api;
    public $form;
    public $fields;
    public $field_group;
    public $init;
    public $group_ids = [];
    public $validators = [];
    private static $instance;


    function __construct() {

        self::$instance = $this;

        // setup variables
        define( 'ATSHIFT_CFS_VERSION', '3.1.1' );
        define( 'ATSHIFT_CFS_DIR', dirname( __FILE__ ) );
        define( 'ATSHIFT_CFS_URL', plugins_url( '', __FILE__ ) );
        define( 'ATSHIFT_CFS_FIELD_GROUP_POST_TYPE', 'atshift_cfs' );
        define( 'ATSHIFT_CFS_LEGACY_FIELD_GROUP_POST_TYPE', 'cfs' );
        define( 'ATSHIFT_CFS_VERSION_OPTION', 'atshift_cfs_version' );
        define( 'ATSHIFT_CFS_LEGACY_VERSION_OPTION', 'cfs_version' );
        define( 'ATSHIFT_CFS_NEXT_FIELD_ID_OPTION', 'atshift_cfs_next_field_id' );
        define( 'ATSHIFT_CFS_LEGACY_NEXT_FIELD_ID_OPTION', 'cfs_next_field_id' );
        define( 'ATSHIFT_CFS_BLOCK_CATEGORY', 'atshift-cfs' );
        define( 'ATSHIFT_CFS_BLOCK_NAMESPACE', 'atshift-cfs' );

        if ( ! defined( 'CFS_VERSION' ) ) {
            define( 'CFS_VERSION', ATSHIFT_CFS_VERSION );
        }
        if ( ! defined( 'CFS_DIR' ) ) {
            define( 'CFS_DIR', ATSHIFT_CFS_DIR );
        }
        if ( ! defined( 'CFS_URL' ) ) {
            define( 'CFS_URL', ATSHIFT_CFS_URL );
        }

        add_action( 'init', [ $this, 'load_textdomain' ], 0 );
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'plugin_action_links' ] );
        add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 4 );

        // get the gears turning
        include( ATSHIFT_CFS_DIR . '/includes/init.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-store.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-values.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-native.php' );
        include( ATSHIFT_CFS_DIR . '/includes/editor-write-guard.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-service.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-settings.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-inputs.php' );
        include( ATSHIFT_CFS_DIR . '/includes/ai-publication.php' );
        include( ATSHIFT_CFS_DIR . '/includes/abilities.php' );
    }


    /**
     * Load bundled translations as a fallback until WordPress.org language packs are available.
     */
    function load_textdomain() {
        load_plugin_textdomain(
            'atshift-fields-maintenance-for-custom-field-suite',
            false,
            dirname( plugin_basename( __FILE__ ) ) . '/languages'
        );
    }


    /**
     * Add a settings shortcut to the Plugins screen.
     */
    function plugin_action_links( $links ) {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'edit.php?post_type=' . ATSHIFT_CFS_FIELD_GROUP_POST_TYPE ) ),
            esc_html__( 'Settings', 'atshift-fields-maintenance-for-custom-field-suite' )
        );

        array_unshift( $links, $settings_link );

        return $links;
    }


    /**
     * Add documentation shortcuts to the Plugins screen.
     */
    function plugin_row_meta( $links, $file, $plugin_data, $status ) {
        unset( $status );

        if ( plugin_basename( __FILE__ ) !== $file ) {
            return $links;
        }

        $links = [
            sprintf(
                /* translators: %s: Plugin version. */
                esc_html__( 'Version %s', 'atshift-fields-maintenance-for-custom-field-suite' ),
                esc_html( isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : ATSHIFT_CFS_VERSION )
            ),
            sprintf(
                /* translators: %s: Plugin author. */
                __( 'By %s', 'atshift-fields-maintenance-for-custom-field-suite' ),
                '<a href="' . esc_url( 'https://cfs.at-shift.net/' ) . '" target="_blank" rel="noopener noreferrer">@shift</a>'
            ),
            sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url( 'https://wordpress.org/plugins/atshift-fields-maintenance-for-custom-field-suite/' ),
                esc_html__( 'View details', 'atshift-fields-maintenance-for-custom-field-suite' )
            ),
        ];

        $links[] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( 'https://translate.wordpress.org/projects/wp-plugins/atshift-fields-maintenance-for-custom-field-suite/' ),
            esc_html__( 'Translate', 'atshift-fields-maintenance-for-custom-field-suite' )
        );

        return $links;
    }


    /**
     * Singleton
     */
    public static function instance() {
        if ( ! isset( self::$instance ) ) {
            self::$instance = new self;
        }
        return self::$instance;
    }


    /**
     * Public API methods
     */
    function get( $field_name = false, $post_id = false, $options = [] ) {
        return atshift_fields_maintenance_for_custom_field_suite()->api->get( $field_name, $post_id, $options );
    }


    function get_field_info( $field_name = false, $post_id = false ) {
        return atshift_fields_maintenance_for_custom_field_suite()->api->get_field_info( $field_name, $post_id );
    }


    function get_reverse_related( $post_id, $options = [] ) {
        return atshift_fields_maintenance_for_custom_field_suite()->api->get_reverse_related( $post_id, $options );
    }


    function save( $field_data = [], $post_data = [], $options = [] ) {
        return atshift_fields_maintenance_for_custom_field_suite()->api->save_fields( $field_data, $post_data, $options );
    }


    function find_fields( $params = [] ) {
        return atshift_fields_maintenance_for_custom_field_suite()->api->find_input_fields( $params );
    }


    function form( $params = [] ) {
        return atshift_cfs_capture_output( function() use ( $params ) {
            atshift_fields_maintenance_for_custom_field_suite()->form->render( $params );
        } );
    }


    /**
     * Render a field's admin settings HTML
     */
    function field_html( $field ) {
        include( ATSHIFT_CFS_DIR . '/templates/field_html.php' );
    }


    /**
     * Trigger the field type "html" method
     */
    function create_field( $field ) {
        $defaults = [
            'type'          => 'text',
            'input_name'    => '',
            'input_class'   => '',
            'options'       => [],
            'value'         => '',
        ];

        $field = (object) array_merge( $defaults, (array) $field );
        atshift_fields_maintenance_for_custom_field_suite()->fields[ $field->type ]->html( $field );
    }
}
}


if ( ! class_exists( 'Custom_Field_Suite', false ) ) {
    class_alias( 'Atshift_Fields_Maintenance_For_Custom_Field_Suite', 'Custom_Field_Suite' );
}


function atshift_fields_maintenance_for_custom_field_suite() {
    return Atshift_Fields_Maintenance_For_Custom_Field_Suite::instance();
}


function atshift_cfs_capture_output( $callback ) {
    ob_start();

    try {
        $callback();
        return ob_get_clean();
    } catch ( Throwable $e ) {
        ob_end_clean();
        throw $e;
    }
}


function atshift_cfs_apply_filters_compat( $legacy_hook, $current_hook, $value ) {
    $args = func_get_args();
    $args = array_slice( $args, 3 );

    $legacy_args = array_merge( [ $value ], $args );
    $value = apply_filters_ref_array( $legacy_hook, $legacy_args );

    $current_args = array_merge( [ $value ], $args );
    return apply_filters_ref_array( $current_hook, $current_args );
}


function atshift_cfs_do_action_compat( $legacy_hook, $current_hook ) {
    $args = func_get_args();
    $args = array_slice( $args, 2 );

    do_action_ref_array( $legacy_hook, $args );
    do_action_ref_array( $current_hook, $args );
}


if ( ! function_exists( 'CFS' ) ) {
    function CFS() {
        return atshift_fields_maintenance_for_custom_field_suite();
    }
}


$cfs = atshift_fields_maintenance_for_custom_field_suite();
