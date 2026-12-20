<?php
// Run in a second database after restoring only the synthetic CI site.
if (!defined('WP_CLI') || !WP_CLI || home_url() !== 'http://relocated.test' || getenv('PERA_DISPOSABLE') !== '1') {
    throw new RuntimeException('Expected the relocated fixture');
}
[$floor, $unit, $token, $quote, $filename] = get_option('office_migration_sample');
$inventory = pera_inventory_units($floor);
$uploads = wp_upload_dir();
if (!pera_portal_current_user_can_access() || pera_portal_uses_shared_ui()
    || ($inventory[$unit]['unit_code'] ?? null) !== 'A12'
    || pera_portal_quote_find_by_token($token)?->ID !== $quote
    || get_post_meta($unit, 'office_sample_url', true) !== $uploads['url'].'/'.$filename
    || file_get_contents($uploads['path'].'/'.$filename) !== 'sample floor plan') {
    throw new RuntimeException('Restored Portal data or media did not match');
}
echo "PASS restored access, inventory, quote and upload on relocated.test\n";
