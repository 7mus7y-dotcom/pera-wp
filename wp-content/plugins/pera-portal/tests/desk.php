<?php
// CLI-only sales desk contract tests using the production handlers against SQLite fixtures.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
function add_action(...$args) {}
function check($ok) { if (!$ok) throw new Exception('Desk assertion failed on line '.debug_backtrace()[0]['line']); }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return sanitize_text_field($s); }
function is_email($s) { return filter_var($s,FILTER_VALIDATE_EMAIL); }
function absint($n) { return abs((int) $n); }
function wp_json_encode($data) { return json_encode($data); }
function get_current_user_id() { return $GLOBALS['actor']; }
function get_userdata($id) { return (object)['display_name'=>'Staff '.$id]; }
function current_user_can($cap) { return get_current_user_id()===9 && $cap==='pera_portal_manage_clients'; }
function is_user_member_of_blog($id) { return in_array($id,[7,8,9]); }
function pera_portal_user_can_access($id) { return is_user_member_of_blog($id); }
function pera_portal_current_user_can_access() { return pera_portal_user_can_access(get_current_user_id()); }
function get_post_type($id) { return in_array($id,[11,12]) ? 'pera_unit' : 'post'; }
function get_post_status($id) { return 'publish'; }
function get_post_meta($id,$key,$single) {
    return ['floor'=>21,'building'=>31,'unit_code'=>'A'.$id,'_pera_quote_payload_v1'=>'{"reference":"Q1","payment_plan":{"label":"Cash"}}','_pera_quote_token'=>'tok'][$key] ?? '';
}
function get_posts($args) { return $args['meta_value']==='1' ? [45] : []; }
function get_the_title($id) { return 'Block '.$id; }
function pera_portal_quote_get_business_status($id) { return 'active'; }
function pera_portal_quote_get_public_url($token) { return '/quote/'.$token; }
function pera_portal_booking_table() { return 'bookings'; }
function home_url($url) { return $url; }
function add_query_arg($name,$value,$url) { return $url.'?'.$name.'='.$value; }
class WP_Error {
    function __construct(public $code,public $message,public $data){}
}
function is_wp_error($x) { return $x instanceof WP_Error; }
class Request {
    function __construct(public $params){}
    function get_json_params(){return $this->params;}
    function get_param($key){return $this->params[$key] ?? null;}
    function header($key,$val){check($val==='private, no-store');}
}
function rest_ensure_response($data){return new Request($data);}
class FixtureDB {
    public $prefix='wp_', $db, $insert_id, $last_error='', $fail=false;
    function __construct(){
        $this->db=new PDO('sqlite::memory:');
        $this->db->exec("CREATE TABLE wp_pera_desk_clients(id INTEGER PRIMARY KEY,advisor INTEGER,name TEXT,email TEXT,phone TEXT,stage TEXT,source TEXT,campaign TEXT,shortlist TEXT,revision INTEGER DEFAULT 1,created_at INTEGER,updated_at INTEGER);
            CREATE TABLE wp_pera_desk_activity(id INTEGER PRIMARY KEY,client INTEGER,actor INTEGER,kind TEXT,note TEXT,due_at INTEGER DEFAULT 0,done_at INTEGER DEFAULT 0,created_at INTEGER);
            CREATE TABLE bookings(id INTEGER PRIMARY KEY,unit_code TEXT,building_id INTEGER,event_type TEXT,created_at INTEGER,expires_at INTEGER,client_ref TEXT);
            INSERT INTO bookings VALUES (1,'A11',31,'held',32503680000,0,'PORTAL:1'),(2,'OLD',31,'held',1,2,'PORTAL:1');");
    }
    function esc_like($s){return addcslashes($s,'_%');}
    function prepare($sql,...$values){
        return preg_replace_callback('/%[ds]/',function($m)use(&$values){
            $v=array_shift($values);return $m[0]==='%d'?(string)(int)$v:$this->db->quote($v);
        },$sql);
    }
    function query($q){return $this->db->exec($q==='START TRANSACTION'?'BEGIN IMMEDIATE':$q);}
    function get_results($q,$mode){return $this->db->query(str_replace(' FOR UPDATE','',$q))->fetchAll(PDO::FETCH_ASSOC);}
    function get_row($q,$mode){return $this->get_results($q,$mode)[0]??null;}
    function insert($table,$data){
        if ($this->fail && str_ends_with($table,'activity')) return false;
        $q=$this->db->prepare("INSERT INTO $table (".implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')');
        $q->execute(array_values($data));$this->insert_id=$this->db->lastInsertId();return $q->rowCount();
    }
    function update($table,$data,$where){
        $keys=static fn($arr)=>array_map(fn($k)=>$k.'=?',array_keys($arr));
        $q=$this->db->prepare("UPDATE $table SET ".implode(',',$keys($data)).' WHERE '.implode(' AND ',$keys($where)));
        $q->execute(array_merge(array_values($data),array_values($where)));return $q->rowCount();
    }
}
require __DIR__.'/../includes/desk/clients.php';
require __DIR__.'/../includes/desk/api.php';
function change($data){return pera_desk_write(new Request($data));}
function read_clients($data=[]){return pera_desk_read(new Request($data));}
$wpdb = new FixtureDB();
$actor=7;
$lead=['operation'=>'create','name'=>'Client A','email'=>'test@example.com','stage'=>'New lead','campaign'=>'Seaside','source'=>'Web'];
check(is_wp_error(change(['advisor'=>8]+$lead)));
check(is_wp_error(change(['email'=>'']+$lead)));
check(change($lead)->params['id']===1);
check(change(['id'=>1,'operation'=>'shortlist','revision'=>1,'units'=>[11,12]])->params['id']===1);
check(is_wp_error(change(['id'=>1,'operation'=>'shortlist','revision'=>1,'units'=>[]])));
check(is_wp_error(change(['id'=>1,'operation'=>'shortlist','revision'=>2,'units'=>[91]])));
$task=['id'=>1,'operation'=>'activity','kind'=>'Appointment','note'=>'Meet at office','due'=>time()+3600];
check(change($task)->params['id']===1);
$list=read_clients(['q'=>'Seaside'])->params;
check(count($list['rows'])===1 && count($list['agenda'])===1);
$done=['id'=>1,'operation'=>'complete','task'=>$list['agenda'][0]['id']];
$detail=read_clients(['id'=>1])->params;
check(count($detail['reservations'])===1 && $detail['shortlist']===[11,12] && $detail['quotes'][0]['plan']==='Cash' && $detail['reservations'][0]['unit_code']==='A11');
$actor=8;
check(is_wp_error(read_clients(['id'=>1])));
check(is_wp_error(change($done)) && is_wp_error(change($task)));
foreach (['rows','agenda','reports'] as $key) check(!read_clients(['advisor'=>7])->params[$key]);
$actor=9;
$edit=['operation'=>'edit','id'=>1,'revision'=>3,'advisor'=>8,'stage'=>'Qualified']+$lead;
check(is_wp_error(change(['advisor'=>88]+$edit)));
check(change($edit)->params['id']===1);
$actor=7;
check(is_wp_error(read_clients(['id'=>1])));
$actor=8;
check(read_clients()->params['reports'][0]['stage']==='Qualified');
$wpdb->fail=true;
check(is_wp_error(change($done)));
check(count(read_clients()->params['agenda'])===1);
$wpdb->fail=false;
check(change($done)->params['id']===1);
check(is_wp_error(change($done)) && !read_clients()->params['agenda']);
echo "Desk scoping, search, assignment, agenda, linked records, rollback and reports passed.\n";
