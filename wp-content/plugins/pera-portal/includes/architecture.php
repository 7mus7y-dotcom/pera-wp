<?php
defined('ABSPATH') || exit;

function pera_portal_model_number($value, $min, $max)
{
    if ((!is_float($value) && !is_int($value)) || !is_finite($value) || $value < $min || $value > $max) {
        throw new InvalidArgumentException('Expected a number between ' . $min . ' and ' . $max . '.');
    }
    return $value;
}

function pera_portal_model_list($data, $min, $max)
{
    if (!is_array($data) || !array_is_list($data) || count($data)<$min || count($data)>$max) {
        throw new InvalidArgumentException('Expected a list with ' . $min . ' to ' . $max . ' elements.');
    }
    return $data;
}

function pera_portal_model_outline($points)
{
    $points = pera_portal_model_list($points,3,256);
    foreach ($points as $point) {
        foreach (pera_portal_model_list($point,2,2) as $coordinate) {
            pera_portal_model_number($coordinate,-2000,2000);
        }
    }
    $area = 0;
    foreach ($points as $index => [$x,$z]) {
        [$nx,$nz] = $points[($index+1)%count($points)];
        if (hypot($nx-$x,$nz-$z)<0.001) throw new InvalidArgumentException('Remove repeated outline vertices, including the closing point.');
        $area += $x*$nz - $nx*$z;
    }
    if (abs($area)<0.02) throw new InvalidArgumentException('A footprint has no usable area.');
    return $points;
}

function pera_portal_model_volume($row)
{
    return [
        'base'=>pera_portal_model_number($row['base'] ?? null,-250,1000),
        'height'=>pera_portal_model_number($row['height'] ?? null,0.1,1000),
        'outline'=>pera_portal_model_outline($row['outline'] ?? null),
    ];
}

function pera_portal_validate_model($building, $json)
{
    if (strlen($json)>1000000) throw new InvalidArgumentException('The geometry file exceeds 1 MB.');
    $raw = json_decode($json,true,32,JSON_THROW_ON_ERROR);
    $source = $raw['source'] ?? 'imported';
    if (!in_array($source,['imported','schematic'],true)) throw new InvalidArgumentException('Unknown geometry source.');
    $model = [
        'source'=>$source,
        'latitude'=>pera_portal_model_number($raw['latitude'] ?? null,-89.99,89.99),
        'floors'=>[], 'surroundings'=>[],
    ];
    $seen = [];
    foreach (pera_portal_model_list($raw['floors'] ?? null,1,200) as $floor) {
        $fid = pera_portal_model_number($floor['id'] ?? null,1,PHP_INT_MAX);
        if (!is_int($fid) || isset($seen[$fid]) || get_post_type($fid)!=='pera_floor' ||
            (int) get_post_meta($fid,'building',true)!==$building) {
            throw new InvalidArgumentException('Invalid, duplicate or unrelated floor ' . $fid . '.');
        }
        $seen[$fid] = true;
        $level = pera_portal_model_volume($floor) + ['id'=>$fid,'units'=>[]];
        foreach (pera_portal_model_list($floor['units'] ?? [],0,500) as $unit) {
            $uid = pera_portal_model_number($unit['id'] ?? null,1,PHP_INT_MAX);
            if (!is_int($uid) || isset($seen[$uid]) || get_post_type($uid)!=='pera_unit' ||
                (int) get_post_meta($uid,'floor',true)!==$fid) {
                throw new InvalidArgumentException('Invalid, duplicate or unrelated apartment ' . $uid . '.');
            }
            $seen[$uid] = true;
            $outline = pera_portal_model_outline($unit['outline'] ?? null);
            $facades = pera_portal_model_list($unit['facades'] ?? [],0,count($outline));
            if ($source==='schematic' && $facades) throw new InvalidArgumentException('Schematic geometry cannot specify sunlight facade samples.');
            foreach ($facades as $edge) {
                if (!is_int($edge) || !isset($outline[$edge])) throw new InvalidArgumentException('Invalid window edge on apartment ' . $uid . '.');
            }
            $tour = $unit['tour'] ?? '';
            if (!is_string($tour) || ($tour!=='' && (!filter_var($tour,FILTER_VALIDATE_URL) || !str_starts_with($tour,'https://')))) {
                throw new InvalidArgumentException('Tour links must use HTTPS.');
            }
            $photo = $unit['photo_id'] ?? 0;
            if (!is_int($photo) || ($photo && !wp_attachment_is_image($photo))) throw new InvalidArgumentException('Invalid view image on apartment ' . $uid . '.');
            $rooms = [];
            foreach (pera_portal_model_list($unit['rooms'] ?? [],0,80) as $room) {
                $label = is_string($room['label'] ?? null) ? sanitize_text_field($room['label']) : '';
                $image = $room['photo_id'] ?? 0;
                if (!$label || !is_int($image) || !$image || !wp_attachment_is_image($image)) {
                    throw new InvalidArgumentException('Each room needs a label and an image attachment.');
                }
                $rooms[] = ['label'=>$label, 'photo_id'=>$image,
                    'x'=>pera_portal_model_number($room['x'] ?? null,0,100),
                    'y'=>pera_portal_model_number($room['y'] ?? null,0,100)];
            }
            $level['units'][] = ['id'=>$uid,'rooms'=>$rooms,'outline'=>$outline,'facades'=>array_values(array_unique($facades)),
                'photo_id'=>$photo,'tour'=>$tour];
        }
        $model['floors'][] = $level;
    }
    foreach (pera_portal_model_list($raw['surroundings'] ?? [],0,300) as $volume) {
        $model['surroundings'][] = pera_portal_model_volume($volume);
    }
    return $model;
}

add_action('add_meta_boxes_pera_building',static function ($post) {
    if (!pera_portal_inventory_access() || !current_user_can('edit_post',$post->ID)) return;
    add_meta_box('pera-architecture','Architectural geometry','pera_portal_architecture_editor','pera_building','normal');
});

function pera_portal_architecture_editor($post)
{
    wp_nonce_field('pera_model_'.$post->ID,'pera_model_nonce');
    $json = get_post_meta($post->ID,'_pera_architecture',true);
    ?>
    <p>Import a JSON file or paste the model below. Use metres, with east on X and south on Z. Use WordPress floor and unit IDs. See ARCHITECTURE.md for the example and survey checks.</p>
    <input type="file" accept="application/json,.json" id="pera-model-file">
    <textarea rows="9" class="widefat code" name="pera_model_json" id="pera-model-json" aria-label="Building geometry"><?php echo esc_textarea($json); ?></textarea>
    <p><label><input type="checkbox" name="pera_model_remove" value="1"> Remove the saved geometry and restore the illustrative viewer</label></p>
    <script>
    document.getElementById('pera-model-file').addEventListener('change', async function () {
        const file = this.files[0];
        if (!file) return;
        if (file.size > 1000000) { alert('Choose a JSON file up to 1 MB.'); return; }
        document.getElementById('pera-model-json').value = await file.text();
    });
    </script>
    <?php
}

add_action('save_post_pera_building',static function ($id) {
    if (empty($_POST['pera_model_nonce']) || wp_is_post_autosave($id) || wp_is_post_revision($id) ||
        !pera_portal_inventory_access() || !current_user_can('edit_post',$id) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pera_model_nonce'])),'pera_model_'.$id)) return;
    if (!empty($_POST['pera_model_remove'])) {
        delete_post_meta($id,'_pera_architecture');
        return;
    }
    if (!is_string($_POST['pera_model_json'] ?? null)) return;
    $json = trim(wp_unslash($_POST['pera_model_json']));
    if ($json==='' || $json===get_post_meta($id,'_pera_architecture',true)) return;
    try {
        $model = pera_portal_validate_model((int) $id,$json);
        update_post_meta($id,'_pera_architecture',wp_slash(wp_json_encode($model,JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)));
    } catch (JsonException | InvalidArgumentException $error) {
        wp_die(esc_html($error->getMessage().' Previous geometry retained.'),'Building geometry',['back_link'=>true,'response'=>400]);
    }
});

function pera_portal_architecture_read($request)
{
    $building = absint($request->get_param('building_id'));
    if (get_post_type($building)!=='pera_building' || get_post_status($building)!=='publish') {
        return new WP_Error('invalid_building','Building unavailable.',['status'=>404]);
    }
    $model = json_decode((string) get_post_meta($building,'_pera_architecture',true),true);
    if ($model) {
        $levels = [];
        foreach ($model['floors'] as $floor) {
            if (get_post_status($floor['id'])!=='publish' || (int) get_post_meta($floor['id'],'building',true)!==$building) continue;
            $units = [];
            foreach ($floor['units'] as $unit) {
                if (get_post_status($unit['id'])!=='publish' || (int) get_post_meta($unit['id'],'floor',true)!==$floor['id']) continue;
                $unit['photo'] = $unit['photo_id'] ? wp_get_attachment_image_url($unit['photo_id'],'large') : '';
                foreach ($unit['rooms'] as &$room) {
                    $room['photo'] = wp_get_attachment_image_url($room['photo_id'],'large');
                }
                unset($room);
                $units[] = $unit;
            }
            $floor['units'] = $units;
            $levels[] = $floor;
        }
        $model['floors'] = $levels;
    }
    $response = rest_ensure_response(['model'=>$model]);
    $response->header('Cache-Control','private, no-store');
    return $response;
}

add_action('rest_api_init',static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/architecture',[
        'methods'=>WP_REST_Server::READABLE,'callback'=>'pera_portal_architecture_read',
        'permission_callback'=>'pera_portal_rest_permission_staff',
        'args'=>['building_id'=>['required'=>true,'type'=>'integer','minimum'=>1]],
    ]);
});
