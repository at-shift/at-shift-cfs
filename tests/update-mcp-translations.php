<?php
// Run through WP-CLI after regenerating the POT. No translation service is used.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }
require_once ABSPATH . WPINC . '/pomo/po.php';
$root = dirname( __DIR__ );
$matrix = json_decode( file_get_contents( __DIR__ . '/mcp-translations.json' ), true );
$guides = json_decode( file_get_contents( __DIR__ . '/guide-translations.json' ), true );
$matrix['source'] = array_merge( $matrix['source'], $guides['source'] );
foreach ( $matrix['translations'] as $locale => $translations ) {
    if ( ! isset( $guides['translations'][ $locale ] ) ) { throw new RuntimeException( 'Missing guide translations: ' . $locale ); }
    $matrix['translations'][ $locale ] = array_merge( $translations, $guides['translations'][ $locale ] );
}
$matrix['translations']['en_GB'] = $matrix['source'];
foreach ( $matrix['translations'] as $locale => $translations ) {
    if ( count( $translations ) !== count( $matrix['source'] ) || count( array_filter( $translations, 'is_string' ) ) !== count( $translations ) ) { throw new RuntimeException( 'Invalid translation matrix: ' . $locale ); }
    $file = $root . '/languages/atshift-fields-maintenance-for-custom-field-suite-' . $locale . '.po';
    $po = new PO();
    if ( ! $po->import_from_file( $file ) ) { throw new RuntimeException( 'Catalog unavailable: ' . $locale ); }
    foreach ( $matrix['source'] as $index => $source ) {
        $entry = $po->entries[ $source ] ?? new Translation_Entry( [ 'singular' => $source ] );
        $entry->translations = [ $translations[ $index ] ];
        $entry->flags = array_values( array_diff( $entry->flags, [ 'fuzzy' ] ) );
        $po->entries[ $source ] = $entry;
    }
    if ( ! $po->export_to_file( $file ) ) { throw new RuntimeException( 'Cannot write catalog: ' . $locale ); }
    echo 'Updated ' . $locale . "\n";
}
