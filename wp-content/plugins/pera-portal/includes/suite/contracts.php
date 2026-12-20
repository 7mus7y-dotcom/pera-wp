<?php
defined('ABSPATH') || exit;

function pera_contract_manager()
{
    return pera_routing_manage() && pera_portal_booking_manager();
}

function pera_contract_schedule($balance,$months,$date)
{
    $first=DateTimeImmutable::createFromFormat('!Y-m-d',$date,wp_timezone());
    pera_suite_require($first && $first->format('Y-m-d')===$date && $months>=1 && $months<=360 && (!$balance || $balance>=$months),'Check start date and instalment count.');
    $rows=[];
    for ($i=0;$balance && $i<$months;$i++) {
        $month=$first->modify('first day of this month')->modify("+$i months");
        $day=min((int)$first->format('d'),(int)$month->format('t'));
        $rows[]=['date'=>$month->format('Y-m-').sprintf('%02d',$day),'amount'=>intdiv($balance,$months)+($i<$balance%$months?1:0)];
    }
    return $rows;
}

function pera_contract_lock($unit)
{
    global $wpdb;
    $id=$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_unit' AND post_status='publish' FOR UPDATE",$unit));
    pera_suite_require($id,'Unit unavailable.');
    wp_cache_delete($unit,'post_meta');
}

function pera_contract_stage($client,$stage)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    $old=pera_desk_client($client,true);
    pera_suite_require($old,'Client unavailable.');
    if ($old['stage']===$stage) return;
    if ($wpdb->update($clients,['stage'=>$stage,'revision'=>(int)$old['revision']+1,'updated_at'=>time()],['id'=>$client])!==1) throw new RuntimeException();
    pera_routing_stop($client);
    pera_desk_event($client,'Stage',$old['stage'].' → '.$stage);
}

function pera_contract_convert($data)
{
    global $wpdb;
    $unit=absint($data['unit'] ?? 0);
    pera_contract_lock($unit);
    $table=pera_portal_booking_table();
    $hold=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE live_unit=%d AND id=%d AND event_type='approved' FOR UPDATE",$unit,absint($data['event'] ?? 0)),ARRAY_A);
    pera_suite_require($hold && preg_match('/^PORTAL:([1-9][0-9]*)$/D',$hold['client_ref'],$m),'An approved CRM reservation is required.');
    $client=(int)$m[1];
    $customer=pera_desk_client($client,true);
    pera_suite_require($customer && !get_post_meta($unit,'_pera_contract',true) &&
        (get_post_meta($unit,'status',true) ?: 'available')==='available','Refresh the client and inventory.');
    $ref=pera_suite_text($data,'reference',90);
    $list=(int)$hold['list_minor'];
    $total=pera_portal_hundredths($data['total'] ?? '');
    $paid=(int)$hold['deposit_minor'];
    $rate=pera_portal_hundredths($data['rate'] ?? '');
    pera_suite_require($total && $total>=$paid && $rate!==null && $rate<=10000,'Check sale price, commission and deposit.');
    $reason=pera_suite_text($data,'reason',200,$total<$list);
    $schedule=pera_contract_schedule($total-$paid,(int)($data['months'] ?? 0),pera_suite_text($data,'first',10));
    $actor=get_current_user_id();
    $ledger=$paid?[['amount'=>$paid,'reference'=>$hold['receipt_ref'],'actor'=>(int)$hold['actor_id'],'at'=>(int)$hold['created_at']]]:[];
    $payload=compact('client','ref','list','total','rate','paid','reason','schedule','ledger','actor')+[
        'buyer'=>$customer['name'],'unit'=>$hold['unit_code'],'building'=>(int)$hold['building_id'],
        'advisor'=>(int)$hold['advisor_id'],'currency'=>$hold['currency'],'reservation'=>(int)$hold['id'],
        'gross'=>(float)get_post_meta($unit,'gross_size',true),'deposit'=>$paid,'prior_stage'=>$customer['stage'],'commission'=>intdiv($total*$rate+5000,10000),'discount'=>max(0,$list-$total),
        'contract_date'=>wp_date('Y-m-d'),'campaign'=>$customer['campaign'],'source'=>$customer['source']];
    $id=pera_suite_add('contract',$unit,'Active',$payload,hash('sha256',strtolower($ref)));
    pera_portal_booking_insert(pera_portal_booking_next($hold,'sold',$actor,time()),$hold);
    pera_inventory_meta($unit,'status','sold');
    pera_inventory_meta($unit,'_pera_contract',$id);
    pera_inventory_log($unit,'Contract signed',['status'=>'available'],['status'=>'sold','contract'=>$id]);
    pera_contract_stage($client,'Sold');
    pera_desk_event($client,'Contract signed',$ref.' · '.$hold['unit_code']);
    return ['id'=>$id];
}

function pera_contract_change($data)
{
    global $wpdb;
    $action=$data['action'] ?? '';
    $row=pera_suite_get('contract',$data['id'] ?? 0,true);
    pera_suite_require((int)$row['revision']===(int)($data['revision'] ?? 0),'Contract changed. Refresh first.');
    $p=$row['payload'];
    $state=$row['state'];
    $actor=get_current_user_id();
    if ($action==='cancel') {
        pera_suite_require($state==='Active','Contract already cancelled.');
        $state='Cancelled';
        $p['cancellation']=['actor'=>$actor,'at'=>time(),'reason'=>pera_suite_text($data,'reason',250)];
        $unit=(int)$row['subject'];
        pera_contract_lock($unit);
        pera_suite_require((int)get_post_meta($unit,'_pera_contract',true)===(int)$row['id'],'Contract no longer matches the unit.');
        if (!delete_post_meta($unit,'_pera_contract')) throw new RuntimeException();
        pera_inventory_meta($unit,'status','available');
        $other=false;
        foreach (pera_suite_find('contract',"state='Active' AND id<>".(int)$row['id'],'') as $active) {
            if ((int)$active['payload']['client']===(int)$p['client']) {$other=true;break;}
        }
        $buyer=pera_desk_client($p['client'],true);
        if (!$other && $buyer && $buyer['stage']==='Sold') pera_contract_stage($p['client'],'Proposal');
        pera_inventory_log($unit,'Contract cancelled',['status'=>'sold','contract'=>$row['id']],['status'=>'available']);
    } else {
        $amount=pera_portal_hundredths($data['amount'] ?? '');
        $reference=pera_suite_text($data,'reference',100);
        pera_suite_require($amount && !in_array($reference,array_column($p['ledger'],'reference'),true),'Enter a positive amount and unique receipt.');
        pera_suite_require(($action==='payment' && $state==='Active') || ($action==='refund' && $state==='Cancelled'),'Invalid ledger action.');
        if ($action==='refund') $amount=-$amount;
        $p['paid']+=$amount;
        pera_suite_require($p['paid']>=0 && $p['paid']<=$p['total'],'Amount exceeds the outstanding balance.');
        $p['ledger'][]=compact('amount','reference','actor')+['at'=>time()];
    }
    pera_suite_update($row,$state,$p);
    pera_desk_event($p['client'],'Contract '.$action,$p['ref']);
    return ['ok'=>true];
}

pera_suite_module('contracts','Contracts','pera_contract_manager',static function ($data,$write) {
    global $wpdb;
    if ($write) {
        try {
            return pera_suite_tx(static function () use ($data) {
                return ($data['action'] ?? '')==='convert'?pera_contract_convert($data):pera_contract_change($data);
            });
        } finally {
            if (!empty($data['unit'])) wp_cache_delete(absint($data['unit']),'post_meta');
        }
    }
    $live=pera_portal_booking_live();
    if ($live===null) throw new RuntimeException();
    $approved=[];
    foreach ($live as $r) {
        if ($r['event_type']!=='approved' || !preg_match('/^PORTAL:(\d+)$/D',$r['client_ref'],$m)) continue;
        $customer=pera_desk_client((int)$m[1]);
        if (!$customer) continue;
        $approved[]=['event'=>$r['id'],'unit'=>$r['unit_id'],'name'=>$customer['name'],'code'=>$r['unit_code'],
            'building'=>get_the_title($r['building_id']),'currency'=>$r['currency'],'list'=>$r['list_minor'],'deposit'=>$r['deposit_minor']];
    }
    $page=max(1,min(100000,absint($data['page'] ?? 1)));
    $rows=pera_suite_find('contract','1=1','ORDER BY id DESC LIMIT 26 OFFSET '.(($page-1)*25));
    return ['approved'=>$approved,'contracts'=>array_slice($rows,0,25),'more'=>count($rows)>25];
});

// Protect signed inventory even when a legacy editor writes post metadata.
foreach (['update','delete','add'] as $op) {
    add_filter($op.'_post_metadata',static function ($check,$id,$key) {
        if (in_array($key,['floor','unit_code','status','currency','price'],true) && get_post_meta($id,'_pera_contract',true)) return false;
        return $check;
    },10,3);
}
add_filter('pre_delete_post',static function ($result,$post) {
    return $post->post_type==='pera_unit' && get_post_meta($post->ID,'_pera_contract',true)?false:$result;
},10,2);
add_filter('pre_trash_post',static function ($result,$post) {
    return $post->post_type==='pera_unit' && get_post_meta($post->ID,'_pera_contract',true)?false:$result;
},10,2);
