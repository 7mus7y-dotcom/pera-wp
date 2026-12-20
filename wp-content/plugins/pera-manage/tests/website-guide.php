<?php
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH',__DIR__);
function register_activation_hook(...$args) {}
function add_action(...$args) {}
function add_filter(...$args) {}
function wp_unslash($s) {return $s;}
function wp_parse_url($s,$part) {return parse_url($s,$part);}
function home_url($path) {return 'https://guide.test/subsite'.$path;}
function trailingslashit($s) {return rtrim($s,'/').'/';}
function untrailingslashit($s) {return rtrim($s,'/');}
function nocache_headers() {}
function status_header($status) {}
function is_user_logged_in() {return $GLOBALS['argv'][1] !== 'guest';}
function current_user_can($cap) {return $cap==='pera_access_manage_dashboard'||($cap==='manage_options' && $GLOBALS['argv'][1]==='admin');}
function wp_safe_redirect($s) {echo $s;}
function wp_login_url($s) {return 'login '.$s;}
function wp_die($s,$title,$args) {exit((string)$args['response']);}
function esc_html__($s,$domain) {return $s;}
function esc_html($s) {return htmlspecialchars($s);}
function esc_attr($s) {return htmlspecialchars($s);}
function esc_url($s) {return htmlspecialchars($s);}
function get_stylesheet_directory_uri() {return '/theme';}
function get_stylesheet_directory() {return dirname(__DIR__,3).'/themes/hello-elementor-child';}
function plugin_dir_url($s) {return '/';}
function language_attributes() {echo 'lang="en"';}
$_SERVER['REQUEST_URI']=$argv[2] ?? '/subsite/manage/website-design-system/';
require dirname(__DIR__).'/pera-manage.php';
Pera_Manage::route();
echo 'pass through';
