<?php
// Minimal WordPress hooks for CLI-only gallery tests.
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH', __DIR__);
function plugin_dir_url($file) {return '/';}
function home_url($path) {return 'https://example.test/subsite'.$path;}
function admin_url() {return '/wp-admin/';}
function wp_unslash($s) {return $s;}
function wp_parse_url($s,$part) {return parse_url($s,$part);}
function untrailingslashit($s) {return rtrim($s,'/');}
function trailingslashit($s) {return untrailingslashit($s).'/';}
function add_action(...$args) {}
function nocache_headers() {}
function status_header($status) {if ($status !== 200) exit(2);}
function is_user_logged_in() {return $GLOBALS['argv'][1] !== 'guest';}
function current_user_can($cap) {return $cap === 'manage_options' && $GLOBALS['argv'][1] === 'admin';}
function wp_login_url($url) {return 'login '.$url;}
function wp_safe_redirect($url) {echo $url;}
function wp_die($msg,$title,$args) {exit((string)$args['response']);}
function esc_html__($s,$domain) {return $s;}
function esc_url($s) {return htmlspecialchars($s);}
function esc_attr($s) {return htmlspecialchars($s);}
function esc_html($s) {return htmlspecialchars($s);}
function language_attributes() {echo 'lang="en"';}
function wp_register_style($handle,$url,$deps,$version) {$GLOBALS['styles'][$handle]=array($url,$deps);}
function wp_enqueue_style($handle,$url=null,$deps=[],$version=null) {if ($url) wp_register_style($handle,$url,$deps,$version);}
function wp_enqueue_script($handle,$url,$deps,$version,$footer) {$GLOBALS['scripts'][$handle]=array($url,$deps);}
function wp_print_styles($handles) {
    foreach ($handles as $handle) {
        [$url,$deps]=$GLOBALS['styles'][$handle];
        wp_print_styles($deps);
        if ($url) echo '<link rel="stylesheet" href="'.$url.'">';
    }
}
function wp_print_scripts($handles) {
    foreach ($handles as $handle) {
        [$url,$deps]=$GLOBALS['scripts'][$handle];
        wp_print_scripts($deps);
        echo '<script src="'.$url.'"></script>';
    }
}
$_SERVER['REQUEST_URI']=$argv[2] ?? '/subsite/manage/design-system/';
if ($argv[1] === 'standalone' || $argv[1] === 'shared') {
    require dirname(__DIR__).'/assets/loader.php';
    if ($argv[1] === 'shared') require dirname(__DIR__).'/pera-ui.php';
    pera_ui_v1_load('/bundle/', '1.0.0');
    wp_print_styles(['pera-ui-v1']);
    wp_print_scripts(['pera-ui-v1']);
    exit;
}
require dirname(__DIR__).'/pera-ui.php';
pera_ui_gallery_route();
echo 'pass through';
