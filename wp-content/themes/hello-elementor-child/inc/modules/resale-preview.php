<?php
defined( 'ABSPATH' ) || exit;

function pera_resale_preview_requested() {
    return isset( $_GET['preview_resale'] );
}

function pera_resale_preview_url( $post_id, $uuid ) {
    return add_query_arg( array( 'preview_resale' => '1', 'resale_unit' => $uuid ), get_permalink( $post_id ) );
}

add_action( 'template_redirect', static function () {
    if ( ! pera_resale_preview_requested() ) return;
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    header( 'Cache-Control: private, no-store, max-age=0', true );
    header( 'CDN-Cache-Control: no-store', true );
    header( 'Surrogate-Control: no-store', true );
    header( 'X-Robots-Tag: noindex, nofollow', true );
    if ( ! is_singular( 'property' ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'get_field' ) ) {
        wp_die( 'Preview unavailable.', '', array( 'response' => 404 ) );
    }
    $uuid = isset( $_GET['resale_unit'] ) && is_string( $_GET['resale_unit'] ) ? wp_unslash( $_GET['resale_unit'] ) : '';
    $rows = get_field( 'field_pera_resale_inventory', get_queried_object_id() );
    foreach ( (array) $rows as $row ) {
        if ( is_array( $row ) && $uuid !== '' && ( $row['unit_id'] ?? '' ) === $uuid ) {
            $GLOBALS['pera_resale_preview_unit'] = $row;
            $GLOBALS['pera_resale_preview_rows'] = $rows;
            return;
        }
    }
    wp_die( 'Resale unit not found.', '', array( 'response' => 404 ) );
}, 0 );

add_filter( 'redirect_canonical', static function ( $url ) {
    return pera_resale_preview_requested() ? false : $url;
} );
add_filter( 'template_include', static function ( $template ) {
    return isset( $GLOBALS['pera_resale_preview_unit'] ) && current_user_can( 'manage_options' )
        ? get_stylesheet_directory() . '/single-property-resale.php' : $template;
}, 99 );

add_action( 'acf/render_field/key=field_pera_resale_unit_id', static function ( $field ) {
    if ( ! current_user_can( 'manage_options' ) || empty( $field['value'] ) || ! is_string( $field['value'] ) ) return;
    $id = get_the_ID();
    if ( get_post_type( $id ) !== 'property' ) return;
    echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( pera_resale_preview_url( $id, $field['value'] ) ) . '">Preview saved resale</a></p>';
} );
