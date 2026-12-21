<?php
defined('ABSPATH') || exit;
if (($_GET['office'] ?? '')==='watch') { pera_show_guest(); return; }
if (!is_user_logged_in()) {
    pera_office_login(home_url('/portal/'));
    return;
}
$pages = pera_office_pages();
$page = sanitize_key($_GET['office'] ?? 'home');
if ($page==='home' && !isset($pages['home']) && $pages) $page=array_key_first($pages);
if (!isset($pages[$page])) {
    wp_die('Access denied.', 'Portal', ['response'=>403]);
}
$buildings = [];
if (pera_portal_current_user_can_access()) foreach (get_posts(['post_type'=>'pera_building','post_status'=>'publish','numberposts'=>-1,
    'orderby'=>'title','order'=>'ASC','suppress_filters'=>false]) as $building) {
    if (function_exists('apply_filters') && !apply_filters('pera_portal_staff_building', true, $building->ID)) continue;
    $buildings[] = ['id'=>$building->ID,'title'=>wp_strip_all_tags(get_the_title($building)),
        'url'=>home_url('/portal/building/'.$building->ID.'/')];
}
$desk = in_array($page,['clients','schedule','reports'],true);
if ($desk) {
    pera_desk_assets();
} else {
    $asset = $page==='manage' ? 'inventory.js' : 'office.js';
    $deps=[];
    if (isset($GLOBALS['pera_suite'][$page])) {
        $module=$page.'.js';
        wp_enqueue_script('pera-module',pera_portal_get_dist_asset_url($module),[],pera_portal_get_asset_version($module),true);
        $deps[]='pera-module';
    }
    wp_enqueue_script('pera-office',pera_portal_get_dist_asset_url($asset),$deps,pera_portal_get_asset_version($asset),true);
    wp_localize_script('pera-office','PeraOffice',[
        'labels'=>pera_suite_dictionary(),'page'=>$page,'buildings'=>$buildings,'rest'=>rest_url(PERA_PORTAL_REST_NAMESPACE.'/'),
        'icons'=>pera_portal_get_dist_asset_url('symbols.svg'),'nonce'=>wp_create_nonce('wp_rest'),'home'=>home_url('/portal/'),
        'inventory'=>pera_portal_inventory_access() ? add_query_arg('office','manage',home_url('/portal/')) : '',
        'roles'=>$page==='staff' ? array_map(static function ($r) {return $r[0];},pera_portal_team_roles()) : [],
        'brand'=>$page==='settings' ? pera_office_brand() : [],
    ]);
}
pera_office_header($page,$pages[$page]);
?>
<main id="content">
    <?php if ($desk) : ?>
        <div hidden>
        <?php foreach ($buildings as $building) : ?>
            <div class="pera-portal-building-list__item"><a class="pera-portal-building-list__title" href="<?php echo esc_url($building['url']); ?>"><?php echo esc_html($building['title']); ?></a></div>
        <?php endforeach; ?>
        </div>
        <div data-sales-desk data-inline="<?php echo esc_attr($pages[$page]); ?>"></div>
    <?php else : ?>
        <div id="po-message" role="status"></div>
        <div id="po-panel"><noscript>Enable JavaScript to use the sales office.</noscript></div>
    <?php endif; ?>
</main>
<?php pera_office_footer();
