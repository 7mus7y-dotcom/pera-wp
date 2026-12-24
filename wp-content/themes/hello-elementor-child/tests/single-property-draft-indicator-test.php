<?php
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

$theme = dirname( __DIR__ );
$template = file_get_contents( $theme . '/single-property.php' );
$styles = file_get_contents( $theme . '/css/property.css' );

if ( false === strpos( $template, '$is_draft     = \'draft\' === get_post_status( $property_id );' )
	|| false === strpos( $template, 'if ( $is_draft ) :' )
	|| false === strpos( $template, 'class="pill pill--red property-hero__draft-status"' )
	|| false === strpos( $template, "pera_ml_ui( 'Draft', 'theme.template.single_property.draft' )" )
	|| false === strpos( $styles, '.property-hero__pills{' )
	|| false === strpos( $styles, 'flex-wrap: wrap;', strpos( $styles, '.property-hero__pills{' ) ) ) {
	fwrite( STDERR, "FAIL draft indicator visibility, shared pill styling, or responsive wrapping\n" );
	exit( 1 );
}

echo "Single-property draft indicator tests passed.\n";
