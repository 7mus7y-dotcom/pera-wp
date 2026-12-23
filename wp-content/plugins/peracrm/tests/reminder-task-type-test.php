<?php
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', __DIR__ );
$GLOBALS['reminder_type_test_meta'] = array();

function __( $text, $domain = '' ) { return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_slash( $value ) { return $value; }
function peracrm_table( $name ) { return 'wp_' . $name; }
function peracrm_now_mysql() { return '2026-12-22 12:00:00'; }
function get_post_meta( $post_id, $key, $single = false ) { return $GLOBALS['reminder_type_test_meta'][ $post_id ][ $key ] ?? ''; }
function update_post_meta( $post_id, $key, $value, $previous = null ) {
	$current = $GLOBALS['reminder_type_test_meta'][ $post_id ][ $key ] ?? '';
	if ( null !== $previous && $current !== $previous ) {
		return false;
	}
	$GLOBALS['reminder_type_test_meta'][ $post_id ][ $key ] = $value;
	return true;
}

class Reminder_Type_Test_WPDB {
	public $prefix = 'wp_';
	public function prepare( $query, ...$args ) { return $query; }
	public function get_var( $query ) { return ''; }
}
$GLOBALS['wpdb'] = new Reminder_Type_Test_WPDB();

require dirname( __DIR__ ) . '/inc/repositories/reminders.php';

$options = peracrm_reminder_type_options();
$short_options = peracrm_reminder_type_short_options();
if ( ( $options['appointment'] ?? '' ) !== 'Appointment'
	|| ( $options['property_tour'] ?? '' ) !== 'Property tour'
	|| ( $short_options['appointment'] ?? '' ) !== 'Appointment'
	|| ( $short_options['property_tour'] ?? '' ) !== 'Property tour'
	|| peracrm_reminder_normalize_type( 'property_tour' ) !== 'property_tour' ) {
	fwrite( STDERR, "FAIL task types are absent from validated and display options\n" );
	exit( 1 );
}

$client_id = 14;
$reminder = array(
	'id' => 3,
	'client_id' => $client_id,
	'advisor_user_id' => 8,
	'due_at' => '2026-12-24 10:00:00',
	'status' => 'pending',
	'task_type' => 'call',
	'note' => 'Keep original note',
);
$GLOBALS['reminder_type_test_meta'][ $client_id ]['_peracrm_reminders_fallback'] = array( $reminder );

if ( ! peracrm_reminders_update_due_at( $reminder, $reminder['due_at'], 'appointment' ) ) {
	fwrite( STDERR, "FAIL task type-only edit did not save\n" );
	exit( 1 );
}
$saved = $GLOBALS['reminder_type_test_meta'][ $client_id ]['_peracrm_reminders_fallback'][0];
if ( $saved['task_type'] !== 'appointment' || $saved['due_at'] !== $reminder['due_at'] || $saved['note'] !== $reminder['note'] ) {
	fwrite( STDERR, "FAIL task type edit did not preserve the reminder data\n" );
	exit( 1 );
}

if ( peracrm_reminders_update_due_at( $saved, $saved['due_at'], 'unknown_type' ) ) {
	fwrite( STDERR, "FAIL invalid task type was accepted for editing\n" );
	exit( 1 );
}

foreach ( array(
	'missing' => null,
	'null' => null,
	'empty' => '',
	'legacy' => 'legacy_follow_up',
) as $legacy_case => $legacy_type ) {
	$legacy_reminder = array(
		'id' => 30,
		'client_id' => $client_id,
		'advisor_user_id' => 8,
		'due_at' => '2026-12-24 10:00:00',
		'status' => 'pending',
		'note' => 'Preserve legacy reminder',
	);
	if ( 'missing' !== $legacy_case ) {
		$legacy_reminder['task_type'] = $legacy_type;
	}
	$GLOBALS['reminder_type_test_meta'][ $client_id ]['_peracrm_reminders_fallback'] = array( $legacy_reminder );

	if ( ! peracrm_reminders_update_due_at( $legacy_reminder, '2026-12-25 11:30:00' ) ) {
		fwrite( STDERR, "FAIL {$legacy_case} fallback reminder could not be rescheduled\n" );
		exit( 1 );
	}
	$legacy_saved = $GLOBALS['reminder_type_test_meta'][ $client_id ]['_peracrm_reminders_fallback'][0];
	if ( '2026-12-25 11:30:00' !== $legacy_saved['due_at']
		|| 'Preserve legacy reminder' !== $legacy_saved['note']
		|| array_key_exists( 'task_type', $legacy_saved ) !== ( 'missing' !== $legacy_case )
		|| ( 'missing' !== $legacy_case && $legacy_type !== $legacy_saved['task_type'] ) ) {
		fwrite( STDERR, "FAIL {$legacy_case} fallback reschedule changed legacy reminder data\n" );
		exit( 1 );
	}
}

echo "Reminder task type tests passed.\n";
