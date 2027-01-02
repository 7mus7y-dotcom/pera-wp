<?php
defined( 'ABSPATH' ) || exit;
if ( empty( $unit ) || ! pera_resale_can_preview( $post_id ) ) wp_die( 'Preview unavailable.', '', array( 'response' => 404 ) );

$project = get_field( 'project_name', $post_id ) ?: get_the_title( $post_id );
$facilities = get_field( 'facilities', $post_id );
$images = array_unique( array_filter( array_map( 'absint', array_merge(
	array( $unit['main_image'] ?? 0 ), (array) ( $unit['gallery'] ?? array() )
) ), 'wp_attachment_is_image' ) );
$specs = array(
	'bedrooms' => 'Bedrooms', 'bathrooms' => 'Bathrooms', 'gross_size' => 'Gross area (m²)',
	'net_size' => 'Net area (m²)', 'floor' => 'Floor', 'total_floors' => 'Total floors',
	'maintenance_try' => 'Maintenance (TRY/month)', 'furnishing' => 'Furnishing',
	'occupancy' => 'Occupancy', 'view' => 'View', 'balcony' => 'Balcony / terrace',
	'citizenship' => 'Citizenship eligibility',
);
$labels = array( 'unknown' => 'Not verified', 'yes' => 'Eligible', 'no' => 'Not eligible', 'partly' => 'Partly furnished', 'owner' => 'Owner occupied' );
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Private resale preview</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f6f5f1;color:#163936;font:16px/1.55 system-ui;overflow-wrap:anywhere}
main{max-width:1080px;margin:auto;padding:clamp(16px,4vw,48px)}
aside{background:#143f3c;color:white;padding:12px;text-align:center;font-size:14px}
h1,h2{font:normal clamp(30px,5vw,52px)/1.1 Georgia,serif;margin:.3em 0}
h2{font-size:27px;margin-top:1.3em}
strong{font-size:23px}
mark{background:#f0dfb8;padding:5px 12px;border-radius:6px;margin-right:12px;text-transform:uppercase;font-size:14px}
dl,section{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,205px),1fr));gap:12px}
dl{background:white;padding:22px;border-top:3px solid #ad8749}
dt,small{color:#536b68;font-size:14px}
dd{margin:0;font-weight:600}
img,video{display:block;width:100%;height:auto;max-height:65vh;object-fit:contain}
section img{aspect-ratio:4/3;object-fit:cover}
a{color:inherit}
</style>
</head>
<body>
<aside>Private preview · Saved inventory only · Enquiries disabled</aside>
<main>
<small><?php echo esc_html( $project ); ?></small>
<h1><?php echo esc_html( ( $unit['h1'] ?? '' ) ?: 'Untitled resale' ); ?></h1>
<p><mark><?php echo esc_html( $unit['status'] ?? 'draft' ); ?></mark>
<strong><?php echo esc_html( is_numeric( $unit['price_usd'] ?? null ) ? 'USD ' . number_format_i18n( $unit['price_usd'], 2 ) : 'Price pending' ); ?></strong></p>
<?php if ( $images ) : ?>
	<?php echo wp_get_attachment_image( array_shift( $images ), 'large' ); ?>
<?php else : ?>
	<p>No apartment photographs supplied.</p>
<?php endif; ?>
<dl>
<?php foreach ( $specs as $key => $label ) :
	$value = $unit[$key] ?? '';
	if ( '' === $value || ! is_scalar( $value ) ) continue;
	?>
	<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $labels[$value] ?? ucfirst( (string) $value ) ); ?></dd></div>
<?php endforeach; ?>
</dl>
<section>
<?php foreach ( $images as $image ) : ?>
	<a href="<?php echo esc_url( wp_get_attachment_url( $image ) ); ?>"><?php echo wp_get_attachment_image( $image, 'medium_large' ); ?></a>
<?php endforeach; ?>
</section>
<?php foreach ( array( 'highlights' => 'Highlights', 'description' => 'Apartment', 'investment' => 'Investment & rental analysis', 'faq' => 'FAQ' ) as $key => $label ) :
	if ( empty( $unit[$key] ) ) continue;
	?>
	<h2><?php echo esc_html( $label ); ?></h2>
	<?php echo wpautop( wp_kses_post( $unit[$key] ) ); ?>
<?php endforeach; ?>
<?php if ( ! empty( $unit['floor_plan'] ) && wp_attachment_is_image( $unit['floor_plan'] ) ) : ?>
	<h2>Floor plan</h2>
	<?php echo wp_get_attachment_image( $unit['floor_plan'], 'large' ); ?>
<?php endif; ?>
<?php if ( ! empty( $unit['video'] ) && 'video/mp4' === get_post_mime_type( $unit['video'] ) ) : ?>
	<h2>Video</h2>
	<video controls preload="none" src="<?php echo esc_url( wp_get_attachment_url( $unit['video'] ) ); ?>"></video>
<?php endif; ?>
<h2>Development</h2>
<p><?php echo esc_html( $project ); ?></p>
<?php if ( is_array( $facilities ) ) echo esc_html( implode( ' · ', array_filter( $facilities, 'is_string' ) ) ); ?>
<h2>Editorial details</h2>
<?php foreach ( array( 'slug' => 'Proposed slug', 'seo_title' => 'SEO title', 'meta_description' => 'Meta description', 'unit_id' => 'Unit ID' ) as $key => $label ) : ?>
	<p><small><?php echo esc_html( $label ); ?></small><br><?php echo esc_html( $unit[$key] ?? '' ); ?></p>
<?php endforeach; ?>
</main>
</body>
</html>
