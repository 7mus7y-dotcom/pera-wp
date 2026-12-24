<?php
defined('ABSPATH') || exit;

function pera_desk_response($data)
{
    $response = rest_ensure_response($data);
    $response->header('Cache-Control','private, no-store');
    return $response;
}

function pera_desk_enrich($client)
{
    global $wpdb;
    [, $activity] = pera_desk_tables();
    $id = (int) $client['id'];
    $client['shortlist'] = json_decode($client['shortlist'],true) ?: [];
    [, $leads]=pera_desk_lead_tables();
    $client['details']=pera_desk_details($id);
    $client['enquiries']=$wpdb->get_results($wpdb->prepare(
        "SELECT id,received,payload,seen FROM $leads WHERE client=%d ORDER BY id DESC LIMIT 100",$id
    ),ARRAY_A);
    foreach ($client['enquiries'] as &$enquiry) $enquiry['payload']=json_decode($enquiry['payload'],true);
    unset($enquiry);
    $client['owner'] = pera_desk_label($client['advisor']);
    $client['units'] = [];
    $client['viewer_url'] = '';
    foreach ($client['shortlist'] as $unit_id) {
        if (get_post_type($unit_id) !== 'pera_unit' || get_post_status($unit_id) !== 'publish') continue;
        $floor = absint(get_post_meta($unit_id,'floor',true));
        $building = $floor ? absint(get_post_meta($floor,'building',true)) : 0;
        if (!$building || get_post_status($floor)!=='publish' || get_post_status($building)!=='publish') continue;
        $client['units'][] = ['id'=>$unit_id,'label'=>get_the_title($building).' / '.get_post_meta($unit_id,'unit_code',true)];
        if (!$client['viewer_url']) {
            $client['viewer_url'] = add_query_arg('compare_ids',implode(',',$client['shortlist']),home_url('/portal/building/'.$building.'/'));
        }
    }
    $client['events'] = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $activity WHERE client=%d ORDER BY (due_at>0 AND done_at=0) DESC, id DESC LIMIT 150",$id
    ),ARRAY_A);
    foreach ($client['events'] as &$event) $event['by'] = pera_desk_label($event['actor']);
    unset($event);
    $client['quotes'] = [];
    $quotes = get_posts([
        'post_type'=>'pera_quote','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids',
        'meta_key'=>'_pera_quote_desk_client','meta_value'=>(string) $id,
    ]);
    foreach ($quotes as $qid) {
        $payload = json_decode((string) get_post_meta($qid,'_pera_quote_payload_v1',true),true);
        if (!is_array($payload)) continue;
        $client['quotes'][] = [
            'reference'=>$payload['reference'] ?? '', 'unit'=>$payload['unit_code'] ?? '',
            'building'=>$payload['building_title'] ?? '', 'price'=>$payload['price'] ?? '',
            'currency'=>$payload['currency'] ?? '', 'plan'=>$payload['payment_plan']['label'] ?? '',
            'status'=>pera_portal_quote_get_business_status($qid),
            'url'=>pera_portal_quote_get_public_url(get_post_meta($qid,'_pera_quote_token',true)),
        ];
    }
    $table = pera_portal_booking_table();
    $client['reservations'] = $wpdb->get_results($wpdb->prepare(
        "SELECT unit_code,building_id,event_type,created_at,expires_at FROM $table WHERE client_ref=%s AND created_at>=%d ORDER BY id DESC LIMIT 100",
        'PORTAL:' . $id, (int) $client['created_at']
    ),ARRAY_A);
    foreach ($client['reservations'] as &$event) $event['building'] = get_the_title((int) $event['building_id']);
    unset($event);
    return $client;
}

// A bounded, private quote lookup: no reports, timelines, campaign data or other advisors' contacts.
function pera_desk_quote_lookup($request)
{
    global $wpdb;
    if (!pera_portal_current_user_can_access() || !pera_portal_quote_user_can_create() ||
        !apply_filters('pera_staff_action',true,'portal.desk.view') || !apply_filters('pera_staff_action',true,'portal.quotes.create')) return pera_desk_error('Client lookup unavailable.',403);
    $q = sanitize_text_field((string)$request->get_param('q'));
    if (strlen($q)<2 || strlen($q)>150) return pera_desk_response(['rows'=>[]]);
    [$clients] = pera_desk_tables();
    $like = '%' . $wpdb->esc_like($q) . '%';
    $phone = preg_replace('/[\s().-]/','',$q);
    $phone_like = '%' . $wpdb->esc_like($phone ?: $q) . '%';
    $id = preg_match('/^#?[0-9]+$/D',$q) ? absint(ltrim($q,'#')) : 0;
    $where = $wpdb->prepare('(name LIKE %s OR email LIKE %s OR phone LIKE %s OR id=%d)',$like,$like,$phone_like,$id);
    if (!pera_desk_manager()) $where .= $wpdb->prepare(' AND advisor=%d',get_current_user_id());
    $rows = $wpdb->get_results("SELECT id,name,email,phone FROM $clients WHERE $where ORDER BY updated_at DESC,id DESC LIMIT 10",ARRAY_A);
    if ($wpdb->last_error) return pera_desk_error('Client lookup unavailable.',503);
    return pera_desk_response(['rows'=>$rows]);
}

function pera_desk_read($request)
{
    if ($request->get_param('lookup')==='quote') return pera_desk_quote_lookup($request);
    global $wpdb;
    [$clients,$activity] = pera_desk_tables();
    $id = absint($request->get_param('id'));
    if ($id) {
        $client = pera_desk_client($id);
        if (!$client) return pera_desk_error('Client unavailable.',404);
        return pera_desk_response(pera_desk_enrich($client));
    }
    $manager = pera_desk_manager();
    $advisor = $manager ? absint($request->get_param('advisor')) : get_current_user_id();
    $scope = $advisor ? $wpdb->prepare('c.advisor=%d',$advisor) : '1=1';
    $page = max(1,absint($request->get_param('page')));
    $q = sanitize_text_field((string) $request->get_param('q'));
    $stage = (string) $request->get_param('stage');
    $where = $scope;
    if ($stage !== '') $where .= $wpdb->prepare(' AND c.stage=%s',$stage);
    if ($q !== '') {
        $like = '%' . $wpdb->esc_like($q) . '%';
        $phone = preg_replace('/[\s().-]/','',$q);
        $phone_like = '%' . $wpdb->esc_like($phone ?: $q) . '%';
        $where .= $wpdb->prepare(' AND (c.name LIKE %s OR c.phone LIKE %s OR c.email LIKE %s OR c.campaign LIKE %s OR c.source LIKE %s OR c.id=%d)',
            $like,$phone_like,$like,$like,$like,absint(ltrim($q,'#')));
    }
    $offset = ($page-1)*25;
    $rows = $wpdb->get_results(
        "SELECT c.id,c.name,c.stage,c.advisor,c.source,c.campaign,c.phone,c.email,
            (SELECT MIN(due_at) FROM $activity a WHERE a.client=c.id AND a.due_at>0 AND a.done_at=0) AS due
         FROM $clients c WHERE $where ORDER BY c.updated_at DESC,c.id DESC LIMIT 26 OFFSET $offset", ARRAY_A);
    if ($wpdb->last_error) return pera_desk_error('Sales desk unavailable.',503);
    $reports = $wpdb->get_results("SELECT c.advisor,c.source,c.campaign,c.stage,COUNT(*) AS total
        FROM $clients c WHERE $scope GROUP BY c.advisor,c.source,c.campaign,c.stage",ARRAY_A);
    $agenda = $wpdb->get_results("SELECT a.id,a.kind,a.note,a.due_at,a.client,c.name,c.advisor
        FROM $activity a INNER JOIN $clients c ON c.id=a.client
        WHERE $scope AND a.done_at=0 AND a.due_at>0 ORDER BY a.due_at ASC LIMIT 100", ARRAY_A);
    if (function_exists('apply_filters') && !apply_filters('pera_staff_action',true,'portal.reports.view')) $reports = [];
    $owners = [];
    foreach ($reports as $row) $owners[$row['advisor']] = pera_desk_label($row['advisor']);
    $dueCount=(int)$wpdb->get_var("SELECT COUNT(*) FROM $activity a JOIN $clients c ON a.client=c.id WHERE $scope AND a.due_at>0 AND a.done_at=0 AND a.due_at<=".time());
    return pera_desk_response(['overdue'=>$dueCount]+pera_desk_inbox($advisor)+['rows'=>array_slice($rows,0,25),'more'=>count($rows)>25,'reports'=>$reports,'agenda'=>$agenda,'owners'=>$owners]);
}

add_action('rest_api_init', static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE, '/clients', [
        [
            'methods'=>WP_REST_Server::READABLE,'callback'=>'pera_desk_read',
            'permission_callback'=>'pera_portal_rest_permission_staff',
            'args'=>[
                'id'=>['type'=>'integer','minimum'=>1], 'advisor'=>['type'=>'integer','minimum'=>0],
                'page'=>['type'=>'integer','minimum'=>1,'maximum'=>1000000],
                'stage'=>['type'=>'string'],'q'=>['type'=>'string','maxLength'=>150],
                'lookup'=>['type'=>'string','enum'=>['quote']],
            ],
        ],
        ['methods'=>WP_REST_Server::CREATABLE,'callback'=>'pera_desk_write','permission_callback'=>'pera_portal_rest_permission_staff'],
    ]);
});

function pera_desk_assets()
{
    static $loaded = false;
    if ($loaded || !pera_portal_current_user_can_access()) return;
    $loaded = true;
    pera_portal_phone_assets();
    pera_portal_register_identity_style();
    wp_enqueue_style('pera-sales-desk',pera_portal_get_dist_asset_url('desk.css'),['pera-identity'],pera_portal_get_asset_version('desk.css'));
    wp_enqueue_script('pera-sales-desk',pera_portal_get_dist_asset_url('desk.js'),[],pera_portal_get_asset_version('desk.js'),true);
    $advisors = [];
    if (pera_desk_manager()) {
        $eligible = ['access_pera_portal','manage_options','manage_network','manage_network_options','edit_crm_clients','edit_crm_leads','edit_crm_deals'];
        if (defined('PERA_PORTAL_ACCESS_CAP')) $eligible[] = PERA_PORTAL_ACCESS_CAP;
        foreach (get_users(['fields'=>['ID','display_name'],'orderby'=>'display_name','capability__in'=>$eligible]) as $user) {
            if (pera_portal_user_can_access((int) $user->ID)) $advisors[] = [(int) $user->ID,$user->display_name];
        }
    }
    wp_localize_script('pera-sales-desk','PeraDeskConfig',[
        'labels'=>pera_suite_dictionary(),'url'=>rest_url(PERA_PORTAL_REST_NAMESPACE.'/clients'),'nonce'=>wp_create_nonce('wp_rest'),
        'scope'=>get_current_blog_id().'-'.get_current_user_id(),
        'autoRoute'=>pera_desk_manager() && pera_routing_settings()['enabled'],
        'user'=>get_current_user_id(),'advisors'=>$advisors,'stages'=>pera_desk_stages(),
    ]);
}
