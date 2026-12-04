<?php
/** Private, opt-in preview of the luxury property layout. */
defined( 'ABSPATH' ) || exit;

function pera_luxury_property_preview() {
	return isset( $_GET['luxury_preview'] )
		&& '1' === $_GET['luxury_preview']
		&& is_singular( 'property' )
		&& is_user_logged_in()
		&& current_user_can( 'manage_options' );
}

add_action( 'wp', function () {
	if ( ! pera_luxury_property_preview() ) return;

	if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	if ( headers_sent() ) return;

	nocache_headers();
	header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
	header( 'CDN-Cache-Control: no-store', true );
	header( 'Surrogate-Control: no-store', true );
	header( 'X-Robots-Tag: noindex', false );
}, 0 );

add_filter( 'body_class', function ( $classes ) {
	if ( pera_luxury_property_preview() ) $classes[] = 'pera-luxury-preview';
	return $classes;
} );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! pera_luxury_property_preview() ) return;

	$path = '/css/property-luxury-preview.css';
	wp_enqueue_style( 'pera-luxury-property-preview', get_stylesheet_directory_uri() . $path, array( 'pera-property-css' ), pera_get_asset_version( $path ) );
} );
