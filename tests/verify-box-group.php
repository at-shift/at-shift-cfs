<?php
// Run with wp eval-file against a disposable local installation.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    exit( 'A disposable local WP-CLI environment is required.' );
}
$args = [ 'reset' ];
ob_start();
require __DIR__ . '/fixtures/box-group.php';
$fixture = json_decode( ob_get_clean(), true );
$check = function( $condition, $label ) {
    if ( ! $condition ) {
        throw new RuntimeException( $label );
    }
    echo 'PASS: ', $label, "\n";
};
ob_start();
CFS()->fields['box']->options_html( 0, (object) [] );
$check( '' === ob_get_clean(), 'Box settings do not expose a meaningless required option' );
$post_id = $fixture['post'];
global $post;
$post = get_post( $post_id );
$ids = $fixture['ids'];
$names = $fixture['names'];
$values = CFS()->get( false, $post_id, [ 'format' => 'raw' ] );
$check( 'Alex' === $values['contact_name'] && 'A' === $values['items'][0]['item_title'], 'API save/get transparently crosses Box groups and Loop rows' );
$check( 'Accordion value' === $values['accordion_text'] && 'Conditional value' === $values['conditional_text'], 'Boxes inside accordion and conditional groups retain values' );
$check( ! isset( $values[ $names['contact_box'] ] ) && ! isset( $values['items'][0][ $names['item_box'] ] ), 'Box groups create no value wrappers or metadata' );

$method = new ReflectionMethod( CFS()->form, 'validate_submission' );
if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
$data = [
    $ids['contact_name'] => [ 'value' => 'Alex' ],
    $ids['contact_email'] => [ 'value' => 'alex@example.invalid' ],
    $ids['contact_condition'] => [ 'value' => 'hide' ],
    $ids['items'] => [ [ $ids['item_title'] => [ 'value' => 'A' ], $ids['item_condition'] => [ 'value' => 'hide' ] ] ],
    $ids['accordion_text'] => [ 'value' => 'Present' ],
    $ids['outer_condition'] => [ 'value' => 'hide' ],
];
$validate = function( $submission ) use ( $method, $fixture ) {
    return $method->invoke( CFS()->form, $submission, [ $fixture['group'] ], true );
};
$check( [] === $validate( $data ), 'Server validation skips inactive branches inside and outside boxes' );
$invalid = $data;
$invalid[ $ids['contact_name'] ]['value'] = '';
$invalid[ $ids['items'] ][0][ $ids['item_title'] ]['value'] = '';
$invalid[ $ids['accordion_text'] ]['value'] = '';
$errors = $validate( $invalid );
$check( in_array( 'contact_name', $errors, true ) && in_array( 'item_title', $errors, true ) && in_array( 'accordion_text', $errors, true ), 'Required validation reaches boxes at all nesting levels' );
$invalid = $data;
$invalid[ $ids['contact_email'] ]['value'] = 'not-an-email';
$invalid[ $ids['contact_condition'] ]['value'] = 'show';
$invalid[ $ids['outer_condition'] ]['value'] = 'show';
$errors = $validate( $invalid );
$check( in_array( 'contact_email', $errors, true ) && in_array( 'contact_detail', $errors, true ) && in_array( 'conditional_text', $errors, true ), 'Format and active conditional validation reach Box children' );

$revision = wp_insert_post( [ 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $post_id, 'post_title' => 'Box revision test' ] );
$handler = ( new ReflectionClass( 'Atshift_CFS_revision' ) )->newInstanceWithoutConstructor();
$handler->save_post( $revision );
CFS()->api->cache = [];
$check( $values === CFS()->get( false, $revision, [ 'format' => 'raw' ] ), 'Revisions preserve Box child values' );
wp_delete_post( $revision, true );

$original = get_post_meta( $fixture['group'], 'cfs_fields', true );
$moved = $original;
foreach ( $moved as &$definition ) {
    if ( $ids['contact_name'] === $definition['id'] ) {
        $definition['parent_id'] = 0;
    }
}
unset( $definition );
CFS()->field_group->save( [ 'post_id' => $fixture['group'], 'fields' => $moved ] );
CFS()->field_group->cache = [];
CFS()->api->cache = [];
$check( 'Alex' === CFS()->get( 'contact_name', $post_id ), 'Moving an existing field out of a Box preserves stored data' );
CFS()->field_group->save( [ 'post_id' => $fixture['group'], 'fields' => $original ] );
CFS()->field_group->cache = [];
CFS()->api->cache = [];
$check( 'Alex' === CFS()->get( 'contact_name', $post_id ), 'Moving an existing field into a Box preserves stored data' );

$definition = (object) $original[0];
$definition->group_id = $fixture['group'];
$definition->label = '<img src=x onerror=alert(1)>';
$definition->notes = '<script>alert(1)</script>';
ob_start();
CFS()->fields['box']->html( $definition );
$html = ob_get_clean();
$check( false === strpos( $html, '<img src=x' ) && false === strpos( $html, '<script>alert' ) && false !== strpos( $html, '&lt;img' ), 'Box headings and notes are escaped' );

// Layout containers must not add a value nesting level after import/export either.
$export = CFS()->field_group->export( [ 'field_groups' => [ $fixture['group'] ] ] );
$check( 'box' === $export[0]['cfs_fields'][0]['type'] && $ids['contact_box'] === $export[0]['cfs_fields'][1]['parent_id'], 'Export preserves the Box type and child relationship' );

$export[0]['post_name'] = 'box-import-verification';
CFS()->field_group->import( [ 'import_code' => $export ] );
$imported = get_page_by_path( 'box-import-verification', OBJECT, ATSHIFT_CFS_FIELD_GROUP_POST_TYPE );
$imported_fields = get_post_meta( $imported->ID, 'cfs_fields', true );
$check( 'box' === $imported_fields[0]['type'] && $imported_fields[0]['id'] === $imported_fields[1]['parent_id'] && $ids['contact_box'] !== $imported_fields[0]['id'], 'Import remaps Box and child IDs consistently' );
wp_delete_post( $imported->ID, true );

$restrictions = wp_insert_post( [ 'post_title' => 'Box restrictions', 'post_type' => ATSHIFT_CFS_FIELD_GROUP_POST_TYPE, 'post_status' => 'publish' ] );
$definitions = [ [ 'key' => 'box', 'type' => 'box', 'label' => 'Box' ], [ 'key' => 'horizontal', 'type' => 'group', 'label' => 'Horizontal' ] ];
foreach ( [ 'tab', 'loop', 'group', 'box', 'accordion', 'conditional', 'text' ] as $type ) {
    $definitions[] = [ 'key' => 'child_' . $type, 'type' => $type, 'name' => 'child_' . $type, 'label' => 'Child ' . $type, 'parent_key' => 'box' ];
}
$definitions[] = [ 'type' => 'box', 'label' => 'Box in horizontal', 'parent_key' => 'horizontal' ];
CFS()->field_group->save( [ 'post_id' => $restrictions, 'fields' => $definitions ] );
$saved_definitions = get_post_meta( $restrictions, 'cfs_fields', true );
foreach ( array_slice( $saved_definitions, 2, 7 ) as $child ) {
    $expected = in_array( $child['type'], [ 'conditional', 'text' ], true ) ? $saved_definitions[0]['id'] : 0;
    $check( $expected === $child['parent_id'], 'Server nesting rule for Box child type ' . $child['type'] );
}
$check( 0 === end( $saved_definitions )['parent_id'], 'Server rejects Box inside Horizontal Group' );
wp_delete_post( $restrictions, true );

foreach ( [ 'submission_errors' => [ 'contact_email' ], 'submitted_values' => [ $ids['contact_name'] => 'Unsaved corrected name' ] ] as $property => $value ) {
    $reflection = new ReflectionProperty( CFS()->form, $property );
    if ( PHP_VERSION_ID < 80100 ) { $reflection->setAccessible( true ); }
    $reflection->setValue( CFS()->form, $value );
}
add_filter( 'atshift_cfs_get_input_fields', [ CFS()->form, 'restore_submitted_values' ], 20, 2 );
CFS()->field_group->cache = [];
CFS()->api->cache = [];
ob_start();
CFS()->form->render( [ 'post_id' => $post_id, 'field_groups' => [ $fixture['group'] ] ] );
$form_html = ob_get_clean();
$check( false !== strpos( $form_html, 'value="Unsaved corrected name"' ), 'Front-end validation redisplays unsaved Box child values' );
remove_filter( 'atshift_cfs_get_input_fields', [ CFS()->form, 'restore_submitted_values' ], 20 );
echo "Box PHP checks completed.\n";
