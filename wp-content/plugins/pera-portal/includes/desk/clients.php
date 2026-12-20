<?php
defined('ABSPATH') || exit;

function pera_desk_manager()
{
    return current_user_can('manage_options') || current_user_can('pera_portal_manage_clients');
}

function pera_desk_stages()
{
    return ['New lead','Contacted','Qualified','Appointment','Visited','Proposal','Reserved','Sold','Lost','Dormant'];
}

function pera_desk_tables()
{
    global $wpdb;
    return [$wpdb->prefix . 'pera_desk_clients', $wpdb->prefix . 'pera_desk_activity'];
}

function pera_desk_setup()
{
    global $wpdb;
    if (get_option('pera_desk_schema') === '1') return;
    [$clients,$activity] = pera_desk_tables();
    $suffix = ' ENGINE=InnoDB ' . $wpdb->get_charset_collate();
    if (false === $wpdb->query("CREATE TABLE IF NOT EXISTS $clients (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        advisor bigint unsigned NOT NULL,
        name varchar(150) NOT NULL,
        phone varchar(40) NOT NULL DEFAULT '',
        email varchar(190) NOT NULL DEFAULT '',
        source varchar(100) NOT NULL DEFAULT '',
        campaign varchar(120) NOT NULL DEFAULT '',
        stage varchar(32) NOT NULL,
        shortlist text NOT NULL,
        revision bigint unsigned NOT NULL DEFAULT 1,
        created_at bigint unsigned NOT NULL,
        updated_at bigint unsigned NOT NULL,
        PRIMARY KEY (id), KEY owner_stage (advisor,stage), KEY recent (updated_at), KEY email (email), KEY phone (phone)
    )" . $suffix)) return;
    if (false === $wpdb->query("CREATE TABLE IF NOT EXISTS $activity (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        client bigint unsigned NOT NULL,
        actor bigint unsigned NOT NULL,
        kind varchar(32) NOT NULL,
        note text NOT NULL,
        due_at bigint unsigned NOT NULL DEFAULT 0,
        done_at bigint unsigned NOT NULL DEFAULT 0,
        created_at bigint unsigned NOT NULL,
        PRIMARY KEY (id), KEY timeline (client,id), KEY agenda (done_at,due_at)
    )" . $suffix)) return;
    update_option('pera_desk_schema','1',true);
}
add_action('init','pera_desk_setup',9);

function pera_desk_error($text, $status=400)
{
    return new WP_Error('pera_desk_error',$text,['status'=>$status]);
}

function pera_desk_label($id)
{
    if (!(int)$id) return 'System';
    $user = get_userdata((int) $id);
    return $user ? $user->display_name : 'Former advisor';
}

// Enforce assignment for every direct lookup, including quote and hold writes.
function pera_desk_client($id, $lock=false)
{
    global $wpdb;
    [$clients] = pera_desk_tables();
    if (!pera_portal_current_user_can_access() || !$id) return null;
    $sql = $wpdb->prepare("SELECT * FROM $clients WHERE id=%d",$id);
    if (!pera_desk_manager()) $sql .= $wpdb->prepare(' AND advisor=%d',get_current_user_id());
    if ($lock) $sql .= ' FOR UPDATE';
    return $wpdb->get_row($sql,ARRAY_A);
}

function pera_desk_field($data,$key,$max)
{
    $value = $data[$key] ?? '';
    if (!is_string($value) || strlen($value)>$max) return null;
    return sanitize_text_field($value);
}

function pera_desk_profile($input,$old,$configured_owner=false)
{
    $data = [];
    foreach (['name'=>150,'email'=>190,'phone'=>40,'source'=>100,'campaign'=>120,'stage'=>32] as $key=>$limit) {
        $data[$key] = pera_desk_field($input,$key,$limit);
        if ($data[$key] === null) return pera_desk_error('Check the length and format of ' . $key . '.');
    }
    if ($data['name']==='' || (!$data['email'] && !$data['phone'])) return pera_desk_error('Enter a name and either email or phone.');
    if ($data['email']!=='' && !is_email($data['email'])) return pera_desk_error('Enter a valid email address.');
    $data['phone'] = preg_replace('/[\s().-]/','',$data['phone']);
    if ($data['phone']!=='' && !preg_match('/^\+?[0-9]{6,18}$/D',$data['phone'])) {
        return pera_desk_error('Enter a valid phone number including country code.');
    }
    if (!in_array($data['stage'],pera_desk_stages(),true)) return pera_desk_error('Invalid pipeline stage.');
    $owner = (int) ($old['advisor'] ?? get_current_user_id());
    if (isset($input['advisor']) && !filter_var($input['advisor'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])) {
        return pera_desk_error('Invalid advisor assignment.',403);
    }
    $data['advisor'] = isset($input['advisor']) ? absint($input['advisor']) : $owner;
    if ($data['advisor'] !== $owner && ((!$configured_owner && !pera_desk_manager()) || !$data['advisor'] ||
        !is_user_member_of_blog($data['advisor']) || !pera_portal_user_can_access($data['advisor']))) {
        return pera_desk_error('Invalid advisor assignment.',403);
    }
    return $data;
}

function pera_desk_event($id,$kind,$note,$due=0)
{
    global $wpdb;
    [, $activity] = pera_desk_tables();
    if (1 !== $wpdb->insert($activity,[
        'client'=>$id,'kind'=>$kind,'note'=>$note,'due_at'=>$due,
        'actor'=>get_current_user_id(),'created_at'=>time()
    ])) throw new RuntimeException('Activity unavailable');
    if ($kind!=='Follow-up' && function_exists('pera_suite_followup')) pera_suite_followup($id,$kind);
}

function pera_desk_apply($input)
{
    global $wpdb;
    [$clients,$activity] = pera_desk_tables();
    $op = $input['operation'] ?? '';
    if (in_array($op,['resolve','seen'],true)) return pera_desk_review($input);
    if ($op==='create' && empty($input['id'])) return pera_desk_receive($input,false);
    $id = absint($input['id'] ?? 0);
    $old = $id ? pera_desk_client($id,true) : null;
    if (!$old) return pera_desk_error('Client unavailable.',404);
    $now = time();
    $changes = ['updated_at'=>$now];
    if ($old) $changes['revision'] = (int) $old['revision']+1;
    if (in_array($op,['edit','shortlist'],true) && (int) ($input['revision'] ?? 0) !== (int) $old['revision']) {
        return pera_desk_error('This record changed. Reopen the client before saving.',409);
    }
    if ($op === 'edit') {
        $data = pera_desk_profile($input,$old);
        if (is_wp_error($data)) return $data;
        if (($data['email']!==$old['email'] || $data['phone']!==$old['phone']) && pera_desk_matches($data,$id)) {
            return pera_desk_error('Contact information overlaps another record. Ask a manager to review.',409);
        }
        $previous=pera_desk_details($id);
        $details=pera_desk_preferences($input,$previous);
        if (is_wp_error($details)) return $details;
        if ($previous!==$details) {
            pera_desk_save_details($id,$details);
            if (($previous['marketing_consent'] ?? '')!==($details['marketing_consent'] ?? '')) {
                pera_desk_event($id,'Marketing consent',($details['marketing_consent'] ?? 'Unknown').' · '.($details['consent_reference'] ?? ''));
            }
        }
        if ($data['stage']!==$old['stage'] || $data['advisor']!==(int)$old['advisor']) pera_routing_stop($id);
        $changes += $data;
        if ($old['stage'] !== $data['stage']) pera_desk_event($id,'Stage',$old['stage'].' → '.$data['stage']);
        if ((int) $old['advisor'] !== $data['advisor']) {
            pera_desk_event($id,'Assigned',pera_desk_label($old['advisor']).' → '.pera_desk_label($data['advisor']));
        }
    } elseif ($op === 'shortlist') {
        $ids = $input['units'] ?? null;
        if (!is_array($ids)) return pera_desk_error('Select valid units.');
        $labels = [];
        foreach ($ids as $unit) {
            if (!is_int($unit) || $unit<=0 || get_post_type($unit)!=='pera_unit' || get_post_status($unit)!=='publish') {
                return pera_desk_error('Only published units can be saved.');
            }
            $labels[$unit] = get_post_meta($unit,'unit_code',true).' (#'.$unit.')';
        }
        $changes['shortlist'] = wp_json_encode(array_keys($labels));
        pera_desk_event($id,'Shortlist',$labels ? implode(', ',$labels) : 'Shortlist cleared');
    } elseif ($op === 'activity') {
        $kind = $input['kind'] ?? '';
        if (!in_array($kind,['Note','Missed appointment','Call','Email sent','Email received','WhatsApp sent','WhatsApp received','Follow-up','Appointment','Payment discussion'],true)) {
            return pera_desk_error('Select a valid activity.');
        }
        $note = is_string($input['note'] ?? null) ? sanitize_textarea_field($input['note']) : '';
        if ($note==='' || strlen($note)>8000) return pera_desk_error('Enter a short activity description.');
        $due = 0;
        if (in_array($kind,['Appointment','Follow-up'],true)) {
            $due = filter_var($input['due'] ?? 0,FILTER_VALIDATE_INT);
            if (!$due || $due<1 || $due>32503680000) return pera_desk_error('Choose a valid date and time.');
        }
        pera_desk_event($id,$kind,$note,$due);
        if (in_array($kind,['Call','Email sent','WhatsApp sent'],true)) pera_routing_stop($id,true);
    } elseif (in_array($op,['complete','cancel'],true)) {
        $task = absint($input['task'] ?? 0);
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $activity WHERE id=%d AND client=%d AND due_at>0 AND done_at=0",$task,$id), ARRAY_A);
        if (!$row || $wpdb->update($activity,['done_at'=>$now],['id'=>$task,'client'=>$id,'done_at'=>0])!==1) {
            return pera_desk_error('This item is no longer pending.',409);
        }
        pera_desk_event($id,$op==='complete'?'Completed':'Cancelled',$row['kind'].' · '.$row['note']);
    } else return pera_desk_error('Unknown action.');
    if ($wpdb->update($clients,$changes,['id'=>$id])!==1) throw new RuntimeException();
    return $id;
}

function pera_desk_write($request)
{
    $input=$request->get_json_params();
    if (($input['operation'] ?? '')==='check') {
        $phone=preg_replace('/[\s().-]/','',pera_desk_field($input,'phone',40) ?? '');
        $email=pera_desk_field($input,'email',190);
        $matches=[];
        if (preg_match('/^\+?[0-9]{6,18}$/D',$phone) || ($email && is_email($email))) {
            foreach (pera_desk_matches(['email'=>$email ?? '','phone'=>$phone],0,false) as $row) {
                if (pera_desk_manager() || (int)$row['advisor']===get_current_user_id()) {
                    $matches[]=['id'=>$row['id'],'name'=>$row['name']];
                }
            }
        }
        return pera_desk_response(['matches'=>$matches]);
    }
    return pera_desk_transaction($request,false);
}

function pera_desk_transaction($request,$external,$service=false)
{
    global $wpdb;
    $input = $request->get_json_params();
    if (!is_array($input)) return pera_desk_error('Expected a client record.');
    if ($wpdb->query('START TRANSACTION')===false) return pera_desk_error('Client storage unavailable.',503);
    try {
        if ($external || in_array($input['operation'] ?? '',['create','edit','resolve','seen'],true)) pera_desk_lead_lock();
        $id = $external ? pera_desk_receive($input,true,false,$service) : pera_desk_apply($input);
        if (is_wp_error($id)) {
            $wpdb->query('ROLLBACK');
            return $id;
        }
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException();
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        return pera_desk_error('Could not save the client. Refresh the record before retrying.',503);
    }
    return pera_desk_response(is_array($id) ? $id : ['id'=>$id]);
}
