<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/desk.php';
require __DIR__.'/../includes/payments.php';
require __DIR__.'/../includes/suite/core.php';
require __DIR__.'/../includes/suite/pipeline.php';
require __DIR__.'/../includes/suite/visits.php';
require __DIR__.'/../includes/suite/contracts.php';
require __DIR__.'/../includes/suite/performance.php';
require __DIR__.'/../includes/suite/channels.php';
function wp_date($format){return date($format);}
function wp_cache_delete(...$args){}
function add_shortcode(...$args){}
function pera_inventory_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=$value;}
function delete_post_meta($id,$key){unset($GLOBALS['meta'][$id][$key]);return true;}
function pera_inventory_log(...$args){}
function pera_portal_booking_next($previous,$status,$actor,$time){return ['event_type'=>$status];}
function pera_portal_booking_insert($new,$old){
    global $wpdb;
    check($wpdb->update('bookings',['live_unit'=>null,'event_type'=>$new['event_type']],['id'=>$old['id']])===1);
}
function pera_portal_booking_live(){return [];}
function user_can($agent,$cap){return $agent===8 && $cap==='pera_register_referrals';}
function reject_sales($fn) {
    try { $fn(); } catch (InvalidArgumentException $e) {return;}
    throw new Exception('Expected rejected change at '.debug_backtrace()[0]['line']);
}
$wpdb->db->exec("CREATE TABLE wp_pera_office_records(id INTEGER PRIMARY KEY, kind TEXT,owner INTEGER,subject INTEGER,state TEXT,lookup_key TEXT,payload TEXT,created INTEGER,updated INTEGER,revision INTEGER DEFAULT 1,UNIQUE(kind,lookup_key));
CREATE TABLE wp_posts(ID INTEGER PRIMARY KEY,post_type TEXT,post_status TEXT);
INSERT INTO wp_posts VALUES (11,'pera_unit','publish');
DROP TABLE bookings;
CREATE TABLE bookings(id INTEGER PRIMARY KEY,event_type TEXT,live_unit INTEGER,client_ref TEXT,list_minor INTEGER,deposit_minor INTEGER,unit_code TEXT,currency TEXT,building_id INTEGER,advisor_id INTEGER,actor_id INTEGER,created_at INTEGER,receipt_ref TEXT);
INSERT INTO bookings VALUES(1,'approved',11,'PORTAL:1',15000,2000,'A11','USD',31,7,9,1,'Deposit-1')");
$actor=9;
$agreement=pera_suite_partners(['action'=>'agreement','agent'=>8,'agency'=>'Agency A','end'=>time()+100000,'days'=>1,'commission'=>'2.5'],true);
$actor=8;
$ref=['action'=>'register','phone'=>'+905551234567','name'=>'Buyer'];
$registration=pera_suite_partners($ref,true);
reject_sales(fn()=>pera_suite_partners($ref,true));
$actor=9;
pera_suite_partners(['id'=>$registration['id'],'action'=>'approve','revision'=>1,'advisor'=>7],true);
$visit=pera_suite_reception(['advisor'=>9]+$ref,true);
$record=pera_suite_get('visit',$visit['id']);
check($record['payload']['advisor']===7 && $record['payload']['agency']==='Agency A');
pera_suite_reception(['action'=>'advance','revision'=>1]+$visit,true);
reject_sales(fn()=>pera_suite_reception(['action'=>'advance','revision'=>1]+$visit,true));
$client=pera_desk_client(1);
$move=['stage'=>'Proposal','id'=>1,'revision'=>$client['revision']];
check(!is_wp_error(pera_suite_board($move,true)));
check(is_wp_error(pera_suite_board($move,true)));
$terms=['unit'=>11,'event'=>1,'reference'=>'C1','total'=>'120','months'=>'3','rate'=>'2','first'=>'2028-01-31'];
reject_sales(fn()=>pera_suite_tx(fn()=>pera_contract_convert($terms)));
$sale=pera_suite_tx(fn()=>pera_contract_convert($terms+['reason'=>'Approved']));
$id=$sale['id'];
check(pera_desk_client(1)['stage']==='Sold' && get_post_meta(11,'status',true)==='sold');
$row=pera_suite_get('contract',$id);
check($row['payload']['commission']===240 && array_sum(array_column($row['payload']['schedule'],'amount'))===10000);
$payment=['action'=>'payment','id'=>$id,'revision'=>1,'reference'=>'R1','amount'=>'50'];
pera_suite_tx(fn()=>pera_contract_change($payment));
reject_sales(fn()=>pera_suite_tx(fn()=>pera_contract_change(['revision'=>2]+$payment)));
reject_sales(fn()=>pera_suite_tx(fn()=>pera_contract_change(['revision'=>2,'reference'=>'R2','amount'=>'1000']+$payment)));
$report=pera_performance_report('2025-01-01','2029-12-31',true);
check($report['summary']['contracts']===1 && $report['money']['USD']['balance']===5000);
pera_suite_tx(fn()=>pera_contract_change(['id'=>$id,'revision'=>2,'action'=>'cancel','reason'=>'Cancelled']));
check(get_post_meta(11,'status',true)==='available' && pera_desk_client(1)['stage']==='Proposal');
pera_suite_tx(fn()=>pera_contract_change(['id'=>$id,'revision'=>3,'action'=>'refund','amount'=>'70','reference'=>'Refund-1']));
check(pera_suite_get('contract',$id)['payload']['paid']===0);
check(!isset(pera_performance_report('2025-01-01','2029-12-31',false)['agents']));
define('PERA_PORTAL_CHANNELS',['app_secret'=>'fixture-secret']);
$request=new class {
    public $body='test';
    function get_method(){return 'POST';}
    function get_body(){return $this->body;}
    function get_header($key){return 'sha256='.hash_hmac('sha256','test','fixture-secret');}
};
check(pera_channel_verify($request));
$request->body='changed';
check(!pera_channel_verify($request));
echo "Pipeline, agency protection, reception, contracts, receipts, cancellations, reports and webhook signature checks passed.\n";
