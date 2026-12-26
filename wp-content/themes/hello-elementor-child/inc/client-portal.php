<?php
defined( 'ABSPATH' ) || exit;
if ( ! defined( 'PERA_CLIENT_ACCOUNTS' ) ) {
    // Existing pending accounts must remain locked even during a plugin rollback.
    if ( is_readable( WP_PLUGIN_DIR . '/pera-client-accounts/access.php' ) ) {
        require_once WP_PLUGIN_DIR . '/pera-client-accounts/access.php';
    }
    add_action( 'template_redirect', static function () {
        if ( is_page( array( 'register', 'client-portal' ) ) ) {
            wp_safe_redirect( home_url( '/my-favourites/' ) );
            exit;
        }
    }, -1 );
}
