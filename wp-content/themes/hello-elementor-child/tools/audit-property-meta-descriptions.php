<?php
/**
 * Read-only duplicate/missing meta-description audit for public districts and
 * published property pages. Run on the public site's blog, not the management subsite:
 *
 * wp eval-file wp-content/themes/hello-elementor-child/tools/audit-property-meta-descriptions.php --url=https://www.peraproperty.com/
 *
 * Checks the theme's default-language description helpers, not crawled HTML,
 * translated URLs, external SEO-plugin output or Search Console coverage.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    exit;
}

require_once dirname( __DIR__ ) . '/inc/seo-helpers.php';
require_once dirname( __DIR__ ) . '/inc/seo-property.php';

if ( ! post_type_exists( 'property' ) || ! taxonomy_exists( 'district' ) ) {
    WP_CLI::error( 'Run this on the site that owns the property post type and district taxonomy.' );
}
if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || class_exists( 'WPSEO_Frontend' ) || class_exists( 'RankMath\\Frontend\\Frontend' ) ) {
    WP_CLI::error( 'An external SEO plugin may own the archive descriptions; audit rendered public HTML instead.' );
}

$groups = array();
$missing = array();
$checked = 0;
$record = static function ( string $url, string $description ) use ( &$groups, &$missing, &$checked ): void {
    ++$checked;
    $normalized = pera_seo_normalize_meta_text( html_entity_decode( $description, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    if ( $normalized === '' ) {
        $missing[] = $url;
        return;
    }
    $key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $normalized, 'UTF-8' ) : strtolower( $normalized );
    $groups[ $key ][] = $url;
};

$districts = get_terms( array( 'taxonomy' => 'district', 'hide_empty' => true ) );
if ( is_wp_error( $districts ) ) {
    WP_CLI::error( $districts->get_error_message() );
}
foreach ( $districts as $district ) {
    $url = get_term_link( $district );
    if ( ! is_wp_error( $url ) ) {
        $record( $url, pera_get_property_archive_term_meta_description( $district ) );
    }
}

$page = 1;
do {
    $properties = get_posts( array(
        'post_type'      => 'property',
        'post_status'    => 'publish',
        'has_password'   => false,
        'fields'         => 'ids',
        'posts_per_page' => 100,
        'paged'          => $page++,
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'suppress_filters' => false,
    ) );
    foreach ( $properties as $property_id ) {
        $url = get_permalink( $property_id );
        if ( $url ) {
            $record( $url, pera_property_get_meta_description( (int) $property_id ) );
        }
    }
} while ( count( $properties ) === 100 );

$duplicates = array_values( array_filter( $groups, static function ( array $urls ): bool {
    return count( array_unique( $urls ) ) > 1;
} ) );
foreach ( $duplicates as $urls ) {
    WP_CLI::log( "Duplicate description:\n  " . implode( "\n  ", array_unique( $urls ) ) );
}
foreach ( $missing as $url ) {
    WP_CLI::log( 'Missing description: ' . $url );
}
WP_CLI::log( sprintf( 'Checked %d URLs; %d duplicate groups; %d missing descriptions. No data changed.', $checked, count( $duplicates ), count( $missing ) ) );
