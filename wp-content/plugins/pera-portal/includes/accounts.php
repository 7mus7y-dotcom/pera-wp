<?php
defined('ABSPATH') || exit;

function pera_portal_team_roles()
{
    $employee = ['read', 'access_pera_portal', 'pera_portal_create_quotes'];
    $manager = array_merge($employee, [
        'pera_portal_manage_clients', 'pera_portal_manage_reservations',
        'pera_portal_manage_quotes', 'pera_portal_revoke_quotes',
    ]);
    $admin = array_merge($manager, [
        'pera_portal_manage_inventory', 'pera_portal_manage_payment_plans', 'upload_files',
    ]);
    return [
        'pera_portal_employee' => ['Portal Employee', $employee],
        'pera_portal_manager' => ['Portal Manager', $manager],
        'pera_portal_admin' => ['Portal Administrator', $admin],
        'pera_portal_calls'=>['Portal Call Centre',['read','access_pera_portal','pera_call_centre']],
        'pera_portal_reception'=>['Portal Reception',['read','pera_receive_visitors']],
        'pera_portal_agent'=>['Portal External Agent',['read','pera_register_referrals']],
        'pera_portal_investor'=>['Portal Developer',['read','pera_read_performance']],
    ];
}

// Provision on plugin upgrades too. Do not change any user's existing roles.
add_action('init',static function () {
    if (get_option('pera_portal_roles_version') === '2') return;
    foreach (pera_portal_team_roles() as $slug => [$label,$grants]) {
        if (!get_role($slug) && !add_role($slug,$label,array_fill_keys($grants,true))) return;
    }
    update_option('pera_portal_roles_version','2',true);
},5);

function pera_portal_inventory_access()
{
    return pera_portal_current_user_can_access() &&
        (current_user_can('manage_options') || current_user_can('pera_portal_manage_inventory'));
}

// Give existing site administrators access without persisting new capabilities on their role.
add_filter('user_has_cap',static function ($caps) {
    if (!empty($caps['manage_options'])) $caps['pera_portal_manage_inventory'] = true;
    return $caps;
});

// Use distinct meta capabilities so a general WordPress author cannot edit Portal data.
add_filter('register_post_type_args',static function ($args,$type) {
    if (!in_array($type,['pera_building','pera_floor','pera_unit','pera_quote'],true)) return $args;
    $args['capability_type'] = [$type,$type . 's'];
    $args['map_meta_cap'] = true;
    $args['capabilities'] = array_fill_keys([
        'edit_posts','edit_others_posts','edit_private_posts','edit_published_posts',
        'publish_posts','read_private_posts','delete_posts','delete_private_posts',
        'delete_published_posts','delete_others_posts','create_posts',
    ],'pera_portal_manage_inventory');
    if ($type==='pera_quote') $args['capabilities']['create_posts']='do_not_allow';
    return $args;
},10,2);

function pera_portal_user_has_team_role($user)
{
    return $user instanceof WP_User && (bool) array_intersect($user->roles,array_keys(pera_portal_team_roles()));
}

function pera_portal_login_redirect($redirect,$requested,$user)
{
    if (!pera_portal_user_has_team_role($user) || user_can($user,'manage_options')) return $redirect;
    $portal = home_url('/portal/');
    if (!$requested || untrailingslashit($requested) === untrailingslashit(admin_url())) return $portal;
    $target = wp_validate_redirect($requested,'');
    if ($target === '') return $portal;
    $path = wp_parse_url($target,PHP_URL_PATH);
    $home_path = trailingslashit((string)wp_parse_url(home_url('/'),PHP_URL_PATH));
    if (is_string($path) && strpos($path,$home_path) === 0) {
        $relative = trim(substr($path,strlen($home_path)),'/');
        if (preg_match('~^(?:[a-z]{2,3}(?:-[a-zA-Z]{2,8})*/)?(?:my-favourites|client-portal)$~i',$relative)) return $portal;
    }
    return $redirect;
}
add_filter('login_redirect','pera_portal_login_redirect',20,3);

function pera_portal_account_bar()
{
    if (is_admin() || !pera_portal_current_user_can_access()) return;
    $user = wp_get_current_user();
    $roles = pera_portal_team_roles();
    $label = current_user_can('manage_options') ? 'WordPress Administrator' : 'Portal staff';
    foreach (array_reverse($roles) as $slug => [$name]) {
        if (in_array($slug,$user->roles,true)) {
            $label = $name;
            break;
        }
    }
    ?>
    <nav class="pera-team-bar" aria-label="Portal account">
        <strong><?php echo esc_html($user->display_name . ' · ' . $label); ?></strong>
        <a href="<?php echo esc_url(home_url('/portal/')); ?>">Buildings</a>
        <?php if (current_user_can('list_users') && current_user_can('promote_users')) : ?>
            <a href="<?php echo esc_url(admin_url('users.php')); ?>">Staff accounts</a>
        <?php endif; ?>
        <?php if (pera_portal_booking_manager()) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=pera-portal-reservations')); ?>">Reservations</a>
        <?php endif; ?>
        <a href="<?php echo esc_url(wp_lostpassword_url(home_url('/portal/'))); ?>">Reset password</a>
        <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Sign out</a>
    </nav>
    <?php
}
