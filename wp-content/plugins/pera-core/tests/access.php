<?php
// Run in a separate PHP process per mode. Never run inside WordPress.
if (PHP_SAPI !== 'cli' && !defined('TEST_MODE')) exit;
if (defined('ABSPATH')) exit;
define('ABSPATH', '/');
if (!defined('TEST_MODE')) define('TEST_MODE', $argv[1] ?? 'alone');
require dirname(__DIR__) . '/pera-core.php';
require dirname(__DIR__) . '/audit.php';

function verify($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
}

$permissions = new Pera\Core\Permissions();
$permissions->register('crm', ['clients' => ['view', 'export']]);
$permissions->register('portal', ['quotes' => ['create']]);
$permissions->register('website', ['posts' => ['edit']]);
$template = array_fill_keys(['crm','crm.clients','crm.clients.view','portal','portal.quotes','portal.quotes.create'], true);
verify($permissions->preview($template, [], 'crm','clients','view'), 'CRM');
verify($permissions->preview($template, [], 'portal','quotes','create'), 'Portal');
verify(!$permissions->preview($template, [], 'website','posts','edit'), 'No website');
verify(!$permissions->preview($template, [], 'crm','clients','export'), 'No export');
verify($permissions->preview($template, ['crm.clients.export'=>true], 'crm','clients','export'), 'Individual grant');
foreach (['crm','crm.clients','crm.clients.view'] as $key) {
    verify(!$permissions->preview($template, [$key=>false], 'crm','clients','view'), $key);
}
verify(!$permissions->preview($template, ['crm.clients.view'=>'yes'], 'crm','clients','view'), 'Invalid value');
verify(!$permissions->preview($template, ['crm.clients.delete'=>true], 'crm','clients','delete'), 'Unknown action');
try {
    $permissions->register('crm', ['clients'=>['delete']]);
    throw new RuntimeException('Duplicate accepted');
} catch (InvalidArgumentException $expected) {}

class WP_User {
    public array $roles = [];
    public function __construct(public int $ID, public array $caps) {}
}
function is_multisite() { return false; }
function get_userdata($id) { return $GLOBALS['fixture']; }
function user_can($user, $cap) { return in_array($cap, $user->caps, true); }
function current_user_can($cap) { return user_can($GLOBALS['fixture'], $cap); }
function wp_get_current_user() { return $GLOBALS['fixture']; }

$fixture = new WP_User(1, []);
if (TEST_MODE === 'alone') {
    $row = Pera\Core\inspect_access($fixture);
    verify($row['crm'] === 'unavailable' && $row['portal'] === 'unavailable', 'Standalone');
} else {
    $plugins = dirname(__DIR__, 2);
    if (TEST_MODE === 'dedicated_cap') define('PERA_PORTAL_ACCESS_MODE', TEST_MODE);
    require $plugins . '/peracrm/inc/helpers.php';
    require $plugins . '/pera-portal/includes/config.php';
    require $plugins . '/pera-portal/includes/capabilities.php';
    verify(PERA_PORTAL_ACCESS_MODE === TEST_MODE, 'Mode');
    $bridge = TEST_MODE === 'reuse_crm' ? 'via CRM' : 'no';
    foreach ([
        [[], 'no', 'no'],
        [['edit_crm_clients'], $bridge, $bridge],
        [['edit_crm_clients','access_pera_portal'], 'direct/admin', $bridge],
        [['edit_crm_clients','pera_receive_visitors'], 'no', 'no'],
        [['access_pera_portal','pera_portal_create_quotes'], 'direct/admin', 'direct/admin'],
        [['access_pera_portal','pera_call_centre','edit_crm_clients'], 'direct/admin', 'no'],
        [['manage_options'], 'direct/admin', 'direct/admin'],
    ] as [$caps, $entry, $quote]) {
        $fixture = new WP_User(1, $caps);
        $row = Pera\Core\inspect_access($fixture);
        verify($row['portal'] === $entry && $row['quote_preview'] === $quote, implode(',', $caps));
        verify(pera_portal_current_user_can_create_quotes() === ($quote !== 'no'), 'Quote parity');
    }
}
echo TEST_MODE . " passed\n";
