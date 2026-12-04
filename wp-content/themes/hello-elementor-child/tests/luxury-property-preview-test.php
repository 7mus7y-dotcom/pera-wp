<?php
/** Verify the public and admin request boundaries for the luxury layout. */
define( 'ABSPATH', __DIR__ );

function add_action() {}
function add_filter() {}
function is_singular( $type ) { return 'property' === $type && $GLOBALS['preview_property']; }
function is_user_logged_in() { return $GLOBALS['preview_logged_in']; }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['preview_admin']; }

require dirname( __DIR__ ) . '/inc/modules/luxury-property-preview.php';

foreach ( array( false, true ) as $GLOBALS['preview_property'] ) {
	foreach ( array( false, true ) as $GLOBALS['preview_logged_in'] ) {
		foreach ( array( false, true ) as $GLOBALS['preview_admin'] ) {
			foreach ( array( null, '1', '0', array( '1' ), 1 ) as $query ) {
				$_GET = null === $query ? array() : array( 'luxury_preview' => $query );
				$expected = $GLOBALS['preview_property'] && $GLOBALS['preview_logged_in'] && $GLOBALS['preview_admin'] && '1' === $query;
				if ( $expected !== pera_luxury_property_preview() ) {
					throw new RuntimeException( 'Unexpected luxury preview permission' );
				}
			}
		}
	}
}
echo "Luxury preview permission tests passed\n";
