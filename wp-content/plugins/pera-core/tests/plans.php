<?php
if (defined('ABSPATH') || (PHP_SAPI !== 'cli' && !defined('TEST_MODE'))) exit;
define('ABSPATH', '/');
require dirname(__DIR__) . '/pera-core.php';

use Pera\Core\AccessPlans;

function current_user_can($cap) { return $GLOBALS['admin']; }
function get_option($key, $default) { return $GLOBALS['storage'] ?? $default; }
function update_option($key, $value, $autoload) {
    if ($key !== 'pera_core_access_plans_v1' || $autoload !== false) throw new Exception('Unexpected write');
    $GLOBALS['storage'] = $value;
    return true;
}
function wp_unslash($data) { return $data; }
function sanitize_text_field($name) { return trim($name); }
function wp_generate_uuid4() { static $i = 0; return ++$i === 1 ? 'test-id' : 'second-id'; }
function add_query_arg($args, $url) { return $url; }
function wp_safe_redirect($url, $status) { throw new RuntimeException('redirect', $status); }
function wp_die($message, $title, $args) { throw new RuntimeException($message, $args['response']); }
function check_admin_referer($key) {
    if ($key !== 'pera_core_plans' || empty($_POST['nonce'])) throw new RuntimeException('nonce', 403);
}
function expect_plan($condition) {
    if (!$condition) throw new Exception('Plan assertion failed');
}
function submit_plan($status) {
    try {
        AccessPlans::submit('/manage/users/');
    } catch (RuntimeException $e) {
        if ($e->getCode() !== $status) throw $e;
        return;
    }
    throw new Exception('Missing response');
}

$rules = AccessPlans::presets()['advisor']['rules'];
expect_plan(isset($rules['portal'], $rules['crm']) && !isset($rules['website']));
$admin = false;
$_POST = ['operation'=>'save', 'name'=>'Office', 'revision'=>AccessPlans::revision([]),
    'keys'=>['crm', 'crm.clients', 'crm.clients.view', 'crm.clients.invalid', 'portal.quotes.create']];
submit_plan(403);
$admin = true;
submit_plan(403);
$_POST['nonce'] = true;
submit_plan(303);
expect_plan(array_keys($storage['test-id']['rules']) === ['crm','crm.clients','crm.clients.view']);
submit_plan(409);
$_POST['revision'] = AccessPlans::revision($storage);
submit_plan(400);
$_POST['plan'] = 'test-id';
$_POST['operation'] = 'update';
$_POST['name'] = 'Office team';
submit_plan(303);
expect_plan($storage['test-id']['name'] === 'Office team');
$_POST['revision'] = AccessPlans::revision($storage);
$_POST['operation'] = 'delete';
submit_plan(400);
$_POST['confirm'] = 'yes';
submit_plan(303);
expect_plan(!$storage);
echo "Plans passed\n";
