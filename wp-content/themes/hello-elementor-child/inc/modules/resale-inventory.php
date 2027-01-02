<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function pera_resale_enabled() {
	return defined( 'PERA_RESALE_INVENTORY_ENABLED' ) && true === PERA_RESALE_INVENTORY_ENABLED;
}

function pera_resale_development_enabled( $post_id ) {
	return pera_resale_enabled() && 'property' === get_post_type( $post_id )
		&& '1' === get_post_meta( $post_id, 'resale_inventory_enabled', true );
}

function pera_resale_valid_id( $id ) {
	return is_string( $id ) && wp_is_uuid( $id, 4 ) && 36 === strlen( $id );
}

// Keep a signed copy separate from the readonly input. It travels with the row
// during sorting and is never persisted by the repeater.
add_action( 'acf/render_field/key=field_pera_resale_unit_id', static function ( $field ) {
	$id = $field['value'] ?? '';
	if ( ! pera_resale_valid_id( $id ) ) return;
	$name = preg_replace( '/\[field_pera_resale_unit_id\]$/', '[pera_origin]', $field['name'] );
	$origin = $id . '.' . wp_hash( get_the_ID() . ':' . $id );
	printf( '<input type="hidden" class="pera-origin" name="%s" value="%s">', esc_attr( $name ), esc_attr( $origin ) );
} );

// ACF copies inputs on duplicate. Clear identity before the copy can be moved
// above its source. Server-side de-duplication also covers non-JS updates.
add_action( 'acf/input/admin_footer', static function () {
	if ( ! pera_resale_enabled() || 'property' !== get_post_type() ) return;
	?>
	<script>
	acf.addAction('duplicate', function ($source, $el) {
		const identity = $el.find('[data-key="field_pera_resale_unit_id"]');
		identity.find('input[type="text"], .pera-origin').val('');
		identity.find('.pera-preview').remove();
	});
	</script>
	<?php
} );

// The toggle precedes the repeater in ACF save order. Ignore even empty
// submissions from hidden controls when disabling a development.
add_filter( 'acf/pre_update_value', static function ( $check, $value, $post_id, $field ) {
	if ( 'field_pera_resale_inventory' === ( $field['key'] ?? '' ) && ! pera_resale_development_enabled( $post_id ) ) {
		return false;
	}
	return $check;
}, 10, 4 );

function pera_resale_inventory_assign_ids( $rows, $post_id, $field ) {
	if ( 'field_pera_resale_inventory' !== ( $field['key'] ?? '' ) || ! is_array( $rows )
		|| ! pera_resale_enabled() || 'property' !== get_post_type( $post_id ) ) return $rows;

	$saved = array();
	$count = (int) get_post_meta( $post_id, 'resale_inventory', true );
	for ( $i = 0; $i < $count; $i++ ) {
		$id = get_post_meta( $post_id, "resale_inventory_{$i}_unit_id", true );
		if ( pera_resale_valid_id( $id ) ) $saved[$id] = true;
	}

	$seen = array();
	foreach ( $rows as $key => &$row ) {
		if ( 'acfcloneindex' === $key || ! is_array( $row ) ) continue;
		$id_key = 'field_pera_resale_unit_id';
		if ( isset( $row[$id_key] ) ) {
			unset( $row['unit_id'] );
		} elseif ( array_key_exists( 'unit_id', $row ) ) {
			$id_key = 'unit_id';
		}
		$id = $row[$id_key] ?? '';
		if ( isset( $row['pera_origin'] ) ) {
			$origin = $row['pera_origin'];
			$original = is_string( $origin ) ? substr( $origin, 0, 36 ) : '';
			$id = $origin === $original . '.' . wp_hash( $post_id . ':' . $original ) ? $original : '';
			unset( $row['pera_origin'] );
		}
		if ( ! pera_resale_valid_id( $id ) || ! isset( $saved[$id] ) || isset( $seen[$id] ) ) {
			do {
				$id = wp_generate_uuid4();
			} while ( isset( $saved[$id] ) || isset( $seen[$id] ) );
		}
		$row[$id_key] = $id;
		$seen[$id] = true;
	}
	unset( $row );
	return $rows;
}
// ACF dispatches type variations before key variations. Run before the
// repeater writes its children and replaces the submitted rows with a count.
add_filter( 'acf/update_value', 'pera_resale_inventory_assign_ids', 5, 3 );

add_action( 'acf/init', static function () {
	if ( ! pera_resale_enabled() || ! function_exists( 'acf_add_local_field_group' ) ) return;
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
			'key' => 'field_pera_resale_enabled',
			'name' => 'resale_inventory_enabled',
			'label' => 'Enable private resale inventory for this development',
			'type' => 'true_false',
			'default_value' => 0,
			'ui' => 1,
		), array(
			'conditional_logic' => array( array( array( 'field' => 'field_pera_resale_enabled', 'operator' => '==', 'value' => '1' ) ) ),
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
