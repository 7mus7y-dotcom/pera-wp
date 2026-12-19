<?php
defined('ABSPATH') || exit;

pera_suite_module('reception','Reception',static function () {
    return pera_routing_manage() || current_user_can('pera_receive_visitors');
},'pera_suite_reception');
pera_suite_module('partners','Agencies',static function () {
    return pera_routing_manage() || current_user_can('pera_register_referrals');
},'pera_suite_partners');

function pera_suite_contact($data)
{
    $name=pera_suite_text($data,'name');
    $phone=preg_replace('/[\s().-]/','',pera_suite_text($data,'phone',40));
    $phone=preg_replace('/^(?:00|\+)/','',$phone);
    pera_suite_require(preg_match('/^[1-9][0-9]{5,17}$/D',$phone),'Enter the phone number with country code.');
    return ['name'=>$name,'phone'=>'+'.$phone,'email'=>''];
}

function pera_suite_reception($data,$write)
{
    global $wpdb;
    if (!$write) {
        $start=(new DateTimeImmutable('today',wp_timezone()))->getTimestamp();
        $end=(new DateTimeImmutable('tomorrow',wp_timezone()))->getTimestamp();
        [$clients,$activity]=pera_desk_tables();
        $today=pera_suite_rows("SELECT a.due_at,c.name,c.advisor FROM $activity a JOIN $clients c ON c.id=a.client
            WHERE kind='Appointment' AND done_at=0 AND due_at>=$start AND due_at<$end ORDER BY a.due_at");
        foreach ($today as &$r) $r['owner']=pera_desk_label($r['advisor']);
        $visits=pera_suite_find('visit',"(state<>'Completed' OR created>=$start)");
        foreach ($visits as &$v) $v['advisor']=pera_desk_label($v['payload']['advisor']);
        return ['today'=>$today,'visits'=>$visits,'advisors'=>pera_suite_advisors()];
    }
    return pera_suite_tx(static function () use ($data,$wpdb) {
        pera_desk_lead_lock();
        if (($data['action'] ?? '')==='advance') {
            $visit=pera_suite_get('visit',$data['id'] ?? 0,true);
            $next=['Waiting'=>'Meeting','Meeting'=>'Completed'][$visit['state']] ?? null;
            pera_suite_require($next && (int)$visit['revision']===(int)($data['revision'] ?? 0),'Refresh the visitor list.');
            $payload=$visit['payload'];
            $payload[$next]=time();
            pera_suite_update($visit,$next,$payload);
            pera_desk_event($visit['subject'],'Visit',$next);
            return ['ok'=>true];
        }
        $contact=pera_suite_contact($data);
        $matches=pera_desk_matches($contact);
        pera_suite_require(count($matches)<2,'Ask a manager to resolve duplicate contacts.');
        $advisor=(int)($matches[0]['advisor'] ?? ($data['advisor'] ?? 0));
        pera_suite_require(pera_routing_eligible($advisor),'Choose an eligible advisor.');
        $claim=pera_suite_find('referral',$wpdb->prepare('lookup_key=%s',hash('sha256',$contact['phone'])),'FOR UPDATE')[0] ?? null;
        $agency='';
        if ($claim && $claim['state']==='Protected' && $claim['payload']['expires']>time()) $agency=$claim['payload']['agency'];
        $result=pera_desk_receive($contact+['advisor'=>$advisor,'stage'=>'New lead','source'=>'Walk-in','message'=>'Reception check-in'],false,true);
        if (is_wp_error($result)) return $result;
        $client=$result['id'];
        pera_suite_require($client && !pera_suite_find('visit',"subject=".(int)$client." AND state<>'Completed'",'FOR UPDATE'),'Check for an active visit.');
        $payload=['name'=>$contact['name'],'advisor'=>$advisor,'agency'=>$agency,'guests'=>pera_suite_text($data,'guests',250,false)];
        pera_desk_event($client,'Visit','Waiting at reception'.($agency?' · '.$agency:''));
        return ['id'=>pera_suite_add('visit',$client,'Waiting',$payload)];
    });
}

function pera_suite_partners($data,$write)
{
    global $wpdb;
    $manager=pera_routing_manage();
    $actor=get_current_user_id();
    $scope=$manager?'1=1':'owner='.(int)$actor;
    if (!$write) {
        $agents=[];
        if ($manager) foreach (get_users(['role'=>'pera_portal_agent']) as $u) $agents[]=[$u->ID,$u->display_name];
        $refs=pera_suite_find('referral',$scope);
        if (!$manager) foreach ($refs as &$private) unset($private['payload']['existing'],$private['payload']['client'],$private['payload']['reviewer']);
        foreach ($refs as &$ref) if ($ref['state']==='Protected' && $ref['payload']['expires']<=time()) $ref['state']='Expired';
        return ['manager'=>$manager,'agents'=>$agents,'advisors'=>$manager?pera_suite_advisors():[],'agreements'=>pera_suite_find('agreement',$scope),'referrals'=>$refs];
    }
    return pera_suite_tx(static function () use ($data,$manager,$actor,$wpdb) {
        pera_desk_lead_lock();
        $action=$data['action'] ?? '';
        if ($manager && $action==='agreement') {
            $agent=absint($data['agent'] ?? 0);
            pera_suite_require(is_user_member_of_blog($agent) && user_can($agent,'pera_register_referrals'),'Choose an agent.');
            $days=absint($data['days'] ?? 0);
            $end=absint($data['end'] ?? 0);
            $bp=pera_portal_hundredths($data['commission'] ?? '');
            pera_suite_require($end>time() && $days>=1 && $days<=365 && $bp!==null && $bp<=10000,'Check agreement dates, rate and protection period.');
            $payload=['agency'=>pera_suite_text($data,'agency'),'agent'=>pera_desk_label($agent),'days'=>$days,'end'=>$end,'commission'=>$bp];
            return ['id'=>pera_suite_add('agreement',$agent,'Active',$payload,null,$agent)];
        }
        if ($manager && in_array($action,['approve','reject'],true)) {
            $row=pera_suite_get('referral',$data['id'] ?? 0,true);
            $p=$row['payload'];
            pera_suite_require($row['state']==='Review' && (int)$row['revision']===(int)($data['revision'] ?? 0),'Referral changed.');
            $p['reviewer']=$actor;
            if ($action==='approve') {
                $matches=pera_desk_matches($p);
                pera_suite_require(count($matches)<=1 && $p['end']>time(),'Check the agreement and duplicate clients.');
                $advisor=(int)($matches[0]['advisor'] ?? ($data['advisor'] ?? 0));
                pera_suite_require(pera_routing_eligible($advisor),'Choose an advisor.');
                $result=pera_desk_receive(['name'=>$p['name'],'phone'=>$p['phone'],'advisor'=>$advisor,'stage'=>'New lead',
                    'source'=>'Agency','campaign'=>substr($p['agency'],0,100),'message'=>'Agent referral #'.$row['id']],false,true);
                if (is_wp_error($result)) return $result;
                $p['client']=$result['id'];
                $p['expires']=min($p['end'],time()+86400*$p['days']);
                pera_desk_event($p['client'],'Agency protection',$p['agency'].' · #'.$row['id']);
            }
            pera_suite_update($row,$action==='approve'?'Protected':'Rejected',$p);
            return ['ok'=>true];
        }
        pera_suite_require(!$manager && $action==='register','Invalid action.');
        $agreement=pera_suite_find('agreement','owner='.(int)$actor,'ORDER BY id DESC LIMIT 1 FOR UPDATE')[0] ?? null;
        pera_suite_require($agreement && $agreement['payload']['end']>time(),'An active agency agreement is required.');
        $contact=pera_suite_contact($data);
        $key=hash('sha256',$contact['phone']);
        $prior=pera_suite_find('referral',$wpdb->prepare('lookup_key=%s',$key),'FOR UPDATE')[0] ?? null;
        if ($prior) {
            pera_suite_require($prior['state']==='Rejected' || ($prior['payload']['expires'] ?? $prior['payload']['end'])<=time(),'Registration unavailable. Contact the manager.');
            if (1!==$wpdb->update(pera_suite_table(),['lookup_key'=>null],['id'=>$prior['id']])) throw new RuntimeException();
        }
        $p=$contact+$agreement['payload'];
        $p['existing']=(bool)pera_desk_matches($contact);
        return ['id'=>pera_suite_add('referral',$agreement['id'],'Review',$p,$key)];
    });
}
