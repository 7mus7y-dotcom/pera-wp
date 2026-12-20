<?php
defined('ABSPATH') || exit;

add_action('rest_api_init',static function () {
    foreach (['staff'=>'pera_office_staff_access','plans'=>'pera_portal_inventory_access',
              'stock'=>'pera_portal_inventory_access','settings'=>'pera_portal_inventory_access'] as $key=>$permission) {
        register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/office/'.$key,[
            'methods'=>in_array($key,['plans','staff'],true) ? 'GET, POST' : 'POST',
            'permission_callback'=>$permission,
            'callback'=>'pera_office_api_'.$key,
        ]);
    }
});

function pera_office_editable_user($user)
{
    return $user && $user->ID !== get_current_user_id() && count($user->roles) === 1
        && isset(pera_portal_team_roles()[reset($user->roles)]) && !user_can($user,'manage_options')
        && current_user_can('edit_user',$user->ID) && current_user_can('promote_user',$user->ID);
}

function pera_office_api_staff($request)
{
    $roles = pera_portal_team_roles();
    if ($request->get_method()==='GET') {
        $rows = [];
        foreach (get_users(['role__in'=>array_keys($roles),'orderby'=>'display_name']) as $user) {
            if (pera_office_editable_user($user)) {
                $rows[] = ['id'=>$user->ID,'name'=>$user->display_name,'email'=>$user->user_email,'role'=>reset($user->roles)];
            }
        }
        return pera_desk_response(['staff'=>$rows]);
    }
    $data = $request->get_json_params();
    $role = $data['role'] ?? '';
    if (!is_string($role) || !isset($roles[$role]) || !get_role($role)) return pera_desk_error('Choose a Portal role.');
    if (($data['action'] ?? '')==='change') {
        $user = get_userdata(absint($data['id'] ?? 0));
        if (!pera_office_editable_user($user)) return pera_desk_error('Account unavailable.',403);
        $user->set_role($role);
        return pera_desk_response(['id'=>$user->ID]);
    }
    $name = pera_portal_booking_text($data,'name',120);
    $email = pera_portal_booking_text($data,'email',100);
    if (($data['action'] ?? '')!=='invite' || !$name || !is_email($email) || is_multisite()) {
        return pera_desk_error('Use a name and email address. Multisite invitations require network administration.');
    }
    $id = wp_insert_user(['user_login'=>'portal-'.wp_generate_password(16,false),'user_email'=>$email,
        'display_name'=>$name,'role'=>$role,'user_pass'=>wp_generate_password(32)]);
    if (is_wp_error($id)) return pera_desk_error(wp_strip_all_tags($id->get_error_message()));
    wp_new_user_notification($id,null,'user');
    return pera_desk_response(['id'=>$id]);
}

function pera_office_api_settings($request)
{
    $data = $request->get_json_params();
    $name = pera_portal_booking_text($data,'name',100);
    $accent = sanitize_hex_color(pera_portal_booking_text($data,'accent',7));
    $logo = pera_portal_booking_text($data,'logo',1024);
    if (!$name || !$accent || (!empty($data['logo']) && (!preg_match('~^https://~i',$logo) || !wp_parse_url($logo,PHP_URL_HOST)))) {
        return pera_desk_error('Check the project name, colour and HTTPS logo URL.');
    }
    $brand=compact('name','accent','logo')+pera_office_brand();
    foreach (['secondary','highlight','background'] as $key) {
        if (!isset($data[$key])) continue;
        $color=sanitize_hex_color(pera_portal_booking_text($data,$key,7));
        if (!$color) return pera_desk_error('Check the project colours.');
        $brand[$key]=$color;
    }
    foreach (['font'=>['montserrat','system','serif'],'heading'=>['montserrat','system','serif'],
              'shape'=>['pill','rounded'],'appearance'=>['light','dark','auto']] as $key=>$valid) {
        if (!isset($data[$key])) continue;
        if (!in_array($data[$key],$valid,true)) return pera_desk_error('Choose a supported style.');
        $brand[$key]=$data[$key];
    }
    if (isset($data['cover'])) {
        $cover=pera_portal_booking_text($data,'cover',1024);
        if ($data['cover']!=='' && (!str_starts_with($cover,'https://') || !wp_parse_url($cover,PHP_URL_HOST))) return pera_desk_error('Use an HTTPS cover image.');
        $brand['cover']=$cover;
    }
    if (!update_option('pera_office_brand',$brand) && pera_office_brand()!=$brand) return pera_desk_error('Settings could not be saved.',500);
    return pera_desk_response($brand);
}

function pera_office_api_plans($request)
{
    $id = absint($request->get_param('building_id'));
    if (!$id || get_post_type($id)!=='pera_building' || get_post_status($id)!=='publish' || !pera_portal_can_edit_plans($id)) {
        return pera_desk_error('Building unavailable.',403);
    }
    $key = '_pera_payment_rules';
    $saved = get_post_meta($id,$key,true);
    if ($request->get_method()==='POST') {
        $data = $request->get_json_params();
        if (!is_array($data['rows'] ?? null) || count($data['rows'])>100 || array_filter($data['rows'],static function ($r) {
            return !is_array($r) || empty($r['active']);
        })) return pera_desk_error('Invalid payment plans.');
        $rules = pera_portal_validate_plans($data['rows']);
        if (is_wp_error($rules)) return $rules;
        if (($data['version'] ?? '')!==md5(serialize($saved))) return pera_desk_error('Plans changed. Reload before editing.',409);
        if ($saved!==$rules && !update_post_meta($id,$key,wp_slash($rules),$saved)) return pera_desk_error('Reload and try again.',409);
        $saved = $rules;
    }
    return pera_desk_response(['rows'=>$saved ?: [],'version'=>md5(serialize($saved))]);
}

// Serialize changes with the reservation transaction. Never store a temporary hold as unit metadata.
function pera_office_api_stock($request)
{
    global $wpdb;
    $data = $request->get_json_params();
    $id = absint($data['id'] ?? 0);
    if (!$id || get_post_type($id)!=='pera_unit' || !current_user_can('edit_post',$id)) return pera_desk_error('Unit unavailable.',403);
    $price = $data['price'] ?? '';
    $currency = $data['currency'] ?? '';
    $status = $data['status'] ?? '';
    if (!pera_portal_hundredths($price) || !in_array($currency,pera_portal_units_manager_get_allowed_currencies(),true)
        || !in_array($status,['available','sold'],true)) return pera_desk_error('Check price, currency and availability.');
    if ($wpdb->query('START TRANSACTION')===false) return pera_desk_error('Storage unavailable.',503);
    try {
        $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_unit' AND post_status='publish' FOR UPDATE",$id));
        if (!$locked) throw new RuntimeException();
        $live = pera_portal_booking_live();
        if ($live===null || isset($live[$id])) throw new RuntimeException();
        wp_cache_delete($id,'post_meta');
        $old = $data['previous'] ?? [];
        $list = get_post_meta($id,'price',true);
        if (!in_array($old['status'] ?? '',['available','sold'],true) ||
            (get_post_meta($id,'status',true) ?: 'available')!==$old['status'] ||
            strtoupper(get_post_meta($id,'currency',true) ?: 'GBP')!==($old['currency'] ?? '') ||
            (is_numeric($list) ? (float)$list : null)!==(isset($old['price']) ? (float)$old['price'] : null)) {
            throw new RuntimeException();
        }
        $before = ['price'=>$list,'currency'=>$old['currency'],'status'=>$old['status']];
        $price = str_replace(',','.',trim((string)$price));
        foreach (compact('price','currency','status') as $field=>$value) {
            if (get_post_meta($id,$field,true)!==$value && !update_post_meta($id,$field,$value)) throw new RuntimeException();
        }
        pera_inventory_log($id,'Quick edit',$before,compact('price','currency','status'));
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException();
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        wp_cache_delete($id,'post_meta');
        return pera_desk_error('Inventory changed, is on hold or is unavailable. Refresh before editing.',409);
    }
    wp_cache_delete($id,'post_meta');
    return pera_desk_response(['id'=>$id]);
}
