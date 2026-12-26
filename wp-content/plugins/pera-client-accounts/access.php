<?php
defined( 'ABSPATH' ) || exit;

function pera_accounts_public_user( $user ) {
    return $user instanceof WP_User && $user->roles
        && ! array_diff( $user->roles, array( 'lead', 'client', 'subscriber' ) )
        && ! user_can( $user, 'manage_options' ) && ! user_can( $user, 'edit_posts' )
        && ! ( is_multisite() && is_super_admin( $user->ID ) )
        && ! ( function_exists( 'peracrm_membership_user_is_protected' ) && peracrm_membership_user_is_protected( $user ) );
}

function pera_accounts_pending( $id ) {
    return '1' === get_user_meta( $id, 'pera_registered_via_public_form', true )
        && '1' !== get_user_meta( $id, 'pera_email_verified', true );
}

function pera_accounts_authenticate( $result ) {
    if ( $result instanceof WP_User && pera_accounts_pending( $result->ID ) && pera_accounts_public_user( $result ) ) {
        return new WP_Error( 'pera_pending', sprintf(
            __( 'Verify your email before signing in. <a href="%s">Request a new link</a>.', 'pera-client-accounts' ),
            esc_url( home_url( '/client-login/#resend' ) )
        ) );
    }
    return $result;
}
add_filter( 'authenticate', 'pera_accounts_authenticate', PHP_INT_MAX );
