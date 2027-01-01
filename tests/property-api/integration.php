<?php
use Pera\Property as API;
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/fixture.php';
function expect($ok, $why)
{
    if (!$ok) {
        throw new Exception($why);
    }
}
function call_api($verb, $route, $body = [], $status = 200)
{
    global $token;
    $r = new WP_REST_Request($verb, '/' . API\API . $route);
    $r->set_header('X-Pera-Property-Token', $token);
    if ($body) {
        $r->set_header('Content-Type', 'application/json');
        $r->set_body(wp_json_encode($body));
    }
    $res = rest_do_request($r);
    $data = $res->get_data();
    expect(
        $res->get_status() === $status,
        "$verb $route expected $status, received " . $res->get_status() . ' ' . wp_json_encode($data),
    );
    return $data;
}
$token = bin2hex(random_bytes(32));
delete_option('ppa_hash');
call_api('GET', '/health', [], 401);
update_option('ppa_hash', hash('sha256', $token));
update_option('ppa_settings', ['enabled' => true, 'create' => true, 'update' => true, 'media' => true]);
$_SERVER['HTTPS'] = 'off';
call_api('GET', '/health', [], 401);
$_SERVER['HTTPS'] = 'on';
call_api('GET', '/schema');
$cancel = call_api('POST', '/imports', [
    'idempotency_key' => bin2hex(random_bytes(9)),
    'project_name' => 'Cancel fixture',
]);
$cancelPath = '/imports/' . $cancel['import_id'];
expect(call_api('POST', $cancelPath . '/cancel')['status'] === 'cancelled', 'Cancellation');
call_api('POST', $cancelPath . '/commit', [], 409);
call_api('GET', '/properties/1', [], 404);
$key = bin2hex(random_bytes(8));
$property = [
    'title' => 'Garden apartments ' . $key,
    'slug' => 'garden-' . $key,
    'excerpt' => 'A garden apartment.',
    'project_name' => 'Confidential ' . $key,
    'about_this_project' => '<p>A home.</p>',
    'district' => ['Eyüpsultan'],
    'special' => ['project'],
    'property_type' => ['Residential'],
    'v2_units' => [['v2_bedrooms' => 1, 'v2_gross_size_min' => 100, 'v2_price_usd_min' => 350000]],
    'offers' => [['type' => '1+1', 'list_price' => 350000], ['type' => '2+1', 'cash_price' => 480000]],
];
foreach (
    [
        ['status' => 'publish'],
        ['title' => '$123'],
        ['content' => '[shortcode]'],
        ['excerpt' => $property['project_name']],
        ['district' => ['missing']],
        ['map' => ['lat' => 97, 'lng' => 0]],
        ['main_image' => 1],
        ['offers' => [['type' => '1+1', 'list_price' => 1], ['type' => '1+1', 'cash_price' => 2]]],
    ]
    as $bad
) {
    call_api('POST', '/properties/validate', ['property' => $bad + $property], 422);
}
$start = ['idempotency_key' => $key, 'project_name' => $property['project_name']];
$session = call_api('POST', '/imports', $start)['import_id'];
expect(call_api('POST', '/imports', $start)['import_id'] === $session, 'Replay');
$path = '/imports/' . $session;
$dry = call_api('POST', $path . '/validate', compact('property'));
$commit = ['confirmation' => $dry['confirmation'], 'property' => $property];
$new = call_api('POST', $path . '/commit', $commit);
$id = $new['property_id'];
expect(
    get_post_meta($id, 'v2_units_0_v2_index_key', true) === '1|100-100|350000-350000',
    'Whole sizes retain zeroes',
);
expect($new['status'] === 'draft' && $id > 0, 'Must be draft');
expect(call_api('POST', $path . '/commit', $commit)['property_id'] === $id, 'Commit replay');
call_api('POST', $path . '/commit', ['confirmation' => 'different'] + $commit, 409);
call_api('POST', '/properties/validate', compact('property'), 409);
expect(API\search(['import_reference' => $key])['items'][0]['id'] === $id, 'Import reference search');
$url = '/properties/' . $id;
call_api('POST', $url . '/validate');
$patch = ['offers' => [1 => ['cash_price' => 470000]], 'title' => 'New title ' . $key];
function reviewed($url, $patch)
{
    $dry = call_api('POST', $url . '/validate', ['property' => $patch]);
    return ['property' => $patch, 'version' => $dry['version'], 'confirmation' => $dry['confirmation']];
}
$body = reviewed($url, $patch);
$result = call_api('PATCH', $url, $body);
expect(
    $result['property']['offers'][0] === $new['property']['offers'][0] &&
        $result['property']['offers'][1]['cash_price'] === '470000',
    'Offer merge',
);
call_api('PATCH', $url, $body, 409);
$undo = call_api('POST', $url . '/validate', ['rollback' => true]);
$restored = call_api(
    'POST',
    $url . '/rollback',
    array_intersect_key($undo, array_flip(['version', 'confirmation'])),
);
expect($restored['property'] === $new['property'], 'Snapshot restore');
$change = reviewed($url, ['title' => 'Changed ' . $key]);
$corrupt = function ($data) {
    $data['post_title'] = 'Mismatch';
    return $data;
};
add_filter('wp_insert_post_data', $corrupt);
$err = call_api('PATCH', $url, $change, 500);
remove_filter('wp_insert_post_data', $corrupt);
expect(
    !empty($err['recovered']) && API\record($id)['property'] === $new['property'],
    'Restore after mismatch',
);
$price = reviewed($url, [
    'v2_units' => [
        ['v2_bedrooms' => 1, 'v2_gross_size_min' => 100, 'v2_price_usd_min' => 325000],
        [
            'v2_bedrooms' => 2,
            'v2_gross_size_min' => 120,
            'v2_price_usd_min' => 460000,
            'v2_price_usd_max' => 480000,
        ],
    ],
]);
$repriced = call_api('PATCH', $url, $price);
expect(
    $repriced['price_range'] === ['325000', '480000'] &&
        $repriced['property']['offers'] === $new['property']['offers'],
    'V2 bounds and independent offers',
);
wp_update_post(['ID' => $id, 'post_status' => 'publish']);
call_api('PATCH', $url, $change, 403);
update_option('ppa_settings', [
    'enabled' => true,
    'create' => true,
    'update' => true,
    'media' => true,
    'published' => true,
]);
$change = reviewed($url, ['excerpt' => 'Reviewed.']);
call_api('PATCH', $url, $change, 403);
expect(
    call_api('PATCH', $url, $change + ['confirmed_property_id' => $id])['status'] === 'publish',
    'Preserve status',
);
delete_option('ppa_hash');
echo "PASS WordPress workflow\n";
