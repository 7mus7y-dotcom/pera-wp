<?php
defined('ABSPATH') || exit;

function pera_routing_table()
{
    global $wpdb;
    return $wpdb->prefix.'pera_desk_responses';
}

add_filter('cron_schedules',static function ($schedules) {
    $schedules['pera_response_minute']=['interval'=>60,'display'=>'Portal response checks'];
    return $schedules;
});
add_action('init',static function () {
    global $wpdb;
    if (get_option('pera_desk_leads_schema')!=='1') return;
    if (get_option('pera_response_schema')!=='1') {
        $table=pera_routing_table();
        if (false===$wpdb->query("CREATE TABLE IF NOT EXISTS $table (
            enquiry bigint unsigned NOT NULL PRIMARY KEY, client bigint unsigned NOT NULL,
            assigned bigint unsigned NOT NULL, pool char(64) NOT NULL DEFAULT '',
            reason varchar(60) NOT NULL, reminder bigint unsigned NOT NULL,
            deadline bigint unsigned NOT NULL, escalation bigint unsigned NOT NULL,
            transfer bigint unsigned NOT NULL DEFAULT 0, retry_at bigint unsigned NOT NULL DEFAULT 0,
            escalated_at bigint unsigned NOT NULL DEFAULT 0,
            moved bigint unsigned NOT NULL DEFAULT 0, replied bigint unsigned NOT NULL DEFAULT 0,
            responder bigint unsigned NOT NULL DEFAULT 0,
            KEY outstanding (replied,deadline), KEY alerts (replied,escalated_at,escalation), KEY due (replied,retry_at),
            KEY customer (client,replied), KEY rotation (pool,enquiry)
        ) ENGINE=InnoDB ".$wpdb->get_charset_collate())) return;
        update_option('pera_response_schema','1',true);
    }
    if (!wp_next_scheduled('pera_response_tick')) wp_schedule_event(time()+60,'pera_response_minute','pera_response_tick');
},11);

function pera_routing_settings()
{
    return (array)get_option('pera_response_settings',[])+[
        'enabled'=>false,'reassign'=>false,'fallback'=>0,'team'=>[],
        'reminder'=>5,'deadline'=>15,'escalation'=>30,'transfer'=>60,
        'hours'=>false,'start'=>'09:00','end'=>'18:00','days'=>[1,2,3,4,5,6,7],
    ];
}

function pera_routing_eligible($id)
{
    if ($id<=0 || !is_user_member_of_blog($id) || !pera_portal_user_can_access($id)) return false;
    $candidate = get_userdata($id);
    return !in_array('pera_core_staff', (array)($candidate->roles ?? []), true) || user_can($candidate,'pera_staff_sales_desk');
}

function pera_routing_validate($input)
{
    if (!is_array($input)) return pera_desk_error('Expected routing settings.');
    $s=[];
    foreach (['enabled','reassign','hours'] as $flag) $s[$flag]=($input[$flag] ?? false)===true;
    $last=0;
    foreach (['reminder','deadline','escalation','transfer'] as $key) {
        $v=filter_var($input[$key] ?? null,FILTER_VALIDATE_INT);
        if ($v<=$last || $v>1440) return pera_desk_error('Set strictly increasing response targets from 1 to 1440 minutes.');
        $s[$key]=$last=$v;
    }
    foreach (['start','end'] as $key) {
        if (!is_string($input[$key] ?? null) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$input[$key])) return pera_desk_error('Enter valid office hours.');
        $s[$key]=$input[$key];
    }
    $days=$input['days'] ?? null;
    if (!is_array($days) || !$days || $s['start']>=$s['end']) return pera_desk_error('Choose opening days and a same-day closing time.');
    foreach ($days as $day) if (!is_int($day) || $day<1 || $day>7) return pera_desk_error('Invalid working day.');
    $s['days']=array_values(array_unique($days));
    $s['fallback']=absint($input['fallback'] ?? 0);
    if ($s['enabled'] && !pera_routing_eligible($s['fallback'])) return pera_desk_error('Choose an active overflow advisor.');
    if ($s['reassign'] && !$s['enabled']) return pera_desk_error('Enable routing before automatic reassignment.');
    $s['team']=[];
    if (!is_array($input['team'] ?? null)) return pera_desk_error('Check the advisor roster.');
    foreach ($input['team'] as $member) {
        $id=absint($member['id'] ?? 0);
        if (!pera_routing_eligible($id) || isset($s['team'][$id])) return pera_desk_error('Refresh the advisor roster.');
        $row=['id'=>$id,'available'=>($member['available'] ?? false)===true];
        foreach (['languages','campaigns'] as $key) {
            $row[$key]=pera_desk_field($member,$key,600);
            if ($row[$key]===null) return pera_desk_error('Check language and campaign lists.');
        }
        $s['team'][$id]=$row;
    }
    if ($s['enabled'] && !$s['team']) return pera_desk_error('Select at least one advisor.');
    if ($s['enabled'] && isset($s['team'][$s['fallback']]) && !$s['team'][$s['fallback']]['available']) {
        return pera_desk_error('Choose an overflow advisor who is on duty.');
    }
    return $s;
}

// Accumulate real seconds within local opening intervals, including weekends and time-zone changes.
function pera_routing_times($start,$s)
{
    $times=[];
    foreach (['reminder','deadline','escalation','transfer'] as $key) $times[$key]=$start+$s[$key]*60;
    if (!$s['hours']) return $times;
    $day=(new DateTimeImmutable('@'.$start))->setTimezone(wp_timezone())->setTime(0,0);
    $elapsed=0;
    while ($elapsed<$s['transfer']*60) {
        if (in_array((int)$day->format('N'),$s['days'],true)) {
            $open=max($start,$day->modify($s['start'])->getTimestamp());
            $seconds=max(0,$day->modify($s['end'])->getTimestamp()-$open);
            foreach ($times as $key=>$unused) {
                $left=$s[$key]*60-$elapsed;
                if ($left>0 && $left<=$seconds) $times[$key]=$open+$left;
            }
            $elapsed+=$seconds;
        }
        $day=$day->modify('+1 day');
    }
    return $times;
}

function pera_routing_fold($text)
{
    $text=trim($text);
    return function_exists('mb_strtolower') ? mb_strtolower($text,'UTF-8') : strtolower($text);
}

// Caller holds the intake sentinel. Only committed new enquiries advance the pool.
function pera_routing_pick($s,$payload,$exclude=0)
{
    global $wpdb;
    $groups=[];
    $language=pera_routing_fold($payload['details']['language'] ?? '');
    $campaign=pera_routing_fold($payload['campaign']);
    foreach ($s['team'] as $member) {
        $id=$member['id'];
        if ($id===$exclude || !$member['available'] || !pera_routing_eligible($id)) continue;
        $score=0;
        foreach (['languages'=>[$language,2],'campaigns'=>[$campaign,1]] as $key=>[$term,$points]) {
            $terms=array_filter(array_map('pera_routing_fold',explode(',',$member[$key])),'strlen');
            if (!$terms) continue;
            if (!in_array($term,$terms,true)) continue 2;
            $score+=$points;
        }
        $groups[$score][]=$id;
    }
    if (!$groups) {
        $id=$s['fallback'];
        if ($id===$exclude || !pera_routing_eligible($id) || (isset($s['team'][$id]) && !$s['team'][$id]['available'])) return null;
        return ['assigned'=>$id,'pool'=>'','reason'=>'Overflow'];
    }
    $score=max(array_keys($groups));
    $ids=$groups[$score];
    sort($ids,SORT_NUMERIC);
    $pool=hash('sha256',wp_json_encode([$score,$score&2?$language:'',$score&1?$campaign:'']));
    $table=pera_routing_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT assigned FROM $table WHERE pool=%s ORDER BY enquiry DESC LIMIT 1 FOR UPDATE",$pool),ARRAY_A);
    if ($wpdb->last_error) throw new RuntimeException();
    $next=$ids[0];
    foreach ($ids as $id) if ($id>(int)($row['assigned'] ?? 0)) { $next=$id; break; }
    return ['assigned'=>$next,'pool'=>$pool,'reason'=>['Round robin','Campaign','Language','Language + campaign'][$score]];
}

function pera_routing_track($entry,$id,$now,$route,$s)
{
    global $wpdb;
    $times=pera_routing_times($now,$s);
    $retry=$s['reassign'] && $route['automatic'] ? $times['transfer'] : 0;
    unset($route['automatic']);
    if ($wpdb->insert(pera_routing_table(),['enquiry'=>$entry,'client'=>$id,'retry_at'=>$retry]+$times+$route)!==1) throw new RuntimeException();
}

function pera_routing_stop($id,$contact=false)
{
    global $wpdb;
    $fields=['retry_at'=>0];
    if ($contact) $fields+=['replied'=>time(),'responder'=>get_current_user_id()];
    if ($wpdb->update(pera_routing_table(),$fields,['client'=>$id,'replied'=>0])===false) throw new RuntimeException();
}

function pera_routing_results($advisor,$query='',$state='',$page=1)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    $table=pera_routing_table();
    $scope=$advisor ? $wpdb->prepare(' AND c.advisor=%d',$advisor) : '';
    $now=time();
    $label="CASE WHEN r.escalation<=$now THEN 'Escalated' WHEN r.deadline<=$now THEN 'Overdue'
        WHEN r.reminder<=$now THEN 'Reminder' ELSE 'New' END";
    $from="FROM $table r INNER JOIN $clients c ON r.client=c.id LEFT JOIN {$wpdb->users} u ON u.ID=c.advisor
        WHERE r.replied=0$scope";
    if ($query!=='') {
        $like='%'.$wpdb->esc_like($query).'%';
        $from.=$wpdb->prepare(' AND (c.name LIKE %s OR u.display_name LIKE %s)',$like,$like);
    }
    $totals=$wpdb->get_results("SELECT $label AS response_state,COUNT(*) AS amount $from GROUP BY response_state",ARRAY_A);
    if ($wpdb->last_error || !is_array($totals)) return null;
    $counts=array_map('intval',array_column($totals,'amount','response_state'));
    if ($state!=='') $from.=$wpdb->prepare(" AND ($label)=%s",$state);
    $offset=($page-1)*50;
    $rows=$wpdb->get_results("SELECT r.enquiry,r.client,r.reminder,r.deadline,r.escalation,r.moved,r.reason,c.name,c.advisor,
        u.display_name AS owner,$label AS state $from ORDER BY r.deadline,r.enquiry LIMIT 50 OFFSET $offset",ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return null;
    foreach ($rows as &$row) if (!$row['owner']) $row['owner']='Former advisor';
    return ['rows'=>$rows,'counts'=>$counts,'total'=>$state!==''?($counts[$state] ?? 0):array_sum($counts)];
}

function pera_routing_transfer($entry,$now,$s)
{
    global $wpdb;
    [$clients]=pera_desk_tables();
    [, $leads]=pera_desk_lead_tables();
    $table=pera_routing_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT r.*,c.stage,c.advisor,e.payload FROM $table r
        JOIN $clients c ON c.id=r.client JOIN $leads e ON e.id=r.enquiry
        WHERE r.enquiry=%d AND r.replied=0 AND r.moved=0 AND r.retry_at>0 AND r.retry_at<=%d FOR UPDATE",$entry,$now),ARRAY_A);
    if (!$row) return;
    $id=(int)$row['client'];
    $owner=(int)$row['advisor'];
    if ($owner!==(int)$row['assigned'] || $row['stage']!=='New lead') {
        pera_routing_stop($id);
        return;
    }
    $next=pera_routing_pick($s,json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR),$owner);
    if (!$next) {
        if (false===$wpdb->update($table,['retry_at'=>$now+300],['enquiry'=>$entry])) throw new RuntimeException();
        return;
    }
    $advisor=$next['assigned'];
    if (1!==$wpdb->query($wpdb->prepare("UPDATE $clients SET advisor=%d,revision=revision+1,updated_at=%d WHERE id=%d AND advisor=%d",
        $advisor,$now,$id,$owner))) throw new RuntimeException();
    if (1!==$wpdb->update($table,['retry_at'=>0,'moved'=>$now],['enquiry'=>$entry])) throw new RuntimeException();
    if (false===$wpdb->update($leads,['seen'=>0],['id'=>$entry])) throw new RuntimeException();
    pera_desk_event($id,'Automatic reassignment',pera_desk_label($owner).' → '.pera_desk_label($advisor).' · response overdue');
}

function pera_routing_tick()
{
    global $wpdb;
    $s=pera_routing_settings();
    $canTransfer=$s['enabled'] && $s['reassign'];
    $now=time();
    if ($s['hours']) {
        $local=(new DateTimeImmutable('@'.$now))->setTimezone(wp_timezone());
        if (!in_array((int)$local->format('N'),$s['days'],true) || $local->format('H:i')<$s['start'] || $local->format('H:i')>=$s['end']) $canTransfer=false;
    }
    $table=pera_routing_table();
    $transfer=$canTransfer ? " OR (retry_at>0 AND retry_at<=$now)" : '';
    $due=$wpdb->get_results("SELECT enquiry FROM $table WHERE replied=0 AND ((escalated_at=0 AND escalation<=$now)$transfer)
        ORDER BY escalation LIMIT 30",ARRAY_A);
    foreach ($due ?: [] as $item) {
        if ($wpdb->query('START TRANSACTION')===false) return;
        try {
            pera_desk_lead_lock();
            $entry=(int)$item['enquiry'];
            $pending=$wpdb->get_row($wpdb->prepare("SELECT client FROM $table WHERE enquiry=%d AND replied=0
                AND escalation<=%d AND escalated_at=0 FOR UPDATE",$entry,$now),ARRAY_A);
            if ($wpdb->last_error) throw new RuntimeException();
            if ($pending) {
                if (1!==$wpdb->update($table,['escalated_at'=>$now],['enquiry'=>$entry])) throw new RuntimeException();
                pera_desk_event((int)$pending['client'],'Manager escalation','No response logged for enquiry #'.$entry);
            }
            if ($canTransfer) pera_routing_transfer($entry,$now,$s);
            if ($wpdb->query('COMMIT')===false) throw new RuntimeException();
        } catch (Throwable $e) { $wpdb->query('ROLLBACK'); }
    }
}
add_action('pera_response_tick','pera_routing_tick');

function pera_routing_manage()
{
    return pera_portal_current_user_can_access() && pera_desk_manager();
}

function pera_routing_api($request)
{
    $s=pera_routing_settings();
    if ($request->get_method()==='POST') {
        $data=$request->get_json_params();
        if (($data['version'] ?? '')!==hash('sha256',serialize($s))) return pera_desk_error('Routing settings changed. Refresh first.',409);
        $s=pera_routing_validate($data);
        if (is_wp_error($s)) return $s;
        if (!update_option('pera_response_settings',$s,false) && $s!==pera_routing_settings()) return pera_desk_error('Unable to save routing.',503);
    }
    $users=[];
    foreach (get_users(['fields'=>['ID','display_name'],'orderby'=>'display_name']) as $u) {
        if (pera_routing_eligible((int)$u->ID)) $users[]=['id'=>(int)$u->ID,'name'=>$u->display_name];
    }
    return pera_desk_response(['settings'=>$s,'version'=>hash('sha256',serialize($s)),'users'=>$users,'timezone'=>wp_timezone()->getName()]);
}

add_action('rest_api_init',static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/routing',[
        'methods'=>'GET, POST','permission_callback'=>'pera_routing_manage','callback'=>'pera_routing_api',
    ]);
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/responses',[
        'methods'=>'GET','permission_callback'=>'pera_portal_rest_permission_staff',
        'args'=>[
            'q'=>['type'=>'string','maxLength'=>150,'default'=>''],
            'page'=>['type'=>'integer','minimum'=>1,'maximum'=>1000000,'default'=>1],
            'state'=>['type'=>'string','enum'=>['','New','Reminder','Overdue','Escalated'],'default'=>''],
        ],
        'callback'=>static function ($request) {
            $result=pera_routing_results(pera_desk_manager()?0:get_current_user_id(),
                trim($request->get_param('q')),$request->get_param('state'),(int)$request->get_param('page'));
            return $result===null ? pera_desk_error('Response tracking unavailable.',503) : pera_desk_response($result);
        },
    ]);
});
