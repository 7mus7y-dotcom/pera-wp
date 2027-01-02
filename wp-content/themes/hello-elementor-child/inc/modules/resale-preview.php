<?php
defined( 'ABSPATH' ) || exit;

function pera_resale_preview_url( $post_id, $uuid ) {
	return add_query_arg( array(
		'preview_resale' => '1',
		'resale_unit'    => $uuid,
		'_wpnonce'       => wp_create_nonce( "pera_resale_{$post_id}_{$uuid}" ),
	), get_permalink( $post_id ) );
}

function pera_resale_can_preview( $post_id ) {
	return current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post_id )
		&& pera_resale_development_enabled( $post_id ) && function_exists( 'get_field' );
}

function pera_resale_preview_row( $post_id, $uuid, $nonce ) {
	if ( ! pera_resale_valid_id( $uuid ) || ! is_string( $nonce ) || ! pera_resale_can_preview( $post_id )
		|| ! wp_verify_nonce( $nonce, "pera_resale_{$post_id}_{$uuid}" ) ) return null;

	// Raw repeater values avoid executing WYSIWYG shortcodes or content filters.
	$match = null;
	foreach ( (array) get_field( 'field_pera_resale_inventory', $post_id, false ) as $row ) {
		if ( ! is_array( $row ) || ( $row['field_pera_resale_unit_id'] ?? $row['unit_id'] ?? '' ) !== $uuid ) continue;
		if ( null !== $match ) return null;
		$match = array();
		foreach ( $row as $key => $value ) {
			$match[ preg_replace( '/^field_pera_resale_/', '', $key ) ] = $value;
		}
	}
	return $match;
}

add_action( 'template_redirect', static function () {
	if ( ! isset( $_GET['preview_resale'] ) ) return;
	if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0' );
	header( 'CDN-Cache-Control: no-store' );
	header( 'Surrogate-Control: no-store' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	$post_id = get_queried_object_id();
	$unit = is_singular( 'property' ) && '1' === $_GET['preview_resale']
		? pera_resale_preview_row( $post_id, $_GET['resale_unit'] ?? '', $_GET['_wpnonce'] ?? '' ) : null;
	if ( ! $unit ) wp_die( 'Preview unavailable.', '', array( 'response' => 404 ) );

	require get_stylesheet_directory() . '/single-property-resale.php';
	exit;
}, 0 );

add_action( 'acf/render_field/key=field_pera_resale_unit_id', static function ( $field ) {
	$id = get_the_ID();
	if ( ! pera_resale_valid_id( $field['value'] ?? '' ) || ! pera_resale_can_preview( $id ) ) return;
	printf( '<a class="button pera-preview" target="_blank" rel="noopener" href="%s">Preview saved resale</a>',
		esc_url( pera_resale_preview_url( $id, $field['value'] ) ) );
} );
