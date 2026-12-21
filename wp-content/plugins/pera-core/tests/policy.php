<?php
if (defined('ABSPATH') || (PHP_SAPI !== 'cli' && !defined('TEST_MODE'))) exit;
define('ABSPATH','/');
use Pera\Core\Policy;
use Pera\Core\AccessPlans;
require dirname(__DIR__).'/pera-core.php';

function check_decision(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function absint($id){return abs((int)$id);}
function get_post_meta($id,$key,$single) {
    $parents=[101=>11,102=>12,11=>1,12=>2];
    return $parents[$id]??0;
}
final class StaffRequest {
    public function __construct(private array $params=[],private string $method='GET'){}
    public function get_param($key){return $this->params[$key]??null;}
    public function get_json_params(){return $this->params;}
    public function get_method(){return $this->method;}
}
$advisor = AccessPlans::presets()['advisor'] + ['buildings'=>[1]];
$view = static fn($path,$params)=>Policy::portalRequest($advisor,$path,new StaffRequest($params));
$write = static fn($path,$params)=>Policy::portalRequest($advisor,$path,new StaffRequest($params,'POST'));
check_decision($view('units',['floor_id'=>11]),'Own floor');
check_decision(!$view('units',['floor_id'=>12,'building_id'=>1]),'Other floor');
check_decision(!$view('comparison',['ids'=>'101,102']),'Mixed comparison');
check_decision($write('quotes',['unit_id'=>101]),'Own unit');
check_decision(!$write('quotes',['unit_id'=>102]),'Other unit');
check_decision(!$write('quotes',['unit_id'=>101,'desk_client'=>7]),'No cross-office client');
check_decision(!$write('reservations',['unit_id'=>101,'operation'=>'hold']),'Read only');
check_decision(!$view('clients',[]),'No office client list');
check_decision(!$write('office/settings',[]),'No settings');
check_decision(Policy::crmAction('appointments',['payload'=>'{"operation":"save","id":2}'])==='appointments.edit','Edit');
check_decision(Policy::crmAction('appointments',['payload'=>'{"operation":"save"}'])==='appointments.create','Create');
check_decision(Policy::crmAction('client_action',['form_type'=>'advisor'])==='clients.reassign','Advisor');
check_decision(Policy::crmAction('client_action',['form_type'=>'reminder'])==='tasks.create','Task');
check_decision(Policy::crmAction('pipeline_bulk_action',['bulk_action'=>'reassign_advisor'])==='clients.reassign','Bulk');
check_decision(Policy::crmAction('pipeline_export_csv',[])==='clients.export','Export');
check_decision(Policy::crmAction('unknown',[])==='','Unknown');
check_decision(!Policy::allows($advisor,Policy::crmPage('performance','')),'No reporting');
check_decision(Policy::allows($advisor,Policy::crmPage('appointments','')),'Calendar');
check_decision(!Policy::allows($advisor,'website.properties.edit'),'No website');
check_decision(!Policy::allows(AccessPlans::presets()['marketing'],'crm.clients.view'),'No CRM');
echo "Decisions passed\n";
