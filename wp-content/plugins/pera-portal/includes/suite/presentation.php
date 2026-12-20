<?php
defined('ABSPATH') || exit;

function pera_show_assets($building,$unit)
{
    $id=$unit ?: $building;
    $assets=(array)get_post_meta($id,'_pera_show_media',true);
    if ($unit) {
        $model=json_decode(get_post_meta($building,'_pera_architecture',true),true);
        foreach ($model['floors'] ?? [] as $level) foreach ($level['units'] as $u) if ((int)$u['id']===$unit) {
            if (!empty($u['photo_id'])) $assets['Window view']=wp_get_attachment_image_url($u['photo_id'],'full');
            if (!empty($u['tour'])) $assets['Tour']=$u['tour'];
            foreach ($u['rooms'] as $room) $assets['Room · '.$room['label']]=wp_get_attachment_image_url($room['photo_id'],'large');
        }
    }
    return array_filter($assets);
}

function pera_show_slide($building,$unit,$mode)
{
    pera_suite_require($building && get_post_type($building)==='pera_building' && get_post_status($building)==='publish','Choose a building.');
    if ($unit) {
        $floor=(int)get_post_meta($unit,'floor',true);
        pera_suite_require(get_post_type($unit)==='pera_unit' && get_post_status($unit)==='publish' && get_post_status($floor)==='publish' &&
            (int)get_post_meta($floor,'building',true)===$building,'Choose an apartment in this building.');
    }
    $assets=pera_show_assets($building,$unit);
    $title=wp_strip_all_tags(get_the_title($building)).($unit?' · '.get_post_meta($unit,'unit_code',true):'');
    $media=$assets[$mode] ?? '';
    if ($mode==='3D night') $media=$assets['3D'] ?? '';
    return compact('title','media','mode','assets');
}

pera_suite_module('presentation','Presentation','pera_portal_current_user_can_access',static function ($data,$write) {
    $action=$data['action'] ?? '';
    $owner=get_current_user_id();
    if ($write && $action==='stop') {
        delete_transient('pera_screen_'.$owner);
        return ['ok'=>true];
    }
    $building=absint($data['building'] ?? 0);
    $unit=absint($data['unit'] ?? 0);
    $mode=pera_suite_text($data,'mode',150,false);
    $slide=pera_show_slide($building,$unit,$mode);
    if (!$write) return $slide+['editable'=>pera_portal_inventory_access(),'pins'=>get_post_meta($building,'_pera_show_pins',true) ?: []];
    if ($action==='pin') {
        if (!pera_portal_inventory_access()) return pera_desk_error('Administrator required.',403);
        $target=absint($data['target'] ?? 0);
        pera_suite_require($target && get_post_type($target)==='pera_building' && get_post_status($target)==='publish','Choose a published building.');
        $pins=get_post_meta($building,'_pera_show_pins',true) ?: [];
        if (!empty($data['remove'])) unset($pins[$target]);
        else {
            $x=(float)($data['x'] ?? -1);
            $y=(float)($data['y'] ?? -1);
            pera_suite_require($x>=0 && $x<=100 && $y>=0 && $y<=100,'Pin outside map.');
            $pins[$target]=compact('x','y','target');
        }
        update_post_meta($building,'_pera_show_pins',$pins);
        return ['ok'=>true];
    }
    if ($action==='media') {
        if (!pera_portal_inventory_access()) return pera_desk_error('Administrator required.',403);
        $media=[];
        foreach (['Day','Night','3D','Furnished','Unfurnished','Tour','Masterplan'] as $key) {
            $url=trim((string)($data['media'][$key] ?? ''));
            if ($url==='') continue;
            pera_suite_require(strlen($url)<=2048 && str_starts_with($url,'https://') && filter_var($url,FILTER_VALIDATE_URL),'Use HTTPS media URLs.');
            $media[$key]=esc_url_raw($url);
        }
        $id=$unit ?: $building;
        if (!update_post_meta($id,'_pera_show_media',wp_slash($media)) && get_post_meta($id,'_pera_show_media',true)!==$media) throw new RuntimeException();
        return ['ok'=>true];
    }
    pera_suite_require($slide['media'] && in_array($action,['start','sync'],true),'Choose a slide before sharing.');
    unset($slide['assets']);
    $key='pera_screen_'.$owner;
    if ($action==='start') {
        $token=bin2hex(random_bytes(24));
        $session=['expires'=>time()+1800,'hash'=>hash('sha256',$token)];
    } else {
        $session=get_transient($key);
        pera_suite_require($session && $session['expires']>time() && hash_equals($session['hash'],hash('sha256',(string)($data['token'] ?? ''))),'Session expired.');
    }
    $session['slide']=$slide;
    set_transient($key,$session,max(1,$session['expires']-time()));
    return ['token'=>$token ?? '', 'owner'=>$owner];
});

add_action('rest_api_init',static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/screen',[
        'methods'=>'POST','permission_callback'=>'__return_true','callback'=>static function ($request) {
            $args=$request->get_json_params();
            $session=get_transient('pera_screen_'.absint($args['owner'] ?? 0));
            if (!$session || $session['expires']<=time() || !hash_equals($session['hash'],hash('sha256',(string)($args['token'] ?? '')))) return pera_desk_error('Session unavailable.',404);
            return pera_desk_response($session['slide']);
        },
    ]);
});

function pera_show_guest()
{
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    status_header(200);
    $brand=pera_office_brand();
    $script=pera_portal_get_dist_asset_url('presentation.js');
    pera_portal_ui_style();
    wp_enqueue_style('pera-office',pera_portal_get_dist_asset_url('office.css'),['pera-identity'],pera_portal_get_asset_version('office.css'));
    ?>
    <!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?php echo esc_html($brand['name']); ?></title>
    <?php wp_print_styles(['pera-office']); ?></head>
    <body data-pera-ui class="po-workspace" style="<?php echo esc_attr(pera_office_tokens($brand)); ?>"><main id="ps-screen" data-screen="<?php echo esc_url(rest_url(PERA_PORTAL_REST_NAMESPACE.'/screen')); ?>"></main>
    <script src="<?php echo esc_url($script); ?>"></script></body></html>
    <?php
}
