<?php
// CLI only. Run in a disposable WordPress installation with ACF core, without Pro.
if ( 'cli' !== PHP_SAPI || ! defined( 'PERA_SYNTHETIC_TEST' ) || ! PERA_SYNTHETIC_TEST ) exit;

function resale_check( $ok, $message ) {
	if ( ! $ok ) throw new RuntimeException( $message );
}

register_post_type( 'property', array( 'public' => true ) );
require dirname( __DIR__ ) . '/inc/modules/resale-inventory.php';
require dirname( __DIR__ ) . '/inc/modules/resale-preview.php';
resale_check( ! pera_resale_enabled(), 'global default' );
define( 'PERA_RESALE_INVENTORY_ENABLED', true );
do_action( 'acf/init' );
$group = acf_get_local_field_group( 'group_pera_resale_inventory' );
resale_check( $group && ! $group['show_in_rest'], 'private ACF group' );
$field = acf_get_field( 'field_pera_resale_inventory' );
resale_check( 'repeater' === $field['type'], 'repeater registered' );
wp_set_current_user( 1 );
$post_id = wp_insert_post( array( 'post_title' => 'Imperium synthetic', 'post_type' => 'property', 'post_status' => 'publish' ) );
$GLOBALS['post'] = get_post( $post_id );
resale_check( ! pera_resale_development_enabled( $post_id ), 'development default' );
update_post_meta( $post_id, 'resale_inventory_enabled', '1' );

// Stand in only for Pro's row storage. Exercise real ACF dispatch, WP metadata,
// capability checks, nonce generation, rendering and attachment resolution.
add_filter( 'acf/update_value/type=repeater', static function ( $rows, $id, $field ) {
	resale_check( 'field_pera_resale_inventory' === $field['key'], 'isolated write' );
	foreach ( array_values( $rows ) as $i => $row ) {
		resale_check( wp_is_uuid( $row['field_pera_resale_unit_id'], 4 ), 'UUID before repeater' );
		update_post_meta( $id, "resale_inventory_{$i}_unit_id", $row['field_pera_resale_unit_id'] );
	}
	update_post_meta( $id, '_synthetic_rows', array_values( $rows ) );
	return count( $rows );
}, 10, 3 );
add_filter( 'acf/load_value/type=repeater', static function ( $value, $id ) {
	return get_post_meta( $id, '_synthetic_rows', true );
}, 10, 2 );

$rows = array();
foreach ( array( 345000, 415000, 530000 ) as $i => $price ) {
	$image = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => "Photo $i" ), "suite-$i.jpg" );
	wp_update_attachment_metadata( $image, array( 'width' => 900, 'height' => 500, 'file' => "suite-$i.jpg" ) );
	$rows[] = array(
		'field_pera_resale_unit_id' => wp_generate_uuid4(),
		'field_pera_resale_h1' => 'Imperium · Apartment ' . ( $i + 1 ),
		'field_pera_resale_bedrooms' => 2,
		'field_pera_resale_floor' => 4 + $i,
		'field_pera_resale_main_image' => $image,
		'field_pera_resale_price_usd' => $price,
		'field_pera_resale_status' => 1 === $i ? 'sold' : 'available',
		'field_pera_resale_citizenship' => 1 === $i ? 'no' : 'yes',
		'field_pera_resale_description' => "Private description $i",
		'field_pera_resale_seo_title' => "Title $i",
	);
}
$save = static function ( $rows ) use ( $post_id, $field ) {
	acf_update_value( $rows, $post_id, $field );
	return get_field( $field['key'], $post_id, false );
};
$key = 'field_pera_resale_unit_id';
$initial = $save( $rows );
$ids = array_column( $initial, $key );
resale_check( 3 === count( array_unique( $ids ) ) && ! array_intersect( $ids, array_column( $rows, $key ) ), 'server IDs' );
ob_start();
acf_render_field( array( 'key' => $key, 'type' => 'text', 'name' => 'unit_id', 'prefix' => 'acf[field_pera_resale_inventory][row-1]', 'value' => $ids[1] ) );
$markup = ob_get_clean();
resale_check( preg_match( '/\[pera_origin\]" value="([^"]+)"/', $markup, $matches ) && str_contains( $markup, 'Preview saved resale' ), 'signed editor identity' );
$initial[1]['pera_origin'] = $matches[1];
$initial[1][$key] = wp_generate_uuid4();
$initial[1]['field_pera_resale_price_usd'] = 420000;
$edited = $save( array( $initial[2], $initial[1], $initial[0], $initial[1] ) );
resale_check( array_reverse( $ids ) === array_slice( array_column( $edited, $key ), 0, 3 )
	&& 4 === count( array_unique( array_column( $edited, $key ) ) ), 'reorder, edit, duplicate' );
$uuid = $ids[1];
$nonce = wp_create_nonce( "pera_resale_{$post_id}_{$uuid}" );
resale_check( ! pera_resale_preview_row( $post_id, $ids[0], $nonce ), 'nonce scoped to unit' );
resale_check( ! pera_resale_preview_row( $post_id, $uuid, 'bad' ), 'invalid nonce' );
$unit = pera_resale_preview_row( $post_id, $uuid, $nonce );
resale_check( 'sold' === $unit['status'] && 420000 === $unit['price_usd'] && $rows[1]['field_pera_resale_main_image'] === $unit['main_image'], 'selected sold row' );
ob_start();
require dirname( __DIR__ ) . '/single-property-resale.php';
$html = ob_get_clean();
foreach ( array( 'suite-1.jpg', '420,000.00', 'sold', 'Not eligible', 'Private description 1', 'Title 1' ) as $expected ) {
	resale_check( str_contains( $html, $expected ), $expected );
}
resale_check( ! str_contains( $html, 'suite-0.jpg' ) && ! str_contains( $html, 'Private description 2' ), 'row isolation' );
update_post_meta( $post_id, 'resale_inventory_enabled', '0' );
resale_check( false === acf_update_value( '', $post_id, $field ), 'disabled repeater cannot overwrite rows' );
resale_check( ! pera_resale_preview_row( $post_id, $uuid, $nonce ) && 4 === count( get_field( $field['key'], $post_id, false ) ), 'disable retains data' );
update_post_meta( $post_id, 'resale_inventory_enabled', '1' );
wp_set_current_user( 0 );
resale_check( ! pera_resale_can_preview( $post_id ), 'anonymous denied' );
$editor = wp_create_user( 'editor' . $post_id, wp_generate_password() );
wp_set_current_user( $editor )->set_role( 'editor' );
resale_check( ! pera_resale_can_preview( $post_id ), 'editor denied' );
echo "Resale integration passed\n";
