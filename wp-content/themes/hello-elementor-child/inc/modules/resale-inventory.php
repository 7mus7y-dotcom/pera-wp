<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Experimental inventory only. No public readers or V2 writes in phase 1.
 * Identity is scoped to the master post and survives row reordering.
 */
function pera_resale_inventory_assign_ids( $rows ) {
	if ( ! is_array( $rows ) ) return $rows;
	$seen = array();
	foreach ( $rows as $key => &$row ) {
		if ( 'acfcloneindex' === $key || ! is_array( $row ) ) continue;
		$id_key = array_key_exists( 'field_pera_resale_unit_id', $row ) ? 'field_pera_resale_unit_id' : ( array_key_exists( 'unit_id', $row ) ? 'unit_id' : 'field_pera_resale_unit_id' );
		$id = isset( $row[$id_key] ) && is_string( $row[$id_key] ) ? $row[$id_key] : '';
		if ( ! preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $id ) || isset( $seen[$id] ) ) {
			do { $id = wp_generate_uuid4(); } while ( isset( $seen[$id] ) );
		}
		$row[$id_key] = $id;
		$seen[$id] = true;
	}
	unset( $row );
	return $rows;
}
add_filter( 'acf/update_value/key=field_pera_resale_inventory', 'pera_resale_inventory_assign_ids', 5 );

add_action( 'acf/init', static function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) return;
	$field = static function ( $name, $label, $type = 'text', $extra = array() ) {
		return array_merge( array( 'key' => 'field_pera_resale_' . $name, 'name' => $name, 'label' => $label, 'type' => $type ), $extra );
	};
	$number = static function ( $name, $label, $min = 0, $step = 1 ) use ( $field ) {
		return $field( $name, $label, 'number', array( 'min' => $min, 'step' => $step ) );
	};
	$fields = array(
		$field( 'unit_id', 'Permanent unit ID', 'text', array( 'readonly' => 1, 'instructions' => 'Assigned automatically on save. Do not change.' ) ),
		$field( 'h1', 'Unique H1 title' ),
		$field( 'slug', 'URL slug', 'text', array( 'instructions' => 'Reserved for future routing; no public URL is created yet.' ) ),
		$field( 'status', 'Availability', 'select', array( 'choices' => array( 'draft' => 'Draft', 'available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold' ), 'default_value' => 'draft' ) ),
		$number( 'bedrooms', 'Bedrooms' ),
		$number( 'bathrooms', 'Bathrooms' ),
		$number( 'gross_size', 'Gross area (m²)', 0, 0.01 ),
		$number( 'net_size', 'Net area (m²)', 0, 0.01 ),
		$field( 'floor', 'Floor' ),
		$number( 'total_floors', 'Total floors' ),
		$number( 'price_usd', 'Asking price (USD)', 0, 0.01 ),
		$number( 'maintenance_try', 'Monthly maintenance (TRY)', 0, 0.01 ),
		$field( 'furnishing', 'Furnishing', 'select', array( 'choices' => array( 'unknown' => 'Unknown', 'unfurnished' => 'Unfurnished', 'partly' => 'Partly furnished', 'furnished' => 'Furnished' ), 'default_value' => 'unknown' ) ),
		$field( 'occupancy', 'Occupancy', 'select', array( 'choices' => array( 'unknown' => 'Unknown', 'vacant' => 'Vacant', 'tenanted' => 'Tenanted', 'owner' => 'Owner occupied' ), 'default_value' => 'unknown' ) ),
		$field( 'view', 'View' ),
		$field( 'balcony', 'Balcony / terrace' ),
		$field( 'highlights', 'Highlights (one per line)', 'textarea' ),
		$field( 'description', 'Apartment description', 'wysiwyg', array( 'toolbar' => 'basic', 'media_upload' => 0 ) ),
		$field( 'investment', 'Investment & rental analysis', 'wysiwyg', array( 'toolbar' => 'basic', 'media_upload' => 0 ) ),
		$field( 'main_image', 'Main image', 'image', array( 'return_format' => 'id' ) ),
		$field( 'gallery', 'Apartment gallery', 'gallery', array( 'return_format' => 'id' ) ),
		$field( 'floor_plan', 'Floor plan', 'image', array( 'return_format' => 'id' ) ),
		$field( 'video', 'MP4 video', 'file', array( 'return_format' => 'id', 'mime_types' => 'mp4' ) ),
		$field( 'citizenship', 'Citizenship eligibility', 'select', array( 'choices' => array( 'unknown' => 'Not verified', 'yes' => 'Eligible', 'no' => 'Not eligible' ), 'default_value' => 'unknown' ) ),
		$field( 'seo_title', 'SEO title' ),
		$field( 'meta_description', 'Meta description', 'textarea' ),
		$field( 'faq', 'FAQ (Question|Answer per line)', 'textarea' ),
	);
	acf_add_local_field_group( array(
		'key' => 'group_pera_resale_inventory',
		'title' => 'Resale inventory — development preview',
		'fields' => array( array(
			'key' => 'field_pera_resale_inventory',
			'name' => 'resale_inventory',
			'label' => 'Resale apartments',
			'type' => 'repeater',
			'layout' => 'block',
			'collapsed' => 'field_pera_resale_h1',
			'button_label' => 'Add resale apartment',
			'instructions' => 'Experimental inventory. Saving these rows does not change public listings, V2 pricing or Latest Offers.',
			'sub_fields' => $fields,
		) ),
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'property' ) ) ),
		'menu_order' => 30,
		'show_in_rest' => 0,
	) );
} );
