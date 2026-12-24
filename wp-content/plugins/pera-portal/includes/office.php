<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/assets/ui.php';

function pera_office_staff_access()
{
    return pera_portal_current_user_can_access() && current_user_can('manage_options')
        && current_user_can('list_users') && current_user_can('promote_users') && current_user_can('create_users');
}

function pera_office_pages()
{
    if (!pera_portal_current_user_can_access()) return pera_suite_pages();
    $pages = [
        'home'=>pera_desk_manager() ? 'Team overview' : 'My day',
        'clients'=>'Clients', 'schedule'=>'Schedule', 'buildings'=>'Developments',
        'inventory'=>'Inventory', 'reservations'=>'Reservations', 'reports'=>'Reports',
    ];
    $pages=array_slice($pages,0,2,true)+pera_suite_pages()+array_slice($pages,2,null,true);
    $pages['responses']='Response queue';
    if (pera_desk_manager()) $pages['routing']='Lead routing';
    if (pera_portal_inventory_access()) {
        $pages['manage'] = 'Manage stock';
        if (current_user_can('manage_options') || current_user_can('pera_portal_manage_payment_plans')) {
            $pages['plans'] = 'Payment plans';
        }
        $pages['settings'] = 'Project settings';
    }
    if (pera_office_staff_access()) $pages['staff'] = 'Staff accounts';
    return function_exists('apply_filters') ? apply_filters('pera_portal_staff_pages', $pages) : $pages;
}

// Sales navigation uses the same parent metadata as Manage stock. This is
// deliberately a read-only catalog, not the edit-capability inventory tree.
function pera_office_catalog()
{
    $catalog = ['developments'=>[], 'buildings'=>[]];
    if (!pera_portal_current_user_can_access()) return $catalog;
    $query = ['post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC','suppress_filters'=>false];
    $developments = [];
    foreach (get_posts(['post_type'=>'pera_development']+$query) as $post) {
        $id = (int)$post->ID;
        $developments[$id] = ['id'=>$id,'title'=>wp_strip_all_tags(get_the_title($post))];
    }
    foreach (get_posts(['post_type'=>'pera_building']+$query) as $post) {
        $id = (int)$post->ID;
        // Shared by the office landing page and the viewer's building switcher.
        if (function_exists('apply_filters') && !apply_filters('pera_portal_staff_building', true, $id)) {
            $filtered = true;
            continue;
        }
        $parent = (int)get_post_meta($id,'_pera_development',true);
        // Keep legacy buildings reachable, including orphaned assignments.
        if (!isset($developments[$parent])) $parent = 0;
        $catalog['buildings'][] = ['id'=>$id,'title'=>wp_strip_all_tags(get_the_title($post)),
            'development_id'=>$parent,'url'=>home_url('/portal/building/'.$id.'/')];
        if (!$parent) $unassigned = true;
    }
    if (!empty($unassigned)) $developments[0] = ['id'=>0,'title'=>pera_suite_label('Unassigned buildings')];
    if (!empty($filtered)) {
        $developments = array_intersect_key($developments, array_flip(array_column($catalog['buildings'], 'development_id')));
    }
    $catalog['developments'] = array_values($developments);
    return $catalog;
}

function pera_office_brand()
{
    return (array)get_option('pera_office_brand',[])+[
        'name'=>'Pera Portal','logo'=>'','accent'=>'#002d72','secondary'=>'#0056b3',
        'highlight'=>'#ffed00','background'=>'#f7f7f7','font'=>'montserrat','heading'=>'montserrat',
        'shape'=>'pill','cover'=>'','appearance'=>'light',
    ];
}

function pera_office_luminance($hex)
{
    $hex=ltrim($hex,'#');
    if (strlen($hex)===3) $hex=preg_replace('/(.)/','$1$1',$hex);
    $luma=0;
    foreach ([.2126,.7152,.0722] as $i=>$weight) {
        $v=hexdec(substr($hex,2*$i,2))/255;
        $luma+=$weight*($v<=.04045?$v/12.92:(($v+.055)/1.055)**2.4);
    }
    return $luma;
}

function pera_office_tokens($brand)
{
    $fonts=['montserrat'=>'var(--pera-ui-default-font)','system'=>'system-ui, sans-serif','serif'=>'Georgia, serif'];
    $styles=[];
    foreach (['accent','secondary','highlight','background'] as $key) {
        $color=sanitize_hex_color($brand[$key] ?? '');
        if ($color) $styles[]='--pera-ui-'.$key.':'.$color;
    }
    $lum=pera_office_luminance(sanitize_hex_color($brand['accent'] ?? '') ?: '#002d72');
    $styles[]='--pera-ui-on:'.($lum>.179?'#000':'#fff');
    $styles[]='--pera-ui-strong:'.($lum>.16?'color-mix(in srgb,var(--pera-ui-accent) 40%,var(--pera-ui-deep))':'var(--pera-ui-accent)');
    $styles[]='--pera-ui-font:'.($fonts[$brand['font'] ?? ''] ?? $fonts['montserrat']);
    $styles[]='--pera-ui-heading:'.($fonts[$brand['heading'] ?? ''] ?? $fonts['montserrat']);
    $styles[]='--pera-ui-button-radius:'.(($brand['shape'] ?? '')==='rounded'?'8px':'999px');
    return implode(';',$styles);
}

function pera_office_icon($key)
{
    $map=['home'=>'home','clients'=>'users','pipeline'=>'valuation','calendar'=>'calendar','schedule'=>'clock',
        'responses'=>'phone-call','messages'=>'envelope','imports'=>'upload','buildings'=>'building','inventory'=>'property',
        'reservations'=>'key-ready','contracts'=>'legal','partners'=>'users-group','reception'=>'user-add','reports'=>'chart',
        'performance'=>'chart','routing'=>'sort','workflows'=>'notes','presentation'=>'play','settings'=>'filter-sliders',
        'manage'=>'floor-plan','plans'=>'currency','staff'=>'shield-check','setup'=>'wp-admin'];
    echo '<svg class="po-icon" aria-hidden="true" width="20" height="20" fill="none"><use href="'.
        esc_url(pera_portal_get_dist_asset_url('symbols.svg').'#po-i-'.($map[$key] ?? $key)).'"></use></svg>';
}

function pera_office_navigation($page)
{
    $pages=pera_office_pages();
    $groups=[
        'Workspace'=>['home','clients','pipeline','responses','calendar','schedule','messages'],
        'Sales office'=>['buildings','inventory','presentation','reservations','contracts','reception','partners'],
        'Insights'=>['reports','performance'],
        'Administration'=>['manage','plans','imports','routing','workflows','staff','settings','setup'],
    ];
    foreach ($groups as $name=>$keys) {
        $keys=array_intersect($keys,array_keys($pages));
        if (!$keys) continue;
        echo '<div class="po-group"><span>'.esc_html(pera_suite_label($name)).'</span>';
        foreach ($keys as $key) {
            $label=pera_suite_label($pages[$key]);
            echo '<a '.($key===$page?'aria-current="page" ':'').'href="'.esc_url(add_query_arg('office',$key,home_url('/portal/'))).
                '" aria-label="'.esc_attr($label).'" title="'.esc_attr($label).'">';
            pera_office_icon($key);
            echo '<span>'.esc_html($label).'</span></a>';
        }
        echo '</div>';
    }
}

function pera_office_start($title)
{
    $title=pera_suite_label($title);
    $brand = pera_office_brand();
    show_admin_bar(false);
    nocache_headers();
    status_header(200);
    header('X-Robots-Tag: noindex, nofollow');
    $GLOBALS['pera_office_standalone']=true;
    pera_portal_ui_style();
    pera_portal_phone_assets();
    $shared = pera_portal_uses_shared_ui();
    $controls = $shared ? 'office-controls.js' : 'appearance.js';
    wp_enqueue_script('pera-appearance',pera_portal_get_dist_asset_url($controls),$shared ? ['pera-ui-v1'] : [],pera_portal_get_asset_version($controls),false);
    wp_enqueue_style('pera-office',pera_portal_get_dist_asset_url('office.css'),['pera-identity'],pera_portal_get_asset_version('office.css'));
    // Private office metadata must not inherit the public property archive title.
    $social_title = $brand['name'].' – Digital Sales Office';
    $document_title = is_user_logged_in() ? $title.' · '.$brand['name'] : $social_title;
    add_filter('pre_get_document_title',static function () use ($document_title) {
        return $document_title;
    },1000);
    add_action('wp_head',static function () use ($brand,$social_title) {
        echo '<meta property="og:title" content="'.esc_attr($social_title).'">'."\n";
        echo '<meta property="og:site_name" content="'.esc_attr($brand['name']).'">'."\n";
        echo '<meta property="og:type" content="website">'."\n";
        echo '<meta property="og:url" content="'.esc_url(home_url('/portal/')).'">'."\n";
        echo '<meta name="twitter:card" content="summary">'."\n";
        echo '<meta name="twitter:title" content="'.esc_attr($social_title).'">'."\n";
    },3);
    add_filter('wp_robots',static function ($robots) {
        unset($robots['index'],$robots['follow']);
        $robots['noindex'] = true;
        $robots['nofollow'] = true;
        return $robots;
    },1000);
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?> data-pera-preference-key="po:mode" data-pera-default="<?php echo esc_attr($brand['appearance']); ?>"><head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?php if (!current_theme_supports('title-tag')) : ?><title><?php echo esc_html($social_title); ?></title><?php endif; ?>
    <?php wp_head(); ?></head>
    <body data-pera-ui <?php body_class('po-workspace'); ?> style="<?php echo esc_attr(pera_office_tokens($brand)); ?>">
    <?php wp_body_open();
}

function pera_office_logo()
{
    $brand = pera_office_brand();
    echo '<div class="po-brand">';
    if ($brand['logo']) echo '<img alt="" src="'.esc_url($brand['logo']).'">';
    elseif ($brand['name']==='Pera Portal') echo '<img class="po-pera" src="'.esc_url(pera_portal_get_dist_asset_url('pera.svg')).'" alt="">';
    else echo '<svg width="34" height="36" viewBox="0 0 34 36" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 33V13L17 3v30H2Zm15-22 14 7v15H17M9 33V14m15 19V19"/></svg>';
    echo '<span>'.esc_html($brand['name']).'</span></div>';
}

function pera_office_login($redirect)
{
    $staff_login = function_exists('apply_filters') ? apply_filters('pera_office_login_target', '', $redirect) : '';
    if ($staff_login) {
        wp_safe_redirect($staff_login);
        exit;
    }
    pera_office_start('Sign in');
    $brand=pera_office_brand();
    echo '<main class="po-login">';
    if ($brand['cover']) echo '<img class="po-cover" alt="" src="'.esc_url($brand['cover']).'">';
    echo '<div>';
    pera_office_logo();
    echo '<section class="po-card pera-card"><small>'.esc_html(pera_suite_label('Sales office')).'</small><h1>'.esc_html(pera_suite_label('Sign in')).'</h1>';
    $labels=pera_suite_dictionary()?['label_username'=>'Kullanıcı adı veya e-posta','label_password'=>'Şifre','label_remember'=>'Beni hatırla','label_log_in'=>'Giriş yap']:[];
    wp_login_form(['redirect'=>$redirect]+$labels);
    echo '<a href="'.esc_url(wp_lostpassword_url($redirect)).'">'.esc_html(pera_suite_label('Forgot your password?')).'</a></section></div></main>';
    wp_footer();
    echo '</body></html>';
}

function pera_office_header($page,$title)
{
    $user = wp_get_current_user();
    $role = current_user_can('manage_options') ? 'Site administrator' : 'Sales team';
    foreach (pera_portal_team_roles() as $key=>[$name]) {
        if (in_array($key,$user->roles,true)) $role = $name;
    }
    $home = home_url('/portal/');
    pera_office_start($title);
    ?>
    <div class="po-frame">
        <aside class="po-rail">
            <?php pera_office_logo(); ?>
            <details class="po-menu">
                <summary><?php pera_office_icon('bars'); echo esc_html(pera_suite_label('Menu')); ?></summary>
                <nav aria-label="Mobile sales office"><?php pera_office_navigation($page); ?></nav>
            </details>
            <nav aria-label="Sales office"><?php pera_office_navigation($page); ?></nav>
            <div class="po-user">
                <strong><?php echo esc_html($user->display_name); ?></strong>
                <span><?php echo esc_html($role); ?></span>
                <a href="<?php echo esc_url(wp_lostpassword_url($home)); ?>"><?php echo esc_html(pera_suite_label('Reset password')); ?></a>
                <a href="<?php echo esc_url(wp_logout_url($home)); ?>"><?php echo esc_html(pera_suite_label('Sign out')); ?></a>
            </div>
        </aside>
        <div class="po-body" data-office="<?php echo esc_attr($page); ?>">
        <header class="po-heading">
            <button class="po-tool po-collapse" type="button" aria-pressed="false" aria-label="<?php echo esc_attr(pera_suite_label('Compact menu')); ?>"><?php pera_office_icon('bars'); ?></button>
            <div><small><?php echo esc_html(pera_suite_label('Sales office')); ?></small><h1><?php echo esc_html(pera_suite_label($title)); ?></h1></div>
            <div class="po-actions">
                <button class="po-tool po-mode" data-pera-toggle type="button" aria-pressed="false" aria-label="<?php echo esc_attr(pera_suite_label('Dark mode')); ?>"><?php pera_office_icon('moon'); pera_office_icon('sun'); ?></button>
                <button class="po-tool po-print" type="button" aria-label="<?php echo esc_attr(pera_suite_label('Print')); ?>"><?php pera_office_icon('print'); ?></button>
            </div>
        </header>
    <?php
}

function pera_office_footer()
{
    echo '</div></div>';
    wp_footer();
    echo '</body></html>';
}
