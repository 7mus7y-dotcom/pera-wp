<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) || empty( $GLOBALS['pera_resale_preview_unit'] ) ) {
    wp_die( 'Preview unavailable.', '', array( 'response' => 404 ) );
}
$unit = $GLOBALS['pera_resale_preview_unit'];
$id = get_queried_object_id();
$project = get_field( 'project_name', $id ) ?: get_the_title( $id );
$title = $unit['h1'] ?: 'Resale apartment';
$images = array_unique( array_filter( array_map( 'absint', array_merge( array( $unit['main_image'] ?? 0 ), (array) ( $unit['gallery'] ?? array() ) ) ), 'wp_attachment_is_image' ) );
$price = (float) ( $unit['price_usd'] ?? 0 );
$map = get_field( 'map', $id );
get_header();
?>
<main id="primary" class="site-main pera-single-property content-rail">
<div class="container">
<p class="text-soft">Private resale preview — saved inventory only. Not a public offer.</p>
<h1><?php echo esc_html( $title ); ?></h1>
<div class="card-shell">
<?php if ( $images ) : ?>
<?php echo wp_get_attachment_image( reset( $images ), 'large', false, array( 'style' => 'width:100%;height:auto;max-height:65vh;object-fit:contain' ) ); ?>
<?php else : ?><p>No apartment photographs supplied.</p><?php endif; ?>
<?php if ( $price > 0 ) : ?>
<h2><?php if ( function_exists( 'pera_property_display_price' ) && function_exists( 'pera_property_display_price_html' ) ) {
    echo pera_property_display_price_html( pera_property_display_price( $price, $price, 'single' ) );
} else { echo esc_html( 'USD ' . number_format_i18n( $price ) ); } ?></h2>
<?php endif; ?>
<dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:1rem">
<?php foreach ( array( 'bedrooms'=>'Bedrooms', 'bathrooms'=>'Bathrooms', 'gross_size'=>'Gross area (m²)', 'net_size'=>'Net area (m²)', 'floor'=>'Floor', 'total_floors'=>'Total floors', 'maintenance_try'=>'Monthly maintenance (TRY)', 'furnishing'=>'Furnishing', 'occupancy'=>'Occupancy', 'view'=>'View', 'balcony'=>'Balcony / terrace', 'citizenship'=>'Citizenship', 'status'=>'Availability' ) as $key => $label ) :
$value = $unit[$key] ?? '';
if ( $value === '' || $value === null || $value === false ) continue;
$labels = array( 'unknown'=>'Not verified', 'yes'=>'Eligible', 'no'=>'Not eligible', 'partly'=>'Partly furnished', 'owner'=>'Owner occupied' );
$value = $labels[$value] ?? ucfirst( (string) $value );
?>
<div><dt class="text-soft"><?php echo esc_html( $label ); ?></dt><dd style="margin:0"><?php echo esc_html( $value ); ?></dd></div>
<?php endforeach; ?>
</dl>
<p class="text-soft">Enquiry controls disabled in this private preview.</p>
</div>
<?php if ( count( $images ) > 1 ) : ?>
<section class="section property-gallery"><h2>Apartment photographs</h2>
<div class="property-gallery__strip">
<?php foreach ( $images as $image ) : ?>
<a class="property-gallery__item" href="<?php echo esc_url( wp_get_attachment_url( $image ) ); ?>" target="_blank" rel="noopener"><?php echo wp_get_attachment_image( $image, 'medium_large' ); ?></a>
<?php endforeach; ?>
</div></section>
<?php endif; ?>
<?php if ( wp_attachment_is_image( absint( $unit['floor_plan'] ?? 0 ) ) ) : ?>
<section class="section"><h2>Floor plan</h2><?php echo wp_get_attachment_image( absint( $unit['floor_plan'] ), 'large' ); ?></section>
<?php endif; ?>
<?php $video = absint( $unit['video'] ?? 0 ); if ( $video && get_post_mime_type( $video ) === 'video/mp4' ) : ?>
<section class="section"><h2>Apartment video</h2><video controls preload="metadata" style="max-width:100%" src="<?php echo esc_url( wp_get_attachment_url( $video ) ); ?>"></video></section>
<?php endif; ?>
<?php foreach ( array( 'description'=>'About this apartment', 'investment'=>'Investment and rental analysis' ) as $key=>$heading ) : if ( ! empty( $unit[$key] ) ) : ?>
<section class="section"><h2><?php echo esc_html( $heading ); ?></h2><?php echo wp_kses_post( $unit[$key] ); ?></section>
<?php endif; endforeach; ?>
<section class="section"><h2>About <?php echo esc_html( $project ); ?></h2>
<?php echo wp_kses_post( get_field( 'about_this_project', $id ) ?: '' ); ?>
<?php $facilities = get_field( 'facilities', $id ); if ( is_array( $facilities ) && $facilities ) : ?>
<h3>Compound facilities</h3><ul><?php foreach ( $facilities as $facility ) : if ( is_string( $facility ) ) : ?><li><?php echo esc_html( $facility ); ?></li><?php endif; endforeach; ?></ul>
<?php endif; ?>
<?php $compound = get_field( 'main_gallery', $id ); if ( is_array( $compound ) && $compound ) : ?>
<h3>Master listing photographs (not verified for this apartment)</h3><div class="property-gallery__strip">
<?php foreach ( $compound as $image ) : $image_id = is_array( $image ) ? absint( $image['ID'] ?? 0 ) : absint( $image ); echo wp_get_attachment_image( $image_id, 'medium' ); endforeach; ?>
</div><?php endif; ?>
</section>
<section class="section"><?php echo wp_kses_post( get_field( 'property_district_analysis', $id ) ?: '' ); ?>
<?php get_template_part( 'parts/listing-location-panel', null, array( 'map'=>$map, 'has_map'=>is_array( $map ) && isset( $map['lat'], $map['lng'] ) ) ); ?></section>
<section class="section"><h2>Other resale inventory — preview</h2>
<?php foreach ( $GLOBALS['pera_resale_preview_rows'] as $other ) : if ( empty( $other['unit_id'] ) || $other['unit_id'] === $unit['unit_id'] ) continue; ?>
<div class="card-shell"><a href="<?php echo esc_url( pera_resale_preview_url( $id, $other['unit_id'] ) ); ?>"><?php echo wp_get_attachment_image( absint( $other['main_image'] ?? 0 ), 'medium' ); ?><h3><?php echo esc_html( $other['h1'] ?: 'Resale apartment' ); ?></h3></a><p><?php echo esc_html( ( $other['bedrooms'] ?? '' ) . ' beds · USD ' . number_format_i18n( (float) ( $other['price_usd'] ?? 0 ) ) . ' · ' . ( $other['status'] ?? 'draft' ) ); ?></p></div>
<?php endforeach; ?>
</section>
</div></main>
<?php get_footer(); ?>
