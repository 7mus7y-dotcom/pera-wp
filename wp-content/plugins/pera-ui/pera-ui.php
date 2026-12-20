<?php
/**
 * Plugin Name: Pera UI
 * Description: Shared, opt-in interface components and a private design system gallery.
 * Version: 1.0.0
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

const PERA_UI_VERSION = '1.0.0';
define( 'PERA_UI_ASSETS', plugin_dir_url( __FILE__ ) . 'assets/' );
require_once __DIR__ . '/assets/loader.php';

/** Only load the kit on screens that explicitly request it. */
function pera_ui_enqueue(): void {
    pera_ui_v1_load( PERA_UI_ASSETS, PERA_UI_VERSION );
}

function pera_ui_gallery_url(): string {
    return home_url( '/manage/design-system/' );
}

function pera_ui_gallery_route(): void {
    $uri = wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) );
    $path = wp_parse_url( $uri, PHP_URL_PATH );
    if ( ! is_string( $path ) || untrailingslashit( $path ) !== untrailingslashit( wp_parse_url( pera_ui_gallery_url(), PHP_URL_PATH ) ) ) {
        return;
    }
    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }
    nocache_headers();
    header( 'Cache-Control: private, no-store, max-age=0', true );
    header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( wp_login_url( pera_ui_gallery_url() ) );
        exit;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Administrator access required.', 'pera-ui' ), '', array( 'response' => 403 ) );
    }
    status_header( 200 );
    $base = PERA_UI_ASSETS;
    pera_ui_enqueue();
    wp_enqueue_style( 'pera-ui-gallery', $base . 'css/gallery.css', array( 'pera-ui-v1' ), PERA_UI_VERSION );
    wp_enqueue_script( 'pera-ui-gallery', $base . 'js/gallery.js', array( 'pera-ui-v1' ), PERA_UI_VERSION, false );
    require __DIR__ . '/views/gallery.php';
    exit;
}
add_action( 'template_redirect', 'pera_ui_gallery_route', -210 );
