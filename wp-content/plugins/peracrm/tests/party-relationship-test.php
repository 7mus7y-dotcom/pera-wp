<?php
/** Synthetic unit regression; does not connect to a site or database. */
define('ABSPATH', __DIR__ . '/');

$GLOBALS['meta'] = [
    101 => ['_peracrm_client_type' => 'investor'],
    102 => ['_peracrm_relationship' => 'lead', '_peracrm_client_type' => 'seller'],
    103 => ['_peracrm_relationship' => 'client', 'peracrm_client_type' => 'landlord'],
    104 => [],
    105 => [],
];
$GLOBALS['completed'] = [101, 102];
$GLOBALS['events'] = [];
$GLOBALS['can_write'] = true;
$GLOBALS['fail_activity'] = false;

class RelationshipTestWpdb
{
    public $posts = 'wp_posts';
    public $postmeta = 'wp_postmeta';
    public $prefix = 'wp_';
    private $snapshot;

    public function prepare($sql, ...$args) {
        return vsprintf($sql, $args);
    }
    public function get_var($sql) {
        if (preg_match('/ID=(\d+)/', $sql, $matches)) { return (int) $matches[1]; }
        return 0;
    }
    public function query($sql) {
        if ($sql === 'START TRANSACTION') {
            $this->snapshot = [$GLOBALS['meta'], $GLOBALS['events']];
        } elseif ($sql === 'ROLLBACK') {
            [$GLOBALS['meta'], $GLOBALS['events']] = $this->snapshot;
        }
        return 1;
    }
}
$GLOBALS['wpdb'] = new RelationshipTestWpdb();

function add_action(...$args) {}
function is_multisite() { return false; }
function get_current_blog_id() { return 1; }
function update_meta_cache(...$args) {}
function wp_cache_delete(...$args) {}
function __($value, $domain = '') { return $value; }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $value)); }
function get_post_type($id) { return isset($GLOBALS['meta'][$id]) ? 'crm_client' : 'post'; }
function metadata_exists($type, $id, $key) { return array_key_exists($key, $GLOBALS['meta'][$id] ?? []); }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id, $key, $value) {
    if (($GLOBALS['meta'][$id][$key] ?? null) === $value) { return false; }
    $GLOBALS['meta'][$id][$key] = $value; return true;
}
function add_post_meta($id, $key, $value, $unique = false) {
    if ($unique && metadata_exists('post', $id, $key)) { return false; }
    return update_post_meta($id, $key, $value);
}
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][$id][$key]); return true; }
function peracrm_deals_table_exists() { return true; }
function peracrm_party_batch_get_closed_won_client_ids(array $ids) { return array_values(array_intersect($ids, $GLOBALS['completed'])); }
function peracrm_user_can_access_client($actor, $id) { return $actor === 7 && in_array($id, [101, 102, 103, 104, 105], true); }
function user_can($actor, $cap) { return $actor === 7 && $GLOBALS['can_write']; }
function peracrm_activity_insert($id, $type, $payload) {
    if ($GLOBALS['fail_activity']) { return 0; }
    $GLOBALS['events'][] = [$id, $type, $payload]; return count($GLOBALS['events']);
}

require dirname(__DIR__) . '/inc/helpers.php';
require dirname(__DIR__) . '/inc/party-relationship.php';

function check_relationship($expected, $actual, $message) {
    if ($expected !== $actual) {
        fwrite(STDERR, 'FAIL: ' . $message . ' ' . json_encode([$expected, $actual]) . PHP_EOL);
        exit(1);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

$old_meta = $GLOBALS['meta'];
check_relationship([103,101], peracrm_party_batch_get_client_ids([101,102,103,104,103]), 'explicit client with zero deals; explicit lead with completed deal; unique counts');
check_relationship($old_meta, $GLOBALS['meta'], 'classifying existing contacts is read-only');
check_relationship('client', peracrm_party_get_derived_type(101), 'legacy completed deal classification preserved');
check_relationship('lead', peracrm_party_get_derived_type(104), 'legacy lead preserved');
peracrm_party_initialize_relationship(105, (object) ['post_type'=>'crm_client'], false);
$GLOBALS['completed'][] = 105;
check_relationship('lead', peracrm_party_get_derived_type(105), 'new contact defaults to Lead even after a deal');
check_relationship(true, peracrm_party_pin_relationship(101), 'pin legacy classification before a deal mutation');
$GLOBALS['completed'] = [102,104,105];
check_relationship('client', peracrm_party_get_derived_type(101), 'legacy client remains client after deal removal');
check_relationship(true, peracrm_party_set_relationship(101, 'lead', 7), 'convert client to lead');
check_relationship('lead', peracrm_party_get_derived_type(101), 'reverse conversion independent of deals');
check_relationship([101,'relationship_changed',['from'=>'client','to'=>'lead','actor_user_id'=>7]], $GLOBALS['events'][0], 'audit captures actual actor and previous/new relationship');
check_relationship(true, peracrm_party_set_relationship(101, 'client', 7), 'convert lead to client without a deal');
check_relationship([102,104,105], $GLOBALS['completed'], 'relationship changes never alter transactions');
check_relationship(true, peracrm_party_set_relationship(101, 'client', 7), 'repeating same selection succeeds');
check_relationship(2, count($GLOBALS['events']), 'repeated selection does not duplicate audit event');
check_relationship(false, peracrm_party_set_relationship(101, 'lead', 8), 'another advisor denied');
$GLOBALS['can_write'] = false;
check_relationship(false, peracrm_party_set_relationship(101, 'lead', 7), 'read-only actor denied');
$GLOBALS['can_write'] = true;
check_relationship(false, peracrm_party_set_relationship(999, 'client', 7), 'non-CRM post denied');
check_relationship(false, peracrm_party_set_relationship(101, 'other', 7), 'invalid relationship denied');
$GLOBALS['fail_activity'] = true;
check_relationship(false, peracrm_party_set_relationship(101, 'lead', 7), 'audit failure aborts relationship mutation');
check_relationship('client', peracrm_party_get_derived_type(101), 'failed mutation rolls back');
$GLOBALS['fail_activity'] = false;

check_relationship(['investor'], peracrm_party_role_types(101), 'legacy buyer subtype retained without migration');
check_relationship(true, peracrm_party_set_primary_type(101, 'landlord'), 'make landlord primary');
check_relationship('landlord', peracrm_party_primary_type(101), 'single primary role');
check_relationship(['investor','landlord'], peracrm_party_role_types(101), 'old Buyer role retained when Landlord becomes primary');
check_relationship(true, peracrm_party_has_type(101, 'buyer'), 'matches Buyer role filter');
check_relationship(true, peracrm_party_has_type(101, 'investor'), 'matches Investor subtype filter');
check_relationship(true, peracrm_party_has_type(101, 'landlord'), 'matches Landlord role filter');
check_relationship(false, peracrm_party_has_type(101, 'seller'), 'does not match absent role');
check_relationship(true, peracrm_party_store_role_types(101, peracrm_party_normalize_role_types(['investor','landlord','seller','agent'], 'landlord')), 'all four roles can coexist');
check_relationship(['investor','landlord','seller','agent'], peracrm_party_role_types(101), 'all four roles returned');
check_relationship(true, peracrm_party_set_primary_type(101, 'citizenship'), 'change primary to citizenship buyer');
check_relationship(['citizenship','landlord','seller','agent'], peracrm_party_role_types(101), 'exactly one Buyer subtype while other roles remain');
check_relationship(['buyer'], peracrm_party_role_types(104), 'unclassified legacy contact still belongs in Buyers');
check_relationship(['landlord'], peracrm_party_role_types(103), 'legacy primary metadata recognized');
check_relationship(true, strpos(peracrm_party_relationship_sql('p.ID'), PERACRM_RELATIONSHIP_META) !== false, 'SQL collections use explicit relationship');
check_relationship(true, strpos(json_encode(peracrm_party_type_meta_query('seller')), PERACRM_ROLE_TYPES_META) !== false, 'SQL role filters include secondary role metadata');

echo "PeraCRM relationship and roles regression passed\n";
