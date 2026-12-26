<?php
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
class WP_Term {
    public $taxonomy = 'district';
    public $term_id;
    public $name;
    public function __construct( $id, $name ) { $this->term_id = $id; $this->name = $name; }
}
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function get_term_meta( $id, $key, $single ) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function term_description( $id, $taxonomy ) { return ''; }
function expect_description( $ok, $message ) {
    if ( ! $ok ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); }
}
require dirname( __DIR__ ) . '/inc/seo-helpers.php';
$a = new WP_Term( 1, 'Kadıköy' );
$b = new WP_Term( 2, 'Beşiktaş' );
$desc_a = pera_get_property_archive_term_meta_description( $a );
$desc_b = pera_get_property_archive_term_meta_description( $b );
expect_description( $desc_a !== '' && $desc_b !== '' && $desc_a !== $desc_b, 'generated district descriptions are distinct' );
$GLOBALS['meta'][1]['term_excerpt'] = 'Custom excerpt';
expect_description( 'Custom excerpt' === pera_get_property_archive_term_meta_description( $a ), 'term excerpt retained' );
$GLOBALS['meta'][1]['seo_meta_description'] = 'Custom meta description';
expect_description( 'Custom meta description' === pera_get_property_archive_term_meta_description( $a ), 'manual description wins' );
expect_description( $desc_a === pera_property_archive_paginated_meta_description( $desc_a, 1 ), 'page one unchanged' );
expect_description( 'Page 2 – ' . $desc_a === pera_property_archive_paginated_meta_description( $desc_a, 2 ), 'page two has a unique description' );
expect_description( '' === pera_property_archive_paginated_meta_description( '', 2 ), 'noindex/empty descriptions stay empty' );
echo "Property meta description tests passed.\n";
