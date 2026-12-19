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
            },'callback'=>static function ($request) use ($handler) {
                $write=$request->get_method()==='POST';
                $args=$write?$request->get_json_params():$request->get_query_params();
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
