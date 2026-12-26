<?php
// CLI regression tests with the actual CRM country, formatting and contact helpers.
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( $value ); }
function sanitize_email( $value ) { return $value; }
function is_multisite() { return false; }
function home_url( $path ) { return 'https://example.test' . $path; }
function get_userdata( $id ) { return (object) array( 'ID' => $id ); }
function pera_accounts_public_user( $user ) { return true; }
function pera_accounts_pending( $id ) { return $GLOBALS['pending']; }
function get_user_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['meta'][ $key ] = $value; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['contact'][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['contact'][ $key ] = $value; }
function get_posts( $args ) { return $GLOBALS['matches']; }
function peracrm_get_client_linked_user_id( $id ) { return $GLOBALS['owner']; }
function peracrm_sync_public_registration_to_client( $id, $args ) {
    $GLOBALS['calls']++;
    return array( 'ok' => true );
}
function check( $ok, $name ) { if ( ! $ok ) throw new RuntimeException( $name ); }

$crm = dirname( __DIR__, 2 ) . '/peracrm/inc/';
require $crm . 'helpers.php';
require $crm . 'phone-countries.php';
require $crm . 'services/client_service.php';
require dirname( __DIR__ ) . '/accounts.php';
require dirname( __DIR__ ) . '/crm.php';

foreach ( array(
    array( '+90', '', '' ),
    array( '+90', '0532 123 45 67', '+905321234567' ),
    array( '+44', '07700 900123', '+447700900123' ),
    array( '+90', '+44 (0)7700 900123', '+447700900123' ),
    array( '+90', '0044 7700 900123', '+447700900123' ),
    array( '+999', '5551234567', false ),
    array( '+90', '123', false ),
    array( '+90', '555abc1234567', false ),
    array( '+90', array(), false ),
) as $i => [ $country, $national, $expected ] ) {
    check( pera_accounts_registration_phone( array( 'phone_country' => $country, 'phone_national' => $national ) ) === $expected, "Phone case $i" );
}
$meta = array( 'phone' => '+447700900123', 'crm_client_id' => 45, 'pera_registered_via_public_form' => '1' );
$pending = true;
$matches = $contact = array();
$calls = 0;
$owner = 7;
pera_accounts_sync( 7 );
check( 0 === $calls && ! $contact, 'Verification required' );
$pending = false;
$owner = 8;
pera_accounts_sync( 7 );
check( ! $contact, 'Conflicting email link' );
$owner = 7;
$matches = array( 123 );
pera_accounts_sync( 7 );
check( ! $contact, 'Phone belongs to another contact' );
$matches = array();
$contact = array( 'crm_phone' => '+905321234567' );
unset( $meta['pera_registration_sync'] );
pera_accounts_sync( 7 );
check( array( 'crm_phone' => '+905321234567' ) === $contact, 'Existing phone preserved' );
$contact = array();
unset( $meta['pera_registration_sync'] );
pera_accounts_sync( 7 );
check( '+447700900123' === $contact['crm_phone'] && $contact['crm_phone'] === $contact['_peracrm_phone'], 'Both phone fields populated' );
echo "Registration phone checks passed\n";
