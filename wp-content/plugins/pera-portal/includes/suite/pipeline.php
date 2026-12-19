<?php
defined('ABSPATH') || exit;

pera_suite_module('pipeline','Pipeline','pera_portal_current_user_can_access','pera_suite_board');
pera_suite_module('calendar','Calendar','pera_portal_current_user_can_access','pera_suite_calendar','GET');

function pera_suite_board($data,$write)
{
    global $wpdb;
    [$clients,$activity]=pera_desk_tables();
    [$profiles]=pera_desk_lead_tables();
    if ($write) {
        return pera_suite_tx(static function () use ($data,$clients,$wpdb) {
            $id=absint($data['id'] ?? 0);
            $c=pera_desk_client($id,true);
            if (!$c) return pera_desk_error('Client unavailable.',404);
            $stage=$data['stage'] ?? '';
            pera_suite_require(in_array($stage,pera_desk_stages(),true),'Choose a pipeline stage.');
            if ((int)$c['revision']!==(int)($data['revision'] ?? 0)) return pera_desk_error('This client changed. Refresh the board.',409);
            if ($c['stage']===$stage) return ['id'=>$id];
            pera_routing_stop($id);
            if ($wpdb->update($clients,['stage'=>$stage,'revision'=>(int)$c['revision']+1,'updated_at'=>time()],['id'=>$id])!==1) throw new RuntimeException();
            pera_desk_event($id,'Stage',$c['stage'].' → '.$stage);
            return ['id'=>$id];
        });
    }
    $scope=pera_suite_scope();
    $term=pera_suite_text($data,'q',120,false);
    if ($term!=='') {
        $like='%'.$wpdb->esc_like($term).'%';
        $scope.=$wpdb->prepare(' AND (c.name LIKE %s OR c.phone LIKE %s OR c.email LIKE %s OR c.campaign LIKE %s)',$like,$like,$like,$like);
    }
    $stages=pera_desk_stages();
    $only=$data['stage'] ?? '';
    if ($only!=='') {
        pera_suite_require(in_array($only,$stages,true),'Unknown stage.');
        $stages=[$only];
    }
    $offset=min(1000000,absint($data['offset'] ?? 0));
    $columns=[];
    foreach ($stages as $stage) {
        $where=$scope.$wpdb->prepare(' AND c.stage=%s',$stage);
        $rows=pera_suite_rows("SELECT c.id,c.name,c.revision,c.stage,c.advisor,c.created_at,p.details,
            (SELECT MAX(created_at) FROM $activity WHERE client=c.id AND kind='Stage') AS changed,
            (SELECT MIN(due_at) FROM $activity WHERE client=c.id AND due_at>0 AND done_at=0) AS due,
            (SELECT MAX(created_at) FROM $activity WHERE client=c.id AND kind IN ('Call','Email sent','WhatsApp sent')) AS contacted
            FROM $clients c LEFT JOIN $profiles p ON p.client=c.id WHERE $where ORDER BY c.updated_at DESC,c.id DESC LIMIT 26 OFFSET $offset");
        foreach ($rows as &$row) {
            $row['details']=json_decode($row['details'] ?? '{}',true) ?: [];
            $row['owner']=pera_desk_label($row['advisor']);
        }
        unset($row);
        $columns[]=['stage'=>$stage,'rows'=>array_slice($rows,0,25),'more'=>count($rows)>25,
            'count'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $clients c WHERE $where")];
    }
    return ['columns'=>$columns];
}

function pera_suite_calendar($data)
{
    global $wpdb;
    [$clients,$activity]=pera_desk_tables();
    $start=absint($data['start'] ?? 0);
    $end=absint($data['end'] ?? 0);
    pera_suite_require($start && $end>$start && $end-$start<=43*86400,'Choose a date range up to six weeks.');
    $scope=pera_suite_scope();
    $rows=pera_suite_rows($wpdb->prepare("SELECT a.id,a.client,c.name,c.advisor,a.kind,a.note,a.due_at,a.done_at
        FROM $activity a JOIN $clients c ON c.id=a.client WHERE $scope AND a.due_at>=%d AND a.due_at<%d ORDER BY a.due_at LIMIT 2001",$start,$end));
    foreach ($rows as &$row) $row['owner']=pera_desk_label($row['advisor']);
    return ['items'=>array_slice($rows,0,2000),'limited'=>count($rows)>2000];
}

function pera_suite_followup($client,$trigger)
{
    $hours=(int)(get_option('pera_followup_hours',[])[$trigger] ?? 0);
    if ($hours>0) pera_desk_event($client,'Follow-up','Follow up · '.$trigger,time()+3600*$hours);
}

add_action('added_post_meta',static function ($meta,$id,$key,$value) {
    if ($key!=='_pera_quote_desk_client' || get_post_type($id)!=='pera_quote' || !pera_desk_client((int)$value)) return;
    try { pera_suite_followup((int)$value,'Quotation'); }
    catch (Throwable $e) { error_log('Portal follow-up unavailable for quote '.(int)$id); }
},10,4);

pera_suite_module('workflows','Task rules','pera_routing_manage',static function ($data,$write) {
    $hours=array_fill_keys(['Created','Repeat enquiry','Call','Email sent','WhatsApp sent','Quotation','Missed appointment'],0);
    if ($write) {
        foreach ($hours as $key=>$unused) {
            $value=filter_var($data[$key] ?? null,FILTER_VALIDATE_INT);
            pera_suite_require($value!==false && $value>=0 && $value<=720,'Enter 0–720 hours.');
            $hours[$key]=$value;
        }
        if (!update_option('pera_followup_hours',$hours) && $hours!==get_option('pera_followup_hours')) throw new RuntimeException();
    }
    return ['hours'=>get_option('pera_followup_hours',[])+$hours];
});
