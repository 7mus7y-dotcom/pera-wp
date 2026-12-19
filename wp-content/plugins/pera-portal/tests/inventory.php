<?php
// PHP CLI fixtures. Real cross-session locking requires staging with InnoDB.
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
function check($ok) { if (!$ok) throw new Exception('Failed at '.debug_backtrace()[0]['line']); }
function reject($fn) {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new Exception('Expected rejection at '.debug_backtrace()[0]['line']);
}
function add_action(...$args) {}
function add_filter(...$args) {}
function absint($id) {return abs((int)$id);}
function current_user_can(...$args) {return true;}
function get_current_user_id() {return 21;}
function sanitize_text_field($s) {return trim(strip_tags($s));}
function sanitize_key($s) {return strtolower($s);}
function wp_slash($v) {return $v;}
function wp_cache_delete(...$args) {}
function wp_cache_set_posts_last_changed() {}
function is_wp_error($value) {return false;}
function pera_portal_booking_live() {return $GLOBALS['live'];}
function wp_insert_post($data,$err) {
    global $wpdb;
    $wpdb->db->prepare('INSERT INTO posts(post_type,post_status) VALUES (?,?)')->execute([$data['post_type'],$data['post_status']]);
    return $wpdb->db->lastInsertId();
}
function get_post_meta($id,$key,$single) {
    global $wpdb;
    $q=$wpdb->db->prepare('SELECT meta_value FROM metadata WHERE post_id=? AND meta_key=?');
    $q->execute([$id,$key]);
    return $single ? (string)$q->fetchColumn() : $q->fetchAll(PDO::FETCH_COLUMN);
}
function update_post_meta($id,$key,$value) {
    global $wpdb;
    $wpdb->db->prepare('DELETE FROM metadata WHERE post_id=? AND meta_key=?')->execute([$id,$key]);
    return add_post_meta($id,$key,$value);
}
function add_post_meta($id,$key,$value) {
    global $wpdb;
    if ($wpdb->fail && $key==='_pera_inventory_event') return false;
    return $wpdb->db->prepare('INSERT INTO metadata VALUES(?,?,?)')->execute([$id,$key,is_array($value)?json_encode($value):$value]);
}
class InventoryDB {
    public $db,$posts='posts',$postmeta='metadata',$last_error='',$fail=false;
    function __construct() {
        $this->db=new PDO('sqlite::memory:');
        $this->db->exec("CREATE TABLE posts(ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT);
            CREATE TABLE metadata(post_id INTEGER, meta_key TEXT, meta_value TEXT);
            INSERT INTO posts VALUES(1,'pera_floor','publish')");
    }
    function prepare($sql,$id) {return str_replace(['%s','%d',' FOR UPDATE'],["'$id'",(int)$id,''],$sql);}
    function query($sql) {return $this->db->exec($sql==='START TRANSACTION'?'BEGIN':$sql);}
    function get_var($sql) {return $this->db->query($sql)->fetchColumn();}
    function get_results($sql) {return $this->db->query($sql)->fetchAll(PDO::FETCH_OBJ);}
}
require __DIR__.'/../includes/admin/units-manager-page.php';
require __DIR__.'/../includes/payments.php';
require __DIR__.'/../includes/inventory/files.php';
require __DIR__.'/../includes/inventory/stock.php';

$wpdb=new InventoryDB();
$live=[];
$file=tempnam(sys_get_temp_dir(),'portal');
try {
    file_put_contents($file,"\xEF\xBB\xBFunit_code;status;currency;price;view\nA01;available;USD;100;Park\n");
    $rows=pera_inventory_sheet(['name'=>'file.csv','tmp_name'=>$file]);
    check($rows[0]['unit_code']==='A01');
    $zip=new ZipArchive();
    check($zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true);
    $zip->addFromString('xl/sharedStrings.xml','<sst><si><t>unit_code</t></si><si><t>B02</t></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml','<worksheet xmlns="urn:test"><sheetData>
        <row><c r="A1" t="s"><v>0</v></c><c r="C1" t="inlineStr"><is><t>price</t></is></c></row>
        <row><c r="A2" t="s"><v>1</v></c><c r="C2"><v>500</v></c></row></sheetData></worksheet>');
    $zip->close();
    clearstatcache();
    $sheet=pera_inventory_sheet(['name'=>'file.xlsx','tmp_name'=>$file]);
    check($sheet===[['unit_code'=>'B02','price'=>'500']]);
} finally {unlink($file);}
[$svg,$ids]=pera_inventory_svg('<svg viewBox="0 0 50 30"><script>no</script><path id="A01" d="M0 0" onclick="bad" fill="url(remote)"/></svg>');
check($ids===['A01'] && !preg_match('/script|bad|remote/',$svg));
reject(fn()=>pera_inventory_svg('<!DOCTYPE svg><svg/>'));
reject(fn()=>pera_inventory_svg('<svg viewBox="0 0 5 5"><g id="a"/><g id="a"/></svg>'));
reject(fn()=>pera_inventory_changes(1,[$rows[0],$rows[0]],[],false));
reject(fn()=>pera_inventory_changes(1,[['price'=>'-1']+$rows[0]],[],false));
reject(fn()=>pera_inventory_changes(1,[['floor_id'=>2]+$rows[0]],[],false));
$preview=pera_inventory_changes(1,$rows,[],false);
check(pera_inventory_commit(1,array_column($preview,'after'))===['saved'=>1]);
reject(fn()=>pera_inventory_commit(1,array_column($preview,'after')));
$units=pera_inventory_units(1);
reject(fn()=>pera_inventory_changes(1,[['unit_id'=>0]+$rows[0]],$units,false));
check($units[2]['price']==='100' && $units[2]['view']==='Park');
$change=pera_inventory_changes(1,[['unit_code'=>'A01','price'=>'95']],$units,false)[0]['after'];
check($change['view']==='Park');
$live=[2=>['event'=>'held']];
reject(fn()=>pera_inventory_commit(1,[$change]));
$live=[];
$wpdb->fail=true;
try {pera_inventory_commit(1,[$change]);check(false);} catch (RuntimeException $e) {}
check(pera_inventory_units(1)[2]['price']==='100');
$wpdb->fail=false;
check(pera_inventory_commit(1,[$change])===['saved'=>1]);
check(count(get_post_meta(2,'_pera_inventory_event',false))===2);
reject(fn()=>pera_inventory_commit(1,[$change]));
echo "Inventory files, preview, holds, rollback, audit and stale edits passed.\n";
