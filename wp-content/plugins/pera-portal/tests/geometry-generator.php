<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
function check($ok) { if (!$ok) throw new Exception('Failed at '.debug_backtrace()[0]['line']); }
function reject($fn,$message='') {
    try { $fn(); } catch (InvalidArgumentException $e) {
        if ($message && !str_contains($e->getMessage(),$message)) throw $e;
        return;
    }
    throw new Exception('Expected rejection at '.debug_backtrace()[0]['line']);
}
function add_action(...$args) {}
function add_filter(...$args) {}
function absint($n) {return abs((int)$n);}
function wp_json_encode($value,$flags=0) {return json_encode($value,$flags);}
function sanitize_text_field($value) {return trim(strip_tags($value));}
function get_post_type($id) {return $GLOBALS['posts'][$id]['type']??false;}
function get_post_status($id) {return $GLOBALS['posts'][$id]['status']??false;}
function get_post_meta($id,$key,$single=true) {return $GLOBALS['meta'][$id][$key]??'';}
function current_user_can($cap,$id=0) {return !in_array($id,$GLOBALS['denied']??[],true);}
function clean_post_cache($id) {}
function wp_cache_delete(...$args) {}
function get_posts($query) {
    $out=[];
    foreach ($GLOBALS['posts'] as $id=>$post) {
        if ($post['type']!==$query['post_type'] || $post['status']!==$query['post_status'] ||
            get_post_meta($id,$query['meta_key'])!==$query['meta_value']) continue;
        $out[]=(object)['ID'=>$id,'post_title'=>$post['name']];
    }
    return array_slice($out,0,$query['numberposts']);
}
function pera_portal_rest_get_floor_svg_asset($id) {return $GLOBALS['drawings'][$id]??[];}
function wp_get_upload_dir() {return ['basedir'=>sys_get_temp_dir()];}
function pera_inventory_meta($id,$key,$value) {$GLOBALS['meta'][$id][$key]=$value;}
function pera_inventory_log($id,$action,$before,$after) {
    if (!empty($GLOBALS['audit_fail'])) throw new RuntimeException('Audit failed.');
    $GLOBALS['events'][]=[$id,$action,$before,$after];
}
class GeneratorDB {
    public $posts='posts',$last_error='',$snapshot;
    function prepare($sql,$id) {return (int)$id;}
    function get_var($id) {return get_post_type($id)==='pera_building' && get_post_status($id)==='publish' ? $id : null;}
    function query($sql) {
        if ($sql==='START TRANSACTION') $this->snapshot=[$GLOBALS['meta'],$GLOBALS['events']];
        if ($sql==='ROLLBACK') [$GLOBALS['meta'],$GLOBALS['events']]=$this->snapshot;
        return true;
    }
}
require __DIR__.'/../includes/inventory/files.php';
require __DIR__.'/../includes/architecture.php';
require __DIR__.'/../includes/inventory/api.php';
require __DIR__.'/../includes/inventory/geometry-generator.php';

check(pera_geometry_path('M0,0 H8 v4 h-8 z')===[[0.,0.],[8.,0.],[8.,4.],[0.,4.]]);
check(pera_geometry_path('m -1e1 -2 l 4 0 0 2 -4 0 z')===[[-10.,-2.],[-6.,-2.],[-6.,0.],[-10.,0.]]);
foreach (['M0 0 L5 0 L5 5','M0 0 C1 2 3 4 5 6 Z','M0 0 L1 2 M3 4 Z','M0 0 L?5 6 Z','M0 0 L1 Z'] as $path) reject(fn()=>pera_geometry_path($path));
reject(fn()=>pera_geometry_ring([[0,0],[5,5],[0,5],[5,0]]),'crosses');
$shape=pera_geometry_floor_shapes('<svg viewBox="0 0 20 20"><g transform="translate(2,3)"><rect id="ARZU-001" width="3" height="4"/></g><polygon id="ARZU-002" points="5,1 10,1 10,4 5,4"/></svg>',
    [['id'=>21,'code'=>'ARZU-001'],['id'=>22,'code'=>'ARZU-002']]);
check($shape['units'][0]['outline']===[[2.,3.],[5.,3.],[5.,7.],[2.,7.]]);
check($shape['units'][1]['id']===22);
$scaled=pera_geometry_scale_floor($shape,20,3,-2);
check(abs(max(array_column($scaled['outline'],0))-min(array_column($scaled['outline'],0))-20)<.001);
check(min(array_column($scaled['outline'],1))===-2.);
reject(fn()=>pera_geometry_floor_shapes('<svg><rect id="A" width="3" height="4"/><rect id="A" width="3" height="4"/></svg>',[['id'=>1,'code'=>'A']]),'duplicate');
reject(fn()=>pera_geometry_floor_shapes('<svg><g id="A"><rect width="3" height="4"/><rect width="3" height="4"/></g></svg>',[['id'=>1,'code'=>'A']]),'exactly one');
reject(fn()=>pera_geometry_floor_shapes('<svg><g transform="matrix(0 0 0 0 0 0)"><rect id="A" width="3" height="4"/></g></svg>',[['id'=>1,'code'=>'A']]));
reject(fn()=>pera_geometry_floor_shapes('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>',[['id'=>1,'code'=>'A']]));
$matrix=pera_geometry_transform('translate(10,20) scale(2) rotate(90)');
check(abs($matrix[1]-2)<1e-8 && abs($matrix[2]+2)<1e-8 && $matrix[4]===10. && $matrix[5]===20.);

$posts=[
    12=>['type'=>'pera_building','status'=>'publish','name'=>'Arzu fixture'],
    13=>['type'=>'pera_building','status'=>'publish','name'=>'Other'],
    31=>['type'=>'pera_floor','status'=>'publish','name'=>'Ground'],
    32=>['type'=>'pera_floor','status'=>'publish','name'=>'First'],
    33=>['type'=>'pera_floor','status'=>'publish','name'=>'Third'],
    34=>['type'=>'pera_floor','status'=>'publish','name'=>'Other floor'],
    35=>['type'=>'pera_floor','status'=>'draft','name'=>'Draft'],
    41=>['type'=>'pera_unit','status'=>'publish','name'=>'A'],
    42=>['type'=>'pera_unit','status'=>'publish','name'=>'B'],
    43=>['type'=>'pera_unit','status'=>'publish','name'=>'C'],
    44=>['type'=>'pera_unit','status'=>'draft','name'=>'Not live'],
    45=>['type'=>'pera_unit','status'=>'publish','name'=>'Other'],
];
$meta=[
    31=>['building'=>'12','floor_number'=>'0'],32=>['building'=>'12','floor_number'=>'1'],
    33=>['building'=>'12','floor_number'=>'3'],34=>['building'=>'13','floor_number'=>'0'],
    35=>['building'=>'12','floor_number'=>'2'],
    41=>['floor'=>'31','unit_code'=>'A'],42=>['floor'=>'31','unit_code'=>'B'],
    43=>['floor'=>'33','unit_code'=>'C'],44=>['floor'=>'31','unit_code'=>'D'],45=>['floor'=>'34','unit_code'=>'E'],
];
$drawings=[
    31=>['markup'=>'<svg viewBox="0 0 20 20"><path id="A" d="M0 0 H10 V10 H0 Z"/><polygon id="B" points="10,0 20,0 20,10 10,10"/></svg>'],
    33=>['markup'=>'<svg viewBox="0 0 20 20"><rect id="C" width="20" height="10"/></svg>'],
];
$events=[]; $wpdb=new GeneratorDB();
$settings=['width'=>20,'height'=>3.2,'floors'=>[33=>['width'=>15,'x'=>1,'z'=>2]]];
$preview=pera_geometry_build_preview(12,$settings);
check($preview['model']['source']==='schematic' && array_column($preview['model']['floors'],'id')===[31,33]);
check($preview['model']['floors'][1]['base']==3*3.2);
check($preview['model']['floors'][1]['units'][0]['id']===43);
check($preview['coverage'][1]['mapped']===false && str_contains($preview['coverage'][1]['reason'],'No published'));
check(get_post_meta(12,'_pera_architecture')==='' && !$events);
check($preview['version']===pera_geometry_build_preview(12,$settings)['version']);
reject(fn()=>pera_geometry_save_preview(12,$settings,$preview['version'],false),'confirm');
$drawings[33]['markup']=str_replace('width="20"','width="19"',$drawings[33]['markup']);
reject(fn()=>pera_geometry_save_preview(12,$settings,$preview['version'],true),'changed');
check(get_post_meta(12,'_pera_architecture')==='' && !$events);
$preview=pera_geometry_build_preview(12,$settings);
$denied=[43];
reject(fn()=>pera_geometry_build_preview(12,$settings),'unavailable');
$denied=[12];
reject(fn()=>pera_geometry_build_preview(12,$settings),'unavailable');
$denied=[];
reject(fn()=>pera_geometry_build_preview(12,['width'=>20,'height'=>3.2,'floors'=>[34=>[]]]),'unrelated');
$meta[33]['floor_number']='0';
reject(fn()=>pera_geometry_build_preview(12,$settings),'share level');
$meta[33]['floor_number']='3';
$preview=pera_geometry_build_preview(12,$settings);
$audit_fail=true;
try {pera_geometry_save_preview(12,$settings,$preview['version'],true);check(false);} catch (RuntimeException $e) {check($e->getMessage()==='Audit failed.');}
check(get_post_meta(12,'_pera_architecture')==='' && !$events);
$audit_fail=false;
check(pera_geometry_save_preview(12,$settings,$preview['version'],true)===['saved'=>1]);
check(count($events)===1 && json_decode(get_post_meta(12,'_pera_architecture'),true)['source']==='schematic');
reject(fn()=>pera_geometry_save_preview(12,$settings,$preview['version'],true),'changed');
$drawings[31]['markup']='<svg><rect id="A" width="1" height="1"/></svg>';
$partial=pera_geometry_build_preview(12,$settings);
check($partial['coverage'][0]['mapped']===false && str_contains($partial['coverage'][0]['reason'],'B'));
check(array_column($partial['model']['floors'],'id')===[33] && $partial['existing_model']);
echo "Plan-derived geometry parser, transforms, building scope, coverage, stale preview and save rollback passed.\n";
