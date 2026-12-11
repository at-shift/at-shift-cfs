<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class Atshift_CFS_box extends Atshift_CFS_field
{

    function __construct() {
        $this->name = 'box';
        $this->label = __( 'Box Group', 'atshift-fields-maintenance-for-custom-field-suite' );
    }


    function options_html( $key, $field ) {
        // A Box is layout only; validation belongs to its child fields.
    }


    function html( $field ) {
        global $post;

        $children = atshift_fields_maintenance_for_custom_field_suite()->api->get_input_fields( [
            'group_id' => $field->group_id,
            'parent_id' => $field->id,
        ] );
        $has_values = property_exists( $field, 'values' ) && is_array( $field->values );
        $values = $has_values ? $field->values : [];

        if ( ! $has_values && ! empty( $post->ID ) ) {
            $values = atshift_fields_maintenance_for_custom_field_suite()->api->get_fields( $post->ID, [ 'format' => 'input' ] );
        }

        $input_name_template = isset( $field->input_name_template ) ? (string) $field->input_name_template : 'cfs[input][%d][value]';
    ?>
        <div class="cfs-box" role="group"<?php if ( '' !== (string) $field->label ) : ?> aria-label="<?php echo esc_attr( $field->label ); ?>"<?php endif; ?>>
            <?php if ( '' !== (string) $field->label ) : ?>
            <h3 class="cfs-box-title"><?php echo esc_html( $field->label ); ?></h3>
            <?php endif; ?>
            <?php if ( ! empty( $field->notes ) ) : ?>
            <p class="notes cfs-box-notes"><?php echo esc_html( $field->notes ); ?></p>
            <?php endif; ?>
            <div class="cfs-box-fields">
                <?php foreach ( $children as $child ) : ?>
                    <?php
                    if ( ! isset( atshift_fields_maintenance_for_custom_field_suite()->fields[ $child->type ] ) || Atshift_CFS_field::should_hide_input_field( $child ) ) {
                        continue;
                    }

                    $args = [
                        'id' => $child->id,
                        'group_id' => $child->group_id,
                        'type' => $child->type,
                        'label' => $child->label,
                        'input_name' => sprintf( $input_name_template, $child->id ),
                        'input_class' => $child->type,
                        'input_name_template' => $input_name_template,
                        'options' => $child->options,
                        'value' => isset( $values[ $child->id ] ) ? $values[ $child->id ] : $this->get_option( $child, 'default_value' ),
                        'values' => $values,
                        'notes' => $child->notes,
                    ];
                    ?>
                    <div class="field field-<?php echo esc_attr( $child->name ); ?>" data-type="<?php echo esc_attr( $child->type ); ?>" data-name="<?php echo esc_attr( $child->name ); ?>">
                        <?php if ( ! in_array( $child->type, [ 'box', 'accordion', 'tab' ], true ) && Atshift_CFS_field::should_render_field_label( $child ) ) : ?>
                        <label><?php echo wp_kses_post( Atshift_CFS_field::field_label_html( $child ) ); ?></label>
                        <?php endif; ?>
                        <?php if ( ! in_array( $child->type, [ 'box', 'accordion' ], true ) && ! empty( $child->notes ) ) : ?>
                        <p class="notes"><?php echo esc_html( $child->notes ); ?></p>
                        <?php endif; ?>
                        <div class="cfs_<?php echo esc_attr( $child->type ); ?>">
                            <?php atshift_fields_maintenance_for_custom_field_suite()->create_field( $args ); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php
    }
}
