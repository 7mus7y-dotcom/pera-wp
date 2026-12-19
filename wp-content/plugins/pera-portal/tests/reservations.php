<?php
// CLI contract test. SQLite exercises the transitions and unique constraint, not InnoDB row locking.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('ARRAY_A','ARRAY_A');
function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($key,$default=null) { return $key==='pera_portal_reservation_schema' ? '1' : $default; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function get_post($id) { return (object)['post_status'=>'publish']; }
function get_post_meta($id,$key,$single) { return $key==='floor' ? 11 : 22; }
function get_post_type($id) { return $id===11 ? 'pera_floor' : 'pera_building'; }
function get_post_status($id) { return 'publish'; }
function get_userdata($id) { return (object)['display_name'=>'Advisor ' . $id]; }
class WP_Error {
    public function __construct(public $code,public $message,public $data) {}
}
function check($value) { if (!$value) throw new Exception('Check failed on line '.debug_backtrace()[0]['line']); }
class FixtureDB {
    public $prefix='wp_', $posts='wp_posts', $postmeta='wp_postmeta', $last_error='', $insert_id, $db, $fail=false;
    public function __construct() {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec("CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT);
            INSERT INTO wp_posts VALUES (1,'pera_unit');
            CREATE TABLE wp_postmeta (post_id INTEGER,meta_key TEXT,meta_value TEXT);
            INSERT INTO wp_postmeta VALUES (1,'unit_code','A12'),(1,'price','12000.25'),(1,'currency','USD'),(1,'status','available');
            CREATE TABLE wp_pera_portal_reservations (
                id INTEGER PRIMARY KEY, live_unit INTEGER UNIQUE, unit_id INTEGER, previous_id INTEGER DEFAULT 0,
                building_id INTEGER, floor_id INTEGER, unit_code TEXT, event_type TEXT, advisor_id INTEGER, actor_id INTEGER,
                client_ref TEXT,list_minor INTEGER,currency TEXT,deposit_minor INTEGER DEFAULT 0,receipt_ref TEXT DEFAULT '',
                reason TEXT DEFAULT '',created_at INTEGER,expires_at INTEGER);");
    }
    public function query($sql) { return $this->db->exec($sql==='START TRANSACTION'?'BEGIN IMMEDIATE':$sql); }
    public function prepare($sql,$value) { return sprintf(str_replace(' FOR UPDATE','',$sql),$value); }
    public function get_var($sql) { return $this->db->query($sql)->fetchColumn(); }
    public function get_row($sql,$format) { return $this->db->query($sql)->fetch(PDO::FETCH_ASSOC); }
    public function get_results($sql,$format) { return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
    public function update($table,$values,$where) {
        $q=$this->db->prepare("UPDATE $table SET live_unit=NULL WHERE id=? AND live_unit=?");
        $q->execute(array_values($where));
        return $q->rowCount();
    }
    public function insert($table,$data) {
        if ($this->fail) return false;
        $q=$this->db->prepare("INSERT INTO $table (".implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')');
        $q->execute(array_values($data));
        $this->insert_id=$this->db->lastInsertId();
        return $q->rowCount();
    }
}
require __DIR__.'/../includes/payments.php';
require __DIR__.'/../includes/reservations/store.php';
require __DIR__.'/../includes/reservations/routes.php';
$wpdb = new FixtureDB();
$hold = ['operation'=>'hold','client_ref'=>'CRM-52','price'=>'12000.25','currency'=>'USD','unit_code'=>'A12'];
function change_booking($input,$user=7,$manager=false) { return pera_portal_booking_transaction(1,$input,$user,$manager); }
function refused($result,$status) { check($result instanceof WP_Error && $result->data['status']===$status); }
refused(change_booking(['price'=>12]+$hold),409);
refused(change_booking(['client_ref'=>'']+$hold),400);
check(change_booking($hold)===1);
refused(change_booking($hold,8),409);
check(pera_portal_booking_status(1,'available')==='reserved');
check(pera_portal_booking_status(1,'sold')==='sold');
$live=pera_portal_booking_live(22)[1];
check($live['expires_at']-$live['created_at']===86400);
check(!isset(pera_portal_booking_view($live,false,8)['client_ref']));
check(pera_portal_booking_view($live,false,7)['client_ref']==='CRM-52');
try {
    $wpdb->query('INSERT INTO wp_pera_portal_reservations(live_unit) VALUES (1)');
    check(false);
} catch (PDOException $e) { check(str_contains($e->getMessage(),'UNIQUE')); }
$approve=['operation'=>'approve','event_id'=>1,'deposit'=>'500.01','receipt_ref'=>'R12'];
$release=['operation'=>'release','event_id'=>1,'reason'=>'Withdrawn'];
refused(change_booking($approve),403);
refused(change_booking($release,8),403);
refused(change_booking(['deposit'=>'13000']+$approve,9,true),400);
refused(change_booking(['receipt_ref'=>'']+$approve,9,true),400);
$wpdb->query("UPDATE wp_postmeta SET meta_value='15000' WHERE meta_key='price'");
refused(change_booking($approve,9,true),409);
$wpdb->query("UPDATE wp_postmeta SET meta_value='12000.25' WHERE meta_key='price'");
$wpdb->fail=true;
refused(change_booking($approve,9,true),503);
$wpdb->fail=false;
check(pera_portal_booking_live()[1]['id']===1);
check(change_booking($approve,9,true)===2);
$booked=pera_portal_booking_live()[1];
check($booked['deposit_minor']===50001 && $booked['advisor_id']===7 && $booked['actor_id']===9 && !$booked['expires_at']);
refused(change_booking($release),409);
refused(change_booking(['event_id'=>2]+$release),403);
check(change_booking(['event_id'=>2]+$release,9,true)===3);
check(change_booking($hold)===4);
$wpdb->query('UPDATE wp_pera_portal_reservations SET expires_at=1 WHERE id=4');
check(!pera_portal_booking_live());
check(change_booking($hold,8)===6);
check($wpdb->get_var('SELECT event_type FROM wp_pera_portal_reservations WHERE id=5')==='expired');
check(change_booking(['event_id'=>6,'operation'=>'reject']+$release,9,true)===7);
check(change_booking($hold)===8);
check(change_booking(['event_id'=>8]+$release)===9);
$wpdb->query("UPDATE wp_postmeta SET meta_value='sold' WHERE meta_key='status'");
refused(change_booking($hold),409);
check(!pera_portal_booking_live());
echo "Reservation lifecycle, expiry, permissions, uniqueness and rollback passed.\n";
