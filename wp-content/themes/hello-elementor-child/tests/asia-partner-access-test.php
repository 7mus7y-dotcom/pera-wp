<?php
/** Run with PHP CLI. Invoke once for each country or use the default TR case. */
define( 'ABSPATH', __DIR__ );
function add_action() {}
function add_filter() {}
function is_user_logged_in() { return $GLOBALS['asia_logged_in']; }
function current_user_can( $capability ) { return 'manage_options' === $capability && $GLOBALS['asia_admin']; }

class Pera_ML_Plugin {
	public static function instance() { return new self(); }
	public function registry() {}
	public function router() {}
}
class Pera_ML_Geo_Redirect {
	public static function enabled() { return $GLOBALS['asia_geo_ready']; }
	public function __construct( $registry, $router ) {}
	public function country() { return $GLOBALS['asia_country']; }
}

require dirname( __DIR__ ) . '/inc/modules/asia-partners.php';

function check_asia( $expected, $actual, $label ) {
	if ( $expected !== $actual ) throw new RuntimeException( $label );
}

$GLOBALS['asia_country'] = $argv[1] ?? 'TR';
$GLOBALS['asia_geo_ready'] = false;
$GLOBALS['asia_logged_in'] = false;
$GLOBALS['asia_admin'] = false;
$_GET = array( 'asia_partner_preview' => 'landing' );
check_asia( false, pera_asia_partner_allowed(), 'public preview is rejected when geo is unavailable' );
$GLOBALS['asia_logged_in'] = true;
check_asia( false, pera_asia_partner_allowed(), 'non-admin preview is rejected' );
$GLOBALS['asia_admin'] = true;
check_asia( true, pera_asia_partner_allowed(), 'admin can preview outside the target countries' );
$_GET['asia_partner_preview'] = array( 'landing' );
check_asia( false, pera_asia_partner_allowed(), 'malformed preview cannot bypass geo' );
$GLOBALS['asia_geo_ready'] = true;
$_GET = array();
check_asia( in_array( $GLOBALS['asia_country'], array( 'CN', 'HK', 'SG' ), true ), pera_asia_partner_allowed(), 'country allowlist' );
echo "Asia partnership access tests passed\n";
