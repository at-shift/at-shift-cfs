<?php
// Read-only catalog checks. WP_PATH supplies POMO, not a running WordPress site.
$wp_path = getenv( 'WP_PATH' );
if ( ! $wp_path || ! is_file( $wp_path . '/wp-includes/pomo/po.php' ) ) {
    fwrite( STDERR, "Set WP_PATH to a WordPress source directory.\n" );
    exit( 1 );
}
require_once $wp_path . '/wp-includes/compat.php';
require_once $wp_path . '/wp-includes/pomo/po.php';
require_once $wp_path . '/wp-includes/pomo/mo.php';

$check = function( $condition, $label ) {
    if ( ! $condition ) {
        throw new RuntimeException( $label );
    }
};
$prefix = dirname( __DIR__ ) . '/languages/atshift-fields-maintenance-for-custom-field-suite';
$locales = [ 'ca', 'de_DE', 'en_GB', 'es_ES', 'fa_IR', 'fr_FR', 'hu_HU', 'id_ID', 'it_IT', 'ja', 'ko_KR', 'nl_NL', 'pl_PL', 'pt_BR', 'ru_RU', 'tr_TR', 'zh_CN', 'zh_TW' ];
$messages = [
    'Box Group',
    'BOX',
    'Add at least one field to this box group.',
    'A Box Group can contain input fields and conditional groups, but not tabs, loops, or other layout groups.',
    'Box groups cannot be placed inside a horizontal group.',
    'Conditional Group',
    'Accordion Group',
    'Horizontal Group',
    'Add at least one field to this accordion group.',
    'Add field inside',
    'Label',
    'Notes',
    'Related atshift plugins',
    'Field group setup guide',
    'Field value output reference',
    'AI connection and input guide',
    'Create feeds for your site content. Include values from atshift Fields.',
    'With Feed Builder 1.1.0 or later, use MCP to configure and preview feeds and save new drafts. Publish them in WordPress.',
    'Add and organize user profile fields in an attractive layout.',
    'Add user classifications, profile directories, and CSV tools.',
    'With Pro 1.4.0 or later, use MCP to search and count users by selected fields created in the free version and propose profile changes for administrator approval.',
    'Customize the WordPress login screen and enable passkey sign-in.',
    'Add video backgrounds, custom logos, and more layout controls.',
    'Build a membership site with registration, member accounts, and protected content.',
    'Add approval workflows and scheduled announcements.',
    'Use MCP to check membership status and request changes for human approval.',
];
$pot = new PO();
$check( $pot->import_from_file( $prefix . '.pot' ), 'POT imports' );
foreach ( $messages as $id ) {
    $check( isset( $pot->entries[ $id ] ), 'POT contains: ' . $id );
}
$files = glob( $prefix . '-*.po' );
$found_locales = array_map( function( $file ) use ( $prefix ) {
    return substr( $file, strlen( $prefix ) + 1, -3 );
}, $files );
sort( $found_locales );
sort( $locales );
$check( $locales === $found_locales, 'All bundled locales are covered' );
foreach ( $locales as $locale ) {
    $po = new PO();
    $mo = new MO();
    $check( $po->import_from_file( $prefix . '-' . $locale . '.po' ), $locale . ': PO imports' );
    $check( $mo->import_from_file( $prefix . '-' . $locale . '.mo' ), $locale . ': MO imports' );
    foreach ( $messages as $id ) {
        $check( isset( $po->entries[ $id ] ), $locale . ': missing ' . $id );
        $entry = $po->entries[ $id ];
        $translation = isset( $entry->translations[0] ) ? $entry->translations[0] : '';
        $check( '' !== trim( $translation ), $locale . ': empty ' . $id );
        $check( ! in_array( 'fuzzy', $entry->flags, true ), $locale . ': fuzzy ' . $id );
        $check( isset( $mo->entries[ $id ] ), $locale . ': MO missing ' . $id );
        $check( $translation === $mo->translate( $id ), $locale . ': stale MO for ' . $id );
        foreach ( [ 'MCP', '1.1.0', '1.4.0', 'CSV' ] as $term ) {
            if ( false !== strpos( $id, $term ) ) {
                $check( false !== strpos( $translation, $term ), $locale . ': missing ' . $term . ' in ' . $id );
            }
        }
    }
    $labels = [];
    foreach ( [ 'Box Group', 'Conditional Group', 'Accordion Group', 'Horizontal Group' ] as $id ) {
        $labels[] = $mo->translate( $id );
    }
    $check( 4 === count( array_unique( $labels ) ), $locale . ': layout labels must be distinct' );
    if ( 'ja' === $locale ) {
        $expected_label = json_decode( '"\u30dc\u30c3\u30af\u30b9\u30b0\u30eb\u30fc\u30d7"' );
        $check( $expected_label === $mo->translate( 'Box Group' ), 'Japanese label matches UPF' );
        foreach ( array_slice( $messages, 2, 3 ) as $id ) {
            $check( false !== strpos( $mo->translate( $id ), $expected_label ), 'Japanese Box terminology: ' . $id );
        }
    }
    echo 'PASS: ', $locale, ' (', count( $messages ), " PO/MO messages, distinct group labels)\n";
}
echo "Box localization checks completed.\n";
