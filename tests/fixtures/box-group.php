<?php
// WP-CLI fixture for a disposable local WordPress installation only.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
wp_set_current_user( 1 );
$action = isset( $args[0] ) ? $args[0] : 'reset';
$key = 'atshift_box_group_fixture';
$fixture = get_option( $key );
if ( 'read' === $action ) {
    echo wp_json_encode( [
        'fixture' => $fixture,
        'values' => CFS()->get( false, $fixture['post'], [ 'format' => 'raw' ] ),
        'input_values' => CFS()->api->get_fields( $fixture['post'], [ 'format' => 'input' ] ),
        'fields' => get_post_meta( $fixture['group'], 'cfs_fields', true ),
    ] ), "\n";
    return;
}
if ( $fixture ) {
    wp_delete_post( $fixture['post'], true );
    wp_delete_post( $fixture['group'], true );
    delete_option( $key );
}
if ( 'cleanup' === $action ) {
    return;
}
$fixture = [
    'group' => wp_insert_post( [ 'post_title' => 'Box Group test fields', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] ),
    'post' => wp_insert_post( [ 'post_title' => 'Box Group test', 'post_type' => 'post', 'post_status' => 'draft', 'post_author' => 1,
        'post_content' => '<!-- wp:paragraph --><p>Unchanged core content.</p><!-- /wp:paragraph -->' ] ),
];
$fields = [];
$add = function( $name, $type, $label, $parent = '', $options = [], $notes = '' ) use ( &$fields ) {
    $fields[] = [ 'key' => $name, 'parent_key' => $parent, 'name' => $name, 'type' => $type,
        'label' => $label, 'notes' => $notes, 'options' => $options ];
};
$add( 'contact_box', 'box', 'Contact details', '', [], 'Related contact fields, kept together.' );
$add( 'contact_name', 'text', 'Contact name', 'contact_box', [ 'required' => 1, 'default_value' => 'New contact' ] );
$add( 'contact_email', 'email', 'Email', 'contact_box' );
$add( 'contact_body', 'wysiwyg', 'Description', 'contact_box', [ 'formatting' => 'none' ] );
$choices = [ 'display_type' => 'select', 'choices' => [ 'show' => 'Show details', 'hide' => 'Hide details' ], 'default_value' => 'show' ];
$add( 'contact_condition', 'conditional', 'Extra details', 'contact_box', $choices );
$add( 'contact_detail', 'text', 'Extra note', 'contact_condition', [ 'conditional_value' => 'show', 'required' => 1 ] );
$add( 'items', 'loop', 'Items', '', [ 'row_display' => 1, 'row_label' => '[item_title]' ] );
$add( 'item_box', 'box', 'Item details', 'items', [], 'This note belongs to this row.' );
$add( 'item_title', 'text', 'Item title', 'item_box', [ 'required' => 1, 'default_value' => 'New item' ] );
$add( 'item_body', 'wysiwyg', 'Item body', 'item_box', [ 'formatting' => 'none' ] );
$add( 'item_condition', 'conditional', 'Item option', 'item_box', $choices );
$add( 'item_detail', 'text', 'Item note', 'item_condition', [ 'conditional_value' => 'show', 'default_value' => 'New note' ] );
$add( 'accordion', 'accordion', 'Additional information' );
$add( 'accordion_box', 'box', 'Framed information', 'accordion' );
$add( 'accordion_text', 'text', 'Required information', 'accordion_box', [ 'required' => 1 ] );
$add( 'outer_condition', 'conditional', 'Optional section', '', $choices );
$add( 'conditional_box', 'box', 'Conditional box', 'outer_condition', [ 'conditional_value' => 'show' ] );
$add( 'conditional_text', 'text', 'Conditional text', 'conditional_box', [ 'required' => 1 ] );
$add( 'blank_box', 'box', '' );
$add( 'blank_text', 'text', 'Inside an untitled box', 'blank_box' );
$add( 'empty_box', 'box', 'Empty box' );
$add( 'control', 'text', 'Independent field' );
CFS()->field_group->save( [ 'post_id' => $fixture['group'], 'fields' => $fields,
    'rules' => [ 'post_ids' => [ 'operator' => [ '==' ], 'values' => [ $fixture['post'] ] ] ],
    'extras' => [ 'order' => 0, 'context' => 'normal', 'hide_editor' => 0 ],
] );
$saved_fields = get_post_meta( $fixture['group'], 'cfs_fields', true );
$fixture['ids'] = [];
$fixture['names'] = [];
foreach ( $saved_fields as $i => $field ) {
    $fixture['ids'][ $fields[ $i ]['key'] ] = $field['id'];
    $fixture['names'][ $fields[ $i ]['key'] ] = $field['name'];
}
update_option( $key, $fixture );
CFS()->field_group->cache = [];
CFS()->api->cache = [];
$n = $fixture['names'];
CFS()->save( [
    'contact_name' => 'Alex', 'contact_email' => 'alex@example.invalid', 'contact_body' => '<p>Contact body</p>',
    $n['contact_condition'] => 'show', 'contact_detail' => 'Contact note',
    'items' => [
        [ 'item_title' => 'A', 'item_body' => '<p>A body</p>', $n['item_condition'] => 'show', 'item_detail' => 'A note' ],
        [ 'item_title' => 'B', 'item_body' => '<p>B body</p>', $n['item_condition'] => 'show', 'item_detail' => 'B note' ],
    ],
    'accordion_text' => 'Accordion value', $n['outer_condition'] => 'show', 'conditional_text' => 'Conditional value',
    'blank_text' => 'No heading needed', 'control' => 'UNCHANGED',
], [ 'ID' => $fixture['post'] ] );
echo wp_json_encode( $fixture ), "\n";
