<?php

define('ABSPATH', __DIR__ . '/');

class Header_Search_Test_WPDB {
    public $posts = 'wp_posts';
    public $postmeta = 'wp_postmeta';
    public $last_query = '';
    public $text_results_empty = false;
    public $queries = 0;
    public function esc_like($value) { return addcslashes($value, '_%\\'); }
    public function prepare($sql, $params) {
        foreach ($params as $value) {
            $replacement = is_int($value) ? (string) $value : "'" . addslashes((string) $value) . "'";
            $sql = preg_replace('/%[dsf]/', $replacement, $sql, 1);
        }
        return $sql;
    }
    public function get_col($sql) {
        $this->last_query = $sql;
        ++$this->queries;
        if ($this->text_results_empty) {
            return [];
        }
        // Model the non-ID text search. Exact record lookup deliberately does not depend on it.
        $ids = strpos($sql, 'p.ID IN (101,102,103)') !== false ? [101, 102, 103] : [101, 102, 103, 106];
        if (preg_match('/LIMIT ([0-9]+)/', $sql, $matches)) {
            $ids = array_slice($ids, 0, (int) $matches[1]);
        }
        return $ids;
    }
}

$GLOBALS['wpdb'] = new Header_Search_Test_WPDB();

function add_action() {}
function is_user_logged_in() { return true; }
function get_current_user_id() { return 7; }
function peracrm_get_effective_crm_user_id() { return 7; }
function peracrm_is_impersonating_crm_user() { return false; }
function peracrm_get_client_access_scope() { return $GLOBALS['search_scope'] ?? ['type' => 'assigned', 'ids' => [101, 102, 103]]; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value)); }
function get_the_title($id) {
    return $GLOBALS['search_test_titles'][(int) $id] ?? ([101 => 'Alice Example', 102 => 'Bob Example', 103 => 'Chen Example'][(int) $id] ?? 'Other');
}
function get_post($id) {
    $posts = [
        101 => ['crm_client', 'publish'],
        102 => ['crm_client', 'private'],
        103 => ['crm_client', 'publish'],
        104 => ['crm_client', 'trash'],
        105 => ['property', 'publish'],
        106 => ['crm_client', 'publish'],
    ];
    return isset($posts[$id]) ? (object) ['ID' => $id, 'post_type' => $posts[$id][0], 'post_status' => $posts[$id][1]] : null;
}
function get_post_meta($id, $key) {
    $values = [101 => ['_peracrm_email' => 'a@example.test', '_peracrm_phone' => '+1001']];
    return $GLOBALS['search_test_meta'][(int) $id][$key] ?? ($values[(int) $id][$key] ?? '');
}
function wp_list_sort($items, $orderby, $order, $preserve_keys) {
    uasort($items, static function ($a, $b) use ($orderby, $order) {
        return $order === 'DESC' ? $b[$orderby] <=> $a[$orderby] : $a[$orderby] <=> $b[$orderby];
    });
    return $preserve_keys ? $items : array_values($items);
}
function home_url($path) { return 'https://example.test' . $path; }
function esc_url_raw($url) { return $url; }
function __($value) { return $value; }

require dirname(__DIR__) . '/inc/services/header_search_service.php';

function search_expect($expected, $actual, $message) {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$results = peracrm_header_search_results('Client', 2);
search_expect([101, 102], array_column($results, 'id'), 'employee preview returns no more than its requested limit');
search_expect(true, false !== strpos($GLOBALS['wpdb']->last_query, 'LIMIT 2'), 'preview limit is applied in prepared SQL');
search_expect(false, strpos($GLOBALS['wpdb']->last_query, '106') !== false, 'header search SQL does not include Client B');


$ids = peracrm_header_search_matching_ids('Client');
search_expect([101, 102, 103], $ids, 'full-page search uses the same employee scope without the preview cap');
search_expect(false, strpos($GLOBALS['wpdb']->last_query, 'LIMIT') !== false, 'full-page matcher is not capped at the dropdown limit');
search_expect(array_slice($ids, 0, 2), array_column($results, 'id'), 'preview records are the first records in full-page order');
search_expect(true, strpos($GLOBALS['wpdb']->last_query, "'_peracrm_email'") !== false, 'matcher searches canonical email metadata');
search_expect(true, strpos($GLOBALS['wpdb']->last_query, "'_peracrm_phone'") !== false, 'matcher searches canonical phone metadata');
search_expect([], peracrm_header_search_matching_ids(' '), 'blank terms cannot produce an unbounded result set');
search_expect([], peracrm_header_search_matching_ids('x'), 'terms shorter than the live-search minimum do not query records');

$queries = $GLOBALS['wpdb']->queries;
search_expect([102], peracrm_header_search_matching_ids('#102'), 'exact ID finds an assigned private record');
search_expect($queries, $GLOBALS['wpdb']->queries, 'explicit ID never executes the text search');
search_expect([], peracrm_header_search_matching_ids('#106'), 'exact ID cannot expose another advisor record');
search_expect(102, peracrm_header_search_matching_ids('102', 1)[0], 'numeric ID takes priority over partial phone/name hits');
$GLOBALS['wpdb']->text_results_empty = true;
search_expect([102], peracrm_header_search_matching_ids('102'), 'numeric ID matches even when text search finds nothing');
search_expect([102], array_column(peracrm_header_search_results('102'), 'id'), 'live header preview also finds a record with no matching text');
search_expect([102], peracrm_header_search_matching_ids(' #000102 '), 'ID search trims whitespace and accepts leading zeroes');
search_expect([], peracrm_header_search_matching_ids('#999999999999999999999999'), 'overflowing ID cannot return another record');
search_expect([], peracrm_header_search_matching_ids('106'), 'a restricted numeric ID cannot bypass the effective advisor scope');
$GLOBALS['search_scope'] = ['type' => 'full', 'ids' => []];
search_expect([106], peracrm_header_search_matching_ids('#106'), 'full access can find a permitted record outside assigned scope');
search_expect([], peracrm_header_search_matching_ids('#104'), 'trashed CRM records cannot be opened by ID search');
search_expect([], peracrm_header_search_matching_ids('#105'), 'non-CRM WordPress post IDs cannot be exposed');
search_expect([], peracrm_header_search_matching_ids('#999'), 'unknown record IDs do not return unrelated contacts');
$GLOBALS['search_scope'] = ['type' => 'assigned', 'ids' => []];
search_expect([], peracrm_header_search_matching_ids('#102'), 'empty employee scope stays empty');

$scoped_list = [103, 101, 102];
search_expect([102], peracrm_client_list_search_ids($scoped_list, '102'), 'list numeric search matches an ID even when title and email do not contain it');
search_expect([102], peracrm_client_list_search_ids($scoped_list, '#102'), 'list accepts explicit #ID syntax');
search_expect([102], peracrm_client_list_search_ids($scoped_list, ' #000102 '), 'list accepts normalized IDs');
search_expect([], peracrm_client_list_search_ids([101, 103], '#102'), 'list ID search respects the selected filters and authorization');
search_expect([], peracrm_client_list_search_ids($scoped_list, '#106'), 'list does not expand its authorized input IDs');
search_expect([101], peracrm_client_list_search_ids($scoped_list, 'alice'), 'existing case-insensitive title search still works');
search_expect([101], peracrm_client_list_search_ids($scoped_list, 'A@EXAMPLE.TEST'), 'existing email search still works');
search_expect([], peracrm_client_list_search_ids($scoped_list, '10'), 'partial digits do not match a record ID');
search_expect([103, 101, 102], peracrm_client_list_search_ids($scoped_list, 'Example'), 'ordinary list searches keep the existing result order');
// Both a name and an email collide with the exact numeric record ID, and
// both contacts have more recent activity than the actual record.
$GLOBALS['search_test_titles'] = [103 => 'Chen reference 102'];
$GLOBALS['search_test_meta'] = [101 => ['_peracrm_email' => 'ref102@example.test']];
$matches = peracrm_client_list_search_ids($scoped_list, '102');
search_expect([102, 103, 101], $matches, 'exact ID is prioritized before name and email collisions');
$rows = array_map(static function ($id) {
    return ['id' => $id, 'last_activity_ts' => [102 => 10, 103 => 30, 101 => 40][$id]];
}, $matches);
search_expect([102, 101, 103], array_column(peracrm_client_list_sort_items($rows, '102'), 'id'), 'exact record stays first after sorting more-recent name and email collisions');
search_expect([101, 103, 102], array_column(peracrm_client_list_sort_items($rows, 'Example'), 'id'), 'ordinary searches retain descending activity sort');
search_expect([101, 103], array_column(peracrm_client_list_sort_items(array_slice($rows, 1), '102'), 'id'), 'sorting never restores exact records excluded by filters or pagination');
search_expect([101, 103, 102], array_column(peracrm_client_list_sort_items($rows, '999'), 'id'), 'number without an exact match retains activity order');
unset($GLOBALS['search_test_titles'], $GLOBALS['search_test_meta']);
$frontend = file_get_contents(dirname(__DIR__) . '/inc/frontend-data/crm-data.php');
search_expect(true, strpos($frontend, '$filtered_ids = peracrm_client_list_search_ids( $filtered_ids, $q );') !== false, 'the production list calls the tested ID matcher');

search_expect(true, strpos($frontend, '$items = peracrm_client_list_sort_items( $items, $q );') !== false, 'production list uses the tested final sort');
echo "PeraCRM header search authorization behavior tests passed\n";
