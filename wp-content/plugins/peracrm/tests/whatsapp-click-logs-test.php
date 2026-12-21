<?php
// Standalone click log renderer and query regression checks.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
function absint($n) { return abs((int) $n); }
function wp_unslash($v) { return $v; }
function is_multisite() { return false; }
function is_wp_error($v) { return false; }
function pera_whatsapp_clicks_table_name() { return 'wp_clicks'; }
function __($s) { return $s; }
function _n($one, $many, $n) { return $n === 1 ? $one : $many; }
function esc_html($s) { return htmlspecialchars($s); }
function esc_attr($s) { return esc_html($s); }
function esc_html__($s) { return esc_html($s); }
function esc_attr__($s) { return esc_attr($s); }
function esc_url($s) { return esc_html($s); }
function sanitize_key($s) { return strtolower($s); }
function selected($a, $b) { return $a === $b ? ' selected' : ''; }
function mysql2date($format, $date) { return (new DateTimeImmutable($date))->format($format); }
function wp_html_excerpt($s, $n, $end) { return strlen($s) > $n ? substr($s, 0, $n) . $end : $s; }
function url_to_postid($s) { return 0; }
function wp_parse_url($s) { return parse_url($s); }
function check_log($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
require __DIR__ . '/../inc/whatsapp-logs.php';
$wpdb = new class {
    public $sql, $rows = [];
    function prepare($sql, ...$args) { return sprintf($sql, ...$args); }
    function get_var($sql) { return str_starts_with($sql, 'SHOW') ? 'wp_clicks' : 84; }
    function get_results($sql, $mode) { $this->sql = $sql; return $this->rows; }
};
$state = peracrm_whatsapp_get_logs_view_state([]);
$html = peracrm_whatsapp_render_logs_panel($state, 'frontend');
check_log(str_contains($wpdb->sql, 'ORDER BY created_at DESC, id DESC'), 'newest date first with stable ties');
check_log(str_contains($html, 'colspan="4"') && !str_contains($html, '>Post<'), 'empty table reflects visible columns');
foreach (['date'=>'created_at', 'page'=>"COALESCE(NULLIF(post_title, ''), page_url)", 'message'=>'message_text'] as $sort=>$field) {
    foreach (['asc','desc'] as $order) {
        $state = peracrm_whatsapp_get_logs_view_state(['wa_sort'=>$sort,'wa_order'=>$order,'paged'=>2,'per_page'=>50]);
        peracrm_whatsapp_click_logs_list($state);
        $dir = strtoupper($order);
        check_log(str_contains($wpdb->sql, "ORDER BY $field $dir, id $dir") && str_contains($wpdb->sql,'LIMIT 50 OFFSET 50'), "$sort $order before paging");
    }
}
peracrm_whatsapp_click_logs_list(['wa_sort'=>'x; DROP','wa_order'=>['asc']]);
check_log(str_contains($wpdb->sql, 'ORDER BY created_at DESC, id DESC'), 'invalid sort falls back safely');
$wpdb->rows = [[
    'id'=>9, 'created_at'=>'2026-12-01 14:55:00', 'post_title'=>'City & Sea', 'page_type'=>'property',
    'page_url'=>'https://example.org/item', 'referrer'=>'https://example.net/search?tracking=hidden',
    'message_text'=>'Hello https://example.org/' . str_repeat('a', 100), 'ip_address'=>'192.0.2.1',
]];
foreach (['frontend','admin'] as $context) {
    $html = peracrm_whatsapp_render_logs_panel(peracrm_whatsapp_get_logs_view_state(['wa_order'=>'asc']), $context);
    check_log(substr_count($html, 'data-wa-sort="') === 3 && str_contains($html,'aria-sort="ascending"'), "$context accessible sorting");
    check_log(substr_count($html, 'City &amp; Sea') === 1 && str_contains($html,'>Property</small>'), "$context single title and page type");
    [$summary,$details] = explode('<details>', $html, 2);
    check_log(!str_contains($summary,'192.0.2.1') && str_contains($details,'192.0.2.1') && str_contains($details,'>example.net/search</a>'), "$context secondary details");
    check_log(!str_contains($summary,str_repeat('a',60)) && str_contains($details,str_repeat('a',100)), "$context long URL preview and full message");
}
