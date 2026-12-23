<?php
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', __DIR__ );

function __( $text, $domain = '' ) { return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function peracrm_table( $name ) { return 'wp_' . $name; }
function peracrm_now_mysql() { return '2026-12-23 07:30:00'; }
function peracrm_push_reminders_has_due_sent_column() { return false; }

class Reminder_Reschedule_Test_WPDB {
	public $prefix = 'wp_';
	public $updates = array();

	public function prepare( $query, ...$args ) { return $query; }
	public function get_var( $query ) { return 'wp_crm_reminders'; }
	public function update( $table, $changes, $where, $formats = null, $where_formats = null ) {
		$this->updates[] = compact( 'table', 'changes', 'where', 'formats', 'where_formats' );
		return 1;
	}
}

function expect_reschedule( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL {$message}\n" );
		exit( 1 );
	}
}

$GLOBALS['wpdb'] = new Reminder_Reschedule_Test_WPDB();
require dirname( __DIR__ ) . '/inc/repositories/reminders.php';

foreach ( array(
	'missing' => null,
	'null' => null,
	'empty' => '',
	'legacy' => 'legacy_follow_up',
) as $legacy_case => $legacy_type ) {
	$reminder = array(
		'id' => 3,
		'client_id' => 14,
		'advisor_user_id' => 8,
		'due_at' => '2026-12-24 10:00:00',
		'status' => 'pending',
	);
	if ( 'missing' !== $legacy_case ) {
		$reminder['task_type'] = $legacy_type;
	}

	expect_reschedule(
		peracrm_reminders_update_due_at( $reminder, '2026-12-25 11:30:00' ),
		"{$legacy_case} database reminder could not be rescheduled"
	);
	$update = end( $GLOBALS['wpdb']->updates );
	expect_reschedule( ! array_key_exists( 'task_type', $update['changes'] ), "{$legacy_case} reschedule tried to rewrite task type" );
	expect_reschedule( '2026-12-25 11:30:00' === $update['changes']['due_at'], "{$legacy_case} due date was not updated" );
	expect_reschedule(
		array_key_exists( 'task_type', $reminder ) === array_key_exists( 'task_type', $update['where'] ),
		"{$legacy_case} optimistic match used the wrong legacy-type condition"
	);
	if ( array_key_exists( 'task_type', $reminder ) ) {
		expect_reschedule( $legacy_type === $update['where']['task_type'], "{$legacy_case} optimistic match did not retain the stored type" );
	}
}

$typed_reminder = array(
	'id' => 4,
	'client_id' => 14,
	'advisor_user_id' => 8,
	'due_at' => '2026-12-24 10:00:00',
	'status' => 'pending',
	'task_type' => null,
);
expect_reschedule(
	peracrm_reminders_update_due_at( $typed_reminder, '2026-12-25 11:30:00', 'appointment' ),
	'explicit type update failed for a null legacy type'
);
$typed_update = end( $GLOBALS['wpdb']->updates );
expect_reschedule( 'appointment' === $typed_update['changes']['task_type'], 'explicit task type was not persisted' );

echo "Reminder database reschedule compatibility tests passed.\n";
