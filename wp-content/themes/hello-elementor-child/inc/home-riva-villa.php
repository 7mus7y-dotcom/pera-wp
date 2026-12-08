<?php
/** Serve the Türkiye homepage feature separately from cacheable homepage HTML. */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_front_page() && ! is_page_template( 'home-page.php' ) ) {
		return;
	}

	$path = '/css/home-riva-villa.css';
	wp_enqueue_style( 'pera-home-riva-villa', get_stylesheet_directory_uri() . $path, array( 'pera-main-css' ), pera_get_asset_version( $path ) );
} );

function pera_home_riva_villa(): void {
	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0', true );
	header( 'CDN-Cache-Control: no-store', true );
	header( 'Surrogate-Control: no-store', true );

	if ( ! class_exists( 'Pera_ML_Geo_Redirect' ) || ! function_exists( 'pera_ml_url' ) ) {
		wp_send_json_success( null );
	}

	$ml = Pera_ML_Plugin::instance();
	$geo = new Pera_ML_Geo_Redirect( $ml->registry(), $ml->router() );
	if ( 'TR' !== $geo->country() ) {
		wp_send_json_success( null );
	}

	$villa_id = 21286;
	$villa = get_post( $villa_id );
	if ( ! $villa || 'property' !== $villa->post_type || 'publish' !== $villa->post_status || '' !== $villa->post_password ) {
		wp_send_json_success( null );
	}

	$permalink = get_permalink( $villa );
	$url = pera_ml_url( $permalink, 'tr' );
	if ( ! $url || $url === $permalink ) {
		wp_send_json_success( null );
	}

	$image_id = (int) get_post_meta( $villa_id, 'main_image', true );
	$image_attributes = array(
		'class' => 'home-riva-villa__image',
		'alt' => '',
		'loading' => 'lazy',
	);
	$image = wp_get_attachment_image( $image_id, 'large', false, $image_attributes );
	if ( ! $image ) {
		$image = get_the_post_thumbnail( $villa, 'large', $image_attributes );
	}
	if ( ! $image ) {
		wp_send_json_success( null );
	}
	ob_start();
	?>
	<section class="section home-riva-villa" lang="tr" aria-labelledby="home-riva-villa-title">
		<div class="container">
			<a class="home-riva-villa__link content-panel-box" href="<?php echo esc_url( $url ); ?>" hreflang="tr">
				<?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress attachment markup. ?>
				<div class="home-riva-villa__copy">
					<p class="home-riva-villa__location">Riva, Beykoz</p>
					<h2 id="home-riva-villa-title">Riva’da özel havuzlu satılık villa</h2>
					<p>Orman, nehir ve deniz manzaralı, özel bahçeli ve 350 m² brüt kullanım alanına sahip 5+1 villa.</p>
					<span class="pill pill--brand pill--sm">Villayı inceleyin &rarr;</span>
				</div>
			</a>
		</div>
	</section>
	<?php
	wp_send_json_success( array( 'html' => ob_get_clean() ) );
}
add_action( 'wp_ajax_pera_home_riva_villa', 'pera_home_riva_villa' );
add_action( 'wp_ajax_nopriv_pera_home_riva_villa', 'pera_home_riva_villa' );
