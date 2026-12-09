<?php
/**
 * Locate stored WhatsApp references for the selected site.
 * Usage: wp --url=<site-url> eval-file tools/audit-whatsapp.php
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

global $wpdb;

$patterns = array( 'wa[.]me|whatsapp[.]com|whatsapp:|wa[.]link' );
$numbers  = array_unique( array( '905452054356', preg_replace( '/\D+/', '', (string) get_option( 'pera_whatsapp_number', '' ) ) ) );
foreach ( $numbers as $number ) {
	if ( strlen( $number ) < 7 ) {
		continue;
	}
	// Match international, Turkish national and locally formatted representations.
	$variants = substr( $number, 0, 2 ) === '90' && strlen( $number ) === 12
		? array( $number, '0' . substr( $number, 2 ), substr( $number, 2 ) )
		: array( $number );
	foreach ( $variants as $variant ) {
		$patterns[] = '(^|[^0-9])' . implode( '[[:space:]().-]*', str_split( $variant ) ) . '([^0-9]|$)';
	}
}

$tables = array(
	$wpdb->posts   => array( 'ID', 'post_type', array( 'post_content', 'post_excerpt', 'post_title', 'post_content_filtered' ) ),
	$wpdb->postmeta => array( 'meta_id', "CONCAT(post_id, ':', meta_key)", array( 'meta_value' ) ),
	$wpdb->options => array( 'option_id', 'option_name', array( 'option_value' ) ),
	$wpdb->terms   => array( 'term_id', 'slug', array( 'name' ) ),
	$wpdb->term_taxonomy => array( 'term_taxonomy_id', 'taxonomy', array( 'description' ) ),
	$wpdb->termmeta => array( 'meta_id', "CONCAT(term_id, ':', meta_key)", array( 'meta_value' ) ),
);
$optional_tables = array(
	$wpdb->prefix . 'pera_ml_translations' => array( 'id', "CONCAT(object_type, ':', object_id, ':', field_key, ':', language)", array( 'source_text', 'translated_text' ) ),
	$wpdb->prefix . 'peracrm_campaign_configuration' => array( 'id', "''", array( 'document_json' ) ),
	$wpdb->prefix . 'peracrm_campaign_drafts' => array( 'id', 'language', array( 'document_json' ) ),
	$wpdb->prefix . 'peracrm_campaign_content_snapshots' => array( 'id', 'campaign_id', array( 'payload_json' ) ),
);

foreach ( $optional_tables as $table => $spec ) {
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	if ( $wpdb->last_error ) {
		WP_CLI::error( "Could not check for {$table}." );
	}
	if ( $exists === $table ) {
		$tables[ $table ] = $spec;
	}
}

$matches = array();
$pattern = implode( '|', $patterns );
foreach ( $tables as $table => list( $id, $context, $columns ) ) {
	$exclude_setting = $table === $wpdb->options ? " AND option_name <> 'pera_whatsapp_number'" : '';
	foreach ( $columns as $column ) {
		// Only return row locators. Options and metadata can contain private values.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT {$id} AS row_id, {$context} AS context FROM {$table} WHERE LOWER({$column}) REGEXP %s{$exclude_setting} ORDER BY {$id}",
				$pattern
			),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			WP_CLI::error( "Could not audit {$table}.{$column}." );
		}
		foreach ( $rows as $row ) {
			$matches[] = array( 'table' => $table, 'row_id' => $row['row_id'], 'column' => $column, 'context' => $row['context'] );
		}
	}
}

\WP_CLI\Utils\format_items( 'table', $matches, array( 'table', 'row_id', 'column', 'context' ) );
WP_CLI::success( sprintf( '%d matching fields. Review their purpose before making any changes.', count( $matches ) ) );
