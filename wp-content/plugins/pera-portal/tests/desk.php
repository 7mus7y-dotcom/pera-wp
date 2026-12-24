<?php
// CLI-only sales desk contract tests using the production handlers against SQLite fixtures.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
function add_action(...$args) {}
function add_filter(...$args) {}
function apply_filters($hook,$value,...$args) {return $hook==='pera_staff_action' && ($GLOBALS['deny_lookup']??false) ? false : $value;}
function pera_portal_quote_user_can_create() {return pera_portal_current_user_can_access() && !($GLOBALS['deny_quotes']??false);}
function wp_timezone(){return new DateTimeZone('Europe/Istanbul');}
function get_option($key,$default=[]) {return $GLOBALS['options'][$key] ?? $default;}
function check($ok) { if (!$ok) throw new Exception('Desk assertion failed on line '.debug_backtrace()[0]['line']); }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return sanitize_text_field($s); }
function is_email($s) { return filter_var($s,FILTER_VALIDATE_EMAIL); }
function absint($n) { return abs((int) $n); }
function wp_json_encode($data) { return json_encode($data); }
function get_current_user_id() { return $GLOBALS['actor']; }
function get_userdata($id) { return (object)['display_name'=>'Staff '.$id]; }
function current_user_can($cap) { return (get_current_user_id()===9 && $cap==='pera_portal_manage_clients') || (get_current_user_id()===10 && $cap==='pera_portal_submit_leads'); }
function is_user_member_of_blog($id) { return in_array($id,[7,8,9]); }
function pera_portal_user_can_access($id) { return is_user_member_of_blog($id); }
function pera_portal_current_user_can_access() { return pera_portal_user_can_access(get_current_user_id()); }
function get_post_type($id) { return in_array($id,[11,12]) ? 'pera_unit' : 'post'; }
function get_post_status($id) { return 'publish'; }
function get_post_meta($id,$key,$single) {
    if (isset($GLOBALS['meta'][$id][$key])) return $GLOBALS['meta'][$id][$key];
    return ['floor'=>21,'building'=>31,'unit_code'=>'A'.$id,'_pera_quote_payload_v1'=>'{"reference":"Q1","payment_plan":{"label":"Cash"}}','_pera_quote_token'=>'tok'][$key] ?? '';
}
function get_posts($args) { return ($args['meta_value']??'')==='1' ? [45] : []; }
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
    public $posts='wp_posts', $users='wp_users', $prefix='wp_', $db, $insert_id, $last_error='', $fail=false;
    function __construct(){
        $this->db=new PDO('sqlite::memory:');
        $this->db->exec("CREATE TABLE wp_pera_desk_clients(id INTEGER PRIMARY KEY,advisor INTEGER,name TEXT,email TEXT,phone TEXT,stage TEXT,source TEXT,campaign TEXT,shortlist TEXT,revision INTEGER DEFAULT 1,created_at INTEGER,updated_at INTEGER);
            CREATE TABLE wp_pera_desk_activity(id INTEGER PRIMARY KEY,client INTEGER,actor INTEGER,kind TEXT,note TEXT,due_at INTEGER DEFAULT 0,done_at INTEGER DEFAULT 0,created_at INTEGER);
            CREATE TABLE wp_pera_desk_profiles(client INTEGER PRIMARY KEY,details TEXT);
            INSERT INTO wp_pera_desk_profiles VALUES(0,'{}');
            CREATE TABLE wp_pera_desk_enquiries(id INTEGER PRIMARY KEY,client INTEGER,actor INTEGER,received INTEGER,request_key TEXT UNIQUE,fingerprint TEXT,payload TEXT,seen INTEGER DEFAULT 0,reviewed_by INTEGER DEFAULT 0);
            CREATE TABLE wp_pera_desk_responses(enquiry INTEGER PRIMARY KEY,client INTEGER,assigned INTEGER,pool TEXT,reason TEXT,
                reminder INTEGER,deadline INTEGER,escalation INTEGER,transfer INTEGER,retry_at INTEGER,escalated_at INTEGER DEFAULT 0,moved INTEGER DEFAULT 0,replied INTEGER DEFAULT 0,responder INTEGER DEFAULT 0);
            CREATE TABLE wp_users(ID INTEGER PRIMARY KEY,display_name TEXT);
            INSERT INTO wp_users VALUES(7,'Alex'),(8,'Deniz'),(9,'Manager');
            CREATE TABLE bookings(id INTEGER PRIMARY KEY,unit_code TEXT,building_id INTEGER,event_type TEXT,created_at INTEGER,expires_at INTEGER,client_ref TEXT);
            INSERT INTO bookings VALUES (1,'A11',31,'held',32503680000,0,'PORTAL:1'),(2,'OLD',31,'held',1,2,'PORTAL:1');");
    }
    function esc_like($s){return addcslashes($s,'_%');}
    function prepare($sql,...$values){
        return preg_replace_callback('/%[ds]/',function($m)use(&$values){
            $v=array_shift($values);return $m[0]==='%d'?(string)(int)$v:$this->db->quote($v);
        },$sql);
    }
    function query($q){
        if (in_array($q,['START TRANSACTION','COMMIT','ROLLBACK'])) return $this->db->exec($q==='START TRANSACTION'?'BEGIN IMMEDIATE':$q);
        return $this->db->exec($q);
    }
    function replace($table,$data) {
        return $this->db->prepare("REPLACE INTO $table (client,details) VALUES (?,?)")->execute(array_values($data));
    }
    function get_results($q,$mode){return $this->db->query(str_replace(' FOR UPDATE','',$q))->fetchAll(PDO::FETCH_ASSOC);}
    function get_var($q){return $this->db->query(str_replace(' FOR UPDATE','',$q))->fetchColumn();}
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
require __DIR__.'/../includes/desk/intake.php';
require __DIR__.'/../includes/desk/routing.php';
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
$lookup=read_clients(['lookup'=>'quote','q'=>'test@example.com'])->params;
check(array_keys($lookup)===['rows'] && count($lookup['rows'])===1 && array_keys($lookup['rows'][0])===['id','name','email','phone']);
check(read_clients(['lookup'=>'quote','q'=>'t'])->params['rows']===[]);
$deny_quotes=true;
check(is_wp_error(read_clients(['lookup'=>'quote','q'=>'Client'])));
$deny_quotes=false;
$deny_lookup=true;
check(is_wp_error(read_clients(['lookup'=>'quote','q'=>'Client'])));
$deny_lookup=false;
$done=['id'=>1,'operation'=>'complete','task'=>$list['agenda'][0]['id']];
$detail=read_clients(['id'=>1])->params;
check(count($detail['reservations'])===1 && $detail['shortlist']===[11,12] && $detail['quotes'][0]['plan']==='Cash' && $detail['reservations'][0]['unit_code']==='A11');
$actor=8;
check(read_clients(['lookup'=>'quote','q'=>'Client','advisor'=>7])->params['rows']===[]);
check(is_wp_error(read_clients(['id'=>1])));
check(is_wp_error(change($done)) && is_wp_error(change($task)));
foreach (['rows','agenda','reports'] as $key) check(!read_clients(['advisor'=>7])->params[$key]);
$actor=9;
check(count(read_clients(['lookup'=>'quote','q'=>'#1'])->params['rows'])===1);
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

// Phase 9A. Manual, repeat and integration requests share one transaction.
function intake($data){check(pera_desk_intake_allowed());return pera_desk_transaction(new Request($data),true);}
check(!pera_desk_intake_allowed());
$actor=9;
check(pera_desk_intake_allowed());
$buyer=['name'=>'Buyer B','advisor'=>7,'phone'=>'+90 (555) 222-3344','email'=>'buyer@example.com',
    'stage'=>'New lead','language'=>'Turkish','currency'=>'USD','budget_min'=>'100','budget_max'=>'140',
    'marketing_consent'=>'Granted','consent_reference'=>'Signed form A','campaign'=>'Launch','source'=>'Walk-in'];
check(is_wp_error(change(['operation'=>'create','budget_min'=>'200']+$buyer)));
check(is_wp_error(change(['operation'=>'create','consent_reference'=>'']+$buyer)));
check(is_wp_error(intake($buyer)));
check(change(['operation'=>'create']+$buyer)->params['id']===2);
$delivery=['external_id'=>'incoming-14','phone'=>'00905552223344','email'=>'','campaign'=>'New campaign',
    'source'=>'Web','message'=>'Please call','marketing_consent'=>'Withdrawn','consent_reference'=>'Web request']+$buyer;
check(intake($delivery)->params===['accepted'=>true]);
check(intake($delivery)->params===['accepted'=>true]);
check(intake(['message'=>'Different request']+$delivery)->data['status']===409);
$c=read_clients(['id'=>2])->params;
check(count($c['enquiries'])===2 && $c['campaign']==='Launch' && $c['advisor']==7);
check($c['enquiries'][0]['payload']['campaign']==='New campaign' && $c['details']['budget_max']==='140');
check($c['details']['marketing_consent']==='Withdrawn');
$actor=8;
check(change(['operation'=>'check','email'=>'BUYER@example.com'])->params['matches']===[]);
check(is_wp_error(change(['operation'=>'seen','id'=>2,'enquiry'=>$c['enquiries'][0]['id']])));
check(is_wp_error(change(['operation'=>'edit','id'=>1,'revision'=>5,'email'=>'BUYER@example.com']+$lead)));
$submitted=change(['operation'=>'create','email'=>'BUYER@example.com']+$lead);
check($submitted->params===['id'=>0,'outcome'=>'review']);
check(read_clients()->params['review']===[]);
$actor=9;
check(intake(['email'=>'test@example.com','external_id'=>'split']+$delivery)->params['accepted']);
$reviews=read_clients()->params['review'];
check(count($reviews)===2 && count($reviews[1]['matches'])===2);
$resolve=['operation'=>'resolve','id'=>2,'enquiry'=>$reviews[0]['id']];
$actor=7;
check(is_wp_error(change($resolve)));
check(change(['operation'=>'check','phone'=>'905552223344'])->params['matches'][0]['name']==='Buyer B');
$actor=9;
check(is_wp_error(change(['id'=>1]+$resolve)));
check(change($resolve)->params['id']===2 && is_wp_error(change($resolve)));
$actor=7;
check(count(read_clients()->params['inbox'])===3);
check(change(['operation'=>'seen','id'=>2,'enquiry'=>$reviews[0]['id']])->params['id']===2);
check(count(read_clients()->params['inbox'])===2);
$wpdb->fail=true;
check(is_wp_error(change(['operation'=>'create','email'=>'buyer@example.com']+$lead)));
$wpdb->fail=false;
check(count(read_clients(['id'=>2])->params['enquiries'])===3);
$actor=10;
check(pera_desk_intake_allowed() && !pera_portal_current_user_can_access());
check(intake(['external_id'=>'partner1']+$buyer)->data['status']===503);
define('PERA_PORTAL_INTAKE_ADVISOR',8);
check(intake(['external_id'=>'partner1','phone'=>'+44123456789','email'=>'new@example.com','advisor'=>7]+$buyer)->params['accepted']);
$actor=9;
check(read_clients(['id'=>3])->params['advisor']==8);
echo "Profile validation, repeat intake, retries, consent, scoping, conflict review and rollback passed.\n";

// Phase 9B. The fixture calls the same intake, CRM activity and scheduled handlers.
$config=pera_routing_settings();
check(!$config['enabled'] && !$config['reassign']);
check(is_wp_error(pera_routing_validate(['deadline'=>3]+$config)));
$roster=[
    ['id'=>7,'languages'=>'English, Turkish','campaigns'=>'Launch','available'=>true],
    ['id'=>8,'languages'=>'English','campaigns'=>'','available'=>true],
    ['id'=>9,'languages'=>'','campaigns'=>'Launch','available'=>true],
];
$config=pera_routing_validate(['enabled'=>true,'reassign'=>true,'fallback'=>9,'team'=>$roster]+$config);
check(!is_wp_error($config));
$input=['campaign'=>'launch','details'=>['language'=>'ENGLISH']];
check(pera_routing_pick($config,$input)['assigned']===7);
check(pera_routing_pick($config,$input,7)['assigned']===8);
check(pera_routing_pick($config,['campaign'=>'Launch'])['assigned']===9);
check(pera_routing_pick($config,['campaign'=>'Unmatched'])['reason']==='Overflow');
$config['team'][7]['available']=false;
check(pera_routing_pick($config,$input)['assigned']===8);
$friday=(new DateTimeImmutable('2026-12-18 17:53:00',wp_timezone()))->getTimestamp();
$times=pera_routing_times($friday,['hours'=>true,'days'=>[1,2,3,4,5]]+$config);
check($times['reminder']===$friday+300);
check($times['deadline']===(new DateTimeImmutable('2026-12-21 09:08:00',wp_timezone()))->getTimestamp());
$roster=[['id'=>7,'available'=>true],['id'=>8,'available'=>true]];
$options['pera_response_settings']=pera_routing_validate(['team'=>$roster]+$config);
$actor=10;
for ($i=1;$i<=3;$i++) {
    $msg=['external_id'=>'route'.$i,'name'=>'Route '.$i,'email'=>'route'.$i.'@example.test'];
    check(intake($msg)->params['accepted']);
    check(intake($msg)->params['accepted']);
}
$actor=9;
foreach ([4=>7,5=>8,6=>7] as $id=>$expected) check(read_clients(['id'=>$id])->params['advisor']==$expected);
check(change(['advisor'=>'auto','email'=>'four@example.test']+$lead)->params['id']===7);
check(read_clients(['id'=>7])->params['advisor']==8);
$actor=7;
check(!pera_routing_manage());
check(!array_diff(array_column(pera_routing_results(7)['rows'],'advisor'),[7]));
check(change(['operation'=>'activity','id'=>4,'kind'=>'Note','note'=>'Checked'])->params['id']===4);
check(change(['operation'=>'activity','id'=>6,'kind'=>'Call','note'=>'Called'])->params['id']===6);
$actor=9;
check(pera_routing_manage());
check(change(['operation'=>'edit','revision'=>1,'id'=>7,'advisor'=>7,'email'=>'four@example.test']+$lead)->params['id']===7);
check(change(['operation'=>'create','advisor'=>8,'email'=>'route2@example.test']+$lead)->params['outcome']==='repeat');
$table=pera_routing_table();
$wpdb->query("UPDATE $table SET retry_at=1,deadline=1,escalation=1 WHERE retry_at>0");
check(pera_routing_results(7)['rows'][0]['state']==='Escalated');
$wpdb->fail=true;
pera_routing_tick();
check(read_clients(['id'=>4])->params['advisor']==7);
$wpdb->fail=false;
pera_routing_tick();
pera_routing_tick();
foreach ([4=>8,5=>8,6=>7,7=>7] as $id=>$expected) check(read_clients(['id'=>$id])->params['advisor']==$expected);
check(!in_array(6,array_column(pera_routing_results(0)['rows'],'client')));
check((int)$wpdb->db->query("SELECT COUNT(*) FROM $table WHERE moved>0")->fetchColumn()===1);
check((int)$wpdb->db->query("SELECT COUNT(*) FROM wp_pera_desk_activity WHERE kind='Manager escalation'")->fetchColumn()===1);
$options['pera_response_settings']['reassign']=false;
$wpdb->query("UPDATE $table SET escalation=1 WHERE client=7");
pera_routing_tick();
check((int)$wpdb->db->query("SELECT COUNT(*) FROM $table WHERE escalated_at>0")->fetchColumn()===2);
check(pera_routing_results(7,'Deniz')['total']===0);
check(pera_routing_results(0,'Route 1','Escalated')['total']===1);
echo "Routing priorities, working hours, rotation, ownership protections, escalation and reassignment passed.\n";
