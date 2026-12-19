<?php
/** Exercise the CLI with the real UI registry, status reader and health inventory. */
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/class-ui-registry.php';
require dirname( __DIR__ ) . '/includes/class-ui.php';
require dirname( __DIR__ ) . '/includes/class-translation-health.php';

function current_time() { return '2026-12-19 12:00:00'; }
function get_option( $key, $default ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; }
function wp_cache_flush() { $GLOBALS['flushed'] = true; }
function is_wp_error() { return false; }
function get_posts() { return array(); }
class Pera_ML_Fields {
	public static function archive_settings_object_id() { return 0; }
	public static function supported_taxonomies() { return array(); }
}
class Pera_ML_Theme_UI_Discovery {
	private $catalogue;
	public function __construct( $catalogue ) { $this->catalogue = $catalogue; }
	public static function approved_directories() { return array(); }
	public function run( $directories ) {
		for ( $i = 0; $i < 253; ++$i ) $this->catalogue->register( "Label $i", "label.$i" );
		return array( 'files_scanned' => 1, 'newly_registered' => 253, 'dynamic_skipped' => 0 );
	}
}
class Pera_ML_Plugin {
	private $catalogue;
	public static function instance() { return new self(); }
	public function __construct() { $this->catalogue = new Pera_ML_UI_Registry(); }
	public function ui_registry() { return $this->catalogue; }
	public function ui() { return new Pera_ML_UI( null, $this, null, $this->catalogue ); }
	public function status() {}
	public function storage() { return $this; }
	public function translator() {}
	public function router() {}
	public function registry() { return $this; }
	public function enabled() {
		return array( 'en' => array( 'source' => true ), 'tr' => array(), 'de' => array(), 'fa' => array() );
	}
	public function get( $type, $id, $field, $language, $source ) {
		if ( 'Label 0' === $source || 'Label 1' === $source ) {
			return array( 'translated_text' => 'Existing', 'is_stale' => 'Label 1' === $source );
		}
		return $GLOBALS['saved'][ $language ][ $field ] ?? null;
	}
}
class Pera_ML_Translation_Health_Orchestrator {
	public function translate( $row, $force ) {
		if ( $force || 'missing' !== $row['status'] ) throw new Exception( 'Unexpected overwrite' );
		$GLOBALS['saved'][ $row['language'] ][ $row['field'] ] = array( 'translated_text' => 'New' );
		return true;
	}
}
function sweep( $args ) {
	ob_start();
	include dirname( __DIR__ ) . '/tools/pera-translate-latest.php';
	return ob_get_clean();
}
foreach ( array( 'force', 'language=tr', 'status=all' ) as $extra ) {
	if ( 0 !== strpos( sweep( array( 'all-missing', $extra ) ), 'ERROR' ) ) throw new Exception( 'Conflicting flag accepted' );
}
$report = sweep( array( 'all-missing', 'dry-run' ) );
if ( isset( $options ) || isset( $flushed ) || isset( $saved ) || false === strpos( $report, '502 missing' ) ) throw new Exception( 'Preview mismatch' );
$report = sweep( array( 'all-missing' ) );
if ( false === strpos( $report, 'Completed: 502' ) || array( 'de' => 251, 'fa' => 251 ) !== array_map( 'count', $saved ) ) throw new Exception( 'Unexpected languages or limit' );
if ( false === strpos( sweep( array( 'all-missing' ) ), 'No incomplete' ) ) throw new Exception( 'Repeated completed work' );
echo "All-missing sweep passed\n";
