<?php
defined('ABSPATH') || exit;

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
        'clients'=>'Clients', 'schedule'=>'Schedule', 'buildings'=>'Buildings',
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
    return $pages;
}

function pera_office_brand()
{
    return (array)get_option('pera_office_brand',[]) + ['name'=>'Pera Portal','accent'=>'#135949','logo'=>''];
}

function pera_office_start($title)
{
    $title=pera_suite_label($title);
    $brand = pera_office_brand();
    show_admin_bar(false);
    nocache_headers();
    status_header(200);
    header('X-Robots-Tag: noindex, nofollow');
    wp_enqueue_style('pera-office',pera_portal_get_dist_asset_url('office.css'),[],pera_portal_get_asset_version('office.css'));
    add_filter('pre_get_document_title',static function () use ($brand,$title) {
        return esc_html($title.' · '.$brand['name']);
    });
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>><head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?php if (!current_theme_supports('title-tag')) : ?><title><?php echo esc_html($title.' · '.$brand['name']); ?></title><?php endif; ?>
    <?php wp_head(); ?></head>
    <body <?php body_class('po-workspace'); ?> style="--po-accent:<?php echo esc_attr(sanitize_hex_color($brand['accent'])); ?>">
    <?php wp_body_open();
}

function pera_office_logo()
{
    $brand = pera_office_brand();
    echo '<div class="po-brand">';
    if ($brand['logo']) echo '<img alt="" src="'.esc_url($brand['logo']).'">';
    else echo '<svg width="34" height="36" viewBox="0 0 34 36" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 33V13L17 3v30H2Zm15-22 14 7v15H17M9 33V14m15 19V19"/></svg>';
    echo '<span>'.esc_html($brand['name']).'</span></div>';
}

function pera_office_login($redirect)
{
    pera_office_start('Sign in');
    echo '<main class="po-login"><div>';
    pera_office_logo();
    echo '<section class="po-card"><small>'.esc_html(pera_suite_label('Sales office')).'</small><h1>'.esc_html(pera_suite_label('Sign in')).'</h1>';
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
                <summary><?php echo esc_html(pera_suite_label('Menu')); ?> · <?php echo esc_html(pera_suite_label(pera_office_pages()[$page])); ?></summary>
                <nav aria-label="Mobile sales office">
                <?php foreach (pera_office_pages() as $key=>$label) : ?>
                    <a href="<?php echo esc_url(add_query_arg('office',$key,$home)); ?>"><?php echo esc_html(pera_suite_label($label)); ?></a>
                <?php endforeach; ?>
                </nav>
            </details>
            <nav aria-label="Sales office">
            <?php foreach (pera_office_pages() as $key=>$label) : ?>
                <a <?php if ($key===$page) echo 'aria-current="page"'; ?> href="<?php echo esc_url(add_query_arg('office',$key,$home)); ?>"><?php echo esc_html(pera_suite_label($label)); ?></a>
            <?php endforeach; ?>
            </nav>
            <div class="po-user">
                <strong><?php echo esc_html($user->display_name); ?></strong>
                <span><?php echo esc_html($role); ?></span>
                <a href="<?php echo esc_url(wp_lostpassword_url($home)); ?>"><?php echo esc_html(pera_suite_label('Reset password')); ?></a>
                <a href="<?php echo esc_url(wp_logout_url($home)); ?>"><?php echo esc_html(pera_suite_label('Sign out')); ?></a>
            </div>
        </aside>
        <div class="po-body"><header class="po-heading"><small><?php echo esc_html(pera_suite_label('Sales office')); ?></small><h1><?php echo esc_html(pera_suite_label($title)); ?></h1></header>
    <?php
}

function pera_office_footer()
{
    echo '</div></div>';
    wp_footer();
    echo '</body></html>';
}
