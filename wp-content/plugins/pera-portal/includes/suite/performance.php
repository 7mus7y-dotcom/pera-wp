<?php
defined('ABSPATH') || exit;

function pera_performance_range($from,$to)
{
    $start=DateTimeImmutable::createFromFormat('!Y-m-d',$from,wp_timezone());
    $end=DateTimeImmutable::createFromFormat('!Y-m-d',$to,wp_timezone());
    pera_suite_require($start && $end && $start->format('Y-m-d')===$from && $end->format('Y-m-d')===$to &&
        $end>=$start && $end<=$start->modify('+5 years'),'Choose a valid date range up to five years.');
    return [$start->getTimestamp(),$end->modify('+1 day')->getTimestamp(),$start->diff($end)->days+1];
}

function pera_performance_report($from,$to,$manager)
{
    global $wpdb;
    [$start,$end,$days]=pera_performance_range($from,$to);
    [$clients,$activity]=pera_desk_tables();
    $table=pera_suite_table();
    $summary=['leads'=>0,'appointments'=>0,'visits'=>0,'contracts'=>0,'cancellations'=>0,'available'=>0,'reserved'=>0,'sold'=>0,'unpriced'=>0];
    $money=$agents=$campaigns=$stock=$buyers=[];
    $amounts=['signed'=>0,'receipts'=>0,'balance'=>0,'commission'=>0,'remaining'=>0,'area'=>0,'area_value'=>0,'spend'=>0];
    $people=['leads'=>0,'appointments'=>0,'visits'=>0,'contracts'=>0];
    $cohort=pera_suite_rows("SELECT id,advisor,campaign,source FROM $clients WHERE created_at>=$start AND created_at<$end");
    foreach ($cohort as $c) {
        $summary['leads']++;
        $key=$c['campaign'] ?: '(unattributed)';
        $campaigns[$key] ??= ['leads'=>0,'buyers'=>0,'currencies'=>[]];
        $campaigns[$key]['leads']++;
        $buyers[$c['id']]=$key;
        $agents[$c['advisor']] ??= $people;
        $agents[$c['advisor']]['leads']++;
    }
    foreach (pera_suite_rows("SELECT c.advisor,a.kind,COUNT(*) AS n FROM $activity a JOIN $clients c ON a.client=c.id WHERE
        a.created_at>=$start AND a.created_at<$end AND (a.kind='Appointment' OR (a.kind='Visit' AND a.note='Meeting')) GROUP BY c.advisor,a.kind") as $r) {
        $k=$r['kind']==='Appointment'?'appointments':'visits';
        $summary[$k]+=(int)$r['n'];
        $agents[$r['advisor']] ??= $people;
        $agents[$r['advisor']][$k]+=(int)$r['n'];
    }
    $campaignAmounts=['signed'=>0,'contracts'=>0,'spend'=>0];
    foreach (pera_suite_find('contract','1=1','') as $sale) {
        $p=$sale['payload'];
        $cur=$p['currency'];
        $money[$cur] ??= $amounts;
        foreach ($p['ledger'] as $r) if ($r['at']>=$start && $r['at']<$end) $money[$cur]['receipts']+=$r['amount'];
        if ($sale['state']==='Cancelled') {
            if ($p['cancellation']['at']>=$start && $p['cancellation']['at']<$end) $summary['cancellations']++;
            continue;
        }
        $money[$cur]['balance']+=$p['total']-$p['paid'];
        if ($sale['created']<$start || $sale['created']>=$end) continue;
        $summary['contracts']++;
        $money[$cur]['signed']+=$p['total'];
        $money[$cur]['commission']+=$p['commission'];
        $gross=(float)($p['gross'] ?? 0);
        if ($gross>0) {
            $money[$cur]['area']+=$gross;
            $money[$cur]['area_value']+=$p['total'];
        }
        $agents[$p['advisor']] ??= $people;
        $agents[$p['advisor']]['contracts']++;
        $key=$p['campaign'] ?: '(unattributed)';
        $campaigns[$key] ??= ['leads'=>0,'buyers'=>0,'currencies'=>[]];
        $campaigns[$key]['currencies'][$cur] ??= $campaignAmounts;
        $campaigns[$key]['currencies'][$cur]['signed']+=$p['total'];
        $campaigns[$key]['currencies'][$cur]['contracts']++;
        if (isset($buyers[$p['client']])) {
            $campaigns[$buyers[$p['client']]]['buyers']++;
            unset($buyers[$p['client']]);
        }
    }
    foreach (pera_suite_find('spend',"state='Recorded' AND subject>=$start AND subject<$end",'') as $r) {
        $p=$r['payload'];
        $cur=$p['currency'];$key=$p['campaign'];
        $money[$cur] ??= $amounts;
        $money[$cur]['spend']+=$p['amount'];
        $campaigns[$key] ??= ['leads'=>0,'buyers'=>0,'currencies'=>[]];
        $campaigns[$key]['currencies'][$cur] ??= $campaignAmounts;
        $campaigns[$key]['currencies'][$cur]['spend']+=$p['amount'];
    }
    if (pera_portal_booking_live()===null) throw new RuntimeException();
    foreach (get_posts(['post_type'=>'pera_unit','post_status'=>'publish','numberposts'=>-1]) as $post) {
        $floor=(int)get_post_meta($post->ID,'floor',true);
        $building=(int)get_post_meta($floor,'building',true);
        if (!$floor || !$building || get_post_status($floor)!=='publish' || get_post_status($building)!=='publish') continue;
        $u=pera_portal_unit_summary($post->ID);
        $stock[$building] ??= ['name'=>get_the_title($building),'available'=>0,'sold'=>0,'reserved'=>0];
        $stock[$building][$u['status']]++;
        $summary[$u['status']]++;
        if ($u['status']!=='available') continue;
        if (!$u['price']) {$summary['unpriced']++;continue;}
        $cur=$u['currency'];
        $money[$cur] ??= $amounts;
        $money[$cur]['remaining']+=(int)round($u['price']*100);
    }
    $summary['sales_per_30_days']=round(30*$summary['contracts']/$days,2);
    $summary['conversion_percent']=$summary['leads']?round(100*($summary['leads']-count($buyers))/$summary['leads'],2):null;
    $report=compact('from','to','summary','money','stock');
    if ($manager) {
        foreach ($agents as $id=>&$a) $a['name']=pera_desk_label($id);
        $report+=['agents'=>$agents,'campaigns'=>$campaigns];
    } else foreach ($report['money'] as &$m) unset($m['commission']);
    return $report;
}

pera_suite_module('performance','Performance',static function () {
    return pera_routing_manage() || current_user_can('pera_read_performance');
},static function ($data,$write) {
    $manager=pera_routing_manage();
    if ($write) {
        if (!$manager) return pera_desk_error('Manager required.',403);
        $currency=pera_suite_text($data,'currency',3);
        $campaign=pera_suite_text($data,'campaign',120);
        $amount=pera_portal_hundredths($data['amount'] ?? '');
        $ref=pera_suite_text($data,'reference',100);
        $date=pera_suite_text($data,'date',10);
        [$stamp]=pera_performance_range($date,$date);
        pera_suite_require($amount && in_array($currency,['USD','GBP','TRY','EUR'],true),'Check campaign cost.');
        return ['id'=>pera_suite_add('spend',$stamp,'Recorded',compact('currency','campaign','amount','ref','date'),hash('sha256',$ref))];
    }
    if (!empty($data['snapshot'])) {
        $snapshot=pera_suite_get('weekly',$data['snapshot']);
        return ['report'=>$snapshot['payload'],'snapshot'=>true];
    }
    $report=pera_performance_report($data['from'] ?? wp_date('Y-m-01'),$data['to'] ?? wp_date('Y-m-d'),$manager);
    $archive=[];
    foreach (pera_suite_find('weekly','1=1','ORDER BY id DESC LIMIT 16') as $row) $archive[]=[$row['id'],$row['payload']['from'].' – '.$row['payload']['to']];
    return compact('manager','report','archive');
});

add_action('init',static function () {
    if (!wp_next_scheduled('pera_weekly_report')) wp_schedule_event(time()+3600,'daily','pera_weekly_report');
},20);
add_action('pera_weekly_report',static function () {
    $monday=new DateTimeImmutable('monday this week',wp_timezone());
    $key=hash('sha256',$monday->format('Y-m-d'));
    global $wpdb;
    if (pera_suite_find('weekly',$wpdb->prepare('lookup_key=%s',$key))) return;
    try {
        $report=pera_performance_report($monday->modify('-7 days')->format('Y-m-d'),$monday->modify('-1 day')->format('Y-m-d'),false);
        pera_suite_add('weekly',0,'Archived',$report,$key);
    } catch (Throwable $e) {error_log('Portal weekly snapshot unavailable.');}
});
