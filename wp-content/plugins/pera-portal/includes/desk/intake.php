<?php
defined('ABSPATH') || exit;

function pera_desk_lead_tables()
{
    global $wpdb;
    return [$wpdb->prefix.'pera_desk_profiles',$wpdb->prefix.'pera_desk_enquiries'];
}

// Additive upgrade. No rewriting of existing clients or contact details.
function pera_desk_lead_setup()
{
    global $wpdb;
    if (get_option('pera_desk_schema')!=='1' || get_option('pera_desk_leads_schema')==='1') return;
    [$profiles,$leads]=pera_desk_lead_tables();
    $suffix=' ENGINE=InnoDB '.$wpdb->get_charset_collate();
    if ($wpdb->query("CREATE TABLE IF NOT EXISTS $profiles (
        client bigint unsigned NOT NULL PRIMARY KEY, details text NOT NULL
    )".$suffix)===false) return;
    if ($wpdb->query("CREATE TABLE IF NOT EXISTS $leads (
        id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
        client bigint unsigned NOT NULL DEFAULT 0,
        actor bigint unsigned NOT NULL, received bigint unsigned NOT NULL,
        request_key char(64) DEFAULT NULL, fingerprint char(64) DEFAULT NULL, payload text NOT NULL,
        seen bigint unsigned NOT NULL DEFAULT 0, reviewed_by bigint unsigned NOT NULL DEFAULT 0,
        UNIQUE KEY delivery (request_key), KEY inbox (client,seen,id)
    )".$suffix)===false) return;
    // The sentinel serializes contact identity changes, including two concurrent first submissions.
    if ($wpdb->query("INSERT IGNORE INTO $profiles (client,details) VALUES (0,'{}')")===false) return;
    update_option('pera_desk_leads_schema','1',true);
}
add_action('init','pera_desk_lead_setup',10);

function pera_desk_lead_lock()
{
    global $wpdb;
    [$profiles]=pera_desk_lead_tables();
    if (!$wpdb->get_row("SELECT client FROM $profiles WHERE client=0 FOR UPDATE",ARRAY_A)) throw new RuntimeException();
}

function pera_desk_preferences($input,$previous=[])
{
    $options=[
        'currency'=>['TRY','USD','EUR','GBP'],'payment'=>['Cash','Instalments','Flexible'],
        'purpose'=>['Investment','Own use','Both'],'temperature'=>['Hot','Warm','Cold'],
        'marketing_consent'=>['Granted','Declined','Withdrawn'],
        'balcony'=>['Yes','No'],'terrace'=>['Yes','No'],'citizenship'=>['Yes','No'],
    ];
    $bounds=[['budget_min','budget_max'],['floor_min','floor_max']];
    $numbers=['budget_min','budget_max','floor_min','floor_max','net_min'];
    $fields=array_merge(array_keys($options),$numbers,['nationality','residence','language','layout','block',
        'view','orientation','purchase_timing','ad','creative','medium','gclid','fbclid','consent_reference']);
    $details=$previous;
    foreach ($fields as $key) {
        if (!array_key_exists($key,$input)) continue;
        $v=pera_desk_field($input,$key,180);
        if ($v===null) return pera_desk_error("Check $key.");
        if ($v==='') {unset($details[$key]); continue;}
        if (isset($options[$key]) && !in_array($v,$options[$key],true)) return pera_desk_error("Invalid $key.");
        if (in_array($key,$numbers,true)) {
            $pattern=str_starts_with($key,'floor_') ? '/^-?[0-9]{1,4}$/D' : '/^[0-9]{1,12}(?:\.[0-9]{1,2})?$/D';
            if (!preg_match($pattern,$v)) return pera_desk_error("Check $key.");
        }
        $details[$key]=$v;
    }
    foreach ($bounds as [$min,$max]) {
        if (isset($details[$min],$details[$max]) && $details[$min]>$details[$max]) return pera_desk_error('Maximum must be at least the minimum.');
    }
    if ((isset($details['budget_min']) || isset($details['budget_max'])) && empty($details['currency'])) return pera_desk_error('Select a budget currency.');
    if (($details['marketing_consent'] ?? '')==='Granted' && empty($details['consent_reference'])) return pera_desk_error('Record how and when consent was obtained.');
    return $details;
}

function pera_desk_details($id)
{
    global $wpdb;
    [$profiles]=pera_desk_lead_tables();
    $row=$wpdb->get_row($wpdb->prepare("SELECT details FROM $profiles WHERE client=%d",$id),ARRAY_A);
    if ($wpdb->last_error) throw new RuntimeException();
    return $row ? json_decode($row['details'],true,32,JSON_THROW_ON_ERROR) : [];
}

function pera_desk_save_details($id,$details)
{
    global $wpdb;
    [$profiles]=pera_desk_lead_tables();
    if (false===$wpdb->replace($profiles,['client'=>$id,'details'=>wp_json_encode($details)])) throw new RuntimeException();
}

function pera_desk_matches($data,$exclude=0,$lock=true)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    $where=[];
    if ($data['email']!=='') $where[]=$wpdb->prepare('LOWER(email)=LOWER(%s)',$data['email']);
    if ($data['phone']!=='') {
        $digits=preg_replace('/^(?:\+|00)/','',$data['phone']);
        $where[]=$wpdb->prepare('phone IN (%s,%s,%s)',$digits,'+'.$digits,'00'.$digits);
    }
    if (!$where) throw new RuntimeException();
    $sql=$wpdb->prepare("SELECT id,name,advisor,email,phone FROM $clients WHERE id<>%d AND (",$exclude).implode(' OR ',$where).') ORDER BY id'.($lock?' FOR UPDATE':'');
    $rows=$wpdb->get_results($sql,ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) throw new RuntimeException();
    return $rows;
}

function pera_desk_record_enquiry($id,$payload,$key,$fingerprint)
{
    global $wpdb;
    [, $leads]=pera_desk_lead_tables();
    if (1!==$wpdb->insert($leads,['client'=>$id,'actor'=>get_current_user_id(),'received'=>time(),
        'payload'=>wp_json_encode($payload),'request_key'=>$key,'fingerprint'=>$fingerprint])) throw new RuntimeException();
}

function pera_desk_repeat($id,$payload)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    if ($wpdb->query($wpdb->prepare("UPDATE $clients SET revision=revision+1,updated_at=%d WHERE id=%d",time(),$id))!==1) throw new RuntimeException();
    $note=implode(' · ',array_filter([$payload['source'],$payload['campaign'],$payload['message']]));
    pera_desk_event($id,'Repeat enquiry',$note ?: 'New contact from an existing customer');
    // A subsequent refusal must never leave an earlier opt-in active.
    $consent=$payload['details']['marketing_consent'] ?? '';
    if (in_array($consent,['Declined','Withdrawn'],true)) {
        $details=pera_desk_details($id);
        $details['marketing_consent']=$consent;
        $details['consent_reference']=$payload['details']['consent_reference'] ?? '';
        pera_desk_save_details($id,$details);
    }
}

function pera_desk_receive($input,$external,$trusted_owner=false,$service=false)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    [, $leads]=pera_desk_lead_tables();
    $s=pera_routing_settings();
    $key=$fingerprint=null;
    $integration=$external && ($service || !pera_portal_current_user_can_access() || !pera_desk_manager());
    $explicit_owner=$external && !$integration && isset($input['advisor']);
    $auto=$s['enabled'] && (($external && !$explicit_owner) ||
        (!$external && pera_desk_manager() && ($input['advisor'] ?? '')==='auto'));
    if ($external) {
        $delivery=pera_desk_field($input,'external_id',160);
        if (!$delivery) return pera_desk_error('Provide a stable external_id for this submission.');
        $key=hash('sha256',($service?'service':get_current_user_id()).'|'.$delivery);
        ksort($input);
        $fingerprint=hash('sha256',wp_json_encode($input));
        $existing=$wpdb->get_row($wpdb->prepare("SELECT fingerprint FROM $leads WHERE request_key=%s FOR UPDATE",$key),ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException();
        if ($existing) {
            if ($existing['fingerprint']!==$fingerprint) return pera_desk_error('This external_id was used for different data.',409);
            return ['accepted'=>true];
        }
        $input['stage']='New lead';
        if ($integration && !$auto) {
            $owner=defined('PERA_PORTAL_INTAKE_ADVISOR') ? (int) PERA_PORTAL_INTAKE_ADVISOR : 0;
            if (!$owner || !is_user_member_of_blog($owner) || !pera_portal_user_can_access($owner)) return pera_desk_error('Configure a valid intake advisor.',503);
            $input['advisor']=$owner;
        }
    }
    if ($auto) unset($input['advisor']);
    $data=pera_desk_profile($input,null,$integration || $trusted_owner);
    if (is_wp_error($data)) return $data;
    $details=pera_desk_preferences($input);
    if (is_wp_error($details)) return $details;
    $message=$input['message'] ?? '';
    if (!is_string($message) || strlen($message)>4000) return pera_desk_error('Enter a message up to 4000 bytes.');
    $payload=$data+['details'=>$details,'message'=>sanitize_textarea_field($message)];
    $matches=pera_desk_matches($data);
    $id=0;
    $now=time();
    $route=['assigned'=>$data['advisor'],'pool'=>'','reason'=>'Direct assignment','automatic'=>false];
    if (!$matches) {
        if ($auto) {
            $pick=pera_routing_pick($s,$payload);
            if (!$pick) return pera_desk_error('No eligible advisor. Check the routing roster.',503);
            $route=$pick+['automatic'=>$data['stage']==='New lead'];
            $payload['advisor']=$data['advisor']=$pick['assigned'];
        }
        if (1!==$wpdb->insert($clients,$data+['created_at'=>$now,'updated_at'=>$now,'shortlist'=>'[]'])) throw new RuntimeException();
        $id=(int)$wpdb->insert_id;
        pera_desk_save_details($id,$details);
        if ($payload['message']!=='') pera_desk_event($id,'Incoming message',$payload['message']);
        pera_desk_event($id,'Created',$data['stage'].' · '.pera_desk_label($data['advisor']));
    } elseif (count($matches)===1 && ((($external || $auto) && !$explicit_owner) || (int)$matches[0]['advisor']===$data['advisor'])) {
        $id=(int)$matches[0]['id'];
        $route['assigned']=(int)$matches[0]['advisor'];
        $route['reason']='Existing client';
        pera_routing_stop($id);
        pera_desk_repeat($id,$payload);
    }
    pera_desk_record_enquiry($id,$payload,$key,$fingerprint);
    if ($id) pera_routing_track((int)$wpdb->insert_id,$id,$now,$route,$s);
    if ($external) return ['accepted'=>true];
    return ['id'=>$id,'outcome'=>!$id?'review':($matches?'repeat':'created')];
}

function pera_desk_review($input)
{
    global $wpdb;
    [, $leads]=pera_desk_lead_tables();
    $entry=absint($input['enquiry'] ?? 0);
    $id=absint($input['id'] ?? 0);
    $actor=get_current_user_id();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $leads WHERE id=%d FOR UPDATE",$entry),ARRAY_A);
    if (!$row) return pera_desk_error('Enquiry unavailable.',404);
    if ($input['operation']==='seen') {
        if (!$id || (int)$row['client']!==$id || !pera_desk_client($id,true)) return pera_desk_error('Enquiry unavailable.',404);
        if (false===$wpdb->update($leads,['seen'=>time()],['id'=>$entry])) throw new RuntimeException();
        return $id;
    }
    if (!pera_desk_manager() || (int)$row['client']) return pera_desk_error('Review unavailable.',403);
    $payload=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
    if (!$id || !in_array($id,array_map('intval',array_column(pera_desk_matches($payload),'id')),true)) {
        return pera_desk_error('Contact matches changed. Reload before resolving.',409);
    }
    if (1!==$wpdb->update($leads,['client'=>$id,'reviewed_by'=>$actor],['id'=>$entry,'client'=>0])) throw new RuntimeException();
    pera_routing_stop($id);
    pera_desk_repeat($id,$payload);
    $client=pera_desk_client($id,true);
    pera_routing_track($entry,$id,time(),['assigned'=>(int)$client['advisor'],'pool'=>'','reason'=>'Manager review','automatic'=>false],pera_routing_settings());
    return $id;
}

function pera_desk_inbox($advisor)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    [, $leads]=pera_desk_lead_tables();
    $scope=$advisor ? $wpdb->prepare(' AND c.advisor=%d',$advisor) : '';
    $items=$wpdb->get_results("SELECT e.id,e.client,e.received,c.name,c.advisor FROM $leads e
        INNER JOIN $clients c ON c.id=e.client WHERE e.seen=0$scope ORDER BY e.id DESC LIMIT 30",ARRAY_A);
    $review=[];
    if (pera_desk_manager()) {
        $review=$wpdb->get_results("SELECT id,received,payload FROM $leads WHERE client=0 ORDER BY id LIMIT 20",ARRAY_A);
        foreach ($review as &$row) {
            $row['payload']=json_decode($row['payload'],true);
            $row['matches']=pera_desk_matches($row['payload'],0,false);
            foreach ($row['matches'] as &$match) $match['owner']=pera_desk_label($match['advisor']);
        }
    }
    return ['inbox'=>$items,'review'=>$review];
}

function pera_desk_intake_allowed()
{
    return get_current_user_id()>0 && (current_user_can('pera_portal_submit_leads') ||
        (pera_portal_current_user_can_access() && pera_desk_manager()));
}

add_action('rest_api_init',static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/lead-intake',[
        'methods'=>WP_REST_Server::CREATABLE,'permission_callback'=>'pera_desk_intake_allowed',
        'callback'=>static function ($request) {return pera_desk_transaction($request,true);},
    ]);
});
