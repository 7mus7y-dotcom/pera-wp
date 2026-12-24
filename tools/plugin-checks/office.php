<?php
// Only run against the disposable CI installation created by the workflow.
if (!defined('WP_CLI') || !WP_CLI || home_url() !== 'http://office.test' || getenv('PERA_DISPOSABLE') !== '1') {
    throw new RuntimeException('This test requires the isolated office.test fixture.');
}
function office_check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}
office_check(array_values(get_option('active_plugins')) === ['pera-portal/pera-portal.php'], 'Only Portal is active');
office_check(str_starts_with(get_stylesheet(), 'twenty') && !function_exists('get_field') && !function_exists('pera_ui_enqueue'), 'Stock theme without ACF or shared UI');
office_check(!pera_portal_uses_shared_ui() && shortcode_exists('pera_portal'), 'Standalone loader and shortcode');
foreach (['pera_building','pera_floor','pera_unit','pera_quote'] as $type) {
    office_check(post_type_exists($type), "Registered $type");
}
office_check(isset(rest_get_server()->get_routes()['/pera-portal/v1/units']), 'Unit API registered');
office_check(isset(get_option('rewrite_rules')['^portal/?$']), 'Portal URL registered');
$admin = get_current_user_id();
office_check($admin && pera_portal_current_user_can_access(), 'Local admin has access');
wp_set_current_user(0);
office_check(!pera_portal_current_user_can_access() && str_contains(do_shortcode('[pera_portal]'), 'pera-portal-access-denied'), 'Guest cannot enter');
wp_set_current_user($admin);
// Exercise lookup against the real isolated Portal database and permission callbacks.
$advisor = wp_insert_user(['user_login'=>'office-sample-advisor','user_pass'=>wp_generate_password(24),'role'=>'pera_portal_employee']);
office_check(!is_wp_error($advisor), 'Create disposable advisor');
global $wpdb;
[$clients] = pera_desk_tables();
foreach ([$admin,$advisor] as $owner) {
    office_check(1===$wpdb->insert($clients,[
        'advisor'=>$owner,'name'=>'Lookup sample '.$owner,'phone'=>'+905551234567','email'=>'lookup'.$owner.'@example.test',
        'stage'=>'New lead','shortlist'=>'[]','created_at'=>time(),'updated_at'=>time()
    ]), 'Create disposable lookup contact');
}
$request = new WP_REST_Request('GET','/pera-portal/v1/clients');
$request->set_param('lookup','quote');
$request->set_param('q','Lookup sample');
$result = rest_do_request($request);
office_check($result->get_status()===200 && count($result->get_data()['rows'])===2, 'Manager can search both lookup contacts');
wp_set_current_user($advisor);
$request->set_param('advisor',$admin);
$result = rest_do_request($request);
$rows = $result->get_data()['rows'] ?? [];
office_check($result->get_status()===200 && count($rows)===1 && $rows[0]['name']==='Lookup sample '.$advisor, 'Advisor lookup excludes other owners even with advisor parameter');
office_check(array_keys($rows[0])===['id','name','email','phone'], 'Lookup response exposes only necessary contact fields');
wp_set_current_user(0);
office_check(is_wp_error(pera_desk_quote_lookup($request)), 'Guest cannot look up contact data');
wp_set_current_user($admin);
$parent = 0;
foreach (['pera_building'=>'', 'pera_floor'=>'building', 'pera_unit'=>'floor'] as $type=>$relation) {
    $id = wp_insert_post(['post_type'=>$type,'post_title'=>'Sample '.$type,'post_status'=>'publish'], true);
    office_check(!is_wp_error($id) && $id, "Create $type");
    if ($relation) update_post_meta($id, $relation, $parent);
    $parent = $id;
    $records[$type] = $id;
}
update_post_meta($id,'unit_code','A12');
$development = pera_inventory_structure(['kind'=>'development','name'=>'Initial development'])['id'];
pera_inventory_structure(['kind'=>'assign','id'=>$records['pera_building'],'parent'=>$development]);
$building_slug = get_post_field('post_name',$records['pera_building']);
pera_inventory_structure(['kind'=>'rename','record_type'=>'development','id'=>$development,'name'=>'Renamed development']);
pera_inventory_structure(['kind'=>'rename','record_type'=>'building','id'=>$records['pera_building'],'name'=>"Arzu's block"]);
office_check(get_post_field('post_title',$development)==='Renamed development' && get_post_field('post_title',$records['pera_building'])==="Arzu's block", 'Rename development and building');
office_check(get_post_field('post_name',$records['pera_building'])===$building_slug && (int)get_post_meta($records['pera_building'],'_pera_development',true)===$development && (int)get_post_meta($records['pera_floor'],'building',true)===$records['pera_building'], 'Rename preserves existing links and hierarchy');
try {
    pera_inventory_structure(['kind'=>'rename','record_type'=>'floor','id'=>$records['pera_floor'],'name'=>'Not allowed']);
    throw new RuntimeException('Unexpected floor rename');
} catch (InvalidArgumentException $e) {
    office_check(true,'Rename rejects unsupported record type');
}
$floor = $records['pera_floor'];
$stock = pera_inventory_units($floor);
office_check(($stock[$id]['unit_code'] ?? null) === 'A12', 'Read inventory without ACF');
$html = do_shortcode(sprintf('[pera_portal building="%d" floor="%d"]', $records['pera_building'], $floor));
office_check(str_contains($html, 'pera-portal-root'), 'Render standalone viewer');
foreach (['pera-identity'=>'identity.css','pera-portal-viewer'=>'portal-viewer.css'] as $handle=>$name) {
    $src = wp_styles()->registered[$handle]->src ?? '';
    office_check(wp_style_is($handle) && $src === plugins_url('pera-portal/assets/dist/'.$name), "Local $name");
}
office_check(wp_script_is('pera-portal-phone') && wp_style_is('pera-portal-phone'), 'Shared local phone assets enqueued');
office_check(wp_script_is('pera-portal-viewer') && wp_scripts()->registered['pera-portal-viewer']->src === plugins_url('pera-portal/assets/dist/portal-viewer.js'), 'Local viewer script');
$token = wp_generate_password(32, false);
$quote = pera_portal_quote_save(['reference'=>'TEST-01', 'token'=>$token, 'unit_id'=>$id]);
office_check($quote instanceof WP_Post && pera_portal_quote_find_by_token($token)?->ID === $quote->ID, 'Store and retrieve a local quote');
$asset = wp_upload_bits('test-plan.txt', null, 'sample floor plan');
office_check(empty($asset['error']), 'Create local media fixture');
update_post_meta($id, 'office_sample_url', $asset['url']);
update_option('office_migration_sample', [$floor, $id, $token, $quote->ID, basename($asset['file'])]);
