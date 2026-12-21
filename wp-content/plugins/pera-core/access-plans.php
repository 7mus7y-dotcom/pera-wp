<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** Site-specific proposals. No WordPress role or user is ever changed here. */
final class AccessPlans
{
    private const OPTION = 'pera_core_access_plans_v1';

    public static function permissions(): Permissions
    {
        $p = new Permissions();
        $p->register('crm', [
            'clients' => ['view', 'create', 'edit', 'reassign', 'export'],
            'tasks' => ['view', 'create', 'edit'],
            'appointments' => ['view', 'create', 'edit'],
            'pipeline' => ['view', 'edit'],
            'performance' => ['view'],
            'logs' => ['view'],
        ]);
        $p->register('portal', [
            'inventory' => ['view', 'edit'],
            'desk' => ['view','edit'],
            'presentation' => ['view','edit'],
            'quotes' => ['create', 'revoke'],
            'reservations' => ['view', 'create', 'cancel'],
            'payment_plans' => ['edit'],
            'reports' => ['view'],
        ]);
        $p->register('website', [
            'properties' => ['view', 'edit', 'publish'],
            'articles' => ['view', 'edit', 'publish'],
            'media' => ['view', 'upload'],
        ]);
        return $p;
    }

    /** Only explicitly selected actions survive. A disabled parent clears its children. */
    public static function normalize(array $keys): array
    {
        $p = self::permissions();
        $rules = [];
        foreach ($keys as $key) {
            if (is_string($key)) $rules[$key] = true;
        }
        $result = [];
        foreach ($p->catalog() as $app => $modules) {
            foreach ($modules as $module => $actions) {
                foreach ($actions as $action) {
                    if ($p->preview([], $rules, $app, $module, $action)) {
                        $result[$app] = true;
                        $result["$app.$module"] = true;
                        $result["$app.$module.$action"] = true;
                    }
                }
            }
        }
        return $result;
    }

    public static function presets(): array
    {
        $sets = [
            'advisor' => ['Property advisor', [
                'crm.clients' => ['view','create','edit'], 'crm.tasks' => ['view','create','edit'],
                'crm.appointments' => ['view','create','edit'], 'crm.pipeline' => ['view','edit'],
                'portal.inventory' => ['view'], 'portal.quotes' => ['create'],
                'portal.reservations' => ['view'],
            ]],
            'office' => ['Sales office consultant', [
                'portal.inventory' => ['view'], 'portal.quotes' => ['create'],
                'portal.reservations' => ['view','create'], 'portal.desk' => ['view','edit'],
            ]],
            'marketing' => ['Marketing editor', [
                'website.properties' => ['view','edit'], 'website.articles' => ['view','edit','publish'],
                'website.media' => ['view','upload'],
            ]],
            'manager' => ['Sales manager', [
                'crm.clients'=>['view','create','edit','reassign','export'], 'crm.performance'=>['view'],
                'crm.tasks'=>['view','create','edit'], 'crm.appointments'=>['view','create','edit'],
                'crm.pipeline'=>['view','edit'], 'portal.inventory'=>['view'], 'portal.desk'=>['view','edit'],
                'portal.reservations'=>['view','create','cancel'], 'portal.quotes'=>['create','revoke'],
                'portal.reports'=>['view'],
            ]],
            'reception' => ['Sales desk', ['portal.inventory'=>['view'],'portal.desk'=>['view','edit']]],
            'call_centre' => ['Call centre', [
                'crm.clients'=>['view','create','edit'], 'crm.tasks'=>['view','create','edit'],
                'crm.appointments'=>['view','create'],
            ]],
            'reporting' => ['Reporting', ['crm.clients'=>['view'],'crm.performance'=>['view']]],
            'blank' => ['Start empty', []],
        ];
        $plans = [];
        foreach ($sets as $id => [$name, $groups]) {
            $keys = [];
            foreach ($groups as $group => $actions) {
                $keys[] = explode('.', $group)[0];
                $keys[] = $group;
                foreach ($actions as $action) $keys[] = "$group.$action";
            }
            $plans[$id] = ['name' => $name, 'rules' => self::normalize($keys)];
        }
        return $plans;
    }

    public static function saved(): array
    {
        if (!current_user_can('manage_options')) return [];
        return (array) get_option(self::OPTION, []);
    }

    public static function submit(string $url): void
    {
        if (!current_user_can('manage_options') || !current_user_can('pera_access_manage_dashboard')) {
            wp_die('Administrator access required.', '', ['response' => 403]);
        }
        check_admin_referer('pera_core_plans');
        $data = wp_unslash($_POST);
        $plans = self::saved();
        if (!is_string($data['revision'] ?? null) || !hash_equals(self::revision($plans), $data['revision'])) {
            wp_die('Templates changed. Reload the page before saving.', '', ['response' => 409]);
        }
        $id = is_string($data['plan'] ?? null) ? $data['plan'] : '';
        $action = $data['operation'] ?? '';
        if ($action === 'delete' && isset($plans[$id]) && ($data['confirm'] ?? '') === 'yes') {
            unset($plans[$id]);
            $id = 'advisor';
        } elseif ($action === 'save' || ($action === 'update' && isset($plans[$id]))) {
            $name = is_string($data['name'] ?? null) ? sanitize_text_field($data['name']) : '';
            if ($name === '' || strlen($name) > 160 || !is_array($data['keys'] ?? null)) {
                wp_die('Enter a short template name and select at least one action.', '', ['response' => 400]);
            }
            $rules = self::normalize($data['keys']);
            if (!$rules) wp_die('Enable an application, module and action.', '', ['response' => 400]);
            if ($action === 'save') $id = wp_generate_uuid4();
            foreach (self::presets() + $plans as $other => $plan) {
                if ($id !== $other && strcasecmp($name, $plan['name']) === 0) {
                    wp_die('Choose a different template name.', '', ['response' => 400]);
                }
            }
            $plans[$id] = ['name' => $name, 'rules' => $rules];
        } else {
            wp_die('Invalid template operation.', '', ['response' => 400]);
        }
        if (!update_option(self::OPTION, $plans, false) && self::saved() !== $plans) {
            wp_die('Could not save templates.', '', ['response' => 500]);
        }
        wp_safe_redirect(add_query_arg(['plan' => $id, 'result' => $action], $url), 303);
        exit;
    }

    public static function revision(array $plans): string
    {
        return hash('sha256', serialize($plans));
    }
}
