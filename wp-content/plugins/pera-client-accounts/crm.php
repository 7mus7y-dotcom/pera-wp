<?php
defined( 'ABSPATH' ) || exit;

// Only a reciprocal link on the CRM site can expose or edit a client profile.
function pera_accounts_client_id( $id ) {
    if ( ! function_exists( 'peracrm_with_target_blog' ) || ! function_exists( 'peracrm_get_client_linked_user_id' )
        || ! pera_accounts_public_user( get_userdata( $id ) ) || pera_accounts_pending( $id ) ) {
        return 0;
    }
    $client = (int) get_user_meta( $id, 'crm_client_id', true );
    return $client > 0 && (int) peracrm_with_target_blog( static fn() => peracrm_get_client_linked_user_id( $client ) ) === (int) $id ? $client : 0;
}

function pera_accounts_sync( $id ) {
    if ( ! function_exists( 'peracrm_sync_public_registration_to_client' )
        || '1' !== get_user_meta( $id, 'pera_registered_via_public_form', true )
        || pera_accounts_pending( $id ) || ! pera_accounts_public_user( get_userdata( $id ) )
        || 'linked' === get_user_meta( $id, 'pera_registration_sync', true ) ) {
        return;
    }
    $result = peracrm_sync_public_registration_to_client( $id, array( 'source_url' => home_url( '/register/' ) ) );
    $client = ! empty( $result['ok'] ) ? pera_accounts_client_id( $id ) : 0;
    $status = $client ? 'linked' : 'pending';
    // Resolve ownership by verified email first. Never use an unverified phone as a linking key.
    if ( $client ) {
        $phone = (string) get_user_meta( $id, 'phone', true );
        if ( '' !== $phone && function_exists( 'peracrm_phone_match_ids' ) && function_exists( 'peracrm_sync_client_contact_meta' ) ) {
            peracrm_with_target_blog( static function () use ( $client, $phone ) {
                if ( get_post_meta( $client, '_peracrm_phone', true ) || get_post_meta( $client, 'crm_phone', true )
                    || peracrm_phone_match_ids( $phone ) ) {
                    return;
                }
                peracrm_sync_client_contact_meta( $client, '', $phone );
            } );
        }
    }
    update_user_meta( $id, 'pera_registration_sync', $status );
}

add_action( 'wp_login', static function ( $login, $user ) {
    pera_accounts_sync( $user->ID );
}, 25, 2 );

add_action( 'pera_accounts_saved', static function ( $id ) {
    if ( function_exists( 'peracrm_sync_theme_favourites_to_client' ) && '1' === get_user_meta( $id, 'pera_share_shortlist', true ) ) {
        $client = pera_accounts_client_id( $id );
        if ( $client ) {
            peracrm_with_target_blog( static fn() => peracrm_sync_theme_favourites_to_client( $id, $client ) );
        }
    }
} );
