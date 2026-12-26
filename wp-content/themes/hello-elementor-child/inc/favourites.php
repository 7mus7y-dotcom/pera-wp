<?php
defined( 'ABSPATH' ) || exit;
// Keep existing shortlists working between deploying the theme and activating My Pera.
if ( is_readable( WP_PLUGIN_DIR . '/pera-client-accounts/favourites.php' ) ) {
    require_once WP_PLUGIN_DIR . '/pera-client-accounts/favourites.php';
} elseif ( ! function_exists( 'pera_get_user_favourites' ) ) {
    function pera_get_user_favourites( int $id ): array {
        return array_filter( array_map( 'absint', (array) get_user_meta( $id, 'pera_favourites', true ) ) );
    }
}
