<?php
// CLI-only dashboard fixtures. No database or WordPress installation needed.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
function register_activation_hook(...$args) {}
function add_action(...$args) {}
function add_filter(...$args) {}
function remove_filter(...$args) {}
function wp_unslash($s) {return $s;}
function wp_parse_url($s,$part) {return parse_url($s,$part);}
function home_url($path) {return 'https://manage.test/subsite'.$path;}
function trailingslashit($s) {return rtrim($s,'/').'/';}
function untrailingslashit($s) {return rtrim($s,'/');}
function nocache_headers() {}
function status_header($status) {}
function is_user_logged_in() {return $GLOBALS['argv'][1] !== 'guest';}
function current_user_can($cap) {return ($cap==='pera_access_manage_dashboard' && $GLOBALS['argv'][1]!=='subscriber')||$GLOBALS['argv'][1]==='admin';}
function wp_safe_redirect($s) {echo $s;}
function wp_login_url($s) {return 'login '.$s;}
function wp_die($s,$title,$args) {exit((string)$args['response']);}
function esc_html__($s,$domain) {return $s;}
function esc_html($s) {return htmlspecialchars($s);}
function esc_attr($s) {return htmlspecialchars($s);}
function esc_url($s) {return htmlspecialchars($s);}
function get_stylesheet_directory_uri() {return '/theme';}
function plugin_dir_url($s) {return strpos($s,'pera-ui.php')!==false?'/ui/':'/';}
function plugin_dir_path($s) {return dirname($s).'/';}
function language_attributes() {echo 'lang="en"';}
function get_bloginfo($k) {return 'Pera Property';}
function bloginfo($k) {echo 'UTF-8';}
function admin_url($s='') {return '/wp-admin/'.$s;}
function wp_logout_url($s) {return '/logout';}
function wp_get_current_user() {return (object)['display_name'=>'Sample User'];}
function add_query_arg($args,$s) {return $args?$s.'?'.http_build_query($args):$s;}
function sanitize_key($s) {return $s;}
function sanitize_text_field($s) {return $s;}
function absint($s) {return abs((int)$s);}
function wp_count_posts($type,$scope) {return (object)['publish'=>$type==='property'?132:86,'draft'=>12];}
function number_format_i18n($x) {return number_format($x);}
function current_datetime() {return new DateTimeImmutable();}
function wp_reset_postdata() {}
function get_post_meta($id,$key,$single) {return $key==='project_name'?'Garden Residences':'';}
function get_post_thumbnail_id($id) {return 0;}
function get_edit_post_link($id,$type) {return '/wp-admin/post.php?post='.$id;}
function get_preview_post_link($post) {return '/preview';}
function get_permalink($post) {return '/item';}
function get_the_title($post) {return $post->post_type==='post'?'Guide to Yeşilköy':'Three-bedroom apartment in Bakırköy';}
function get_post_status_object($s) {return (object)['label'=>$s==='publish'?'Published':'Draft'];}
function get_the_date(...$args) {return '18 Dec 2026';}
function get_the_modified_date(...$args) {return '20 Dec 2026';}
function selected($a,$b,$echo) {return $a===$b?' selected':'';}
function taxonomy_exists($s) {return true;}
class WP_Post {
    public $ID=27, $post_type='property', $post_status='publish';
}
function get_post($id) {return new WP_Post();}
class WP_Query {
    public $posts=[], $found_posts=6, $max_num_pages=3;
    function __construct($args) {
        if (isset($args['fields'])) {$this->posts=[27];return;}
        $post=new WP_Post();
        $post->post_type=$args['post_type'];
        $draft=clone $post;
        $draft->post_status='draft';
        $draft->ID=28;
        $this->posts=[$post,$draft];
    }
    function have_posts() {return !!$this->posts;}
}
function wp_register_style($h,$src,$deps=[]) {$GLOBALS['styles'][$h]=[$src,$deps];}
function wp_enqueue_style($h,$src=null,$deps=[]) {if($src) wp_register_style($h,$src,$deps);}
function wp_enqueue_script($h,$src) {$GLOBALS['scripts'][$h]=$src;}
function wp_script_is($h,$status) {return false;}
function wp_print_styles($handles) {
    foreach ($handles as $h) {
        [$src,$deps]=$GLOBALS['styles'][$h]; wp_print_styles($deps);
        if ($src) echo '<link rel="stylesheet" href="'.$src.'">';
    }
}
function wp_print_scripts($handles) {
    foreach ($handles as $h) echo '<script src="'.$GLOBALS['scripts'][$h].'"></script>';
}
function pera_analytics_enqueue_report_scripts() {}
function pera_analytics_render_admin_page($frontend) {
    echo '<canvas id="pera-visits-by-day-chart"></canvas><script>
    window.testChart={data:{datasets:[{},{}]},options:{plugins:{legend:{labels:{}}},scales:{y:{ticks:{},grid:{}}}},update(){}};
    window.Chart={getChart:()=>window.testChart};</script>';
    echo '<div class="pm-performance"><form class="pm-filters"><label>Period</label><select><option>Last 30 days</option></select><button class="btn">Apply</button></form><div class="pm-stats"><div class="pm-stat card-shell">Visits</div></div><div class="pera-performance-table-wrap"><table class="pera-performance-table"><tr><td>Views</td></tr></table></div></div>';
}
if ($argv[3]==='shared') require dirname(__DIR__,2).'/pera-ui/pera-ui.php';
$_SERVER['REQUEST_URI']='/subsite/manage/'.$argv[2];
parse_str(parse_url($_SERVER['REQUEST_URI'],PHP_URL_QUERY)??'',$_GET);
require dirname(__DIR__).'/pera-manage.php';
Pera_Manage::route();
