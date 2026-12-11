<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class Atshift_CFS_loop extends Atshift_CFS_field
{
    public $values;

    function __construct() {
        $this->name = 'loop';
        $this->label = __( 'Loop', 'atshift-fields-maintenance-for-custom-field-suite' );
        $this->values = [];
    }


    /*
    ================================================================
        html
    ================================================================
    */
    function html( $field ) {
        global $post;

        if ( atshift_fields_maintenance_for_custom_field_suite()->form->has_submission_errors() ) {
            $this->values = atshift_fields_maintenance_for_custom_field_suite()->form->get_submitted_values();
        }
        else {
            $this->values = atshift_fields_maintenance_for_custom_field_suite()->api->get_fields( $post->ID, [ 'format' => 'input' ] );
        }
        $this->recursive_clone( $field->group_id, $field->id );
        $this->recursive_html( $field->group_id, $field->id );
    }


    /*
    ================================================================
        options_html
    ================================================================
    */
    function options_html( $key, $field ) {
    ?>
        <tr class="field_option field_option_<?php echo esc_attr( $this->name ); ?>">
            <td class="label">
                <label><?php esc_html_e( 'Row Display', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></label>
            </td>
            <td>
                <?php
                    atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                        'type' => 'true_false',
                        'input_name' => "cfs[fields][$key][options][row_display]",
                        'input_class' => 'true_false',
                        'value' => $this->get_option( $field, 'row_display' ),
                        'options' => [ 'message' => __( 'Show the values by default', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
                    ] );
                ?>
            </td>
        </tr>
        <tr class="field_option field_option_<?php echo esc_attr( $this->name ); ?>">
            <td class="label">
                <label><?php esc_html_e( 'Row Label', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></label>
                <div class="cfs_tooltip">?
                    <div class="tooltip_inner"><?php esc_html_e( 'Leave blank to use the first child field value as the row heading. Enter a child field name wrapped in braces, such as {field_name}, to use that field value instead.', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></div>
                </div>
            </td>
            <td>
                <?php
                    atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                        'type' => 'text',
                        'input_name' => "cfs[fields][$key][options][row_label]",
                        'value' => $this->get_row_label_option( $field ),
                    ] );
                ?>
            </td>
        </tr>
        <tr class="field_option field_option_<?php echo esc_attr( $this->name ); ?>">
            <td class="label">
                <label><?php esc_html_e( 'Button Label', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></label>
            </td>
            <td>
                <?php
                    atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                        'type' => 'text',
                        'input_name' => "cfs[fields][$key][options][button_label]",
                        'value' => $this->get_option( $field, 'button_label', __( 'Add Row', 'atshift-fields-maintenance-for-custom-field-suite' ) ),
                    ] );
                ?>
            </td>
        </tr>

        <tr class="field_option field_option_<?php echo esc_attr( $this->name ); ?>">
            <td class="label">
                <label><?php esc_html_e( 'Limits', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></label>
                <div class="cfs_tooltip">?
                    <div class="tooltip_inner"><?php esc_html_e( 'Minimum sets the fewest rows that can be added. Maximum sets the most rows that can be added.', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></div>
                </div>
            </td>
            <td>
                <input type="text" name="cfs[fields][<?php echo esc_attr( $this->normalize_admin_key( $key ) ); ?>][options][limit_min]" value="<?php echo esc_attr( $this->get_option( $field, 'limit_min' ) ); ?>" placeholder="<?php esc_attr_e( 'Minimum', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>" style="width:80px" />
                <input type="text" name="cfs[fields][<?php echo esc_attr( $this->normalize_admin_key( $key ) ); ?>][options][limit_max]" value="<?php echo esc_attr( $this->get_option( $field, 'limit_max' ) ); ?>" placeholder="<?php esc_attr_e( 'Maximum', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>" style="width:80px" />
            </td>
        </tr>

    <?php
    }


    /*
    ================================================================
        recursive_clone
    ================================================================
    */
    function recursive_clone( $group_id, $field_id ) {
        $loop_field_ids = [];

        // Get loop field
        $loop_field = atshift_fields_maintenance_for_custom_field_suite()->api->get_input_fields( [
            'field_id' => $field_id
        ] );

        // Get sub-fields
        $results = atshift_fields_maintenance_for_custom_field_suite()->api->get_input_fields( [
            'group_id' => $group_id,
            'parent_id' => $field_id
        ] );

        $label_fields = $this->get_label_fields( $group_id, $results );
        $row_label = $this->dynamic_label( $this->get_row_label_option( $loop_field[ $field_id ] ), $label_fields );

        $buffer = atshift_cfs_capture_output( function() use ( $row_label, $results, &$loop_field_ids ) {
    ?>
        <div class="loop_wrapper">
            <div class="cfs_loop_head open">
                <span class="label"><?php echo esc_attr( $row_label ); ?></span>
                <?php $this->render_row_controls(); ?>
            </div>
            <div class="cfs_loop_body open">
            <?php
                $this->render_loop_fields( $results, function( $field ) use ( &$loop_field_ids ) {
                    $this->render_clone_field( $field, $loop_field_ids );
                } );
                $this->render_row_actions();
            ?>
            </div>
        </div>
    <?php
        } );

        wp_add_inline_script( 'atshift-cfs-validation', 'CFS.loop_buffer[' . absint( $field_id ) . '] = ' . wp_json_encode( $buffer ) . ';' );

        foreach ( $loop_field_ids as $loop_field_id ) {
            $this->recursive_clone( $group_id, $loop_field_id );
        }
    }


    /*
    ================================================================
        recursive_html
    ================================================================
    */
    function recursive_html( $group_id, $field_id, $parent_tag = '', $parent_weight = 0 ) {

        // Get loop field
        $loop_field = atshift_fields_maintenance_for_custom_field_suite()->api->get_input_fields( [
            'field_id' => $field_id
        ] );

        // Get sub-fields
        $results = atshift_fields_maintenance_for_custom_field_suite()->api->get_input_fields( [
            'group_id' => $group_id,
            'parent_id' => $field_id
        ] );

        $parent_tag = empty( $parent_tag ) ? "[$field_id]" : $parent_tag;
        $values = $this->get_values_by_tag( $parent_tag );

        // Row options
        $row_display = $this->get_option( $loop_field[ $field_id ], 'row_display', 0 );
        $row_label = $this->get_row_label_option( $loop_field[ $field_id ] );
        $button_label = $this->get_option( $loop_field[ $field_id ], 'button_label', __( 'Add Row', 'atshift-fields-maintenance-for-custom-field-suite' ) );
        $css_class = ( 0 < (int) $row_display ) ? ' open' : '';
        $label_fields = $this->get_label_fields( $group_id, $results );

        // Do the dirty work
        $row_offset = -1;

        if ( $values ) :
            foreach ( $values as $i => $value ) :
                $row_offset = max( $i, $row_offset );
    ?>
        <div class="loop_wrapper">
            <div class="cfs_loop_head<?php echo esc_attr( $css_class ); ?>">
                <span class="label"><?php echo esc_attr( $this->dynamic_label( $row_label, $label_fields, $values[ $i ] ) ); ?>&nbsp;</span>
                <?php $this->render_row_controls(); ?>
            </div>
            <div class="cfs_loop_body<?php echo esc_attr( $css_class ); ?>">
            <?php
                $this->render_loop_fields( $results, function( $field ) use ( $group_id, $parent_tag, $i, $values ) {
                    $this->render_value_field( $field, $group_id, $parent_tag, $i, $values );
                } );
                $this->render_row_actions();
            ?>
            </div>
        </div>

        <?php endforeach; endif; ?>

        <div class="table_footer">
            <input type="button" class="button-primary cfs_add_field" value="<?php echo esc_attr( $button_label ); ?>" data-loop-tag="<?php echo esc_attr( $parent_tag ); ?>" data-rows="<?php echo absint( $row_offset + 1 ); ?>" />
        </div>
    <?php
	    }


    private function render_loop_fields( $fields, $render_field ) {
        $fields = array_values( $fields );
        $tabs = [];
        $first_tab_index = false;

        foreach ( $fields as $index => $field ) {
            if ( 'tab' == $field->type ) {
                $tabs[] = $field;
                if ( false === $first_tab_index ) {
                    $first_tab_index = $index;
                }
            }
        }

        if ( 2 > count( $tabs ) ) {
            foreach ( $fields as $field ) {
                if ( 'tab' != $field->type && ! Atshift_CFS_field::should_hide_input_field( $field ) ) {
                    $render_field( $field );
                }
            }
            return;
        }

        foreach ( $fields as $index => $field ) {
            if ( $index >= $first_tab_index ) {
                break;
            }

            if ( 'tab' != $field->type && ! Atshift_CFS_field::should_hide_input_field( $field ) ) {
                $render_field( $field );
            }
        }

        echo '<div class="cfs-tabbed-fields">';
        echo '<div class="cfs-tabs">';
        foreach ( $tabs as $tab ) {
            $tab_key = 'field-' . $tab->id;
            echo '<div class="cfs-tab" rel="' . esc_attr( $tab_key ) . '" data-tab-key="' . esc_attr( $tab_key ) . '">' . esc_html( $tab->label ) . '</div>';
        }
        echo '</div>';

        $content_open = false;
        foreach ( $fields as $index => $field ) {
            if ( $index < $first_tab_index ) {
                continue;
            }

            if ( 'tab' == $field->type ) {
                if ( $content_open ) {
                    echo '</div>';
                }

                $tab_key = 'field-' . $field->id;
                echo '<div class="cfs-tab-content cfs-tab-content-' . esc_attr( $tab_key ) . '" data-tab-key="' . esc_attr( $tab_key ) . '">';

                if ( ! empty( $field->notes ) ) {
                    echo '<div class="cfs-tab-notes">' . esc_html( $field->notes ) . '</div>';
                }

                $content_open = true;
            }
            else {
                if ( ! Atshift_CFS_field::should_hide_input_field( $field ) ) {
                    $render_field( $field );
                }
            }
        }

        if ( $content_open ) {
            echo '</div>';
        }

        echo '</div>';
    }


    private function render_row_controls() {
    ?>
        <span class="cfs_loop_actions">
            <button type="button" class="cfs_loop_move_up" title="<?php esc_attr_e( 'Move row up', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>" aria-label="<?php esc_attr_e( 'Move row up', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
            <button type="button" class="cfs_loop_move_down" title="<?php esc_attr_e( 'Move row down', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>" aria-label="<?php esc_attr_e( 'Move row down', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
            <a class="cfs_toggle_field" href="javascript:;" title="<?php esc_attr_e( 'Toggle row visibility', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>" aria-label="<?php esc_attr_e( 'Toggle row visibility', 'atshift-fields-maintenance-for-custom-field-suite' ); ?>"></a>
        </span>
    <?php
    }


    private function render_row_actions() {
    ?>
        <div class="cfs_loop_row_actions">
            <button type="button" class="button cfs_loop_close_row"><?php esc_html_e( 'Close', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></button>
            <button type="button" class="button button-primary cfs_loop_insert_row"><?php esc_html_e( 'Add an item below', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></button>
            <button type="button" class="button-link button-link-delete cfs_loop_delete_row"><?php esc_html_e( 'delete', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></button>
        </div>
    <?php
    }


    private function render_clone_field( $field, &$loop_field_ids ) {
    ?>
        <div class="field field-<?php echo esc_attr( $field->name ); ?>" data-type="<?php echo esc_attr( $field->type ); ?>" data-name="<?php echo esc_attr( $field->name ); ?>">
        <?php if ( ! in_array( $field->type, [ 'box', 'accordion' ], true ) && Atshift_CFS_field::should_render_field_label( $field ) ) : ?>
            <label><?php echo wp_kses_post( Atshift_CFS_field::field_label_html( $field ) ); ?></label>
        <?php endif; ?>

        <?php if ( ! in_array( $field->type, [ 'box', 'accordion' ], true ) && ! empty( $field->notes ) ) : ?>
            <p class="notes"><?php echo esc_html( $field->notes ); ?></p>
        <?php endif; ?>

            <div class="cfs_<?php echo esc_attr( $field->type ); ?>">
        <?php
        if ( 'loop' == $field->type ) :
            $loop_field_ids[] = $field->id;
        ?>
            <div class="table_footer">
                <input type="button" class="button-primary cfs_add_field" value="<?php echo esc_attr( $this->get_option( $field, 'button_label', __( 'Add Row', 'atshift-fields-maintenance-for-custom-field-suite' ) ) ); ?>" data-loop-tag="[clone][<?php echo absint( $field->id ); ?>]" data-rows="0" />
            </div>
        <?php elseif ( in_array( $field->type, [ 'group', 'box', 'accordion', 'conditional' ], true ) ) : ?>
        <?php
            atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                'id' => $field->id,
                'group_id' => $field->group_id,
                'type' => $field->type,
                'label' => $field->label,
                'input_class' => $field->type,
                'options' => $field->options,
                'input_name_template' => 'cfs[input][clone][%d][value][]',
                'notes' => $field->notes,
                'values' => [],
            ] );
        ?>
        <?php else : ?>
        <?php
            atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                'type' => $field->type,
                'input_name' => "cfs[input][clone][$field->id][value][]",
                'input_class' => $field->type,
                'options' => $field->options,
                'value' => $this->get_option( $field, 'default_value' ),
            ] );
        ?>
        <?php endif; ?>
            </div>
        </div>
    <?php
    }


    private function render_value_field( $field, $group_id, $parent_tag, $row_index, $values ) {
    ?>
        <div class="field field-<?php echo esc_attr( $field->name ); ?>" data-type="<?php echo esc_attr( $field->type ); ?>" data-name="<?php echo esc_attr( $field->name ); ?>">
        <?php if ( ! in_array( $field->type, [ 'box', 'accordion' ], true ) && Atshift_CFS_field::should_render_field_label( $field ) ) : ?>
            <label><?php echo wp_kses_post( Atshift_CFS_field::field_label_html( $field ) ); ?></label>
        <?php endif; ?>

        <?php if ( ! in_array( $field->type, [ 'box', 'accordion' ], true ) && ! empty( $field->notes ) ) : ?>
            <p class="notes"><?php echo esc_html( $field->notes ); ?></p>
        <?php endif; ?>

            <div class="cfs_<?php echo esc_attr( $field->type ); ?>">
        <?php if ( 'loop' == $field->type ) : ?>
            <?php $this->recursive_html( $group_id, $field->id, "{$parent_tag}[$row_index][$field->id]", $row_index ); ?>
        <?php elseif ( in_array( $field->type, [ 'group', 'box', 'accordion', 'conditional' ], true ) ) : ?>
        <?php
            atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                'id' => $field->id,
                'group_id' => $field->group_id,
                'type' => $field->type,
                'label' => $field->label,
                'input_class' => $field->type,
                'options' => $field->options,
                'values' => isset( $values[ $row_index ] ) && is_array( $values[ $row_index ] ) ? $values[ $row_index ] : [],
                'input_name_template' => "cfs[input]{$parent_tag}[$row_index][%d][value][]",
                'notes' => $field->notes,
            ] );
        ?>
        <?php else : ?>
        <?php
            $args = [
                'type' => $field->type,
                'input_name' => "cfs[input]{$parent_tag}[$row_index][$field->id][value][]",
                'input_class' => $field->type,
                'options' => $field->options,
            ];

            if ( isset( $values[ $row_index ][ $field->id ] ) ) {
                $args['value'] = $values[ $row_index ][ $field->id ];
            }
            elseif ( isset( $field->options['default_value'] ) ) {
                $args['value'] = $field->options['default_value'];
            }

            atshift_fields_maintenance_for_custom_field_suite()->create_field( $args );
        ?>
        <?php endif; ?>
            </div>
        </div>
    <?php
    }
	    private function get_values_by_tag( $parent_tag ) {
        preg_match_all( '/\[([0-9]+)\]/', $parent_tag, $matches );

        $values = $this->values;
        foreach ( $matches[1] as $key ) {
            if ( ! isset( $values[ $key ] ) ) {
                return false;
            }
            $values = $values[ $key ];
        }

        return $values;
    }


    private function get_label_fields( $group_id, $fields ) {
        $label_fields = [];

        foreach ( $fields as $field ) {
            $label_fields[] = $field;

            if ( ! in_array( $field->type, [ 'group', 'box', 'accordion' ], true ) ) {
                continue;
            }

            $children = atshift_fields_maintenance_for_custom_field_suite()->api->get_input_fields( [
                'group_id' => $group_id,
                'parent_id' => $field->id,
            ] );

            foreach ( $children as $child ) {
                $label_fields[] = $child;
            }
        }

        return $label_fields;
    }


    private function get_row_label_option( $field ) {
        $row_label = trim( (string) $this->get_option( $field, 'row_label' ) );
        $legacy_defaults = array_unique( [
            'Loop Row',
            __( 'Loop Row', 'atshift-fields-maintenance-for-custom-field-suite' ),
        ] );

        return in_array( $row_label, $legacy_defaults, true ) ? '' : $row_label;
    }


    /*---------------------------------------------------------------------------------------------
        input_head
    ---------------------------------------------------------------------------------------------*/

    function input_head( $field = null ) {
        wp_enqueue_style( 'dashicons' );
        wp_register_script( 'atshift-cfs-loop', false, [ 'atshift-cfs-validation', 'jquery-touch-punch' ], ATSHIFT_CFS_VERSION, true );
        wp_enqueue_script( 'atshift-cfs-loop' );
    ?>
        <?php wp_add_inline_script( 'atshift-cfs-loop', atshift_cfs_capture_output( function() { ?>
        (function($) {
            $(function() {
                var add_loop_row_message = <?php echo wp_json_encode( __( 'Add this row?', 'atshift-fields-maintenance-for-custom-field-suite' ) ); ?>;
                var remove_loop_row_message = <?php echo wp_json_encode( __( 'Remove this row?', 'atshift-fields-maintenance-for-custom-field-suite' ) ); ?>;

                function updateLoopButtons($loop) {
                    var $rows = $loop.children('.loop_wrapper');
                    $rows.each(function(index) {
                        var $controls = $(this).children('.cfs_loop_head').children('.cfs_loop_actions');
                        $controls.find('.cfs_loop_move_up').attr('aria-disabled', 0 === index ? 'true' : 'false');
                        $controls.find('.cfs_loop_move_down').attr('aria-disabled', index === $rows.length - 1 ? 'true' : 'false');
                    });
                }

                function syncLoopRows($loop) {
                    var $rows = $loop.children('.loop_wrapper');
                    var depth = $loop.parents('.cfs_loop').length;
                    var array_element = 3 + (depth * 2);
                    var tag_element = 2 + (depth * 2);

                    // Include empty rows and keep nested add/insert paths in sync.
                    $rows.each(function(index) {
                        $(this).find('[name^="cfs[input]"]').each(function() {
                            var name_attr = $(this).attr('name').split('[');
                            name_attr[array_element] = index + ']';
                            $(this).attr('name', name_attr.join('['));
                        });
                        $(this).find('.cfs_add_field[data-loop-tag]').each(function() {
                            var loop_tag = $(this).attr('data-loop-tag').split('[');
                            loop_tag[tag_element] = index + ']';
                            $(this).attr('data-loop-tag', loop_tag.join('['));
                        });
                    });
                    $loop.children('.table_footer').find('.cfs_add_field').attr('data-rows', $rows.length);
                    updateLoopButtons($loop);
                }

                function initializeLoops() {
                    $('.cfs_loop').each(function() {
                        var $loop = $(this);
                        if (!$loop.data('ui-sortable')) {
                            $loop.sortable({
                                axis: 'y',
                                containment: 'parent',
                                items: '> .loop_wrapper',
                                handle: '.cfs_loop_head',
                                cancel: '.cfs_loop_actions, .cfs_loop_actions *, .cfs_loop_row_actions, .cfs_loop_row_actions *',
                                update: function() {
                                    syncLoopRows($(this));
                                }
                            });
                        }
                        updateLoopButtons($loop);
                    });
                }

                $(document).on('click', '.cfs_loop_move_up, .cfs_loop_move_down', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var $button = $(this);
                    var $row = $button.closest('.loop_wrapper');
                    var $loop = $row.parent('.cfs_loop');
                    var moving_up = $button.hasClass('cfs_loop_move_up');
                    var $neighbor = moving_up ? $row.prev('.loop_wrapper') : $row.next('.loop_wrapper');
                    if (!$neighbor.length) {
                        return;
                    }

                    // Use the same editor lifecycle as dragging to preserve TinyMCE content.
                    $loop.trigger('sortstart', [ { item: $row } ]);
                    if (moving_up) {
                        $row.insertBefore($neighbor);
                    }
                    else {
                        $row.insertAfter($neighbor);
                    }
                    syncLoopRows($loop);
                    $loop.trigger('sortstop', [ { item: $row } ]);
                    $row.trigger('cfs/layout/changed');
                    $loop.trigger('change');
                    $button.trigger('focus');
                });

                $(document).on('cfs/ready', '.cfs_add_field', initializeLoops);

                function triggerLoopLayoutChange($head) {
                    var $body = $head.siblings('.cfs_loop_body');

                    if ($body.hasClass('open')) {
                        $body.trigger('cfs/layout/changed');
                    }
                }

                $(document).on('click', '.cfs_loop .cfs_add_field', function(event) {
                    event.preventDefault();
                    if (!confirm(add_loop_row_message)) {
                        event.stopImmediatePropagation();
                        return false;
                    }

                    var num_rows = $(this).attr('data-rows');
                    var loop_tag = $(this).attr('data-loop-tag');
                    var loop_id = loop_tag.match(/.*\[(.*?)\]/)[1];
                    var html = CFS.loop_buffer[loop_id].replace(/\[clone\]/g, loop_tag + '[' + num_rows + ']');
                    $(this).attr('data-rows', parseInt(num_rows)+1);
                    $(html).insertBefore( $(this).closest('.table_footer') ).addClass('loop_wrapper_new');
                    $(this).trigger('cfs/ready');
                });

                $(document).on('click', '.cfs_loop .cfs_loop_insert_row', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var $loop = $(this).closest('.cfs_loop');
                    var $add_field = $loop.children('.table_footer').find('.cfs_add_field').first();
                    if (!$add_field.length) {
                        return;
                    }
                    if (!confirm(add_loop_row_message)) {
                        event.stopImmediatePropagation();
                        return false;
                    }

                    var num_rows = $add_field.attr('data-rows');
                    var loop_tag = $add_field.attr('data-loop-tag');
                    var loop_id = loop_tag.match(/.*\[(.*?)\]/)[1];
                    var html = CFS.loop_buffer[loop_id].replace(/\[clone\]/g, loop_tag + '[' + num_rows + ']');
                    $add_field.attr('data-rows', parseInt(num_rows, 10)+1);
                    $(html).insertAfter( $(this).closest('.loop_wrapper') ).addClass('loop_wrapper_new');
                    $add_field.trigger('cfs/ready');
                });

                $(document).on('click', '.cfs_loop .cfs_loop_delete_row', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    if (confirm(remove_loop_row_message)) {
                        var $loop = $(this).closest('.cfs_loop');
                        $(this).closest('.loop_wrapper').remove();
                        updateLoopButtons($loop);
                    }
                });

                $(document).on('click', '.cfs_loop .cfs_loop_close_row', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var $wrapper = $(this).closest('.loop_wrapper');
                    $wrapper.children('.cfs_loop_head').removeClass('open');
                    $wrapper.children('.cfs_loop_body').removeClass('open');
                });

                $(document).on('click', '.cfs_toggle_field', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var $head = $(this).closest('.cfs_loop_head');
                    $head.toggleClass('open');
                    $head.siblings('.cfs_loop_body').toggleClass('open');
                    triggerLoopLayoutChange($head);
                });

                $(document).on('click', '.cfs_loop_head', function(event) {
                    if ($(event.target).closest('.cfs_loop_actions').length) {
                        return;
                    }
                    $(this).toggleClass('open');
                    $(this).siblings('.cfs_loop_body').toggleClass('open');
                    triggerLoopLayoutChange($(this));
                });

                // Hide or show all rows
                // The HTML is located in includes/form.php
                $(document).on('click', '.cfs_loop_toggle', function() {
                    $(this).closest('.field').find('.cfs_loop_head').toggleClass('open');
                    $(this).closest('.field').find('.cfs_loop_body').toggleClass('open');
                    $(this).closest('.field').find('.cfs_loop_body.open').trigger('cfs/layout/changed');
                });

                initializeLoops();
            });
        })(jQuery);
        <?php } ) ); ?>
    <?php
    }


    /*
    ================================================================
        dynamic_label
    ================================================================
    */
    function dynamic_label( $row_label, $fields = [], $values = [] ) {
        $row_label = trim( (string) $row_label );

        if ( '' == $row_label ) {
            return $this->default_dynamic_label( $fields, $values );
        }

        // Exit stage left
        if ( '{' != substr( $row_label, 0, 1 ) || '}' != substr( $row_label, -1 ) ) {
            return $row_label;
        }

        $field = false;
        $fallback = false;
        $field_name = substr( $row_label, 1, -1 );

        // Check for fallback value
        if ( false !== strpos( $field_name, ':' ) ) {
            list( $field_name, $fallback ) = explode( ':', $field_name );
        }

        // Get all field names and IDs
        foreach ( $fields as $f ) {
            if ( $field_name == $f->name ) {
                $field = $f;
                break;
            }
        }

        if ( ! empty( $field ) && isset( $values[ $field->id ] ) ) {
            $row_label = $this->format_dynamic_label_value( $field, $values[ $field->id ] );
        }
        elseif ( false !== $fallback ) {
             $row_label = $fallback;
        }

        return $row_label;
    }


    private function default_dynamic_label( $fields, $values ) {
        foreach ( $fields as $field ) {
            if ( $this->should_skip_default_label_field( $field ) || ! isset( $values[ $field->id ] ) ) {
                continue;
            }

            $label = $this->format_dynamic_label_value( $field, $values[ $field->id ] );

            if ( '' != trim( (string) $label ) ) {
                return $label;
            }
        }

        return '';
    }


    private function should_skip_default_label_field( $field ) {
        return in_array( $field->type, [ 'tab', 'group', 'box', 'accordion', 'conditional', 'loop', 'external_metabox' ], true );
    }


    private function format_dynamic_label_value( $field, $value ) {
        $value = is_array( $value ) ? reset( $value ) : $value;

        if ( 'select' == $field->type ) {
            return isset( $field->options['choices'][ $value ] ) ? $field->options['choices'][ $value ] : '';
        }

        if ( is_scalar( $value ) ) {
            return (string) $value;
        }

        return '';
    }


    /*
    ================================================================
        prepare_value
    ================================================================
    */
    function prepare_value( $value, $field = null ) {
        return $value;
    }
}
