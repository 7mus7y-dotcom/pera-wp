<?php
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
class WP_Error { public $code; public function __construct( $code ) { $this->code = $code; } }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_json_encode( $v ) { return json_encode( $v, JSON_UNESCAPED_SLASHES ); }
$GLOBALS['options'] = $GLOBALS['transients'] = $GLOBALS['scheduled'] = array();
function get_option( $k, $d = null ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['options'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); }
function wp_next_scheduled( $hook ) { return $GLOBALS['scheduled'][ $hook ] ?? false; }
function wp_schedule_single_event( $timestamp, $hook ) { $GLOBALS['scheduled'][ $hook ] = $timestamp; return true; }
function sanitize_text_field( $v ) { return preg_replace( '/[^A-Za-z]/', '', $v ); }
function wp_unslash( $v ) { return $v; }
function wp_safe_remote_get() { return $GLOBALS['http_response']; }
function wp_remote_retrieve_response_code( $v ) { return $v['response']['code'] ?? 0; }
function wp_remote_retrieve_body( $v ) { return $v['body'] ?? ''; }
require dirname( __DIR__ ) . '/includes/interface-provider.php';
require dirname( __DIR__ ) . '/includes/class-formatter.php';
require dirname( __DIR__ ) . '/includes/class-preference.php';
require dirname( __DIR__ ) . '/includes/class-rates.php';
require dirname( __DIR__ ) . '/includes/class-ecb-provider.php';
require dirname( __DIR__ ) . '/includes/functions.php';
require dirname( __DIR__ ) . '/includes/class-assets.php';
function ok( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); } }
$now = time();
$snapshot = Pera_Currency_Rates::make_snapshot( array( 'USD' => 1, 'EUR' => .86, 'GBP' => .75, 'CNY' => 7.0 ), 'test', '2026-09-02', $now );
update_option( Pera_Currency_Rates::OPTION, $snapshot );
foreach ( json_decode( file_get_contents( __DIR__ . '/fixtures/golden.json' ), true ) as $fixture ) {
	$s = Pera_Currency_Rates::make_snapshot( array( 'USD' => 1, 'EUR' => $fixture['currency'] === 'EUR' ? $fixture['rate'] : .86, 'GBP' => $fixture['currency'] === 'GBP' ? $fixture['rate'] : .75, 'CNY' => $fixture['currency'] === 'CNY' ? $fixture['rate'] : 7.0 ), 'test', '2026-09-02', $now );
	$GLOBALS['transients'][ Pera_Currency_Rates::CACHE ] = $s;
	$ref = new ReflectionProperty( Pera_Currency_Rates::class, 'runtime' ); $ref->setAccessible( true ); $ref->setValue( null, null );
	ok( pera_currency_format( $fixture['usd'], $fixture['currency'] ) === $fixture['expected'], 'golden ' . $fixture['currency'] );
}
foreach ( json_decode( file_get_contents( __DIR__ . '/fixtures/ranges.json' ), true ) as $fixture ) {
	$max    = array_key_exists( 'max', $fixture ) ? $fixture['max'] : null;
	$result = pera_currency_format_range( $fixture['min'], $max, 'EUR' );
	ok( $result['valid'] === $fixture['valid'], 'range validity: ' . $fixture['name'] );
	if ( $fixture['valid'] ) {
		ok( $result['min'] === $fixture['minText'] && $result['max'] === $fixture['maxText'], 'range text: ' . $fixture['name'] );
	}
}
ok( array_keys( pera_currency_get_supported() ) === array( 'USD', 'EUR', 'GBP', 'CNY' ), 'exact allowlist' );
ok( null === pera_currency_convert( -1 ) && null === pera_currency_convert( '1,000' ) && null === pera_currency_convert( INF ), 'invalid amounts' );
ok( null === pera_currency_get_rate( 'CAD' ), 'unsupported currency' );
ok( Pera_Currency_Rates::state( $snapshot, $now + 10 ) === 'fresh', 'fresh state' );
ok( Pera_Currency_Rates::state( $snapshot, $now + 86400 ) === 'stale', 'stale state' );
ok( Pera_Currency_Rates::state( $snapshot, $now + 700000 ) === 'expired', 'expired state' );
$id = Pera_Currency_Rates::make_snapshot( $snapshot['rates'], 'test', '2026-09-02', $now );
ok( $id['snapshot_id'] === $snapshot['snapshot_id'], 'deterministic identifier' );
$provider_date = gmdate( 'Y-m-d', $now );
$xml = '<?xml version="1.0"?><Envelope><Cube><Cube time="' . $provider_date . '"><Cube currency="USD" rate="1.2"/><Cube currency="GBP" rate="0.9"/><Cube currency="CNY" rate="8.4"/></Cube></Cube></Envelope>';
$ecb = Pera_Currency_ECB_Provider::parse( $xml, $now );
ok( ! is_wp_error( $ecb ) && abs( $ecb['rates']['EUR'] - ( 1 / 1.2 ) ) < 0.000001 && abs( $ecb['rates']['GBP'] - .75 ) < 0.000001 && abs( $ecb['rates']['CNY'] - 7.0 ) < 0.000001, 'ECB normalization' );
$xml_with_date = static function ( $date ) use ( $xml, $provider_date ) {
	return str_replace( 'time="' . $provider_date . '"', 'time="' . $date . '"', $xml );
};
ok( ! is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ) ), $now ) ), 'previous business day provider date' );
ok( ! is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( gmdate( 'Y-m-d', $now - ( 3 * DAY_IN_SECONDS ) ) ), $now ) ), 'weekend-gap provider date' );
ok( ! is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( gmdate( 'Y-m-d', $now - ( 6 * DAY_IN_SECONDS ) ) ), $now ) ), 'holiday-gap provider date within limit' );
ok( ! is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( gmdate( 'Y-m-d', $now - Pera_Currency_ECB_Provider::MAX_PROVIDER_AGE ) ), $now ) ), 'provider date at age limit' );
ok( is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( gmdate( 'Y-m-d', $now - ( 8 * DAY_IN_SECONDS ) ) ), $now ) ), 'provider date older than limit' );
ok( is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( gmdate( 'Y-m-d', $now + ( 2 * DAY_IN_SECONDS ) ) ), $now ) ), 'future provider date' );
ok( is_wp_error( Pera_Currency_ECB_Provider::parse( $xml_with_date( '2026-02-30' ), $now ) ), 'malformed provider date' );
ok( is_wp_error( Pera_Currency_ECB_Provider::parse( str_replace( 'currency="GBP"', 'currency="JPY"', $xml ), $now ) ), 'partial rejection' );
ok( is_wp_error( Pera_Currency_ECB_Provider::parse( str_replace( 'currency="CNY"', 'currency="JPY"', $xml ), $now ) ), 'missing CNY rejection' );
$GLOBALS['http_response'] = array( 'response' => array( 'code' => 503 ), 'body' => '' );
ok( is_wp_error( ( new Pera_Currency_ECB_Provider() )->fetch_rates() ), 'HTTP failure' );
$GLOBALS['http_response'] = new WP_Error( 'timeout' );
ok( is_wp_error( ( new Pera_Currency_ECB_Provider() )->fetch_rates() ), 'transport failure' );
$GLOBALS['transients'][ Pera_Currency_Rates::CACHE ] = false; $GLOBALS['options'][ Pera_Currency_Rates::OPTION ] = $snapshot; $ref->setValue( null, null );
ok( Pera_Currency_Rates::snapshot()['snapshot_id'] === $snapshot['snapshot_id'], 'LKG restore' );
$GLOBALS['options'][ Pera_Currency_Rates::DATA_VERSION_OPTION ] = 1;
$GLOBALS['transients'][ Pera_Currency_Rates::CACHE ] = $snapshot;
Pera_Currency_Rates::maybe_schedule_upgrade_refresh();
ok( ! isset( $GLOBALS['transients'][ Pera_Currency_Rates::CACHE ] ), 'upgrade clears the incompatible cached snapshot' );
ok( ! empty( $GLOBALS['scheduled'][ Pera_Currency_Rates::UPGRADE_CRON ] ), 'upgrade schedules a background CNY refresh' );
ok( 2 === $GLOBALS['options'][ Pera_Currency_Rates::DATA_VERSION_OPTION ], 'upgrade data version recorded after scheduling' );
// A CLI-created snapshot must remain usable when the web SAPI encodes floats differently.
$precision = ini_set( 'serialize_precision', '-1' );
$rates = array( 'USD' => 1, 'EUR' => 1 / 1.0695, 'GBP' => .83718 / 1.0695, 'CNY' => 7.1433 / 1.0695 );
$cli = Pera_Currency_Rates::make_snapshot( $rates, 'ecb', '2026-12-24', $now );
ok( '57a28a2816ffb78752156a1056554122bc9b5f9edd1cde1f489f0a70f20dcb35' === $cli['snapshot_id'], 'existing CLI identity is preserved' );
$GLOBALS['options'][ Pera_Currency_Rates::OPTION ] = $cli;
foreach ( array( '14', '17', '100' ) as $web_precision ) {
	ini_set( 'serialize_precision', $web_precision );
	delete_transient( Pera_Currency_Rates::CACHE );
	$ref->setValue( null, null );
	$config = Pera_Currency_Assets::config();
	ok( 'fresh' === $config['state'] && $rates === $config['rates'] && $config['snapshotId'] === $cli['snapshot_id'], 'web settings retain all CLI rates' );
	ok( $web_precision === ini_get( 'serialize_precision' ), 'restore web precision' );
}
ini_set( 'serialize_precision', $precision );
$bad = $cli;
$bad['rates']['GBP'] += .01;
ok( ! Pera_Currency_Rates::validate_snapshot( $bad ), 'changed rates are still rejected' );
echo "PHP currency tests passed\n";
