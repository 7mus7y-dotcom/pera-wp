<?php
defined('ABSPATH') || exit;

// Page registration also controls access to its REST endpoint.
function pera_suite_module($key,$title,$permission,$handler,$methods='GET, POST')
{
    $GLOBALS['pera_suite'][$key]=[$title,$permission];
    add_action('rest_api_init',static function () use ($key,$permission,$handler,$methods) {
        register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/office/'.$key,[
            'methods'=>$methods,'permission_callback'=>static function () use ($permission) {
                return get_current_user_id()>0 && $permission();
            },'callback'=>static function ($request) use ($handler,$key) {
                $write=$request->get_method()==='POST';
                $args=$write?$request->get_json_params():$request->get_query_params();
                if ($write && $key==='imports' && isset($request->get_file_params()['sheet'])) {
                    $args=['sheet'=>$request->get_file_params()['sheet'],'preview'=>true];
                }
                if (!is_array($args)) return pera_desk_error('Expected a JSON record.');
                try {
                    $result=$handler($args,$write);
                    return is_wp_error($result)?$result:pera_desk_response($result);
                } catch (InvalidArgumentException $e) {
                    return pera_desk_error($e->getMessage());
                } catch (Throwable $e) {
                    return pera_desk_error('Storage unavailable. Refresh before retrying.',503);
                }
            },
        ]);
    });
}

function pera_suite_pages()
{
    $pages=[];
    foreach ($GLOBALS['pera_suite'] ?? [] as $key=>[$title,$permission]) if ($permission()) $pages[$key]=$title;
    return $pages;
}

function pera_suite_tx($action)
{
    global $wpdb;
    if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException();
    try {
        $result=$action();
        if (is_wp_error($result)) { $wpdb->query('ROLLBACK'); return $result; }
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException();
        return $result;
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw $e;
    }
}

function pera_suite_require($ok,$message)
{
    if (!$ok) throw new InvalidArgumentException($message);
}

function pera_suite_text($args,$key,$limit=150,$required=true)
{
    $value=pera_desk_field($args,$key,$limit);
    pera_suite_require($value!==null && (!$required || $value!==''),'Check '.str_replace('_',' ',$key).'.');
    return $value;
}

function pera_suite_rows($sql)
{
    global $wpdb;
    $rows=$wpdb->get_results($sql,ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) throw new RuntimeException();
    return $rows;
}

function pera_suite_scope($alias='c')
{
    return pera_desk_manager()?'1=1':$alias.'.advisor='.(int)get_current_user_id();
}

function pera_suite_table()
{
    global $wpdb;
    return $wpdb->prefix.'pera_office_records';
}

add_action('init',static function () {
    global $wpdb;
    if (get_option('pera_office_records_version')==='1') return;
    $t=pera_suite_table();
    if ($wpdb->query("CREATE TABLE IF NOT EXISTS $t (
        id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kind varchar(24) NOT NULL, owner bigint unsigned NOT NULL,
        subject bigint unsigned NOT NULL DEFAULT 0, state varchar(24) NOT NULL,
        lookup_key char(64) DEFAULT NULL, payload longtext NOT NULL,
        created bigint unsigned NOT NULL, updated bigint unsigned NOT NULL,
        revision bigint unsigned NOT NULL DEFAULT 1,
        UNIQUE KEY identity_key (kind,lookup_key), KEY by_owner(kind,owner,id),
        KEY by_subject(kind,subject,id), KEY by_state(kind,state,id)
    ) ENGINE=InnoDB ".$wpdb->get_charset_collate())!==false) update_option('pera_office_records_version','1',true);
},12);

function pera_suite_add($kind,$subject,$state,$payload,$key=null,$owner=null)
{
    global $wpdb;
    $now=time();
    $row=['kind'=>$kind,'owner'=>$owner ?? get_current_user_id(),'subject'=>$subject,'state'=>$state,
        'lookup_key'=>$key,'payload'=>wp_json_encode($payload),'created'=>$now,'updated'=>$now];
    if (!$row['payload'] || 1!==$wpdb->insert(pera_suite_table(),$row)) throw new RuntimeException();
    return (int)$wpdb->insert_id;
}

function pera_suite_find($kind,$where='1=1',$tail='ORDER BY id DESC LIMIT 200')
{
    global $wpdb;
    $t=pera_suite_table();
    $rows=pera_suite_rows($wpdb->prepare("SELECT * FROM $t WHERE kind=%s AND ",$kind).$where.' '.$tail);
    foreach ($rows as &$row) {
        $row['payload']=json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR);
        unset($row['lookup_key']);
    }
    return $rows;
}

function pera_suite_get($kind,$id,$lock=false)
{
    $row=pera_suite_find($kind,'id='.absint($id),$lock?'FOR UPDATE':'')[0] ?? null;
    pera_suite_require($row,'Record unavailable.');
    return $row;
}

function pera_suite_update($row,$state,$payload)
{
    global $wpdb;
    $changes=['updated'=>time(),'state'=>$state,'revision'=>(int)$row['revision']+1,'payload'=>wp_json_encode($payload)];
    $where=['id'=>$row['id'],'revision'=>$row['revision']];
    if (!$changes['payload'] || 1!==$wpdb->update(pera_suite_table(),$changes,$where)) throw new InvalidArgumentException('Record changed. Refresh first.');
}

function pera_suite_advisors()
{
    $users=[];
    foreach (get_users(['fields'=>['ID','display_name'],'capability__in'=>['access_pera_portal','manage_options','pera_core_staff']]) as $u) {
        if (pera_routing_eligible((int)$u->ID)) $users[]=[(int)$u->ID,$u->display_name];
    }
    return $users;
}
