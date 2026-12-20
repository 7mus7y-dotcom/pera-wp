<?php
// Render the actual CRM shell with WordPress stubs and no database.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('PERACRM_PATH', dirname(__DIR__));
define('PERACRM_URL', '/peracrm/');
$mode = $argv[1] ?? 'local';
function add_action(...$args) {}
function is_admin() {return false;}
function wp_doing_ajax() {return false;}
function get_query_var($name, $default = '') {global $mode; return $name === 'portfolio_token' && $mode === 'portfolio' ? 'sample' : $default;}
function trailingslashit($path) {return rtrim($path,'/').'/';}
function pera_is_crm_route() {global $mode; return !in_array($mode, ['public','portfolio'],true);}
function wp_enqueue_script($name,$url) {
    if ($name !== 'pera-ui-v1') throw new RuntimeException('End of style queue');
    echo '<script src="'.$url.'"></script>';
}
function wp_register_style($name,$url) {if ($url) echo '<link rel="stylesheet" href="'.$url.'">';}
function wp_enqueue_style($name,$url = '') {wp_register_style($name,$url);}
function wp_head() {
    try {pera_crm_enqueue_assets();} catch (RuntimeException $e) {
        if ($e->getMessage() !== 'End of style queue') throw $e;
    }
}
function do_action(...$args) {}
function get_bloginfo() {return 'Pera Property';}
function get_theme_mod() {return 0;}
function is_user_logged_in() {return true;}
function current_user_can($cap) {global $mode; return $mode !== 'employee' || $cap === 'edit_crm_clients';}
function language_attributes() {echo 'lang="en"';}
function bloginfo() {echo 'UTF-8';}
function body_class($name) {echo 'class="'.$name.'"';}
function wp_body_open() {}
function __($s) {return $s;}
function esc_html_e($s) {echo $s;}
function esc_attr_e($s) {echo $s;}
function esc_attr__($s) {return $s;}
function esc_html__($s) {return $s;}
function esc_attr($s) {return $s;}
function esc_url($s) {return $s;}
function esc_html($s) {return $s;}
function sanitize_key($s) {return $s;}
function home_url($s) {return $s;}
function wp_date() {return '20/Dec/2026';}
if ($mode === 'shared') {
    define('PERA_UI_VERSION','1.1.0');
    define('PERA_UI_ASSETS','/pera-ui/assets/');
    require PERACRM_PATH.'/vendor/pera-ui/assets/loader.php';
    function pera_ui_enqueue() {pera_ui_v1_load(PERA_UI_ASSETS, PERA_UI_VERSION);}
}
require PERACRM_PATH.'/inc/frontend/assets.php';
if (!pera_is_crm_route()) {wp_head(); exit;}
$args = ['active_view'=>'clients'];
require PERACRM_PATH.'/inc/views/shell/header.php';
?>
<main class="site-main crm-page crm-page--logs" id="primary">
  <div class="crm-layout">
    <div class="crm-layout__main">
      <section class="card-shell">
        <h3>İstanbul · Işık Şişlioğlu</h3>
        <div><button class="btn btn--solid">Save</button> <button class="btn btn--ghost">Cancel</button></div>
        <div><span class="pill pill--green">Available</span> <span class="pill pill--red">Urgent</span></div>
        <div class="crm-table-wrap"><table class="crm-table peracrm-whatsapp-logs-table"><tbody><tr><td><a href="/example/">Göktürk apartment</a></td></tr></tbody></table></div>
      </section>
    </div>
    <?php require PERACRM_PATH.'/inc/views/partials/crm-side-nav.php'; ?>
  </div>
</main></body></html>
