<?php
defined('ABSPATH') || exit;

function pera_channel_config()
{
    return defined('PERA_PORTAL_CHANNELS') && is_array(PERA_PORTAL_CHANNELS) ? PERA_PORTAL_CHANNELS : [];
}

function pera_channel_intake($lead)
{
    // A public form or signed webhook always uses the configured integration policy.
    $request=new WP_REST_Request('POST');
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode($lead));
    return pera_desk_transaction($request,true,true);
}

add_shortcode('pera_enquiry',static function () {
    if (empty(pera_channel_config()['website'])) return '';
    $params=['source'=>'utm_source','campaign'=>'utm_campaign','medium'=>'utm_medium','creative'=>'utm_content','ad'=>'utm_term','gclid'=>'gclid','fbclid'=>'fbclid'];
    ob_start(); ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="pera-enquiry">
        <input type="hidden" name="action" value="pera_site_lead">
        <?php wp_nonce_field('pera_site_lead'); ?>
        <input type="hidden" name="reference" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
        <?php foreach ($params as $key=>$param) : ?>
            <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr(pera_desk_field(wp_unslash($_GET),$param,100) ?: ''); ?>">
        <?php endforeach; ?>
        <label hidden>Leave empty<input name="company_site" tabindex="-1" autocomplete="off"></label>
        <label>Name <input name="name" autocomplete="name" required maxlength="120"></label>
        <label>Email <input type="email" name="email" autocomplete="email"></label>
        <label>Phone with country code <input type="tel" name="phone" autocomplete="tel"></label>
        <label>Preferred language <input name="language"></label>
        <label>Message <textarea name="message" maxlength="2000"></textarea></label>
        <button type="submit">Request contact</button>
    </form>
    <?php return ob_get_clean();
});

function pera_channel_form()
{
    if (empty(pera_channel_config()['website'])) wp_die('Form unavailable.','',['response'=>403]);
    check_admin_referer('pera_site_lead');
    $p=wp_unslash($_POST);
    $key='pera_lead_'.hash_hmac('sha256',$_SERVER['REMOTE_ADDR'] ?? '',wp_salt());
    $count=(int)get_transient($key);
    if ($count>=10 || !empty($p['company_site'])) wp_die('Try again later.','',['response'=>429]);
    set_transient($key,$count+1,600);
    $lead=array_intersect_key($p,array_flip(['name','email','phone','message','language','source','campaign','medium','creative','ad','gclid','fbclid']));
    $lead['source']=($lead['source'] ?? '') ?: 'Website';
    $lead['external_id']='site:'.hash('sha256',wp_json_encode([$p['reference'] ?? '',$lead]));
    $result=pera_channel_intake($lead);
    if (is_wp_error($result)) wp_die('Check your contact details or try later.','',['response'=>400]);
    wp_die('Thank you. Your enquiry has been received.','Enquiry',['response'=>200,'back_link'=>true]);
}
add_action('admin_post_nopriv_pera_site_lead','pera_channel_form');
add_action('admin_post_pera_site_lead','pera_channel_form');

function pera_channel_graph($path,$token,$body=null)
{
    $version=pera_channel_config()['version'] ?? '';
    pera_suite_require(preg_match('/^v[0-9]+\.[0-9]+$/D',$version) && $token,'Configure the messaging service.');
    $args=['headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json'],'timeout'=>12,'redirection'=>0];
    if ($body!==null) $args+=['method'=>'POST','body'=>wp_json_encode($body)];
    $response=wp_remote_request('https://graph.facebook.com/'.$version.'/'.$path,$args);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) throw new RuntimeException();
    $data=json_decode(wp_remote_retrieve_body($response),true);
    if (!is_array($data) || isset($data['error'])) throw new RuntimeException();
    return $data;
}

function pera_channel_verify($request)
{
    $cfg=pera_channel_config();
    $secret=$cfg['app_secret'] ?? '';
    if (!$secret) return false;
    if ($request->get_method()==='GET') {
        return !empty($cfg['verify']) && $request->get_param('hub_mode')==='subscribe' &&
            hash_equals($cfg['verify'],(string)$request->get_param('hub_verify_token'));
    }
    return hash_equals('sha256='.hash_hmac('sha256',$request->get_body(),$secret),(string)$request->get_header('x-hub-signature-256'));
}

function pera_channel_webhook($request)
{
    if ($request->get_method()==='GET') {
        $challenge=(string)$request->get_param('hub_challenge');
        if (!ctype_digit($challenge)) return pera_desk_error('Invalid challenge.');
        header('Content-Type: text/plain');
        echo $challenge;
        exit;
    }
    $cfg=pera_channel_config();
    try {
        foreach ($request->get_json_params()['entry'] ?? [] as $entry) foreach ($entry['changes'] ?? [] as $change) {
            $v=$change['value'] ?? [];
            if ($change['field']==='leadgen' && !empty($cfg['page_id']) && (string)$entry['id']===(string)$cfg['page_id']) {
                $id=(string)$v['leadgen_id'];
                if (!ctype_digit($id)) continue;
                $lead=pera_channel_graph($id.'?fields=field_data,campaign_name,ad_name',$cfg['page_token'] ?? '');
                $fields=[];
                foreach ($lead['field_data'] ?? [] as $f) $fields[$f['name']]=$f['values'][0] ?? '';
                $result=pera_channel_intake(['external_id'=>'meta:'.$id,'source'=>'Meta','campaign'=>$lead['campaign_name'] ?? '',
                    'ad'=>$lead['ad_name'] ?? '','name'=>$fields['full_name'] ?? trim(($fields['first_name'] ?? '').' '.($fields['last_name'] ?? '')),
                    'phone'=>$fields['phone_number'] ?? '','email'=>$fields['email'] ?? '']);
                if (is_wp_error($result)) return $result;
            }
            if ($change['field']!=='messages' || empty($cfg['phone_id']) || (string)($v['metadata']['phone_number_id'] ?? '')!==(string)$cfg['phone_id']) continue;
            foreach ($v['messages'] ?? [] as $m) {
                $result=pera_channel_intake(['external_id'=>'wa:'.hash('sha256',$m['id']),'source'=>'WhatsApp',
                    'name'=>$v['contacts'][0]['profile']['name'] ?? 'WhatsApp contact','phone'=>'+'.$m['from'],
                    'message'=>$m['text']['body'] ?? 'Incoming '.$m['type']]);
                if (is_wp_error($result)) return $result;
            }
            foreach ($v['statuses'] ?? [] as $status) {
                global $wpdb;
                $where=$wpdb->prepare('lookup_key=%s',hash('sha256',$status['id']));
                $row=pera_suite_find('delivery',$where)[0] ?? null;
                if ($row && in_array($status['status'],['sent','delivered','read','failed'],true)) {
                    $payload=$row['payload'];
                    $payload[$status['status']]=(int)$status['timestamp'];
                    pera_suite_update($row,isset($payload['read'])?'read':(isset($payload['delivered'])?'delivered':$status['status']),$payload);
                }
            }
        }
        return ['received'=>true];
    } catch (Throwable $e) { return pera_desk_error('Delivery processing failed.',503); }
}

add_action('rest_api_init',static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/meta-webhook',[
        'methods'=>'GET, POST','permission_callback'=>'pera_channel_verify','callback'=>'pera_channel_webhook',
    ]);
});

pera_suite_module('messages','Communications','pera_portal_current_user_can_access',static function ($data,$write) {
    global $wpdb;
    $cfg=pera_channel_config();
    $id=absint($data['client'] ?? 0);
    [$clients,$activity]=pera_desk_tables();
    $scope=pera_suite_scope();
    if (!$id && !$write) {
        $rows=pera_suite_rows("SELECT c.id,c.name,a.kind,a.note,a.created_at FROM $activity a JOIN $clients c ON c.id=a.client
            WHERE $scope AND a.kind IN ('Repeat enquiry','Email received','Email sent','WhatsApp sent','WhatsApp received','Incoming message') ORDER BY a.id DESC LIMIT 100");
        return ['rows'=>$rows];
    }
    $c=pera_desk_client($id);
    if (!$c) return pera_desk_error('Client unavailable.',404);
    if (!$write) return ['name'=>$c['name'],'email'=>!empty($cfg['email']) && !empty($c['email']),
        'wa'=>!empty($cfg['wa_token']) && !empty($c['phone']),'templates'=>array_values($cfg['templates'] ?? []),
        'deliveries'=>pera_suite_find('delivery','subject='.$id)];
    $channel=$data['channel'] ?? '';
    $details=pera_desk_details($id);
    pera_suite_require(($details['marketing_consent'] ?? '')==='Granted','Recorded marketing consent is required for outbound messages here.');
    $key=hash('sha256',$id.'|'.pera_suite_text($data,'request_id',100));
    $text=pera_suite_text($data,'message',3500);
    $subject=pera_suite_text($data,'subject',120,false);
    $wa=$channel==='WhatsApp';
    if ($wa) {
        pera_suite_require(!empty($cfg['phone_id']) && !empty($cfg['wa_token']) && $c['phone'] && in_array($text,$cfg['templates'] ?? [],true),'Choose a configured template.');
    } else pera_suite_require($channel==='Email' && !empty($cfg['email']) && $subject && is_email($c['email']),'Check email configuration.');
    // Reserve the request key before a network call. An uncertain result must never auto-retry.
    $send=pera_suite_add('dispatch',$id,'Pending',['channel'=>$channel],$key);
    $record=pera_suite_get('dispatch',$send);
    $provider=null;
    if ($wa) {
        $response=pera_channel_graph($cfg['phone_id'].'/messages',$cfg['wa_token'],['messaging_product'=>'whatsapp',
            'to'=>preg_replace('/\D/','',$c['phone']),'type'=>'template','template'=>['name'=>$text,'language'=>['code'=>$cfg['template_language'] ?? 'en_US']]]);
        if (empty($response['messages'][0]['id'])) throw new RuntimeException();
        $provider=hash('sha256',$response['messages'][0]['id']);
    } elseif (!wp_mail($c['email'],$subject,$text)) throw new RuntimeException();
    pera_suite_update($record,'Accepted',$record['payload']);
    pera_suite_add('delivery',$id,'accepted',['channel'=>$channel,'message'=>$text],$provider);
    pera_desk_event($id,$channel.' sent',trim($subject.' '.$text));
    pera_routing_stop($id,true);
    return ['ok'=>true];
});

pera_suite_module('imports','Lead imports','pera_routing_manage',static function ($data,$write) {
    $columns=['external_id','name','email','phone','source','campaign','language','nationality','residence',
        'layout','block','currency','budget_min','budget_max','payment','purpose','message','temperature','medium','creative','ad'];
    if (!$write) return ['columns'=>$columns];
    if (!empty($data['preview'])) {
        pera_suite_require(isset($_FILES['sheet']['tmp_name']) && is_uploaded_file($_FILES['sheet']['tmp_name']),'Choose a file.');
        $rows=pera_inventory_sheet($_FILES['sheet'],$columns,'external_id');
    } else $rows=$data['rows'] ?? [];
    pera_suite_require(is_array($rows) && count($rows)>0 && count($rows)<=100,'Import 1–100 leads per batch.');
    $seen=[];
    foreach ($rows as $row) {
        pera_suite_require(is_array($row) && !array_diff_key($row,array_flip($columns)),'Unknown field.');
        $key=pera_suite_text($row,'external_id',145);
        pera_suite_require(!isset($seen[$key]),'Use a different external ID for each enquiry.');
        $seen[$key]=true;
        $profile=pera_desk_profile(['stage'=>'New lead']+$row,null);
        if (is_wp_error($profile)) return $profile;
        $details=pera_desk_preferences($row);
        if (is_wp_error($details)) return $details;
    }
    if (!empty($data['preview'])) return ['rows'=>$rows];
    return pera_suite_tx(static function () use ($rows) {
        pera_desk_lead_lock();
        foreach ($rows as $row) {
            $row['external_id']='import:'.$row['external_id'];
            $result=pera_desk_receive($row,true);
            if (is_wp_error($result)) return $result;
        }
        return ['accepted'=>count($rows)];
    });
});
