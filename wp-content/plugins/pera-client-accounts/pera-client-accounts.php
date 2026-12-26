<?php
/**
 * Plugin Name: Pera Client Accounts
 * Description: Public My Pera accounts, verification, CRM registration and saved properties.
 * Version: 1.0.0
 * Requires PHP: 8.0
 */
defined( 'ABSPATH' ) || exit;
define( 'PERA_CLIENT_ACCOUNTS', true );
require_once __DIR__ . '/access.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/favourites.php';
require_once __DIR__ . '/crm.php';

register_activation_hook( __FILE__, 'pera_register_core_client_pages' );

add_action( 'template_redirect', static function () {
    if ( ! is_page( array( 'client-portal', 'register', 'client-login', 'client-forgot-password', 'my-favourites' ) ) ) {
        return;
    }
    defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    if ( is_page( 'client-portal' ) && is_user_logged_in() && ! pera_accounts_public_user( wp_get_current_user() ) ) {
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }
}, -2 );

add_action( 'admin_notices', static function () {
    if ( current_user_can( 'manage_options' ) && ( ! pera_public_register_turnstile_site_key() || ! pera_public_register_turnstile_secret_key() ) ) {
        echo '<div class="notice notice-warning"><p>My Pera registration requires PERA_TURNSTILE_SITE_KEY and PERA_TURNSTILE_SECRET_KEY in wp-config.php.</p></div>';
    }
} );

add_action( 'admin_post_pera_account_password', static function () {
    check_admin_referer( 'pera_account_password' );
    $user = wp_get_current_user();
    if ( ! pera_accounts_public_user( $user ) || pera_accounts_pending( $user->ID ) ) {
        wp_die( 'Access denied.', '', array( 'response' => 403 ) );
    }
    $old = (string) wp_unslash( $_POST['current_password'] ?? '' );
    $new = (string) wp_unslash( $_POST['new_password'] ?? '' );
    if ( strlen( $new ) < 8 || strlen( $new ) > 4096 || trim( $new ) !== $new
        || $new !== wp_unslash( $_POST['confirm_password'] ?? '' )
        || ! wp_check_password( $old, $user->user_pass, $user->ID ) ) {
        wp_safe_redirect( home_url( '/client-portal/?password_error=1#security' ) );
        exit;
    }
    reset_password( $user, $new );
    WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
    wp_logout();
    wp_safe_redirect( home_url( '/client-login/?changed=1' ) );
    exit;
} );

add_action( 'wp_enqueue_scripts', static function () {
    wp_enqueue_style( 'pera-client-accounts', plugins_url( 'accounts.css', __FILE__ ), array(), '1.0.0' );
} );

add_action( 'wp_footer', static function () {
    if ( ! is_user_logged_in() && ( 'sent' === ( $_GET['enquiry'] ?? '' ) || 'sent' === ( $_GET['sr_status'] ?? '' ) ) ) {
        echo '<aside id="pera-save-prompt" role="status"><a href="' . esc_url( home_url( '/register/' ) ) . '">'
            . esc_html__( 'Create a My Pera account to keep your shortlist', 'pera-client-accounts' ) . '</a></aside>';
    } elseif ( ! is_user_logged_in() && wp_script_is( 'pera-favourites', 'enqueued' ) ) {
        echo '<aside id="pera-save-prompt" role="status" hidden><a href="' . esc_url( home_url( '/register/' ) ) . '">'
            . esc_html__( 'Create an account to save your favourites across devices', 'pera-client-accounts' ) . '</a></aside>';
    }
}, 5 );

// Keep WP admin-post, AJAX and staff sessions on their existing paths.
add_action( 'admin_init', static function () {
    global $pagenow;
    if ( ! wp_doing_ajax() && ! in_array( $pagenow, array( 'admin-post.php', 'async-upload.php' ), true )
        && pera_accounts_public_user( wp_get_current_user() ) ) {
        wp_safe_redirect( home_url( '/client-portal/' ) );
        exit;
    }
} );
add_filter( 'show_admin_bar', static fn( $show ) => $show && ! pera_accounts_public_user( wp_get_current_user() ) );
