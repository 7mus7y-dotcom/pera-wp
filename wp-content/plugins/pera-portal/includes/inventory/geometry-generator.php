<?php
defined('ABSPATH') || exit;

// The generator reads selection geometry, never executes or serves SVG markup.
// Any ambiguous unit outline makes its whole floor ineligible for generation.
function pera_geometry_tokens($text)
{
    if (!is_string($text) || strlen($text)>32768) throw new InvalidArgumentException('Outline is too complex.');
    preg_match_all('/[a-zA-Z]|[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/', $text,$matches,PREG_OFFSET_CAPTURE);
    $tokens=[]; $end=0;
    foreach ($matches[0] as [$token,$start]) {
        if (preg_match('/[^\s,]/',substr($text,$end,$start-$end))) throw new InvalidArgumentException('Invalid SVG coordinates.');
        $tokens[]=$token; $end=$start+strlen($token);
    }
    if (preg_match('/[^\s,]/',substr($text,$end))) throw new InvalidArgumentException('Invalid SVG coordinates.');
    return $tokens;
}

function pera_geometry_coordinate($value)
{
    if (!is_numeric($value) || !is_finite((float)$value) || abs((float)$value)>10000000) {
        throw new InvalidArgumentException('Invalid SVG coordinate.');
    }
    return (float)$value;
}

// Closed single-ring paths: straight commands only. Do not turn curves,
// separate subpaths, open paths or interior holes into invented polygons.
function pera_geometry_path($d)
{
    $tokens=pera_geometry_tokens($d); $i=0; $cmd=''; $x=$y=0.; $points=[]; $closed=false;
    $read=static function () use (&$i,$tokens) {return pera_geometry_coordinate($tokens[$i++] ?? null);};
    while ($i<count($tokens)) {
        if (ctype_alpha($tokens[$i])) $cmd=$tokens[$i++];
        if ($closed || !in_array(strtoupper($cmd),['M','L','H','V','Z'],true)) throw new InvalidArgumentException('Use one closed straight-line path per apartment.');
        $op=strtoupper($cmd); $relative=$cmd!==$op;
        if ($op==='Z') {
            if (!$points || $i!==count($tokens)) throw new InvalidArgumentException('Use one closed outline per apartment.');
            $closed=true; break;
        }
        if (!$points && $op!=='M' || $points && $op==='M') throw new InvalidArgumentException('Use one closed outline per apartment.');
        if ($op==='M' || $op==='L') {
            $a=$read(); $b=$read();
            $x=$relative?$x+$a:$a; $y=$relative?$y+$b:$b;
            if ($op==='M') $cmd=$relative?'l':'L';
        } elseif ($op==='H') {
            $a=$read(); $x=$relative?$x+$a:$a;
        } else {
            $a=$read(); $y=$relative?$y+$a:$a;
        }
        $points[]=[$x,$y];
        if (count($points)>257) throw new InvalidArgumentException('Outline exceeds 256 vertices.');
    }
    if (!$closed) throw new InvalidArgumentException('Apartment path is not closed.');
    return $points;
}

// SVG affine matrices [a,b,c,d,e,f], composed in SVG list order.
function pera_geometry_multiply($a,$b)
{
    return [$a[0]*$b[0]+$a[2]*$b[1],$a[1]*$b[0]+$a[3]*$b[1],
        $a[0]*$b[2]+$a[2]*$b[3],$a[1]*$b[2]+$a[3]*$b[3],
        $a[0]*$b[4]+$a[2]*$b[5]+$a[4],$a[1]*$b[4]+$a[3]*$b[5]+$a[5]];
}

function pera_geometry_transform($text)
{
    $out=[1,0,0,1,0,0];
    if (trim($text)==='') return $out;
    if (strlen($text)>2048) throw new InvalidArgumentException('Transform is too complex.');
    preg_match_all('/([a-zA-Z]+)\s*\(([^()]*)\)/',$text,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
    $end=0;
    foreach ($matches as $part) {
        if (preg_match('/[^\s,]/',substr($text,$end,$part[0][1]-$end))) throw new InvalidArgumentException('Unsupported SVG transform.');
        $name=$part[1][0]; $v=array_map('pera_geometry_coordinate',pera_geometry_tokens($part[2][0])); $n=count($v);
        if ($name==='matrix' && $n===6) $m=$v;
        elseif ($name==='translate' && ($n===1 || $n===2)) $m=[1,0,0,1,$v[0],$v[1]??0];
        elseif ($name==='scale' && ($n===1 || $n===2)) $m=[$v[0],0,0,$v[1]??$v[0],0,0];
        elseif ($name==='rotate' && ($n===1 || $n===3)) {
            $r=deg2rad($v[0]); $c=cos($r); $s=sin($r);
            $m=[$c,$s,-$s,$c,0,0];
            if ($n===3) $m=pera_geometry_multiply([1,0,0,1,$v[1],$v[2]],pera_geometry_multiply($m,[1,0,0,1,-$v[1],-$v[2]]));
        } else throw new InvalidArgumentException('Unsupported SVG transform. Flatten it before generating.');
        $out=pera_geometry_multiply($out,$m);
        $end=$part[0][1]+strlen($part[0][0]);
    }
    if (!$matches || preg_match('/[^\s,]/',substr($text,$end))) throw new InvalidArgumentException('Unsupported SVG transform.');
    return $out;
}

function pera_geometry_cross($a,$b,$c)
{
    return ($b[0]-$a[0])*($c[1]-$a[1])-($b[1]-$a[1])*($c[0]-$a[0]);
}

function pera_geometry_on_segment($a,$b,$p)
{
    return abs(pera_geometry_cross($a,$b,$p))<1e-8 &&
        $p[0]>=min($a[0],$b[0])-1e-8 && $p[0]<=max($a[0],$b[0])+1e-8 &&
        $p[1]>=min($a[1],$b[1])-1e-8 && $p[1]<=max($a[1],$b[1])+1e-8;
}

function pera_geometry_intersects($a,$b,$c,$d)
{
    $p=pera_geometry_cross($a,$b,$c); $q=pera_geometry_cross($a,$b,$d);
    $r=pera_geometry_cross($c,$d,$a); $s=pera_geometry_cross($c,$d,$b);
    if ((($p>0 && $q<0)||($p<0 && $q>0)) && (($r>0 && $s<0)||($r<0 && $s>0))) return true;
    return pera_geometry_on_segment($a,$b,$c)||pera_geometry_on_segment($a,$b,$d)||
        pera_geometry_on_segment($c,$d,$a)||pera_geometry_on_segment($c,$d,$b);
}

function pera_geometry_ring($points)
{
    $same=static function ($a,$b) {return hypot($a[0]-$b[0],$a[1]-$b[1])<1e-8;};
    if (count($points)>1 && $same($points[0],end($points))) array_pop($points);
    $n=count($points);
    if ($n<3 || $n>256) throw new InvalidArgumentException('Use 3–256 outline vertices.');
    $area=0.;
    for ($i=0;$i<$n;$i++) {
        $a=$points[$i]; $b=$points[($i+1)%$n];
        foreach ($a as $v) pera_geometry_coordinate($v);
        if ($same($a,$b)) throw new InvalidArgumentException('Outline has a repeated vertex.');
        $area+=$a[0]*$b[1]-$b[0]*$a[1];
        for ($j=$i+2;$j<$n;$j++) {
            if ($i===0 && $j===$n-1) continue;
            if (pera_geometry_intersects($a,$b,$points[$j],$points[($j+1)%$n])) throw new InvalidArgumentException('Outline crosses itself.');
        }
    }
    if (abs($area)<1e-8) throw new InvalidArgumentException('Outline has no area.');
    return $points;
}

function pera_geometry_shape(DOMElement $shape)
{
    if ($shape->localName==='g') {
        $shapes=[];
        foreach ($shape->getElementsByTagName('*') as $child) {
            if (in_array($child->localName,['path','polygon','rect','polyline','circle','ellipse','use','image'],true)) $shapes[]=$child;
        }
        if (count($shapes)!==1) throw new InvalidArgumentException('Unit group must contain exactly one selectable outline.');
        $shape=$shapes[0];
    }
    if ($shape->localName==='path') $points=pera_geometry_path($shape->getAttribute('d'));
    elseif ($shape->localName==='polygon') {
        $v=array_map('pera_geometry_coordinate',pera_geometry_tokens($shape->getAttribute('points')));
        if (count($v)%2) throw new InvalidArgumentException('Invalid polygon coordinates.');
        $points=array_chunk($v,2);
    } elseif ($shape->localName==='rect') {
        if ((float)$shape->getAttribute('rx') || (float)$shape->getAttribute('ry')) throw new InvalidArgumentException('Rounded rectangles must be converted to polygons.');
        $x=pera_geometry_coordinate($shape->getAttribute('x')?:'0'); $y=pera_geometry_coordinate($shape->getAttribute('y')?:'0');
        $w=pera_geometry_coordinate($shape->getAttribute('width')); $h=pera_geometry_coordinate($shape->getAttribute('height'));
        if ($w<=0 || $h<=0) throw new InvalidArgumentException('Invalid rectangle size.');
        $points=[[$x,$y],[$x+$w,$y],[$x+$w,$y+$h],[$x,$y+$h]];
    } else throw new InvalidArgumentException('Use polygons, rectangles or closed straight-line paths.');
    $matrix=[1,0,0,1,0,0];
    for ($node=$shape;$node instanceof DOMElement;$node=$node->parentNode) {
        if (!in_array($node->localName,['path','polygon','rect','g','svg'],true) ||
            ($node->localName==='svg' && $node->parentNode instanceof DOMElement) ||
            preg_match('/(?:transform|clip-path|mask|display\s*:\s*none|visibility\s*:\s*hidden)/i',$node->getAttribute('style')) ||
            $node->hasAttribute('clip-path') || $node->hasAttribute('mask') ||
            $node->getAttribute('display')==='none' || $node->getAttribute('visibility')==='hidden') {
            throw new InvalidArgumentException('Flatten clipped, hidden, nested or styled geometry first.');
        }
        $matrix=pera_geometry_multiply(pera_geometry_transform($node->getAttribute('transform')),$matrix);
    }
    return pera_geometry_ring(array_map(static function ($p) use ($matrix) {
        [$x,$y]=$p;
        return [$matrix[0]*$x+$matrix[2]*$y+$matrix[4],$matrix[1]*$x+$matrix[3]*$y+$matrix[5]];
    },$points));
}

function pera_geometry_hull($points)
{
    usort($points,static function ($a,$b) {return ($a[0]<=>$b[0]) ?: ($a[1]<=>$b[1]);});
    $half=static function ($rows) {
        $out=[];
        foreach ($rows as $p) {
            while (count($out)>=2 && pera_geometry_cross($out[count($out)-2],end($out),$p)<=0) array_pop($out);
            $out[]=$p;
        }
        array_pop($out);
        return $out;
    };
    return pera_geometry_ring(array_merge($half($points),$half(array_reverse($points))));
}

// Floor envelopes use selectable unit footprints, not a claimed architectural perimeter.
function pera_geometry_floor_shapes($svg,$units)
{
    $doc=pera_inventory_xml($svg);
    if ($doc->documentElement->localName!=='svg') throw new InvalidArgumentException('Expected an SVG floor drawing.');
    $nodes=[];
    foreach ($doc->getElementsByTagName('*') as $node) {
        if (!$node->hasAttribute('id')) continue;
        $key=$node->getAttribute('id');
        $nodes[$key][]=$node;
    }
    $polygons=[]; $seen=[]; $all=[];
    foreach ($units as $unit) {
        $code=$unit['code'];
        if ($code==='' || isset($seen[$code]) || count($nodes[$code]??[])!==1) throw new InvalidArgumentException('Missing or duplicate apartment outline: '.$code);
        $seen[$code]=true;
        try {$ring=pera_geometry_shape($nodes[$code][0]);}
        catch (InvalidArgumentException $e) {throw new InvalidArgumentException($code.': '.$e->getMessage());}
        $polygons[]=['id'=>$unit['id'],'outline'=>$ring,'facades'=>[]];
        foreach ($ring as $point) $all[]=$point;
    }
    if (!$all) throw new InvalidArgumentException('No apartment outlines.');
    // A convex envelope is deliberate: it never invents an apartment and is
    // labelled approximate. Selection plans often omit corridors and cores.
    return ['outline'=>pera_geometry_hull($all),'units'=>$polygons];
}

function pera_geometry_scale_floor($shapes,$width,$dx,$dz)
{
    $x=array_column($shapes['outline'],0); $z=array_column($shapes['outline'],1);
    $span=max($x)-min($x);
    if ($span<=0) throw new InvalidArgumentException('Floor drawing has no width.');
    $scale=$width/$span; $origin=(max($x)+min($x))/2; $top=min($z);
    $convert=static function ($ring) use ($scale,$origin,$top,$dx,$dz) {
        $points=array_map(static function ($p) use ($scale,$origin,$top,$dx,$dz) {
            return [round(($p[0]-$origin)*$scale+$dx,5),round(($p[1]-$top)*$scale+$dz,5)];
        },$ring);
        return pera_portal_model_outline(pera_geometry_ring($points));
    };
    $shapes['outline']=$convert($shapes['outline']);
    foreach ($shapes['units'] as &$unit) $unit['outline']=$convert($unit['outline']);
    unset($unit);
    return $shapes;
}

function pera_geometry_local_svg($floor)
{
    $asset=pera_portal_rest_get_floor_svg_asset($floor);
    if (isset($asset['markup']) && is_string($asset['markup']) && $asset['markup']!=='') {
        if (strlen($asset['markup'])>2097152) throw new InvalidArgumentException('Drawing exceeds 2 MB.');
        return $asset['markup'];
    }
    $uploads=wp_get_upload_dir(); $root=realpath($uploads['basedir']);
    $path=!empty($asset['path']) ? realpath($asset['path']) : false;
    if (!$root || !$path || !str_starts_with($path,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) ||
        !is_file($path) || !is_readable($path) || strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='svg') {
        throw new InvalidArgumentException('No local SVG drawing is available.');
    }
    if (filesize($path)>2097152) throw new InvalidArgumentException('Drawing exceeds 2 MB.');
    $svg=file_get_contents($path,false,null,0,2097153);
    if (!$svg || strlen($svg)>2097152) throw new InvalidArgumentException('Cannot read drawing.');
    return $svg;
}

function pera_geometry_settings($input)
{
    if (!is_array($input)) throw new InvalidArgumentException('Invalid model settings.');
    $width=pera_portal_model_number($input['width']??null,1,300);
    $height=pera_portal_model_number($input['height']??null,1,20);
    $overrides=$input['floors']??[];
    if (!is_array($overrides) || count($overrides)>60) throw new InvalidArgumentException('Invalid floor adjustments.');
    $clean=[];
    foreach ($overrides as $id=>$row) {
        if (!is_int($id) || $id<1 || !is_array($row)) throw new InvalidArgumentException('Invalid floor adjustment.');
        $clean[$id]=[
            'width'=>pera_portal_model_number($row['width']??$width,1,300),
            'x'=>pera_portal_model_number($row['x']??0,-500,500),
            'z'=>pera_portal_model_number($row['z']??0,-500,500),
        ];
    }
    return ['width'=>$width,'height'=>$height,'floors'=>$clean];
}

function pera_geometry_build_preview($building,$input)
{
    pera_inventory_require($building,'pera_building');
    $settings=pera_geometry_settings($input);
    $rows=get_posts(['post_type'=>'pera_floor','post_status'=>'publish','numberposts'=>61,'orderby'=>'ID','order'=>'ASC',
        'meta_key'=>'building','meta_value'=>(string)$building,'suppress_filters'=>true]);
    if (count($rows)>60) throw new InvalidArgumentException('Generator supports up to 60 floors.');
    $known=array_map(static function ($post) {return (int)$post->ID;},$rows);
    if (array_diff(array_keys($settings['floors']),$known)) throw new InvalidArgumentException('Floor adjustments include an unrelated floor.');
    $floors=[]; $coverage=[]; $levels=[]; $fingerprint=[]; $count=0; $bytes=0;
    foreach ($rows as $post) {
        $id=(int)$post->ID;
        pera_inventory_require($id,'pera_floor');
        if ((int)get_post_meta($id,'building',true)!==$building) throw new InvalidArgumentException('Floor unavailable.');
        $number=get_post_meta($id,'floor_number',true);
        $children=get_posts(['post_type'=>'pera_unit','post_status'=>'publish','numberposts'=>501,'orderby'=>'ID','order'=>'ASC',
            'meta_key'=>'floor','meta_value'=>(string)$id,'suppress_filters'=>true]);
        if (count($children)>500) throw new InvalidArgumentException('A floor exceeds 500 apartments.');
        $units=[];
        foreach ($children as $child) {
            $uid=(int)$child->ID;
            pera_inventory_require($uid,'pera_unit');
            if ((int)get_post_meta($uid,'floor',true)!==$id) throw new InvalidArgumentException('Apartment unavailable.');
            $units[]=['id'=>$uid,'code'=>(string)get_post_meta($uid,'unit_code',true)];
        }
        $count+=count($units);
        if ($count>1000) throw new InvalidArgumentException('Generator supports up to 1,000 apartments per building.');
        $row=['id'=>$id,'name'=>$post->post_title,'number'=>(string)$number,'count'=>count($units),'units'=>$units,'mapped'=>false,'reason'=>''];
        $signature=[$id,$number,$units];
        try {
            if (!$units) throw new InvalidArgumentException('No published apartments.');
            if (!is_string($number) || !preg_match('/^-?[0-9]+$/D',$number)) throw new InvalidArgumentException('A numeric floor level is required.');
            $base=(int)$number*$settings['height'];
            if ($base < -250 || $base > 1000) throw new InvalidArgumentException('Floor elevation exceeds the geometry limits; check its level or storey height.');
            $svg=pera_geometry_local_svg($id);
            $bytes+=strlen($svg);
            if ($bytes>12582912) throw new RuntimeException('Drawing aggregate exceeds generator limit.');
            $signature[]=hash('sha256',$svg);
            $shape=pera_geometry_floor_shapes($svg,$units);
            $opt=$settings['floors'][$id]??['width'=>$settings['width'],'x'=>0,'z'=>0];
            $shape=pera_geometry_scale_floor($shape,$opt['width'],$opt['x'],$opt['z']);
            if (isset($levels[(int)$number])) throw new InvalidArgumentException('Duplicate numeric floor level; correct the inventory first.');
            $levels[(int)$number]=$id;
            $floors[]=['id'=>$id,'base'=>$base,'height'=>$settings['height']]+$shape;
            $row['mapped']=true;
        } catch (InvalidArgumentException $e) {
            $row['reason']=$e->getMessage();
        }
        $coverage[]=$row;
        $fingerprint[]=$signature;
    }
    usort($floors,static function ($a,$b) {return $a['base']<=>$b['base'];});
    // A duplicate published level is ambiguous, even if one drawing cannot be parsed.
    $numeric=[];
    foreach ($coverage as $row) {
        if (!$row['count'] || !preg_match('/^-?[0-9]+$/D',$row['number'])) continue;
        $level=(int)$row['number'];
        if (isset($numeric[$level])) throw new InvalidArgumentException('Multiple populated floors share level '.$level.'. Correct the floor numbers first.');
        $numeric[$level]=true;
    }
    $model=$floors ? pera_portal_validate_model($building,wp_json_encode(['source'=>'schematic','latitude'=>41.08,'floors'=>$floors,'surroundings'=>[]])) : null;
    if ($model && strlen(wp_json_encode($model,JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))>1000000) throw new InvalidArgumentException('Generated JSON exceeds 1 MB.');
    $previous=(string)get_post_meta($building,'_pera_architecture',true);
    $version=hash('sha256',wp_json_encode([$building,$settings,$fingerprint,$coverage,$model,hash('sha256',$previous)]));
    return ['model'=>$model,'coverage'=>$coverage,'existing_model'=>$previous!=='','version'=>$version];
}

function pera_geometry_save_preview($building,$input,$version,$confirmed)
{
    if ($confirmed!==true || !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D',$version)) throw new InvalidArgumentException('Review and confirm the generated preview first.');
    global $wpdb;
    if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException('Storage unavailable.');
    try {
        $locked=$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_building' AND post_status='publish' FOR UPDATE",$building));
        if (!$locked || $wpdb->last_error) throw new InvalidArgumentException('Building unavailable.');
        clean_post_cache($building);
        $preview=pera_geometry_build_preview($building,$input);
        if (!$preview['model'] || !hash_equals($preview['version'],$version)) throw new InvalidArgumentException('Inventory, settings or saved geometry changed. Generate a new preview.');
        $previous=(string)get_post_meta($building,'_pera_architecture',true);
        $json=wp_json_encode($preview['model'],JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (strlen($json)>1000000) throw new InvalidArgumentException('Generated JSON exceeds 1 MB.');
        pera_inventory_meta($building,'_pera_architecture',$json);
        pera_inventory_log($building,'Generate schematic geometry',['hash'=>hash('sha256',$previous)],['hash'=>hash('sha256',$json)]);
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException('Could not commit geometry.');
        return ['saved'=>1];
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw $e;
    } finally {
        clean_post_cache($building);
        wp_cache_delete($building,'post_meta');
    }
}
