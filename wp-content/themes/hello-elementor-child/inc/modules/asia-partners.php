<?php
/** Regional access and preview for the Asia partnership page. */
defined( 'ABSPATH' ) || exit;

function pera_asia_partner_markets() {
	return array( 'CN', 'HK', 'SG' );
}

function pera_asia_partner_geo_ready() {
	return class_exists( 'Pera_ML_Geo_Redirect' ) && Pera_ML_Geo_Redirect::enabled();
}

function pera_asia_partner_preview() {
	$value = $_GET['asia_partner_preview'] ?? '';
	return in_array( $value, array( '1', 'landing' ), true )
		&& is_user_logged_in() && current_user_can( 'manage_options' ) ? $value : '';
}

function pera_asia_partner_allowed() {
	if ( pera_asia_partner_preview() ) return true;
	if ( ! pera_asia_partner_geo_ready() ) return false;

	static $allowed = null;
	if ( null === $allowed ) {
		$ml = Pera_ML_Plugin::instance();
		$geo = new Pera_ML_Geo_Redirect( $ml->registry(), $ml->router() );
		$allowed = in_array( $geo->country(), pera_asia_partner_markets(), true );
	}
	return $allowed;
}

function pera_asia_partner_home_request() {
	return is_front_page() || is_page_template( 'home-page.php' );
}

function pera_asia_partner_landing_request() {
	return is_page_template( 'page-asia-partners.php' )
		|| ( 'landing' === pera_asia_partner_preview() && pera_asia_partner_home_request() );
}

function pera_asia_partner_url() {
	$preview = pera_asia_partner_preview();
	if ( $preview ) {
		return add_query_arg( 'asia_partner_preview', 'landing', pera_ml_home_url() );
	}

	$page = get_page_by_path( 'asia-partners' );
	if ( ! $page || 'publish' !== $page->post_status || 'page-asia-partners.php' !== get_page_template_slug( $page ) ) return '';
	return pera_ml_url( get_permalink( $page ) );
}

function pera_asia_partner_no_store() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	if ( headers_sent() ) return;
	nocache_headers();
	header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
	header( 'CDN-Cache-Control: no-store', true );
	header( 'Surrogate-Control: no-store', true );
}

add_action( 'wp', function () {
	$landing = pera_asia_partner_landing_request();
	$regional_home = pera_asia_partner_home_request() && ( pera_asia_partner_geo_ready() || pera_asia_partner_preview() );
	if ( ! $landing && ! $regional_home ) return;

	// Both eligible and ineligible homepage variants must bypass shared caches.
	pera_asia_partner_no_store();
	if ( $landing || pera_asia_partner_preview() ) header( 'X-Robots-Tag: noindex', false );
}, 0 );

add_action( 'template_redirect', function () {
	if ( ! pera_asia_partner_landing_request() || pera_asia_partner_allowed() ) return;
	wp_safe_redirect( pera_ml_url( home_url( '/book-a-consultancy/' ) ), 302, 'Pera regional partner page' );
	exit;
}, -110 );

add_filter( 'template_include', function ( $template ) {
	if ( 'landing' === pera_asia_partner_preview() && pera_asia_partner_home_request() ) {
		return get_stylesheet_directory() . '/page-asia-partners.php';
	}
	return $template;
} );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! pera_asia_partner_allowed() ) return;
	if ( ! pera_asia_partner_landing_request() && ( ! pera_asia_partner_home_request() || ! pera_asia_partner_url() ) ) return;
	$path = '/css/asia-partners.css';
	wp_enqueue_style( 'pera-asia-partners', get_stylesheet_directory_uri() . $path, array( 'pera-main-css' ), pera_get_asset_version( $path ) );
} );

// Run before both the shared email handler and the CRM enquiry intake.
add_action( 'init', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['sr_action'] ) || 'asia-partner' !== ( $_POST['form_context'] ?? '' ) ) return;

	if ( ! pera_asia_partner_allowed() ) {
		pera_asia_partner_no_store();
		wp_safe_redirect( pera_ml_url( home_url( '/book-a-consultancy/' ) ), 303, 'Pera regional partner form' );
		exit;
	}

	$market = $_POST['sr_partner_market'] ?? '';
	$firm = isset( $_POST['sr_partner_firm'] ) && is_string( $_POST['sr_partner_firm'] )
		? sanitize_text_field( wp_unslash( $_POST['sr_partner_firm'] ) ) : '';
	$message = isset( $_POST['sr_message'] ) && is_string( $_POST['sr_message'] )
		? sanitize_textarea_field( wp_unslash( $_POST['sr_message'] ) ) : '';
	if ( ! in_array( $market, pera_asia_partner_markets(), true ) || '' === $firm || '' === $message ) {
		$return = wp_get_referer() ?: home_url( '/asia-partners/' );
		wp_safe_redirect( add_query_arg( 'sr_status', 'failed', $return ) . '#contact', 303 );
		exit;
	}

	$_POST['sr_message'] = wp_slash( 'Firm: ' . $firm . "\nMarket: " . $market . "\n\n" . $message );
}, 8 );
