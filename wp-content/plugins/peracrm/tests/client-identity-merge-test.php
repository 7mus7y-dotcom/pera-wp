<?php
// Standalone WP and wpdb doubles. No production records or network calls.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('EMPTY_TRASH_DAYS', 30);
class WP_Post {
    public $post_type = 'crm_client';
}
class WP_CLI {
    static function add_command(...$args) {}
    static function log($message) {}
    static function success($message) {}
    static function error($message) {throw new RuntimeException($message);}
}
function check_merge($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function sanitize_email($v) {return $v;}
function sanitize_text_field($v) {return $v;}
function is_email($v) {return filter_var($v, FILTER_VALIDATE_EMAIL);}
function get_post($id) {return new WP_Post();}
function get_post_status($id) {return $GLOBALS['status'][$id] ?? 'publish';}
function get_user_by(...$args) {return false;}
function get_post_meta($id, $key, $single) {
    $values = $GLOBALS['meta'][$id][$key] ?? [];
    return $single ? ($values[0] ?? '') : $values;
}
function update_post_meta($id,$key,$value) {$GLOBALS['meta'][$id][$key] = [$value]; return true;}
function add_post_meta($id,$key,$value) {$GLOBALS['meta'][$id][$key][] = $value; return true;}
function peracrm_with_target_blog($cb) {return $cb();}
function get_current_blog_id() {return 1;}
function peracrm_get_target_blog_id() {return 1;}
function get_the_title($id) {return $id === 11 ? 'English' : 'عربي';}
function clean_post_cache($id) {}
function peracrm_table($key) {return 'wp_' . $key;}
function peracrm_get_client_linked_user_id($id) {return 0;}
function wp_trash_post($id) {$GLOBALS['status'][$id]='trash'; return true;}
function get_posts($args) {
    $ids = [];
    foreach ($args['meta_query'] as $q) {
        if (!is_array($q)) continue;
        foreach ($GLOBALS['meta'] as $id=>$fields) {
            foreach ((array)$q['key'] as $key) {
                foreach ($fields[$key] ?? [] as $v) {
                    if ($q['compare'] === 'REGEXP' ? preg_match('/'.$q['value'].'/D', $v) : in_array($v,(array)$q['value'],true)) {
                        $ids[$id]=$id;
                    }
                }
            }
        }
    }
    return array_values($ids);
}
require __DIR__.'/../inc/services/client_service.php';
require __DIR__.'/../inc/cli/client_merge.php';
$meta = [11=>['crm_phone'=>['+971 (50) 123-4567']]];
check_merge(peracrm_find_existing_client_id_by_phone('00971501234567') === 11, 'international prefix and formatting');
check_merge(!peracrm_find_existing_client_id_by_phone('501234567'), 'no suffix match');
check_merge(!peracrm_phone_match_key('1234'), 'no short numbers');
$id = peracrm_find_or_create_client_by_identity(['email'=>'a@example.org','phone'=>'971501234567'],['first_name'=>'عربي']);
check_merge($id===11 && $meta[11]['_peracrm_email'][0]==='a@example.org', 'email enriches phone-only enquiry');
check_merge(!peracrm_client_can_add_email(11,'b@example.org'), 'conflicting email protected');
$meta[12]=['_peracrm_phone'=>['971501234567']];
check_merge(!peracrm_find_existing_client_id_by_phone('+971501234567'), 'ambiguous phone never selects a winner');
$meta[12]['_peracrm_phone']=['+905331234567'];
$id = peracrm_find_or_create_client_by_identity(['email'=>'a@example.org','phone'=>'+905331234567']);
check_merge($id===11 && $meta[11]['crm_phone'][0]==='+971 (50) 123-4567', 'email match cannot claim another phone');

$wpdb = new class {
    public $posts='wp_posts', $postmeta='wp_postmeta', $usermeta='wp_usermeta', $fail=false, $queries=[];
    public $last_error='', $last_result=[], $updates=[], $keeper_note=null;
    function update($table, $fields, $where) {
        $this->updates[]=[$table, $fields, $where];
        return 1;
    }
    function prepare($sql,...$values) {return $sql;}
    function get_var($sql) {return 'InnoDB';}
    function query($sql) {
        $this->queries[]=$sql;
        $this->last_result=[];
        if (str_starts_with($sql,'SELECT client_id FROM wp_crm_client_property')) return 2;
        if (str_starts_with($sql,'SELECT s.*')) {
            $this->last_result[]=(object)['id'=>42,'keeper_id'=>41,'property_id'=>7,'relation_type'=>'portfolio',
                'created_at'=>'2025-01-01','notes'=>'original','list_price'=>'0.00'];
            return 1;
        }
        if (str_starts_with($sql,'SELECT * FROM wp_crm_client_property')) {
            $this->last_result[]=(object)['created_at'=>'2026-01-01','notes'=>$this->keeper_note,'list_price'=>null];
            return 1;
        }
        if ($sql==='DELETE FROM wp_crm_client_property WHERE id = 42 AND client_id = 12') return 1;
        if ($sql==='UPDATE wp_crm_client_property SET client_id = 11 WHERE client_id = 12') return 1;
        if (str_starts_with($sql,'SELECT ID FROM')) return 2;
        if ($this->fail && str_starts_with($sql,'UPDATE wp_crm_activity')) return false;
        return str_contains($sql,'wp_crm_notes') ? 1 : 0;
    }
};
$meta[11]=['crm_phone'=>['+971501234567']];
$meta[12]['_peracrm_email']=['a@example.org'];
$args=['11','12'];
$flags=['allow-different-phone'=>true];
$before=$meta;
try {peracrm_cli_merge_clients($args,[]); throw new LogicException('Different phones accepted');}
catch (RuntimeException $e) {check_merge(str_contains($e->getMessage(),'allow-different-phone'), 'alternate requires confirmation');}
peracrm_cli_merge_clients($args,$flags);
check_merge($before===$meta && end($wpdb->queries)==='ROLLBACK', 'preview makes no changes');
$flags['apply']=true;
check_merge(!$wpdb->updates && !preg_grep('/^(DELETE|UPDATE)/',$wpdb->queries), 'preview plans overlaps without writes');
$wpdb->keeper_note='different';
try {peracrm_cli_merge_clients($args,$flags); throw new LogicException('Conflicting notes accepted');}
catch (RuntimeException $e) {check_merge(str_contains($e->getMessage(),'conflict on notes') && !$wpdb->updates, 'conflicting details abort before writes');}
$wpdb->keeper_note=null;
$wpdb->fail=true;
try {peracrm_cli_merge_clients($args,$flags); throw new LogicException('Failed write accepted');}
catch (RuntimeException $e) {check_merge(str_contains($e->getMessage(),'UPDATE wp_crm_activity') && end($wpdb->queries)==='ROLLBACK' && !isset($status[12]), 'write failure rolls back');}
$wpdb->fail=false;
peracrm_cli_merge_clients($args,$flags);
check_merge(end($wpdb->queries)==='COMMIT' && $status[12]==='trash' && !isset($status[11]), 'only duplicate trashed');
check_merge($meta[11]['_peracrm_email'][0]==='a@example.org' && $meta[11]['_peracrm_alternate_phone'][0]==='+905331234567', 'contact transfer');
check_merge(end($wpdb->updates)===['wp_crm_client_property',['created_at'=>'2025-01-01','notes'=>'original','list_price'=>'0.00'],['id'=>41,'client_id'=>11]], 'preserve earlier date, notes and zero price');
check_merge(in_array('UPDATE wp_crm_client_property SET client_id = 11 WHERE client_id = 12',$wpdb->queries,true), 'non-overlapping links transfer');
