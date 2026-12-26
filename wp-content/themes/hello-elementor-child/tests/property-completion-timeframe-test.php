<?php
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', __DIR__ );
$GLOBALS['completion_filter_callbacks'] = array();

class WP_Query {
	private $query_vars = array();
	public function __construct( array $query_vars = array() ) { $this->query_vars = $query_vars; }
	public function get( $key ) { return $this->query_vars[ $key ] ?? null; }
}

class Completion_Timeframe_Test_WPDB {
	public $postmeta = 'wp_postmeta';
	public $posts = 'wp_posts';
	public function prepare( $query, ...$args ) {
		foreach ( $args as $argument ) {
			$query = preg_replace( '/%s/', "'" . addslashes( (string) $argument ) . "'", $query, 1 );
		}
		return $query;
	}
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['completion_filter_callbacks'][ $hook ] = $callback;
}
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_title( $value ) { return strtolower( (string) $value ); }
function wp_unslash( $value ) { return $value; }
function get_query_var( $key ) { return 'paged' === $key ? 1 : 0; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function expect_completion( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL {$message}\n" );
		exit( 1 );
	}
}

$GLOBALS['wpdb'] = new Completion_Timeframe_Test_WPDB();
$theme = dirname( __DIR__ );
require $theme . '/inc/property-archive-query.php';

$anchor = new DateTimeImmutable( '2026-08-31 16:45:00', new DateTimeZone( 'UTC' ) );
expect_completion( '20260831' === pera_property_archive_completion_date_cutoff( 'key_ready', $anchor ), 'key-ready ends today' );
expect_completion( '20270228' === pera_property_archive_completion_date_cutoff( 'within_6_months', $anchor ), 'six-month cutoff clamps to the last calendar day' );
expect_completion( '20270831' === pera_property_archive_completion_date_cutoff( 'within_12_months', $anchor ), '12-month cutoff is relative to today' );
expect_completion( '20280831' === pera_property_archive_completion_date_cutoff( 'within_24_months', $anchor ), '24-month cutoff is relative to today' );
expect_completion( null === pera_property_archive_completion_date_cutoff( 'any', $anchor ), 'default timeframe does not limit results' );
expect_completion( 'any' === pera_property_archive_normalize_completion_timeframe( array( 'within_6_months' ) ), 'malformed timeframe input fails closed' );

$query_args = pera_property_archive_build_args_from_context( array( 'completion_timeframe' => 'within_6_months' ) );
expect_completion( pera_property_archive_completion_date_cutoff( 'within_6_months' ) === ( $query_args['pera_completion_date_until'] ?? '' ), 'shared archive query receives the dynamic upper bound' );
expect_completion( 'publish' === $query_args['post_status'], 'timeframe filtering does not broaden published-only search status' );
$default_args = pera_property_archive_build_args_from_context( array( 'completion_timeframe' => 'invalid' ) );
expect_completion( ! isset( $default_args['pera_completion_date_until'] ), 'invalid timeframe leaves the default query unfiltered' );

$where_filter = $GLOBALS['completion_filter_callbacks']['posts_where'] ?? null;
expect_completion( is_callable( $where_filter ), 'completion-date condition is registered with WordPress queries' );
$where = $where_filter( ' AND 1=1', new WP_Query( array( 'pera_completion_date_until' => '20270228' ) ) );
expect_completion( false !== strpos( $where, 'completion_date' ), 'filter reuses the existing completion_date meta' );
expect_completion( false !== strpos( $where, 'meta_value REGEXP' ), 'only supported stored date formats are considered' );
expect_completion( false !== strpos( $where, 'DAY(LAST_DAY(' ), 'invalid calendar dates are excluded' );
expect_completion( false !== strpos( $where, "'20270228'" ), 'historical completion dates remain within cumulative upper-bound windows' );
expect_completion( false === strpos( $where_filter( ' AND 1=1', new WP_Query() ), 'completion_date' ), 'unknown and missing dates are not treated as key-ready' );
expect_completion( ' AND 1=1' === $where_filter( ' AND 1=1', new WP_Query( array( 'pera_completion_date_until' => 'bad' ) ) ), 'invalid cutoff does not add SQL' );

$archive = file_get_contents( $theme . '/archive-property.php' );
expect_completion( false !== strpos( $archive, "setCompletionTimeframe('any')" ), 'reset restores default pill' );
expect_completion( false !== strpos( $archive, "fd.set('completion_timeframe', getCompletionTimeframe())" ), 'AJAX reads the selected pill' );
$ajax = file_get_contents( $theme . '/inc/ajax-property-archive.php' );
expect_completion( false !== strpos( $archive, 'type="radio" name="completion_timeframe"' ), 'server-rendered filter uses radio pills' );
expect_completion( false !== strpos( $archive, "params.set('completion_timeframe', completionTimeframe)" ), 'share URLs retain the selected timeframe' );
expect_completion( false !== strpos( $archive, "setCompletionTimeframe(params.get('completion_timeframe')" ), 'browser history restores timeframe state' );
expect_completion( false !== strpos( $ajax, "'completion_timeframe'     => \$completion_timeframe" ), 'AJAX search sends the timeframe to the shared query' );
expect_completion( false !== strpos( $ajax, "\$add_args['completion_timeframe'] = \$completion_timeframe" ), 'AJAX pagination retains the timeframe' );
expect_completion( false !== strpos( $ajax, '$facet_args = $args;' ), 'AJAX facet counts use the same filtered query' );
expect_completion( false !== strpos( $ajax, '$found = (int) $q->found_posts;' ), 'result counts come from the filtered result query' );
expect_completion( false !== strpos( $ajax, '\'has_more\'             => ( $paged < $total_pages )' ), 'load-more availability uses the filtered result count' );
foreach ( array(
	'theme.template.archive_property.completion_timeframe',
	'theme.template.archive_property.completion_any',
	'theme.template.archive_property.completion_key_ready',
	'theme.template.archive_property.completion_within_6_months',
	'theme.template.archive_property.completion_within_12_months',
	'theme.template.archive_property.completion_within_24_months',
) as $translation_key ) {
	expect_completion( false !== strpos( $archive, "'" . $translation_key . "'" ), 'multilingual key is literal and discoverable: ' . $translation_key );
}

echo "Property completion timeframe tests passed.\n";
